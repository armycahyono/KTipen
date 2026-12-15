<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Inventory\Application\Services\InventoryService;
use App\Modules\Inventory\Application\Services\MovingAverageCostService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class SimpleProductAndStockWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    private function createTenantWorkspace(string $suffix): array
    {
        $owner = User::factory()->create([
            'name' => "Owner 3B {$suffix}",
            'email' => "owner-3b-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko 3B {$suffix}",
            'slug' => "toko-3b-{$suffix}",
            'business_code' => 'T3B-' . strtoupper($suffix),
            'email' => "toko-3b-{$suffix}@example.test",
            'phone' => '081200003333',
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

        $branch1Id = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'BR-01-' . strtoupper($suffix),
            'name' => 'Cabang Utama',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $warehouse1Id = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branch1Id,
            'warehouse_code' => 'WH-01-' . strtoupper($suffix),
            'name' => 'Gudang Utama',
            'warehouse_type' => 'sales',
            'is_default' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branch2Id = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'BR-02-' . strtoupper($suffix),
            'name' => 'Cabang Kedua',
            'is_main_branch' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $warehouse2Id = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branch2Id,
            'warehouse_code' => 'WH-02-' . strtoupper($suffix),
            'name' => 'Gudang Cabang Kedua',
            'warehouse_type' => 'sales',
            'is_default' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('branch_warehouse')->insert([
            ['tenant_id' => $tenantId, 'branch_id' => $branch1Id, 'warehouse_id' => $warehouse1Id, 'is_default' => true, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
            ['tenant_id' => $tenantId, 'branch_id' => $branch2Id, 'warehouse_id' => $warehouse2Id, 'is_default' => true, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
        ]);

        DB::table('user_branch_access')->insert([
            [
                'tenant_id' => $tenantId,
                'user_id' => $owner->id,
                'branch_id' => $branch1Id,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenantId,
                'user_id' => $owner->id,
                'branch_id' => $branch2Id,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        return [
            'owner' => $owner,
            'tenant_id' => $tenantId,
            'branch1_id' => $branch1Id,
            'warehouse1_id' => $warehouse1Id,
            'branch2_id' => $branch2Id,
            'warehouse2_id' => $warehouse2Id,
        ];
    }

    public function test_1_create_product_with_only_name_and_selling_price(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createTenantWorkspace($sfx);

        $res = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->postJson('/api/v2/catalog/products', [
                'product_name' => 'Es Teh Manis Jumbo',
                'selling_price' => 5000,
            ])
            ->assertStatus(201);

        $productId = (int) $res->json('data.product.id');
        $variantId = (int) $res->json('data.variant.id');
        $this->assertGreaterThan(0, $productId);
        $this->assertGreaterThan(0, $variantId);

        // Harga jual tercatat di price_list_items
        $this->assertEquals(
            5000.0,
            (float) DB::table('price_list_items')
                ->where('tenant_id', $ws['tenant_id'])
                ->where('product_variant_id', $variantId)
                ->value('unit_price')
        );

        // Tidak ada stok maupun cost palsu
        $this->assertFalse(
            DB::table('inventory_cost_balances')
                ->where('tenant_id', $ws['tenant_id'])
                ->where('product_variant_id', $variantId)
                ->exists()
        );
        $this->assertFalse(
            DB::table('inventory_transactions')
                ->where('tenant_id', $ws['tenant_id'])
                ->exists()
        );
    }

    public function test_2_create_product_with_cost_price_and_zero_initial_stock_does_not_fake_quantity(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createTenantWorkspace($sfx);

        $res = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->postJson('/api/v2/catalog/products', [
                'product_name' => 'Kopi Susu Gula Aren',
                'selling_price' => 15000,
                'cost_price' => 6500,
            ])
            ->assertStatus(201);

        $variantId = (int) $res->json('data.variant.id');

        $costBalance = DB::table('inventory_cost_balances')
            ->where('tenant_id', $ws['tenant_id'])
            ->where('warehouse_id', $ws['warehouse1_id'])
            ->where('product_variant_id', $variantId)
            ->first();

        $this->assertNotNull($costBalance);
        $this->assertEquals(6500.0, (float) $costBalance->moving_average_cost);
        $this->assertEquals(0.0, (float) $costBalance->total_quantity);
        $this->assertEquals(0.0, (float) $costBalance->total_value);
    }

    public function test_3_create_product_with_initial_stock_creates_opening_stock_movement_and_mac(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createTenantWorkspace($sfx);

        $res = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->postJson('/api/v2/catalog/products', [
                'product_name' => 'Kerupuk Kaleng',
                'selling_price' => 8000,
                'cost_price' => 4000,
                'initial_stock' => 25,
                'min_stock_qty' => 5,
            ])
            ->assertStatus(201);

        $variantId = (int) $res->json('data.variant.id');

        $balance = DB::table('inventory_balances')
            ->where('tenant_id', $ws['tenant_id'])
            ->where('warehouse_id', $ws['warehouse1_id'])
            ->where('product_variant_id', $variantId)
            ->first();
        $this->assertNotNull($balance);
        $this->assertEquals(25.0, (float) $balance->on_hand_qty);
        $this->assertEquals(25.0, (float) $balance->available_qty);
        $this->assertEquals(5.0, (float) $balance->min_stock_qty);

        $trx = DB::table('inventory_transactions')
            ->where('tenant_id', $ws['tenant_id'])
            ->where('warehouse_id', $ws['warehouse1_id'])
            ->orderByDesc('id')
            ->first();
        $this->assertNotNull($trx);
        $this->assertEquals('opening_stock', $trx->transaction_type);

        $costBalance = DB::table('inventory_cost_balances')
            ->where('tenant_id', $ws['tenant_id'])
            ->where('warehouse_id', $ws['warehouse1_id'])
            ->where('product_variant_id', $variantId)
            ->first();
        $this->assertEquals(4000.0, (float) $costBalance->moving_average_cost);
        $this->assertEquals(25.0, (float) $costBalance->total_quantity);
        $this->assertEquals(100000.0, (float) $costBalance->total_value);
    }

    public function test_4_to_7_direct_stock_addition_and_moving_average_cost_non_dilution(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createTenantWorkspace($sfx);

        // 4. Produk awal: 20 unit @ Rp 4.000
        $p1 = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->postJson('/api/v2/catalog/products', [
                'product_name' => 'Gula Pasir 1kg',
                'selling_price' => 18000,
                'cost_price' => 4000,
                'initial_stock' => 20,
            ])
            ->assertStatus(201);
        $v1 = (int) $p1->json('data.variant.id');

        // Tambah stok dengan harga modal baru: +20 unit @ Rp 6.000 -> MAC harus menjadi Rp 5.000
        $adj1 = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->postJson('/api/v2/inventory/adjust', [
                'warehouse_id' => $ws['warehouse1_id'],
                'product_variant_id' => $v1,
                'direction' => 'in',
                'quantity' => 20,
                'unit_cost' => 6000,
                'transaction_type' => 'direct_restock',
                'notes' => 'Belanja grosir',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.cost_known', true);
        $this->assertEquals(5000.0, (float) $adj1->json('data.unit_cost'));
        $this->assertEquals(40.0, (float) $adj1->json('data.on_hand_qty'));

        // 5. Tambah stok TANPA harga modal ketika moving_average_cost sudah Rp 5.000 -> TIDAK BOLEH terdilusi!
        $adj2 = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->postJson('/api/v2/inventory/adjust', [
                'warehouse_id' => $ws['warehouse1_id'],
                'product_variant_id' => $v1,
                'direction' => 'in',
                'quantity' => 10,
                'transaction_type' => 'direct_restock',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.cost_known', true);
        $this->assertEquals(5000.0, (float) $adj2->json('data.unit_cost'));
        $this->assertEquals(50.0, (float) $adj2->json('data.on_hand_qty'));

        $costRow = DB::table('inventory_cost_balances')
            ->where('tenant_id', $ws['tenant_id'])
            ->where('warehouse_id', $ws['warehouse1_id'])
            ->where('product_variant_id', $v1)
            ->first();
        $this->assertEquals(5000.0, (float) $costRow->moving_average_cost);
        $this->assertEquals(250000.0, (float) $costRow->total_value);

        // 6. Tambah stok TANPA harga modal pada produk yang belum pernah punya HPP sama sekali
        $p2 = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->postJson('/api/v2/catalog/products', [
                'product_name' => 'Gorengan Bakwan',
                'selling_price' => 2000,
            ])
            ->assertStatus(201);
        $v2 = (int) $p2->json('data.variant.id');

        $adjUncosted = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->postJson('/api/v2/inventory/adjust', [
                'warehouse_id' => $ws['warehouse1_id'],
                'product_variant_id' => $v2,
                'direction' => 'in',
                'quantity' => 15,
                'transaction_type' => 'direct_restock',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.cost_known', false);
        $this->assertNull($adjUncosted->json('data.unit_cost'));
        $this->assertEquals(15.0, (float) $adjUncosted->json('data.on_hand_qty'));

        $uncostedCostRow = DB::table('inventory_cost_balances')
            ->where('tenant_id', $ws['tenant_id'])
            ->where('warehouse_id', $ws['warehouse1_id'])
            ->where('product_variant_id', $v2)
            ->first();
        $this->assertNull($uncostedCostRow->last_calculated_at);

        // 7. Seed initial unit cost (stok awal 0, harga modal 3.000) lalu tambah stok tanpa unit_cost -> HPP tetap 3.000
        $p3 = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->postJson('/api/v2/catalog/products', [
                'product_name' => 'Air Mineral 600ml',
                'selling_price' => 4000,
                'cost_price' => 3000,
            ])
            ->assertStatus(201);
        $v3 = (int) $p3->json('data.variant.id');

        $adjSeeded = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->postJson('/api/v2/inventory/adjust', [
                'warehouse_id' => $ws['warehouse1_id'],
                'product_variant_id' => $v3,
                'direction' => 'in',
                'quantity' => 12,
                'transaction_type' => 'direct_restock',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.cost_known', true);
        $this->assertEquals(3000.0, (float) $adjSeeded->json('data.unit_cost'));
    }

    public function test_8_stock_balance_and_ledger_movements_remain_consistent_across_in_and_out(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createTenantWorkspace($sfx);

        $p = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->postJson('/api/v2/catalog/products', [
                'product_name' => 'Mie Instan',
                'selling_price' => 3500,
                'cost_price' => 2500,
                'initial_stock' => 10,
            ])
            ->assertStatus(201);
        $vId = (int) $p->json('data.variant.id');

        // Masuk +15 -> saldo 25
        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->postJson('/api/v2/inventory/adjust', [
                'warehouse_id' => $ws['warehouse1_id'],
                'product_variant_id' => $vId,
                'direction' => 'in',
                'quantity' => 15,
            ])
            ->assertStatus(201);

        // Keluar -4 -> saldo 21
        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->postJson('/api/v2/inventory/adjust', [
                'warehouse_id' => $ws['warehouse1_id'],
                'product_variant_id' => $vId,
                'direction' => 'out',
                'quantity' => 4,
            ])
            ->assertStatus(201);

        $balance = DB::table('inventory_balances')
            ->where('tenant_id', $ws['tenant_id'])
            ->where('warehouse_id', $ws['warehouse1_id'])
            ->where('product_variant_id', $vId)
            ->first();
        $this->assertEquals(21.0, (float) $balance->on_hand_qty);

        $ledgerSum = (float) DB::table('inventory_transaction_items')
            ->where('tenant_id', $ws['tenant_id'])
            ->where('product_variant_id', $vId)
            ->sum('quantity');
        $this->assertEquals(21.0, $ledgerSum);

        $lastItem = DB::table('inventory_transaction_items')
            ->where('tenant_id', $ws['tenant_id'])
            ->where('product_variant_id', $vId)
            ->orderByDesc('id')
            ->first();
        $this->assertEquals(21.0, (float) $lastItem->balance_after_qty);
    }

    public function test_9_and_10_cross_tenant_and_unauthorized_branch_warehouse_are_rejected(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $wsA = $this->createTenantWorkspace("a-{$sfx}");
        $wsB = $this->createTenantWorkspace("b-{$sfx}");

        $pA = $this->actingAs($wsA['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $wsA['tenant_id'])
            ->postJson('/api/v2/catalog/products', [
                'product_name' => 'Produk Toko A',
                'selling_price' => 10000,
                'initial_stock' => 5,
            ])
            ->assertStatus(201);
        $vA = (int) $pA->json('data.variant.id');

        // 9a. Tenant B mencoba ubah stok varian milik Tenant A -> 403
        $this->actingAs($wsB['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $wsB['tenant_id'])
            ->postJson('/api/v2/inventory/adjust', [
                'warehouse_id' => $wsB['warehouse1_id'],
                'product_variant_id' => $vA,
                'direction' => 'in',
                'quantity' => 5,
            ])
            ->assertStatus(403);

        // 9b. Tenant A mencoba kirim warehouse_id milik Tenant B -> ditolak (403/422)
        $res9b = $this->actingAs($wsA['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $wsA['tenant_id'])
            ->postJson('/api/v2/inventory/adjust', [
                'warehouse_id' => $wsB['warehouse1_id'],
                'product_variant_id' => $vA,
                'direction' => 'in',
                'quantity' => 5,
            ]);
        $this->assertContains($res9b->status(), [403, 422]);

        // 9c. Tenant A mencoba tambah produk ke warehouse_id milik Tenant B -> 403
        $this->actingAs($wsA['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $wsA['tenant_id'])
            ->postJson('/api/v2/catalog/products', [
                'product_name' => 'Produk Cross Tenant',
                'selling_price' => 10000,
                'warehouse_id' => $wsB['warehouse1_id'],
                'initial_stock' => 5,
            ])
            ->assertStatus(403);

        // 10. Staff yang hanya memiliki akses Cabang 1 ditolak mengakses Gudang Cabang 2
        $staff = User::factory()->create([
            'name' => "Admin Cabang 1 {$sfx}",
            'email' => "staff-b1-{$sfx}@example.test",
            'role' => 'admin',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $wsA['tenant_id'],
            'user_id' => $staff->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_branch_access')->insert([
            'tenant_id' => $wsA['tenant_id'],
            'user_id' => $staff->id,
            'branch_id' => $wsA['branch1_id'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_warehouse_access')->insert([
            'tenant_id' => $wsA['tenant_id'],
            'user_id' => $staff->id,
            'warehouse_id' => $wsA['warehouse1_id'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Boleh di Gudang Cabang 1
        $this->actingAs($staff, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $wsA['tenant_id'])
            ->postJson('/api/v2/inventory/adjust', [
                'warehouse_id' => $wsA['warehouse1_id'],
                'product_variant_id' => $vA,
                'direction' => 'in',
                'quantity' => 3,
            ])
            ->assertStatus(201);

        // Ditolak di Gudang Cabang 2 -> 403
        $this->actingAs($staff, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $wsA['tenant_id'])
            ->postJson('/api/v2/inventory/adjust', [
                'warehouse_id' => $wsA['warehouse2_id'],
                'product_variant_id' => $vA,
                'direction' => 'in',
                'quantity' => 3,
            ])
            ->assertStatus(403);
    }

    public function test_11_product_creation_rolls_back_atomically_when_initial_stock_fails(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createTenantWorkspace($sfx);

        $failingInventory = new class(app(MovingAverageCostService::class)) extends InventoryService {
            public function recordStockIn(
                int $tenantId,
                int $warehouseId,
                int $productVariantId,
                float $quantity,
                ?float $unitCost = null,
                string $transactionType = 'purchase_receipt',
                ?string $referenceType = null,
                ?int $referenceId = null,
                ?int $userId = null,
                ?string $notes = null
            ): array {
                throw new RuntimeException('Simulated opening stock failure');
            }
        };
        $this->app->instance(InventoryService::class, $failingInventory);

        $uniqueName = "Produk Rollback {$sfx}";
        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->postJson('/api/v2/catalog/products', [
                'product_name' => $uniqueName,
                'selling_price' => 12000,
                'initial_stock' => 10,
            ])
            ->assertStatus(500);

        $this->assertFalse(
            DB::table('products')
                ->where('tenant_id', $ws['tenant_id'])
                ->where('product_name', $uniqueName)
                ->exists()
        );
        $this->assertFalse(
            DB::table('product_variants')
                ->where('tenant_id', $ws['tenant_id'])
                ->exists()
        );
    }

    public function test_12_business_and_professional_catalog_and_inventory_workflows_have_no_regression(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createTenantWorkspace($sfx);

        // Form options returns valid tenant categories, units, branches, warehouses
        $optsRes = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->getJson('/api/v2/catalog/form-options')
            ->assertStatus(200);

        $catId = (int) $optsRes->json('data.categories.0.id');
        $unitId = (int) $optsRes->json('data.units.0.id');
        $this->assertGreaterThan(0, $catId);
        $this->assertGreaterThan(0, $unitId);

        // Full Business/Pro payload still works identically
        $prodRes = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->postJson('/api/v2/catalog/products', [
                'product_name' => "Produk Pro {$sfx}",
                'product_category_id' => $catId,
                'product_type' => 'goods',
                'base_unit_id' => $unitId,
                'sku' => "SKU-PRO-{$sfx}",
                'barcode' => "899000{$sfx}",
                'selling_price' => 25000,
            ])
            ->assertStatus(201);

        $variantId = (int) $prodRes->json('data.variant.id');

        // Set absolute stock via Business/Pro adjustment payload
        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->postJson('/api/v2/inventory/adjust', [
                'warehouse_id' => $ws['warehouse1_id'],
                'product_variant_id' => $variantId,
                'adjustment_type' => 'set',
                'adjusted_qty' => 30,
                'unit_cost' => 15000,
                'reason' => 'Stok awal opname',
            ])
            ->assertStatus(201);

        $this->assertEquals(
            30.0,
            (float) DB::table('inventory_balances')
                ->where('tenant_id', $ws['tenant_id'])
                ->where('warehouse_id', $ws['warehouse1_id'])
                ->where('product_variant_id', $variantId)
                ->value('available_qty')
        );
    }

    public function test_13_uncosted_stock_followed_by_costed_inbound_does_not_dilute_moving_average_cost(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createTenantWorkspace($sfx);

        // Produk dibuat tanpa cost_price (HPP belum diketahui)
        $prodRes = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->postJson('/api/v2/catalog/products', [
                'product_name' => "Produk Uncosted {$sfx}",
                'selling_price' => 15000,
            ])
            ->assertStatus(201);
        $vId = (int) $prodRes->json('data.variant.id');

        // 1. Terima +10 unit tanpa harga modal -> cost_known = false, unit_cost = null, last_calculated_at = null
        $in1 = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->postJson('/api/v2/inventory/adjust', [
                'warehouse_id' => $ws['warehouse1_id'],
                'product_variant_id' => $vId,
                'direction' => 'in',
                'quantity' => 10,
                'transaction_type' => 'direct_restock',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.cost_known', false);
        $this->assertNull($in1->json('data.unit_cost'));

        $costRow1 = DB::table('inventory_cost_balances')
            ->where('tenant_id', $ws['tenant_id'])
            ->where('warehouse_id', $ws['warehouse1_id'])
            ->where('product_variant_id', $vId)
            ->first();
        $this->assertNotNull($costRow1);
        $this->assertEquals(10.0, (float) $costRow1->total_quantity);
        $this->assertEquals(0.0, (float) $costRow1->moving_average_cost);
        $this->assertNull($costRow1->last_calculated_at);

        // 2. Keluar -2 unit saat HPP belum diketahui -> sisa 8, last_calculated_at tetap null
        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->postJson('/api/v2/inventory/adjust', [
                'warehouse_id' => $ws['warehouse1_id'],
                'product_variant_id' => $vId,
                'direction' => 'out',
                'quantity' => 2,
            ])
            ->assertStatus(201);

        $costRow2 = DB::table('inventory_cost_balances')
            ->where('tenant_id', $ws['tenant_id'])
            ->where('warehouse_id', $ws['warehouse1_id'])
            ->where('product_variant_id', $vId)
            ->first();
        $this->assertEquals(8.0, (float) $costRow2->total_quantity);
        $this->assertNull($costRow2->last_calculated_at);

        // 3. Terima +10 unit DENGAN unit_cost = 10.000 -> MAC harus 10.000 (TIDAK boleh terdilusi!)
        $in2 = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->postJson('/api/v2/inventory/adjust', [
                'warehouse_id' => $ws['warehouse1_id'],
                'product_variant_id' => $vId,
                'direction' => 'in',
                'quantity' => 10,
                'unit_cost' => 10000,
                'transaction_type' => 'direct_restock',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.cost_known', true);
        $this->assertEquals(10000.0, (float) $in2->json('data.unit_cost'));
        $this->assertEquals(18.0, (float) $in2->json('data.on_hand_qty'));

        $costRow3 = DB::table('inventory_cost_balances')
            ->where('tenant_id', $ws['tenant_id'])
            ->where('warehouse_id', $ws['warehouse1_id'])
            ->where('product_variant_id', $vId)
            ->first();
        $this->assertEquals(18.0, (float) $costRow3->total_quantity);
        $this->assertEquals(10000.0, (float) $costRow3->moving_average_cost);
        $this->assertEquals(180000.0, (float) $costRow3->total_value);
        $this->assertNotNull($costRow3->last_calculated_at);

        // 4. Terima +18 unit @ Rp 12.000 -> MAC normal (18*10.000 + 18*12.000) / 36 = 11.000
        $in3 = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->postJson('/api/v2/inventory/adjust', [
                'warehouse_id' => $ws['warehouse1_id'],
                'product_variant_id' => $vId,
                'direction' => 'in',
                'quantity' => 18,
                'unit_cost' => 12000,
                'transaction_type' => 'direct_restock',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.cost_known', true);
        $this->assertEquals(11000.0, (float) $in3->json('data.unit_cost'));

        $costRow4 = DB::table('inventory_cost_balances')
            ->where('tenant_id', $ws['tenant_id'])
            ->where('warehouse_id', $ws['warehouse1_id'])
            ->where('product_variant_id', $vId)
            ->first();
        $this->assertEquals(36.0, (float) $costRow4->total_quantity);
        $this->assertEquals(11000.0, (float) $costRow4->moving_average_cost);
        $this->assertEquals(396000.0, (float) $costRow4->total_value);
    }

    public function test_14_inbound_without_cost_does_not_copy_hpp_from_another_warehouse(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createTenantWorkspace($sfx);

        // Gudang 1 punya stok 10 unit @ HPP 12.000
        $prodRes = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->postJson('/api/v2/catalog/products', [
                'product_name' => "Produk Lintas Gudang {$sfx}",
                'selling_price' => 20000,
                'cost_price' => 12000,
                'initial_stock' => 10,
                'warehouse_id' => $ws['warehouse1_id'],
            ])
            ->assertStatus(201);
        $vId = (int) $prodRes->json('data.variant.id');

        // Gudang 2 belum pernah punya riwayat HPP -> tambah +5 unit tanpa unit_cost
        $wh2In = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenant_id'])
            ->postJson('/api/v2/inventory/adjust', [
                'warehouse_id' => $ws['warehouse2_id'],
                'product_variant_id' => $vId,
                'direction' => 'in',
                'quantity' => 5,
                'transaction_type' => 'direct_restock',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.cost_known', false);
        $this->assertNull($wh2In->json('data.unit_cost'));

        $wh2Cost = DB::table('inventory_cost_balances')
            ->where('tenant_id', $ws['tenant_id'])
            ->where('warehouse_id', $ws['warehouse2_id'])
            ->where('product_variant_id', $vId)
            ->first();
        $this->assertNotNull($wh2Cost);
        $this->assertEquals(5.0, (float) $wh2Cost->total_quantity);
        $this->assertEquals(0.0, (float) $wh2Cost->moving_average_cost);
        $this->assertEquals(0.0, (float) $wh2Cost->total_value);
        $this->assertNull($wh2Cost->last_calculated_at);

        // Pastikan Gudang 1 tetap utuh @ 12.000
        $wh1Cost = DB::table('inventory_cost_balances')
            ->where('tenant_id', $ws['tenant_id'])
            ->where('warehouse_id', $ws['warehouse1_id'])
            ->where('product_variant_id', $vId)
            ->first();
        $this->assertEquals(12000.0, (float) $wh1Cost->moving_average_cost);
    }
}
