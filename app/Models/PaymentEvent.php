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

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
