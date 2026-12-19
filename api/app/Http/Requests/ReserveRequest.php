<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReserveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'event_id' => ['required', 'string', 'size:26'],
            'items' => ['required', 'array', 'min:1', 'max:10'],
            'items.*.ticket_type_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:0', 'max:50'],
            'promo_code' => ['nullable', 'string', 'max:40'],
            'buyer' => ['required', 'array'],
            'buyer.name' => ['required', 'string', 'max:120'],
            'buyer.phone' => ['required', 'string', 'max:20'],
            'buyer.email' => ['nullable', 'email:rfc', 'max:191'],
            // Not needed when the order is free (total ৳0); checked again in CheckoutController.
            'gateway' => ['nullable', 'in:bkash,sslcommerz'],
            'accept_terms' => ['accepted'],
            'locale' => ['nullable', 'in:bn,en'],
            'turnstile_token' => ['nullable', 'string', 'max:2048'],
        ];
    }
}
