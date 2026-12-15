<?php

use App\Modules\Expense\Http\Controllers\KtipenExpenseController;
use Illuminate\Support\Facades\Route;

Route::get('/ping', function () {
    return response()->json(['module' => 'Expense', 'status' => 'active']);
});

Route::middleware(['auth:sanctum', 'tenant'])->group(function () {
    Route::get('/categories', [KtipenExpenseController::class, 'listCategories']);
    Route::post('/categories', [KtipenExpenseController::class, 'storeCategory']);
    Route::put('/categories/{id}', [KtipenExpenseController::class, 'updateCategory'])->whereNumber('id');
    Route::patch('/categories/{id}/status', [KtipenExpenseController::class, 'updateCategoryStatus'])->whereNumber('id');

    Route::get('/', [KtipenExpenseController::class, 'index']);
    Route::post('/', [KtipenExpenseController::class, 'store']);
    Route::get('/{id}', [KtipenExpenseController::class, 'show'])->whereNumber('id');
    Route::put('/{id}', [KtipenExpenseController::class, 'update'])->whereNumber('id');
    Route::patch('/{id}/cancel', [KtipenExpenseController::class, 'cancel'])->whereNumber('id');
});
