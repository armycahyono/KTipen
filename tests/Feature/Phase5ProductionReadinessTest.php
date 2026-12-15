<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Finance\Application\Services\GeneralLedgerService;
use App\Modules\Finance\Application\Services\StandardCoaService;
use App\Modules\Finance\Domain\Models\ChartOfAccount;
use App\Modules\Finance\Domain\Models\FinancialAccount;
use App\Modules\Finance\Domain\Models\JournalEntry;
use App\Modules\Finance\Domain\Models\JournalEntryLine;
use App\Modules\Inventory\Application\Services\InventoryService;
use App\Modules\Sales\Application\Services\PosSalesService;
use App\Modules\Sales\Domain\Models\RestaurantTable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase5ProductionReadinessTest extends TestCase
{
    use DatabaseTransactions;

    private function seedEnvironment(string $tag = 'p5', string $planCode = 'enterprise'): array
    {
        $suffix = substr(md5((string) microtime(true) . Str::random(6)), 0, 6);

        $owner = User::factory()->create([
            'email' => "owner-{$tag}-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Tenant {$tag} {$suffix}",
            'slug' => "tenant-{$tag}-{$suffix}",
            'business_code' => strtoupper($tag) . '-' . strtoupper($suffix),
            'email' => "{$tag}-{$suffix}@example.test",
            'phone' => '0813000099',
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

        $planId = (int) DB::table('subscription_plans')->where('code', $planCode)->value('id');
        if ($planId > 0) {
            DB::table('tenant_subscriptions')->insert([
                'tenant_id' => $tenantId,
                'subscription_plan_id' => $planId,
                'billing_cycle' => 'monthly',
                'status' => 'active',
                'start_date' => now()->subDay(),
                'end_date' => now()->addYear(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $branch1Id = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Cabang 1',
            'branch_code' => "B1-{$suffix}",
            'branch_type' => 'store',
            'status' => 'active',
            'is_main_branch' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branch2Id = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Cabang 2',
            'branch_code' => "B2-{$suffix}",
            'branch_type' => 'store',
            'status' => 'active',
            'is_main_branch' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $warehouseId = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'warehouse_code' => "WH-{$suffix}",
            'name' => 'Gudang Utama',
            'warehouse_type' => 'sales',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('branch_warehouse')->insert([
            'tenant_id' => $tenantId,
            'branch_id' => $branch1Id,
            'warehouse_id' => $warehouseId,
            'is_default' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(StandardCoaService::class)->setupStandardAccounts($tenantId, $branch1Id);
        app(GeneralLedgerService::class)->ensureDefaultAccountMappings($tenantId);

        $unitPcsId = DB::table('units')->insertGetId([
            'tenant_id' => $tenantId,
            'unit_name' => 'Pcs',
            'unit_symbol' => 'PCS',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $unitDusId = DB::table('units')->insertGetId([
            'tenant_id' => $tenantId,
            'unit_name' => 'Dus',
            'unit_symbol' => 'DUS',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $categoryId = DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Umum',
            'slug' => "umum-{$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return compact(
            'owner',
            'tenantId',
            'branch1Id',
            'branch2Id',
            'warehouseId',
            'unitPcsId',
            'unitDusId',
            'categoryId',
            'suffix'
        );
    }

    private function coaBalance(int $tenantId, string $code): float
    {
        $coa = ChartOfAccount::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('account_code', $code)
            ->firstOrFail();

        $debit = (float) JournalEntryLine::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('account_id', $coa->id)
            ->sum('debit');
        $credit = (float) JournalEntryLine::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('account_id', $coa->id)
            ->sum('credit');

        return $coa->normal_balance === 'debit'
            ? round($debit - $credit, 2)
            : round($credit - $debit, 2);
    }

    public function test_multi_unit_pos_sale_cogs_and_void_reconcile_in_base_units(): void
    {
        $env = $this->seedEnvironment('mu');
        $tenantId = $env['tenantId'];

        $productId = DB::table('products')->insertGetId([
            'tenant_id' => $tenantId,
            'product_category_id' => $env['categoryId'],
            'product_code' => "MU-{$env['suffix']}",
            'product_name' => 'Air Mineral',
            'slug' => "air-mineral-{$env['suffix']}",
            'product_type' => 'goods',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $variantId = DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenantId,
            'product_id' => $productId,
            'sku' => "SKU-MU-{$env['suffix']}",
            'variant_name' => '600ml',
            'base_unit_id' => $env['unitPcsId'],
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('product_unit_conversions')->insert([
            'tenant_id' => $tenantId,
            'product_variant_id' => $variantId,
            'unit_id' => $env['unitDusId'],
            'conversion_factor' => 12,
            'is_sales_unit' => true,
            'is_default_sales' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $plId = DB::table('price_lists')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Normal',
            'code' => "STD-{$env['suffix']}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('price_list_items')->insert([
            [
                'tenant_id' => $tenantId,
                'price_list_id' => $plId,
                'product_variant_id' => $variantId,
                'unit_id' => $env['unitPcsId'],
                'min_quantity' => 1,
                'unit_price' => 5000,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenantId,
                'price_list_id' => $plId,
                'product_variant_id' => $variantId,
                'unit_id' => $env['unitDusId'],
                'min_quantity' => 1,
                'unit_price' => 55000,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        // Seed 24 Pcs @ 3.000 = 72.000
        app(InventoryService::class)->recordStockIn(
            tenantId: $tenantId,
            warehouseId: $env['warehouseId'],
            productVariantId: $variantId,
            quantity: 24,
            unitCost: 3000,
            transactionType: 'opening_stock',
            referenceType: 'products',
            referenceId: $productId,
            userId: $env['owner']->id
        );
        app(GeneralLedgerService::class)->postOpeningInventoryJournal(
            tenantId: $tenantId,
            totalValue: 72000,
            sourceType: 'opening_stock_product',
            sourceId: $productId,
            branchId: $env['branch1Id'],
            userId: $env['owner']->id
        );

        $cashAcc = FinancialAccount::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('account_type', 'cash')
            ->firstOrFail();
        $cashPmId = DB::table('payment_methods')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => "CASH-{$env['suffix']}",
            'name' => 'Tunai',
            'type' => 'cash',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $regId = DB::table('cash_registers')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $env['branch1Id'],
            'code' => "REG-{$env['suffix']}",
            'name' => 'Kasir 1',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('cashier_shifts')->insert([
            'tenant_id' => $tenantId,
            'branch_id' => $env['branch1Id'],
            'cash_register_id' => $regId,
            'user_id' => $env['owner']->id,
            'shift_number' => "SHF-{$env['suffix']}",
            'opening_cash' => 100000,
            'status' => 'open',
            'opened_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Sell 1 Dus (12 Pcs * 3.000 = 36.000 COGS) via POS checkout
        $this->actingAs($env['owner'], 'sanctum');
        $checkoutRes = $this->withHeaders(['X-Tenant-ID' => $tenantId])
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $env['branch1Id'],
                'warehouse_id' => $env['warehouseId'],
                'items' => [[
                    'product_variant_id' => $variantId,
                    'unit_id' => $env['unitDusId'],
                    'quantity' => 1,
                ]],
                'payments' => [[
                    'payment_method_id' => $cashPmId,
                    'tender_amount' => 55000,
                    'financial_account_id' => $cashAcc->id,
                ]],
            ]);
        $this->assertSame(201, $checkoutRes->status(), $checkoutRes->getContent());
        $saleId = (int) $checkoutRes->json('data.id');

        // COGS must be 36.000 (12 Pcs * 3.000), NOT 3.000 (1 Dus * 3.000)
        $this->assertEquals(36000.0, $this->coaBalance($tenantId, '5-1100'));
        $this->assertEquals(36000.0, $this->coaBalance($tenantId, '1-1400'));
        $this->assertEquals(12.0, (float) DB::table('inventory_balances')
            ->where('tenant_id', $tenantId)
            ->where('product_variant_id', $variantId)
            ->value('on_hand_qty'));

        // Void sale must restore 12 Pcs back to 24 Pcs and Inventory Asset back to 72.000
        app(PosSalesService::class)->voidSale($tenantId, $saleId, $env['owner']->id, 'Salah unit');
        $this->assertEquals(24.0, (float) DB::table('inventory_balances')
            ->where('tenant_id', $tenantId)
            ->where('product_variant_id', $variantId)
            ->value('on_hand_qty'));
        $this->assertEquals(72000.0, $this->coaBalance($tenantId, '1-1400'));
        $this->assertEquals(0.0, $this->coaBalance($tenantId, '5-1100'));
    }

    public function test_opening_stock_on_product_creation_posts_gl_matching_inventory_cost_balance(): void
    {
        $env = $this->seedEnvironment('open');
        $this->actingAs($env['owner'], 'sanctum');

        $res = $this->withHeaders(['X-Tenant-ID' => $env['tenantId']])
            ->postJson('/api/v2/catalog/products', [
                'product_name' => 'Beras Premium 5Kg',
                'product_code' => "BRS-{$env['suffix']}",
                'sku' => "BRS-SKU-{$env['suffix']}",
                'base_unit_id' => $env['unitPcsId'],
                'product_category_id' => $env['categoryId'],
                'selling_price' => 75000,
                'cost_price' => 60000,
                'initial_stock' => 10,
                'warehouse_id' => $env['warehouseId'],
            ]);
        $this->assertSame(201, $res->status(), $res->getContent());

        $subledgerValue = (float) DB::table('inventory_cost_balances')
            ->where('tenant_id', $env['tenantId'])
            ->sum('total_value');
        $glInventory = $this->coaBalance($env['tenantId'], '1-1400');

        $this->assertEquals(600000.0, $subledgerValue);
        $this->assertEquals($subledgerValue, $glInventory);
    }

    public function test_suspended_subscription_blocks_core_and_addon_features_and_quotas_are_enforced(): void
    {
        $env = $this->seedEnvironment('sub', 'starter');
        $tenantId = $env['tenantId'];
        $this->actingAs($env['owner'], 'sanctum');

        // 1. Expire subscription past grace period -> suspended
        DB::table('tenant_subscriptions')
            ->where('tenant_id', $tenantId)
            ->update([
                'status' => 'expired',
                'end_date' => now()->subDays(30),
            ]);

        // Even core feature (crm.customers) must be blocked with 403 FEATURE_EXPIRED when suspended
        $suspendedRes = $this->withHeaders(['X-Tenant-ID' => $tenantId])
            ->getJson('/api/v2/crm/customers');
        $suspendedRes->assertStatus(403);
        $suspendedRes->assertJsonPath('error_code', 'FEATURE_EXPIRED');

        // 2. Reactivate starter subscription and test max_transactions quota enforcement on POS checkout
        DB::table('tenant_subscriptions')
            ->where('tenant_id', $tenantId)
            ->update([
                'status' => 'active',
                'end_date' => now()->addDays(30),
            ]);

        // Seed quota_adjustment override so max_transactions = 1 & max_products = 1
        DB::table('tenant_entitlement_overrides')->insert([
            [
                'tenant_id' => $tenantId,
                'override_type' => 'quota_adjustment',
                'target_key' => 'max_transactions',
                'value' => 1,
                'reason' => 'Test quota tx',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenantId,
                'override_type' => 'quota_adjustment',
                'target_key' => 'max_products',
                'value' => 1,
                'reason' => 'Test quota prod',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        app(\App\Modules\SaaS\Application\Services\CapacityMeteringService::class)->consumeTransactionQuota($tenantId, 1);

        // Seed 1 completed sale in current month
        $saleId = DB::table('sales')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $env['branch1Id'],
            'warehouse_id' => $env['warehouseId'],
            'user_id' => $env['owner']->id,
            'invoice_number' => "INV-Q-{$env['suffix']}",
            'sale_date' => now(),
            'order_type' => 'pos',
            'subtotal' => 10000,
            'grand_total' => 10000,
            'paid_amount' => 10000,
            'payment_status' => 'paid',
            'status' => 'completed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->assertGreaterThan(0, $saleId);

        $checkoutRes = $this->withHeaders(['X-Tenant-ID' => $tenantId])
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $env['branch1Id'],
                'warehouse_id' => $env['warehouseId'],
                'items' => [['product_variant_id' => 1, 'quantity' => 1]],
                'payments' => [['payment_method_id' => 1, 'tender_amount' => 10000]],
            ]);
        $this->assertSame(403, $checkoutRes->status(), $checkoutRes->getContent());
        $checkoutRes->assertJsonPath('error_code', 'ERR_QUOTA_TRANSACTION_EXCEEDED');

        // 3. Test max_products quota enforcement in CSV import
        $currentMaxProd = (int) (app(\App\Modules\SaaS\Application\Services\TenantEntitlementService::class)->getEffectiveEntitlements($tenantId)['quotas']['max_products'] ?? 0);
        if ($currentMaxProd > 1) {
            DB::table('tenant_entitlement_overrides')->insert([
                'tenant_id' => $tenantId,
                'override_type' => 'quota_adjustment',
                'target_key' => 'max_products',
                'value' => 1 - $currentMaxProd,
                'reason' => 'Cap max_products to 1 for test',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $csv = "product_code,product_name,category_name,sku,barcode,unit_name,selling_price,cost_price,opening_stock,is_active\n"
            . "Q1,Produk Satu,Umum,QSKU1,8991111,Pcs,10000,5000,0,1\n"
            . "Q2,Produk Dua,Umum,QSKU2,8991112,Pcs,10000,5000,0,1\n";
        $file = UploadedFile::fake()->createWithContent('quota.csv', $csv);
        $impRes = $this->withHeaders(['X-Tenant-ID' => $tenantId])
            ->post('/api/v2/catalog/import-export/products/execute', [
                'file' => $file,
                'duplicate_mode' => 'skip',
            ]);
        $impRes->assertStatus(422);
        $this->assertLessThanOrEqual(
            1,
            DB::table('products')->where('tenant_id', $tenantId)->count()
        );
    }

    public function test_security_branch_isolation_role_guards_and_offline_deduplication(): void
    {
        $env = $this->seedEnvironment('sec');
        $tenantId = $env['tenantId'];

        // Create cashier user restricted ONLY to Branch 1
        $cashier = User::factory()->create([
            'email' => "cashier-{$env['suffix']}@example.test",
            'role' => 'cashier',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $cashier->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $cashierRoleId = (int) DB::table('roles')->where('tenant_id', $tenantId)->where('name', 'cashier')->value('id');
        if ($cashierRoleId === 0) {
            $cashierRoleId = DB::table('roles')->insertGetId([
                'tenant_id' => $tenantId,
                'name' => 'cashier',
                'is_system' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        DB::table('user_role_assignments')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $cashier->id,
            'role_id' => $cashierRoleId,
            'branch_id' => $env['branch1Id'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_branch_access')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $cashier->id,
            'branch_id' => $env['branch1Id'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $tableB2 = RestaurantTable::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'branch_id' => $env['branch2Id'],
            'table_number' => 'B2-01',
            'section' => 'VIP',
            'capacity' => 4,
            'status' => 'available',
        ]);

        $this->actingAs($cashier, 'sanctum');

        // 1. RestaurantTableController blocks branch 2 access
        $this->withHeaders(['X-Tenant-ID' => $tenantId])
            ->getJson("/api/v2/pos/tables?branch_id={$env['branch2Id']}")
            ->assertStatus(403);

        $this->withHeaders(['X-Tenant-ID' => $tenantId])
            ->postJson('/api/v2/pos/tables/status', [
                'table_id' => $tableB2->id,
                'status' => 'occupied',
            ])
            ->assertStatus(403);

        // 2. CRM destructive/settings routes block cashier
        $this->withHeaders(['X-Tenant-ID' => $tenantId])
            ->putJson('/api/v2/crm/settings', ['defaultCreditLimit' => 999999])
            ->assertStatus(403);

        $this->withHeaders(['X-Tenant-ID' => $tenantId])
            ->deleteJson('/api/v2/crm/customers/1')
            ->assertStatus(403);

        // 3. AccountingController blocks branch-restricted user from requesting branch_id=all or branch 2
        $this->withHeaders(['X-Tenant-ID' => $tenantId])
            ->getJson("/api/v2/finance/reports/profit-and-loss?branch_id={$env['branch2Id']}")
            ->assertStatus(403);

        // 4. Offline sync batch deduplicates by offline_sale_uuid
        $productId = DB::table('products')->insertGetId([
            'tenant_id' => $tenantId,
            'product_category_id' => $env['categoryId'],
            'product_code' => "OFF-{$env['suffix']}",
            'product_name' => 'Produk Offline',
            'slug' => "produk-offline-{$env['suffix']}",
            'product_type' => 'goods',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $variantId = DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenantId,
            'product_id' => $productId,
            'sku' => "SKU-OFF-{$env['suffix']}",
            'variant_name' => 'Std',
            'base_unit_id' => $env['unitPcsId'],
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $plId = DB::table('price_lists')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Normal',
            'code' => "OFFPL-{$env['suffix']}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('price_list_items')->insert([
            'tenant_id' => $tenantId,
            'price_list_id' => $plId,
            'product_variant_id' => $variantId,
            'unit_id' => $env['unitPcsId'],
            'min_quantity' => 1,
            'unit_price' => 15000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('inventory_balances')->insert([
            'tenant_id' => $tenantId,
            'warehouse_id' => $env['warehouseId'],
            'product_variant_id' => $variantId,
            'on_hand_qty' => 20,
            'reserved_qty' => 0,
            'updated_at' => now(),
        ]);
        $cashAcc = FinancialAccount::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('account_type', 'cash')
            ->firstOrFail();
        $cashPmId = DB::table('payment_methods')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => "CASH-OFF-{$env['suffix']}",
            'name' => 'Tunai',
            'type' => 'cash',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $regId = DB::table('cash_registers')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $env['branch1Id'],
            'code' => "REGOFF-{$env['suffix']}",
            'name' => 'Kasir Offline',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('cashier_shifts')->insert([
            'tenant_id' => $tenantId,
            'branch_id' => $env['branch1Id'],
            'cash_register_id' => $regId,
            'user_id' => $cashier->id,
            'shift_number' => "SHFOFF-{$env['suffix']}",
            'opening_cash' => 50000,
            'status' => 'open',
            'opened_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('user_warehouse_access')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $cashier->id,
            'warehouse_id' => $env['warehouseId'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('pos_terminals')->insert([
            'tenant_id' => $tenantId,
            'branch_id' => $env['branch1Id'],
            'terminal_code' => "TERM-{$env['suffix']}",
            'terminal_name' => 'Terminal Offline',
            'device_identifier' => "DEV-{$env['suffix']}",
            'status' => 'active',
            'registered_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $offlineUuid = (string) Str::uuid();
        $batchPayload = [
            'batch_id' => 'batch_' . $env['suffix'],
            'transactions' => [[
                'offline_sale_uuid' => $offlineUuid,
                'branch_id' => $env['branch1Id'],
                'warehouse_id' => $env['warehouseId'],
                'items' => [['product_variant_id' => $variantId, 'unit_id' => $env['unitPcsId'], 'quantity' => 2]],
                'payments' => [['payment_method_id' => $cashPmId, 'tender_amount' => 30000, 'financial_account_id' => $cashAcc->id]],
            ]],
        ];

        $sync1 = $this->withHeaders(['X-Tenant-ID' => $tenantId])
            ->postJson('/api/v2/pos/sync/batch', $batchPayload);
        $this->assertSame(200, $sync1->status(), $sync1->getContent());

        // Resending same offline_sale_uuid in a second batch must NOT create a second sale
        $batchPayload['batch_id'] = 'batch2_' . $env['suffix'];
        $this->withHeaders(['X-Tenant-ID' => $tenantId])
            ->postJson('/api/v2/pos/sync/batch', $batchPayload)
            ->assertStatus(200);

        $this->assertEquals(
            1,
            DB::table('sales')->where('tenant_id', $tenantId)->where('offline_sale_uuid', $offlineUuid)->count()
        );
        $this->assertEquals(
            18.0,
            (float) DB::table('inventory_balances')->where('tenant_id', $tenantId)->where('product_variant_id', $variantId)->value('on_hand_qty')
        );
    }
}
