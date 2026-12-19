<?php

namespace App\Http\Requests;

use App\Support\EventSettings;
use Illuminate\Foundation\Http\FormRequest;

class EventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'venue_id' => ['nullable', 'integer', 'exists:venues,id'],
            'city_id' => ['required', 'integer', 'exists:cities,id'],
            'title_bn' => ['required', 'string', 'max:180'],
            'title_en' => ['required', 'string', 'max:180'],
            'summary_bn' => ['nullable', 'string', 'max:500'],
            'summary_en' => ['nullable', 'string', 'max:500'],
            'description_bn' => ['nullable', 'string', 'max:50000'],
            'description_en' => ['nullable', 'string', 'max:50000'],
            'lineup' => ['nullable', 'array', 'max:50'],
            'lineup.*' => ['string', 'max:120'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'doors_open_at' => ['nullable', 'date', 'before_or_equal:starts_at'],
            // Online sales window (countdown on the event page). End defaults to the event start.
            'sales_start_at' => ['nullable', 'date'],
            'sales_end_at' => ['nullable', 'date', 'after:sales_start_at'],
            'capacity' => ['required', 'integer', 'min:1', 'max:200000'],
            'visibility' => ['nullable', 'in:public,unlisted'],
            'age_limit' => ['nullable', 'integer', 'min:0', 'max:99'],
            'terms_bn' => ['nullable', 'string', 'max:5000'],
            'terms_en' => ['nullable', 'string', 'max:5000'],
            'faq' => ['nullable', 'array', 'max:30'],
            'faq.*.q_bn' => ['nullable', 'string', 'max:300'],
            'faq.*.q_en' => ['nullable', 'string', 'max:300'],
            'faq.*.a_bn' => ['nullable', 'string', 'max:2000'],
            'faq.*.a_en' => ['nullable', 'string', 'max:2000'],
            'seo_title' => ['nullable', 'string', 'max:70'],
            'seo_description' => ['nullable', 'string', 'max:300'],
            ...EventSettings::rules(),
        ];
    }
}
