<?php

return [
    // Đoạn đầu sau /api/ → địa chỉ service (tên container trong docker-compose)
    // Ví dụ: /api/users/abc → http://auth-service:8000/api/users/abc
    'routes' => [
        'auth' => env('AUTH_SERVICE_URL', 'http://auth-service:8000'),
        'users' => env('AUTH_SERVICE_URL', 'http://auth-service:8000'),
        'roles' => env('AUTH_SERVICE_URL', 'http://auth-service:8000'),

        // Nhóm làm service khác thêm prefix của mình vào đây
        'menu' => env('RESTAURANT_SERVICE_URL', 'http://restaurant-service:8000'),
        'orders' => env('ORDER_SERVICE_URL', 'http://order-service:8000'),
        'cart' => env('ORDER_SERVICE_URL', 'http://order-service:8000'),      // giỏ hàng (order-service)
        'addresses' => env('ORDER_SERVICE_URL', 'http://order-service:8000'), // sổ địa chỉ khách
        'coupons' => env('ORDER_SERVICE_URL', 'http://order-service:8000'),   // kiểm tra mã giảm giá
        'payments' => env('PAYMENT_SERVICE_URL', 'http://payment-service:8000'),
        'deliveries' => env('DELIVERY_SERVICE_URL', 'http://delivery-service:8000'),
        'ingredients' => env('INVENTORY_SERVICE_URL', 'http://inventory-service:8000'),
    ],

    // Route KHÔNG cần đăng nhập: "METHOD đường-dẫn-sau-/api/", cho phép dấu *
    'public' => [
        'POST auth/register',
        'POST auth/login',
        'POST auth/refresh',   // token gửi lên có thể đã hết hạn → để auth-service tự kiểm tra
        'GET menu*',           // khách xem thực đơn
        'GET payments/vnpay*', // VNPAY gọi về
        'GET deliveries/provinces',   // form địa chỉ giao hàng
        'GET deliveries/districts',
        'GET deliveries/wards',
        'POST deliveries/fee',        // khách xem phí ship
        'POST deliveries/ghn/webhook', // GHN gọi về (delivery-service tự kiểm tra header X-Webhook-Token)
    ],

    // auth-service kiểm tra token
    'verify_url' => env('AUTH_SERVICE_URL', 'http://auth-service:8000').'/internal/verify',
];
