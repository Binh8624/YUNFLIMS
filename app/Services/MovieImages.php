<?php

namespace App\Services;

use App\Models\Movie;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Psr\Http\Message\UriInterface;
use RuntimeException;

/**
 * Giữ một bản ảnh phim ngay trên máy chủ của rạp, đã thu nhỏ vừa khung hiển thị.
 * Đường dẫn gốc trong cơ sở dữ liệu không đổi: có bản lưu thì dùng bản lưu, chưa có thì dùng ảnh gốc.
 */
class MovieImages
{
    public const FOLDER = 'anh-phim';

    /** Bề ngang các bản lưu (điểm ảnh). Ảnh gốc nhỏ hơn thì giữ nguyên cỡ, không phóng to. */
    public const POSTER_WIDTHS = [500, 1000];

    public const BANNER_WIDTHS = [1024, 2048];

    private const MAX_BYTES = 12 * 1024 * 1024;

    private const MAX_PIXELS = 40_000_000;

    public static function url(?string $original, int $width): ?string
    {
        $original = trim((string) $original);
        if ($original === '') {
            return null;
        }

        $path = self::path($original, $width);

        // Kiểm tra qua thư mục public để chắc chắn khách tải được (đã chạy storage:link).
        return is_file(public_path('storage/'.$path)) ? asset('storage/'.$path) : $original;
    }

    public static function path(string $original, int $width): string
    {
        return self::FOLDER.'/'.sha1($original).'-'.$width.'.jpg';
    }

    /** Tải và lưu các ảnh còn thiếu của một phim. Trả về [số ảnh vừa lưu, danh sách lỗi]. */
    public function saveFor(Movie $movie, bool $refresh = false): array
    {
        $saved = 0;
        $errors = [];

        foreach ([[$movie->poster, self::POSTER_WIDTHS], [$movie->banner_image, self::BANNER_WIDTHS]] as [$url, $widths]) {
            $url = trim((string) $url);
            if ($url === '' || (! $refresh && $this->isSaved($url, $widths))) {
                continue;
            }

            try {
                $this->save($url, $widths);
                $saved++;
            } catch (\Throwable $exception) {
                $errors[] = $exception->getMessage();
            }
        }

        return [$saved, $errors];
    }

    private function isSaved(string $url, array $widths): bool
    {
        return collect($widths)->every(fn (int $width) => Storage::disk('public')->exists(self::path($url, $width)));
    }

    private function save(string $url, array $widths): void
    {
        $this->assertPublicAddress($url);

        $response = Http::timeout(15)
            ->connectTimeout(5)
            ->withUserAgent('Mozilla/5.0 (compatible; CinemaImageFetcher/1.0)')
            ->withOptions([
                'allow_redirects' => [
                    'max' => 3,
                    'protocols' => ['https', 'http'],
                    'on_redirect' => fn ($request, $response, UriInterface $uri) => $this->assertPublicAddress((string) $uri),
                ],
                'progress' => function ($total, $downloaded) {
                    if ($total > self::MAX_BYTES || $downloaded > self::MAX_BYTES) {
                        throw new RuntimeException('Ảnh quá nặng (trên 12 MB).');
                    }
                },
            ])
            ->get($url);

        if (! $response->successful()) {
            throw new RuntimeException('Trang chứa ảnh trả lời lỗi '.$response->status().'.');
        }

        $content = $response->body();
        $size = strlen($content) <= self::MAX_BYTES ? @getimagesizefromstring($content) : false;
        if ($size === false || $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > self::MAX_PIXELS) {
            throw new RuntimeException('Đường dẫn không phải ảnh dùng được.');
        }

        $source = @imagecreatefromstring($content);
        if ($source === false) {
            throw new RuntimeException('Không đọc được ảnh này.');
        }

        foreach ($widths as $width) {
            Storage::disk('public')->put(self::path($url, $width), $this->resized($source, $width));
        }
    }

    private function resized(\GdImage $source, int $maxWidth): string
    {
        $width = min($maxWidth, imagesx($source));
        $height = max(1, (int) round(imagesy($source) * $width / imagesx($source)));
        $image = imagecreatetruecolor($width, $height);
        // Ảnh có phần trong suốt: lót nền tối giống nền web.
        imagefill($image, 0, 0, imagecolorallocate($image, 27, 27, 34));
        imagecopyresampled($image, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));
        imageinterlace($image, true);

        ob_start();
        imagejpeg($image, null, 86);

        return (string) ob_get_clean();
    }

    /** Máy chủ tự tải ảnh nên không được để đường dẫn trỏ vào mạng nội bộ. */
    private function assertPublicAddress(string $url): void
    {
        $host = trim((string) parse_url($url, PHP_URL_HOST), '[]');
        $scheme = parse_url($url, PHP_URL_SCHEME);
        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->resolve($host);

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new RuntimeException('Đường dẫn ảnh không hợp lệ.');
        }
        if ($addresses === []) {
            throw new RuntimeException('Không tìm thấy trang chứa ảnh '.$host.'.');
        }
        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new RuntimeException('Không tải ảnh từ địa chỉ nội bộ.');
            }
        }
    }

    /** @return array<int, string> */
    protected function resolve(string $host): array
    {
        return gethostbynamel($host) ?: [];
    }
}
