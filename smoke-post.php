<?php

/**
 * Script kiểm thử POST/PUT/PATCH/DELETE tạm thời cho YUNFLIMS trên SQLite tạm.
 * Chạy: php smoke-post.php
 */

$root = __DIR__;
$dbPath = $root . '/database/smoke_post.sqlite';
if (file_exists($dbPath)) {
    unlink($dbPath);
}
touch($dbPath);

foreach ([
    'APP_ENV' => 'testing',
    'APP_DEBUG' => 'true',
    'DB_CONNECTION' => 'sqlite',
    'DB_DATABASE' => $dbPath,
    'CACHE_STORE' => 'array',
    'SESSION_DRIVER' => 'array',
    'MAIL_MAILER' => 'array',
    'QUEUE_CONNECTION' => 'sync',
] as $key => $value) {
    putenv("$key=$value");
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}

require $root . '/vendor/autoload.php';

/** @var \Illuminate\Foundation\Application $app */
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Booking;
use App\Models\BookingSeat;
use App\Models\Cinema;
use App\Models\ConcessionOrder;
use App\Models\ConcessionProduct;
use App\Models\Format;
use App\Models\Movie;
use App\Models\Review;
use App\Models\Room;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

Artisan::call('migrate', ['--force' => true]);

$format = Format::where('slug', '2d')->firstOrFail();

$cinema = Cinema::create([
    'name' => 'Post Cinema',
    'address' => '2 Test',
    'city' => 'Hà Nội',
    'phone' => '0900000001',
    'is_active' => true,
]);

$room = Room::create([
    'cinema_id' => $cinema->id,
    'room_code' => 'PS1',
    'name' => 'Post Room',
    'format_id' => $format->id,
    'total_seats' => 20,
    'is_active' => true,
]);
$room->formats()->attach($format);

$seats = collect();
foreach ([1, 2] as $row) {
    foreach (range(1, 10) as $number) {
        $seats->push(Seat::create([
            'room_id' => $room->id,
            'seat_code' => chr(64 + $row) . $number,
            'row_number' => $row,
            'seat_number' => $number,
            'seat_type' => 'standard',
            'is_active' => true,
        ]));
    }
}
$seatIds = $seats->pluck('id')->all();

$movieCrud = Movie::create([
    'title' => 'Post CRUD Movie',
    'slug' => 'post-crud-movie',
    'genre' => 'Hành động',
    'duration' => 100,
    'status' => 'now_showing',
    'age_rating' => 'P',
    'format_id' => $format->id,
]);
$movieCrud->formats()->attach($format);

$movie = Movie::create([
    'title' => 'Post Showtime Movie',
    'slug' => 'post-showtime-movie',
    'genre' => 'Hài',
    'duration' => 100,
    'status' => 'now_showing',
    'age_rating' => 'P',
    'format_id' => $format->id,
]);
$movie->formats()->attach($format);

$makeShowtime = function (string $time, ?Room $targetRoom = null) use ($movie, $format, $room): Showtime {
    $starts = now()->addDay()->setTime((int) substr($time, 0, 2), (int) substr($time, 3, 2));

    return Showtime::create([
        'movie_id' => $movie->id,
        'room_id' => ($targetRoom ?? $room)->id,
        'format_id' => $format->id,
        'starts_at' => $starts,
        'ends_at' => $starts->copy()->addMinutes(100),
        'price' => 80000,
        'vip_price' => 100000,
        'couple_price' => 160000,
        'status' => 'scheduled',
    ]);
};

$showtimePos = $makeShowtime('09:00');
$showtimePaid = $makeShowtime('11:00');
$showtimeBook = $makeShowtime('13:00');
$showtimeCancel = $makeShowtime('15:00');
$showtimeAdminCancel = $makeShowtime('17:00');
$showtimeSlots = $makeShowtime('19:00');

$makeUser = function (string $name, string $email, string $role, bool $active = true): User {
    $user = User::create([
        'name' => $name,
        'email' => $email,
        'password' => 'password',
        'role' => $role,
        'member_tier' => 'new',
        'loyalty_points' => 0,
    ]);
    $user->forceFill(['is_active' => $active])->save();

    return $user;
};

