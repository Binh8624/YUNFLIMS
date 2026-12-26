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
        $middleware->web(prepend: [
            \App\Http\Middleware\TidyInput::class,
        ], append: [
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

        // Đường dẫn có bộ lọc sai (ngày "abc", suất đã chiếu xong khi bấm tải lại): mặc định khách bị đưa về
        // trang trước đó, mà trang trước đó lại chính là đường dẫn này nên trình duyệt quay vòng mãi rồi báo lỗi.
        // Bỏ riêng phần sai, mở lại đúng trang đó và báo lý do.
        $exceptions->render(function (\Illuminate\Validation\ValidationException $e, \Illuminate\Http\Request $request) {
            if (! $request->isMethod('GET') || $request->expectsJson() || $e->redirectTo
                || strtok(url()->previous(), '?') !== $request->url()) {
                return null;
            }
            $query = $request->query();
            $wrong = array_map(fn (string $key) => strtok($key, '.'), array_keys($e->errors()));
            $kept = \Illuminate\Support\Arr::except($query, $wrong);
            // Lỗi không nằm ở phần nào trên đường dẫn (thiếu ngày khi chọn "tùy chọn"): bỏ hết bộ lọc.
            $kept = count($kept) === count($query) ? [] : $kept;
            if ($query === []) {
                return redirect('/')->withErrors($e->errors());
            }

            return redirect()->to($request->url().($kept === [] ? '' : '?'.http_build_query($kept)))->withErrors($e->errors());
        });

        // Hai người thao tác lên cùng dữ liệu đúng một lúc và hệ thống đã phải nhường một bên:
        // chưa có gì được lưu, nên mời bấm lại thay vì hiện trang lỗi.
        $exceptions->render(function (\Illuminate\Database\QueryException $e, \Illuminate\Http\Request $request) {
            if (! in_array((int) ($e->errorInfo[1] ?? 0), [1205, 1213], true)) {
                return null;
            }
            $message = 'Hệ thống đang có nhiều người thao tác cùng lúc nên chưa lưu được. Vui lòng bấm lại.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 503);
            }

            return $request->isMethod('GET') || $request->is('payment/webhook/*')
                ? null
                : back()->withInput($request->except(['password', 'password_confirmation', 'current_password', '_token']))
                    ->withErrors(['busy' => $message]);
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
