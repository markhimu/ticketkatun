<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * Behaviour shared by the three account tables (admins, users, customers). Each subclass is its own
 * table, its own login portal and its own token type; nothing here grants cross-table rights.
 *
 * @property string $id
 * @property string $name
 * @property ?string $email
 * @property ?string $phone
 * @property ?string $password
 * @property string $locale
 * @property ?string $two_factor_secret
 * @property ?Carbon $two_factor_confirmed_at
 * @property bool $is_active
 * @property ?Carbon $disabled_after
 * @property ?Carbon $last_login_at
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
abstract class Account extends Authenticatable
{
    use HasApiTokens, HasUlids, Notifiable;

    /** admin | user | customer: the morph alias, also used by the login portals. */
    abstract public function accountType(): string;

    protected $fillable = ['name', 'email', 'phone', 'password', 'locale'];

    protected $attributes = ['is_active' => true, 'locale' => 'en'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
            'is_active' => 'boolean',
            'disabled_after' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function isPlatformAdmin(): bool
    {
        return false;
    }

    public function requiresTwoFactor(): bool
    {
        return false;
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    public function isUsable(): bool
    {
        return $this->is_active && ($this->disabled_after === null || $this->disabled_after->isFuture());
    }
}
