<?php

use App\Modules\Platform\Http\Controllers\PlatformBillingController;
use App\Modules\SaaS\Http\Controllers\NotificationController;
use App\Modules\SaaS\Http\Controllers\StoreSettingsController;
use App\Modules\SaaS\Http\Controllers\SubscriptionController;
use App\Modules\SaaS\Http\Controllers\TenantAuditController;
use App\Modules\SaaS\Http\Controllers\TenantExperienceController;
use App\Modules\SaaS\Http\Controllers\TenantSubscriptionPortalController;
use App\Modules\SaaS\Http\Controllers\TenantSupportTicketController;
use Illuminate\Support\Facades\Route;

Route::get('/ping', function () {
    return response()->json(['module' => 'SaaS', 'status' => 'active']);
});

Route::get('/store-logo/{tenantId}', [StoreSettingsController::class, 'showLogo'])->whereNumber('tenantId');
Route::get('/qris-image', [PlatformBillingController::class, 'showQrisImage']);

Route::middleware(['auth:sanctum', 'tenant'])->group(function () {
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/read', [NotificationController::class, 'markRead']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
    Route::get('/entitlements', [StoreSettingsController::class, 'entitlements']);
    Route::get('/experience/configuration', [TenantExperienceController::class, 'show']);
    Route::put('/experience/settings', [TenantExperienceController::class, 'update'])->middleware('role:owner,admin');
    Route::put('/experience/preferences', [TenantExperienceController::class, 'updatePreferences']);
    Route::delete('/experience/preferences', [TenantExperienceController::class, 'resetPreferences']);
    Route::get('/audit-trail', [TenantAuditController::class, 'index']);
    Route::get('/support-tickets', [TenantSupportTicketController::class, 'index']);
    Route::post('/support-tickets', [TenantSupportTicketController::class, 'store']);

    // Subscription, Plans & Invoices (Phase 5 Core)
    Route::get('/subscription/current', [SubscriptionController::class, 'current']);
    Route::get('/subscription/capacity/{resource}', [SubscriptionController::class, 'checkCapacity']);
    Route::get('/subscription-plans', [SubscriptionController::class, 'plans']);
    Route::get('/subscription-portal/overview', [TenantSubscriptionPortalController::class, 'overview'])->middleware('role:owner,admin');
    Route::post('/subscription-requests', [StoreSettingsController::class, 'requestSubscriptionChange'])->middleware('role:owner,admin');
    Route::get('/invoices', [PlatformBillingController::class, 'tenantInvoices']);
    Route::post('/invoices', [PlatformBillingController::class, 'tenantCreateInvoice'])->middleware('role:owner,admin');
    Route::post('/invoices/{id}/cancel', [PlatformBillingController::class, 'tenantCancelInvoice'])->whereNumber('id')->middleware('role:owner,admin');
    Route::post('/invoices/{id}/upload-proof', [PlatformBillingController::class, 'tenantUploadProof'])->whereNumber('id')->middleware('role:owner,admin');

    // Store Settings, Branches & Employees
    Route::get('/store-settings', [StoreSettingsController::class, 'index']);
    Route::post('/store-settings/profile', [StoreSettingsController::class, 'updateProfile'])->middleware('role:owner,admin');
    Route::post('/store-settings/branches', [StoreSettingsController::class, 'storeBranch'])->middleware('role:owner,admin');
    Route::put('/store-settings/branches/{id}', [StoreSettingsController::class, 'updateBranch'])->whereNumber('id')->middleware('role:owner,admin');
    Route::post('/store-settings/employees', [StoreSettingsController::class, 'storeEmployee'])->middleware('role:owner,admin');
    Route::put('/store-settings/employees/{id}', [StoreSettingsController::class, 'updateEmployee'])->whereNumber('id')->middleware('role:owner,admin');
    Route::put('/store-settings/employees/{id}/warehouses', [StoreSettingsController::class, 'updateEmployeeWarehouses'])->whereNumber('id')->middleware('role:owner,admin');
    Route::post('/store-settings/employees/{id}/avatar', [StoreSettingsController::class, 'uploadEmployeeAvatar'])->whereNumber('id')->middleware('role:owner,admin');
    Route::post('/store-settings/employees/{id}/reset-password', [StoreSettingsController::class, 'resetEmployeePassword'])->whereNumber('id')->middleware('role:owner,admin');
    Route::put('/store-settings/shift', [StoreSettingsController::class, 'updateShiftSettings'])->middleware('role:owner,admin');
    Route::put('/store-settings/tax', [StoreSettingsController::class, 'updateTaxSettings'])->middleware('role:owner,admin');
    Route::put('/store-settings/pos', [StoreSettingsController::class, 'updatePosSettings'])->middleware('role:owner,admin');
    Route::put('/store-settings/payment-methods/{id}', [StoreSettingsController::class, 'updatePaymentMethodStatus'])->whereNumber('id')->middleware('role:owner,admin');
});
