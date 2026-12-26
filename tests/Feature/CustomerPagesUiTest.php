<?php

namespace Tests\Feature;

use App\Models\Movie;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

/**
 * Giao diện các trang cho khách (đợt nâng cấp 2): menu đáy điện thoại, lịch chiếu trên trang phim,
 * khung xem giới thiệu phim, nút lọc thể loại.
 */
class CustomerPagesUiTest extends TestCase
{
    use CreatesTestBooking;
    use DatabaseTransactions;

    public function test_trailer_embed_url_only_accepts_youtube_links(): void
    {
        $embed = fn (?string $url) => (new Movie(['trailer_url' => $url]))->trailerEmbedUrl();

        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?autoplay=1&rel=0', $embed('https://www.youtube.com/watch?v=dQw4w9WgXcQ'));
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?autoplay=1&rel=0', $embed('https://youtu.be/dQw4w9WgXcQ'));
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?autoplay=1&rel=0', $embed('https://m.youtube.com/watch?feature=share&v=dQw4w9WgXcQ'));
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?autoplay=1&rel=0', $embed('https://www.youtube.com/shorts/dQw4w9WgXcQ'));
        $this->assertNull($embed('https://vimeo.com/123456'));
        $this->assertNull($embed('javascript:alert(1)'));
        $this->assertNull($embed(null));
    }

    public function test_movie_page_lists_showtimes_by_day_with_links_to_seat_selection(): void
    {
        $booking = $this->makeBooking();
        $showtime = $booking->showtime;
        $movie = $showtime->movie;
        $movie->forceFill(['trailer_url' => 'https://youtu.be/dQw4w9WgXcQ'])->save();

        $this->get(route('movies.show', $movie))
            ->assertOk()
            ->assertSee('aria-label="Chọn ngày xem phim"', false)
            ->assertSee('Hôm nay')
            ->assertSee('Ngày mai')
            ->assertSee(route('bookings.seats', $showtime), false)
            ->assertSee($showtime->starts_at->format('H:i'))
            ->assertSee($showtime->room->cinema->name)
            ->assertSee('data-trailer-src="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', false)
            ->assertSee('Xem giới thiệu')
            ->assertDontSee('Xem trailer');
    }

    public function test_bottom_nav_shows_on_customer_pages_but_not_on_seat_selection(): void
    {
        $booking = $this->makeBooking();

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('class="bottom-nav d-lg-none"', false)
            ->assertSee('Vé của tôi');

        $this->actingAs($booking->user)->get(route('bookings.seats', $booking->showtime))
            ->assertOk()
            ->assertDontSee('class="bottom-nav d-lg-none"', false);
    }

    public function test_csp_allows_only_the_privacy_youtube_frame(): void
    {
        $csp = $this->get(route('home'))->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("frame-src 'self' https://www.youtube-nocookie.com", $csp);
    }

    public function test_movie_catalog_only_has_the_two_status_tabs(): void
    {
        $this->makeBooking();

        $this->get(route('movies.index'))
            ->assertOk()
            ->assertViewHas('status', 'now_showing')
            ->assertSee('status=coming_soon', false)
            ->assertDontSee('Tất cả phim')
            ->assertDontSee('Lọc theo thể loại');
    }

    public function test_old_food_page_leads_to_the_schedule(): void
    {
        $this->get('/concessions')->assertRedirect('/showtimes');
        $this->get(route('home'))->assertDontSee('href="'.url('/concessions').'"', false);
    }
}
