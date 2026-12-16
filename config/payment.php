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

// Mã BIN NAPAS của các ngân hàng thường dùng, để chỉ cần ghi VIETQR_BANK=BIDV trong .env.
$vietQrBanks = [
    'VCB' => ['bin' => '970436', 'name' => 'Vietcombank'],
    'BIDV' => ['bin' => '970418', 'name' => 'BIDV'],
    'CTG' => ['bin' => '970415', 'name' => 'VietinBank'],
    'AGRIBANK' => ['bin' => '970405', 'name' => 'Agribank'],
    'MB' => ['bin' => '970422', 'name' => 'MB Bank'],
    'TCB' => ['bin' => '970407', 'name' => 'Techcombank'],
    'ACB' => ['bin' => '970416', 'name' => 'ACB'],
    'VPB' => ['bin' => '970432', 'name' => 'VPBank'],
    'TPB' => ['bin' => '970423', 'name' => 'TPBank'],
    'STB' => ['bin' => '970403', 'name' => 'Sacombank'],
    'VIB' => ['bin' => '970441', 'name' => 'VIB'],
    'HDB' => ['bin' => '970437', 'name' => 'HDBank'],
    'SHB' => ['bin' => '970443', 'name' => 'SHB'],
    'MSB' => ['bin' => '970426', 'name' => 'MSB'],
    'OCB' => ['bin' => '970448', 'name' => 'OCB'],
    'SEAB' => ['bin' => '970440', 'name' => 'SeABank'],
    'EIB' => ['bin' => '970431', 'name' => 'Eximbank'],
    'LPB' => ['bin' => '970449', 'name' => 'LPBank'],
];
$vietQrBank = $vietQrBanks[strtoupper((string) env('VIETQR_BANK', ''))] ?? null;

return [
    'default' => env('PAYMENT_GATEWAY', 'vietqr'),

    // Khách tự hủy/hoàn vé online phải trước giờ chiếu ít nhất số giờ này (quầy/quản trị không bị giới hạn).
    'refund_cutoff_hours' => (float) env('PAYMENT_REFUND_CUTOFF_HOURS', 2),

    // Sau bao nhiêu phút một giao dịch pending (cổng không trả kết quả) bị coi là hết hạn.
    'pending_timeout_minutes' => (int) env('PAYMENT_PENDING_TIMEOUT_MINUTES', 30),

    // Khách bỏ dở trang cổng: sau khi hết giờ giữ ghế thêm số phút này, hệ thống hỏi lại cổng
    // và nếu cổng chưa ghi nhận thành công thì hết hạn giao dịch và trả ghế.
    'hold_grace_minutes' => (int) env('PAYMENT_HOLD_GRACE_MINUTES', 5),

    'gateways' => [
        // Chuyển khoản ngân hàng bằng mã VietQR: tiền vào thẳng tài khoản của rạp.
        // Xác nhận: nhân viên bấm "Đã nhận tiền" trong khu nhân viên, hoặc tự động
        // khi dịch vụ báo số dư SePay gọi về (cần VIETQR_WEBHOOK_KEY).
        'vietqr' => [
            'label' => 'Chuyển khoản ngân hàng',
            'driver' => App\Services\Payment\BankTransferGateway::class,
            'enabled' => (bool) env('VIETQR_ENABLED', true),
            'bank_bin' => env('VIETQR_BANK_BIN') ?: ($vietQrBank['bin'] ?? null),
            'bank_name' => env('VIETQR_BANK_NAME') ?: ($vietQrBank['name'] ?? null),
            'account_no' => env('VIETQR_ACCOUNT_NO'),
            'account_name' => env('VIETQR_ACCOUNT_NAME'),
            'webhook_key' => env('VIETQR_WEBHOOK_KEY'),
            'required' => ['bank_bin', 'account_no', 'account_name'],
            'methods' => [
                'vietqr' => 'Chuyển khoản ngân hàng (quét mã QR)',
            ],
        ],

        'mock' => [
            // Chỉ tài khoản nhân viên/quản trị thấy, để thử trên máy; khách hàng không bao giờ thấy.
            'label' => 'Cổng mô phỏng (chỉ dùng thử)',
            'driver' => App\Services\Payment\MockGateway::class,
            // Mặc định chỉ bật ngoài môi trường production.
            'enabled' => (bool) env('PAYMENT_MOCK_ENABLED', env('APP_ENV', 'production') !== 'production'),
            'secret' => env('PAYMENT_MOCK_SECRET'),
            'required' => [],
            'methods' => [
                'mock' => 'Cổng mô phỏng (chỉ nhân viên dùng thử)',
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
                'vnpay_card' => 'Thẻ ATM, ngân hàng hoặc ví qua VNPay',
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
            // Máy chủ thử của MoMo hay chậm: chờ lâu hơn và thử lại khi rớt kết nối.
            'timeout' => (int) env('MOMO_TIMEOUT', 40),
            'required' => ['partner_code', 'access_key', 'secret_key'],
            'methods' => [
                'momo_wallet' => 'Ví MoMo (quét mã hoặc mở ứng dụng)',
                'momo_atm' => 'Thẻ ATM qua MoMo',
            ],
        ],
    ],
];
