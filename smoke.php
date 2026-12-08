<?php

/**
 * Script kiểm thử tạm thời: quét toàn bộ route GET của YUNFLIMS trên DB SQLite tạm.
 * Chạy: php smoke.php
 */

$root = __DIR__;
$dbPath = $root . '/database/smoke_test.sqlite';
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
use App\Models\Payment;
use App\Models\PricingRule;
use App\Models\Review;
use App\Models\Room;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Artisan::call('migrate', ['--force' => true]);

$format = Format::where('slug', '2d')->firstOrFail();
$format3d = Format::where('slug', '3d')->first() ?: $format;

$cinema = Cinema::create([
    'name' => 'Smoke Cinema',
    'address' => '1 Test',
    'city' => 'Hà Nội',
    'phone' => '0900000000',
    'is_active' => true,
]);

$room = Room::create([
    'cinema_id' => $cinema->id,
    'room_code' => 'SM1',
    'name' => 'Smoke Room',
    'format_id' => $format->id,
    'total_seats' => 8,
    'is_active' => true,
]);
$room->formats()->attach($format);

$seats = collect(range(1, 8))->map(fn (int $n) => Seat::create([
    'room_id' => $room->id,
    'seat_code' => 'A' . $n,
    'row_number' => 1,
    'seat_number' => $n,
    'seat_type' => $n <= 2 ? 'vip' : ($n >= 7 ? 'couple' : 'standard'),
    'is_active' => true,
]));

$movie = Movie::create([
    'title' => 'Smoke Movie',
    'slug' => 'smoke-movie',
    'genre' => 'Hành động',
    'duration' => 100,
    'status' => 'now_showing',
    'age_rating' => 'P',
    'format_id' => $format->id,
    'is_featured' => true,
]);
$movie->formats()->attach($format);

$showtime = Showtime::create([
    'movie_id' => $movie->id,
    'room_id' => $room->id,
    'format_id' => $format->id,
    'starts_at' => now()->addDay()->setTime(19, 0),
    'ends_at' => now()->addDay()->setTime(21, 0),
    'price' => 80000,
    'vip_price' => 100000,
    'couple_price' => 160000,
    'status' => 'scheduled',
]);

$pastShowtime = Showtime::create([
    'movie_id' => $movie->id,
    'room_id' => $room->id,
    'format_id' => $format->id,
    'starts_at' => now()->subDay()->setTime(19, 0),
    'ends_at' => now()->subDay()->setTime(21, 0),
    'price' => 80000,
    'status' => 'scheduled',
]);

$admin = User::create([
    'name' => 'Smoke Admin',
    'email' => 'smoke-admin@example.test',
    'password' => 'password',
    'role' => User::ROLE_SUPER_ADMIN,
    'member_tier' => 'new',
    'loyalty_points' => 0,
]);
$admin->forceFill(['is_active' => true])->save();

$customer = User::create([
    'name' => 'Smoke Customer',
    'email' => 'smoke-customer@example.test',
    'password' => 'password',
    'role' => User::ROLE_CUSTOMER,
    'member_tier' => 'new',
    'loyalty_points' => 0,
]);
$customer->forceFill(['is_active' => true])->save();

$seller = User::create([
    'name' => 'Smoke Seller',
    'email' => 'smoke-seller@example.test',
    'password' => 'password',
    'role' => User::ROLE_TICKET_SELLER,
]);
$seller->forceFill(['is_active' => true, 'cinema_id' => $cinema->id])->save();
$seller->cinemas()->attach($cinema);

