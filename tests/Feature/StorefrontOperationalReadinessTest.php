<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Omnichannel\Application\Services\OmnichannelOrderService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StorefrontOperationalReadinessTest extends TestCase
{
    use DatabaseTransactions;

    private function seedTenant(string $suffix, bool $withPaymentMethods = true): array
    {
        $owner = User::factory()->create([
            'email' => "owner-5c-{$suffix}@salampos.test",
            'role' => 'owner',
            'status' => 'active',
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko 5C {$suffix}",
            'slug' => "toko-5c-{$suffix}",
            'email' => "5c-{$suffix}@salampos.test",
            'phone' => '081244445555',
            'business_code' => 'SLM-5C-' . strtoupper($suffix),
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

        $branchId = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => "BR-{$suffix}",
            'name' => "Cabang {$suffix}",
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $warehouseId = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'warehouse_code' => "WH-{$suffix}",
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

        $pmTransferId = null;
        $pmInactiveId = null;
        if ($withPaymentMethods) {
            $pmTransferId = DB::table('payment_methods')->insertGetId([
                'tenant_id' => $tenantId,
                'name' => 'Transfer Bank',
                'code' => 'transfer',
                'is_cash' => false,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $pmInactiveId = DB::table('payment_methods')->insertGetId([
                'tenant_id' => $tenantId,
                'name' => 'Nonaktif',
                'code' => 'inactive_pm',
                'is_cash' => false,
                'is_active' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        foreach (['omnichannel.online_store', 'omnichannel.order_queue', 'store.templates'] as $fk) {
            $fid = DB::table('features')->where('feature_key', $fk)->value('id');
            if ($fid) {
                DB::table('tenant_entitlement_overrides')->updateOrInsert(
                    ['tenant_id' => $tenantId, 'feature_id' => $fid, 'target_key' => $fk],
                    ['override_type' => 'feature_grant', 'reason' => 'Test 5C', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]
                );
            }
        }

        DB::table('tenant_settings')->updateOrInsert(
            ['tenant_id' => $tenantId, 'setting_key' => 'omnichannel_settings'],
            ['setting_value' => json_encode([
                'default_branch_id' => $branchId,
                'default_warehouse_id' => $warehouseId,
                'cashier_handler_mode' => 'all_cashiers',
                'designated_user_ids' => [],
                'pickup_in_store_enabled' => true,
                'delivery_enabled' => true,
                'min_order_amount' => 0,
                'reservation_ttl_minutes' => 30,
            ]), 'created_at' => now(), 'updated_at' => now()]
        );

        $slug = "store-5c-{$suffix}";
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

        $catId = DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Umum',
            'slug' => "umum-{$suffix}",
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $priceListId = DB::table('price_lists')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Retail',
            'code' => 'RETAIL',
            'currency' => 'IDR',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $variants = [];
        for ($i = 1; $i <= 2; $i++) {
            $productId = DB::table('products')->insertGetId([
                'tenant_id' => $tenantId,
                'product_category_id' => $catId,
                'product_code' => "PRD-{$suffix}-{$i}",
                'product_name' => "Produk {$i} {$suffix}",
                'slug' => "prd-{$suffix}-{$i}",
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $vid = DB::table('product_variants')->insertGetId([
                'tenant_id' => $tenantId,
                'product_id' => $productId,
                'base_unit_id' => $unitId,
                'sku' => "SKU-{$suffix}-{$i}",
                'variant_name' => "Varian {$i}",
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('price_list_items')->insert([
                'tenant_id' => $tenantId,
                'price_list_id' => $priceListId,
                'product_variant_id' => $vid,
                'unit_id' => $unitId,
                'min_quantity' => 1,
                'unit_price' => 30000 * $i,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('inventory_balances')->insert([
                'tenant_id' => $tenantId,
                'warehouse_id' => $warehouseId,
                'product_variant_id' => $vid,
                'on_hand_qty' => 20,
                'available_qty' => 20,
                'reserved_qty' => 0,
                'updated_at' => now(),
            ]);

            $variants[] = $vid;
        }

        Cache::flush();

        return compact('tenantId', 'branchId', 'warehouseId', 'slug', 'variants', 'pmTransferId', 'pmInactiveId', 'owner');
    }

    public function test_op_high_01_expired_reservations_protect_pending_verification_and_release_atomically(): void
    {
        $ctx = $this->seedTenant('res' . strtolower(Str::random(4)));
        Storage::fake('local');

        // 1. Multi-item unpaid order -> expires & cancelled atomically
        $o1 = $this->postJson("/api/v2/omnichannel/public/store/{$ctx['slug']}/checkout", [
            'idempotency_key' => (string) Str::uuid(),
            'customer_name' => 'Pembeli Unpaid',
            'customer_phone' => '081211111111',
            'delivery_method' => 'pickup',
            'payment_method' => 'transfer',
            'items' => [
                ['product_variant_id' => $ctx['variants'][0], 'quantity' => 3],
                ['product_variant_id' => $ctx['variants'][1], 'quantity' => 2],
            ],
        ])->assertStatus(201);
        $order1Id = (int) $o1->json('data.order.id');

        // 2. Order with uploaded payment proof (pending_verification) -> MUST BE PROTECTED
        $o2 = $this->postJson("/api/v2/omnichannel/public/store/{$ctx['slug']}/checkout", [
            'idempotency_key' => (string) Str::uuid(),
            'customer_name' => 'Pembeli Verif',
            'customer_phone' => '081222222222',
            'delivery_method' => 'pickup',
            'payment_method' => 'transfer',
            'items' => [['product_variant_id' => $ctx['variants'][0], 'quantity' => 4]],
        ])->assertStatus(201);
        $order2Id = (int) $o2->json('data.order.id');
        $order2Num = $o2->json('data.order.order_number');

        $this->post("/api/v2/omnichannel/public/store/{$ctx['slug']}/orders/{$order2Num}/payment-proof", [
            'customer_phone' => '081222222222',
            'sender_name' => 'Pembeli Verif',
            'proof' => UploadedFile::fake()->image('p.jpg'),
        ], ['Accept' => 'application/json'])->assertStatus(200);

        // 3. Order with rejected proof (failed) -> eligible for TTL expiry
        $o3 = $this->postJson("/api/v2/omnichannel/public/store/{$ctx['slug']}/checkout", [
            'idempotency_key' => (string) Str::uuid(),
            'customer_name' => 'Pembeli Failed',
            'customer_phone' => '081233333333',
            'delivery_method' => 'pickup',
            'payment_method' => 'transfer',
            'items' => [['product_variant_id' => $ctx['variants'][1], 'quantity' => 5]],
        ])->assertStatus(201);
        $order3Id = (int) $o3->json('data.order.id');
        $order3Num = $o3->json('data.order.order_number');

        $up3 = $this->post("/api/v2/omnichannel/public/store/{$ctx['slug']}/orders/{$order3Num}/payment-proof", [
            'customer_phone' => '081233333333',
            'sender_name' => 'Pembeli Failed',
            'proof' => UploadedFile::fake()->image('p3.jpg'),
        ], ['Accept' => 'application/json'])->assertStatus(200);

        Sanctum::actingAs($ctx['owner'], ['role:owner']);
        $this->postJson("/api/v2/omnichannel/orders/{$order3Id}/payment-proofs/" . $up3->json('data.proof.id') . '/reject', [
            'rejection_reason' => 'Buram',
        ])->assertStatus(200);

        // Flush any pre-existing expired reservations in DB within this test transaction first
        Artisan::call('inventory:release-expired-reservations', ['--limit' => 500]);

        // Expire ALL reservations for orders 1, 2, 3
        DB::table('inventory_reservations')
            ->where('tenant_id', $ctx['tenantId'])
            ->whereIn('reference_id', [$order1Id, $order2Id, $order3Id])
            ->update(['expires_at' => now()->subMinutes(5)]);

        // Run command with --limit=1 first: order1 (2 items) MUST be released completely without splitting
        Artisan::call('inventory:release-expired-reservations', ['--limit' => 1]);

        $this->assertSame('cancelled', DB::table('sales_orders')->where('id', $order1Id)->value('status'));
        $this->assertSame(
            0,
            DB::table('inventory_reservations')->where('reference_id', $order1Id)->where('status', 'active')->count()
        );

        // Run command again to process remaining orders (order2 skipped, order3 cancelled)
        Artisan::call('inventory:release-expired-reservations', ['--limit' => 200]);

        // Order 2 (pending_verification) MUST still be pending with active reservation
        $this->assertSame('pending', DB::table('sales_orders')->where('id', $order2Id)->value('status'));
        $this->assertSame('pending_verification', DB::table('sales_orders')->where('id', $order2Id)->value('payment_status'));
        $this->assertSame(1, DB::table('inventory_reservations')->where('reference_id', $order2Id)->where('status', 'active')->count());

        // Order 3 (failed) MUST be cancelled & released
        $this->assertSame('cancelled', DB::table('sales_orders')->where('id', $order3Id)->value('status'));
        $this->assertSame(0, DB::table('inventory_reservations')->where('reference_id', $order3Id)->where('status', 'active')->count());

        // Re-running command must NOT double-restore stock
        $availV0 = (float) DB::table('inventory_balances')->where('tenant_id', $ctx['tenantId'])->where('product_variant_id', $ctx['variants'][0])->value('available_qty');
        $availV1 = (float) DB::table('inventory_balances')->where('tenant_id', $ctx['tenantId'])->where('product_variant_id', $ctx['variants'][1])->value('available_qty');
        $this->assertEquals(16.0, $availV0); // 20 - 4 (only order2 remains reserved)
        $this->assertEquals(20.0, $availV1); // order1 released, order3 released

        Artisan::call('inventory:release-expired-reservations', ['--limit' => 200]);
        $this->assertEquals(16.0, (float) DB::table('inventory_balances')->where('tenant_id', $ctx['tenantId'])->where('product_variant_id', $ctx['variants'][0])->value('available_qty'));
        $this->assertEquals(20.0, (float) DB::table('inventory_balances')->where('tenant_id', $ctx['tenantId'])->where('product_variant_id', $ctx['variants'][1])->value('available_qty'));
    }

    public function test_op_high_02_confirm_order_requires_valid_payment_and_creates_payment_allocation(): void
    {
        $noPmCtx = $this->seedTenant('nopm' . strtolower(Str::random(3)), withPaymentMethods: false);
        $oNoPm = $this->postJson("/api/v2/omnichannel/public/store/{$noPmCtx['slug']}/checkout", [
            'idempotency_key' => (string) Str::uuid(),
            'customer_name' => 'Tanpa PM',
            'customer_phone' => '081255551111',
            'delivery_method' => 'pickup',
            'payment_method' => 'transfer',
            'items' => [['product_variant_id' => $noPmCtx['variants'][0], 'quantity' => 1]],
        ])->assertStatus(201);
        $orderNoPmId = (int) $oNoPm->json('data.order.id');

        Sanctum::actingAs($noPmCtx['owner'], ['role:owner']);
        $this->postJson("/api/v2/omnichannel/orders/{$orderNoPmId}/confirm", [
            'warehouse_id' => $noPmCtx['warehouseId'],
            'branch_id' => $noPmCtx['branchId'],
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_PAYMENT_METHOD_REQUIRED');

        $this->assertSame(0, DB::table('sales')->where('tenant_id', $noPmCtx['tenantId'])->count());
        $this->assertSame('pending', DB::table('sales_orders')->where('id', $orderNoPmId)->value('status'));

        // Tenant with active & inactive PM
        $ctx = $this->seedTenant('pmok' . strtolower(Str::random(3)), withPaymentMethods: true);
        $o = $this->postJson("/api/v2/omnichannel/public/store/{$ctx['slug']}/checkout", [
            'idempotency_key' => (string) Str::uuid(),
            'customer_name' => 'Dengan PM',
            'customer_phone' => '081255552222',
            'delivery_method' => 'pickup',
            'payment_method' => 'transfer',
            'items' => [['product_variant_id' => $ctx['variants'][0], 'quantity' => 2]],
        ])->assertStatus(201);
        $orderId = (int) $o->json('data.order.id');

        Sanctum::actingAs($ctx['owner'], ['role:owner']);

        // Inactive PM -> 422
        $this->postJson("/api/v2/omnichannel/orders/{$orderId}/confirm", [
            'warehouse_id' => $ctx['warehouseId'],
            'branch_id' => $ctx['branchId'],
            'payment_method_id' => $ctx['pmInactiveId'],
        ])->assertStatus(422);

        // Confirm without explicit payment_method_id auto-resolves active PM -> creates Sale + Payment + PaymentAllocation + GL
        $this->postJson("/api/v2/omnichannel/orders/{$orderId}/confirm", [
            'warehouse_id' => $ctx['warehouseId'],
            'branch_id' => $ctx['branchId'],
        ])->assertStatus(200);

        $this->assertSame(1, DB::table('sales')->where('tenant_id', $ctx['tenantId'])->where('sales_order_id', $orderId)->count());
        $this->assertSame(1, DB::table('payments')->where('tenant_id', $ctx['tenantId'])->count());
        $this->assertSame(1, DB::table('payment_allocations')->where('tenant_id', $ctx['tenantId'])->count());
        $this->assertSame(1, DB::table('journal_entries')->where('tenant_id', $ctx['tenantId'])->count());
    }

    public function test_op_high_03_and_op_med_02_status_transition_graph_and_tenant_resolution(): void
    {
        $ctx = $this->seedTenant('st' . strtolower(Str::random(4)));
        $other = $this->seedTenant('ot' . strtolower(Str::random(4)));

        // Delivery order
        $delivRes = $this->postJson("/api/v2/omnichannel/public/store/{$ctx['slug']}/checkout", [
            'idempotency_key' => (string) Str::uuid(),
            'customer_name' => 'Pembeli Kirim',
            'customer_phone' => '081266661111',
            'delivery_method' => 'delivery',
            'shipping_address' => 'Jl. Merdeka 10',
            'shipping_city' => 'Bandung',
            'payment_method' => 'transfer',
            'items' => [['product_variant_id' => $ctx['variants'][0], 'quantity' => 1]],
        ])->assertStatus(201);
        $delivId = (int) $delivRes->json('data.order.id');

        // Pickup order
        $pickupRes = $this->postJson("/api/v2/omnichannel/public/store/{$ctx['slug']}/checkout", [
            'idempotency_key' => (string) Str::uuid(),
            'customer_name' => 'Pembeli Pickup',
            'customer_phone' => '081266662222',
            'delivery_method' => 'pickup',
            'payment_method' => 'transfer',
            'items' => [['product_variant_id' => $ctx['variants'][0], 'quantity' => 1]],
        ])->assertStatus(201);
        $pickupId = (int) $pickupRes->json('data.order.id');

        Sanctum::actingAs($ctx['owner'], ['role:owner']);

        // Pending -> processing rejected
        $this->postJson("/api/v2/omnichannel/orders/{$delivId}/status", ['status' => 'processing'])->assertStatus(422);

        // Confirm both orders
        $this->postJson("/api/v2/omnichannel/orders/{$delivId}/confirm", ['warehouse_id' => $ctx['warehouseId'], 'branch_id' => $ctx['branchId']])->assertStatus(200);
        $this->postJson("/api/v2/omnichannel/orders/{$pickupId}/confirm", ['warehouse_id' => $ctx['warehouseId'], 'branch_id' => $ctx['branchId']])->assertStatus(200);

        // Confirmed -> delivered directly rejected (must processing/shipped first)
        $this->postJson("/api/v2/omnichannel/orders/{$delivId}/status", ['status' => 'delivered'])->assertStatus(422);

        // Confirmed -> processing -> delivered rejected for DELIVERY order
        $this->postJson("/api/v2/omnichannel/orders/{$delivId}/status", ['status' => 'processing'])->assertStatus(200);
        $this->postJson("/api/v2/omnichannel/orders/{$delivId}/status", ['status' => 'delivered'])->assertStatus(422);

        // Delivery: processing -> shipped -> delivered
        $this->postJson("/api/v2/omnichannel/orders/{$delivId}/status", [
            'status' => 'shipped',
            'courier_name' => 'JNE',
            'tracking_number' => 'JNE-001',
        ])->assertStatus(200);
        $this->postJson("/api/v2/omnichannel/orders/{$delivId}/status", ['status' => 'delivered'])->assertStatus(200);

        // Delivered is final: delivered -> processing / shipped rejected
        $this->postJson("/api/v2/omnichannel/orders/{$delivId}/status", ['status' => 'processing'])->assertStatus(422);
        $this->postJson("/api/v2/omnichannel/orders/{$delivId}/status", ['status' => 'shipped', 'tracking_number' => 'JNE-002'])->assertStatus(422);

        // Pickup: confirmed -> processing -> delivered allowed
        $this->postJson("/api/v2/omnichannel/orders/{$pickupId}/status", ['status' => 'processing'])->assertStatus(200);
        $this->postJson("/api/v2/omnichannel/orders/{$pickupId}/status", ['status' => 'delivered'])->assertStatus(200);

        // Cross-tenant cancelOrder blocked
        Sanctum::actingAs($other['owner'], ['role:owner']);
        $this->postJson("/api/v2/omnichannel/orders/{$delivId}/cancel")->assertStatus(404);
    }
}
