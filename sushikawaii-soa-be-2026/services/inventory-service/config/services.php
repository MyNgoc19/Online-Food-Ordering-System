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

    // Chuỗi bí mật dùng chung giữa các service (order-service gửi kèm khi gọi API nội bộ)
    'internal' => [
        'token' => env('SERVICE_INTERNAL_TOKEN'),
    ],

    // Lấy thực đơn (tên + mô tả món) để sinh định mức: php artisan db:seed --class=InventorySeeder
    'restaurant' => [
        'url' => env('RESTAURANT_SERVICE_URL', 'http://restaurant-service:8000'),
    ],

    // Báo động sắp hết hàng: tồn còn DƯỚI ngưỡng này (theo đơn vị của mặt hàng) thì cảnh báo
    'inventory' => [
        'low_stock_threshold' => (float) env('LOW_STOCK_THRESHOLD', 5),
    ],

];
