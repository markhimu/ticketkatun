<?php

namespace App\Support;

use App\Exceptions\ApiException;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Cloudflare Turnstile server-side check (§20.7). No-op when TURNSTILE_ENABLED=false (local/tests). */
final class Turnstile
{
    public static function enabled(): bool
    {
        return (bool) config('ticketkatun.turnstile.enabled');
    }

    public static function assert(?string $token, ?string $ip): void
    {
        if (! self::enabled()) {
            return;
        }
        if (! $token) {
            throw new ApiException('TURNSTILE_REQUIRED', 'Please complete the security check.', 422);
        }
        try {
            $ok = Http::asForm()->timeout(10)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'secret' => config('ticketkatun.turnstile.secret'), 'response' => $token, 'remoteip' => $ip,
            ])->json('success') === true;
        } catch (Throwable) {
            $ok = false;
        }
        if (! $ok) {
            throw new ApiException('TURNSTILE_FAILED', 'Security check failed. Please try again.', 422);
        }
    }
}
