<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BranchAndWarehouseHighSecurityTest extends TestCase
{
    use DatabaseTransactions;

    private function seedEnvironment(): array
    {
        $suffix = substr((string) uniqid('', true), -6);

        $owner1 = User::factory()->create([
            'email' => "owner1-hi-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);
        $tenant1Id = DB::table('tenants')->insertGetId([
            'name' => "Toko Hi Satu {$suffix}",
            'slug' => "toko-hi-satu-{$suffix}",
            'business_code' => 'H1-' . strtoupper($suffix),
            'email' => "h1-{$suffix}@example.test",
            'phone' => '0811111111',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'owner_user_id' => $owner1->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $tenant1Id,
            'user_id' => $owner1->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $entPlanId = DB::table('subscription_plans')->where('code', 'ENTERPRISE')->value('id');
        if ($entPlanId) {
            DB::table('tenant_subscriptions')->insert([
                'tenant_id' => $tenant1Id,
                'subscription_plan_id' => $entPlanId,
                'start_date' => now(),
                'end_date' => now()->addYear(),
                'billing_cycle' => 'yearly',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $branch1A = DB::table('branches')->insertGetId([
            'tenant_id' => $tenant1Id,
            'branch_code' => 'H1A-' . strtoupper($suffix),
            'name' => 'Cabang A',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $branch1B = DB::table('branches')->insertGetId([
            'tenant_id' => $tenant1Id,
            'branch_code' => 'H1B-' . strtoupper($suffix),
            'name' => 'Cabang B',
            'is_main_branch' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $branch1C = DB::table('branches')->insertGetId([
            'tenant_id' => $tenant1Id,
            'branch_code' => 'H1C-' . strtoupper($suffix),
            'name' => 'Cabang C',
            'is_main_branch' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $wh1A = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenant1Id,
            'branch_id' => $branch1A,
            'warehouse_code' => 'WH1A-' . strtoupper($suffix),
            'name' => 'Gudang A',
            'warehouse_type' => 'sales',
            'is_default' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $wh1B = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenant1Id,
            'branch_id' => $branch1B,
            'warehouse_code' => 'WH1B-' . strtoupper($suffix),
            'name' => 'Gudang B',
            'warehouse_type' => 'sales',
            'is_default' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $wh1C = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenant1Id,
            'branch_id' => $branch1C,
            'warehouse_code' => 'WH1C-' . strtoupper($suffix),
            'name' => 'Gudang C',
            'warehouse_type' => 'sales',
            'is_default' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // User A hanya boleh akses Cabang A
        $userA = User::factory()->create([
            'email' => "usera-hi-{$suffix}@example.test",
            'role' => 'admin',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $tenant1Id,
            'user_id' => $userA->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_branch_access')->insert([
            'tenant_id' => $tenant1Id,
            'user_id' => $userA->id,
            'branch_id' => $branch1A,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('branch_warehouse')->insert([
            [
                'tenant_id' => $tenant1Id,
                'branch_id' => $branch1A,
                'warehouse_id' => $wh1A,
                'is_default' => true,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenant1Id,
                'branch_id' => $branch1B,
                'warehouse_id' => $wh1B,
                'is_default' => true,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenant1Id,
                'branch_id' => $branch1C,
                'warehouse_id' => $wh1C,
                'is_default' => true,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        DB::table('user_warehouse_access')->insert([
            'tenant_id' => $tenant1Id,
            'user_id' => $userA->id,
            'warehouse_id' => $wh1A,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Tenant 2 untuk isolasi lintas tenant
        $owner2 = User::factory()->create([
            'email' => "owner2-hi-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);
        $tenant2Id = DB::table('tenants')->insertGetId([
            'name' => "Toko Hi Dua {$suffix}",
            'slug' => "toko-hi-dua-{$suffix}",
            'business_code' => 'H2-' . strtoupper($suffix),
            'email' => "h2-{$suffix}@example.test",
            'phone' => '0822222222',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'owner_user_id' => $owner2->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $tenant2Id,
            'user_id' => $owner2->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        if ($entPlanId) {
            DB::table('tenant_subscriptions')->insert([
                'tenant_id' => $tenant2Id,
                'subscription_plan_id' => $entPlanId,
                'start_date' => now(),
                'end_date' => now()->addYear(),
                'billing_cycle' => 'yearly',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $branch2A = DB::table('branches')->insertGetId([
            'tenant_id' => $tenant2Id,
            'branch_code' => 'H2A-' . strtoupper($suffix),
            'name' => 'Cabang T2',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $wh2A = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenant2Id,
            'branch_id' => $branch2A,
            'warehouse_code' => 'WH2A-' . strtoupper($suffix),
            'name' => 'Gudang T2',
            'warehouse_type' => 'sales',
            'is_default' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cat1Id = DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenant1Id,
            'name' => "Kategori 1 {$suffix}",
            'slug' => "kat-1-{$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $prod1Id = DB::table('products')->insertGetId([
            'tenant_id' => $tenant1Id,
            'product_category_id' => $cat1Id,
            'product_code' => "P1-{$suffix}",
            'product_name' => "Produk 1 {$suffix}",
            'slug' => "p1-{$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $variantId = DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenant1Id,
            'product_id' => $prod1Id,
            'variant_name' => 'Default',
            'sku' => "V1-{$suffix}",
            'base_unit_id' => 1,
            'is_default' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cat2Id = DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenant2Id,
            'name' => "Kategori 2 {$suffix}",
            'slug' => "kat-2-{$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $prod2Id = DB::table('products')->insertGetId([
            'tenant_id' => $tenant2Id,
            'product_category_id' => $cat2Id,
            'product_code' => "P2-{$suffix}",
            'product_name' => "Produk 2 {$suffix}",
            'slug' => "p2-{$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $variant2Id = DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenant2Id,
            'product_id' => $prod2Id,
            'variant_name' => 'Default',
            'sku' => "V2-{$suffix}",
            'base_unit_id' => 1,
            'is_default' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $supplier1Id = DB::table('suppliers')->insertGetId([
            'tenant_id' => $tenant1Id,
            'code' => 'SUP1-' . strtoupper($suffix),
            'name' => 'Supplier Satu',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $supplier2Id = DB::table('suppliers')->insertGetId([
            'tenant_id' => $tenant2Id,
            'code' => 'SUP2-' . strtoupper($suffix),
            'name' => 'Supplier Dua',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return compact(
            'suffix',
            'owner1',
            'userA',
            'tenant1Id',
            'branch1A',
            'branch1B',
            'branch1C',
            'wh1A',
            'wh1B',
            'wh1C',
            'owner2',
            'tenant2Id',
            'branch2A',
            'wh2A',
            'variantId',
            'variant2Id',
            'supplier1Id',
            'supplier2Id'
        );
    }

    public function test_1_low_stock_alerts_scoped_to_user_branches_and_tenant(): void
    {
        $ctx = $this->seedEnvironment();

        DB::table('inventory_balances')->insert([
            [
                'tenant_id' => $ctx['tenant1Id'],
                'warehouse_id' => $ctx['wh1A'],
                'product_variant_id' => $ctx['variantId'],
                'on_hand_qty' => 2,
                'reserved_qty' => 0,
                'available_qty' => 2,
                'min_stock_qty' => 10,
                'reorder_point_qty' => 15,
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $ctx['tenant1Id'],
                'warehouse_id' => $ctx['wh1B'],
                'product_variant_id' => $ctx['variantId'],
                'on_hand_qty' => 1,
                'reserved_qty' => 0,
                'available_qty' => 1,
                'min_stock_qty' => 10,
                'reorder_point_qty' => 15,
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $ctx['tenant2Id'],
                'warehouse_id' => $ctx['wh2A'],
                'product_variant_id' => $ctx['variant2Id'],
                'on_hand_qty' => 1,
                'reserved_qty' => 0,
                'available_qty' => 1,
                'min_stock_qty' => 10,
                'reorder_point_qty' => 15,
                'updated_at' => now(),
            ],
        ]);

        // User A hanya melihat low stock Gudang A, tidak melihat Gudang B atau Tenant 2
        $res = $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->getJson('/api/v2/inventory/alerts/low-stock')
            ->assertStatus(200);

        $whIds = collect($res->json('data'))->pluck('warehouse_id')->all();
        $this->assertContains($ctx['wh1A'], $whIds);
        $this->assertNotContains($ctx['wh1B'], $whIds);
        $this->assertNotContains($ctx['wh2A'], $whIds);

        // User A meminta eksplisit warehouse_id milik Cabang B -> 403
        $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->getJson('/api/v2/inventory/alerts/low-stock?warehouse_id=' . $ctx['wh1B'])
            ->assertStatus(403);

        // Owner melihat kedua gudang di Tenant 1, tidak melihat Tenant 2
        $ownerRes = $this->actingAs($ctx['owner1'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->getJson('/api/v2/inventory/alerts/low-stock')
            ->assertStatus(200);

        $ownerWhIds = collect($ownerRes->json('data'))->pluck('warehouse_id')->all();
        $this->assertContains($ctx['wh1A'], $ownerWhIds);
        $this->assertContains($ctx['wh1B'], $ownerWhIds);
        $this->assertNotContains($ctx['wh2A'], $ownerWhIds);
    }

    public function test_2_3_4_stock_opname_scoped_to_user_branches_and_revalidated_on_adjust(): void
    {
        $ctx = $this->seedEnvironment();

        DB::table('inventory_balances')->insert([
            [
                'tenant_id' => $ctx['tenant1Id'],
                'warehouse_id' => $ctx['wh1A'],
                'product_variant_id' => $ctx['variantId'],
                'on_hand_qty' => 10,
                'reserved_qty' => 0,
                'available_qty' => 10,
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $ctx['tenant1Id'],
                'warehouse_id' => $ctx['wh1B'],
                'product_variant_id' => $ctx['variantId'],
                'on_hand_qty' => 10,
                'reserved_qty' => 0,
                'available_qty' => 10,
                'updated_at' => now(),
            ],
        ]);

        // Owner membuat sesi opname di Gudang A dan Gudang B
        $scA = $this->actingAs($ctx['owner1'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->postJson('/api/v2/inventory/stock-counts', [
                'warehouse_id' => $ctx['wh1A'],
                'variant_ids' => [$ctx['variantId']],
            ])->assertStatus(201)->json('data');

        $scB = $this->actingAs($ctx['owner1'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->postJson('/api/v2/inventory/stock-counts', [
                'warehouse_id' => $ctx['wh1B'],
                'variant_ids' => [$ctx['variantId']],
            ])->assertStatus(201)->json('data');

        // 2. User A hanya melihat sesi opname Gudang A di daftar
        $listRes = $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->getJson('/api/v2/inventory/stock-counts')
            ->assertStatus(200);

        $sessionIds = collect($listRes->json('data.data'))->pluck('id')->all();
        $this->assertContains($scA['id'], $sessionIds);
        $this->assertNotContains($scB['id'], $sessionIds);

        // User A tidak bisa melihat detail opname Gudang B
        $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->getJson("/api/v2/inventory/stock-counts/{$scB['id']}")
            ->assertStatus(403);

        // 3. User A tidak bisa membuat atau mengubah opname Gudang B
        $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->postJson('/api/v2/inventory/stock-counts', [
                'warehouse_id' => $ctx['wh1B'],
                'variant_ids' => [$ctx['variantId']],
            ])->assertStatus(403);

        $itemBId = $scB['items'][0]['id'];
        $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->putJson("/api/v2/inventory/stock-counts/{$scB['id']}/items", [
                'items' => [['item_id' => $itemBId, 'counted_qty' => 8]],
            ])->assertStatus(403);

        // 4. User A tidak bisa adjust opname Gudang B
        $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->postJson("/api/v2/inventory/stock-counts/{$scB['id']}/adjust")
            ->assertStatus(403);

        // Re-validasi saat adjust: jika akses Cabang A dicabut setelah sesi A dibuat, adjust harus ditolak 403
        $itemAId = $scA['items'][0]['id'];
        $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->putJson("/api/v2/inventory/stock-counts/{$scA['id']}/items", [
                'items' => [['item_id' => $itemAId, 'counted_qty' => 9]],
            ])->assertStatus(200);

        DB::table('user_branch_access')
            ->where('tenant_id', $ctx['tenant1Id'])
            ->where('user_id', $ctx['userA']->id)
            ->delete();

        $this->actingAs($ctx['userA']->fresh(), 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->postJson("/api/v2/inventory/stock-counts/{$scA['id']}/adjust")
            ->assertStatus(403);

        // Owner tetap bisa melihat dan adjust
        $this->actingAs($ctx['owner1'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->postJson("/api/v2/inventory/stock-counts/{$scA['id']}/adjust")
            ->assertStatus(200);
    }

    public function test_5_transfers_list_only_shows_transfers_involving_user_branch(): void
    {
        $ctx = $this->seedEnvironment();

        DB::table('inventory_balances')->insert([
            [
                'tenant_id' => $ctx['tenant1Id'],
                'warehouse_id' => $ctx['wh1A'],
                'product_variant_id' => $ctx['variantId'],
                'on_hand_qty' => 20,
                'reserved_qty' => 0,
                'available_qty' => 20,
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $ctx['tenant1Id'],
                'warehouse_id' => $ctx['wh1B'],
                'product_variant_id' => $ctx['variantId'],
                'on_hand_qty' => 20,
                'reserved_qty' => 0,
                'available_qty' => 20,
                'updated_at' => now(),
            ],
        ]);

        // Transfer A -> B (melibatkan Cabang A)
        $trfAB = $this->actingAs($ctx['owner1'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->postJson('/api/v2/inventory/transfers', [
                'source_warehouse_id' => $ctx['wh1A'],
                'destination_warehouse_id' => $ctx['wh1B'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 2]],
            ])->assertStatus(201)->json('data');

        // Transfer B -> C (tidak melibatkan Cabang A)
        $trfBC = $this->actingAs($ctx['owner1'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->postJson('/api/v2/inventory/transfers', [
                'source_warehouse_id' => $ctx['wh1B'],
                'destination_warehouse_id' => $ctx['wh1C'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 2]],
            ])->assertStatus(201)->json('data');

        // User A hanya melihat trfAB, tidak melihat trfBC
        $userRes = $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->getJson('/api/v2/inventory/transfers')
            ->assertStatus(200);

        $userIds = collect($userRes->json('data.data'))->pluck('id')->all();
        $this->assertContains($trfAB['id'], $userIds);
        $this->assertNotContains($trfBC['id'], $userIds);

        // Owner melihat keduanya
        $ownerRes = $this->actingAs($ctx['owner1'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->getJson('/api/v2/inventory/transfers')
            ->assertStatus(200);

        $ownerIds = collect($ownerRes->json('data.data'))->pluck('id')->all();
        $this->assertContains($trfAB['id'], $ownerIds);
        $this->assertContains($trfBC['id'], $ownerIds);
    }

    public function test_6_7_8_9_procurement_orders_and_receipts_scoped_to_user_branches_and_tenant(): void
    {
        $ctx = $this->seedEnvironment();

        // Owner membuat PO di Cabang A, Cabang B, dan Owner2 membuat PO di Tenant 2
        $poA = $this->actingAs($ctx['owner1'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->withHeader('X-Branch-ID', (string) $ctx['branch1A'])
            ->postJson('/api/v2/procurement/orders', [
                'supplier_id' => $ctx['supplier1Id'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'ordered_qty' => 10, 'unit_price' => 10000]],
            ])->assertStatus(201)->json('data');

        $poB = $this->actingAs($ctx['owner1'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->withHeader('X-Branch-ID', (string) $ctx['branch1B'])
            ->postJson('/api/v2/procurement/orders', [
                'supplier_id' => $ctx['supplier1Id'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'ordered_qty' => 10, 'unit_price' => 10000]],
            ])->assertStatus(201)->json('data');

        $poT2 = $this->actingAs($ctx['owner2'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant2Id'])
            ->withHeader('X-Branch-ID', (string) $ctx['branch2A'])
            ->postJson('/api/v2/procurement/orders', [
                'supplier_id' => $ctx['supplier2Id'],
                'items' => [['product_variant_id' => $ctx['variant2Id'], 'ordered_qty' => 10, 'unit_price' => 10000]],
            ])->assertStatus(201)->json('data');

        // 6. User A hanya melihat PO Cabang A di daftar
        $ordersRes = $this->actingAs($ctx['userA'], 'sanctum')
            ->withoutHeader('X-Branch-ID')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->getJson('/api/v2/procurement/orders')
            ->assertStatus(200);

        $orderIds = collect($ordersRes->json('data.data'))->pluck('id')->all();
        $this->assertContains($poA['id'], $orderIds);
        $this->assertNotContains($poB['id'], $orderIds);
        $this->assertNotContains($poT2['id'], $orderIds);

        // User A tidak bisa melihat detail PO Cabang B (403) atau Tenant 2 (404)
        $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->getJson("/api/v2/procurement/orders/{$poB['id']}")
            ->assertStatus(403);

        $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->getJson("/api/v2/procurement/orders/{$poT2['id']}")
            ->assertStatus(404);

        // 7. User A tidak bisa menerima barang untuk PO Cabang B (meski tanpa X-Branch-ID)
        $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->postJson('/api/v2/procurement/receipts', [
                'purchase_order_id' => $poB['id'],
                'warehouse_id' => $ctx['wh1B'],
                'items' => [['purchase_order_item_id' => $poB['items'][0]['id'], 'received_qty' => 5]],
            ])->assertStatus(403);

        // Owner bisa menerima barang di Cabang A & B, dan User A hanya melihat GRN Cabang A
        $grA = $this->actingAs($ctx['owner1'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->postJson('/api/v2/procurement/receipts', [
                'purchase_order_id' => $poA['id'],
                'warehouse_id' => $ctx['wh1A'],
                'items' => [['purchase_order_item_id' => $poA['items'][0]['id'], 'received_qty' => 5]],
            ])->assertStatus(201)->json('data');

        $grB = $this->actingAs($ctx['owner1'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->postJson('/api/v2/procurement/receipts', [
                'purchase_order_id' => $poB['id'],
                'warehouse_id' => $ctx['wh1B'],
                'items' => [['purchase_order_item_id' => $poB['items'][0]['id'], 'received_qty' => 5]],
            ])->assertStatus(201)->json('data');

        $receiptsUserRes = $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->getJson('/api/v2/procurement/receipts')
            ->assertStatus(200);

        $userGrIds = collect($receiptsUserRes->json('data.data'))->pluck('id')->all();
        $this->assertContains($grA['id'], $userGrIds);
        $this->assertNotContains($grB['id'], $userGrIds);

        // 8. Owner tetap dapat mengakses PO & GRN seluruh cabang Tenant 1 (dan terisolasi dari Tenant 2)
        $ownerOrders = collect($this->actingAs($ctx['owner1'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->getJson('/api/v2/procurement/orders')
            ->assertStatus(200)
            ->json('data.data'))->pluck('id')->all();

        $this->assertContains($poA['id'], $ownerOrders);
        $this->assertContains($poB['id'], $ownerOrders);
        $this->assertNotContains($poT2['id'], $ownerOrders);
    }
}
