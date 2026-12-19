<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Admin-editable integration credentials (SMTP, SSLCommerz, bKash, BulkSMSBD, Google sign-in).
 *
 * Stored in `settings` under "int.<key>". Secret fields are encrypted with APP_KEY and are never
 * returned to any client: the admin API only reports whether they are set plus the last 4 chars.
 * Values override the .env-based config at boot, so a deploy works with either source.
 */
final class Integrations
{
    /** key => [group, type, config path or null, label] ; type: string|secret|bool|int|select:<a>,<b> */
    public const FIELDS = [
        // Mail (SMTP)
        'mail_enabled' => ['mail', 'bool', null, 'Send e-mail through SMTP'],
        'mail_host' => ['mail', 'string', 'mail.mailers.smtp.host', 'SMTP host'],
        'mail_port' => ['mail', 'int', 'mail.mailers.smtp.port', 'SMTP port'],
        'mail_encryption' => ['mail', 'select:tls,ssl,none', null, 'Encryption'],
        'mail_username' => ['mail', 'string', 'mail.mailers.smtp.username', 'SMTP username'],
        'mail_password' => ['mail', 'secret', 'mail.mailers.smtp.password', 'SMTP password'],
        'mail_from_address' => ['mail', 'string', 'mail.from.address', 'From address'],
        'mail_from_name' => ['mail', 'string', 'mail.from.name', 'From name'],
        // SSLCommerz
        'sslcz_enabled' => ['sslcommerz', 'bool', null, 'Accept cards & mobile banking via SSLCommerz'],
        'sslcz_sandbox' => ['sslcommerz', 'bool', 'ticketkatun.payments.sslcommerz.sandbox', 'Sandbox mode'],
        'sslcz_store_id' => ['sslcommerz', 'string', 'ticketkatun.payments.sslcommerz.store_id', 'Store ID'],
        'sslcz_store_password' => ['sslcommerz', 'secret', 'ticketkatun.payments.sslcommerz.store_password', 'Store password'],
        // bKash tokenized checkout
        'bkash_enabled' => ['bkash', 'bool', null, 'Accept bKash'],
        'bkash_sandbox' => ['bkash', 'bool', 'ticketkatun.payments.bkash.sandbox', 'Sandbox mode'],
        'bkash_app_key' => ['bkash', 'string', 'ticketkatun.payments.bkash.app_key', 'App key'],
        'bkash_app_secret' => ['bkash', 'secret', 'ticketkatun.payments.bkash.app_secret', 'App secret'],
        'bkash_username' => ['bkash', 'string', 'ticketkatun.payments.bkash.username', 'Username'],
        'bkash_password' => ['bkash', 'secret', 'ticketkatun.payments.bkash.password', 'Password'],
        // SMS (BulkSMSBD)
        'sms_driver' => ['sms', 'select:log,bulksmsbd,http', 'ticketkatun.sms.driver', 'SMS provider'],
        'bulksmsbd_api_key' => ['sms', 'secret', 'ticketkatun.sms.bulksmsbd.api_key', 'BulkSMSBD API key'],
        'bulksmsbd_sender_id' => ['sms', 'string', 'ticketkatun.sms.bulksmsbd.sender_id', 'BulkSMSBD sender ID'],
        'bulksmsbd_base_url' => ['sms', 'string', 'ticketkatun.sms.bulksmsbd.base_url', 'BulkSMSBD API URL'],
        // Sign-in
        'google_client_id' => ['auth', 'string', 'ticketkatun.google.client_id', 'Google OAuth client ID'],
        'google_login_enabled' => ['auth', 'bool', null, 'Allow "Continue with Google"'],
        'email_otp_enabled' => ['auth', 'bool', null, 'Allow e-mail one-time-code login'],
        'sms_otp_enabled' => ['auth', 'bool', null, 'Allow phone one-time-code login'],
    ];

    public const DEFAULTS = [
        'mail_enabled' => false, 'mail_port' => 587, 'mail_encryption' => 'tls', 'mail_from_name' => 'TicketKatun',
        'sslcz_enabled' => true, 'sslcz_sandbox' => true, 'bkash_enabled' => true, 'bkash_sandbox' => true,
        'sms_driver' => null, 'bulksmsbd_base_url' => 'http://bulksmsbd.net/api/smsapi',
        'google_login_enabled' => false, 'email_otp_enabled' => true, 'sms_otp_enabled' => true,
    ];

    private const CACHE_KEY = 'settings.integrations';

    /** @return array<string, mixed> decrypted values (server-side only) */
    public static function all(): array
    {
        $stored = Cache::remember(self::CACHE_KEY, 300, function () {
            $rows = Setting::query()->where('key', 'like', 'int.%')->pluck('value', 'key')->all();
            $out = [];
            foreach ($rows as $k => $v) {
                $out[substr($k, 4)] = $v;
            }

            return $out;
        });
        $values = self::DEFAULTS;
        foreach ($stored as $key => $value) {
            if (! isset(self::FIELDS[$key])) {
                continue;
            }
            if (self::FIELDS[$key][1] === 'secret') {
                try {
                    $value = is_array($value) && isset($value['enc']) ? Crypt::decryptString($value['enc']) : null;
                } catch (Throwable) {
                    $value = null; // APP_KEY rotated: the admin must re-enter it.
                }
            }
            $values[$key] = $value;
        }

        return $values;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::all()[$key] ?? $default;
    }

