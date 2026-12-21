<?php

namespace App\Console\Commands;

use App\Services\Ticket\DiscountProofs;
use Illuminate\Console\Command;

/** Xóa ảnh giấy tờ vé ưu đãi 7 ngày sau khi suất chiếu kết thúc (ảnh khách tự lưu trong tài khoản được giữ). */
class PruneDiscountProofs extends Command
{
    protected $signature = 'discount-proofs:prune';

    protected $description = 'Xóa ảnh giấy tờ vé ưu đãi của các suất đã chiếu xong quá 7 ngày';

    public function handle(DiscountProofs $proofs): int
    {
        $count = $proofs->prune();
        $this->info($count === 0 ? 'Không có ảnh nào cần xóa.' : "Đã xóa {$count} ảnh giấy tờ.");

        return self::SUCCESS;
    }
}
