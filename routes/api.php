<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AuthController;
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
});

Route::get('/me', [AuthController::class, 'me'])
    ->middleware(['auth:sanctum', 'api.active', 'throttle:api'])
    ->name('api.me');
