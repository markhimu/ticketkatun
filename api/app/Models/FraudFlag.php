<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FraudFlag extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['context' => 'array', 'resolved_at' => 'datetime'];
    }

    /** Raise once per type+ticket per hour to avoid flooding. */
    public static function raise(?string $eventId, string $type, string $message, ?string $ticketId = null, array $context = []): void
    {
        $exists = static::query()->where('type', $type)->where('event_id', $eventId)->where('ticket_id', $ticketId)
            ->whereNull('resolved_at')->where('created_at', '>=', now()->subHour())->exists();
        if (! $exists) {
            static::create(['event_id' => $eventId, 'ticket_id' => $ticketId, 'type' => $type, 'message' => $message, 'context' => $context]);
        }
    }
}
