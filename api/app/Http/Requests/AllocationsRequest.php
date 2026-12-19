<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AllocationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'allocations' => ['required', 'array', 'min:1'],
            'allocations.*.ticket_type_id' => ['required', 'integer'],
            'allocations.*.online' => ['required', 'integer', 'min:0'],
            'allocations.*.offline' => ['required', 'integer', 'min:0'],
        ];
    }
}
