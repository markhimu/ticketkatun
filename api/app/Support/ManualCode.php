<?php

namespace App\Support;

use Symfony\Component\Uid\Ulid;

/**
 * §8.4: 8 Crockford base32 chars = first 40 bits of HMAC-SHA256(pepper, ticket_id || token_version).
 * Changes on reissue, so old printouts' manual codes stop working too.
 */
final class ManualCode
{
    public static function for(string $ticketId, int $tokenVersion): string
    {
        $mac = Pepper::raw(Ulid::fromString($ticketId)->toBinary().pack('n', $tokenVersion));

        return Crockford::encodeBits($mac, 40);
    }

    public static function format(string $code): string
    {
        return substr($code, 0, 4).'-'.substr($code, 4, 4);
    }

    public static function matches(string $ticketId, int $tokenVersion, string $input): bool
    {
        return hash_equals(self::for($ticketId, $tokenVersion), Crockford::normalize($input));
    }
}
