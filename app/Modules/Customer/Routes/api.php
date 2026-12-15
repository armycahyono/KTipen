<?php

use App\Modules\Customer\Http\Controllers\CustomerController;
use Illuminate\Support\Facades\Route;

Route::get('/ping', function () {
    return response()->json(['module' => 'Customer', 'status' => 'active']);
});

Route::middleware(['auth:sanctum', 'tenant'])->group(function () {
    Route::get('/search', [CustomerController::class, 'search']);
    Route::get('/', [CustomerController::class, 'index']);
    Route::post('/', [CustomerController::class, 'store']);
    Route::put('/{id}', [CustomerController::class, 'update'])->whereNumber('id');
    Route::get('/{id}/history', [CustomerController::class, 'history'])->whereNumber('id');
    Route::get('/{id}/recipients', [CustomerController::class, 'listRecipients'])->whereNumber('id');
    Route::post('/{id}/recipients', [CustomerController::class, 'storeRecipient'])->whereNumber('id');
    Route::put('/{id}/recipients/{recipientId}', [CustomerController::class, 'updateRecipient'])->whereNumber(['id', 'recipientId']);
    Route::delete('/{id}/recipients/{recipientId}', [CustomerController::class, 'destroyRecipient'])->whereNumber(['id', 'recipientId']);
    Route::delete('/{id}', [CustomerController::class, 'destroy'])
        ->whereNumber('id')
        ->middleware('role:owner,admin,supervisor');
});
