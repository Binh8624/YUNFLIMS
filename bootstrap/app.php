<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;


return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'admin' => \App\Http\Middleware\AdminMiddleware::class,
            'admin.audit' => \App\Http\Middleware\AdminActivityLogMiddleware::class,
            'active' => \App\Http\Middleware\ActiveAccountMiddleware::class,
            'verified.customer' => \App\Http\Middleware\EnsureCustomerEmailVerified::class,
        ]);

        // Cổng thanh toán gọi webhook từ máy chủ của họ nên không có CSRF token;
        // tính hợp lệ được kiểm tra bằng chữ ký trong PaymentService.
        // Đổi mật khẩu thì các phiên đăng nhập khác (máy khác, trình duyệt khác) bị đăng xuất.
        $middleware->web(append: [
            \Illuminate\Session\Middleware\AuthenticateSession::class,
            \App\Http\Middleware\SecurityHeaders::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'payment/webhook/*',
        ]);

    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Thiếu bảng/cột (42S02, 42S22) gần như luôn do chưa chạy migration sau khi cập nhật mã nguồn.
        // Ngoài production hiện hướng dẫn rõ thay cho trang 500 chung chung; production giữ trang 500.
        $exceptions->render(function (\Illuminate\Database\QueryException $e) {
            if (app()->isProduction() || ! in_array($e->errorInfo[0] ?? $e->getCode(), ['42S02', '42S22'], true)) {
                return null;
            }

            return response()->view('errors.minimal', [
                'code' => 500,
                'title' => 'Dữ liệu chưa được cập nhật theo phiên bản mới',
                'message' => 'Phần mềm vừa được cập nhật nhưng kho dữ liệu chưa được nâng cấp theo. Hãy nhờ người cài đặt làm bước cập nhật dữ liệu.',
                'technical' => "Sao lưu rồi chạy: php artisan db:backup && php artisan migrate (kiểm tra bằng php artisan app:doctor).\nLỗi gốc: ".\Illuminate\Support\Str::limit($e->getPrevious()?->getMessage() ?? $e->getMessage(), 300),
                'color' => '#f59e0b',
            ], 500);
        });

        // Lỗi trả về cho các nút bấm chạy ngầm (chọn ghế, bán vé, quét mã): luôn là câu tiếng Việt dễ hiểu.
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e, \Illuminate\Http\Request $request) {
            if (! $request->expectsJson()) {
                return null;
            }

            $messages = [
                401 => 'Bạn cần đăng nhập để tiếp tục.',
                403 => 'Bạn không có quyền thực hiện thao tác này.',
                404 => 'Không tìm thấy thông tin cần thiết. Hãy tải lại trang.',
                405 => 'Thao tác không hợp lệ. Hãy tải lại trang rồi thử lại.',
                413 => 'Tệp tải lên quá lớn.',
                419 => 'Phiên làm việc đã hết hạn. Hãy tải lại trang rồi thử lại.',
                429 => 'Bạn thao tác quá nhanh. Vui lòng đợi một chút rồi thử lại.',
                503 => 'Hệ thống đang bảo trì. Vui lòng quay lại sau.',
            ];
            $status = $e->getStatusCode();
            $original = $e->getMessage();

            // Câu báo lỗi do chính hệ thống viết bằng tiếng Việt thì giữ nguyên.
            if ($original !== '' && preg_match('/[àáảãạâầấẩẫậăằắẳẵặèéẻẽẹêềếểễệìíỉĩịòóỏõọôồốổỗộơờớởỡợùúủũụưừứửữựỳýỷỹỵđ]/iu', $original)) {
                return null;
            }

            return response()->json([
                'message' => $messages[$status] ?? ($status >= 500 ? 'Hệ thống đang gặp sự cố. Vui lòng thử lại sau.' : 'Không thực hiện được yêu cầu. Hãy tải lại trang rồi thử lại.'),
            ], $status, $e->getHeaders());
        });

        $exceptions->render(function (\Illuminate\Auth\AuthenticationException $e, \Illuminate\Http\Request $request) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Bạn cần đăng nhập để tiếp tục.'], 401)
                : null;
        });

        $exceptions->render(function (\Throwable $e, \Illuminate\Http\Request $request) {
            if (! $request->expectsJson() || config('app.debug') || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
                || $e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\AuthenticationException) {
                return null;
            }

            return response()->json(['message' => 'Hệ thống đang gặp sự cố. Vui lòng thử lại sau.'], 500);
        });
    })->create();
