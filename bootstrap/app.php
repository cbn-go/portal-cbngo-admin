<?php

use App\Http\Middleware\EnsureApiAbility;
use App\Http\Middleware\EnsureApiUserIsActive;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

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
            'api.ability' => EnsureApiAbility::class,
            'api.active' => EnsureApiUserIsActive::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->shouldRenderJsonWhen(
            static fn (Request $request, Throwable $e): bool => $request->is('api/*') || $request->expectsJson()
        );

        $exceptions->render(static function (AccessDeniedHttpException $e, Request $request): ?JsonResponse {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'message' => 'Você não tem permissão para acessar este recurso.',
                'code' => 'forbidden',
            ], 403);
        });
    })->create();

if (is_dir($basePath.DIRECTORY_SEPARATOR.'public_html')) {
    $app->usePublicPath($basePath.DIRECTORY_SEPARATOR.'public_html');
}

return $app;