    public static function enabled(string $key): bool
    {
        return (bool) self::get($key, false);
    }

    /** Admin view: secrets reduced to {set, last4}. */
    public static function forAdmin(): array
    {
        $values = self::all();
        $out = [];
        foreach (self::FIELDS as $key => [$group, $type, $path, $label]) {
            $v = $values[$key] ?? ($path ? config($path) : null);
            if ($type === 'secret') {
                $v = ['set' => is_string($v) && $v !== '', 'last4' => is_string($v) && strlen($v) >= 8 ? substr($v, -4) : null];
            }
            $out[] = ['key' => $key, 'group' => $group, 'type' => $type, 'label' => $label, 'value' => $v];
        }

        return $out;
    }

    /** Validation rules for the admin save endpoint. */
    public static function rules(): array
    {
        $rules = [];
        foreach (self::FIELDS as $key => [, $type]) {
            $rules[$key] = match (true) {
                $type === 'bool' => ['sometimes', 'boolean'],
                $type === 'int' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:65535'],
                str_starts_with($type, 'select:') => ['sometimes', 'nullable', 'in:'.substr($type, 7)],
                default => ['sometimes', 'nullable', 'string', 'max:500'],
            };
        }
        $rules['mail_from_address'][] = 'email';
        $rules['bulksmsbd_base_url'][] = 'url';

        return $rules;
    }

    /**
     * Save submitted values. A secret is only replaced when a non-empty value is sent; send
     * {"clear": true} for a secret key to remove it.
     *
     * @return array<int, string> keys that changed
     */
    public static function save(array $data, array $clear = []): array
    {
        $changed = [];
        foreach ($data as $key => $value) {
            if (! isset(self::FIELDS[$key])) {
                continue;
            }
            if (self::FIELDS[$key][1] === 'secret') {
                if (! is_string($value) || $value === '') {
                    continue;
                }
                $value = ['enc' => Crypt::encryptString($value)];
            }
            Setting::put('int.'.$key, $value);
            $changed[] = $key;
        }
        foreach ($clear as $key) {
            if (isset(self::FIELDS[$key]) && self::FIELDS[$key][1] === 'secret') {
                Setting::query()->where('key', 'int.'.$key)->delete();
                $changed[] = $key;
            }
        }
        Cache::forget(self::CACHE_KEY);
        Cache::forget('settings.all');
        if (array_filter($changed, fn (string $k) => str_starts_with($k, 'bkash_'))) {
            Cache::forget('bkash.id_token');
        }
        self::applyToConfig();

        return $changed;
    }

    /** Push stored values into runtime config. Safe to call before the DB exists. */
    public static function applyToConfig(): void
    {
        try {
            $values = self::all();
        } catch (Throwable) {
            return;
        }
        foreach (self::FIELDS as $key => [, $type, $path]) {
            if ($path && array_key_exists($key, $values) && $values[$key] !== null && $values[$key] !== '') {
                config([$path => $values[$key]]);
            }
        }
        if (! empty($values['mail_enabled']) && ! empty($values['mail_host'])) {
            $enc = $values['mail_encryption'] ?? 'tls';
            config([
                'mail.default' => 'smtp',
                'mail.mailers.smtp.scheme' => $enc === 'ssl' ? 'smtps' : 'smtp',
            ]);
        }
        $sandbox = (bool) config('ticketkatun.payments.sslcommerz.sandbox');
        config(['ticketkatun.payments.sslcommerz.base_url' => $sandbox ? 'https://sandbox.sslcommerz.com' : 'https://securepay.sslcommerz.com']);
        if (array_key_exists('bkash_sandbox', $values) && ! config('ticketkatun.payments.bkash.base_url_override')) {
            config(['ticketkatun.payments.bkash.base_url' => $values['bkash_sandbox']
                ? 'https://tokenized.sandbox.bka.sh/v1.2.0-beta'
                : 'https://tokenized.pay.bka.sh/v1.2.0-beta']);
        }
    }

    /** Gateways a buyer may choose right now. */
    public static function enabledGateways(): array
    {
        // Switched on AND credentials entered (local demo payments need no credentials).
        $ready = fn (string $gw, array $keys) => config('app.payment_fake')
            || ! in_array('', array_map(fn ($k) => (string) config("ticketkatun.payments.{$gw}.{$k}"), $keys), true);
        $out = [];
        if (self::enabled('bkash_enabled') && $ready('bkash', ['app_key', 'app_secret', 'username', 'password'])) {
            $out[] = 'bkash';
        }
        if (self::enabled('sslcz_enabled') && $ready('sslcommerz', ['store_id', 'store_password'])) {
            $out[] = 'sslcommerz';
        }

        return $out;
    }
}
