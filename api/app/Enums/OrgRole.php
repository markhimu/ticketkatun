<?php

namespace App\Enums;

enum OrgRole: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case Seller = 'seller';
    case GateStaff = 'gate_staff';

    public function isManagement(): bool
    {
        return $this === self::Owner || $this === self::Manager;
    }
}
