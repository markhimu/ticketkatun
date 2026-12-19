<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $order_id
 * @property string $gateway
 * @property string $tran_id
 * @property ?string $gateway_txn_id
 * @property ?string $val_id
 * @property int $amount_paisa
 * @property string $currency
 * @property string $status
 * @property ?array<string, mixed> $raw_response
 * @property ?Carbon $validated_at
 */
class Payment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['raw_response' => 'array', 'validated_at' => 'datetime', 'amount_paisa' => 'integer'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
