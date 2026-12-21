<?php

namespace App\Models;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\SvgWriter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ConcessionOrder extends Model
{
    /** Số đơn đồ ăn mua riêng chưa thanh toán tối đa của một khách. */
    public const MAX_PENDING_PER_USER = 3;

    /** Đơn đồ ăn mua riêng chưa thanh toán quá số giờ này thì tự hủy. */
    public const PENDING_EXPIRE_HOURS = 24;

    protected $fillable = [
        'order_code',
        'user_id',
        'booking_id',
        'created_by',
        'cinema_id',
        'paid_by',
        'prepared_by',
        'ready_by',
        'fulfilled_by',
        'cancelled_by',
        'customer_name',
        'customer_phone',
        'pos_request_key',
        'total_amount',
        'status',
        'fulfillment_status',
        'payment_method',
        'paid_at',
        'prepared_at',
        'ready_at',
        'fulfilled_at',
        'cancelled_at',
        'cancellation_reason',
    ];

    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'prepared_at' => 'datetime',
            'ready_at' => 'datetime',
            'fulfilled_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public static function generateOrderCode(): string
    {
        do {
            $code = 'YF-F-'.strtoupper(\Illuminate\Support\Str::random(24));
        } while (self::where('order_code', $code)->exists());

        return $code;
    }

    public function qrSvg(): string
    {
        return Builder::create()
            ->writer(new SvgWriter)
            ->data(route('concession-orders.verify', $this->order_code))
            ->size(240)
            ->margin(10)
            ->build()
            ->getString();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function paidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function preparedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function readyBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ready_by');
    }

    public function fulfilledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fulfilled_by');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ConcessionOrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function emailLogs(): HasMany
    {
        return $this->hasMany(EmailLog::class);
    }

    public function cinema(): BelongsTo
    {
        return $this->belongsTo(Cinema::class);
    }
}
