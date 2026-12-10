<?php

return [
    'opening_time' => env('CINEMA_OPENING_TIME', '08:00'),
    'closing_time' => env('CINEMA_CLOSING_TIME', '23:00'),
    'hold_minutes' => (int) env('CINEMA_HOLD_MINUTES', 10),
];
