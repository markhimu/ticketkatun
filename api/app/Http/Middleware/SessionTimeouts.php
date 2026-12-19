<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\PersonalAccessToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Token sessions: absolute lifetime is the token's expires_at (panel 12 h, customer 30 d,
 * impersonation 60 min); idle limits are enforced in AppServiceProvider before Sanctum bumps
 * last_used_at. This middleware rejects disabled accounts and, with "panel", customer tokens.
 *
 * Usage: session.timeouts | session.timeouts:panel
 */
class SessionTimeouts
{
    public function handle(Request $request, Closure $next, ?string $need = null): Response
    {
        $user = $request->user();
        if ($user && ! $user->isUsable()) {
            $user->currentAccessToken()?->delete();
            throw new ApiException('ACCOUNT_DISABLED', 'This account is disabled.', 403);
        }
        $token = $user?->currentAccessToken();
        if ($token instanceof PersonalAccessToken && ($token->kind === PersonalAccessToken::KIND_DEVICE || $token->device_id) && $need !== 'device') {
            throw new ApiException('UNAUTHENTICATED', 'Please log in on the website.', 401);
        }
        if ($need === 'panel' && $token instanceof PersonalAccessToken && $token->kind === PersonalAccessToken::KIND_CUSTOMER) {
            // Panel rights were granted after this (30-day) customer session began: start a 12-hour panel session.
            throw new ApiException('REAUTH_REQUIRED', 'Please log in again to open the dashboard.', 401);
        }

        return $next($request);
    }
}
