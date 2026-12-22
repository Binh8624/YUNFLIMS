<?php

namespace App\Console\Commands;

use App\Models\Movie;
use App\Services\MovieImages;
use Illuminate\Console\Command;

class SaveMovieImages extends Command
{
    protected $signature = 'movies:save-images {--refresh : Tải lại cả ảnh đã lưu}';

    protected $description = 'Lưu ảnh phim về máy chủ để trang web hiện nhanh, không phụ thuộc trang ngoài';

    public function handle(MovieImages $images): int
    {
        $saved = 0;
        $failed = 0;

        Movie::query()->whereIn('status', ['now_showing', 'coming_soon'])->orderBy('id')
            ->each(function (Movie $movie) use ($images, &$saved, &$failed) {
                [$count, $errors] = $images->saveFor($movie, (bool) $this->option('refresh'));
                $saved += $count;
                $failed += count($errors);
                foreach ($errors as $error) {
                    $this->warn($movie->title.': '.$error);
                }
            });

        $this->info("Đã lưu {$saved} ảnh mới.".($failed > 0 ? " {$failed} ảnh chưa lưu được, web vẫn dùng ảnh gốc." : ''));
        if (! is_dir(public_path('storage'))) {
            $this->warn('Web chưa dùng được ảnh đã lưu. Hãy chạy: php artisan storage:link');
        }

        return self::SUCCESS;
    }
}
