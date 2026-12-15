<?php

use App\Core\Api\ApiResponse;
use App\Modules\SaaS\Http\Controllers\AuthController;
use App\Modules\SaaS\Http\Controllers\SubscriptionController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| KTipen Global API Routes (Canonical /api/v1)
|--------------------------------------------------------------------------
*/

Route::get('/ping', function () {
    return ApiResponse::success([
        'app' => config('app.name', 'KTipen'),
        'version' => config('app.version', '1.0'),
        'server_time' => now()->toIso8601String(),
    ], 'KTipen API is operational');
});

Route::get('/login', function () {
    return ApiResponse::error(
        title: 'Otentikasi Diperlukan',
        message: 'Token otentikasi Sanctum belum disertakan atau telah kadaluarsa.',
        statusCode: 401,
        errorCode: 'ERR_UNAUTHENTICATED'
    );
})->name('login');

Route::prefix('v1')->group(function () {
    // Safe Production Health Check (no DB names, hosts, credentials, or stack traces leaked)
    Route::get('/health', function () {
        $platformOk = false;
        $operationalOk = false;
        try {
            \Illuminate\Support\Facades\DB::connection('platform')->select('SELECT 1');
            $platformOk = true;
        } catch (\Throwable) {
        }
        try {
            \Illuminate\Support\Facades\DB::connection('operational')->select('SELECT 1');
            $operationalOk = true;
        } catch (\Throwable) {
        }
        $healthy = $platformOk && $operationalOk;
        return response()->json([
            'status' => $healthy ? 'ok' : 'degraded',
            'app' => config('app.name', 'KTipen'),
            'checks' => [
                'platform_db' => $platformOk ? 'up' : 'down',
                'operational_db' => $operationalOk ? 'up' : 'down',
            ],
            'timestamp' => now()->toIso8601String(),
        ], $healthy ? 200 : 503);
    });

    // Public Plans & Operational Auth
    Route::get('/plans', [SubscriptionController::class, 'plans']);
    Route::get('/plans/{code}', [SubscriptionController::class, 'showPlan']);

    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/auth/register-tenant', [AuthController::class, 'registerTenant'])->middleware('throttle:10,1');
    Route::post('/auth/password/forgot', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
    Route::post('/auth/password/reset', [AuthController::class, 'resetPassword'])->middleware('throttle:5,1');
    Route::get('/auth/avatar/{id}', [AuthController::class, 'showAvatar'])
        ->whereNumber('id')
        ->name('api.v1.auth.avatar');

    // Operational Authenticated Endpoints (`auth:sanctum` ONLY)
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::put('/auth/me', [AuthController::class, 'updateProfile']);
        Route::post('/auth/me/avatar', [AuthController::class, 'uploadAvatar']);
        Route::get('/auth/tenants', [AuthController::class, 'tenants']);
        Route::post('/auth/switch-context', [AuthController::class, 'switchContext']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::post('/auth/revoke-all', [AuthController::class, 'revokeAll']);
    });
});
