<?php

namespace Tests\Feature;

use App\Modules\Omnichannel\Application\Services\OmnichannelOrderService;
use App\Modules\Omnichannel\Support\IndonesianPhoneNormalizer;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class StorefrontCheckoutHardeningTest extends TestCase
{
    use DatabaseTransactions;

    private function createIsolatedStorefront(string $suffix, float $stockQty = 20.0): array
    {
        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko Hardening {$suffix}",
            'slug' => "toko-hard-{$suffix}",
            'email' => "hard-{$suffix}@salampos.test",
            'phone' => '081211112222',
            'business_code' => 'SLM-HRD-' . strtoupper($suffix),
            'status' => 'active',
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

        foreach (['omnichannel.online_store', 'store.templates'] as $fk) {
            $fid = DB::table('features')->where('feature_key', $fk)->value('id');
            if ($fid) {
                DB::table('tenant_entitlement_overrides')->updateOrInsert(
                    ['tenant_id' => $tenantId, 'feature_id' => $fid, 'target_key' => $fk],
                    ['override_type' => 'feature_grant', 'reason' => 'Test hardening', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]
                );
            }
        }

        DB::table('tenant_settings')->updateOrInsert(
            ['tenant_id' => $tenantId, 'setting_key' => 'omnichannel_settings'],
            ['setting_value' => json_encode(['default_branch_id' => $branchId, 'default_warehouse_id' => $warehouseId, 'pickup_in_store_enabled' => true, 'delivery_enabled' => true, 'min_order_amount' => 0, 'reservation_ttl_minutes' => 30]), 'created_at' => now(), 'updated_at' => now()]
        );

        $slug = "store-hard-{$suffix}";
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
            'name' => "Kategori {$suffix}",
            'slug' => "kat-{$suffix}",
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $productId = DB::table('products')->insertGetId([
            'tenant_id' => $tenantId,
            'product_category_id' => $categoryId,
            'product_code' => "PRD-{$suffix}",
            'product_name' => "Produk Uji {$suffix}",
            'slug' => "produk-uji-{$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $variantId = DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenantId,
            'product_id' => $productId,
            'base_unit_id' => $unitId,
            'variant_name' => 'Regular',
            'sku' => "SKU-{$suffix}",
            'is_active' => true,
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

        DB::table('price_list_items')->insert([
            'tenant_id' => $tenantId,
            'price_list_id' => $priceListId,
            'product_variant_id' => $variantId,
            'unit_id' => $unitId,
            'min_quantity' => 1,
            'unit_price' => 25000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('inventory_balances')->insert([
            'tenant_id' => $tenantId,
            'warehouse_id' => $warehouseId,
            'product_variant_id' => $variantId,
            'on_hand_qty' => $stockQty,
            'available_qty' => $stockQty,
            'reserved_qty' => 0,
            'updated_at' => now(),
        ]);

        Cache::flush();

        return compact('tenantId', 'branchId', 'warehouseId', 'slug', 'variantId');
    }

    public function test_aud01_checkout_idempotency_replay_conflict_new_key_and_rollback(): void
    {
        $ctx = $this->createIsolatedStorefront('idem1', 10.0);
        $key1 = (string) Str::uuid();
        $payload = [
            'idempotency_key' => $key1,
            'customer_name' => 'Pembeli Idempotent',
            'customer_phone' => '+6281234567890',
            'delivery_method' => 'pickup',
            'payment_method' => 'transfer',
            'notes' => 'Ambil siang',
            'items' => [
                ['product_variant_id' => $ctx['variantId'], 'quantity' => 2],
            ],
        ];

        // 1. Checkout pertama -> 201 Created
        $res1 = $this->postJson("/api/v2/omnichannel/public/store/{$ctx['slug']}/checkout", $payload)
            ->assertStatus(201)
            ->assertJsonPath('data.idempotent_replay', false);
        $orderNumber1 = $res1->json('data.order.order_number');
        $orderId1 = $res1->json('data.order.id');

        $this->assertSame(1, DB::table('sales_orders')->where('tenant_id', $ctx['tenantId'])->count());
        $this->assertSame(1, DB::table('inventory_reservations')->where('tenant_id', $ctx['tenantId'])->count());
        $this->assertSame(1, DB::table('integration_outbox')->where('tenant_id', $ctx['tenantId'])->where('event_type', 'omnichannel.order.created')->count());

        // 2. Retry dengan idempotency_key & payload sama -> 200 Replay, nomor pesanan sama, tidak ada reservasi/outbox baru
        $res2 = $this->postJson("/api/v2/omnichannel/public/store/{$ctx['slug']}/checkout", $payload)
            ->assertStatus(200)
            ->assertJsonPath('data.idempotent_replay', true)
            ->assertJsonPath('data.order.order_number', $orderNumber1)
            ->assertJsonPath('data.order.id', $orderId1);

        $this->assertSame(1, DB::table('sales_orders')->where('tenant_id', $ctx['tenantId'])->count());
        $this->assertSame(1, DB::table('inventory_reservations')->where('tenant_id', $ctx['tenantId'])->count());
        $this->assertSame(1, DB::table('integration_outbox')->where('tenant_id', $ctx['tenantId'])->where('event_type', 'omnichannel.order.created')->count());

        // 3. Key sama tetapi payload berbeda (qty berubah) -> 409 Conflict
        $diffPayload = $payload;
        $diffPayload['items'][0]['quantity'] = 3;
        $this->postJson("/api/v2/omnichannel/public/store/{$ctx['slug']}/checkout", $diffPayload)
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'ERR_IDEMPOTENCY_CONFLICT');

        // 4. Key baru -> 201 Created order baru
        $key2 = (string) Str::uuid();
        $payload2 = $payload;
        $payload2['idempotency_key'] = $key2;
        $res3 = $this->postJson("/api/v2/omnichannel/public/store/{$ctx['slug']}/checkout", $payload2)
            ->assertStatus(201);
        $this->assertNotSame($orderNumber1, $res3->json('data.order.order_number'));
        $this->assertSame(2, DB::table('sales_orders')->where('tenant_id', $ctx['tenantId'])->count());

        // 5. Kegagalan transaksi di tengah proses (stok kurang: sisa 6, minta 99) -> tidak meninggalkan idempotency_key
        $keyFail = (string) Str::uuid();
        $failPayload = $payload;
        $failPayload['idempotency_key'] = $keyFail;
        $failPayload['items'][0]['quantity'] = 99;
        $this->postJson("/api/v2/omnichannel/public/store/{$ctx['slug']}/checkout", $failPayload)
            ->assertStatus(422);
        $this->assertFalse(
            DB::table('sales_orders')->where('tenant_id', $ctx['tenantId'])->where('idempotency_key', $keyFail)->exists()
        );
    }

    public function test_aud04_order_number_sequence_is_unique_multi_tenant_and_rollover_safe(): void
    {
        $ctxA = $this->createIsolatedStorefront('seqA', 20.0);
        $ctxB = $this->createIsolatedStorefront('seqB', 20.0);
        $service = app(OmnichannelOrderService::class);

        $today = Carbon::parse('2026-12-08 10:00:00');
        $tomorrow = Carbon::parse('2026-12-09 00:05:00');

        $nA1 = $service->generateNextOrderNumber($ctxA['tenantId'], $today);
        $nA2 = $service->generateNextOrderNumber($ctxA['tenantId'], $today);
        $nB1 = $service->generateNextOrderNumber($ctxB['tenantId'], $today);
        $nA_nextDay = $service->generateNextOrderNumber($ctxA['tenantId'], $tomorrow);

        $this->assertSame('SO-20261208-0001', $nA1);
        $this->assertSame('SO-20261208-0002', $nA2);
        $this->assertSame('SO-20261208-0001', $nB1);
        $this->assertSame('SO-20261209-0001', $nA_nextDay);
    }

    public function test_aud05_phone_normalization_checkout_rejection_and_tracking_proof_security(): void
    {
        // 1. Unit assertions untuk IndonesianPhoneNormalizer
        $this->assertSame('081234567890', IndonesianPhoneNormalizer::tryNormalize('081234567890'));
        $this->assertSame('081234567890', IndonesianPhoneNormalizer::tryNormalize('6281234567890'));
        $this->assertSame('081234567890', IndonesianPhoneNormalizer::tryNormalize('+6281234567890'));
        $this->assertSame('081234567890', IndonesianPhoneNormalizer::tryNormalize('81234567890'));
        $this->assertSame('081234567890', IndonesianPhoneNormalizer::tryNormalize('+62 812-3456-7890'));
        $this->assertNull(IndonesianPhoneNormalizer::tryNormalize('12'));
        $this->assertNull(IndonesianPhoneNormalizer::tryNormalize('abc12345678'));
        $this->assertNull(IndonesianPhoneNormalizer::tryNormalize('0812345')); // terlalu pendek
        $this->assertNull(IndonesianPhoneNormalizer::tryNormalize('08123456789012345')); // terlalu panjang

        $ctx = $this->createIsolatedStorefront('ph1', 10.0);

        // 2. Nomor HP invalid ditolak sebelum reservasi stok dibuat
        $this->postJson("/api/v2/omnichannel/public/store/{$ctx['slug']}/checkout", [
            'idempotency_key' => (string) Str::uuid(),
            'customer_name' => 'Invalid Phone',
            'customer_phone' => '12',
            'delivery_method' => 'pickup',
            'payment_method' => 'transfer',
            'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 1]],
        ])->assertStatus(422);

        $this->assertSame(0, DB::table('sales_orders')->where('tenant_id', $ctx['tenantId'])->count());
        $this->assertSame(0, DB::table('inventory_reservations')->where('tenant_id', $ctx['tenantId'])->count());

        // 3. Checkout dengan format +62... tersimpan kanonis 08...
        $orderRes = $this->postJson("/api/v2/omnichannel/public/store/{$ctx['slug']}/checkout", [
            'idempotency_key' => (string) Str::uuid(),
            'customer_name' => 'Valid Phone',
            'customer_phone' => '+62 812-3456-7890',
            'delivery_method' => 'pickup',
            'payment_method' => 'transfer',
            'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 1]],
        ])->assertStatus(201);

        $orderNum = $orderRes->json('data.order.order_number');
        $this->assertSame('081234567890', $orderRes->json('data.order.customer_phone'));

        // 4. Track order: 4 digit terakhir ditolak (422), nomor salah & order tidak ada sama-sama 403 (tanpa bocor)
        $this->getJson("/api/v2/omnichannel/public/store/{$ctx['slug']}/orders/{$orderNum}?phone=7890")
            ->assertStatus(422);
        $this->getJson("/api/v2/omnichannel/public/store/{$ctx['slug']}/orders/{$orderNum}?phone=081299998888")
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ERR_ORDER_ACCESS_DENIED');
        $this->getJson("/api/v2/omnichannel/public/store/{$ctx['slug']}/orders/SO-99999999-9999?phone=081299998888")
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ERR_ORDER_ACCESS_DENIED');

        // 5. Track order & upload bukti bayar dengan format 628... berhasil (dinormalisasi ke 08...)
        $this->getJson("/api/v2/omnichannel/public/store/{$ctx['slug']}/orders/{$orderNum}?phone=6281234567890")
            ->assertStatus(200)
            ->assertJsonPath('data.order_number', $orderNum);

        Storage::fake('local');
        $file = UploadedFile::fake()->image('bukti.jpg', 100, 100);
        $this->post("/api/v2/omnichannel/public/store/{$ctx['slug']}/orders/{$orderNum}/payment-proof", [
            'customer_phone' => '81234567890',
            'sender_name' => 'Valid Phone',
            'proof' => $file,
        ], ['Accept' => 'application/json'])->assertStatus(200)
            ->assertJsonPath('data.proof_uploaded', true);
    }
}
