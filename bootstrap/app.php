<?php

use App\Http\Middleware\CheckAccountStatus;
use App\Http\Middleware\PermissionMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\RoleMiddleware;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            CheckAccountStatus::class,
        ]);
        $middleware->alias([
            'permission' => PermissionMiddleware::class,
            'role' => RoleMiddleware::class,
        ]);
        $trustedProxies = env('TRUSTED_PROXIES');
        $trustedProxies = is_string($trustedProxies) ? trim($trustedProxies) : $trustedProxies;

        if ($trustedProxies === null || $trustedProxies === '') {
            $isVercel = env('VERCEL') || str_contains((string) env('APP_URL', ''), '.vercel.app');
            $trustedProxies = $isVercel ? '*' : (env('APP_ENV') === 'production' ? null : '*');
        }

        $middleware->trustProxies(at: $trustedProxies);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

if ($storagePath = env('LARAVEL_STORAGE_PATH', $_ENV['LARAVEL_STORAGE_PATH'] ?? ($_SERVER['LARAVEL_STORAGE_PATH'] ?? null))) {
    $app->useStoragePath($storagePath);
}

return $app;
