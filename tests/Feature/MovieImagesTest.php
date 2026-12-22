<?php

namespace Tests\Feature;

use App\Models\Format;
use App\Models\Movie;
use App\Services\MovieImages;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MovieImagesTest extends TestCase
{
    use DatabaseTransactions;

    /** Không hỏi tên miền thật khi kiểm thử. */
    private function images(string $address = '93.184.216.34'): MovieImages
    {
        return new class($address) extends MovieImages
        {
            public function __construct(private string $address) {}

            protected function resolve(string $host): array
            {
                return [$this->address];
            }
        };
    }

    private function movie(string $poster): Movie
    {
        return Movie::create([
            'title' => 'Phim Ảnh', 'slug' => 'anh-'.uniqid(), 'genre' => 'Hài', 'duration' => 90, 'label' => 'MỚI', 'poster' => $poster,
            'status' => 'now_showing', 'age_rating' => 'P',
            'format_id' => Format::firstOrCreate(['slug' => '2d'], ['name' => '2D', 'is_active' => true])->id,
        ]);
    }

    private function jpeg(int $width, int $height): string
    {
        ob_start();
        imagejpeg(imagecreatetruecolor($width, $height));

        return (string) ob_get_clean();
    }

    public function test_poster_is_resized_and_saved_once(): void
    {
        Storage::fake('public');
        Http::fake(['*' => Http::response($this->jpeg(1200, 1800))]);
        $movie = $this->movie('https://img.example/a.jpg');

        $this->assertSame([1, []], $this->images()->saveFor($movie));
        $this->assertSame([0, []], $this->images()->saveFor($movie));
        Http::assertSentCount(1);

        $small = getimagesizefromstring(Storage::disk('public')->get(MovieImages::path($movie->poster, 500)));
        $this->assertSame([500, 750], [$small[0], $small[1]]);
    }

    public function test_small_images_are_never_enlarged(): void
    {
        Storage::fake('public');
        Http::fake(['*' => Http::response($this->jpeg(250, 370))]);
        $movie = $this->movie('https://img.example/nho.jpg');
        $this->images()->saveFor($movie);

        $this->assertSame(250, getimagesizefromstring(Storage::disk('public')->get(MovieImages::path($movie->poster, 1000)))[0]);
    }

    public function test_bad_files_and_internal_addresses_are_refused_and_the_web_keeps_the_original(): void
    {
        Storage::fake('public');
        Http::fake(['*' => Http::response('<html>không phải ảnh</html>')]);
        $movie = $this->movie('https://img.example/trang.html');

        [$saved, $errors] = $this->images()->saveFor($movie);
        $this->assertSame(0, $saved);
        $this->assertSame(['Đường dẫn không phải ảnh dùng được.'], $errors);

        [, $errors] = $this->images('192.168.1.10')->saveFor($movie);
        $this->assertSame(['Không tải ảnh từ địa chỉ nội bộ.'], $errors);
        Http::assertSentCount(1);

        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame($movie->poster, $movie->posterUrl());
    }

    public function test_movie_without_poster_uses_the_local_placeholder(): void
    {
        $movie = $this->movie('');
        $this->assertStringEndsWith('/images/chua-co-anh.svg', $movie->posterUrl());
    }
}
