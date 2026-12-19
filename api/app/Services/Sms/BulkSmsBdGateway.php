<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * BulkSMSBD (bulksmsbd.net) HTTP API. Credentials come from Admin → Settings → Integrations.
 * Success is response_code 202; any other code is an error with error_message.
 */
class BulkSmsBdGateway implements SmsGateway
{
    public function send(string $e164, string $message): void
    {
        $cfg = config('ticketkatun.sms.bulksmsbd');
        if (empty($cfg['api_key']) || empty($cfg['sender_id'])) {
            throw new RuntimeException('BulkSMSBD API key or sender ID is not set.');
        }
        $res = Http::timeout(15)->asForm()->post($cfg['base_url'] ?: 'http://bulksmsbd.net/api/smsapi', [
            'api_key' => $cfg['api_key'],
            'type' => 'text',
            'number' => ltrim($e164, '+'),
            'senderid' => $cfg['sender_id'],
            'message' => $message,
        ]);
        if (! $res->successful()) {
            throw new RuntimeException('BulkSMSBD returned HTTP '.$res->status());
        }
        $code = (int) ($res->json('response_code') ?? 0);
        if ($code !== 202) {
            throw new RuntimeException('BulkSMSBD error '.$code.': '.mb_substr((string) ($res->json('error_message') ?? $res->body()), 0, 200));
        }
    }

    /** Remaining balance, for the admin "test connection" button. */
    public function balance(): ?string
    {
        $cfg = config('ticketkatun.sms.bulksmsbd');
        $base = preg_replace('#/smsapi/?$#', '', (string) ($cfg['base_url'] ?: 'http://bulksmsbd.net/api/smsapi'));
        $res = Http::timeout(10)->get($base.'/getBalanceApi', ['api_key' => $cfg['api_key']]);

        return $res->successful() ? (string) ($res->json('balance') ?? '') : null;
    }
}
