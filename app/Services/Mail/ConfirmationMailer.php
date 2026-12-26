<?php

namespace App\Services\Mail;

use App\Jobs\SendConfirmationEmail;
use App\Models\Booking;
use App\Models\ConcessionOrder;
use App\Models\EmailLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Ghi lịch sử và xếp hàng email xác nhận.
 * - Email tự động chỉ tạo MỘT lần cho mỗi đơn (callback lặp không gửi trùng).
 * - Gửi lại có giới hạn: cách nhau tối thiểu RESEND_COOLDOWN_SECONDS và tối đa RESEND_DAILY_LIMIT lần/ngày.
 */
class ConfirmationMailer
{
    public const RESEND_COOLDOWN_SECONDS = 60;
    public const RESEND_DAILY_LIMIT = 5;

    public function queueBookingConfirmation(Booking $booking, string $trigger = EmailLog::TRIGGER_AUTO, ?User $requester = null): ?EmailLog
    {
        $booking->loadMissing('user');
        $recipient = $booking->user?->email;
        if (! $recipient || ! $booking->isPaid()) {
            return null;
        }

        return $this->queue([
            'type' => EmailLog::TYPE_BOOKING_CONFIRMATION,
            'booking_id' => $booking->id,
        ], $recipient, 'Xác nhận đặt vé - ' . $booking->booking_code, $trigger, $requester);
    }

    /** Email nhắc giờ chiếu: mỗi đơn chỉ một lần, chỉ cho đơn đã thanh toán và suất chưa chiếu. */
    public function queueShowtimeReminder(Booking $booking): ?EmailLog
    {
        $booking->loadMissing(['user', 'showtime.movie']);
        $recipient = $booking->user?->email;
        if (! $recipient || ! $booking->isPaid() || ! $booking->showtime?->starts_at?->isFuture()) {
            return null;
        }

        return $this->queue([
            'type' => EmailLog::TYPE_SHOWTIME_REMINDER,
            'booking_id' => $booking->id,
        ], $recipient, 'Nhắc lịch xem phim: '.$booking->showtime->movie->title.' lúc '.$booking->showtime->starts_at->format('H:i d/m'), EmailLog::TRIGGER_AUTO, null);
    }

    /** Email báo suất chiếu bị hủy và đơn đã được hoàn tiền: mỗi đơn chỉ một lần. */
    public function queueShowtimeCancelled(Booking $booking): ?EmailLog
    {
        $booking->loadMissing(['user', 'showtime.movie']);
        $recipient = $booking->user?->email;
        if (! $recipient || $booking->payment_status !== 'refunded') {
            return null;
        }

        return $this->queue([
            'type' => EmailLog::TYPE_SHOWTIME_CANCELLED,
            'booking_id' => $booking->id,
        ], $recipient, 'Suất chiếu bị hủy: '.$booking->showtime->movie->title.' lúc '.$booking->showtime->starts_at->format('H:i d/m'), EmailLog::TRIGGER_AUTO, null);
    }

    public function queueConcessionConfirmation(ConcessionOrder $order, string $trigger = EmailLog::TRIGGER_AUTO, ?User $requester = null): ?EmailLog
    {
        $order->loadMissing('user');
        $recipient = $order->user?->email;
        if (! $recipient || $order->status !== 'paid' || $order->booking_id !== null) {
            return null;
        }

        return $this->queue([
            'type' => EmailLog::TYPE_CONCESSION_CONFIRMATION,
            'concession_order_id' => $order->id,
        ], $recipient, 'Xác nhận đơn đồ ăn - ' . $order->order_code, $trigger, $requester);
    }

    private function queue(array $owner, string $recipient, string $subject, string $trigger, ?User $requester): ?EmailLog
    {
        return DB::transaction(function () use ($owner, $recipient, $subject, $trigger, $requester) {
            $history = EmailLog::query()->where($owner)->lockForUpdate();

            if ($trigger === EmailLog::TRIGGER_AUTO) {
                if ((clone $history)->where('trigger', EmailLog::TRIGGER_AUTO)->exists()) {
                    return null;
                }
            } else {
                $this->assertCanResend(clone $history);
            }

            $log = EmailLog::create($owner + [
                'trigger' => $trigger,
                'requested_by' => $requester?->id,
                'recipient' => $recipient,
                'subject' => $subject,
                'status' => EmailLog::STATUS_QUEUED,
            ]);

            $logId = $log->id;
            DB::afterCommit(fn () => self::deliver($logId));

            return $log;
        }, 3);
    }

