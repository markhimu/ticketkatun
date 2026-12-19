<?php

namespace App\Enums;

enum TicketStatus: string
{
    case Available = 'available';
    case Reserved = 'reserved';
    case Inactive = 'inactive';
    case Active = 'active';
    case Used = 'used';
    case Void = 'void';
    // Blocked by the organizer/admin (lost, stolen, unpaid seller…). Reversible: back to suspended_from.
    case Suspended = 'suspended';
}
