<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\SaaS\Domain\Models\AddonProduct;
use App\Modules\SaaS\Domain\Models\Feature;
use App\Modules\SaaS\Domain\Models\SubscriptionPlan;
use App\Modules\SaaS\Domain\Models\TenantAddon;
use App\Modules\SaaS\Domain\Models\TenantEntitlementOverride;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FrontendEntitlementSyncTest extends TestCase
{
    use DatabaseTransactions;

    private function createTenantInProfessionalMode(string $planCode): array
    {
        $slug = 'sync-' . Str::lower(Str::random(8));
        $tenantId = (int) DB::table('tenants')->insertGetId([
            'name' => 'Tenant ' . $slug,
            'slug' => $slug,
            'business_code' => 'BC' . strtoupper(Str::random(6)),
            'email' => $slug . '@example.test',
            'phone' => '081200000000',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Set experience mode = professional so all mode-level navigation/widgets/reports are candidates,
        // allowing us to isolate entitlement-driven filtering cleanly.
        DB::table('tenant_settings')->insert([
            'tenant_id' => $tenantId,
            'setting_key' => 'experience_settings',
            'setting_value' => json_encode(['experience_mode' => 'professional']),
            'setting_type' => 'json',
            'is_encrypted' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $plan = SubscriptionPlan::where('code', $planCode)->firstOrFail();
        DB::table('tenant_subscriptions')->insert([
            'tenant_id' => $tenantId,
            'subscription_plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
            'status' => 'active',
            'start_date' => now()->subDay(),
            'end_date' => now()->addDays(29),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $owner = User::create([
            'name' => 'Owner ' . $slug,
            'email' => 'owner-' . $slug . '@example.test',
            'phone' => '081200000001',
            'role' => 'owner',
            'status' => 'active',
            'password' => Hash::make('secret123'),
        ]);

        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $owner->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$tenantId, $owner];
    }

    public function test_plans_starter_pro_business_enterprise_sync_navigation_widgets_and_reports(): void
    {
        // 1. FREE
        [, $starterOwner] = $this->createTenantInProfessionalMode('FREE');
        Sanctum::actingAs($starterOwner, ['*']);
        $sData = $this->getJson('/api/v2/experience/configuration')->assertStatus(200)->json('data');

        $sNav = array_column($sData['navigation'], 'id');
        $this->assertContains('pos', $sNav);
        $this->assertContains('catalog', $sNav);
        $this->assertNotContains('omnichannel', $sNav);
        $this->assertNotContains('export_report', $sData['dashboard']['widgets']);
        $this->assertNotContains('ar_ap_summary', $sData['dashboard']['widgets']);
        $this->assertContains('sales_summary', $sData['reports']);
        $this->assertNotContains('inventory_opname', $sData['reports']);
        $this->assertNotContains('finance_pnl', $sData['reports']);

        // 2. STARTER
        [, $proOwner] = $this->createTenantInProfessionalMode('STARTER');
        Sanctum::actingAs($proOwner, ['*']);
        $pData = $this->getJson('/api/v2/experience/configuration')->assertStatus(200)->json('data');

        $pNav = array_column($pData['navigation'], 'id');
        $this->assertNotContains('omnichannel', $pNav);
        $this->assertNotContains('export_report', $pData['dashboard']['widgets']);
        $this->assertNotContains('ar_ap_summary', $pData['dashboard']['widgets']);
        $this->assertNotContains('daily_summary', $pData['dashboard']['widgets']);
        $this->assertNotContains('procurement_orders', $pData['reports']);
        $this->assertNotContains('finance_pnl', $pData['reports']);

        // 3. BUSINESS
        [, $bizOwner] = $this->createTenantInProfessionalMode('BUSINESS');
        Sanctum::actingAs($bizOwner, ['*']);
        $bData = $this->getJson('/api/v2/experience/configuration')->assertStatus(200)->json('data');
        $this->assertContains('omnichannel', array_column($bData['navigation'], 'id'));
        $this->assertContains('daily_summary', $bData['dashboard']['widgets']);
        $this->assertContains('inventory_opname', $bData['reports']);
        $this->assertNotContains('finance_pnl', $bData['reports']);

        // 4. ENTERPRISE
        [, $entOwner] = $this->createTenantInProfessionalMode('ENTERPRISE');
        Sanctum::actingAs($entOwner, ['*']);
        $eData = $this->getJson('/api/v2/experience/configuration')->assertStatus(200)->json('data');
        $this->assertContains('finance_pnl', $eData['reports']);
        $this->assertContains('accounting.general_ledger', $eData['entitlements']['effective_features']);
    }

    public function test_addon_active_vs_expired_and_overrides_and_subscription_upgrade_reflect_immediately(): void
    {
        [$tenantId, $owner] = $this->createTenantInProfessionalMode('FREE');
        Sanctum::actingAs($owner, ['*']);

        // 5. ADD-WH aktif membuka laporan stock opname
        $addWh = AddonProduct::where('addon_code', 'ADD-WH')->firstOrFail();
        $ta = TenantAddon::create([
            'tenant_id' => $tenantId,
            'addon_product_id' => $addWh->id,
            'quantity' => 1,
            'status' => TenantAddon::STATUS_ACTIVE,
            'expires_at' => now()->addDays(10),
        ]);
        $data = $this->getJson('/api/v2/experience/configuration')->assertStatus(200)->json('data');
        $this->assertContains('inventory_opname', $data['reports']);

        // 6. ADD-WH expired menyembunyikan laporan stock opname
        $ta->update(['status' => TenantAddon::STATUS_EXPIRED, 'expires_at' => now()->subHour()]);
        $dataExpired = $this->getJson('/api/v2/experience/configuration')->assertStatus(200)->json('data');
        $this->assertNotContains('inventory_opname', $dataExpired['reports']);

        // 7. Override feature_grant untuk omnichannel.online_store membuka menu omnichannel
        $ecom = Feature::where('feature_key', 'omnichannel.online_store')->firstOrFail();
        $grant = TenantEntitlementOverride::create([
            'tenant_id' => $tenantId,
            'override_type' => TenantEntitlementOverride::TYPE_FEATURE_GRANT,
            'target_key' => 'omnichannel.online_store',
            'feature_id' => $ecom->id,
            'reason' => 'Grant webstore',
            'is_active' => true,
        ]);
        $dataGranted = $this->getJson('/api/v2/experience/configuration')->assertStatus(200)->json('data');
        $this->assertContains('omnichannel', array_column($dataGranted['navigation'], 'id'));

        // 8. Override feature_revoke mencabut menu omnichannel
        $grant->update(['is_active' => false]);
        TenantEntitlementOverride::create([
            'tenant_id' => $tenantId,
            'override_type' => TenantEntitlementOverride::TYPE_FEATURE_REVOKE,
            'target_key' => 'omnichannel.online_store',
            'feature_id' => $ecom->id,
            'reason' => 'Revoke webstore',
            'is_active' => true,
        ]);

        // 10. Upgrade subscription STARTER -> BUSINESS langsung memperbarui tampilan selain fitur yang di-revoke
        $business = SubscriptionPlan::where('code', 'BUSINESS')->firstOrFail();
        DB::table('tenant_subscriptions')->where('tenant_id', $tenantId)->update(['subscription_plan_id' => $business->id]);

        $dataUpgraded = $this->getJson('/api/v2/experience/configuration')->assertStatus(200)->json('data');
        $this->assertContains('daily_summary', $dataUpgraded['dashboard']['widgets']);
        $this->assertNotContains('omnichannel.online_store', $dataUpgraded['entitlements']['effective_features']);
    }

    public function test_tenants_do_not_share_entitlement_cache(): void
    {
        [$tenantA, $ownerA] = $this->createTenantInProfessionalMode('FREE');
        [$tenantB, $ownerB] = $this->createTenantInProfessionalMode('ENTERPRISE');

        Sanctum::actingAs($ownerA, ['*']);
        $resA = $this->getJson('/api/v2/experience/configuration')->assertStatus(200)->json('data');

        Sanctum::actingAs($ownerB, ['*']);
        $resB = $this->getJson('/api/v2/experience/configuration')->assertStatus(200)->json('data');

        $this->assertSame($tenantA, $resA['tenant']['id']);
        $this->assertSame($tenantB, $resB['tenant']['id']);
        $this->assertNotContains('accounting.general_ledger', $resA['entitlements']['effective_features']);
        $this->assertContains('accounting.general_ledger', $resB['entitlements']['effective_features']);
    }
}
