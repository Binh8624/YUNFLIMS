<?php

return [
    // Mỗi 10.000đ thực trả (vé + đồ ăn − giảm giá) được 1 điểm, tối thiểu 10 điểm/đơn.
    'vnd_per_point' => 10000,
    'min_points_per_order' => 10,

    // Hạng tính theo điểm tích lũy trọn đời (đổi điểm không làm tụt hạng).
    'tiers' => [
        'new' => ['label' => 'Thành viên mới', 'min' => 0, 'multiplier' => 1.0, 'perks' => 'Tích 1 điểm cho mỗi 10.000đ.'],
        'silver' => ['label' => 'Bạc', 'min' => 300, 'multiplier' => 1.1, 'perks' => 'Tích điểm x1,1 và nhận mã ưu đãi dành cho hạng Bạc.'],
        'gold' => ['label' => 'Vàng', 'min' => 1000, 'multiplier' => 1.2, 'perks' => 'Tích điểm x1,2 và ưu đãi dành cho hạng Vàng.'],
        'platinum' => ['label' => 'Bạch kim', 'min' => 2000, 'multiplier' => 1.5, 'perks' => 'Tích điểm x1,5 và ưu đãi cao nhất.'],
    ],

    // Quà đổi điểm: mỗi lần đổi tạo một voucher cá nhân, dùng 1 lần, hạn 30 ngày, trên website.
    'voucher_valid_days' => 30,
    'rewards' => [
        'ticket-50k' => [
            'name' => 'Voucher giảm 50.000đ tiền vé',
            'points' => 300,
            'discount_type' => 'fixed',
            'discount_value' => 50000,
            'max_discount_amount' => null,
            'applies_to' => 'ticket',
        ],
        'free-combo' => [
            'name' => 'Đổi 1 combo bắp nước (tối đa 120.000đ)',
            'points' => 400,
            'discount_type' => 'percentage',
            'discount_value' => 100,
            'max_discount_amount' => 120000,
            'applies_to' => 'concession',
        ],
        'order-20' => [
            'name' => 'Voucher giảm 20% đơn hàng (tối đa 100.000đ)',
            'points' => 600,
            'discount_type' => 'percentage',
            'discount_value' => 20,
            'max_discount_amount' => 100000,
            'applies_to' => 'all',
        ],
    ],

    // Quà sinh nhật: trong tháng sinh nhật, khách nhận 1 voucher cá nhân (1 lần mỗi năm, hết hạn cuối tháng).
    // Chỉ tặng khi ngày sinh đã được khai ít nhất min_days_after_set ngày trước đó.
    'birthday' => [
        'enabled' => env('LOYALTY_BIRTHDAY_ENABLED', true),
        'name' => 'Quà sinh nhật: giảm 50.000đ tiền vé',
        'discount_type' => 'fixed',
        'discount_value' => 50000,
        'max_discount_amount' => null,
        'applies_to' => 'ticket',
        'min_days_after_set' => 30,
    ],
];
