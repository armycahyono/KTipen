<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\SaaS\Application\Services\ExperienceConfigurationService;
use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class TenantOnboardingExperienceTest extends TestCase
{
    use DatabaseTransactions;

    private function onboardingPayload(string $suffix, array $overrides = []): array
    {
        return array_merge([
            'owner_name' => "Pemilik Baru {$suffix}",
            'email' => "onboard-{$suffix}@example.test",
            'phone' => '081234567890',
            'password' => 'password123',
            'store_name' => "Toko Baru {$suffix}",
            'business_type' => 'retail',
            'city' => 'Bandung',
            'plan_code' => 'trial',
        ], $overrides);
    }

    public function test_new_tenant_without_experience_mode_defaults_to_simple_and_works_immediately_without_relogin(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $payload = $this->onboardingPayload("def-{$sfx}");

        $res = $this->postJson('/api/v2/auth/register-tenant', $payload)
            ->assertStatus(201)
            ->assertJsonPath('data.experience_mode', 'simple');

        $tenantId = (int) $res->json('data.tenant.id');
        $token = (string) $res->json('data.token');
        $this->assertGreaterThan(0, $tenantId);
        $this->assertNotEmpty($token);

        // Pastikan tersimpan di tenant_settings pada tenant yang tepat
        $settingRow = DB::table('tenant_settings')
            ->where('tenant_id', $tenantId)
            ->where('setting_key', 'experience_settings')
            ->first();
        $this->assertNotNull($settingRow);
        $decoded = json_decode((string) $settingRow->setting_value, true);
        $this->assertEquals('simple', $decoded['experience_mode'] ?? null);

        // Langsung akses GET /api/v2/experience/configuration dengan token onboarding (tanpa login ulang)
        $configRes = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v2/experience/configuration')
            ->assertStatus(200)
            ->assertJsonPath('data.tenant.id', $tenantId)
            ->assertJsonPath('data.experience.mode', 'simple')
            ->assertJsonPath('data.experience.is_default', false)
            ->assertJsonPath('data.dashboard.layout', 'simple');

        $navIds = collect($configRes->json('data.navigation'))->pluck('id')->all();
        $this->assertContains('dashboard', $navIds);
        $this->assertContains('pos', $navIds);
        $this->assertNotContains('procurement', $navIds);
        $this->assertNotContains('finance', $navIds);
    }

    public function test_new_tenant_can_choose_business_or_professional_independent_of_subscription_plan(): void
    {
        $sfx = substr((string) uniqid(), -6);

        // Kombinasi 1: Simple + Paket Business (onboarding berbayar mulai sebagai TRIAL + tagihan pending)
        $resSimpleBiz = $this->postJson('/api/v2/auth/register-tenant', $this->onboardingPayload("sp-{$sfx}", [
            'experience_mode' => 'simple',
            'plan_code' => 'business',
        ]))
            ->assertStatus(201)
            ->assertJsonPath('data.experience_mode', 'simple')
            ->assertJsonPath('data.subscription.status', 'trial');

        $tenantSimplePro = (int) $resSimpleBiz->json('data.tenant.id');
        $tokenSimplePro = (string) $resSimpleBiz->json('data.token');

        $this->withHeader('Authorization', "Bearer {$tokenSimplePro}")
            ->getJson('/api/v2/experience/configuration')
            ->assertStatus(200)
            ->assertJsonPath('data.experience.mode', 'simple')
            ->assertJsonPath('data.entitlements.plan.code', 'TRIAL');

        // Kombinasi 2: Business + Paket Starter (onboarding berbayar mulai sebagai TRIAL + tagihan pending)
        $resBizStarter = $this->postJson('/api/v2/auth/register-tenant', $this->onboardingPayload("bs-{$sfx}", [
            'experience_mode' => 'business',
            'plan_code' => 'starter',
        ]))
            ->assertStatus(201)
            ->assertJsonPath('data.experience_mode', 'business')
            ->assertJsonPath('data.subscription.status', 'trial');

        $tokenBizStarter = (string) $resBizStarter->json('data.token');
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', "Bearer {$tokenBizStarter}")
            ->getJson('/api/v2/experience/configuration')
            ->assertStatus(200)
            ->assertJsonPath('data.experience.mode', 'business')
            ->assertJsonPath('data.entitlements.plan.code', 'TRIAL');

        // Kombinasi 3: Professional + Paket Starter
        $resProStarter = $this->postJson('/api/v2/auth/register-tenant', $this->onboardingPayload("ps-{$sfx}", [
            'experience_mode' => 'professional',
            'plan_code' => 'starter',
        ]))
            ->assertStatus(201)
            ->assertJsonPath('data.experience_mode', 'professional');

        $tenantProStarter = (int) $resProStarter->json('data.tenant.id');
        $this->assertNotEquals($tenantSimplePro, $tenantProStarter);

        $tokenProStarter = (string) $resProStarter->json('data.token');
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', "Bearer {$tokenProStarter}")
            ->getJson('/api/v2/experience/configuration')
            ->assertStatus(200)
            ->assertJsonPath('data.experience.mode', 'professional')
            ->assertJsonPath('data.dashboard.layout', 'professional');
    }

    public function test_invalid_experience_mode_is_rejected_and_does_not_create_tenant(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $email = "invalid-mode-{$sfx}@example.test";

        $this->postJson('/api/v2/auth/register-tenant', $this->onboardingPayload("inv-{$sfx}", [
            'email' => $email,
            'experience_mode' => 'ultra_custom',
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['experience_mode']);

        $this->assertFalse(DB::table('users')->where('email', $email)->exists());
        $this->assertFalse(DB::table('tenants')->where('email', $email)->exists());
    }

    public function test_legacy_tenants_preserve_default_business_or_existing_mode(): void
    {
        $sfx = substr((string) uniqid(), -6);

        // Tenant lama tanpa experience_settings -> tetap Business
        $legacyOwnerA = User::factory()->create([
            'email' => "legacy-a-{$sfx}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);
        $legacyTenantA = DB::table('tenants')->insertGetId([
            'name' => "Toko Lama A {$sfx}",
            'slug' => "toko-lama-a-{$sfx}",
            'business_code' => 'LGA-' . strtoupper($sfx),
            'email' => "legacy-a-{$sfx}@example.test",
            'phone' => '081200000001',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'owner_user_id' => $legacyOwnerA->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $legacyTenantA,
            'user_id' => $legacyOwnerA->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Tenant lama dengan mode professional tersimpan -> tetap Professional
        $legacyOwnerB = User::factory()->create([
            'email' => "legacy-b-{$sfx}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);
        $legacyTenantB = DB::table('tenants')->insertGetId([
            'name' => "Toko Lama B {$sfx}",
            'slug' => "toko-lama-b-{$sfx}",
            'business_code' => 'LGB-' . strtoupper($sfx),
            'email' => "legacy-b-{$sfx}@example.test",
            'phone' => '081200000002',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'owner_user_id' => $legacyOwnerB->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $legacyTenantB,
            'user_id' => $legacyOwnerB->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('tenant_settings')->insert([
            'tenant_id' => $legacyTenantB,
            'setting_key' => 'experience_settings',
            'setting_value' => json_encode(['experience_mode' => 'professional', 'version' => 1]),
            'setting_type' => 'json',
            'is_encrypted' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Verifikasi keduanya tidak terpengaruh default Simple onboarding
        $this->actingAs($legacyOwnerA, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $legacyTenantA)
            ->getJson('/api/v2/experience/configuration')
            ->assertStatus(200)
            ->assertJsonPath('data.experience.mode', 'business')
            ->assertJsonPath('data.experience.is_default', true);

        $this->actingAs($legacyOwnerB, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $legacyTenantB)
            ->getJson('/api/v2/experience/configuration')
            ->assertStatus(200)
            ->assertJsonPath('data.experience.mode', 'professional')
            ->assertJsonPath('data.experience.is_default', false);
    }

    public function test_onboarding_rolls_back_atomically_when_experience_mode_save_fails(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $email = "rollback-{$sfx}@example.test";

        // Simulasikan kegagalan penyimpanan Experience Mode di tengah transaksi onboarding
        $failingService = new class(app(TenantEntitlementService::class)) extends ExperienceConfigurationService {
            public function updateTenantMode(int $tenantId, string $mode, ?int $updatedBy = null): array
            {
                throw new RuntimeException('Simulated experience_settings persistence failure');
            }
        };
        $this->app->instance(ExperienceConfigurationService::class, $failingService);

        $this->postJson('/api/v2/auth/register-tenant', $this->onboardingPayload("rb-{$sfx}", [
            'email' => $email,
            'experience_mode' => 'simple',
        ]))->assertStatus(500);

        // Pastikan seluruh tenant & user ter-rollback (tidak ada tenant setengah jadi)
        $this->assertFalse(DB::table('users')->where('email', $email)->exists());
        $this->assertFalse(DB::table('tenants')->where('email', $email)->exists());
    }
}
