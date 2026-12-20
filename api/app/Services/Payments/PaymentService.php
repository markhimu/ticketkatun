<?php

namespace App\Services\Payments;

use App\Enums\OrderStatus;
use App\Enums\TicketStatus;
use App\Exceptions\ApiException;
use App\Models\EventAnalytics;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\Ticket;
use App\Services\FeeCalculator;
use App\Services\Notifier;
use App\Services\ReservationService;
use App\Services\TicketStateMachine;
use App\Support\Audit;
use App\Support\Mask;
use App\Support\Phone;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;

/**
 * Orchestrates payment start, server-side validation, idempotency and ticket issuing (§15.2–15.4).
 */
final class PaymentService
{
    public function __construct(
        private readonly TicketStateMachine $machine,
        private readonly ReservationService $reservations,
        private readonly Notifier $notifier,
        private readonly FeeCalculator $fees,
    ) {}

    public static function fakeEnabled(): bool
    {
        return (bool) config('app.payment_fake') && ! app()->isProduction();
    }

    public function gateway(string $name): PaymentGateway
    {
        if (self::fakeEnabled()) {
            return new FakeGateway($name);
        }

        return match ($name) {
            'bkash' => app(BkashGateway::class),
            default => throw new ApiException('UNKNOWN_GATEWAY', 'Unknown payment method.', 422),
        };
    }

    public function start(Order $order, string $gatewayName): string
    {
        $redirect = DB::transaction(function () use ($order, $gatewayName) {
            $order = Order::query()->withoutGlobalScopes()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($order->status !== OrderStatus::Pending || $order->reserved_until->isPast()) {
                throw new ApiException('ORDER_NOT_PAYABLE', 'This order can no longer be paid. Please start again.', 409);
            }
            $attempt = $order->payment_attempt + 1;
            $order->forceFill(['payment_attempt' => $attempt, 'gateway' => $gatewayName])->save();

            return Payment::create([
                'order_id' => $order->id,
                'gateway' => $gatewayName,
                'tran_id' => $order->code.'-'.$attempt,
                'amount_paisa' => $order->total_paisa,
                'currency' => 'BDT',
                'status' => 'initiated',
            ]);
        });

        $required = ['bkash' => ['app_key', 'app_secret', 'username', 'password']][$gatewayName] ?? [];
        foreach ($required as $key) {
            if (! config('app.payment_fake') && (string) config("ticketkatun.payments.{$gatewayName}.{$key}") === '') {
                // The admin switched the gateway on before entering its credentials.
                Log::error('Payment gateway not configured', ['gateway' => $gatewayName, 'missing' => $key]);
                throw new ApiException('GATEWAY_NOT_CONFIGURED', 'Online payment is not available right now. Please try again later or contact us.', 503);
            }
        }

        try {
            return $this->gateway($gatewayName)->initiate($order, $redirect, [
                // Our own payment page (it opens the bKash popup). Valid a little past the hold.
                'bkash_page' => BkashGateway::pageUrl($redirect, $order->reserved_until->copy()->addMinutes(5)),
            ]);
        } catch (ConnectionException $e) {
            Log::error('Payment gateway unreachable', ['gateway' => $gatewayName, 'error' => $e->getMessage()]);
            throw new ApiException('GATEWAY_UNAVAILABLE', 'The payment service is not responding. Please try again in a minute.', 503);
        }
    }

    /**
     * bKash "Create Payment" for the payment page. Only the newest attempt of a still-payable
     * order may create, and the amount is always the order total stored on the server.
     */
    public function bkashCreate(Payment $payment): array
    {
        $order = DB::transaction(function () use ($payment) {
            $order = Order::query()->withoutGlobalScopes()->whereKey($payment->order_id)->lockForUpdate()->firstOrFail();
            $current = $payment->gateway === 'bkash'
                && $payment->status !== 'validated' && $payment->status !== 'refunded'
                && $payment->tran_id === $order->code.'-'.$order->payment_attempt
                && (int) $payment->amount_paisa === (int) $order->total_paisa;
            if (! $current || $order->status !== OrderStatus::Pending || $order->reserved_until === null || $order->reserved_until->isPast()) {
                throw new ApiException('ORDER_NOT_PAYABLE', 'This order can no longer be paid. Please start again.', 409);
            }

            return $order;
        });

        try {
            return app(BkashGateway::class)->create($order, $payment);
        } catch (ConnectionException $e) {
            Log::error('bKash unreachable', ['error' => $e->getMessage()]);
            throw new ApiException('GATEWAY_UNAVAILABLE', 'bKash is not responding. Please try again in a minute.', 503);
        }
    }

