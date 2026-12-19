<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Account;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Refund;
use App\Models\Settlement;
use App\Models\Ticket;
use App\Support\Audit;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/** §13: settlement per event after event end + hold days; offline fees as an invoice. */
final class SettlementService
{
    public function __construct(private readonly FeeCalculator $fees, private readonly Notifier $notifier) {}

    public function offlineInvoiceAmount(Event $event): array
    {
        $rule = $this->fees->ruleFor($event, 'offline');
        if (! $rule || $rule['type'] === 'percent' && ! $rule['value']) {
            return [0, []];
        }
        $basis = $rule['basis'] ?? 'activated';
        $q = Ticket::query()->withoutGlobalScopes()->where('event_id', $event->id)->where('channel', 'offline');
        $count = $basis === 'generated' ? (clone $q)->where('status', '!=', 'void')->count() : (clone $q)->whereIn('status', ['active', 'used'])->whereNotNull('activated_at')->count();
        $amount = match ($rule['type']) {
            'flat_per_ticket' => $rule['value'] * $count,
            'flat_per_event' => $rule['value'],
            'percent' => (int) round((int) (clone $q)->whereIn('status', ['active', 'used'])->sum('sale_amount_paisa') * $rule['value'] / 10000),
            default => 0,
        };
        if (! empty($rule['min_fee_paisa'])) {
            $amount = max($amount, $rule['min_fee_paisa']);
        }
        if (! empty($rule['max_fee_paisa'])) {
            $amount = min($amount, $rule['max_fee_paisa']);
        }

        return [$amount, [['description' => "Offline ticket fee ({$rule['type']}, basis {$basis}, {$count} tickets)", 'amount_paisa' => $amount]]];
    }

    /**
     * Processed refunds the organizer bears. A full refund also returns the customer's service fee,
     * which TicketKatun kept, so that part is not taken from the organizer.
     */
    public static function organizerRefunds(string $eventId): int
    {
        return (int) DB::table('refunds')->join('orders', 'orders.id', '=', 'refunds.order_id')
            ->where('orders.event_id', $eventId)->where('refunds.status', 'processed')
            ->sum(DB::raw('CASE WHEN refunds.amount_paisa >= orders.total_paisa THEN GREATEST(refunds.amount_paisa - orders.buyer_fee_paisa, 0) ELSE refunds.amount_paisa END'));
    }

    /** @return array{collected: int, due: int, complimentary: int, tickets: int} offline money for one event */
    public static function offlineMoney(string $eventId): array
    {
        $q = DB::table('tickets')->where('event_id', $eventId)->where('channel', 'offline')->whereIn('status', ['active', 'used'])->whereNotNull('sold_at');

        return [
            'collected' => (int) (clone $q)->where(fn ($w) => $w->whereNull('payment_status')->orWhere('payment_status', 'paid'))->sum('sale_amount_paisa'),
            'due' => (int) (clone $q)->where('payment_status', 'unpaid')->sum('sale_amount_paisa'),
            'complimentary' => (int) (clone $q)->where('payment_status', 'complimentary')->count(),
            'tickets' => (int) (clone $q)->count(),
        ];
    }

    public function generate(Event $event, bool $force = false): Settlement
    {
        $end = $event->ends_at ?? $event->starts_at->copy()->addHours(6);
        if (! $force && $end->copy()->addDays(config('ticketkatun.settlement_hold_days'))->isFuture()) {
            throw new ApiException('TOO_EARLY', 'Settlement is available '.config('ticketkatun.settlement_hold_days').' days after the event ends.', 422);
        }
        if (Settlement::query()->withoutGlobalScopes()->where('event_id', $event->id)->whereIn('status', ['approved', 'paid'])->exists()) {
            throw new ApiException('ALREADY_SETTLED', 'This event already has an approved settlement.', 409);
        }

        return DB::transaction(function () use ($event) {
            $orders = Order::query()->withoutGlobalScopes()->where('event_id', $event->id)->whereIn('status', ['paid', 'partially_refunded', 'refunded']);
            $gross = (int) (clone $orders)->sum(DB::raw('subtotal_paisa - discount_paisa'));
            $platformFee = (int) (clone $orders)->sum('platform_fee_paisa');
            $gatewayFee = (int) (clone $orders)->sum('gateway_fee_paisa');
            $net = (int) (clone $orders)->sum('organizer_net_paisa');
            $refunds = self::organizerRefunds($event->id);

            [$offlineFee, $lines] = $this->offlineInvoiceAmount($event);
            if ($offlineFee > 0 && ! Invoice::query()->withoutGlobalScopes()->where('event_id', $event->id)->exists()) {
                Invoice::create(['organization_id' => $event->organization_id, 'event_id' => $event->id, 'amount_paisa' => $offlineFee, 'lines' => $lines, 'status' => 'issued', 'due_at' => now()->addDays(14)]);
            }

            Settlement::query()->withoutGlobalScopes()->where('event_id', $event->id)->where('status', 'draft')->delete();
            $s = Settlement::create([
                'event_id' => $event->id, 'organization_id' => $event->organization_id,
                'period_from' => $event->created_at, 'period_to' => now(),
                'gross_online_paisa' => $gross, 'platform_fee_paisa' => $platformFee, 'gateway_fee_paisa' => $gatewayFee,
                'refunds_paisa' => $refunds, 'offline_fee_invoiced_paisa' => $offlineFee,
                'net_payable_paisa' => $net - $refunds - $offlineFee, 'status' => 'draft',
            ]);
            Audit::record('settlement.generate', $s, null, $s->only(['gross_online_paisa', 'net_payable_paisa']), $event->organization_id);

            return $s;
        });
    }

    public function approve(Settlement $s, Account $by): Settlement
    {
        $s->forceFill(['status' => 'approved', 'approved_by' => $by->id])->save();
        Audit::record('settlement.approve', $s, null, ['net_payable_paisa' => $s->net_payable_paisa], $s->organization_id);

        return $s;
    }

    public function markPaid(Settlement $s, string $reference, Account $by): Settlement
    {
        if ($s->status !== 'approved') {
            throw new ApiException('NOT_APPROVED', 'Approve the settlement first.', 422);
        }
        $s->forceFill(['status' => 'paid', 'paid_at' => now(), 'payout_reference' => $reference])->save();
        Invoice::query()->withoutGlobalScopes()->where('event_id', $s->event_id)->where('status', 'issued')->update(['status' => 'paid', 'paid_at' => now()]);
        Audit::record('settlement.paid', $s, null, ['reference' => $reference], $s->organization_id);
        $event = Event::query()->withoutGlobalScopes()->find($s->event_id);
        $this->notifier->notifyOwners($s->organization_id, 'settlement_paid', ['event' => $event?->title_en, 'ref' => $reference, 'amount' => Money::format((int) $s->net_payable_paisa)]);

        return $s;
    }
}
