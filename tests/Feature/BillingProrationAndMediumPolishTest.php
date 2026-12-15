<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Platform\Application\Services\SubscriptionBillingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BillingProrationAndMediumPolishTest extends TestCase
{
    use DatabaseTransactions;

    private function createPaidTenant(string $planCode, int $remainingDays = 15): array
    {
        $sfx = substr((string) uniqid(), -6);
        $owner = User::factory()->create([
            'email' => "owner-prorata-{$sfx}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko Prorata {$sfx}",
            'slug' => "toko-prorata-{$sfx}",
            'business_code' => 'PR-' . strtoupper($sfx),
            'email' => "toko-prorata-{$sfx}@example.test",
            'phone' => '081200001122',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'owner_user_id' => $owner->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $owner->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $plan = DB::table('subscription_plans')->where('code', $planCode)->first();
        $this->assertNotNull($plan);

        $startDate = now()->subDays(30 - $remainingDays);
        $endDate = now()->addDays($remainingDays);

        $subId = DB::table('tenant_subscriptions')->insertGetId([
            'tenant_id' => $tenantId,
            'subscription_plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
            'status' => 'active',
            'start_date' => $startDate,
            'end_date' => $endDate,
            'auto_renew' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'tenant_id' => $tenantId,
            'owner' => $owner,
            'plan' => $plan,
            'sub_id' => $subId,
        ];
    }

    public function test_mid_cycle_upgrade_applies_proration_credit(): void
    {
        $ctx = $this->createPaidTenant('STARTER', 15);
        $businessPlan = DB::table('subscription_plans')->where('code', 'BUSINESS')->first();
        $this->assertNotNull($businessPlan);

        $billing = app(SubscriptionBillingService::class);
        $invoice = $billing->createSubscriptionInvoice(
            tenantId: $ctx['tenant_id'],
            planId: (int) $businessPlan->id,
            months: 1,
            paymentMode: 'manual_transfer'
        );

        $item = DB::table('saas_invoice_items')->where('saas_invoice_id', $invoice->id)->first();
        $this->assertNotNull($item);

        $meta = json_decode((string) $item->metadata, true);
        $this->assertTrue((bool) ($meta['is_upgrade'] ?? false));
        $this->assertGreaterThan(0, (float) $item->discount_amount);
        $this->assertLessThan((float) $businessPlan->price_monthly, (float) $invoice->amount);
    }

    public function test_mid_cycle_downgrade_schedules_for_period_end_and_activates_on_expiration(): void
    {
        $ctx = $this->createPaidTenant('BUSINESS', 10);
        $starterPlan = DB::table('subscription_plans')->where('code', 'STARTER')->first();
        $this->assertNotNull($starterPlan);

        $billing = app(SubscriptionBillingService::class);
        $invoice = $billing->createSubscriptionInvoice(
            tenantId: $ctx['tenant_id'],
            planId: (int) $starterPlan->id,
            months: 1,
            paymentMode: 'manual_transfer'
        );

        $superAdmin = User::factory()->create([
            'email' => 'super-prorata-' . uniqid() . '@example.test',
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        $billing->markInvoicePaidAndActivate((int) $invoice->id, (int) $superAdmin->id, 'GW-DOWNGRADE-TEST');

        // BUSINESS masih tetap aktif sampai end_date
        $currentSub = DB::table('tenant_subscriptions')->where('id', $ctx['sub_id'])->first();
        $this->assertSame('active', $currentSub->status);
        $this->assertSame((int) $ctx['plan']->id, (int) $currentSub->subscription_plan_id);

        $scheduled = DB::table('tenant_settings')
            ->where('tenant_id', $ctx['tenant_id'])
            ->where('setting_key', 'scheduled_plan_change')
            ->first();
        $this->assertNotNull($scheduled);

        // Simulasikan end_date sudah tercapai lalu jalankan processExpirations()
        DB::table('tenant_subscriptions')->where('id', $ctx['sub_id'])->update([
            'end_date' => now()->subMinute(),
        ]);

        $billing->processExpirations();

        $oldSubAfter = DB::table('tenant_subscriptions')->where('id', $ctx['sub_id'])->first();
        $this->assertSame('expired', $oldSubAfter->status);

        $latestSub = DB::table('tenant_subscriptions')
            ->where('tenant_id', $ctx['tenant_id'])
            ->orderByDesc('id')
            ->first();
        $this->assertSame('active', $latestSub->status);
        $this->assertSame((int) $starterPlan->id, (int) $latestSub->subscription_plan_id);

        $this->assertDatabaseMissing('tenant_settings', [
            'tenant_id' => $ctx['tenant_id'],
            'setting_key' => 'scheduled_plan_change',
        ]);
    }

    public function test_meter_api_alias_is_registered(): void
    {
        $aliases = app('router')->getMiddleware();
        $this->assertArrayHasKey('meter.api', $aliases);
    }
}
