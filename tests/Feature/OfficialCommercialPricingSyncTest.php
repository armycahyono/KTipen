<?php

namespace Tests\Feature;

use App\Modules\Platform\Application\Services\SubscriptionBillingService;
use App\Modules\SaaS\Domain\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OfficialCommercialPricingSyncTest extends TestCase
{
    use DatabaseTransactions;

    private function createTenantAdmin(string $planCode = 'STARTER'): array
    {
        $tenantId = DB::table('tenants')->insertGetId([
            'name' => 'Toko Harga Resmi ' . uniqid(),
            'slug' => 'toko-harga-' . uniqid(),
            'email' => 'toko-harga-' . uniqid() . '@salampos.test',
            'phone' => '081200000001',
            'business_code' => 'PRC-' . strtoupper(substr(uniqid(), -6)),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $plan = DB::table('subscription_plans')->where('code', $planCode)->first();
        if ($plan) {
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
        }

        $roleId = (int) (DB::table('roles')->value('id') ?: 1);
        $user = User::create([
            'tenant_id' => $tenantId,
            'role_id' => $roleId,
            'role' => 'owner',
            'name' => 'Owner Harga',
            'email' => 'owner-harga-' . uniqid() . '@salampos.test',
            'password' => Hash::make('secret123'),
            'status' => 'active',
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

    public function test_official_plan_and_addon_prices_are_synced_and_idempotent(): void
    {
        $migration = require base_path('app/Modules/SaaS/Database/Migrations/2026_12_07_000021_sync_official_commercial_pricing.php');
        // Jalankan ulang untuk memverifikasi idempotensi tanpa duplikasi
        $migration->up();
        $migration->up();

        $expectedPlans = [
            'FREE' => [0.0, 0.0],
            'STARTER' => [40000.0, 400000.0],
            'BUSINESS' => [119000.0, 1190000.0],
            'ENTERPRISE' => [299000.0, 2990000.0],
            'TRIAL' => [0.0, 0.0],
        ];

        $this->assertCount(0, DB::table('subscription_plans')->where('code', 'PRO')->get(), 'PRO plan should be deleted');

        foreach ($expectedPlans as $code => [$monthly, $yearly]) {
            $rows = DB::table('subscription_plans')->where('code', $code)->get();
            $this->assertCount(1, $rows, "Plan {$code} should not be duplicated");
            $this->assertSame($monthly, (float) $rows[0]->price_monthly, "{$code} monthly mismatch");
            $this->assertSame($yearly, (float) $rows[0]->price_yearly, "{$code} yearly mismatch");
        }

        $expectedAddons = [
            'ADD-RESTO' => [19000.0, true],
            'ADD-BRANCH' => [19000.0, true],
            'ADD-WH' => [19000.0, true],
            'ADD-CRM' => [19000.0, true],
            'ADD-ACC' => [39000.0, true],
            'ADD-ECOM' => [29000.0, true],
            'ADD-REPORT' => [19000.0, true],
            'ADD-MKT' => [0.0, false],
            'ADD-AUTO' => [0.0, false],
            'ADD-API' => [0.0, false],
            'CAP-BRANCH' => [15000.0, true],
            'CAP-WH' => [10000.0, true],
            'CAP-CASHIER' => [5000.0, true],
            'CAP-STAFF' => [3000.0, true],
            'CAP-PRODUCT' => [5000.0, true],
            'CAP-STORAGE' => [5000.0, true],
            'CAP-TRANSACTION' => [10000.0, true],
            'CAP-API' => [0.0, false],
        ];

        foreach ($expectedAddons as $code => [$monthly, $sellable]) {
            $rows = DB::table('addon_products')->where('addon_code', $code)->get();
            $this->assertCount(1, $rows, "Addon {$code} should not be duplicated");
            $this->assertSame($monthly, (float) $rows[0]->price_monthly, "{$code} monthly mismatch");
            $this->assertSame($sellable, (bool) $rows[0]->is_sellable, "{$code} sellable mismatch");
        }
    }

    public function test_new_purchases_use_official_prices_unsellable_are_blocked_and_history_is_preserved(): void
    {
        [$tenantId, $user] = $this->createTenantAdmin('STARTER');

        // 1. Buat invoice historis dengan harga lama dan pastikan tidak berubah setelah sinkronisasi ulang
        $starterPlan = DB::table('subscription_plans')->where('code', 'STARTER')->first();
        $oldSub = DB::table('tenant_subscriptions')->where('tenant_id', $tenantId)->first();
        $oldInvoiceId = DB::table('saas_invoices')->insertGetId([
            'tenant_id' => $tenantId,
            'subscription_plan_id' => $starterPlan->id,
            'purchase_type' => 'subscription',
            'billing_cycle' => 'monthly',
            'invoice_number' => 'INV-OLD-' . uniqid(),
            'amount' => 150000,
            'subtotal_amount' => 150000,
            'total_payable' => 150000,
            'duration_months' => 1,
            'status' => 'paid',
            'paid_at' => now()->subDays(5),
            'created_at' => now()->subDays(5),
            'updated_at' => now()->subDays(5),
        ]);

        $migration = require base_path('app/Modules/SaaS/Database/Migrations/2026_12_07_000021_sync_official_commercial_pricing.php');
        $migration->up();

        // Invoice historis & langganan aktif tetap utuh
        $this->assertSame(150000.0, (float) DB::table('saas_invoices')->where('id', $oldInvoiceId)->value('total_payable'));
        $subAfter = DB::table('tenant_subscriptions')->where('id', $oldSub->id)->first();
        $this->assertSame($oldSub->start_date, $subAfter->start_date);
        $this->assertSame($oldSub->end_date, $subAfter->end_date);
        $this->assertSame('active', $subAfter->status);

        // 2. Kalkulasi billing paket tahunan (12 bulan = 10x harga bulanan)
        $billingService = app(SubscriptionBillingService::class);
        $businessPlan = DB::table('subscription_plans')->where('code', 'BUSINESS')->first();
        $this->assertSame(40000.0, $billingService->calculateTierPrice((float) $starterPlan->price_monthly, (float) $starterPlan->price_yearly, 1, null));
        $this->assertSame(400000.0, $billingService->calculateTierPrice((float) $starterPlan->price_monthly, (float) $starterPlan->price_yearly, 12, null));
        $this->assertSame(1190000.0, $billingService->calculateTierPrice((float) $businessPlan->price_monthly, (float) $businessPlan->price_yearly, 12, null));

        // 3. Produk yang belum dijual ditolak oleh API pembelian add-on
        Sanctum::actingAs($user, ['*']);
        foreach (['ADD-MKT', 'ADD-AUTO', 'ADD-API', 'CAP-API'] as $blockedCode) {
            $this->postJson('/api/v2/saas/invoices/addons', [
                'payment_mode' => 'manual_transfer',
                'items' => [['addon_code' => $blockedCode, 'quantity' => 1]],
            ])->assertStatus(422);
        }

        // 4. Pembelian add-on aktif (CAP-PRODUCT qty=2 -> unit_price = Rp5.000)
        $res = $this->postJson('/api/v2/saas/invoices/addons', [
            'payment_mode' => 'payment_gateway',
            'items' => [['addon_code' => 'CAP-PRODUCT', 'quantity' => 2]],
        ])->assertStatus(201);

        $newInvoiceId = (int) $res->json('data.id');
        $invoiceItem = DB::table('saas_invoice_items')->where('saas_invoice_id', $newInvoiceId)->first();
        $this->assertSame('CAP-PRODUCT', $invoiceItem->product_code);
        $this->assertSame(5000.0, (float) $invoiceItem->unit_price);

        // 5. Durasi langganan selain 1 (Bulanan) dan 12 (Tahunan) ditolak oleh API (422)
        foreach ([3, 6, 24, 36] as $invalidMonths) {
            $this->postJson('/api/v2/saas/invoices', [
                'subscription_plan_id' => $starterPlan->id,
                'duration_months' => $invalidMonths,
                'payment_mode' => 'manual_transfer',
            ])->assertStatus(422);
        }

        // 6. Katalog paket & landing page hanya mengembalikan 2 durasi resmi (1 dan 12 bulan, tanpa potongan persen)
        $plansRes = $this->getJson('/api/v2/saas/subscription-plans')->assertStatus(200);
        $starterPayload = collect($plansRes->json('data'))->firstWhere('code', 'STARTER');
        $this->assertCount(2, $starterPayload['billing_tiers']);
        $this->assertSame([1, 12], array_column($starterPayload['billing_tiers'], 'months'));
        $this->assertSame(40000, (int) $starterPayload['billing_tiers'][0]['final_price']);
        $this->assertSame(400000, (int) $starterPayload['billing_tiers'][1]['final_price']);

        $landingRes = $this->getJson('/api/v2/platform/landing-page/public')->assertStatus(200);
        $landingTiers = $landingRes->json('data.pricing_context.billing_tiers');
        $this->assertSame([1, 12], array_column($landingTiers, 'months'));
        $this->assertSame([0, 0], array_column($landingTiers, 'discountPct'));
    }
}
