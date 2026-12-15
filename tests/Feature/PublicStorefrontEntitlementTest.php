<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Omnichannel\Domain\Models\OnlineStore;
use App\Modules\SaaS\Domain\Models\AddonProduct;
use App\Modules\SaaS\Domain\Models\Feature;
use App\Modules\SaaS\Domain\Models\SubscriptionPlan;
use App\Modules\SaaS\Domain\Models\TenantAddon;
use App\Modules\SaaS\Domain\Models\TenantEntitlementOverride;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PublicStorefrontEntitlementTest extends TestCase
{
    use DatabaseTransactions;

    private function setupTenantWithStore(string $planCode = 'STARTER', string $subStatus = 'active', int $daysRemaining = 20): array
    {
        $slug = 'sf-' . Str::lower(Str::random(8));
        $tenantId = (int) DB::table('tenants')->insertGetId([
            'name' => 'Store ' . $slug,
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
            'status' => $subStatus,
            'start_date' => now()->subDay(),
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

        $branchId = (int) DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'BR-1',
            'name' => 'Cabang Utama',
            'branch_type' => 'store',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $warehouseId = (int) DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'warehouse_code' => 'WH-1',
            'name' => 'Gudang Online',
            'warehouse_type' => 'storage',
            'is_default' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('tenant_settings')->insert([
            'tenant_id' => $tenantId,
            'setting_key' => 'omnichannel_settings',
            'setting_value' => json_encode([
                'default_warehouse_id' => $warehouseId,
                'pickup_in_store_enabled' => true,
                'delivery_enabled' => true,
                'min_order_amount' => 0,
                'reservation_ttl_minutes' => 60,
            ]),
            'setting_type' => 'json',
            'is_encrypted' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $store = OnlineStore::create([
            'tenant_id' => $tenantId,
            'name' => 'Toko ' . $slug,
            'slug' => $slug,
            'is_published' => true,
        ]);

        $unitId = (int) (DB::table('units')->where('tenant_id', $tenantId)->value('id') ?? DB::table('units')->insertGetId([
            'tenant_id' => $tenantId,
            'unit_name' => 'Pieces',
            'unit_symbol' => 'PCS',
            'decimal_places' => 0,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]));

        $catId = (int) DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Minuman',
            'slug' => 'minuman-' . Str::lower(Str::random(5)),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $productId = (int) DB::table('products')->insertGetId([
            'tenant_id' => $tenantId,
            'product_category_id' => $catId,
            'product_code' => 'PRD-1',
            'product_name' => 'Kopi Susu',
            'slug' => 'kopi-susu-' . Str::lower(Str::random(5)),
            'product_type' => 'goods',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $variantId = (int) DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenantId,
            'product_id' => $productId,
            'sku' => 'SKU-' . Str::upper(Str::random(6)),
            'variant_name' => 'Regular',
            'base_unit_id' => $unitId,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $priceListId = (int) DB::table('price_lists')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => 'PL-RETAIL',
            'name' => 'Retail',
            'currency' => 'IDR',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('price_list_items')->insert([
            'tenant_id' => $tenantId,
            'price_list_id' => $priceListId,
            'product_variant_id' => $variantId,
            'unit_id' => $unitId,
            'min_quantity' => 1,
            'unit_price' => 20000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('inventory_balances')->insert([
            'tenant_id' => $tenantId,
            'warehouse_id' => $warehouseId,
            'product_variant_id' => $variantId,
            'on_hand_qty' => 20,
            'reserved_qty' => 0,
            'available_qty' => 20,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$tenantId, $owner, $store, $variantId];
    }

    public function test_public_storefront_allowed_for_business_enterprise_and_add_ecom(): void
    {
        // 2. Tenant BUSINESS dapat membuka storefront
        [, , $bizStore] = $this->setupTenantWithStore('BUSINESS');
        $resBiz = $this->getJson("/api/v2/omnichannel/public/store/{$bizStore->slug}")
            ->assertStatus(200);
        $this->assertStringContainsString('no-store', (string) $resBiz->headers->get('Cache-Control'));

        // 1. Tenant STARTER dengan ADD-ECOM aktif dapat membuka storefront & checkout
        [$tenantId, , $starterStore, $variantId] = $this->setupTenantWithStore('STARTER');
        $addEcom = AddonProduct::where('addon_code', 'ADD-ECOM')->firstOrFail();
        TenantAddon::create([
            'tenant_id' => $tenantId,
            'addon_product_id' => $addEcom->id,
            'quantity' => 1,
            'status' => TenantAddon::STATUS_ACTIVE,
            'expires_at' => now()->addDays(15),
        ]);

        $this->getJson("/api/v2/omnichannel/public/store/{$starterStore->slug}")->assertStatus(200);

        $this->postJson("/api/v2/omnichannel/public/store/{$starterStore->slug}/checkout", [
            'customer_name' => 'Pembeli Publik',
            'customer_phone' => '081234567890',
            'delivery_method' => 'pickup',
            'payment_method' => 'cod_pickup',
            'items' => [['product_variant_id' => $variantId, 'quantity' => 2]],
        ])->assertStatus(201);

        $this->assertSame(1, DB::table('sales_orders')->where('tenant_id', $tenantId)->count());
    }

    public function test_public_storefront_and_checkout_blocked_when_entitlement_missing_expired_suspended_or_revoked(): void
    {
        // 3, 8, 9. Tenant STARTER tanpa entitlement -> 404 ERR_STOREFRONT_UNAVAILABLE & tidak buat pesanan
        [$starterTenantId, , $starterStore, $variantId] = $this->setupTenantWithStore('STARTER');
        $this->getJson("/api/v2/omnichannel/public/store/{$starterStore->slug}")
            ->assertStatus(404)
            ->assertJsonPath('error_code', 'ERR_STOREFRONT_UNAVAILABLE');

        $this->postJson("/api/v2/omnichannel/public/store/{$starterStore->slug}/checkout", [
            'customer_name' => 'Blocked Buyer',
            'customer_phone' => '081234567891',
            'delivery_method' => 'pickup',
            'payment_method' => 'cod_pickup',
            'items' => [['product_variant_id' => $variantId, 'quantity' => 1]],
        ])->assertStatus(404)->assertJsonPath('error_code', 'ERR_STOREFRONT_UNAVAILABLE');

        $this->assertSame(0, DB::table('sales_orders')->where('tenant_id', $starterTenantId)->count());

        // 4. ADD-ECOM expired -> diblokir
        $addEcom = AddonProduct::where('addon_code', 'ADD-ECOM')->firstOrFail();
        $ta = TenantAddon::create([
            'tenant_id' => $starterTenantId,
            'addon_product_id' => $addEcom->id,
            'quantity' => 1,
            'status' => TenantAddon::STATUS_EXPIRED,
            'expires_at' => now()->subDay(),
        ]);
        $this->getJson("/api/v2/omnichannel/public/store/{$starterStore->slug}")
            ->assertStatus(404)
            ->assertJsonPath('error_code', 'ERR_STOREFRONT_UNAVAILABLE');

        // 12. Re-aktivasi ADD-ECOM -> langsung berfungsi kembali tanpa konfigurasi ulang
        $ta->update(['status' => TenantAddon::STATUS_ACTIVE, 'expires_at' => now()->addDays(10)]);
        $this->getJson("/api/v2/omnichannel/public/store/{$starterStore->slug}")->assertStatus(200);

        // 5. Subscription suspended -> diblokir
        [, , $suspStore] = $this->setupTenantWithStore('BUSINESS', 'suspended', -10);
        $this->getJson("/api/v2/omnichannel/public/store/{$suspStore->slug}")
            ->assertStatus(404)
            ->assertJsonPath('error_code', 'ERR_STOREFRONT_UNAVAILABLE');

        // 6 & 7. feature_revoke memblokir & feature_grant mengizinkan
        [$bizId, , $bizStore] = $this->setupTenantWithStore('BUSINESS');
        $feature = Feature::where('feature_key', 'omnichannel.online_store')->firstOrFail();
        TenantEntitlementOverride::create([
            'tenant_id' => $bizId,
            'override_type' => TenantEntitlementOverride::TYPE_FEATURE_REVOKE,
            'target_key' => 'omnichannel.online_store',
            'feature_id' => $feature->id,
            'reason' => 'Suspend webstore',
            'is_active' => true,
        ]);
        $this->getJson("/api/v2/omnichannel/public/store/{$bizStore->slug}")
            ->assertStatus(404)
            ->assertJsonPath('error_code', 'ERR_STOREFRONT_UNAVAILABLE');

        TenantEntitlementOverride::create([
            'tenant_id' => $starterTenantId,
            'override_type' => TenantEntitlementOverride::TYPE_FEATURE_GRANT,
            'target_key' => 'omnichannel.online_store',
            'feature_id' => $feature->id,
            'reason' => 'VIP webstore grant',
            'is_active' => true,
        ]);
        $this->getJson("/api/v2/omnichannel/public/store/{$starterStore->slug}")->assertStatus(200);
    }

    public function test_existing_orders_remain_intact_and_manageable_after_entitlement_expires(): void
    {
        [$tenantId, $owner, $store, $variantId] = $this->setupTenantWithStore('BUSINESS');

        // Buat pesanan saat entitlement aktif
        $this->postJson("/api/v2/omnichannel/public/store/{$store->slug}/checkout", [
            'customer_name' => 'Pelanggan Lama',
            'customer_phone' => '081234567892',
            'delivery_method' => 'pickup',
            'payment_method' => 'cod_pickup',
            'items' => [['product_variant_id' => $variantId, 'quantity' => 1]],
        ])->assertStatus(201);

        $this->assertSame(1, DB::table('sales_orders')->where('tenant_id', $tenantId)->count());

        // Cabut online_store via revoke override -> storefront publik tertutup, pesanan lama tetap tersimpan
        $onlineFeature = Feature::where('feature_key', 'omnichannel.online_store')->firstOrFail();
        TenantEntitlementOverride::create([
            'tenant_id' => $tenantId,
            'override_type' => TenantEntitlementOverride::TYPE_FEATURE_REVOKE,
            'target_key' => 'omnichannel.online_store',
            'feature_id' => $onlineFeature->id,
            'reason' => 'Tutup storefront sementara',
            'is_active' => true,
        ]);

        $this->getJson("/api/v2/omnichannel/public/store/{$store->slug}")
            ->assertStatus(404)
            ->assertJsonPath('error_code', 'ERR_STOREFRONT_UNAVAILABLE');

        // 10 & 11. Pesanan lama tetap ada dan masih dapat dilihat admin tenant
        $this->assertSame(1, DB::table('sales_orders')->where('tenant_id', $tenantId)->count());
        Sanctum::actingAs($owner, ['*']);
        $ordersRes = $this->getJson('/api/v2/omnichannel/orders')->assertStatus(200);
        $this->assertSame(1, $ordersRes->json('data.total') ?? count($ordersRes->json('data.data') ?? $ordersRes->json('data')));
    }
}
