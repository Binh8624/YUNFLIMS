<?php

namespace App\Console\Commands;

use App\Services\Mail\ConfirmationMailer;
use Illuminate\Console\Command;

/** Thử gửi lại email vé còn đang chờ (lần trước gửi lỗi). Trang web cũng tự làm việc này 5 phút một lần. */
class RetryUnsentEmails extends Command
{
    protected $signature = 'emails:retry';

    protected $description = 'Gửi lại các email vé chưa gửi được';

    public function handle(ConfirmationMailer $mailer): int
    {
        $count = $mailer->retryUnsent(50, true);
        $this->info($count === 0 ? 'Không có email nào cần gửi lại.' : "Đã thử gửi lại {$count} email.");

        return self::SUCCESS;
    }
}
