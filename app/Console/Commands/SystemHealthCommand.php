<?php

namespace App\Console\Commands;

use App\Support\SystemHealth;
use Illuminate\Console\Command;

class SystemHealthCommand extends Command
{
    protected $signature = 'system:health';

    protected $description = 'Kiểm tra scheduler, hàng đợi, email, giao dịch treo, sao lưu DB và log';

    public function handle(SystemHealth $health): int
    {
        $checks = $health->checks();
        $this->table(['Mục', 'Trạng thái', 'Chi tiết', 'Cách xử lý'], array_map(fn ($c) => [
            $c['label'],
            ['ok' => 'ỔN', 'warn' => 'CẢNH BÁO', 'fail' => 'LỖI'][$c['status']],
            $c['detail'],
            $c['fix'] ?? '',
        ], $checks));

        return collect($checks)->contains('status', 'fail') ? self::FAILURE : self::SUCCESS;
    }
}
