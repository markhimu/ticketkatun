<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ActivateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'ticket_id' => ['required', 'string', 'size:26'],
            // Every sale is tied to a phone number (the customer's, or the seller's own if the customer won't share it).
            'buyer_phone' => ['required', 'string', 'max:20'],
            'buyer_name' => ['nullable', 'string', 'max:120'],
            'sale_method' => ['required', 'in:cash,bkash,nagad,card,other'],
            'amount_paisa' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
