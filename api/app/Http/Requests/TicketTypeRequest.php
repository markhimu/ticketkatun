<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TicketTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name_bn' => ['required', 'string', 'max:120'],
            'name_en' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'price_paisa' => ['required', 'integer', 'min:0', 'max:100000000'],
            'quantity' => ['required', 'integer', 'min:1', 'max:200000'],
            'min_per_order' => ['nullable', 'integer', 'min:1', 'max:50'],
            'max_per_order' => ['nullable', 'integer', 'min:1', 'max:50', 'gte:min_per_order'],
            'sales_start_at' => ['nullable', 'date'],
            'sales_end_at' => ['nullable', 'date', 'after:sales_start_at'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'is_hidden' => ['nullable', 'boolean'],
            'color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ];
    }
}
