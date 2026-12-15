<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PublicStorefrontTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::where('email', 'admin@salampos.id')->firstOrFail();

        foreach (['omnichannel.online_store', 'omnichannel.marketplace_sync'] as $fk) {
            $fid = DB::table('features')->where('feature_key', $fk)->value('id');
            if ($fid) {
                DB::table('tenant_entitlement_overrides')->updateOrInsert(
                    ['tenant_id' => $this->admin->tenant_id, 'feature_id' => $fid, 'target_key' => $fk],
                    ['override_type' => 'feature_grant', 'reason' => 'Test storefront', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]
                );
            }
        }
        \Illuminate\Support\Facades\Cache::flush();
    }

    public function test_public_visitor_can_view_published_storefront_and_checkout(): void
    {
        // Pastikan store ada via endpoint terautentikasi
        $storeRes = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v2/omnichannel/store')
            ->assertStatus(200);

        $slug = $storeRes->json('data.slug');

        // Pastikan saluran online_store aktif
        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v2/omnichannel/channels')
            ->assertStatus(200);

        DB::table('sales_channels')
            ->where('tenant_id', $this->admin->tenant_id)
            ->whereIn('code', ['WEBSTORE', 'online_store'])
            ->update(['is_active' => true]);

        // Akses storefront publik TANPA login
        $publicRes = $this->getJson("/api/v2/omnichannel/public/store/{$slug}")
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'store' => ['id', 'name', 'slug'],
                    'settings' => ['pickup_in_store_enabled', 'delivery_enabled', 'reservation_ttl_minutes'],
                    'products',
                ],
            ]);

        $variant = DB::table('product_variants as pv')
            ->join('products as p', 'pv.product_id', '=', 'p.id')
            ->where('p.tenant_id', $this->admin->tenant_id)
            ->where('p.is_active', true)
            ->where('pv.is_active', true)
            ->select('pv.id')
            ->first();

        if (!$variant) {
            $this->markTestSkipped('Belum ada produk aktif untuk tenant.');
        }

        $warehouseId = (int) (DB::table('warehouses')
            ->where('tenant_id', $this->admin->tenant_id)
            ->orderByDesc('is_default')
            ->value('id') ?? 1);

        DB::table('inventory_balances')->updateOrInsert(
            [
                'tenant_id' => $this->admin->tenant_id,
                'warehouse_id' => $warehouseId,
                'product_variant_id' => $variant->id,
            ],
            [
                'on_hand_qty' => 25,
                'reserved_qty' => 0,
                'available_qty' => 25,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        // Checkout publik TANPA login
        $checkoutRes = $this->postJson("/api/v2/omnichannel/public/store/{$slug}/checkout", [
            'customer_name' => 'Pembeli Storefront Publik',
            'customer_phone' => '081299988877',
            'delivery_method' => 'pickup',
            'payment_method' => 'transfer',
            'items' => [
                [
                    'product_variant_id' => $variant->id,
                    'quantity' => 2,
                ],
            ],
        ])->assertStatus(201);

        $orderNumber = $checkoutRes->json('data.order.order_number');
        $this->assertNotEmpty($orderNumber);
        $this->assertDatabaseHas('sales_orders', [
            'order_number' => $orderNumber,
            'status' => 'pending',
        ]);

        // Tandai varian ini sebagai Khusus Offline dan pastikan tersembunyi & diblokir dari checkout
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v2/omnichannel/webstore-catalog', [
                'visibility_mode' => 'all_except_excluded',
                'excluded_variant_ids' => [$variant->id],
                'included_variant_ids' => [],
            ])
            ->assertStatus(200);

        $publicAfterHide = $this->getJson("/api/v2/omnichannel/public/store/{$slug}")
            ->assertStatus(200);
        $this->assertFalse(
            collect($publicAfterHide->json('data.products'))->contains('product_variant_id', $variant->id)
        );

        $this->postJson("/api/v2/omnichannel/public/store/{$slug}/checkout", [
            'customer_name' => 'Pembeli Offline Item',
            'customer_phone' => '081299988877',
            'delivery_method' => 'pickup',
            'payment_method' => 'transfer',
            'items' => [
                [
                    'product_variant_id' => $variant->id,
                    'quantity' => 1,
                ],
            ],
        ])->assertStatus(422);
    }
}
