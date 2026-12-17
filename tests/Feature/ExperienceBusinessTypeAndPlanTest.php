<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\SaaS\Application\Services\ExperienceConfigurationService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ExperienceBusinessTypeAndPlanTest extends TestCase
{
    private static bool $migrated = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('ktipen_platform_test', config('database.connections.platform.database'));
        $this->assertSame('ktipen_operational_test', config('database.connections.operational.database'));

        if (!self::$migrated) {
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
            self::$migrated = true;
        }
    }

    public function test_business_type_presets_and_experience_mode_plan_gating(): void
    {
        $planId = DB::connection('platform')->table('subscription_plans')->insertGetId([
            'code' => 'FREE',
            'name' => 'Free Starter',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $tenantId = DB::connection('platform')->table('tenants')->insertGetId([
            'tenant_code' => 'TNT-' . strtoupper(substr(uniqid(), -6)),
            'name' => 'Toko Test Experience',
            'slug' => 'toko-test-exp-' . uniqid(),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::connection('platform')->table('tenant_subscriptions')->insert([
            'tenant_id' => $tenantId,
            'subscription_plan_id' => $planId,
            'billing_cycle' => 'free',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::on('operational')->create([
            'tenant_id' => $tenantId,
            'name' => 'Owner Exp',
            'email' => 'owner-exp-' . uniqid() . '@ktipen.test',
            'password' => Hash::make('Password123!'),
            'role' => 'owner',
            'status' => 'active',
        ]);

        $service = app(ExperienceConfigurationService::class);

        // Default business_type is retail
        $this->assertSame('retail', $service->getTenantBusinessType($tenantId));

        // Update business_type to fnb and verify preset
        $service->updateTenantBusinessType($tenantId, 'fnb', $user->id);
        $this->assertSame('fnb', $service->getTenantBusinessType($tenantId));

        $config = $service->buildConfiguration($tenantId, $user);
        $this->assertSame('fnb', $config['business_type']);
        $this->assertTrue($config['business_profile']['features']['show_tables']);
        $this->assertTrue($config['business_profile']['features']['show_dine_in']);

        // Plan FREE only unlocks 'simple'
        $this->assertTrue($service->isModeAllowedForTenant($tenantId, 'simple'));
        $this->assertFalse($service->isModeAllowedForTenant($tenantId, 'business'));
        $this->assertFalse($service->isModeAllowedForTenant($tenantId, 'professional'));

        // Trial unlocks all 3 modes
        $this->assertSame(['simple', 'business', 'professional'], $service->getAllowedModesForPlan('FREE', 'trial'));
        $this->assertSame(['simple', 'business'], $service->getAllowedModesForPlan('BUSINESS', 'active'));
        $this->assertSame(['simple', 'business', 'professional'], $service->getAllowedModesForPlan('PRO', 'active'));
    }
}
