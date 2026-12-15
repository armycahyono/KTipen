<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SharedWarehouseStage1MigrationAndEntitlementTest extends TestCase
{
    use DatabaseTransactions;

    private function runBackfillMigration(): void
    {
        $migration = require base_path('app/Modules/SaaS/Database/Migrations/2026_12_05_000003_backfill_branch_warehouse_and_user_warehouse_access.php');
        $migration->up();
    }

    public function test_1_and_2_tables_branch_warehouse_and_user_warehouse_access_exist(): void
    {
        $this->assertTrue(Schema::hasTable('branch_warehouse'));
        $this->assertTrue(Schema::hasColumns('branch_warehouse', [
            'id', 'tenant_id', 'branch_id', 'warehouse_id', 'is_default', 'status', 'created_at', 'updated_at',
        ]));

        $this->assertTrue(Schema::hasTable('user_warehouse_access'));
        $this->assertTrue(Schema::hasColumns('user_warehouse_access', [
            'id', 'tenant_id', 'user_id', 'warehouse_id', 'created_at', 'updated_at',
        ]));
    }

    public function test_3_to_8_backfill_maps_branch_warehouses_deduplicates_default_skips_null_and_preserves_history(): void
    {
        $suffix = substr((string) uniqid('', true), -6);

        $owner = User::factory()->create([
            'email' => "owner-s1-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);
        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko S1 {$suffix}",
            'slug' => "toko-s1-{$suffix}",
            'business_code' => 'S1-' . strtoupper($suffix),
            'email' => "s1-{$suffix}@example.test",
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

        $branchA = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'S1A-' . strtoupper($suffix),
            'name' => 'Cabang A',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $branchB = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'S1B-' . strtoupper($suffix),
            'name' => 'Cabang B',
            'is_main_branch' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Dua gudang di Cabang A sama-sama is_default=true -> hanya whA1 (ID terkecil) yang jadi default
        $whA1 = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchA,
            'warehouse_code' => 'WHA1-' . strtoupper($suffix),
            'name' => 'Gudang A1',
            'warehouse_type' => 'sales',
            'is_default' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $whA2 = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchA,
            'warehouse_code' => 'WHA2-' . strtoupper($suffix),
            'name' => 'Gudang A2',
            'warehouse_type' => 'storage',
            'is_default' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $whB1 = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchB,
            'warehouse_code' => 'WHB1-' . strtoupper($suffix),
            'name' => 'Gudang B1',
            'warehouse_type' => 'sales',
            'is_default' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        // Gudang branch_id = NULL tidak boleh otomatis dipetakan
        $whNull = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => null,
            'warehouse_code' => 'WHN-' . strtoupper($suffix),
            'name' => 'Gudang Tanpa Cabang',
            'warehouse_type' => 'storage',
            'is_default' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Karyawan non-owner dengan akses Cabang A saja, dan owner
        $staffA = User::factory()->create([
            'email' => "staffa-s1-{$suffix}@example.test",
            'role' => 'cashier',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $staffA->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_branch_access')->insert([
            [
                'tenant_id' => $tenantId,
                'user_id' => $staffA->id,
                'branch_id' => $branchA,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenantId,
                'user_id' => $owner->id,
                'branch_id' => $branchA,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        // Catat saldo historis sebelum backfill
        $variantId = (int) DB::table('product_variants')
            ->where('tenant_id', 1)
            ->orderBy('id')
            ->value('id');
        DB::table('inventory_balances')->insert([
            'tenant_id' => $tenantId,
            'warehouse_id' => $whNull,
            'product_variant_id' => $variantId,
            'on_hand_qty' => 77,
            'reserved_qty' => 0,
            'available_qty' => 77,
            'updated_at' => now(),
        ]);

        // Jalankan backfill dua kali untuk menguji idempotensi
        $this->runBackfillMigration();
        $this->runBackfillMigration();

        // 3 & 5: Gudang Cabang A & B ter-backfill dan default Cabang A terdeduplikasi ke whA1
        $this->assertDatabaseHas('branch_warehouse', [
            'tenant_id' => $tenantId,
            'branch_id' => $branchA,
            'warehouse_id' => $whA1,
            'is_default' => 1,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('branch_warehouse', [
            'tenant_id' => $tenantId,
            'branch_id' => $branchA,
            'warehouse_id' => $whA2,
            'is_default' => 0,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('branch_warehouse', [
            'tenant_id' => $tenantId,
            'branch_id' => $branchB,
            'warehouse_id' => $whB1,
            'is_default' => 1,
            'status' => 'active',
        ]);

        // 4: Gudang branch_id NULL tidak dipetakan & kolom branch_id tetap null
        $this->assertDatabaseMissing('branch_warehouse', [
            'tenant_id' => $tenantId,
            'warehouse_id' => $whNull,
        ]);
        $this->assertNull(DB::table('warehouses')->where('id', $whNull)->value('branch_id'));

        // 6: Tidak ada duplikasi
        $this->assertSame(
            3,
            DB::table('branch_warehouse')->where('tenant_id', $tenantId)->count()
        );

        // 7: Staff A hanya mendapat akses gudang Cabang A (whA1, whA2), tidak whB1/whNull; owner tidak di-backfill ke user_warehouse_access
        $staffWhIds = DB::table('user_warehouse_access')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $staffA->id)
            ->pluck('warehouse_id')
            ->map(fn ($id) => (int) $id)
            ->sort()
            ->values()
            ->all();
        $this->assertSame([$whA1, $whA2], $staffWhIds);
        $this->assertDatabaseMissing('user_warehouse_access', [
            'tenant_id' => $tenantId,
            'user_id' => $owner->id,
        ]);

        // 8: Saldo stok tidak berubah
        $this->assertSame(
            77.0,
            (float) DB::table('inventory_balances')
                ->where('tenant_id', $tenantId)
                ->where('warehouse_id', $whNull)
                ->value('available_qty')
        );
    }

    public function test_9_max_warehouses_quota_enforced_with_addon_support(): void
    {
        $suffix = substr((string) uniqid('', true), -6);

        $owner = User::factory()->create([
            'email' => "owner-q-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);
        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko Quota {$suffix}",
            'slug' => "toko-quota-{$suffix}",
            'business_code' => 'SQ-' . strtoupper($suffix),
            'email' => "sq-{$suffix}@example.test",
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

        $planId = DB::table('subscription_plans')->insertGetId([
            'code' => 'WH-TEST-' . strtoupper($suffix),
            'name' => 'Plan Gudang Terbatas',
            'description' => 'Test plan',
            'price_monthly' => 100000,
            'price_yearly' => 1000000,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('plan_entitlements')->insert([
            ['subscription_plan_id' => $planId, 'entitlement_key' => 'max_branches', 'entitlement_value' => '2'],
            ['subscription_plan_id' => $planId, 'entitlement_key' => 'max_warehouses', 'entitlement_value' => '1'],
            ['subscription_plan_id' => $planId, 'entitlement_key' => 'max_cashiers', 'entitlement_value' => '5'],
        ]);
        DB::table('tenant_subscriptions')->insert([
            'tenant_id' => $tenantId,
            'subscription_plan_id' => $planId,
            'billing_cycle' => 'monthly',
            'status' => 'active',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addMonth()->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branchId = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'SQB-' . strtoupper($suffix),
            'name' => 'Cabang Quota',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Gudang pertama sukses (used 0 -> 1, max 1)
        $this->actingAs($owner, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->postJson('/api/v2/inventory/warehouses', [
                'warehouse_code' => 'WHQ1-' . strtoupper($suffix),
                'name' => 'Gudang Pertama',
                'branch_id' => $branchId,
            ])
            ->assertStatus(201);

        // Gudang kedua ditolak 422 ERR_QUOTA_WAREHOUSE_EXCEEDED
        $this->actingAs($owner, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->postJson('/api/v2/inventory/warehouses', [
                'warehouse_code' => 'WHQ2-' . strtoupper($suffix),
                'name' => 'Gudang Kedua',
                'branch_id' => $branchId,
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_QUOTA_WAREHOUSE_EXCEEDED');

        // Tambah addon_extra_warehouses = 1 -> gudang kedua diizinkan
        DB::table('tenant_settings')->insert([
            'tenant_id' => $tenantId,
            'setting_key' => 'addon_extra_warehouses',
            'setting_value' => '1',
            'setting_type' => 'integer',
            'is_encrypted' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($owner, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->postJson('/api/v2/inventory/warehouses', [
                'warehouse_code' => 'WHQ2-' . strtoupper($suffix),
                'name' => 'Gudang Kedua',
                'branch_id' => $branchId,
            ])
            ->assertStatus(201);
    }

    public function test_10_database_rejects_cross_tenant_branch_warehouse_relation(): void
    {
        $suffix = substr((string) uniqid('', true), -6);

        $owner1 = User::factory()->create(['email' => "o1-fk-{$suffix}@example.test", 'role' => 'owner', 'status' => 'active']);
        $owner2 = User::factory()->create(['email' => "o2-fk-{$suffix}@example.test", 'role' => 'owner', 'status' => 'active']);

        $t1 = DB::table('tenants')->insertGetId([
            'name' => "T1 FK {$suffix}", 'slug' => "t1-fk-{$suffix}", 'business_code' => 'F1-' . strtoupper($suffix),
            'email' => "t1fk-{$suffix}@example.test", 'phone' => '0811', 'timezone' => 'Asia/Jakarta', 'currency' => 'IDR',
            'owner_user_id' => $owner1->id, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $t2 = DB::table('tenants')->insertGetId([
            'name' => "T2 FK {$suffix}", 'slug' => "t2-fk-{$suffix}", 'business_code' => 'F2-' . strtoupper($suffix),
            'email' => "t2fk-{$suffix}@example.test", 'phone' => '0822', 'timezone' => 'Asia/Jakarta', 'currency' => 'IDR',
            'owner_user_id' => $owner2->id, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $b1 = DB::table('branches')->insertGetId([
            'tenant_id' => $t1, 'branch_code' => 'B1-' . strtoupper($suffix), 'name' => 'B1',
            'is_main_branch' => true, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $w2 = DB::table('warehouses')->insertGetId([
            'tenant_id' => $t2, 'branch_id' => null, 'warehouse_code' => 'W2-' . strtoupper($suffix), 'name' => 'W2',
            'warehouse_type' => 'sales', 'is_default' => true, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->expectException(QueryException::class);
        DB::table('branch_warehouse')->insert([
            'tenant_id' => $t1,
            'branch_id' => $b1,
            'warehouse_id' => $w2,
            'is_default' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
