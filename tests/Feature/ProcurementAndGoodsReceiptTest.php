<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProcurementAndGoodsReceiptTest extends TestCase
{
    protected string $token;
    protected int $tenantId = 1;
    protected int $branchId = 1;

    protected function setUp(): void
    {
        parent::setUp();

        // Autentikasi owner/admin
        $response = $this->postJson('/api/v2/auth/login', [
            'email' => 'owner@salampos.id',
            'password' => 'password123',
        ]);

        $response->assertStatus(200);
        $this->token = $response->json('data.token');
    }

    /**
     * Test 1: Mendaftarkan dan melihat daftar rekanan supplier
     */
    public function test_can_list_and_create_suppliers(): void
    {
        // 1. Create supplier
        $createRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/procurement/suppliers', [
                'name' => 'PT Indofood Makmur Mandiri',
                'company_name' => 'Indofood Group Tbk',
                'phone' => '081233445566',
                'email' => 'sales@indofood-mandiri.com',
                'address' => 'Kawasan Industri Cikarang Blok C-10',
                'payment_terms_days' => 30,
                'credit_limit' => 25000000.0,
            ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('status', 'success');

        $supplierId = $createRes->json('data.id');
        $this->assertNotNull($supplierId);

        // 2. Query list of suppliers
        $listRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/procurement/suppliers');

        $listRes->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $suppliers = $listRes->json('data.data');
        $this->assertIsArray($suppliers);
        $this->assertNotEmpty($suppliers);
    }

    /**
     * Test 2: Menerbitkan Purchase Order (PO) ke Supplier
     */
    public function test_can_create_purchase_order(): void
    {
        // Pastikan supplier ada
        $supplier = DB::table('suppliers')->where('tenant_id', $this->tenantId)->first();
        if (!$supplier) {
            $supplierId = DB::table('suppliers')->insertGetId([
                'tenant_id' => $this->tenantId,
                'code' => 'SUPP-TEST-001',
                'name' => 'CV Sumber Makmur',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            $supplierId = $supplier->id;
        }

        $variantIds = DB::table('product_variants')
            ->where('tenant_id', $this->tenantId)
            ->orderBy('id')
            ->limit(2)
            ->pluck('id')
            ->all();
        $this->assertCount(2, $variantIds);

        $poRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/procurement/orders', [
                'supplier_id' => $supplierId,
                'expected_delivery_date' => now()->addDays(3)->toDateString(),
                'notes' => 'Pengiriman barang pesanan rutin',
                'items' => [
                    [
                        'product_variant_id' => $variantIds[0],
                        'ordered_qty' => 50,
                        'unit_price' => 12000.0,
                    ],
                    [
                        'product_variant_id' => $variantIds[1],
                        'ordered_qty' => 20,
                        'unit_price' => 28000.0,
                    ],
                ],
            ]);

        $poRes->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.status', 'approved');

        $poData = $poRes->json('data');
        $this->assertNotEmpty($poData['po_number']);
        $this->assertEquals(2, count($poData['items']));
        $this->assertEquals((50 * 12000.0) + (20 * 28000.0), (float) $poData['total_amount']);

        // Check query orders list
        $ordersRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/procurement/orders');

        $ordersRes->assertStatus(200)
            ->assertJsonPath('status', 'success');
        $this->assertNotEmpty($ordersRes->json('data.data'));
    }

    /**
     * Test 3: Menerima barang fisik (Goods Receipt), alokasi Landed Cost, dan update saldo kartu stok FIFO
     */
    public function test_can_receive_goods_and_update_inventory(): void
    {
        // 1. Buat PO baru
        $supplier = DB::table('suppliers')->where('tenant_id', $this->tenantId)->first();
        $supplierId = $supplier ? $supplier->id : 1;

        $variantId = (int) DB::table('product_variants')
            ->where('tenant_id', $this->tenantId)
            ->orderBy('id')
            ->value('id');
        $this->assertGreaterThan(0, $variantId);

        $poRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/procurement/orders', [
                'supplier_id' => $supplierId,
                'items' => [
                    [
                        'product_variant_id' => $variantId,
                        'ordered_qty' => 25,
                        'unit_price' => 15000.0,
                    ],
                ],
            ]);

        $poRes->assertStatus(201);
        $poId = $poRes->json('data.id');
        $poItemId = $poRes->json('data.items.0.id');

        // Catat stok awal gudang 1
        $initialBalance = (float) (DB::table('inventory_balances')
            ->where('tenant_id', $this->tenantId)
            ->where('warehouse_id', 1)
            ->where('product_variant_id', $variantId)
            ->value('on_hand_qty') ?? 0);

        // 2. Terima barang fisik (GRN) sebagian (misal 25 qty) dengan landed cost ongkir 25.000
        $receiptRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/procurement/receipts', [
                'purchase_order_id' => $poId,
                'warehouse_id' => 1,
                'delivery_order_number' => 'DO-INDO-2026/999',
                'landed_cost' => 25000.0,
                'notes' => 'Barang fisik diterima dalam kondisi utuh dan segel baik',
                'items' => [
                    [
                        'purchase_order_item_id' => $poItemId,
                        'received_qty' => 25,
                        'rejected_qty' => 0,
                        'unit_cost' => 15000.0,
                    ],
                ],
            ]);

        $receiptRes->assertStatus(201)
            ->assertJsonPath('status', 'success');

        $receiptId = $receiptRes->json('data.id');
        $this->assertNotNull($receiptId);

        // 3. Verifikasi saldo kartu stok gudang 1 bertambah 25
        $updatedBalance = (float) DB::table('inventory_balances')
            ->where('tenant_id', $this->tenantId)
            ->where('warehouse_id', 1)
            ->where('product_variant_id', $variantId)
            ->value('on_hand_qty');

        $this->assertEquals($initialBalance + 25, $updatedBalance);

        // 4. Verifikasi status PO berubah menjadi fully_received
        $updatedPo = DB::table('purchase_orders')->where('id', $poId)->first();
        $this->assertEquals('fully_received', $updatedPo->status);

        // 5. Verifikasi riwayat penerimaan barang (GET /receipts)
        $listReceiptsRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/procurement/receipts');

        $listReceiptsRes->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $receipts = $listReceiptsRes->json('data.data');
        $this->assertNotEmpty($receipts);
        $this->assertEquals('DO-INDO-2026/999', $receipts[0]['delivery_order_number']);
    }

    /**
     * Test 4: Edit, nonaktifkan, detail riwayat, dan hard delete supplier tanpa transaksi
     */
    public function test_can_update_toggle_and_hard_delete_supplier_only_when_no_transactions(): void
    {
        // 1. Buat supplier baru tanpa transaksi
        $createRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/procurement/suppliers', [
                'name' => 'Supplier Salah Ketik',
                'company_name' => 'PT Salah Ketik',
                'payment_terms_days' => 14,
                'credit_limit' => 5000000,
            ]);
        $createRes->assertStatus(201);
        $supplierId = (int) $createRes->json('data.id');

        // 2. Edit data supplier
        $this->withHeader('Authorization', "Bearer {$this->token}")
            ->putJson("/api/v2/procurement/suppliers/{$supplierId}", [
                'name' => 'Supplier Diperbaiki',
                'company_name' => 'PT Diperbaiki Jaya',
                'payment_terms_days' => 30,
                'credit_limit' => 15000000,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Supplier Diperbaiki');

        // 3. Cek detail & flag can_hard_delete = true
        $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson("/api/v2/procurement/suppliers/{$supplierId}")
            ->assertStatus(200)
            ->assertJsonPath('data.summary.can_hard_delete', true);

        // 4. Toggle nonaktif & aktifkan kembali
        $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson("/api/v2/procurement/suppliers/{$supplierId}/toggle-status")
            ->assertStatus(200)
            ->assertJsonPath('data.is_active', false);

        $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson("/api/v2/procurement/suppliers/{$supplierId}/toggle-status")
            ->assertStatus(200)
            ->assertJsonPath('data.is_active', true);

        // 5. Hard delete berhasil karena belum ada transaksi
        $this->withHeader('Authorization', "Bearer {$this->token}")
            ->deleteJson("/api/v2/procurement/suppliers/{$supplierId}")
            ->assertStatus(200);

        $this->assertNull(DB::table('suppliers')->where('id', $supplierId)->first());

        // 6. Supplier yang sudah punya PO tidak boleh di-hard-delete (422)
        $existingPoSupplierId = (int) DB::table('purchase_orders')
            ->where('tenant_id', $this->tenantId)
            ->value('supplier_id');

        if ($existingPoSupplierId > 0) {
            $this->withHeader('Authorization', "Bearer {$this->token}")
                ->deleteJson("/api/v2/procurement/suppliers/{$existingPoSupplierId}")
                ->assertStatus(422)
                ->assertJsonPath('error_code', 'ERR_SUPPLIER_HAS_TRANSACTIONS');
        }
    }
}
