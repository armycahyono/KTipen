<?php

use App\Modules\Platform\Http\Controllers\AuditNotificationController;
use App\Modules\Platform\Http\Controllers\PlatformAuthController;
use App\Modules\Platform\Http\Controllers\PlatformBackupController;
use App\Modules\Platform\Http\Controllers\PlatformBillingController;
use App\Modules\Platform\Http\Controllers\PlatformConsoleController;
use App\Modules\Platform\Http\Controllers\PlatformTenantController;
use Illuminate\Support\Facades\Route;

Route::get('/ping', function () {
    return response()->json(['module' => 'Platform', 'status' => 'active']);
});

// Platform Authentication (Public)
Route::prefix('auth')->group(function () {
    Route::post('/login', [PlatformAuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/password/forgot', [PlatformAuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
    Route::post('/password/reset', [PlatformAuthController::class, 'resetPassword'])->middleware('throttle:5,1');
});

Route::middleware('auth:platform_sanctum')->group(function () {
    // Platform Authentication (Authenticated)
    Route::prefix('auth')->group(function () {
        Route::get('/me', [PlatformAuthController::class, 'me']);
        Route::post('/logout', [PlatformAuthController::class, 'logout']);
        Route::post('/revoke-all', [PlatformAuthController::class, 'revokeAll']);
    });

    // 1. Dashboard & Overview
    Route::get('/overview', [PlatformConsoleController::class, 'overview']);
    Route::get('/health', [PlatformConsoleController::class, 'health']);

    // 2. Tenant Management (Phase 5 Core)
    Route::get('/tenants', [PlatformTenantController::class, 'index']);
    Route::get('/tenants/{id}', [PlatformTenantController::class, 'show'])->whereNumber('id');
    Route::post('/tenants/{id}/activate', [PlatformTenantController::class, 'activate'])->whereNumber('id');
    Route::post('/tenants/{id}/suspend', [PlatformTenantController::class, 'suspend'])->whereNumber('id');
    Route::post('/tenants/{id}/reactivate', [PlatformTenantController::class, 'reactivate'])->whereNumber('id');
    Route::post('/tenants/{id}/subscription', [PlatformConsoleController::class, 'updateTenantSubscription'])->whereNumber('id');

    // 3. Paket Langganan (FREE, PRO, BUSINESS — dinamis melalui Platform Console)
    Route::get('/plans', [PlatformTenantController::class, 'plans']);
    Route::put('/plans/{id}', [PlatformTenantController::class, 'updatePlan'])->whereNumber('id');
    Route::post('/plans', [PlatformConsoleController::class, 'storePlan']);

    // 4. Subscription, Invoice & Pembayaran
    Route::get('/billing', [PlatformConsoleController::class, 'billing']);
    Route::post('/billing/{subscriptionId}/confirm', [PlatformConsoleController::class, 'confirmBilling'])->whereNumber('subscriptionId');
    Route::get('/billing/overview', [PlatformBillingController::class, 'overview']);
    Route::post('/billing/invoices', [PlatformBillingController::class, 'createInvoiceForTenant']);
    Route::post('/billing/invoices/{id}/verify', [PlatformBillingController::class, 'verifyInvoice'])->whereNumber('id');
    Route::post('/billing/invoices/{id}/cancel', [PlatformBillingController::class, 'cancelInvoice'])->whereNumber('id');
    Route::get('/billing/invoices/{id}/proof', [PlatformBillingController::class, 'showProof'])->whereNumber('id');
    Route::put('/billing/payment-config', [PlatformBillingController::class, 'updatePaymentConfig']);
    Route::post('/billing/qris-image', [PlatformBillingController::class, 'uploadQrisImage']);

    // 5. Support & Announcements
    Route::get('/tickets', [PlatformConsoleController::class, 'tickets']);
    Route::post('/tickets', [PlatformConsoleController::class, 'storeTicket']);
    Route::post('/tickets/{id}/status', [PlatformConsoleController::class, 'updateTicketStatus'])->whereNumber('id');
    Route::get('/announcements', [PlatformConsoleController::class, 'announcements']);
    Route::post('/announcements', [PlatformConsoleController::class, 'storeAnnouncement']);
    Route::post('/announcements/{id}/toggle', [PlatformConsoleController::class, 'toggleAnnouncement'])->whereNumber('id');

    // 6. Platform Team & Backups
    Route::get('/team', [PlatformConsoleController::class, 'team']);
    Route::post('/team', [PlatformConsoleController::class, 'storeTeamMember']);
    Route::put('/team/{id}', [PlatformConsoleController::class, 'updateTeamMember'])->whereNumber('id');
    Route::delete('/team/{id}', [PlatformConsoleController::class, 'deleteTeamMember'])->whereNumber('id');
    Route::post('/team/{id}/role', [PlatformConsoleController::class, 'updateTeamRole'])->whereNumber('id');
    Route::get('/backups', [PlatformBackupController::class, 'index']);
    Route::post('/backups', [PlatformBackupController::class, 'store']);
    Route::put('/backups/config', [PlatformBackupController::class, 'updateConfig']);

    // 7. Security & Audit Log
    Route::get('/audit-logs', [PlatformTenantController::class, 'auditLogs']);
    Route::get('/console-audit', [PlatformTenantController::class, 'auditLogs']);
    Route::get('/activity-logs', [AuditNotificationController::class, 'getActivityLogs']);
    Route::get('/notifications', [AuditNotificationController::class, 'getNotifications']);
    Route::post('/notifications/{id}/read', [AuditNotificationController::class, 'markNotificationRead'])->whereNumber('id');
});
