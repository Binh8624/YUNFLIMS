<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Cinema;
use App\Models\ConcessionProduct;
use App\Models\Format;
use App\Models\Movie;
use App\Models\Room;
use App\Models\Seat;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

/**
 * Hồi quy cho các lỗi P1 trong YUNFLIMS_QA_AUDIT_REPORT.md (lượt 2).
 */
class Round2FixesTest extends TestCase
{
    use CreatesTestBooking;
    use DatabaseTransactions;

    private function user(string $role, array $cinemaIds = []): User
    {
        $user = User::factory()->create(['role' => $role, 'email' => Str::random(10).'@qa.test']);
        $user->forceFill(['is_active' => true])->save();
        if ($cinemaIds) {
            $user->cinemas()->sync($cinemaIds);
        }

        return $user;
    }

    public function test_p1_2_movie_can_be_created_without_a_label(): void
    {
        $admin = $this->user('super_admin');
        $format = Format::where('slug', '2d')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.movies.store'), [
            'title' => 'Phim không nhãn '.Str::random(5),
            'genre' => 'Hành động',
            'duration' => 100,
            'label' => '',
            'age_rating' => 'T13',
            'status' => 'coming_soon',
            'format_ids' => [$format->id],
        ])->assertRedirect(route('admin.movies.index'));

        $this->assertSame('SẮP CHIẾU', Movie::latest('id')->value('label'));
    }

    public function test_p1_3_success_message_is_rendered_once(): void
    {
        $booking = $this->makeBooking();

        $html = $this->actingAs($booking->user)
            ->withSession(['success' => 'Thông điệp kiểm thử một lần'])
            ->get(route('bookings.show', $booking))
            ->assertOk()
            ->getContent();

        $this->assertSame(1, substr_count($html, 'Thông điệp kiểm thử một lần'));
    }

    public function test_p1_4_pos_booking_shows_grand_total_and_counter_customer_name(): void
    {
        $existing = $this->makeBooking();
        $showtime = $existing->showtime;
        $seller = $this->user(User::ROLE_TICKET_SELLER, [$showtime->room->cinema_id]);
        $product = ConcessionProduct::create(['name' => 'Bắp '.Str::random(4), 'category' => 'combo', 'price' => 55000, 'is_active' => true]);
        $seatIds = Seat::where('room_id', $showtime->room_id)->whereIn('seat_number', [3, 4])->pluck('id')->all();
        $key = (string) Str::uuid();

        $this->openShift($seller, (int) $showtime->room->cinema_id);
        $this->actingAs($seller)->post(route('staff.pos.store'), [
            'cinema_id' => $showtime->room->cinema_id,
            'showtime_id' => $showtime->id,
            'seat_ids' => $seatIds,
            'customer_name' => 'Khách Quầy Một',
            'customer_phone' => '0901234567',
            'items' => [$product->id => 2],
            'pos_request_key' => $key,
        ]);
        $booking = Booking::where('pos_request_key', $key)->firstOrFail();

        $this->assertSame(270000.0, $booking->grandTotal());
        $this->actingAs($seller)->get(route('staff.bookings.show', $booking))
            ->assertOk()
            ->assertSee('Tổng thanh toán')
            ->assertSee('270.000 đ');

        $this->actingAs($this->user('super_admin'))->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('Tài khoản đã xóa');
    }

    public function test_p1_5_security_headers_are_sent_and_allow_camera_for_scanner(): void
    {
        $response = $this->get('/');

        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString("default-src 'self'", $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('camera=(self)', $response->headers->get('Permissions-Policy'));
    }

    public function test_p1_6_validation_messages_are_vietnamese(): void
    {
        $this->assertSame('vi', app()->getLocale());

        $this->post(route('login.store'), ['email' => 'khong-phai-email', 'password' => ''])
            ->assertSessionHasErrors(['email' => 'Email phải là địa chỉ email hợp lệ.']);
    }

    public function test_p1_7_branch_manager_manages_only_assigned_cinemas(): void
    {
        $own = Cinema::create(['name' => 'Rạp A '.Str::random(4), 'address' => 'A', 'city' => 'Hà Nội', 'is_active' => true]);
        $other = Cinema::create(['name' => 'Rạp B '.Str::random(4), 'address' => 'B', 'city' => 'Hà Nội', 'is_active' => true]);
        $otherRoom = Room::create(['cinema_id' => $other->id, 'room_code' => 'B'.Str::random(6), 'name' => 'Phòng B', 'total_seats' => 10, 'is_active' => true]);
        $manager = $this->user(User::ROLE_BRANCH_MANAGER, [$own->id]);

        $this->actingAs($manager)->get(route('admin.cinemas.index'))->assertOk()->assertSee($own->name)->assertDontSee($other->name);
        $this->actingAs($manager)->get(route('admin.rooms.index'))->assertOk()->assertDontSee('Phòng B');
        $this->actingAs($manager)->get(route('admin.showtimes.index'))->assertOk();
        $this->actingAs($manager)->get(route('admin.cinemas.edit', $other))->assertForbidden();
        $this->actingAs($manager)->get(route('admin.rooms.edit', $otherRoom))->assertForbidden();
        $this->actingAs($manager)->get(route('admin.rooms.seats.index', $otherRoom))->assertForbidden();
        $this->actingAs($manager)->post(route('admin.rooms.store'), [
            'cinema_id' => $other->id, 'name' => 'Lén', 'room_code' => 'X'.Str::random(5), 'total_seats' => 10, 'is_active' => 1, 'format_ids' => [Format::where('slug', '2d')->value('id')],
        ])->assertForbidden();

        // Không có quyền quản trị toàn hệ thống.
        $this->actingAs($manager)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($manager)->get(route('admin.activity-logs.index'))->assertForbidden();
        // Giá vé và mã giảm giá dùng chung cho mọi rạp: mặc định chỉ super admin được sửa.
        $this->actingAs($manager)->get(route('admin.pricing.index'))->assertForbidden();
        $this->actingAs($manager)->get(route('admin.promotions.index'))->assertForbidden();
        // Bật lại bằng cài đặt thì quản lý chi nhánh được sửa.
        config(['cinema.branch_manager_can_edit_prices' => true]);
        $this->actingAs($manager)->get(route('admin.pricing.index'))->assertOk();
        $this->actingAs($manager)->get(route('admin.promotions.index'))->assertOk();
    }

    public function test_p1_9_login_limit_is_per_email_and_ip(): void
    {
        RateLimiter::clear('login');
        $victim = 'nan-nhan-'.Str::random(5).'@qa.test';

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.store'), ['email' => $victim, 'password' => 'sai'])->assertStatus(302);
        }
        $this->post(route('login.store'), ['email' => $victim, 'password' => 'sai'])->assertStatus(429);

        // Nhân viên khác cùng mạng (cùng IP) vẫn đăng nhập được.
        $colleague = $this->user(User::ROLE_TICKET_SELLER);
        $this->post(route('login.store'), ['email' => $colleague->email, 'password' => 'password'])->assertStatus(302);
        $this->assertAuthenticatedAs($colleague);
    }

    public function test_p1_8_seat_page_has_compact_summary_and_real_legend(): void
    {
        $booking = $this->makeBooking();

        $this->actingAs($this->user('customer'))->get(route('bookings.seats', $booking->showtime))
            ->assertOk()
            ->assertSee('ys-showtime-card is-compact', false)
            ->assertSee('seat seat-swatch held', false)
            ->assertSee('Người khác đang giữ');
    }
}