$admin = $makeUser('Post Admin', 'post-admin@example.test', User::ROLE_SUPER_ADMIN);
$customer = $makeUser('Post Customer', 'post-customer@example.test', User::ROLE_CUSTOMER);
$seller = $makeUser('Post Seller', 'post-seller@example.test', User::ROLE_TICKET_SELLER);
$seller->forceFill(['cinema_id' => $cinema->id])->save();
$seller->cinemas()->attach($cinema);
$checker = $makeUser('Post Checker', 'post-checker@example.test', User::ROLE_TICKET_CHECKER);
$checker->forceFill(['cinema_id' => $cinema->id])->save();
$checker->cinemas()->attach($cinema);
$otherCustomer = $makeUser('Post Other', 'post-other@example.test', User::ROLE_CUSTOMER);

$makeBooking = function (
    User $user,
    Showtime $showtime,
    array $seatIds,
    string $status,
    string $paymentStatus,
    ?int $holdMinutes = 60,
    string $ticketStatus = 'available'
) use ($seats): Booking {
    $booking = Booking::create([
        'user_id' => $user->id,
        'showtime_id' => $showtime->id,
        'booking_code' => Booking::generateBookingCode(),
        'customer_name' => $user->name,
        'customer_phone' => '0900000002',
        'total_amount' => 80000 * count($seatIds),
        'status' => $status,
        'payment_method' => $paymentStatus === 'paid' ? 'mock_test' : null,
        'payment_status' => $paymentStatus,
        'paid_at' => $paymentStatus === 'paid' ? now() : null,
        'qr_code' => Booking::generateQrSvg('post'),
        'hold_expires_at' => $holdMinutes ? now()->addMinutes($holdMinutes) : null,
        'ticket_status' => $ticketStatus,
    ]);

    foreach ($seatIds as $seatId) {
        BookingSeat::create([
            'booking_id' => $booking->id,
            'showtime_id' => $showtime->id,
            'seat_id' => $seatId,
            'price' => 80000,
            'ticket_status' => $ticketStatus,
            'ticket_used_at' => $ticketStatus === 'used' ? now() : null,
            'ticket_code' => BookingSeat::generateTicketCode(),
        ]);
    }

    return $booking;
};

$paidBooking = $makeBooking($customer, $showtimePaid, [$seatIds[0], $seatIds[1]], 'confirmed', 'paid');
$pendingAttach = $makeBooking($customer, $showtimePaid, [$seatIds[2], $seatIds[3]], 'pending', 'pending');
$pendingCustomerCancel = $makeBooking($customer, $showtimeCancel, [$seatIds[4]], 'pending', 'pending');
$pendingAdminCancel = $makeBooking($customer, $showtimeAdminCancel, [$seatIds[5]], 'pending', 'pending');
$pendingStaffCancel = $makeBooking($customer, $showtimeSlots, [$seatIds[10]], 'pending', 'pending');
$usedBooking = $makeBooking($customer, $showtimePaid, [$seatIds[11]], 'confirmed', 'paid', 60, 'used');

$product = ConcessionProduct::create([
    'name' => 'Post Popcorn',
    'category' => 'food',
    'description' => 'Bắp',
    'price' => 30000,
    'stock_quantity' => 100,
    'is_active' => true,
]);

$review = Review::create([
    'movie_id' => $movie->id,
    'user_id' => $customer->id,
    'rating' => 5,
    'comment' => 'Phim hay',
]);

$app->instance(
    \Illuminate\Contracts\Debug\ExceptionHandler::class,
    new class($app) extends \Illuminate\Foundation\Exceptions\Handler {
        public function report(\Throwable $e): void
        {
        }

        public function render($request, \Throwable $e)
        {
            throw $e;
        }
    }
);

$http = $app->make(Illuminate\Contracts\Http\Kernel::class);

$results = [];
$failures = [];
$warnings = [];

$setUser = function (?User $user): void {
    if ($user) {
        Auth::guard('web')->setUser($user);
    } else {
        Auth::guard('web')->forgetUser();
    }
};

