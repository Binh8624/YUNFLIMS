<?php

return [
    'default' => env('PAYMENT_GATEWAY', 'mock'),

    'refund_cutoff_hours' => (float) env('PAYMENT_REFUND_CUTOFF_HOURS', 0),

    'online_hold_minutes' => (int) env('PAYMENT_ONLINE_HOLD_MINUTES', 15),

    'gateways' => [
        'mock' => [
            'label' => 'Cổng mô phỏng (demo)',
            'enabled' => (bool) env('PAYMENT_MOCK_ENABLED', true),
            'secret' => env('PAYMENT_MOCK_SECRET'),
            'methods' => [
                'mock' => 'Mô phỏng',
            ],
        ],

        'vnpay' => [
            'label' => 'VNPay',
            'enabled' => (bool) env('VNPAY_ENABLED', false),
            'tmn_code' => env('VNPAY_TMN_CODE'),
            'hash_secret' => env('VNPAY_HASH_SECRET'),
            'pay_url' => env('VNPAY_PAY_URL', 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html'),
            'api_url' => env('VNPAY_API_URL', 'https://sandbox.vnpayment.vn/merchant_webapi/api/transaction'),
            'methods' => [
                'vnpay_qr' => 'QR VNPay',
                'vnpay_card' => 'Thẻ / ATM / Ví',
            ],
        ],

        'momo' => [
            'label' => 'Ví MoMo',
            'enabled' => (bool) env('MOMO_ENABLED', false),
            'partner_code' => env('MOMO_PARTNER_CODE'),
            'access_key' => env('MOMO_ACCESS_KEY'),
            'secret_key' => env('MOMO_SECRET_KEY'),
            'store_id' => env('MOMO_STORE_ID', 'YUNFLIMS'),
            'partner_name' => env('MOMO_PARTNER_NAME', 'YUNFLIMS'),
            'endpoint' => env('MOMO_ENDPOINT', 'https://test-payment.momo.vn/v2/gateway/api/create'),
            'refund_endpoint' => env('MOMO_REFUND_ENDPOINT', 'https://test-payment.momo.vn/v2/gateway/api/refund'),
            'query_endpoint' => env('MOMO_QUERY_ENDPOINT', 'https://test-payment.momo.vn/v2/gateway/api/query'),
            'methods' => [
                'momo_wallet' => 'Ví MoMo',
                'momo_atm' => 'Thẻ ATM / Napas',
                'momo_cc' => 'Thẻ quốc tế',
            ],
        ],
    ],
];