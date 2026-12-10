<?php

namespace App\Services;

use App\Models\PricingHoliday;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use UnexpectedValueException;

class PricingHolidayCalendar
{
    public function isHoliday(string|DateTimeInterface $date): bool
    {
        $day = CarbonImmutable::parse($date, config('app.timezone', 'Asia/Ho_Chi_Minh'));

        return in_array($day->toDateString(), $this->datesForYear((int) $day->year), true);
    }

    /**
     * @return array<int, string>
     */
    public function datesForYear(int $year): array
    {
        $apiDates = Cache::get("pricing-holidays:api:{$year}", []);

        $manualDates = PricingHoliday::query()
            ->whereYear('holiday_date', $year)
            ->orderBy('holiday_date')
            ->pluck('holiday_date')
            // Cột được cast sang Carbon; (string) sẽ ra "Y-m-d H:i:s" và không khớp ngày.
            ->map(fn ($date) => CarbonImmutable::parse($date)->toDateString())
            ->all();

        return array_values(array_unique([...$apiDates, ...$manualDates]));
    }

    public function refreshYear(int $year): bool
    {
        $dates = $this->fetchApiDates($year);

        if ($dates === null) {
            return false;
        }

        Cache::put(
            "pricing-holidays:api:{$year}",
            $dates,
            now()->addSeconds((int) config('services.holidays.cache_seconds', 1209600))
        );

        return true;
    }

    /**
     * @return array<int, string>|null
     */
    private function fetchApiDates(int $year): ?array
    {
        $country = (string) config('services.holidays.country', 'VN');
        $baseUrl = rtrim((string) config(
            'services.holidays.base_url',
            'https://date.nager.at/api/v3/PublicHolidays'
        ), '/');

        try {
            $response = Http::acceptJson()
                ->connectTimeout((int) config('services.holidays.timeout_seconds', 3))
                ->timeout((int) config('services.holidays.timeout_seconds', 3))
                ->get("{$baseUrl}/{$year}/{$country}")
                ->throw();
            $holidays = $response->json();

            if (! is_array($holidays) || $holidays === []) {
                throw new UnexpectedValueException('Holiday API returned an empty or invalid response.');
            }

            $dates = [];
            foreach ($holidays as $holiday) {
                if (
                    ! is_array($holiday)
                    || ($holiday['countryCode'] ?? null) !== $country
                    || ! $this->isValidDate($holiday['date'] ?? null)
                ) {
                    throw new UnexpectedValueException('Holiday API returned an invalid holiday entry.');
                }

                $dates[] = $holiday['date'];
            }

            return array_values(array_unique($dates));
        } catch (ConnectionException|RequestException|InvalidArgumentException|UnexpectedValueException $exception) {
            Log::warning('Holiday API unavailable; using manually configured holidays.', [
                'year' => $year,
                'country' => $country,
                'message' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    private function isValidDate(mixed $date): bool
    {
        if (! is_string($date) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $matches)) {
            return false;
        }

        return checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1]);
    }
}
