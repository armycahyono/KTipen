<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Finance\Application\Services\AccountsPayableService;
use App\Modules\Finance\Application\Services\AccountsReceivableService;
use App\Modules\Finance\Application\Services\FinancialReportService;
use App\Modules\Finance\Application\Services\GeneralLedgerService;
use App\Modules\Finance\Domain\Models\JournalEntry;
use App\Modules\Finance\Domain\Models\Payable;
use App\Modules\Finance\Domain\Models\Receivable;
use App\Modules\Inventory\Application\Services\InventoryService;
use App\Modules\Inventory\Domain\Models\InventoryBalance;
use App\Modules\Sales\Domain\Models\Sale;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuditStage2CoreBusinessFlowTest extends TestCase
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
        $unitId = (int) DB::table('units')->where('tenant_id', $tenantId)->value('id');
        $paymentMethodId = (int) DB::table('payment_methods')->where('tenant_id', $tenantId)->where('is_active', true)->value('id');
        $owner = User::findOrFail($ownerId);

        return compact('sfx', 'tenantId', 'branchId', 'ownerId', 'owner', 'warehouseId', 'unitId', 'paymentMethodId');
    }

    public function test_1_master_product_crud_multi_variant_unit_conversions_and_safe_delete(): void
    {
        $ctx = $this->onboardTrialTenant('cat');
        Sanctum::actingAs($ctx['owner'], ["tenant:{$ctx['tenantId']}", "branch:{$ctx['branchId']}", 'role:owner']);
        $headers = ['X-Tenant-ID' => (string) $ctx['tenantId']];

        // 1. Create product
        $createRes = $this->withHeaders($headers)->postJson('/api/v2/catalog/products', [
            'product_name' => 'Kopi Arabika',
            'product_code' => "KOP-{$ctx['sfx']}",
            'sku' => "SKU-KOP-{$ctx['sfx']}",
            'barcode' => "899000{$ctx['sfx']}",
            'selling_price' => 35000,
            'base_unit_id' => $ctx['unitId'],
        ])->assertStatus(201);

        $productId = (int) $createRes->json('data.product.id');
        $this->assertGreaterThan(0, $productId);

        // 2. Duplicate SKU / product_code / barcode returns 422 (NOT 500!) — BF-CAT-002
        $this->withHeaders($headers)->postJson('/api/v2/catalog/products', [
            'product_name' => 'Kopi Duplikat',
            'product_code' => "KOP-{$ctx['sfx']}",
            'sku' => "SKU-KOP-{$ctx['sfx']}",
            'barcode' => "899000{$ctx['sfx']}",
            'selling_price' => 35000,
        ])->assertStatus(422)->assertJsonValidationErrors(['product_code', 'sku', 'barcode']);

        // 3. Show & Edit product — BF-CAT-001
        $this->withHeaders($headers)->getJson("/api/v2/catalog/products/{$productId}")
            ->assertStatus(200)
            ->assertJsonPath('data.product_name', 'Kopi Arabika');

        $this->withHeaders($headers)->putJson("/api/v2/catalog/products/{$productId}", [
            'product_name' => 'Kopi Arabika Gayo',
            'selling_price' => 42000,
        ])->assertStatus(200)
            ->assertJsonPath('data.product_name', 'Kopi Arabika Gayo')
            ->assertJsonPath('data.variants.0.selling_price', 42000);

        // 4. Add second variant (multi-variant)
        $varRes = $this->withHeaders($headers)->postJson("/api/v2/catalog/products/{$productId}/variants", [
            'variant_name' => 'Kemasan 500g',
            'sku' => "SKU-KOP500-{$ctx['sfx']}",
            'selling_price' => 75000,
        ])->assertStatus(201);
        $variant2Id = (int) $varRes->json('data.id');
        $this->assertTrue((bool) DB::table('products')->where('id', $productId)->value('has_variants'));

        // 5. Unit conversion CRUD
        $boxUnitId = (int) (DB::table('units')->where('tenant_id', $ctx['tenantId'])->where('unit_symbol', 'DUS')->value('id')
            ?: DB::table('units')->insertGetId([
                'tenant_id' => $ctx['tenantId'],
                'unit_name' => 'Karton',
                'unit_symbol' => 'KRT',
                'created_at' => now(),
                'updated_at' => now(),
            ]));
        $convRes = $this->withHeaders($headers)->postJson("/api/v2/catalog/products/{$productId}/unit-conversions", [
            'unit_id' => $boxUnitId,
            'conversion_factor' => 12,
        ])->assertStatus(201);
        $convId = (int) $convRes->json('data.id');
        $this->withHeaders($headers)->getJson("/api/v2/catalog/products/{$productId}/unit-conversions")
            ->assertStatus(200);
        $this->withHeaders($headers)->deleteJson("/api/v2/catalog/products/{$productId}/unit-conversions/{$convId}")
            ->assertStatus(200);

        // 6. Toggle status
        $this->withHeaders($headers)->patchJson("/api/v2/catalog/products/{$productId}/status", ['is_active' => false])
            ->assertStatus(200)
            ->assertJsonPath('data.is_active', false);

        // 7. Safe delete: unused product succeeds
        $this->withHeaders($headers)->deleteJson("/api/v2/catalog/products/{$productId}/variants/{$variant2Id}")
            ->assertStatus(200);
        $this->withHeaders($headers)->deleteJson("/api/v2/catalog/products/{$productId}")
            ->assertStatus(200);

        // 8. Safe delete: product with stock history is blocked with 409 ERR_PRODUCT_IN_USE
        $usedRes = $this->withHeaders($headers)->postJson('/api/v2/catalog/products', [
            'product_name' => 'Gula Pasir',
            'selling_price' => 18000,
            'cost_price' => 14000,
            'initial_stock' => 5,
            'warehouse_id' => $ctx['warehouseId'],
        ])->assertStatus(201);
        $usedProductId = (int) $usedRes->json('data.product.id');

        $this->withHeaders($headers)->deleteJson("/api/v2/catalog/products/{$usedProductId}")
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'ERR_PRODUCT_IN_USE');
    }

    public function test_2_pos_checkout_and_inventory_adjust_auto_journal_and_balance_sheet_balanced_across_years(): void
    {
        $ctx = $this->onboardTrialTenant('gl');
        Sanctum::actingAs($ctx['owner'], ["tenant:{$ctx['tenantId']}", "branch:{$ctx['branchId']}", 'role:owner']);
        $headers = ['X-Tenant-ID' => (string) $ctx['tenantId']];

        // Create product with stock 10 @ cost 10,000, selling 25,000
        $prodRes = $this->withHeaders($headers)->postJson('/api/v2/catalog/products', [
            'product_name' => 'Teh Melati',
            'selling_price' => 25000,
            'cost_price' => 10000,
            'initial_stock' => 10,
            'warehouse_id' => $ctx['warehouseId'],
        ])->assertStatus(201);
        $variantId = (int) $prodRes->json('data.variant.id');

        // 1. POS Checkout must auto-post balanced GL journal + financial_transactions (BF-POS-001)
        $checkoutRes = $this->withHeaders($headers)->postJson('/api/v2/pos/checkout', [
            'branch_id' => $ctx['branchId'],
            'warehouse_id' => $ctx['warehouseId'],
            'items' => [['product_variant_id' => $variantId, 'quantity' => 2, 'unit_price' => 25000]],
            'payments' => [['payment_method_id' => $ctx['paymentMethodId'], 'tender_amount' => 60000]],
        ])->assertStatus(201);
        $saleId = (int) $checkoutRes->json('data.id');

        $saleJournal = JournalEntry::withoutGlobalScopes()
            ->with('lines')
            ->where('tenant_id', $ctx['tenantId'])
            ->where('source_type', 'sale')
            ->where('source_id', $saleId)
            ->where('status', 'posted')
            ->first();
        $this->assertNotNull($saleJournal, 'POS checkout harus otomatis memposting jurnal GL.');
        $this->assertEqualsWithDelta(
            (float) $saleJournal->lines->sum('debit'),
            (float) $saleJournal->lines->sum('credit'),
            0.01
        );

        $finTrxExists = DB::table('financial_transactions')
            ->where('tenant_id', $ctx['tenantId'])
            ->where('source_type', 'sale')
            ->where('source_id', $saleId)
            ->where('direction', 'in')
            ->exists();
        $this->assertTrue($finTrxExists, 'POS checkout harus mencatat arus kas masuk di financial_transactions.');

        // 2. Manual Stock Adjust ('set') must post GL journal (BF-INV-002)
        $adjRes = $this->withHeaders($headers)->postJson('/api/v2/inventory/adjust', [
            'warehouse_id' => $ctx['warehouseId'],
            'product_variant_id' => $variantId,
            'adjustment_type' => 'set',
            'quantity' => 6, // current on_hand is 8 -> -2 units @ 10,000 = -20,000
            'notes' => 'Penyesuaian susut',
        ])->assertStatus(201);
        $this->assertNotNull($adjRes->json('data.journal_entry_id'));

        // 3. Cross-year Balance Sheet must stay balanced (BF-FIN-001)
        DB::table('accounting_periods')->insert([
            'tenant_id' => $ctx['tenantId'],
            'period_name' => 'Tahun Buku 2025',
            'start_date' => '2025-01-01',
            'end_date' => '2025-12-31',
            'status' => 'open',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $glService = app(GeneralLedgerService::class);
        $mappings = $glService->ensureDefaultAccountMappings($ctx['tenantId']);
        $glService->postJournal(
            tenantId: $ctx['tenantId'],
            lines: [
                ['account_id' => $mappings['cash_account'], 'debit' => 100000, 'credit' => 0, 'description' => 'Kas 2025'],
                ['account_id' => $mappings['sales_revenue'], 'debit' => 0, 'credit' => 100000, 'description' => 'Omzet 2025'],
            ],
            entryType: 'manual',
            referenceNumber: 'REV-2025',
            description: 'Penjualan tahun lalu',
            branchId: $ctx['branchId'],
            userId: $ctx['ownerId'],
            entryDate: '2025-12-15'
        );

        $bs = app(FinancialReportService::class)->getBalanceSheet($ctx['tenantId'], '2026-12-31');
        $this->assertTrue($bs['is_balanced'], 'Neraca lintas tahun harus seimbang (is_balanced = true). Selisih: ' . $bs['difference']);
        $this->assertEqualsWithDelta(0.0, (float) $bs['difference'], 0.05);

        // 4. Period Close with closing journal (upgrade test tenant to ENTERPRISE which includes accounting.general_ledger)
        $enterprisePlanId = DB::table('subscription_plans')->where('code', 'ENTERPRISE')->value('id');
        if ($enterprisePlanId) {
            DB::table('tenant_subscriptions')
                ->where('tenant_id', $ctx['tenantId'])
                ->update(['subscription_plan_id' => $enterprisePlanId, 'status' => 'active']);
            \Illuminate\Support\Facades\Cache::flush();
        }
        $this->withHeaders($headers)->postJson('/api/v2/finance/periods/close', [
            'period_name' => 'Tahun Buku 2025',
            'start_date' => '2025-01-01',
            'end_date' => '2025-12-31',
            'post_closing_journal' => true,
        ])->assertStatus(200)
            ->assertJsonPath('data.period.status', 'closed');
    }

    public function test_3_void_sale_and_complete_sales_return_with_condition_ar_and_supervisor_auth(): void
    {
        $ctx = $this->onboardTrialTenant('ret');
        Sanctum::actingAs($ctx['owner'], ["tenant:{$ctx['tenantId']}", "branch:{$ctx['branchId']}", 'role:owner']);
        $headers = ['X-Tenant-ID' => (string) $ctx['tenantId']];

        $prodRes = $this->withHeaders($headers)->postJson('/api/v2/catalog/products', [
            'product_name' => 'Minyak Goreng 1L',
            'selling_price' => 20000,
            'cost_price' => 15000,
            'initial_stock' => 10,
            'warehouse_id' => $ctx['warehouseId'],
        ])->assertStatus(201);
        $variantId = (int) $prodRes->json('data.variant.id');

        // A. Void Sale (BF-RET-001)
        $sale1Res = $this->withHeaders($headers)->postJson('/api/v2/pos/checkout', [
            'branch_id' => $ctx['branchId'],
            'warehouse_id' => $ctx['warehouseId'],
            'items' => [['product_variant_id' => $variantId, 'quantity' => 3, 'unit_price' => 20000]],
            'payments' => [['payment_method_id' => $ctx['paymentMethodId'], 'tender_amount' => 70000]],
        ])->assertStatus(201);
        $sale1Id = (int) $sale1Res->json('data.id');

        $this->assertEquals(7.0, (float) InventoryBalance::withoutGlobalScopes()->where('tenant_id', $ctx['tenantId'])->where('product_variant_id', $variantId)->value('on_hand_qty'));

        $this->withHeaders($headers)->postJson("/api/v2/pos/sales/{$sale1Id}/void", [
            'reason' => 'Salah input kasir',
        ])->assertStatus(200)
            ->assertJsonPath('data.status', 'voided')
            ->assertJsonPath('data.payment_status', 'voided');

        // Stock restored to 10 & void reversal journal posted
        $this->assertEquals(10.0, (float) InventoryBalance::withoutGlobalScopes()->where('tenant_id', $ctx['tenantId'])->where('product_variant_id', $variantId)->value('on_hand_qty'));
        $this->assertTrue(JournalEntry::withoutGlobalScopes()->where('tenant_id', $ctx['tenantId'])->where('source_type', 'sale_void')->where('source_id', $sale1Id)->exists());

        // B. Sales Return with damaged condition (does NOT restock) & cashier self-approval blocked (BF-RET-002)
        $sale2Res = $this->withHeaders($headers)->postJson('/api/v2/pos/checkout', [
            'branch_id' => $ctx['branchId'],
            'warehouse_id' => $ctx['warehouseId'],
            'items' => [['product_variant_id' => $variantId, 'quantity' => 2, 'unit_price' => 20000]],
            'payments' => [['payment_method_id' => $ctx['paymentMethodId'], 'tender_amount' => 50000]],
        ])->assertStatus(201);
        $sale2Id = (int) $sale2Res->json('data.id');
        $sale2ItemId = (int) DB::table('sale_items')->where('sale_id', $sale2Id)->value('id');
        // Stock is now 8

        // Cashier without supervisor_pin -> 403
        $cashier = User::create([
            'name' => 'Kasir Retur',
            'email' => "kasir-ret-{$ctx['sfx']}@salampos.test",
            'password' => Hash::make('Secret123!'),
            'role' => 'cashier',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert(['tenant_id' => $ctx['tenantId'], 'user_id' => $cashier->id, 'membership_status' => 'active', 'joined_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('user_branch_access')->insert(['tenant_id' => $ctx['tenantId'], 'user_id' => $cashier->id, 'branch_id' => $ctx['branchId'], 'created_at' => now(), 'updated_at' => now()]);
        DB::table('user_warehouse_access')->insert(['tenant_id' => $ctx['tenantId'], 'user_id' => $cashier->id, 'warehouse_id' => $ctx['warehouseId'], 'created_at' => now(), 'updated_at' => now()]);

        Sanctum::actingAs($cashier, ["tenant:{$ctx['tenantId']}", "branch:{$ctx['branchId']}", 'role:cashier']);
        $this->withHeaders($headers)->postJson('/api/v2/pos/returns', [
            'sale_id' => $sale2Id,
            'refund_method' => 'cash',
            'reason' => 'Kemasan bocor',
            'items' => [['sale_item_id' => $sale2ItemId, 'quantity' => 1, 'condition' => 'damaged']],
        ])->assertStatus(403);

        // Cashier with valid Owner/Supervisor PIN -> 201, damaged item NOT restocked (stock stays 8!), inspection recorded, GL posted
        $retRes = $this->withHeaders($headers)->postJson('/api/v2/pos/returns', [
            'sale_id' => $sale2Id,
            'refund_method' => 'cash',
            'reason' => 'Kemasan bocor',
            'supervisor_pin' => 'Secret123!',
            'items' => [['sale_item_id' => $sale2ItemId, 'quantity' => 1, 'condition' => 'damaged']],
        ])->assertStatus(201);
        $returnId = (int) $retRes->json('data.id');

        $this->assertEquals(8.0, (float) InventoryBalance::withoutGlobalScopes()->where('tenant_id', $ctx['tenantId'])->where('product_variant_id', $variantId)->value('on_hand_qty'));
        $this->assertSame('partially_returned', Sale::withoutGlobalScopes()->where('id', $sale2Id)->value('status'));
        $this->assertTrue(DB::table('sales_return_inspections')->where('tenant_id', $ctx['tenantId'])->where('condition_status', 'damaged')->where('action_taken', 'scrap')->exists());
        $this->assertTrue(JournalEntry::withoutGlobalScopes()->where('tenant_id', $ctx['tenantId'])->where('source_type', 'sales_return')->where('source_id', $returnId)->exists());
    }

    public function test_4_ar_collection_syncs_sales_status_and_ap_settlement_syncs_supplier_invoice(): void
    {
        $ctx = $this->onboardTrialTenant('arap');
        $glService = app(GeneralLedgerService::class);
        $finAccId = $glService->resolveDefaultFinancialAccountId($ctx['tenantId'], true, $ctx['branchId']);

        // 1. AR Collection syncs sales.paid_amount & sales.payment_status (BF-PAY-002)
        $customerId = DB::table('customers')->insertGetId([
            'tenant_id' => $ctx['tenantId'],
            'customer_code' => "CUST-{$ctx['sfx']}",
            'name' => 'Pelanggan Tempo',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $sale = Sale::withoutGlobalScopes()->create([
            'tenant_id' => $ctx['tenantId'],
            'branch_id' => $ctx['branchId'],
            'warehouse_id' => $ctx['warehouseId'],
            'customer_id' => $customerId,
            'user_id' => $ctx['ownerId'],
            'invoice_number' => "INV-AR-{$ctx['sfx']}",
            'sale_date' => now(),
            'order_type' => 'pos',
            'subtotal' => 100000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'additional_charges_amount' => 0,
            'rounding_amount' => 0,
            'grand_total' => 100000,
            'paid_amount' => 0,
            'change_amount' => 0,
            'payment_status' => 'unpaid',
            'status' => 'completed',
        ]);

        $arService = app(AccountsReceivableService::class);
        $receivable = $arService->createFromSale($sale, now()->addDays(14)->toDateString());
        $arService->collectPayment($ctx['tenantId'], $receivable->id, 40000, $ctx['paymentMethodId'], $finAccId, $ctx['ownerId']);
        $sale->refresh();
        $this->assertSame('partially_paid', $sale->payment_status);
        $this->assertEquals(40000.0, (float) $sale->paid_amount);

        $arService->collectPayment($ctx['tenantId'], $receivable->id, 60000, $ctx['paymentMethodId'], $finAccId, $ctx['ownerId']);
        $sale->refresh();
        $this->assertSame('paid', $sale->payment_status);
        $this->assertEquals(100000.0, (float) $sale->paid_amount);

        // 2. AP Settlement syncs supplier_invoices.paid_amount, outstanding_amount & status (BF-PROC-003)
        $supplierId = DB::table('suppliers')->insertGetId([
            'tenant_id' => $ctx['tenantId'],
            'code' => "SUP-{$ctx['sfx']}",
            'name' => 'Supplier Utama',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $supplierInvoiceId = DB::table('supplier_invoices')->insertGetId([
            'tenant_id' => $ctx['tenantId'],
            'branch_id' => $ctx['branchId'],
            'supplier_id' => $supplierId,
            'invoice_number' => "BILL-{$ctx['sfx']}",
            'supplier_invoice_number' => "SINV-{$ctx['sfx']}",
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(14)->toDateString(),
            'subtotal' => 200000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 200000,
            'paid_amount' => 0,
            'outstanding_amount' => 200000,
            'status' => 'unpaid',
            'created_by_user_id' => $ctx['ownerId'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $payable = Payable::withoutGlobalScopes()->create([
            'tenant_id' => $ctx['tenantId'],
            'branch_id' => $ctx['branchId'],
            'supplier_id' => $supplierId,
            'supplier_invoice_id' => $supplierInvoiceId,
            'payable_number' => "AP-{$ctx['sfx']}",
            'source_type' => 'supplier_invoice',
            'source_id' => $supplierInvoiceId,
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(14)->toDateString(),
            'original_amount' => 200000,
            'paid_amount' => 0,
            'remaining_amount' => 200000,
            'status' => 'unpaid',
        ]);

        $apService = app(AccountsPayableService::class);
        $apService->settlePayment($ctx['tenantId'], $payable->id, 200000, $ctx['paymentMethodId'], $finAccId, $ctx['ownerId']);

        $invAfter = DB::table('supplier_invoices')->where('id', $supplierInvoiceId)->first();
        $this->assertSame('paid', $invAfter->status);
        $this->assertEquals(200000.0, (float) $invAfter->paid_amount);
        $this->assertEquals(0.0, (float) $invAfter->outstanding_amount);
    }
}
