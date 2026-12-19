<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $event_id
 * @property int $organization_member_id
 * @property string $role
 * @property ?int $gate_id
 */
class EventStaff extends Model
{
    protected $table = 'event_staff';

    protected $fillable = ['event_id', 'organization_member_id', 'role', 'gate_id'];

    /** @return BelongsTo<OrganizationMember, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(OrganizationMember::class, 'organization_member_id');
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<Gate, $this> */
    public function gate(): BelongsTo
    {
        return $this->belongsTo(Gate::class);
    }
}
