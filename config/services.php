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
    
    'balance_api' => [
        'url' => env('BALANCE_API_URL'),
        'timeout' => env('BALANCE_API_TIMEOUT', 180),

        // Requests per minute across all workers. The API also serves USSD
        // customers, so keep headroom. 30/min covers about 21,600 accounts in
        // a 12-hour run.
        'rate_per_minute' => (int) env('BALANCE_API_RATE_PER_MINUTE', 30),

        // Hours between automatic overnight runs (balance:auto-schedule). Any
        // run, manual or automatic, restarts the interval. 0 turns it off.
        'auto_interval_hours' => (int) env('BALANCE_SYNC_INTERVAL_HOURS', 48),

        // PEM file with the CA certificate(s) that signed the API's TLS certificate.
        // Needed when the API uses an internal or self-signed CA ("cURL error 60").
        'ca_bundle' => env('BALANCE_API_CA_BUNDLE'),

        // Also trust the operating system's certificate store (Windows store on
        // Windows). Use when the internal CA is already installed there.
        'use_system_ca' => env('BALANCE_API_USE_SYSTEM_CA', false),

        // Leave true. false turns off certificate checks entirely and exposes the
        // traffic to interception; use only temporarily, never in production.
        'verify_ssl' => env('BALANCE_API_VERIFY_SSL', true),
    ],

];
