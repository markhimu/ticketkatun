<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $order_id
 * @property array<int, string> $ticket_ids
 * @property int $amount_paisa
 * @property string $reason
 * @property string $status
 * @property ?string $gateway_refund_ref
 */
class Refund extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ticket_ids' => 'array', 'processed_at' => 'datetime', 'amount_paisa' => 'integer'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
