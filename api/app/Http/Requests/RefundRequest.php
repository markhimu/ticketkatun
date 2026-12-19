<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RefundRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'ticket_ids' => ['nullable', 'array'],
            'ticket_ids.*' => ['string', 'size:26'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }
}
