<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Models\EmailLog;
use App\Services\Mail\ConfirmationMailer;
use Illuminate\Console\Command;

/**
 * Gửi email nhắc giờ chiếu cho các đơn đã thanh toán có suất bắt đầu trong CINEMA_REMINDER_HOURS giờ tới.
 * Mỗi đơn chỉ nhắc một lần (email_logs). Đơn mua sát giờ (đã ở trong khung nhắc khi thanh toán)
 * không nhắc nữa vì khách vừa nhận email xác nhận.
 */
class SendShowtimeReminders extends Command
{
    protected $signature = 'bookings:send-reminders';

    protected $description = 'Gửi email nhắc giờ chiếu cho khách trước suất chiếu';

    public function handle(ConfirmationMailer $mailer): int
    {
        $this->info('Đã xếp hàng '.self::queueDue($mailer).' email nhắc giờ chiếu.');

        return self::SUCCESS;
    }

    public static function queueDue(ConfirmationMailer $mailer): int
    {
        $hours = (float) config('cinema.reminder_hours', 2);
        if ($hours <= 0) {
            return 0;
        }

        $windowEnd = now()->addMinutes((int) round($hours * 60));
        $queued = 0;
        Booking::query()
            ->where('status', 'confirmed')
            ->where('payment_status', 'paid')
            ->whereNotNull('user_id')
            ->whereHas('showtime', fn ($showtime) => $showtime
                ->where('status', 'scheduled')
                ->where('starts_at', '>', now())
                ->where('starts_at', '<=', $windowEnd))
            ->whereDoesntHave('emailLogs', fn ($log) => $log->where('type', EmailLog::TYPE_SHOWTIME_REMINDER))
            ->with(['user', 'showtime.movie'])
            ->chunkById(100, function ($bookings) use ($mailer, $hours, &$queued) {
                foreach ($bookings as $booking) {
                    $windowStart = $booking->showtime->starts_at->copy()->subMinutes((int) round($hours * 60));
                    if ($booking->paid_at && $booking->paid_at->gte($windowStart)) {
                        continue;
                    }
                    $queued += $mailer->queueShowtimeReminder($booking) ? 1 : 0;
                }
            });

        return $queued;
    }
}
