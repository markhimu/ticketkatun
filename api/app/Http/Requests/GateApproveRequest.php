<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GateApproveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'scan_session_id' => ['required', 'string', 'size:26'],
        ];
    }
}
