<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\BookingController as AdminBookingController;
use App\Http\Controllers\Admin\CinemaController;
use App\Http\Controllers\Admin\ConcessionProductController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\FormatController;
use App\Http\Controllers\Admin\MovieController;
use App\Http\Controllers\Admin\NewsPostController;
use App\Http\Controllers\Admin\PricingRuleController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\ReviewController as AdminReviewController;
use App\Http\Controllers\Admin\RoomController;
use App\Http\Controllers\Admin\ScheduleGeneratorController;
use App\Http\Controllers\Admin\SeatController;
use App\Http\Controllers\Admin\RoomShowtimeCancellationController;
use App\Http\Controllers\Admin\ShowtimeController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\ConcessionOrderController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\QuickBookingController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PaymentCallbackController;
use App\Http\Controllers\PaymentHistoryController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\Staff\BookingController as StaffBookingController;
use App\Http\Controllers\Staff\ConcessionOrderController as StaffConcessionOrderController;
use App\Http\Controllers\Staff\DashboardController as StaffDashboardController;
use App\Http\Controllers\Staff\PosController as StaffPosController;
use App\Http\Controllers\Staff\ReportController as StaffReportController;
use App\Http\Controllers\Staff\ShiftController as StaffShiftController;
use App\Http\Controllers\Staff\ScanController as StaffScanController;
use App\Http\Controllers\Staff\ScheduleController as StaffScheduleController;
use App\Http\Controllers\TicketVerificationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Trang công khai
|--------------------------------------------------------------------------
*/

Route::get('/', [HomeController::class, 'index'])->name('home');

Route::get('/movies', [HomeController::class, 'movies'])->name('movies.index');
Route::get('/movies/suggestions', [HomeController::class, 'suggestions'])
    ->middleware('throttle:60,1,movies.suggestions')
    ->name('movies.suggestions');
Route::get('/movies/{movie}', [HomeController::class, 'show'])->name('movies.show');

Route::get('/showtimes', [BookingController::class, 'index'])->name('showtimes.index');
Route::get('/quick-booking/options', [QuickBookingController::class, 'options'])
    ->middleware('throttle:120,1,quick-booking.options')
    ->name('quick-booking.options');

Route::get('/news', [NewsController::class, 'index'])->name('news.index');
Route::get('/news/{newsPost}', [NewsController::class, 'show'])->whereNumber('newsPost')->name('news.show');
Route::get('/services', [ServiceController::class, 'index'])->name('services.index');
Route::redirect('/services/vouchers', '/news?type=offer');
Route::get('/services/gift-cards', [ServiceController::class, 'giftCards'])->name('services.gift-cards');

// Trang bắp nước riêng đã bỏ: khách thêm đồ ăn ở bước thanh toán vé hoặc mua tại quầy.
Route::redirect('/concessions', '/showtimes');
Route::get('/concession-orders/{orderCode}/verify', [ConcessionOrderController::class, 'verify'])
    ->middleware('throttle:30,1,concession-orders.verify')
    ->name('concession-orders.verify');

Route::get('/tickets/{bookingCode}/verify', [TicketVerificationController::class, 'show'])
    ->middleware('throttle:30,1,tickets.verify')
    ->name('tickets.verify');
Route::post('/tickets/{bookingCode}/check-in', [TicketVerificationController::class, 'checkIn'])
    ->middleware(['auth', 'active', 'admin', 'can:check-tickets'])
    ->name('tickets.checkin');

/*
|--------------------------------------------------------------------------
| Trang chính sách và nội dung tĩnh
|--------------------------------------------------------------------------
*/

Route::view('/terms', 'pages.terms')->name('pages.terms');
Route::view('/privacy', 'pages.privacy')->name('pages.privacy');
Route::view('/refund-policy', 'pages.refund')->name('pages.refund');
Route::view('/age-rating', 'pages.age-rating')->name('pages.age-rating');
Route::view('/about', 'pages.about')->name('pages.about');
Route::get('/contact', [ServiceController::class, 'contact'])->name('pages.contact');
Route::view('/support', 'pages.support')->name('pages.support');
Route::view('/careers', 'pages.careers')->name('pages.careers');

/*
|--------------------------------------------------------------------------
| Cổng thanh toán gọi lại (không cần đăng nhập, xác minh bằng chữ ký)
|--------------------------------------------------------------------------
*/

Route::get('/payment/return/{gateway}', [PaymentCallbackController::class, 'return'])
    ->middleware('throttle:60,1,payment.return')
    ->name('payment.return');
