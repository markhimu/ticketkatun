<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Account;
use App\Models\FraudFlag;
use App\Models\LoginAttempt;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Support\Pepper;
use App\Support\Turnstile;
use Illuminate\Support\Facades\RateLimiter;

/** §12.1 / §18: 5 failures per 15 min per account and per IP; lockout notifies the organizer. */
final class LoginGuard
{
    public const MAX = 5;

    public const DECAY = 900;

    public function __construct(private readonly Notifier $notifier) {}

    private function keys(string $identifier, string $ip): array
    {
        return ['lf:a:'.Pepper::hash('login:'.mb_strtolower($identifier)), 'lf:i:'.$ip];
    }

    public function assertNotLocked(string $identifier, string $ip, ?string $turnstile): void
    {
        foreach ($this->keys($identifier, $ip) as $key) {
            if (RateLimiter::tooManyAttempts($key, self::MAX)) {
                throw new ApiException('LOGIN_LOCKED', 'Too many failed attempts. Try again in 15 minutes.', 429, ['retry_after' => RateLimiter::availableIn($key)]);
            }
        }
        // Turnstile after 2 failures (§20.7).
        [$acct] = $this->keys($identifier, $ip);
        if (RateLimiter::attempts($acct) >= 2) {
            Turnstile::assert($turnstile, $ip);
        }
    }

    public function failed(string $identifier, string $ip, ?Account $user): void
    {
        [$acct, $ipKey] = $this->keys($identifier, $ip);
        RateLimiter::hit($acct, self::DECAY);
        RateLimiter::hit($ipKey, self::DECAY);
        LoginAttempt::create(['identifier_hash' => Pepper::hash('login:'.mb_strtolower($identifier)), 'ip' => $ip, 'success' => false]);

        if (RateLimiter::attempts($acct) === self::MAX && $user) {
            FraudFlag::raise(null, 'login_lockout', 'Login lockout for '.$user->name, null, ['user_id' => $user->id]);
            if (! $user instanceof User) {
                return;
            }
            $orgIds = OrganizationMember::query()->withoutGlobalScopes()->where('user_id', $user->id)
                ->whereIn('role', ['seller', 'gate_staff'])->pluck('organization_id');
            foreach ($orgIds as $orgId) {
                $this->notifier->notifyOwners($orgId, 'login_lockout', ['who' => $user->name]);
            }
        }
    }

    public function succeeded(string $identifier, string $ip): void
    {
        [$acct] = $this->keys($identifier, $ip);
        RateLimiter::clear($acct);
        LoginAttempt::create(['identifier_hash' => Pepper::hash('login:'.mb_strtolower($identifier)), 'ip' => $ip, 'success' => true]);
    }
}
