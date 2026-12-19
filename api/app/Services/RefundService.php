<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\TicketStatus;
use App\Exceptions\ApiException;
use App\Models\Account;
use App\Models\Order;
use App\Models\Refund;
use App\Models\Ticket;
use App\Services\Payments\PaymentService;
use App\Support\Audit;
use App\Support\Money;
use App\Support\Phone;
use Illuminate\Support\Facades\DB;

/** Spec §15.5: request → approve/execute. Refunded tickets become void immediately. */
final class RefundService
{
    public function __construct(
        private readonly TicketStateMachine $machine,
        private readonly PaymentService $payments,
        private readonly Notifier $notifier,
    ) {}

    public function request(Order $order, array $ticketIds, string $reason, Account $by): Refund
    {
        if (! in_array($order->status, [OrderStatus::Paid, OrderStatus::PartiallyRefunded], true)) {
            throw new ApiException('NOT_REFUNDABLE', 'Only paid orders can be refunded.', 422);
        }
        $open = $order->refunds()->whereIn('status', ['requested', 'approved', 'processed'])->get();
        // A ticket already in an open or processed refund cannot be refunded twice.
        $alreadyAsked = $open->pluck('ticket_ids')->flatten()->filter()->all();
        $tickets = Ticket::query()->withoutGlobalScopes()->where('order_id', $order->id)
            ->when($ticketIds, fn ($q) => $q->whereIn('id', $ticketIds))
            ->whereNotIn('id', $alreadyAsked ?: ['-'])
            ->where('status', TicketStatus::Active->value)->get();
        if ($tickets->isEmpty()) {
            throw new ApiException('NOTHING_TO_REFUND', 'No refundable (unused, active) tickets selected.', 422);
        }
        $subtotal = (int) $order->subtotal_paisa;
        // Partial refund: ticket prices with the order's promo discount spread pro rata (what was really paid).
        $amount = $subtotal > 0 ? intdiv((int) $tickets->sum('sale_amount_paisa') * max(0, $subtotal - (int) $order->discount_paisa), $subtotal) : 0;
        if ($open->isEmpty() && $tickets->count() === $order->tickets()->withoutGlobalScopes()->count()) {
            $amount = (int) $order->total_paisa; // full refund includes the service fee
        }
        // Never more than what is left of the order total.
        $amount = min($amount, max(0, (int) $order->total_paisa - (int) $open->sum('amount_paisa')));
        $refund = $order->refunds()->create([
            'ticket_ids' => $tickets->pluck('id')->all(), 'amount_paisa' => $amount, 'reason' => $reason,
            'status' => 'requested', 'requested_by' => $by->id,
        ]);
        Audit::record('refund.request', $refund, null, ['order' => $order->code, 'amount_paisa' => $amount, 'tickets' => $tickets->count()]);

        return $refund;
    }

    /** Finance / super admin. $manualReference for refunds paid outside the gateway. */
    public function execute(Refund $refund, Account $by, ?string $manualReference = null): Refund
    {
        if ($refund->status !== 'requested' && $refund->status !== 'approved') {
            throw new ApiException('REFUND_STATE', 'This refund was already handled.', 409);
        }
        $order = Order::query()->withoutGlobalScopes()->findOrFail($refund->order_id);
        $payment = $order->payments()->where('status', 'validated')->latest('id')->first();

        // Void first: a ticket being refunded must not be able to enter.
        DB::transaction(function () use ($refund, $by, $order) {
            $this->machine->void(Ticket::query()->withoutGlobalScopes()->whereIn('id', $refund->ticket_ids), 'Refunded', $by->id);
            $remaining = Ticket::query()->withoutGlobalScopes()->where('order_id', $order->id)->whereIn('status', ['active', 'used'])->count();
            $order->forceFill(['status' => $remaining === 0 ? OrderStatus::Refunded : OrderStatus::PartiallyRefunded])->save();
        });

        $ref = $manualReference;
        if (! $ref) {
            if (! $payment) {
                throw new ApiException('NO_PAYMENT', 'No validated payment found; enter a manual reference.', 422);
            }
            $ref = $this->payments->gateway($payment->gateway)->refund($payment, (int) $refund->amount_paisa, $refund->reason);
        }
        $refund->forceFill(['status' => 'processed', 'approved_by' => $by->id, 'gateway_refund_ref' => $ref, 'processed_at' => now()])->save();
        Audit::record('refund.execute', $refund, null, ['order' => $order->code, 'ref' => $ref, 'manual' => (bool) $manualReference]);

        if ($phone = Phone::e164($order->buyer_phone)) {
            $this->notifier->queue('sms', $phone, 'refund_processed', ['code' => $order->code, 'amount' => Money::format((int) $refund->amount_paisa)], $order->locale);
        }
        if ($order->buyer_email) {
            $this->notifier->queue('email', $order->buyer_email, 'refund_processed', ['code' => $order->code, 'amount' => Money::format((int) $refund->amount_paisa)], $order->locale);
        }

        return $refund->refresh();
    }
}
