<?php

use App\Modules\Employee\Http\Controllers\EmployeeController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'tenant'])->group(function () {
    // Employees (Spec Section K)
    Route::prefix('employees')->group(function () {
        Route::middleware('role:owner,admin,supervisor')->group(function () {
            Route::get('/', [EmployeeController::class, 'index']);
            Route::get('/{id}', [EmployeeController::class, 'show'])->whereNumber('id');
        });

        Route::middleware('role:owner,admin')->group(function () {
            Route::post('/', [EmployeeController::class, 'store']);
            Route::put('/{id}', [EmployeeController::class, 'update'])->whereNumber('id');
            Route::patch('/{id}/status', [EmployeeController::class, 'updateStatus'])->whereNumber('id');
            Route::patch('/{id}/role', [EmployeeController::class, 'updateRole'])->whereNumber('id');
            Route::put('/{id}/branches', [EmployeeController::class, 'syncBranches'])->whereNumber('id');
            Route::put('/{id}/warehouses', [EmployeeController::class, 'syncWarehouses'])->whereNumber('id');
            Route::post('/{id}/reset-password', [EmployeeController::class, 'resetPassword'])->whereNumber('id');
        });
    });

    // Roles & Permissions (Spec Section K)
    Route::get('/roles', [EmployeeController::class, 'roles']);
    Route::get('/roles/{id}', [EmployeeController::class, 'showRole'])->whereNumber('id');
    Route::get('/permissions', [EmployeeController::class, 'permissions']);
    Route::put('/roles/{id}/permissions', [EmployeeController::class, 'syncRolePermissionsById'])
        ->whereNumber('id')
        ->middleware('role:owner,admin');
});
