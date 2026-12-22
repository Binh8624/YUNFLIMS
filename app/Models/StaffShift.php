<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffShift extends Model
{
    /** Ca mở quá ngần này giờ được báo cho quản lý (thu ngân có thể đã quên đóng ca). */
    public const STALE_AFTER_HOURS = 12;

    protected $fillable = [
        'user_id',
        'cinema_id',
        'opened_at',
        'closed_at',
        'opening_cash',
        'cash_sales',
        'cash_refunds',
        'ticket_revenue',
        'food_revenue',
        'discount_total',
        'ticket_count',
        'booking_count',
        'food_order_count',
        'scan_count',
        'expected_cash',
        'counted_cash',
        'cash_difference',
        'handed_to',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'opening_cash' => 'decimal:2',
            'cash_sales' => 'decimal:2',
            'cash_refunds' => 'decimal:2',
            'ticket_revenue' => 'decimal:2',
            'food_revenue' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'expected_cash' => 'decimal:2',
            'counted_cash' => 'decimal:2',
            'cash_difference' => 'decimal:2',
        ];
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function cinema(): BelongsTo
    {
        return $this->belongsTo(Cinema::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handed_to');
    }
}
