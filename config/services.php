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

    // Firebase Cloud Messaging (project: raqmix-wasteless).
    // FCM_CREDENTIALS = absolute path to the service-account JSON on the server.
    // Fixed email code for automated tests ONLY. Never set EMAIL_TEST_CODE on a server.
    'email_codes' => [
        'test_code' => env('EMAIL_TEST_CODE'),
    ],

    'fcm' => [
        'credentials' => env('FCM_CREDENTIALS', storage_path('app/firebase/service-account.json')),
    ],

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'whish' => [
        'channel' => env('WHISH_CHANNEL'),
        'secret' => env('WHISH_SECRET'),
        'website_url' => env('WHISH_WEBSITE_URL'),
        'env' => env('WHISH_ENV', 'sandbox'),
        'base_url' => [
            'sandbox' => env('WHISH_SANDBOX_BASE_URL', 'https://api.sandbox.whish.money/itel-service/api/'),
            'production' => env('WHISH_PRODUCTION_BASE_URL', 'https://api.whish.money/itel-service/api/'),
        ],
        'connect_timeout' => env('WHISH_CONNECT_TIMEOUT', 10),
        'timeout' => env('WHISH_TIMEOUT', 30),
    ],

    'mpgs' => [
        'merchant_id'  => env('MPGS_MERCHANT_ID', 'TEST06300200'),
        'api_password' => env('MPGS_API_PASSWORD'),
        'gateway_url'  => env('MPGS_GATEWAY_URL', 'https://creditlibanais-netcommerce.gateway.mastercard.com/'),
        'api_version'  => env('MPGS_API_VERSION', '61'),
    ],

];
