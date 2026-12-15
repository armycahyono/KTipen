<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use App\Modules\SaaS\Domain\Models\AddonProduct;
use App\Modules\SaaS\Domain\Models\Feature;
use App\Modules\SaaS\Domain\Models\SubscriptionPlan;
use Database\Seeders\AddonCatalogSeeder;
use Database\Seeders\FeatureCatalogSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CatalogReconciliationStage7A42Test extends TestCase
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
            'start_date' => now()->subDay(),
            'end_date' => now()->addDays(29),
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

        $branchId = (int) DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'BR-' . strtoupper($sfx),
            'name' => 'Cabang Utama',
            'branch_type' => 'store',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'tenantId' => $tenantId,
            'owner' => $owner,
            'branchId' => $branchId,
            'sfx' => $sfx,
        ];
    }

    public function test_whatsapp_receipt_reclassified_to_plan_and_enforced_for_enterprise_only(): void
    {
        $feature = Feature::where('feature_key', 'pos.whatsapp_receipt')->firstOrFail();
        $this->assertSame('plan', $feature->feature_type);
        $this->assertTrue((bool) $feature->is_active);

        $entitlements = app(TenantEntitlementService::class);
        $enterprise = $this->createTenant('ENTERPRISE');
        $business = $this->createTenant('BUSINESS');

        $this->assertTrue($entitlements->hasFeature($enterprise['tenantId'], 'pos.whatsapp_receipt'));
        $this->assertFalse($entitlements->hasFeature($business['tenantId'], 'pos.whatsapp_receipt'));

        // Paket BUSINESS ditolak (403 FEATURE_NOT_AVAILABLE) saat memanggil endpoint WhatsApp Receipt
        Sanctum::actingAs($business['owner']);
        $this->withHeader('X-Tenant-ID', (string) $business['tenantId'])
            ->postJson('/api/v2/pos/whatsapp/receipt', [
                'invoice_number' => 'INV-NON-EXISTENT',
                'phone_number' => '081234567890',
            ])
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'FEATURE_NOT_AVAILABLE');

        // Paket ENTERPRISE lolos middleware entitlement (mendapat 404 karena invoice dummy, bukan 403)
        Sanctum::actingAs($enterprise['owner']);
        $this->withHeader('X-Tenant-ID', (string) $enterprise['tenantId'])
            ->postJson('/api/v2/pos/whatsapp/receipt', [
                'invoice_number' => 'INV-NON-EXISTENT',
                'phone_number' => '081234567890',
            ])
            ->assertStatus(404);
    }

    public function test_add_mkt_is_unsellable_for_new_tenants_but_legacy_entitlement_remains_intact(): void
    {
        $addMkt = AddonProduct::where('addon_code', 'ADD-MKT')->firstOrFail();
        $this->assertFalse((bool) $addMkt->is_sellable);
        $this->assertTrue((bool) $addMkt->is_active);
        $this->assertSame('partial', $addMkt->metadata['implementation_status'] ?? null);

        // Tenant baru (BUSINESS) tidak dapat membeli ADD-MKT
        $business = $this->createTenant('BUSINESS');
        Sanctum::actingAs($business['owner']);
        $this->withHeader('X-Tenant-ID', (string) $business['tenantId'])
            ->postJson('/api/v2/saas/subscription-portal/addons/quote', [
                'addon_code' => 'ADD-MKT',
                'billing_cycle' => 'monthly',
            ])
            ->assertStatus(422);

        $this->withHeader('X-Tenant-ID', (string) $business['tenantId'])
            ->postJson('/api/v2/saas/invoices/addons', [
                'billing_cycle' => 'monthly',
                'items' => [['addon_code' => 'ADD-MKT', 'quantity' => 1]],
            ])
            ->assertStatus(422);

        // Tenant lama (STARTER) yang sudah memiliki ADD-MKT aktif tetap memperoleh omnichannel.marketplace_sync
        $legacy = $this->createTenant('STARTER');
        $addEcom = AddonProduct::where('addon_code', 'ADD-ECOM')->firstOrFail();
        foreach ([$addEcom, $addMkt] as $addon) {
            DB::table('tenant_addons')->insert([
                'tenant_id' => $legacy['tenantId'],
                'addon_product_id' => $addon->id,
                'quantity' => 1,
                'status' => 'active',
                'starts_at' => now()->subDays(5),
                'expires_at' => now()->addDays(25),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $entitlements = app(TenantEntitlementService::class);
        $this->assertTrue($entitlements->hasFeature($legacy['tenantId'], 'omnichannel.marketplace_sync'));

        Sanctum::actingAs($legacy['owner']);
        $this->withHeader('X-Tenant-ID', (string) $legacy['tenantId'])
            ->getJson('/api/v2/omnichannel/channels')
            ->assertStatus(200);
    }

    public function test_add_branch_opens_branch_pricing_only_while_cap_branch_expands_quota(): void
    {
        $addBranch = AddonProduct::where('addon_code', 'ADD-BRANCH')->firstOrFail();
        $this->assertSame('Branch Pricing', $addBranch->name);

        $capBranch = AddonProduct::where('addon_code', 'CAP-BRANCH')->firstOrFail();
        $starter = $this->createTenant('STARTER');
        $entitlements = app(TenantEntitlementService::class);

        $beforeQuota = $entitlements->getQuota($starter['tenantId'], 'max_branches');
        $this->assertFalse($entitlements->hasFeature($starter['tenantId'], 'catalog.branch_pricing'));

        // Aktifkan ADD-BRANCH -> hanya membuka catalog.branch_pricing, kuota cabang tetap
        DB::table('tenant_addons')->insert([
            'tenant_id' => $starter['tenantId'],
            'addon_product_id' => $addBranch->id,
            'quantity' => 1,
            'status' => 'active',
            'starts_at' => now()->subDay(),
            'expires_at' => now()->addDays(29),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertTrue($entitlements->hasFeature($starter['tenantId'], 'catalog.branch_pricing'));
        $this->assertSame($beforeQuota, $entitlements->getQuota($starter['tenantId'], 'max_branches'));

        // Aktifkan CAP-BRANCH (+2) -> kuota cabang bertambah independen
        DB::table('tenant_addons')->insert([
            'tenant_id' => $starter['tenantId'],
            'addon_product_id' => $capBranch->id,
            'quantity' => 2,
            'status' => 'active',
            'starts_at' => now()->subDay(),
            'expires_at' => now()->addDays(29),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame($beforeQuota + 2, $entitlements->getQuota($starter['tenantId'], 'max_branches'));
    }

    public function test_seeders_are_idempotent_and_cap_staff_metadata_is_updated(): void
    {
        $capStaff = AddonProduct::where('addon_code', 'CAP-STAFF')->firstOrFail();
        $this->assertTrue((bool) $capStaff->is_active);
        $this->assertSame('ready', $capStaff->metadata['implementation_status'] ?? null);

        // Simulasikan admin mengubah harga & status sellable ADD-BRANCH via Platform Console
        $addBranch = AddonProduct::where('addon_code', 'ADD-BRANCH')->firstOrFail();
        $addBranch->update([
            'price_monthly' => 99000,
            'is_sellable' => false,
        ]);

        // Jalankan ulang seeder -> tidak boleh menimpa harga/status produk yang dikelola admin
        app(FeatureCatalogSeeder::class)->run();
        app(AddonCatalogSeeder::class)->run();

        $reloaded = AddonProduct::where('addon_code', 'ADD-BRANCH')->firstOrFail();
        $this->assertSame(99000.0, (float) $reloaded->price_monthly);
        $this->assertFalse((bool) $reloaded->is_sellable);
    }
}
