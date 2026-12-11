<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Xác định một ngày là cuối tuần hay ngày thường bằng dịch vụ thời gian bên thứ ba (mặc định timeapi.io,
 * endpoint "Conversion/DayOfTheWeek"). Kết quả được cache theo ngày; khi dịch vụ lỗi/mất mạng thì dùng
 * lịch của máy chủ (múi giờ Asia/Ho_Chi_Minh) và ghi log, để việc đặt vé không bao giờ bị chặn.
 */
class CalendarDayService
{
    private const WEEKEND_DAYS = ['saturday', 'sunday'];

    /** @var array<string, array{day: string, weekend: bool, source: string}> */
    private array $memo = [];

    public function isWeekend(CarbonInterface $date): bool
    {
        return $this->describe($date)['weekend'];
    }

    /**
     * @return array{day: string, weekend: bool, source: string}
     */
    public function describe(CarbonInterface $date): array
    {
        $local = $date->copy()->setTimezone(config('app.timezone'));
        $key = $local->toDateString();

        return $this->memo[$key] ??= $this->resolve($local, $key);
    }

    /**
     * @return array{day: string, weekend: bool, source: string}
     */
    private function resolve(CarbonInterface $local, string $key): array
    {
        $fallback = [
            'day' => strtolower($local->englishDayOfWeek),
            'weekend' => $local->isWeekend(),
            'source' => 'local',
        ];

        if (! config('services.time_api.enabled', true)) {
            return $fallback;
        }

        $cached = Cache::get("calendar-day:{$key}");
        if (is_array($cached)) {
            return $cached;
        }
        if (Cache::has("calendar-day:failed:{$key}")) {
            return $fallback;
        }

        $day = $this->fetchDayOfWeek($key);
        if ($day === null) {
            // Không gọi lại dịch vụ lỗi cho cùng ngày trong 10 phút để trang không chậm.
            Cache::put("calendar-day:failed:{$key}", true, now()->addMinutes(10));

            return $fallback;
        }

        $result = [
            'day' => $day,
            'weekend' => in_array($day, self::WEEKEND_DAYS, true),
            'source' => (string) parse_url((string) config('services.time_api.base_url'), PHP_URL_HOST) ?: 'api',
        ];
        if ($result['weekend'] !== $local->isWeekend()) {
            Log::warning('Time API day-of-week differs from server calendar; using the API value.', ['date' => $key, 'api' => $day]);
        }
        Cache::forever("calendar-day:{$key}", $result);

        return $result;
    }

    private function fetchDayOfWeek(string $date): ?string
    {
        $baseUrl = rtrim((string) config('services.time_api.base_url', 'https://timeapi.io/api'), '/');
        $timeout = (int) config('services.time_api.timeout_seconds', 3);

        try {
            $response = Http::acceptJson()
                ->connectTimeout($timeout)
                ->timeout($timeout)
                ->get("{$baseUrl}/Conversion/DayOfTheWeek/{$date}")
                ->throw();
            $day = strtolower(trim((string) ($response->json('dayOfWeek') ?? '')));

            if (! in_array($day, ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'], true)) {
                throw new \UnexpectedValueException('Unexpected dayOfWeek: '.$day);
            }

            return $day;
        } catch (ConnectionException|RequestException|\UnexpectedValueException $exception) {
            Log::warning('Time API unavailable; using the server calendar for weekend pricing.', ['date' => $date, 'message' => $exception->getMessage()]);

            return null;
        } catch (Throwable $exception) {
            Log::warning('Time API error; using the server calendar for weekend pricing.', ['date' => $date, 'message' => $exception->getMessage()]);

            return null;
        }
    }
}
