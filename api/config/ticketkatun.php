<?php

$publicKeys = [];
foreach (array_filter(explode(';', (string) env('TICKET_PUBLIC_KEYS', ''))) as $pair) {
    [$id, $key] = array_pad(explode(':', $pair, 2), 2, null);
    if ($id !== null && $key) {
        $publicKeys[(int) $id] = trim($key);
    }
}

return [
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:3000'),
    // Shared secret with the Nuxt server (NUXT_BFF_SECRET): trust its X-TK-Client-IP header. Empty = off.
    'bff_secret' => env('TK_BFF_SECRET', ''),
    // Base used inside QR codes and SMS links. Always the public site, never the API host.
    'public_base_url' => rtrim(env('TICKET_PUBLIC_BASE_URL', 'https://ticketkatun.com'), '/'),

    'signing' => [
        'active_key_id' => (int) env('TICKET_SIGNING_KEY_ID', 1),
        // base64 Ed25519 secret key (64 bytes). Alternatively a path to a 0600 file holding it.
        'secret' => env('TICKET_SIGNING_SECRET'),
        'secret_file' => env('TICKET_SIGNING_SECRET_FILE'),
        // Old (and current) public keys: "1:base64;2:base64". The active one is derived from the secret if absent.
        'public_keys' => $publicKeys,
    ],

    // HMAC pepper for phone/email hashes and manual codes. Never rotate without a migration plan.
    'pepper' => env('TK_PEPPER'),

    'reservation_minutes' => (int) env('TK_RESERVATION_MINUTES', 10),
    'max_tickets_per_phone_per_event' => (int) env('TK_MAX_TICKETS_PER_PHONE', 10),
    'scan_session_seconds' => 60,
    'override_daily_limit' => (int) env('TK_OVERRIDE_DAILY_LIMIT', 20),
    'password_confirm_seconds' => 600,
    'settlement_hold_days' => (int) env('TK_SETTLEMENT_HOLD_DAYS', 3),
    'pdf_chunk_size' => 100,
    'batch_file_retention_days' => 30,
    'bulk_queue_threshold' => 1000,
    'staff_token_ttl_hours_after_event' => 24,
    'staff_disable_hours_after_event' => 48,

    'verify' => [
        'per_ip_per_minute' => 30,
        'per_ticket_per_day' => 300,
        'spike_per_hour' => 20,
        'retention_days' => 90,
    ],

    'fraud' => [
        'invalid_scans_per_minute' => 20,
        'repeat_scans_threshold' => 3,
    ],

    'payments' => [
        'gateway_fee_bps' => [
            'sslcommerz' => (int) env('SSLCZ_FEE_BPS', 250),
            'bkash' => (int) env('BKASH_FEE_BPS', 185),
        ],
        'sslcommerz' => [
            'sandbox' => (bool) env('SSLCZ_SANDBOX', true),
            'store_id' => env('SSLCZ_STORE_ID'),
            'store_password' => env('SSLCZ_STORE_PASSWORD'),
            'base_url' => env('SSLCZ_SANDBOX', true) ? 'https://sandbox.sslcommerz.com' : 'https://securepay.sslcommerz.com',
        ],
        'bkash' => [
            'sandbox' => (bool) env('BKASH_SANDBOX', true),
            'base_url' => env('BKASH_BASE_URL', 'https://tokenized.sandbox.bka.sh/v1.2.0-beta'),
            // Set only to pin a custom URL; otherwise the admin's sandbox switch picks it.
            'base_url_override' => env('BKASH_BASE_URL'),
            'app_key' => env('BKASH_APP_KEY'),
            'app_secret' => env('BKASH_APP_SECRET'),
            'username' => env('BKASH_USERNAME'),
            'password' => env('BKASH_PASSWORD'),
        ],
    ],

    // Browser sessions are Sanctum tokens kept server-side by the Nuxt BFF (HttpOnly cookie).
    'tokens' => [
        'customer_days' => (int) env('TK_CUSTOMER_TOKEN_DAYS', 30),
        'customer_idle_days' => (int) env('TK_CUSTOMER_IDLE_DAYS', 14),
        'panel_hours' => 12,       // absolute, owners/managers/admins (§20.3)
        'panel_idle_minutes' => 120,
        'impersonation_minutes' => 60,
    ],

    'otp' => [
        'ttl_minutes' => 10,
        'max_attempts' => 5,
        'resend_seconds' => 60,
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
    ],

    'uploads' => [
        'max_kb' => 5120,
    ],

    'sms' => [
        'driver' => env('SMS_DRIVER', 'log'),
        'bulksmsbd' => [
            'base_url' => env('BULKSMSBD_URL', 'http://bulksmsbd.net/api/smsapi'),
            'api_key' => env('BULKSMSBD_API_KEY'),
            'sender_id' => env('BULKSMSBD_SENDER_ID'),
        ],
        'http' => [
            'base_url' => env('SMS_BASE_URL'),
            'api_key' => env('SMS_API_KEY'),
            'sender_id' => env('SMS_SENDER_ID'),
            'method' => env('SMS_METHOD', 'POST'),
            // Map our fields to the provider's parameter names.
            'params' => [
                'api_key' => env('SMS_PARAM_API_KEY', 'api_key'),
                'sender_id' => env('SMS_PARAM_SENDER', 'senderid'),
                'to' => env('SMS_PARAM_TO', 'number'),
                'message' => env('SMS_PARAM_MESSAGE', 'message'),
                'type' => env('SMS_PARAM_TYPE', 'type'),
            ],
            'unicode_type_value' => env('SMS_UNICODE_TYPE', 'unicode'),
        ],
    ],

    'turnstile' => [
        'enabled' => (bool) env('TURNSTILE_ENABLED', false),
        'secret' => env('TURNSTILE_SECRET'),
    ],

    'admin_ip_allowlist' => array_filter(explode(',', (string) env('ADMIN_IP_ALLOWLIST', ''))),
    'alert_email' => env('TK_ALERT_EMAIL'),
];
