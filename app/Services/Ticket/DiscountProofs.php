<?php

namespace App\Services\Ticket;

use App\Models\BookingSeat;
use App\Support\PhotoOrientation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Ảnh giấy tờ (thẻ học sinh, sinh viên, căn cước) cho vé ưu đãi.
 * Lưu ở ổ riêng không có đường link công khai; chỉ xem được qua trang đã kiểm tra quyền.
 * Ảnh được thu nhỏ (tối đa 1600px, JPG) và tự xóa 7 ngày sau khi suất chiếu kết thúc.
 */
class DiscountProofs
{
    public const DISK = 'local';

    public const KEEP_DAYS = 7;

    private const BOOKING_FOLDER = 'discount-proofs/bookings';

    public const MAX_KB = 5120;

    public function storeForSeat(UploadedFile $file, BookingSeat $bookingSeat): string
    {
        return $this->store($file, self::BOOKING_FOLDER.'/'.$bookingSeat->booking_id);
    }

    public function storeForUser(UploadedFile $file, int $userId): string
    {
        return $this->store($file, 'discount-proofs/users/'.$userId);
    }

    /** Dùng lại ảnh đã lưu trong tài khoản cho một ghế (chép thành tệp riêng để xóa độc lập). */
    public function copyToSeat(string $userPath, BookingSeat $bookingSeat): string
    {
        $target = self::BOOKING_FOLDER.'/'.$bookingSeat->booking_id.'/'.Str::random(32).'.'.pathinfo($userPath, PATHINFO_EXTENSION);
        Storage::disk(self::DISK)->copy($userPath, $target);

        return $target;
    }

    public function delete(?string $path): void
    {
        if ($path) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    public function exists(?string $path): bool
    {
        return $path !== null && $path !== '' && Storage::disk(self::DISK)->exists($path);
    }

    public function response(string $path): StreamedResponse
    {
        abort_unless($this->exists($path), 404);

        return Storage::disk(self::DISK)->response($path, null, [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Xóa ảnh giấy tờ của các suất đã chiếu xong quá KEEP_DAYS ngày. Trả về số ảnh đã xóa. */
    public function prune(): int
    {
        $count = 0;
        BookingSeat::query()
            ->whereNotNull('proof_path')
            ->whereHas('showtime', fn ($showtime) => $showtime->where('ends_at', '<', now()->subDays(self::KEEP_DAYS)))
            ->chunkById(200, function ($seats) use (&$count) {
                foreach ($seats as $seat) {
                    $this->delete($seat->proof_path);
                    $seat->update(['proof_path' => null]);
                    $count++;
                }
            });

        return $count + $this->pruneOrphans();
    }

    /** Ảnh không còn ghế nào dùng tới (khách đổi ghế ở bản cũ, máy tắt giữa chừng): xóa sau một ngày. */
    private function pruneOrphans(): int
    {
        $disk = Storage::disk(self::DISK);
        $count = 0;
        foreach (array_chunk($disk->allFiles(self::BOOKING_FOLDER), 200) as $paths) {
            $used = BookingSeat::query()->whereIn('proof_path', $paths)->pluck('proof_path')->all();
            foreach (array_diff($paths, $used) as $path) {
                if ($disk->lastModified($path) < now()->subDay()->getTimestamp()) {
                    $disk->delete($path);
                    $count++;
                }
            }
        }

        return $count;
    }

    private function store(UploadedFile $file, string $directory): string
    {
        $path = $directory.'/'.Str::random(32).'.jpg';
        $jpeg = $this->shrink($file);
        if ($jpeg !== null) {
            Storage::disk(self::DISK)->put($path, $jpeg);

            return $path;
        }

        // Máy không có thư viện xử lý ảnh: lưu nguyên ảnh gốc.
        $extension = strtolower($file->guessExtension() ?: 'jpg');

        return Storage::disk(self::DISK)->putFileAs($directory, $file, Str::random(32).'.'.$extension);
    }

    private function shrink(UploadedFile $file): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }
        try {
            $content = (string) file_get_contents($file->getRealPath());
            $image = @imagecreatefromstring($content);
            if ($image === false) {
                return null;
            }
            $width = imagesx($image);
            $height = imagesy($image);
            $scale = min(1, 1600 / max($width, $height));
            if ($scale < 1) {
                $resized = imagescale($image, (int) round($width * $scale), (int) round($height * $scale));
                imagedestroy($image);
                $image = $resized;
            }
            $image = PhotoOrientation::upright($image, PhotoOrientation::of($content));
            ob_start();
            imagejpeg($image, null, 82);
            imagedestroy($image);

            return (string) ob_get_clean();
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }
}
