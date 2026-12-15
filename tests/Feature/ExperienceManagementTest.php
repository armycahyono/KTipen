<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ExperienceManagementTest extends TestCase
{
    use DatabaseTransactions;

    private function createTenantWithOwner(string $suffix): array
    {
        $owner = User::factory()->create([
            'name' => "Owner EML {$suffix}",
            'email' => "owner-eml-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko EML {$suffix}",
            'slug' => "toko-eml-{$suffix}",
            'business_code' => 'EML-' . strtoupper($suffix),
            'email' => "toko-eml-{$suffix}@example.test",
            'phone' => '081200001111',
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

        $enterprisePlanId = DB::table('subscription_plans')->where('code', 'ENTERPRISE')->value('id');
        if ($enterprisePlanId) {
            DB::table('tenant_subscriptions')->insert([
                'tenant_id' => $tenantId,
                'subscription_plan_id' => $enterprisePlanId,
                'billing_cycle' => 'monthly',
                'status' => 'active',
                'start_date' => now()->subDay(),
                'end_date' => now()->addDays(29),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return [$tenantId, $owner];
    }

    private function attachMember(int $tenantId, string $role, string $suffix): User
    {
        $user = User::factory()->create([
            'name' => ucfirst($role) . " EML {$suffix}",
            'email' => "{$role}-eml-{$suffix}@example.test",
            'role' => $role,
            'status' => 'active',
        ]);

        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $user->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    public function test_default_mode_is_business_and_modes_switch_with_audit_log(): void
    {
        $sfx = substr((string) uniqid(), -6);
        [$tenantId, $owner] = $this->createTenantWithOwner($sfx);

        // 1. Tenant tanpa konfigurasi mendapatkan default Business
        $resDefault = $this->actingAs($owner, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->getJson('/api/v1/experience/configuration')
            ->assertStatus(200)
            ->assertJsonPath('data.experience.mode', 'business')
            ->assertJsonPath('data.experience.is_default', true)
            ->assertJsonPath('data.permissions.can_manage_experience', true);

        $businessNavIds = collect($resDefault->json('data.navigation'))->pluck('id')->all();
        $this->assertContains('dashboard', $businessNavIds);
        $this->assertContains('procurement', $businessNavIds);
        $this->assertContains('finance', $businessNavIds);

        // 2. Owner mengubah mode ke Simple -> procurement & finance disembunyikan, dashboard ringkas
        $resSimple = $this->actingAs($owner, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->putJson('/api/v1/experience/settings', ['experience_mode' => 'simple'])
            ->assertStatus(200)
            ->assertJsonPath('data.experience.mode', 'simple')
            ->assertJsonPath('data.experience.is_default', false)
            ->assertJsonPath('data.dashboard.layout', 'simple');

        $simpleNavIds = collect($resSimple->json('data.navigation'))->pluck('id')->all();
        $this->assertContains('dashboard', $simpleNavIds);
        $this->assertContains('pos', $simpleNavIds);
        $this->assertContains('catalog', $simpleNavIds);
        $this->assertContains('inventory', $simpleNavIds);
        $this->assertContains('reports', $simpleNavIds);
        $this->assertNotContains('procurement', $simpleNavIds);
        $this->assertNotContains('finance', $simpleNavIds);
        $this->assertNotContains('omnichannel', $simpleNavIds);
        $this->assertNotContains('branch_trends', $resSimple->json('data.dashboard.widgets'));

        // Cek audit log tercatat
        $this->assertTrue(
            DB::table('activity_logs')
                ->where('tenant_id', $tenantId)
                ->where('action', 'EXPERIENCE_MODE_UPDATED')
                ->exists()
        );

        // 3. Owner mengubah mode ke Professional (via v2 endpoint)
        $resPro = $this->actingAs($owner, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->putJson('/api/v2/experience/settings', ['experience_mode' => 'professional'])
            ->assertStatus(200)
            ->assertJsonPath('data.experience.mode', 'professional')
            ->assertJsonPath('data.dashboard.layout', 'professional');

        $proNav = collect($resPro->json('data.navigation'));
        $this->assertEquals('Executive BI', $proNav->firstWhere('id', 'dashboard')['label']);
        $this->assertEquals('Pengadaan & PO', $proNav->firstWhere('id', 'procurement')['label']);
        $this->assertContains('branch_trends', $resPro->json('data.dashboard.widgets'));

        // 4. Validasi mode tidak dikenal ditolak 422
        $this->actingAs($owner, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->putJson('/api/v1/experience/settings', ['experience_mode' => 'enterprise_ultra'])
            ->assertStatus(422);
    }

    public function test_non_admin_cannot_update_mode_and_role_filtering_applies(): void
    {
        $sfx = substr((string) uniqid(), -6);
        [$tenantId, $owner] = $this->createTenantWithOwner($sfx);
        $cashier = $this->attachMember($tenantId, 'cashier', "c-{$sfx}");
        $supervisor = $this->attachMember($tenantId, 'supervisor', "s-{$sfx}");
        $admin = $this->attachMember($tenantId, 'admin', "a-{$sfx}");

        // Set tenant ke professional terlebih dahulu
        $this->actingAs($owner, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->putJson('/api/v1/experience/settings', ['experience_mode' => 'professional'])
            ->assertStatus(200);

        // Kasir tidak boleh mengubah mode tenant -> 403
        $this->actingAs($cashier, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->putJson('/api/v1/experience/settings', ['experience_mode' => 'simple'])
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ERR_EXPERIENCE_ADMIN_ONLY');

        // Supervisor tidak boleh mengubah mode tenant -> 403
        $this->actingAs($supervisor, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->putJson('/api/v1/experience/settings', ['experience_mode' => 'simple'])
            ->assertStatus(403);

        // Kasir hanya melihat menu yang diizinkan oleh role-nya meskipun tenant di mode professional
        $cashierConfig = $this->actingAs($cashier, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->getJson('/api/v1/experience/configuration')
            ->assertStatus(200)
            ->assertJsonPath('data.permissions.can_manage_experience', false);

        $cashierNavIds = collect($cashierConfig->json('data.navigation'))->pluck('id')->all();
        $this->assertContains('pos', $cashierNavIds);
        $this->assertContains('sales_history', $cashierNavIds);
        $this->assertNotContains('finance', $cashierNavIds);
        $this->assertNotContains('procurement', $cashierNavIds);
        $this->assertNotContains('store_settings', $cashierNavIds);

        // Admin Toko boleh mengubah mode tenant -> 200
        $this->actingAs($admin, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->putJson('/api/v1/experience/settings', ['experience_mode' => 'simple'])
            ->assertStatus(200)
            ->assertJsonPath('data.experience.mode', 'simple');
    }

    public function test_navigation_and_dashboard_respect_entitlements_and_tenant_isolation(): void
    {
        $sfx = substr((string) uniqid(), -6);
        [$tenantA, $ownerA] = $this->createTenantWithOwner("a-{$sfx}");
        [$tenantB, $ownerB] = $this->createTenantWithOwner("b-{$sfx}");

        // Pastikan modul kanonikal sudah ter-seed dan ikat Tenant A ke paket STARTER
        // (STARTER memiliki core procurement & finance, tetapi TIDAK memiliki omnichannel maupun accounting.receivables_payables)
        $starterPlanId = DB::table('subscription_plans')->where('code', 'STARTER')->value('id');
        $this->assertNotNull($starterPlanId);
        DB::table('tenant_subscriptions')->insert([
            'tenant_id' => $tenantA,
            'subscription_plan_id' => $starterPlanId,
            'billing_cycle' => 'monthly',
            'status' => 'active',
            'start_date' => now()->subDay(),
            'end_date' => now()->addDays(29),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Set Tenant A ke Professional -> menu berbayar tanpa entitlement (omnichannel) & widget ar_ap_summary TIDAK muncul,
        // sedangkan menu dengan fitur core (procurement & finance) tetap tersedia.
        $resA = $this->actingAs($ownerA, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantA)
            ->putJson('/api/v1/experience/settings', ['experience_mode' => 'professional'])
            ->assertStatus(200);

        $navIdsA = collect($resA->json('data.navigation'))->pluck('id')->all();
        $this->assertContains('procurement', $navIdsA);
        $this->assertContains('finance', $navIdsA);
        $this->assertNotContains('omnichannel', $navIdsA);
        $this->assertNotContains('ar_ap_summary', $resA->json('data.dashboard.widgets'));

        // Tenant A tidak boleh memanipulasi tenant_id milik Tenant B di body (ditolak 403 oleh EnforceDemoAccessLevel)
        $this->actingAs($ownerA, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantA)
            ->putJson('/api/v1/experience/settings', [
                'experience_mode' => 'simple',
                'tenant_id' => $tenantB,
            ])
            ->assertStatus(403);

        // Tenant A ubah ke Simple secara sah, Tenant B harus tetap Business (isolasi antar tenant)
        $this->actingAs($ownerA, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantA)
            ->putJson('/api/v1/experience/settings', [
                'experience_mode' => 'simple',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.experience.mode', 'simple');

        $this->actingAs($ownerB, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantB)
            ->getJson('/api/v1/experience/configuration')
            ->assertStatus(200)
            ->assertJsonPath('data.experience.mode', 'business')
            ->assertJsonPath('data.experience.is_default', true);
    }

    public function test_branch_scoped_admin_cannot_update_tenant_mode_and_invalid_branch_header_is_rejected(): void
    {
        $sfx = substr((string) uniqid(), -6);
        [$tenantId, $owner] = $this->createTenantWithOwner("br-{$sfx}");

        $branchId = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'BR-' . strtoupper($sfx),
            'name' => "Cabang Utama {$sfx}",
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $adminRoleId = DB::table('roles')
            ->where('tenant_id', $tenantId)
            ->where('name', 'admin')
            ->value('id');
        if (!$adminRoleId) {
            $adminRoleId = DB::table('roles')->insertGetId([
                'tenant_id' => $tenantId,
                'name' => 'admin',
                'description' => 'Admin Role',
                'is_system' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // 1. Admin khusus 1 cabang (branch_id NOT NULL)
        $branchAdmin = $this->attachMember($tenantId, 'cashier', "ba-{$sfx}");
        DB::table('user_role_assignments')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $branchAdmin->id,
            'role_id' => $adminRoleId,
            'branch_id' => $branchId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_branch_access')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $branchAdmin->id,
            'branch_id' => $branchId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Tanpa header X-Branch-ID -> tetap TIDAK boleh mengubah mode tenant (403)
        $this->actingAs($branchAdmin, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->putJson('/api/v1/experience/settings', ['experience_mode' => 'simple'])
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ERR_EXPERIENCE_ADMIN_ONLY');

        // Dengan header X-Branch-ID yang valid -> tetap TIDAK boleh mengubah mode tenant (403)
        $this->actingAs($branchAdmin, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->withHeader('X-Branch-ID', (string) $branchId)
            ->putJson('/api/v1/experience/settings', ['experience_mode' => 'simple'])
            ->assertStatus(403);

        $this->actingAs($branchAdmin, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->withHeader('X-Branch-ID', (string) $branchId)
            ->getJson('/api/v1/experience/configuration')
            ->assertStatus(200)
            ->assertJsonPath('data.permissions.can_manage_experience', false);

        // 2. Admin tingkat tenant (branch_id IS NULL) BOLEH mengubah mode tenant
        $tenantAdmin = $this->attachMember($tenantId, 'cashier', "ta-{$sfx}");
        DB::table('user_role_assignments')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $tenantAdmin->id,
            'role_id' => $adminRoleId,
            'branch_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($tenantAdmin, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->withHeader('X-Branch-ID', '')
            ->putJson('/api/v1/experience/settings', ['experience_mode' => 'simple'])
            ->assertStatus(200)
            ->assertJsonPath('data.experience.mode', 'simple')
            ->assertJsonPath('data.permissions.can_manage_experience', true);

        // 3. Header X-Branch-ID yang tidak valid / tidak ada di tenant ditolak 403
        $this->actingAs($owner, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->withHeader('X-Branch-ID', '9999999')
            ->getJson('/api/v1/experience/configuration')
            ->assertStatus(403);
    }

    public function test_created_at_is_preserved_and_noop_mode_update_skips_audit_log(): void
    {
        $sfx = substr((string) uniqid(), -6);
        [$tenantId, $owner] = $this->createTenantWithOwner("ts-{$sfx}");

        // Set awal ke simple -> membuat record baru + 1 audit log
        $this->actingAs($owner, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->putJson('/api/v1/experience/settings', ['experience_mode' => 'simple'])
            ->assertStatus(200);

        $originalCreatedAt = now()->subDays(3)->format('Y-m-d H:i:s');
        DB::table('tenant_settings')
            ->where('tenant_id', $tenantId)
            ->where('setting_key', 'experience_settings')
            ->update(['created_at' => $originalCreatedAt]);

        $auditCountAfterFirst = DB::table('activity_logs')
            ->where('tenant_id', $tenantId)
            ->where('action', 'EXPERIENCE_MODE_UPDATED')
            ->count();
        $this->assertEquals(1, $auditCountAfterFirst);

        // Update dengan mode yang sama (simple -> simple) tidak boleh menambah audit log
        $this->actingAs($owner, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->putJson('/api/v1/experience/settings', ['experience_mode' => 'simple'])
            ->assertStatus(200);

        $auditCountAfterNoop = DB::table('activity_logs')
            ->where('tenant_id', $tenantId)
            ->where('action', 'EXPERIENCE_MODE_UPDATED')
            ->count();
        $this->assertEquals(1, $auditCountAfterNoop);

        // Update ke professional -> created_at harus tetap sama, audit log bertambah jadi 2
        $this->actingAs($owner, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->putJson('/api/v1/experience/settings', ['experience_mode' => 'professional'])
            ->assertStatus(200);

        $row = DB::table('tenant_settings')
            ->where('tenant_id', $tenantId)
            ->where('setting_key', 'experience_settings')
            ->first();

        $this->assertEquals($originalCreatedAt, $row->created_at);

        $auditCountAfterChange = DB::table('activity_logs')
            ->where('tenant_id', $tenantId)
            ->where('action', 'EXPERIENCE_MODE_UPDATED')
            ->count();
        $this->assertEquals(2, $auditCountAfterChange);
    }
}
