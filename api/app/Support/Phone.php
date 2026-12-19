<?php

namespace App\Support;

/** Bangladesh mobile numbers: validation, E.164 normalisation, masking, lookup hash. */
final class Phone
{
    public const LOCAL_REGEX = '/^01[3-9]\d{8}$/';

    /** Returns the 11-digit local form (01XXXXXXXXX) or null if invalid. */
    public static function local(?string $input): ?string
    {
        if ($input === null) {
            return null;
        }
        $digits = preg_replace('/\D+/', '', $input) ?? '';
        if (str_starts_with($digits, '880')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '88') && strlen($digits) === 13) {
            $digits = substr($digits, 2);
        }

        return preg_match(self::LOCAL_REGEX, $digits) ? $digits : null;
    }

    public static function isValid(?string $input): bool
    {
        return self::local($input) !== null;
    }

    public static function e164(string $input): ?string
    {
        $local = self::local($input);

        return $local ? '+88'.$local : null;
    }

    /** First 3 + last 4 digits of the 11-digit local number: 017****5678. */
    public static function mask(?string $input): ?string
    {
        $local = self::local($input);
        if (! $local) {
            return null;
        }

        // First 3 and last 3 digits (019*****001): the 5 hidden digits are what gate staff ask for.
        return substr($local, 0, 3).'*****'.substr($local, -3);
    }

    public static function hash(string $input): ?string
    {
        $e164 = self::e164($input);

        return $e164 ? Pepper::hash('phone:'.$e164) : null;
    }

    /** Pretty display for a business phone: 01711-223344. */
    public static function display(?string $input): ?string
    {
        $local = self::local($input);

        return $local ? substr($local, 0, 5).'-'.substr($local, 5) : null;
    }
}
