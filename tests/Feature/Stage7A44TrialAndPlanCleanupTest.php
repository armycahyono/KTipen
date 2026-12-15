<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use App\Modules\SaaS\Domain\Models\Feature;
use App\Modules\SaaS\Domain\Models\PlanFeature;
use App\Modules\SaaS\Domain\Models\SubscriptionPlan;
use App\Modules\SaaS\Domain\Models\TenantEntitlementOverride;
use Database\Seeders\PlanFeatureMappingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class Stage7A44TrialAndPlanCleanupTest extends TestCase
{
    use DatabaseTransactions;

    private function createTenantWithPlan(int $planId, string $subStatus = 'trial', ?int $daysFromNow = 14): array
    {
        $sfx = Str::lower(Str::random(8));
        $owner = User::create([
            'name' => 'Owner ' . $sfx,
            'email' => 'owner-' . $sfx . '@example.test',
            'phone' => '0812' . random_int(10000000, 99999999),
            'role' => 'owner',
            'status' => 'active',
            'password' => Hash::make('secret123'),
        ]);

        $tenantId = (int) DB::table('tenants')->insertGetId([
            'name' => 'Toko ' . $sfx,
            'slug' => 'toko-' . $sfx,
            'business_code' => 'BC' . strtoupper($sfx),
            'email' => 'toko-' . $sfx . '@example.test',
            'phone' => '081200000000',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'owner_user_id' => $owner->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('tenant_subscriptions')->insert([
            'tenant_id' => $tenantId,
            'subscription_plan_id' => $planId,
            'billing_cycle' => 'monthly',
            'status' => $subStatus,
            'start_date' => now()->subDays(30),
            'end_date' => $daysFromNow !== null ? now()->addDays($daysFromNow) : now()->subDays(10),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'tenantId' => $tenantId,
            'owner' => $owner,
        ];
    }

    public function test_trial_explicit_mapping_excludes_future_and_partial_and_stops_legacy_fallback(): void
    {
        $trialPlan = SubscriptionPlan::where('code', 'TRIAL')->firstOrFail();
        $mappedCount = PlanFeature::where('subscription_plan_id', $trialPlan->id)->where('is_enabled', true)->count();
        $this->assertGreaterThanOrEqual(46, $mappedCount);

        $trialTenant = $this->createTenantWithPlan($trialPlan->id, 'trial', 15);
        $entitlements = app(TenantEntitlementService::class);
        $details = $entitlements->getEntitlementDetails($trialTenant['tenantId']);

        // 1 & 2. TRIAL memiliki mapping eksplisit dan tidak masuk legacy_plan_fallback
        $sourcesOfPo = collect($details['features']['procurement.purchase_order']['sources'] ?? [])->pluck('source')->all();
        $this->assertContains('plan', $sourcesOfPo);
        $this->assertNotContains('legacy_plan_fallback', $sourcesOfPo);

        // 3. Fitur implemented BUSINESS tersedia selama trial (accounting.general_ledger khusus ENTERPRISE)
        $this->assertTrue($entitlements->hasFeature($trialTenant['tenantId'], 'pos.cashier_checkout'));
        $this->assertTrue($entitlements->hasFeature($trialTenant['tenantId'], 'procurement.purchase_order'));
        $this->assertTrue($entitlements->hasFeature($trialTenant['tenantId'], 'omnichannel.online_store'));
        $this->assertFalse($entitlements->hasFeature($trialTenant['tenantId'], 'accounting.general_ledger'));

        // 4. Fitur future dan partial tidak diberikan
        $this->assertFalse($entitlements->hasFeature($trialTenant['tenantId'], 'procurement.purchase_return'));
        $this->assertFalse($entitlements->hasFeature($trialTenant['tenantId'], 'omnichannel.marketplace_sync'));

        // 5. feature_revoke tetap berfungsi pada TRIAL
        $poFeature = Feature::where('feature_key', 'procurement.purchase_order')->firstOrFail();
        TenantEntitlementOverride::create([
            'tenant_id' => $trialTenant['tenantId'],
            'override_type' => 'feature_revoke',
            'target_key' => 'procurement.purchase_order',
            'feature_id' => $poFeature->id,
            'reason' => 'Uji revoke pada TRIAL',
            'is_active' => true,
        ]);
        $this->assertFalse($entitlements->hasFeature($trialTenant['tenantId'], 'procurement.purchase_order'));

        // 6. Tenant TRIAL aktif eksisting (mis. Tenant 3) tetap memiliki akses fitur implemented (termasuk online_store)
        if (DB::table('tenants')->where('id', 3)->exists()) {
            $this->assertTrue($entitlements->hasFeature(3, 'omnichannel.online_store'));
            $this->assertTrue($entitlements->hasFeature(3, 'pos.cashier_checkout'));
        }

        // 8. Tenant yang trial-nya berakhir melewati grace period (5 hari) menjadi suspended & hanya core yang aktif
        $expiredTrial = $this->createTenantWithPlan($trialPlan->id, 'trial', -10);
        $expiredDetails = $entitlements->getEntitlementDetails($expiredTrial['tenantId']);
        $this->assertSame('suspended', $expiredDetails['lifecycle_state']);
        $this->assertFalse($entitlements->hasFeature($expiredTrial['tenantId'], 'procurement.purchase_order'));
        $this->assertTrue($entitlements->hasFeature($expiredTrial['tenantId'], 'pos.cashier_checkout'));
    }

    public function test_demo_tenants_2888_and_2889_migrated_and_hyb_pro_reconciled(): void
    {
        $entitlements = app(TenantEntitlementService::class);

        // 7. Tenant 2888 (BUSINESS) & 2889 (ENTERPRISE) memperoleh entitlement dari paket resminya, bukan legacy fallback
        if (DB::table('tenants')->where('id', 2888)->exists()) {
            $d2888 = $entitlements->getEntitlementDetails(2888);
            $this->assertSame('BUSINESS', $d2888['plan']['code'] ?? null);
            $this->assertContains('plan', collect($d2888['features']['procurement.purchase_order']['sources'])->pluck('source')->all());
            $this->assertNotContains('legacy_plan_fallback', collect($d2888['features']['procurement.purchase_order']['sources'])->pluck('source')->all());
            $this->assertFalse($entitlements->hasFeature(2888, 'accounting.general_ledger'));
        }

        if (DB::table('tenants')->where('id', 2889)->exists()) {
            $d2889 = $entitlements->getEntitlementDetails(2889);
            $this->assertSame('ENTERPRISE', $d2889['plan']['code'] ?? null);
            $this->assertContains('plan', collect($d2889['features']['accounting.general_ledger']['sources'])->pluck('source')->all());
            $this->assertNotContains('legacy_plan_fallback', collect($d2889['features']['accounting.general_ledger']['sources'])->pluck('source')->all());
            $this->assertTrue($entitlements->hasFeature(2889, 'accounting.general_ledger'));
        }

        // 9 & 10. Paket legacy HYB9953, HYB2044, dan PRO sudah dibersihkan dari katalog resmi (migrasi 000023)
        $this->assertNull(SubscriptionPlan::where('code', 'PRO')->first());
        $this->assertNull(SubscriptionPlan::where('code', 'HYB9953')->where('is_active', true)->first());
        $this->assertNull(SubscriptionPlan::where('code', 'HYB2044')->where('is_active', true)->first());

        // 12. Paket legacy tanpa plan_features tetap kompatibel dengan legacy_plan_fallback
        $legacyCustomPlan = SubscriptionPlan::create([
            'code' => 'LEG_COMPAT_' . strtoupper(Str::random(4)),
            'name' => 'Paket Legacy Uji',
            'price_monthly' => 100000,
            'price_yearly' => 1000000,
            'is_active' => true,
        ]);
        $legacyTenant = $this->createTenantWithPlan($legacyCustomPlan->id, 'active', 30);
        $dLegacy = $entitlements->getEntitlementDetails($legacyTenant['tenantId']);
        $this->assertContains('legacy_plan_fallback', collect($dLegacy['features']['accounting.general_ledger']['sources'])->pluck('source')->all());

        // 11. Seeder dapat dijalankan berulang tanpa merusak konfigurasi komersial admin
        $biz = SubscriptionPlan::where('code', 'BUSINESS')->firstOrFail();
        $origPrice = (float) $biz->price_monthly;
        $biz->update(['price_monthly' => 129000]);
        app(PlanFeatureMappingSeeder::class)->run();
        $this->assertSame(129000.0, (float) SubscriptionPlan::findOrFail($biz->id)->price_monthly);
        $biz->update(['price_monthly' => $origPrice]);
    }
}
