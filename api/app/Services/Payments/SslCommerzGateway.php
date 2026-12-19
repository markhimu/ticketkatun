<?php

namespace App\Services\Payments;

use App\Exceptions\ApiException;
use App\Models\Order;
use App\Models\Payment;
use App\Support\Phone;
use Illuminate\Support\Facades\Http;

/**
 * SSLCommerz v4. Every IPN / success redirect is confirmed with the Order Validation API (§15.2).
 */
class SslCommerzGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'sslcommerz';
    }

    private function cfg(string $key): mixed
    {
        return config("ticketkatun.payments.sslcommerz.$key");
    }

    public function initiate(Order $order, Payment $payment, array $callbackUrls): string
    {
        $order->loadMissing('event');
        $res = Http::asForm()->timeout(20)->post($this->cfg('base_url').'/gwprocess/v4/api.php', [
            'store_id' => $this->cfg('store_id'),
            'store_passwd' => $this->cfg('store_password'),
            'total_amount' => Amount::toTaka($order->total_paisa),
            'currency' => 'BDT',
            'tran_id' => $payment->tran_id,
            'success_url' => $callbackUrls['success'],
            'fail_url' => $callbackUrls['fail'],
            'cancel_url' => $callbackUrls['cancel'],
            'ipn_url' => $callbackUrls['ipn'],
            'cus_name' => $order->buyer_name,
            'cus_email' => $order->buyer_email ?: 'noreply@ticketkatun.com',
            'cus_phone' => Phone::local($order->buyer_phone),
            'cus_add1' => 'Bangladesh',
            'cus_city' => 'Dhaka',
            'cus_country' => 'Bangladesh',
            'shipping_method' => 'NO',
            'num_of_item' => $order->items()->sum('quantity'),
            'product_name' => mb_substr('Tickets: '.$order->event->title_en, 0, 250),
            'product_category' => 'Event ticket',
            'product_profile' => 'non-physical-goods',
            'value_a' => $order->code,
        ]);
        $body = $res->json() ?? [];
        if (($body['status'] ?? '') !== 'SUCCESS' || empty($body['GatewayPageURL'])) {
            throw new ApiException('GATEWAY_UNAVAILABLE', 'Could not start the payment. Please try again.', 502);
        }
        $payment->forceFill(['raw_response' => Amount::scrub(['init' => array_intersect_key($body, array_flip(['status', 'sessionkey']))])])->save();

        return $body['GatewayPageURL'];
    }

    /** IPN hash check (verify_sign / verify_key) as documented by SSLCommerz. */
    public function ipnHashValid(array $post): bool
    {
        if (empty($post['verify_sign']) || empty($post['verify_key'])) {
            return false;
        }
        $data = [];
        foreach (explode(',', $post['verify_key']) as $key) {
            $data[$key] = $post[$key] ?? '';
        }
        $data['store_passwd'] = md5((string) $this->cfg('store_password'));
        ksort($data);
        $str = urldecode(http_build_query($data));

        return hash_equals(md5($str), (string) $post['verify_sign']);
    }

    public function verify(Payment $payment, array $input): GatewayVerification
    {
        $valId = (string) ($input['val_id'] ?? '');
        if ($valId === '') {
            return GatewayVerification::failed($payment->tran_id, 'missing_val_id');
        }
        $res = Http::timeout(20)->get($this->cfg('base_url').'/validator/api/validationserverAPI.php', [
            'val_id' => $valId,
            'store_id' => $this->cfg('store_id'),
            'store_passwd' => $this->cfg('store_password'),
            'format' => 'json',
            'v' => 1,
        ]);
        $b = $res->json() ?? [];
        $raw = Amount::scrub($b);
        $status = strtoupper((string) ($b['status'] ?? ''));
        if (! in_array($status, ['VALID', 'VALIDATED'], true)) {
            return GatewayVerification::failed($payment->tran_id, 'status_'.$status, $raw);
        }

        $fee = isset($b['store_amount'], $b['amount']) ? max(0, Amount::toPaisa($b['amount']) - Amount::toPaisa($b['store_amount'])) : null;

        return new GatewayVerification(
            paid: true,
            tranId: (string) ($b['tran_id'] ?? ''),
            amountPaisa: Amount::toPaisa($b['currency_amount'] ?? $b['amount'] ?? ''),
            currency: (string) ($b['currency_type'] ?? $b['currency'] ?? ''),
            gatewayTxnId: $b['bank_tran_id'] ?? null,
            valId: $valId,
            hold: (string) ($b['risk_level'] ?? '0') === '1',
            raw: $raw,
            gatewayFeePaisa: $fee,
        );
    }

    public function refund(Payment $payment, int $amountPaisa, string $reason): string
    {
        $res = Http::timeout(20)->get($this->cfg('base_url').'/validator/api/merchantTransIDvalidationAPI.php', [
            'bank_tran_id' => $payment->gateway_txn_id,
            'refund_amount' => Amount::toTaka($amountPaisa),
            'refund_remarks' => mb_substr($reason, 0, 250),
            'store_id' => $this->cfg('store_id'),
            'store_passwd' => $this->cfg('store_password'),
            'format' => 'json',
        ]);
        $b = $res->json() ?? [];
        if (($b['APIConnect'] ?? '') !== 'DONE' || ! in_array(strtolower((string) ($b['status'] ?? '')), ['success', 'processing'], true)) {
            throw new ApiException('REFUND_FAILED', 'Gateway refund failed: '.($b['errorReason'] ?? 'unknown'), 502);
        }

        return (string) ($b['refund_ref_id'] ?? 'sslcz-refund');
    }
}
