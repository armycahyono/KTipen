<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Application\Services\PricingEngineService;
use App\Modules\SaaS\Domain\Models\Feature;
use App\Modules\SaaS\Domain\Models\SubscriptionPlan;
use App\Modules\SaaS\Domain\Models\TenantEntitlementOverride;
use App\Modules\Tax\Application\Services\TransactionCalculationPipeline;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GranularFeatureEnforcementTest extends TestCase
{
    use DatabaseTransactions;

    private function createTenantWithCatalog(string $planCode): array
    {
        $slug = 'gran-' . Str::lower(Str::random(8));
        $tenantId = (int) DB::table('tenants')->insertGetId([
            'name' => 'Tenant ' . $slug,
            'slug' => $slug,
            'business_code' => 'BC' . strtoupper(Str::random(6)),
            'email' => $slug . '@example.test',
            'phone' => '081200000000',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $plan = SubscriptionPlan::where('code', $planCode)->firstOrFail();
        DB::table('tenant_subscriptions')->insert([
            'tenant_id' => $tenantId,
            'subscription_plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
            'status' => 'active',
            'start_date' => now()->subDay(),
            'end_date' => now()->addDays(29),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $owner = User::create([
            'name' => 'Owner ' . $slug,
            'email' => 'owner-' . $slug . '@example.test',
            'phone' => '081200000001',
            'role' => 'owner',
            'status' => 'active',
            'password' => Hash::make('secret123'),
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $owner->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branchId = (int) DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'BR-1',
            'name' => 'Cabang Utama',
            'branch_type' => 'store',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $warehouseId = (int) DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'warehouse_code' => 'WH-1',
            'name' => 'Gudang Utama',
            'warehouse_type' => 'storage',
            'is_default' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('branch_warehouse')->insert([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'warehouse_id' => $warehouseId,
            'is_default' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $pcsId = (int) DB::table('units')->insertGetId([
            'tenant_id' => $tenantId,
            'unit_name' => 'Pieces',
            'unit_symbol' => 'PCS',
            'decimal_places' => 0,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $boxId = (int) DB::table('units')->insertGetId([
            'tenant_id' => $tenantId,
            'unit_name' => 'Box',
            'unit_symbol' => 'BOX',
            'decimal_places' => 0,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $catId = (int) DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Umum',
            'slug' => 'umum-' . Str::lower(Str::random(5)),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $prodId = (int) DB::table('products')->insertGetId([
            'tenant_id' => $tenantId,
            'product_category_id' => $catId,
            'product_code' => 'PRD-1',
            'product_name' => 'Air Mineral',
            'slug' => 'air-' . Str::lower(Str::random(5)),
            'product_type' => 'goods',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $variantId = (int) DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenantId,
            'product_id' => $prodId,
            'sku' => 'SKU-' . Str::upper(Str::random(6)),
            'variant_name' => '600ml',
            'base_unit_id' => $pcsId,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('inventory_balances')->insert([
            'tenant_id' => $tenantId,
            'warehouse_id' => $warehouseId,
            'product_variant_id' => $variantId,
            'on_hand_qty' => 50,
            'reserved_qty' => 0,
            'available_qty' => 50,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $plId = (int) DB::table('price_lists')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => 'PL-RETAIL',
            'name' => 'Retail',
            'currency' => 'IDR',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Base price (PCS, min_qty 1) = 5000; Tiered price (PCS, min_qty 10) = 4000; Alt unit (BOX, min_qty 1) = 45000
        DB::table('price_list_items')->insert([
            ['tenant_id' => $tenantId, 'price_list_id' => $plId, 'product_variant_id' => $variantId, 'unit_id' => $pcsId, 'min_quantity' => 1, 'unit_price' => 5000, 'created_at' => now(), 'updated_at' => now()],
            ['tenant_id' => $tenantId, 'price_list_id' => $plId, 'product_variant_id' => $variantId, 'unit_id' => $pcsId, 'min_quantity' => 10, 'unit_price' => 4000, 'created_at' => now(), 'updated_at' => now()],
            ['tenant_id' => $tenantId, 'price_list_id' => $plId, 'product_variant_id' => $variantId, 'unit_id' => $boxId, 'min_quantity' => 1, 'unit_price' => 45000, 'created_at' => now(), 'updated_at' => now()],
        ]);

        return compact('tenantId', 'owner', 'branchId', 'warehouseId', 'pcsId', 'boxId', 'variantId', 'plId');
    }

    public function test_multi_unit_and_tiered_pricing_granular_enforcement(): void
    {
        $starter = $this->createTenantWithCatalog('FREE');
        $pro = $this->createTenantWithCatalog('STARTER');
        foreach (['catalog.multi_unit', 'catalog.tiered_pricing'] as $fk) {
            $feat = Feature::where('feature_key', $fk)->firstOrFail();
            TenantEntitlementOverride::create([
                'tenant_id' => $pro['tenantId'],
                'override_type' => TenantEntitlementOverride::TYPE_FEATURE_GRANT,
                'target_key' => $fk,
                'feature_id' => $feat->id,
                'reason' => 'Test mid-tier feature',
                'is_active' => true,
            ]);
        }

        // A1 & B1. STARTER gets base unit & base price (min_qty=1 -> 5000 even when qty=10)
        $pricing = app(PricingEngineService::class);
        $sRes = $pricing->resolvePrice($starter['tenantId'], $starter['variantId'], 10.0, $starter['pcsId']);
        $this->assertEquals(5000.0, $sRes['unit_price']);

        // A2. STARTER rejected when requesting alternative unit (BOX) via API
        Sanctum::actingAs($starter['owner'], ['*']);
        $this->postJson('/api/v2/catalog/pricing/resolve', [
            'product_variant_id' => $starter['variantId'],
            'unit_id' => $starter['boxId'],
            'quantity' => 1,
        ])->assertStatus(403)->assertJsonPath('error_code', 'FEATURE_NOT_AVAILABLE');

        // A4. POS checkout rejects multi-unit payload on STARTER without deducting stock or creating invoice
        $pmId = (int) DB::table('payment_methods')->insertGetId([
            'tenant_id' => $starter['tenantId'],
            'code' => 'CASH',
            'name' => 'Tunai',
            'is_cash' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $regId = (int) DB::table('cash_registers')->insertGetId([
            'tenant_id' => $starter['tenantId'],
            'branch_id' => $starter['branchId'],
            'code' => 'REG-01',
            'name' => 'Kasir 1',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $shiftId = (int) DB::table('cashier_shifts')->insertGetId([
            'tenant_id' => $starter['tenantId'],
            'branch_id' => $starter['branchId'],
            'cash_register_id' => $regId,
            'shift_number' => 'SHF-' . strtoupper(Str::random(6)),
            'user_id' => $starter['owner']->id,
            'opening_cash' => 100000,
            'status' => 'open',
            'opened_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson('/api/v2/pos/checkout', [
            'branch_id' => $starter['branchId'],
            'warehouse_id' => $starter['warehouseId'],
            'cashier_shift_id' => $shiftId,
            'items' => [[
                'product_variant_id' => $starter['variantId'],
                'unit_id' => $starter['boxId'],
                'quantity' => 1,
                'unit_price' => 45000,
            ]],
            'payments' => [[
                'payment_method_id' => $pmId,
                'tender_amount' => 45000,
            ]],
        ])->assertStatus(403)->assertJsonPath('error_code', 'FEATURE_NOT_AVAILABLE');

        $this->assertSame(0, DB::table('sales')->where('tenant_id', $starter['tenantId'])->count());
        $this->assertEquals(50.0, (float) DB::table('inventory_balances')->where('tenant_id', $starter['tenantId'])->value('on_hand_qty'));

        // A3 & B4. PRO gets both alternative unit (BOX -> 45000) and tiered pricing (qty 10 -> 4000)
        $pBox = $pricing->resolvePrice($pro['tenantId'], $pro['variantId'], 1.0, $pro['boxId']);
        $this->assertEquals(45000.0, $pBox['unit_price']);

        $pTier = $pricing->resolvePrice($pro['tenantId'], $pro['variantId'], 10.0, $pro['pcsId']);
        $this->assertEquals(4000.0, $pTier['unit_price']);
    }

    public function test_cash_rounding_and_multi_tax_rules_enforcement(): void
    {
        $starter = $this->createTenantWithCatalog('FREE');
        $biz = $this->createTenantWithCatalog('BUSINESS');

        // C1 & C2. Revoke tax.cash_rounding -> cannot enable rounding_mode > 0, but rounding_mode = 0 succeeds
        $roundingFeature = Feature::where('feature_key', 'tax.cash_rounding')->firstOrFail();
        TenantEntitlementOverride::create([
            'tenant_id' => $starter['tenantId'],
            'override_type' => TenantEntitlementOverride::TYPE_FEATURE_REVOKE,
            'target_key' => 'tax.cash_rounding',
            'feature_id' => $roundingFeature->id,
            'reason' => 'Revoke rounding',
            'is_active' => true,
        ]);

        Sanctum::actingAs($starter['owner'], ['*']);
        $this->putJson('/api/v2/saas/store-settings/tax', [
            'tax_enabled' => true,
            'tax_name' => 'PPN',
            'tax_rate' => 11,
            'tax_inclusive' => false,
            'rounding_mode' => 500,
        ])->assertStatus(403)->assertJsonPath('error_code', 'FEATURE_NOT_AVAILABLE');

        $this->putJson('/api/v2/saas/store-settings/tax', [
            'tax_enabled' => true,
            'tax_name' => 'PPN',
            'tax_rate' => 11,
            'tax_inclusive' => false,
            'rounding_mode' => 0,
        ])->assertStatus(200);

        // C3 & C5. Even if store_tax_settings has rounding_mode = 500, pipeline ignores rounding when revoked
        DB::table('tenant_settings')->where('tenant_id', $starter['tenantId'])->where('setting_key', 'store_tax_settings')
            ->update(['setting_value' => json_encode(['tax_enabled' => false, 'tax_rate' => 0, 'tax_inclusive' => false, 'rounding_mode' => 500])]);

        $pipeline = app(TransactionCalculationPipeline::class);
        $calcRevoked = $pipeline->calculate($starter['tenantId'], [
            ['product_variant_id' => $starter['variantId'], 'quantity' => 1, 'unit_price' => 1230],
        ]);
        $this->assertEquals(0.0, $calcRevoked['rounding_amount']);
        $this->assertEquals(1230.0, $calcRevoked['grand_total']);

        // C4. BUSINESS has tax.cash_rounding -> rounding_mode 500 applies (+270 -> 1500)
        DB::table('tenant_settings')->insert([
            'tenant_id' => $biz['tenantId'],
            'setting_key' => 'store_tax_settings',
            'setting_value' => json_encode(['tax_enabled' => false, 'tax_rate' => 0, 'tax_inclusive' => false, 'rounding_mode' => 500]),
            'setting_type' => 'json',
            'is_encrypted' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $calcBiz = $pipeline->calculate($biz['tenantId'], [
            ['product_variant_id' => $biz['variantId'], 'quantity' => 1, 'unit_price' => 1260],
        ]);
        $this->assertEquals(240.0, $calcBiz['rounding_amount']);
        $this->assertEquals(1500.0, $calcBiz['grand_total']);

        // D1 & D2 & D3. Multi-tax rules: branch-specific TaxRule ignored for STARTER, applied for BUSINESS
        $taxCatS = (int) DB::table('tax_categories')->insertGetId(['tenant_id' => $starter['tenantId'], 'code' => 'LOCAL', 'name' => 'Pajak Daerah', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $rateS = (int) DB::table('tax_rates')->insertGetId(['tenant_id' => $starter['tenantId'], 'tax_category_id' => $taxCatS, 'name' => 'PB1', 'rate' => 10, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('tax_rules')->insert(['tenant_id' => $starter['tenantId'], 'branch_id' => $starter['branchId'], 'name' => 'Rule PB1', 'tax_rate_id' => $rateS, 'priority' => 99, 'is_inclusive' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('tenant_settings')->where('tenant_id', $starter['tenantId'])->where('setting_key', 'store_tax_settings')->delete();

        $sTaxRes = $pipeline->calculate($starter['tenantId'], [
            ['product_variant_id' => $starter['variantId'], 'quantity' => 1, 'unit_price' => 10000],
        ], branchId: $starter['branchId']);
        $this->assertEquals(0.0, $sTaxRes['tax_total']);

        $taxCatB = (int) DB::table('tax_categories')->insertGetId(['tenant_id' => $biz['tenantId'], 'code' => 'LOCAL', 'name' => 'Pajak Daerah', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $rateB = (int) DB::table('tax_rates')->insertGetId(['tenant_id' => $biz['tenantId'], 'tax_category_id' => $taxCatB, 'name' => 'PB1', 'rate' => 10, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('tax_rules')->insert(['tenant_id' => $biz['tenantId'], 'branch_id' => $biz['branchId'], 'name' => 'Rule PB1', 'tax_rate_id' => $rateB, 'priority' => 99, 'is_inclusive' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('tenant_settings')->where('tenant_id', $biz['tenantId'])->where('setting_key', 'store_tax_settings')->delete();

        $bTaxRes = $pipeline->calculate($biz['tenantId'], [
            ['product_variant_id' => $biz['variantId'], 'quantity' => 1, 'unit_price' => 10000],
        ], branchId: $biz['branchId']);
        $this->assertEquals(1000.0, $bTaxRes['tax_total']);
    }

    public function test_inventory_reports_and_export_granular_enforcement(): void
    {
        $starter = $this->createTenantWithCatalog('FREE');
        $pro = $this->createTenantWithCatalog('STARTER');
        $biz = $this->createTenantWithCatalog('BUSINESS');
        foreach (['reporting.inventory_reports', 'reporting.csv_export'] as $fk) {
            $feat = Feature::where('feature_key', $fk)->firstOrFail();
            TenantEntitlementOverride::create([
                'tenant_id' => $pro['tenantId'],
                'override_type' => TenantEntitlementOverride::TYPE_FEATURE_GRANT,
                'target_key' => $fk,
                'feature_id' => $feat->id,
                'reason' => 'Test mid-tier feature',
                'is_active' => true,
            ]);
        }

        // E1, E2, E6. STARTER blocked from inventory_valuation, stock_card, turnover, critical, opname, transfers; sales_summary allowed
        Sanctum::actingAs($starter['owner'], ['*']);
        $this->getJson('/api/v2/reporting/center?report=sales_summary')->assertStatus(200);
        foreach (['inventory_valuation', 'inventory_stock_card', 'inventory_turnover', 'inventory_critical', 'inventory_opname', 'inventory_transfers'] as $rep) {
            $this->getJson("/api/v2/reporting/center?report={$rep}")
                ->assertStatus(403)
                ->assertJsonPath('error_code', 'FEATURE_NOT_AVAILABLE');
        }

        // E3, E4, E7. PRO can view inventory_valuation (has reporting.inventory_reports), still blocked on inventory_opname
        Sanctum::actingAs($pro['owner'], ['*']);
        $this->getJson('/api/v2/reporting/center?report=inventory_valuation')->assertStatus(200);
        $this->getJson('/api/v2/reporting/center?report=inventory_opname')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'FEATURE_NOT_AVAILABLE');

        // E7. If reporting.inventory_reports is revoked, /export/stream?type=inventory is blocked even though reporting.csv_export is active
        $invRepFeature = Feature::where('feature_key', 'reporting.inventory_reports')->firstOrFail();
        TenantEntitlementOverride::create([
            'tenant_id' => $pro['tenantId'],
            'override_type' => TenantEntitlementOverride::TYPE_FEATURE_REVOKE,
            'target_key' => 'reporting.inventory_reports',
            'feature_id' => $invRepFeature->id,
            'reason' => 'Revoke inv report',
            'is_active' => true,
        ]);
        $this->get('/api/v2/reporting/export/stream?type=inventory')->assertStatus(403);

        // E4 & E5. BUSINESS can access inventory_opname and inventory_transfers
        Sanctum::actingAs($biz['owner'], ['*']);
        $this->getJson('/api/v2/reporting/center?report=inventory_opname')->assertStatus(200);
        $this->getJson('/api/v2/reporting/center?report=inventory_transfers')->assertStatus(200);
    }

    public function test_customer_specific_branch_pricing_and_executive_summary_export_gaps_closed(): void
    {
        $starter = $this->createTenantWithCatalog('FREE');
        $pro = $this->createTenantWithCatalog('STARTER');
        $biz = $this->createTenantWithCatalog('BUSINESS');
        foreach (['catalog.tiered_pricing', 'reporting.csv_export'] as $fk) {
            $feat = Feature::where('feature_key', $fk)->firstOrFail();
            TenantEntitlementOverride::create([
                'tenant_id' => $pro['tenantId'],
                'override_type' => TenantEntitlementOverride::TYPE_FEATURE_GRANT,
                'target_key' => $fk,
                'feature_id' => $feat->id,
                'reason' => 'Test mid-tier feature',
                'is_active' => true,
            ]);
        }

        $pricing = app(PricingEngineService::class);

        // Setup customer-specific price (3500) & branch-specific price (6500) for STARTER and PRO/BUSINESS
        foreach ([$starter, $pro, $biz] as $ctx) {
            $custId = (int) DB::table('customers')->insertGetId([
                'tenant_id' => $ctx['tenantId'],
                'customer_code' => 'CUST-' . strtoupper(Str::random(5)),
                'name' => 'Pelanggan VIP',
                'phone' => '081299999999',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $plCust = (int) DB::table('price_lists')->insertGetId([
                'tenant_id' => $ctx['tenantId'],
                'code' => 'PL-VIP',
                'name' => 'VIP',
                'currency' => 'IDR',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('price_list_assignments')->insert([
                'tenant_id' => $ctx['tenantId'],
                'price_list_id' => $plCust,
                'customer_id' => $custId,
                'priority' => 90,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('price_list_items')->insert([
                'tenant_id' => $ctx['tenantId'],
                'price_list_id' => $plCust,
                'product_variant_id' => $ctx['variantId'],
                'unit_id' => $ctx['pcsId'],
                'min_quantity' => 1,
                'unit_price' => 3500,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $plBranch = (int) DB::table('price_lists')->insertGetId([
                'tenant_id' => $ctx['tenantId'],
                'code' => 'PL-BR',
                'name' => 'Cabang Khusus',
                'currency' => 'IDR',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('price_list_assignments')->insert([
                'tenant_id' => $ctx['tenantId'],
                'price_list_id' => $plBranch,
                'branch_id' => $ctx['branchId'],
                'priority' => 50,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('price_list_items')->insert([
                'tenant_id' => $ctx['tenantId'],
                'price_list_id' => $plBranch,
                'product_variant_id' => $ctx['variantId'],
                'unit_id' => $ctx['pcsId'],
                'min_quantity' => 1,
                'unit_price' => 6500,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $ctxCustomerIds[$ctx['tenantId']] = $custId;
        }

        // 1 & 3. STARTER (no tiered_pricing, no branch_pricing) gets base price (5000)
        $sCustPrice = $pricing->resolvePrice($starter['tenantId'], $starter['variantId'], 1.0, $starter['pcsId'], $starter['branchId'], $ctxCustomerIds[$starter['tenantId']]);
        $this->assertEquals(5000.0, $sCustPrice['unit_price']);

        // 2 & 3. PRO (has tiered_pricing, NO branch_pricing) gets customer-specific price (3500), and without customer gets base (5000), not branch (6500)
        $pCustPrice = $pricing->resolvePrice($pro['tenantId'], $pro['variantId'], 1.0, $pro['pcsId'], $pro['branchId'], $ctxCustomerIds[$pro['tenantId']]);
        $this->assertEquals(3500.0, $pCustPrice['unit_price']);
        $pBranchPrice = $pricing->resolvePrice($pro['tenantId'], $pro['variantId'], 1.0, $pro['pcsId'], $pro['branchId']);
        $this->assertEquals(5000.0, $pBranchPrice['unit_price']);

        // 4. BUSINESS (has branch_pricing) gets branch-specific price (6500)
        $bBranchPrice = $pricing->resolvePrice($biz['tenantId'], $biz['variantId'], 1.0, $biz['pcsId'], $biz['branchId']);
        $this->assertEquals(6500.0, $bBranchPrice['unit_price']);

        // 5 & 7. PRO (has csv_export, NO executive_bi) is rejected for executive_summary export, allowed for sales export
        Sanctum::actingAs($pro['owner'], ['*']);
        $this->getJson('/api/v2/reporting/export/stream?type=executive_summary')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'FEATURE_NOT_AVAILABLE');
        $this->get('/api/v2/reporting/export/stream?type=sales')->assertStatus(200);

        // 6. BUSINESS (has executive_bi + csv_export) can export executive_summary
        Sanctum::actingAs($biz['owner'], ['*']);
        $this->get('/api/v2/reporting/export/stream?type=executive_summary')->assertStatus(200);
    }
}
