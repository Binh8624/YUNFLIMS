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

    /** Hoàn qua cổng thanh toán (VNPay, MoMo...). */
    public const METHOD_GATEWAY = 'gateway';
    /** Rạp tự chuyển khoản trả khách (khách đã trả bằng chuyển khoản ngân hàng). */
    public const METHOD_BANK_TRANSFER = 'bank_transfer';
    /** Quầy trả tiền mặt (khách đã trả tiền mặt tại quầy). */
    public const METHOD_CASH = 'cash';

    protected $fillable = [
        'payment_id',
        'booking_id',
        'concession_order_id',
        'cinema_id',
        'amount',
        'status',
        'method',
        'idempotency_key',
        'reason',
        'requested_by',
        'gateway_refund_id',
        'gateway_response',
        'requested_at',
        'processed_at',
        'processed_by',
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

    public function concessionOrder(): BelongsTo
    {
        return $this->belongsTo(ConcessionOrder::class);
    }

    public function cinema(): BelongsTo
    {
        return $this->belongsTo(Cinema::class);
    }

    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    /** Khoản rạp phải tự trả tay cho khách (tiền mặt hoặc tự chuyển khoản), chưa trả. */
    public function isWaitingManualPayout(): bool
    {
        return $this->status === self::STATUS_REQUESTED && $this->method !== self::METHOD_GATEWAY;
    }

    public function scopeWaitingManualPayout($query)
    {
        return $query->where('status', self::STATUS_REQUESTED)->where('method', '!=', self::METHOD_GATEWAY);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