    /**
     * Validate and (if everything matches) issue. Idempotent per gateway reference.
     */
    public function handle(Payment $payment, array $input, string $source, bool $signatureValid = false): Order
    {
        $gateway = $this->gateway($payment->gateway);
        $reference = (string) ($input['val_id'] ?? $input['paymentID'] ?? $input['fake_result'] ?? 'none');
        $key = $payment->gateway.':'.$payment->tran_id.':'.$reference;

        try {
            $event = PaymentEvent::create([
                'gateway' => $payment->gateway,
                'event_type' => $source,
                'payload' => Amount::scrub($input),
                'signature_valid' => $signatureValid,
                'idempotency_key' => $key,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Replay (IPN + redirect, or a repeated callback): already processed.
            return $payment->order()->withoutGlobalScopes()->first();
        }

        $v = $gateway->verify($payment, $input);
        $event->forceFill(['processed_at' => now()])->save();

        $order = Order::query()->withoutGlobalScopes()->findOrFail($payment->order_id);

        if (! $v->paid) {
            // Free the idempotency key: a later re-check of the same reference (e.g. bKash was slow to
            // confirm) must be able to run. Issuing itself is locked and idempotent.
            $event->forceFill(['idempotency_key' => mb_substr($key, 0, 160).':failed:'.$event->id])->save();
            $payment->forceFill(['status' => 'failed', 'raw_response' => array_merge($payment->raw_response ?? [], ['verify' => $v->raw, 'failure' => $v->failure])])->save();
            // A failed bKash attempt keeps the hold, so the buyer can try again until it ends.
            if ($order->status === OrderStatus::Pending && $source === 'return_fail') {
                $this->reservations->cancel($order);
            }

            return $order->refresh();
        }

        $payment->forceFill([
            'status' => 'validated',
            'gateway_txn_id' => $v->gatewayTxnId,
            'val_id' => $v->valId ?? $payment->val_id,
            'raw_response' => array_merge($payment->raw_response ?? [], ['verify' => $v->raw]),
            'validated_at' => now(),
        ])->save();

        // Amount / currency / transaction must match exactly (§15.4).
        $mismatch = match (true) {
            $v->tranId !== $payment->tran_id => 'tran_id',
            $v->currency !== 'BDT' => 'currency',
            $v->amountPaisa !== (int) $order->total_paisa || $v->amountPaisa !== (int) $payment->amount_paisa => 'amount',
            default => null,
        };
        if ($mismatch) {
            return $this->flagForReview($order, "Payment {$mismatch} mismatch", $payment);
        }
        if ($v->hold) {
            return $this->flagForReview($order, 'Gateway risk level 1 (held for review)', $payment);
        }

        return $this->issue($order, $payment, $v);
    }

    public function issue(Order $order, Payment $payment, GatewayVerification $v): Order
    {
        $result = DB::transaction(function () use ($order, $payment, $v) {
            $order = Order::query()->withoutGlobalScopes()->with('items')->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($order->status === OrderStatus::Paid) {
                return ['order' => $order, 'issued' => false];
            }
            if (in_array($order->status, [OrderStatus::Expired, OrderStatus::Cancelled, OrderStatus::Failed], true)) {
                if (! $this->reservations->reReserve($order)) {
                    return ['order' => $order, 'issued' => false, 'refund' => true];
                }
            } elseif ($order->status !== OrderStatus::Pending && $order->status !== OrderStatus::NeedsReview) {
                return ['order' => $order, 'issued' => false];
            }

            $reservedCount = Ticket::query()->withoutGlobalScopes()->where('order_id', $order->id)->where('status', TicketStatus::Reserved->value)->count();
            $expected = (int) $order->items->sum('quantity');
            if ($reservedCount !== $expected) {
                return ['order' => $order, 'issued' => false, 'refund' => true];
            }

            $phone = $order->buyer_phone;
            $this->machine->transitionMany(
                Ticket::query()->withoutGlobalScopes()->where('order_id', $order->id),
                [TicketStatus::Reserved], TicketStatus::Active,
                [
                    'sold_at' => now(), 'sale_method' => 'online', 'reserved_until' => null, 'activated_at' => now(),
                    'holder_name' => $order->buyer_name,
                    'holder_phone' => encrypt($phone, false),
                    'holder_phone_hash' => $order->buyer_phone_hash,
                    'holder_phone_masked' => $order->buyer_phone_masked,
                    'holder_email_masked' => Mask::email($order->buyer_email),
                    'sale_amount_paisa' => DB::raw('(SELECT unit_price_paisa FROM order_items oi WHERE oi.order_id = tickets.order_id AND oi.ticket_type_id = tickets.ticket_type_id LIMIT 1)'),
                ],
            );

            $rule = $this->fees->ruleFor($order->event()->withoutGlobalScopes()->first(), 'online');
            $gatewayFee = $v->gatewayFeePaisa ?? FeeCalculator::gatewayFee($payment->gateway, (int) $order->total_paisa);
            $absorbs = (bool) ($rule['platform_absorbs_gateway_fee'] ?? false);
            $organizerFee = (int) $order->platform_fee_paisa - (int) $order->buyer_fee_paisa;
            $net = (int) $order->subtotal_paisa - (int) $order->discount_paisa - max(0, $organizerFee) - ($absorbs ? 0 : $gatewayFee);

            $order->forceFill([
                'status' => OrderStatus::Paid,
                'paid_at' => now(),
                'gateway_fee_paisa' => $gatewayFee,
                'organizer_net_paisa' => $net,
                'reserved_until' => null,
                'review_reason' => null,
            ])->save();

            Audit::record('order.paid', $order, null, ['code' => $order->code, 'total_paisa' => $order->total_paisa, 'gateway' => $payment->gateway, 'tickets' => $expected]);

            return ['order' => $order, 'issued' => true];
        });

        if (! empty($result['refund'])) {
            return $this->refundUnfulfillable($result['order'], $payment);
        }
        if ($result['issued']) {
            EventAnalytics::bump($result['order']->event_id, 'orders');
            $this->notifier->orderConfirmed($result['order']);
        }

        return $result['order'];
    }

    private function flagForReview(Order $order, string $reason, Payment $payment): Order
    {
        Order::query()->withoutGlobalScopes()->whereKey($order->id)->whereIn('status', [OrderStatus::Pending->value, OrderStatus::Expired->value, OrderStatus::Cancelled->value])
            ->update(['status' => OrderStatus::NeedsReview->value, 'review_reason' => $reason, 'updated_at' => now()]);
        Audit::record('order.needs_review', $order, null, ['reason' => $reason, 'payment_id' => $payment->id]);
        Log::warning('Order flagged for review', ['order' => $order->code, 'reason' => $reason]);
        $this->notifier->alertAdmin('payment_mismatch', ['order' => $order->code, 'reason' => $reason]);

        return $order->refresh();
    }

    /** Paid after expiry and the tickets are gone: refund automatically and tell buyer + admin. */
    private function refundUnfulfillable(Order $order, Payment $payment): Order
    {
        try {
            $ref = $this->gateway($payment->gateway)->refund($payment, (int) $payment->amount_paisa, 'Tickets no longer available (payment after reservation expired)');
            $payment->forceFill(['status' => 'refunded'])->save();
            $order->refunds()->create([
                'ticket_ids' => [], 'amount_paisa' => $payment->amount_paisa, 'reason' => 'Late payment, tickets sold out',
                'status' => 'processed', 'gateway_refund_ref' => $ref, 'processed_at' => now(),
            ]);
            Order::query()->withoutGlobalScopes()->whereKey($order->id)->update(['status' => OrderStatus::Refunded->value, 'updated_at' => now()]);
            Audit::record('order.auto_refund', $order, null, ['reason' => 'late_payment_sold_out', 'ref' => $ref]);
            if ($phone = Phone::e164($order->buyer_phone)) {
                $this->notifier->queue('sms', $phone, 'late_payment_refunded', ['code' => $order->code], $order->locale);
            }
            $this->notifier->alertAdmin('late_payment_refunded', ['order' => $order->code]);
        } catch (\Throwable $e) {
            $this->flagForReview($order, 'Late payment; automatic refund failed: '.$e->getMessage(), $payment);
        }

        return $order->refresh();
    }

    public function fakePayUrl(Payment $payment, string $result): string
    {
        return URL::temporarySignedRoute('dev.fake-pay.complete', now()->addMinutes(15), ['payment' => $payment->id, 'result' => $result]);
    }
}
