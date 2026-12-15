<?php

use App\Modules\Branch\Http\Controllers\BranchController;
use App\Modules\Branch\Http\Controllers\WarehouseController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'tenant'])->group(function () {
    // Branches (Spec Section K)
    Route::prefix('branches')->group(function () {
        Route::get('/', [BranchController::class, 'index']);
        Route::get('/{id}', [BranchController::class, 'show'])->whereNumber('id');
        Route::get('/{id}/warehouses', [BranchController::class, 'warehouses'])->whereNumber('id');

        Route::middleware('role:owner,admin')->group(function () {
            Route::post('/', [BranchController::class, 'store']);
            Route::put('/{id}', [BranchController::class, 'update'])->whereNumber('id');
            Route::patch('/{id}/status', [BranchController::class, 'updateStatus'])->whereNumber('id');
            Route::patch('/{id}/default', [BranchController::class, 'setDefault'])->whereNumber('id');
            Route::put('/{id}/warehouses', [BranchController::class, 'syncWarehouses'])->whereNumber('id');
        });
    });

    // Warehouses (Spec Section K)
    Route::prefix('warehouses')->group(function () {
        Route::get('/', [WarehouseController::class, 'index']);
        Route::get('/{id}', [WarehouseController::class, 'show'])->whereNumber('id');
        Route::get('/{id}/branches', [WarehouseController::class, 'branches'])->whereNumber('id');

        Route::middleware('role:owner,admin')->group(function () {
            Route::post('/', [WarehouseController::class, 'store']);
            Route::put('/{id}', [WarehouseController::class, 'update'])->whereNumber('id');
            Route::patch('/{id}/status', [WarehouseController::class, 'updateStatus'])->whereNumber('id');
            Route::patch('/{id}/default', [WarehouseController::class, 'setDefault'])->whereNumber('id');
            Route::put('/{id}/branches', [WarehouseController::class, 'syncBranches'])->whereNumber('id');
        });
    });
});
