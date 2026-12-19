<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $event_id
 * @property string $name_bn
 * @property string $name_en
 * @property ?string $description
 * @property int $price_paisa
 * @property int $quantity
 * @property int $min_per_order
 * @property int $max_per_order
 * @property ?Carbon $sales_start_at
 * @property ?Carbon $sales_end_at
 * @property int $sort
 * @property bool $is_hidden
 * @property ?string $color
 */
class TicketType extends Model
{
    protected $fillable = ['name_bn', 'name_en', 'description', 'price_paisa', 'quantity', 'min_per_order', 'max_per_order', 'sales_start_at', 'sales_end_at', 'sort', 'is_hidden', 'color'];

    protected function casts(): array
    {
        return [
            'price_paisa' => 'integer', 'quantity' => 'integer', 'min_per_order' => 'integer', 'max_per_order' => 'integer',
            'sales_start_at' => 'datetime', 'sales_end_at' => 'datetime', 'is_hidden' => 'boolean',
        ];
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return HasMany<Allocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(Allocation::class);
    }

    /** @return HasMany<Ticket, $this> */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function allocation(string $channel): int
    {
        return (int) $this->allocations->firstWhere('channel', $channel)?->quantity;
    }

    public function isOnSaleNow(): bool
    {
        return ! $this->is_hidden
            && ($this->sales_start_at === null || $this->sales_start_at->isPast())
            && ($this->sales_end_at === null || $this->sales_end_at->isFuture());
    }
}
