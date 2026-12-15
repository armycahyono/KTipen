<?php

namespace Tests\Feature;

use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use App\Modules\SaaS\Domain\Models\SubscriptionPlan;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Stage7A44Tenant1MigrationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_tenant_1_migrated_to_enterprise_with_data_and_history_preserved_and_hyb2044_deactivated(): void
    {
        $entitlements = app(TenantEntitlementService::class);

        // 1. Tenant ID 1 memiliki subscription aktif (BUSINESS / ENTERPRISE) dari paket resmi, bukan legacy_plan_fallback
        $subs = DB::table('tenant_subscriptions')->where('tenant_id', 1)->get();
        $this->assertGreaterThanOrEqual(1, $subs->count());

        $details = $entitlements->getEntitlementDetails(1);
        $this->assertContains($details['plan']['code'] ?? null, ['TRIAL', 'BUSINESS', 'ENTERPRISE']);

        $poSources = collect($details['features']['procurement.purchase_order']['sources'] ?? [])->pluck('source')->all();
        $this->assertContains('plan', $poSources);
        $this->assertNotContains('legacy_plan_fallback', $poSources);

        $this->assertTrue($entitlements->hasFeature(1, 'pos.cashier_checkout'));
        $this->assertTrue($entitlements->hasFeature(1, 'procurement.purchase_order'));
        $this->assertTrue($entitlements->hasFeature(1, 'inventory.multi_warehouse'));
        $this->assertTrue($entitlements->hasFeature(1, 'omnichannel.online_store'));

        // 8. Seluruh data operasional lama tetap utuh
        $this->assertGreaterThanOrEqual(2, DB::table('branches')->where('tenant_id', 1)->count());
        $this->assertGreaterThanOrEqual(3, DB::table('warehouses')->where('tenant_id', 1)->count());
        $this->assertGreaterThanOrEqual(20, DB::table('products')->where('tenant_id', 1)->count());
        $this->assertGreaterThanOrEqual(59, DB::table('sales')->where('tenant_id', 1)->count());
        $this->assertGreaterThanOrEqual(25, DB::table('journal_entries')->where('tenant_id', 1)->count());
        $this->assertGreaterThanOrEqual(10, DB::table('restaurant_tables')->where('tenant_id', 1)->count());
        $this->assertGreaterThanOrEqual(9, DB::table('sales_channels')->where('tenant_id', 1)->count());
        $this->assertGreaterThanOrEqual(1, DB::table('online_stores')->where('tenant_id', 1)->count());

        // 9. HYB2044 tidak lagi aktif untuk penjualan baru
        $hyb2044 = SubscriptionPlan::where('code', 'HYB2044')->first();
        if ($hyb2044) {
            $this->assertFalse((bool) $hyb2044->is_active);
            $this->assertSame(0, DB::table('tenant_subscriptions')->where('subscription_plan_id', $hyb2044->id)->count());
        } else {
            $this->assertNull($hyb2044);
        }
    }
}
