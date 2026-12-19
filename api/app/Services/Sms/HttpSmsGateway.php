<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Generic HTTP driver for Bangladeshi SMS providers. Parameter names are mapped in config
 * so most providers (BulkSMSBD, SSL Wireless, Alpha, etc.) work without code changes.
 */
class HttpSmsGateway implements SmsGateway
{
    public function send(string $e164, string $message): void
    {
        $cfg = config('ticketkatun.sms.http');
        if (empty($cfg['base_url'])) {
            throw new RuntimeException('SMS_BASE_URL is not configured.');
        }
        $p = $cfg['params'];
        $isUnicode = (bool) preg_match('/[^\x00-\x7F]/', $message);
        $payload = array_filter([
            $p['api_key'] => $cfg['api_key'],
            $p['sender_id'] => $cfg['sender_id'],
            $p['to'] => ltrim($e164, '+'),
            $p['message'] => $message,
            $p['type'] => $isUnicode ? $cfg['unicode_type_value'] : 'text',
        ], fn ($v) => $v !== null && $v !== '');

        $res = strtoupper($cfg['method']) === 'GET'
            ? Http::timeout(15)->get($cfg['base_url'], $payload)
            : Http::timeout(15)->asForm()->post($cfg['base_url'], $payload);

        if (! $res->successful()) {
            throw new RuntimeException('SMS provider returned HTTP '.$res->status());
        }
    }
}
