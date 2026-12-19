<?php

namespace App\Support;

use RuntimeException;

/** HMAC-SHA256 with the application pepper (lookup hashes, manual codes, ip hashes). */
final class Pepper
{
    public static function key(): string
    {
        $pepper = (string) config('ticketkatun.pepper');
        if ($pepper === '') {
            throw new RuntimeException('TK_PEPPER is not configured.');
        }

        return $pepper;
    }

    public static function hash(string $value): string
    {
        return hash_hmac('sha256', $value, self::key());
    }

    public static function raw(string $value): string
    {
        return hash_hmac('sha256', $value, self::key(), true);
    }
}
