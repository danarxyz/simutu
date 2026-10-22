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
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'kaiwa' => [
        'base_url' => env('KAIWA_BASE_URL', 'https://kaiwa.primamedika.com/api/v1'),
        'api_key' => env('KAIWA_API_KEY'),
        'device_id' => env('KAIWA_DEVICE_ID'),
        'webhook_base_url' => env('KAIWA_WEBHOOK_BASE_URL'),
        'webhook_secret' => env('WA_WEBHOOK_SECRET'),
        'webhook_rate_limit' => env('WA_WEBHOOK_RATE_LIMIT', 60),
    ],

    // Sistem SDM — sumber identitas pegawai untuk SSO karyawan.
    // Dua URL terpisah bukan duplikasi: `url` dipakai server ke server (boleh
    // nama container), `public_url` dipakai browser pegawai saat diarahkan ke
    // halaman login SDM. Nama container tidak bisa diresolusi browser.
    'sdm' => [
        'url' => env('SDM_API_URL'),
        'public_url' => env('SDM_PUBLIC_URL', env('SDM_API_URL')),
        'client_key' => env('SDM_API_CLIENT_KEY'),
        'client_name' => env('SDM_API_CLIENT_NAME', 'simutu'),
        'timeout' => (int) env('SDM_API_TIMEOUT', 10),
    ],

    'webpush' => [
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        'subject' => env('VAPID_SUBJECT', env('APP_URL', 'https://simutu.primamedika.com')),
    ],

    // URL "push" monitor eksternal (Uptime Kuma push monitor / healthchecks.io).
    // Dipanggil HeartbeatJob tiap 5 menit; kosong = heartbeat nonaktif.
    'heartbeat' => [
        'url' => env('HEARTBEAT_URL'),
    ],

];
