<?php

namespace App\Services;

use App\Models\PricingBasePrice;
use App\Models\PricingRule;
use App\Models\Seat;
use App\Models\Showtime;
use Illuminate\Support\Collection;

class TicketPriceCalculator
{
    public function basePrices(): array
    {
        $configured = config('pricing.base_prices', [
            'standard' => 80000,
            'vip' => 100000,
            'couple' => 160000,
        ]);
        $stored = PricingBasePrice::query()
            ->pluck('amount', 'seat_type')
            ->all();

        return [
            'price' => (float) ($stored['standard'] ?? $configured['standard']),
            'vip_price' => (float) ($stored['vip'] ?? $configured['vip']),
            'couple_price' => (float) ($stored['couple'] ?? $configured['couple']),
        ];
    }

    /**
     * Giá dự kiến của một suất chưa tạo (để xem trước): giá theo bảng giá + quy tắc giá
     * của ngày/giờ đó, cho ba hạng ghế.
     *
     * @return array{standard: float, vip: float, couple: float}
     */
    public function estimateForSlot(\DateTimeInterface $startsAt, int $formatId, bool $isSpecial = false): array
    {
        $draft = (new Showtime)->forceFill([
            ...$this->basePrices(),
            'format_id' => $formatId,
            'is_special' => $isSpecial,
        ]);
        $draft->starts_at = \Illuminate\Support\Carbon::instance($startsAt);
        $seats = collect(['standard', 'vip', 'couple'])->values()
            ->map(fn ($type, $index) => (new Seat)->forceFill(['id' => $index + 1, 'seat_type' => $type]));
        $prices = $this->pricesForSeats($draft, $seats)->values();

        return ['standard' => $prices[0], 'vip' => $prices[1], 'couple' => $prices[2]];
    }

    public function forSeat(Showtime $showtime, Seat $seat): float
    {
        return $this->pricesForSeats($showtime, collect([$seat]))->get($seat->id);
    }

    public function pricesForSeats(Showtime $showtime, Collection $seats): Collection
    {
        $date = $showtime->starts_at;
        $dateString = $date->toDateString();

        $isHoliday = app(PricingHolidayCalendar::class)->isHoliday($date);

        $dayType = $isHoliday
            ? 'holiday'
            : (app(CalendarDayService::class)->isWeekend($date) ? 'weekend' : 'weekday');

        $time = $date->format('H:i:s');

        $seatTypes = $seats->pluck('seat_type')->unique()->all();

        $rules = PricingRule::query()
            ->where('is_active', true)
            ->where(function ($query) use ($dateString) {
                $query->whereNull('valid_from')
                    ->orWhereDate('valid_from', '<=', $dateString);
            })
            ->where(function ($query) use ($dateString) {
                $query->whereNull('valid_until')
                    ->orWhereDate('valid_until', '>=', $dateString);
            })
            ->where(function ($query) use ($showtime) {
                $query->whereNull('is_special')
                    ->orWhere('is_special', $showtime->is_special);
            })
            ->where(function ($query) use ($seatTypes) {
                $query->whereNull('seat_type')
                    ->orWhereIn('seat_type', $seatTypes);
            })
            ->where(function ($query) use ($showtime) {
                $query->whereNull('format_id')
                    ->orWhere('format_id', $showtime->format_id);
            })
            ->whereIn('day_type', ['any', $dayType])
            ->get();

        return $seats->mapWithKeys(function (Seat $seat) use ($rules, $time, $showtime) {
            $matchingRules = $rules
                ->filter(function (PricingRule $rule) use ($seat, $time) {
                    if (
                        $rule->seat_type !== null
                        && $rule->seat_type !== $seat->seat_type
                    ) {
                        return false;
                    }

                    if ($rule->time_start !== null && $rule->time_end !== null) {
                        $start = $rule->time_start;
                        $end = $rule->time_end;

                        if ($start <= $end) {
                            return $time >= $start && $time <= $end;
                        }

                        return $time >= $start || $time <= $end;
                    }

                    return true;
                })
                ->sort(function (PricingRule $left, PricingRule $right) {
                    return [
                        $right->priority,
                        $this->specificity($right),
                        -$right->id,
                    ] <=> [
                        $left->priority,
                        $this->specificity($left),
                        -$left->id,
                    ];
                });

            return [
                $seat->id => $this->calculate(
                    $showtime->basePriceForSeatType($seat->seat_type),
                    $matchingRules
                ),
            ];
        });
    }

    public function calculate(float $basePrice, Collection $rules): float
    {
        $rule = $rules->first();

        if (! $rule) {
            return \App\Support\PriceLimits::clampSeat($basePrice);
        }

        $amount = (float) $rule->amount;
        $adjustmentType = $rule->adjustment_type;

        if ($adjustmentType === null) {
            $adjustmentType = $rule->amount_type === 'fixed'
                ? 'fixed_price'
                : 'increase_fixed';
        }

        $price = match ($adjustmentType) {
            'fixed_price' => $amount,
            'decrease_fixed' => max(0, $basePrice - $amount),
            'increase_percent' => $basePrice * (1 + ($amount / 100)),
            'decrease_percent' => $basePrice * (1 - ($amount / 100)),
            'increase_fixed' => $basePrice + $amount,
            default => throw new \UnexpectedValueException(
                'Unsupported ticket price adjustment type: '.$adjustmentType
            ),
        };

        // Giữ giá trong mức hợp lý: không có ghế 0 đ, không vượt mức cơ sở dữ liệu chứa được.
        return \App\Support\PriceLimits::clampSeat($price);
    }

    private function specificity(PricingRule $rule): int
    {
        return (int) ($rule->seat_type !== null)
            + (int) ($rule->format_id !== null)
            + (int) ($rule->day_type !== 'any')
            + (int) ($rule->time_start !== null)
            + (int) ($rule->is_special !== null)
            + (int) ($rule->valid_from !== null || $rule->valid_until !== null);
    }
}