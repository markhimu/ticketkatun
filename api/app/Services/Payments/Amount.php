<?php

namespace App\Services\Payments;

final class Amount
{
    /** "1500.00" → 150000 paisa, exact (no float maths). */
    public static function toPaisa(string|int|float|null $taka): int
    {
        $s = trim((string) $taka);
        if (! preg_match('/^\d+(?:\.\d{1,2})?$/', $s)) {
            return -1;
        }
        [$int, $frac] = array_pad(explode('.', $s, 2), 2, '0');

        return ((int) $int) * 100 + (int) str_pad(substr($frac, 0, 2), 2, '0');
    }

    public static function toTaka(int $paisa): string
    {
        return intdiv($paisa, 100).'.'.str_pad((string) ($paisa % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Strip secrets before storing a gateway response. */
    public static function scrub(array $raw): array
    {
        foreach ($raw as $k => $v) {
            if (is_string($k) && preg_match('/pass|secret|token|key|sign|app_key|authorization/i', $k)) {
                $raw[$k] = '[stripped]';
            } elseif (is_array($v)) {
                $raw[$k] = self::scrub($v);
            }
        }

        return $raw;
    }
}
