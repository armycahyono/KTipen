<?php

namespace Tests\Feature;

use App\Core\Tenancy\TenantContext;
use App\Models\User;
use App\Modules\Platform\Domain\Models\PlatformUser;
use App\Modules\SaaS\Application\Services\SubscriptionService;
use App\Modules\SaaS\Application\Services\TenantProvisioningService;
use App\Modules\SaaS\Domain\Models\SubscriptionPlan;
use App\Modules\SaaS\Domain\Models\Tenant;
use App\Modules\SaaS\Domain\Models\TenantSubscription;
use Database\Seeders\OperationalSeeder;
use Database\Seeders\PlatformSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class Phase5AuthAndSaasCoreTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('ktipen_platform_test', config('database.connections.platform.database'));
        $this->assertSame('ktipen_operational_test', config('database.connections.operational.database'));

        Artisan::call('migrate:fresh', [
            '--database' => 'platform',
            '--path' => 'database/migrations/platform',
            '--force' => true,
        ]);
        Artisan::call('migrate:fresh', [
            '--database' => 'operational',
            '--path' => 'database/migrations/operational',
            '--force' => true,
        ]);

        (new PlatformSeeder())->run();
        (new OperationalSeeder())->run();
    }

    public function test_platform_authentication_lifecycle_and_guard_isolation(): void
    {
        $admin = PlatformUser::on('platform')->create([
            'name' => 'Super Admin KTipen',
            'email' => 'admin@ktipen.test',
            'password' => Hash::make('AdminSecret123!'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        // 1. Login gagal (password salah)
        $this->postJson('/api/v1/platform/auth/login', [
            'email' => 'admin@ktipen.test',
            'password' => 'WrongPassword!',
        ])->assertStatus(422);

        // 2. Login berhasil
        $login = $this->postJson('/api/v1/platform/auth/login', [
            'email' => 'admin@ktipen.test',
            'password' => 'AdminSecret123!',
        ])->assertStatus(200);

        $token = $login->json('data.token');
        $this->assertNotEmpty($token);
        $this->assertSame('platform_sanctum', $login->json('data.guard'));

        // 3. Token valid pada /platform/auth/me
        $this->withToken($token)
            ->getJson('/api/v1/platform/auth/me')
            ->assertStatus(200)
            ->assertJsonPath('data.user.email', 'admin@ktipen.test');

        // 4. Token tidak valid ditolak
        auth()->forgetGuards();
        $this->withToken('invalid-token-xyz')
            ->getJson('/api/v1/platform/auth/me')
            ->assertStatus(401);

        // 5. Token platform ditolak oleh endpoint operational
        auth()->forgetGuards();
        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertStatus(401);

        // 6. Logout / token revocation
        auth()->forgetGuards();
        $this->withToken($token)
            ->postJson('/api/v1/platform/auth/logout')
            ->assertStatus(200);

        auth()->forgetGuards();
        $this->withToken($token)
            ->getJson('/api/v1/platform/auth/me')
            ->assertStatus(401);

        // 7. Password reset platform
        $forgot = $this->postJson('/api/v1/platform/auth/password/forgot', [
            'email' => 'admin@ktipen.test',
        ])->assertStatus(200);
        $resetToken = $forgot->json('data.reset_token');
        $this->assertNotEmpty($resetToken);

        $this->postJson('/api/v1/platform/auth/password/reset', [
            'email' => 'admin@ktipen.test',
            'token' => $resetToken,
            'password' => 'NewAdminSecret123!',
            'password_confirmation' => 'NewAdminSecret123!',
        ])->assertStatus(200);

        $this->postJson('/api/v1/platform/auth/login', [
            'email' => 'admin@ktipen.test',
            'password' => 'NewAdminSecret123!',
        ])->assertStatus(200);

        $this->assertDatabaseHas('platform_audit_logs', [
            'platform_user_id' => $admin->id,
            'action' => 'PLATFORM_PASSWORD_RESET',
        ], 'platform');
    }

    public function test_operational_auth_multi_tenant_context_and_guard_isolation(): void
    {
        $prov = app(TenantProvisioningService::class);
        $t1 = $prov->registerAndProvision([
            'owner_name' => 'Budi Santoso',
            'store_name' => 'Warung Budi 1',
            'email' => 'budi@ktipen.test',
            'password' => 'BudiPass123!',
        ]);

        // Buat tenant kedua dan daftarkan user Budi sebagai anggota (multi-tenant user)
        $tenant2 = Tenant::on('platform')->create([
            'tenant_code' => 'KTP-MULTI2',
            'name' => 'Warung Budi 2',
            'slug' => 'warung-budi-2',
            'owner_email' => 'budi@ktipen.test',
            'owner_user_id' => $t1['user']->id,
            'status' => 'active',
        ]);
        DB::connection('operational')->table('tenant_users')->insert([
            'tenant_id' => $tenant2->id,
            'user_id' => $t1['user']->id,
            'role' => 'admin',
            'membership_status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Login gagal
        $this->postJson('/api/v1/auth/login', [
            'email' => 'budi@ktipen.test',
            'password' => 'SalahPass!',
        ])->assertStatus(422);

        // Login berhasil
        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'budi@ktipen.test',
            'password' => 'BudiPass123!',
        ])->assertStatus(200);

        $opToken = $login->json('data.token');
        $this->assertCount(2, $login->json('data.tenants'));

        // Token operational ditolak oleh endpoint platform
        auth()->forgetGuards();
        $this->withToken($opToken)
            ->getJson('/api/v1/platform/auth/me')
            ->assertStatus(401);

        // Switch context ke tenant 2
        auth()->forgetGuards();
        $this->withToken($opToken)
            ->postJson('/api/v1/auth/switch-context', [
                'tenant_id' => $tenant2->id,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.active_tenant.id', $tenant2->id);

        // Logout & revocation
        auth()->forgetGuards();
        $this->withToken($opToken)
            ->postJson('/api/v1/auth/logout')
            ->assertStatus(200);

        auth()->forgetGuards();
        $this->withToken($opToken)
            ->getJson('/api/v1/auth/me')
            ->assertStatus(401);
    }

    public function test_tenant_resolution_context_cleanup_and_default_deny_branch_warehouse(): void
    {
        $prov = app(TenantProvisioningService::class);
        $a = $prov->registerAndProvision([
            'owner_name' => 'Owner A',
            'store_name' => 'Toko A',
            'email' => 'ownera@ktipen.test',
            'password' => 'OwnerAPass123!',
        ]);
        $b = $prov->registerAndProvision([
            'owner_name' => 'Owner B',
            'store_name' => 'Toko B',
            'email' => 'ownerb@ktipen.test',
            'password' => 'OwnerBPass123!',
        ]);

        $tenantAId = (int) $a['tenant']->id;
        $tenantBId = (int) $b['tenant']->id;
        $branchA1 = (int) $a['branch']->id;
        $whA1 = (int) $a['warehouse']->id;

        // Tambah cabang 2 & gudang 2 di Tenant A
        $opDb = DB::connection('operational');
        $branchA2 = $opDb->table('branches')->insertGetId([
            'tenant_id' => $tenantAId, 'code' => 'BR-02', 'name' => 'Cabang 2', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $whA2 = $opDb->table('warehouses')->insertGetId([
            'tenant_id' => $tenantAId, 'code' => 'WH-02', 'name' => 'Gudang 2', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $opDb->table('branch_warehouse')->insert([
            'tenant_id' => $tenantAId, 'branch_id' => $branchA2, 'warehouse_id' => $whA2, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        // Buat kasir yang HANYA diberi akses branchA1 & whA1
        $cashier = User::on('operational')->create([
            'name' => 'Kasir A1',
            'email' => 'kasira1@ktipen.test',
            'password' => Hash::make('KasirPass123!'),
            'role' => 'cashier',
            'status' => 'active',
        ]);
        $opDb->table('tenant_users')->insert([
            'tenant_id' => $tenantAId, 'user_id' => $cashier->id, 'role' => 'cashier', 'membership_status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $opDb->table('user_branch_access')->insert([
            'tenant_id' => $tenantAId, 'user_id' => $cashier->id, 'branch_id' => $branchA1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $opDb->table('user_warehouse_access')->insert([
            'tenant_id' => $tenantAId, 'user_id' => $cashier->id, 'warehouse_id' => $whA1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $cashierToken = $cashier->createToken('pos')->plainTextToken;

        // 1. Akses tenant aktif + branch & warehouse yang diizinkan -> 200 & TenantContext dibersihkan setelah request
        $this->withToken($cashierToken)
            ->withHeaders([
                'X-Tenant-ID' => (string) $tenantAId,
                'X-Branch-ID' => (string) $branchA1,
                'X-Warehouse-ID' => (string) $whA1,
            ])
            ->getJson('/api/v1/customers')
            ->assertStatus(200);
        $this->assertFalse(app(TenantContext::class)->hasTenant(), 'TenantContext harus selalu dibersihkan setelah request selesai.');

        // 2. Kasir mencoba ganti X-Tenant-ID ke Tenant B -> ditolak 403
        auth()->forgetGuards();
        $this->withToken($cashierToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantBId])
            ->getJson('/api/v1/customers')
            ->assertStatus(403);

        // 3. Kasir mencoba akses branchA2 (tidak diizinkan) -> ditolak 403
        auth()->forgetGuards();
        $this->withToken($cashierToken)
            ->withHeaders([
                'X-Tenant-ID' => (string) $tenantAId,
                'X-Branch-ID' => (string) $branchA2,
            ])
            ->getJson('/api/v1/customers')
            ->assertStatus(403);

        // 4. Kasir mencoba akses whA2 (tidak diizinkan) -> ditolak 403
        auth()->forgetGuards();
        $this->withToken($cashierToken)
            ->withHeaders([
                'X-Tenant-ID' => (string) $tenantAId,
                'X-Branch-ID' => (string) $branchA1,
                'X-Warehouse-ID' => (string) $whA2,
            ])
            ->getJson('/api/v1/customers')
            ->assertStatus(403);

        // 5. Tenant tidak valid -> 400 / 403
        auth()->forgetGuards();
        $this->withToken($cashierToken)
            ->withHeaders(['X-Tenant-ID' => '999999'])
            ->getJson('/api/v1/customers')
            ->assertStatus(403);
    }

    public function test_registration_failure_compensation_retry_and_idempotency(): void
    {
        $service = app(TenantProvisioningService::class);

        // 1. Simulasi kegagalan sebelum pembuatan operational user
        $failed = false;
        try {
            $service->registerAndProvision([
                'owner_name' => 'Rina',
                'store_name' => 'Toko Rina',
                'email' => 'rina@ktipen.test',
                'password' => 'RinaPass123!',
                'idempotency_key' => 'reg-rina-001',
            ], function (string $stage) {
                if ($stage === 'before_user') {
                    throw new RuntimeException('Simulated operational user creation failure');
                }
            });
        } catch (RuntimeException) {
            $failed = true;
        }
        $this->assertTrue($failed);

        // Pastikan tidak ada user yatim di operational DB & tenant berstatus provisioning_failed
        $this->assertDatabaseMissing('users', ['email' => 'rina@ktipen.test'], 'operational');
        $failedTenant = Tenant::on('platform')->where('owner_email', 'rina@ktipen.test')->firstOrFail();
        $this->assertSame('provisioning_failed', $failedTenant->status);
        $this->assertDatabaseHas('platform_audit_logs', [
            'tenant_id' => $failedTenant->id,
            'action' => 'TENANT_PROVISIONING_FAILED',
        ], 'platform');

        // 2. Simulasi kegagalan pada pembuatan branch -> user di operational ikut ter-rollback!
        $branchFailed = false;
        try {
            $service->registerAndProvision([
                'owner_name' => 'Rina',
                'store_name' => 'Toko Rina',
                'email' => 'rina@ktipen.test',
                'password' => 'RinaPass123!',
                'idempotency_key' => 'reg-rina-001',
            ], function (string $stage) {
                if ($stage === 'before_branch') {
                    throw new RuntimeException('Simulated branch creation failure');
                }
            });
        } catch (RuntimeException) {
            $branchFailed = true;
        }
        $this->assertTrue($branchFailed);
        $this->assertDatabaseMissing('users', ['email' => 'rina@ktipen.test'], 'operational');
        $this->assertSame(1, Tenant::on('platform')->where('owner_email', 'rina@ktipen.test')->count());

        // 3. Retry berhasil via HTTP endpoint -> melanjutkan tenant yang sama (TIDAK duplikat) & menerbitkan token
        $resp = $this->postJson('/api/v1/auth/register-tenant', [
            'owner_name' => 'Rina',
            'store_name' => 'Toko Rina',
            'email' => 'rina@ktipen.test',
            'password' => 'RinaPass123!',
            'idempotency_key' => 'reg-rina-001',
        ])->assertStatus(201);

        $this->assertSame($failedTenant->id, $resp->json('data.tenant.id'));
        $this->assertSame('active', $resp->json('data.tenant.status'));
        $this->assertNotEmpty($resp->json('data.token'));
        $this->assertSame(1, Tenant::on('platform')->where('owner_email', 'rina@ktipen.test')->count());

        // 4. Idempotency: request ulang dengan idempotency_key sama tidak membuat tenant duplikat
        $resp2 = $this->postJson('/api/v1/auth/register-tenant', [
            'owner_name' => 'Rina',
            'store_name' => 'Toko Rina',
            'email' => 'rina@ktipen.test',
            'password' => 'RinaPass123!',
            'idempotency_key' => 'reg-rina-001',
        ])->assertStatus(201);
        $this->assertSame($failedTenant->id, $resp2->json('data.tenant.id'));
        $this->assertSame(1, Tenant::on('platform')->where('owner_email', 'rina@ktipen.test')->count());

        // 5. Email duplikat tanpa idempotency_key sama -> ditolak 422
        $this->postJson('/api/v1/auth/register-tenant', [
            'owner_name' => 'Rina Lain',
            'store_name' => 'Toko Rina Lain',
            'email' => 'rina@ktipen.test',
            'password' => 'RinaPass123!',
        ])->assertStatus(422);
    }

    public function test_subscription_statuses_free_permanent_trial_and_dynamic_capacity(): void
    {
        $prov = app(TenantProvisioningService::class);
        $subService = app(SubscriptionService::class);

        // 1. FREE permanen (meskipun ends_at tidak diset / tanpa trial)
        $freeRes = $prov->registerAndProvision([
            'owner_name' => 'Free Owner',
            'store_name' => 'Toko Free',
            'email' => 'free@ktipen.test',
            'password' => 'FreePass123!',
            'plan_code' => 'FREE',
        ]);
        $freeSummary = $subService->getTenantSubscriptionSummary((int) $freeRes['tenant']->id);
        $this->assertSame('FREE', $freeSummary['plan']['code']);
        $this->assertTrue($freeSummary['is_free_permanent']);
        $this->assertTrue($freeSummary['is_operational_allowed']);
        // Batas kapasitas yang belum dikonfigurasi => unlimited (bukan batas kecil diam-diam)
        $this->assertTrue($freeSummary['capacities']['branches']['unlimited']);

        // 2. Uji konfigurasi batas kapasitas dinamis melalui SubscriptionPlan
        SubscriptionPlan::on('platform')->where('code', 'FREE')->update([
            'limits' => ['max_branches' => 1],
        ]);
        $capCheck = $subService->checkCapacity((int) $freeRes['tenant']->id, 'branches');
        $this->assertFalse($capCheck['allowed'], 'Batas 1 cabang harus menolak penambahan cabang kedua.');

        // 3. TRIAL 30 hari pada BUSINESS
        $trialRes = $prov->registerAndProvision([
            'owner_name' => 'Trial Owner',
            'store_name' => 'Toko Trial',
            'email' => 'trial@ktipen.test',
            'password' => 'TrialPass123!',
            'start_trial' => true,
        ]);
        $trialSummary = $subService->getTenantSubscriptionSummary((int) $trialRes['tenant']->id);
        $this->assertSame('BUSINESS', $trialSummary['plan']['code']);
        $this->assertSame('trial', $trialSummary['status']);
        $this->assertTrue($trialSummary['is_operational_allowed']);

        // 4. Expired subscription
        TenantSubscription::on('platform')
            ->where('tenant_id', $trialRes['tenant']->id)
            ->update(['trial_ends_at' => now()->subDay(), 'ends_at' => now()->subDay()]);
        $expiredSummary = $subService->getTenantSubscriptionSummary((int) $trialRes['tenant']->id);
        $this->assertSame('expired', $expiredSummary['status']);
        $this->assertFalse($expiredSummary['is_operational_allowed']);

        // 5. Suspended tenant
        Tenant::on('platform')->where('id', $freeRes['tenant']->id)->update(['status' => 'suspended']);
        $suspSummary = $subService->getTenantSubscriptionSummary((int) $freeRes['tenant']->id);
        $this->assertSame('suspended', $suspSummary['status']);
        $this->assertFalse($suspSummary['is_operational_allowed']);
    }

    public function test_platform_tenant_management_authorization_suspend_reactivate_and_audit(): void
    {
        $prov = app(TenantProvisioningService::class);
        $tenantRes = $prov->registerAndProvision([
            'owner_name' => 'Siti',
            'store_name' => 'Toko Siti',
            'email' => 'siti@ktipen.test',
            'password' => 'SitiPass123!',
        ]);
        $tenantId = (int) $tenantRes['tenant']->id;
        $ownerToken = $tenantRes['user']->createToken('pos')->plainTextToken;

        $superAdmin = PlatformUser::on('platform')->create([
            'name' => 'Platform Admin',
            'email' => 'padmin@ktipen.test',
            'password' => Hash::make('AdminPass123!'),
            'role' => 'platform_admin',
            'is_active' => true,
        ]);
        $adminToken = $superAdmin->createToken('console')->plainTextToken;

        $supportUser = PlatformUser::on('platform')->create([
            'name' => 'Platform Support',
            'email' => 'psupport@ktipen.test',
            'password' => Hash::make('SupportPass123!'),
            'role' => 'support',
            'is_active' => true,
        ]);
        $supportToken = $supportUser->createToken('console')->plainTextToken;

        // 1. Admin dapat melihat daftar & detail tenant
        $this->withToken($adminToken)
            ->getJson('/api/v1/platform/tenants?search=Siti&status=active')
            ->assertStatus(200)
            ->assertJsonPath('data.data.0.id', $tenantId);

        $this->withToken($adminToken)
            ->getJson("/api/v1/platform/tenants/{$tenantId}")
            ->assertStatus(200)
            ->assertJsonPath('data.operational_summary.branches_count', 1);

        // 2. Role support tanpa otorisasi ditolak (403) saat mencoba suspend
        auth()->forgetGuards();
        $this->withToken($supportToken)
            ->postJson("/api/v1/platform/tenants/{$tenantId}/suspend", ['reason' => 'Test'])
            ->assertStatus(403);

        // 3. Admin melakukan suspend -> tenant ditolak di endpoint operasional + audit log tercatat
        auth()->forgetGuards();
        $this->withToken($adminToken)
            ->postJson("/api/v1/platform/tenants/{$tenantId}/suspend", ['reason' => 'Pelanggaran kebijakan'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'suspended');

        $this->assertDatabaseHas('platform_audit_logs', [
            'platform_user_id' => $superAdmin->id,
            'tenant_id' => $tenantId,
            'action' => 'TENANT_SUSPENDED',
        ], 'platform');

        auth()->forgetGuards();
        $this->withToken($ownerToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->getJson('/api/v1/customers')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ERR_TENANT_SUSPENDED');

        // 4. Admin melakukan reactivate -> tenant dapat mengakses operasional kembali + audit log tercatat
        auth()->forgetGuards();
        $this->withToken($adminToken)
            ->postJson("/api/v1/platform/tenants/{$tenantId}/reactivate", ['reason' => 'Masalah selesai'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('platform_audit_logs', [
            'platform_user_id' => $superAdmin->id,
            'tenant_id' => $tenantId,
            'action' => 'TENANT_REACTIVATED',
        ], 'platform');

        auth()->forgetGuards();
        $this->withToken($ownerToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->getJson('/api/v1/customers')
            ->assertStatus(200);
    }
}