Route::match(['get', 'post'], '/payment/webhook/{gateway}', [PaymentCallbackController::class, 'webhook'])
    ->middleware('throttle:120,1,payment.webhook')
    ->name('payment.webhook');

/*
|--------------------------------------------------------------------------
| Đăng ký / đăng nhập
|--------------------------------------------------------------------------
*/

Route::middleware('guest')->group(function () {
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:5,1,register.store')
        ->name('register.store');
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('login.store');

    // Đăng nhập bằng Google
    Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])->name('auth.google');
    Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])
        ->middleware('throttle:20,1,auth.google.callback')
        ->name('auth.google.callback');

    // Quên mật khẩu
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])
        ->middleware('throttle:5,1,password.email')
        ->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])
        ->middleware('throttle:10,1,password.update')
        ->name('password.update');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

/*
|--------------------------------------------------------------------------
| Khách hàng đã đăng nhập
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'active'])->group(function () {
    // Xác minh email khi tự đăng ký
    Route::get('/email/verify', [\App\Http\Controllers\EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [\App\Http\Controllers\EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1,verification.verify'])
        ->where(['id' => '[0-9]+'])
        ->name('verification.verify');
    Route::post('/email/verification-notification', [\App\Http\Controllers\EmailVerificationController::class, 'send'])
        ->middleware('throttle:3,1,verification.send')
        ->name('verification.send');

    // Hồ sơ, phim yêu thích, đánh giá
    Route::get('/profile', [AuthController::class, 'profile'])->name('profile');
    Route::put('/profile', [AuthController::class, 'updateProfile'])->name('profile.update');
    Route::get('/profile/discount-proof', [\App\Http\Controllers\DiscountProofController::class, 'show'])->name('profile.discount-proof');
    Route::post('/profile/discount-proof', [\App\Http\Controllers\DiscountProofController::class, 'store'])
        ->middleware('throttle:10,1,profile.discount-proof')
        ->name('profile.discount-proof.store');
    Route::delete('/profile/discount-proof', [\App\Http\Controllers\DiscountProofController::class, 'destroy'])->name('profile.discount-proof.destroy');
    Route::put('/profile/password', [AuthController::class, 'updatePassword'])
        ->middleware('throttle:5,1,profile.password')
        ->name('profile.password');

    Route::get('/favorites', [FavoriteController::class, 'index'])->name('favorites.index');
    Route::get('/membership', [\App\Http\Controllers\MembershipController::class, 'index'])->name('membership.index');
    Route::post('/membership/redeem', [\App\Http\Controllers\MembershipController::class, 'redeem'])
        ->middleware('throttle:5,1,membership.redeem')
        ->name('membership.redeem');
    Route::post('/movies/{movie}/favorite', [FavoriteController::class, 'toggle'])->name('movies.favorite');
    Route::post('/movies/{movie}/reviews', [ReviewController::class, 'store'])
        ->middleware(['verified.customer', 'throttle:10,1,movies.reviews.store'])
        ->name('movies.reviews.store');

    // Giữ ghế, thanh toán, mua đồ ăn: khách phải xác minh email trước.
    Route::middleware('verified.customer')->group(function () {
        // Chọn ghế và giữ ghế
        Route::get('/showtimes/{showtime}/seats', [BookingController::class, 'selectSeats'])->name('bookings.seats');
        Route::get('/showtimes/{showtime}/seats/status', [BookingController::class, 'seatStatus'])
            ->middleware('throttle:30,1,bookings.seats.status')
            ->name('bookings.seats.status');
        Route::post('/showtimes/{showtime}/seats/check', [BookingController::class, 'checkSeatSelection'])
            ->middleware('throttle:60,1,bookings.seats.check')
            ->name('bookings.seats.check');
        Route::post('/showtimes/{showtime}/bookings', [BookingController::class, 'store'])->name('bookings.store');

        // Đơn đặt vé
        Route::get('/bookings', [BookingController::class, 'history'])->name('bookings.history');
        Route::get('/bookings/{booking}', [BookingController::class, 'show'])->name('bookings.show');
        Route::get('/bookings/{booking}/ticket.pdf', [BookingController::class, 'ticketPdf'])
            ->middleware('throttle:20,1,bookings.ticket-pdf')
            ->name('bookings.ticket-pdf');
        Route::get('/bookings/{booking}/calendar.ics', [BookingController::class, 'calendar'])
            ->middleware('throttle:20,1,bookings.calendar')
            ->name('bookings.calendar');
        Route::post('/bookings/{booking}/cancel', [BookingController::class, 'cancel'])->name('bookings.cancel');
        Route::get('/bookings/{booking}/payment', [BookingController::class, 'payment'])->name('bookings.payment');
        Route::post('/bookings/{booking}/ticket-types', [\App\Http\Controllers\BookingTicketTypeController::class, 'update'])
            ->middleware('throttle:20,1,bookings.ticket-types')
            ->name('bookings.ticket-types');
        Route::get('/bookings/{booking}/seats/{bookingSeat}/proof', [\App\Http\Controllers\BookingTicketTypeController::class, 'proof'])
            ->name('bookings.proof');
        Route::post('/bookings/{booking}/promotion', [\App\Http\Controllers\BookingPromotionController::class, 'store'])
            ->middleware('throttle:10,1,bookings.promotion.store')
            ->name('bookings.promotion.store');
        Route::delete('/bookings/{booking}/promotion', [\App\Http\Controllers\BookingPromotionController::class, 'destroy'])
            ->name('bookings.promotion.destroy');
        Route::post('/bookings/{booking}/payment', [BookingController::class, 'processPayment'])
            ->middleware('throttle:10,1,bookings.payment.process')
            ->name('bookings.payment.process');
        Route::post('/bookings/{booking}/payment/check', \App\Http\Controllers\BookingPaymentCheckController::class)
            ->middleware('throttle:6,1,bookings.payment.check')
            ->name('bookings.payment.check');
        Route::post('/bookings/{booking}/confirmation-email', [BookingController::class, 'resendConfirmationEmail'])
            ->middleware('throttle:3,1,bookings.confirmation-email.resend')
            ->name('bookings.confirmation-email.resend');

        // Chuyển khoản ngân hàng bằng mã QR (VietQR)
        Route::get('/payment/vietqr/{payment}', [\App\Http\Controllers\BankTransferController::class, 'show'])
            ->name('payment.vietqr.show');
        Route::post('/payment/vietqr/{payment}/abandon', [\App\Http\Controllers\BankTransferController::class, 'abandon'])
            ->middleware('throttle:10,1,payment.vietqr.abandon')
            ->name('payment.vietqr.abandon');
        Route::get('/payment/vietqr/{payment}/status', [\App\Http\Controllers\BankTransferController::class, 'status'])
            ->middleware('throttle:40,1,payment.vietqr.status')
            ->name('payment.vietqr.status');

        // Cổng thanh toán mô phỏng
        Route::get('/payment/mock/{payment}/checkout', [PaymentCallbackController::class, 'mockCheckout'])
            ->name('payment.mock.checkout');
        Route::post('/payment/mock/{payment}/simulate', [PaymentCallbackController::class, 'mockSimulate'])
            ->middleware('throttle:10,1,payment.mock.simulate')
            ->name('payment.mock.simulate');

        // Bắp nước
        Route::post('/bookings/{booking}/concessions', [ConcessionOrderController::class, 'attachToBooking'])
            ->middleware('throttle:10,1,bookings.concessions.store')
            ->name('bookings.concessions.store');
        Route::post('/concessions/orders', [ConcessionOrderController::class, 'store'])
            ->middleware('throttle:10,1,concession-orders.store')
            ->name('concession-orders.store');
        Route::get('/concessions/orders', [ConcessionOrderController::class, 'myOrders'])
            ->name('concession-orders.index');
        Route::get('/concessions/orders/{concessionOrder}', [ConcessionOrderController::class, 'show'])
            ->name('concession-orders.show');
        Route::post('/concessions/orders/{concessionOrder}/payment', [ConcessionOrderController::class, 'pay'])
            ->middleware('throttle:10,1,concession-orders.pay')
            ->name('concession-orders.pay');
        Route::post('/concessions/orders/{concessionOrder}/cancel', [ConcessionOrderController::class, 'cancel'])
            ->middleware('throttle:10,1,concession-orders.cancel')
            ->name('concession-orders.cancel');
    });

    // Lịch sử giao dịch online của khách
    Route::get('/payments', [PaymentHistoryController::class, 'index'])->name('payments.history');
});

/*
|--------------------------------------------------------------------------
| Khu nhân viên rạp
|--------------------------------------------------------------------------
*/

