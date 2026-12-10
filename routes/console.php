<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Đối soát giao dịch đang chờ với cổng thanh toán, rồi trả ghế của các đơn giữ chỗ đã hết hạn.
Schedule::command('payments:reconcile')
    ->name('reconcile-payments-and-expire-holds')
    ->everyMinute()
    ->withoutOverlapping();
