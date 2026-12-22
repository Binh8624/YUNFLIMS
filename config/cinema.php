<?php

return [
    'opening_time' => env('CINEMA_OPENING_TIME', '08:00'),
    'closing_time' => env('CINEMA_CLOSING_TIME', '23:00'),
    'hold_minutes' => (int) env('CINEMA_HOLD_MINUTES', 10),

    // Giá vé và mã giảm giá dùng chung cho mọi rạp. false: chỉ super admin được sửa.
    'branch_manager_can_edit_prices' => (bool) env('BRANCH_MANAGER_CAN_EDIT_PRICES', false),
    // Gửi email nhắc giờ chiếu trước suất bao nhiêu giờ (0 = tắt).
    'reminder_hours' => (float) env('CINEMA_REMINDER_HOURS', 2),
    // Soát vé mở trước giờ chiếu bao nhiêu phút (0 = không giới hạn).
    'checkin_open_minutes' => (int) env('CINEMA_CHECKIN_OPEN_MINUTES', 60),

    // Khung giờ được xếp suất chiếu trong ngày (giờ:phút). Suất nửa đêm: đặt giờ sớm nhất 00:00.
    'first_showtime_start' => env('SHOWTIME_FIRST_START', '08:00'),
    'last_showtime_start' => env('SHOWTIME_LAST_START', '23:45'),
];
