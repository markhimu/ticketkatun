<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $event_id
 * @property int $organization_member_id
 * @property ?int $ticket_type_id
 * @property int $serial_from
 * @property int $serial_to
 */
class SellerRange extends Model
{
    protected $fillable = ['event_id', 'organization_member_id', 'ticket_type_id', 'serial_from', 'serial_to'];

    /** @return BelongsTo<OrganizationMember, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(OrganizationMember::class, 'organization_member_id');
    }
}
