<?php

namespace Tests\Feature;

use App\Models\Format;
use App\Models\Movie;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class HomeBannerTest extends TestCase
{
    use DatabaseTransactions;

    private function movie(string $title, array $extra = []): Movie
    {
        return Movie::create($extra + [
            'title' => $title, 'genre' => 'Drama', 'duration' => 100, 'age_rating' => 'P',
            'age_rating_verified' => true, 'status' => 'now_showing', 'label' => 'ĐANG CHIẾU',
            'poster' => 'https://example.com/doc.jpg',
        ]);
    }

    private function bannerTitles(): array
    {
        return $this->get(route('home'))->assertOk()->viewData('bannerMovies')->pluck('title')->all();
    }

    public function test_banner_only_uses_movies_with_a_landscape_image_and_at_most_four(): void
    {
        Movie::query()->update(['banner_image' => null]);
        $this->movie('Chỉ có poster dọc', ['is_featured' => true]);
        $this->movie('Phim đã ẩn', ['status' => 'inactive', 'banner_image' => 'https://example.com/an.jpg']);
        foreach (range(1, 4) as $i) {
            $this->movie("Phim ngang {$i}", ['banner_image' => "https://example.com/ngang-{$i}.jpg"]);
        }
        $this->movie('Phim nổi bật ngang', [
            'status' => 'coming_soon', 'is_featured' => true, 'banner_image' => 'https://example.com/noi-bat.jpg',
        ]);

        $titles = $this->bannerTitles();
        $this->assertCount(4, $titles);
        $this->assertSame('Phim nổi bật ngang', $titles[0]);
        $this->assertNotContains('Chỉ có poster dọc', $titles);
        $this->assertNotContains('Phim đã ẩn', $titles);
    }

    public function test_without_any_landscape_image_the_banner_never_enlarges_a_poster(): void
    {
        Movie::query()->update(['banner_image' => null, 'is_featured' => false]);
        $this->movie('Chỉ có poster dọc', ['is_featured' => true]);

        $this->assertSame('Chỉ có poster dọc', $this->bannerTitles()[0]);
        $this->get(route('home'))->assertDontSee('hero-backdrop', false)->assertSee('hero-poster', false);
    }

    public function test_admin_can_save_a_landscape_image_and_bad_links_are_refused(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
        $format = Format::firstOrCreate(['slug' => '2d'], ['name' => '2D', 'is_active' => true]);
        $data = [
            'title' => 'Phim thử ảnh ngang', 'genre' => 'Drama', 'duration' => 100, 'age_rating' => 'P',
            'status' => 'now_showing', 'format_ids' => [$format->id],
        ];

        foreach (['http://example.com/a.jpg', 'https://192.168.1.5/a.jpg', 'ảnh của tôi'] as $bad) {
            $this->actingAs($admin)->post(route('admin.movies.store'), $data + ['banner_image' => $bad])
                ->assertSessionHasErrors('banner_image');
        }

        $this->actingAs($admin)->post(route('admin.movies.store'), $data + ['banner_image' => 'https://example.com/ngang.jpg'])
            ->assertSessionHasNoErrors();
        $movie = Movie::where('title', 'Phim thử ảnh ngang')->firstOrFail();
        $this->assertSame('https://example.com/ngang.jpg', $movie->banner_image);
        $this->actingAs($admin)->get(route('admin.movies.edit', $movie))->assertOk()
            ->assertSee('https://example.com/ngang.jpg');

        $this->actingAs($admin)->put(route('admin.movies.update', $movie), $data + ['banner_image' => ''])->assertSessionHasNoErrors();
        $this->assertNull($movie->fresh()->banner_image, 'Xóa trống ô ảnh ngang thì phim rời khỏi banner.');
    }
}
