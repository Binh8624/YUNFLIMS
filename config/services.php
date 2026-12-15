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

    // Dịch vụ thời gian bên thứ ba để xác định cuối tuần (phụ thu cuối tuần trong quy tắc giá).
    'time_api' => [
        'enabled' => env('TIME_API_ENABLED', true),
        'base_url' => env('TIME_API_BASE_URL', 'https://timeapi.io/api'),
        'timeout_seconds' => env('TIME_API_TIMEOUT', 3),
    ],

    // Đăng nhập bằng Google (Laravel Socialite). Nút chỉ hiện khi có đủ client id + secret.
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', rtrim((string) env('APP_URL', 'http://127.0.0.1:8000'), '/').'/auth/google/callback'),
    ],

    'holidays' => [
        'base_url' => env('HOLIDAYS_API_BASE_URL', 'https://date.nager.at/api/v3/PublicHolidays'),
        'country' => env('HOLIDAYS_COUNTRY', 'VN'),
        'timeout_seconds' => env('HOLIDAYS_API_TIMEOUT', 3),
        'cache_seconds' => env('HOLIDAYS_API_CACHE_SECONDS', 1209600),
    ],

];
