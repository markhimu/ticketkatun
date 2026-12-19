<?php

namespace App\Models;

use App\Enums\OrgRole;
use App\Models\Concerns\ScopedToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $organization_id
 * @property string $user_id
 * @property OrgRole $role
 * @property ?string $display_phone
 * @property bool $is_active
 */
class OrganizationMember extends Model
{
    use ScopedToOrganization;

    protected $fillable = ['organization_id', 'user_id', 'role', 'display_phone', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['role' => OrgRole::class, 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return HasMany<EventStaff, $this> */
    public function eventAssignments(): HasMany
    {
        return $this->hasMany(EventStaff::class);
    }

    /** @return HasMany<ScannerDevice, $this> */
    public function devices(): HasMany
    {
        return $this->hasMany(ScannerDevice::class);
    }
}
