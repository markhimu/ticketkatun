<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $event_id
 * @property string $name
 * @property ?array<int, int|string> $allowed_ticket_type_ids
 * @property bool $is_active
 */
class Gate extends Model
{
    protected $fillable = ['name', 'allowed_ticket_type_ids', 'is_active'];

    protected function casts(): array
    {
        return ['allowed_ticket_type_ids' => 'array', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function allows(int $ticketTypeId): bool
    {
        $allowed = $this->allowed_ticket_type_ids;

        return empty($allowed) || in_array($ticketTypeId, array_map('intval', $allowed), true);
    }
}
