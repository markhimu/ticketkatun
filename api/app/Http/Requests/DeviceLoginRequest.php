<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DeviceLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'max:20'],
            'password' => ['required', 'string', 'max:191'],
            'device_secret' => ['required', 'string', 'min:32', 'max:128'],
            'device_name' => ['required', 'string', 'max:80'],
            'platform' => ['nullable', 'in:pwa,android,ios'],
            'mode' => ['required', 'in:gate,sell'],
        ];
    }
}
