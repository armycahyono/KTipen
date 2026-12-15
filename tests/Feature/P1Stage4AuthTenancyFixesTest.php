<?php

namespace Tests\Feature;

use App\Core\Authorization\PermissionService;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class P1Stage4AuthTenancyFixesTest extends TestCase
{
    use DatabaseTransactions;

    private function createTenant(string $suffix, int $ownerId): array
    {
        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko Auth4 {$suffix}",
            'slug' => "toko-auth4-{$suffix}",
            'business_code' => 'A4-' . strtoupper($suffix),
            'email' => "toko-auth4-{$suffix}@example.test",
            'phone' => '081200000000',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'owner_user_id' => $ownerId,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branchAId = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => "Cabang A {$suffix}",
            'branch_code' => "A4A-{$suffix}",
            'branch_type' => 'store',
            'status' => 'active',
            'is_main_branch' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branchBId = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => "Cabang B {$suffix}",
            'branch_code' => "A4B-{$suffix}",
            'branch_type' => 'store',
            'status' => 'active',
            'is_main_branch' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return ['tenant_id' => $tenantId, 'branch_a_id' => $branchAId, 'branch_b_id' => $branchBId];
    }

    public function test_auth_01_and_02_store_settings_rejects_orphan_and_uses_tenant_scoped_role(): void
    {
        $sfx = substr((string) uniqid(), -6);

        // AUTH-01: User tanpa tenant tidak boleh jatuh ke tenant 1
        $orphan = User::factory()->create([
            'email' => "orphan-a4-{$sfx}@example.test",
            'role' => 'admin',
            'status' => 'active',
        ]);
        $this->actingAs($orphan, 'sanctum')
            ->withoutHeaders(['X-Tenant-ID', 'X-Branch-ID'])
            ->getJson('/api/v2/saas/store-settings')
            ->assertStatus(400);

        // AUTH-02: User dengan users.role = 'admin' (admin di Toko A) tetapi hanya 'cashier' di Toko B -> ditolak ubah pengaturan Toko B
        $ownerB = User::factory()->create(['email' => "ownerb-a4-{$sfx}@example.test", 'role' => 'owner', 'status' => 'active']);
        $tB = $this->createTenant($sfx . 'b', $ownerB->id);

        $multiUser = User::factory()->create([
            'email' => "multi-a4-{$sfx}@example.test",
            'role' => 'admin', // global role admin (dari Toko A)
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $tB['tenant_id'],
            'user_id' => $multiUser->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cashierRoleId = DB::table('roles')->insertGetId([
            'tenant_id' => $tB['tenant_id'],
            'name' => 'cashier',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_role_assignments')->insert([
            'tenant_id' => $tB['tenant_id'],
            'user_id' => $multiUser->id,
            'role_id' => $cashierRoleId,
            'branch_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($multiUser, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tB['tenant_id'])
            ->putJson('/api/v2/saas/store-settings/tax', [
                'tax_enabled' => true,
                'tax_name' => 'PPN',
                'tax_rate' => 11,
                'tax_inclusive' => false,
                'rounding_mode' => 0,
            ])
            ->assertStatus(403);
    }

    public function test_auth_03_and_04_role_and_permission_are_scoped_to_active_branch(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $owner = User::factory()->create(['email' => "owner-a4p-{$sfx}@example.test", 'role' => 'owner', 'status' => 'active']);
        $t = $this->createTenant($sfx . 'p', $owner->id);

        $staff = User::factory()->create([
            'email' => "staff-a4p-{$sfx}@example.test",
            'role' => 'cashier',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $t['tenant_id'],
            'user_id' => $staff->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $mgrRoleId = DB::table('roles')->insertGetId([
            'tenant_id' => $t['tenant_id'],
            'name' => 'manager',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $permId = DB::table('permissions')->insertGetId([
            'name' => "approve_discount_{$sfx}",
            'module_code' => 'sales',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('role_permissions')->insert([
            'role_id' => $mgrRoleId,
            'permission_id' => $permId,
        ]);

        // Role manager HANYA diberikan pada Cabang A, tidak pada Cabang B
        DB::table('user_role_assignments')->insert([
            'tenant_id' => $t['tenant_id'],
            'user_id' => $staff->id,
            'role_id' => $mgrRoleId,
            'branch_id' => $t['branch_a_id'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $permService = app(PermissionService::class);
        $ctxBranchA = $permService->resolveAccessContext($staff->id, $t['tenant_id'], $t['branch_a_id']);
        $ctxBranchB = $permService->resolveAccessContext($staff->id, $t['tenant_id'], $t['branch_b_id']);

        $this->assertTrue($ctxBranchA->hasPermission("approve_discount_{$sfx}"));
        $this->assertFalse($ctxBranchB->hasPermission("approve_discount_{$sfx}"));
        $this->assertContains('manager', $ctxBranchA->roles);
        $this->assertNotContains('manager', $ctxBranchB->roles);
    }

    public function test_auth_05_multi_tenant_login_requires_explicit_tenant_selection(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $user = User::factory()->create([
            'email' => "multi-login-{$sfx}@example.test",
            'password' => Hash::make('Rahasia123!'),
            'role' => 'owner',
            'status' => 'active',
        ]);

        $t1 = $this->createTenant($sfx . '1', $user->id);
        $t2 = $this->createTenant($sfx . '2', $user->id);

        foreach ([$t1['tenant_id'], $t2['tenant_id']] as $tid) {
            DB::table('tenant_users')->insert([
                'tenant_id' => $tid,
                'user_id' => $user->id,
                'membership_status' => 'active',
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Login tanpa tenant_id -> 409 ERR_TENANT_SELECTION_REQUIRED + daftar 2 tenant
        $this->postJson('/api/v2/auth/login', [
            'email' => $user->email,
            'password' => 'Rahasia123!',
        ])
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'ERR_TENANT_SELECTION_REQUIRED');

        // Login dengan tenant_id eksplisit -> 200
        $this->postJson('/api/v2/auth/login', [
            'email' => $user->email,
            'password' => 'Rahasia123!',
            'tenant_id' => $t2['tenant_id'],
        ])
            ->assertStatus(200)
            ->assertJsonPath('data.tenant.id', $t2['tenant_id']);
    }
}
