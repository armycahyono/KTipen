<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase2BatchCPosBarcodeAndSyncTest extends TestCase
{
    use DatabaseTransactions;

    protected string $token;
    protected int $tenantId = 1;
    protected int $branchId = 1;
    protected int $warehouseId = 1;
    protected int $cashMethodId;
    protected int $baseUnitId;
    protected int $dusUnitId;
    protected int $variantId;
    protected string $baseBarcode;
    protected string $dusBarcode;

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
            'unit_name' => 'Pcs Barcode',
            'unit_symbol' => 'PCSB',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->dusUnitId = DB::table('units')->insertGetId([
            'tenant_id' => $this->tenantId,
            'unit_name' => 'Dus 12 Barcode',
            'unit_symbol' => 'DUSB',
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
            'product_code' => 'PRD-C-' . strtoupper(Str::random(5)),
            'product_name' => 'Produk Barcode Multi Satuan',
            'slug' => 'prd-c-' . strtolower(Str::random(6)),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->variantId = DB::table('product_variants')->insertGetId([
            'tenant_id' => $this->tenantId,
            'product_id' => $productId,
            'sku' => 'SKU-C-' . strtoupper(Str::random(6)),
            'variant_name' => 'Regular',
            'base_unit_id' => $this->baseUnitId,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->baseBarcode = '8991' . random_int(100000000, 999999999);
        $this->dusBarcode = '8992' . random_int(100000000, 999999999);

        DB::table('product_barcodes')->insert([
            [
                'tenant_id' => $this->tenantId,
                'product_variant_id' => $this->variantId,
                'unit_id' => $this->baseUnitId,
                'barcode' => $this->baseBarcode,
                'is_primary' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $this->tenantId,
                'product_variant_id' => $this->variantId,
                'unit_id' => $this->dusUnitId,
                'barcode' => $this->dusBarcode,
                'is_primary' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $priceListId = DB::table('price_lists')->insertGetId([
            'tenant_id' => $this->tenantId,
            'code' => 'PL-C-' . strtoupper(Str::random(5)),
            'name' => 'Default Batch C',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('price_list_items')->insert([
            [
                'tenant_id' => $this->tenantId,
                'price_list_id' => $priceListId,
                'product_variant_id' => $this->variantId,
                'unit_id' => $this->baseUnitId,
                'unit_price' => 4000,
                'min_quantity' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $this->tenantId,
                'price_list_id' => $priceListId,
                'product_variant_id' => $this->variantId,
                'unit_id' => $this->dusUnitId,
                'unit_price' => 45000,
                'min_quantity' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        DB::table('product_unit_conversions')->insert([
            'tenant_id' => $this->tenantId,
            'product_variant_id' => $this->variantId,
            'unit_id' => $this->dusUnitId,
            'conversion_factor' => 12,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('inventory_balances')->insert([
            'tenant_id' => $this->tenantId,
            'warehouse_id' => $this->warehouseId,
            'product_variant_id' => $this->variantId,
            'on_hand_qty' => 24,
            'reserved_qty' => 0,
            'available_qty' => 24,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $fid = DB::table('features')->where('feature_key', 'catalog.multi_unit')->value('id');
        if ($fid) {
            DB::table('tenant_entitlement_overrides')->updateOrInsert(
                ['tenant_id' => $this->tenantId, 'feature_id' => $fid, 'target_key' => 'catalog.multi_unit'],
                ['override_type' => 'feature_grant', 'reason' => 'Batch C Test', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]
            );
            Cache::flush();
        }
    }

    public function test_non_base_unit_barcode_resolves_mapped_unit_in_lookup_and_catalog_and_checkout(): void
    {
        // 1. Katalog mode=pos menyertakan unit_barcodes (termasuk barcode satuan non-dasar)
        $catRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson("/api/v2/catalog/products?mode=pos&branch_id={$this->branchId}&warehouse_id={$this->warehouseId}");
        $catRes->assertStatus(200);

        $item = collect($catRes->json('data'))->firstWhere('product_variant_id', $this->variantId);
        $this->assertNotNull($item);
        $barcodes = collect($item['unit_barcodes']);
        $this->assertEquals($this->baseUnitId, $barcodes->firstWhere('barcode', $this->baseBarcode)['unit_id']);
        $this->assertEquals($this->dusUnitId, $barcodes->firstWhere('barcode', $this->dusBarcode)['unit_id']);

        // 2. Lookup barcode satuan non-dasar mengembalikan matched_unit_id = dusUnitId, harga 45000, base_unit_price = 4000, conversion_factor = 12
        $bcRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson("/api/v2/catalog/barcode/{$this->dusBarcode}?branch_id={$this->branchId}&warehouse_id={$this->warehouseId}");
        $bcRes->assertStatus(200)
            ->assertJsonPath('data.matched_unit_id', $this->dusUnitId)
            ->assertJsonPath('data.unit_id', $this->dusUnitId)
            ->assertJsonPath('data.base_unit_id', $this->baseUnitId)
            ->assertJsonPath('data.primary_barcode', $this->baseBarcode);

        $this->assertEquals(45000.0, (float) $bcRes->json('data.selling_price'));
        $this->assertEquals(4000.0, (float) $bcRes->json('data.base_unit_price'));
        $this->assertEquals(12.0, (float) $bcRes->json('data.conversion_factor'));

        // 3. Checkout dengan unit_id hasil barcode non-dasar memotong 12 unit dasar dan menggunakan harga 45000
        $checkoutRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $this->branchId,
                'warehouse_id' => $this->warehouseId,
                'offline_sale_uuid' => (string) Str::uuid(),
                'disable_rounding' => true,
                'items' => [
                    [
                        'product_variant_id' => $this->variantId,
                        'unit_id' => (int) $bcRes->json('data.matched_unit_id'),
                        'quantity' => 1,
                    ],
                ],
                'payments' => [
                    [
                        'payment_method_id' => $this->cashMethodId,
                        'tender_amount' => 50000,
                    ],
                ],
            ]);
        $checkoutRes->assertStatus(201);
        $this->assertEquals(45000.0, (float) $checkoutRes->json('data.grand_total'));

        $remaining = (float) DB::table('inventory_balances')
            ->where('warehouse_id', $this->warehouseId)
            ->where('product_variant_id', $this->variantId)
            ->value('on_hand_qty');
        $this->assertEquals(12.0, $remaining);
    }
}
