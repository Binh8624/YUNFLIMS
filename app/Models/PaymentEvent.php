<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentEvent extends Model
{
    public const OUTCOME_PROCESSED = 'processed';
    public const OUTCOME_DUPLICATE = 'duplicate';
    public const OUTCOME_ALREADY_FINAL = 'already_final';
    public const OUTCOME_INVALID_SIGNATURE = 'invalid_signature';
    public const OUTCOME_ORDER_NOT_FOUND = 'order_not_found';
    public const OUTCOME_INVALID_AMOUNT = 'invalid_amount';
    /** Tiền chuyển sai số đã được nhân viên xử lý xong. */
    public const OUTCOME_AMOUNT_RESOLVED = 'amount_resolved';
    public const OUTCOME_PENDING = 'pending';
    public const OUTCOME_LATE_SUCCESS = 'late_success';

    /** Kết quả của lần xử lý hiện tại (không lưu): duplicate khi callback bị gửi lặp. */
    public ?string $currentOutcome = null;

    protected $fillable = [
        'payment_id',
        'gateway',
        'event_hash',
        'signature_valid',
        'outcome',
        'raw_payload',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'signature_valid' => 'boolean',
            'raw_payload' => 'array',
            'processed_at' => 'datetime',
        ];
    }

    /** Khách chuyển khoản thật nhưng sai số tiền, chưa ai xử lý. */
    public function scopeWrongTransfer($query)
    {
        return $query->where('gateway', \App\Services\Payment\BankTransferGateway::NAME)
            ->where('signature_valid', true)
            ->where('outcome', self::OUTCOME_INVALID_AMOUNT)
            ->whereNotNull('payment_id');
    }

    /** Số tiền thật đã vào tài khoản (báo có của ngân hàng). */
    public function receivedAmount(): float
    {
        return max(0, round((float) ($this->raw_payload['transferAmount'] ?? 0), 2));
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
