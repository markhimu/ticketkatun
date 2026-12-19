<?php

namespace App\Support;

final class Base64Url
{
    public static function encode(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function decode(string $s): ?string
    {
        if ($s === '' || ! preg_match('/^[A-Za-z0-9_-]+$/', $s)) {
            return null;
        }
        $padded = strtr($s, '-_', '+/');
        $padded .= str_repeat('=', (4 - strlen($padded) % 4) % 4);
        $out = base64_decode($padded, true);

        return $out === false ? null : $out;
    }
}
