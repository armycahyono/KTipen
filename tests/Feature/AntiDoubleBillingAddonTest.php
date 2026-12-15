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

class AntiDoubleBillingAddonTest extends TestCase
{
    use DatabaseTransactions;

    private function createTenant(string $planCode): array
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
            'start_date' => now()->subDays(5),
            'end_date' => now()->addDays(25),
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

    public function test_plan_included_and_already_active_functional_addons_are_blocked_without_creating_invoices(): void
    {
        // 1. ENTERPRISE mencoba membeli ADD-ACC -> ditolak 422 ADDON_ALREADY_INCLUDED_IN_PLAN, tanpa invoice
        $enterprise = $this->createTenant('ENTERPRISE');
        Sanctum::actingAs($enterprise['owner']);

        $this->withHeader('X-Tenant-ID', (string) $enterprise['tenantId'])
            ->postJson('/api/v2/saas/invoices/addons', [
                'billing_cycle' => 'monthly',
                'payment_mode' => 'manual_transfer',
                'items' => [['addon_code' => 'ADD-ACC', 'quantity' => 1]],
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ADDON_ALREADY_INCLUDED_IN_PLAN');

        $this->withHeader('X-Tenant-ID', (string) $enterprise['tenantId'])
            ->postJson('/api/v2/saas/subscription-portal/addons/quote', [
                'addon_code' => 'ADD-ACC',
                'billing_cycle' => 'monthly',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ADDON_ALREADY_INCLUDED_IN_PLAN');

        $this->assertSame(0, DB::table('saas_invoices')->where('tenant_id', $enterprise['tenantId'])->count());

        // Portal addons endpoint menandai ADD-ACC dengan already_covered_by_plan = true & can_purchase = false
        $portalEnt = $this->withHeader('X-Tenant-ID', (string) $enterprise['tenantId'])
            ->getJson('/api/v2/saas/subscription-portal/addons')
            ->assertStatus(200);
        $accItem = collect($portalEnt->json('data.functional_addons'))->firstWhere('addon_code', 'ADD-ACC');
        $this->assertTrue($accItem['already_covered_by_plan']);
        $this->assertFalse($accItem['can_purchase']);
        $this->assertNotEmpty($accItem['purchase_block_reason']);

        // 2. BUSINESS mencoba membeli ADD-WH -> ditolak 422 ADDON_ALREADY_INCLUDED_IN_PLAN
        $business = $this->createTenant('BUSINESS');
        Sanctum::actingAs($business['owner']);

        $this->withHeader('X-Tenant-ID', (string) $business['tenantId'])
            ->postJson('/api/v2/saas/invoices/addons', [
                'billing_cycle' => 'monthly',
                'payment_mode' => 'manual_transfer',
                'items' => [['addon_code' => 'ADD-WH', 'quantity' => 1]],
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ADDON_ALREADY_INCLUDED_IN_PLAN');

        $this->assertSame(0, DB::table('saas_invoices')->where('tenant_id', $business['tenantId'])->count());

        // 3 & 4. Tenant STARTER belum memiliki ADD-CRM -> dapat membeli ADD-CRM; setelah aktif tidak bisa beli lagi
        $starter = $this->createTenant('STARTER');
        Sanctum::actingAs($starter['owner']);

        $buyCrmRes = $this->withHeader('X-Tenant-ID', (string) $starter['tenantId'])
            ->postJson('/api/v2/saas/invoices/addons', [
                'billing_cycle' => 'monthly',
                'payment_mode' => 'manual_transfer',
                'items' => [['addon_code' => 'ADD-CRM', 'quantity' => 1]],
            ])
            ->assertStatus(201);

        $crmInvoiceId = (int) $buyCrmRes->json('data.id');
        app(SubscriptionBillingService::class)->markInvoicePaidAndActivate($crmInvoiceId, $starter['owner']->id, 'CRM-PAID-1');

        // Mencoba membeli ADD-CRM kedua kalinya -> ditolak ADDON_ALREADY_ACTIVE, tidak membuat invoice kedua
        $this->withHeader('X-Tenant-ID', (string) $starter['tenantId'])
            ->postJson('/api/v2/saas/invoices/addons', [
                'billing_cycle' => 'monthly',
                'payment_mode' => 'manual_transfer',
                'items' => [['addon_code' => 'ADD-CRM', 'quantity' => 1]],
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ADDON_ALREADY_ACTIVE');

        $this->assertSame(1, DB::table('saas_invoices')->where('tenant_id', $starter['tenantId'])->count());
    }

    public function test_capacity_addons_remain_repeatable_and_historical_invoice_payment_still_works(): void
    {
        $starter = $this->createTenant('STARTER');
        Sanctum::actingAs($starter['owner']);

        // 5. Capacity Add-on (CAP-BRANCH) tetap dapat dibeli berulang
        $inv1 = $this->withHeader('X-Tenant-ID', (string) $starter['tenantId'])
            ->postJson('/api/v2/saas/invoices/addons', [
                'billing_cycle' => 'monthly',
                'payment_mode' => 'manual_transfer',
                'items' => [['addon_code' => 'CAP-BRANCH', 'quantity' => 1]],
            ])
            ->assertStatus(201);

        app(SubscriptionBillingService::class)->markInvoicePaidAndActivate((int) $inv1->json('data.id'), $starter['owner']->id, 'CAP-1');

        $inv2 = $this->withHeader('X-Tenant-ID', (string) $starter['tenantId'])
            ->postJson('/api/v2/saas/invoices/addons', [
                'billing_cycle' => 'monthly',
                'payment_mode' => 'manual_transfer',
                'items' => [['addon_code' => 'CAP-BRANCH', 'quantity' => 2]],
            ])
            ->assertStatus(201);

        app(SubscriptionBillingService::class)->markInvoicePaidAndActivate((int) $inv2->json('data.id'), $starter['owner']->id, 'CAP-2');
        $this->assertSame(2, DB::table('saas_invoices')->where('tenant_id', $starter['tenantId'])->count());

        // 10. Pembayaran invoice lama yang diterbitkan sebelum validasi diperketat tetap dapat diproses
        $business = $this->createTenant('BUSINESS');
        $addAcc = AddonProduct::where('addon_code', 'ADD-ACC')->firstOrFail();
        $legacyInvoiceId = (int) DB::table('saas_invoices')->insertGetId([
            'tenant_id' => $business['tenantId'],
            'subscription_plan_id' => $business['plan']->id,
            'invoice_number' => 'INV-HIST-' . strtoupper(Str::random(6)),
            'purchase_type' => 'addon',
            'billing_cycle' => 'monthly',
            'duration_months' => 1,
            'amount' => 100000,
            'total_payable' => 100000,
            'status' => 'unpaid',
            'payment_mode' => 'manual_transfer',
            'due_date' => now()->addDays(3),
            'created_at' => now()->subDays(1),
            'updated_at' => now()->subDays(1),
        ]);
        DB::table('saas_invoice_items')->insert([
            'saas_invoice_id' => $legacyInvoiceId,
            'item_type' => 'functional_addon',
            'reference_id' => $addAcc->id,
            'product_code' => 'ADD-ACC',
            'product_name' => $addAcc->name,
            'billing_cycle' => 'monthly',
            'duration_months' => 1,
            'quantity' => 1,
            'unit_price' => 100000,
            'proration_factor' => 1.0,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'subtotal' => 100000,
            'total' => 100000,
            'period_start' => now(),
            'period_end' => now()->addMonth(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $res = app(SubscriptionBillingService::class)->markInvoicePaidAndActivate($legacyInvoiceId, $business['owner']->id, 'HIST-PAY-1');
        $this->assertSame('paid', $res['invoice']->status);
        $this->assertDatabaseHas('tenant_addons', [
            'tenant_id' => $business['tenantId'],
            'addon_product_id' => $addAcc->id,
            'status' => 'active',
        ]);
    }
}
