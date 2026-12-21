<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'fonnte' => [
        'base_url' => env('FONTTE_BASE_URL', 'https://api.fonnte.com'),
        'api_token' => env('FONTTE_API_TOKEN'),
        // Kirim pengingat angsuran pinjaman lewat WhatsApp (berbayar per pesan); default hanya notifikasi aplikasi.
        'loan_reminders' => (bool) env('FONTTE_LOAN_REMINDERS', false),
    ],

    'btn' => [
        // Saklar integrasi VA BTN; false = VA baru, callback, dan inquiry ke BTN dimatikan.
        'va_enabled' => (bool) env('BTN_VA_ENABLED', true),
        'institution_code' => env('BTN_INSTITUTION_CODE', '6663'),
        'api_key' => env('BTN_API_KEY'),
        'api_secret' => env('BTN_API_SECRET'),
        'oauth_id' => env('BTN_OAUTH_ID'),
        'base_url' => env('BTN_BASE_URL', 'https://devapi.btn.co.id/snap/v1'),
        'private_key_path' => base_path(env('BTN_PRIVATE_KEY_PATH', 'storage/keys/btn_private_key.pem')),
        'public_key_path' => base_path(env('BTN_PUBLIC_KEY_PATH', 'storage/keys/btn_public_key.pem')),
        'va_expiry_minutes' => (int) (env('BTN_VA_EXPIRY_MINUTES') ?: 0),
        'channel_id' => env('BTN_CHANNEL_ID', '02030'),
        'callback_signature_verification' => env('BTN_CALLBACK_SIGNATURE_VERIFICATION', true),
        'callback_max_skew_seconds' => (int) env('BTN_CALLBACK_MAX_SKEW_SECONDS', 300),
        'callback_throttle_per_minute' => (int) env('BTN_CALLBACK_THROTTLE_PER_MINUTE', 120),
        'connect_timeout_seconds' => (int) env('BTN_CONNECT_TIMEOUT_SECONDS', 5),
        'timeout_seconds' => (int) env('BTN_TIMEOUT_SECONDS', 30),
        'retry_delays_ms' => array_values(array_map(
            static fn (string $delay): int => max(0, (int) trim($delay)),
            explode(',', (string) env('BTN_RETRY_DELAYS_MS', '200,500')),
        )),
        'inquiry_settlement_enabled' => env('BTN_INQUIRY_SETTLEMENT_ENABLED', false),
        'va_expiry_grace_seconds' => (int) env('BTN_VA_EXPIRY_GRACE_SECONDS', 60),
        'inquiry_min_interval_seconds' => (int) env('BTN_INQUIRY_MIN_INTERVAL_SECONDS', 30),
    ],

];
