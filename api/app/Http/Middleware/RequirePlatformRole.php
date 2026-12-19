<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\Admin;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** `platform` (any admin) or `platform:super_admin`. Admin accounts only, 2FA on, optional IP allowlist. */
class RequirePlatformRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $admin = $request->user();
        if (! $admin instanceof Admin) {
            throw ApiException::forbidden();
        }
        if ($roles && ! in_array($admin->role->value, $roles, true)) {
            throw ApiException::forbidden('Only a super admin can do this.');
        }
        if (! $admin->hasTwoFactorEnabled()) {
            throw new ApiException('TWO_FACTOR_REQUIRED', 'Set up two-factor authentication to use the admin panel.', 403);
        }
        $allow = config('ticketkatun.admin_ip_allowlist');
        if ($allow && ! in_array($request->ip(), $allow, true)) {
            throw ApiException::forbidden('Admin access is not allowed from this network.');
        }

        return $next($request);
    }
}
