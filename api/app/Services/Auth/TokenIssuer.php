<?php

namespace App\Services\Auth;

use App\Models\Account;
use App\Models\Admin;
use App\Models\Customer;
use App\Models\PersonalAccessToken;
use App\Support\Audit;
use Illuminate\Http\Request;

/**
 * Issues browser-session tokens. The JSON field `auth` is consumed by the Nuxt BFF, which moves the
 * token into an HttpOnly cookie and strips it from the body the browser sees. API clients (mobile)
 * read it directly.
 */
final class TokenIssuer
{
    /** Admins and organizer-side accounts get short panel sessions; customers get long ones. */
    public static function isPanelUser(Account $account): bool
    {
        return ! $account instanceof Customer;
    }

    /** @return array{token: string, expires_at: string, kind: string} */
    public function issue(Account $user, Request $request, string $method, ?Admin $impersonator = null): array
    {
        if ($impersonator) {
            $kind = PersonalAccessToken::KIND_IMPERSONATION;
            $expires = now()->addMinutes(config('ticketkatun.tokens.impersonation_minutes'));
        } elseif (self::isPanelUser($user)) {
            $kind = PersonalAccessToken::KIND_PANEL;
            $expires = now()->addHours(config('ticketkatun.tokens.panel_hours'));
        } else {
            $kind = PersonalAccessToken::KIND_CUSTOMER;
            $expires = now()->addDays(config('ticketkatun.tokens.customer_days'));
        }
        $new = $user->createToken($kind.':'.$method, ['*'], $expires);
        $new->accessToken->forceFill([
            'kind' => $kind,
            'impersonator_id' => $impersonator?->id,
            // A fresh login is a fresh authentication; impersonation must re-confirm as the admin.
            'password_confirmed_at' => $impersonator ? null : now(),
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
        ])->save();

        if (! $impersonator) {
            $user->forceFill(['last_login_at' => now(), 'last_login_ip' => $request->ip()])->save();
            Audit::record('auth.login', $user, null, ['method' => $method, 'kind' => $kind]);
        }

        return ['token' => $new->plainTextToken, 'expires_at' => $expires->toIso8601String(), 'kind' => $kind];
    }
}
