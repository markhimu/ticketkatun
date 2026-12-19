<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\PersonalAccessToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** §20.3: sensitive actions need a password confirmation within the last 10 minutes (stored on the token). */
class RequireRecentPassword
{
    public function handle(Request $request, Closure $next): Response
    {
        self::assertFresh($request);

        return $next($request);
    }

    public static function assertFresh(Request $request): void
    {
        $token = $request->user()?->currentAccessToken();
        $at = $token instanceof PersonalAccessToken ? $token->password_confirmed_at : null;
        if (! $at || $at->diffInSeconds(now()) > config('ticketkatun.password_confirm_seconds')) {
            throw new ApiException('PASSWORD_CONFIRMATION_REQUIRED', 'Please re-enter your password to continue.', 423);
        }
    }
}
