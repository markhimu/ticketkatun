<?php

namespace App\Support;

final class ParsedToken
{
    public function __construct(
        public readonly int $format,
        public readonly int $keyId,
        public readonly string $ticketId,
        public readonly string $eventShortId,
        public readonly int $tokenVersion,
    ) {}
}
