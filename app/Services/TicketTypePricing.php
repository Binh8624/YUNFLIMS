<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\TicketTypePrice;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Giá vé theo đối tượng. Giá gốc của ghế vẫn do TicketPriceCalculator tính (loại ghế, ngày, giờ...);
 * vé HSSV/U22 hoặc trẻ em lấy mức thấp hơn giữa giá gốc và giá ưu đãi của đối tượng.
 * Nhân viên soát vé kiểm tra giấy tờ (thẻ HSSV, căn cước, giấy khai sinh) khi khách vào phòng.
 */
class TicketTypePricing
{
    public const ADULT = 'adult';
    public const STUDENT = 'student';
    public const CHILD = 'child';

    public const LABELS = [
        self::ADULT => 'Người lớn',
        self::STUDENT => 'HSSV / dưới 22 tuổi',
        self::CHILD => 'Trẻ em dưới 13 tuổi',
    ];

    public const PROOF = [
        self::STUDENT => 'Kiểm tra thẻ học sinh, sinh viên hoặc căn cước (dưới 22 tuổi).',
        self::CHILD => 'Kiểm tra tuổi của trẻ (dưới 13 tuổi), đi cùng người lớn.',
    ];

    /** Phim dành cho mọi lứa tuổi; vé trẻ em chỉ bán cho các phim này. */
    public const CHILD_ALLOWED_RATINGS = ['P', 'K'];

    private ?Collection $settings = null;

