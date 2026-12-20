<?php

namespace App\Services\Payments;

use App\Exceptions\ApiException;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;

/**
 * bKash Checkout, API v1.2.0-beta (the bKash popup opened by bKash's checkout.js).
 *
 *   1. initiate()  – checks the credentials (token grant) and returns a signed link to our own
 *                    payment page on the API (PaymentService::bkashPageUrl).
 *   2. create()    – called from that page when the buyer presses "Pay": the amount and invoice
 *                    number come from the order on the server, never from the browser.
 *   3. (buyer enters wallet number, OTP and PIN inside the bKash popup)
 *   4. verify()    – execute (falls back to query). Tickets are issued only when bKash says Completed
 *                    for this paymentID with the exact amount and our invoice number.
 */
class BkashGateway implements PaymentGateway
{
    public const SANDBOX_URL = 'https://checkout.sandbox.bka.sh/v1.2.0-beta';

    public const LIVE_URL = 'https://checkout.pay.bka.sh/v1.2.0-beta';

    public const SANDBOX_SCRIPT = 'https://scripts.sandbox.bka.sh/versions/1.2.0-beta/checkout/bKash-checkout-sandbox.js';

    public const LIVE_SCRIPT = 'https://scripts.pay.bka.sh/versions/1.2.0-beta/checkout/bKash-checkout.js';

    private const TOKEN_CACHE = 'bkash.id_token';

    public function name(): string
    {
        return 'bkash';
    }

    private function cfg(string $key): string
    {
        return (string) config("ticketkatun.payments.bkash.$key");
    }

    public static function sandbox(): bool
    {
        return (bool) config('ticketkatun.payments.bkash.sandbox');
    }

    public static function baseUrl(): string
    {
        return self::sandbox() ? self::SANDBOX_URL : self::LIVE_URL;
    }

    public static function scriptUrl(): string
    {
        return self::sandbox() ? self::SANDBOX_SCRIPT : self::LIVE_SCRIPT;
    }

    /** A grant token, cached for 55 minutes (bKash: 60). Tied to the URL + credentials it was made with. */
    public function token(bool $fresh = false): string
    {
        $fingerprint = hash('sha256', self::baseUrl().'|'.$this->cfg('app_key').'|'.$this->cfg('username'));
        $cached = $fresh ? null : Cache::get(self::TOKEN_CACHE);
        if (is_array($cached) && ($cached['fp'] ?? null) === $fingerprint && is_string($cached['token'] ?? null)) {
            return $cached['token'];
        }

        $res = Http::timeout(20)->acceptJson()->withHeaders([
            'username' => $this->cfg('username'),
            'password' => $this->cfg('password'),
        ])->post(self::baseUrl().'/checkout/token/grant', [
            'app_key' => $this->cfg('app_key'),
            'app_secret' => $this->cfg('app_secret'),
        ]);
        $token = $res->json('id_token');
        if (! is_string($token) || $token === '') {
            // Never log the credentials; bKash's own message says what is wrong.
            Log::error('bKash token grant failed', ['status' => $res->status(), 'message' => $res->json('statusMessage') ?? $res->json('message') ?? $res->json('errorMessage')]);
            throw new ApiException('GATEWAY_UNAVAILABLE', 'bKash is not available right now. Please try again later.', 502);
        }
        Cache::put(self::TOKEN_CACHE, ['fp' => $fingerprint, 'token' => $token], 3300);

        return $token;
    }

    /** One authorised call. A rejected (expired/revoked) token is renewed once. */
    private function call(string $method, string $path, ?array $body = null): array
    {
        $send = function (string $token) use ($method, $path, $body): Response {
            $req = Http::timeout(30)->acceptJson()->withHeaders([
                'Content-Type' => 'application/json', // Query Payment (GET) is rejected without it.
                'Authorization' => $token,
                'X-APP-Key' => $this->cfg('app_key'),
            ]);

            return $method === 'GET' ? $req->get(self::baseUrl().$path) : $req->withBody($body === null ? '' : (string) json_encode($body), 'application/json')->post(self::baseUrl().$path);
        };

        $res = $send($this->token());
        if (in_array($res->status(), [401, 403], true)) {
            $res = $send($this->token(true));
        }

        return is_array($res->json()) ? $res->json() : [];
    }

