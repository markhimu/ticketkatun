<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class EventAnalytics extends Model
{
    protected $table = 'events_analytics';

    protected $guarded = ['id'];

    public static function bump(string $eventId, string $column): void
    {
        if (! in_array($column, ['views', 'checkout_starts', 'orders'], true)) {
            return;
        }
        $date = now('Asia/Dhaka')->toDateString();
        DB::statement(
            "INSERT INTO events_analytics (event_id, date, {$column}, created_at, updated_at) VALUES (?, ?, 1, NOW(), NOW())
             ON DUPLICATE KEY UPDATE {$column} = {$column} + 1, updated_at = NOW()",
            [$eventId, $date]
        );
    }
}
