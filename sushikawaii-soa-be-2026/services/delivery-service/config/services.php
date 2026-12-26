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

    /*
     * GIAO HÀNG NHANH (GHN) – https://developer.ghn.vn
     * Staging (test, không mất tiền): https://dev-online-gateway.ghn.vn/shiip/public-api
     * Production:                     https://online-gateway.ghn.vn/shiip/public-api
     */
    'ghn' => [
        'base_url' => env('GHN_BASE_URL', 'https://dev-online-gateway.ghn.vn/shiip/public-api'),
        'token' => env('GHN_TOKEN'),
        'shop_id' => (int) env('GHN_SHOP_ID'),

        // Địa chỉ LẤY HÀNG = địa chỉ nhà hàng (tra bằng API tỉnh / quận / phường)
        'from_district_id' => (int) env('GHN_FROM_DISTRICT_ID'),
        'from_ward_code' => env('GHN_FROM_WARD_CODE'),

        // Gói hàng: mỗi suất ~400g, hộp 30 x 20 x 10 cm
        'portion_weight' => (int) env('GHN_PORTION_WEIGHT', 400),
        'box' => ['length' => 30, 'width' => 20, 'height' => 10],

        // Header bí mật GHN gửi kèm webhook (cấu hình "custom header" trên trang GHN) – để trống = không kiểm tra
        'webhook_token' => env('GHN_WEBHOOK_TOKEN'),
    ],

    // Báo order-service khi GHN giao xong (giống SERVICE_INTERNAL_TOKEN của order / payment / inventory)
    'order' => ['url' => env('ORDER_SERVICE_URL', 'http://order-service:8000')],
    'internal' => ['token' => env('SERVICE_INTERNAL_TOKEN')],

];
