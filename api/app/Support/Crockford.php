<?php

namespace App\Support;

final class Crockford
{
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    /** Encode the first $bits bits of $bin (multiple of 5). */
    public static function encodeBits(string $bin, int $bits): string
    {
        $out = '';
        $buffer = 0;
        $bufferBits = 0;
        $consumed = 0;
        $len = strlen($bin);
        for ($i = 0; $i < $len && $consumed < $bits; $i++) {
            $buffer = ($buffer << 8) | ord($bin[$i]);
            $bufferBits += 8;
            while ($bufferBits >= 5 && $consumed < $bits) {
                $bufferBits -= 5;
                $out .= self::ALPHABET[($buffer >> $bufferBits) & 0x1F];
                $consumed += 5;
            }
            $buffer &= (1 << $bufferBits) - 1;
        }

        return $out;
    }

    /** Normalise user input: uppercase, drop separators, map look-alikes (I/L→1, O→0). */
    public static function normalize(string $input): string
    {
        $s = strtoupper(preg_replace('/[\s\-]/', '', $input) ?? '');

        return strtr($s, ['I' => '1', 'L' => '1', 'O' => '0', 'U' => 'V']);
    }
}
