<?php

namespace App\Models;

use App\Enums\OrgRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Organizer-side account: organizer owner/manager, seller or gate staff. What the account may do
 * comes from its organization memberships, never from this row.
 */
class User extends Account
{
    use HasFactory;

    protected $table = 'users';

    public function accountType(): string
    {
        return 'user';
    }

    /** @return HasMany<OrganizationMember, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(OrganizationMember::class);
    }

    public function membershipFor(string $organizationId): ?OrganizationMember
    {
        return $this->memberships()
            ->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('is_active', true)
            ->first();
    }

    public function hasOrgRole(string $organizationId, OrgRole ...$roles): bool
    {
        $m = $this->membershipFor($organizationId);

        return $m !== null && in_array($m->role, $roles, true);
    }

    public function isOwnerOfAnyOrg(): bool
    {
        return $this->memberships()->withoutGlobalScopes()->where('role', OrgRole::Owner->value)->where('is_active', true)->exists();
    }

    public function requiresTwoFactor(): bool
    {
        return $this->isOwnerOfAnyOrg();
    }
}
