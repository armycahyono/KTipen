<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Finance\Application\Services\AccountsPayableService;
use App\Modules\Finance\Application\Services\AccountsReceivableService;
use App\Modules\Finance\Application\Services\FinancialReportService;
use App\Modules\Finance\Application\Services\GeneralLedgerService;
use App\Modules\Finance\Domain\Models\Payable;
use App\Modules\Inventory\Application\Services\InventoryService;
use App\Modules\Inventory\Domain\Models\InventoryBalance;
use App\Modules\Inventory\Domain\Models\InventoryCostBalance;
use App\Modules\Inventory\Domain\Models\InventoryReservation;
use App\Modules\Omnichannel\Domain\Models\SalesOrder;
use App\Modules\Procurement\Application\Services\GoodsReceiptService;
use App\Modules\Procurement\Application\Services\PurchaseOrderService;
use App\Modules\Reporting\Application\Services\DailyExecutiveSummaryService;
use App\Modules\Reporting\Application\Services\ReportStreamingExporterService;
use App\Modules\Sales\Application\Services\CashierShiftService;
use App\Modules\Sales\Application\Services\SalesReturnService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuditStage5ProductionReadinessE2ETest extends TestCase
{
    use DatabaseTransactions;

    public function test_end_to_end_full_business_lifecycle_is_consistent_and_balanced(): void
    {
        $sfx = substr(uniqid(), -6);

        // =====================================================================
        // 1. ONBOARDING TENANT BARU (TRIAL 30 HARI + BRANCH-WAREHOUSE OTOMATIS)
        // =====================================================================
        $onb = $this->postJson('/api/v2/auth/register-tenant', [
            'owner_name' => 'Owner E2E',
            'email' => "owner-e2e-{$sfx}@salampos.test",
            'password' => 'Secret123!',
            'store_name' => "Toko E2E {$sfx}",
            'plan_code' => 'trial',
        ])->assertStatus(201);

        $tenantId = (int) $onb->json('data.tenant.id');
        $branchId = (int) $onb->json('data.branch.id');
        $ownerId = (int) $onb->json('data.user.id');
        $warehouseId = (int) DB::table('warehouses')->where('tenant_id', $tenantId)->value('id');
        $cashPmId = (int) DB::table('payment_methods')->where('tenant_id', $tenantId)->where('is_cash', true)->where('is_active', true)->value('id');
        $owner = User::findOrFail($ownerId);

        $this->assertTrue(DB::table('branch_warehouse')->where('tenant_id', $tenantId)->where('branch_id', $branchId)->where('warehouse_id', $warehouseId)->where('status', 'active')->exists());

        Sanctum::actingAs($owner, ["tenant:{$tenantId}", "branch:{$branchId}", 'role:owner']);
        $headers = ['X-Tenant-ID' => (string) $tenantId];

        // =====================================================================
        // 2. MASTER PRODUK CRUD
        // =====================================================================
        $prodRes = $this->withHeaders($headers)->postJson('/api/v2/catalog/products', [
            'product_name' => 'Susu UHT 1L',
            'product_code' => "UHT-{$sfx}",
            'sku' => "SKU-UHT-{$sfx}",
            'selling_price' => 20000,
        ])->assertStatus(201);
        $productId = (int) $prodRes->json('data.product.id');
        $variantId = (int) $prodRes->json('data.variant.id');

        $this->withHeaders($headers)->putJson("/api/v2/catalog/products/{$productId}", [
            'selling_price' => 22000,
        ])->assertStatus(200)->assertJsonPath('data.variants.0.selling_price', 22000);

        // =====================================================================
        // 3. PROCUREMENT: SUPPLIER -> PO -> APPROVE -> GR (+ LANDED COST) -> AP SETTLE
        // =====================================================================
        $supplierId = DB::table('suppliers')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => "SUP-E2E-{$sfx}",
            'name' => 'Distributor Susu',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $po = app(PurchaseOrderService::class)->createPurchaseOrder(
            tenantId: $tenantId,
            branchId: $branchId,
            supplierId: $supplierId,
            items: [['product_variant_id' => $variantId, 'ordered_qty' => 20, 'unit_price' => 12000]],
            userId: $ownerId
        );
        $poItemId = (int) $po->items->first()->id;

        // Goods Receipt 20 pcs + landed cost 20,000 => unit_cost = 13,000 MAC
        app(GoodsReceiptService::class)->receiveFromPurchaseOrder(
            tenantId: $tenantId,
            purchaseOrderId: $po->id,
            warehouseId: $warehouseId,
            receivedItems: [['purchase_order_item_id' => $poItemId, 'received_qty' => 20]],
            landedCost: 20000,
            userId: $ownerId
        );

        $this->assertEquals(20.0, (float) InventoryBalance::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('product_variant_id', $variantId)->value('on_hand_qty'));
        $this->assertEquals(13000.0, (float) InventoryCostBalance::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('product_variant_id', $variantId)->value('moving_average_cost'));

        // Supplier invoice & AP settlement sync
        $supInvId = DB::table('supplier_invoices')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'supplier_id' => $supplierId,
            'purchase_order_id' => $po->id,
            'invoice_number' => "BILL-E2E-{$sfx}",
            'supplier_invoice_number' => "SINV-E2E-{$sfx}",
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(14)->toDateString(),
            'subtotal' => 240000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 240000,
            'paid_amount' => 0,
            'outstanding_amount' => 240000,
            'status' => 'unpaid',
            'created_by_user_id' => $ownerId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $payable = Payable::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'supplier_id' => $supplierId,
            'supplier_invoice_id' => $supInvId,
            'payable_number' => "AP-E2E-{$sfx}",
            'source_type' => 'supplier_invoice',
            'source_id' => $supInvId,
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(14)->toDateString(),
            'original_amount' => 240000,
            'paid_amount' => 0,
            'remaining_amount' => 240000,
            'status' => 'unpaid',
        ]);
        $glService = app(GeneralLedgerService::class);
        $finAccId = $glService->resolveDefaultFinancialAccountId($tenantId, true, $branchId);
        app(AccountsPayableService::class)->settlePayment($tenantId, $payable->id, 240000, $cashPmId, $finAccId, $ownerId);
        $this->assertSame('paid', DB::table('supplier_invoices')->where('id', $supInvId)->value('status'));

        // =====================================================================
        // 4. SHIFT OPEN -> POS CHECKOUT -> RETUR -> VOID -> SHIFT CLOSE
        // =====================================================================
        $regId = (int) (DB::table('cash_registers')->where('tenant_id', $tenantId)->where('branch_id', $branchId)->value('id')
            ?: DB::table('cash_registers')->insertGetId([
                'tenant_id' => $tenantId,
                'branch_id' => $branchId,
                'code' => 'REG-E2E',
                'name' => 'Laci E2E',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]));

        $shiftService = app(CashierShiftService::class);
        $shift = $shiftService->openShift($tenantId, $branchId, $regId, $ownerId, null, 500000);

        // Sale 1: 5 pcs tunai (stock: 20 -> 15)
        $sale1Res = $this->withHeaders($headers)->postJson('/api/v2/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $warehouseId,
            'cashier_shift_id' => $shift->id,
            'items' => [['product_variant_id' => $variantId, 'quantity' => 5, 'unit_price' => 22000]],
            'payments' => [['payment_method_id' => $cashPmId, 'tender_amount' => 150000]],
        ])->assertStatus(201);
        $sale1Id = (int) $sale1Res->json('data.id');
        $sale1ItemId = (int) DB::table('sale_items')->where('sale_id', $sale1Id)->value('id');

        // Retur 1 pcs kondisi 'good' (stock: 15 -> 16)
        app(SalesReturnService::class)->processReturn([
            'tenant_id' => $tenantId,
            'sale_id' => $sale1Id,
            'refund_method' => 'cash',
            'reason' => 'Batal beli 1',
            'items' => [['sale_item_id' => $sale1ItemId, 'quantity' => 1, 'condition' => 'good']],
        ], $ownerId);
        $this->assertEquals(16.0, (float) InventoryBalance::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('product_variant_id', $variantId)->value('on_hand_qty'));

        // Sale 2: 2 pcs tunai lalu VOID (stock: 16 -> 14 -> 16)
        $sale2Res = $this->withHeaders($headers)->postJson('/api/v2/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $warehouseId,
            'cashier_shift_id' => $shift->id,
            'items' => [['product_variant_id' => $variantId, 'quantity' => 2, 'unit_price' => 22000]],
            'payments' => [['payment_method_id' => $cashPmId, 'tender_amount' => 60000]],
        ])->assertStatus(201);
        $sale2Id = (int) $sale2Res->json('data.id');

        $this->withHeaders($headers)->postJson("/api/v2/pos/sales/{$sale2Id}/void", [
            'reason' => 'Input ganda',
        ])->assertStatus(200)->assertJsonPath('data.status', 'voided');
        $this->assertEquals(16.0, (float) InventoryBalance::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('product_variant_id', $variantId)->value('on_hand_qty'));

        // Close shift -> verify actual_cash & refunds recorded
        $closedShift = $shiftService->closeShift($tenantId, $shift->id, 588000, 'Tutup shift E2E', $ownerId);
        $this->assertSame('closed', $closedShift->status);
        $this->assertGreaterThan(0.0, (float) $closedShift->total_refunds_amount);

        // =====================================================================
        // 5. AKUNTANSI SAK EMKM (NERACA SEIMBANG & P&L) + REPORTING + CSV
        // =====================================================================
        $reportService = app(FinancialReportService::class);
        $balanceSheet = $reportService->getBalanceSheet($tenantId, now()->toDateString());
        $this->assertTrue($balanceSheet['is_balanced'], 'Neraca E2E harus seimbang 100%. Selisih: ' . $balanceSheet['difference']);
        $this->assertEqualsWithDelta(0.0, (float) $balanceSheet['difference'], 0.05);

        $pnl = $reportService->getProfitAndLoss($tenantId, now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString());
        $this->assertGreaterThan(0.0, (float) $pnl['revenues']['total']);

        $dailySummary = app(DailyExecutiveSummaryService::class)->generateSummary($tenantId, now()->toDateString(), $branchId);
        $this->assertEquals(588000.0, (float) $dailySummary['cash_summary']['total_closing_cash']);

        $csvResp = app(ReportStreamingExporterService::class)->streamExport($tenantId, 'sales_transactions', [], $ownerId);
        ob_start();
        $csvResp->sendContent();
        $csvOut = ob_get_clean();
        $this->assertStringContainsString('No. Invoice', $csvOut);

        // =====================================================================
        // 6. ONLINE STORE RESERVATION EXPIRY SCHEDULER
        // =====================================================================
        $order = SalesOrder::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'order_number' => "SO-E2E-{$sfx}",
            'customer_name' => 'Pembeli Online E2E',
            'subtotal' => 44000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'shipping_cost' => 0,
            'grand_total' => 44000,
            'status' => 'pending',
        ]);
        $reservation = app(InventoryService::class)->reserveStock($tenantId, $warehouseId, $variantId, 2, 'omnichannel', $order->id, 1);
        DB::table('inventory_reservations')->where('id', $reservation->id)->update(['expires_at' => now()->subMinutes(5)]);

        $this->artisan('inventory:release-expired-reservations')->assertExitCode(0);
        $this->assertSame('cancelled', InventoryReservation::withoutGlobalScopes()->where('id', $reservation->id)->value('status'));
        $this->assertSame('cancelled', SalesOrder::withoutGlobalScopes()->where('id', $order->id)->value('status'));
        $this->assertEquals(0.0, (float) InventoryBalance::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('product_variant_id', $variantId)->value('reserved_qty'));
    }
}
