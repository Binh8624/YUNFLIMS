<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailLog extends Model
{
    public const TYPE_BOOKING_CONFIRMATION = 'booking_confirmation';
    public const TYPE_CONCESSION_CONFIRMATION = 'concession_confirmation';
    public const TYPE_SHOWTIME_REMINDER = 'showtime_reminder';
    public const TYPE_SHOWTIME_CANCELLED = 'showtime_cancelled';

    public const TRIGGER_AUTO = 'auto';
    public const TRIGGER_RESEND = 'resend';

    public const STATUS_QUEUED = 'queued';
    public const STATUS_SENT = 'sent';
    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'type',
        'trigger',
        'booking_id',
        'concession_order_id',
        'requested_by',
        'recipient',
        'subject',
        'status',
        'attempts',
        'error',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'sent_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function concessionOrder(): BelongsTo
    {
        return $this->belongsTo(ConcessionOrder::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** Nhãn hiển thị trong lịch sử email của đơn. */
    public function kindLabel(): string
    {
        return match (true) {
            $this->type === self::TYPE_SHOWTIME_REMINDER => 'Nhắc giờ chiếu',
            $this->type === self::TYPE_SHOWTIME_CANCELLED => 'Báo hủy suất chiếu',
            $this->trigger === self::TRIGGER_RESEND => 'Gửi lại',
            default => 'Tự động',
        };
    }

    /** Lý do gửi lỗi bằng lời dễ hiểu; lỗi gốc (tiếng Anh) chỉ hiện trong phần dành cho kỹ thuật viên. */
    public function friendlyError(): ?string
    {
        if (! $this->error) {
            return null;
        }

        $error = strtolower($this->error);

        return match (true) {
            str_contains($error, 'authenticat') || str_contains($error, 'username and password') || str_contains($error, '535')
                => 'Tài khoản email dùng để gửi bị sai tên đăng nhập hoặc mật khẩu.',
            str_contains($error, 'connection') || str_contains($error, 'could not be established') || str_contains($error, 'timed out') || str_contains($error, 'getaddrinfo')
                => 'Không kết nối được tới máy chủ gửi email. Kiểm tra mạng hoặc cấu hình email.',
            str_contains($error, 'address') && (str_contains($error, 'invalid') || str_contains($error, 'rfc'))
                => 'Địa chỉ email người nhận không hợp lệ.',
            str_contains($error, 'không') || str_contains($error, 'đơn')
                => $this->error,
            default => 'Gửi email không thành công.',
        };
    }
}
