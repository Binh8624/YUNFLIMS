<?php

namespace App\Console\Commands;

use App\Services\PricingHolidayCalendar;
use Illuminate\Console\Command;

class SyncPricingHolidays extends Command
{
    protected $signature = 'pricing:sync-holidays {--year=* : Năm cần đồng bộ}';

    protected $description = 'Đồng bộ ngày lễ công khai để áp dụng quy tắc giá vé';

    public function handle(PricingHolidayCalendar $calendar): int
    {
        $years = $this->option('year');
        if ($years === []) {
            $years = [
                (int) now()->year,
                (int) now()->addYear()->year,
            ];
        }

        $failed = false;
        foreach (array_unique(array_map('intval', $years)) as $year) {
            if ($year < 2000 || $year > 2100) {
                $this->error("Năm không hợp lệ: {$year}.");
                $failed = true;

                continue;
            }

            if (! $calendar->refreshYear($year)) {
                $this->warn("Không đồng bộ được ngày lễ năm {$year}; tiếp tục dùng ngày lễ Admin đã nhập.");
                $failed = true;

                continue;
            }

            $this->info("Đã đồng bộ ngày lễ năm {$year}.");
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
