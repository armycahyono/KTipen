<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NotificationFeedTest extends TestCase
{
    use DatabaseTransactions;

    public function test_notifications_respect_role_isolation_and_read_state(): void
    {
        $owner = User::create([
            'name' => 'Owner Notif',
            'email' => 'owner.notif.' . uniqid() . '@salampos.test',
            'password' => Hash::make('secret123'),
            'role' => 'owner',
            'status' => 'active',
        ]);

        $cashier = User::create([
            'name' => 'Kasir Notif',
            'email' => 'kasir.notif.' . uniqid() . '@salampos.test',
            'password' => Hash::make('secret123'),
            'role' => 'cashier',
            'status' => 'active',
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => 'Toko Notif Test',
            'slug' => 'toko-notif-' . uniqid(),
            'email' => 'toko.notif.' . uniqid() . '@salampos.test',
            'phone' => '081234567890',
            'business_code' => 'NT' . rand(1000, 9999),
            'owner_user_id' => $owner->id,
            'status' => 'active',
            'currency' => 'IDR',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branchId = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'BR-01',
            'name' => 'Cabang Utama',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $warehouseId = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'warehouse_code' => 'WH-01',
            'name' => 'Gudang Utama',
            'is_default' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('tenant_users')->insert([
            ['tenant_id' => $tenantId, 'user_id' => $owner->id, 'created_at' => now(), 'updated_at' => now()],
            ['tenant_id' => $tenantId, 'user_id' => $cashier->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        DB::table('user_branch_access')->insert([
            ['tenant_id' => $tenantId, 'user_id' => $owner->id, 'branch_id' => $branchId, 'created_at' => now(), 'updated_at' => now()],
            ['tenant_id' => $tenantId, 'user_id' => $cashier->id, 'branch_id' => $branchId, 'created_at' => now(), 'updated_at' => now()],
        ]);

        DB::table('user_warehouse_access')->insert([
            ['tenant_id' => $tenantId, 'user_id' => $owner->id, 'warehouse_id' => $warehouseId, 'created_at' => now(), 'updated_at' => now()],
            ['tenant_id' => $tenantId, 'user_id' => $cashier->id, 'warehouse_id' => $warehouseId, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $unitId = DB::table('units')->insertGetId([
            'tenant_id' => $tenantId,
            'unit_name' => 'Pcs',
            'unit_symbol' => 'pcs',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $categoryId = DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Umum',
            'slug' => 'umum-' . uniqid(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $productId = DB::table('products')->insertGetId([
            'tenant_id' => $tenantId,
            'product_category_id' => $categoryId,
            'product_code' => 'PRD-' . rand(100, 999),
            'product_name' => 'Gula Pasir Test',
            'slug' => 'gula-pasir-' . uniqid(),
            'product_type' => 'goods',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $variantId = DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenantId,
            'product_id' => $productId,
            'base_unit_id' => $unitId,
            'sku' => 'SKU-NOTIF-' . rand(100, 999),
            'variant_name' => 'Default',
            'is_default' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $balanceId = DB::table('inventory_balances')->insertGetId([
            'tenant_id' => $tenantId,
            'warehouse_id' => $warehouseId,
            'product_variant_id' => $variantId,
            'on_hand_qty' => 2,
            'available_qty' => 2,
            'min_stock_qty' => 5,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 1. Owner melihat peringatan stok menipis
        Sanctum::actingAs($owner, ["tenant:{$tenantId}", "branch:{$branchId}", 'role:owner']);
        $ownerRes = $this->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->getJson('/api/v2/saas/notifications');

        $ownerRes->assertOk();
        $ownerNotifs = $ownerRes->json('data.notifications');
        $this->assertNotEmpty($ownerNotifs);
        $this->assertTrue(collect($ownerNotifs)->contains('id', "low_stock:{$balanceId}"));
        $this->assertGreaterThanOrEqual(1, (int) $ownerRes->json('data.unread_count'));

        // 2. Tandai sudah dibaca oleh Owner
        $this->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->postJson('/api/v2/saas/notifications/read', [
                'notification_key' => "low_stock:{$balanceId}",
            ])
            ->assertOk();

        $afterRead = $this->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->getJson('/api/v2/saas/notifications');
        $afterRead->assertOk();
        $lowStockItem = collect($afterRead->json('data.notifications'))->firstWhere('id', "low_stock:{$balanceId}");
        $this->assertFalse((bool) ($lowStockItem['unread'] ?? true));

        // 3. Kasir tidak menerima notifikasi stok menipis
        Sanctum::actingAs($cashier, ["tenant:{$tenantId}", "branch:{$branchId}", 'role:cashier']);
        $cashierRes = $this->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->getJson('/api/v2/saas/notifications');

        $cashierRes->assertOk();
        $this->assertFalse(
            collect($cashierRes->json('data.notifications'))->contains('id', "low_stock:{$balanceId}")
        );
    }
}
