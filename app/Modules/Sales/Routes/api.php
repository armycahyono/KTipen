<?php

use App\Modules\Sales\Http\Controllers\KtipenSalesController;
use Illuminate\Support\Facades\Route;

Route::get('/sales/ping', function () {
    return response()->json(['module' => 'Sales', 'status' => 'active']);
});

Route::middleware(['auth:sanctum', 'tenant'])->group(function () {
    // POS
    Route::prefix('pos')->group(function () {
        Route::get('/context', [KtipenSalesController::class, 'posContext']);
        Route::get('/products', [KtipenSalesController::class, 'posProducts']);
        Route::get('/products/barcode/{barcode}', [KtipenSalesController::class, 'posBarcodeLookup']);
        Route::post('/checkout', [KtipenSalesController::class, 'checkout']);
        Route::get('/tables', [KtipenSalesController::class, 'listTables']);
        Route::post('/tables', [KtipenSalesController::class, 'storeTable']);
        Route::put('/tables/{id}', [KtipenSalesController::class, 'updateTable'])->whereNumber('id');
        Route::delete('/tables/{id}', [KtipenSalesController::class, 'destroyTable'])->whereNumber('id');
    });

    // Sales, Payments, Receipt, Void & Returns
    Route::prefix('sales')->group(function () {
        Route::get('/', [KtipenSalesController::class, 'listSales']);
        Route::get('/{id}', [KtipenSalesController::class, 'showSale'])->whereNumber('id');
        Route::get('/{id}/receipt', [KtipenSalesController::class, 'getReceipt'])->whereNumber('id');
        Route::get('/{id}/payments', [KtipenSalesController::class, 'listPayments'])->whereNumber('id');
        Route::post('/{id}/payments', [KtipenSalesController::class, 'storePayment'])->whereNumber('id');
        Route::post('/{id}/void', [KtipenSalesController::class, 'voidSale'])->whereNumber('id');
        Route::post('/{id}/returns', [KtipenSalesController::class, 'storeReturn'])->whereNumber('id');
    });

    // Cashier Shifts
    Route::prefix('shifts')->group(function () {
        Route::get('/', [KtipenSalesController::class, 'listShifts']);
        Route::get('/active', [KtipenSalesController::class, 'activeShift']);
        Route::post('/open', [KtipenSalesController::class, 'openShift']);
        Route::post('/{id}/close', [KtipenSalesController::class, 'closeShift'])->whereNumber('id');
        Route::get('/{id}/summary', [KtipenSalesController::class, 'shiftSummary'])->whereNumber('id');
        Route::post('/{id}/cash-movements', [KtipenSalesController::class, 'recordCashMovement'])->whereNumber('id');
    });

    // Held Transactions
    Route::prefix('held-transactions')->group(function () {
        Route::get('/', [KtipenSalesController::class, 'listHeld']);
        Route::post('/', [KtipenSalesController::class, 'storeHeld']);
        Route::get('/{id}', [KtipenSalesController::class, 'showHeld'])->whereNumber('id');
        Route::put('/{id}', [KtipenSalesController::class, 'updateHeld'])->whereNumber('id');
        Route::delete('/{id}', [KtipenSalesController::class, 'deleteHeld'])->whereNumber('id');
    });
});
