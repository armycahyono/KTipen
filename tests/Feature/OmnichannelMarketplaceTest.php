<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OmnichannelMarketplaceTest extends TestCase
{
    protected string $token;
    protected int $tenantId = 1;
    protected int $branchId = 1;

    protected function setUp(): void
    {
        parent::setUp();

        // Autentikasi kasir / tenant admin
        $response = $this->postJson('/api/v2/auth/login', [
            'email' => 'kasir@salampos.id',
            'password' => 'password123',
        ]);

        $response->assertStatus(200);
        $this->token = $response->json('data.token');

        foreach (['omnichannel.online_store', 'omnichannel.marketplace_sync'] as $fk) {
            $fid = DB::table('features')->where('feature_key', $fk)->value('id');
            if ($fid) {
                DB::table('tenant_entitlement_overrides')->updateOrInsert(
                    ['tenant_id' => 1, 'feature_id' => $fid, 'target_key' => $fk],
                    ['override_type' => 'feature_grant', 'reason' => 'Test omnichannel', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]
                );
            }
        }
        \Illuminate\Support\Facades\Cache::flush();
    }

    /**
     * Test 1: Menampilkan saluran omnichannel dan toggle aktif/nonaktif
     */
    public function test_can_list_and_toggle_sales_channels(): void
    {
        // 1. List channels
        $listRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/omnichannel/channels');

        $listRes->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $channels = $listRes->json('data');
        $this->assertIsArray($channels);
        $this->assertGreaterThanOrEqual(4, count($channels));

        $firstChannel = $channels[0];
        $channelId = $firstChannel['id'];
        $initialActive = $firstChannel['is_active'];

        // 2. Toggle status
        $toggleRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson("/api/v2/omnichannel/channels/{$channelId}/toggle");

        $toggleRes->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $this->assertEquals(!$initialActive, $toggleRes->json('data.is_active'));

        // Toggle back to original
        $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson("/api/v2/omnichannel/channels/{$channelId}/toggle");
    }

    /**
     * Test 2: Membuat pesanan online dengan soft-reservation stok 30 menit
     */
    public function test_can_create_online_order_and_reserve_stock(): void
    {
        $variantId = (int) DB::table('product_variants')
            ->where('tenant_id', $this->tenantId)
            ->orderBy('id')
            ->value('id');
        $this->assertGreaterThan(0, $variantId);

        // Pastikan stok awal di gudang 1 tersedia
        DB::table('inventory_balances')
            ->where('tenant_id', $this->tenantId)
            ->where('warehouse_id', 1)
            ->where('product_variant_id', $variantId)
            ->update([
                'on_hand_qty' => 50,
                'reserved_qty' => 0,
                'available_qty' => 50,
            ]);

        $orderRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/omnichannel/orders', [
                'warehouse_id' => 1,
                'customer_name' => 'Siti Rahmawati',
                'customer_phone' => '081298765432',
                'customer_email' => 'siti@gmail.com',
                'shipping_address' => 'Jl. Mawar Indah No. 12',
                'shipping_city' => 'Jakarta Selatan',
                'shipping_cost' => 15000.0,
                'payment_method' => 'qris_static',
                'items' => [
                    [
                        'product_variant_id' => $variantId,
                        'quantity' => 2,
                        'unit_price' => 74000.0,
                    ],
                ],
                'notes' => 'Tolong packing bubble wrap tebal',
            ]);

        $orderRes->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.status', 'pending');

        $orderData = $orderRes->json('data');
        $this->assertNotEmpty($orderData['order_number']);
        $this->assertEquals((2 * 74000.0) + 15000.0, (float) $orderData['grand_total']);

        // Verifikasi reservasi stok (reserved_qty bertambah)
        $balance = DB::table('inventory_balances')
            ->where('tenant_id', $this->tenantId)
            ->where('warehouse_id', 1)
            ->where('product_variant_id', $variantId)
            ->first();

        $this->assertEquals(2, (float) $balance->reserved_qty);
        $this->assertEquals(48, (float) $balance->available_qty);
    }

    /**
     * Test 3: Konfirmasi pesanan online, potong stok fisik, dan terbitkan penjualan
     */
    public function test_can_confirm_online_order_and_deduct_inventory(): void
    {
        $variantId = (int) DB::table('product_variants')
            ->where('tenant_id', $this->tenantId)
            ->orderBy('id')
            ->value('id');
        $this->assertGreaterThan(0, $variantId);

        // 1. Buat order baru
        $orderRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/omnichannel/orders', [
                'warehouse_id' => 1,
                'customer_name' => 'Budi Santoso Online',
                'shipping_address' => 'Jl. Gatot Subroto No. 55',
                'items' => [
                    [
                        'product_variant_id' => $variantId,
                        'quantity' => 3,
                        'unit_price' => 74000.0,
                    ],
                ],
            ]);

        $orderRes->assertStatus(201);
        $orderId = $orderRes->json('data.id');

        $initialOnHand = (float) DB::table('inventory_balances')
            ->where('tenant_id', $this->tenantId)
            ->where('warehouse_id', 1)
            ->where('product_variant_id', $variantId)
            ->value('on_hand_qty');

        // 2. Konfirmasi order
        $confirmRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson("/api/v2/omnichannel/orders/{$orderId}/confirm", [
                'warehouse_id' => 1,
                'branch_id' => 1,
            ]);

        $confirmRes->assertStatus(200)
            ->assertJsonPath('status', 'success');

        // Verifikasi stok fisik on_hand_qty berkurang 3
        $updatedOnHand = (float) DB::table('inventory_balances')
            ->where('tenant_id', $this->tenantId)
            ->where('warehouse_id', 1)
            ->where('product_variant_id', $variantId)
            ->value('on_hand_qty');

        $this->assertEquals($initialOnHand - 3, $updatedOnHand);

        // Verifikasi status order berubah jadi confirmed
        $order = DB::table('sales_orders')->where('id', $orderId)->first();
        $this->assertEquals('confirmed', $order->status);
    }

    /**
     * Test 4: Sinkronisasi multichannel dan pengaturan toko online storefront
     */
    public function test_can_sync_and_manage_store_profile(): void
    {
        // 1. Sync channels
        $syncRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/omnichannel/sync');

        $syncRes->assertStatus(200)
            ->assertJsonPath('status', 'success');

        // 2. Get store profile
        $storeRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/omnichannel/store');

        $storeRes->assertStatus(200)
            ->assertJsonPath('status', 'success');

        // 3. Update store profile
        $updateRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/omnichannel/store', [
                'name' => 'Toko Sumber Rejeki Berkah',
                'slug' => 'sumber-rejeki-berkah',
                'tagline' => 'Pusat Sembako Termurah & Terlengkap',
                'description' => 'Toko resmi melayani pesanan retail & grosir.',
                'primary_color' => '#0D9488',
                'is_published' => true,
            ]);

        $updateRes->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.name', 'Toko Sumber Rejeki Berkah')
            ->assertJsonPath('data.slug', 'sumber-rejeki-berkah');
    }
}
