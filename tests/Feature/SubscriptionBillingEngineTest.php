<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Platform\Application\Services\SubscriptionBillingService;
use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use App\Modules\SaaS\Domain\Models\AddonProduct;
use App\Modules\SaaS\Domain\Models\SubscriptionPlan;
use App\Modules\SaaS\Domain\Models\TenantAddon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SubscriptionBillingEngineTest extends TestCase
{
    use DatabaseTransactions;

    private SubscriptionBillingService $billing;
    private TenantEntitlementService $entitlements;

    protected function setUp(): void
    {
        parent::setUp();
        $this->billing = app(SubscriptionBillingService::class);
        $this->entitlements = app(TenantEntitlementService::class);
    }

    private function createTenantAndOwner(string $suffix = ''): array
    {
        $slug = 'bill-test-' . Str::lower(Str::random(8)) . ($suffix ? "-{$suffix}" : '');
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

    private function createSuperAdmin(): User
    {
        return User::create([
            'name' => 'Super Admin',
            'email' => 'sa-' . Str::lower(Str::random(8)) . '@example.test',
            'phone' => '081200000099',
            'role' => 'super_admin',
            'status' => 'active',
            'password' => Hash::make('secret123'),
        ]);
    }

    private function setGatewaySecret(string $secret): void
    {
        DB::table('tenant_settings')->updateOrInsert(
            ['tenant_id' => 1, 'setting_key' => 'platform_payment_config'],
            [
                'setting_value' => json_encode(['gateway_server_key' => $secret]),
                'setting_type' => 'json',
                'is_encrypted' => false,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );
    }

    public function test_new_plan_purchase_and_manual_verification_and_renewal(): void
    {
        [$tenantId] = $this->createTenantAndOwner('plan');
        $admin = $this->createSuperAdmin();
        $starter = SubscriptionPlan::where('code', 'STARTER')->firstOrFail();

        // 1. Pembelian paket baru (unpaid dulu tidak mengaktifkan entitlement)
        $invoice = $this->billing->createSubscriptionInvoice($tenantId, $starter->id, 1, 'manual_transfer');
        $this->assertSame('unpaid', $invoice->status);
        $this->assertNull($this->entitlements->getEffectiveEntitlements($tenantId)['plan']);

        // 8. Pembayaran manual oleh administrator
        Sanctum::actingAs($admin, ['*']);
        $this->postJson("/api/v2/platform/billing/invoices/{$invoice->id}/verify", [
            'action' => 'approve',
            'sender_name' => 'Budi Santoso',
            'sender_bank' => 'BCA',
        ])->assertStatus(200);

        $subAfterFirst = DB::table('tenant_subscriptions')->where('tenant_id', $tenantId)->first();
        $this->assertSame('active', $subAfterFirst->status);
        $this->assertSame($starter->id, (int) $subAfterFirst->subscription_plan_id);
        $firstEndDate = $subAfterFirst->end_date;

        // 2. Perpanjangan paket yang sama mengakumulasi dari end_date sebelumnya
        $renewInvoice = $this->billing->createSubscriptionInvoice($tenantId, $starter->id, 1, 'manual_transfer');
        $this->billing->markInvoicePaidAndActivate($renewInvoice->id, $admin->id, 'MANUAL-RENEW');

        $subAfterRenew = DB::table('tenant_subscriptions')->where('tenant_id', $tenantId)->first();
        $this->assertTrue(strtotime($subAfterRenew->end_date) > strtotime($firstEndDate));
    }

    public function test_functional_and_capacity_addon_purchase_without_plan_upgrade_and_proration(): void
    {
        [$tenantId, $owner] = $this->createTenantAndOwner('addon');
        $starter = SubscriptionPlan::where('code', 'STARTER')->firstOrFail();

        // Aktifkan STARTER dengan sisa 15 hari (setengah periode 30 hari -> prorata ~ 0.5)
        $subEnd = now()->addDays(15);
        DB::table('tenant_subscriptions')->insert([
            'tenant_id' => $tenantId,
            'subscription_plan_id' => $starter->id,
            'billing_cycle' => 'monthly',
            'status' => 'active',
            'start_date' => now()->subDays(15),
            'end_date' => $subEnd,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 3, 4, 5, 6, 7: Beli ADD-WH + CAP-BRANCH qty 3 tanpa upgrade paket
        Sanctum::actingAs($owner, ['*']);
        $resp = $this->postJson('/api/v2/saas/invoices/addons', [
            'payment_mode' => 'payment_gateway',
            'items' => [
                ['addon_code' => 'ADD-WH', 'quantity' => 1],
                ['addon_code' => 'CAP-BRANCH', 'quantity' => 3],
            ],
        ])->assertStatus(201);

        $invoiceId = (int) $resp->json('data.id');
        $items = DB::table('saas_invoice_items')->where('saas_invoice_id', $invoiceId)->get();
        $this->assertCount(2, $items);

        // Proration factor ~ 0.5 (15/30) dan period_end selaras dengan subscription end_date
        $whItem = $items->firstWhere('product_code', 'ADD-WH');
        $this->assertEqualsWithDelta(0.5, (float) $whItem->proration_factor, 0.05);
        $this->assertSame($subEnd->format('Y-m-d'), date('Y-m-d', strtotime($whItem->period_end)));

        // 11. Sebelum dibayar, entitlement belum aktif
        $this->assertFalse($this->entitlements->hasFeature($tenantId, 'inventory.multi_warehouse'));
        $this->assertSame(1, $this->entitlements->getQuota($tenantId, 'max_branches'));

        // Lunasi -> aktif tanpa mengubah paket STARTER
        $this->billing->markInvoicePaidAndActivate($invoiceId, null, 'GW-TEST');
        $this->assertSame('STARTER', $this->entitlements->getEffectiveEntitlements($tenantId)['plan']['code']);
        $this->assertTrue($this->entitlements->hasFeature($tenantId, 'inventory.multi_warehouse'));
        $this->assertSame(4, $this->entitlements->getQuota($tenantId, 'max_branches')); // 1 + 3
    }

    public function test_webhook_activation_and_idempotency_on_repeated_webhooks(): void
    {
        [$tenantId] = $this->createTenantAndOwner('webhook');
        $business = SubscriptionPlan::where('code', 'BUSINESS')->firstOrFail();
        $secret = 'midtrans-test-secret-key';
        $this->setGatewaySecret($secret);

        DB::table('tenant_subscriptions')->insert([
            'tenant_id' => $tenantId,
            'subscription_plan_id' => $business->id,
            'billing_cycle' => 'monthly',
            'status' => 'active',
            'start_date' => now()->subDay(),
            'end_date' => now()->addDays(29),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $invoice = $this->billing->createAddonPurchaseInvoice(
            $tenantId,
            [['addon_code' => 'CAP-WH', 'quantity' => 2]],
            'payment_gateway'
        );

        $gross = (string) ((int) round((float) $invoice->total_payable));
        $statusCode = '200';
        $signature = hash('sha512', $invoice->invoice_number . $statusCode . $gross . $secret);

        $payload = [
            'order_id' => $invoice->invoice_number,
            'status_code' => $statusCode,
            'gross_amount' => $gross,
            'transaction_status' => 'settlement',
            'transaction_id' => 'TRX-MID-001',
            'signature_key' => $signature,
        ];

        // 9. Webhook pertama mengaktifkan add-on
        $this->postJson('/api/v2/platform/billing/webhook/midtrans', $payload)
            ->assertStatus(200);

        $this->assertSame(5, $this->entitlements->getQuota($tenantId, 'max_warehouses')); // 3 + 2
        $this->assertSame(1, TenantAddon::where('tenant_id', $tenantId)->count());

        // 10. Webhook berulang tidak menggandakan aktivasi atau kuota
        $this->postJson('/api/v2/platform/billing/webhook/midtrans', $payload)
            ->assertStatus(200)
            ->assertJsonPath('data.already_paid', true);

        $this->assertSame(5, $this->entitlements->getQuota($tenantId, 'max_warehouses'));
        $this->assertSame(1, TenantAddon::where('tenant_id', $tenantId)->count());
    }

    public function test_invoice_cancellation_and_immutable_price_snapshot(): void
    {
        [$tenantId] = $this->createTenantAndOwner('cancel-snap');
        $starter = SubscriptionPlan::where('code', 'STARTER')->firstOrFail();

        $invoice = $this->billing->createSubscriptionInvoice($tenantId, $starter->id, 1, 'manual_transfer');
        $originalAmount = (float) $invoice->amount;

        // 13. Ubah harga katalog setelah invoice terbit -> nilai invoice lama tetap
        $originalPlanPrice = $starter->price_monthly;
        DB::table('subscription_plans')->where('id', $starter->id)->update(['price_monthly' => 999000]);

        $reloadedInvoice = DB::table('saas_invoices')->where('id', $invoice->id)->first();
        $reloadedItem = DB::table('saas_invoice_items')->where('saas_invoice_id', $invoice->id)->first();
        $this->assertEquals($originalAmount, (float) $reloadedInvoice->amount);
        $this->assertEquals((float) $originalPlanPrice, (float) $reloadedItem->unit_price);

        // 12. Pembatalan invoice -> status cancelled & tidak mengaktifkan entitlement
        $cancelled = $this->billing->cancelInvoice($invoice->id, $tenantId, 'Batal beli');
        $this->assertSame('cancelled', $cancelled->status);
        $this->assertNull($this->entitlements->getEffectiveEntitlements($tenantId)['plan']);
    }

    public function test_legacy_capacity_purchase_compatibility_and_inactive_addon_rejection(): void
    {
        [$tenantId] = $this->createTenantAndOwner('legacy-cap');
        $starter = SubscriptionPlan::where('code', 'STARTER')->firstOrFail();

        // 14. Kompatibilitas pembelian kapasitas lama via addon_payload
        $legacyInvoice = $this->billing->createSubscriptionInvoice(
            tenantId: $tenantId,
            planId: $starter->id,
            months: 1,
            paymentMode: 'manual_transfer',
            legacyAddons: ['addon_branches' => 2, 'addon_cashiers' => 1, 'addon_product_packs' => 0],
            addonPricingConfig: ['branch_monthly' => 50000, 'cashier_monthly' => 25000, 'product_500_monthly' => 20000]
        );
        $this->billing->markInvoicePaidAndActivate($legacyInvoice->id, null, 'LEGACY-OK');
        $this->assertSame(3, $this->entitlements->getQuota($tenantId, 'max_branches')); // 1 + 2

        // 15. Add-on tidak aktif / belum siap / belum dijual tidak dapat dibeli
        foreach (['ADD-MKT', 'ADD-AUTO', 'ADD-API', 'CAP-API'] as $code) {
            $threw = false;
            try {
                $this->billing->createAddonPurchaseInvoice($tenantId, [['addon_code' => $code, 'quantity' => 1]]);
            } catch (ValidationException) {
                $threw = true;
            }
            $this->assertTrue($threw, "Expected {$code} purchase to be rejected.");
        }
    }

    public function test_subscription_renewal_with_active_addons_avoids_double_billing_and_handles_expiry(): void
    {
        [$tenantId] = $this->createTenantAndOwner('renew-sync');
        $starter = SubscriptionPlan::where('code', 'STARTER')->firstOrFail();

        $oldEnd = now()->addDays(10);
        DB::table('tenant_subscriptions')->insert([
            'tenant_id' => $tenantId,
            'subscription_plan_id' => $starter->id,
            'billing_cycle' => 'monthly',
            'status' => 'active',
            'start_date' => now()->subDays(20),
            'end_date' => $oldEnd,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $capBranch = AddonProduct::where('addon_code', 'CAP-BRANCH')->firstOrFail();
        $ta = TenantAddon::create([
            'tenant_id' => $tenantId,
            'addon_product_id' => $capBranch->id,
            'quantity' => 2,
            'status' => TenantAddon::STATUS_ACTIVE,
            'starts_at' => now()->subDays(20),
            'expires_at' => $oldEnd,
        ]);

        // 16. Perpanjangan subscription + add-on aktif: 1 item plan + 1 item add-on (tidak double-billing)
        $renewInv = $this->billing->createSubscriptionInvoice(
            tenantId: $tenantId,
            planId: $starter->id,
            months: 1,
            paymentMode: 'payment_gateway',
            renewActiveAddons: true
        );
        $items = DB::table('saas_invoice_items')->where('saas_invoice_id', $renewInv->id)->get();
        $this->assertCount(2, $items);

        $this->billing->markInvoicePaidAndActivate($renewInv->id, null, 'GW-RENEW');

        $subAfter = DB::table('tenant_subscriptions')->where('tenant_id', $tenantId)->first();
        $taAfter = TenantAddon::findOrFail($ta->id);
        $this->assertSame(1, TenantAddon::where('tenant_id', $tenantId)->count());
        $this->assertSame(
            date('Y-m-d', strtotime($subAfter->end_date)),
            $taAfter->expires_at->format('Y-m-d')
        );

        // Expiry command marks expired add-on without deleting tenant data
        $taAfter->update(['expires_at' => now()->subHour()]);
        $res = $this->billing->processExpirations();
        $this->assertGreaterThanOrEqual(1, $res['expired_addons']);
        $this->assertSame('expired', TenantAddon::findOrFail($ta->id)->status);
    }
}
