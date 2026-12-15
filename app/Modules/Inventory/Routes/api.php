<?php

use App\Modules\Inventory\Http\Controllers\KtipenInventoryController;
use Illuminate\Support\Facades\Route;

Route::get('/ping', function () {
    return response()->json(['module' => 'Inventory', 'status' => 'active']);
});

Route::middleware(['auth:sanctum', 'tenant'])->group(function () {
    // Overview & Balances
    Route::get('/summary', [KtipenInventoryController::class, 'summary']);
    Route::get('/balances', [KtipenInventoryController::class, 'balances']);
    Route::get('/low-stock', [KtipenInventoryController::class, 'lowStock']);
    Route::get('/out-of-stock', [KtipenInventoryController::class, 'outOfStock']);

    // Stock Ledger & Reversal
    Route::get('/ledger', [KtipenInventoryController::class, 'ledger']);
    Route::get('/ledger/{id}', [KtipenInventoryController::class, 'ledgerDetail'])->whereNumber('id');
    Route::post('/ledger/{id}/reverse', [KtipenInventoryController::class, 'reverseLedger'])->whereNumber('id');

    // Opening Stock
    Route::get('/opening-stock', [KtipenInventoryController::class, 'listOpeningStock']);
    Route::post('/opening-stock', [KtipenInventoryController::class, 'storeOpeningStock']);

    // Stock In / Out
    Route::post('/stock-in', [KtipenInventoryController::class, 'storeStockIn']);
    Route::post('/stock-out', [KtipenInventoryController::class, 'storeStockOut']);

    // Stock Transfers
    Route::get('/transfers', [KtipenInventoryController::class, 'listTransfers']);
    Route::post('/transfers', [KtipenInventoryController::class, 'createTransfer']);
    Route::get('/transfers/{id}', [KtipenInventoryController::class, 'showTransfer'])->whereNumber('id');
    Route::patch('/transfers/{id}/post', [KtipenInventoryController::class, 'postTransfer'])->whereNumber('id');
    Route::patch('/transfers/{id}/cancel', [KtipenInventoryController::class, 'cancelTransfer'])->whereNumber('id');

    // Stock Adjustments
    Route::get('/adjustments', [KtipenInventoryController::class, 'listAdjustments']);
    Route::post('/adjustments', [KtipenInventoryController::class, 'createAdjustment']);
    Route::get('/adjustments/{id}', [KtipenInventoryController::class, 'showAdjustment'])->whereNumber('id');
    Route::patch('/adjustments/{id}/post', [KtipenInventoryController::class, 'postAdjustment'])->whereNumber('id');

    // Stock Opname
    Route::get('/stock-opname', [KtipenInventoryController::class, 'listOpnames']);
    Route::post('/stock-opname', [KtipenInventoryController::class, 'createOpname']);
    Route::get('/stock-opname/{id}', [KtipenInventoryController::class, 'showOpname'])->whereNumber('id');
    Route::patch('/stock-opname/{id}/post', [KtipenInventoryController::class, 'postOpname'])->whereNumber('id');

    // Minimum Stock
    Route::get('/minimum-stock', [KtipenInventoryController::class, 'listMinimumStock']);
    Route::put('/minimum-stock/{productId}', [KtipenInventoryController::class, 'updateMinimumStock'])->whereNumber('productId');
});
