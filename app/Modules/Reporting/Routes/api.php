<?php

use App\Modules\Reporting\Http\Controllers\AnalyticsDashboardController;
use App\Modules\Reporting\Http\Controllers\TenantReportsController;
use Illuminate\Support\Facades\Route;

Route::get('/ping', function () {
    return response()->json(['module' => 'Reporting', 'status' => 'active']);
});

Route::middleware(['auth:sanctum', 'tenant'])->group(function () {
    Route::get('/center', [TenantReportsController::class, 'center']);

    Route::middleware('role:owner,admin,supervisor')->group(function () {
        Route::get('/dashboard', [AnalyticsDashboardController::class, 'getDashboard']);
        Route::get('/sales/daily', [AnalyticsDashboardController::class, 'getDailySales']);
        Route::get('/products/daily', [AnalyticsDashboardController::class, 'getDailyProducts']);
        Route::get('/export/stream', [AnalyticsDashboardController::class, 'streamExport']);
        Route::get('/export/history', [AnalyticsDashboardController::class, 'exportHistory']);
    });
});
