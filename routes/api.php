<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ModuleController;
use App\Http\Controllers\Api\PasskeyAuthController;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:api')->get('/health', static function (): JsonResponse {
    return response()->json([
        'ok' => true,
        'status' => 'ok',
    ]);
})->name('api.health');

Route::prefix('auth')->group(function (): void {
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:api-login')
        ->name('api.auth.login');

    Route::post('/logout', [AuthController::class, 'logout'])
        ->middleware(['auth:sanctum', 'throttle:api'])
        ->name('api.auth.logout');

    Route::prefix('passkeys')->group(function (): void {
        Route::middleware(['auth:sanctum', 'api.active', 'throttle:api'])->group(function (): void {
            Route::post('/register/options', [PasskeyAuthController::class, 'registerOptions'])
                ->name('api.auth.passkeys.register.options');
            Route::post('/register/verify', [PasskeyAuthController::class, 'registerVerify'])
                ->name('api.auth.passkeys.register.verify');
        });

        Route::middleware('throttle:api-passkey-login')->group(function (): void {
            Route::post('/login/options', [PasskeyAuthController::class, 'loginOptions'])
                ->name('api.auth.passkeys.login.options');
            Route::post('/login/verify', [PasskeyAuthController::class, 'loginVerify'])
                ->name('api.auth.passkeys.login.verify');
        });
    });
});

Route::middleware(['auth:sanctum', 'api.active', 'throttle:api'])->group(function (): void {
    Route::get('/me', [AuthController::class, 'me'])->name('api.me');
    Route::get('/modules', [ModuleController::class, 'index'])->name('api.modules.index');
    Route::get('/modules/{module}', [ModuleController::class, 'show'])->name('api.modules.show');
});
