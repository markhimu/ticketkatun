<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property string $id
 * @property string $name
 * @property string $slug
 * @property string $status
 * @property bool $is_trusted
 * @property ?string $phone
 * @property ?string $email
 * @property ?string $logo_path
 * @property ?string $trade_license_path
 * @property ?string $settlement_account_no
 * @property ?string $settlement_bkash_no
 * @property ?Carbon $approved_at
 * @property ?string $approved_by
 * @property ?array<string, mixed> $settings
 */
class Organization extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'name', 'legal_name', 'trade_license_no', 'owner_nid_last4', 'phone', 'email', 'address', 'city_id',
        'about', 'website', 'facebook_url', 'settlement_bank_name', 'settlement_account_name',
        'settlement_account_no', 'settlement_bkash_no',
    ];

    protected $hidden = ['settlement_account_no', 'settlement_bkash_no', 'trade_license_path'];

    protected function casts(): array
    {
        return [
            'settlement_account_no' => 'encrypted',
            'settlement_bkash_no' => 'encrypted',
            'settings' => 'array',
            'is_trusted' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    /** @return HasMany<OrganizationMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(OrganizationMember::class);
    }

    /** @return HasMany<Event, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    /** @return BelongsTo<City, $this> */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    public static function uniqueSlug(string $name, ?string $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'organizer';
        $slug = $base;
        $i = 2;
        while (static::query()->where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
