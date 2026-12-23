<?php

namespace Tests\Feature;

use App\Models\Cinema;
use App\Models\Format;
use App\Models\Movie;
use App\Models\Room;
use App\Models\Showtime;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Khách phải thấy rõ phim nào đặt vé được, phim nào chưa mở bán. */
class MovieSaleStatusTest extends TestCase
{
    use DatabaseTransactions;

    private Format $format;

    protected function setUp(): void
    {
        parent::setUp();
        $this->format = Format::firstOrCreate(['slug' => '2d'], ['name' => '2D', 'is_active' => true]);
    }

    private function movie(string $title, string $status = 'now_showing', array $extra = []): Movie
    {
        $movie = Movie::create(array_merge([
            'title' => $title, 'slug' => 'sale-'.uniqid(), 'genre' => 'Hành động', 'duration' => 100, 'label' => 'MỚI',
            'poster' => 'https://img.example/p.jpg', 'status' => $status, 'age_rating' => 'P', 'format_id' => $this->format->id,
        ], $extra));
        $movie->formats()->sync([$this->format->id]);

        return $movie;
    }

    private function showtime(Movie $movie, $startsAt): Showtime
    {
        $cinema = Cinema::create(['name' => 'Rạp thử '.uniqid(), 'city' => 'Hà Nội', 'address' => 'Số 1', 'is_active' => true]);
        $room = Room::create(['cinema_id' => $cinema->id, 'code' => 'S'.random_int(1000, 9999), 'name' => 'Phòng thử', 'capacity' => 10, 'format_id' => $this->format->id, 'is_active' => true]);

        return Showtime::create([
            'movie_id' => $movie->id, 'room_id' => $room->id, 'format_id' => $this->format->id,
            'starts_at' => $startsAt, 'ends_at' => $startsAt->copy()->addMinutes(100),
            'price' => 80000, 'vip_price' => 100000, 'couple_price' => 160000, 'status' => 'scheduled',
        ]);
    }

    /** Trang chủ chỉ hiện giờ của ngày chiếu gần nhất, bấm vào là tới thẳng trang chọn ghế. */
    public function test_home_shows_movies_without_showtimes_or_sale_notes(): void
    {
        $onSale = $this->movie('Phim Trang Chủ');
        $showtime = $this->showtime($onSale, now()->addDay()->setTime(10, 15));
        $this->movie('Phim Chưa Xếp Lịch');

        $this->get(route('home'))->assertOk()
            ->assertSee('Phim Chưa Xếp Lịch')
            ->assertDontSee('href="'.route('bookings.seats', $showtime).'"', false)
            ->assertDontSee('Chưa mở bán vé');
    }

    public function test_searching_a_coming_movie_opens_the_coming_tab(): void
    {
        $this->movie('Phim Độc Nhất Sắp Tới', 'coming_soon');

        $this->get(route('movies.index', ['search' => 'Độc Nhất Sắp Tới']))->assertOk()
            ->assertViewHas('status', 'coming_soon')
            ->assertSee('Phim Độc Nhất Sắp Tới');
    }

    public function test_card_offers_booking_only_when_the_movie_has_showtimes(): void
    {
        $onSale = $this->movie('Phim Có Suất');
        $this->showtime($onSale, now()->addDay()->setTime(19, 30));
        $notYet = $this->movie('Phim Chưa Có Suất');

        $page = $this->get(route('movies.index', ['search' => 'Suất']))->assertOk();
        $page->assertDontSee('Chiếu 19:30 ngày mai')
            ->assertDontSee('Chưa mở bán vé')
            ->assertSee(route('showtimes.index', ['movie_id' => $onSale->id]), false)
            ->assertDontSee(route('showtimes.index', ['movie_id' => $notYet->id]), false);
    }

    public function test_movie_page_without_showtimes_says_so_instead_of_seven_empty_days(): void
    {
        $movie = $this->movie('Phim Trống Lịch');

        $this->get(route('movies.show', $movie))->assertOk()
            ->assertSee('Phim chưa mở bán vé.')
            ->assertDontSee('Mua vé')
            ->assertDontSee('date-strip', false);
    }

    public function test_early_tickets_of_a_coming_movie_can_be_reached(): void
    {
        $movie = $this->movie('Phim Bán Sớm', 'coming_soon', ['release_date' => now()->addDays(10)]);
        $this->showtime($movie, now()->addDays(10)->setTime(20, 0));

        $this->get(route('movies.index', ['search' => 'Bán Sớm']))->assertSee('Đặt vé sớm');
        $this->get(route('movies.show', $movie))
            ->assertSee('7 ngày tới chưa có suất.')
            ->assertSee(now()->addDays(10)->toDateString(), false);
    }

    public function test_schedule_page_suggests_movies_on_sale_when_the_chosen_one_has_none(): void
    {
        $this->showtime($this->movie('Phim Gợi Ý'), now()->addMinutes(30));
        $empty = $this->movie('Phim Không Lịch');

        $this->get(route('showtimes.index', ['movie_id' => $empty->id]))->assertOk()
            ->assertSee('Phim đang bán vé')
            ->assertSee('Phim Gợi Ý');
    }

    public function test_dashboard_warns_about_showing_movies_without_showtimes(): void
    {
        $this->movie('AAA Phim Quên Xếp Lịch');
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'super_admin', 'is_active' => true])->save();

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('phim đang chiếu chưa có suất nào')
            ->assertSee('AAA Phim Quên Xếp Lịch');
    }

    public function test_favorite_state_of_all_cards_takes_one_query_and_hidden_movies_are_left_out(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['is_active' => true])->save();
        $user->favoriteMovies()->attach([
            ($liked = $this->movie('Phim Thích Một'))->id, $this->movie('Phim Thích Hai')->id, $this->movie('Phim Thích Ba')->id,
            ($hidden = $this->movie('Phim Thích Đã Ẩn', 'inactive'))->id,
        ]);

        DB::enableQueryLog();
        $page = $this->actingAs($user)->get(route('favorites.index'))->assertOk();
        $favoriteQueries = collect(DB::getQueryLog())->filter(fn ($query) => str_contains($query['query'], 'movie_favorites') && ! str_contains($query['query'], 'limit') && ! str_contains($query['query'], 'count(*)'));
        $this->assertCount(1, $favoriteQueries);
        $page->assertSee($liked->title)->assertDontSee($hidden->title);
    }
}
