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

// Email nhắc giờ chiếu (CINEMA_REMINDER_HOURS trước suất).
Schedule::command('bookings:send-reminders')
    ->name('showtime-reminders')
    ->everyFiveMinutes()
    ->withoutOverlapping();

// Sao lưu CSDL mỗi ngày lúc 02:00, giữ 14 bản.
Schedule::command('db:backup --keep=14')
    ->name('daily-database-backup')
    ->dailyAt('02:00')
    ->withoutOverlapping();

// Gửi lại email vé chưa gửi được (mất mạng, hộp thư chưa cài).
Schedule::command('emails:retry')
    ->name('retry-unsent-emails')
    ->everyFiveMinutes()
    ->withoutOverlapping();

// Xóa ảnh giấy tờ vé ưu đãi 7 ngày sau suất chiếu.
Schedule::command('discount-proofs:prune')
    ->name('prune-discount-proofs')
    ->dailyAt('03:00')
    ->withoutOverlapping();

// Lưu ảnh phim còn thiếu về máy chủ (phim mới thêm, lần trước mất mạng).
Schedule::command('movies:save-images')
    ->name('save-movie-images')
    ->dailyAt('04:00')
    ->withoutOverlapping();
