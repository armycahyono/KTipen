<?php

require __DIR__ . '/../vendor/autoload.php';

$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\User;
use App\Modules\Platform\Application\Services\AuditTrailService;
use App\Modules\Platform\Application\Services\OutboundWebhookService;
use App\Modules\Platform\Application\Services\SystemNotificationService;
use App\Modules\Platform\Domain\Models\ActivityLog;
use App\Modules\Platform\Domain\Models\AuditLog;
use App\Modules\Platform\Domain\Models\OutboundWebhook;
use App\Modules\Platform\Domain\Models\SystemNotification;
use App\Modules\Platform\Domain\Models\WebhookDelivery;
use App\Modules\Reporting\Application\Services\AnalyticsAggregationService;
use App\Modules\Reporting\Domain\Models\AnalyticsDailyProduct;
use App\Modules\Reporting\Domain\Models\AnalyticsDailySales;
use Illuminate\Support\Facades\DB;

echo "============================================================\n";
echo "  SALAMPOS 2.0 - E2E VERIFIKASI FASE 6: ANALYTICS & PLATFORM\n";
echo "============================================================\n\n";

try {
    $tenant = DB::table('tenants')->where('slug', 'demo-store')->first() ?? DB::table('tenants')->first();
    if (!$tenant) {
        throw new Exception("Tenant tidak ditemukan.");
    }
    $tenantId = $tenant->id;
    $branch = DB::table('branches')->where('tenant_id', $tenantId)->first();
    $branchId = $branch->id;
    $user = User::first();
    $userId = $user->id;

    echo "[1] Konfigurasi Master Tenant & Device:\n";
    echo "    - Tenant ID : {$tenantId} ({$tenant->name})\n";
    echo "    - Branch ID : {$branchId} ({$branch->name})\n";
    echo "    - User ID   : {$userId} ({$user->name})\n\n";

    // 1. Uji Engine Agregasi Analitik (Modul 10)
    echo "[2] Menjalankan CQRS Read Projections & Daily Aggregation (Modul 10):\n";
    $analyticsService = app(AnalyticsAggregationService::class);
    $today = date('Y-m-d');

    // A. Agregasi Penjualan Harian
    $dailySalesList = $analyticsService->aggregateDailySales($tenantId, $today, $branchId);
    $dailySale = $dailySalesList[0] ?? null;

    if (!$dailySale) {
        throw new Exception("Agregasi penjualan harian gagal.");
    }

    echo "    - Proyeksi Penjualan Harian (analytics_daily_sales):\n";
    echo "      * Tanggal       : {$dailySale->date->toDateString()}\n";
    echo "      * Total Orders  : {$dailySale->total_orders}\n";
    echo "      * Gross Sales   : Rp " . number_format($dailySale->gross_sales, 2) . "\n";
    echo "      * Discounts     : Rp " . number_format($dailySale->discounts, 2) . "\n";
    echo "      * Net Sales     : Rp " . number_format($dailySale->net_sales, 2) . "\n";
    echo "      * COGS (HPP)    : Rp " . number_format($dailySale->cogs, 2) . "\n";
    echo "      * Gross Profit  : Rp " . number_format($dailySale->gross_profit, 2) . "\n\n";

    // B. Agregasi Produk Harian
    $dailyProducts = $analyticsService->aggregateDailyProducts($tenantId, $today, $branchId);
    echo "    - Proyeksi Produk Harian (analytics_daily_products):\n";
    echo "      * Total Varian Teragregasi : " . count($dailyProducts) . " varian produk\n";
    foreach ($dailyProducts as $dp) {
        echo sprintf("      * [Variant #%d] Terjual: %.2f unit | Net: Rp %9.2f | Profit: Rp %9.2f\n",
            $dp->product_variant_id,
            $dp->quantity_sold,
            $dp->net_sales,
            $dp->profit
        );
    }
    echo "\n";

    // C. Executive Dashboard
    echo "[3] Memvalidasi Executive BI Dashboard (Modul 10):\n";
    $dashboard = $analyticsService->getExecutiveDashboard($tenantId, $branchId, $today);
    echo "    - Dashboard KPI Cards:\n";
    echo "      * Total Orders       : {$dashboard['kpis']['total_orders']}\n";
    echo "      * Penjualan Bersih   : Rp " . number_format($dashboard['kpis']['net_sales'], 2) . "\n";
    echo "      * Laba Kotor         : Rp " . number_format($dashboard['kpis']['gross_profit'], 2) . "\n";
    echo "      * Margin Persen      : {$dashboard['kpis']['margin_percent']}%\n";
    echo "      * Rata-rata Keranjang: Rp " . number_format($dashboard['kpis']['average_order_value'], 2) . "\n";
    echo "    - Ringkasan Keuangan Dashboard:\n";
    echo "      * Piutang Belum Lunas (AR) : Rp " . number_format($dashboard['finance_summary']['unpaid_receivables'], 2) . "\n";
    echo "      * Utang Belum Lunas (AP)   : Rp " . number_format($dashboard['finance_summary']['unpaid_payables'], 2) . "\n\n";

    // 2. Uji Audit Trail & Sanitasi Sensitif (Modul 11)
    echo "[4] Menjalankan Audit Trail & Zero-Knowledge Sanitization (Modul 11):\n";
    $auditService = app(AuditTrailService::class);

    $oldPayload = [
        'name' => 'Kasir Utama',
        'pin' => '1234',
        'password' => 'old_secret_pwd',
        'phone' => '08123456789',
    ];

    $newPayload = [
        'name' => 'Kasir Utama Toko',
        'pin' => '5678',
        'password' => 'new_secret_pwd_999',
        'phone' => '08123456789',
    ];

    $auditLog = $auditService->logAudit(
        tenantId: $tenantId,
        userId: $userId,
        event: 'updated',
        auditableType: 'User',
        auditableId: $userId,
        oldValues: $oldPayload,
        newValues: $newPayload,
        ipAddress: '127.0.0.1',
        userAgent: 'SalamPOS POS Terminal v2.0',
        source: 'pos'
    );

    echo "    - Log Audit Tercatat       : #{$auditLog->id}\n";
    echo "    - Event                    : {$auditLog->event} pada {$auditLog->auditable_type} #{$auditLog->auditable_id}\n";
    echo "    - Verifikasi Sanitasi Password & PIN:\n";
    echo "      * Old PIN      : " . $auditLog->old_values['pin'] . " (SELESAI)\n";
    echo "      * New Password : " . $auditLog->new_values['password'] . " (SELESAI)\n";
    echo "      * Nama Non-Redact: " . $auditLog->new_values['name'] . "\n\n";

    if ($auditLog->new_values['password'] !== '[REDACTED]' || $auditLog->new_values['pin'] !== '[REDACTED]') {
        throw new Exception("Sanitasi data audit gagal menyamarkan data sensitif.");
    }

    // 3. Uji Activity Log (Modul 11)
    echo "[5] Menjalankan Pencatatan Aktivitas Operasional (Modul 11):\n";
    $actLog = $auditService->logActivity(
        tenantId: $tenantId,
        branchId: $branchId,
        userId: $userId,
        module: 'pos',
        action: 'shift_closing',
        description: "Kasir {$user->name} berhasil menutup shift kasir dengan fisik uang seimbang.",
        subjectType: 'CashierShift',
        subjectId: 1,
        properties: ['total_sales' => 11100.0, 'variance' => 0.0],
        ipAddress: '127.0.0.1'
    );

    echo "    - Activity Log ID          : #{$actLog->id}\n";
    echo "    - Modul & Aksi             : {$actLog->module} -> {$actLog->action}\n";
    echo "    - Narasi Bisnis            : {$actLog->description}\n\n";

    // 4. Uji Notification Hub (Modul 11)
    echo "[6] Menjalankan Notification Hub (Modul 11):\n";
    $notifService = app(SystemNotificationService::class);

    $notif = $notifService->sendNotification(
        tenantId: $tenantId,
        userId: $userId,
        title: 'Peringatan Stok Gudang',
        body: 'Stok Air Mineral 600ml mendekati ambang batas minimum pemesanan ulang (Reorder Point).',
        category: 'inventory',
        channel: 'in_app',
        actionUrl: '/inventory/reorder',
        sourceType: 'ProductVariant',
        sourceId: 1
    );

    echo "    - Notifikasi Terkirim      : #{$notif->id} ({$notif->title})\n";
    echo "    - Kategori & Kanal         : {$notif->category} via {$notif->channel}\n";
    echo "    - Status Baca Awal         : " . ($notif->is_read ? "Sudah Dibaca" : "Belum Dibaca") . "\n";

    // Tandai telah dibaca
    $readNotif = $notifService->markAsRead($tenantId, $notif->id, $userId);
    echo "    - Status Baca Setelah Update: " . ($readNotif->is_read ? "Sudah Dibaca (read_at: {$readNotif->read_at})" : "Gagal") . "\n\n";

    // 5. Uji Outbound Webhook & HMAC Signatures (Modul 11)
    echo "[7] Menjalankan Outbound Webhook & HMAC Signature Dispatch (Modul 11):\n";
    $webhookService = app(OutboundWebhookService::class);

    $webhook = $webhookService->registerWebhook(
        tenantId: $tenantId,
        name: 'Sistem ERP Eksternal SAP/Accurate',
        targetUrl: 'https://api.external-erp.com/webhook/salampoints',
        subscribedEvents: ['pos.sale.posted', 'inventory.stock.alert'],
        headers: ['X-Custom-Auth' => 'Bearer token123']
    );

    echo "    - Webhook Terdaftar        : #{$webhook->id} ({$webhook->name})\n";
    echo "    - Target Endpoint          : {$webhook->target_url}\n";
    echo "    - Secret Key HMAC          : " . substr($webhook->secret_key, 0, 12) . "...\n";
    echo "    - Subscribed Events        : " . implode(', ', $webhook->subscribed_events) . "\n";

    // Dispatch webhook event
    $deliveries = $webhookService->dispatchWebhook(
        tenantId: $tenantId,
        eventName: 'pos.sale.posted',
        payload: [
            'event' => 'pos.sale.posted',
            'sale_id' => 1,
            'invoice_number' => 'INV-20261124-01-00003',
            'grand_total' => 11100.0,
            'timestamp' => now()->toIso8601String(),
        ]
    );

    echo "    - Webhook Delivery Hasil:\n";
    foreach ($deliveries as $del) {
        echo "      * Delivery ID #{$del->id} | Status: {$del->delivery_status} | HTTP Code: {$del->response_status}\n";
    }
    echo "\n";

    // 6. Master Database Audit
    echo "[8] Memvalidasi Keutuhan 203 Tabel Kanonikal:\n";
    $rows = DB::select('SHOW TABLES');
    $tables = array_map(fn($r) => array_values((array)$r)[0], $rows);

    $frameworkTables = [
        'migrations',
        'personal_access_tokens',
        'cache',
        'cache_locks',
        'jobs',
        'job_batches',
        'failed_jobs',
        'sessions',
        'password_reset_tokens',
    ];

    $businessTables = array_values(array_diff($tables, $frameworkTables));
    echo "    - Total Tabel Bisnis Ditemukan : " . count($businessTables) . " / 203 Target Kanonikal\n\n";

    if (count($businessTables) !== 203) {
        throw new Exception("Jumlah tabel bisnis tidak sesuai kanonikal (" . count($businessTables) . " vs 203).");
    }

    echo "============================================================\n";
    echo "  SEMUA PENGUJIAN FASE 6 LULUS 100%! ANALYTICS & PLATFORM READY!\n";
    echo "============================================================\n";

} catch (Throwable $e) {
    echo "\n[ERROR]: " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . " Line: " . $e->getLine() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit(1);
}
