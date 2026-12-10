<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_SUCCEEDED = 'succeeded';
    public const STATUS_FAILED = 'failed';
    public const STATUS_TIMEOUT = 'timeout';
    public const STATUS_REFUNDED = 'refunded';

    protected $fillable = [
        'booking_id',
        'concession_order_id',
        'gateway',
        'method',
        'order_ref',
        'transaction_code',
        'amount',
        'currency',
        'status',
        'idempotency_key',
        'request_payload',
        'gateway_response',
        'paid_at',
        'refunded_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'request_payload' => 'array',
            'gateway_response' => 'array',
            'paid_at' => 'datetime',
            'refunded_at' => 'datetime',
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

    public function isForConcessionOrder(): bool
    {
        return $this->booking_id === null && $this->concession_order_id !== null;
    }

    /** Hạn chót hiển thị cho cổng thanh toán (giờ giữ ghế với vé, 15 phút với đơn đồ ăn). */
    public function expiresAt(): \Carbon\CarbonInterface
    {
        return $this->booking?->hold_expires_at
            ?? ($this->created_at ?? now())->copy()->addMinutes(15);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(PaymentRefund::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(PaymentEvent::class);
    }
}
