<?php

namespace Tests\Feature;

use App\Modules\Omnichannel\Application\Services\OmnichannelOrderService;
use App\Modules\Omnichannel\Domain\Models\ShippingProvider;
use App\Modules\Omnichannel\Domain\Models\ShippingRate;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase2BatchAStorefrontTest extends TestCase
{
    use DatabaseTransactions;

    private function createStorefrontFixture(string $suffix, array $settingsOverrides = []): array
    {
        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko BatchA {$suffix}",
            'slug' => "toko-ba-{$suffix}",
            'email' => "ba-{$suffix}@salampos.test",
            'phone' => '081299998888',
            'business_code' => 'SLM-BA-' . strtoupper(Str::random(5)),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branchId = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'BR-' . strtoupper($suffix),
            'name' => "Cabang {$suffix}",
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $warehouseId = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'warehouse_code' => 'WH-' . strtoupper($suffix),
            'name' => "Gudang {$suffix}",
            'is_default' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $unitId = DB::table('units')->insertGetId([
            'tenant_id' => $tenantId,
            'unit_name' => 'Pcs',
            'unit_symbol' => 'Pcs',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (['omnichannel.online_store', 'omnichannel.order_queue', 'store.templates'] as $fk) {
            $fid = DB::table('features')->where('feature_key', $fk)->value('id');
            if ($fid) {
                DB::table('tenant_entitlement_overrides')->updateOrInsert(
                    ['tenant_id' => $tenantId, 'feature_id' => $fid, 'target_key' => $fk],
                    ['override_type' => 'feature_grant', 'reason' => 'Phase 2 Batch A Test', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]
                );
            }
        }

        $settings = array_merge([
            'default_branch_id' => $branchId,
            'default_warehouse_id' => $warehouseId,
            'pickup_in_store_enabled' => true,
            'delivery_enabled' => true,
            'min_order_amount' => 0,
            'reservation_ttl_minutes' => 30,
            'bank_transfer_enabled' => true,
            'qris_enabled' => true,
        ], $settingsOverrides);

        DB::table('tenant_settings')->updateOrInsert(
            ['tenant_id' => $tenantId, 'setting_key' => 'omnichannel_settings'],
            ['setting_value' => json_encode($settings), 'created_at' => now(), 'updated_at' => now()]
        );

        $slug = 'store-ba-' . strtolower($suffix);
        DB::table('online_stores')->insert([
            'tenant_id' => $tenantId,
            'slug' => $slug,
            'name' => "Storefront {$suffix}",
            'template_key' => 'default',
            'template_version' => '1.0.0',
            'is_published' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $categoryId = DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Umum',
            'slug' => 'umum-' . strtolower($suffix),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $priceListId = DB::table('price_lists')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => 'PL-' . strtoupper(Str::random(5)),
            'name' => 'Default',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Valid priced product
        $prodValidId = DB::table('products')->insertGetId([
            'tenant_id' => $tenantId,
            'product_category_id' => $categoryId,
            'product_code' => 'PRD-V-' . strtoupper($suffix),
            'product_name' => 'Produk Valid',
            'slug' => 'prd-v-' . strtolower($suffix),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $variantValidId = DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenantId,
            'product_id' => $prodValidId,
            'sku' => 'SKU-V-' . strtoupper($suffix),
            'variant_name' => 'Regular',
            'base_unit_id' => $unitId,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('price_list_items')->insert([
            'tenant_id' => $tenantId,
            'price_list_id' => $priceListId,
            'product_variant_id' => $variantValidId,
            'unit_id' => $unitId,
            'unit_price' => 25000,
            'min_quantity' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('inventory_balances')->insert([
            'tenant_id' => $tenantId,
            'warehouse_id' => $warehouseId,
            'product_variant_id' => $variantValidId,
            'on_hand_qty' => 20,
            'reserved_qty' => 0,
            'available_qty' => 20,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Zero-price product
        $prodZeroId = DB::table('products')->insertGetId([
            'tenant_id' => $tenantId,
            'product_category_id' => $categoryId,
            'product_code' => 'PRD-Z-' . strtoupper($suffix),
            'product_name' => 'Produk Harga Nol',
            'slug' => 'prd-z-' . strtolower($suffix),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $variantZeroId = DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenantId,
            'product_id' => $prodZeroId,
            'sku' => 'SKU-Z-' . strtoupper($suffix),
            'variant_name' => 'Regular',
            'base_unit_id' => $unitId,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('price_list_items')->insert([
            'tenant_id' => $tenantId,
            'price_list_id' => $priceListId,
            'product_variant_id' => $variantZeroId,
            'unit_id' => $unitId,
            'unit_price' => 0,
            'min_quantity' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('inventory_balances')->insert([
            'tenant_id' => $tenantId,
            'warehouse_id' => $warehouseId,
            'product_variant_id' => $variantZeroId,
            'on_hand_qty' => 20,
            'reserved_qty' => 0,
            'available_qty' => 20,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Unpriced product (no price_list_items)
        $prodUnpricedId = DB::table('products')->insertGetId([
            'tenant_id' => $tenantId,
            'product_category_id' => $categoryId,
            'product_code' => 'PRD-U-' . strtoupper($suffix),
            'product_name' => 'Produk Tanpa Harga',
            'slug' => 'prd-u-' . strtolower($suffix),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $variantUnpricedId = DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenantId,
            'product_id' => $prodUnpricedId,
            'sku' => 'SKU-U-' . strtoupper($suffix),
            'variant_name' => 'Regular',
            'base_unit_id' => $unitId,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('inventory_balances')->insert([
            'tenant_id' => $tenantId,
            'warehouse_id' => $warehouseId,
            'product_variant_id' => $variantUnpricedId,
            'on_hand_qty' => 20,
            'reserved_qty' => 0,
            'available_qty' => 20,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'warehouse_id' => $warehouseId,
            'slug' => $slug,
            'variant_valid_id' => $variantValidId,
            'variant_zero_id' => $variantZeroId,
            'variant_unpriced_id' => $variantUnpricedId,
        ];
    }

    public function test_zero_price_and_unpriced_products_are_excluded_from_show_and_rejected_at_checkout(): void
    {
        $f = $this->createStorefrontFixture(strtolower(Str::random(6)));

        $showRes = $this->getJson("/api/v2/omnichannel/public/store/{$f['slug']}");
        $showRes->assertStatus(200);
        $productIds = collect($showRes->json('data.products'))->pluck('product_variant_id')->all();
        $this->assertContains($f['variant_valid_id'], $productIds);
        $this->assertNotContains($f['variant_zero_id'], $productIds);
        $this->assertNotContains($f['variant_unpriced_id'], $productIds);

        // Zero price checkout rejected 422
        $zeroRes = $this->postJson("/api/v2/omnichannel/public/store/{$f['slug']}/checkout", [
            'customer_name' => 'Budi',
            'customer_phone' => '081234567890',
            'delivery_method' => 'pickup',
            'payment_method' => 'transfer',
            'items' => [['product_variant_id' => $f['variant_zero_id'], 'quantity' => 1]],
        ]);
        $zeroRes->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_PRODUCT_PRICE_UNAVAILABLE');

        // Unpriced checkout rejected 422
        $unpricedRes = $this->postJson("/api/v2/omnichannel/public/store/{$f['slug']}/checkout", [
            'customer_name' => 'Budi',
            'customer_phone' => '081234567890',
            'delivery_method' => 'pickup',
            'payment_method' => 'transfer',
            'items' => [['product_variant_id' => $f['variant_unpriced_id'], 'quantity' => 1]],
        ]);
        $unpricedRes->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_PRODUCT_PRICE_UNAVAILABLE');
    }

    public function test_delivery_method_is_persisted_and_disabled_payment_methods_are_rejected(): void
    {
        $f = $this->createStorefrontFixture(strtolower(Str::random(6)), [
            'bank_transfer_enabled' => false,
            'qris_enabled' => false,
        ]);

        // Transfer rejected when bank_transfer_enabled = false
        $transferRes = $this->postJson("/api/v2/omnichannel/public/store/{$f['slug']}/checkout", [
            'customer_name' => 'Siti',
            'customer_phone' => '081234567891',
            'delivery_method' => 'pickup',
            'payment_method' => 'transfer',
            'items' => [['product_variant_id' => $f['variant_valid_id'], 'quantity' => 1]],
        ]);
        $transferRes->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_PAYMENT_METHOD_DISABLED');

        // QRIS rejected when qris_enabled = false
        $qrisRes = $this->postJson("/api/v2/omnichannel/public/store/{$f['slug']}/checkout", [
            'customer_name' => 'Siti',
            'customer_phone' => '081234567891',
            'delivery_method' => 'pickup',
            'payment_method' => 'qris',
            'items' => [['product_variant_id' => $f['variant_valid_id'], 'quantity' => 1]],
        ]);
        $qrisRes->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_PAYMENT_METHOD_DISABLED');

        // Active method (cod_pickup) succeeds and persists delivery_method = pickup
        $pickupRes = $this->postJson("/api/v2/omnichannel/public/store/{$f['slug']}/checkout", [
            'customer_name' => 'Siti',
            'customer_phone' => '081234567891',
            'delivery_method' => 'pickup',
            'payment_method' => 'cod_pickup',
            'items' => [['product_variant_id' => $f['variant_valid_id'], 'quantity' => 1]],
        ]);
        $pickupRes->assertStatus(201)
            ->assertJsonPath('data.order.delivery_method', 'pickup');

        $orderNumber = $pickupRes->json('data.order.order_number');
        $this->assertEquals('pickup', DB::table('sales_orders')->where('order_number', $orderNumber)->value('delivery_method'));

        // Fallback delivery without configured shipping_rates succeeds with shipping_cost = 0
        $deliveryFallbackRes = $this->postJson("/api/v2/omnichannel/public/store/{$f['slug']}/checkout", [
            'customer_name' => 'Siti Delivery',
            'customer_phone' => '081234567892',
            'delivery_method' => 'delivery',
            'shipping_address' => 'Jl. Merdeka No. 10',
            'shipping_city' => 'Kediri',
            'shipping_cost' => 999999, // Manipulasi frontend harus diabaikan
            'payment_method' => 'whatsapp',
            'items' => [['product_variant_id' => $f['variant_valid_id'], 'quantity' => 1]],
        ]);
        $deliveryFallbackRes->assertStatus(201)
            ->assertJsonPath('data.order.delivery_method', 'delivery');
        $this->assertEquals(0.0, (float) $deliveryFallbackRes->json('data.order.shipping_cost'));
        $this->assertEquals(25000.0, (float) $deliveryFallbackRes->json('data.order.grand_total'));
    }

    public function test_shipping_rates_calculation_tenant_isolation_and_confirm_order_forwarding(): void
    {
        $f = $this->createStorefrontFixture(strtolower(Str::random(6)));
        $other = $this->createStorefrontFixture(strtolower(Str::random(6)));

        $provider = ShippingProvider::withoutGlobalScopes()->create([
            'tenant_id' => $f['tenant_id'],
            'code' => 'JNE',
            'name' => 'JNE Express',
            'service_type' => 'standard',
            'is_active' => true,
        ]);
        $activeRate = ShippingRate::withoutGlobalScopes()->create([
            'tenant_id' => $f['tenant_id'],
            'shipping_provider_id' => $provider->id,
            'destination_city' => 'Surabaya',
            'rate_type' => 'flat',
            'base_rate' => 12000,
            'per_kg_rate' => 0,
            'estimated_delivery_days' => '2-3 hari',
            'is_active' => true,
        ]);
        $inactiveRate = ShippingRate::withoutGlobalScopes()->create([
            'tenant_id' => $f['tenant_id'],
            'shipping_provider_id' => $provider->id,
            'destination_city' => 'Jakarta',
            'rate_type' => 'flat',
            'base_rate' => 20000,
            'per_kg_rate' => 0,
            'is_active' => false,
        ]);

        $otherProvider = ShippingProvider::withoutGlobalScopes()->create([
            'tenant_id' => $other['tenant_id'],
            'code' => 'TIKI',
            'name' => 'TIKI',
            'service_type' => 'express',
            'is_active' => true,
        ]);
        $otherRate = ShippingRate::withoutGlobalScopes()->create([
            'tenant_id' => $other['tenant_id'],
            'shipping_provider_id' => $otherProvider->id,
            'rate_type' => 'flat',
            'base_rate' => 5000,
            'is_active' => true,
        ]);

        // show() returns only tenant's active shipping options
        $showRes = $this->getJson("/api/v2/omnichannel/public/store/{$f['slug']}");
        $showRes->assertStatus(200);
        $options = $showRes->json('data.settings.shipping_options');
        $this->assertCount(1, $options);
        $this->assertEquals($activeRate->id, $options[0]['id']);
        $this->assertEquals(12000, $options[0]['shipping_cost']);

        // Pickup forces shipping_cost = 0 even if shipping_rate_id is sent
        $pickupRes = $this->postJson("/api/v2/omnichannel/public/store/{$f['slug']}/checkout", [
            'customer_name' => 'Andi',
            'customer_phone' => '081234567893',
            'delivery_method' => 'pickup',
            'shipping_rate_id' => $activeRate->id,
            'payment_method' => 'transfer',
            'items' => [['product_variant_id' => $f['variant_valid_id'], 'quantity' => 1]],
        ]);
        $pickupRes->assertStatus(201);
        $this->assertEquals(0.0, (float) $pickupRes->json('data.order.shipping_cost'));
        $this->assertEquals(25000.0, (float) $pickupRes->json('data.order.grand_total'));

        // Delivery rejects other tenant's rate and inactive rate
        $this->postJson("/api/v2/omnichannel/public/store/{$f['slug']}/checkout", [
            'customer_name' => 'Andi',
            'customer_phone' => '081234567893',
            'delivery_method' => 'delivery',
            'shipping_address' => 'Jl. Ahmad Yani 5',
            'shipping_rate_id' => $otherRate->id,
            'payment_method' => 'transfer',
            'items' => [['product_variant_id' => $f['variant_valid_id'], 'quantity' => 1]],
        ])->assertStatus(422)->assertJsonPath('error_code', 'ERR_INVALID_SHIPPING_RATE');

        $this->postJson("/api/v2/omnichannel/public/store/{$f['slug']}/checkout", [
            'customer_name' => 'Andi',
            'customer_phone' => '081234567893',
            'delivery_method' => 'delivery',
            'shipping_address' => 'Jl. Ahmad Yani 5',
            'shipping_rate_id' => $inactiveRate->id,
            'payment_method' => 'transfer',
            'items' => [['product_variant_id' => $f['variant_valid_id'], 'quantity' => 1]],
        ])->assertStatus(422)->assertJsonPath('error_code', 'ERR_INVALID_SHIPPING_RATE');

        // Delivery with valid active rate computes shipping_cost = 12000 on server (ignoring client shipping_cost)
        $deliveryRes = $this->postJson("/api/v2/omnichannel/public/store/{$f['slug']}/checkout", [
            'customer_name' => 'Andi',
            'customer_phone' => '081234567893',
            'delivery_method' => 'delivery',
            'shipping_address' => 'Jl. Ahmad Yani 5',
            'shipping_city' => 'Surabaya',
            'shipping_rate_id' => $activeRate->id,
            'shipping_cost' => 1, // Manipulasi frontend harus diabaikan
            'payment_method' => 'transfer',
            'items' => [['product_variant_id' => $f['variant_valid_id'], 'quantity' => 2]],
        ]);
        $deliveryRes->assertStatus(201);
        $orderId = (int) $deliveryRes->json('data.order.id');
        $this->assertEquals(12000.0, (float) $deliveryRes->json('data.order.shipping_cost'));
        $this->assertEquals(62000.0, (float) $deliveryRes->json('data.order.grand_total')); // 2 * 25000 + 12000
        $this->assertEquals($activeRate->id, (int) $deliveryRes->json('data.order.shipping_rate_id'));
        $this->assertEquals($provider->id, (int) $deliveryRes->json('data.order.shipping_provider_id'));

        // Confirm order into Sale forwards shipping_cost and grand_total accurately
        $pmId = DB::table('payment_methods')->insertGetId([
            'tenant_id' => $f['tenant_id'],
            'code' => 'TRANSFER',
            'name' => 'Transfer Bank',
            'type' => 'bank_transfer',
            'is_cash' => false,
            'is_active' => true,
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $userId = (int) DB::table('users')->value('id');
        $confirmResult = app(OmnichannelOrderService::class)->confirmOrder(
            tenantId: $f['tenant_id'],
            orderId: $orderId,
            branchId: $f['branch_id'],
            warehouseId: $f['warehouse_id'],
            userId: $userId,
            paymentMethodId: $pmId
        );

        $sale = $confirmResult['sale'];
        $this->assertEquals(12000.0, (float) $sale->additional_charges_amount);
        $this->assertEquals(62000.0, (float) $sale->grand_total);
    }
}
