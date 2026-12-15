<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Platform\Application\Services\PlatformDemoAccessService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PlatformDemoFoundationTest extends TestCase
{
    use DatabaseTransactions;

    private function seedDemoFoundationContext(): array
    {
        $suffix = substr((string) uniqid('', true), -6);

        $superAdmin = User::factory()->create([
            'email' => "super-demo-{$suffix}@example.test",
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        $platformSupport = User::factory()->create([
            'email' => "support-demo-{$suffix}@example.test",
            'role' => 'platform_support',
            'status' => 'active',
        ]);

        $customerOwner = User::factory()->create([
            'email' => "owner-cust-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);

        $demoTenantId = DB::table('tenants')->insertGetId([
            'name' => "Demo Simple {$suffix}",
            'slug' => "demo-simple-{$suffix}",
            'business_code' => 'DMO-' . strtoupper($suffix),
            'owner_user_id' => null,
            'email' => "demo-{$suffix}@example.test",
            'phone' => '0812000001',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'status' => 'active',
            'is_platform_demo' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $demoBranchId = DB::table('branches')->insertGetId([
            'tenant_id' => $demoTenantId,
            'branch_code' => 'DMO-BR-' . strtoupper($suffix),
            'name' => 'Cabang Demo Utama',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $customerTenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko Pelanggan {$suffix}",
            'slug' => "toko-cust-{$suffix}",
            'business_code' => 'CUS-' . strtoupper($suffix),
            'owner_user_id' => $customerOwner->id,
            'email' => "cust-{$suffix}@example.test",
            'phone' => '0812000002',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'status' => 'active',
            'is_platform_demo' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('tenant_users')->insert([
            'tenant_id' => $customerTenantId,
            'user_id' => $customerOwner->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $customerBranchId = DB::table('branches')->insertGetId([
            'tenant_id' => $customerTenantId,
            'branch_code' => 'CUS-BR-' . strtoupper($suffix),
            'name' => 'Cabang Pelanggan',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $businessPlanId = DB::table('subscription_plans')->where('code', 'BUSINESS')->value('id');
        if ($businessPlanId) {
            foreach ([$demoTenantId, $customerTenantId] as $tid) {
                DB::table('tenant_subscriptions')->insert([
                    'tenant_id' => $tid,
                    'subscription_plan_id' => $businessPlanId,
                    'billing_cycle' => 'monthly',
                    'status' => 'active',
                    'start_date' => now()->subDay(),
                    'end_date' => now()->addDays(29),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        return compact(
            'superAdmin',
            'platformSupport',
            'customerOwner',
            'demoTenantId',
            'demoBranchId',
            'customerTenantId',
            'customerBranchId',
            'suffix'
        );
    }

    public function test_1_and_2_superadmin_automatic_demo_access_and_customer_tenant_isolation(): void
    {
        $ctx = $this->seedDemoFoundationContext();
        $service = app(PlatformDemoAccessService::class);

        // 1. Superadmin otomatis memiliki level 'full' pada tenant demo tanpa grant manual
        $this->assertSame('full', $service->resolveDemoAccessLevel($ctx['superAdmin'], $ctx['demoTenantId']));

        // Daftar demo-tenants hanya memuat tenant demo (bukan tenant pelanggan)
        $listRes = $this->actingAs($ctx['superAdmin'], 'sanctum')
            ->getJson('/api/v2/platform/demo-tenants')
            ->assertStatus(200)
            ->json('data.tenants');
        $demoIds = array_column($listRes, 'id');
        $this->assertContains($ctx['demoTenantId'], $demoIds);
        $this->assertNotContains($ctx['customerTenantId'], $demoIds);

        // Superadmin dapat masuk ke tenant demo, mengakses endpoint tenant, lalu keluar
        $enterRes = $this->actingAs($ctx['superAdmin'], 'sanctum')
            ->postJson("/api/v2/platform/demo-tenants/{$ctx['demoTenantId']}/enter")
            ->assertStatus(200)
            ->json('data');

        $this->assertSame('platform_demo', $enterRes['mode']);
        $this->assertSame('full', $enterRes['access_level']);
        $demoToken = $enterRes['token'];

        app('auth')->forgetGuards();

        $this->withHeader('Authorization', "Bearer {$demoToken}")
            ->withHeader('X-Tenant-ID', (string) $ctx['demoTenantId'])
            ->getJson('/api/v2/procurement/suppliers')
            ->assertStatus(200);

        $this->withHeader('Authorization', "Bearer {$demoToken}")
            ->postJson('/api/v2/platform/demo-tenants/exit')
            ->assertStatus(200)
            ->assertJsonPath('data.mode', 'platform_console');

        // Audit DEMO_ACCESS_STARTED dan DEMO_ACCESS_ENDED tercatat
        $this->assertTrue(
            DB::table('activity_logs')
                ->where('tenant_id', $ctx['demoTenantId'])
                ->where('user_id', $ctx['superAdmin']->id)
                ->where('action', 'DEMO_ACCESS_STARTED')
                ->exists()
        );
        $this->assertTrue(
            DB::table('activity_logs')
                ->where('tenant_id', $ctx['demoTenantId'])
                ->where('user_id', $ctx['superAdmin']->id)
                ->where('action', 'DEMO_ACCESS_ENDED')
                ->exists()
        );

        // 2. Superadmin tidak memperoleh akses demo khusus ke tenant pelanggan
        $this->assertNull($service->resolveDemoAccessLevel($ctx['superAdmin'], $ctx['customerTenantId']));

        $this->actingAs($ctx['superAdmin'], 'sanctum')
            ->postJson("/api/v2/platform/demo-tenants/{$ctx['customerTenantId']}/enter")
            ->assertStatus(403);

        // Pemberian grant demo ke tenant pelanggan wajib ditolak
        $this->actingAs($ctx['superAdmin'], 'sanctum')
            ->postJson('/api/v2/platform/demo-access', [
                'user_id' => $ctx['platformSupport']->id,
                'tenant_id' => $ctx['customerTenantId'],
                'access_level' => 'view',
            ])
            ->assertStatus(422);
    }

    public function test_3_and_4_platform_member_without_grant_denied_and_view_level_blocks_writes(): void
    {
        $ctx = $this->seedDemoFoundationContext();

        // 3. Anggota platform tanpa grant ditolak masuk maupun akses langsung
        $this->actingAs($ctx['platformSupport'], 'sanctum')
            ->postJson("/api/v2/platform/demo-tenants/{$ctx['demoTenantId']}/enter")
            ->assertStatus(403);

        $this->actingAs($ctx['platformSupport'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['demoTenantId'])
            ->getJson('/api/v2/procurement/suppliers')
            ->assertStatus(403);

        $this->assertTrue(
            DB::table('activity_logs')
                ->where('tenant_id', $ctx['demoTenantId'])
                ->where('user_id', $ctx['platformSupport']->id)
                ->where('action', 'DEMO_ACCESS_DENIED')
                ->exists()
        );

        // 4. Berikan akses 'view' -> boleh GET, ditolak POST/tulis
        $this->actingAs($ctx['superAdmin'], 'sanctum')
            ->postJson('/api/v2/platform/demo-access', [
                'user_id' => $ctx['platformSupport']->id,
                'tenant_id' => $ctx['demoTenantId'],
                'access_level' => 'view',
            ])
            ->assertStatus(200);

        // Pastikan tidak dimasukkan ke tenant_users
        $this->assertFalse(
            DB::table('tenant_users')
                ->where('tenant_id', $ctx['demoTenantId'])
                ->where('user_id', $ctx['platformSupport']->id)
                ->exists()
        );

        $enterView = $this->actingAs($ctx['platformSupport'], 'sanctum')
            ->postJson("/api/v2/platform/demo-tenants/{$ctx['demoTenantId']}/enter")
            ->assertStatus(200)
            ->json('data');

        $viewToken = $enterView['token'];

        app('auth')->forgetGuards();

        $this->withHeader('Authorization', "Bearer {$viewToken}")
            ->withHeader('X-Tenant-ID', (string) $ctx['demoTenantId'])
            ->getJson('/api/v2/procurement/suppliers')
            ->assertStatus(200);

        $this->withHeader('Authorization', "Bearer {$viewToken}")
            ->withHeader('X-Tenant-ID', (string) $ctx['demoTenantId'])
            ->postJson('/api/v2/procurement/suppliers', [
                'code' => 'SUP-VIEW',
                'name' => 'Supplier Ditolak',
            ])
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ERR_DEMO_VIEW_ONLY');

        $this->assertTrue(
            DB::table('activity_logs')
                ->where('tenant_id', $ctx['demoTenantId'])
                ->where('user_id', $ctx['platformSupport']->id)
                ->where('action', 'DEMO_WRITE_DENIED')
                ->exists()
        );
    }

    public function test_5_and_6_operational_and_full_access_levels_enforced(): void
    {
        $ctx = $this->seedDemoFoundationContext();

        // 5. Level 'operational' boleh membuat supplier, tetapi ditolak mengelola karyawan & akses platform
        $this->actingAs($ctx['superAdmin'], 'sanctum')
            ->postJson('/api/v2/platform/demo-access', [
                'user_id' => $ctx['platformSupport']->id,
                'tenant_id' => $ctx['demoTenantId'],
                'access_level' => 'operational',
            ])
            ->assertStatus(200);

        $enterOp = $this->actingAs($ctx['platformSupport'], 'sanctum')
            ->postJson("/api/v2/platform/demo-tenants/{$ctx['demoTenantId']}/enter")
            ->assertStatus(200)
            ->json('data');
        $opToken = $enterOp['token'];

        app('auth')->forgetGuards();

        $this->withHeader('Authorization', "Bearer {$opToken}")
            ->withHeader('X-Tenant-ID', (string) $ctx['demoTenantId'])
            ->postJson('/api/v2/procurement/suppliers', [
                'code' => 'SUP-OP-' . $ctx['suffix'],
                'name' => 'Supplier Operasional',
            ])
            ->assertStatus(201);

        // Tidak boleh mengelola karyawan (konfigurasi keamanan tenant)
        $this->withHeader('Authorization', "Bearer {$opToken}")
            ->withHeader('X-Tenant-ID', (string) $ctx['demoTenantId'])
            ->postJson('/api/v2/saas/store-settings/employees', [
                'name' => 'Karyawan Ditolak',
                'email' => "emp-deny-{$ctx['suffix']}@example.test",
                'role' => 'cashier',
                'password' => 'secret123',
            ])
            ->assertStatus(403);

        // Tidak boleh mengelola akses platform
        $this->withHeader('Authorization', "Bearer {$opToken}")
            ->postJson('/api/v2/platform/demo-access', [
                'user_id' => $ctx['platformSupport']->id,
                'tenant_id' => $ctx['demoTenantId'],
                'access_level' => 'full',
            ])
            ->assertStatus(403);

        // 6. Upgrade ke 'full' -> audit DEMO_ACCESS_UPDATED tercatat, boleh kelola cabang demo, tetap tidak punya akses platform global
        $this->actingAs($ctx['superAdmin'], 'sanctum')
            ->postJson('/api/v2/platform/demo-access', [
                'user_id' => $ctx['platformSupport']->id,
                'tenant_id' => $ctx['demoTenantId'],
                'access_level' => 'full',
            ])
            ->assertStatus(200);

        $this->assertTrue(
            DB::table('activity_logs')
                ->where('tenant_id', $ctx['demoTenantId'])
                ->where('action', 'DEMO_ACCESS_UPDATED')
                ->exists()
        );

        $enterFull = $this->actingAs($ctx['platformSupport'], 'sanctum')
            ->postJson("/api/v2/platform/demo-tenants/{$ctx['demoTenantId']}/enter")
            ->assertStatus(200)
            ->json('data');
        $fullToken = $enterFull['token'];

        app('auth')->forgetGuards();

        $this->withHeader('Authorization', "Bearer {$fullToken}")
            ->withHeader('X-Tenant-ID', (string) $ctx['demoTenantId'])
            ->postJson('/api/v2/saas/store-settings/branches', [
                'branch_code' => 'BR-FULL-' . $ctx['suffix'],
                'name' => 'Cabang Demo Full',
            ])
            ->assertStatus(201);

        // Tetap tidak boleh mengelola platform demo access (khusus super_admin)
        $this->withHeader('Authorization', "Bearer {$fullToken}")
            ->postJson('/api/v2/platform/demo-access', [
                'user_id' => $ctx['platformSupport']->id,
                'tenant_id' => $ctx['demoTenantId'],
                'access_level' => 'view',
            ])
            ->assertStatus(403);
    }

    public function test_7_8_9_10_expired_revoked_manipulation_and_customer_tenant_preserved(): void
    {
        $ctx = $this->seedDemoFoundationContext();

        // 7. Akses kedaluwarsa ditolak
        $this->actingAs($ctx['superAdmin'], 'sanctum')
            ->postJson('/api/v2/platform/demo-access', [
                'user_id' => $ctx['platformSupport']->id,
                'tenant_id' => $ctx['demoTenantId'],
                'access_level' => 'operational',
                'expires_at' => now()->subMinute()->toIso8601String(),
            ])
            ->assertStatus(200);

        $this->actingAs($ctx['platformSupport'], 'sanctum')
            ->postJson("/api/v2/platform/demo-tenants/{$ctx['demoTenantId']}/enter")
            ->assertStatus(403);

        // Aktifkan akses valid lalu masuk
        $this->actingAs($ctx['superAdmin'], 'sanctum')
            ->postJson('/api/v2/platform/demo-access', [
                'user_id' => $ctx['platformSupport']->id,
                'tenant_id' => $ctx['demoTenantId'],
                'access_level' => 'operational',
                'expires_at' => now()->addDay()->toIso8601String(),
            ])
            ->assertStatus(200);

        $enterRes = $this->actingAs($ctx['platformSupport'], 'sanctum')
            ->postJson("/api/v2/platform/demo-tenants/{$ctx['demoTenantId']}/enter")
            ->assertStatus(200)
            ->json('data');
        $demoToken = $enterRes['token'];

        app('auth')->forgetGuards();

        // 9. Manipulasi X-Tenant-ID maupun body tenant_id ke tenant pelanggan ditolak
        $this->withHeader('Authorization', "Bearer {$demoToken}")
            ->withHeader('X-Tenant-ID', (string) $ctx['customerTenantId'])
            ->getJson('/api/v2/procurement/suppliers')
            ->assertStatus(403);

        $this->withHeader('Authorization', "Bearer {$demoToken}")
            ->withHeader('X-Tenant-ID', (string) $ctx['demoTenantId'])
            ->postJson('/api/v2/procurement/suppliers', [
                'tenant_id' => $ctx['customerTenantId'],
                'code' => 'SUP-FORGE',
                'name' => 'Supplier Palsu',
            ])
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ERR_TENANT_CONTEXT_MISMATCH');

        // 8. Cabut akses -> langsung tidak berlaku & tercatat di audit log
        $this->actingAs($ctx['superAdmin'], 'sanctum')
            ->deleteJson("/api/v2/platform/demo-access/tenants/{$ctx['demoTenantId']}/users/{$ctx['platformSupport']->id}")
            ->assertStatus(200);

        $this->assertTrue(
            DB::table('activity_logs')
                ->where('tenant_id', $ctx['demoTenantId'])
                ->where('action', 'DEMO_ACCESS_REVOKED')
                ->exists()
        );

        // Reset auth guard cache agar token yang baru dicabut diuji ulang secara nyata
        app('auth')->forgetGuards();

        $this->withHeader('Authorization', "Bearer {$demoToken}")
            ->withHeader('X-Tenant-ID', (string) $ctx['demoTenantId'])
            ->getJson('/api/v2/procurement/suppliers')
            ->assertStatus(401);

        // 10. Akses tenant pelanggan yang lama tetap berjalan normal, dan pelanggan tidak bisa masuk demo
        $this->actingAs($ctx['customerOwner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['customerTenantId'])
            ->getJson('/api/v2/procurement/suppliers')
            ->assertStatus(200);

        $this->actingAs($ctx['customerOwner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['demoTenantId'])
            ->getJson('/api/v2/procurement/suppliers')
            ->assertStatus(403);
    }

    public function test_remediation_access_levels_side_effect_get_and_exit_validation(): void
    {
        $ctx = $this->seedDemoFoundationContext();

        // 1-3. Level operational: tidak boleh ubah pembayaran, pajak, profil tenant, CRM settings, atau channel omnichannel
        $this->actingAs($ctx['superAdmin'], 'sanctum')
            ->postJson('/api/v2/platform/demo-access', [
                'user_id' => $ctx['platformSupport']->id,
                'tenant_id' => $ctx['demoTenantId'],
                'access_level' => 'operational',
            ])
            ->assertStatus(200);

        $opEnter = $this->actingAs($ctx['platformSupport'], 'sanctum')
            ->postJson("/api/v2/platform/demo-tenants/{$ctx['demoTenantId']}/enter")
            ->assertStatus(200)
            ->json('data');
        $opToken = $opEnter['token'];

        app('auth')->forgetGuards();

        // Tolak ubah metode pembayaran
        $this->withHeader('Authorization', "Bearer {$opToken}")
            ->withHeader('X-Tenant-ID', (string) $ctx['demoTenantId'])
            ->putJson('/api/v2/saas/store-settings/payment-methods/1', ['is_active' => false])
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ERR_DEMO_OPERATIONAL_RESTRICTED');

        // Tolak ubah pajak & konfigurasi tenant/POS/CRM/Omnichannel
        $this->withHeader('Authorization', "Bearer {$opToken}")
            ->withHeader('X-Tenant-ID', (string) $ctx['demoTenantId'])
            ->putJson('/api/v2/saas/store-settings/tax', ['tax_enabled' => false, 'tax_rate' => 0])
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ERR_DEMO_OPERATIONAL_RESTRICTED');

        $this->withHeader('Authorization', "Bearer {$opToken}")
            ->withHeader('X-Tenant-ID', (string) $ctx['demoTenantId'])
            ->postJson('/api/v2/saas/store-settings/profile', ['name' => 'Diubah Operational'])
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ERR_DEMO_OPERATIONAL_RESTRICTED');

        $this->withHeader('Authorization', "Bearer {$opToken}")
            ->withHeader('X-Tenant-ID', (string) $ctx['demoTenantId'])
            ->putJson('/api/v2/crm/settings', ['restrictResellerAndCreditToAdmin' => false])
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ERR_DEMO_OPERATIONAL_RESTRICTED');

        $this->withHeader('Authorization', "Bearer {$opToken}")
            ->withHeader('X-Tenant-ID', (string) $ctx['demoTenantId'])
            ->postJson('/api/v2/omnichannel/channels', ['channel_code' => 'shopee', 'name' => 'Shopee'])
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ERR_DEMO_OPERATIONAL_RESTRICTED');

        // Operational tetap dapat menjalankan transaksi/operasional
        $this->withHeader('Authorization', "Bearer {$opToken}")
            ->withHeader('X-Tenant-ID', (string) $ctx['demoTenantId'])
            ->postJson('/api/v2/procurement/suppliers', [
                'code' => 'SUP-REM-' . $ctx['suffix'],
                'name' => 'Supplier Operasional Remediasi',
            ])
            ->assertStatus(201);

        // 7. Exit dengan tenant_id yang tidak cocok harus ditolak, lalu exit valid berhasil
        $this->withHeader('Authorization', "Bearer {$opToken}")
            ->postJson('/api/v2/platform/demo-tenants/exit', [
                'tenant_id' => $ctx['customerTenantId'],
            ])
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ERR_TENANT_CONTEXT_MISMATCH');

        // Token tetap aktif karena exit sebelumnya ditolak, lalu exit tanpa mismatch berhasil
        $this->withHeader('Authorization', "Bearer {$opToken}")
            ->postJson('/api/v2/platform/demo-tenants/exit', [
                'tenant_id' => $ctx['demoTenantId'],
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.exited_tenant_id', $ctx['demoTenantId']);

        // 4. Level view: GET endpoint berefek samping (/reporting/export/stream) wajib ditolak
        app('auth')->forgetGuards();
        $this->actingAs($ctx['superAdmin'], 'sanctum')
            ->postJson('/api/v2/platform/demo-access', [
                'user_id' => $ctx['platformSupport']->id,
                'tenant_id' => $ctx['demoTenantId'],
                'access_level' => 'view',
            ])
            ->assertStatus(200);

        $viewEnter = $this->actingAs($ctx['platformSupport'], 'sanctum')
            ->postJson("/api/v2/platform/demo-tenants/{$ctx['demoTenantId']}/enter")
            ->assertStatus(200)
            ->json('data');
        $viewToken = $viewEnter['token'];

        app('auth')->forgetGuards();

        $this->withHeader('Authorization', "Bearer {$viewToken}")
            ->withHeader('X-Tenant-ID', (string) $ctx['demoTenantId'])
            ->getJson('/api/v2/reporting/export/stream?type=sales')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ERR_DEMO_VIEW_ONLY');

        // 5-6. Level full: dapat mengelola konfigurasi pajak tenant demo, tetap ditolak akses platform global
        app('auth')->forgetGuards();
        $this->actingAs($ctx['superAdmin'], 'sanctum')
            ->postJson('/api/v2/platform/demo-access', [
                'user_id' => $ctx['platformSupport']->id,
                'tenant_id' => $ctx['demoTenantId'],
                'access_level' => 'full',
            ])
            ->assertStatus(200);

        $fullEnter = $this->actingAs($ctx['platformSupport'], 'sanctum')
            ->postJson("/api/v2/platform/demo-tenants/{$ctx['demoTenantId']}/enter")
            ->assertStatus(200)
            ->json('data');
        $fullToken = $fullEnter['token'];

        app('auth')->forgetGuards();

        $this->withHeader('Authorization', "Bearer {$fullToken}")
            ->withHeader('X-Tenant-ID', (string) $ctx['demoTenantId'])
            ->putJson('/api/v2/saas/store-settings/tax', [
                'tax_enabled' => true,
                'tax_name' => 'PPN',
                'tax_rate' => 11,
                'tax_inclusive' => false,
                'rounding_mode' => 0,
            ])
            ->assertStatus(200);

        $this->withHeader('Authorization', "Bearer {$fullToken}")
            ->postJson('/api/v2/platform/demo-access', [
                'user_id' => $ctx['platformSupport']->id,
                'tenant_id' => $ctx['demoTenantId'],
                'access_level' => 'view',
            ])
            ->assertStatus(403);

        // 8. Akses tenant pelanggan tetap tidak berubah
        app('auth')->forgetGuards();
        $this->actingAs($ctx['customerOwner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['customerTenantId'])
            ->getJson('/api/v2/saas/store-settings')
            ->assertStatus(200);
    }
}
