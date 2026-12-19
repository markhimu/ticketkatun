<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\Payment;

interface PaymentGateway
{
    public function name(): string;

    /** Start a payment; returns the URL to redirect the buyer to. */
    public function initiate(Order $order, Payment $payment, array $callbackUrls): string;

    /**
     * Confirm a payment with the gateway's own API. Never trust redirect/IPN bodies alone.
     *
     * @param  array  $input  data received on the callback/IPN (val_id, paymentID, ...)
     */
    public function verify(Payment $payment, array $input): GatewayVerification;

    /** Returns the gateway refund reference. */
    public function refund(Payment $payment, int $amountPaisa, string $reason): string;
}
