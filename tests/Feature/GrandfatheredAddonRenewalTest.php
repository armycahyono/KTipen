<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Platform\Application\Services\SubscriptionBillingService;
use App\Modules\SaaS\Domain\Models\AddonProduct;
use App\Modules\SaaS\Domain\Models\SubscriptionPlan;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GrandfatheredAddonRenewalTest extends TestCase
{
    use DatabaseTransactions;

    private function createTenant(string $planCode = 'STARTER'): array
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

        $plan = SubscriptionPlan::where('code', $planCode)->firstOrFail();
        DB::table('tenant_subscriptions')->insert([
            'tenant_id' => $tenantId,
            'subscription_plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
            'status' => 'active',
            'start_date' => now()->subDays(25),
            'end_date' => now()->addDays(5),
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

        return [
            'tenantId' => $tenantId,
            'owner' => $owner,
            'plan' => $plan,
        ];
    }

    public function test_new_tenant_cannot_buy_add_mkt_while_legacy_active_add_mkt_renews_without_duplication(): void
    {
        $billing = app(SubscriptionBillingService::class);
        $addMkt = AddonProduct::where('addon_code', 'ADD-MKT')->firstOrFail();
        $addEcom = AddonProduct::where('addon_code', 'ADD-ECOM')->firstOrFail();
        $capBranch = AddonProduct::where('addon_code', 'CAP-BRANCH')->firstOrFail();

        $this->assertTrue((bool) $addMkt->is_active);
        $this->assertFalse((bool) $addMkt->is_sellable);

        // 1. Tenant baru tidak dapat membeli ADD-MKT
        $newTenant = $this->createTenant('BUSINESS');
        Sanctum::actingAs($newTenant['owner']);
        $this->withHeader('X-Tenant-ID', (string) $newTenant['tenantId'])
            ->postJson('/api/v2/saas/invoices/addons', [
                'billing_cycle' => 'monthly',
                'items' => [['addon_code' => 'ADD-MKT', 'quantity' => 1]],
            ])
            ->assertStatus(422);

        // 2 & 3 & 6. Tenant lama dengan ADD-MKT aktif + ADD-ECOM + CAP-BRANCH tetap dapat memperpanjangnya
        $legacy = $this->createTenant('STARTER');
        $mktRowId = (int) DB::table('tenant_addons')->insertGetId([
            'tenant_id' => $legacy['tenantId'],
            'addon_product_id' => $addMkt->id,
            'quantity' => 1,
            'status' => 'active',
            'starts_at' => now()->subDays(25),
            'expires_at' => now()->addDays(5),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $ecomRowId = (int) DB::table('tenant_addons')->insertGetId([
            'tenant_id' => $legacy['tenantId'],
            'addon_product_id' => $addEcom->id,
            'quantity' => 1,
            'status' => 'active',
            'starts_at' => now()->subDays(25),
            'expires_at' => now()->addDays(5),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('tenant_addons')->insert([
            'tenant_id' => $legacy['tenantId'],
            'addon_product_id' => $capBranch->id,
            'quantity' => 2,
            'status' => 'active',
            'starts_at' => now()->subDays(25),
            'expires_at' => now()->addDays(5),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $invoice = $billing->createSubscriptionInvoice(
            tenantId: $legacy['tenantId'],
            planId: (int) $legacy['plan']->id,
            months: 1,
            paymentMode: 'manual_transfer',
            renewActiveAddons: true
        );

        $items = DB::table('saas_invoice_items')
            ->where('saas_invoice_id', $invoice->id)
            ->get();

        $this->assertCount(4, $items); // 1 plan + ADD-MKT + ADD-ECOM + CAP-BRANCH
        $mktItem = $items->firstWhere('product_code', 'ADD-MKT');
        $ecomItem = $items->firstWhere('product_code', 'ADD-ECOM');
        $capItem = $items->firstWhere('product_code', 'CAP-BRANCH');
        $planItem = $items->firstWhere('item_type', 'plan');

        $this->assertNotNull($mktItem);
        $this->assertNotNull($ecomItem);
        $this->assertNotNull($capItem);
        $this->assertSame((float) $addMkt->price_monthly, (float) $mktItem->total);
        $this->assertSame((float) $addEcom->price_monthly, (float) $ecomItem->total);
        $this->assertSame((float) $capBranch->price_monthly * 2, (float) $capItem->total);

        $expectedSubtotal = (float) $planItem->total + (float) $mktItem->total + (float) $ecomItem->total + (float) $capItem->total;
        $this->assertSame($expectedSubtotal, (float) $invoice->amount);

        // Bayar & aktifkan -> masa berlaku ADD-MKT lama diperpanjang tanpa baris duplikat
        $billing->markInvoicePaidAndActivate((int) $invoice->id, $legacy['owner']->id, 'TEST-REF-1');

        $this->assertSame(1, DB::table('tenant_addons')->where('tenant_id', $legacy['tenantId'])->where('addon_product_id', $addMkt->id)->count());
        $renewedMkt = DB::table('tenant_addons')->where('id', $mktRowId)->first();
        $this->assertSame('active', $renewedMkt->status);
        $this->assertSame((string) $mktItem->period_end, (string) $renewedMkt->expires_at);

        // 7. Ulangi proses perpanjangan -> tidak ada duplikasi item invoice maupun baris tenant_addons
        $invoice2 = $billing->createSubscriptionInvoice(
            tenantId: $legacy['tenantId'],
            planId: (int) $legacy['plan']->id,
            months: 1,
            paymentMode: 'manual_transfer',
            renewActiveAddons: true
        );
        $items2 = DB::table('saas_invoice_items')->where('saas_invoice_id', $invoice2->id)->get();
        $this->assertCount(4, $items2);
        $this->assertCount(1, $items2->where('product_code', 'ADD-MKT'));

        $billing->markInvoicePaidAndActivate((int) $invoice2->id, $legacy['owner']->id, 'TEST-REF-2');
        $this->assertSame(1, DB::table('tenant_addons')->where('tenant_id', $legacy['tenantId'])->where('addon_product_id', $addMkt->id)->count());
        $this->assertSame(1, DB::table('tenant_addons')->where('id', $ecomRowId)->count());
    }

    public function test_expired_and_cancelled_add_mkt_are_not_billed_on_renewal(): void
    {
        $billing = app(SubscriptionBillingService::class);
        $addMkt = AddonProduct::where('addon_code', 'ADD-MKT')->firstOrFail();
        $addEcom = AddonProduct::where('addon_code', 'ADD-ECOM')->firstOrFail();

        // 4. ADD-MKT kedaluwarsa (baik status = 'expired' maupun status = 'active' namun expires_at < now()) tidak ditagihkan
        $tenantExpired = $this->createTenant('STARTER');
        DB::table('tenant_addons')->insert([
            'tenant_id' => $tenantExpired['tenantId'],
            'addon_product_id' => $addMkt->id,
            'quantity' => 1,
            'status' => 'active',
            'starts_at' => now()->subDays(40),
            'expires_at' => now()->subDay(), // sudah lewat walau batch expiration belum jalan
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('tenant_addons')->insert([
            'tenant_id' => $tenantExpired['tenantId'],
            'addon_product_id' => $addEcom->id,
            'quantity' => 1,
            'status' => 'expired',
            'starts_at' => now()->subDays(40),
            'expires_at' => now()->subDays(5),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $invExpired = $billing->createSubscriptionInvoice(
            tenantId: $tenantExpired['tenantId'],
            planId: (int) $tenantExpired['plan']->id,
            months: 1,
            paymentMode: 'manual_transfer',
            renewActiveAddons: true
        );
        $invExpiredItems = DB::table('saas_invoice_items')->where('saas_invoice_id', $invExpired->id)->get();
        $this->assertCount(1, $invExpiredItems); // hanya plan utama
        $this->assertNull($invExpiredItems->firstWhere('product_code', 'ADD-MKT'));

        // 5. ADD-MKT yang dibatalkan (status = 'cancelled') tidak ikut ditagihkan
        $tenantCancelled = $this->createTenant('STARTER');
        DB::table('tenant_addons')->insert([
            'tenant_id' => $tenantCancelled['tenantId'],
            'addon_product_id' => $addMkt->id,
            'quantity' => 1,
            'status' => 'cancelled',
            'starts_at' => now()->subDays(10),
            'expires_at' => now()->addDays(20),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $invCancelled = $billing->createSubscriptionInvoice(
            tenantId: $tenantCancelled['tenantId'],
            planId: (int) $tenantCancelled['plan']->id,
            months: 1,
            paymentMode: 'manual_transfer',
            renewActiveAddons: true
        );
        $invCancelledItems = DB::table('saas_invoice_items')->where('saas_invoice_id', $invCancelled->id)->get();
        $this->assertCount(1, $invCancelledItems);
        $this->assertNull($invCancelledItems->firstWhere('product_code', 'ADD-MKT'));
    }
}
