<?php

namespace App\Services\Payments;

final class GatewayVerification
{
    public function __construct(
        public readonly bool $paid,
        public readonly string $tranId,
        public readonly int $amountPaisa,
        public readonly string $currency,
        public readonly ?string $gatewayTxnId = null,
        public readonly ?string $valId = null,
        public readonly bool $hold = false,
        public readonly array $raw = [],
        public readonly ?string $failure = null,
        public readonly ?int $gatewayFeePaisa = null,
    ) {}

    public static function failed(string $tranId, string $reason, array $raw = []): self
    {
        return new self(false, $tranId, 0, 'BDT', raw: $raw, failure: $reason);
    }
}
