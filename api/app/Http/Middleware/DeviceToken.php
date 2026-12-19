<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\PersonalAccessToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate / seller endpoints: require a device-bound bearer token with the given ability, on a
 * device that is not revoked. Usage: device:scan:check
 */
class DeviceToken
{
    public function handle(Request $request, Closure $next, string $ability): Response
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();
        if (! $token instanceof PersonalAccessToken || ! $token->device_id) {
            throw new ApiException('DEVICE_TOKEN_REQUIRED', 'Log in on a registered scanner device.', 401);
        }
        $device = $token->device;
        if (! $device || $device->isRevoked()) {
            throw new ApiException('DEVICE_REVOKED', 'Device revoked', 401);
        }
        if (! $token->can($ability)) {
            throw ApiException::forbidden('This device is not allowed to do that.');
        }
        if (! $user->isUsable()) {
            throw new ApiException('ACCOUNT_DISABLED', 'This account is disabled.', 401);
        }
        if (! $device->last_seen_at || $device->last_seen_at->lt(now()->subMinute())) {
            $device->forceFill(['last_seen_at' => now(), 'last_ip' => $request->ip()])->save();
        }
        $request->attributes->set('device', $device);

        return $next($request);
    }
}