$request = function (string $label, string $method, string $uri, array $data = [], ?User $user = null, bool $json = false) use ($http, $setUser, &$results, &$failures, &$warnings): void {
    $setUser($user);

    // Mỗi request độc lập: xóa rate limiter (cache array) để không bị 429 giả.
    \Illuminate\Support\Facades\Cache::flush();

    $request = Request::create('/' . ltrim($uri, '/'), $method, $data);
    $request->headers->set('Accept', $json ? 'application/json' : 'text/html');

    try {
        $response = $http->handle($request);
        $status = $response->getStatusCode();
        $http->terminate($request, $response);
    } catch (\Throwable $e) {
        $status = 500;
        $entry = [
            'label' => $label,
            'method' => $method,
            'uri' => $uri,
            'error' => get_class($e) . ': ' . $e->getMessage(),
            'where' => $e->getFile() . ':' . $e->getLine(),
        ];

        if ($e instanceof \Illuminate\Validation\ValidationException) {
            $status = 422;
            $warnings[] = $entry;
        } elseif ($e instanceof \Illuminate\Auth\AuthenticationException) {
            $status = 302;
            $warnings[] = $entry;
        } elseif (method_exists($e, 'getStatusCode')) {
            $status = $e->getStatusCode();
            $warnings[] = $entry;
        } else {
            $failures[] = $entry;
        }
    }

    $formErrors = [];
    if ($request->hasSession()) {
        $bag = $request->session()->get('errors');
        if ($bag instanceof \Illuminate\Support\ViewErrorBag && $bag->any()) {
            $formErrors = $bag->all();
        }
        $flashError = $request->session()->get('error');
        if ($flashError) {
            $formErrors[] = (string) $flashError;
        }
    }

    $results[] = [
        'label' => $label,
        'method' => $method,
        'uri' => $uri,
        'status' => $status,
        'form_errors' => $formErrors,
    ];
};

// ===== KHÁCH =====
$request('Đăng ký tài khoản', 'POST', '/register', [
    'name' => 'Post Guest',
    'email' => 'post-guest@example.test',
    'password' => 'password',
    'password_confirmation' => 'password',
]);
$request('Đăng nhập', 'POST', '/login', [
    'email' => $customer->email,
    'password' => 'password',
]);
$request('Đăng xuất', 'POST', '/logout', [], $customer);

// ===== KHÁCH HÀNG =====
$request('Đánh giá phim', 'POST', "/movies/{$movie->id}/reviews", [
    'rating' => 4,
    'comment' => 'Rất ổn',
], $customer);
$request('Yêu thích phim', 'POST', "/movies/{$movie->id}/favorite", [], $customer);
$request('Cập nhật hồ sơ', 'PUT', '/profile', [
    'name' => 'Post Customer Updated',
    'email' => $customer->email,
], $customer);
$request('Đổi mật khẩu', 'PUT', '/profile/password', [
    'current_password' => 'password',
    'password' => 'newpassword',
    'password_confirmation' => 'newpassword',
], $customer);
$request('Đặt đồ ăn', 'POST', '/concessions/orders', [
    'cinema_id' => $cinema->id,
    'items' => [(string) $product->id => 2],
], $customer);
$request('Thêm đồ ăn vào booking', 'POST', "/bookings/{$pendingAttach->id}/concessions", [
    'items' => [(string) $product->id => 1],
], $customer);
$request('Kiểm tra ghế', 'POST', "/showtimes/{$showtimeBook->id}/seats/check", [
    'seats' => [$seatIds[6], $seatIds[7]],
], $customer, true);
$request('Tạo booking', 'POST', "/showtimes/{$showtimeBook->id}/bookings", [
    'seats' => [$seatIds[6], $seatIds[7]],
], $customer);
$newBooking = Booking::where('user_id', $customer->id)->where('showtime_id', $showtimeBook->id)->latest('id')->first();
$request('Thanh toán booking', 'POST', "/bookings/{$pendingAttach->id}/payment", [
    'payment_method' => 'mock_test',
], $customer);
$request('Gửi lại email xác nhận', 'POST', "/bookings/{$paidBooking->id}/confirmation-email", [], $customer);
$request('Hủy booking', 'POST', "/bookings/{$pendingCustomerCancel->id}/cancel", [], $customer);
if ($newBooking) {
    $request('Hủy booking đã thanh toán', 'POST', "/bookings/{$newBooking->id}/cancel", [], $customer);
}

