<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $event_id
 * @property ?Carbon $admitted_at
 * @property ?Carbon $expires_at
 */
class QueueTicket extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['admitted_at' => 'datetime', 'expires_at' => 'datetime'];
    }
}
