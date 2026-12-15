<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Inventory\Domain\Models\Warehouse;
use App\Modules\SaaS\Domain\Models\Branch;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SharedWarehouseStage2AuthorizationAndMappingTest extends TestCase
{
    use DatabaseTransactions;

    private function seedEnvironment(): array
    {
        $suffix = substr((string) uniqid('', true), -6);

        $owner1 = User::factory()->create([
            'email' => "owner1-s2-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);
        $tenant1Id = DB::table('tenants')->insertGetId([
            'name' => "Toko S2 Satu {$suffix}",
            'slug' => "toko-s2-satu-{$suffix}",
            'business_code' => 'S2-' . strtoupper($suffix),
            'email' => "s2-{$suffix}@example.test",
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

        $branchA = DB::table('branches')->insertGetId([
            'tenant_id' => $tenant1Id,
            'branch_code' => 'S2A-' . strtoupper($suffix),
            'name' => 'Food Truck A',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $branchB = DB::table('branches')->insertGetId([
            'tenant_id' => $tenant1Id,
            'branch_code' => 'S2B-' . strtoupper($suffix),
            'name' => 'Food Truck B',
            'is_main_branch' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $whPusat = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenant1Id,
            'branch_id' => null,
            'warehouse_code' => 'WHP-' . strtoupper($suffix),
            'name' => 'Gudang Pusat Surabaya',
            'warehouse_type' => 'storage',
            'is_default' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $whLokalA = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenant1Id,
            'branch_id' => null,
            'warehouse_code' => 'WHLA-' . strtoupper($suffix),
            'name' => 'Gudang Lokal A',
            'warehouse_type' => 'sales',
            'is_default' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Tenant 2
        $owner2 = User::factory()->create([
            'email' => "owner2-s2-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);
        $tenant2Id = DB::table('tenants')->insertGetId([
            'name' => "Toko S2 Dua {$suffix}",
            'slug' => "toko-s2-dua-{$suffix}",
            'business_code' => 'S2B-' . strtoupper($suffix),
            'email' => "s2b-{$suffix}@example.test",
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
        $branch2 = DB::table('branches')->insertGetId([
            'tenant_id' => $tenant2Id,
            'branch_code' => 'S2T2-' . strtoupper($suffix),
            'name' => 'Cabang T2',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $wh2 = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenant2Id,
            'branch_id' => $branch2,
            'warehouse_code' => 'WHT2-' . strtoupper($suffix),
            'name' => 'Gudang T2',
            'warehouse_type' => 'sales',
            'is_default' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $superAdmin = User::factory()->create([
            'email' => "sa-s2-{$suffix}@example.test",
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        return compact(
            'suffix',
            'owner1',
            'superAdmin',
            'tenant1Id',
            'branchA',
            'branchB',
            'whPusat',
            'whLokalA',
            'owner2',
            'tenant2Id',
            'branch2',
            'wh2'
        );
    }

    public function test_many_to_many_mapping_shared_default_and_detach_preserves_warehouse(): void
    {
        $ctx = $this->seedEnvironment();

        // 1 & 2 & 3: Hubungkan Gudang Pusat ke Cabang A (default) dan Cabang B (default)
        $mapPusatA = $this->actingAs($ctx['owner1'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->postJson('/api/v2/inventory/branch-warehouses', [
                'branch_id' => $ctx['branchA'],
                'warehouse_id' => $ctx['whPusat'],
                'is_default' => true,
            ])
            ->assertStatus(201)
            ->json('data');

        $mapPusatB = $this->actingAs($ctx['owner1'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->postJson('/api/v2/inventory/branch-warehouses', [
                'branch_id' => $ctx['branchB'],
                'warehouse_id' => $ctx['whPusat'],
                'is_default' => true,
            ])
            ->assertStatus(201)
            ->json('data');

        // Duplikasi mapping ditolak 422
        $this->actingAs($ctx['owner1'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->postJson('/api/v2/inventory/branch-warehouses', [
                'branch_id' => $ctx['branchA'],
                'warehouse_id' => $ctx['whPusat'],
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_DUPLICATE_BRANCH_WAREHOUSE');

        // 4: Tambahkan Gudang Lokal A sebagai default baru Cabang A -> default Cabang A pindah ke whLokalA, Cabang B tetap whPusat
        $mapLokalA = $this->actingAs($ctx['owner1'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->postJson('/api/v2/inventory/branch-warehouses', [
                'branch_id' => $ctx['branchA'],
                'warehouse_id' => $ctx['whLokalA'],
                'is_default' => true,
            ])
            ->assertStatus(201)
            ->json('data');

        $this->assertFalse((bool) DB::table('branch_warehouse')->where('id', $mapPusatA['id'])->value('is_default'));
        $this->assertTrue((bool) DB::table('branch_warehouse')->where('id', $mapLokalA['id'])->value('is_default'));
        $this->assertTrue((bool) DB::table('branch_warehouse')->where('id', $mapPusatB['id'])->value('is_default'));

        // Relasi Eloquent Branch::warehouses() & Warehouse::branches()
        $branchModel = Branch::withoutGlobalScopes()->findOrFail($ctx['branchA']);
        $this->assertCount(2, $branchModel->warehouses()->get());

        $whModel = Warehouse::withoutGlobalScopes()->findOrFail($ctx['whPusat']);
        $this->assertCount(2, $whModel->branches()->get());

        // 5: Penolakan mapping lintas tenant (422)
        $this->actingAs($ctx['owner1'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->postJson('/api/v2/inventory/branch-warehouses', [
                'branch_id' => $ctx['branchA'],
                'warehouse_id' => $ctx['wh2'],
            ])
            ->assertStatus(422);

        // 11: Melepas mapping tidak menghapus gudang
        $this->actingAs($ctx['owner1'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->deleteJson("/api/v2/inventory/branch-warehouses/{$mapPusatA['id']}")
            ->assertStatus(200);

        $this->assertDatabaseHas('warehouses', ['id' => $ctx['whPusat']]);
        $this->assertDatabaseMissing('branch_warehouse', ['id' => $mapPusatA['id']]);
    }

    public function test_user_warehouse_authorization_intersection_owner_and_super_admin(): void
    {
        $ctx = $this->seedEnvironment();

        // Hubungkan whPusat ke branchA & branchB
        $this->actingAs($ctx['owner1'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->postJson('/api/v2/inventory/branch-warehouses', [
                'branch_id' => $ctx['branchA'],
                'warehouse_id' => $ctx['whPusat'],
                'is_default' => true,
            ])->assertStatus(201);

        $this->actingAs($ctx['owner1'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->postJson('/api/v2/inventory/branch-warehouses', [
                'branch_id' => $ctx['branchB'],
                'warehouse_id' => $ctx['whPusat'],
                'is_default' => true,
            ])->assertStatus(201);

        // User 1: punya akses branchA, TIDAK punya akses gudang -> ditolak (default-deny)
        $userNoWh = User::factory()->create([
            'email' => "nowh-s2-{$ctx['suffix']}@example.test",
            'role' => 'cashier',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $ctx['tenant1Id'],
            'user_id' => $userNoWh->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_branch_access')->insert([
            'tenant_id' => $ctx['tenant1Id'],
            'user_id' => $userNoWh->id,
            'branch_id' => $ctx['branchA'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertFalse($userNoWh->canAccessWarehouse($ctx['whPusat'], null, $ctx['tenant1Id']));
        $this->assertFalse($userNoWh->canAccessWarehouse($ctx['whPusat'], $ctx['branchA'], $ctx['tenant1Id']));
        $this->assertSame([], $userNoWh->accessibleWarehouseIds($ctx['tenant1Id']));

        // User 2: punya akses whPusat via API StoreSettings, tetapi TIDAK punya akses branchB -> boleh di branchA, ditolak di branchB
        $this->actingAs($ctx['owner1'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->putJson("/api/v2/saas/store-settings/employees/{$userNoWh->id}/warehouses", [
                'warehouse_ids' => [$ctx['whPusat']],
            ])
            ->assertStatus(200);

        $this->assertTrue($userNoWh->canAccessWarehouse($ctx['whPusat'], $ctx['branchA'], $ctx['tenant1Id']));
        $this->assertFalse($userNoWh->canAccessWarehouse($ctx['whPusat'], $ctx['branchB'], $ctx['tenant1Id']));
        $this->assertSame([$ctx['whPusat']], $userNoWh->accessibleWarehouseIds($ctx['tenant1Id']));

        // User 3: punya akses gudang whPusat, tetapi TIDAK punya akses cabang sama sekali -> ditolak
        $userNoBranch = User::factory()->create([
            'email' => "nobr-s2-{$ctx['suffix']}@example.test",
            'role' => 'cashier',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $ctx['tenant1Id'],
            'user_id' => $userNoBranch->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_warehouse_access')->insert([
            'tenant_id' => $ctx['tenant1Id'],
            'user_id' => $userNoBranch->id,
            'warehouse_id' => $ctx['whPusat'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertFalse($userNoBranch->canAccessWarehouse($ctx['whPusat'], null, $ctx['tenant1Id']));
        $this->assertSame([], $userNoBranch->accessibleWarehouseIds($ctx['tenant1Id']));

        // Owner: akses penuh dalam tenant (null saat branchId null), tetapi ditolak untuk gudang tenant 2
        $this->assertNull($ctx['owner1']->accessibleWarehouseIds($ctx['tenant1Id']));
        $this->assertTrue($ctx['owner1']->canAccessWarehouse($ctx['whPusat'], null, $ctx['tenant1Id']));
        $this->assertFalse($ctx['owner1']->canAccessWarehouse($ctx['whLokalA'], $ctx['branchA'], $ctx['tenant1Id'])); // belum ada mapping
        $this->assertFalse($ctx['owner1']->canAccessWarehouse($ctx['wh2'], null, $ctx['tenant1Id']));

        // Super_admin: dibatasi ke tenant yang sedang dikelola bila expectedTenantId diberikan
        $this->assertNull($ctx['superAdmin']->accessibleWarehouseIds($ctx['tenant1Id']));
        $this->assertTrue($ctx['superAdmin']->canAccessWarehouse($ctx['whPusat'], null, $ctx['tenant1Id']));
        $this->assertFalse($ctx['superAdmin']->canAccessWarehouse($ctx['wh2'], null, $ctx['tenant1Id']));
    }
}
