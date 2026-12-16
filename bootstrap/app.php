<?php

use App\Http\Middleware\EnsureApiUserIsActive;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

$basePath = dirname(__DIR__);

$app = Application::configure(basePath: $basePath)
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // App Service / reverse proxies (Azure) terminate TLS in front of the app.
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'api.active' => EnsureApiUserIsActive::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->shouldRenderJsonWhen(
            static fn (Request $request, Throwable $e): bool => $request->is('api/*') || $request->expectsJson()
        );
    })->create();

if (is_dir($basePath.DIRECTORY_SEPARATOR.'public_html')) {
    $app->usePublicPath($basePath.DIRECTORY_SEPARATOR.'public_html');
}

return $app;
