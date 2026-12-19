<?php

namespace App\Models;

use App\Models\Concerns\ScopedToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $event_id
 * @property string $organization_id
 * @property int $net_payable_paisa
 * @property string $status
 */
class Settlement extends Model
{
    use ScopedToOrganization;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['period_from' => 'datetime', 'period_to' => 'datetime', 'paid_at' => 'datetime'];
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