// ===== ADMIN =====
$request('Tạo phim', 'POST', '/admin/movies', [
    'title' => 'Post New Movie',
    'slug' => '',
    'genre' => 'Kinh dị',
    'duration' => 95,
    'age_rating' => 'T16',
    'status' => 'coming_soon',
    'format_ids' => [$format->id],
], $admin);
$request('Cập nhật phim', 'PUT', "/admin/movies/{$movieCrud->id}", [
    'title' => 'Post CRUD Movie Updated',
    'slug' => $movieCrud->slug,
    'genre' => 'Hành động',
    'duration' => 100,
    'age_rating' => 'P',
    'status' => 'now_showing',
    'format_ids' => [$format->id],
], $admin);
$request('Xóa phim', 'DELETE', "/admin/movies/{$movieCrud->id}", [], $admin);
$request('Cập nhật rạp', 'PUT', "/admin/cinemas/{$cinema->id}", [
    'name' => $cinema->name,
    'address' => $cinema->address,
    'city' => $cinema->city,
    'phone' => $cinema->phone,
    'is_active' => 1,
], $admin);
$request('Tạo phòng', 'POST', '/admin/rooms', [
    'cinema_id' => $cinema->id,
    'room_code' => 'PS2',
    'name' => 'Post Room 2',
    'format_ids' => [$format->id],
    'total_seats' => 20,
    'is_active' => 1,
], $admin);
$postRoom = Room::where('room_code', 'PS2')->first();
if ($postRoom) {
    $request('Cập nhật phòng', 'PUT', "/admin/rooms/{$postRoom->id}", [
        'cinema_id' => $cinema->id,
        'room_code' => 'PS2',
        'name' => 'Post Room 2 Updated',
        'format_ids' => [$format->id],
        'total_seats' => 20,
        'is_active' => 1,
    ], $admin);
    $request('Thêm ghế', 'POST', "/admin/rooms/{$postRoom->id}/seats", [
        'row_number' => 1,
        'seat_number' => 1,
        'seat_type' => 'standard',
        'is_active' => 1,
    ], $admin);
    $request('Thêm hàng ghế', 'POST', "/admin/rooms/{$postRoom->id}/seats/rows", [
        'row_number' => 2,
        'seat_count' => 3,
        'seat_type' => 'vip',
    ], $admin);
    $request('Thêm cột ghế', 'POST', "/admin/rooms/{$postRoom->id}/seats/columns", [
        'seat_number' => 4,
        'seat_type' => 'standard',
    ], $admin);
    $postSeat = Seat::where('room_id', $postRoom->id)->where('row_number', 2)->where('seat_number', 4)->first();
    if ($postSeat) {
        $request('Cập nhật ghế', 'PUT', "/admin/rooms/{$postRoom->id}/seats/{$postSeat->id}", [
            'row_number' => 2,
            'seat_number' => 4,
            'seat_type' => 'couple',
            'is_active' => 1,
        ], $admin);
        $request('Xóa ghế', 'DELETE', "/admin/rooms/{$postRoom->id}/seats/{$postSeat->id}", [], $admin);
    }
    $tomorrow = now()->addDay()->toDateString();
    $request('Tạo suất chiếu', 'POST', '/admin/showtimes', [
        'movie_id' => $movie->id,
        'room_id' => $postRoom->id,
        'starts_on' => $tomorrow,
        'starts_time' => '16:00',
        'status' => 'scheduled',
        'format_id' => $format->id,
    ], $admin);
    $postShowtime = Showtime::where('room_id', $postRoom->id)->whereDate('starts_at', $tomorrow)->first();
    if ($postShowtime) {
        $request('Cập nhật suất chiếu', 'PUT', "/admin/showtimes/{$postShowtime->id}", [
            'movie_id' => $movie->id,
            'room_id' => $postRoom->id,
            'starts_on' => $tomorrow,
            'starts_time' => '18:00',
            'status' => 'scheduled',
            'format_id' => $format->id,
        ], $admin);
        $request('Xóa suất chiếu', 'DELETE', "/admin/showtimes/{$postShowtime->id}", [], $admin);
    }
    $request('Xem trước lịch tự động', 'POST', '/admin/showtimes/auto/preview', [
        'movie_id' => $movie->id,
        'format_id' => $format->id,
        'starts_on' => $tomorrow,
        'ends_on' => $tomorrow,
        'times' => ['20:00'],
        'room_ids' => [$postRoom->id],
        'price' => 80000,
        'vip_price' => 100000,
        'couple_price' => 160000,
    ], $admin);
    $request('Tạo lịch tự động', 'POST', '/admin/showtimes/auto', [
        'movie_id' => $movie->id,
        'format_id' => $format->id,
        'starts_on' => $tomorrow,
        'ends_on' => $tomorrow,
        'times' => ['21:00'],
        'room_ids' => [$postRoom->id],
        'price' => 80000,
        'vip_price' => 100000,
        'couple_price' => 160000,
    ], $admin);
}
$request('Tạo quy tắc giá', 'POST', '/admin/pricing', [
    'name' => 'Post Rule',
    'seat_type' => 'standard',
    'format_id' => $format->id,
    'day_type' => 'any',
    'adjustment_type' => 'increase_fixed',
    'amount' => 5000,
    'priority' => 1,
    'is_active' => 1,
], $admin);
$rule = \App\Models\PricingRule::where('name', 'Post Rule')->first();
if ($rule) {
    $request('Cập nhật quy tắc giá', 'PUT', "/admin/pricing/{$rule->id}", [
        'name' => 'Post Rule Updated',
        'seat_type' => 'standard',
        'format_id' => $format->id,
        'day_type' => 'any',
        'adjustment_type' => 'increase_fixed',
        'amount' => 6000,
        'priority' => 1,
        'is_active' => 1,
    ], $admin);
    $request('Xóa quy tắc giá', 'DELETE', "/admin/pricing/{$rule->id}", [], $admin);
}
$request('Cập nhật giá cơ bản', 'POST', '/admin/pricing/base-prices', [
    'standard' => 80000,
    'vip' => 100000,
    'couple' => 160000,
], $admin);
$request('Thêm ngày lễ', 'POST', '/admin/pricing/holidays', [
    'name' => 'Post Holiday',
    'holiday_date' => '2027-02-02',
], $admin);
$holiday = \App\Models\PricingHoliday::where('holiday_date', '2027-02-02')->first();
if ($holiday) {
    $request('Xóa ngày lễ', 'DELETE', "/admin/pricing/holidays/{$holiday->id}", [], $admin);
}
$request('Tạo sản phẩm bắp nước', 'POST', '/admin/concession-products', [
    'name' => 'Post Combo',
    'category' => 'combo',
    'price' => 50000,
    'stock_quantity' => 20,
    'is_active' => 1,
], $admin);
$postProduct = ConcessionProduct::where('name', 'Post Combo')->first();
if ($postProduct) {
    $request('Cập nhật sản phẩm bắp nước', 'PUT', "/admin/concession-products/{$postProduct->id}", [
        'name' => 'Post Combo Updated',
        'category' => 'combo',
        'price' => 55000,
        'stock_quantity' => 25,
        'is_active' => 1,
    ], $admin);
    $request('Đổi trạng thái sản phẩm', 'PATCH', "/admin/concession-products/{$postProduct->id}/toggle-status", [], $admin);
    $request('Xóa sản phẩm bắp nước', 'DELETE', "/admin/concession-products/{$postProduct->id}", [], $admin);
}
$adminOrder = ConcessionOrder::create([
    'order_code' => ConcessionOrder::generateOrderCode(),
    'user_id' => $customer->id,
    'cinema_id' => $cinema->id,
    'total_amount' => 30000,
    'status' => 'pending',
    'fulfillment_status' => 'pending',
]);
$adminOrder->items()->create([
    'product_id' => $product->id,
    'product_name' => $product->name,
    'quantity' => 1,
    'unit_price' => 30000,
    'line_total' => 30000,
]);

