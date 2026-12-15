<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase2BatchBPosMultiUnitAndStockTest extends TestCase
{
    use DatabaseTransactions;

    protected string $token;
    protected int $tenantId = 1;
    protected int $branchId = 1;
    protected int $warehouseId = 1;
    protected int $cashMethodId;
    protected int $baseUnitId;
    protected int $dusUnitId;
    protected int $kartonUnitId;
    protected int $variantId;
    protected string $barcode;
    protected int $priceListId;

    protected function setUp(): void
    {
        parent::setUp();

        $loginRes = $this->postJson('/api/v2/auth/login', [
            'email' => 'kasir@salampos.id',
            'password' => 'password123',
        ]);
        $loginRes->assertStatus(200);
        $this->token = (string) $loginRes->json('data.token');

        $this->cashMethodId = (int) (DB::table('payment_methods')
            ->where('tenant_id', $this->tenantId)
            ->where('is_active', true)
            ->where('is_cash', true)
            ->value('id') ?? 1);

        $this->baseUnitId = DB::table('units')->insertGetId([
            'tenant_id' => $this->tenantId,
            'unit_name' => 'Pcs Uji',
            'unit_symbol' => 'PCSU',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->dusUnitId = DB::table('units')->insertGetId([
            'tenant_id' => $this->tenantId,
            'unit_name' => 'Dus 12',
            'unit_symbol' => 'DUS12',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->kartonUnitId = DB::table('units')->insertGetId([
            'tenant_id' => $this->tenantId,
            'unit_name' => 'Karton Tanpa Harga',
            'unit_symbol' => 'KRT',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $catId = (int) (DB::table('product_categories')->where('tenant_id', $this->tenantId)->value('id')
            ?? DB::table('product_categories')->insertGetId([
                'tenant_id' => $this->tenantId,
                'name' => 'Umum',
                'slug' => 'umum-' . strtolower(Str::random(5)),
                'created_at' => now(),
                'updated_at' => now(),
            ]));

        $productId = DB::table('products')->insertGetId([
            'tenant_id' => $this->tenantId,
            'product_category_id' => $catId,
            'product_code' => 'PRD-B-' . strtoupper(Str::random(5)),
            'product_name' => 'Produk Multi Satuan Uji',
            'slug' => 'prd-b-' . strtolower(Str::random(6)),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->variantId = DB::table('product_variants')->insertGetId([
            'tenant_id' => $this->tenantId,
            'product_id' => $productId,
            'sku' => 'SKU-B-' . strtoupper(Str::random(6)),
            'variant_name' => 'Regular',
            'base_unit_id' => $this->baseUnitId,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->barcode = '899' . random_int(1000000000, 9999999999);
        DB::table('product_barcodes')->insert([
            'tenant_id' => $this->tenantId,
            'product_variant_id' => $this->variantId,
            'unit_id' => $this->baseUnitId,
            'barcode' => $this->barcode,
            'is_primary' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->priceListId = DB::table('price_lists')->insertGetId([
            'tenant_id' => $this->tenantId,
            'code' => 'PL-B-' . strtoupper(Str::random(5)),
            'name' => 'Default Batch B',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Harga satuan dasar = Rp 5.000, Harga Dus (12) = Rp 54.000, Karton tanpa harga!
        DB::table('price_list_items')->insert([
            [
                'tenant_id' => $this->tenantId,
                'price_list_id' => $this->priceListId,
                'product_variant_id' => $this->variantId,
                'unit_id' => $this->baseUnitId,
                'unit_price' => 5000,
                'min_quantity' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $this->tenantId,
                'price_list_id' => $this->priceListId,
                'product_variant_id' => $this->variantId,
                'unit_id' => $this->dusUnitId,
                'unit_price' => 54000,
                'min_quantity' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        DB::table('product_unit_conversions')->insert([
            [
                'tenant_id' => $this->tenantId,
                'product_variant_id' => $this->variantId,
                'unit_id' => $this->dusUnitId,
                'conversion_factor' => 12,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $this->tenantId,
                'product_variant_id' => $this->variantId,
                'unit_id' => $this->kartonUnitId,
                'conversion_factor' => 24,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        DB::table('inventory_balances')->insert([
            'tenant_id' => $this->tenantId,
            'warehouse_id' => $this->warehouseId,
            'product_variant_id' => $this->variantId,
            'on_hand_qty' => 30,
            'reserved_qty' => 0,
            'available_qty' => 30,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('inventory_cost_balances')->insert([
            'tenant_id' => $this->tenantId,
            'warehouse_id' => $this->warehouseId,
            'product_variant_id' => $this->variantId,
            'moving_average_cost' => 3200,
            'last_calculated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->setFeatureGrant('catalog.multi_unit', true);
        $this->setAllowNegativeStock(false);
    }

    private function setFeatureGrant(string $featureKey, bool $grant): void
    {
        $fid = DB::table('features')->where('feature_key', $featureKey)->value('id');
        if (!$fid) {
            return;
        }
        if ($grant) {
            DB::table('tenant_entitlement_overrides')->updateOrInsert(
                ['tenant_id' => $this->tenantId, 'feature_id' => $fid, 'target_key' => $featureKey],
                ['override_type' => 'feature_grant', 'reason' => 'Batch B Test', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]
            );
        } else {
            DB::table('tenant_entitlement_overrides')->updateOrInsert(
                ['tenant_id' => $this->tenantId, 'feature_id' => $fid, 'target_key' => $featureKey],
                ['override_type' => 'feature_revoke', 'reason' => 'Batch B Test Revoke', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]
            );
        }
        Cache::flush();
    }

    private function setAllowNegativeStock(bool $allow): void
    {
        DB::table('tenant_settings')->updateOrInsert(
            ['tenant_id' => $this->tenantId, 'setting_key' => 'store_pos_settings'],
            [
                'setting_value' => json_encode([
                    'enable_fnb_mode' => false,
                    'enable_multi_unit' => true,
                    'recipient_mode' => 'optional',
                    'allow_negative_stock' => $allow,
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }

    public function test_pos_catalog_and_barcode_return_unit_conversions_and_active_warehouse_stock(): void
    {
        // Buat gudang kedua di cabang yang sama dengan stok berbeda (999) — tidak boleh mencemari stok gudang aktif (30)
        $otherWhId = DB::table('warehouses')->insertGetId([
            'tenant_id' => $this->tenantId,
            'branch_id' => $this->branchId,
            'warehouse_code' => 'WH-OTHER-' . strtoupper(Str::random(4)),
            'name' => 'Gudang Lain',
            'is_default' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('inventory_balances')->insert([
            'tenant_id' => $this->tenantId,
            'warehouse_id' => $otherWhId,
            'product_variant_id' => $this->variantId,
            'on_hand_qty' => 999,
            'reserved_qty' => 0,
            'available_qty' => 999,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $catRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson("/api/v2/catalog/products?mode=pos&branch_id={$this->branchId}&warehouse_id={$this->warehouseId}");
        $catRes->assertStatus(200);

        $item = collect($catRes->json('data'))->firstWhere('product_variant_id', $this->variantId);
        $this->assertNotNull($item);
        $this->assertEquals(30, (int) $item['stock_available']);
        $this->assertEquals($this->baseUnitId, (int) $item['base_unit_id']);
        $this->assertEquals('Pcs Uji', $item['base_unit_name']);
        $this->assertEquals('PCSU', $item['base_unit_symbol']);

        $dus = collect($item['unit_conversions'])->firstWhere('unit_id', $this->dusUnitId);
        $karton = collect($item['unit_conversions'])->firstWhere('unit_id', $this->kartonUnitId);
        $this->assertTrue($dus['is_available']);
        $this->assertEquals(54000, $dus['price']);
        $this->assertEquals(12, $dus['conversion_factor']);
        $this->assertFalse($karton['is_available']);

        $bcRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson("/api/v2/catalog/barcode/{$this->barcode}?branch_id={$this->branchId}&warehouse_id={$this->warehouseId}");
        $bcRes->assertStatus(200)
            ->assertJsonPath('data.stock_available', 30)
            ->assertJsonPath('data.base_unit_id', $this->baseUnitId);
    }

    public function test_multi_unit_checkout_uses_pricing_engine_deducts_converted_stock_and_preserves_mac(): void
    {
        // Jual 2 Dus (2 * 12 = 24 Pcs) -> total Rp 108.000, sisa stok = 30 - 24 = 6
        $res = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $this->branchId,
                'warehouse_id' => $this->warehouseId,
                'offline_sale_uuid' => (string) Str::uuid(),
                'disable_rounding' => true,
                'items' => [
                    [
                        'product_variant_id' => $this->variantId,
                        'unit_id' => $this->dusUnitId,
                        'quantity' => 2,
                    ],
                ],
                'payments' => [
                    [
                        'payment_method_id' => $this->cashMethodId,
                        'tender_amount' => 120000,
                    ],
                ],
            ]);

        $res->assertStatus(201);
        $this->assertEquals(108000.0, (float) $res->json('data.grand_total'));
        $this->assertEquals(54000.0, (float) $res->json('data.items.0.unit_price'));

        $remaining = (float) DB::table('inventory_balances')
            ->where('warehouse_id', $this->warehouseId)
            ->where('product_variant_id', $this->variantId)
            ->value('on_hand_qty');
        $this->assertEquals(6.0, $remaining);

        $mac = (float) DB::table('inventory_cost_balances')
            ->where('warehouse_id', $this->warehouseId)
            ->where('product_variant_id', $this->variantId)
            ->value('moving_average_cost');
        $this->assertEquals(3200.0, $mac);

        // Satuan konversi tanpa harga (Karton) harus ditolak 422
        $noPriceRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $this->branchId,
                'warehouse_id' => $this->warehouseId,
                'offline_sale_uuid' => (string) Str::uuid(),
                'items' => [
                    [
                        'product_variant_id' => $this->variantId,
                        'unit_id' => $this->kartonUnitId,
                        'quantity' => 1,
                    ],
                ],
                'payments' => [
                    [
                        'payment_method_id' => $this->cashMethodId,
                        'tender_amount' => 100000,
                    ],
                ],
            ]);
        $noPriceRes->assertStatus(422);

        // Tanpa entitlement catalog.multi_unit, pemakaian unit_id non-dasar ditolak 403
        $this->setFeatureGrant('catalog.multi_unit', false);
        $revokedRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $this->branchId,
                'warehouse_id' => $this->warehouseId,
                'offline_sale_uuid' => (string) Str::uuid(),
                'items' => [
                    [
                        'product_variant_id' => $this->variantId,
                        'unit_id' => $this->dusUnitId,
                        'quantity' => 1,
                    ],
                ],
                'payments' => [
                    [
                        'payment_method_id' => $this->cashMethodId,
                        'tender_amount' => 60000,
                    ],
                ],
            ]);
        $revokedRes->assertStatus(403)
            ->assertJsonPath('error_code', 'FEATURE_NOT_AVAILABLE');
    }

    public function test_stock_validation_respects_allow_negative_stock_and_offline_sync(): void
    {
        // Stok saat ini 30. Jual 3 Dus (36 unit dasar) saat allow_negative_stock=false -> ditolak 422
        $overRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $this->branchId,
                'warehouse_id' => $this->warehouseId,
                'offline_sale_uuid' => (string) Str::uuid(),
                'items' => [
                    [
                        'product_variant_id' => $this->variantId,
                        'unit_id' => $this->dusUnitId,
                        'quantity' => 3,
                    ],
                ],
                'payments' => [
                    [
                        'payment_method_id' => $this->cashMethodId,
                        'tender_amount' => 200000,
                    ],
                ],
            ]);
        $overRes->assertStatus(422);

        // Aktifkan allow_negative_stock = true -> 3 Dus (36 unit dasar) diizinkan, stok menjadi -6
        $this->setAllowNegativeStock(true);
        $negOkRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $this->branchId,
                'warehouse_id' => $this->warehouseId,
                'offline_sale_uuid' => (string) Str::uuid(),
                'disable_rounding' => true,
                'items' => [
                    [
                        'product_variant_id' => $this->variantId,
                        'unit_id' => $this->dusUnitId,
                        'quantity' => 3,
                    ],
                ],
                'payments' => [
                    [
                        'payment_method_id' => $this->cashMethodId,
                        'tender_amount' => 162000,
                    ],
                ],
            ]);
        $negOkRes->assertStatus(201);
        $this->assertEquals(
            -6.0,
            (float) DB::table('inventory_balances')
                ->where('warehouse_id', $this->warehouseId)
                ->where('product_variant_id', $this->variantId)
                ->value('on_hand_qty')
        );

        // Kembalikan allow_negative_stock = false dan uji offline sync dengan unit_id -> ditolak karena stok sudah -6
        $this->setAllowNegativeStock(false);
        $this->setFeatureGrant('pos.offline_sync', true);

        // Pastikan ada terminal aktif untuk syncBatch
        $termCode = DB::table('pos_terminals')
            ->where('tenant_id', $this->tenantId)
            ->where('branch_id', $this->branchId)
            ->where('status', 'active')
            ->value('terminal_code');
        if (!$termCode) {
            $termCode = 'POS-TEST-01';
            DB::table('pos_terminals')->insert([
                'tenant_id' => $this->tenantId,
                'branch_id' => $this->branchId,
                'terminal_code' => $termCode,
                'name' => 'Terminal Uji',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $syncRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/sync/batch', [
                'batch_id' => (string) Str::uuid(),
                'device_id' => $termCode,
                'transactions' => [
                    [
                        'offline_sale_uuid' => (string) Str::uuid(),
                        'branch_id' => $this->branchId,
                        'warehouse_id' => $this->warehouseId,
                        'disable_rounding' => true,
                        'items' => [
                            [
                                'product_variant_id' => $this->variantId,
                                'unit_id' => $this->dusUnitId,
                                'quantity' => 1,
                            ],
                        ],
                        'payments' => [
                            [
                                'payment_method_id' => $this->cashMethodId,
                                'tender_amount' => 54000,
                            ],
                        ],
                    ],
                ],
            ]);
        $syncRes->assertStatus(200)
            ->assertJsonPath('data.failed_count', 1)
            ->assertJsonPath('data.processed_count', 0);
        $this->assertNotEmpty($syncRes->json('data.errors'));
    }
}
