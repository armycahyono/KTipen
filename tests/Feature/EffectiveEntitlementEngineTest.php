<?php

namespace Tests\Feature;

use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use App\Modules\SaaS\Domain\Models\AddonDependency;
use App\Modules\SaaS\Domain\Models\AddonProduct;
use App\Modules\SaaS\Domain\Models\Feature;
use App\Modules\SaaS\Domain\Models\SubscriptionPlan;
use App\Modules\SaaS\Domain\Models\TenantAddon;
use App\Modules\SaaS\Domain\Models\TenantEntitlementOverride;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class EffectiveEntitlementEngineTest extends TestCase
{
    use DatabaseTransactions;

    private TenantEntitlementService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(TenantEntitlementService::class);
    }

    private function createTestTenant(string $suffix = ''): int
    {
        $slug = 'entitlement-test-' . Str::lower(Str::random(8)) . ($suffix ? "-{$suffix}" : '');

        return (int) DB::table('tenants')->insertGetId([
            'name' => 'Tenant ' . $slug,
            'slug' => $slug,
            'business_code' => 'BC' . strtoupper(Str::random(6)),
            'email' => $slug . '@example.test',
            'phone' => '081200000000',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function attachPlan(int $tenantId, string $planCode, string $status = 'active'): int
    {
        $plan = SubscriptionPlan::where('code', $planCode)->firstOrFail();

        return (int) DB::table('tenant_subscriptions')->insertGetId([
            'tenant_id' => $tenantId,
            'subscription_plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
            'status' => $status,
            'start_date' => now()->subDay(),
            'end_date' => now()->addDays(29),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_core_features_are_always_active_without_plan_or_addons(): void
    {
        $tenantId = $this->createTestTenant('core');

        $this->assertTrue($this->service->hasFeature($tenantId, 'pos.cashier_checkout'));
        $this->assertContains('pos.cashier_checkout', $this->service->getFeatures($tenantId));

        $sources = $this->service->getFeatureSources($tenantId, 'pos.cashier_checkout');
        $this->assertTrue($sources['enabled']);
        $this->assertSame('core', $sources['sources'][0]['source']);
    }

    public function test_plan_features_follow_subscription_plan_mapping(): void
    {
        $starterTenant = $this->createTestTenant('starter');
        $this->attachPlan($starterTenant, 'STARTER');

        $businessTenant = $this->createTestTenant('business');
        $this->attachPlan($businessTenant, 'BUSINESS');

        $this->assertFalse($this->service->hasFeature($starterTenant, 'inventory.multi_warehouse'));
        $this->assertTrue($this->service->hasFeature($businessTenant, 'inventory.multi_warehouse'));

        $sources = $this->service->getFeatureSources($businessTenant, 'inventory.multi_warehouse');
        $this->assertTrue($sources['enabled']);
        $this->assertSame('plan', $sources['sources'][0]['source']);
        $this->assertSame('BUSINESS', $sources['sources'][0]['plan_code']);
    }

    public function test_functional_addon_grants_features_and_deduplicates_multi_source(): void
    {
        $starterTenant = $this->createTestTenant('starter-addon');
        $this->attachPlan($starterTenant, 'STARTER');

        $addWh = AddonProduct::where('addon_code', 'ADD-WH')->firstOrFail();
        TenantAddon::create([
            'tenant_id' => $starterTenant,
            'addon_product_id' => $addWh->id,
            'quantity' => 1,
            'status' => TenantAddon::STATUS_ACTIVE,
        ]);

        $this->assertTrue($this->service->hasFeature($starterTenant, 'inventory.multi_warehouse'));
        $this->assertTrue($this->service->hasFeature($starterTenant, 'inventory.stock_transfer'));

        // Multi-source: BUSINESS plan + ADD-WH both grant inventory.multi_warehouse
        $businessTenant = $this->createTestTenant('business-addon');
        $this->attachPlan($businessTenant, 'BUSINESS');
        TenantAddon::create([
            'tenant_id' => $businessTenant,
            'addon_product_id' => $addWh->id,
            'quantity' => 1,
            'status' => TenantAddon::STATUS_ACTIVE,
        ]);

        $features = $this->service->getFeatures($businessTenant);
        $occurrences = array_count_values($features)['inventory.multi_warehouse'] ?? 0;
        $this->assertSame(1, $occurrences);

        $sources = $this->service->getFeatureSources($businessTenant, 'inventory.multi_warehouse');
        $sourceTypes = collect($sources['sources'])->pluck('source')->all();
        $this->assertContains('plan', $sourceTypes);
        $this->assertContains('addon', $sourceTypes);
    }

    public function test_future_and_inactive_features_are_never_granted(): void
    {
        $tenantId = $this->createTestTenant('future-inactive');
        $this->attachPlan($tenantId, 'ENTERPRISE');

        $futureFeature = Feature::where('feature_key', 'procurement.purchase_return')->firstOrFail();

        // Even an explicit feature_grant override must not activate a future feature
        TenantEntitlementOverride::create([
            'tenant_id' => $tenantId,
            'override_type' => TenantEntitlementOverride::TYPE_FEATURE_GRANT,
            'target_key' => $futureFeature->feature_key,
            'feature_id' => $futureFeature->id,
            'reason' => 'Test future guard',
            'is_active' => true,
        ]);

        $this->assertFalse($this->service->hasFeature($tenantId, 'procurement.purchase_return'));
        $futureSource = $this->service->getFeatureSources($tenantId, 'procurement.purchase_return');
        $this->assertSame('future_feature', $futureSource['blocked_reason']);

        // Deactivate an active feature temporarily in-transaction and verify it is blocked
        $targetFeature = Feature::where('feature_key', 'inventory.multi_warehouse')->firstOrFail();
        $targetFeature->update(['is_active' => false]);

        $this->assertFalse($this->service->hasFeature($tenantId, 'inventory.multi_warehouse'));
        $inactiveSource = $this->service->getFeatureSources($tenantId, 'inventory.multi_warehouse');
        $this->assertSame('inactive_feature', $inactiveSource['blocked_reason']);
    }

    public function test_capacity_addons_and_legacy_settings_combine_with_plan_quotas(): void
    {
        $tenantId = $this->createTestTenant('quotas');
        $this->attachPlan($tenantId, 'STARTER');

        // Legacy tenant_settings extra
        DB::table('tenant_settings')->insert([
            'tenant_id' => $tenantId,
            'setting_key' => 'addon_extra_branches',
            'setting_value' => '1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $capBranch = AddonProduct::where('addon_code', 'CAP-BRANCH')->firstOrFail();
        $capCashier = AddonProduct::where('addon_code', 'CAP-CASHIER')->firstOrFail();
        $capStorage = AddonProduct::where('addon_code', 'CAP-STORAGE')->firstOrFail(); // inactive in catalog

        TenantAddon::create([
            'tenant_id' => $tenantId,
            'addon_product_id' => $capBranch->id,
            'quantity' => 2, // +2 branches
            'status' => TenantAddon::STATUS_ACTIVE,
        ]);

        TenantAddon::create([
            'tenant_id' => $tenantId,
            'addon_product_id' => $capCashier->id,
            'quantity' => 3, // +3 cashiers
            'status' => TenantAddon::STATUS_ACTIVE,
        ]);

        TenantAddon::create([
            'tenant_id' => $tenantId,
            'addon_product_id' => $capStorage->id,
            'quantity' => 3, // inactive add-on must not be applied
            'status' => TenantAddon::STATUS_ACTIVE,
        ]);

        $summary = $this->service->getQuotasSummary($tenantId);
        $baseBranches = $summary['max_branches']['base_plan'];
        $baseCashiers = $summary['max_cashiers']['base_plan'];

        $baseStorage = $summary['max_storage_gb']['base_plan'];
        $this->assertSame($baseBranches + 1 + 2, $this->service->getQuota($tenantId, 'max_branches'));
        $this->assertSame($baseCashiers + 3, $this->service->getQuota($tenantId, 'max_cashiers'));
        $this->assertSame($baseStorage + 3 * 5, $this->service->getQuota($tenantId, 'max_storage_gb'));

        // Backward-compatible getEffectiveEntitlements() must reflect the combined max_branches
        $legacy = $this->service->getEffectiveEntitlements($tenantId);
        $this->assertSame($baseBranches + 1 + 2, $legacy['quotas']['max_branches']);
    }

    public function test_tenant_overrides_priority_and_active_windows(): void
    {
        $tenantId = $this->createTestTenant('overrides');
        $this->attachPlan($tenantId, 'STARTER');

        // 1. Grant a feature not in STARTER
        $crmFeature = Feature::where('feature_key', 'crm.loyalty')->firstOrFail();
        TenantEntitlementOverride::create([
            'tenant_id' => $tenantId,
            'override_type' => TenantEntitlementOverride::TYPE_FEATURE_GRANT,
            'target_key' => 'crm.loyalty',
            'feature_id' => $crmFeature->id,
            'reason' => 'VIP trial grant',
            'is_active' => true,
        ]);
        $this->assertTrue($this->service->hasFeature($tenantId, 'crm.loyalty'));

        // 2. Revoke beats grant & core
        TenantEntitlementOverride::create([
            'tenant_id' => $tenantId,
            'override_type' => TenantEntitlementOverride::TYPE_FEATURE_REVOKE,
            'target_key' => 'crm.loyalty',
            'feature_id' => $crmFeature->id,
            'reason' => 'Compliance hold',
            'is_active' => true,
        ]);
        $this->assertFalse($this->service->hasFeature($tenantId, 'crm.loyalty'));

        $revokedSource = $this->service->getFeatureSources($tenantId, 'crm.loyalty');
        $this->assertTrue($revokedSource['revoked_by_override']);
        $this->assertSame('revoked_by_override', $revokedSource['blocked_reason']);

        // 3. Expired override must be ignored
        $whFeature = Feature::where('feature_key', 'inventory.multi_warehouse')->firstOrFail();
        TenantEntitlementOverride::create([
            'tenant_id' => $tenantId,
            'override_type' => TenantEntitlementOverride::TYPE_FEATURE_GRANT,
            'target_key' => 'inventory.multi_warehouse',
            'feature_id' => $whFeature->id,
            'reason' => 'Expired promo',
            'is_active' => true,
            'starts_at' => now()->subDays(10),
            'expires_at' => now()->subDay(),
        ]);
        $this->assertFalse($this->service->hasFeature($tenantId, 'inventory.multi_warehouse'));

        // 4. Quota adjustment override
        $baseCashiers = $this->service->getQuota($tenantId, 'max_cashiers');
        TenantEntitlementOverride::create([
            'tenant_id' => $tenantId,
            'override_type' => TenantEntitlementOverride::TYPE_QUOTA_ADJUSTMENT,
            'target_key' => 'max_cashiers',
            'value' => 4,
            'reason' => 'Temporary seasonal cashiers',
            'is_active' => true,
        ]);
        $this->assertSame($baseCashiers + 4, $this->service->getQuota($tenantId, 'max_cashiers'));
    }

    public function test_addon_dependencies_requires_blocks_until_satisfied_while_recommended_does_not(): void
    {
        $tenantId = $this->createTestTenant('deps');
        $this->attachPlan($tenantId, 'STARTER');

        $addMkt = AddonProduct::where('addon_code', 'ADD-MKT')->firstOrFail();
        $addEcom = AddonProduct::where('addon_code', 'ADD-ECOM')->firstOrFail();
        $addPos = AddonProduct::where('addon_code', 'ADD-RESTO')->firstOrFail();

        // Add a recommended dependency in-transaction to verify non-blocking behavior
        AddonDependency::create([
            'addon_product_id' => $addEcom->id,
            'required_addon_product_id' => $addPos->id,
            'dependency_type' => AddonDependency::TYPE_RECOMMENDED,
            'notes' => 'Test recommended',
        ]);

        // Assign ADD-MKT without ADD-ECOM -> blocked!
        TenantAddon::create([
            'tenant_id' => $tenantId,
            'addon_product_id' => $addMkt->id,
            'quantity' => 1,
            'status' => TenantAddon::STATUS_ACTIVE,
        ]);

        $detailsBlocked = $this->service->getEntitlementDetails($tenantId);
        $mktInfo = collect($detailsBlocked['addons'])->firstWhere('addon_code', 'ADD-MKT');
        $this->assertSame('blocked', $mktInfo['dependency_status']);
        $this->assertSame('ADD-ECOM', $mktInfo['missing_requirements'][0]['addon_code']);
        $this->assertFalse($this->service->hasFeature($tenantId, 'omnichannel.marketplace_sync'));

        // Now assign ADD-ECOM -> ADD-MKT becomes satisfied, and ADD-ECOM is NOT blocked by recommended ADD-RESTO
        TenantAddon::create([
            'tenant_id' => $tenantId,
            'addon_product_id' => $addEcom->id,
            'quantity' => 1,
            'status' => TenantAddon::STATUS_ACTIVE,
        ]);

        $detailsSatisfied = $this->service->getEntitlementDetails($tenantId);
        $mktInfoAfter = collect($detailsSatisfied['addons'])->firstWhere('addon_code', 'ADD-MKT');
        $ecomInfoAfter = collect($detailsSatisfied['addons'])->firstWhere('addon_code', 'ADD-ECOM');

        $this->assertSame('satisfied', $mktInfoAfter['dependency_status']);
        $this->assertSame('satisfied', $ecomInfoAfter['dependency_status']);
        $this->assertTrue($this->service->hasFeature($tenantId, 'omnichannel.marketplace_sync'));
        $this->assertTrue($this->service->hasFeature($tenantId, 'omnichannel.online_store'));
    }

    public function test_legacy_tenant_without_subscription_remains_compatible(): void
    {
        $tenantId = $this->createTestTenant('legacy');

        $legacy = $this->service->getEffectiveEntitlements($tenantId);
        $this->assertSame('active', $legacy['lifecycle_state']);
        $this->assertNull($legacy['plan']);
        $this->assertSame(10, $legacy['quotas']['max_branches']);
        $this->assertArrayHasKey('modules', $legacy);
        $this->assertNull($this->service->checkQuota($tenantId, 'branches'));

        $details = $this->service->getEntitlementDetails($tenantId);
        $this->assertTrue($details['legacy_fallback']['used_plan_modules_fallback']);
        $this->assertContains('pos.cashier_checkout', $details['effective_features']);
    }
}