$booking = Booking::create([
    'user_id' => $customer->id,
    'showtime_id' => $showtime->id,
    'booking_code' => Booking::generateBookingCode(),
    'total_amount' => 160000,
    'status' => 'confirmed',
    'payment_method' => 'mock_test',
    'payment_status' => 'paid',
    'paid_at' => now(),
    'qr_code' => Booking::generateQrSvg('smoke'),
    'hold_expires_at' => now()->addMinutes(30),
    'ticket_status' => 'available',
]);
foreach ($seats->take(2) as $seat) {
    BookingSeat::create([
        'booking_id' => $booking->id,
        'showtime_id' => $showtime->id,
        'seat_id' => $seat->id,
        'price' => 80000,
        'ticket_status' => 'available',
        'ticket_code' => 'YF-T-' . strtoupper(\Illuminate\Support\Str::random(12)),
    ]);
}

$payment = Payment::create([
    'booking_id' => $booking->id,
    'gateway' => 'mock',
    'method' => 'mock',
    'order_ref' => 'SMOKE-' . strtoupper(\Illuminate\Support\Str::random(8)),
    'amount' => 160000,
    'currency' => 'VND',
    'status' => Payment::STATUS_SUCCEEDED,
    'idempotency_key' => (string) \Illuminate\Support\Str::uuid(),
    'paid_at' => now(),
]);

$product = ConcessionProduct::create([
    'name' => 'Smoke Combo',
    'category' => 'combo',
    'description' => 'Bắp + nước',
    'price' => 65000,
    'is_active' => true,
]);

$concessionOrder = ConcessionOrder::create([
    'order_code' => ConcessionOrder::generateOrderCode(),
    'user_id' => $customer->id,
    'cinema_id' => $cinema->id,
    'total_amount' => 65000,
    'status' => 'paid',
    'fulfillment_status' => 'pending',
    'payment_method' => 'cash',
    'paid_at' => now(),
]);
$concessionOrder->items()->create([
    'product_id' => $product->id,
    'product_name' => $product->name,
    'quantity' => 1,
    'unit_price' => 65000,
    'line_total' => 65000,
]);

$review = Review::create([
    'movie_id' => $movie->id,
    'user_id' => $customer->id,
    'rating' => 5,
    'comment' => 'Phim hay',
]);
$customer->favoriteMovies()->attach($movie);

$pricingRule = PricingRule::create([
    'name' => 'Smoke rule',
    'seat_type' => 'vip',
    'format_id' => $format->id,
    'day_type' => 'weekend',
    'amount_type' => 'surcharge',
    'amount' => 10000,
    'priority' => 1,
    'is_active' => true,
]);

$params = [
    'movie' => $movie->id,
    'showtime' => $showtime->id,
    'booking' => $booking->id,
    'cinema' => $cinema->id,
    'room' => $room->id,
    'seat' => $seats->first()->id,
    'user' => $customer->id,
    'review' => $review->id,
    'concessionOrder' => $concessionOrder->id,
    'order' => $concessionOrder->id,
    'format' => $format->id,
    'pricingRule' => $pricingRule->id,
    'rowNumber' => 1,
    'seatNumber' => 1,
    'bookingCode' => $booking->booking_code,
    'orderCode' => $concessionOrder->order_code,
];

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

$roles = [
    'guest' => null,
    'customer' => $customer,
    'seller' => $seller,
    'admin' => $admin,
];

$results = [];
$failures = [];
$warnings = [];

