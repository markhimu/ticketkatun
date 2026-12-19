<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SellerLookupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'token' => ['required_without_all:serial,manual_code', 'nullable', 'string', 'max:600'],
            'event_id' => ['required_with:serial', 'nullable', 'string', 'size:26'],
            'serial' => ['required_with:manual_code', 'nullable', 'integer', 'min:1'],
            'manual_code' => ['required_with:serial', 'nullable', 'string', 'max:12'],
        ];
    }
}
