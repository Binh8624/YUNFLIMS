<?php

namespace App\Jobs;

use App\Mail\BookingConfirmedMail;
use App\Mail\ConcessionOrderPaidMail;
use App\Mail\ShowtimeCancelledMail;
use App\Mail\ShowtimeReminderMail;
use App\Models\Booking;
use App\Models\ConcessionOrder;
use App\Models\EmailLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/** Gửi một email xác nhận đã ghi trong email_logs và cập nhật kết quả gửi. */
class SendConfirmationEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(public int $emailLogId) {}

    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(): void
    {
        $log = EmailLog::find($this->emailLogId);
        if (! $log || $log->status === EmailLog::STATUS_SENT) {
            return;
        }

        $log->increment('attempts');

        try {
            $mailable = match ($log->type) {
                EmailLog::TYPE_BOOKING_CONFIRMATION => new BookingConfirmedMail(
                    Booking::findOrFail($log->booking_id)
                ),
                EmailLog::TYPE_SHOWTIME_REMINDER => new ShowtimeReminderMail(
                    Booking::findOrFail($log->booking_id)
                ),
                EmailLog::TYPE_SHOWTIME_CANCELLED => new ShowtimeCancelledMail(
                    Booking::findOrFail($log->booking_id)
                ),
                EmailLog::TYPE_CONCESSION_CONFIRMATION => new ConcessionOrderPaidMail(
                    ConcessionOrder::findOrFail($log->concession_order_id)
                ),
            };

            Mail::to($log->recipient)->send($mailable);
        } catch (Throwable $exception) {
            $log->update([
                'status' => $this->isFinalAttempt() ? EmailLog::STATUS_FAILED : EmailLog::STATUS_QUEUED,
                'error' => Str::limit($exception->getMessage(), 1000),
            ]);

            throw $exception;
        }

        $log->update([
            'status' => EmailLog::STATUS_SENT,
            'sent_at' => now(),
            'error' => null,
        ]);
    }

    private function isFinalAttempt(): bool
    {
        return $this->job === null
            || $this->job->getConnectionName() === 'sync'
            || $this->attempts() >= $this->tries;
    }

    public function failed(Throwable $exception): void
    {
        EmailLog::whereKey($this->emailLogId)->update([
            'status' => EmailLog::STATUS_FAILED,
            'error' => Str::limit($exception->getMessage(), 1000),
        ]);
    }
}