    /**
     * Gửi một email đã ghi trong email_logs.
     * - Mặc định (MAIL_SEND_NOW=true): gửi ngay sau khi trả trang cho khách, không cần chạy "php artisan queue:work".
     *   Lỗi gửi (mất mạng, sai mật khẩu hộp thư) để lại trạng thái "đang chờ" và được retryUnsent() thử lại.
     * - MAIL_SEND_NOW=false: xếp vào hàng đợi như cũ, cần chương trình chạy nền.
     * Lỗi gửi mail không bao giờ được làm hỏng luồng thanh toán đã ghi nhận thành công.
     */
    public static function deliver(int $logId): void
    {
        if (! config('mail.send_now', true) || config('queue.default') === 'sync') {
            try {
                SendConfirmationEmail::dispatch($logId);
            } catch (Throwable $exception) {
                report($exception);
            }

            return;
        }

        $send = static function () use ($logId) {
            // Hộp thư vừa lỗi: không thử nữa, email vẫn ở trạng thái chờ và được gửi lại sau.
            if (self::mailIsPaused()) {
                return;
            }
            try {
                SendConfirmationEmail::dispatchSync($logId);
            } catch (Throwable $exception) {
                self::pauseMail();
                report($exception);
            }
        };

        app()->runningInConsole() ? $send() : app()->terminating($send);
    }

    /**
     * Thử gửi lại các email còn đang chờ (lần trước gửi lỗi, hoặc máy tắt giữa chừng).
     * Chỉ dùng khi gửi ngay (MAIL_SEND_NOW=true); có chương trình chạy nền thì hàng đợi tự thử lại.
     */
    public function retryUnsent(int $limit = 3, bool $evenIfPaused = false): int
    {
        if (! config('mail.send_now', true) || (! $evenIfPaused && self::mailIsPaused())) {
            return 0;
        }

        $ids = EmailLog::query()
            ->where('status', EmailLog::STATUS_QUEUED)
            ->where('attempts', '<', SendConfirmationEmail::TRIES)
            ->whereBetween('created_at', [now()->subDays(2), now()->subMinutes(2)])
            ->where('updated_at', '<', now()->subMinutes(2))
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        $tried = 0;
        foreach ($ids as $id) {
            $tried++;
            try {
                SendConfirmationEmail::dispatchSync($id);
            } catch (Throwable $exception) {
                // Lỗi một cái là dừng cả lượt: các email còn lại để lượt sau, không bắt trang chờ thêm.
                self::pauseMail();
                report($exception);
                break;
            }
        }

        return $tried;
    }

    public const PAUSE_CACHE_KEY = 'mail:paused-after-failure';

    public static function mailIsPaused(): bool
    {
        try {
            return \Illuminate\Support\Facades\Cache::has(self::PAUSE_CACHE_KEY);
        } catch (Throwable) {
            return false;
        }
    }

    public static function pauseMail(): void
    {
        $minutes = (int) config('mail.pause_minutes_after_failure', 5);
        if ($minutes <= 0) {
            return;
        }
        try {
            \Illuminate\Support\Facades\Cache::put(self::PAUSE_CACHE_KEY, true, now()->addMinutes($minutes));
        } catch (Throwable) {
            // Không ghi được bộ nhớ đệm thì thôi, lần sau vẫn thử như cũ.
        }
    }

    private function assertCanResend($history): void
    {
        $last = (clone $history)->latest('id')->first();
        if ($last && $last->created_at->gt(now()->subSeconds(self::RESEND_COOLDOWN_SECONDS))) {
            $wait = self::RESEND_COOLDOWN_SECONDS - (int) $last->created_at->diffInSeconds(now());
            throw ValidationException::withMessages([
                'email' => 'Email vừa được gửi. Vui lòng thử lại sau ' . max(1, $wait) . ' giây.',
            ]);
        }

        $today = (clone $history)
            ->where('trigger', EmailLog::TRIGGER_RESEND)
            ->where('created_at', '>=', now()->subDay())
            ->count();
        if ($today >= self::RESEND_DAILY_LIMIT) {
            throw ValidationException::withMessages([
                'email' => 'Bạn đã gửi lại email quá ' . self::RESEND_DAILY_LIMIT . ' lần trong 24 giờ. Vui lòng liên hệ rạp nếu vẫn chưa nhận được.',
            ]);
        }
    }
}