foreach ($roles as $roleName => $user) {
    if ($user) {
        Auth::guard('web')->setUser($user);
    } else {
        Auth::guard('web')->forgetUser();
    }

    foreach (Route::getRoutes() as $route) {
        if (! in_array('GET', $route->methods(), true)) {
            continue;
        }

        $uri = $route->uri();
        if (str_starts_with($uri, '_') || $uri === 'up' || str_starts_with($uri, 'storage/')) {
            continue;
        }

        // Chỉ quét route phù hợp với vai trò để tránh nhiễu 403.
        if ($roleName === 'guest' && (str_starts_with($uri, 'admin') || str_starts_with($uri, 'staff') || str_starts_with($uri, 'profile') || str_starts_with($uri, 'bookings') || str_starts_with($uri, 'favorites'))) {
            continue;
        }
        if ($roleName === 'customer' && (str_starts_with($uri, 'admin') || str_starts_with($uri, 'staff'))) {
            continue;
        }
        if ($roleName === 'seller' && (str_starts_with($uri, 'admin') || str_starts_with($uri, 'profile') || str_starts_with($uri, 'bookings') || str_starts_with($uri, 'favorites') || str_starts_with($uri, 'movies') || str_starts_with($uri, 'showtimes') || str_starts_with($uri, 'tickets'))) {
            continue;
        }

        $url = $uri === '/' ? '/' : '/' . $uri;
        $missing = false;
        $url = preg_replace_callback('/\{(\w+)\??\}/', function ($m) use ($params, &$missing) {
            if (! array_key_exists($m[1], $params)) {
                $missing = true;

                return '__missing__';
            }

            return (string) $params[$m[1]];
        }, $url);

        if ($missing) {
            continue;
        }

        if (str_ends_with($url, '/suggestions')) {
            $url .= '?search=smoke';
        }

        if (str_ends_with($url, '/admin/showtimes/available-slots')) {
            $url .= '?movie_id=' . $movie->id
                . '&room_id=' . $room->id
                . '&format_id=' . $format->id
                . '&date=' . now()->addDay()->toDateString();
        }

        try {
            $request = Request::create($url, 'GET');
        } catch (\Throwable $e) {
            echo "BAD URL: [$url] -> " . $e->getMessage() . "\n";

            continue;
        }
        $request->headers->set('Accept', 'text/html');
        try {
            $response = $http->handle($request);
            $status = $response->getStatusCode();
            $http->terminate($request, $response);
        } catch (\Throwable $e) {
            $status = 500;
            $errorStatus = null;

            if ($e instanceof \Illuminate\Auth\AuthenticationException) {
                $status = 302;
                $errorStatus = 302;
            } elseif ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                $status = $e->getStatusCode();
                $errorStatus = $status;
            } elseif ($e instanceof \Illuminate\Validation\ValidationException) {
                $status = 422;
                $errorStatus = 422;
            }

            $entry = [
                'role' => $roleName,
                'uri' => $url,
                'name' => $route->getName(),
                'error' => get_class($e) . ': ' . $e->getMessage(),
                'where' => $e->getFile() . ':' . $e->getLine(),
            ];

            if ($errorStatus !== null && $errorStatus !== 302) {
                $warnings[] = $entry;
            } elseif ($errorStatus === null) {
                $failures[] = $entry;
            }
        }

        $results[] = ['role' => $roleName, 'uri' => $url, 'status' => $status];
    }
}

$statusCounts = [];
foreach ($results as $row) {
    $statusCounts[$row['status']] = ($statusCounts[$row['status']] ?? 0) + 1;
}

echo "\n===== TỔNG HỢP =====\n";
ksort($statusCounts);
foreach ($statusCounts as $status => $count) {
    echo "HTTP $status: $count\n";
}

$non200 = array_values(array_filter($results, fn ($r) => $r['status'] !== 200));
echo "\n===== ROUTE KHÔNG TRẢ 200 (" . count($non200) . ") =====\n";
foreach ($non200 as $row) {
    echo str_pad($row['role'], 9) . ' ' . $row['status'] . '  ' . $row['uri'] . "\n";
}

echo "\n===== LỖI 500 (" . count($failures) . ") =====\n";
foreach ($failures as $f) {
    echo "[{$f['role']}] {$f['uri']}\n   {$f['error']}\n   {$f['where']}\n";
}

echo "\n===== CẢNH BÁO 4xx (" . count($warnings) . ") =====\n";
foreach ($warnings as $f) {
    echo "[{$f['role']}] {$f['uri']}  {$f['error']}\n";
}

file_put_contents($root . '/smoke-result.json', json_encode(['results' => $results, 'failures' => $failures, 'warnings' => $warnings], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
