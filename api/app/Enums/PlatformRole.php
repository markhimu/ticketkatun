<?php

namespace App\Enums;

/** Roles of the `admins` table. */
enum PlatformRole: string
{
    case SuperAdmin = 'super_admin';
    case Manager = 'manager';
}
