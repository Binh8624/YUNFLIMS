<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\SvgWriter;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

class Booking extends Model
{
    public const MAX_ACTIVE_HOLDS_PER_USER = 3;

    protected $fillable = [
        'user_id',
        'showtime_id',
        'booking_code',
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
    ];

    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'hold_expires_at' => 'datetime',
            'ticket_used_at' => 'datetime',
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

    public static function releaseExpiredHolds(): int
    {
        return DB::transaction(function () {
            $expiredBookings = self::query()
                ->where('status', 'pending')
                ->whereNotNull('hold_expires_at')
                ->where('hold_expires_at', '<=', now())
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($expiredBookings->isEmpty()) {
                return 0;
            }

            $pendingPaymentBookingIds = Payment::query()
                ->whereIn('booking_id', $expiredBookings->modelKeys())
                ->where('status', Payment::STATUS_PENDING)
                ->pluck('booking_id')
                ->map(fn ($bookingId) => (int) $bookingId)
                ->all();

            $expiredIds = $expiredBookings
                ->reject(fn (Booking $booking) => in_array(
                    (int) $booking->id,
                    $pendingPaymentBookingIds,
                    true
                ))
                ->modelKeys();

            if ($expiredIds === []) {
                return 0;
            }

            self::whereIn('id', $expiredIds)->update([
                'status' => 'cancelled',
                'payment_status' => 'timeout',
                'ticket_status' => 'cancelled',
            ]);
            Payment::whereIn('booking_id', $expiredIds)
                ->where('status', Payment::STATUS_PENDING)
                ->update(['status' => Payment::STATUS_TIMEOUT]);
            BookingSeat::whereIn('booking_id', $expiredIds)
                ->whereNull('released_at')
                ->update(['released_at' => now()]);
            \App\Models\ConcessionOrder::whereIn('booking_id', $expiredIds)
                ->whereIn('payment_status', ['pending', 'unpaid'])
                ->update([
                    'status' => 'cancelled',
                    'payment_status' => 'cancelled',
                ]);

            return count($expiredIds);
        }, 3);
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

    public function concessionOrder(): HasOne
    {
        return $this->hasOne(ConcessionOrder::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(PaymentRefund::class);
    }
}