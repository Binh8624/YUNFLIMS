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
        ]);

        // Cổng thanh toán gọi webhook từ máy chủ của họ nên không có CSRF token;
        // tính hợp lệ được kiểm tra bằng chữ ký trong PaymentService.
        $middleware->web(append: [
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
                'title' => 'Database chưa được cập nhật',
                'message' => 'Mã nguồn mới cần bảng/cột chưa có trong database. Sao lưu rồi chạy: php artisan db:backup && php artisan migrate (kiểm tra bằng php artisan app:doctor). Chi tiết: '.\Illuminate\Support\Str::limit($e->getPrevious()?->getMessage() ?? $e->getMessage(), 160),
                'color' => '#f59e0b',
            ], 500);
        });
    })->create();
