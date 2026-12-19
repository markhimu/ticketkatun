<?php

namespace App\Support;

/**
 * Order numbers: 6 characters, upper-case letters and digits mixed (at least one of each),
 * no look-alikes (0/O, 1/I/L). Lookups are case-insensitive via normalize().
 */
final class OrderCode
{
    public const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public const LETTERS = 'ABCDEFGHJKMNPQRSTUVWXYZ';

    public const DIGITS = '23456789';

    public static function random(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (! self::isMixed($code));

        return $code;
    }

    public static function isMixed(string $code): bool
    {
        return strpbrk($code, self::LETTERS) !== false && strpbrk($code, self::DIGITS) !== false;
    }

    /** Upper-case, strip spaces/dashes and a legacy "TK-" prefix; maps O→0 is NOT done (0 is never issued). */
    public static function normalize(?string $input): string
    {
        $s = strtoupper(preg_replace('/[\s\-]+/', '', (string) $input) ?? '');

        return str_starts_with($s, 'TK') && strlen($s) > 8 ? substr($s, 2) : $s;
    }
}
