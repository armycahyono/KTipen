<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Procurement\Application\Services\GoodsReceiptService;
use App\Modules\Procurement\Application\Services\PurchaseOrderService;
use App\Modules\Reporting\Application\Services\AnalyticsAggregationService;
use App\Modules\Reporting\Application\Services\DailyExecutiveSummaryService;
use App\Modules\Reporting\Application\Services\ReportStreamingExporterService;
use App\Modules\Sales\Application\Services\CashierShiftService;
use App\Modules\Sales\Application\Services\SalesReturnService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuditStage3IntegrationConsistencyTest extends TestCase
{
    use DatabaseTransactions;

    private function onboardTrialTenant(string $tag): array
    {
        $sfx = substr(uniqid(), -6);
        $res = $this->postJson('/api/v2/auth/register-tenant', [
            'owner_name' => "Owner {$tag}",
            'email' => "owner-{$tag}-{$sfx}@salampos.test",
            'password' => 'Secret123!',
            'store_name' => "Toko {$tag} {$sfx}",
            'plan_code' => 'trial',
        ])->assertStatus(201);

        $tenantId = (int) $res->json('data.tenant.id');
        $branchId = (int) $res->json('data.branch.id');
        $ownerId = (int) $res->json('data.user.id');
        $warehouseId = (int) DB::table('warehouses')->where('tenant_id', $tenantId)->value('id');
        $cashPmId = (int) DB::table('payment_methods')->where('tenant_id', $tenantId)->where('is_cash', true)->where('is_active', true)->value('id');
        $nonCashPmId = (int) DB::table('payment_methods')->where('tenant_id', $tenantId)->where('is_cash', false)->where('is_active', true)->value('id');
        $owner = User::findOrFail($ownerId);

        return compact('sfx', 'tenantId', 'branchId', 'ownerId', 'owner', 'warehouseId', 'cashPmId', 'nonCashPmId');
    }

    public function test_1_reporting_net_returns_daily_summary_actual_cash_and_csv_export_columns(): void
    {
        $ctx = $this->onboardTrialTenant('rpt3');
        Sanctum::actingAs($ctx['owner'], ["tenant:{$ctx['tenantId']}", "branch:{$ctx['branchId']}", 'role:owner']);
        $headers = ['X-Tenant-ID' => (string) $ctx['tenantId']];

        $prodRes = $this->withHeaders($headers)->postJson('/api/v2/catalog/products', [
            'product_name' => 'Beras Premium 5kg',
            'selling_price' => 70000,
            'cost_price' => 55000,
            'initial_stock' => 10,
            'warehouse_id' => $ctx['warehouseId'],
        ])->assertStatus(201);
        $variantId = (int) $prodRes->json('data.variant.id');

        // Open shift, record cash_in, sell 2, return 1, close shift
        $regId = (int) (DB::table('cash_registers')->where('tenant_id', $ctx['tenantId'])->where('branch_id', $ctx['branchId'])->value('id')
            ?: DB::table('cash_registers')->insertGetId([
                'tenant_id' => $ctx['tenantId'],
                'branch_id' => $ctx['branchId'],
                'code' => 'REG-01',
                'name' => 'Laci 1',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]));

        $shiftService = app(CashierShiftService::class);
        $shift = $shiftService->openShift($ctx['tenantId'], $ctx['branchId'], $regId, $ctx['ownerId'], null, 100000);
        $shiftService->recordCashMovement($ctx['tenantId'], $shift->id, $ctx['ownerId'], 'cash_in', 50000, 'Tambah uang receh');

        $saleRes = $this->withHeaders($headers)->postJson('/api/v2/pos/checkout', [
            'branch_id' => $ctx['branchId'],
            'warehouse_id' => $ctx['warehouseId'],
            'cashier_shift_id' => $shift->id,
            'items' => [['product_variant_id' => $variantId, 'quantity' => 2, 'unit_price' => 70000]],
            'payments' => [['payment_method_id' => $ctx['cashPmId'], 'tender_amount' => 200000]],
        ])->assertStatus(201);
        $saleId = (int) $saleRes->json('data.id');
        $saleItemId = (int) DB::table('sale_items')->where('sale_id', $saleId)->value('id');
        $saleSubtotal = (float) DB::table('sales')->where('id', $saleId)->value('subtotal');

        // Return 1 unit (cash refund)
        $ret = app(SalesReturnService::class)->processReturn([
            'tenant_id' => $ctx['tenantId'],
            'sale_id' => $saleId,
            'refund_method' => 'cash',
            'reason' => 'Tukar ukuran',
            'items' => [['sale_item_id' => $saleItemId, 'quantity' => 1, 'condition' => 'good']],
        ], $ctx['ownerId']);

        // Close shift with actual_cash = 220000
        $closedShift = $shiftService->closeShift($ctx['tenantId'], $shift->id, 220000, null, $ctx['ownerId']);
        $this->assertGreaterThan(0.0, (float) $closedShift->total_refunds_amount);

        // 1. Analytics net_sales subtracts sales_returns (BF-RPT-001)
        $dash = app(AnalyticsAggregationService::class)->getExecutiveDashboard($ctx['tenantId'], $ctx['branchId'], now()->toDateString(), 'custom');
        $this->assertLessThan($saleSubtotal, (float) $dash['kpis']['net_sales']);

        // 2. DailyExecutiveSummary reads actual_cash (not closing_cash_actual = 0) (BF-RPT-003)
        $summary = app(DailyExecutiveSummaryService::class)->generateSummary($ctx['tenantId'], now()->toDateString(), $ctx['branchId']);
        $this->assertEquals(220000.0, (float) $summary['cash_summary']['total_closing_cash']);
        $this->assertStringContainsString('220.000', $summary['whatsapp_message']);

        // 3. CSV export cash_book uses `type` (so 50000.00 appears in Cash In, not 0.00) (BF-RPT-002)
        $exporter = app(ReportStreamingExporterService::class);
        $streamResp = $exporter->streamExport($ctx['tenantId'], 'cash_book', [], $ctx['ownerId']);
        ob_start();
        $streamResp->sendContent();
        $csv = ob_get_clean();
        $this->assertStringContainsString('CASH_IN', $csv);
        $this->assertStringContainsString('50000.00', $csv);
    }

    public function test_2_shift_idor_blocked_registers_endpoint_and_non_cash_overpayment_rejected(): void
    {
        $ctx = $this->onboardTrialTenant('shf3');
        $regId = (int) (DB::table('cash_registers')->where('tenant_id', $ctx['tenantId'])->where('branch_id', $ctx['branchId'])->value('id')
            ?: DB::table('cash_registers')->insertGetId([
                'tenant_id' => $ctx['tenantId'],
                'branch_id' => $ctx['branchId'],
                'code' => 'REG-01',
                'name' => 'Laci 1',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]));

        // Cashier A opens shift
        $cashierA = User::create([
            'name' => 'Kasir A',
            'email' => "kasir-a-{$ctx['sfx']}@salampos.test",
            'password' => Hash::make('Secret123!'),
            'role' => 'cashier',
            'status' => 'active',
        ]);
        $cashierB = User::create([
            'name' => 'Kasir B',
            'email' => "kasir-b-{$ctx['sfx']}@salampos.test",
            'password' => Hash::make('Secret123!'),
            'role' => 'cashier',
            'status' => 'active',
        ]);
        foreach ([$cashierA, $cashierB] as $u) {
            DB::table('tenant_users')->insert(['tenant_id' => $ctx['tenantId'], 'user_id' => $u->id, 'membership_status' => 'active', 'joined_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('user_branch_access')->insert(['tenant_id' => $ctx['tenantId'], 'user_id' => $u->id, 'branch_id' => $ctx['branchId'], 'created_at' => now(), 'updated_at' => now()]);
            DB::table('user_warehouse_access')->insert(['tenant_id' => $ctx['tenantId'], 'user_id' => $u->id, 'warehouse_id' => $ctx['warehouseId'], 'created_at' => now(), 'updated_at' => now()]);
        }

        $shift = app(CashierShiftService::class)->openShift($ctx['tenantId'], $ctx['branchId'], $regId, $cashierA->id, null, 50000);
        $headers = ['X-Tenant-ID' => (string) $ctx['tenantId']];

        // Cashier B cannot close Cashier A's shift (403) — BF-SHIFT-001
        Sanctum::actingAs($cashierB, ["tenant:{$ctx['tenantId']}", "branch:{$ctx['branchId']}", 'role:cashier']);
        $this->withHeaders($headers)->postJson('/api/v2/pos/shifts/close', [
            'cashier_shift_id' => $shift->id,
            'actual_cash' => 50000,
        ])->assertStatus(403)->assertJsonPath('error_code', 'ERR_FORBIDDEN_SHIFT_ACCESS');

        // GET /api/v2/pos/registers works — BF-SHIFT-001
        $this->withHeaders($headers)->getJson('/api/v2/pos/registers')
            ->assertStatus(200);

        // Non-cash overpayment & invalid payment_method_id rejected (422) — BF-PAY-001
        Sanctum::actingAs($ctx['owner'], ["tenant:{$ctx['tenantId']}", "branch:{$ctx['branchId']}", 'role:owner']);
        $prodRes = $this->withHeaders($headers)->postJson('/api/v2/catalog/products', [
            'product_name' => 'Air Mineral',
            'selling_price' => 5000,
            'cost_price' => 3000,
            'initial_stock' => 10,
            'warehouse_id' => $ctx['warehouseId'],
        ])->assertStatus(201);
        $variantId = (int) $prodRes->json('data.variant.id');

        if ($ctx['nonCashPmId'] > 0) {
            $this->withHeaders($headers)->postJson('/api/v2/pos/checkout', [
                'branch_id' => $ctx['branchId'],
                'warehouse_id' => $ctx['warehouseId'],
                'items' => [['product_variant_id' => $variantId, 'quantity' => 1, 'unit_price' => 5000]],
                'payments' => [['payment_method_id' => $ctx['nonCashPmId'], 'tender_amount' => 50000]],
            ])->assertStatus(422);
        }

        $this->withHeaders($headers)->postJson('/api/v2/pos/checkout', [
            'branch_id' => $ctx['branchId'],
            'warehouse_id' => $ctx['warehouseId'],
            'items' => [['product_variant_id' => $variantId, 'quantity' => 1, 'unit_price' => 5000]],
            'payments' => [['payment_method_id' => 999999, 'tender_amount' => 10000]],
        ])->assertStatus(422);
    }

    public function test_3_procurement_po_approval_active_supplier_guard_and_gr_landed_cost_fallback(): void
    {
        $ctx = $this->onboardTrialTenant('prc3');
        Sanctum::actingAs($ctx['owner'], ["tenant:{$ctx['tenantId']}", "branch:{$ctx['branchId']}", 'role:owner']);
        $headers = ['X-Tenant-ID' => (string) $ctx['tenantId']];

        $prodRes = $this->withHeaders($headers)->postJson('/api/v2/catalog/products', [
            'product_name' => 'Tepung Terigu',
            'selling_price' => 15000,
            'cost_price' => 10000,
        ])->assertStatus(201);
        $variantId = (int) $prodRes->json('data.variant.id');

        // Inactive supplier must be rejected (BF-PROC-004)
        $inactiveSupId = DB::table('suppliers')->insertGetId([
            'tenant_id' => $ctx['tenantId'],
            'code' => "SUP-OFF-{$ctx['sfx']}",
            'name' => 'Supplier Nonaktif',
            'is_active' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $poService = app(PurchaseOrderService::class);
        $rejectedInactive = false;
        try {
            $poService->createPurchaseOrder($ctx['tenantId'], $ctx['branchId'], $inactiveSupId, [
                ['product_variant_id' => $variantId, 'ordered_qty' => 10, 'unit_price' => 10000],
            ]);
        } catch (\RuntimeException) {
            $rejectedInactive = true;
        }
        $this->assertTrue($rejectedInactive, 'Supplier nonaktif harus ditolak saat membuat PO.');

        // Enable PO approval policy
        DB::table('tenant_settings')->updateOrInsert(
            ['tenant_id' => $ctx['tenantId'], 'setting_key' => 'procurement_settings'],
            ['setting_value' => json_encode(['require_po_approval' => true, 'approval_threshold' => 1000]), 'updated_at' => now()]
        );

        $activeSupId = DB::table('suppliers')->insertGetId([
            'tenant_id' => $ctx['tenantId'],
            'code' => "SUP-ON-{$ctx['sfx']}",
            'name' => 'Supplier Aktif',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $po = $poService->createPurchaseOrder($ctx['tenantId'], $ctx['branchId'], $activeSupId, [
            ['product_variant_id' => $variantId, 'ordered_qty' => 10, 'unit_price' => 10000],
        ], null, null, $ctx['ownerId']);
        $this->assertSame('pending_approval', $po->status);

        // Approve PO via exposed endpoint (BF-PROC-001)
        $this->withHeaders($headers)->postJson("/api/v2/procurement/orders/{$po->id}/approve")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'approved');

        // GR with landed_cost = 10000 and omitted unit_cost -> must allocate landed cost via PO unit_price fallback (BF-PROC-002)
        $poItemId = (int) $po->items->first()->id;
        $gr = app(GoodsReceiptService::class)->receiveFromPurchaseOrder(
            tenantId: $ctx['tenantId'],
            purchaseOrderId: $po->id,
            warehouseId: $ctx['warehouseId'],
            receivedItems: [['purchase_order_item_id' => $poItemId, 'received_qty' => 10]],
            landedCost: 10000,
            userId: $ctx['ownerId']
        );

        // Expected unit_cost = 10000 + (10000 / 10) = 11000
        $grItemUnitCost = (float) DB::table('goods_receipt_items')->where('goods_receipt_id', $gr->id)->value('unit_cost');
        $this->assertEquals(11000.0, $grItemUnitCost);
    }

    public function test_4_platform_billing_left_join_invoice_state_guards_and_suspend_revokes_tokens(): void
    {
        $ctx = $this->onboardTrialTenant('bil3');

        // Create a Sanctum token for owner
        $ctx['owner']->createToken('test-device');
        $this->assertGreaterThan(0, DB::table('personal_access_tokens')->where('tokenable_id', $ctx['ownerId'])->count());

        // Super admin actor
        $superAdmin = User::where('role', 'super_admin')->first() ?: User::create([
            'name' => 'Super Admin Test',
            'email' => "sa-{$ctx['sfx']}@salampos.test",
            'password' => Hash::make('Secret123!'),
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        // Create an add-on invoice (subscription_plan_id = NULL) with status = 'paid'
        $addonInvId = DB::table('saas_invoices')->insertGetId([
            'tenant_id' => $ctx['tenantId'],
            'subscription_plan_id' => null,
            'invoice_number' => "INV-ADD-{$ctx['sfx']}",
            'billing_cycle' => 'monthly',
            'duration_months' => 1,
            'amount' => 49000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_payable' => 49000,
            'status' => 'paid',
            'due_date' => now()->addDays(7),
            'paid_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 1. Billing overview includes add-on invoice with NULL subscription_plan_id (BF-SAAS-005)
        Sanctum::actingAs($superAdmin, ['role:super_admin']);
        $ovRes = $this->getJson('/api/v2/platform/billing/overview')->assertStatus(200);
        $invNumbers = collect($ovRes->json('data.invoices'))->pluck('invoice_number')->all();
        $this->assertContains("INV-ADD-{$ctx['sfx']}", $invNumbers);

        // 2. verifyInvoice cannot reject already-paid invoice (BF-SAAS-006)
        $this->postJson("/api/v2/platform/billing/invoices/{$addonInvId}/verify", [
            'action' => 'reject',
            'rejection_reason' => 'Test reject paid',
        ])->assertStatus(422)->assertJsonPath('error_code', 'ERR_INVOICE_FINALIZED');

        // 3. tenantUploadProof cannot overwrite already-paid invoice (BF-SAAS-006)
        Sanctum::actingAs($ctx['owner'], ["tenant:{$ctx['tenantId']}", 'role:owner']);
        $this->withHeaders(['X-Tenant-ID' => (string) $ctx['tenantId']])
            ->postJson("/api/v2/saas/invoices/{$addonInvId}/upload-proof", [
                'sender_name' => 'Hacker',
                'sender_bank' => 'BCA',
            ])->assertStatus(422)->assertJsonPath('error_code', 'ERR_INVOICE_NOT_PAYABLE');

        // 4. Suspending tenant revokes all active Sanctum tokens of its users (BF-SAAS-004)
        Sanctum::actingAs($superAdmin, ['role:super_admin']);
        $this->postJson("/api/v2/platform/tenants/{$ctx['tenantId']}/toggle-status")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'suspended');

        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $ctx['ownerId'])->count());
    }
}
