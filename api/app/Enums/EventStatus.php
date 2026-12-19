<?php

namespace App\Enums;

enum EventStatus: string
{
    case Draft = 'draft';
    case PendingReview = 'pending_review';
    case Published = 'published';
    case SalesPaused = 'sales_paused';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Postponed = 'postponed';

    /** Statuses whose public event page is visible. */
    public static function publicValues(): array
    {
        return [self::Published->value, self::SalesPaused->value, self::Completed->value, self::Cancelled->value, self::Postponed->value];
    }
}
