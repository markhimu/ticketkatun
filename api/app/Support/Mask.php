<?php

namespace App\Support;

/** Display masks for personal data printed on tickets and shown to staff. */
final class Mask
{
    /** tanvir.ahmed@gmail.com -> tan***med@gmail.com (three stars in the middle of the name part). */
    public static function email(?string $email): ?string
    {
        $email = $email ? trim(mb_strtolower($email)) : '';
        if ($email === '' || ! str_contains($email, '@')) {
            return null;
        }
        [$local, $domain] = explode('@', $email, 2);
        $len = mb_strlen($local);
        $keep = max(1, min(3, intdiv($len - 1, 3)));
        $masked = $len <= 2 * $keep ? mb_substr($local, 0, 1).'***' : mb_substr($local, 0, $keep).'***'.mb_substr($local, -$keep);

        return $masked.'@'.$domain;
    }
}
