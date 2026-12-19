<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    public const DEFAULTS = [
        // Brand & contact (sample values; edit in Admin → Settings).
        'brand_name' => 'TicketKatun',
        'logo_path' => null,
        'contact_phone' => '+8801889992917',
        'contact_whatsapp' => '01889992917',
        'contact_email' => 'info@ticketkatun.com',
        'contact_address' => 'Mo-03, Merul Badda, Dhaka 1212, Bangladesh',
        'contact_hours' => 'Every day, 9:00 AM – 11:00 PM',
        'facebook_url' => 'https://facebook.com/ticketkatun',
        'instagram_url' => 'https://instagram.com/ticketkatun',
        'linkedin_url' => 'https://linkedin.com/company/ticketkatun',
        'x_url' => 'https://x.com/ticketkatun',
        'youtube_url' => 'https://www.youtube.com/@ticketkatun',
        'trade_license' => null,
        'refund_guarantee_bn' => 'ইভেন্ট বাতিল হলে পুরো টাকা ফেরত।',
        'refund_guarantee_en' => 'Full refund if the event is cancelled.',
        'sms_enabled' => true,
        'maintenance_mode' => false,
        'block_ai_crawlers' => false,
        'featured_event_ids' => [],
        'home_blocks' => ['this_week', 'categories', 'cities', 'featured', 'sell_cta', 'trust', 'guides'],
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = Cache::remember('settings.all', 300, fn () => static::query()->pluck('value', 'key')->all());

        return $all[$key] ?? $default ?? (self::DEFAULTS[$key] ?? null);
    }

    /** Public-safe settings (no int.* integration keys). */
    public static function publicValues(): array
    {
        return array_filter(self::allWithDefaults(), fn ($k) => ! str_starts_with((string) $k, 'int.'), ARRAY_FILTER_USE_KEY);
    }

    public static function put(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget('settings.all');
    }

    public static function allWithDefaults(): array
    {
        return array_merge(self::DEFAULTS, static::query()->pluck('value', 'key')->all());
    }
}
