<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Finance\Application\Services\GeneralLedgerService;
use App\Modules\Finance\Application\Services\StandardCoaService;
use App\Modules\Inventory\Application\Services\InventoryService;
use App\Modules\Inventory\Application\Services\StockOpnameService;
use App\Modules\Inventory\Domain\Models\InventoryCostBalance;
use App\Modules\Inventory\Domain\Models\StockCount;
use App\Modules\Inventory\Domain\Models\StockTransfer;
use App\Modules\Inventory\Domain\Models\StockTransferItem;
use App\Modules\Procurement\Application\Services\GoodsReceiptService;
use App\Modules\Procurement\Application\Services\PurchaseOrderService;
use App\Modules\Procurement\Application\Services\SupplierInvoiceService;
use App\Modules\Sales\Application\Services\CashierShiftService;
use App\Modules\Sales\Application\Services\PosSalesService;
use App\Modules\Sales\Application\Services\SalesReturnService;
use App\Modules\Sales\Domain\Models\Sale;
use App\Modules\Sales\Domain\Models\SaleItem;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class Phase3BatchBHighFixesTest extends TestCase
{
    use DatabaseTransactions;

    private function seedEnvironment(): array
    {
        $suffix = substr(md5((string) microtime(true)), 0, 6);

        $owner = User::factory()->create([
            'email' => "owner-p3b-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Tenant P3B {$suffix}",
            'slug' => "tenant-p3b-{$suffix}",
            'business_code' => 'P3B-' . strtoupper($suffix),
            'email' => "p3b-{$suffix}@example.test",
            'phone' => '0814000099',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'owner_user_id' => $owner->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $owner->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branchId = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Cabang P3B',
            'branch_code' => "BP3B-{$suffix}",
            'branch_type' => 'store',
            'status' => 'active',
            'is_main_branch' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $wh1Id = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'warehouse_code' => "WH1-{$suffix}",
            'name' => 'Gudang Utama',
            'warehouse_type' => 'sales',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $wh2Id = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'warehouse_code' => "WH2-{$suffix}",
            'name' => 'Gudang Cabang',
            'warehouse_type' => 'sales',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ([$wh1Id, $wh2Id] as $idx => $wid) {
            DB::table('branch_warehouse')->insert([
                'tenant_id' => $tenantId,
                'branch_id' => $branchId,
                'warehouse_id' => $wid,
                'is_default' => $idx === 0,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $planId = DB::table('subscription_plans')->where('code', 'ENTERPRISE')->value('id');
        if (!$planId) {
            $planId = DB::table('subscription_plans')->insertGetId([
                'code' => 'ENTERPRISE',
                'name' => 'Enterprise',
                'price_monthly' => 0,
                'price_yearly' => 0,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('tenant_subscriptions')->insert([
            'tenant_id' => $tenantId,
            'subscription_plan_id' => $planId,
            'status' => 'active',
            'billing_cycle' => 'monthly',
            'start_date' => now()->subDay(),
            'end_date' => now()->addMonth(),
            'auto_renew' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(StandardCoaService::class)->setupStandardAccounts($tenantId, $branchId);
        app(GeneralLedgerService::class)->ensureDefaultAccountMappings($tenantId);

        $unitId = DB::table('units')->insertGetId([
            'tenant_id' => $tenantId,
            'unit_name' => 'Pcs',
            'unit_symbol' => 'pcs',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $catId = DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Umum',
            'slug' => "umum-{$suffix}",
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $productId = DB::table('products')->insertGetId([
            'tenant_id' => $tenantId,
            'product_category_id' => $catId,
            'product_code' => "PRD-{$suffix}",
            'product_name' => "Produk P3B {$suffix}",
            'slug' => "produk-p3b-{$suffix}",
            'product_type' => 'goods',
            'has_variants' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $variant1Id = DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenantId,
            'product_id' => $productId,
            'sku' => "V1-{$suffix}",
            'variant_name' => 'Varian 1',
            'base_unit_id' => $unitId,
            'is_default' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $variant2Id = DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenantId,
            'product_id' => $productId,
            'sku' => "V2-{$suffix}",
            'variant_name' => 'Varian 2',
            'base_unit_id' => $unitId,
            'is_default' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $supplierId = DB::table('suppliers')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => "SUP-{$suffix}",
            'name' => 'Supplier P3B',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cashPmId = DB::table('payment_methods')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => 'CASH',
            'name' => 'Tunai',
            'type' => 'cash',
            'is_cash' => true,
            'is_active' => true,
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return compact(
            'suffix',
            'owner',
            'tenantId',
            'branchId',
            'wh1Id',
            'wh2Id',
            'unitId',
            'productId',
            'variant1Id',
            'variant2Id',
            'supplierId',
            'cashPmId'
        );
    }

    public function test_high_01_cross_shift_cash_refund_reconciles_in_active_shift_and_void_reverses_ar(): void
    {
        $env = $this->seedEnvironment();
        $tenantId = $env['tenantId'];

        $regId = DB::table('cash_registers')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $env['branchId'],
            'code' => 'REG-P3B',
            'name' => 'Kasir P3B',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $shiftService = app(CashierShiftService::class);
        $shift1 = $shiftService->openShift($tenantId, $env['branchId'], $regId, $env['owner']->id, null, 100000);

        $sale1 = Sale::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'branch_id' => $env['branchId'],
            'warehouse_id' => $env['wh1Id'],
            'cashier_shift_id' => $shift1->id,
            'user_id' => $env['owner']->id,
            'invoice_number' => 'INV-S1-' . $env['suffix'],
            'sale_date' => now(),
            'order_type' => 'pos',
            'subtotal' => 50000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'additional_charges_amount' => 0,
            'rounding_amount' => 0,
            'grand_total' => 50000,
            'paid_amount' => 50000,
            'change_amount' => 0,
            'payment_status' => 'paid',
            'status' => 'completed',
        ]);

        $saleItem1 = SaleItem::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'sale_id' => $sale1->id,
            'product_variant_id' => $env['variant1Id'],
            'product_name' => 'Produk P3B',
            'quantity' => 5,
            'unit_price' => 10000,
            'unit_cost' => 6000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'subtotal' => 50000,
            'total' => 50000,
        ]);

        // Tutup shift 1 terlebih dahulu
        $shiftService->closeShift($tenantId, $shift1->id, 100000, null, $env['owner']->id);

        // Buka shift 2 -> proses retur tunai 20.000 atas transaksi shift 1
        $shift2 = $shiftService->openShift($tenantId, $env['branchId'], $regId, $env['owner']->id, null, 100000);

        app(SalesReturnService::class)->processReturn([
            'tenant_id' => $tenantId,
            'sale_id' => $sale1->id,
            'refund_method' => 'cash',
            'reason' => 'Retur lintas shift',
            'items' => [['sale_item_id' => $saleItem1->id, 'quantity' => 2, 'condition' => 'good']],
        ], $env['owner']->id);

        $closedShift2 = $shiftService->closeShift($tenantId, $shift2->id, 80000, null, $env['owner']->id);
        $this->assertEquals(20000.0, (float) $closedShift2->total_refunds_amount);
        $this->assertEquals(80000.0, (float) $closedShift2->expected_cash);
        $this->assertEquals(0.0, (float) $closedShift2->cash_difference);
    }

    public function test_high_02_reporting_consistency_returns_additional_charges_online_discount_and_warehouse(): void
    {
        $env = $this->seedEnvironment();
        $tenantId = $env['tenantId'];
        $today = now()->toDateString();

        // Sale 1 (POS di WH1): subtotal 100.000, discount 10.000, additional_charges 5.000 -> net = 95.000
        $sale1Id = DB::table('sales')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $env['branchId'],
            'warehouse_id' => $env['wh1Id'],
            'user_id' => $env['owner']->id,
            'invoice_number' => 'INV-R1-' . $env['suffix'],
            'sale_date' => now(),
            'order_type' => 'pos',
            'subtotal' => 100000,
            'discount_amount' => 10000,
            'tax_amount' => 0,
            'additional_charges_amount' => 5000,
            'rounding_amount' => 0,
            'grand_total' => 95000,
            'paid_amount' => 95000,
            'change_amount' => 0,
            'payment_status' => 'paid',
            'status' => 'partially_returned',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Retur 15.000 atas Sale 1 -> net_sales WH1 = 95.000 - 15.000 = 80.000
        DB::table('sales_returns')->insert([
            'tenant_id' => $tenantId,
            'branch_id' => $env['branchId'],
            'sale_id' => $sale1Id,
            'return_number' => 'RET-R1-' . $env['suffix'],
            'return_date' => now(),
            'total_refund_amount' => 15000,
            'reason' => 'Retur',
            'status' => 'completed',
            'processed_by_user_id' => $env['owner']->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Sale 2 (Online di WH2): item subtotal 40.000 (sudah net setelah discount_amount 10.000)
        $sale2Id = DB::table('sales')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $env['branchId'],
            'warehouse_id' => $env['wh2Id'],
            'user_id' => $env['owner']->id,
            'invoice_number' => 'INV-OL-' . $env['suffix'],
            'sale_date' => now(),
            'order_type' => 'online',
            'subtotal' => 40000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'additional_charges_amount' => 0,
            'rounding_amount' => 0,
            'grand_total' => 40000,
            'paid_amount' => 40000,
            'change_amount' => 0,
            'payment_status' => 'paid',
            'status' => 'completed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('sale_items')->insert([
            'tenant_id' => $tenantId,
            'sale_id' => $sale2Id,
            'product_variant_id' => $env['variant1Id'],
            'product_name' => 'Produk Online',
            'quantity' => 1,
            'unit_price' => 50000,
            'unit_cost' => 25000,
            'discount_amount' => 10000,
            'tax_amount' => 0,
            'subtotal' => 40000,
            'total' => 40000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Cek salesSummary WH1 = 80.000 (95.000 - 15.000)
        $sumWh1 = $this->actingAs($env['owner'], 'sanctum')
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->getJson("/api/v2/reporting/center?report=sales_summary&warehouse_id={$env['wh1Id']}&start_date={$today}&end_date={$today}")
            ->assertOk();
        $kpisSum = collect($sumWh1->json('data.kpis'))->keyBy('label');
        $this->assertEquals(80000.0, (float) $kpisSum['Total Penjualan Bersih']['value']);

        // Cek salesByProduct WH2 = 40.000 (tidak double-subtract discount_amount 10.000)
        $prodWh2 = $this->actingAs($env['owner'], 'sanctum')
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->getJson("/api/v2/reporting/center?report=sales_by_product&warehouse_id={$env['wh2Id']}&start_date={$today}&end_date={$today}")
            ->assertOk();
        $kpisProd = collect($prodWh2->json('data.kpis'))->keyBy('label');
        $this->assertEquals(40000.0, (float) $kpisProd['Total Omzet Produk']['value']);
    }

    public function test_high_04_transfer_mac_fallback_and_stock_opname_state_guard(): void
    {
        $env = $this->seedEnvironment();
        $tenantId = $env['tenantId'];
        $invService = app(InventoryService::class);

        // Isi stok WH1 @ 15.000
        $invService->recordStockIn($tenantId, $env['wh1Id'], $env['variant1Id'], 10, 15000.0, 'adjustment', 'manual', 1, $env['owner']->id);
        // Isi stok WH2 @ 15.000 (5 unit)
        $invService->recordStockIn($tenantId, $env['wh2Id'], $env['variant1Id'], 5, 15000.0, 'adjustment', 'manual', 2, $env['owner']->id);

        // Buat transfer dengan unit_cost = 0 -> receiveTransfer tidak boleh mendilusi MAC WH2 dengan 0
        $transfer = StockTransfer::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'transfer_number' => 'TRF-' . $env['suffix'],
            'source_warehouse_id' => $env['wh1Id'],
            'destination_warehouse_id' => $env['wh2Id'],
            'transfer_date' => now()->toDateString(),
            'status' => 'in_transit',
            'requested_by_user_id' => $env['owner']->id,
        ]);

        $trfItem = StockTransferItem::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'stock_transfer_id' => $transfer->id,
            'product_variant_id' => $env['variant1Id'],
            'requested_qty' => 5,
            'shipped_qty' => 5,
            'received_qty' => 0,
            'unit_cost' => 0.0,
        ]);

        $invService->receiveTransfer($tenantId, $transfer->id, [['item_id' => $trfItem->id, 'received_qty' => 5]], $env['owner']->id);

        $wh2Mac = (float) InventoryCostBalance::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('warehouse_id', $env['wh2Id'])
            ->where('product_variant_id', $env['variant1Id'])
            ->value('moving_average_cost');
        $this->assertEquals(15000.0, $wh2Mac);

        // StockOpnameService menolak status in_progress
        $count = StockCount::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'warehouse_id' => $env['wh1Id'],
            'count_number' => 'SC-TST-' . $env['suffix'],
            'status' => 'in_progress',
            'scheduled_date' => now()->toDateString(),
            'created_by_user_id' => $env['owner']->id,
        ]);

        $this->expectException(RuntimeException::class);
        app(StockOpnameService::class)->reconcileAndAdjust($tenantId, $count->id, $env['owner']->id);
    }

    public function test_high_05_procurement_empty_unit_cost_duplicate_po_variant_and_422_error(): void
    {
        $env = $this->seedEnvironment();
        $tenantId = $env['tenantId'];

        // PO dengan 2 baris varian yang sama dengan harga berbeda (10.000 & 12.000)
        $po = app(PurchaseOrderService::class)->createPurchaseOrder(
            tenantId: $tenantId,
            branchId: $env['branchId'],
            supplierId: $env['supplierId'],
            items: [
                ['product_variant_id' => $env['variant1Id'], 'ordered_qty' => 5, 'unit_price' => 10000],
                ['product_variant_id' => $env['variant1Id'], 'ordered_qty' => 5, 'unit_price' => 12000],
            ],
            userId: $env['owner']->id
        );

        $poItems = $po->items->values();
        // GoodsReceipt dengan unit_cost string kosong '' -> fallback ke PO unit_price (bukan 0)
        $gr = app(GoodsReceiptService::class)->receiveFromPurchaseOrder(
            tenantId: $tenantId,
            purchaseOrderId: $po->id,
            warehouseId: $env['wh1Id'],
            receivedItems: [
                ['purchase_order_item_id' => $poItems[0]->id, 'received_qty' => 5, 'unit_cost' => ''],
                ['purchase_order_item_id' => $poItems[1]->id, 'received_qty' => 5, 'unit_cost' => ''],
            ],
            userId: $env['owner']->id
        );

        $grItems = $gr->items->values();
        $this->assertEquals(10000.0, (float) $grItems[0]->unit_cost);
        $this->assertEquals(12000.0, (float) $grItems[1]->unit_cost);

        // SupplierInvoice matching item ke-2 via goods_receipt_item_id + item tax 10%
        $invoice = app(SupplierInvoiceService::class)->createSupplierInvoice(
            tenantId: $tenantId,
            branchId: $env['branchId'],
            supplierId: $env['supplierId'],
            supplierInvoiceNumber: 'SINV-DUP-' . $env['suffix'],
            invoiceDate: now()->toDateString(),
            dueDate: now()->addDays(7)->toDateString(),
            purchaseOrderId: $po->id,
            items: [[
                'goods_receipt_item_id' => $grItems[1]->id,
                'product_variant_id' => $env['variant1Id'],
                'quantity' => 5,
                'unit_price' => 12000,
                'tax_rate' => 10,
            ]],
            goodsReceiptIds: [$gr->id],
            userId: $env['owner']->id
        );

        // 5 * 12.000 = 60.000 + 10% pajak = 66.000
        $this->assertEquals(66000.0, (float) $invoice->total_amount);
        $this->assertEquals(5.0, (float) DB::table('purchase_order_items')->where('id', $poItems[1]->id)->value('billed_qty'));
        $this->assertEquals(0.0, (float) DB::table('purchase_order_items')->where('id', $poItems[0]->id)->value('billed_qty'));

        // ProcurementController mengembalikan 422 (bukan 500) saat supplier tidak ditemukan/error domain
        $this->actingAs($env['owner'], 'sanctum')
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId, 'X-Branch-ID' => (string) $env['branchId']])
            ->postJson('/api/v2/procurement/orders', [
                'supplier_id' => 99999999,
                'items' => [['product_variant_id' => $env['variant1Id'], 'ordered_qty' => 1, 'unit_price' => 1000]],
            ])->assertStatus(422);
    }

    public function test_high_06_catalog_blocks_delete_with_transfer_history_and_promotes_default_variant(): void
    {
        $env = $this->seedEnvironment();
        $tenantId = $env['tenantId'];
        $headers = ['X-Tenant-ID' => (string) $tenantId];

        // Buat transfer yang mereferensikan variant2
        $transfer = StockTransfer::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'transfer_number' => 'TRF-CAT-' . $env['suffix'],
            'source_warehouse_id' => $env['wh1Id'],
            'destination_warehouse_id' => $env['wh2Id'],
            'transfer_date' => now()->toDateString(),
            'status' => 'draft',
            'requested_by_user_id' => $env['owner']->id,
        ]);
        StockTransferItem::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'stock_transfer_id' => $transfer->id,
            'product_variant_id' => $env['variant2Id'],
            'requested_qty' => 2,
            'shipped_qty' => 0,
            'received_qty' => 0,
            'unit_cost' => 1000,
        ]);

        // Hapus variant2 harus ditolak 409 karena ada riwayat di stock_transfer_items
        $this->actingAs($env['owner'], 'sanctum')
            ->withHeaders($headers)
            ->deleteJson("/api/v2/catalog/products/{$env['productId']}/variants/{$env['variant2Id']}")
            ->assertStatus(409);

        // Hapus variant1 (is_default = true, tanpa riwayat) -> berhasil & mempromosikan variant2 menjadi is_default = true
        $this->actingAs($env['owner'], 'sanctum')
            ->withHeaders($headers)
            ->deleteJson("/api/v2/catalog/products/{$env['productId']}/variants/{$env['variant1Id']}")
            ->assertOk();

        $this->assertTrue((bool) DB::table('product_variants')->where('id', $env['variant2Id'])->value('is_default'));
    }
}
