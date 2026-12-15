<?php

/*
|--------------------------------------------------------------------------
| Cổng thanh toán
|--------------------------------------------------------------------------
| Mỗi cổng khai báo 'driver' (class cài đặt App\Services\Payment\PaymentGateway)
| và 'required' (các khóa cấu hình bắt buộc). Cổng chỉ hiện cho khách khi
| enabled = true VÀ đủ mọi khóa bắt buộc. Muốn thêm ZaloPay: viết class
| ZaloPayGateway cài đặt PaymentGateway rồi khai báo thêm một mục ở đây.
*/

return [
    'default' => env('PAYMENT_GATEWAY', 'mock'),

    // Khách tự hủy/hoàn vé online phải trước giờ chiếu ít nhất số giờ này (quầy/quản trị không bị giới hạn).
    'refund_cutoff_hours' => (float) env('PAYMENT_REFUND_CUTOFF_HOURS', 2),

    // Sau bao nhiêu phút một giao dịch pending (cổng không trả kết quả) bị coi là hết hạn.
    'pending_timeout_minutes' => (int) env('PAYMENT_PENDING_TIMEOUT_MINUTES', 30),

    // Khách bỏ dở trang cổng: sau khi hết giờ giữ ghế thêm số phút này, hệ thống hỏi lại cổng
    // và nếu cổng chưa ghi nhận thành công thì hết hạn giao dịch và trả ghế.
    'hold_grace_minutes' => (int) env('PAYMENT_HOLD_GRACE_MINUTES', 5),

    'gateways' => [
        'mock' => [
            'label' => 'Cổng mô phỏng (chỉ dùng thử)',
            'driver' => App\Services\Payment\MockGateway::class,
            // Mặc định chỉ bật ngoài môi trường production.
            'enabled' => (bool) env('PAYMENT_MOCK_ENABLED', env('APP_ENV', 'production') !== 'production'),
            'secret' => env('PAYMENT_MOCK_SECRET'),
            'required' => [],
            'methods' => [
                'mock' => 'Mô phỏng',
            ],
        ],

        'vnpay' => [
            'label' => 'VNPay',
            'driver' => App\Services\Payment\VnpayGateway::class,
            'enabled' => (bool) env('VNPAY_ENABLED', false),
            'tmn_code' => env('VNPAY_TMN_CODE'),
            'hash_secret' => env('VNPAY_HASH_SECRET'),
            'pay_url' => env('VNPAY_PAY_URL', 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html'),
            'api_url' => env('VNPAY_API_URL', 'https://sandbox.vnpayment.vn/merchant_webapi/api/transaction'),
            'required' => ['tmn_code', 'hash_secret'],
            'methods' => [
                'vnpay_qr' => 'QR VNPay',
                'vnpay_card' => 'Thẻ ATM / Ngân hàng / Ví',
            ],
        ],

        'momo' => [
            'label' => 'Ví MoMo',
            'driver' => App\Services\Payment\MomoGateway::class,
            'enabled' => (bool) env('MOMO_ENABLED', false),
            'partner_code' => env('MOMO_PARTNER_CODE'),
            'access_key' => env('MOMO_ACCESS_KEY'),
            'secret_key' => env('MOMO_SECRET_KEY'),
            'endpoint' => env('MOMO_ENDPOINT', 'https://test-payment.momo.vn'),
            'required' => ['partner_code', 'access_key', 'secret_key'],
            'methods' => [
                'momo_wallet' => 'Ví MoMo (QR / ứng dụng)',
                'momo_atm' => 'Thẻ ATM qua MoMo',
            ],
        ],
    ],
];
