<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'allowed_ticket_type_ids' => ['nullable', 'array'],
            'allowed_ticket_type_ids.*' => ['integer'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
