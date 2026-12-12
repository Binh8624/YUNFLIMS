<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class HolidayService
{
    public function isWeekendOrHoliday(Carbon $date): array
    {
        $isWeekend = $date->isWeekend();
        $isHoliday = $this->isHolidayFromProvider($date);

        return [
            'is_weekend' => $isWeekend,
            'is_holiday' => $isHoliday,
            'day_type' => $isHoliday ? 'holiday' : ($isWeekend ? 'weekend' : 'weekday'),
        ];
    }

    private function isHolidayFromProvider(Carbon $date): bool
    {
        $baseUrl = rtrim((string) config('services.holidays.base_url', 'https://date.nager.at/api/v3'), '/');

        try {
            $response = Http::timeout(5)->get($baseUrl.'/PublicHolidays/'.$date->year.'/VN');
            if (! $response->successful()) {
                return false;
            }

            return collect($response->json())
                ->contains(fn ($holiday) => ($holiday['date'] ?? null) === $date->toDateString());
        } catch (\Throwable $exception) {
            Log::warning('Không thể lấy dữ liệu ngày lễ từ dịch vụ bên thứ ba.', [
                'date' => $date->toDateString(),
                'error' => $exception->getMessage(),
            ]);

            return false;
        }
    }
}