    /**
     * Trẻ em dưới 13 tuổi phải đi cùng người lớn: một đơn không được toàn vé trẻ em.
     *
     * @param  iterable<string|null>  $types  loại vé của từng ghế trong đơn
     */
    public static function assertChildAccompanied(iterable $types, string $field = 'ticket_types'): void
    {
        $types = collect($types)->map(fn ($type) => $type ?: self::ADULT);
        if ($types->isNotEmpty() && $types->every(fn ($type) => $type === self::CHILD)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                $field => 'Trẻ em dưới 13 tuổi phải đi cùng người lớn: đơn cần ít nhất một vé không phải vé trẻ em.',
            ]);
        }
    }

    public static function label(?string $type): string
    {
        return self::LABELS[$type ?? self::ADULT] ?? (string) $type;
    }

    /** @return Collection<string, TicketTypePrice> */
    public function settings(): Collection
    {
        return $this->settings ??= TicketTypePrice::query()->get()->keyBy('ticket_type');
    }

    /**
     * Các loại vé đặc biệt đang bán cho suất chiếu này (chưa xét loại ghế).
     *
     * @return array<string, TicketTypePrice>
     */
    public function offersFor(Showtime $showtime): array
    {
        $showtime->loadMissing('movie');
        $offers = [];
        foreach ($this->settings() as $type => $setting) {
            if (! $setting->is_active || ! isset(self::LABELS[$type]) || $type === self::ADULT) {
                continue;
            }
            if ($setting->day_type === 'weekday' && $this->isWeekendOrHoliday($showtime)) {
                continue;
            }
            if ($type === self::CHILD && ! in_array(strtoupper((string) $showtime->movie?->age_rating), self::CHILD_ALLOWED_RATINGS, true)) {
                continue;
            }
            $offers[$type] = $setting;
        }

        return $offers;
    }

    /** Giá vé của một ghế theo loại vé; null nếu loại vé này không dùng được cho ghế / suất chiếu. */
    public function priceFor(Showtime $showtime, string $seatType, float $basePrice, string $ticketType): ?float
    {
        if ($ticketType === self::ADULT) {
            return round($basePrice, 2);
        }

        $setting = $this->offersFor($showtime)[$ticketType] ?? null;
        if (! $setting || ! in_array($seatType, (array) ($setting->seat_types ?? []), true)) {
            return null;
        }

        $amount = (float) $setting->amount;
        $price = match ($setting->adjustment_type) {
            'fixed_price' => $amount,
            'decrease_fixed' => $basePrice - $amount,
            'decrease_percent' => $basePrice * (1 - min(100, $amount) / 100),
            default => $basePrice,
        };

        return round(max(0, min($basePrice, $price)), 2);
    }

    /**
     * Danh sách loại vé chọn được cho từng ghế, kèm giá, để hiển thị cho khách / nhân viên quầy.
     *
     * @return array<int, array<string, float>> seat_id => [ticket_type => price]
     */
    public function choicesForSeats(Showtime $showtime, Collection $seats): array
    {
        $basePrices = app(TicketPriceCalculator::class)->pricesForSeats($showtime, $seats);
        $choices = [];
        foreach ($seats as $seat) {
            $base = (float) $basePrices[$seat->id];
            foreach (array_keys(self::LABELS) as $type) {
                $price = $this->priceFor($showtime, $seat->seat_type, $base, $type);
                if ($price !== null) {
                    $choices[$seat->id][$type] = $price;
                }
            }
        }

        return $choices;
    }

    /**
     * Tính lại giá từng ghế của đơn theo loại vé được chọn rồi lưu. Gọi bên trong transaction đã khóa đơn.
     *
     * @param  array<int|string, string>  $typesBySeatId  seat_id => ticket_type (ghế không có trong mảng là người lớn)
     */
    public function applyToBooking(Booking $booking, array $typesBySeatId): void
    {
        $booking->loadMissing(['showtime.movie', 'bookingSeats.seat']);
        $bookingSeats = $booking->bookingSeats->whereNull('released_at');
        $seats = $bookingSeats->map(fn (BookingSeat $bookingSeat) => $bookingSeat->seat)->filter()->values();
        $choices = $this->choicesForSeats($booking->showtime, $seats);

        $total = 0.0;
        foreach ($bookingSeats as $bookingSeat) {
            $type = (string) ($typesBySeatId[$bookingSeat->seat_id] ?? self::ADULT);
            $price = $choices[$bookingSeat->seat_id][$type] ?? null;
            if ($price === null) {
                $seat = $bookingSeat->seat;
                throw ValidationException::withMessages([
                    'ticket_types' => 'Ghế '.($seat->seat_code ?: $seat->id).' không áp dụng được loại vé "'.self::label($type).'" cho suất chiếu này.',
                ]);
            }
            $bookingSeat->update(['ticket_type' => $type, 'price' => $price]);
            $total += $price;
        }

        $booking->update(['total_amount' => round($total, 2)]);
    }

    /**
     * Gán loại vé theo số lượng (dùng ở quầy): ưu tiên ghế thường rồi tới ghế VIP.
     *
     * @param  array<string, int>  $counts  ticket_type => số vé
     * @return array<int, string> seat_id => ticket_type
     */
    public function assignByCount(Showtime $showtime, Collection $seats, array $counts): array
    {
        $choices = $this->choicesForSeats($showtime, $seats);
        $ordered = $seats->sortBy(fn (Seat $seat) => [$seat->seat_type === 'standard' ? 0 : 1, $seat->id])->values();
        $assigned = [];

        foreach ($counts as $type => $count) {
            $count = (int) $count;
            if ($count <= 0) {
                continue;
            }
            foreach ($ordered as $seat) {
                if ($count === 0) {
                    break;
                }
                if (! isset($assigned[$seat->id]) && isset($choices[$seat->id][$type])) {
                    $assigned[$seat->id] = $type;
                    $count--;
                }
            }
            if ($count > 0) {
                throw ValidationException::withMessages([
                    'ticket_types' => 'Không đủ ghế phù hợp để bán '.((int) $counts[$type]).' vé "'.self::label($type).'" (vé đặc biệt chỉ áp dụng cho một số loại ghế, ngày và phim).',
                ]);
            }
        }

        return $assigned;
    }

    private function isWeekendOrHoliday(Showtime $showtime): bool
    {
        return app(PricingHolidayCalendar::class)->isHoliday($showtime->starts_at)
            || app(CalendarDayService::class)->isWeekend($showtime->starts_at);
    }
}
