<?php

namespace App\Services;

final class FeeBreakdown
{
    public function __construct(
        public readonly int $totalFee,      // platform fee for this line, paisa
        public readonly int $buyerFee,      // added to checkout total
        public readonly int $organizerFee,  // deducted from organizer net
    ) {}

    public static function zero(): self
    {
        return new self(0, 0, 0);
    }

    public function toArray(): array
    {
        return ['total_fee_paisa' => $this->totalFee, 'buyer_fee_paisa' => $this->buyerFee, 'organizer_fee_paisa' => $this->organizerFee];
    }
}
