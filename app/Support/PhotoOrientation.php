<?php

namespace App\Support;

use GdImage;

/**
 * Điện thoại chụp dọc vẫn lưu ảnh nằm ngang kèm một ghi chú "xoay bao nhiêu độ" trong tệp JPG.
 * Khi thu nhỏ ảnh, ghi chú đó mất đi nên phải xoay ảnh thật cho đứng thẳng.
 * Tự đọc ghi chú (không cần phần mở rộng exif, thường chưa bật trên máy Windows).
 */
class PhotoOrientation
{
    private const TAG = 0x0112;

    /** Giá trị 1-8 theo chuẩn EXIF; 1 là ảnh đã thẳng. */
    public static function of(string $jpeg): int
    {
        if (! str_starts_with($jpeg, "\xFF\xD8")) {
            return 1;
        }
        $offset = 2;
        while (preg_match('/\G\xFF+([\xE0-\xEF\xDB\xC4\xDD\xFE])(..)/s', $jpeg, $match, 0, $offset)) {
            $start = $offset + strlen($match[0]);
            $length = unpack('n', $match[2])[1] - 2;
            if ($length < 0) {
                break;
            }
            if ($match[1] === "\xE1" && substr($jpeg, $start, 6) === "Exif\0\0") {
                return self::fromTiff(substr($jpeg, $start + 6, max(0, $length - 6)));
            }
            $offset = $start + $length;
        }

        return 1;
    }

    /** Ảnh bị nằm ngang: chiều rộng và chiều cao đổi chỗ sau khi xoay. */
    public static function swapsSides(int $orientation): bool
    {
        return $orientation >= 5;
    }

    public static function upright(GdImage $image, int $orientation): GdImage
    {
        $degrees = match ($orientation) {
            3, 4 => 180,
            5, 6 => 270,
            7, 8 => 90,
            default => 0,
        };
        if ($degrees !== 0) {
            $image = imagerotate($image, $degrees, 0) ?: $image;
        }
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        return $image;
    }

    private static function fromTiff(string $tiff): int
    {
        $little = str_starts_with($tiff, 'II');
        if (strlen($tiff) < 14 || (! $little && ! str_starts_with($tiff, 'MM'))) {
            return 1;
        }
        $short = fn (int $at) => strlen($tiff) >= $at + 2 ? unpack($little ? 'v' : 'n', $tiff, $at)[1] : 0;
        $directory = unpack($little ? 'V' : 'N', $tiff, 4)[1];
        for ($i = 0, $count = $short($directory); $i < $count; $i++) {
            $entry = $directory + 2 + $i * 12;
            if ($short($entry) === self::TAG) {
                $value = $short($entry + 8);

                return $value >= 1 && $value <= 8 ? $value : 1;
            }
        }

        return 1;
    }
}
