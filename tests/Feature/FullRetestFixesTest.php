<?php

namespace Tests\Feature;

use App\Http\Middleware\TidyInput;
use App\Models\Booking;
use App\Models\Movie;
use App\Models\NewsPost;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\PaymentRefund;
use App\Models\Promotion;
use App\Models\Seat;
use App\Models\TicketTypePrice;
use App\Models\User;
use App\Services\NewsImages;
use App\Services\Payment\BankTransferGateway;
use App\Services\Payment\ManualRefunds;
use App\Services\Payment\PaymentService;
use App\Services\Ticket\DiscountProofs;
use App\Support\PhotoOrientation;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PDOException;
use Tests\Concerns\CreatesTestBooking;
use Tests\TestCase;

/** 15 lỗi tìm thấy ở lần kiểm thử toàn bộ web 26/12/2026. */
class FullRetestFixesTest extends TestCase
{
    use CreatesTestBooking;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake(DiscountProofs::DISK);
        Storage::fake('public');
    }

    private function staff(string $role, ?Booking $booking = null): User
    {
        $staff = User::factory()->create();
        $staff->forceFill(['is_active' => true, 'role' => $role])->save();
        if ($booking) {
            $staff->cinemas()->attach($booking->showtime->room->cinema_id);
        }

        return $staff;
    }

    private function newsPost(array $attributes = []): NewsPost
    {
        return NewsPost::create($attributes + [
            'type' => 'news', 'title' => 'Bài '.Str::random(6), 'summary' => 'Tóm tắt', 'content' => 'Nội dung',
            'is_visible' => true, 'published_at' => now()->subHour(),
        ]);
    }

    private function newsForm(array $changes = []): array
    {
        return $changes + ['type' => 'event', 'title' => 'Bài thử', 'summary' => 'Tóm tắt', 'content' => 'Nội dung', 'is_visible' => 1];
    }

    /** Ảnh JPG nằm ngang (nửa trái đỏ, nửa phải xanh) kèm ghi chú xoay của điện thoại. */
    private function phonePhoto(int $orientation, int $width = 800, int $height = 400): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height, imagecolorallocate($image, 220, 0, 0));
        imagefilledrectangle($image, intdiv($width, 2), 0, $width, $height, imagecolorallocate($image, 0, 0, 220));
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();
        $tiff = 'MM'.pack('nN', 42, 8).pack('n', 1).pack('nnNnn', 0x0112, 3, 1, $orientation, 0).pack('N', 0);
        $exif = "\xFF\xE1".pack('n', strlen($tiff) + 8)."Exif\0\0".$tiff;

        return UploadedFile::fake()->createWithContent('chup-doc.jpg', substr($jpeg, 0, 2).$exif.substr($jpeg, 2));
    }

    private function colourAt(string $jpeg, float $x, float $y): string
    {
        $image = imagecreatefromstring($jpeg);
        $rgb = imagecolorat($image, (int) (imagesx($image) * $x), (int) (imagesy($image) * $y));

        return ($rgb >> 16 & 255) > ($rgb & 255) ? 'red' : 'blue';
    }

    // ---- 1. Nhiều người bán / đặt đúng cùng lúc ----

    public function test_a_database_clash_asks_to_press_again_instead_of_an_error_page(): void
    {
        $clash = function () {
            $previous = new PDOException('Deadlock found');
            $previous->errorInfo = ['40001', 1213, 'Deadlock found'];
            throw new QueryException('mysql', 'insert', [], $previous);
        };
        Route::middleware('web')->post('/thu-ban-cung-luc', $clash);

        $this->from('/movies')->post('/thu-ban-cung-luc', ['customer_name' => 'Lan'])
            ->assertRedirect('/movies')->assertSessionHasErrors('busy')->assertSessionHasInput('customer_name', 'Lan');
        $this->postJson('/thu-ban-cung-luc')->assertStatus(503)->assertJsonPath('message', fn ($message) => str_contains($message, 'bấm lại'));
    }

    public function test_pressing_sell_twice_opens_the_same_order(): void
    {
        $booking = $this->makeBooking();
        $seller = $this->staff(User::ROLE_TICKET_SELLER, $booking);
        \App\Models\StaffShift::create(['user_id' => $seller->id, 'cinema_id' => $booking->showtime->room->cinema_id, 'opened_at' => now(), 'opening_cash' => 0]);
        $sale = [
            'cinema_id' => $booking->showtime->room->cinema_id,
            'showtime_id' => $booking->showtime_id,
            'seat_ids' => Seat::where('room_id', $booking->showtime->room_id)->where('seat_number', '>', 2)->pluck('id')->all(),
            'customer_name' => 'Khách lẻ',
            'customer_phone' => '0912345678',
            'pos_request_key' => (string) Str::uuid(),
        ];

        $first = $this->actingAs($seller)->post(route('staff.pos.store'), $sale)->assertSessionHasNoErrors();
        $this->actingAs($seller)->post(route('staff.pos.store'), $sale)->assertSessionHasNoErrors()->assertRedirect($first->headers->get('Location'));
        $this->assertSame(1, Booking::where('pos_request_key', $sale['pos_request_key'])->count());

        // Nhân viên khác gửi lại đúng mã đó thì bị từ chối.
        $this->actingAs($this->staff(User::ROLE_TICKET_SELLER, $booking))->post(route('staff.pos.store'), $sale)->assertSessionHasErrors();
    }

    // ---- 2. Vé còn hiệu lực bị ghi "Đã hủy" ----

    public function test_a_valid_ticket_paid_twice_is_not_called_cancelled(): void
    {
        $booking = $this->makeBooking();
        $booking->update(['status' => 'confirmed', 'payment_status' => 'paid', 'payment_method' => 'vietqr', 'paid_at' => now(), 'hold_expires_at' => null]);
        app(ManualRefunds::class)->requestPayout(['booking_id' => $booking->id], 160000, PaymentRefund::METHOD_BANK_TRANSFER, null, $booking->user, 'Trả lần hai');

        $this->actingAs($booking->user)->get(route('bookings.show', $booking))->assertOk()
            ->assertSee('Vé của bạn vẫn dùng được bình thường')->assertDontSee('Vé đã hủy.');

        $booking->update(['status' => 'cancelled', 'payment_status' => 'refunded']);
        $this->actingAs($booking->user)->get(route('bookings.show', $booking))->assertSee('Vé đã hủy.');
    }

    // ---- 3. Trang quay vòng mãi khi bộ lọc trên đường dẫn sai ----

    public function test_reloading_a_page_with_a_wrong_filter_opens_the_page_and_says_why(): void
    {
        $booking = $this->makeBooking();
        $admin = $this->staff(User::ROLE_ADMIN);
        $seller = $this->staff(User::ROLE_TICKET_SELLER, $booking);
        $past = $booking->showtime;
        $past->update(['starts_at' => now()->subHours(3), 'ends_at' => now()->subHour()]);

        $pages = [
            [$seller, route('staff.pos.index'), ['cinema_id' => $past->room->cinema_id, 'showtime_id' => $past->id], ['cinema_id' => $past->room->cinema_id]],
            [$admin, route('admin.dashboard'), ['period' => 'custom'], []],
            [$admin, route('admin.dashboard'), ['period' => 'custom', 'from' => '2020-01-01', 'to' => '2026-01-01'], null],
            [$admin, route('admin.reports.index'), ['from' => 'abc'], []],
            [$admin, route('admin.showtimes.index'), ['date' => 'abc', 'period' => 'all'], ['period' => 'all']],
            [$admin, route('admin.promotions.index'), ['state' => 'abc'], []],
            [$admin, route('admin.news-posts.index'), ['type' => 'abc'], []],
            [$admin, route('admin.activity-logs.index'), ['search' => str_repeat('a', 200)], []],
        ];
        foreach ($pages as [$user, $page, $query, $kept]) {
            $url = $page.'?'.http_build_query($query);
            $response = $this->actingAs($user)->from($url)->get($url)->assertRedirect()->assertSessionHasErrors();
            if ($kept !== null) {
                $this->assertSame($page.($kept === [] ? '' : '?'.http_build_query($kept)), $response->headers->get('Location'));
            }
            // Đi tiếp như trình duyệt: phải dừng ở một trang mở được, có câu báo lỗi.
            for ($hops = 0; $response->isRedirect() && $hops < 5; $hops++) {
                $target = $response->headers->get('Location');
                $response = $this->from($target)->get($target);
            }
            $response->assertOk()->assertSee('alert-danger', false);
        }
        $this->actingAs($booking->user)->get(route('bookings.history', ['status' => 'abc']))->assertOk();
    }

    public function test_wrong_filter_sent_from_another_page_still_goes_back_there(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);
        $this->actingAs($admin)->from(route('admin.reports.index'))
            ->get(route('admin.reports.export', ['from' => 'abc']))
            ->assertRedirect(route('admin.reports.index'))->assertSessionHasErrors('from');
    }

    // ---- 4. Ảnh điện thoại chụp dọc bị nằm ngang ----

    public function test_phone_photos_are_stored_upright(): void
    {
        // Ghi chú => [ảnh đứng dọc?, màu ở góc trên-trái]
        $cases = [1 => [false, 'red'], 2 => [false, 'blue'], 3 => [false, 'blue'], 4 => [false, 'red'], 5 => [true, 'red'], 6 => [true, 'red'], 7 => [true, 'blue'], 8 => [true, 'blue']];
        foreach ($cases as $orientation => [$portrait, $topLeft]) {
            $photo = $this->phonePhoto($orientation);
            $this->assertSame($orientation, PhotoOrientation::of($photo->getContent()));
            $stored = Storage::disk('public')->get(app(NewsImages::class)->store($photo));
            [$width, $height] = getimagesizefromstring($stored);
            $this->assertSame($portrait ? [400, 800] : [800, 400], [$width, $height], 'Ghi chú '.$orientation);
            $this->assertSame($topLeft, $this->colourAt($stored, .1, .1), 'Ghi chú '.$orientation);
        }

        $path = app(DiscountProofs::class)->storeForUser($this->phonePhoto(6, 2400, 1200), 1);
        [$width, $height] = getimagesizefromstring(Storage::disk(DiscountProofs::DISK)->get($path));
        $this->assertSame([800, 1600], [$width, $height]);
    }

    public function test_broken_photo_notes_do_not_stop_the_upload(): void
    {
        foreach (['', 'x', "\xFF\xD8", "\xFF\xD8\xFF\xE1\x00\x01", "\xFF\xD8\xFF\xE1\xFF\xFFExif\0\0MM", "\xFF\xD8\xFF\xE1\x00\x20Exif\0\0II*\0\xFF\xFF\xFF\xFFaaaaaaaaaa"] as $bytes) {
            $this->assertSame(1, PhotoOrientation::of($bytes));
        }
    }

    // ---- 5, 10. Năm gõ sai ----

    public function test_impossible_years_are_refused_with_a_reason(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);
        $promotion = ['name' => 'Mã thử', 'code' => 'THUNAM', 'discount_type' => 'percentage', 'discount_value' => 10, 'applies_to' => 'order', 'channel' => 'all', 'is_active' => 1];
        $promotion['applies_to'] = array_key_first(Promotion::appliesToOptions());
        $promotion['channel'] = array_key_first(Promotion::channelOptions());
        foreach (['ends_at' => ['2099-01-01T10:00', '20271-01-01T10:00'], 'starts_at' => ['1950-01-01T10:00', '0001-01-01T00:00']] as $field => $values) {
            foreach ($values as $value) {
                $this->actingAs($admin)->post(route('admin.promotions.store'), [$field => $value] + $promotion)->assertSessionHasErrors($field);
            }
        }
        $this->actingAs($admin)->post(route('admin.promotions.store'), $promotion + ['ends_at' => '2037-12-31T23:00'])->assertSessionHasNoErrors();

        foreach (['event_starts_on', 'event_ends_on', 'published_at'] as $field) {
            $this->actingAs($admin)->post(route('admin.news-posts.store'), $this->newsForm([$field => '20261-01-05']))->assertSessionHasErrors($field);
        }
        $this->actingAs($admin)->post(route('admin.news-posts.store'), $this->newsForm(['published_at' => '2026-01-05T08:30', 'event_ends_on' => '2026-01-09']))->assertSessionHasNoErrors();
    }

    // ---- 6. Ảnh giấy tờ còn sót khi đổi ghế ----

    public function test_changing_seats_keeps_the_photo_of_kept_seats_and_removes_the_others(): void
    {
        TicketTypePrice::query()->updateOrCreate(['ticket_type' => 'student'], [
            'is_active' => true, 'adjustment_type' => 'fixed_price', 'amount' => 55000, 'day_type' => 'any', 'seat_types' => ['standard', 'vip'],
        ]);
        $booking = $this->makeBooking();
        [$a1, $a2, $a3] = Seat::where('room_id', $booking->showtime->room_id)->orderBy('seat_number')->pluck('id')->all();
        $this->actingAs($booking->user)->post(route('bookings.ticket-types', $booking), [
            'ticket_types' => [$a1 => 'student', $a2 => 'student'],
            'proofs' => [$a1 => UploadedFile::fake()->image('a1.jpg', 600, 400), $a2 => UploadedFile::fake()->image('a2.jpg', 600, 400)],
            'proof_consent' => '1',
        ])->assertSessionHasNoErrors();
        $photos = $booking->bookingSeats()->pluck('proof_path', 'seat_id');
        $this->assertCount(2, $photos->filter());

        $this->actingAs($booking->user)->postJson(route('bookings.seats.check', $booking->showtime), ['seats' => [$a2, $a3, $a3 + 1]])
            ->assertOk()->assertJsonPath('valid', true);
        // Bỏ A1 thì A1 thành ghế lẻ: khách chỉ được nhắc, đơn và ảnh chưa đổi gì.
        $this->assertSame($photos[$a1], $booking->bookingSeats()->where('seat_id', $a1)->value('proof_path'));

        $this->actingAs($booking->user)->postJson(route('bookings.seats.check', $booking->showtime), ['seats' => [$a1, $a2, $a3, $a3 + 1]])->assertJsonPath('valid', true);
        $kept = $booking->bookingSeats()->where('seat_id', $a1)->firstOrFail();
        $this->assertSame(['student', $photos[$a1]], [$kept->ticket_type, $kept->proof_path]);
        $this->assertSame($booking->bookingSeats()->sum('price') + 0.0, (float) $booking->fresh()->total_amount);

        // Bấm "Tiếp tục" không làm lệch tổng tiền của vé ưu đãi.
        $this->actingAs($booking->user)->post(route('bookings.store', $booking->showtime), ['seats' => [$a1, $a2, $a3, $a3 + 1]])->assertSessionHasNoErrors();
        $this->assertSame($booking->bookingSeats()->sum('price') + 0.0, (float) $booking->fresh()->total_amount);

        $this->actingAs($booking->user)->postJson(route('bookings.seats.check', $booking->showtime), ['seats' => [$a1, $a2]])->assertJsonPath('valid', true);
        $this->actingAs($booking->user)->postJson(route('bookings.seats.check', $booking->showtime), ['seats' => [$a3, $a3 + 1]])->assertJsonPath('valid', true);
        $this->assertSame([$a3, $a3 + 1], $booking->bookingSeats()->orderBy('seat_id')->pluck('seat_id')->all());
        Storage::disk(DiscountProofs::DISK)->assertMissing($photos[$a1]);
        Storage::disk(DiscountProofs::DISK)->assertMissing($photos[$a2]);
    }

    public function test_old_photos_without_a_seat_are_cleaned_up(): void
    {
        $booking = $this->makeBooking();
        $disk = Storage::disk(DiscountProofs::DISK);
        foreach (['dang-dung', 'bo-quen', 'vua-tai'] as $name) {
            $disk->put("discount-proofs/bookings/1/$name.jpg", 'x');
        }
        $booking->bookingSeats()->first()->update(['proof_path' => 'discount-proofs/bookings/1/dang-dung.jpg']);
        foreach (['dang-dung', 'bo-quen'] as $name) {
            touch($disk->path("discount-proofs/bookings/1/$name.jpg"), now()->subDays(2)->getTimestamp());
        }

        $this->assertSame(1, app(DiscountProofs::class)->prune());
        $disk->assertExists(['discount-proofs/bookings/1/dang-dung.jpg', 'discount-proofs/bookings/1/vua-tai.jpg']);
        $disk->assertMissing('discount-proofs/bookings/1/bo-quen.jpg');
    }

    // ---- 7. Khách chuyển sai số tiền ----

    public function test_wrong_transfer_amount_is_shown_to_staff_and_can_be_returned(): void
    {
        foreach (['enabled' => true, 'bank_bin' => '970418', 'account_no' => '1234567890', 'account_name' => 'RAP', 'bank_name' => 'BIDV', 'webhook_key' => 'KEY'] as $key => $value) {
            config(['payment.gateways.vietqr.'.$key => $value]);
        }
        $booking = $this->makeBooking();
        $payment = app(PaymentService::class)->initiate($booking, BankTransferGateway::NAME);
        $seller = $this->staff(User::ROLE_TICKET_SELLER, $booking);
        $send = fn (int $id, int $amount) => $this->postJson(route('payment.webhook', 'vietqr'), [
            'id' => $id, 'accountNumber' => '1234567890', 'transferType' => 'in', 'transferAmount' => $amount,
            'content' => BankTransferGateway::transferContent($payment), 'referenceCode' => 'FT'.$id,
        ], ['Authorization' => 'Apikey KEY']);
        $send(1, 100000)->assertSuccessful();
        $send(2, 60000)->assertSuccessful();
        [$first, $second] = PaymentEvent::wrongTransfer()->where('payment_id', $payment->id)->orderBy('id')->get()->all();

        $this->actingAs($seller)->get(route('staff.transfers.index'))->assertOk()
            ->assertSee('Khách chuyển sai số tiền')->assertSee('100.000 đ')->assertSee('60.000 đ');
        $other = $this->staff(User::ROLE_TICKET_SELLER, $this->makeBooking());
        $this->actingAs($other)->get(route('staff.transfers.index'))->assertDontSee('Khách chuyển sai số tiền');
        $this->actingAs($other)->post(route('staff.transfers.wrong-amount', $first), ['action' => 'return'])->assertForbidden();

        $this->actingAs($seller)->post(route('staff.transfers.wrong-amount', $first), ['action' => 'return'])->assertSessionHasNoErrors();
        $this->actingAs($seller)->post(route('staff.transfers.wrong-amount', $first), ['action' => 'return'])->assertSessionHasErrors();
        $this->actingAs($seller)->post(route('staff.transfers.wrong-amount', $second), ['action' => 'done'])->assertSessionHasNoErrors();
        $refund = PaymentRefund::where('booking_id', $booking->id)->sole();
        $this->assertSame(['100000.00', $booking->showtime->room->cinema_id], [$refund->amount, $refund->cinema_id]);
        $this->actingAs($seller)->get(route('staff.transfers.index'))->assertDontSee('Khách chuyển sai số tiền');
        $this->actingAs($seller)->get(route('staff.refunds.index'))->assertSee('100.000 đ')->assertSee('Khách chuyển sai số tiền');

        // Đơn vẫn chờ trả đúng tiền; trả lại khoản sai không làm hỏng giao dịch của đơn.
        $this->actingAs($seller)->post(route('staff.refunds.paid', $refund), ['note' => 'Đã chuyển'])->assertSessionHasNoErrors();
        $this->assertSame(Payment::STATUS_PENDING, $payment->fresh()->status);
        $send(3, (int) $payment->amount)->assertSuccessful();
        $this->assertSame('confirmed', $booking->fresh()->status);
    }

    // ---- 8, 9, 13, 15. Tin tức ----

    public function test_links_in_a_post_can_be_clicked_and_stay_safe(): void
    {
        $post = $this->newsPost(['content' => "Xem tại https://example.com/a?b=1&c=2.\n\n- \"https://example.com/x\" <script>alert(1)</script> javascript:alert(1)"]);

        $this->get(route('news.show', $post))->assertOk()
            ->assertSee('<a href="https://example.com/a?b=1&amp;c=2" target="_blank" rel="noopener noreferrer">https://example.com/a?b=1&amp;c=2</a>.', false)
            ->assertSee('<a href="https://example.com/x"', false)
            ->assertDontSee('<script>alert(1)', false)
            ->assertDontSee('href="javascript:', false);
    }

    public function test_a_finished_pinned_event_no_longer_leads_the_news_page(): void
    {
        NewsPost::query()->delete();
        $this->newsPost(['type' => 'event', 'title' => 'Sự kiện đã xong', 'is_pinned' => true, 'event_ends_on' => today()->subDay(), 'published_at' => now()->subDays(9)]);
        $this->newsPost(['title' => 'Tin mới nhất']);
        $running = $this->newsPost(['type' => 'event', 'title' => 'Sự kiện đang chạy', 'is_pinned' => true, 'event_ends_on' => today(), 'published_at' => now()->subDays(5)]);

        $this->assertSame(['Sự kiện đang chạy', 'Tin mới nhất', 'Sự kiện đã xong'], NewsPost::newestFirst()->pluck('title')->all());
        $this->get(route('news.index', ['page' => 999]))->assertRedirect(route('news.index', ['page' => 1]));
    }

    public function test_content_that_does_not_fit_the_storage_is_refused(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);
        $this->actingAs($admin)->post(route('admin.news-posts.store'), $this->newsForm(['content' => str_repeat('🎬', 20000)]))->assertSessionHasErrors('content');
        $this->actingAs($admin)->post(route('admin.news-posts.store'), $this->newsForm(['content' => str_repeat('ế', 20000)]))->assertSessionHasNoErrors();
    }

    // ---- 12, 14, 15. Ô nhập gửi sai kiểu ----

    public function test_a_list_sent_to_a_single_value_box_is_treated_as_empty(): void
    {
        $admin = $this->staff(User::ROLE_ADMIN);
        foreach (['admin.movies.index', 'admin.users.index', 'admin.rooms.index', 'admin.bookings.index', 'staff.transfers.index'] as $name) {
            $this->actingAs($admin)->get(route($name, ['search' => ['a' => ['b']], 'status' => ['x'], 'page' => ['1']]))->assertOk();
        }
        $this->actingAs($admin)->from('/profile')->followingRedirects()
            ->post(route('admin.promotions.store'), ['code' => ['a'], 'name' => ['b'], 'starts_at' => ['c']])->assertOk();
        $this->actingAs($admin)->from(route('admin.news-posts.create'))->followingRedirects()
            ->post(route('admin.news-posts.store'), $this->newsForm(['title' => ['x' => 'y'], 'event_starts_on' => "2026-01-01\0"]))->assertOk();
        auth()->logout();
        $this->from('/login')->followingRedirects()->post('/login', ['email' => ['a'], 'password' => ['b']])->assertOk();
        $this->from('/register')->followingRedirects()->post('/register', ['name' => ['a'], 'email' => ['a'], 'phone' => ['1']])->assertOk();
    }

    /** Ô nhận danh sách mới mà quên khai báo ở TidyInput thì sẽ bị coi là để trống. */
    public function test_every_list_box_on_the_pages_is_declared(): void
    {
        $names = [];
        foreach (File::allFiles(resource_path('views')) as $file) {
            preg_match_all('/name="([a-z_]+)((?:\[[^\]"]*\])+)"/', $file->getContents(), $matches, PREG_SET_ORDER);
            foreach ($matches as [, $name, $levels]) {
                $names[$name] = max($names[$name] ?? 0, substr_count(preg_replace('/\{\{.*?\}\}/', '', $levels), '['));
            }
        }
        $this->assertNotEmpty($names);
        foreach ($names as $name => $levels) {
            $this->assertGreaterThanOrEqual($levels, TidyInput::LISTS[$name] ?? 0, "Khai báo ô \"$name\" ở TidyInput::LISTS.");
        }
    }

    public function test_percent_and_underscore_are_searched_as_plain_text(): void
    {
        $movie = Movie::create(['title' => 'Giảm 50% '.Str::random(5), 'genre' => 'Drama', 'duration' => 90, 'status' => 'now_showing', 'age_rating' => 'P']);

        $this->getJson(route('movies.suggestions', ['search' => '0% ']))->assertOk();
        $this->assertSame([$movie->title], $this->getJson(route('movies.suggestions', ['search' => '50%']))->json());
        $this->assertSame([], $this->getJson(route('movies.suggestions', ['search' => '%%']))->json());
        $this->assertSame([], $this->getJson(route('movies.suggestions', ['search' => '__']))->json());
    }

    public function test_a_phone_of_one_repeated_digit_is_refused(): void
    {
        $rule = fn (string $phone) => validator(['phone' => $phone], ['phone' => [new \App\Rules\VietnamesePhone]])->passes();
        $this->assertFalse($rule('0000000000'));
        $this->assertFalse($rule('000 000 0000'));
        $this->assertTrue($rule('0900000000'));
    }
}