Route::prefix('staff')
    ->name('staff.')
    ->middleware(['auth', 'active', 'admin'])
    ->group(function () {
        Route::get('/', [StaffDashboardController::class, 'index'])->name('dashboard');

        Route::middleware('can:sell-tickets')->group(function () {
            Route::get('/pos', [StaffPosController::class, 'index'])->name('pos.index');
            Route::get('/showtimes/{showtime}/seats', [StaffPosController::class, 'seats'])
                ->middleware('throttle:60,1,pos.seats')
                ->name('pos.seats');
            Route::post('/pos', [StaffPosController::class, 'store'])
                ->middleware('throttle:10,1,pos.store')
                ->name('pos.store');
            Route::get('/bookings', [StaffBookingController::class, 'index'])->name('bookings.index');
            Route::get('/bookings/{booking}', [StaffBookingController::class, 'show'])->name('bookings.show');
            Route::post('/bookings/{booking}/cancel', [StaffBookingController::class, 'cancel'])
                ->name('bookings.cancel');
            Route::get('/bookings/{booking}/receipt', [StaffBookingController::class, 'receipt'])
                ->name('bookings.receipt');
            Route::get('/bookings/{booking}/ticket.pdf', [StaffBookingController::class, 'ticketPdf'])
                ->middleware('throttle:30,1,staff.bookings.ticket-pdf')
                ->name('bookings.ticket-pdf');
            Route::post('/bookings/{booking}/reprint', [StaffBookingController::class, 'reprint'])
                ->middleware('throttle:20,1,bookings.reprint')
                ->name('bookings.reprint');
            // Quầy vé: quét mã QR chung của đơn, kiểm tra giấy tờ vé ưu đãi, in vé giấy từng ghế.
            Route::post('/tickets/lookup', [\App\Http\Controllers\Staff\TicketIssueController::class, 'lookup'])
                ->middleware('throttle:60,1,staff.tickets.lookup')
                ->name('tickets.lookup');
            Route::get('/bookings/{booking}/issue', [\App\Http\Controllers\Staff\TicketIssueController::class, 'show'])
                ->name('bookings.issue');
            Route::post('/bookings/{booking}/issue', [\App\Http\Controllers\Staff\TicketIssueController::class, 'store'])
                ->middleware('throttle:30,1,staff.bookings.issue')
                ->name('bookings.issue.store');
            Route::get('/bookings/{booking}/paper-tickets', [\App\Http\Controllers\Staff\TicketIssueController::class, 'tickets'])
                ->name('bookings.tickets');
            Route::get('/bookings/{booking}/seats/{bookingSeat}/proof', [\App\Http\Controllers\Staff\TicketIssueController::class, 'proof'])
                ->name('bookings.proof');
        });

        // Xác nhận tay tiền chuyển khoản (quyền theo loại đơn và rạp được kiểm tra trong controller).
        Route::middleware('can:handle-cash')->group(function () {
            Route::get('/transfers', [\App\Http\Controllers\Staff\BankTransferController::class, 'index'])
                ->name('transfers.index');
            Route::post('/transfers/{payment}/confirm', [\App\Http\Controllers\Staff\BankTransferController::class, 'confirm'])
                ->middleware('throttle:30,1,staff.transfers.confirm')
                ->name('transfers.confirm');
            Route::post('/transfers/wrong-amount/{event}', [\App\Http\Controllers\Staff\BankTransferController::class, 'resolveWrongAmount'])
                ->middleware('throttle:30,1,staff.transfers.wrong-amount')
                ->name('transfers.wrong-amount');
            Route::get('/refunds', [\App\Http\Controllers\Staff\RefundPayoutController::class, 'index'])
                ->name('refunds.index');
            Route::post('/refunds/{refund}/paid', [\App\Http\Controllers\Staff\RefundPayoutController::class, 'paid'])
                ->middleware('throttle:30,1,staff.refunds.paid')
                ->name('refunds.paid');
        });

        Route::middleware('can:manage-concessions')->group(function () {
            Route::get('/concessions', [StaffConcessionOrderController::class, 'index'])->name('concessions.index');
            Route::post('/concessions', [StaffConcessionOrderController::class, 'store'])
                ->middleware('throttle:10,1,concessions.store')
                ->name('concessions.store');
            Route::get('/concessions/{order}', [StaffConcessionOrderController::class, 'show'])->name('concessions.show');
            Route::post('/concessions/{order}/payment', [StaffConcessionOrderController::class, 'collectPayment'])
                ->name('concessions.payment');
            Route::post('/concessions/{order}/prepare', [StaffConcessionOrderController::class, 'prepare'])
                ->name('concessions.prepare');
            Route::post('/concessions/{order}/ready', [StaffConcessionOrderController::class, 'markReady'])
                ->name('concessions.ready');
            Route::post('/concessions/{order}/cancel', [StaffConcessionOrderController::class, 'cancel'])
                ->name('concessions.cancel');
            Route::post('/concessions/{order}/refund', [StaffConcessionOrderController::class, 'refund'])
                ->name('concessions.refund');
        });

        Route::middleware('can:check-tickets')->group(function () {
            Route::get('/scanner', [StaffScanController::class, 'index'])->name('scanner');
            Route::post('/scanner', [StaffScanController::class, 'scan'])
                ->middleware('throttle:120,1,scanner.scan')
                ->name('scanner.scan');
        });

        Route::middleware('can:view-schedule')->group(function () {
            Route::get('/schedule', [StaffScheduleController::class, 'index'])->name('schedule');
            Route::get('/schedule/{showtime}/seats', [StaffScheduleController::class, 'seats'])
                ->middleware('throttle:60,1,schedule.seats')
                ->name('schedule.seats');
        });

        Route::get('/reports', [StaffReportController::class, 'index'])
            ->middleware('can:staff-reports')
            ->name('reports');

        // Ca làm việc và bàn giao tiền mặt (nhân viên thu tiền: bán vé hoặc bán đồ ăn).
        Route::middleware('can:handle-cash')->group(function () {
            Route::get('/shifts', [StaffShiftController::class, 'index'])->name('shifts.index');
            Route::post('/shifts', [StaffShiftController::class, 'store'])
                ->middleware('throttle:10,1,staff.shifts.store')
                ->name('shifts.store');
            Route::get('/shifts/{shift}', [StaffShiftController::class, 'show'])->name('shifts.show');
            Route::post('/shifts/{shift}/close', [StaffShiftController::class, 'close'])
                ->middleware('throttle:10,1,staff.shifts.close')
                ->name('shifts.close');
        });
    });

