<?php

namespace Tests\Feature;

use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use App\Modules\SaaS\Domain\Models\Feature;
use App\Modules\SaaS\Domain\Models\PlanFeature;
use App\Modules\SaaS\Domain\Models\SubscriptionPlan;
use Database\Seeders\PlanFeatureMappingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PlanMappingTest extends TestCase
{
    use DatabaseTransactions;

    public function test_plan_feature_and_quota_mapping_idempotency_and_compatibility(): void
    {
        $this->assertTrue(Schema::hasTable('plan_features'));

        $proBefore = DB::table('subscription_plans')->where('code', 'PRO')->first();
        $activeSubsBefore = DB::table('tenant_subscriptions')->where('status', 'active')->count();

        // 1. Seeder idempoten dijalankan dua kali tanpa duplikasi
        $this->seed(PlanFeatureMappingSeeder::class);
        $plansFirst = SubscriptionPlan::whereIn('code', ['STARTER', 'BUSINESS', 'ENTERPRISE'])->count();
        $pfFirst = PlanFeature::count();

        $this->seed(PlanFeatureMappingSeeder::class);
        $this->assertSame(3, $plansFirst);
        $this->assertSame(3, SubscriptionPlan::whereIn('code', ['STARTER', 'BUSINESS', 'ENTERPRISE'])->count());
        $this->assertSame($pfFirst, PlanFeature::count());

        // 3. Relasi Plan <-> Feature dan hirarki paket
        $starter = SubscriptionPlan::where('code', 'STARTER')->firstOrFail();
        $business = SubscriptionPlan::where('code', 'BUSINESS')->firstOrFail();
        $enterprise = SubscriptionPlan::where('code', 'ENTERPRISE')->firstOrFail();

        $starterKeys = $starter->features()->pluck('features.feature_key')->all();
        $businessKeys = $business->features()->pluck('features.feature_key')->all();
        $enterpriseKeys = $enterprise->features()->pluck('features.feature_key')->all();

        $this->assertContains('pos.cashier_checkout', $starterKeys);
        $this->assertNotContains('accounting.general_ledger', $starterKeys);
        $this->assertContains('inventory.multi_warehouse', $businessKeys);
        $this->assertContains('accounting.general_ledger', $enterpriseKeys);

        $this->assertLessThan(count($businessKeys), count($starterKeys));
        $this->assertLessThan(count($enterpriseKeys), count($businessKeys));

        // 4. Feature future / inactive tidak masuk ke paket mana pun
        $futureFeature = Feature::where('feature_key', 'procurement.purchase_return')->firstOrFail();
        $this->assertFalse(PlanFeature::where('feature_id', $futureFeature->id)->exists());

        // 5. Relasi Plan <-> Quota (plan_entitlements)
        $bizQuotas = $business->entitlements()->pluck('entitlement_value', 'entitlement_key');
        $this->assertSame('3', $bizQuotas->get('max_branches'));
        $this->assertSame('3', $bizQuotas->get('max_warehouses'));
        $this->assertSame('5', $bizQuotas->get('max_cashiers'));
        $this->assertSame('1000', $bizQuotas->get('max_products'));

        // 6. Langganan aktif & TenantEntitlementService lama tidak terganggu
        $this->assertSame($activeSubsBefore, DB::table('tenant_subscriptions')->where('status', 'active')->count());
        $ent = app(TenantEntitlementService::class)->getEffectiveEntitlements(1);
        $this->assertSame(1, $ent['tenant_id']);
        $this->assertArrayHasKey('modules', $ent);
    }
}
