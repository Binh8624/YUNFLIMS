<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Cache ngắn hạn cho danh mục ít thay đổi (thể loại, thành phố, định dạng) dùng ở bộ lọc.
 * Khi Movie / Cinema / Format thay đổi, phiên bản cache tăng nên dữ liệu cũ bị bỏ qua ngay.
 * Không cache dữ liệu ghế, suất chiếu hay giá để tránh sai lệch nghiệp vụ.
 */
class CatalogCache
{
    private const VERSION_KEY = 'catalog:version';

    public static function remember(string $key, \Closure $callback, int $seconds = 600): mixed
    {
        $version = Cache::get(self::VERSION_KEY, 1);

        return Cache::remember("catalog:v{$version}:{$key}", $seconds, $callback);
    }

    public static function flush(): void
    {
        if (! Cache::add(self::VERSION_KEY, 2)) {
            Cache::increment(self::VERSION_KEY);
        }
    }
}
