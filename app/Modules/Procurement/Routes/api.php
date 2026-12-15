<?php

use App\Modules\Procurement\Http\Controllers\KtipenProcurementController;
use Illuminate\Support\Facades\Route;

Route::get('/procurement/ping', function () {
    return response()->json(['module' => 'Procurement', 'status' => 'active']);
});

Route::middleware(['auth:sanctum', 'tenant'])->group(function () {
    // Suppliers
    Route::prefix('suppliers')->group(function () {
        Route::get('/', [KtipenProcurementController::class, 'listSuppliers']);
        Route::post('/', [KtipenProcurementController::class, 'storeSupplier']);
        Route::get('/{id}', [KtipenProcurementController::class, 'showSupplier'])->whereNumber('id');
        Route::put('/{id}', [KtipenProcurementController::class, 'updateSupplier'])->whereNumber('id');
        Route::patch('/{id}/status', [KtipenProcurementController::class, 'updateSupplierStatus'])->whereNumber('id');
    });

    // Purchases
    Route::prefix('purchases')->group(function () {
        Route::get('/', [KtipenProcurementController::class, 'listPurchases']);
        Route::post('/', [KtipenProcurementController::class, 'storePurchase']);
        Route::get('/{id}', [KtipenProcurementController::class, 'showPurchase'])->whereNumber('id');
        Route::put('/{id}', [KtipenProcurementController::class, 'updatePurchase'])->whereNumber('id');
        Route::patch('/{id}/receive', [KtipenProcurementController::class, 'receivePurchase'])->whereNumber('id');
        Route::patch('/{id}/cancel', [KtipenProcurementController::class, 'cancelPurchase'])->whereNumber('id');
        Route::post('/{id}/returns', [KtipenProcurementController::class, 'storePurchaseReturn'])->whereNumber('id');
        Route::post('/{id}/payments', [KtipenProcurementController::class, 'storeSupplierPayment'])->whereNumber('id');
    });
});
