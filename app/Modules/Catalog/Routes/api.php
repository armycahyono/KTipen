<?php

use App\Modules\Catalog\Http\Controllers\CategoryController;
use App\Modules\Catalog\Http\Controllers\ProductController;
use App\Modules\Catalog\Http\Controllers\UnitController;
use Illuminate\Support\Facades\Route;

Route::get('/catalog/ping', function () {
    return response()->json(['module' => 'Catalog', 'status' => 'active']);
});

Route::middleware(['auth:sanctum', 'tenant'])->group(function () {
    // Products
    Route::prefix('products')->group(function () {
        Route::get('/', [ProductController::class, 'index']);
        Route::post('/', [ProductController::class, 'store']);
        Route::get('/search', [ProductController::class, 'search']);
        Route::get('/barcode/{barcode}', [ProductController::class, 'lookupBarcode']);
        Route::get('/{id}', [ProductController::class, 'show'])->whereNumber('id');
        Route::put('/{id}', [ProductController::class, 'update'])->whereNumber('id');
        Route::delete('/{id}', [ProductController::class, 'destroy'])->whereNumber('id');
        Route::patch('/{id}/status', [ProductController::class, 'updateStatus'])->whereNumber('id');
        Route::get('/{id}/image', [ProductController::class, 'showImage'])->whereNumber('id');

        // Variants
        Route::post('/{id}/variants', [ProductController::class, 'storeVariant'])->whereNumber('id');
        Route::put('/{id}/variants/{variantId}', [ProductController::class, 'updateVariant'])->whereNumber(['id', 'variantId']);
        Route::delete('/{id}/variants/{variantId}', [ProductController::class, 'destroyVariant'])->whereNumber(['id', 'variantId']);

        // Barcodes
        Route::post('/{id}/barcodes', [ProductController::class, 'storeBarcode'])->whereNumber('id');
        Route::put('/{id}/barcodes/{barcodeId}', [ProductController::class, 'updateBarcode'])->whereNumber(['id', 'barcodeId']);
        Route::delete('/{id}/barcodes/{barcodeId}', [ProductController::class, 'destroyBarcode'])->whereNumber(['id', 'barcodeId']);

        // Unit Conversions
        Route::get('/{id}/unit-conversions', [ProductController::class, 'indexUnitConversions'])->whereNumber('id');
        Route::post('/{id}/unit-conversions', [ProductController::class, 'storeUnitConversion'])->whereNumber('id');
        Route::delete('/{id}/unit-conversions/{conversionId}', [ProductController::class, 'destroyUnitConversion'])->whereNumber(['id', 'conversionId']);
    });

    // Categories
    Route::prefix('categories')->group(function () {
        Route::get('/', [CategoryController::class, 'index']);
        Route::post('/', [CategoryController::class, 'store']);
        Route::get('/{id}', [CategoryController::class, 'show'])->whereNumber('id');
        Route::put('/{id}', [CategoryController::class, 'update'])->whereNumber('id');
        Route::patch('/{id}/status', [CategoryController::class, 'updateStatus'])->whereNumber('id');
        Route::delete('/{id}', [CategoryController::class, 'destroy'])->whereNumber('id');
    });

    // Units
    Route::prefix('units')->group(function () {
        Route::get('/', [UnitController::class, 'index']);
        Route::post('/', [UnitController::class, 'store']);
        Route::get('/{id}', [UnitController::class, 'show'])->whereNumber('id');
        Route::put('/{id}', [UnitController::class, 'update'])->whereNumber('id');
        Route::delete('/{id}', [UnitController::class, 'destroy'])->whereNumber('id');
    });
});
