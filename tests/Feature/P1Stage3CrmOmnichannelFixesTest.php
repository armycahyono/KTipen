<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Application\Services\PricingEngineService;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use App\Modules\CRM\Application\Services\CustomerMergeService;
use App\Modules\CRM\Application\Services\LoyaltyPointService;
use App\Modules\CRM\Domain\Models\Customer;
use App\Modules\CRM\Domain\Models\LoyaltyAccount;
use App\Modules\CRM\Domain\Models\LoyaltyTransaction;
use App\Modules\Omnichannel\Application\Services\CouponRedemptionService;
use App\Modules\Omnichannel\Domain\Models\OnlineStore;
use App\Modules\Omnichannel\Domain\Models\SalesChannel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class P1Stage3CrmOmnichannelFixesTest extends TestCase
{
    use DatabaseTransactions;

    private function seedTenant(string $suffix): array
    {
        $owner = User::factory()->create([
            'email' => "owner-crm3-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko CRM3 {$suffix}",
            'slug' => "toko-crm3-{$suffix}",
            'business_code' => 'C3-' . strtoupper($suffix),
            'email' => "toko-crm3-{$suffix}@example.test",
            'phone' => '081200000000',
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

        $enterprisePlanId = DB::table('subscription_plans')->where('code', 'ENTERPRISE')->value('id');
        if ($enterprisePlanId) {
            DB::table('tenant_subscriptions')->insert([
                'tenant_id' => $tenantId,
                'subscription_plan_id' => $enterprisePlanId,
                'billing_cycle' => 'monthly',
                'status' => 'active',
                'start_date' => now()->subDay(),
                'end_date' => now()->addDays(29),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $branchId = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => "Cabang CRM3 {$suffix}",
            'branch_code' => "BRC3-{$suffix}",
            'branch_type' => 'store',
            'status' => 'active',
            'is_main_branch' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $warehouseId = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'name' => "Gudang CRM3 {$suffix}",
            'warehouse_code' => "GDC3-{$suffix}",
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $categoryId = DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Umum',
            'slug' => "umum-c3-{$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $unitId = DB::table('units')->insertGetId([
            'tenant_id' => $tenantId,
            'unit_name' => 'Pieces',
            'unit_symbol' => 'PCS',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $product = Product::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'product_category_id' => $categoryId,
            'product_code' => "PRD-C3-{$suffix}",
            'product_name' => "Produk CRM3 {$suffix}",
            'slug' => "produk-c3-{$suffix}",
            'product_type' => 'goods',
            'is_active' => true,
        ]);

        $variant = ProductVariant::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'product_id' => $product->id,
            'variant_name' => "Varian CRM3 {$suffix}",
            'sku' => "VAR-C3-{$suffix}",
            'base_unit_id' => $unitId,
            'is_default' => true,
            'is_active' => true,
        ]);

        return [
            'tenant_id' => $tenantId,
            'owner' => $owner,
            'branch_id' => $branchId,
            'warehouse_id' => $warehouseId,
            'unit_id' => $unitId,
            'variant_id' => $variant->id,
        ];
    }

    public function test_crm_01_and_06_storefront_uses_pricing_engine_and_ignores_expired_fallback(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $f = $this->seedTenant($sfx);

        // Price list KEDALUWARSA (harga 5.000) -> harus diabaikan oleh fallback (CRM-06)
        $expiredListId = DB::table('price_lists')->insertGetId([
            'tenant_id' => $f['tenant_id'],
            'code' => "PL-EXP-{$sfx}",
            'name' => 'Harga Lama Expired',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('price_list_items')->insert([
            'tenant_id' => $f['tenant_id'],
            'price_list_id' => $expiredListId,
            'product_variant_id' => $f['variant_id'],
            'unit_id' => $f['unit_id'],
            'min_quantity' => 1,
            'unit_price' => 5000,
            'valid_from' => now()->subMonths(2),
            'valid_until' => now()->subDays(2),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $pricing = app(PricingEngineService::class);
        $resExpiredOnly = $pricing->resolvePrice($f['tenant_id'], $f['variant_id'], $f['unit_id'], 1.0);
        $this->assertEquals(0.0, $resExpiredOnly['unit_price'], 'Harga fallback yang sudah kedaluwarsa tidak boleh dipakai.');

        // Buat Sales Channel Online + Price List khusus Online Rp18.500 (CRM-01)
        $onlineChannel = SalesChannel::withoutGlobalScopes()->create([
            'tenant_id' => $f['tenant_id'],
            'code' => 'WEBSTORE',
            'name' => 'Toko Online Mandiri',
            'channel_type' => 'webstore',
            'is_active' => true,
        ]);

        $onlinePriceListId = DB::table('price_lists')->insertGetId([
            'tenant_id' => $f['tenant_id'],
            'code' => "PL-ONL-{$sfx}",
            'name' => 'Harga Khusus Online',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('price_list_items')->insert([
            'tenant_id' => $f['tenant_id'],
            'price_list_id' => $onlinePriceListId,
            'product_variant_id' => $f['variant_id'],
            'unit_id' => $f['unit_id'],
            'min_quantity' => 1,
            'unit_price' => 18500,
            'valid_from' => now()->subDay(),
            'valid_until' => now()->addMonth(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('price_list_assignments')->insert([
            'tenant_id' => $f['tenant_id'],
            'price_list_id' => $onlinePriceListId,
            'sales_channel_id' => $onlineChannel->id,
            'priority' => 10,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $slug = "toko-online-{$sfx}";
        OnlineStore::withoutGlobalScopes()->create([
            'tenant_id' => $f['tenant_id'],
            'name' => "Store {$sfx}",
            'slug' => $slug,
            'is_published' => true,
        ]);

        $res = $this->getJson("/api/v2/omnichannel/public/store/{$slug}")
            ->assertStatus(200);

        $products = collect($res->json('data.products'));
        $found = $products->firstWhere('product_variant_id', $f['variant_id']);
        $this->assertNotNull($found);
        $this->assertEquals(18500, (int) $found['price']);
    }

    public function test_crm_02_loyalty_earn_and_redeem_are_idempotent_per_sale(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $f = $this->seedTenant($sfx);
        $loyalty = app(LoyaltyPointService::class);

        $customer = Customer::withoutGlobalScopes()->create([
            'tenant_id' => $f['tenant_id'],
            'customer_code' => "CUS-L-{$sfx}",
            'name' => "Member {$sfx}",
            'is_active' => true,
        ]);

        // Earn 2x untuk sale_id yang sama -> hanya 1 transaksi & poin tidak ganda
        $tx1 = $loyalty->earnPoints($f['tenant_id'], $customer->id, 100000, 777001);
        $tx2 = $loyalty->earnPoints($f['tenant_id'], $customer->id, 100000, 777001);

        $this->assertNotNull($tx1);
        $this->assertEquals($tx1->id, $tx2->id);
        $this->assertEquals(
            1,
            LoyaltyTransaction::withoutGlobalScopes()
                ->where('tenant_id', $f['tenant_id'])
                ->where('source_type', 'Sale')
                ->where('source_id', 777001)
                ->where('transaction_type', 'earn')
                ->count()
        );

        $pointsAfterEarn = (float) LoyaltyAccount::withoutGlobalScopes()
            ->where('tenant_id', $f['tenant_id'])
            ->where('customer_id', $customer->id)
            ->value('current_points');

        // Redeem 2x untuk sale_id yang sama -> hanya terpotong 1x
        $r1 = $loyalty->redeemPoints($f['tenant_id'], $customer->id, 2, 777002);
        $r2 = $loyalty->redeemPoints($f['tenant_id'], $customer->id, 2, 777002);

        $this->assertEquals($r1['transaction_id'], $r2['transaction_id']);
        $pointsAfterRedeem = (float) LoyaltyAccount::withoutGlobalScopes()
            ->where('tenant_id', $f['tenant_id'])
            ->where('customer_id', $customer->id)
            ->value('current_points');
        $this->assertEquals($pointsAfterEarn - 2, $pointsAfterRedeem);
    }

    public function test_crm_03_customer_merge_moves_loyalty_history_even_when_zero_balance(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $f = $this->seedTenant($sfx);
        $loyalty = app(LoyaltyPointService::class);
        $mergeService = app(CustomerMergeService::class);

        $source = Customer::withoutGlobalScopes()->create([
            'tenant_id' => $f['tenant_id'],
            'customer_code' => "SRC-{$sfx}",
            'name' => "Sumber {$sfx}",
            'is_active' => true,
        ]);
        $target = Customer::withoutGlobalScopes()->create([
            'tenant_id' => $f['tenant_id'],
            'customer_code' => "TGT-{$sfx}",
            'name' => "Target {$sfx}",
            'is_active' => true,
        ]);

        // Source memperoleh poin lalu menukar semuanya hingga saldo = 0
        $txEarn = $loyalty->earnPoints($f['tenant_id'], $source->id, 100000, 888001);
        $loyalty->redeemPoints($f['tenant_id'], $source->id, (float) $txEarn->points, 888002);

        $srcBal = (float) LoyaltyAccount::withoutGlobalScopes()
            ->where('tenant_id', $f['tenant_id'])
            ->where('customer_id', $source->id)
            ->value('current_points');
        $this->assertEquals(0.0, $srcBal);

        // Merge source -> target: seluruh riwayat transaksi loyalty HARUS berpindah meski saldo = 0
        $mergeService->merge($f['tenant_id'], $source->id, $target->id, 'Uji CRM-03', $f['owner']->id);

        $this->assertEquals(
            0,
            LoyaltyTransaction::withoutGlobalScopes()->where('tenant_id', $f['tenant_id'])->where('customer_id', $source->id)->count()
        );
        $this->assertEquals(
            2,
            LoyaltyTransaction::withoutGlobalScopes()->where('tenant_id', $f['tenant_id'])->where('customer_id', $target->id)->count()
        );
    }

    public function test_crm_04_and_05_crm_no_tenant_1_fallback_and_atomic_coupon_limit(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $f = $this->seedTenant($sfx);

        // CRM-04: User tanpa tenant ke CRM endpoints -> 400
        $orphan = User::factory()->create([
            'email' => "orphan-crm-{$sfx}@example.test",
            'role' => 'admin',
            'status' => 'active',
        ]);
        $this->actingAs($orphan, 'sanctum')
            ->withoutHeaders(['X-Tenant-ID', 'X-Branch-ID'])
            ->getJson('/api/v2/crm/customers')
            ->assertStatus(400);

        // CRM-05: Kupon dengan batas total 1 hanya bisa dipakai 1x secara atomik
        $promoId = DB::table('promotions')->insertGetId([
            'tenant_id' => $f['tenant_id'],
            'name' => 'Promo Uji ' . $sfx,
            'promotion_type' => 'discount',
            'discount_type' => 'fixed_amount',
            'discount_value' => 5000,
            'start_at' => now()->subDay(),
            'end_at' => now()->addWeek(),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $couponCode = "SAVE-{$sfx}";
        DB::table('coupons')->insert([
            'tenant_id' => $f['tenant_id'],
            'promotion_id' => $promoId,
            'code' => $couponCode,
            'usage_limit_total' => 1,
            'usage_limit_per_customer' => 1,
            'current_usage_count' => 0,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $couponService = app(CouponRedemptionService::class);
        $first = $couponService->redeemAtomic($f['tenant_id'], $couponCode, 5000.0);
        $this->assertEquals(1, $first['current_usage_count']);

        $this->expectException(RuntimeException::class);
        $couponService->redeemAtomic($f['tenant_id'], $couponCode, 5000.0);
    }
}
