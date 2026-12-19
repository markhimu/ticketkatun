<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken as SanctumToken;

/**
 * @property string $kind customer|panel|device|impersonation
 * @property ?string $impersonator_id
 * @property ?string $device_id
 * @property ?Carbon $password_confirmed_at
 * @property ?Carbon $last_used_at
 * @property ?Carbon $expires_at
 * @property ?string $ip
 * @property ?string $user_agent
 */
class PersonalAccessToken extends SanctumToken
{
    public const KIND_CUSTOMER = 'customer';

    public const KIND_PANEL = 'panel';

    public const KIND_DEVICE = 'device';

    public const KIND_IMPERSONATION = 'impersonation';

    protected $casts = [
        'abilities' => 'json',
        'last_used_at' => 'datetime',
        'expires_at' => 'datetime',
        'password_confirmed_at' => 'datetime',
    ];

    /** @return BelongsTo<ScannerDevice, $this> */
    public function device(): BelongsTo
    {
        return $this->belongsTo(ScannerDevice::class, 'device_id');
    }

    /** @return BelongsTo<User, $this> */
    public function impersonator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'impersonator_id');
    }

    public function isImpersonation(): bool
    {
        return $this->kind === self::KIND_IMPERSONATION;
    }

    /** Idle limit in seconds, or null for none. Checked before Sanctum bumps last_used_at. */
    public function idleLimitSeconds(): ?int
    {
        return match ($this->kind) {
            self::KIND_PANEL => config('ticketkatun.tokens.panel_idle_minutes') * 60,
            self::KIND_IMPERSONATION => 30 * 60,
            self::KIND_CUSTOMER => config('ticketkatun.tokens.customer_idle_days') * 86400,
            default => null,
        };
    }

    public function isIdleExpired(): bool
    {
        $limit = $this->idleLimitSeconds();
        $last = $this->last_used_at ?? $this->created_at;

        return $limit !== null && $last !== null && $last->diffInSeconds(now()) > $limit;
    }
}
