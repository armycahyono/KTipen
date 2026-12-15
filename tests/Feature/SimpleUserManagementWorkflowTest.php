<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SimpleUserManagementWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    private function createWorkspace(string $suffix): array
    {
        $owner = User::factory()->create([
            'name' => "Owner U4B {$suffix}",
            'email' => "owner-u4b-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Warung U4B {$suffix}",
            'slug' => "warung-u4b-{$suffix}",
            'business_code' => 'U4B-' . strtoupper($suffix),
            'email' => "warung-u4b-{$suffix}@example.test",
            'phone' => '081200008888',
            'address' => 'Jl. Melati No. 5',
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

        DB::table('tenant_settings')->insert([
            [
                'tenant_id' => $tenantId,
                'setting_key' => 'experience_settings',
                'setting_value' => json_encode(['experience_mode' => 'simple', 'version' => 1]),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenantId,
                'setting_key' => 'addon_extra_cashiers',
                'setting_value' => '10',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenantId,
                'setting_key' => 'addon_extra_branches',
                'setting_value' => '5',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $branch1Id = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'U1-' . strtoupper($suffix),
            'name' => 'Cabang Utama',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branch2Id = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'U2-' . strtoupper($suffix),
            'name' => 'Cabang Kedua',
            'is_main_branch' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return compact('owner', 'tenantId', 'branch1Id', 'branch2Id');
    }

    public function test_1_owner_in_simple_mode_can_create_update_deactivate_and_reset_cashier(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createWorkspace($sfx);

        // 1. Tambah kasir tanpa no HP (opsional)
        $createRes = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->postJson('/api/v2/saas/store-settings/employees', [
                'name' => 'Kasir Siti',
                'email' => "siti-{$sfx}@example.test",
                'role' => 'cashier',
                'password' => 'kasir123',
                'password_confirmation' => 'kasir123',
                'branch_id' => $ws['branch1Id'],
            ])
            ->assertStatus(201);

        $cashierId = (int) $createRes->json('data.id');
        $cashierUser = User::findOrFail($cashierId);
        $cashierUser->createToken('pos-session');
        $this->assertCount(1, $cashierUser->tokens);

        // 2. Pastikan daftar employees menyertakan joined_at & branch_id
        $indexRes = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->getJson('/api/v2/saas/store-settings')
            ->assertStatus(200);

        $sitiRow = collect($indexRes->json('data.employees'))->firstWhere('id', $cashierId);
        $this->assertNotNull($sitiRow);
        $this->assertNotEmpty($sitiRow['joined_at']);
        $this->assertEquals($ws['branch1Id'], (int) $sitiRow['branch_id']);

        // 3. Edit & nonaktifkan kasir -> token dicabut
        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->putJson("/api/v2/saas/store-settings/employees/{$cashierId}", [
                'name' => 'Kasir Siti Updated',
                'email' => "siti-{$sfx}@example.test",
                'phone' => '081234567899',
                'role' => 'cashier',
                'status' => 'inactive',
                'branch_id' => $ws['branch1Id'],
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'inactive');

        $this->assertCount(0, $cashierUser->fresh()->tokens);

        // 4. Reset password kasir oleh pemilik
        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->postJson("/api/v2/saas/store-settings/employees/{$cashierId}/reset-password", [
                'password' => 'barukasir123',
                'password_confirmation' => 'barukasir123',
            ])
            ->assertStatus(200);

        $this->assertTrue(Hash::check('barukasir123', $cashierUser->fresh()->password));
    }

    public function test_2_cashier_cannot_manage_users_or_escalate_own_role(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createWorkspace($sfx);

        $cashier = User::factory()->create([
            'email' => "kasir-sec-{$sfx}@example.test",
            'role' => 'cashier',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $ws['tenantId'],
            'user_id' => $cashier->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Kasir melihat store-settings -> daftar employees harus kosong
        $res = $this->actingAs($cashier, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->getJson('/api/v2/saas/store-settings')
            ->assertStatus(200);
        $this->assertEmpty($res->json('data.employees'));

        // Kasir tidak dapat menambah pengguna
        $this->actingAs($cashier, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->postJson('/api/v2/saas/store-settings/employees', [
                'name' => 'Ilegal',
                'email' => "ilegal-{$sfx}@example.test",
                'role' => 'admin',
                'password' => 'rahasia123',
            ])
            ->assertStatus(403);

        // Kasir tidak dapat menaikkan role dirinya sendiri menjadi owner/admin
        $this->actingAs($cashier, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->putJson("/api/v2/saas/store-settings/employees/{$cashier->id}", [
                'name' => 'Kasir Naik Pangkat',
                'email' => $cashier->email,
                'role' => 'owner',
                'status' => 'active',
            ])
            ->assertStatus(403);

        // Kasir tidak dapat mereset password pemilik
        $this->actingAs($cashier, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->postJson("/api/v2/saas/store-settings/employees/{$ws['owner']->id}/reset-password", [
                'password' => 'hacked123',
                'password_confirmation' => 'hacked123',
            ])
            ->assertStatus(403);
    }

    public function test_3_cross_tenant_branch_scope_owner_protection_and_self_lockout_are_enforced(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createWorkspace($sfx);
        $otherWs = $this->createWorkspace("oth-{$sfx}");

        // Pemilik tidak bisa menonaktifkan atau menurunkan role akunnya sendiri (422)
        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->putJson("/api/v2/saas/store-settings/employees/{$ws['owner']->id}", [
                'name' => $ws['owner']->name,
                'email' => $ws['owner']->email,
                'role' => 'owner',
                'status' => 'inactive',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_SELF_LOCKOUT_FORBIDDEN');

        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->putJson("/api/v2/saas/store-settings/employees/{$ws['owner']->id}", [
                'name' => $ws['owner']->name,
                'email' => $ws['owner']->email,
                'role' => 'cashier',
                'status' => 'active',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_SELF_LOCKOUT_FORBIDDEN');

        // Pemilik tenant A tidak bisa mengedit/reset password pemilik tenant B (404)
        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->putJson("/api/v2/saas/store-settings/employees/{$otherWs['owner']->id}", [
                'name' => 'Dibajak',
                'role' => 'cashier',
                'status' => 'inactive',
            ])
            ->assertStatus(404);

        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->postJson("/api/v2/saas/store-settings/employees/{$otherWs['owner']->id}/reset-password", [
                'password' => 'hacked123',
                'password_confirmation' => 'hacked123',
            ])
            ->assertStatus(404);

        // Admin cabang 1 tidak bisa mengelola/reset password kasir cabang 2 dan tidak bisa membuat/mengubah owner
        $branchAdmin = User::factory()->create([
            'email' => "badmin-u4b-{$sfx}@example.test",
            'role' => 'admin',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $ws['tenantId'],
            'user_id' => $branchAdmin->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_branch_access')->insert([
            'tenant_id' => $ws['tenantId'],
            'user_id' => $branchAdmin->id,
            'branch_id' => $ws['branch1Id'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $kasirB2Res = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->postJson('/api/v2/saas/store-settings/employees', [
                'name' => 'Kasir Cabang 2',
                'email' => "kasirb2-{$sfx}@example.test",
                'role' => 'cashier',
                'password' => 'kasir123',
                'branch_id' => $ws['branch2Id'],
            ])
            ->assertStatus(201);
        $kasirB2Id = (int) $kasirB2Res->json('data.id');

        // Admin cabang 1 ditolak membuat akun owner (403)
        $this->actingAs($branchAdmin, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->postJson('/api/v2/saas/store-settings/employees', [
                'name' => 'Fake Owner',
                'email' => "fakeown-{$sfx}@example.test",
                'role' => 'owner',
                'password' => 'rahasia123',
                'branch_id' => $ws['branch1Id'],
            ])
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ERR_OWNER_PROTECTED');

        // Admin cabang 1 ditolak mereset password kasir cabang 2 (403)
        $this->actingAs($branchAdmin, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->postJson("/api/v2/saas/store-settings/employees/{$kasirB2Id}/reset-password", [
                'password' => 'baru12345',
                'password_confirmation' => 'baru12345',
            ])
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ERR_BRANCH_FORBIDDEN');
    }

    public function test_4_switching_experience_modes_preserves_existing_roles_and_branch_assignments(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createWorkspace($sfx);

        $supRes = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->postJson('/api/v2/saas/store-settings/employees', [
                'name' => 'Supervisor Budi',
                'email' => "budi-{$sfx}@example.test",
                'role' => 'supervisor',
                'password' => 'budi12345',
                'branch_id' => $ws['branch2Id'],
            ])
            ->assertStatus(201);
        $supId = (int) $supRes->json('data.id');

        foreach (['business', 'professional', 'simple', 'professional'] as $mode) {
            $this->actingAs($ws['owner'], 'sanctum')
                ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
                ->putJson('/api/v2/experience/settings', ['experience_mode' => $mode])
                ->assertStatus(200);
        }

        $after = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->getJson('/api/v2/saas/store-settings')
            ->assertStatus(200);

        $budiRow = collect($after->json('data.employees'))->firstWhere('id', $supId);
        $this->assertNotNull($budiRow);
        $this->assertEquals('supervisor', $budiRow['role']);
        $this->assertEquals('active', $budiRow['status']);
        $this->assertEquals($ws['branch2Id'], (int) $budiRow['branch_id']);
    }
}
