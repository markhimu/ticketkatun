<?php

namespace App\Services;

use App\Enums\EventStatus;
use App\Enums\OrderStatus;
use App\Enums\TicketStatus;
use App\Exceptions\ApiException;
use App\Models\Event;
use App\Models\EventAnalytics;
use App\Models\Order;
use App\Models\PromoCode;
use App\Models\Ticket;
use App\Support\Audit;
use App\Support\OrderCode;
use App\Support\Pepper;
use App\Support\Phone;
use Illuminate\Support\Facades\DB;

/**
 * Online inventory (spec §15.1). Correctness relies on MySQL row locks with SKIP LOCKED,
 * so 500 concurrent buyers for 100 tickets sell exactly 100.
 */
final class ReservationService
{
    public function __construct(
        private readonly QuoteService $quotes,
        private readonly TicketStateMachine $machine,
    ) {}

    public function reserve(Event $event, array $items, array $buyer, ?string $promoCode, string $gateway, array $meta = []): Order
    {
        $admin = (bool) ($meta['admin_override'] ?? false);
        if (! $admin && ! $event->isOnSale()) {
            [$code, $msg] = match ($event->status === EventStatus::Published && ! $event->hasEnded() ? $event->salesPhase() : 'off') {
                'upcoming' => ['SALES_NOT_STARTED', 'Ticket sales for this event have not started yet.'],
                'closed' => ['SALES_CLOSED', 'Online ticket sales for this event have closed.'],
                default => ['EVENT_NOT_ON_SALE', 'Tickets for this event are not on sale.'],
            };
            throw new ApiException($code, $msg, 422);
        }
        $phone = Phone::local($buyer['phone'] ?? null);
        if (! $phone) {
            throw new ApiException('INVALID_PHONE', 'Enter a valid Bangladesh mobile number (01XXXXXXXXX).', 422);
        }
        if ($admin && in_array($event->status->value, ['cancelled', 'completed', 'draft'], true)) {
            throw new ApiException('EVENT_NOT_ON_SALE', 'Tickets cannot be booked for a '.$event->status->value.' event.', 422);
        }
        $quote = $this->quotes->quote($event, $items, $promoCode, $admin);
        $qtyTotal = array_sum(array_column($quote['lines'], 'quantity'));
        $phoneHash = Phone::hash($phone);

        $limit = (int) config('ticketkatun.max_tickets_per_phone_per_event');
        $held = Ticket::query()->withoutGlobalScopes()->where('tickets.event_id', $event->id)
            ->join('orders', 'orders.id', '=', 'tickets.order_id')
            ->where('orders.buyer_phone_hash', $phoneHash)
            ->whereIn('tickets.status', [TicketStatus::Reserved->value, TicketStatus::Active->value, TicketStatus::Used->value])
            ->count();
        if (! $admin && $held + $qtyTotal > $limit) {
            throw new ApiException('PHONE_LIMIT', "A phone number can hold at most {$limit} tickets for this event.", 422, ['held' => $held, 'limit' => $limit]);
        }

        $order = DB::transaction(function () use ($event, $quote, $buyer, $phone, $phoneHash, $gateway, $meta) {
            $reservedUntil = now()->addMinutes(config('ticketkatun.reservation_minutes'));
            $picked = [];
            foreach ($quote['lines'] as $line) {
                $ids = DB::table('tickets')
                    ->where('event_id', $event->id)
                    ->where('ticket_type_id', $line['ticket_type_id'])
                    ->where('channel', 'online')
                    ->where('status', TicketStatus::Available->value)
                    ->orderBy('serial')
                    ->limit($line['quantity'])
                    ->lock('FOR UPDATE SKIP LOCKED')
                    ->pluck('id')->all();
                if (count($ids) < $line['quantity']) {
                    throw new ApiException(count($ids) === 0 ? 'SOLD_OUT' : 'NOT_ENOUGH_TICKETS',
                        count($ids) === 0 ? "{$line['name_en']} is sold out." : 'Only '.count($ids)." {$line['name_en']} tickets left.",
                        409, ['ticket_type_id' => $line['ticket_type_id'], 'available' => count($ids)]);
                }
                $picked[] = $ids;
            }

            if ($quote['promo_code_id']) {
                $ok = PromoCode::query()->whereKey($quote['promo_code_id'])
                    ->where(fn ($q) => $q->whereNull('max_uses')->orWhereColumn('used_count', '<', 'max_uses'))
                    ->increment('used_count');
                if (! $ok) {
                    throw new ApiException('INVALID_PROMO', 'This promo code has been fully used.', 422);
                }
            }

            $email = isset($buyer['email']) && $buyer['email'] !== '' ? mb_strtolower(trim($buyer['email'])) : null;
            $order = Order::create([
                'code' => $this->newCode(),
                'event_id' => $event->id,
                'buyer_name' => $buyer['name'],
                'buyer_phone' => $phone,
                'buyer_phone_hash' => $phoneHash,
                'buyer_phone_masked' => Phone::mask($phone),
                'buyer_email' => $email,
                'buyer_email_hash' => $email ? Pepper::hash('email:'.$email) : null,
                'customer_id' => $meta['customer_id'] ?? null,
                'status' => OrderStatus::Pending,
                'subtotal_paisa' => $quote['subtotal_paisa'],
                'buyer_fee_paisa' => $quote['buyer_fee_paisa'],
                'discount_paisa' => $quote['discount_paisa'],
                'total_paisa' => $quote['total_paisa'],
                'platform_fee_paisa' => $quote['platform_fee_paisa'],
                'promo_code_id' => $quote['promo_code_id'],
                'gateway' => $gateway,
                'reserved_until' => $reservedUntil,
                'ip' => $meta['ip'] ?? null,
                'user_agent' => isset($meta['user_agent']) ? mb_substr($meta['user_agent'], 0, 255) : null,
                'locale' => $meta['locale'] ?? 'bn',
            ]);
            foreach ($quote['lines'] as $line) {
                $order->items()->create([
                    'ticket_type_id' => $line['ticket_type_id'], 'quantity' => $line['quantity'], 'unit_price_paisa' => $line['unit_price_paisa'],
                ]);
            }
            $ids = array_merge(...$picked);
            $moved = $this->machine->transitionMany(
                Ticket::query()->withoutGlobalScopes()->whereIn('id', $ids),
                [TicketStatus::Available], TicketStatus::Reserved,
                ['order_id' => $order->id, 'reserved_until' => $reservedUntil],
            );
            if ($moved !== count($ids)) {
                throw new ApiException('RESERVATION_CONFLICT', 'Please try again.', 409);
            }

            return $order;
        });

        EventAnalytics::bump($event->id, 'checkout_starts');

        return $order;
    }

