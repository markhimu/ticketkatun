<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CommissionRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'scope' => ['required', 'in:global,organization,event'],
            'scope_id' => ['nullable', 'required_unless:scope,global', 'string', 'size:26'],
            'applies_to' => ['required', 'in:online,offline,all'],
            'type' => ['required', 'in:percent,flat_per_ticket,flat_per_event'],
            'value' => ['required', 'integer', 'min:0'],
            'payer' => ['required', 'in:buyer,organizer,split'],
            'split_buyer_percent' => ['nullable', 'required_if:payer,split', 'integer', 'min:0', 'max:100'],
            'basis' => ['nullable', 'in:generated,activated'],
            'min_fee_paisa' => ['nullable', 'integer', 'min:0'],
            'max_fee_paisa' => ['nullable', 'integer', 'min:0'],
            'platform_absorbs_gateway_fee' => ['nullable', 'boolean'],
            'valid_from' => ['nullable', 'date'],
            'valid_to' => ['nullable', 'date', 'after:valid_from'],
        ];
    }
}
