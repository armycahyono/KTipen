<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SimpleReportsWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    private function createReportWorkspace(string $suffix, string $timezone = 'Asia/Jakarta'): array
    {
        $owner = User::factory()->create([
            'name' => "Owner Rep {$suffix}",
            'email' => "owner-rep3db-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Warung Rep {$suffix}",
            'slug' => "warung-rep3db-{$suffix}",
            'business_code' => 'R3B-' . strtoupper($suffix),
            'email' => "warung-rep3db-{$suffix}@example.test",
            'phone' => '081200006666',
            'timezone' => $timezone,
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

        DB::table('tenant_settings')->insert([
            'tenant_id' => $tenantId,
            'setting_key' => 'experience_settings',
            'setting_value' => json_encode(['experience_mode' => 'simple', 'version' => 1]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branch1Id = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'R1-' . strtoupper($suffix),
            'name' => 'Cabang Satu',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branch2Id = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'R2-' . strtoupper($suffix),
            'name' => 'Cabang Dua',
            'is_main_branch' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $warehouse1Id = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branch1Id,
            'warehouse_code' => 'WR1-' . strtoupper($suffix),
            'name' => 'Gudang Cabang Satu',
            'warehouse_type' => 'sales',
            'is_default' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $warehouse2Id = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branch2Id,
            'warehouse_code' => 'WR2-' . strtoupper($suffix),
            'name' => 'Gudang Cabang Dua',
            'warehouse_type' => 'sales',
            'is_default' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('branch_warehouse')->insert([
            ['tenant_id' => $tenantId, 'branch_id' => $branch1Id, 'warehouse_id' => $warehouse1Id, 'is_default' => true, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
            ['tenant_id' => $tenantId, 'branch_id' => $branch2Id, 'warehouse_id' => $warehouse2Id, 'is_default' => true, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $catId = DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Umum',
            'slug' => "umum-rep3db-{$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $unitId = DB::table('units')->insertGetId([
            'tenant_id' => $tenantId,
            'unit_symbol' => 'PCS',
            'unit_name' => 'Pcs',
            'unit_category' => 'quantity',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'owner' => $owner,
            'tenant_id' => $tenantId,
            'branch1Id' => $branch1Id,
            'branch2Id' => $branch2Id,
            'warehouse1Id' => $warehouse1Id,
            'warehouse2Id' => $warehouse2Id,
            'catId' => $catId,
            'unitId' => $unitId,
        ];
    }

    private function createProductVariant(array $ws, string $name, string $codeSuffix): ProductVariant
    {
        $product = Product::withoutGlobalScopes()->create([
            'tenant_id' => $ws['tenant_id'],
            'product_category_id' => $ws['catId'],
            'product_code' => 'PRD-' . strtoupper($codeSuffix),
            'product_name' => $name,
            'slug' => Str::slug($name . '-' . $codeSuffix),
            'product_type' => 'goods',
            'is_active' => true,
        ]);

        return ProductVariant::withoutGlobalScopes()->create([
            'tenant_id' => $ws['tenant_id'],
            'product_id' => $product->id,
            'variant_name' => 'Default',
            'sku' => 'SKU-' . strtoupper($codeSuffix),
            'base_unit_id' => $ws['unitId'],
            'is_default' => true,
            'is_active' => true,
        ]);
    }

    private function insertCompletedSale(
        int $tenantId,
        int $branchId,
        int $warehouseId,
        int $userId,
        string $saleDateAppTz,
        array $items
    ): int {
        $subtotal = 0.0;
        foreach ($items as $it) {
            $subtotal += $it['qty'] * $it['price'];
        }

        $saleId = DB::table('sales')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'warehouse_id' => $warehouseId,
            'user_id' => $userId,
            'invoice_number' => 'INV-3DB-' . strtoupper(Str::random(8)),
            'sale_date' => $saleDateAppTz,
            'order_type' => 'pos',
            'subtotal' => $subtotal,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'additional_charges_amount' => 0,
            'rounding_amount' => 0,
            'grand_total' => $subtotal,
            'paid_amount' => $subtotal,
            'change_amount' => 0,
            'payment_status' => 'paid',
            'status' => 'completed',
            'created_at' => $saleDateAppTz,
            'updated_at' => $saleDateAppTz,
        ]);

        foreach ($items as $it) {
            $lineSubtotal = $it['qty'] * $it['price'];
            DB::table('sale_items')->insert([
                'tenant_id' => $tenantId,
                'sale_id' => $saleId,
                'product_variant_id' => $it['variant']->id,
                'unit_id' => $it['variant']->base_unit_id,
                'product_name' => $it['variant']->product->product_name,
                'variant_name' => $it['variant']->variant_name,
                'sku' => $it['variant']->sku,
                'quantity' => $it['qty'],
                'unit_price' => $it['price'],
                'unit_cost' => $it['cost'],
                'discount_percent' => 0,
                'discount_amount' => 0,
                'tax_amount' => 0,
                'subtotal' => $lineSubtotal,
                'total' => $lineSubtotal,
                'created_at' => $saleDateAppTz,
                'updated_at' => $saleDateAppTz,
            ]);
        }

        return $saleId;
    }

    private function attachMember(int $tenantId, string $role, string $suffix, ?int $branchId = null): User
    {
        $user = User::factory()->create([
            'name' => ucfirst($role) . " Rep {$suffix}",
            'email' => "{$role}-rep3db-{$suffix}@example.test",
            'role' => $role,
            'status' => 'active',
        ]);

        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $user->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($branchId !== null) {
            DB::table('user_branch_access')->insert([
                'tenant_id' => $tenantId,
                'user_id' => $user->id,
                'branch_id' => $branchId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $user;
    }

    public function test_1_experience_mode_maps_simple_to_3_reports_and_business_pro_to_all_17(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createReportWorkspace($sfx);

        $simple = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson('/api/v2/experience/configuration')
            ->assertStatus(200)
            ->assertJsonPath('data.experience.mode', 'simple');

        $this->assertEquals(
            ['sales_summary', 'sales_by_product', 'inventory_critical'],
            $simple->json('data.reports')
        );

        $biz = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->putJson('/api/v2/experience/settings', ['experience_mode' => 'business'])
            ->assertStatus(200);
        $this->assertCount(17, $biz->json('data.reports'));

        $pro = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->putJson('/api/v2/experience/settings', ['experience_mode' => 'professional'])
            ->assertStatus(200);
        $this->assertCount(17, $pro->json('data.reports'));
    }

    public function test_2_backend_enforces_role_and_entitlement_authorization_for_sensitive_reports(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createReportWorkspace($sfx);

        $cashier = $this->attachMember($ws['tenant_id'], 'cashier', $sfx, $ws['branch1Id']);
        $supervisor = $this->attachMember($ws['tenant_id'], 'supervisor', $sfx, $ws['branch1Id']);
        DB::table('user_warehouse_access')->insert([
            'tenant_id' => $ws['tenant_id'],
            'user_id' => $supervisor->id,
            'warehouse_id' => $ws['warehouse1Id'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $admin = $this->attachMember($ws['tenant_id'], 'admin', $sfx, $ws['branch1Id']);

        // Cashier tidak punya akses laporan pusat
        $this->actingAs($cashier, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson('/api/v2/reporting/center?report=sales_summary')
            ->assertStatus(403);
        $this->actingAs($cashier, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson('/api/v2/reporting/center?report=finance_pnl')
            ->assertStatus(403);

        // Supervisor boleh 3 laporan Simple, ditolak di procurement, valuation, dan finance
        $this->actingAs($supervisor, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson('/api/v2/reporting/center?report=sales_summary')
            ->assertStatus(200);
        $this->actingAs($supervisor, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson('/api/v2/reporting/center?report=sales_by_product')
            ->assertStatus(200);
        $this->actingAs($supervisor, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson('/api/v2/reporting/center?report=inventory_critical')
            ->assertStatus(200);
        $this->actingAs($supervisor, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson('/api/v2/reporting/center?report=procurement_orders')
            ->assertStatus(403);
        $this->actingAs($supervisor, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson('/api/v2/reporting/center?report=inventory_valuation')
            ->assertStatus(403);
        $this->actingAs($supervisor, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson('/api/v2/reporting/center?report=finance_pnl')
            ->assertStatus(403);

        // Admin boleh procurement & valuation, ditolak di finance sensitif (hanya owner/super_admin)
        $this->actingAs($admin, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson('/api/v2/reporting/center?report=procurement_orders')
            ->assertStatus(200);
        $this->actingAs($admin, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson('/api/v2/reporting/center?report=inventory_valuation')
            ->assertStatus(200);
        foreach (['finance_pnl', 'finance_cashflow', 'finance_ar_ap', 'finance_tax'] as $finRep) {
            $this->actingAs($admin, 'sanctum')
                ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
                ->getJson("/api/v2/reporting/center?report={$finRep}")
                ->assertStatus(403);
        }

        // Laporan tidak dikenal -> 422
        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson('/api/v2/reporting/center?report=non_existent_report')
            ->assertStatus(422);

        // Entitlement enforcement: nonaktifkan fitur finance/procurement via canonical STARTER plan
        $starterPlanId = DB::table('subscription_plans')->where('code', 'STARTER')->value('id');
        if ($starterPlanId) {
            DB::table('tenant_subscriptions')
                ->where('tenant_id', $ws['tenant_id'])
                ->update(['subscription_plan_id' => $starterPlanId]);
            \Illuminate\Support\Facades\Cache::flush();
        }

        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson('/api/v2/reporting/center?report=finance_pnl')
            ->assertStatus(403);
        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson('/api/v2/reporting/center?report=procurement_orders')
            ->assertStatus(403);
        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson('/api/v2/reporting/center?report=sales_summary')
            ->assertStatus(200);
    }

    public function test_3_branch_scoped_user_cannot_read_other_branches_via_empty_or_all_branch_param(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createReportWorkspace($sfx);
        $v1 = $this->createProductVariant($ws, 'Produk Cabang 1', "rb1-{$sfx}");
        $v2 = $this->createProductVariant($ws, 'Produk Cabang 2', "rb2-{$sfx}");

        $today = now()->toDateString();
        $saleTime = now()->format('Y-m-d 11:00:00');
        $this->insertCompletedSale($ws['tenant_id'], $ws['branch1Id'], $ws['warehouse1Id'], $ws['owner']->id, $saleTime, [
            ['variant' => $v1, 'qty' => 2.0, 'price' => 15000.0, 'cost' => 8000.0],
        ]);
        $this->insertCompletedSale($ws['tenant_id'], $ws['branch2Id'], $ws['warehouse2Id'], $ws['owner']->id, $saleTime, [
            ['variant' => $v2, 'qty' => 5.0, 'price' => 40000.0, 'cost' => 20000.0],
        ]);

        $supervisor = $this->attachMember($ws['tenant_id'], 'supervisor', $sfx, $ws['branch1Id']);
        DB::table('user_warehouse_access')->insert([
            'tenant_id' => $ws['tenant_id'],
            'user_id' => $supervisor->id,
            'warehouse_id' => $ws['warehouse1Id'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (['', '&branch_id=', '&branch_id=all'] as $branchSuffix) {
            $res = $this->actingAs($supervisor, 'sanctum')
                ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
                ->getJson("/api/v2/reporting/center?report=sales_summary&start_date={$today}&end_date={$today}{$branchSuffix}")
                ->assertStatus(200);

            $this->assertCount(1, $res->json('data.rows'));
            $this->assertEquals('Cabang Satu', $res->json('data.rows.0.branch_name'));
            $this->assertEquals(30000.0, (float) $res->json('data.rows.0.net_sales'));
            $this->assertCount(1, $res->json('data.branches'));
            $this->assertEquals($ws['branch1Id'], (int) $res->json('data.branches.0.id'));

            $prodRes = $this->actingAs($supervisor, 'sanctum')
                ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
                ->getJson("/api/v2/reporting/center?report=sales_by_product&start_date={$today}&end_date={$today}{$branchSuffix}")
                ->assertStatus(200);
            $this->assertCount(1, $prodRes->json('data.rows'));
            $this->assertEquals('Produk Cabang 1', $prodRes->json('data.rows.0.product_name'));
        }

        $this->actingAs($supervisor, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson("/api/v2/reporting/center?report=sales_summary&branch_id={$ws['branch2Id']}")
            ->assertStatus(403);
    }

    public function test_4_warehouse_isolation_validates_tenant_and_branch_access(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createReportWorkspace($sfx);
        $otherWs = $this->createReportWorkspace("oth-{$sfx}");

        $v1 = $this->createProductVariant($ws, 'Stok Menipis Cabang 1', "wh1-{$sfx}");
        $v2 = $this->createProductVariant($ws, 'Stok Menipis Cabang 2', "wh2-{$sfx}");

        DB::table('inventory_balances')->insert([
            [
                'tenant_id' => $ws['tenant_id'],
                'warehouse_id' => $ws['warehouse1Id'],
                'product_variant_id' => $v1->id,
                'on_hand_qty' => 2,
                'reserved_qty' => 0,
                'available_qty' => 2,
                'min_stock_qty' => 6,
                'reorder_point_qty' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $ws['tenant_id'],
                'warehouse_id' => $ws['warehouse2Id'],
                'product_variant_id' => $v2->id,
                'on_hand_qty' => 1,
                'reserved_qty' => 0,
                'available_qty' => 1,
                'min_stock_qty' => 0,
                'reorder_point_qty' => 5,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $supervisor = $this->attachMember($ws['tenant_id'], 'supervisor', $sfx, $ws['branch1Id']);
        DB::table('user_warehouse_access')->insert([
            'tenant_id' => $ws['tenant_id'],
            'user_id' => $supervisor->id,
            'warehouse_id' => $ws['warehouse1Id'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Gudang milik tenant lain -> 403
        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson("/api/v2/reporting/center?group=inventory&report=inventory_critical&warehouse_id={$otherWs['warehouse1Id']}")
            ->assertStatus(403);

        // Supervisor Cabang 1 mencoba akses Gudang Cabang 2 -> 403
        $this->actingAs($supervisor, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson("/api/v2/reporting/center?group=inventory&report=inventory_critical&warehouse_id={$ws['warehouse2Id']}")
            ->assertStatus(403);

        // Tanpa warehouse_id atau warehouse_id=all -> hanya menampilkan Gudang Cabang 1 (termasuk min_stock_qty)
        $res = $this->actingAs($supervisor, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson('/api/v2/reporting/center?group=inventory&report=inventory_critical&warehouse_id=all')
            ->assertStatus(200);
        $this->assertCount(1, $res->json('data.rows'));
        $this->assertEquals('Stok Menipis Cabang 1', $res->json('data.rows.0.product_name'));
        $this->assertEquals(6.0, (float) $res->json('data.rows.0.reorder_point_qty'));
        $this->assertCount(1, $res->json('data.warehouses'));
        $this->assertEquals($ws['warehouse1Id'], (int) $res->json('data.warehouses.0.id'));
    }

    public function test_5_tenant_timezone_applies_to_report_date_ranges_and_local_day_grouping(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createReportWorkspace($sfx, 'Asia/Jayapura');
        $v = $this->createProductVariant($ws, 'Abon Tuna', "tz-{$sfx}");

        // 10:00 WIB = 12:00 WIT (2026-05-10)
        $this->insertCompletedSale($ws['tenant_id'], $ws['branch1Id'], $ws['warehouse1Id'], $ws['owner']->id, '2026-05-10 10:00:00', [
            ['variant' => $v, 'qty' => 2.0, 'price' => 30000.0, 'cost' => 18000.0],
        ]);
        // 22:30 WIB = 00:30 WIT (2026-05-11)
        $this->insertCompletedSale($ws['tenant_id'], $ws['branch1Id'], $ws['warehouse1Id'], $ws['owner']->id, '2026-05-10 22:30:00', [
            ['variant' => $v, 'qty' => 4.0, 'price' => 30000.0, 'cost' => 18000.0],
        ]);

        $may10 = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson('/api/v2/reporting/center?report=sales_summary&start_date=2026-05-10&end_date=2026-05-10')
            ->assertStatus(200)
            ->assertJsonPath('data.timezone', 'Asia/Jayapura');
        $this->assertCount(1, $may10->json('data.rows'));
        $this->assertEquals('2026-05-10', $may10->json('data.rows.0.sale_day'));
        $this->assertEquals(60000.0, (float) $may10->json('data.rows.0.net_sales'));

        $may11 = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson('/api/v2/reporting/center?report=sales_summary&start_date=2026-05-11&end_date=2026-05-11')
            ->assertStatus(200);
        $this->assertCount(1, $may11->json('data.rows'));
        $this->assertEquals('2026-05-11', $may11->json('data.rows.0.sale_day'));
        $this->assertEquals(120000.0, (float) $may11->json('data.rows.0.net_sales'));

        $prodMay11 = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson('/api/v2/reporting/center?report=sales_by_product&start_date=2026-05-11&end_date=2026-05-11')
            ->assertStatus(200);
        $this->assertEquals(4.0, (float) $prodMay11->json('data.kpis.1.value'));
        $this->assertEquals(120000.0, (float) $prodMay11->json('data.kpis.2.value'));
    }

    public function test_6_sales_by_product_kpis_aggregate_all_products_beyond_200_row_limit(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createReportWorkspace($sfx);

        $count = 205;
        $nowStr = now()->format('Y-m-d 10:00:00');
        $targetDate = now()->toDateString();

        $productRows = [];
        for ($i = 1; $i <= $count; $i++) {
            $productRows[] = [
                'tenant_id' => $ws['tenant_id'],
                'product_category_id' => $ws['catId'],
                'product_code' => "P205-{$sfx}-{$i}",
                'product_name' => "Produk Massal {$i}",
                'slug' => "produk-massal-{$sfx}-{$i}",
                'product_type' => 'goods',
                'is_active' => true,
                'created_at' => $nowStr,
                'updated_at' => $nowStr,
            ];
        }
        DB::table('products')->insert($productRows);

        $products = DB::table('products')
            ->where('tenant_id', $ws['tenant_id'])
            ->orderBy('id')
            ->get(['id', 'product_name']);

        $variantRows = [];
        foreach ($products as $idx => $p) {
            $num = $idx + 1;
            $variantRows[] = [
                'tenant_id' => $ws['tenant_id'],
                'product_id' => $p->id,
                'variant_name' => 'Default',
                'sku' => "SKU205-{$sfx}-{$num}",
                'base_unit_id' => $ws['unitId'],
                'is_default' => true,
                'is_active' => true,
                'created_at' => $nowStr,
                'updated_at' => $nowStr,
            ];
        }
        DB::table('product_variants')->insert($variantRows);

        $variants = DB::table('product_variants as pv')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->where('pv.tenant_id', $ws['tenant_id'])
            ->orderBy('pv.id')
            ->get(['pv.id', 'pv.sku', 'pv.variant_name', 'p.product_name']);

        // Setiap produk terjual 2 unit @ Rp 10.000, HPP Rp 6.000 -> total 205 varian, 410 unit, omzet 4.100.000, laba kotor 1.640.000
        $saleId = DB::table('sales')->insertGetId([
            'tenant_id' => $ws['tenant_id'],
            'branch_id' => $ws['branch1Id'],
            'warehouse_id' => $ws['warehouse1Id'],
            'user_id' => $ws['owner']->id,
            'invoice_number' => "INV-205-{$sfx}",
            'sale_date' => $nowStr,
            'order_type' => 'pos',
            'subtotal' => $count * 20000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'additional_charges_amount' => 0,
            'rounding_amount' => 0,
            'grand_total' => $count * 20000,
            'paid_amount' => $count * 20000,
            'change_amount' => 0,
            'payment_status' => 'paid',
            'status' => 'completed',
            'created_at' => $nowStr,
            'updated_at' => $nowStr,
        ]);

        $saleItemRows = [];
        foreach ($variants as $v) {
            $saleItemRows[] = [
                'tenant_id' => $ws['tenant_id'],
                'sale_id' => $saleId,
                'product_variant_id' => $v->id,
                'unit_id' => $ws['unitId'],
                'product_name' => $v->product_name,
                'variant_name' => $v->variant_name,
                'sku' => $v->sku,
                'quantity' => 2,
                'unit_price' => 10000,
                'unit_cost' => 6000,
                'discount_percent' => 0,
                'discount_amount' => 0,
                'tax_amount' => 0,
                'subtotal' => 20000,
                'total' => 20000,
                'created_at' => $nowStr,
                'updated_at' => $nowStr,
            ];
        }
        DB::table('sale_items')->insert($saleItemRows);

        $res = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson("/api/v2/reporting/center?group=sales&report=sales_by_product&start_date={$targetDate}&end_date={$targetDate}")
            ->assertStatus(200);

        $this->assertCount(200, $res->json('data.rows'));
        $this->assertEquals(205, (int) $res->json('data.total_rows'));
        $this->assertEquals(205, (int) $res->json('data.kpis.0.value'));
        $this->assertEquals(410.0, (float) $res->json('data.kpis.1.value'));
        $this->assertEquals(4100000.0, (float) $res->json('data.kpis.2.value'));
        $this->assertEquals(1640000.0, (float) $res->json('data.kpis.3.value'));
    }

    public function test_7_dashboard_and_report_center_kpis_and_alerts_are_consistent(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createReportWorkspace($sfx, 'Asia/Makassar');

        // 7 produk (> 5 produk terlaris) dengan pajak, diskon, dan stok menipis
        $variants = [];
        for ($i = 1; $i <= 7; $i++) {
            $variants[] = $this->createProductVariant($ws, "Konsisten {$i}", "k3dc-{$sfx}-{$i}");
        }

        $targetDate = '2026-07-10';
        // 2026-07-10 14:00 WITA = 2026-07-10 13:00 WIB
        $saleTimeApp = '2026-07-10 13:00:00';
        $items = [];
        foreach ($variants as $idx => $v) {
            $qty = (float) ($idx + 1); // 1+2+3+4+5+6+7 = 28 unit
            $items[] = [
                'variant' => $v,
                'qty' => $qty,
                'price' => 10000.0,
                'cost' => 6000.0,
            ];
        }

        // Subtotal = 280.000, Diskon = 20.000, PPN = 26.000, Grand Total = 286.000
        // Net sales (konsisten) = 260.000, COGS = 168.000, Laba kotor = 92.000
        $saleId = DB::table('sales')->insertGetId([
            'tenant_id' => $ws['tenant_id'],
            'branch_id' => $ws['branch1Id'],
            'warehouse_id' => $ws['warehouse1Id'],
            'user_id' => $ws['owner']->id,
            'invoice_number' => "INV-K3DC-{$sfx}",
            'sale_date' => $saleTimeApp,
            'order_type' => 'pos',
            'subtotal' => 280000,
            'discount_amount' => 20000,
            'tax_amount' => 26000,
            'additional_charges_amount' => 0,
            'rounding_amount' => 0,
            'grand_total' => 286000,
            'paid_amount' => 286000,
            'change_amount' => 0,
            'payment_status' => 'paid',
            'status' => 'completed',
            'created_at' => $saleTimeApp,
            'updated_at' => $saleTimeApp,
        ]);

        // Distribusikan diskon item agar net_sales per produk juga konsisten 260.000
        foreach ($items as $idx => $it) {
            $lineSubtotal = $it['qty'] * $it['price'];
            $lineDisc = $idx === 6 ? 20000.0 : 0.0;
            DB::table('sale_items')->insert([
                'tenant_id' => $ws['tenant_id'],
                'sale_id' => $saleId,
                'product_variant_id' => $it['variant']->id,
                'unit_id' => $it['variant']->base_unit_id,
                'product_name' => $it['variant']->product->product_name,
                'variant_name' => $it['variant']->variant_name,
                'sku' => $it['variant']->sku,
                'quantity' => $it['qty'],
                'unit_price' => $it['price'],
                'unit_cost' => $it['cost'],
                'discount_percent' => 0,
                'discount_amount' => $lineDisc,
                'tax_amount' => 0,
                'subtotal' => $lineSubtotal,
                'total' => $lineSubtotal - $lineDisc,
                'created_at' => $saleTimeApp,
                'updated_at' => $saleTimeApp,
            ]);
        }

        // Pengeluaran tercatat (paid + draft)
        DB::table('expenses')->insert([
            [
                'tenant_id' => $ws['tenant_id'],
                'branch_id' => $ws['branch1Id'],
                'expense_number' => "EXP-K1-{$sfx}",
                'expense_date' => $targetDate,
                'total_amount' => 35000,
                'status' => 'paid',
                'created_by_user_id' => $ws['owner']->id,
                'created_at' => now(),
                'updated_at' => now(),
                'deleted_at' => null,
            ],
            [
                'tenant_id' => $ws['tenant_id'],
                'branch_id' => $ws['branch1Id'],
                'expense_number' => "EXP-K2-{$sfx}",
                'expense_date' => $targetDate,
                'total_amount' => 50000,
                'status' => 'draft',
                'created_by_user_id' => $ws['owner']->id,
                'created_at' => now(),
                'updated_at' => now(),
                'deleted_at' => null,
            ],
        ]);

        // 2 item stok menipis di Cabang 1
        DB::table('inventory_balances')->insert([
            [
                'tenant_id' => $ws['tenant_id'],
                'warehouse_id' => $ws['warehouse1Id'],
                'product_variant_id' => $variants[0]->id,
                'on_hand_qty' => 2,
                'reserved_qty' => 0,
                'available_qty' => 2,
                'min_stock_qty' => 5,
                'reorder_point_qty' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $ws['tenant_id'],
                'warehouse_id' => $ws['warehouse1Id'],
                'product_variant_id' => $variants[1]->id,
                'on_hand_qty' => 3,
                'reserved_qty' => 0,
                'available_qty' => 3,
                'min_stock_qty' => 0,
                'reorder_point_qty' => 6,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $dash = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson("/api/v2/reporting/dashboard?period=custom&date={$targetDate}&branch_id={$ws['branch1Id']}")
            ->assertStatus(200);

        $salesSummary = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson("/api/v2/reporting/center?group=sales&report=sales_summary&start_date={$targetDate}&end_date={$targetDate}&branch_id={$ws['branch1Id']}")
            ->assertStatus(200);

        $salesProduct = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson("/api/v2/reporting/center?group=sales&report=sales_by_product&start_date={$targetDate}&end_date={$targetDate}&branch_id={$ws['branch1Id']}")
            ->assertStatus(200);

        $invCritical = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson("/api/v2/reporting/center?group=inventory&report=inventory_critical&branch_id={$ws['branch1Id']}")
            ->assertStatus(200);

        $pnl = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson("/api/v2/reporting/center?group=finance&report=finance_pnl&start_date={$targetDate}&end_date={$targetDate}&branch_id={$ws['branch1Id']}")
            ->assertStatus(200);

        // Konsistensi angka antara Dashboard dan Pusat Laporan
        $this->assertEquals(260000.0, (float) $dash->json('data.kpis.net_sales'));
        $this->assertEquals((float) $dash->json('data.kpis.net_sales'), (float) $salesSummary->json('data.kpis.3.value'));
        $this->assertEquals((float) $dash->json('data.kpis.net_sales'), (float) $salesProduct->json('data.kpis.2.value'));

        $this->assertEquals(1, (int) $dash->json('data.kpis.total_orders'));
        $this->assertEquals((int) $dash->json('data.kpis.total_orders'), (int) $salesSummary->json('data.kpis.0.value'));

        $this->assertEquals(28.0, (float) $dash->json('data.kpis.total_units_sold'));
        $this->assertEquals((float) $dash->json('data.kpis.total_units_sold'), (float) $salesProduct->json('data.kpis.1.value'));

        $this->assertEquals(92000.0, (float) $dash->json('data.kpis.gross_profit'));
        $this->assertEquals((float) $dash->json('data.kpis.gross_profit'), (float) $salesProduct->json('data.kpis.3.value'));

        $this->assertEquals(35000.0, (float) $dash->json('data.kpis.recorded_expenses'));
        $this->assertEquals((float) $dash->json('data.kpis.recorded_expenses'), (float) $pnl->json('data.kpis.2.value'));

        $this->assertEquals(2, (int) $dash->json('data.low_stock_count'));
        $this->assertEquals((int) $dash->json('data.low_stock_count'), (int) $invCritical->json('data.kpis.0.value'));
    }
}
