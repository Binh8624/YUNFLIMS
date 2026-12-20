<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentRefund extends Model
{
    public const STATUS_REQUESTED = 'requested';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_SUCCEEDED = 'succeeded';
    public const STATUS_FAILED = 'failed';
    /** Chuyển khoản ngân hàng: vé đã hủy, rạp còn phải tự chuyển trả tiền cho khách. */
    public const STATUS_AWAITING_TRANSFER = 'awaiting_transfer';

    /** Hoàn tiền đã chốt: cổng đã trả tiền, hoặc vé đã hủy và chờ rạp chuyển khoản trả. */
    public const SETTLED_STATUSES = [self::STATUS_SUCCEEDED, self::STATUS_AWAITING_TRANSFER];

    protected $fillable = [
        'payment_id',
        'booking_id',
        'amount',
        'status',
        'idempotency_key',
        'reason',
        'requested_by',
        'gateway_refund_id',
        'gateway_response',
        'requested_at',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'gateway_response' => 'array',
            'requested_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function isSettled(): bool
    {
        return in_array($this->status, self::SETTLED_STATUSES, true);
    }

    public function isAwaitingTransfer(): bool
    {
        return $this->status === self::STATUS_AWAITING_TRANSFER;
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
