<?php

namespace Tests\Feature;

use App\Models\NewsPost;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class NewsPostTest extends TestCase
{
    use DatabaseTransactions;

    public function test_customers_only_see_visible_posts_whose_time_has_come(): void
    {
        $shown = $this->newsPost(['title' => 'Bài đang hiện']);
        $hidden = $this->newsPost(['title' => 'Bài đang ẩn', 'is_visible' => false]);
        $scheduled = $this->newsPost(['title' => 'Bài hẹn giờ', 'published_at' => now()->addHour()]);

        foreach (['home', 'news.index'] as $page) {
            $this->get(route($page))->assertOk()
                ->assertSee('Bài đang hiện')
                ->assertDontSee('Bài đang ẩn')
                ->assertDontSee('Bài hẹn giờ');
        }
        $this->get(route('news.show', $shown))->assertOk()->assertSee('Đoạn một');
        $this->get(route('news.show', $hidden))->assertNotFound();
        $this->get(route('news.show', $scheduled))->assertNotFound();
        $this->actingAs($this->user(User::ROLE_CONTENT_STAFF))->get(route('news.show', $hidden))
            ->assertOk()->assertSee('Bạn đang xem trước');
    }

    public function test_finished_events_leave_the_home_page_but_stay_readable(): void
    {
        $event = $this->newsPost([
            'type' => NewsPost::TYPE_EVENT,
            'title' => 'Sự kiện đã xong',
            'event_starts_on' => today()->subDays(3),
            'event_ends_on' => today()->subDay(),
        ]);

        $this->get(route('home'))->assertDontSee('Sự kiện đã xong');
        $this->get(route('news.show', $event))->assertOk();
    }

    public function test_post_content_is_shown_as_plain_text(): void
    {
        $post = $this->newsPost(['content' => "<script>alert(1)</script>\n\nĐoạn hai"]);

        $this->get(route('news.show', $post))
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('<p>Đoạn hai</p>', false);
    }

    public function test_simple_marks_become_headings_and_lists(): void
    {
        $post = $this->newsPost(['content' => "Mở đầu\r\ndòng hai\r\n\r\n# Thể lệ\r\n- Một\r\n- Hai\r\nKết"]);

        $this->assertSame([
            ['type' => 'text', 'lines' => ['Mở đầu', 'dòng hai']],
            ['type' => 'heading', 'lines' => ['Thể lệ']],
            ['type' => 'list', 'lines' => ['Một', 'Hai']],
            ['type' => 'text', 'lines' => ['Kết']],
        ], $post->blocks());
        $this->get(route('news.show', $post))->assertSee('<h2>Thể lệ</h2>', false)->assertSee('<li>Hai</li>', false);
    }

    public function test_tabs_filter_posts_and_offers(): void
    {
        $this->newsPost(['title' => 'Bài tin riêng']);
        $this->newsPost(['title' => 'Bài sự kiện riêng', 'type' => NewsPost::TYPE_EVENT]);

        $this->get(route('news.index', ['type' => 'event']))->assertOk()
            ->assertSee('Bài sự kiện riêng')->assertDontSee('Bài tin riêng')->assertDontSee('Mã giảm giá đang có');
        $this->get(route('news.index', ['type' => 'offer']))->assertOk()
            ->assertSee('Mã giảm giá đang có')->assertDontSee('Bài tin riêng');
        $this->get('/news?type=abc')->assertOk()->assertSee('Bài tin riêng');
        $this->get('/services/vouchers')->assertRedirect('/news?type=offer');
    }

    public function test_only_hidden_posts_can_be_deleted_and_the_picture_goes_too(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('anh-tin-tuc/a.jpg', 'x');
        $post = $this->newsPost(['image' => 'anh-tin-tuc/a.jpg']);
        $this->actingAs($this->user(User::ROLE_CONTENT_STAFF));

        $this->delete(route('admin.news-posts.destroy', $post))->assertSessionHas('error');
        $this->assertModelExists($post);
        $post->update(['is_visible' => false]);
        $this->delete(route('admin.news-posts.destroy', $post))->assertSessionHas('success');
        $this->assertModelMissing($post);
        Storage::disk('public')->assertMissing('anh-tin-tuc/a.jpg');
    }

    public function test_staff_can_post_edit_and_hide_with_a_picture(): void
    {
        Storage::fake('public');
        $editor = $this->user(User::ROLE_CONTENT_STAFF);
        $fields = ['type' => 'event', 'title' => 'Đêm chiếu đặc biệt', 'summary' => 'Tóm tắt', 'content' => 'Nội dung', 'event_starts_on' => '2026-12-24', 'event_ends_on' => '2026-12-25', 'is_visible' => '1'];

        $this->actingAs($editor)->post(route('admin.news-posts.store'), $fields + ['image' => UploadedFile::fake()->image('anh.png', 2400, 1200)])
            ->assertRedirect(route('admin.news-posts.index'));
        $post = NewsPost::where('title', 'Đêm chiếu đặc biệt')->firstOrFail();
        $firstImage = $post->image;
        Storage::disk('public')->assertExists($firstImage);
        $this->assertSame(1600, getimagesizefromstring(Storage::disk('public')->get($firstImage))[0]);
        $this->assertSame('Từ 24/12 đến 25/12/2026', $post->dateLabel());

        // Đổi ảnh thì ảnh cũ được dọn; đổi sang thông báo thì bỏ ngày sự kiện.
        $this->put(route('admin.news-posts.update', $post), ['type' => 'notice'] + $fields + ['image' => UploadedFile::fake()->image('moi.jpg', 800, 400)])
            ->assertRedirect(route('admin.news-posts.index'));
        $post->refresh();
        Storage::disk('public')->assertMissing($firstImage);
        Storage::disk('public')->assertExists($post->image);
        $this->assertNull($post->event_starts_on);

        $this->post(route('admin.news-posts.toggle', $post))->assertRedirect();
        $this->assertFalse($post->refresh()->is_visible);
        $this->get(route('admin.news-posts.index'))->assertOk()->assertSee('Đang ẩn')->assertSee('Hiện lại');
        $this->get(route('admin.news-posts.edit', $post))->assertOk()->assertSee('Bỏ ảnh đang dùng');
    }

    public function test_form_rejects_wrong_files_and_wrong_dates(): void
    {
        $this->actingAs($this->user(User::ROLE_CONTENT_STAFF))->post(route('admin.news-posts.store'), [
            'type' => 'event', 'title' => 'A', 'summary' => 'B', 'content' => 'C',
            'event_starts_on' => '2026-12-25', 'event_ends_on' => '2026-12-24',
            'image' => UploadedFile::fake()->create('tep.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors(['image', 'event_ends_on']);
    }

    public function test_only_content_managers_reach_the_news_admin(): void
    {
        $this->get(route('admin.news-posts.index'))->assertRedirect();
        $this->actingAs($this->user(User::ROLE_CUSTOMER))->get(route('admin.news-posts.index'))->assertForbidden();
        $this->actingAs($this->user(User::ROLE_TICKET_SELLER))->get(route('admin.news-posts.create'))->assertForbidden();
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'is_active' => true])->save();

        return $user;
    }

    private function newsPost(array $attributes = []): NewsPost
    {
        return NewsPost::create($attributes + [
            'type' => NewsPost::TYPE_NEWS,
            'title' => 'Tin thử',
            'summary' => 'Tóm tắt tin thử',
            'content' => "Đoạn một\n\nĐoạn hai",
            'is_visible' => true,
            'published_at' => now()->subMinute(),
        ]);
    }
}
