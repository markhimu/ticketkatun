<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A ticket buyer. Never has panel rights of any kind.
 *
 * @property ?Carbon $email_verified_at
 * @property ?Carbon $phone_verified_at
 * @property ?string $google_id
 * @property ?string $avatar_url
 * @property bool $marketing_opt_in
 */
class Customer extends Account
{
    protected $table = 'customers';

    protected $attributes = ['is_active' => true, 'locale' => 'en', 'marketing_opt_in' => false];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'google_id'];

    public function accountType(): string
    {
        return 'customer';
    }

    protected function casts(): array
    {
        return parent::casts() + [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'marketing_opt_in' => 'boolean',
        ];
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
