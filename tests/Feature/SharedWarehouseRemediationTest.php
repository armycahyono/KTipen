<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SharedWarehouseRemediationTest extends TestCase
{
    use DatabaseTransactions;

    private function seedEnvironment(): array
    {
        $suffix = substr((string) uniqid('', true), -6);

        $owner = User::factory()->create([
            'email' => "owner-rem-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);
        $superAdmin = User::factory()->create([
            'email' => "sa-rem-{$suffix}@example.test",
            'role' => 'super_admin',
            'status' => 'active',
        ]);
        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko Rem {$suffix}",
            'slug' => "toko-rem-{$suffix}",
            'business_code' => 'REM-' . strtoupper($suffix),
            'email' => "rem-{$suffix}@example.test",
            'phone' => '0811111111',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'owner_user_id' => $owner->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('tenant_users')->insert([
            [
                'tenant_id' => $tenantId,
                'user_id' => $owner->id,
                'membership_status' => 'active',
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenantId,
                'user_id' => $superAdmin->id,
                'membership_status' => 'active',
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        $entPlanId = DB::table('subscription_plans')->where('code', 'ENTERPRISE')->value('id');
        if ($entPlanId) {
            DB::table('tenant_subscriptions')->insert([
                'tenant_id' => $tenantId,
                'subscription_plan_id' => $entPlanId,
                'start_date' => now(),
                'end_date' => now()->addYear(),
                'billing_cycle' => 'yearly',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $branchA = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'REMA-' . strtoupper($suffix),
            'name' => 'Cabang A Rem',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $branchB = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'REMB-' . strtoupper($suffix),
            'name' => 'Cabang B Rem',
            'is_main_branch' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Shared warehouse (branch_id = NULL, mapped to A and B) + Exclusive B (branch_id = NULL, mapped to B)
        $whShared = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => null,
            'warehouse_code' => 'WHRS-' . strtoupper($suffix),
            'name' => 'Gudang Bersama Rem',
            'warehouse_type' => 'storage',
            'is_default' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $whOnlyB = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => null,
            'warehouse_code' => 'WHRB-' . strtoupper($suffix),
            'name' => 'Gudang Eksklusif B Rem',
            'warehouse_type' => 'sales',
            'is_default' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('branch_warehouse')->insert([
            [
                'tenant_id' => $tenantId,
                'branch_id' => $branchA,
                'warehouse_id' => $whShared,
                'is_default' => true,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenantId,
                'branch_id' => $branchB,
                'warehouse_id' => $whShared,
                'is_default' => true,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenantId,
                'branch_id' => $branchB,
                'warehouse_id' => $whOnlyB,
                'is_default' => false,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        // User A: Branch A + whShared
        $userA = User::factory()->create([
            'email' => "usera-rem-{$suffix}@example.test",
            'role' => 'admin',
            'status' => 'active',
        ]);
        // User A No Warehouse: Branch A ONLY, NO warehouse access
        $userANoWh = User::factory()->create([
            'email' => "useranowh-rem-{$suffix}@example.test",
            'role' => 'admin',
            'status' => 'active',
        ]);

        DB::table('tenant_users')->insert([
            [
                'tenant_id' => $tenantId,
                'user_id' => $userA->id,
                'membership_status' => 'active',
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenantId,
                'user_id' => $userANoWh->id,
                'membership_status' => 'active',
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        DB::table('user_branch_access')->insert([
            [
                'tenant_id' => $tenantId,
                'user_id' => $userA->id,
                'branch_id' => $branchA,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenantId,
                'user_id' => $userANoWh->id,
                'branch_id' => $branchA,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        DB::table('user_warehouse_access')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $userA->id,
            'warehouse_id' => $whShared,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $catId = DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => "Kat Rem {$suffix}",
            'slug' => "kat-rem-{$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $prodId = DB::table('products')->insertGetId([
            'tenant_id' => $tenantId,
            'product_category_id' => $catId,
            'product_code' => "P-REM-{$suffix}",
            'product_name' => "Produk Rem {$suffix}",
            'slug' => "p-rem-{$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $variantId = DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenantId,
            'product_id' => $prodId,
            'variant_name' => 'Default',
            'sku' => "V-REM-{$suffix}",
            'base_unit_id' => 1,
            'is_default' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return compact(
            'tenantId',
            'owner',
            'superAdmin',
            'userA',
            'userANoWh',
            'branchA',
            'branchB',
            'whShared',
            'whOnlyB',
            'variantId'
        );
    }

    public function test_dashboard_low_stock_alerts_uses_shared_warehouse_and_user_access(): void
    {
        $ctx = $this->seedEnvironment();

        // Seed low stock (available=2, min_stock=10) in both whShared and whOnlyB
        DB::table('inventory_balances')->insert([
            [
                'tenant_id' => $ctx['tenantId'],
                'warehouse_id' => $ctx['whShared'],
                'product_variant_id' => $ctx['variantId'],
                'on_hand_qty' => 2,
                'reserved_qty' => 0,
                'available_qty' => 2,
                'min_stock_qty' => 10,
                'reorder_point_qty' => 10,
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $ctx['tenantId'],
                'warehouse_id' => $ctx['whOnlyB'],
                'product_variant_id' => $ctx['variantId'],
                'on_hand_qty' => 1,
                'reserved_qty' => 0,
                'available_qty' => 1,
                'min_stock_qty' => 10,
                'reorder_point_qty' => 10,
                'updated_at' => now(),
            ],
        ]);

        // userA (Branch A + whShared) sees whShared alert (even though warehouses.branch_id is NULL) and NOT whOnlyB
        $dashA = $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/reporting/dashboard')
            ->assertStatus(200)
            ->json('data');

        $this->assertSame(1, (int) $dashA['low_stock_count']);
        $this->assertSame($ctx['whShared'], (int) $dashA['low_stock_alerts'][0]['warehouse_id']);

        // userANoWh (Branch A, NO warehouse access) sees 0 alerts
        $dashNoWh = $this->actingAs($ctx['userANoWh'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/reporting/dashboard')
            ->assertStatus(200)
            ->json('data');

        $this->assertSame(0, (int) $dashNoWh['low_stock_count']);
        $this->assertCount(0, $dashNoWh['low_stock_alerts']);

        // Owner sees 2 unique alerts (whShared counted ONCE, not duplicated for Branch A + B)
        $dashOwner = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/reporting/dashboard')
            ->assertStatus(200)
            ->json('data');

        $this->assertSame(2, (int) $dashOwner['low_stock_count']);
    }

    public function test_streaming_csv_export_enforces_branch_warehouse_and_tenant_scope(): void
    {
        $ctx = $this->seedEnvironment();

        // Seed inventory transactions in whShared and whOnlyB
        $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/inventory/adjust', [
                'warehouse_id' => $ctx['whShared'],
                'product_variant_id' => $ctx['variantId'],
                'direction' => 'in',
                'quantity' => 5,
                'unit_cost' => 10000,
                'notes' => 'CSV_MARKER_SHARED',
            ])
            ->assertStatus(201);

        $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/inventory/adjust', [
                'warehouse_id' => $ctx['whOnlyB'],
                'product_variant_id' => $ctx['variantId'],
                'direction' => 'in',
                'quantity' => 7,
                'unit_cost' => 12000,
                'notes' => 'CSV_MARKER_ONLY_B',
            ])
            ->assertStatus(201);

        // Seed sales in Branch A and Branch B
        $pmId = DB::table('payment_methods')->insertGetId([
            'tenant_id' => $ctx['tenantId'],
            'code' => 'CASH',
            'name' => 'Tunai',
            'type' => 'cash',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $saleAId = DB::table('sales')->insertGetId([
            'tenant_id' => $ctx['tenantId'],
            'branch_id' => $ctx['branchA'],
            'warehouse_id' => $ctx['whShared'],
            'user_id' => $ctx['owner']->id,
            'invoice_number' => 'INV-REM-A-001',
            'sale_date' => now(),
            'order_type' => 'pos',
            'subtotal' => 25000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'grand_total' => 25000,
            'paid_amount' => 25000,
            'payment_status' => 'paid',
            'status' => 'completed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $saleBId = DB::table('sales')->insertGetId([
            'tenant_id' => $ctx['tenantId'],
            'branch_id' => $ctx['branchB'],
            'warehouse_id' => $ctx['whOnlyB'],
            'user_id' => $ctx['owner']->id,
            'invoice_number' => 'INV-REM-B-002',
            'sale_date' => now(),
            'order_type' => 'pos',
            'subtotal' => 50000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'grand_total' => 50000,
            'paid_amount' => 50000,
            'payment_status' => 'paid',
            'status' => 'completed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('sale_items')->insert([
            [
                'tenant_id' => $ctx['tenantId'],
                'sale_id' => $saleAId,
                'product_variant_id' => $ctx['variantId'],
                'sku' => 'SKU-A',
                'product_name' => 'Produk A',
                'quantity' => 1,
                'unit_price' => 25000,
                'subtotal' => 25000,
                'total' => 25000,
                'unit_cost' => 10000,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $ctx['tenantId'],
                'sale_id' => $saleBId,
                'product_variant_id' => $ctx['variantId'],
                'sku' => 'SKU-B',
                'product_name' => 'Produk B',
                'quantity' => 2,
                'unit_price' => 25000,
                'subtotal' => 50000,
                'total' => 50000,
                'unit_cost' => 12000,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        // Seed analytics_daily_sales for Branch A and Branch B
        DB::table('analytics_daily_sales')->insert([
            [
                'tenant_id' => $ctx['tenantId'],
                'branch_id' => $ctx['branchA'],
                'date' => now()->toDateString(),
                'total_orders' => 1,
                'gross_sales' => 25000,
                'discounts' => 0,
                'net_sales' => 25000,
                'cogs' => 10000,
                'gross_profit' => 15000,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $ctx['tenantId'],
                'branch_id' => $ctx['branchB'],
                'date' => now()->toDateString(),
                'total_orders' => 1,
                'gross_sales' => 50000,
                'discounts' => 0,
                'net_sales' => 50000,
                'cogs' => 24000,
                'gross_profit' => 26000,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        // 1. userA exports inventory_movements -> sees whShared, NOT whOnlyB
        $invCsv = $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->get('/api/v2/reporting/export/stream?type=inventory_movements')
            ->assertStatus(200)
            ->streamedContent();
        $this->assertStringContainsString('CSV_MARKER_SHARED', $invCsv);
        $this->assertStringNotContainsString('CSV_MARKER_ONLY_B', $invCsv);

        // 2. userANoWh (empty warehouse access []) exports inventory_movements -> empty rows (neither warehouse)
        $invNoWhCsv = $this->actingAs($ctx['userANoWh'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->get('/api/v2/reporting/export/stream?type=inventory_movements')
            ->assertStatus(200)
            ->streamedContent();
        $this->assertStringNotContainsString('CSV_MARKER_SHARED', $invNoWhCsv);
        $this->assertStringNotContainsString('CSV_MARKER_ONLY_B', $invNoWhCsv);

        // 3. userA exports sales & sales_items -> sees INV-REM-A-001, NOT INV-REM-B-002
        $salesCsv = $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->get('/api/v2/reporting/export/stream?type=sales')
            ->assertStatus(200)
            ->streamedContent();
        $this->assertStringContainsString('INV-REM-A-001', $salesCsv);
        $this->assertStringNotContainsString('INV-REM-B-002', $salesCsv);

        $salesItemsCsv = $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->get('/api/v2/reporting/export/stream?type=sales_items')
            ->assertStatus(200)
            ->streamedContent();
        $this->assertStringContainsString('INV-REM-A-001', $salesItemsCsv);
        $this->assertStringNotContainsString('INV-REM-B-002', $salesItemsCsv);

        // 4. userA exports executive_summary -> sees branchA only, NOT branchB
        $execCsv = $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->get('/api/v2/reporting/export/stream?type=executive_summary')
            ->assertStatus(200)
            ->streamedContent();
        $this->assertStringContainsString("Cabang #{$ctx['branchA']}", $execCsv);
        $this->assertStringNotContainsString("Cabang #{$ctx['branchB']}", $execCsv);

        // 5. Owner exports inventory_movements -> sees both warehouses within tenant
        $ownerInvCsv = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->get('/api/v2/reporting/export/stream?type=inventory_movements')
            ->assertStatus(200)
            ->streamedContent();
        $this->assertStringContainsString('CSV_MARKER_SHARED', $ownerInvCsv);
        $this->assertStringContainsString('CSV_MARKER_ONLY_B', $ownerInvCsv);

        // 6. Cross-tenant isolation: another tenant cannot export with foreign branch/warehouse
        $otherOwner = User::factory()->create(['role' => 'owner', 'status' => 'active']);
        $otherTenantId = DB::table('tenants')->insertGetId([
            'name' => 'Other Rem Tenant',
            'slug' => 'other-rem-' . uniqid(),
            'business_code' => 'OTR-' . strtoupper(substr(uniqid(), -5)),
            'email' => 'otr-' . uniqid() . '@example.test',
            'phone' => '0822222222',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'owner_user_id' => $otherOwner->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $otherTenantId,
            'user_id' => $otherOwner->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($otherOwner, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $otherTenantId)
            ->get('/api/v2/reporting/export/stream?type=inventory_movements&warehouse_id=' . $ctx['whShared'])
            ->assertStatus(403);
    }

    public function test_inventory_warehouses_filters_by_branch_warehouse_for_owner_and_super_admin(): void
    {
        $ctx = $this->seedEnvironment();

        // Owner with branch_id = branchA -> only whShared
        $ownerA = collect($this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/inventory/warehouses?branch_id=' . $ctx['branchA'])
            ->assertStatus(200)
            ->json('data'))->pluck('id')->all();
        $this->assertSame([$ctx['whShared']], $ownerA);

        // Owner with branch_id = branchB -> whShared + whOnlyB
        $ownerB = collect($this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/inventory/warehouses?branch_id=' . $ctx['branchB'])
            ->assertStatus(200)
            ->json('data'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$ctx['whShared'], $ctx['whOnlyB']], $ownerB);

        // Super admin with branch_id = branchA -> only whShared
        $saA = collect($this->actingAs($ctx['superAdmin'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/inventory/warehouses?branch_id=' . $ctx['branchA'])
            ->assertStatus(200)
            ->json('data'))->pluck('id')->all();
        $this->assertSame([$ctx['whShared']], $saA);

        // Owner without branch_id -> all tenant warehouses
        $ownerAll = collect($this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/inventory/warehouses')
            ->assertStatus(200)
            ->json('data'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$ctx['whShared'], $ctx['whOnlyB']], $ownerAll);

        // Other tenant cannot access branchA
        $otherOwner = User::factory()->create(['role' => 'owner', 'status' => 'active']);
        $otherTenantId = DB::table('tenants')->insertGetId([
            'name' => 'Other Rem2 Tenant',
            'slug' => 'other-rem2-' . uniqid(),
            'business_code' => 'OTR2-' . strtoupper(substr(uniqid(), -5)),
            'email' => 'otr2-' . uniqid() . '@example.test',
            'phone' => '0822222222',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'owner_user_id' => $otherOwner->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $otherTenantId,
            'user_id' => $otherOwner->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($otherOwner, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $otherTenantId)
            ->getJson('/api/v2/inventory/warehouses?branch_id=' . $ctx['branchA'])
            ->assertStatus(403);
    }
}
