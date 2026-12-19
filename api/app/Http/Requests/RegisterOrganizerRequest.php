<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RegisterOrganizerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:191', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:20'],
            'password' => ['required', 'string', 'min:10', 'max:191'],
            'organization_name' => ['required', 'string', 'max:160'],
            'accept_terms' => ['accepted'],
            'turnstile_token' => ['nullable', 'string', 'max:2048'],
        ];
    }
}
