<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SellerRangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'organization_member_id' => ['required', 'integer'],
            'ticket_type_id' => ['nullable', 'integer'],
            'serial_from' => ['required', 'integer', 'min:1'],
            'serial_to' => ['required', 'integer', 'gte:serial_from'],
        ];
    }
}
