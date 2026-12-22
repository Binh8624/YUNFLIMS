<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Showtime extends Model
{
    /** Suất đã bắt đầu vẫn được hủy vì sự cố (hoàn tiền cả vé đã soát) trong ngần này ngày sau giờ kết thúc. */
    public const INCIDENT_REFUND_DAYS = 3;

    /** Suất đang chiếu hoặc vừa chiếu xong gặp sự cố (hỏng máy chiếu, mất điện...): được hủy và hoàn tiền. */
    public function canBeCancelledForIncident(): bool
    {
        return $this->status === 'scheduled' && $this->isWithinIncidentWindow();
    }

    /** Đã bắt đầu và chưa quá INCIDENT_REFUND_DAYS ngày sau giờ kết thúc (kể cả suất vừa bị hủy vì sự cố). */
    public function isWithinIncidentWindow(): bool
    {
        return $this->starts_at !== null && ! $this->starts_at->isFuture()
            && $this->ends_at !== null && $this->ends_at->gte(now()->subDays(self::INCIDENT_REFUND_DAYS));
    }

    protected $fillable = [
        'movie_id',
        'room_id',
        'format_id',
        'starts_at',
        'ends_at',
        'price',
        'vip_price',
        'couple_price',
        'is_special',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'price' => 'decimal:2',
            'vip_price' => 'decimal:2',
            'couple_price' => 'decimal:2',
            'is_special' => 'boolean',
        ];
    }

    public function basePriceForSeatType(string $seatType): float
    {
        return match ($seatType) {
            'vip' => (float) ($this->vip_price ?? $this->price),
            'couple' => (float) ($this->couple_price ?? $this->price),
            default => (float) $this->price,
        };
    }

    public function movie(): BelongsTo
    {
        return $this->belongsTo(Movie::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function format(): BelongsTo
    {
        return $this->belongsTo(Format::class);
    }

    /**
     * Các đơn đặt vé của suất chiếu.
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * Các ghế được đặt trong suất chiếu.
     */
    public function bookingSeats(): HasMany
    {
        return $this->hasMany(BookingSeat::class);
    }

    /** Thời điểm bắt đầu cho soát vé (null = không giới hạn). */
    public function checkinOpensAt(): ?\Carbon\CarbonInterface
    {
        $minutes = (int) config('cinema.checkin_open_minutes', 60);

        return $minutes > 0 ? $this->starts_at->copy()->subMinutes($minutes) : null;
    }

    public function checkinNotOpenMessage(): ?string
    {
        $opensAt = $this->checkinOpensAt();

        return $opensAt && now()->lt($opensAt)
            ? 'Chưa đến giờ soát vé. Soát vé mở từ '.$opensAt->format('H:i d/m/Y').'.'
            : null;
    }
}
