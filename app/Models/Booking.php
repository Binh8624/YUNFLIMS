<?php

namespace App\Models;

use App\Services\Booking\BookingReleaser;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\SvgWriter;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Booking extends Model
{
    /** Số đơn giữ ghế (chưa thanh toán) tối đa mà một khách được giữ cùng lúc. */
    public const MAX_ACTIVE_HOLDS_PER_USER = 3;

    protected $fillable = [
        'user_id',
        'sold_by',
        'checked_in_by',
        'showtime_id',
        'booking_code',
        'customer_name',
        'promotion_id',
        'discount_amount',
        'customer_phone',
        'pos_request_key',
        'total_amount',
        'status',
        'payment_method',
        'payment_status',
        'payment_reference',
        'paid_at',
        'qr_code',
        'hold_expires_at',
        'ticket_status',
        'ticket_used_at',
        'checkin_count',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
        'points_earned',
        'tickets_printed_at',
        'tickets_printed_by',
    ];

    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'hold_expires_at' => 'datetime',
            'ticket_used_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'points_earned' => 'integer',
            'tickets_printed_at' => 'datetime',
        ];
    }

    public static function generateBookingCode(): string
    {
        do {
            $code = 'YF-' . strtoupper(Str::random(12));
        } while (self::where('booking_code', $code)->exists());

        return $code;
    }

    public static function generateQrSvg(string $value): string
    {
        return Builder::create()
            ->writer(new SvgWriter)
            ->data(route('tickets.verify', ['bookingCode' => $value]))
            ->size(240)
            ->margin(10)
            ->build()
            ->getString();
    }

    /**
     * Hủy mọi đơn giữ ghế đã hết hạn (trừ đơn đang chờ cổng thanh toán trả kết quả).
     */
    public static function releaseExpiredHolds(): int
    {
        return app(BookingReleaser::class)->releaseExpiredHolds();
    }

    /**
     * Đơn đang chiếm ghế: đã xác nhận, đang giữ ghế còn hạn, hoặc hết hạn giữ nhưng
     * vẫn còn giao dịch cổng thanh toán chờ kết quả (ghế chưa được trả, cổng có thể
     * báo thành công bất cứ lúc nào). Ghế chỉ được trả khi giao dịch đó hết hạn.
     */
    public function scopeOccupyingSeats(EloquentBuilder $query): EloquentBuilder
    {
        return $query->where(function (EloquentBuilder $query) {
            $query->where('status', 'confirmed')
                ->orWhere(function (EloquentBuilder $query) {
                    $query->where('status', 'pending')
                        ->where(function (EloquentBuilder $query) {
                            $query->where(function (EloquentBuilder $query) {
                                $query->whereNotNull('hold_expires_at')
                                    ->where('hold_expires_at', '>', now());
                            })->orWhereHas('payments', fn ($payment) => $payment->where('status', Payment::STATUS_PENDING));
                        });
                });
        });
    }

    /** Đơn đang giữ ghế còn hạn của một khách. */
    public function scopeActiveHolds(EloquentBuilder $query): EloquentBuilder
    {
        return $query->where('status', 'pending')
            ->whereNotNull('hold_expires_at')
            ->where('hold_expires_at', '>', now());
    }

    public function isPaid(): bool
    {
        return $this->status === 'confirmed' && $this->payment_status === 'paid';
    }

    /** Hạn khách tự hủy/hoàn vé online (PAYMENT_REFUND_CUTOFF_HOURS trước giờ chiếu). */
    public function customerRefundDeadline(): ?\Carbon\CarbonInterface
    {
        $startsAt = $this->showtime?->starts_at;

        return $startsAt?->copy()->subMinutes((int) round((float) config('payment.refund_cutoff_hours', 2) * 60));
    }

    public function holdHasExpired(): bool
    {
        return ! $this->hold_expires_at || $this->hold_expires_at->lte(now());
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function showtime(): BelongsTo
    {
        return $this->belongsTo(Showtime::class);
    }

    public function bookingSeats(): HasMany
    {
        return $this->hasMany(BookingSeat::class);
    }

    public function concessionOrders(): HasMany
    {
        return $this->hasMany(ConcessionOrder::class);
    }

    /** Tên hiển thị của khách: đơn tại quầy dùng tên khách nhập, đơn online dùng tài khoản. */
    public function customerDisplayName(): string
    {
        return $this->customer_name
            ?: ($this->user?->name ?? ($this->user_id ? 'Tài khoản đã xóa' : 'Khách tại quầy'));
    }

    /** Tiền đồ ăn kèm đơn (bỏ qua đơn đồ ăn đã hủy). */
    public function concessionTotal(): float
    {
        $orders = $this->relationLoaded('concessionOrders')
            ? $this->concessionOrders
            : $this->concessionOrders()->get();

        return round((float) $orders->where('status', '!=', 'cancelled')->sum('total_amount'), 2);
    }

    /** Tổng khách phải trả: tiền vé + đồ ăn − giảm giá. */
    public function grandTotal(): float
    {
        return round(max(0, (float) $this->total_amount + $this->concessionTotal() - (float) ($this->discount_amount ?? 0)), 2);
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    /**
     * Ghế vé HSSV / dưới 22 tuổi còn thiếu ảnh giấy tờ (chưa được thanh toán khi còn thiếu).
     *
     * @return list<string> mã ghế
     */
    public function seatsMissingProof(): array
    {
        return $this->bookingSeats()
            ->whereNull('released_at')
            ->where('ticket_type', \App\Services\TicketTypePricing::STUDENT)
            ->whereNull('proof_path')
            ->with('seat')
            ->get()
            ->map(fn ($bookingSeat) => $bookingSeat->seat?->seat_code ?? (string) $bookingSeat->seat_id)
            ->values()
            ->all();
    }

    /**
     * Ghế đang giữ nhưng rạp vừa khóa (ghế hỏng, sửa chữa): không cho thanh toán ghế đó.
     *
     * @return list<string> mã ghế
     */
    public function lockedHeldSeatCodes(): array
    {
        return $this->bookingSeats()
            ->whereNull('released_at')
            ->whereHas('seat', fn ($query) => $query->where('is_active', false))
            ->with('seat')
            ->get()
            ->map(fn ($bookingSeat) => $bookingSeat->seat?->seat_code ?? (string) $bookingSeat->seat_id)
            ->values()
            ->all();
    }

    public function ticketPrinter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tickets_printed_by');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sold_by');
    }

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_in_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function emailLogs(): HasMany
    {
        return $this->hasMany(EmailLog::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(PaymentRefund::class);
    }
}
