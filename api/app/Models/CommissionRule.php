<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CommissionRule extends Model
{
    protected $fillable = ['scope', 'scope_id', 'applies_to', 'type', 'value', 'payer', 'split_buyer_percent', 'basis', 'min_fee_paisa', 'max_fee_paisa', 'platform_absorbs_gateway_fee', 'valid_from', 'valid_to'];

    protected function casts(): array
    {
        return [
            'value' => 'integer', 'split_buyer_percent' => 'integer', 'min_fee_paisa' => 'integer', 'max_fee_paisa' => 'integer',
            'platform_absorbs_gateway_fee' => 'boolean', 'valid_from' => 'datetime', 'valid_to' => 'datetime',
        ];
    }
}
