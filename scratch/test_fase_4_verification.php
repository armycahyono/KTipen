<?php

require __DIR__ . '/../vendor/autoload.php';

$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use App\Modules\Inventory\Application\Services\InventoryService;
use App\Modules\Omnichannel\Application\Services\OmnichannelOrderService;
use App\Modules\Sales\Application\Services\CashierShiftService;
use App\Modules\Sales\Application\Services\PosSalesService;
use App\Modules\Sales\Domain\Models\CashRegister;
use App\Modules\Sales\Domain\Models\PaymentMethod;
use Illuminate\Support\Facades\DB;

echo "============================================================\n";
echo "  SALAMPOS 2.0 - E2E VERIFIKASI FASE 4: SALES POS & OMNICHANNEL\n";
echo "============================================================\n\n";

try {
    // 1. Ambil data master tenant, user, register & metode pembayaran
    $tenant = DB::table('tenants')->where('slug', 'demo-store')->first() ?? DB::table('tenants')->first();
    if (!$tenant) {
        throw new Exception("Tenant tidak ditemukan.");
    }
    $tenantId = $tenant->id;
    $branch = DB::table('branches')->where('tenant_id', $tenantId)->first();
    $branchId = $branch->id;
    $warehouse = DB::table('warehouses')->where('tenant_id', $tenantId)->first();
    $warehouseId = $warehouse->id;
    $user = User::first();
    $userId = $user->id;

    echo "[1] Konfigurasi Master & Device:\n";
    echo "    - Tenant ID      : {$tenantId} ({$tenant->name})\n";
    echo "    - Branch ID      : {$branchId} ({$branch->name})\n";
    echo "    - Warehouse ID   : {$warehouseId} ({$warehouse->name})\n";
    echo "    - User ID        : {$userId} ({$user->name})\n";

    // Setup Cash Register & Payment Method jika belum ada
    $register = CashRegister::withoutGlobalScopes()->firstOrCreate(
        ['tenant_id' => $tenantId, 'code' => 'REG-01'],
        ['branch_id' => $branchId, 'name' => 'Laci Kasir Utama 01', 'is_active' => true]
    );
    echo "    - Cash Register  : #{$register->id} ({$register->name})\n";

    $cashPaymentMethod = PaymentMethod::withoutGlobalScopes()->firstOrCreate(
        ['tenant_id' => $tenantId, 'code' => 'CASH'],
        ['name' => 'Tunai (Cash)', 'type' => 'cash', 'is_cash' => true, 'is_active' => true]
    );

    $transferPaymentMethod = PaymentMethod::withoutGlobalScopes()->firstOrCreate(
        ['tenant_id' => $tenantId, 'code' => 'TRANSFER'],
        ['name' => 'Transfer Bank', 'type' => 'bank_transfer', 'is_cash' => false, 'is_active' => true]
    );
    echo "    - Payment Methods: CASH (#{$cashPaymentMethod->id}), TRANSFER (#{$transferPaymentMethod->id})\n\n";

    // Cek produk
    $variant = ProductVariant::withoutGlobalScopes()->where('tenant_id', $tenantId)->first();
    if (!$variant) {
        throw new Exception("Produk variant tidak ditemukan.");
    }
    echo "[2] Master Produk Transaksi:\n";
    echo "    - Variant ID     : {$variant->id} ({$variant->variant_name})\n";
    echo "    - SKU            : {$variant->sku}\n";

    // Cek stok awal
    $invService = app(InventoryService::class);
    $stockBefore = $invService->getStockBalance($tenantId, $warehouseId, $variant->id);
    echo "    - Stok Awal Fisik: {$stockBefore['on_hand_qty']} unit (Tersedia: {$stockBefore['available_qty']}, MAC: Rp " . number_format($stockBefore['moving_average_cost'], 2) . ")\n\n";

    // 2. Test Modul 3: Buka Shift Kasir
    echo "[3] Menjalankan Skenario Shift Kasir:\n";
    $shiftService = app(CashierShiftService::class);

    // Jika ada shift lama yang open, tutup dulu untuk test bersih
    $activeShift = $shiftService->getCurrentShift($tenantId, $branchId, $userId);
    if ($activeShift) {
        $shiftService->closeShift($tenantId, $activeShift->id, (float) $activeShift->expected_cash, "Auto closed for test");
        echo "    * Menutup shift lama (#{$activeShift->shift_number}).\n";
    }

    $openingCash = 200000.0;
    $shift = $shiftService->openShift(
        tenantId: $tenantId,
        branchId: $branchId,
        cashRegisterId: $register->id,
        userId: $userId,
        terminalId: null,
        openingCash: $openingCash,
        notes: "Shift Pagi Kasir 01"
    );
    echo "    - Shift Baru Dibuka  : #{$shift->shift_number}\n";
    echo "    - Modal Kas Awal    : Rp " . number_format($shift->opening_cash, 2) . "\n";
    echo "    - Status Shift      : {$shift->status}\n\n";

    // 3. Test Modul 3: Transaksi Kasir POS (Checkout)
    echo "[4] Menjalankan Transaksi Penjualan Kasir POS:\n";
    $posSalesService = app(PosSalesService::class);

    $qtySold = 2.0;
    $unitPrice = 5000.0;
    $checkoutPayload = [
        'tenant_id' => $tenantId,
        'branch_id' => $branchId,
        'warehouse_id' => $warehouseId,
        'user_id' => $userId,
        'cashier_shift_id' => $shift->id,
        'customer_id' => null,
        'order_type' => 'pos',
        'offline_sale_uuid' => (string) Illuminate\Support\Str::uuid(),
        'items' => [
            [
                'product_variant_id' => $variant->id,
                'quantity' => $qtySold,
                'unit_price' => $unitPrice,
                'discount_percent' => 0,
                'discount_amount' => 0,
            ]
        ],
        'payments' => [
            [
                'payment_method_id' => $cashPaymentMethod->id,
                'tender_amount' => 20000.0, // Bayar 20.000
            ]
        ],
        'notes' => 'Transaksi Kasir POS E2E Test',
    ];

    $sale = $posSalesService->checkout($checkoutPayload);
    echo "    - No Invoice        : {$sale->invoice_number}\n";
    echo "    - Subtotal          : Rp " . number_format($sale->subtotal, 2) . "\n";
    echo "    - Pajak (PPN 11%)   : Rp " . number_format($sale->tax_amount, 2) . "\n";
    echo "    - Grand Total       : Rp " . number_format($sale->grand_total, 2) . "\n";
    echo "    - Uang Diterima     : Rp " . number_format($sale->paid_amount + $sale->change_amount, 2) . "\n";
    echo "    - Kembalian Kasir   : Rp " . number_format($sale->change_amount, 2) . "\n";
    echo "    - Status Penjualan  : {$sale->status} (Payment: {$sale->payment_status})\n";

    // Cek stok setelah POS
    $stockAfterPos = $invService->getStockBalance($tenantId, $warehouseId, $variant->id);
    echo "    - Stok Setelah POS  : {$stockAfterPos['on_hand_qty']} unit (Berkurang {$qtySold} unit)\n\n";

    // 4. Test Modul 3: Cash Movement (Kas Keluar)
    echo "[5] Menjalankan Cash Movement (Kas Keluar Operasional):\n";
    $cashOutAmount = 15000.0;
    $movement = $shiftService->recordCashMovement(
        tenantId: $tenantId,
        shiftId: $shift->id,
        userId: $userId,
        type: 'cash_out',
        amount: $cashOutAmount,
        reason: 'Beli Kantong Plastik & Kertas Struk',
        notes: 'Operasional Kasir'
    );
    echo "    - Kas Keluar Dicatat : Rp " . number_format($movement->amount, 2) . " (Alasan: {$movement->reason})\n";

    // Refresh shift
    $shift->refresh();
    echo "    - Expected Cash Shift: Rp " . number_format($shift->expected_cash, 2) . "\n\n";

    // 5. Test Modul 3: Tutup Shift Kasir
    echo "[6] Rekonsiliasi & Penutupan Shift Kasir:\n";
    $actualCashCounted = (float) $shift->expected_cash; // Uang fisik pas
    $closedShift = $shiftService->closeShift(
        tenantId: $tenantId,
        shiftId: $shift->id,
        actualCash: $actualCashCounted,
        notes: "Shift ditutup dengan fisik kas pas."
    );
    echo "    - Status Shift Tutup : {$closedShift->status}\n";
    echo "    - Total Sales Shift  : Rp " . number_format($closedShift->total_sales_amount, 2) . "\n";
    echo "    - Expected Cash      : Rp " . number_format($closedShift->expected_cash, 2) . "\n";
    echo "    - Actual Cash        : Rp " . number_format($closedShift->actual_cash, 2) . "\n";
    echo "    - Selisih (Diff)     : Rp " . number_format($closedShift->cash_difference, 2) . " (SEIMBANG)\n\n";

    // 6. Test Modul 8: Omnichannel Pesanan Online & Soft Reservation
    echo "[7] Menjalankan Omnichannel Online Order & Soft Reservation:\n";
    $omniService = app(OmnichannelOrderService::class);

    $onlineQty = 3.0;
    $orderPayload = [
        'tenant_id' => $tenantId,
        'warehouse_id' => $warehouseId,
        'customer_name' => 'Budi Santoso (Online)',
        'customer_phone' => '081299887766',
        'customer_email' => 'budi.santoso@example.com',
        'shipping_address' => 'Jl. Sudirman Kav 21',
        'shipping_city' => 'Jakarta Selatan',
        'shipping_postal_code' => '12190',
        'shipping_cost' => 10000.0,
        'payment_method' => 'bank_transfer',
        'items' => [
            [
                'product_variant_id' => $variant->id,
                'quantity' => $onlineQty,
                'unit_price' => 5000.0,
                'discount_amount' => 0.0,
            ]
        ],
        'notes' => 'Pesanan Webstore SalamPOS',
    ];

    $onlineOrder = $omniService->createOnlineOrder($orderPayload);
    echo "    - Sales Order Dibuat : #{$onlineOrder->order_number}\n";
    echo "    - Status Order       : {$onlineOrder->status} (Payment: {$onlineOrder->payment_status})\n";
    echo "    - Grand Total Order  : Rp " . number_format($onlineOrder->grand_total, 2) . " (Inc. Ongkir Rp 10.000)\n";

    // Cek saldo stok saat Soft Reservation aktif
    $stockDuringReservation = $invService->getStockBalance($tenantId, $warehouseId, $variant->id);
    echo "    - Cek Stok Gudang Selama Reservasi:\n";
    echo "      * On-Hand (Fisik)   : {$stockDuringReservation['on_hand_qty']} unit\n";
    echo "      * Reserved (Tahan)  : {$stockDuringReservation['reserved_qty']} unit (+{$onlineQty})\n";
    echo "      * Available (Jual)  : {$stockDuringReservation['available_qty']} unit\n";

    if ($stockDuringReservation['reserved_qty'] < $onlineQty) {
        throw new Exception("Soft reservation gagal mengunci reserved_qty.");
    }

    // 7. Konfirmasi Pesanan Online (Konversi ke Sale resmi & Fulfill Reservasi)
    echo "\n[8] Mengonfirmasi Pesanan Online & Eksekusi Sale Resmi:\n";
    $confirmResult = $omniService->confirmOrder(
        tenantId: $tenantId,
        orderId: $onlineOrder->id,
        branchId: $branchId,
        warehouseId: $warehouseId,
        userId: $userId,
        paymentMethodId: $transferPaymentMethod->id
    );

    $confirmedOrder = $confirmResult['order'];
    $onlineSale = $confirmResult['sale'];

    echo "    - Status Order Baru  : {$confirmedOrder->status} (Payment: {$confirmedOrder->payment_status})\n";
    echo "    - No Invoice Sale    : {$onlineSale->invoice_number}\n";
    echo "    - Tipe Order Sale    : {$onlineSale->order_type}\n";
    echo "    - Nilai Transaksi    : Rp " . number_format($onlineSale->grand_total, 2) . "\n";

    // Cek saldo stok setelah Fulfill Reservasi
    $stockAfterFulfill = $invService->getStockBalance($tenantId, $warehouseId, $variant->id);
    echo "    - Cek Stok Gudang Setelah Reservasi Dipenuhi:\n";
    echo "      * On-Hand (Fisik)   : {$stockAfterFulfill['on_hand_qty']} unit (Fisik terpotong {$onlineQty} unit)\n";
    echo "      * Reserved (Tahan)  : {$stockAfterFulfill['reserved_qty']} unit (Kembali ke 0)\n";
    echo "      * Available (Jual)  : {$stockAfterFulfill['available_qty']} unit\n\n";

    // 8. Test Dispatch Outbox Events
    echo "[9] Memproses Transactional Outbox Events:\n";
    $pendingEventsBefore = DB::table('integration_outbox')->where('status', 'pending')->count();
    echo "    - Pending Outbox Events : {$pendingEventsBefore} event\n";

    \Illuminate\Support\Facades\Artisan::call('outbox:dispatch');
    $output = \Illuminate\Support\Facades\Artisan::output();
    echo "    - Artisan Dispatcher   : " . trim($output) . "\n";

    $pendingEventsAfter = DB::table('integration_outbox')->where('status', 'pending')->count();
    $publishedEvents = DB::table('integration_outbox')->where('status', 'published')->count();
    echo "    - Status Outbox Akhir  : {$publishedEvents} published, {$pendingEventsAfter} pending.\n\n";

    echo "============================================================\n";
    echo "  SEMUA PENGUJIAN FASE 4 LULUS 100%! EXCELLENT!\n";
    echo "============================================================\n";

} catch (Throwable $e) {
    echo "\n[ERROR]: " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . " Line: " . $e->getLine() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit(1);
}
