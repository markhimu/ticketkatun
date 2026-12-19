<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GateScanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'gate_id' => ['required', 'integer'],
            'token' => ['required_without_all:serial,manual_code', 'nullable', 'string', 'max:600'],
            'serial' => ['required_with:manual_code', 'nullable', 'integer', 'min:1'],
            'manual_code' => ['required_with:serial', 'nullable', 'string', 'max:12'],
        ];
    }
}
