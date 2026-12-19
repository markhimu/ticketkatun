<?php

namespace App\Support;

final class Money
{
    public static function format(int $paisa): string
    {
        $taka = intdiv($paisa, 100);
        $rest = $paisa % 100;

        return '৳'.number_format($taka).($rest ? '.'.str_pad((string) $rest, 2, '0', STR_PAD_LEFT) : '');
    }

    public static function present(int $paisa): array
    {
        return ['paisa' => $paisa, 'formatted' => self::format($paisa)];
    }

    /** Round half-up to whole taka (100 paisa). */
    public static function roundTaka(int|float $paisa): int
    {
        return (int) (floor(($paisa + 50) / 100) * 100);
    }
}
