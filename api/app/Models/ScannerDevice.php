<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property int $organization_member_id
 * @property string $device_name
 * @property string $platform
 * @property ?Carbon $registered_at
 * @property ?Carbon $last_seen_at
 * @property ?Carbon $revoked_at
 */
class ScannerDevice extends Model
{
    use HasUlids;

    protected $guarded = ['id'];

    protected $hidden = ['device_fingerprint_hash'];

    protected function casts(): array
    {
        return ['registered_at' => 'datetime', 'last_seen_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /** @return BelongsTo<OrganizationMember, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(OrganizationMember::class, 'organization_member_id');
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }
}
