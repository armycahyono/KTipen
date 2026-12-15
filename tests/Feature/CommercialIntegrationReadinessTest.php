<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Platform\Application\Services\SubscriptionBillingService;
use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use App\Modules\SaaS\Domain\Models\AddonProduct;
use App\Modules\SaaS\Domain\Models\SubscriptionPlan;
use App\Modules\SaaS\Domain\Models\TenantAddon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CommercialIntegrationReadinessTest extends TestCase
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

    private function createTenantWithOwner(string $planCode = 'STARTER', int $daysRemaining = 20): array
    {
        $slug = 'e2e-' . Str::lower(Str::random(8));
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
            'start_date' => now()->subDays(10),
            'end_date' => now()->addDays($daysRemaining),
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

    public function test_starter_buys_add_wh_and_cap_wh_separation_end_to_end(): void
    {
        [$tenantId, $owner] = $this->createTenantWithOwner('STARTER');
        Sanctum::actingAs($owner, ['*']);

        // Default 1st warehouse
        $this->postJson('/api/v2/inventory/warehouses', [
            'warehouse_code' => 'WH-01',
            'name' => 'Gudang Utama',
            'is_default' => true,
        ])->assertStatus(201);

        // 2. Beli CAP-WH tanpa ADD-WH -> kuota jadi 2, tapi multi-warehouse masih ditolak
        $capInv = $this->postJson('/api/v2/saas/invoices/addons', [
            'billing_cycle' => 'monthly',
            'payment_mode' => 'payment_gateway',
            'items' => [['addon_code' => 'CAP-WH', 'quantity' => 1]],
        ])->assertStatus(201)->json('data.id');
        $this->billing->markInvoicePaidAndActivate((int) $capInv, null, 'GW-CAPWH');

        $this->assertSame(2, $this->entitlements->getQuota($tenantId, 'max_warehouses'));
        $this->postJson('/api/v2/inventory/warehouses', [
            'warehouse_code' => 'WH-02',
            'name' => 'Gudang Cabang',
        ])->assertStatus(403)->assertJsonPath('error_code', 'FEATURE_NOT_AVAILABLE');

        // 1. Beli ADD-WH -> multi-warehouse aktif, paket tetap STARTER, sekarang gudang ke-2 diizinkan
        $whInv = $this->postJson('/api/v2/saas/invoices/addons', [
            'billing_cycle' => 'monthly',
            'payment_mode' => 'payment_gateway',
            'items' => [['addon_code' => 'ADD-WH', 'quantity' => 1]],
        ])->assertStatus(201)->json('data.id');
        $this->billing->markInvoicePaidAndActivate((int) $whInv, null, 'GW-ADDWH');

        $this->assertSame('STARTER', $this->entitlements->getEffectiveEntitlements($tenantId)['plan']['code']);
        $this->assertTrue($this->entitlements->hasFeature($tenantId, 'inventory.multi_warehouse'));

        $this->postJson('/api/v2/inventory/warehouses', [
            'warehouse_code' => 'WH-02',
            'name' => 'Gudang Cabang',
        ])->assertStatus(201);

        // 3. ADD-WH tidak memberi kapasitas tak terbatas -> gudang ke-3 ditolak kuota 2/2
        $this->postJson('/api/v2/inventory/warehouses', [
            'warehouse_code' => 'WH-03',
            'name' => 'Gudang Ketiga',
        ])->assertStatus(422)->assertJsonPath('error_code', 'ERR_QUOTA_WAREHOUSE_EXCEEDED');
    }

    public function test_ecom_and_mkt_dependency_lifecycle(): void
    {
        [$tenantId, $owner] = $this->createTenantWithOwner('STARTER');
        Sanctum::actingAs($owner, ['*']);

        // 5. Beli ADD-MKT tanpa ADD-ECOM ditolak
        $this->postJson('/api/v2/saas/invoices/addons', [
            'billing_cycle' => 'monthly',
            'payment_mode' => 'payment_gateway',
            'items' => [['addon_code' => 'ADD-MKT', 'quantity' => 1]],
        ])->assertStatus(422);

        // 4. Beli ADD-ECOM (ADD-MKT berstatus Belum Dijual / is_active = false)
        $ecomInv = $this->postJson('/api/v2/saas/invoices/addons', [
            'billing_cycle' => 'monthly',
            'payment_mode' => 'payment_gateway',
            'items' => [['addon_code' => 'ADD-ECOM', 'quantity' => 1]],
        ])->assertStatus(201)->json('data.id');
        $this->billing->markInvoicePaidAndActivate((int) $ecomInv, null, 'GW-ECOM');

        $this->assertTrue($this->entitlements->hasFeature($tenantId, 'omnichannel.online_store'));

        // ADD-MKT belum dijual sehingga pembelian via checkout ditolak 422
        $this->postJson('/api/v2/saas/invoices/addons', [
            'billing_cycle' => 'monthly',
            'payment_mode' => 'payment_gateway',
            'items' => [['addon_code' => 'ADD-MKT', 'quantity' => 1]],
        ])->assertStatus(422);
    }

    public function test_grace_period_expiry_scheduler_and_capacity_overage_preservation(): void
    {
        // 9. Grace period (BUSINESS has 7 grace days; -3 days is inside grace period)
        [$tenantId, $owner] = $this->createTenantWithOwner('BUSINESS', -3);
        Sanctum::actingAs($owner, ['*']);

        $this->assertSame('grace_period', $this->entitlements->getEffectiveEntitlements($tenantId)['lifecycle_state']);
        $this->getJson('/api/v2/procurement/orders')->assertStatus(200);

        // 8. Setelah grace period berakhir, saas:process-expirations menandai subscription expired & akses berbayar ditolak
        DB::table('tenant_subscriptions')->where('tenant_id', $tenantId)->update(['end_date' => now()->subDays(10)]);
        Artisan::call('saas:process-expirations');
        // Idempotent second run
        Artisan::call('saas:process-expirations');

        $subStatus = DB::table('tenant_subscriptions')->where('tenant_id', $tenantId)->value('status');
        $this->assertSame('expired', $subStatus);
        $this->getJson('/api/v2/procurement/orders')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'FEATURE_EXPIRED');

        // 10 & 11. Subscription utama aktif, tetapi Functional + Capacity Add-on expired ketika pemakaian > kuota paket
        [$t2, $owner2] = $this->createTenantWithOwner('STARTER', 20);
        Sanctum::actingAs($owner2, ['*']);

        DB::table('warehouses')->insert([
            ['tenant_id' => $t2, 'warehouse_code' => 'W1', 'name' => 'W1', 'warehouse_type' => 'storage', 'is_default' => true, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
            ['tenant_id' => $t2, 'warehouse_code' => 'W2', 'name' => 'W2', 'warehouse_type' => 'storage', 'is_default' => false, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $addWh = AddonProduct::where('addon_code', 'ADD-WH')->firstOrFail();
        $capWh = AddonProduct::where('addon_code', 'CAP-WH')->firstOrFail();

        TenantAddon::create([
            'tenant_id' => $t2,
            'addon_product_id' => $addWh->id,
            'quantity' => 1,
            'status' => TenantAddon::STATUS_ACTIVE,
            'expires_at' => now()->subMinute(),
        ]);
        TenantAddon::create([
            'tenant_id' => $t2,
            'addon_product_id' => $capWh->id,
            'quantity' => 1,
            'status' => TenantAddon::STATUS_ACTIVE,
            'expires_at' => now()->subMinute(),
        ]);

        Artisan::call('saas:process-expirations');

        // Add-on expired tidak aktif lagi, tetapi 2 gudang historis tetap ada dan dapat dibaca
        $this->assertFalse($this->entitlements->hasFeature($t2, 'inventory.multi_warehouse'));
        $this->assertSame(1, $this->entitlements->getQuota($t2, 'max_warehouses'));
        $this->assertSame(2, DB::table('warehouses')->where('tenant_id', $t2)->count());
        $this->getJson('/api/v2/inventory/warehouses')->assertStatus(200);
        $this->getJson('/api/v2/inventory/transfers')->assertStatus(403)->assertJsonPath('error_code', 'FEATURE_EXPIRED');
    }

    public function test_price_change_preserves_old_invoice_and_unsellable_addon_stays_active_for_existing_owner(): void
    {
        [$tenantId, $owner] = $this->createTenantWithOwner('STARTER', 20);
        Sanctum::actingAs($owner, ['*']);

        $addWh = AddonProduct::where('addon_code', 'ADD-WH')->firstOrFail();
        $inv = $this->billing->createAddonPurchaseInvoice($tenantId, [['addon_code' => 'ADD-WH', 'quantity' => 1]], 'payment_gateway');
        $oldAmount = (float) $inv->amount;

        // 14. Ubah harga & set is_sellable = false setelah invoice lama terbit
        $addWh->update(['price_monthly' => 500000, 'is_sellable' => false]);

        $reloadedInv = DB::table('saas_invoices')->where('id', $inv->id)->first();
        $this->assertEquals($oldAmount, (float) $reloadedInv->amount);

        // Tenant yang sudah melunasi tetap menikmati haknya hingga expires_at meski is_sellable = false
        $this->billing->markInvoicePaidAndActivate($inv->id, null, 'GW-OLD');
        $this->assertTrue($this->entitlements->hasFeature($tenantId, 'inventory.multi_warehouse'));
    }
}
