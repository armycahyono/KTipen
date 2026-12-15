<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SimpleDashboardWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    private function createDashboardWorkspace(string $suffix, string $timezone = 'Asia/Jakarta'): array
    {
        $owner = User::factory()->create([
            'name' => "Owner Dash {$suffix}",
            'email' => "owner-dash3da-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Warung Dash {$suffix}",
            'slug' => "warung-dash3da-{$suffix}",
            'business_code' => 'D3A-' . strtoupper($suffix),
            'email' => "warung-dash3da-{$suffix}@example.test",
            'phone' => '081200005555',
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
            'branch_code' => 'B1-' . strtoupper($suffix),
            'name' => 'Cabang Satu',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branch2Id = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'B2-' . strtoupper($suffix),
            'name' => 'Cabang Dua',
            'is_main_branch' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $warehouse1Id = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branch1Id,
            'warehouse_code' => 'W1-' . strtoupper($suffix),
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
            'warehouse_code' => 'W2-' . strtoupper($suffix),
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
            'name' => 'Dagangan',
            'slug' => "dagangan-3da-{$suffix}",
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

    /**
     * @param array<int, array{variant: ProductVariant, qty: float, price: float, cost: float}> $items
     */
    private function insertCompletedSale(
        int $tenantId,
        int $branchId,
        int $warehouseId,
        int $userId,
        string $saleDateAppTz,
        array $items,
        float $discountAmount = 0.0
    ): int {
        $subtotal = 0.0;
        foreach ($items as $it) {
            $subtotal += $it['qty'] * $it['price'];
        }
        $grandTotal = max(0.0, $subtotal - $discountAmount);

        $saleId = DB::table('sales')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'warehouse_id' => $warehouseId,
            'user_id' => $userId,
            'invoice_number' => 'INV-3DA-' . strtoupper(Str::random(8)),
            'sale_date' => $saleDateAppTz,
            'order_type' => 'pos',
            'subtotal' => $subtotal,
            'discount_amount' => $discountAmount,
            'tax_amount' => 0,
            'additional_charges_amount' => 0,
            'rounding_amount' => 0,
            'grand_total' => $grandTotal,
            'paid_amount' => $grandTotal,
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

    public function test_1_total_units_sold_counts_all_sale_items_beyond_top_5_products(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createDashboardWorkspace($sfx);

        $quantities = [10, 9, 8, 7, 6, 4, 3]; // Total = 47, Top 5 = 40
        $items = [];
        foreach ($quantities as $idx => $qty) {
            $variant = $this->createProductVariant($ws, "Item {$idx}", "{$sfx}-{$idx}");
            $items[] = [
                'variant' => $variant,
                'qty' => (float) $qty,
                'price' => 10000.0,
                'cost' => 6000.0,
            ];
        }

        $saleTime = now()->format('Y-m-d 11:00:00');
        $targetDate = now()->toDateString();
        $this->insertCompletedSale($ws['tenant_id'], $ws['branch1Id'], $ws['warehouse1Id'], $ws['owner']->id, $saleTime, $items);

        $res = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson("/api/v2/reporting/dashboard?period=custom&date={$targetDate}&branch_id={$ws['branch1Id']}")
            ->assertStatus(200);

        $this->assertEquals(47.0, (float) $res->json('data.kpis.total_units_sold'));
        $this->assertCount(5, $res->json('data.top_products'));

        $top5Sum = array_sum(array_column($res->json('data.top_products'), 'quantity_sold'));
        $this->assertEquals(40.0, (float) $top5Sum);
    }

    public function test_2_date_period_filters_and_tenant_timezone_boundaries(): void
    {
        $sfx = substr((string) uniqid(), -6);
        // Asia/Jayapura (UTC+9) is 2 hours ahead of default Asia/Jakarta (UTC+7)
        $ws = $this->createDashboardWorkspace($sfx, 'Asia/Jayapura');
        $variant = $this->createProductVariant($ws, 'Ikan Bakar', "tz-{$sfx}");

        // 2026-05-10 10:00 WIB = 2026-05-10 12:00 WIT (hari 10 Mei di tenant)
        $this->insertCompletedSale(
            $ws['tenant_id'],
            $ws['branch1Id'],
            $ws['warehouse1Id'],
            $ws['owner']->id,
            '2026-05-10 10:00:00',
            [['variant' => $variant, 'qty' => 2.0, 'price' => 25000.0, 'cost' => 15000.0]]
        );

        // 2026-05-10 22:30 WIB = 2026-05-11 00:30 WIT (sudah masuk hari 11 Mei di tenant!)
        $this->insertCompletedSale(
            $ws['tenant_id'],
            $ws['branch1Id'],
            $ws['warehouse1Id'],
            $ws['owner']->id,
            '2026-05-10 22:30:00',
            [['variant' => $variant, 'qty' => 3.0, 'price' => 25000.0, 'cost' => 15000.0]]
        );

        // Custom 2026-05-10: hanya transaksi 10:00 WIB (2 unit, Rp 50.000)
        $may10 = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson('/api/v2/reporting/dashboard?period=custom&date=2026-05-10')
            ->assertStatus(200)
            ->assertJsonPath('data.timezone', 'Asia/Jayapura');
        $this->assertEquals(1, (int) $may10->json('data.kpis.total_orders'));
        $this->assertEquals(2.0, (float) $may10->json('data.kpis.total_units_sold'));
        $this->assertEquals(50000.0, (float) $may10->json('data.kpis.net_sales'));

        // Custom 2026-05-11: hanya transaksi 22:30 WIB (3 unit, Rp 75.000) + tren menempatkannya di 2026-05-11
        $may11 = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson('/api/v2/reporting/dashboard?period=custom&date=2026-05-11')
            ->assertStatus(200);
        $this->assertEquals(1, (int) $may11->json('data.kpis.total_orders'));
        $this->assertEquals(3.0, (float) $may11->json('data.kpis.total_units_sold'));
        $this->assertEquals(75000.0, (float) $may11->json('data.kpis.net_sales'));

        $trendDays = collect($may11->json('data.weekly_branch_trends.days'))->keyBy('date');
        $this->assertEquals(50000.0, (float) $trendDays->get('2026-05-10')['total_sales']);
        $this->assertEquals(75000.0, (float) $trendDays->get('2026-05-11')['total_sales']);

        // 7days & month dengan anchor 2026-05-11 mencakup keduanya (5 unit, Rp 125.000)
        $sevenDays = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson('/api/v2/reporting/dashboard?period=7days&date=2026-05-11')
            ->assertStatus(200);
        $this->assertEquals(2, (int) $sevenDays->json('data.kpis.total_orders'));
        $this->assertEquals(5.0, (float) $sevenDays->json('data.kpis.total_units_sold'));
        $this->assertEquals(125000.0, (float) $sevenDays->json('data.kpis.net_sales'));

        $month = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson('/api/v2/reporting/dashboard?period=month&date=2026-05-11')
            ->assertStatus(200);
        $this->assertEquals(2, (int) $month->json('data.kpis.total_orders'));
        $this->assertEquals(125000.0, (float) $month->json('data.kpis.net_sales'));
    }

    public function test_3_tenant_and_branch_scoped_user_cannot_read_other_branches_via_empty_or_all_param(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createDashboardWorkspace($sfx);
        $otherWs = $this->createDashboardWorkspace("oth-{$sfx}");

        $v1 = $this->createProductVariant($ws, 'Produk Cabang 1', "b1-{$sfx}");
        $v2 = $this->createProductVariant($ws, 'Produk Cabang 2', "b2-{$sfx}");

        $today = now()->toDateString();
        $saleTime = now()->format('Y-m-d 12:00:00');

        // Cabang 1: 1 order, 2 unit, Rp 20.000
        $this->insertCompletedSale(
            $ws['tenant_id'],
            $ws['branch1Id'],
            $ws['warehouse1Id'],
            $ws['owner']->id,
            $saleTime,
            [['variant' => $v1, 'qty' => 2.0, 'price' => 10000.0, 'cost' => 6000.0]]
        );

        // Cabang 2: 1 order, 5 unit, Rp 100.000
        $this->insertCompletedSale(
            $ws['tenant_id'],
            $ws['branch2Id'],
            $ws['warehouse2Id'],
            $ws['owner']->id,
            $saleTime,
            [['variant' => $v2, 'qty' => 5.0, 'price' => 20000.0, 'cost' => 12000.0]]
        );

        // Low stock di kedua cabang
        DB::table('inventory_balances')->insert([
            [
                'tenant_id' => $ws['tenant_id'],
                'warehouse_id' => $ws['warehouse1Id'],
                'product_variant_id' => $v1->id,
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
                'warehouse_id' => $ws['warehouse2Id'],
                'product_variant_id' => $v2->id,
                'on_hand_qty' => 1,
                'reserved_qty' => 0,
                'available_qty' => 1,
                'min_stock_qty' => 0,
                'reorder_point_qty' => 4,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        // Supervisor hanya boleh akses Cabang 1
        $supervisor = User::factory()->create([
            'name' => "Supervisor B1 {$sfx}",
            'email' => "sup-b1-{$sfx}@example.test",
            'role' => 'supervisor',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $ws['tenant_id'],
            'user_id' => $supervisor->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_branch_access')->insert([
            'tenant_id' => $ws['tenant_id'],
            'user_id' => $supervisor->id,
            'branch_id' => $ws['branch1Id'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_warehouse_access')->insert([
            'tenant_id' => $ws['tenant_id'],
            'user_id' => $supervisor->id,
            'warehouse_id' => $ws['warehouse1Id'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Parameter kosong, string kosong, maupun branch_id=all TIDAK BOLEH membocorkan Cabang 2
        foreach (['', '?branch_id=', '?branch_id=all'] as $suffixQuery) {
            $url = "/api/v2/reporting/dashboard{$suffixQuery}" . ($suffixQuery === '' ? "?period=custom&date={$today}" : "&period=custom&date={$today}");
            $res = $this->actingAs($supervisor, 'sanctum')
                ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
                ->getJson($url)
                ->assertStatus(200);

            $this->assertEquals($ws['branch1Id'], (int) $res->json('data.branch_id'));
            $this->assertEquals(1, (int) $res->json('data.kpis.total_orders'));
            $this->assertEquals(2.0, (float) $res->json('data.kpis.total_units_sold'));
            $this->assertEquals(20000.0, (float) $res->json('data.kpis.net_sales'));
            $this->assertCount(1, $res->json('data.weekly_branch_trends.branches'));
            $this->assertEquals($ws['branch1Id'], (int) $res->json('data.weekly_branch_trends.branches.0.id'));
            $this->assertEquals(1, (int) $res->json('data.low_stock_count'));
            $this->assertCount(1, $res->json('data.low_stock_alerts'));
            $this->assertEquals($ws['warehouse1Id'], (int) $res->json('data.low_stock_alerts.0.warehouse_id'));
        }

        // Request eksplisit Cabang 2 -> 403
        $this->actingAs($supervisor, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson("/api/v2/reporting/dashboard?branch_id={$ws['branch2Id']}")
            ->assertStatus(403);

        // Request ke tenant lain -> 403
        $this->actingAs($supervisor, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $otherWs['tenant_id'])
            ->getJson('/api/v2/reporting/dashboard')
            ->assertStatus(403);

        // Owner dengan filter branch_id=Cabang 1 -> tren & low stock ikut terfilter ke Cabang 1
        $ownerFiltered = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson("/api/v2/reporting/dashboard?period=custom&date={$today}&branch_id={$ws['branch1Id']}")
            ->assertStatus(200);
        $this->assertEquals(20000.0, (float) $ownerFiltered->json('data.kpis.net_sales'));
        $this->assertCount(1, $ownerFiltered->json('data.weekly_branch_trends.branches'));
        $this->assertCount(1, $ownerFiltered->json('data.low_stock_alerts'));

        // Owner tanpa filter branch -> gabungan Cabang 1 + Cabang 2
        $ownerAll = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson("/api/v2/reporting/dashboard?period=custom&date={$today}")
            ->assertStatus(200);
        $this->assertEquals(120000.0, (float) $ownerAll->json('data.kpis.net_sales'));
        $this->assertCount(2, $ownerAll->json('data.weekly_branch_trends.branches'));
        $this->assertEquals(2, (int) $ownerAll->json('data.low_stock_count'));
    }

    public function test_4_low_stock_alerts_filter_by_branch_and_respect_min_stock_qty(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createDashboardWorkspace($sfx);

        $vA = $this->createProductVariant($ws, 'Gula Menipis', "la-{$sfx}");
        $vB = $this->createProductVariant($ws, 'Beras Aman', "lb-{$sfx}");
        $vC = $this->createProductVariant($ws, 'Kopi Habis Cabang 2', "lc-{$sfx}");

        DB::table('inventory_balances')->insert([
            [
                'tenant_id' => $ws['tenant_id'],
                'warehouse_id' => $ws['warehouse1Id'],
                'product_variant_id' => $vA->id,
                'on_hand_qty' => 3,
                'reserved_qty' => 0,
                'available_qty' => 3,
                'min_stock_qty' => 5,
                'reorder_point_qty' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $ws['tenant_id'],
                'warehouse_id' => $ws['warehouse1Id'],
                'product_variant_id' => $vB->id,
                'on_hand_qty' => 10,
                'reserved_qty' => 0,
                'available_qty' => 10,
                'min_stock_qty' => 5,
                'reorder_point_qty' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $ws['tenant_id'],
                'warehouse_id' => $ws['warehouse2Id'],
                'product_variant_id' => $vC->id,
                'on_hand_qty' => 1,
                'reserved_qty' => 0,
                'available_qty' => 1,
                'min_stock_qty' => 0,
                'reorder_point_qty' => 4,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $res1 = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson("/api/v2/reporting/dashboard?branch_id={$ws['branch1Id']}")
            ->assertStatus(200);
        $this->assertEquals(1, (int) $res1->json('data.low_stock_count'));
        $this->assertEquals('Gula Menipis', $res1->json('data.low_stock_alerts.0.product_name'));
        $this->assertEquals(5.0, (float) $res1->json('data.low_stock_alerts.0.reorder_point'));

        $res2 = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson("/api/v2/reporting/dashboard?branch_id={$ws['branch2Id']}")
            ->assertStatus(200);
        $this->assertEquals(1, (int) $res2->json('data.low_stock_count'));
        $this->assertEquals('Kopi Habis Cabang 2', $res2->json('data.low_stock_alerts.0.product_name'));
    }

    public function test_5_gross_profit_and_recorded_expenses_exclude_draft_and_cancelled(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createDashboardWorkspace($sfx);
        $v = $this->createProductVariant($ws, 'Roti Coklat', "exp-{$sfx}");

        $targetDate = '2026-06-15';
        $this->insertCompletedSale(
            $ws['tenant_id'],
            $ws['branch1Id'],
            $ws['warehouse1Id'],
            $ws['owner']->id,
            "{$targetDate} 10:00:00",
            [['variant' => $v, 'qty' => 4.0, 'price' => 25000.0, 'cost' => 15000.0]]
        ); // Net 100.000, COGS 60.000 -> Laba Kotor = 40.000

        DB::table('expenses')->insert([
            [
                'tenant_id' => $ws['tenant_id'],
                'branch_id' => $ws['branch1Id'],
                'expense_number' => "EXP-1-{$sfx}",
                'expense_date' => $targetDate,
                'total_amount' => 15000,
                'status' => 'paid',
                'created_by_user_id' => $ws['owner']->id,
                'created_at' => now(),
                'updated_at' => now(),
                'deleted_at' => null,
            ],
            [
                'tenant_id' => $ws['tenant_id'],
                'branch_id' => $ws['branch1Id'],
                'expense_number' => "EXP-2-{$sfx}",
                'expense_date' => $targetDate,
                'total_amount' => 5000,
                'status' => 'approved',
                'created_by_user_id' => $ws['owner']->id,
                'created_at' => now(),
                'updated_at' => now(),
                'deleted_at' => null,
            ],
            [
                'tenant_id' => $ws['tenant_id'],
                'branch_id' => $ws['branch1Id'],
                'expense_number' => "EXP-3-{$sfx}",
                'expense_date' => $targetDate,
                'total_amount' => 9000,
                'status' => 'draft',
                'created_by_user_id' => $ws['owner']->id,
                'created_at' => now(),
                'updated_at' => now(),
                'deleted_at' => null,
            ],
            [
                'tenant_id' => $ws['tenant_id'],
                'branch_id' => $ws['branch1Id'],
                'expense_number' => "EXP-4-{$sfx}",
                'expense_date' => $targetDate,
                'total_amount' => 8000,
                'status' => 'pending_approval',
                'created_by_user_id' => $ws['owner']->id,
                'created_at' => now(),
                'updated_at' => now(),
                'deleted_at' => null,
            ],
            [
                'tenant_id' => $ws['tenant_id'],
                'branch_id' => $ws['branch1Id'],
                'expense_number' => "EXP-5-{$sfx}",
                'expense_date' => $targetDate,
                'total_amount' => 7000,
                'status' => 'cancelled',
                'created_by_user_id' => $ws['owner']->id,
                'created_at' => now(),
                'updated_at' => now(),
                'deleted_at' => null,
            ],
            [
                'tenant_id' => $ws['tenant_id'],
                'branch_id' => $ws['branch2Id'],
                'expense_number' => "EXP-6-{$sfx}",
                'expense_date' => $targetDate,
                'total_amount' => 12000,
                'status' => 'paid',
                'created_by_user_id' => $ws['owner']->id,
                'created_at' => now(),
                'updated_at' => now(),
                'deleted_at' => null,
            ],
            [
                'tenant_id' => $ws['tenant_id'],
                'branch_id' => $ws['branch1Id'],
                'expense_number' => "EXP-7-{$sfx}",
                'expense_date' => $targetDate,
                'total_amount' => 11000,
                'status' => 'paid',
                'created_by_user_id' => $ws['owner']->id,
                'created_at' => now(),
                'updated_at' => now(),
                'deleted_at' => now(),
            ],
        ]);

        $res = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson("/api/v2/reporting/dashboard?period=custom&date={$targetDate}&branch_id={$ws['branch1Id']}")
            ->assertStatus(200);

        $this->assertEquals(100000.0, (float) $res->json('data.kpis.net_sales'));
        $this->assertEquals(60000.0, (float) $res->json('data.kpis.cogs'));
        // Perkiraan laba kotor TIDAK boleh mengurangi biaya operasional secara diam-diam
        $this->assertEquals(40000.0, (float) $res->json('data.kpis.gross_profit'));
        // Pengeluaran tercatat hanya paid + approved pada cabang & tanggal terpilih (15.000 + 5.000 = 20.000)
        $this->assertEquals(20000.0, (float) $res->json('data.kpis.recorded_expenses'));
        $this->assertEquals(2, (int) $res->json('data.kpis.recorded_expenses_count'));
    }

    public function test_6_experience_configuration_simple_widgets_preserve_business_and_professional(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createDashboardWorkspace($sfx);

        $simple = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson('/api/v2/experience/configuration')
            ->assertStatus(200)
            ->assertJsonPath('data.experience.mode', 'simple');

        $simpleWidgets = $simple->json('data.dashboard.widgets');
        $this->assertContains('today_sales', $simpleWidgets);
        $this->assertContains('transaction_count', $simpleWidgets);
        $this->assertContains('products_sold', $simpleWidgets);
        $this->assertContains('estimated_profit', $simpleWidgets);
        $this->assertContains('recorded_expenses', $simpleWidgets);
        $this->assertContains('top_products', $simpleWidgets);
        $this->assertContains('low_stock', $simpleWidgets);
        $this->assertNotContains('branch_trends', $simpleWidgets);
        $this->assertNotContains('ar_ap_summary', $simpleWidgets);

        $biz = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->putJson('/api/v2/experience/settings', ['experience_mode' => 'business'])
            ->assertStatus(200);
        $bizWidgets = $biz->json('data.dashboard.widgets');
        $this->assertContains('branch_trends', $bizWidgets);
        $this->assertContains('export_report', $bizWidgets);
        $this->assertNotContains('recorded_expenses', $bizWidgets);

        $pro = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->putJson('/api/v2/experience/settings', ['experience_mode' => 'professional'])
            ->assertStatus(200);
        $proWidgets = $pro->json('data.dashboard.widgets');
        $this->assertContains('branch_trends', $proWidgets);
        $this->assertContains('daily_summary', $proWidgets);
        $this->assertNotContains('recorded_expenses', $proWidgets);
    }
}
