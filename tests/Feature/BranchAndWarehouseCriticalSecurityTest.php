<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Inventory\Application\Services\InventoryService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BranchAndWarehouseCriticalSecurityTest extends TestCase
{
    use DatabaseTransactions;

    private function seedTwoTenants(): array
    {
        $suffix = substr((string) uniqid('', true), -6);

        $owner1 = User::factory()->create([
            'email' => "owner1-bw-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);
        $tenant1Id = DB::table('tenants')->insertGetId([
            'name' => "Toko Satu {$suffix}",
            'slug' => "toko-satu-{$suffix}",
            'business_code' => 'T1-' . strtoupper($suffix),
            'email' => "t1-{$suffix}@example.test",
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
            'branch_code' => 'B1A-' . strtoupper($suffix),
            'name' => 'Cabang 1A',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $branch1B = DB::table('branches')->insertGetId([
            'tenant_id' => $tenant1Id,
            'branch_code' => 'B1B-' . strtoupper($suffix),
            'name' => 'Cabang 1B',
            'is_main_branch' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $wh1A = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenant1Id,
            'branch_id' => $branch1A,
            'warehouse_code' => 'WH1A-' . strtoupper($suffix),
            'name' => 'Gudang 1A',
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
            'name' => 'Gudang 1B',
            'warehouse_type' => 'sales',
            'is_default' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $owner2 = User::factory()->create([
            'email' => "owner2-bw-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);
        $tenant2Id = DB::table('tenants')->insertGetId([
            'name' => "Toko Dua {$suffix}",
            'slug' => "toko-dua-{$suffix}",
            'business_code' => 'T2-' . strtoupper($suffix),
            'email' => "t2-{$suffix}@example.test",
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
            'branch_code' => 'B2A-' . strtoupper($suffix),
            'name' => 'Cabang 2A',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $wh2A = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenant2Id,
            'branch_id' => $branch2A,
            'warehouse_code' => 'WH2A-' . strtoupper($suffix),
            'name' => 'Gudang 2A',
            'warehouse_type' => 'sales',
            'is_default' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $variantId = (int) DB::table('product_variants')
            ->where('tenant_id', 1)
            ->orderBy('id')
            ->value('id');
        $this->assertGreaterThan(0, $variantId);

        return compact(
            'suffix',
            'owner1',
            'tenant1Id',
            'branch1A',
            'branch1B',
            'wh1A',
            'wh1B',
            'owner2',
            'tenant2Id',
            'branch2A',
            'wh2A',
            'variantId'
        );
    }

    public function test_1_regular_user_without_branch_assignment_is_denied_by_default(): void
    {
        $ctx = $this->seedTwoTenants();

        foreach (['cashier', 'supervisor', 'admin'] as $role) {
            $user = User::factory()->create([
                'email' => "{$role}-nobranch-{$ctx['suffix']}@example.test",
                'role' => $role,
                'status' => 'active',
            ]);
            DB::table('tenant_users')->insert([
                'tenant_id' => $ctx['tenant1Id'],
                'user_id' => $user->id,
                'membership_status' => 'active',
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->assertFalse($user->canAccessBranch($ctx['branch1A'], $ctx['tenant1Id']));
            $this->assertFalse($user->canAccessBranch($ctx['branch1B'], $ctx['tenant1Id']));
            $this->assertSame([], $user->accessibleBranchIds($ctx['tenant1Id']));

            $this->actingAs($user, 'sanctum')
                ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
                ->withHeader('X-Branch-ID', (string) $ctx['branch1A'])
                ->getJson('/api/v2/inventory/balances')
                ->assertStatus(403);
        }
    }

    public function test_2_user_assigned_to_branch_a_cannot_access_branch_b(): void
    {
        $ctx = $this->seedTwoTenants();

        $staff = User::factory()->create([
            'email' => "staff-a-{$ctx['suffix']}@example.test",
            'role' => 'admin',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $ctx['tenant1Id'],
            'user_id' => $staff->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_branch_access')->insert([
            'tenant_id' => $ctx['tenant1Id'],
            'user_id' => $staff->id,
            'branch_id' => $ctx['branch1A'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertTrue($staff->canAccessBranch($ctx['branch1A'], $ctx['tenant1Id']));
        $this->assertFalse($staff->canAccessBranch($ctx['branch1B'], $ctx['tenant1Id']));
        $this->assertSame([$ctx['branch1A']], $staff->accessibleBranchIds($ctx['tenant1Id']));

        $this->actingAs($staff, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->withHeader('X-Branch-ID', (string) $ctx['branch1B'])
            ->getJson('/api/v2/inventory/balances')
            ->assertStatus(403);
    }

    public function test_3_owner_can_access_all_branches_of_own_tenant(): void
    {
        $ctx = $this->seedTwoTenants();

        $this->assertNull($ctx['owner1']->accessibleBranchIds($ctx['tenant1Id']));
        $this->assertTrue($ctx['owner1']->canAccessBranch($ctx['branch1A'], $ctx['tenant1Id']));
        $this->assertTrue($ctx['owner1']->canAccessBranch($ctx['branch1B'], $ctx['tenant1Id']));
        $this->assertFalse($ctx['owner1']->canAccessBranch($ctx['branch2A'], $ctx['tenant1Id']));
    }

    public function test_4_and_5_transfer_from_or_to_foreign_tenant_warehouse_is_rejected(): void
    {
        $ctx = $this->seedTwoTenants();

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
                'tenant_id' => $ctx['tenant2Id'],
                'warehouse_id' => $ctx['wh2A'],
                'product_variant_id' => $ctx['variantId'],
                'on_hand_qty' => 20,
                'reserved_qty' => 0,
                'available_qty' => 20,
                'updated_at' => now(),
            ],
        ]);

        // Controller: transfer FROM foreign tenant warehouse
        $this->actingAs($ctx['owner1'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->postJson('/api/v2/inventory/transfers', [
                'source_warehouse_id' => $ctx['wh2A'],
                'destination_warehouse_id' => $ctx['wh1A'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 2]],
            ])
            ->assertStatus(422);

        // Controller: transfer TO foreign tenant warehouse
        $this->actingAs($ctx['owner1'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->postJson('/api/v2/inventory/transfers', [
                'source_warehouse_id' => $ctx['wh1A'],
                'destination_warehouse_id' => $ctx['wh2A'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 2]],
            ])
            ->assertStatus(422);

        // Service-level guard: direct call must also reject
        $service = app(InventoryService::class);
        $this->expectException(ValidationException::class);
        $service->createStockTransfer(
            tenantId: $ctx['tenant1Id'],
            sourceWarehouseId: $ctx['wh1A'],
            destWarehouseId: $ctx['wh2A'],
            items: [['product_variant_id' => $ctx['variantId'], 'quantity' => 1]],
            userId: $ctx['owner1']->id
        );
    }

    public function test_6_transfer_by_user_without_branch_access_is_rejected(): void
    {
        $ctx = $this->seedTwoTenants();

        DB::table('inventory_balances')->insert([
            'tenant_id' => $ctx['tenant1Id'],
            'warehouse_id' => $ctx['wh1A'],
            'product_variant_id' => $ctx['variantId'],
            'on_hand_qty' => 20,
            'reserved_qty' => 0,
            'available_qty' => 20,
            'updated_at' => now(),
        ]);

        $branchAdmin = User::factory()->create([
            'email' => "admin-a-{$ctx['suffix']}@example.test",
            'role' => 'admin',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $ctx['tenant1Id'],
            'user_id' => $branchAdmin->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_branch_access')->insert([
            'tenant_id' => $ctx['tenant1Id'],
            'user_id' => $branchAdmin->id,
            'branch_id' => $ctx['branch1A'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Transfer ke cabang 1B yang tidak diakses user harus ditolak 403
        $this->actingAs($branchAdmin, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->postJson('/api/v2/inventory/transfers', [
                'source_warehouse_id' => $ctx['wh1A'],
                'destination_warehouse_id' => $ctx['wh1B'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 2]],
            ])
            ->assertStatus(403);
    }

    public function test_7_and_8_create_and_update_warehouse_enforces_tenant_and_branch_access(): void
    {
        $ctx = $this->seedTwoTenants();

        // 7. Pembuatan gudang dengan branch_id milik tenant lain ditolak (422)
        $this->actingAs($ctx['owner1'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->postJson('/api/v2/inventory/warehouses', [
                'warehouse_code' => 'WH-FOREIGN-' . strtoupper($ctx['suffix']),
                'name' => 'Gudang Lintas Tenant',
                'branch_id' => $ctx['branch2A'],
                'warehouse_type' => 'storage',
            ])
            ->assertStatus(422);

        // 8. Pembuatan gudang pada cabang yang tidak dapat diakses pengguna ditolak (403)
        $branchAdmin = User::factory()->create([
            'email' => "admin-wh-{$ctx['suffix']}@example.test",
            'role' => 'admin',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $ctx['tenant1Id'],
            'user_id' => $branchAdmin->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_branch_access')->insert([
            'tenant_id' => $ctx['tenant1Id'],
            'user_id' => $branchAdmin->id,
            'branch_id' => $ctx['branch1A'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($branchAdmin, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->postJson('/api/v2/inventory/warehouses', [
                'warehouse_code' => 'WH-FORBID-' . strtoupper($ctx['suffix']),
                'name' => 'Gudang Cabang B',
                'branch_id' => $ctx['branch1B'],
                'warehouse_type' => 'storage',
            ])
            ->assertStatus(403);

        // Pembaruan gudang existing ke cabang yang tidak dapat diakses pengguna ditolak (403)
        $this->actingAs($branchAdmin, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->putJson("/api/v2/inventory/warehouses/{$ctx['wh1A']}", [
                'warehouse_code' => 'WH1A-' . strtoupper($ctx['suffix']),
                'name' => 'Gudang 1A Pindah Cabang',
                'branch_id' => $ctx['branch1B'],
                'warehouse_type' => 'sales',
                'is_default' => true,
                'status' => 'active',
            ])
            ->assertStatus(403);
    }
}
