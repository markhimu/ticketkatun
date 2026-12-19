<?php

namespace App\Services;

use App\Models\CommissionRule;
use App\Models\Event;

/**
 * Pure fee maths (spec §13). Rule values: percent in basis points, flat in paisa.
 * Buyer-facing amounts are rounded half-up to whole taka.
 */
final class FeeCalculator
{
    /**
     * @param  array{type:string,value:int,payer:string,split_buyer_percent?:?int,min_fee_paisa?:?int,max_fee_paisa?:?int}|null  $rule
     */
    public static function calculate(?array $rule, int $unitPricePaisa, int $quantity): FeeBreakdown
    {
        // Free tickets never carry a fee (no minimum fee either).
        if (empty($rule['type']) || $quantity <= 0 || $unitPricePaisa <= 0) {
            return FeeBreakdown::zero();
        }
        $raw = match ($rule['type']) {
            'percent' => $unitPricePaisa * $quantity * $rule['value'] / 10000,
            'flat_per_ticket' => $rule['value'] * $quantity,
            default => 0, // flat_per_event is invoiced once to the organizer, never per order
        };
        if ($raw <= 0 && empty($rule['min_fee_paisa'])) {
            return FeeBreakdown::zero();
        }
        if (! empty($rule['min_fee_paisa'])) {
            $raw = max($raw, $rule['min_fee_paisa']);
        }
        if (! empty($rule['max_fee_paisa'])) {
            $raw = min($raw, $rule['max_fee_paisa']);
        }

        $buyerShare = match ($rule['payer']) {
            'buyer' => 100,
            'organizer' => 0,
            'split' => max(0, min(100, (int) ($rule['split_buyer_percent'] ?? 50))),
            default => 100,
        };

        $total = (int) round($raw);
        $buyer = $buyerShare === 0 ? 0 : self::roundHalfUpTaka($raw * $buyerShare / 100);
        $organizer = $buyerShare === 100 ? 0 : max(0, $total - $buyer);
        if ($buyerShare === 100) {
            $total = $buyer;
        } else {
            $total = $buyer + $organizer;
        }

        return new FeeBreakdown($total, $buyer, $organizer);
    }

    public static function roundHalfUpTaka(float|int $paisa): int
    {
        return (int) (floor(($paisa + 50) / 100) * 100);
    }

    /** Most specific active rule wins: event > organization > global. */
    public function ruleFor(Event $event, string $channel): ?array
    {
        $now = now();
        $candidates = CommissionRule::query()
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('scope', 'event')->where('scope_id', $event->id))
                ->orWhere(fn ($w) => $w->where('scope', 'organization')->where('scope_id', $event->organization_id))
                ->orWhere('scope', 'global'))
            ->whereIn('applies_to', [$channel, 'all'])
            ->where(fn ($q) => $q->whereNull('valid_from')->orWhere('valid_from', '<=', $now))
            ->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', $now))
            ->get();

        $rank = ['event' => 3, 'organization' => 2, 'global' => 1];
        $best = $candidates->sortByDesc(fn ($r) => $rank[$r->scope] * 10 + ($r->applies_to === $channel ? 1 : 0))->first();

        return $best?->only(['id', 'type', 'value', 'payer', 'split_buyer_percent', 'min_fee_paisa', 'max_fee_paisa', 'platform_absorbs_gateway_fee', 'basis']);
    }

    public static function gatewayFee(string $gateway, int $amountPaisa): int
    {
        $bps = (int) (config("ticketkatun.payments.gateway_fee_bps.$gateway") ?? 0);

        return (int) round($amountPaisa * $bps / 10000);
    }
}
