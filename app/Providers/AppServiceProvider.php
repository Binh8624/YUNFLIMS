<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Mật khẩu mọi tài khoản (khách, nhân viên, đặt lại): tối thiểu 8 ký tự, có cả chữ và số.
        \Illuminate\Validation\Rules\Password::defaults(fn () => \Illuminate\Validation\Rules\Password::min(8)->letters()->numbers());

        // Máy không chạy scheduler (Laragon): sau khi trả trang, tối đa 5 phút một lần tự gửi email nhắc giờ chiếu và gửi lại email lỗi.
        if (! $this->app->runningInConsole()) {
            $this->app->terminating(function () {
                try {
                    if (\Illuminate\Support\Facades\Cache::add('periodic:showtime-reminders', true, now()->addMinutes(5))) {
                        \App\Console\Commands\SendShowtimeReminders::queueDue(app(\App\Services\Mail\ConfirmationMailer::class));
                    }
                    // Email gửi lỗi lần trước (mất mạng, hộp thư chưa cài) được thử lại tối đa 5 phút một lần.
                    if (\Illuminate\Support\Facades\Cache::add('periodic:email-retry', true, now()->addMinutes(5))) {
                        app(\App\Services\Mail\ConfirmationMailer::class)->retryUnsent();
                    }
                    // Ảnh giấy tờ vé ưu đãi: xóa 7 ngày sau suất chiếu, mỗi ngày một lần.
                    if (\Illuminate\Support\Facades\Cache::add('periodic:discount-proofs-prune', true, now()->addDay())) {
                        app(\App\Services\Ticket\DiscountProofs::class)->prune();
                    }
                } catch (\Throwable $exception) {
                    report($exception);
                }
            });
        }

        // Quà sinh nhật được tặng ngay khi khách đăng nhập trong tháng sinh nhật (không tặng trùng).
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class, function ($event) {
            try {
                if ($event->user instanceof User) {
                    app(\App\Services\LoyaltyService::class)->grantBirthdayVoucher($event->user);
                }
            } catch (\Throwable $exception) {
                report($exception);
            }
        });

        // "Không đúng định dạng H:i" → mô tả dễ hiểu bằng tiếng Việt.
        \Illuminate\Support\Facades\Validator::replacer('date_format', function (string $message, string $attribute, string $rule, array $parameters) {
            $formats = [
                'H:i' => 'giờ:phút (ví dụ 19:30)',
                'H:i:s' => 'giờ:phút:giây',
                'Y-m-d' => 'ngày/tháng/năm',
                'Y-m-d H:i' => 'ngày/tháng/năm giờ:phút',
                'Y-m-d H:i:s' => 'ngày/tháng/năm giờ:phút',
                'Y-m' => 'tháng/năm',
            ];

            return str_replace(':format', $formats[$parameters[0] ?? ''] ?? 'ngày giờ hợp lệ', $message);
        });

        // Thông báo lỗi ngày tháng: "today/now/tomorrow" hiển thị bằng tiếng Việt.
        foreach (['after', 'after_or_equal', 'before', 'before_or_equal'] as $rule) {
            \Illuminate\Support\Facades\Validator::replacer($rule, function (string $message, string $attribute, string $rule, array $parameters, $validator) {
                $words = ['today' => 'hôm nay', 'now' => 'thời điểm hiện tại', 'tomorrow' => 'ngày mai', 'yesterday' => 'hôm qua'];
                $value = (string) ($parameters[0] ?? '');

                if (isset($words[strtolower($value)])) {
                    $shown = $words[strtolower($value)];
                } elseif (strtotime($value) === false) {
                    $shown = $validator->getDisplayableAttribute($value);
                } else {
                    $shown = \Illuminate\Support\Carbon::parse($value)->format('d/m/Y');
                }

                return str_replace(':date', $shown, $message);
            });
        }

        // Email đặt lại mật khẩu bằng tiếng Việt.
        \Illuminate\Auth\Notifications\ResetPassword::toMailUsing(function ($user, string $token) {
            $url = route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()]);

            return (new \Illuminate\Notifications\Messages\MailMessage)
                ->subject('YUNFLIMS - Đặt lại mật khẩu')
                ->greeting('Xin chào '.$user->name.',')
                ->line('Chúng tôi nhận được yêu cầu đặt lại mật khẩu cho tài khoản YUNFLIMS của bạn.')
                ->action('Đặt lại mật khẩu', $url)
                ->line('Đường dẫn có hiệu lực trong 60 phút.')
                ->line('Nếu bạn không yêu cầu, hãy bỏ qua email này. Mật khẩu hiện tại vẫn giữ nguyên.')
                ->salutation('Rạp chiếu phim YUNFLIMS');
        });

        // Email xác minh tài khoản bằng tiếng Việt.
        \Illuminate\Auth\Notifications\VerifyEmail::toMailUsing(function ($user, string $url) {
            return (new \Illuminate\Notifications\Messages\MailMessage)
                ->subject('YUNFLIMS - Xác minh email tài khoản')
                ->greeting('Xin chào '.$user->name.',')
                ->line('Cảm ơn bạn đã đăng ký tài khoản YUNFLIMS. Bấm nút dưới đây để xác minh email và bắt đầu đặt vé.')
                ->action('Xác minh email', $url)
                ->line('Đường dẫn có hiệu lực trong 60 phút.')
                ->line('Nếu bạn không đăng ký tài khoản, hãy bỏ qua email này.')
                ->salutation('Rạp chiếu phim YUNFLIMS');
        });

        // Phát hiện N+1: khi test thì ném lỗi, môi trường dev chỉ ghi log cảnh báo, production tắt.
        \Illuminate\Database\Eloquent\Model::preventLazyLoading(! $this->app->isProduction());
        if (! $this->app->runningUnitTests()) {
            \Illuminate\Database\Eloquent\Model::handleLazyLoadingViolationUsing(function ($model, string $relation) {
                \Illuminate\Support\Facades\Log::warning('N+1: lazy load ['.$relation.'] trên '.get_class($model));
            });
        }
        // Đăng nhập: 5 lần/phút cho mỗi cặp email + IP (chống dò mật khẩu một tài khoản),
        // và 30 lần/phút cho mỗi IP để quầy nhiều nhân viên dùng chung mạng không bị chặn nhầm.
        RateLimiter::for('login', function (Request $request) {
            $email = Str::lower(trim((string) $request->input('email')));

            return [
                Limit::perMinute(5)->by('login-email:'.$email.'|'.$request->ip()),
                // Cả rạp dùng chung một wifi (một địa chỉ IP) lúc đông khách: giới hạn theo IP phải đủ rộng.
                // Chặn dò mật khẩu từng tài khoản đã có giới hạn 5 lần/phút theo email ở trên.
                Limit::perMinute((int) config('auth.login_attempts_per_ip_per_minute', 120))->by('login-ip:'.$request->ip()),
            ];
        });

        Paginator::useBootstrapFive();

        Gate::define('access-admin', fn (User $user) => $user->isAdminStaff());
        Gate::define('manage-cinema', fn (User $user) => $user->hasPermission('manage_cinema'));
        Gate::define('manage-content', fn (User $user) => $user->hasPermission('manage_content'));
        Gate::define('manage-bookings', fn (User $user) => $user->hasPermission('manage_bookings'));
        Gate::define('manage-payments', fn (User $user) => $user->hasPermission('manage_payments'));
        Gate::define('manage-reports', fn (User $user) => $user->hasPermission('manage_reports'));
        Gate::define('manage-users', fn (User $user) => $user->hasPermission('manage_users'));
        Gate::define('check-tickets', fn (User $user) => $user->hasPermission('check_tickets'));
        Gate::define('sell-tickets', fn (User $user) => $user->hasPermission('sell_tickets'));
        Gate::define('manage-concessions', fn (User $user) => $user->hasPermission('manage_concessions'));
        Gate::define('staff-reports', fn (User $user) => $user->hasPermission('staff_reports'));
        Gate::define('handle-cash', fn (User $user) => $user->hasPermission('sell_tickets') || $user->hasPermission('manage_concessions'));
        Gate::define('view-schedule', fn (User $user) => $user->hasPermission('view_schedule'));
        // Định dạng phim thuộc nhóm nội dung; nhật ký hoạt động thuộc quản lý người dùng.
        Gate::define('manage-formats', fn (User $user) => $user->hasPermission('manage_content'));
        // Giá vé và mã giảm giá là chuyện tiền: chỉ admin và quản lý chi nhánh, không giao cho nhân viên nội dung.
        Gate::define('manage-pricing', fn (User $user) => $user->hasPermission('manage_pricing'));
        Gate::define('view-audit-logs', fn (User $user) => $user->hasPermission('manage_users'));

        Blade::if('admin', function () {
            return auth()->check() && auth()->user()->isAdminStaff();
        });
    }
}
