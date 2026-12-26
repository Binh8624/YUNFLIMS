<?php

namespace App\Services;

use App\Support\PhotoOrientation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Ảnh của bài tin tức: thu nhỏ vừa khung hiển thị rồi lưu ở thư mục khách xem được. */
class NewsImages
{
    public const FOLDER = 'anh-tin-tuc';

    public const MAX_KB = 5120;

    private const MAX_WIDTH = 1600;

    private const MAX_PIXELS = 40_000_000;

    public function store(UploadedFile $file): string
    {
        $content = (string) $file->get();
        $size = @getimagesizefromstring($content);
        $source = $size !== false && $size[0] * $size[1] <= self::MAX_PIXELS ? @imagecreatefromstring($content) : false;
        if ($source === false) {
            throw ValidationException::withMessages(['image' => 'Không đọc được ảnh này hoặc ảnh quá lớn. Bạn thử ảnh khác nhé.']);
        }

        $orientation = PhotoOrientation::of($content);
        // Ảnh điện thoại chụp dọc được lưu nằm ngang: bề rộng trên trang là chiều cao trong tệp.
        $shownWidth = PhotoOrientation::swapsSides($orientation) ? imagesy($source) : imagesx($source);
        $scale = min(1, self::MAX_WIDTH / $shownWidth);
        $width = max(1, (int) round(imagesx($source) * $scale));
        $height = max(1, (int) round(imagesy($source) * $scale));
        $image = imagecreatetruecolor($width, $height);
        // Ảnh có phần trong suốt: lót nền tối cùng màu khung bài viết.
        imagefill($image, 0, 0, imagecolorallocate($image, 27, 27, 34));
        imagecopyresampled($image, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));
        $image = PhotoOrientation::upright($image, $orientation);

        ob_start();
        imagejpeg($image, null, 86);
        $path = self::FOLDER.'/'.Str::random(32).'.jpg';
        Storage::disk('public')->put($path, (string) ob_get_clean());

        return $path;
    }

    public function delete(?string $path): void
    {
        if ($path) {
            Storage::disk('public')->delete($path);
        }
    }
}
