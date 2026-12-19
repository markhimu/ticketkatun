<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReallocateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'ticket_type_id' => ['required', 'integer'],
            'direction' => ['required', 'in:to_offline,to_online'],
            'quantity' => ['required', 'integer', 'min:1', 'max:200000'],
            'void_printed' => ['nullable', 'boolean'],
        ];
    }
}
