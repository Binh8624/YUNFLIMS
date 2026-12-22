<?php

namespace Tests\Feature;

use App\Models\Cinema;
use App\Models\Format;
use App\Models\Movie;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SitePagesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_footer_links_every_information_page_and_all_of_them_open(): void
    {
        $home = $this->get(route('home'))->assertOk();
        foreach (['support', 'contact', 'refund', 'age-rating', 'about', 'careers', 'terms', 'privacy'] as $page) {
            $home->assertSee('href="'.route('pages.'.$page).'"', false);
            $this->get(route('pages.'.$page))->assertOk();
        }
    }

    public function test_contact_page_lists_real_open_cinemas(): void
    {
        Cinema::create(['name' => 'Rạp Đang Mở', 'city' => 'Hà Nội', 'address' => '12 Phố Thử', 'phone' => '024 1234 567', 'is_active' => true]);
        Cinema::create(['name' => 'Rạp Đã Đóng', 'city' => 'Hà Nội', 'address' => '13 Phố Thử', 'is_active' => false]);

        $this->get(route('pages.contact'))->assertOk()
            ->assertSee('12 Phố Thử')->assertSee('href="tel:0241234567"', false)->assertDontSee('Rạp Đã Đóng');
    }

    public function test_help_text_uses_the_real_hold_time(): void
    {
        config(['cinema.hold_minutes' => 7]);

        $this->get(route('pages.support'))->assertSee('Ghế được giữ 7 phút');
        $this->get(route('services.index'))->assertSee('Ghế được giữ 7 phút')->assertDontSee('chưa được triển khai');
    }

    public function test_shared_movie_link_has_escaped_title_text_and_picture(): void
    {
        $movie = Movie::create([
            'title' => 'Phim "><script>x</script>', 'slug' => 'chia-se-'.uniqid(), 'genre' => 'Hài', 'duration' => 90, 'label' => 'MỚI',
            'poster' => 'https://img.example/a.jpg', 'description' => 'Mô tả "có ngoặc" <b>', 'status' => 'now_showing', 'age_rating' => 'P',
            'format_id' => Format::firstOrCreate(['slug' => '2d'], ['name' => '2D', 'is_active' => true])->id,
        ]);

        $this->get(route('movies.show', $movie))->assertOk()
            ->assertSee('<meta property="og:image" content="https://img.example/a.jpg">', false)
            ->assertSee('<meta property="og:description" content="Mô tả &quot;có ngoặc&quot; &lt;b&gt;">', false)
            ->assertDontSee('<script>x</script>', false);
    }
}
