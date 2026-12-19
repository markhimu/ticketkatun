<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StaffAssignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'organization_member_id' => ['required', 'integer'],
            'role' => ['required', 'in:seller,gate_staff'],
            'gate_id' => ['nullable', 'integer'],
        ];
    }
}
