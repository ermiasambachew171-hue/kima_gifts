<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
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

    'chapa' => [
        'public_key' => env('CHAPA_PUBLIC_KEY'),
        'secret_key' => env('CHAPA_SECRET_KEY'),
        'webhook_secret' => env('CHAPA_WEBHOOK_SECRET'),
        'base_url' => env('CHAPA_BASE_URL', 'https://api.chapa.co'),
        'callback_url' => env('CHAPA_CALLBACK_URL'),
        'return_url' => env('CHAPA_RETURN_URL'),
        'webhook_url' => env('CHAPA_WEBHOOK_URL'),
        'mode' => env('CHAPA_MODE', 'test'),
        // Separate local simulator. It also requires APP_ENV=local, test mode,
        // and blank Chapa public/secret keys at runtime.
        'demo_enabled' => env('CHAPA_DEMO_ENABLED', false),
        'timeout' => (int) env('CHAPA_TIMEOUT', 15),
    ],

];