$counterOrder = ConcessionOrder::create([
    'order_code' => ConcessionOrder::generateOrderCode(),
    'user_id' => null,
    'cinema_id' => $cinema->id,
    'customer_name' => 'Khách quầy',
    'total_amount' => 30000,
    'status' => 'pending',
    'fulfillment_status' => 'pending',
]);
$counterOrder->items()->create([
    'product_id' => $product->id,
    'product_name' => $product->name,
    'quantity' => 1,
    'unit_price' => 30000,
    'line_total' => 30000,
]);
$request('Xác nhận đơn đồ ăn', 'PATCH', "/admin/concession-orders/{$adminOrder->id}/status", [
    'status' => 'confirmed',
], $admin);
$request('Cập nhật thanh toán đơn đồ ăn', 'PATCH', "/admin/concession-orders/{$adminOrder->id}/payment", [
    'payment_status' => 'paid',
    'payment_reference' => 'POST-REF',
], $admin);
$request('Hủy booking (admin)', 'PATCH', "/admin/bookings/{$pendingAdminCancel->id}/cancel", [], $admin);
$request('Tạo tài khoản nhân viên', 'POST', '/admin/users', [
    'name' => 'Post New Staff',
    'email' => 'post-new-staff@example.test',
    'password' => 'password',
    'password_confirmation' => 'password',
    'role' => 'ticket_seller',
    'cinema_id' => $cinema->id,
], $admin);
$newStaff = User::where('email', 'post-new-staff@example.test')->first();
if ($newStaff) {
    $request('Đổi vai trò nhân viên', 'PATCH', "/admin/users/{$newStaff->id}/role", [
        'role' => 'ticket_checker',
        'cinema_id' => $cinema->id,
    ], $admin);
    $request('Khóa/mở tài khoản', 'PATCH', "/admin/users/{$newStaff->id}/active", [], $admin);
    $request('Phân công rạp', 'PUT', "/admin/users/{$newStaff->id}/cinemas", [
        'cinemas' => [$cinema->id],
    ], $admin);
}
$request('Xóa đánh giá', 'DELETE', "/admin/reviews/{$review->id}", [], $admin);