    /** Scheduler: expire unpaid orders and return their tickets to the pool. */
    public function expireStale(): int
    {
        $count = 0;
        Order::query()->withoutGlobalScopes()->where('status', OrderStatus::Pending->value)
            ->where('reserved_until', '<', now())->orderBy('reserved_until')->limit(500)->get()
            ->each(function (Order $order) use (&$count) {
                DB::transaction(function () use ($order, &$count) {
                    $updated = Order::query()->withoutGlobalScopes()->whereKey($order->id)->where('status', OrderStatus::Pending->value)
                        ->update(['status' => OrderStatus::Expired->value, 'updated_at' => now()]);
                    if (! $updated) {
                        return;
                    }
                    $this->release($order);
                    $count++;
                });
            });

        return $count;
    }

    public function release(Order $order): void
    {
        $this->machine->transitionMany(
            Ticket::query()->withoutGlobalScopes()->where('order_id', $order->id),
            [TicketStatus::Reserved], TicketStatus::Available,
            ['order_id' => null, 'reserved_until' => null],
        );
        if ($order->promo_code_id) {
            PromoCode::query()->whereKey($order->promo_code_id)->where('used_count', '>', 0)->decrement('used_count');
        }
    }

    public function cancel(Order $order): void
    {
        DB::transaction(function () use ($order) {
            $updated = Order::query()->withoutGlobalScopes()->whereKey($order->id)->where('status', OrderStatus::Pending->value)
                ->update(['status' => OrderStatus::Cancelled->value, 'updated_at' => now()]);
            if ($updated) {
                $this->release($order);
                Audit::record('order.cancel', $order);
            }
        });
    }

    /**
     * Late payment for an expired order: try to reserve the same quantities of the same
     * ticket types again. Returns false if not enough tickets are left (caller refunds).
     */
    public function reReserve(Order $order): bool
    {
        return DB::transaction(function () use ($order) {
            $all = [];
            foreach ($order->items as $item) {
                $ids = DB::table('tickets')->where('event_id', $order->event_id)->where('ticket_type_id', $item->ticket_type_id)
                    ->where('channel', 'online')->where('status', 'available')->orderBy('serial')->limit($item->quantity)
                    ->lock('FOR UPDATE SKIP LOCKED')->pluck('id')->all();
                if (count($ids) < $item->quantity) {
                    return false;
                }
                $all = array_merge($all, $ids);
            }
            $this->machine->transitionMany(Ticket::query()->withoutGlobalScopes()->whereIn('id', $all), [TicketStatus::Available], TicketStatus::Reserved,
                ['order_id' => $order->id, 'reserved_until' => now()->addMinutes(5)]);

            return true;
        });
    }

    private function newCode(): string
    {
        do {
            $code = OrderCode::random();
        } while (Order::query()->withoutGlobalScopes()->where('code', $code)->exists());

        return $code;
    }
}
