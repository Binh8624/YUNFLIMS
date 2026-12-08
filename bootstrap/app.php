<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;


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

    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) {
            if ($response->getStatusCode() === 419 && $request->isMethod('POST') && $request->routeIs('logout')) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('home')
                    ->with('success', 'Phiên đã hết hạn. Bạn đã được đăng xuất.');
            }

            if ($response->getStatusCode() === 419) {
                return back()
                    ->withInput($request->except(['password', 'password_confirmation', '_token']))
                    ->withErrors(['session' => 'Phiên làm việc đã hết hạn. Vui lòng thử lại.']);
            }

            return $response;
        });
    })->create();
