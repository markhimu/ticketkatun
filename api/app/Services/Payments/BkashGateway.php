<?php

namespace App\Services\Payments;

use App\Exceptions\ApiException;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * bKash Tokenized Checkout (§15.3): grant → create → (buyer pays) → execute → query.
 * Tickets are issued only after Query Payment says Completed with the exact amount.
 */
class BkashGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'bkash';
    }

    private function cfg(string $key): mixed
    {
        return config("ticketkatun.payments.bkash.$key");
    }

    public function token(): string
    {
        return Cache::remember('bkash.id_token', 3300, function () {
            $res = Http::timeout(20)->withHeaders([
                'username' => $this->cfg('username'),
                'password' => $this->cfg('password'),
                'Accept' => 'application/json',
            ])->post($this->cfg('base_url').'/tokenized/checkout/token/grant', [
                'app_key' => $this->cfg('app_key'),
                'app_secret' => $this->cfg('app_secret'),
            ]);
            $token = $res->json('id_token');
            if (! $token) {
                throw new ApiException('GATEWAY_UNAVAILABLE', 'bKash is not available right now.', 502);
            }

            return $token;
        });
    }

    private function call(string $path, array $body): array
    {
        $res = Http::timeout(30)->withHeaders([
            'Authorization' => $this->token(),
            'X-APP-Key' => $this->cfg('app_key'),
            'Accept' => 'application/json',
        ])->post($this->cfg('base_url').$path, $body);

        return $res->json() ?? [];
    }

    public function initiate(Order $order, Payment $payment, array $callbackUrls): string
    {
        $b = $this->call('/tokenized/checkout/create', [
            'mode' => '0011',
            'payerReference' => $order->code,
            'callbackURL' => $callbackUrls['bkash'],
            'amount' => Amount::toTaka($order->total_paisa),
            'currency' => 'BDT',
            'intent' => 'sale',
            'merchantInvoiceNumber' => $payment->tran_id,
        ]);
        if (empty($b['paymentID']) || empty($b['bkashURL'])) {
            throw new ApiException('GATEWAY_UNAVAILABLE', 'Could not start bKash payment.', 502);
        }
        $payment->forceFill(['gateway_txn_id' => null, 'val_id' => $b['paymentID'], 'raw_response' => Amount::scrub(['create' => $b])])->save();

        return $b['bkashURL'];
    }

    public function verify(Payment $payment, array $input): GatewayVerification
    {
        $paymentId = (string) ($input['paymentID'] ?? '');
        if ($paymentId === '' || ! hash_equals((string) $payment->val_id, $paymentId)) {
            return GatewayVerification::failed($payment->tran_id, 'payment_id_mismatch');
        }
        if (($input['status'] ?? 'success') !== 'success') {
            return GatewayVerification::failed($payment->tran_id, 'callback_'.($input['status'] ?? 'unknown'));
        }
        $exec = $this->call('/tokenized/checkout/execute', ['paymentID' => $paymentId]);
        // Execute can fail on replay ("already completed"); Query is the source of truth either way.
        $q = $this->call('/tokenized/checkout/payment/status', ['paymentID' => $paymentId]);
        $raw = Amount::scrub(['execute' => $exec, 'query' => $q]);
        if (($q['transactionStatus'] ?? '') !== 'Completed') {
            return GatewayVerification::failed($payment->tran_id, 'status_'.($q['transactionStatus'] ?? 'unknown'), $raw);
        }

        return new GatewayVerification(
            paid: true,
            tranId: (string) ($q['merchantInvoiceNumber'] ?? ''),
            amountPaisa: Amount::toPaisa($q['amount'] ?? ''),
            currency: (string) ($q['currency'] ?? 'BDT'),
            gatewayTxnId: $q['trxID'] ?? ($exec['trxID'] ?? null),
            valId: $paymentId,
            raw: $raw,
        );
    }

    public function refund(Payment $payment, int $amountPaisa, string $reason): string
    {
        $b = $this->call('/tokenized/checkout/payment/refund', [
            'paymentID' => $payment->val_id,
            'trxID' => $payment->gateway_txn_id,
            'amount' => Amount::toTaka($amountPaisa),
            'sku' => 'ticket',
            'reason' => mb_substr($reason, 0, 250),
        ]);
        if (empty($b['refundTrxID'])) {
            throw new ApiException('REFUND_FAILED', 'bKash refund failed: '.($b['statusMessage'] ?? $b['errorMessage'] ?? 'unknown'), 502);
        }

        return (string) $b['refundTrxID'];
    }
}
