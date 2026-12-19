<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $event_id
 * @property ?int $ticket_type_id
 * @property int $serial_from
 * @property int $serial_to
 * @property int $count
 * @property string $layout
 * @property string $status
 * @property ?array<int, string> $files
 * @property ?string $zip_path
 * @property int $downloaded_count
 */
class TicketBatch extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['files' => 'array', 'last_downloaded_at' => 'datetime'];
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return HasMany<Ticket, $this> */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'batch_id');
    }

    public function wasDownloaded(): bool
    {
        return $this->downloaded_count > 0;
    }
}
