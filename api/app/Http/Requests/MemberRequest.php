<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email:rfc', 'max:191'],
            'role' => ['required', 'in:owner,manager,seller,gate_staff'],
            'password' => ['required', 'string', 'min:6', 'max:191'],
            'display_phone' => ['nullable', 'string', 'max:20'],
        ];
    }
}
