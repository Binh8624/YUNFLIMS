<?php

return [
    'opening_time' => env('CINEMA_OPENING_TIME', '08:00'),
    'closing_time' => env('CINEMA_CLOSING_TIME', '23:00'),
    'hold_minutes' => (int) env('CINEMA_HOLD_MINUTES', 10),
    // Soát vé mở trước giờ chiếu bao nhiêu phút (0 = không giới hạn).
    'checkin_open_minutes' => (int) env('CINEMA_CHECKIN_OPEN_MINUTES', 60),
];
