<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Event;
use App\Models\PromoCode;
use App\Models\TicketType;
use App\Support\Money;

/** Prices a cart. Server-side only: client totals are never trusted (§20.9 amount tampering). */
final class QuoteService
{
    public function __construct(private readonly FeeCalculator $fees) {}

    /**
     * @param  array<int,array{ticket_type_id:int,quantity:int}>  $items
     */
    public function quote(Event $event, array $items, ?string $promoCode = null, bool $adminOverride = false): array
    {
        $types = TicketType::query()->where('event_id', $event->id)->whereIn('id', array_column($items, 'ticket_type_id'))->get()->keyBy('id');
        $rule = $this->fees->ruleFor($event, 'online');

        $lines = [];
        $subtotal = $buyerFee = $platformFee = $organizerFee = 0;
        $seen = [];
        foreach ($items as $item) {
            $qty = (int) $item['quantity'];
            if ($qty <= 0) {
                continue;
            }
            $type = $types[$item['ticket_type_id']] ?? null;
            if (! $type || isset($seen[$type->id])) {
                throw new ApiException('INVALID_TICKET_TYPE', 'Invalid ticket selection.', 422);
            }
            $seen[$type->id] = true;
            if (! $adminOverride && ! $type->isOnSaleNow()) {
                throw new ApiException('NOT_ON_SALE', "{$type->name_en} is not on sale right now.", 422);
            }
            if (! $adminOverride && ($qty < $type->min_per_order || $qty > $type->max_per_order)) {
                throw new ApiException('QUANTITY_LIMIT', "Choose {$type->min_per_order}–{$type->max_per_order} tickets of {$type->name_en}.", 422, ['ticket_type_id' => $type->id]);
            }
            $fee = FeeCalculator::calculate($rule, (int) $type->price_paisa, $qty);
            $lineTotal = (int) $type->price_paisa * $qty;
            $subtotal += $lineTotal;
            $buyerFee += $fee->buyerFee;
            $platformFee += $fee->totalFee;
            $organizerFee += $fee->organizerFee;
            $lines[] = [
                'ticket_type_id' => $type->id, 'name_bn' => $type->name_bn, 'name_en' => $type->name_en,
                'quantity' => $qty, 'unit_price_paisa' => (int) $type->price_paisa, 'line_total_paisa' => $lineTotal,
            ];
        }
        if (! $lines) {
            throw new ApiException('EMPTY_CART', 'Select at least one ticket.', 422);
        }

        $promo = null;
        $discount = 0;
        if ($promoCode) {
            $promo = PromoCode::query()->where('event_id', $event->id)->where('code', strtoupper(trim($promoCode)))->first();
            if (! $promo || ! $promo->isUsable()) {
                throw new ApiException('INVALID_PROMO', 'This promo code is not valid.', 422);
            }
            $discount = $promo->discountFor($subtotal);
        }
        $total = $subtotal - $discount + $buyerFee;

        return [
            'lines' => $lines,
            'subtotal_paisa' => $subtotal,
            'discount_paisa' => $discount,
            'buyer_fee_paisa' => $buyerFee,
            'total_paisa' => $total,
            'platform_fee_paisa' => $platformFee,
            'organizer_fee_paisa' => $organizerFee,
            'promo_code_id' => $promo?->id,
            'fee_rule' => $rule ? ['type' => $rule['type'], 'payer' => $rule['payer']] : null,
            'platform_absorbs_gateway_fee' => (bool) ($rule['platform_absorbs_gateway_fee'] ?? false),
            'formatted' => [
                'subtotal' => Money::format($subtotal), 'discount' => Money::format($discount),
                'service_fee' => Money::format($buyerFee), 'total' => Money::format($total),
            ],
        ];
    }
}
