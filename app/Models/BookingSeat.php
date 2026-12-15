<?php

namespace App\Models;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\SvgWriter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class BookingSeat extends Model
{
    protected $fillable = [
        'booking_id',
        'showtime_id',
        'seat_id',
        'price',
        'ticket_type',
        'ticket_code',
        'ticket_status',
        'ticket_used_at',
        'checked_in_by',
        'released_at',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'ticket_used_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Mỗi ghế đã đặt là một vé riêng, luôn cần mã vé để in QR / soát vé.
        static::creating(function (BookingSeat $bookingSeat) {
            $bookingSeat->ticket_code ??= self::generateTicketCode();
            $bookingSeat->ticket_status ??= 'available';
        });
    }

    public static function generateTicketCode(): string
    {
        do {
            $code = 'YF-T-'.Str::upper(Str::random(32));
        } while (self::where('ticket_code', $code)->exists());

        return $code;
    }

    public function qrSvg(): string
    {
        return Builder::create()
            ->writer(new SvgWriter)
            ->data(route('tickets.verify', $this->ticket_code))
            ->size(180)
            ->margin(8)
            ->build()
            ->getString();
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function showtime(): BelongsTo
    {
        return $this->belongsTo(Showtime::class);
    }

    public function seat(): BelongsTo
    {
        return $this->belongsTo(Seat::class);
    }

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_in_by');
    }
}