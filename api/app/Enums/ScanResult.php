<?php

namespace App\Enums;

enum ScanResult: string
{
    case ValidPending = 'valid_pending';
    case Approved = 'approved';
    case AlreadyUsed = 'already_used';
    case Inactive = 'inactive';
    case Void = 'void';
    case Suspended = 'suspended';
    case WrongEvent = 'wrong_event';
    case WrongGate = 'wrong_gate';
    case InvalidSignature = 'invalid_signature';
    case StaleToken = 'stale_token';
    case NotFound = 'not_found';
    case Malformed = 'malformed';
    case RateLimited = 'rate_limited';
    // Seller-side results
    case Activated = 'activated';
    case NotAllowed = 'not_allowed';
    case NotInactive = 'not_inactive';

    public function color(): string
    {
        return match ($this) {
            self::ValidPending, self::Approved, self::Activated => 'green',
            self::Inactive => 'orange',
            self::WrongGate => 'yellow',
            default => 'red',
        };
    }

    public function sound(): string
    {
        return match ($this->color()) {
            'green' => 'ok',
            'orange', 'yellow' => 'warn',
            default => 'error',
        };
    }
}
