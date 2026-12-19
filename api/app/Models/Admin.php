<?php

namespace App\Models;

use App\Enums\PlatformRole;

/**
 * Platform staff. super_admin: everything. manager: everything except managing admin accounts,
 * platform settings and integration credentials.
 *
 * @property PlatformRole $role
 * @property ?string $created_by
 */
class Admin extends Account
{
    protected $table = 'admins';

    protected $attributes = ['is_active' => true, 'locale' => 'en', 'role' => 'manager'];

    public function accountType(): string
    {
        return 'admin';
    }

    protected function casts(): array
    {
        return parent::casts() + ['role' => PlatformRole::class];
    }

    public function isPlatformAdmin(): bool
    {
        return true;
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === PlatformRole::SuperAdmin;
    }

    public function hasPlatformRole(PlatformRole ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function requiresTwoFactor(): bool
    {
        return true;
    }
}