    public static function validPaymentId(string $id): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9]{8,64}$/', $id);
    }

    public function initiate(Order $order, Payment $payment, array $callbackUrls): string
    {
        // Fail on the checkout page (not later in the popup) when the credentials are wrong.
        $this->token();

        return $callbackUrls['bkash_page'];
    }

    /**
     * Create Payment. Returns bKash's answer for checkout.js (bKash.create().onSuccess).
     */
    public function create(Order $order, Payment $payment): array
    {
        $b = $this->call('POST', '/checkout/payment/create', [
            'amount' => Amount::toTaka((int) $payment->amount_paisa),
            'currency' => 'BDT',
            'intent' => 'sale',
            'merchantInvoiceNumber' => $payment->tran_id,
        ]);
        $paymentId = (string) ($b['paymentID'] ?? '');
        $ok = self::validPaymentId($paymentId)
            && Amount::toPaisa($b['amount'] ?? '') === (int) $payment->amount_paisa
            && ($b['merchantInvoiceNumber'] ?? null) === $payment->tran_id;
        if (! $ok) {
            Log::warning('bKash create payment failed', ['tran_id' => $payment->tran_id, 'code' => $b['errorCode'] ?? null, 'message' => $b['errorMessage'] ?? null]);
            throw new ApiException('GATEWAY_UNAVAILABLE', 'Could not start the bKash payment. Please try again.', 502);
        }

        $raw = $payment->raw_response ?? [];
        $raw['create'] = Amount::scrub(array_diff_key($b, ['hash' => 1, 'orgLogo' => 1]));
        $payment->forceFill(['val_id' => $paymentId, 'status' => 'initiated', 'raw_response' => $raw])->save();

        return $b;
    }

    public function verify(Payment $payment, array $input): GatewayVerification
    {
        $paymentId = (string) ($input['paymentID'] ?? '');
        if (! self::validPaymentId($paymentId) || ! hash_equals((string) $payment->val_id, $paymentId)) {
            return GatewayVerification::failed($payment->tran_id, 'payment_id_mismatch');
        }

        $completed = fn (array $b) => ($b['transactionStatus'] ?? '') === 'Completed' && ($b['paymentID'] ?? null) === $paymentId;

        // Execute is the call that takes the money; its server-to-server answer is authoritative.
        $exec = $this->call('POST', '/checkout/payment/execute/'.rawurlencode($paymentId));
        $q = [];
        $source = $exec;
        if (! $completed($exec)) {
            // A replay ("already completed"), a timeout or an error: ask Query Payment. bKash can take a
            // moment before a fresh payment is visible there, so try a few times.
            for ($i = 0; $i < 3; $i++) {
                $q = $this->call('GET', '/checkout/payment/query/'.rawurlencode($paymentId));
                if ($completed($q) || ! in_array($q['errorCode'] ?? null, ['2033', '503'], true)) {
                    break;
                }
                usleep(app()->runningUnitTests() ? 0 : 1_500_000);
            }
            $source = $q;
        }
        $raw = Amount::scrub(['execute' => $exec, 'query' => $q, 'sandbox' => self::sandbox()]);

        if (! $completed($source)) {
            $reason = $exec['errorMessage'] ?? $q['errorMessage'] ?? ('status_'.($q['transactionStatus'] ?? $exec['transactionStatus'] ?? 'unknown'));

            return GatewayVerification::failed($payment->tran_id, mb_substr((string) $reason, 0, 120), $raw);
        }

        return new GatewayVerification(
            paid: true,
            tranId: (string) ($source['merchantInvoiceNumber'] ?? ''),
            amountPaisa: Amount::toPaisa($source['amount'] ?? ''),
            currency: (string) ($source['currency'] ?? ''),
            gatewayTxnId: $source['trxID'] ?? ($exec['trxID'] ?? null),
            valId: $paymentId,
            raw: $raw,
        );
    }

    public function refund(Payment $payment, int $amountPaisa, string $reason): string
    {
        $b = $this->call('POST', '/checkout/payment/refund', [
            'paymentID' => (string) $payment->val_id,
            'trxID' => (string) $payment->gateway_txn_id,
            'amount' => Amount::toTaka($amountPaisa),
            'sku' => 'ticket',
            'reason' => mb_substr($reason, 0, 250),
        ]);
        if (empty($b['refundTrxID']) || ($b['transactionStatus'] ?? 'Completed') !== 'Completed') {
            throw new ApiException('REFUND_FAILED', 'bKash refund failed: '.($b['errorMessage'] ?? $b['statusMessage'] ?? 'unknown'), 502);
        }

        return (string) $b['refundTrxID'];
    }

    /** Signed page URL helper for tests and the service. */
    public static function pageUrl(Payment $payment, \DateTimeInterface $expires): string
    {
        return URL::temporarySignedRoute('checkout.bkash.page', $expires, ['payment' => $payment->id]);
    }
}
