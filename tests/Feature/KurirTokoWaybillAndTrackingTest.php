<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Omnichannel\Domain\Models\OnlineStore;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class KurirTokoWaybillAndTrackingTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;
    protected OnlineStore $store;
    protected int $branchId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::where('email', 'admin@salampos.id')->firstOrFail();

        foreach (['omnichannel.order_queue', 'omnichannel.online_store'] as $fk) {
            $fid = DB::table('features')->where('feature_key', $fk)->value('id');
            if ($fid) {
                DB::table('tenant_entitlement_overrides')->updateOrInsert(
                    ['tenant_id' => $this->admin->tenant_id, 'feature_id' => $fid, 'target_key' => $fk],
                    [
                        'override_type' => 'feature_grant',
                        'reason' => 'Test Kurir Toko tracking',
                        'is_active' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]
                );
            }
        }
        Cache::flush();

        $this->branchId = (int) (DB::table('branches')->where('tenant_id', $this->admin->tenant_id)->value('id') ?: 1);

        $this->store = OnlineStore::withoutGlobalScopes()->updateOrCreate(
            ['tenant_id' => $this->admin->tenant_id],
            [
                'name' => 'Toko Test Kurir',
                'slug' => 'toko-test-kurir-' . $this->admin->tenant_id,
                'is_published' => true,
                'primary_color' => '#0D9488',
            ]
        );
    }

    public function test_kurir_toko_generates_unique_waybill_and_public_tracking_expires_after_15_days(): void
    {
        $orderId = DB::table('sales_orders')->insertGetId([
            'tenant_id' => $this->admin->tenant_id,
            'online_store_id' => $this->store->id,
            'order_number' => 'SO-TEST-' . uniqid(),
            'customer_name' => 'Budi Santoso',
            'customer_phone' => '081234567890',
            'shipping_address' => 'Jl. Merdeka No. 10',
            'shipping_city' => 'Bandung',
            'subtotal' => 50000,
            'discount_amount' => 0,
            'shipping_cost' => 10000,
            'tax_amount' => 0,
            'grand_total' => 60000,
            'payment_method' => 'transfer',
            'payment_status' => 'paid',
            'status' => 'processing',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Ensure at least 1 active shipping provider exists for shipment record creation
        $hasProvider = DB::table('shipping_providers')
            ->where('tenant_id', $this->admin->tenant_id)
            ->where('is_active', true)
            ->exists();
        if (!$hasProvider) {
            DB::table('shipping_providers')->insert([
                'tenant_id' => $this->admin->tenant_id,
                'code' => 'kurir_toko',
                'name' => 'Kurir Toko',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $shipResp = $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v2/omnichannel/orders/{$orderId}/status", [
                'status' => 'shipped',
                'courier_name' => 'Kurir Toko',
            ])
            ->assertStatus(200);

        $trackingNumber = (string) $shipResp->json('data.tracking_number');
        $this->assertMatchesRegularExpression('/^KT-[23456789ABCDEFGHJKLMNPQRSTUVWXYZ]{8}$/', $trackingNumber);

        // Public tracking endpoint returns non-PII status and masked recipient
        $trackResp = $this->getJson("/api/v2/omnichannel/public/store/{$this->store->slug}/track/{$trackingNumber}")
            ->assertStatus(200)
            ->assertJsonPath('data.tracking_number', $trackingNumber)
            ->assertJsonPath('data.courier_name', 'Kurir Toko')
            ->assertJsonPath('data.status', 'shipped')
            ->assertJsonPath('data.shipping_city', 'Bandung');

        $trackJson = $trackResp->json('data');
        $this->assertArrayNotHasKey('customer_phone', $trackJson);
        $this->assertArrayNotHasKey('shipping_address', $trackJson);
        $this->assertArrayNotHasKey('items', $trackJson);
        $this->assertNotSame('Budi Santoso', $trackJson['recipient_masked']);

        // Mark delivered -> waybill preserved, tracking active within 15 days
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v2/omnichannel/orders/{$orderId}/status", [
                'status' => 'delivered',
            ])
            ->assertStatus(200);

        $this->getJson("/api/v2/omnichannel/public/store/{$this->store->slug}/track/{$trackingNumber}")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'delivered');

        // Simulate > 15 days after delivery -> 410 Gone
        DB::table('shipments')
            ->where('tenant_id', $this->admin->tenant_id)
            ->where('waybill_number', $trackingNumber)
            ->update(['delivered_date' => now()->subDays(16)]);

        $this->getJson("/api/v2/omnichannel/public/store/{$this->store->slug}/track/{$trackingNumber}")
            ->assertStatus(410)
            ->assertJsonPath('error_code', 'ERR_TRACKING_EXPIRED');
    }

    public function test_unauthenticated_online_order_records_real_product_name(): void
    {
        $variantRow = DB::table('product_variants as pv')
            ->join('products as p', 'pv.product_id', '=', 'p.id')
            ->join('inventory_balances as ib', function ($j) {
                $j->on('ib.product_variant_id', '=', 'pv.id')
                    ->where('ib.available_qty', '>=', 2);
            })
            ->where('p.tenant_id', $this->admin->tenant_id)
            ->where('p.is_active', true)
            ->where('pv.is_active', true)
            ->select('pv.id as variant_id', 'p.product_name', 'ib.warehouse_id')
            ->first();

        if (!$variantRow) {
            $this->markTestSkipped('Tidak ada varian produk dengan stok >= 2 untuk pengujian.');
        }

        // Simulate unauthenticated guest storefront checkout context
        $service = app(\App\Modules\Omnichannel\Application\Services\OmnichannelOrderService::class);
        $order = $service->createOnlineOrder([
            'tenant_id' => $this->admin->tenant_id,
            'online_store_id' => $this->store->id,
            'warehouse_id' => $variantRow->warehouse_id,
            'customer_name' => 'Pembeli Tamu',
            'customer_phone' => '6281234567891',
            'delivery_method' => 'pickup',
            'payment_method' => 'cod_pickup',
            'items' => [
                [
                    'product_variant_id' => $variantRow->variant_id,
                    'quantity' => 2,
                    'unit_price' => 15000,
                    'discount_amount' => 0,
                ],
            ],
        ]);

        $savedItem = DB::table('sales_order_items')->where('sales_order_id', $order->id)->first();
        $this->assertNotNull($savedItem);
        $this->assertSame($variantRow->product_name, $savedItem->product_name);
        $this->assertNotSame('Produk', $savedItem->product_name);
    }
}
