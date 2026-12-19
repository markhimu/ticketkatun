<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $event_id
 * @property string $code
 * @property string $type
 * @property int $value
 * @property ?int $max_uses
 * @property int $used_count
 * @property ?Carbon $starts_at
 * @property ?Carbon $ends_at
 * @property bool $is_active
 */
class PromoCode extends Model
{
    protected $fillable = ['code', 'type', 'value', 'max_uses', 'starts_at', 'ends_at', 'is_active'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'is_active' => 'boolean', 'value' => 'integer'];
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function isUsable(): bool
    {
        return $this->is_active
            && ($this->max_uses === null || $this->used_count < $this->max_uses)
            && ($this->starts_at === null || $this->starts_at->isPast())
            && ($this->ends_at === null || $this->ends_at->isFuture());
    }

    /** Discount in paisa for a given subtotal. */
    public function discountFor(int $subtotalPaisa): int
    {
        $d = $this->type === 'percent' ? intdiv($subtotalPaisa * min(100, $this->value), 100) : $this->value;

        return min($d, $subtotalPaisa);
    }
}
