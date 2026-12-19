<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Support\Facades\URL;

/**
 * Local development only (PAYMENT_FAKE=true and APP_ENV != production). The "gateway" is a
 * signed page on the API that marks the payment as paid or failed — so the full flow can be
 * demonstrated without sandbox credentials.
 */
class FakeGateway implements PaymentGateway
{
    public function __construct(private readonly string $as = 'bkash') {}

    public function name(): string
    {
        return $this->as;
    }

    public function initiate(Order $order, Payment $payment, array $callbackUrls): string
    {
        return URL::temporarySignedRoute('dev.fake-pay', now()->addMinutes(15), ['payment' => $payment->id]);
    }

    public function verify(Payment $payment, array $input): GatewayVerification
    {
        if (($input['fake_result'] ?? '') !== 'paid') {
            return GatewayVerification::failed($payment->tran_id, 'fake_failed');
        }

        return new GatewayVerification(true, $payment->tran_id, (int) $payment->amount_paisa, 'BDT', 'FAKE-'.$payment->id, 'fake-'.$payment->id);
    }

    public function refund(Payment $payment, int $amountPaisa, string $reason): string
    {
        return 'FAKE-REFUND-'.$payment->id;
    }
}
