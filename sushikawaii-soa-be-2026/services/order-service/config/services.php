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
    'restaurant' => [
        'url' => env('RESTAURANT_SERVICE_URL'),
    ],

    'auth' => [
        'url' => env('AUTH_SERVICE_URL'),
    ],

    'payment' => [
        'url' => env('PAYMENT_SERVICE_URL'),
    ],

    'delivery' => [
        'url' => env('DELIVERY_SERVICE_URL'),
    ],

    'inventory' => [
        'url' => env('INVENTORY_SERVICE_URL'),
    ],

    'internal' => [
        'token' => env('SERVICE_INTERNAL_TOKEN'),
    ],

    'service_mock' => env('SERVICE_MOCK', false),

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

];
