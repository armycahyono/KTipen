<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Platform\Application\Services\SubscriptionBillingService;
use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use App\Modules\SaaS\Application\Services\TenantOnboardingService;
use App\Modules\SaaS\Domain\Models\SubscriptionPlan;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SubscriptionPlanFoundationTest extends TestCase
{
    use DatabaseTransactions;

    private TenantEntitlementService $entitlementService;
    private SubscriptionBillingService $billingService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->entitlementService = app(TenantEntitlementService::class);
        $this->billingService = app(SubscriptionBillingService::class);
    }

    private function createUserWithRole(string $role, ?int $tenantId = null): User
    {
        $user = User::create([
            'name' => ucfirst($role) . ' Tester',
            'email' => $role . '-' . Str::lower(Str::random(8)) . '@example.test',
            'phone' => '081200002222',
            'password' => Hash::make('password123'),
            'role' => $role,
            'status' => 'active',
        ]);

        if ($tenantId !== null) {
            DB::table('tenant_users')->insert([
                'tenant_id' => $tenantId,
                'user_id' => $user->id,
                'membership_status' => 'active',
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $user;
    }

    private function createTenantWithSubscription(string $planCode, array $subOverrides = []): int
    {
        $now = now();
        $plan = SubscriptionPlan::where('code', $planCode)->firstOrFail();

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => 'Toko C2 ' . Str::random(5),
            'slug' => 'toko-c2-' . Str::lower(Str::random(8)),
            'business_code' => 'BIZ-' . Str::upper(Str::random(6)),
            'email' => 'toko-c2-' . Str::lower(Str::random(6)) . '@example.test',
            'phone' => '081200003333',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('tenant_subscriptions')->insert(array_merge([
            'tenant_id' => $tenantId,
            'subscription_plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
            'status' => $planCode === 'TRIAL' ? 'trial' : 'active',
            'start_date' => $now->copy()->subDays(5),
            'end_date' => $planCode === 'FREE' ? null : $now->copy()->addDays(25),
            'auto_renew' => $planCode !== 'FREE',
            'created_at' => $now,
            'updated_at' => $now,
        ], $subOverrides));

        return $tenantId;
    }

    public function test_1_and_2_free_plan_is_permanent_protected_and_only_gets_core_features(): void
    {
        $freePlan = SubscriptionPlan::where('code', 'FREE')->firstOrFail();
        $this->assertSame(0.0, (float) $freePlan->price_monthly);
        $this->assertSame(0.0, (float) $freePlan->price_yearly);
        $this->assertTrue((bool) $freePlan->is_active);

        $superAdmin = $this->createUserWithRole('super_admin');
        Sanctum::actingAs($superAdmin);

        // Tidak boleh dinonaktifkan
        $this->putJson("/api/v2/platform/commercial/plans/{$freePlan->id}", [
            'name' => 'Paket Free',
            'price_monthly' => 0,
            'price_yearly' => 0,
            'is_active' => false,
        ])->assertStatus(422);

        // Tidak boleh dihapus
        $this->deleteJson("/api/v2/platform/commercial/plans/{$freePlan->id}")->assertStatus(422);

        // Tenant FREE bersifat permanen dan hanya mendapatkan Core Feature (tidak mendapat fitur berbayar)
        $freeTenantId = $this->createTenantWithSubscription('FREE', ['end_date' => null]);
        $effective = $this->entitlementService->getEffectiveEntitlements($freeTenantId);
        $this->assertSame('active', $effective['lifecycle_state']);
        $this->assertTrue($this->entitlementService->hasFeature($freeTenantId, 'pos.cashier_checkout'));
        $this->assertFalse($this->entitlementService->hasFeature($freeTenantId, 'crm.customers'));
        $this->assertFalse($this->entitlementService->hasFeature($freeTenantId, 'omnichannel.online_store'));
    }

    public function test_3_and_4_trial_matches_business_features_quotas_and_uses_30_day_config(): void
    {
        $trialPlan = SubscriptionPlan::where('code', 'TRIAL')->firstOrFail();
        $businessPlan = SubscriptionPlan::where('code', 'BUSINESS')->firstOrFail();

        $trialFeatures = DB::table('plan_features')
            ->where('subscription_plan_id', $trialPlan->id)
            ->where('is_enabled', true)
            ->pluck('feature_id')
            ->sort()
            ->values()
            ->all();
        $businessFeatures = DB::table('plan_features')
            ->where('subscription_plan_id', $businessPlan->id)
            ->where('is_enabled', true)
            ->pluck('feature_id')
            ->sort()
            ->values()
            ->all();

        $this->assertSame($businessFeatures, $trialFeatures);

        $trialEnts = DB::table('plan_entitlements')->where('subscription_plan_id', $trialPlan->id)->pluck('entitlement_value', 'entitlement_key');
        $businessEnts = DB::table('plan_entitlements')->where('subscription_plan_id', $businessPlan->id)->pluck('entitlement_value', 'entitlement_key');
        $this->assertSame('30', (string) $trialEnts['trial_days']);
        $this->assertSame((string) $businessEnts['max_branches'], (string) $trialEnts['max_branches']);
        $this->assertSame((string) $businessEnts['max_warehouses'], (string) $trialEnts['max_warehouses']);
        $this->assertSame((string) $businessEnts['max_cashiers'], (string) $trialEnts['max_cashiers']);
        $this->assertSame((string) $businessEnts['max_products'], (string) $trialEnts['max_products']);

        // Onboarding baru memakai durasi 30 hari dari plan_entitlements
        $onboarding = app(TenantOnboardingService::class);
        $result = $onboarding->registerTenant([
            'owner_name' => 'Owner Trial 30',
            'email' => 'trial30-' . Str::lower(Str::random(6)) . '@example.test',
            'password' => 'password123',
            'store_name' => 'Toko Trial 30 Hari',
            'plan_code' => 'TRIAL',
        ]);

        $sub = DB::table('tenant_subscriptions')->where('tenant_id', $result['tenant']->id)->first();
        $this->assertSame('trial', $sub->status);
        $daysDiff = (int) round(\Carbon\Carbon::parse($sub->start_date)->diffInDays(\Carbon\Carbon::parse($sub->end_date)));
        $this->assertSame(30, $daysDiff);
    }

    public function test_5_and_6_expired_trial_transitions_to_free_idempotently_with_audit_and_history(): void
    {
        $tenantId = $this->createTenantWithSubscription('TRIAL', [
            'start_date' => now()->subDays(45),
            'end_date' => now()->subDays(10),
        ]);

        // Jalankan scheduler 2x (harus idempotent)
        $run1 = $this->billingService->processExpirations();
        $this->assertGreaterThanOrEqual(1, $run1['trial_transitioned_to_free']);

        $run2 = $this->billingService->processExpirations();
        $this->assertSame(0, $run2['trial_transitioned_to_free']);

        $freePlan = SubscriptionPlan::where('code', 'FREE')->firstOrFail();
        $trialPlan = SubscriptionPlan::where('code', 'TRIAL')->firstOrFail();

        // Riwayat trial tetap tersimpan berstatus expired
        $this->assertTrue(
            DB::table('tenant_subscriptions')
                ->where('tenant_id', $tenantId)
                ->where('subscription_plan_id', $trialPlan->id)
                ->where('status', 'expired')
                ->exists()
        );

        // Hanya tepat 1 langganan FREE aktif permanen (end_date = null)
        $freeSubs = DB::table('tenant_subscriptions')
            ->where('tenant_id', $tenantId)
            ->where('subscription_plan_id', $freePlan->id)
            ->where('status', 'active')
            ->get();
        $this->assertCount(1, $freeSubs);
        $this->assertNull($freeSubs->first()->end_date);

        // Audit trail tercatat
        $this->assertTrue(
            DB::table('activity_logs')
                ->where('tenant_id', $tenantId)
                ->where('module', 'platform')
                ->where('action', 'TRIAL_EXPIRED_TO_FREE')
                ->exists()
        );
    }

    public function test_7_expired_paid_subscription_does_not_auto_transition_to_free(): void
    {
        $tenantId = $this->createTenantWithSubscription('STARTER', [
            'start_date' => now()->subDays(45),
            'end_date' => now()->subDays(10),
            'status' => 'active',
        ]);

        $this->billingService->processExpirations();

        $freePlan = SubscriptionPlan::where('code', 'FREE')->firstOrFail();
        $this->assertFalse(
            DB::table('tenant_subscriptions')
                ->where('tenant_id', $tenantId)
                ->where('subscription_plan_id', $freePlan->id)
                ->exists()
        );

        $latest = DB::table('tenant_subscriptions')->where('tenant_id', $tenantId)->orderByDesc('id')->first();
        $this->assertSame('expired', $latest->status);
    }

    public function test_8_and_9_free_tenant_can_read_existing_data_exceeding_quota_but_cannot_add_new(): void
    {
        $freeTenantId = $this->createTenantWithSubscription('FREE', ['end_date' => null]);
        $admin = $this->createUserWithRole('owner', $freeTenantId);

        // Simulasikan 2 cabang saat sebelumnya masih Trial/Business (kuota FREE max_branches = 1)
        DB::table('branches')->insert([
            ['tenant_id' => $freeTenantId, 'branch_code' => 'CAB-1', 'name' => 'Cabang 1', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
            ['tenant_id' => $freeTenantId, 'branch_code' => 'CAB-2', 'name' => 'Cabang 2', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->assertSame(2, DB::table('branches')->where('tenant_id', $freeTenantId)->count());

        // Data lama tetap dapat dibaca melalui store-settings
        Sanctum::actingAs($admin);
        $settingsRes = $this->getJson('/api/v2/saas/store-settings')->assertStatus(200);
        $this->assertCount(2, $settingsRes->json('data.branches'));

        // Penambahan cabang baru ditolak karena melebihi kuota FREE (1)
        $quotaErr = $this->entitlementService->checkQuota($freeTenantId, 'branches');
        $this->assertNotNull($quotaErr);
        $this->assertSame('ERR_QUOTA_BRANCH_EXCEEDED', $quotaErr['code']);

        $this->postJson('/api/v2/saas/store-settings/branches', [
            'name' => 'Cabang 3 Ditolak',
            'code' => 'CAB-3',
        ])->assertStatus(422);
    }

    public function test_10_unavailable_for_new_plan_is_hidden_for_new_buyers_but_valid_for_existing_tenants(): void
    {
        $proPlan = SubscriptionPlan::where('code', 'ENTERPRISE')->firstOrFail();
        $existingTenantId = $this->createTenantWithSubscription('ENTERPRISE');
        $newTenantId = $this->createTenantWithSubscription('FREE', ['end_date' => null]);

        $superAdmin = $this->createUserWithRole('super_admin');
        Sanctum::actingAs($superAdmin);
        $this->putJson("/api/v2/platform/commercial/plans/{$proPlan->id}", [
            'name' => $proPlan->name,
            'price_monthly' => $proPlan->price_monthly,
            'price_yearly' => $proPlan->price_yearly,
            'is_active' => true,
            'is_available_for_new' => false,
        ])->assertStatus(200);

        // Tenant lama yang sudah di PRO tetap berstatus active dan memiliki fitur PRO
        $existingEntitlements = $this->entitlementService->getEffectiveEntitlements($existingTenantId);
        $this->assertSame('active', $existingEntitlements['lifecycle_state']);
        $this->assertSame('ENTERPRISE', $existingEntitlements['plan']['code']);

        // Tenant baru tidak melihat PRO di daftar paket pembelian & ditolak saat createSubscriptionInvoice
        $newAdmin = $this->createUserWithRole('admin', $newTenantId);
        Sanctum::actingAs($newAdmin);
        $plansRes = $this->getJson('/api/v2/saas/subscription-plans')->assertStatus(200);
        $codes = array_column($plansRes->json('data.plans') ?? [], 'code');
        $this->assertNotContains('ENTERPRISE', $codes);

        $this->expectException(ValidationException::class);
        $this->billingService->createSubscriptionInvoice($newTenantId, $proPlan->id, 1);
    }

    public function test_11_onboarding_rejects_invalid_or_unavailable_trial_plan(): void
    {
        $trialPlan = SubscriptionPlan::where('code', 'TRIAL')->firstOrFail();
        DB::table('subscription_plans')->where('id', $trialPlan->id)->update(['is_available_for_new' => false]);

        $onboarding = app(TenantOnboardingService::class);
        $this->expectException(ValidationException::class);
        $onboarding->registerTenant([
            'owner_name' => 'Owner Blocked',
            'email' => 'blocked-' . Str::lower(Str::random(6)) . '@example.test',
            'password' => 'password123',
            'store_name' => 'Toko Blocked Trial',
            'plan_code' => 'TRIAL',
        ]);
    }

    public function test_12_historical_invoices_remain_unchanged_after_trial_to_free_transition(): void
    {
        $starterPlan = SubscriptionPlan::where('code', 'STARTER')->firstOrFail();
        $tenantId = $this->createTenantWithSubscription('TRIAL', [
            'start_date' => now()->subDays(45),
            'end_date' => now()->subDays(10),
        ]);

        // Buat invoice historis berstatus paid
        $invoice = $this->billingService->createSubscriptionInvoice($tenantId, $starterPlan->id, 1);
        DB::table('saas_invoices')->where('id', $invoice->id)->update(['status' => 'paid', 'paid_at' => now()->subDays(12)]);
        $snapshotBefore = DB::table('saas_invoice_items')->where('saas_invoice_id', $invoice->id)->first();

        $this->billingService->processExpirations();

        $snapshotAfter = DB::table('saas_invoice_items')->where('saas_invoice_id', $invoice->id)->first();
        $this->assertSame((string) $snapshotBefore->unit_price, (string) $snapshotAfter->unit_price);
        $this->assertSame((string) $snapshotBefore->total, (string) $snapshotAfter->total);
        $this->assertSame($snapshotBefore->product_code, $snapshotAfter->product_code);
    }

    public function test_13_pending_invoice_delays_trial_to_free_while_expired_cancelled_rejected_do_not(): void
    {
        $starterPlan = SubscriptionPlan::where('code', 'STARTER')->firstOrFail();

        // A. Invoice unpaid masih berlaku (due_date >= now) menunda transisi Trial -> Free
        $tenantPending = $this->createTenantWithSubscription('TRIAL', [
            'start_date' => now()->subDays(45),
            'end_date' => now()->subDays(10),
        ]);
        $invA = $this->billingService->createSubscriptionInvoice($tenantPending, $starterPlan->id, 1);
        DB::table('saas_invoices')->where('id', $invA->id)->update(['due_date' => now()->addDays(2)]);

        $this->billingService->processExpirations();
        $this->assertSame('trial', DB::table('tenant_subscriptions')->where('tenant_id', $tenantPending)->value('status'));

        // Jika invoice tersebut ditolak atau dibatalkan, scheduler berikutnya memproses transisi ke FREE secara idempotent
        DB::table('saas_invoices')->where('id', $invA->id)->update(['status' => 'rejected', 'proof_path' => 'proofs/dummy.jpg']);
        $this->billingService->processExpirations();
        $freePlan = SubscriptionPlan::where('code', 'FREE')->firstOrFail();
        $this->assertTrue(
            DB::table('tenant_subscriptions')
                ->where('tenant_id', $tenantPending)
                ->where('subscription_plan_id', $freePlan->id)
                ->where('status', 'active')
                ->exists()
        );

        // B. Invoice pending_verification dengan bukti pembayaran tetap dilindungi
        $tenantVerifying = $this->createTenantWithSubscription('TRIAL', [
            'start_date' => now()->subDays(45),
            'end_date' => now()->subDays(10),
        ]);
        $invB = $this->billingService->createSubscriptionInvoice($tenantVerifying, $starterPlan->id, 1);
        DB::table('saas_invoices')->where('id', $invB->id)->update([
            'status' => 'pending_verification',
            'proof_path' => 'proofs/valid.jpg',
            'due_date' => now()->subDay(),
        ]);

        $this->billingService->processExpirations();
        $this->assertSame('trial', DB::table('tenant_subscriptions')->where('tenant_id', $tenantVerifying)->value('status'));

        // C. Invoice unpaid yang sudah kedaluwarsa (due_date < now, tanpa bukti) tidak menahan transisi
        $tenantExpiredInv = $this->createTenantWithSubscription('TRIAL', [
            'start_date' => now()->subDays(45),
            'end_date' => now()->subDays(10),
        ]);
        $invC = $this->billingService->createSubscriptionInvoice($tenantExpiredInv, $starterPlan->id, 1);
        DB::table('saas_invoices')->where('id', $invC->id)->update([
            'status' => 'unpaid',
            'proof_path' => null,
            'due_date' => now()->subDay(),
        ]);

        $this->billingService->processExpirations();
        $this->assertSame('expired', DB::table('saas_invoices')->where('id', $invC->id)->value('status'));
        $this->assertTrue(
            DB::table('tenant_subscriptions')
                ->where('tenant_id', $tenantExpiredInv)
                ->where('subscription_plan_id', $freePlan->id)
                ->where('status', 'active')
                ->exists()
        );
    }

    public function test_14_subscription_history_preserves_rows_on_plan_switch_and_renews_same_plan_without_duplicates(): void
    {
        $businessPlan = SubscriptionPlan::where('code', 'BUSINESS')->firstOrFail();
        $starterPlan = SubscriptionPlan::where('code', 'STARTER')->firstOrFail();
        $admin = $this->createUserWithRole('super_admin');

        // 1. TRIAL -> BUSINESS: baris TRIAL lama menjadi expired, baris BUSINESS baru dibuat
        $tenantId = $this->createTenantWithSubscription('TRIAL');
        $inv1 = $this->billingService->createSubscriptionInvoice($tenantId, $businessPlan->id, 1);
        $res1 = $this->billingService->markInvoicePaidAndActivate($inv1->id, $admin->id);
        $this->assertFalse($res1['already_paid']);

        // Retry aktivasi invoice yang sama harus idempotent
        $retry = $this->billingService->markInvoicePaidAndActivate($inv1->id, $admin->id);
        $this->assertTrue($retry['already_paid']);

        $this->assertSame(1, DB::table('tenant_subscriptions')->where('tenant_id', $tenantId)->whereIn('status', ['active', 'trial'])->count());
        $this->assertSame(2, DB::table('tenant_subscriptions')->where('tenant_id', $tenantId)->count());

        // 2. Renewal paket BUSINESS yang sama: tidak membuat baris baru, masa aktif bertambah
        $invRenew = $this->billingService->createSubscriptionInvoice($tenantId, $businessPlan->id, 1);
        $this->billingService->markInvoicePaidAndActivate($invRenew->id, $admin->id);
        $this->assertSame(2, DB::table('tenant_subscriptions')->where('tenant_id', $tenantId)->count());
        $this->assertSame(1, DB::table('tenant_subscriptions')->where('tenant_id', $tenantId)->where('status', 'active')->count());

        // 3. BUSINESS -> STARTER (downgrade): terjadwal di akhir periode, lalu saat end_date berakhir BUSINESS menjadi expired dan STARTER baru dibuat
        $invSwitch = $this->billingService->createSubscriptionInvoice($tenantId, $starterPlan->id, 1);
        $this->billingService->markInvoicePaidAndActivate($invSwitch->id, $admin->id);
        $this->assertSame(2, DB::table('tenant_subscriptions')->where('tenant_id', $tenantId)->count());
        DB::table('tenant_subscriptions')->where('tenant_id', $tenantId)->where('status', 'active')->update([
            'end_date' => now()->subMinute(),
        ]);
        $this->billingService->processExpirations();
        $this->assertSame(3, DB::table('tenant_subscriptions')->where('tenant_id', $tenantId)->count());
        $this->assertSame(1, DB::table('tenant_subscriptions')->where('tenant_id', $tenantId)->where('status', 'active')->count());

        // 4. FREE -> BUSINESS: baris FREE menjadi expired, baris BUSINESS baru dibuat
        $freeTenantId = $this->createTenantWithSubscription('FREE', ['end_date' => null]);
        $invFreeUp = $this->billingService->createSubscriptionInvoice($freeTenantId, $businessPlan->id, 1);
        $this->billingService->markInvoicePaidAndActivate($invFreeUp->id, $admin->id);
        $this->assertSame(2, DB::table('tenant_subscriptions')->where('tenant_id', $freeTenantId)->count());
        $this->assertSame(1, DB::table('tenant_subscriptions')->where('tenant_id', $freeTenantId)->where('status', 'active')->count());
    }
}
