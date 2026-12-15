<?php

use App\Modules\Reporting\Http\Controllers\KtipenReportingController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'tenant'])->group(function () {
    Route::get('/dashboard', [KtipenReportingController::class, 'dashboard']);
    Route::get('/sales', [KtipenReportingController::class, 'sales']);
    Route::get('/profit', [KtipenReportingController::class, 'profit']);
    Route::get('/products', [KtipenReportingController::class, 'products']);
    Route::get('/inventory', [KtipenReportingController::class, 'inventory']);
    Route::get('/inventory/movements', [KtipenReportingController::class, 'inventoryMovements']);
    Route::get('/procurement', [KtipenReportingController::class, 'procurement']);
    Route::get('/expenses', [KtipenReportingController::class, 'expenses']);
    Route::get('/shifts', [KtipenReportingController::class, 'shifts']);
    Route::get('/export', [KtipenReportingController::class, 'exportCsv']);
});