/*
|--------------------------------------------------------------------------
| Khu quản trị
|--------------------------------------------------------------------------
*/

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'active', 'admin', 'admin.audit'])
    ->group(function () {
        Route::get('/', [DashboardController::class, 'index'])
            ->middleware('can:manage-reports')
            ->name('dashboard');

        // Rạp, phòng, ghế, suất chiếu
        Route::middleware('can:manage-cinema')->group(function () {
            Route::get('/showtimes/auto', [ScheduleGeneratorController::class, 'index'])->name('showtimes.auto');
            Route::post('/showtimes/auto/preview', [ScheduleGeneratorController::class, 'preview'])
                ->name('showtimes.auto.preview');
            Route::post('/showtimes/auto', [ScheduleGeneratorController::class, 'store'])->name('showtimes.auto.store');
            Route::get('/showtimes/available-slots', [ShowtimeController::class, 'availableSlots'])
                ->middleware('throttle:60,1,showtimes.available-slots')
                ->name('showtimes.available-slots');
            Route::resource('showtimes', ShowtimeController::class)->except(['show']);

            // Rạp chỉ được sửa; tạo / xóa rạp không có trong hệ thống.
            Route::resource('cinemas', CinemaController::class)->only(['index', 'edit', 'update']);
            Route::resource('rooms', RoomController::class)->except(['show']);
            Route::get('/rooms/{room}/cancel-showtimes', [RoomShowtimeCancellationController::class, 'create'])
                ->name('rooms.cancel-showtimes');
            Route::post('/rooms/{room}/cancel-showtimes', [RoomShowtimeCancellationController::class, 'store'])
                ->middleware('throttle:10,1,admin.rooms.cancel-showtimes')
                ->name('rooms.cancel-showtimes.store');

            Route::prefix('/rooms/{room}/seats')->name('rooms.seats.')->group(function () {
                Route::get('/', [SeatController::class, 'index'])->name('index');
                Route::post('/', [SeatController::class, 'store'])->name('store');
                Route::post('/rows', [SeatController::class, 'storeRow'])->name('rows.store');
                Route::delete('/rows/{rowNumber}', [SeatController::class, 'destroyRow'])->name('rows.destroy');
                Route::post('/columns', [SeatController::class, 'storeColumn'])->name('columns.store');
                Route::delete('/columns/{seatNumber}', [SeatController::class, 'destroyColumn'])->name('columns.destroy');
                Route::put('/{seat}', [SeatController::class, 'update'])->name('update');
                Route::patch('/{seat}/active', [SeatController::class, 'toggleActive'])->name('toggle');
                Route::delete('/{seat}', [SeatController::class, 'destroy'])->name('destroy');
            });
        });

        // Đơn đặt vé và thanh toán
        Route::middleware('can:manage-bookings')->group(function () {
            Route::get('/bookings', [AdminBookingController::class, 'index'])->name('bookings.index');
            Route::get('/bookings/{booking}', [AdminBookingController::class, 'show'])->name('bookings.show');
            Route::patch('/bookings/{booking}/cancel', [AdminBookingController::class, 'cancel'])->name('bookings.cancel');
            Route::post('/bookings/{booking}/resend-email', [AdminBookingController::class, 'resendEmail'])
                ->middleware('throttle:10,1,admin.bookings.resend-email')
                ->name('bookings.resend-email');
        });

        // Trang "Thanh toán" riêng của admin đã bỏ: giao dịch của từng đơn xem trong chi tiết đơn đặt vé.

        Route::middleware('can:manage-reports')->group(function () {
            Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
            Route::get('/reports/export', [ReportController::class, 'export'])->name('reports.export');
        });

        // Nội dung: phim, đánh giá, định dạng, giá vé, bắp nước
        Route::middleware('can:manage-content')->group(function () {
            Route::resource('movies', MovieController::class)->except(['show']);
            Route::resource('concession-products', ConcessionProductController::class)->except(['show', 'destroy']);

            Route::resource('news-posts', NewsPostController::class)->parameters(['news-posts' => 'newsPost'])->except(['show']);
            Route::post('/news-posts/{newsPost}/toggle', [NewsPostController::class, 'toggle'])->name('news-posts.toggle');

            Route::get('/reviews', [AdminReviewController::class, 'index'])->name('reviews.index');
            Route::delete('/reviews/{review}', [AdminReviewController::class, 'destroy'])->name('reviews.destroy');

            Route::get('/formats', [FormatController::class, 'index'])->name('formats.index');
            Route::post('/formats', [FormatController::class, 'store'])->name('formats.store');
            Route::put('/formats/{format}', [FormatController::class, 'update'])->name('formats.update');
            Route::delete('/formats/{format}', [FormatController::class, 'destroy'])->name('formats.destroy');

        });

        // Giá vé và mã giảm giá: admin và quản lý chi nhánh.
        Route::middleware('can:manage-pricing')->group(function () {
            Route::resource('promotions', \App\Http\Controllers\Admin\PromotionController::class)->except(['show', 'destroy']);

            Route::get('/pricing', [PricingRuleController::class, 'index'])->name('pricing.index');
            Route::post('/pricing', [PricingRuleController::class, 'store'])->name('pricing.store');
            Route::post('/pricing/base-prices', [PricingRuleController::class, 'updateBasePrices'])
                ->name('pricing.base-prices');
            Route::post('/pricing/surcharges', [PricingRuleController::class, 'updateSurcharges'])
                ->name('pricing.surcharges');
            Route::post('/pricing/ticket-types', [PricingRuleController::class, 'updateTicketTypes'])
                ->name('pricing.ticket-types');
            Route::post('/pricing/holidays', [PricingRuleController::class, 'storeHoliday'])
                ->name('pricing.holidays.store');
            Route::delete('/pricing/holidays/{pricingHoliday}', [PricingRuleController::class, 'destroyHoliday'])
                ->name('pricing.holidays.destroy');
            Route::get('/pricing/{pricingRule}/edit', [PricingRuleController::class, 'edit'])->name('pricing.edit');
            Route::put('/pricing/{pricingRule}', [PricingRuleController::class, 'update'])->name('pricing.update');
            Route::delete('/pricing/{pricingRule}', [PricingRuleController::class, 'destroy'])->name('pricing.destroy');
        });

        // Người dùng và nhật ký
        Route::middleware('can:manage-users')->group(function () {
            Route::get('/activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');
            Route::get('/users', [UserController::class, 'index'])->name('users.index');
            Route::post('/users', [UserController::class, 'store'])->name('users.store');
            Route::get('/users/{user}', [UserController::class, 'show'])->name('users.show');
            Route::patch('/users/{user}/role', [UserController::class, 'updateRole'])->name('users.role');
            Route::patch('/users/{user}/active', [UserController::class, 'toggleActive'])->name('users.active');
            Route::put('/users/{user}/cinemas', [UserController::class, 'updateCinemas'])->name('users.cinemas');
        });
    });
