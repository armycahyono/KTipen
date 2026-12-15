<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Platform\Application\Services\SubscriptionBillingService;
use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use App\Modules\SaaS\Domain\Models\SubscriptionPlan;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TenantSubscriptionPortalTest extends TestCase
{
    use DatabaseTransactions;

    private function createTenantWithUser(string $planCode = 'STARTER', string $role = 'owner'): array
    {
        $slug = 'portal-' . Str::lower(Str::random(8));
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

        $plan = SubscriptionPlan::where('code', $planCode)->firstOrFail();
        DB::table('tenant_subscriptions')->insert([
            'tenant_id' => $tenantId,
            'subscription_plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
            'status' => 'active',
            'start_date' => now()->subDays(15),
            'end_date' => now()->addDays(15),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::create([
            'name' => ucfirst($role) . ' ' . $slug,
            'email' => $role . '-' . $slug . '@example.test',
            'phone' => '081200000001',
            'role' => $role,
            'status' => 'active',
            'password' => Hash::make('secret123'),
        ]);

        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $user->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$tenantId, $user];
    }

    public function test_tenant_can_view_own_portal_plans_and_addons_but_not_other_tenants(): void
    {
        [$tenantA, $ownerA] = $this->createTenantWithUser('STARTER', 'owner');
        [$tenantB, $ownerB] = $this->createTenantWithUser('BUSINESS', 'owner');

        Sanctum::actingAs($ownerA, ['*']);

        // 1. Tenant melihat subscription sendiri
        $ov = $this->getJson('/api/v2/saas/subscription-portal/overview')->assertStatus(200);
        $this->assertSame('STARTER', $ov->json('data.effective.plan.code'));

        // 3. Tenant dapat melihat paket & mapped_features
        $plansRes = $this->getJson('/api/v2/saas/subscription-plans')->assertStatus(200);
        $this->assertNotEmpty($plansRes->json('data'));

        // 4. Tenant dapat melihat katalog add-on & dependency ADD-MKT -> ADD-ECOM
        $addonsRes = $this->getJson('/api/v2/saas/subscription-portal/addons')->assertStatus(200);
        $mkt = collect($addonsRes->json('data.functional_addons'))->firstWhere('addon_code', 'ADD-MKT');
        $this->assertFalse($mkt['can_purchase']);
        $this->assertSame('ADD-ECOM', $mkt['required_addons'][0]['addon_code']);

        // 2. Tenant tidak dapat melihat subscription tenant lain via X-Tenant-ID spoofing
        $this->withHeader('X-Tenant-ID', (string) $tenantB)
            ->getJson('/api/v2/saas/subscription-portal/overview')
            ->assertStatus(403);
    }

    public function test_billing_permissions_and_platform_isolation(): void
    {
        [$tenantId, $cashier] = $this->createTenantWithUser('STARTER', 'cashier');

        // 16. Kasir tanpa izin billing ditolak
        Sanctum::actingAs($cashier, ['*']);
        $this->getJson('/api/v2/saas/subscription-portal/overview')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ERR_FORBIDDEN_BILLING_ACTION');
        $this->postJson('/api/v2/saas/invoices/addons', [
            'payment_mode' => 'manual_transfer',
            'items' => [['addon_code' => 'ADD-WH', 'quantity' => 1]],
        ])->assertStatus(403)->assertJsonPath('error_code', 'ERR_FORBIDDEN_BILLING_ACTION');

        // 15. Tenant owner tidak dapat mengubah harga atau entitlement di Platform Console
        [, $owner] = $this->createTenantWithUser('STARTER', 'owner');
        Sanctum::actingAs($owner, ['*']);
        $this->putJson('/api/v2/platform/commercial/plans/1', ['name' => 'Hack'])->assertStatus(403);
        $this->postJson("/api/v2/platform/commercial/tenants/{$tenantId}/overrides", [
            'override_type' => 'feature_grant',
            'target_key' => 'inventory.multi_warehouse',
            'reason' => 'Self grant',
        ])->assertStatus(403);
    }

    public function test_addon_quote_purchase_dependency_and_invoice_visibility(): void
    {
        [$tenantId, $owner] = $this->createTenantWithUser('STARTER', 'owner');
        [$otherTenantId] = $this->createTenantWithUser('STARTER', 'owner');

        Sanctum::actingAs($owner, ['*']);

        // 5 & 6. Add-on tidak aktif / belum siap tidak dapat dibeli
        foreach (['ADD-AUTO', 'ADD-API', 'ADD-MKT'] as $code) {
            $this->postJson('/api/v2/saas/invoices/addons', [
                'payment_mode' => 'manual_transfer',
                'items' => [['addon_code' => $code, 'quantity' => 1]],
            ])->assertStatus(422);
        }

        // 7. ADD-MKT tanpa ADD-ECOM ditolak
        $this->postJson('/api/v2/saas/invoices/addons', [
            'payment_mode' => 'manual_transfer',
            'items' => [['addon_code' => 'ADD-MKT', 'quantity' => 1]],
        ])->assertStatus(422);

        // 11. Simulasi harga & prorata dari backend
        $quote = $this->postJson('/api/v2/saas/subscription-portal/addons/quote', [
            'addon_code' => 'CAP-BRANCH',
            'billing_cycle' => 'monthly',
            'quantity' => 3,
        ])->assertStatus(200);
        $this->assertTrue($quote->json('data.is_prorated'));
        $estimatedTotal = (float) $quote->json('data.estimated_total');

        // 8, 9, 10. Pembelian Functional Add-on (ADD-WH) + Capacity Add-on (CAP-BRANCH x3)
        $invRes = $this->postJson('/api/v2/saas/invoices/addons', [
            'billing_cycle' => 'monthly',
            'payment_mode' => 'payment_gateway',
            'items' => [
                ['addon_code' => 'ADD-WH', 'quantity' => 1],
                ['addon_code' => 'CAP-BRANCH', 'quantity' => 3],
            ],
        ])->assertStatus(201);

        $invoiceId = (int) $invRes->json('data.id');
        $this->assertGreaterThan($estimatedTotal, (float) $invRes->json('data.amount'));

        // 12. Invoice belum lunas tidak mengaktifkan add-on
        $entitlements = app(TenantEntitlementService::class);
        $this->assertFalse($entitlements->hasFeature($tenantId, 'inventory.multi_warehouse'));
        $this->assertSame(1, $entitlements->getQuota($tenantId, 'max_branches'));

        // 13. Invoice add-on mandiri terlihat di /saas/invoices (leftJoin fix) & aktif setelah lunas
        app(SubscriptionBillingService::class)->markInvoicePaidAndActivate($invoiceId, null, 'GW-PORTAL');
        $this->assertTrue($entitlements->hasFeature($tenantId, 'inventory.multi_warehouse'));
        $this->assertSame(4, $entitlements->getQuota($tenantId, 'max_branches')); // 1 + 3

        $listRes = $this->getJson('/api/v2/saas/invoices')->assertStatus(200);
        $found = collect($listRes->json('data.invoices'))->firstWhere('id', $invoiceId);
        $this->assertNotNull($found);
        $this->assertSame('paid', $found['status']);
        $this->assertCount(2, $found['items']);

        // 14. Invoice tenant lain tidak dapat diakses/dibatalkan
        $starter = SubscriptionPlan::where('code', 'STARTER')->firstOrFail();
        $otherInv = app(SubscriptionBillingService::class)->createSubscriptionInvoice($otherTenantId, $starter->id, 1);
        $this->postJson("/api/v2/saas/invoices/{$otherInv->id}/cancel")
            ->assertStatus(404)
            ->assertJsonPath('error_code', 'ERR_INVOICE_NOT_FOUND');
    }
}
