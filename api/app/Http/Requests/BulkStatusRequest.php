<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BulkStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'action' => ['required', 'in:activate,deactivate'],
            'ticket_type_id' => ['nullable', 'integer'],
            'batch_id' => ['nullable', 'integer'],
            'serial_from' => ['nullable', 'integer', 'min:1'],
            'serial_to' => ['nullable', 'integer', 'min:1', 'gte:serial_from'],
        ];
    }
}
