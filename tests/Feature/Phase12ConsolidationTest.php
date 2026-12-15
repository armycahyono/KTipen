<?php

namespace Tests\Feature;

use App\Modules\Platform\Domain\Models\PlatformUser;
use App\Modules\SaaS\Application\Services\TenantProvisioningService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Phase12ConsolidationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('ktipen_platform_test', (string) config('database.connections.platform.database'));
        $this->assertSame('ktipen_operational_test', (string) config('database.connections.operational.database'));

        Artisan::call('migrate:fresh', [
            '--database' => 'platform',
            '--path' => 'database/migrations/platform',
        ]);
        Artisan::call('migrate:fresh', [
            '--database' => 'operational',
            '--path' => 'database/migrations/operational',
        ]);
        Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\PlatformSeeder']);
        Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\OperationalSeeder']);
    }

    public function test_tenant_and_platform_auth_logout_store_settings_shifts_and_guard_isolation(): void
    {
        $res = app(TenantProvisioningService::class)->registerAndProvision([
            'owner_name' => 'Owner P12',
            'store_name' => 'KTipen Toko P12',
            'email' => 'owner.p12@ktipen.test',
            'password' => 'SecretPass123!',
            'plan_code' => 'BUSINESS',
        ]);

        // 1. Operational Tenant Login
        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner.p12@ktipen.test',
            'password' => 'SecretPass123!',
        ])->assertStatus(200)->json('data');

        $token = $login['token'];
        $tenantId = (int) $res['tenant']->id;
        $branchId = (int) $res['branch']->id;
        $headers = [
            'Authorization' => 'Bearer ' . $token,
            'X-Tenant-ID' => (string) $tenantId,
            'X-Branch-ID' => (string) $branchId,
            'Accept' => 'application/json',
        ];

        // Active operational routes used by global shell & modules
        $this->withHeaders($headers)->getJson('/api/v1/auth/me')->assertStatus(200);
        $this->withHeaders($headers)->getJson('/api/v1/saas/store-settings')->assertStatus(200);
        $this->withHeaders($headers)->getJson('/api/v1/saas/audit-trail')->assertStatus(200);
        $this->withHeaders($headers)->getJson('/api/v1/saas/support-tickets')->assertStatus(200);
        $this->withHeaders($headers)->postJson('/api/v1/saas/support-tickets', [
            'subject' => 'Bantuan Printer',
            'priority' => 'normal',
            'description' => 'Tes buat tiket dukungan',
        ])->assertStatus(201);
        $this->withHeaders($headers)->getJson('/api/v1/branches')->assertStatus(200);
        $this->withHeaders($headers)->getJson('/api/v1/employees')->assertStatus(200);
        $this->withHeaders($headers)->getJson('/api/v1/customers')->assertStatus(200);
        $this->withHeaders($headers)->postJson('/api/v1/shifts/open', [
            'branch_id' => $branchId,
            'opening_cash' => 100000,
        ])->assertStatus(201);
        $this->withHeaders($headers)->getJson('/api/v1/shifts/active')->assertStatus(200);

        // Tenant token CANNOT access platform endpoints
        $this->withHeaders($headers)->getJson('/api/v1/platform/auth/me')->assertStatus(401);

        // Logout revokes token cleanly
        $this->withHeaders($headers)->postJson('/api/v1/auth/logout')->assertStatus(200);
        auth()->forgetGuards();
        $this->withHeaders($headers)->getJson('/api/v1/auth/me')->assertStatus(401);

        // 2. Platform Guard Isolation
        $pUser = PlatformUser::create([
            'name' => 'Admin Platform P12',
            'email' => 'platform.p12@ktipen.test',
            'password' => Hash::make('PlatPass123!'),
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        auth()->forgetGuards();
        $pLogin = $this->postJson('/api/v1/platform/auth/login', [
            'email' => $pUser->email,
            'password' => 'PlatPass123!',
        ])->assertStatus(200)->json('data');

        $pHeaders = [
            'Authorization' => 'Bearer ' . $pLogin['token'],
            'Accept' => 'application/json',
        ];
        $this->withHeaders($pHeaders)->getJson('/api/v1/platform/auth/me')->assertStatus(200);
        // Platform token CANNOT access operational endpoints
        $this->withHeaders($pHeaders)->getJson('/api/v1/saas/store-settings')->assertStatus(401);

        $this->withHeaders($pHeaders)->postJson('/api/v1/platform/auth/logout')->assertStatus(200);
        auth()->forgetGuards();
        $this->withHeaders($pHeaders)->getJson('/api/v1/platform/auth/me')->assertStatus(401);
    }

    public function test_pwa_manifest_and_legacy_api_calls_removed_from_active_frontend_shell(): void
    {
        $manifestPath = public_path('manifest.json');
        $this->assertFileExists($manifestPath);
        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        $this->assertSame('KTipen', $manifest['short_name'] ?? null);
        $this->assertStringContainsString('KTipen', $manifest['name'] ?? '');

        $swPath = public_path('sw.js');
        $this->assertFileExists($swPath);
        $this->assertStringContainsString('ktipen-cache-', (string) file_get_contents($swPath));

        $activeShellFiles = [
            base_path('frontend/src/App.tsx'),
            base_path('frontend/src/components/navigation/BusinessHeader.tsx'),
            base_path('frontend/src/components/navigation/BusinessSidebar.tsx'),
            base_path('frontend/src/components/navigation/navigationConfig.ts'),
            base_path('frontend/src/stores/useExperienceStore.ts'),
            base_path('frontend/src/services/api/posService.ts'),
            base_path('frontend/src/services/api/apiClient.ts'),
        ];

        foreach ($activeShellFiles as $file) {
            $content = (string) file_get_contents($file);
            $this->assertStringNotContainsString('/experience/configuration', $content, $file);
            $this->assertStringNotContainsString('/omnichannel/cashier-queue', $content, $file);
            $this->assertStringNotContainsString('/pos/shifts/open', $content, $file);
            $this->assertStringNotContainsString('SalamPOS', $content, $file);
        }
    }
}
