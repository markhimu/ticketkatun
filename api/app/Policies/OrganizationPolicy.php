<?php

namespace App\Policies;

use App\Enums\OrgRole;
use App\Models\Account;
use App\Models\Admin;
use App\Models\Organization;
use App\Models\User;

class OrganizationPolicy
{
    private function has(Account $user, Organization $org, OrgRole ...$roles): bool
    {
        return $user instanceof User && $user->hasOrgRole($org->id, ...$roles);
    }

    public function view(Account $user, Organization $org): bool
    {
        return $user instanceof Admin || $this->has($user, $org, OrgRole::Owner, OrgRole::Manager);
    }

    public function update(Account $user, Organization $org): bool
    {
        return $user instanceof Admin || $this->has($user, $org, OrgRole::Owner);
    }

    public function manageMembers(Account $user, Organization $org): bool
    {
        return $user instanceof Admin || $this->has($user, $org, OrgRole::Owner, OrgRole::Manager);
    }

    /** Only owners (and admins) may create managers/owners; managers create sellers and gate staff. */
    public function assignRole(Account $user, Organization $org, string $role): bool
    {
        if ($user instanceof Admin || $this->has($user, $org, OrgRole::Owner)) {
            return true;
        }

        return in_array($role, ['seller', 'gate_staff'], true) && $this->has($user, $org, OrgRole::Manager);
    }

    public function createEvents(Account $user, Organization $org): bool
    {
        return $user instanceof Admin || $this->has($user, $org, OrgRole::Owner, OrgRole::Manager);
    }

    public function viewFinance(Account $user, Organization $org): bool
    {
        return $user instanceof Admin || $this->has($user, $org, OrgRole::Owner);
    }
}
