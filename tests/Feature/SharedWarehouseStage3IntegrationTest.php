<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SharedWarehouseStage3IntegrationTest extends TestCase
{
    use DatabaseTransactions;

    private function seedEnvironment(): array
    {
        $suffix = substr((string) uniqid('', true), -6);

        $owner = User::factory()->create([
            'email' => "owner-s3-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);
        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko S3 {$suffix}",
            'slug' => "toko-s3-{$suffix}",
            'business_code' => 'S3-' . strtoupper($suffix),
            'email' => "s3-{$suffix}@example.test",
            'phone' => '0811111111',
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

        $branchA = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'S3A-' . strtoupper($suffix),
            'name' => 'Food Truck A',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $branchB = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'S3B-' . strtoupper($suffix),
            'name' => 'Food Truck B',
            'is_main_branch' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Gudang Pusat (shared oleh Cabang A dan Cabang B) + Gudang Eksklusif B + Gudang Unmapped
        $whShared = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => null,
            'warehouse_code' => 'WHS-' . strtoupper($suffix),
            'name' => 'Gudang Pusat Surabaya',
            'warehouse_type' => 'storage',
            'is_default' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $whOnlyB = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => null,
            'warehouse_code' => 'WHB-' . strtoupper($suffix),
            'name' => 'Gudang Lokal B',
            'warehouse_type' => 'sales',
            'is_default' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $whUnmapped = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => null,
            'warehouse_code' => 'WHU-' . strtoupper($suffix),
            'name' => 'Gudang Belum Terpetakan',
            'warehouse_type' => 'storage',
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

        // User A hanya akses branchA + whShared
        $userA = User::factory()->create([
            'email' => "usera-s3-{$suffix}@example.test",
            'role' => 'admin',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $userA->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_branch_access')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $userA->id,
            'branch_id' => $branchA,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_warehouse_access')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $userA->id,
            'warehouse_id' => $whShared,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Produk & Varian milik Tenant
        $catId = DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => "Kategori S3 {$suffix}",
            'slug' => "kat-s3-{$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $prodId = DB::table('products')->insertGetId([
            'tenant_id' => $tenantId,
            'product_category_id' => $catId,
            'product_code' => "P-S3-{$suffix}",
            'product_name' => "Produk S3 {$suffix}",
            'slug' => "p-s3-{$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $variantId = DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenantId,
            'product_id' => $prodId,
            'variant_name' => 'Default',
            'sku' => "V-S3-{$suffix}",
            'base_unit_id' => 1,
            'is_default' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $supplierId = DB::table('suppliers')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => 'SUP-S3-' . strtoupper($suffix),
            'name' => 'Supplier S3',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Tenant 2 untuk uji isolasi
        $owner2 = User::factory()->create([
            'email' => "owner2-s3-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);
        $tenant2Id = DB::table('tenants')->insertGetId([
            'name' => "Toko S3 Dua {$suffix}",
            'slug' => "toko-s3-dua-{$suffix}",
            'business_code' => 'S3B-' . strtoupper($suffix),
            'email' => "s3b-{$suffix}@example.test",
            'phone' => '0822222222',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'owner_user_id' => $owner2->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $whT2 = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenant2Id,
            'branch_id' => null,
            'warehouse_code' => 'WHT2-' . strtoupper($suffix),
            'name' => 'Gudang T2',
            'warehouse_type' => 'sales',
            'is_default' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return compact(
            'owner',
            'userA',
            'tenantId',
            'branchA',
            'branchB',
            'whShared',
            'whOnlyB',
            'whUnmapped',
            'variantId',
            'supplierId',
            'tenant2Id',
            'whT2'
        );
    }

    public function test_shared_warehouse_visibility_adjust_no_duplication_and_unmapped_rejection(): void
    {
        $ctx = $this->seedEnvironment();

        // User A melihat whShared di daftar gudang & catalog form options, tapi tidak melihat whOnlyB, whUnmapped, atau whT2
        $whList = collect($this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/inventory/warehouses')
            ->assertStatus(200)
            ->json('data'))->pluck('id')->all();

        $this->assertSame([$ctx['whShared']], $whList);

        $catWhList = collect($this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/catalog/form-options')
            ->assertStatus(200)
            ->json('data.warehouses'))->pluck('id')->all();

        $this->assertSame([$ctx['whShared']], $catWhList);

        // User A melakukan adjust stok di Cabang A tanpa warehouse_id -> otomatis masuk ke default branch_warehouse (whShared)
        $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->withHeader('X-Branch-ID', (string) $ctx['branchA'])
            ->postJson('/api/v2/inventory/adjust', [
                'product_variant_id' => $ctx['variantId'],
                'direction' => 'in',
                'quantity' => 10,
                'unit_cost' => 5000,
                'notes' => 'Stok awal dari cabang A',
            ])
            ->assertStatus(201);

        // Saldo whShared tidak terduplikasi meski terhubung ke Cabang A dan Cabang B
        $balances = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/inventory/balances')
            ->assertStatus(200)
            ->json('data.data');

        $this->assertCount(1, $balances);
        $this->assertSame($ctx['whShared'], (int) $balances[0]['warehouse_id']);
        $this->assertEquals(10.0, (float) $balances[0]['available_qty']);

        // Gudang unmapped ditolak untuk operasi cabang
        $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->withHeader('X-Branch-ID', (string) $ctx['branchA'])
            ->postJson('/api/v2/inventory/adjust', [
                'warehouse_id' => $ctx['whUnmapped'],
                'product_variant_id' => $ctx['variantId'],
                'direction' => 'in',
                'quantity' => 5,
            ])
            ->assertStatus(403);

        // User A ditolak mengakses gudang tenant lain
        $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/inventory/balances?warehouse_id=' . $ctx['whT2'])
            ->assertStatus(422);
    }

    public function test_procurement_grn_shared_warehouse_and_moving_average_cost_consistency(): void
    {
        $ctx = $this->seedEnvironment();

        // 1. Cabang A membuat PO -> terima 10 unit @ Rp 10.000 ke Gudang Pusat
        $poA = $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->withHeader('X-Branch-ID', (string) $ctx['branchA'])
            ->postJson('/api/v2/procurement/orders', [
                'supplier_id' => $ctx['supplierId'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'ordered_qty' => 10, 'unit_price' => 10000]],
            ])
            ->assertStatus(201)
            ->json('data');

        $this->assertSame($ctx['branchA'], (int) $poA['branch_id']);

        $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/procurement/receipts', [
                'purchase_order_id' => $poA['id'],
                'warehouse_id' => $ctx['whShared'],
                'items' => [[
                    'purchase_order_item_id' => $poA['items'][0]['id'],
                    'received_qty' => 10,
                    'unit_cost' => 10000,
                ]],
            ])
            ->assertStatus(201);

        // 2. Cabang B membuat PO -> terima 10 unit @ Rp 20.000 ke Gudang Pusat yang SAMA
        $poB = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->withHeader('X-Branch-ID', (string) $ctx['branchB'])
            ->postJson('/api/v2/procurement/orders', [
                'supplier_id' => $ctx['supplierId'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'ordered_qty' => 10, 'unit_price' => 20000]],
            ])
            ->assertStatus(201)
            ->json('data');

        $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/procurement/receipts', [
                'purchase_order_id' => $poB['id'],
                'warehouse_id' => $ctx['whShared'],
                'items' => [[
                    'purchase_order_item_id' => $poB['items'][0]['id'],
                    'received_qty' => 10,
                    'unit_cost' => 20000,
                ]],
            ])
            ->assertStatus(201);

        // Verifikasi total stok Gudang Pusat = 20, dan MAC = (10*10.000 + 10*20.000)/20 = 15.000
        $balance = DB::table('inventory_balances')
            ->where('tenant_id', $ctx['tenantId'])
            ->where('warehouse_id', $ctx['whShared'])
            ->where('product_variant_id', $ctx['variantId'])
            ->first();
        $this->assertEquals(20.0, (float) $balance->on_hand_qty);

        $costBalance = DB::table('inventory_cost_balances')
            ->where('tenant_id', $ctx['tenantId'])
            ->where('warehouse_id', $ctx['whShared'])
            ->where('product_variant_id', $ctx['variantId'])
            ->first();
        $this->assertNotNull($costBalance);
        $this->assertEquals(15000.0, (float) $costBalance->moving_average_cost);

        // 3. PO Cabang A tidak boleh diterima ke gudang yang tidak terhubung dengan Cabang A (whOnlyB / whUnmapped)
        $poA2 = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->withHeader('X-Branch-ID', (string) $ctx['branchA'])
            ->postJson('/api/v2/procurement/orders', [
                'supplier_id' => $ctx['supplierId'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'ordered_qty' => 5, 'unit_price' => 10000]],
            ])
            ->assertStatus(201)
            ->json('data');

        $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/procurement/receipts', [
                'purchase_order_id' => $poA2['id'],
                'warehouse_id' => $ctx['whOnlyB'],
                'items' => [[
                    'purchase_order_item_id' => $poA2['items'][0]['id'],
                    'received_qty' => 5,
                ]],
            ])
            ->assertStatus(422);
    }

    public function test_stock_opname_and_transfer_validate_shared_warehouse_access(): void
    {
        $ctx = $this->seedEnvironment();

        DB::table('inventory_balances')->insert([
            'tenant_id' => $ctx['tenantId'],
            'warehouse_id' => $ctx['whShared'],
            'product_variant_id' => $ctx['variantId'],
            'on_hand_qty' => 15,
            'reserved_qty' => 0,
            'available_qty' => 15,
            'updated_at' => now(),
        ]);

        // Opname pada whShared oleh User A berhasil
        $scRes = $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/inventory/stock-counts', [
                'warehouse_id' => $ctx['whShared'],
                'variant_ids' => [$ctx['variantId']],
            ])
            ->assertStatus(201)
            ->json('data');

        $this->assertSame($ctx['whShared'], (int) $scRes['warehouse_id']);

        // User A tidak dapat membuat opname di whOnlyB
        $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/inventory/stock-counts', [
                'warehouse_id' => $ctx['whOnlyB'],
                'variant_ids' => [$ctx['variantId']],
            ])
            ->assertStatus(403);

        // User A tidak dapat transfer dari whShared ke whOnlyB (tidak punya akses whOnlyB)
        $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/inventory/transfers', [
                'source_warehouse_id' => $ctx['whShared'],
                'destination_warehouse_id' => $ctx['whOnlyB'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 2]],
            ])
            ->assertStatus(403);

        // Owner dapat transfer dari whShared ke whOnlyB
        $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/inventory/transfers', [
                'source_warehouse_id' => $ctx['whShared'],
                'destination_warehouse_id' => $ctx['whOnlyB'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 2]],
            ])
            ->assertStatus(201);
    }
}
