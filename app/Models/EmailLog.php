<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailLog extends Model
{
    public const TYPE_BOOKING_CONFIRMATION = 'booking_confirmation';
    public const TYPE_CONCESSION_CONFIRMATION = 'concession_confirmation';
    public const TYPE_SHOWTIME_REMINDER = 'showtime_reminder';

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
            $this->trigger === self::TRIGGER_RESEND => 'Gửi lại',
            default => 'Tự động',
        };
    }
}