// ===== NHÂN VIÊN =====
$request('Bán vé tại quầy', 'POST', '/staff/pos', [
    'cinema_id' => $cinema->id,
    'showtime_id' => $showtimePos->id,
    'seat_ids' => [$seatIds[8], $seatIds[9]],
    'customer_name' => 'Khách POS',
    'customer_phone' => '0912345678',
    'items' => [(string) $product->id => 1],
    'pos_request_key' => (string) Str::uuid(),
], $seller);
$request('Hủy booking (nhân viên)', 'POST', "/staff/bookings/{$pendingStaffCancel->id}/cancel", [], $seller);
$request('Tạo đơn đồ ăn tại quầy', 'POST', '/staff/concessions', [
    'cinema_id' => $cinema->id,
    'items' => [(string) $product->id => 1],
    'customer_name' => 'Khách lẻ',
    'pos_request_key' => (string) Str::uuid(),
], $seller);
$staffOrder = ConcessionOrder::where('created_by', $seller->id)->where('pos_request_key', '!=', null)->latest('id')->first();
$request('Thu tiền đơn đồ ăn', 'POST', "/staff/concessions/{$counterOrder->id}/payment", [], $seller);
$request('Bắt đầu chuẩn bị', 'POST', "/staff/concessions/{$counterOrder->id}/prepare", [], $seller);
$request('Sẵn sàng nhận', 'POST', "/staff/concessions/{$counterOrder->id}/ready", [], $seller);
$request('Quét mã đơn đồ ăn', 'POST', '/staff/scanner', [
    'code' => $counterOrder->order_code,
    'scan_type' => 'concession',
], $seller, true);
$pendingOrder = ConcessionOrder::where('user_id', $customer->id)
    ->where('status', 'pending')
    ->where('id', '!=', $adminOrder->id)
    ->latest('id')
    ->first();
if ($pendingOrder) {
    $request('Hủy đơn đồ ăn', 'POST', "/staff/concessions/{$pendingOrder->id}/cancel", [
        'reason' => 'Khách đổi ý',
    ], $seller);
}
$paidSeat = $paidBooking->bookingSeats()->first();
if ($paidSeat) {
    $request('Quét vé', 'POST', '/staff/scanner', [
        'code' => $paidSeat->ticket_code,
        'scan_type' => 'ticket',
        'showtime_id' => $showtimePaid->id,
    ], $checker, true);
}

// ===== TỔNG HỢP =====
$statusCounts = [];
foreach ($results as $row) {
    $statusCounts[$row['status']] = ($statusCounts[$row['status']] ?? 0) + 1;
}

echo "\n===== TỔNG HỢP =====\n";
ksort($statusCounts);
foreach ($statusCounts as $status => $count) {
    echo "HTTP $status: $count\n";
}

$nonExpected = array_values(array_filter($results, fn ($row) => ! in_array($row['status'], [200, 302], true)));
echo "\n===== KẾT QUẢ KHÁC 200/302 (" . count($nonExpected) . ") =====\n";
foreach ($nonExpected as $row) {
    echo str_pad($row['method'], 7) . ' ' . $row['status'] . '  ' . $row['uri'] . '  [' . $row['label'] . "]\n";
}

echo "\n===== LỖI 500 (" . count($failures) . ") =====\n";
foreach ($failures as $f) {
    echo "[{$f['label']}] {$f['method']} {$f['uri']}\n   {$f['error']}\n   {$f['where']}\n";
}

echo "\n===== CẢNH BÁO 4xx (" . count($warnings) . ") =====\n";
foreach ($warnings as $f) {
    echo "[{$f['label']}] {$f['method']} {$f['uri']}  {$f['error']}\n";
}

$withErrors = array_values(array_filter($results, fn ($row) => ! empty($row['form_errors'])));
echo "\n===== FORM TRẢ VỀ LỖI (" . count($withErrors) . ") =====\n";
foreach ($withErrors as $row) {
    echo "[{$row['label']}] {$row['method']} {$row['uri']}  " . implode(' | ', $row['form_errors']) . "\n";
}

file_put_contents(
    $root . '/smoke-post-result.json',
    json_encode(['results' => $results, 'failures' => $failures, 'warnings' => $warnings], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
);
