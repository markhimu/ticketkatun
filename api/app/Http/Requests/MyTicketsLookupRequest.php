<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MyTicketsLookupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'order_code' => ['required', 'string', 'max:16'],
            'phone_last4' => ['required', 'digits:4'],
            'turnstile_token' => ['nullable', 'string', 'max:2048'],
        ];
    }
}
