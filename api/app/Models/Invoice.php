<?php

namespace App\Models;

use App\Models\Concerns\ScopedToOrganization;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $organization_id
 * @property ?string $event_id
 * @property int $amount_paisa
 * @property string $status
 */
class Invoice extends Model
{
    use ScopedToOrganization;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['lines' => 'array', 'due_at' => 'date', 'paid_at' => 'datetime'];
    }
}
