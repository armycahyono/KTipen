<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OmnichannelTahap1Test extends TestCase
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
                    ['override_type' => 'feature_grant', 'reason' => 'Test omnichannel', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]
                );
            }
        }
        \Illuminate\Support\Facades\Cache::flush();
    }

    public function test_admin_can_read_and_update_omnichannel_settings_and_designated_cashiers(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v2/omnichannel/settings')
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'settings' => [
                        'default_branch_id',
                        'default_warehouse_id',
                        'cashier_handler_mode',
                        'designated_user_ids',
                        'reservation_ttl_minutes',
                    ],
                    'employees',
                ],
            ]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v2/omnichannel/settings', [
                'default_branch_id' => 1,
                'default_warehouse_id' => 1,
                'cashier_handler_mode' => 'designated',
                'designated_user_ids' => [$this->admin->id],
                'reservation_ttl_minutes' => 45,
                'auto_sync_stock' => true,
                'notify_cashier_on_order' => true,
                'pickup_in_store_enabled' => true,
                'delivery_enabled' => true,
                'min_order_amount' => 25000,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.settings.cashier_handler_mode', 'designated')
            ->assertJsonPath('data.settings.reservation_ttl_minutes', 45)
            ->assertJsonPath('data.settings.min_order_amount', 25000);
    }

    public function test_admin_can_manage_channel_accounts_and_sync_logs(): void
    {
        $channelsRes = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v2/omnichannel/channels')
            ->assertStatus(200);

        $channelId = $channelsRes->json('data.0.id');

        $saveRes = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v2/omnichannel/accounts', [
                'sales_channel_id' => $channelId,
                'account_name' => 'Shopee Official Test',
                'external_shop_id' => 'SHP-TEST-01',
                'sync_inventory' => true,
                'sync_orders' => true,
                'is_active' => true,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.account_name', 'Shopee Official Test');

        $accountId = $saveRes->json('data.id');

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v2/omnichannel/accounts')
            ->assertStatus(200)
            ->assertJsonFragment(['account_name' => 'Shopee Official Test']);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v2/omnichannel/sync')
            ->assertStatus(200)
            ->assertJsonStructure(['data' => ['logs', 'synced_accounts', 'records_synced']]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v2/omnichannel/sync-logs')
            ->assertStatus(200);

        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson("/api/v2/omnichannel/accounts/{$accountId}")
            ->assertStatus(200);
    }

    public function test_confirm_online_order_creates_payment_record_when_payment_method_provided(): void
    {
        $variant = DB::table('product_variants')
            ->where('tenant_id', $this->admin->tenant_id)
            ->first();
        $warehouse = DB::table('warehouses')->where('tenant_id', $this->admin->tenant_id)->first();
        $paymentMethod = DB::table('payment_methods')->first();

        if (!$variant || !$warehouse || !$paymentMethod) {
            $this->markTestSkipped('Data master varian, gudang, atau metode pembayaran belum tersedia.');
        }

        // Pastikan stok cukup untuk reservasi
        DB::table('inventory_balances')->updateOrInsert(
            [
                'tenant_id' => $this->admin->tenant_id,
                'warehouse_id' => $warehouse->id,
                'product_variant_id' => $variant->id,
            ],
            [
                'on_hand_qty' => 50,
                'reserved_qty' => 0,
                'available_qty' => 50,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        $orderRes = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v2/omnichannel/orders', [
                'warehouse_id' => $warehouse->id,
                'customer_name' => 'Pembeli Test Omnichannel',
                'items' => [
                    [
                        'product_variant_id' => $variant->id,
                        'quantity' => 1,
                        'unit_price' => 15000,
                    ],
                ],
            ])
            ->assertStatus(201);

        $orderId = $orderRes->json('data.id');

        $confirmRes = $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v2/omnichannel/orders/{$orderId}/confirm", [
                'warehouse_id' => $warehouse->id,
                'branch_id' => 1,
                'payment_method_id' => $paymentMethod->id,
            ])
            ->assertStatus(200);

        $saleId = $confirmRes->json('data.sale.id');
        $this->assertNotNull($saleId);
        $this->assertDatabaseHas('payment_allocations', [
            'allocatable_type' => 'sale',
            'allocatable_id' => $saleId,
        ]);
    }

    public function test_cashier_queue_respects_designated_handler_and_webhook_creates_order(): void
    {
        $variant = DB::table('product_variants')
            ->where('tenant_id', $this->admin->tenant_id)
            ->first();
        $warehouse = DB::table('warehouses')->where('tenant_id', $this->admin->tenant_id)->first();

        if (!$variant || !$warehouse) {
            $this->markTestSkipped('Data master varian atau gudang belum tersedia.');
        }

        DB::table('inventory_balances')->updateOrInsert(
            [
                'tenant_id' => $this->admin->tenant_id,
                'warehouse_id' => $warehouse->id,
                'product_variant_id' => $variant->id,
            ],
            [
                'on_hand_qty' => 20,
                'reserved_qty' => 0,
                'available_qty' => 20,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        // Pastikan saluran shopee aktif & punya akun webhook terverifikasi
        $channelsRes = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v2/omnichannel/channels')
            ->assertStatus(200);

        $shopee = collect($channelsRes->json('data'))->firstWhere('code', 'shopee');
        $this->assertNotNull($shopee);

        $webhookSecret = 'test-shopee-secret-123';
        $shopExternalId = 'SHP-TEST-SHOP-1';
        $existingAcc = DB::table('sales_channel_accounts')
            ->where('tenant_id', $this->admin->tenant_id)
            ->where('sales_channel_id', $shopee['id'])
            ->where('is_active', true)
            ->first();

        if ($existingAcc) {
            if (trim((string) $existingAcc->auth_token) === '') {
                DB::table('sales_channel_accounts')
                    ->where('id', $existingAcc->id)
                    ->update(['auth_token' => $webhookSecret, 'updated_at' => now()]);
            } else {
                $webhookSecret = (string) $existingAcc->auth_token;
            }
            $shopExternalId = (string) ($existingAcc->external_shop_id ?: $shopExternalId);
        } else {
            DB::table('sales_channel_accounts')->insert([
                'tenant_id' => $this->admin->tenant_id,
                'sales_channel_id' => $shopee['id'],
                'account_name' => 'Shopee Test Store',
                'external_shop_id' => $shopExternalId,
                'auth_token' => $webhookSecret,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Simulasi webhook masuk dari Shopee
        $webhookRes = $this->withHeader('X-Webhook-Secret', $webhookSecret)
            ->postJson('/api/v2/omnichannel/webhooks/shopee', [
                'tenant_id' => $this->admin->tenant_id,
                'external_shop_id' => $shopExternalId,
                'customer_name' => 'Pembeli Webhook Shopee',
                'customer_phone' => '081233344455',
                'shipping_address' => 'Jl. Ahmad Yani No. 10',
                'items' => [
                    [
                        'product_variant_id' => $variant->id,
                        'quantity' => 1,
                        'unit_price' => 20000,
                    ],
                ],
            ])->assertStatus(201);

        $orderNumber = $webhookRes->json('data.order_number');
        $this->assertNotEmpty($orderNumber);

        // Cek antrean kasir
        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v2/omnichannel/cashier-queue')
            ->assertStatus(200)
            ->assertJsonPath('data.is_handler', true)
            ->assertJsonFragment(['order_number' => $orderNumber]);

        $orderId = $webhookRes->json('data.id');
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v2/omnichannel/orders/{$orderId}/confirm", [
                'warehouse_id' => $warehouse->id,
                'branch_id' => 1,
            ])
            ->assertStatus(200);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v2/omnichannel/orders/{$orderId}/status", [
                'status' => 'shipped',
                'courier_name' => 'JNE Express',
                'tracking_number' => 'JNE-889900',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'shipped');
    }

    public function test_custom_channel_can_be_added_and_deleted_while_permanent_channels_protected(): void
    {
        $listRes = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v2/omnichannel/channels')
            ->assertStatus(200);

        $channels = collect($listRes->json('data'));
        $this->assertFalse($channels->contains('channel_type', 'pos'));

        $shopee = $channels->firstWhere('code', 'shopee');
        $webstore = $channels->firstWhere('code', 'WEBSTORE');
        $this->assertNotNull($shopee);
        $this->assertNotNull($webstore);
        $this->assertTrue((bool) $shopee['is_default']);
        $this->assertTrue((bool) $webstore['is_default']);

        // Saluran permanen tidak bisa dihapus
        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson("/api/v2/omnichannel/channels/{$webstore['id']}")
            ->assertStatus(422);

        // Tambah saluran kustom
        $createRes = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v2/omnichannel/channels', [
                'name' => 'Lazada Indonesia',
                'channel_type' => 'marketplace',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.is_default', false);

        $customId = $createRes->json('data.id');

        // Hapus saluran kustom
        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson("/api/v2/omnichannel/channels/{$customId}")
            ->assertStatus(200);

        // Pastikan saluran yang sudah dihapus tidak tampil lagi di daftar
        $afterDelete = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v2/omnichannel/channels')
            ->assertStatus(200);
        $this->assertFalse(collect($afterDelete->json('data'))->contains('id', $customId));
    }

    public function test_marketplace_fee_and_withheld_tax_rules_apply_on_order_confirmation(): void
    {
        $channelsRes = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v2/omnichannel/channels')
            ->assertStatus(200);

        $shopee = collect($channelsRes->json('data'))->firstWhere('code', 'shopee');
        $this->assertNotNull($shopee);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v2/omnichannel/channels/{$shopee['id']}/rules", [
                'fee_percent' => 6.5,
                'fixed_fee' => 1000,
                'tax_mode' => 'withheld_by_marketplace',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.tax_mode', 'withheld_by_marketplace');

        $variant = DB::table('product_variants')
            ->where('tenant_id', $this->admin->tenant_id)
            ->first();
        $warehouse = DB::table('warehouses')->where('tenant_id', $this->admin->tenant_id)->first();
        if (!$variant || !$warehouse) {
            $this->markTestSkipped('Data master varian atau gudang belum tersedia.');
        }

        DB::table('inventory_balances')->updateOrInsert(
            [
                'tenant_id' => $this->admin->tenant_id,
                'warehouse_id' => $warehouse->id,
                'product_variant_id' => $variant->id,
            ],
            [
                'on_hand_qty' => 20,
                'reserved_qty' => 0,
                'available_qty' => 20,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        $orderRes = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v2/omnichannel/orders', [
                'warehouse_id' => $warehouse->id,
                'customer_name' => 'Pembeli Shopee Fee Test',
                'items' => [
                    [
                        'product_variant_id' => $variant->id,
                        'quantity' => 1,
                        'unit_price' => 100000,
                    ],
                ],
            ])
            ->assertStatus(201);

        $orderId = $orderRes->json('data.id');

        $confirmRes = $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v2/omnichannel/orders/{$orderId}/confirm", [
                'warehouse_id' => $warehouse->id,
                'branch_id' => 1,
                'marketplace_fee_amount' => 7500,
                'tax_withheld_amount' => 11000,
                'tax_mode' => 'withheld_by_marketplace',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.financial_breakdown.net_payout', 81500);

        $this->assertEquals(0, (float) $confirmRes->json('data.sale.tax_amount'));

        // Uji mode non_taxable (Barang Tidak Kena Pajak)
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v2/omnichannel/channels/{$shopee['id']}/rules", [
                'fee_percent' => 5,
                'fixed_fee' => 0,
                'tax_mode' => 'non_taxable',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.tax_mode', 'non_taxable');
    }

    public function test_webhook_resolves_mapped_external_sku_and_direct_internal_sku(): void
    {
        $variant = DB::table('product_variants as pv')
            ->join('products as p', 'pv.product_id', '=', 'p.id')
            ->where('p.tenant_id', $this->admin->tenant_id)
            ->where('p.is_active', true)
            ->where('pv.is_active', true)
            ->select('pv.id', 'pv.sku')
            ->first();

        $warehouse = DB::table('warehouses')->where('tenant_id', $this->admin->tenant_id)->first();
        if (!$variant || !$warehouse) {
            $this->markTestSkipped('Data master varian atau gudang belum tersedia.');
        }

        DB::table('inventory_balances')->updateOrInsert(
            [
                'tenant_id' => $this->admin->tenant_id,
                'warehouse_id' => $warehouse->id,
                'product_variant_id' => $variant->id,
            ],
            [
                'on_hand_qty' => 30,
                'reserved_qty' => 0,
                'available_qty' => 30,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        $channelsRes = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v2/omnichannel/channels')
            ->assertStatus(200);

        $shopee = collect($channelsRes->json('data'))->firstWhere('code', 'shopee');
        $this->assertNotNull($shopee);

        // 1. Simpan mapping external_sku berbeda
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v2/omnichannel/channels/{$shopee['id']}/sku-mappings", [
                'external_sku' => 'SHP-CUSTOM-SKU-99',
                'product_variant_id' => $variant->id,
            ])
            ->assertStatus(200);

        $webhookSecret = 'test-shopee-secret-123';
        $shopExternalId = 'SHP-TEST-SHOP-1';
        $existingAcc = DB::table('sales_channel_accounts')
            ->where('tenant_id', $this->admin->tenant_id)
            ->where('sales_channel_id', $shopee['id'])
            ->where('is_active', true)
            ->first();

        if ($existingAcc) {
            if (trim((string) $existingAcc->auth_token) === '') {
                DB::table('sales_channel_accounts')
                    ->where('id', $existingAcc->id)
                    ->update(['auth_token' => $webhookSecret, 'updated_at' => now()]);
            } else {
                $webhookSecret = (string) $existingAcc->auth_token;
            }
            $shopExternalId = (string) ($existingAcc->external_shop_id ?: $shopExternalId);
        } else {
            DB::table('sales_channel_accounts')->insert([
                'tenant_id' => $this->admin->tenant_id,
                'sales_channel_id' => $shopee['id'],
                'account_name' => 'Shopee Test Store',
                'external_shop_id' => $shopExternalId,
                'auth_token' => $webhookSecret,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // 2. Webhook kirim external_sku (tanpa product_variant_id) -> harus sukses
        $this->withHeader('X-Webhook-Secret', $webhookSecret)
            ->postJson('/api/v2/omnichannel/webhooks/shopee', [
                'tenant_id' => $this->admin->tenant_id,
                'external_shop_id' => $shopExternalId,
                'customer_name' => 'Pembeli External SKU',
                'items' => [
                    [
                        'external_sku' => 'SHP-CUSTOM-SKU-99',
                        'quantity' => 1,
                        'unit_price' => 25000,
                    ],
                ],
            ])->assertStatus(201);

        // 3. Webhook kirim SKU internal langsung -> harus sukses
        $this->withHeader('X-Webhook-Secret', $webhookSecret)
            ->postJson('/api/v2/omnichannel/webhooks/shopee', [
                'tenant_id' => $this->admin->tenant_id,
                'external_shop_id' => $shopExternalId,
                'customer_name' => 'Pembeli Direct SKU',
            'items' => [
                [
                    'sku' => $variant->sku,
                    'quantity' => 1,
                    'unit_price' => 25000,
                ],
            ],
        ])->assertStatus(201);
    }

    public function test_orders_endpoint_returns_accurate_status_counts_and_period_filters(): void
    {
        $tenantId = (int) $this->admin->tenant_id;
        $uniqueTag = 'ORD-FLT-' . time();

        DB::table('sales_orders')->insert([
            [
                'tenant_id' => $tenantId,
                'order_number' => $uniqueTag . '-1',
                'customer_name' => 'Filter Test Pending Today',
                'status' => 'pending',
                'payment_status' => 'unpaid',
                'subtotal' => 10000,
                'grand_total' => 10000,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenantId,
                'order_number' => $uniqueTag . '-2',
                'customer_name' => 'Filter Test Confirmed Yesterday',
                'status' => 'confirmed',
                'payment_status' => 'paid',
                'subtotal' => 20000,
                'grand_total' => 20000,
                'created_at' => now()->subDay(),
                'updated_at' => now()->subDay(),
            ],
            [
                'tenant_id' => $tenantId,
                'order_number' => $uniqueTag . '-3',
                'customer_name' => 'Filter Test Delivered 10d',
                'status' => 'delivered',
                'payment_status' => 'paid',
                'subtotal' => 30000,
                'grand_total' => 30000,
                'created_at' => now()->subDays(10),
                'updated_at' => now()->subDays(10),
            ],
        ]);

        // 1. Default period=all dengan filter q=$uniqueTag -> status_counts harus 3 total (1 pending, 1 confirmed, 1 delivered)
        $allRes = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v2/omnichannel/orders?q=' . urlencode($uniqueTag) . '&status=pending')
            ->assertStatus(200);

        $allCounts = $allRes->json('data.status_counts');
        $this->assertSame(3, $allCounts['all']);
        $this->assertSame(1, $allCounts['pending']);
        $this->assertSame(1, $allCounts['confirmed']);
        $this->assertSame(1, $allCounts['delivered']);
        $this->assertCount(1, $allRes->json('data.data'));

        // 2. period=today -> hanya 1 order hari ini
        $todayRes = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v2/omnichannel/orders?q=' . urlencode($uniqueTag) . '&period=today')
            ->assertStatus(200);
        $this->assertSame(1, $todayRes->json('data.status_counts.all'));
        $this->assertSame(1, $todayRes->json('data.status_counts.pending'));
        $this->assertSame(0, $todayRes->json('data.status_counts.confirmed'));

        // 3. period=2d (Kemarin & Hari Ini) -> 2 order (today + yesterday)
        $twoDaysRes = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v2/omnichannel/orders?q=' . urlencode($uniqueTag) . '&period=2d')
            ->assertStatus(200);
        $this->assertSame(2, $twoDaysRes->json('data.status_counts.all'));
        $this->assertSame(1, $twoDaysRes->json('data.status_counts.pending'));
        $this->assertSame(1, $twoDaysRes->json('data.status_counts.confirmed'));
        $this->assertSame(0, $twoDaysRes->json('data.status_counts.delivered'));
    }
}
