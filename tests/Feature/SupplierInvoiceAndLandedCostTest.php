<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SupplierInvoiceAndLandedCostTest extends TestCase
{
    protected string $token;
    protected int $tenantId = 1;
    protected int $branchId = 1;
    protected int $warehouseId = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $response = $this->postJson('/api/v2/auth/login', [
            'email' => 'owner@salampos.id',
            'password' => 'password123',
        ]);

        $response->assertStatus(200);
        $this->token = $response->json('data.token');
    }

    /**
     * Test 1: Penerimaan Barang (GRN) dengan Alokasi Landed Cost ke Biaya Satuan
     */
    public function test_can_create_goods_receipt_with_landed_cost_allocation(): void
    {
        // 1. Buat Supplier
        $supplier = DB::table('suppliers')->where('tenant_id', $this->tenantId)->first();
        if (!$supplier) {
            $supplierId = DB::table('suppliers')->insertGetId([
                'tenant_id' => $this->tenantId,
                'code' => 'SUPP-LC-01',
                'name' => 'PT Distribusi Kargo Sejahtera',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            $supplierId = $supplier->id;
        }

        $variantId = (int) DB::table('product_variants')
            ->where('tenant_id', $this->tenantId)
            ->orderBy('id')
            ->value('id');
        $this->assertGreaterThan(0, $variantId);

        // 2. Buat PO
        $poRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/procurement/orders', [
                'supplier_id' => $supplierId,
                'notes' => 'PO untuk pengujian landed cost',
                'items' => [
                    [
                        'product_variant_id' => $variantId,
                        'ordered_qty' => 10,
                        'unit_price' => 50000.0, // total 500,000
                    ],
                ],
            ]);

        $poRes->assertStatus(201);
        $poId = $poRes->json('data.id');
        $poItemId = $poRes->json('data.items.0.id');

        // 3. Terima Barang dengan Landed Cost Rp 50,000
        $grRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/procurement/receipts', [
                'purchase_order_id' => $poId,
                'warehouse_id' => $this->warehouseId,
                'delivery_order_number' => 'SJ-LC-9988',
                'landed_cost' => 50000.0, // Tambahan biaya kargo
                'items' => [
                    [
                        'purchase_order_item_id' => $poItemId,
                        'received_qty' => 10,
                        'rejected_qty' => 0,
                        'unit_cost' => 50000.0,
                    ],
                ],
            ]);

        $grRes->assertStatus(201)
            ->assertJsonPath('status', 'success');

        $grId = $grRes->json('data.id');
        $grItemId = $grRes->json('data.items.0.id');

        // Biaya pokok per unit menjadi 50,000 + (50,000 / 10) = 55,000
        $this->assertEquals(55000.0, (float) $grRes->json('data.items.0.unit_cost'));

        // Cek tabel purchase_landed_costs
        $this->assertDatabaseHas('purchase_landed_costs', [
            'tenant_id' => $this->tenantId,
            'goods_receipt_id' => $grId,
            'amount' => 50000.0,
        ]);

        // Cek tabel purchase_landed_cost_allocations
        $this->assertDatabaseHas('purchase_landed_cost_allocations', [
            'tenant_id' => $this->tenantId,
            'goods_receipt_item_id' => $grItemId,
            'allocated_amount' => 50000.0,
        ]);
    }

    /**
     * Test 2: Catat Faktur Tagihan Supplier (3-Way Matching) dan otomatis buat Utang Usaha (Accounts Payable)
     */
    public function test_can_create_supplier_invoice_and_create_payable(): void
    {
        // 1. Supplier
        $supplier = DB::table('suppliers')->where('tenant_id', $this->tenantId)->first();
        $supplierId = $supplier->id;

        $variantId = (int) DB::table('product_variants')
            ->where('tenant_id', $this->tenantId)
            ->orderBy('id')
            ->value('id');
        $this->assertGreaterThan(0, $variantId);

        // 2. Buat PO & GRN
        $poRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/procurement/orders', [
                'supplier_id' => $supplierId,
                'notes' => 'PO untuk invoice matching test',
                'items' => [
                    [
                        'product_variant_id' => $variantId,
                        'ordered_qty' => 20,
                        'unit_price' => 25000.0, // 500,000
                    ],
                ],
            ]);
        $poId = $poRes->json('data.id');
        $poItemId = $poRes->json('data.items.0.id');

        $grRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/procurement/receipts', [
                'purchase_order_id' => $poId,
                'warehouse_id' => $this->warehouseId,
                'delivery_order_number' => 'DO-MATCH-1234',
                'items' => [
                    [
                        'purchase_order_item_id' => $poItemId,
                        'received_qty' => 20,
                        'rejected_qty' => 0,
                    ],
                ],
            ]);
        $grId = $grRes->json('data.id');
        $grItemId = $grRes->json('data.items.0.id');

        // 3. Terbitkan Faktur Tagihan Supplier (Supplier Invoice)
        $invoiceRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/procurement/invoices', [
                'supplier_id' => $supplierId,
                'supplier_invoice_number' => 'INV-IND-2026/0091',
                'invoice_date' => now()->toDateString(),
                'due_date' => now()->addDays(30)->toDateString(),
                'purchase_order_id' => $poId,
                'goods_receipt_ids' => [$grId],
                'discount_amount' => 10000.0,
                'tax_amount' => 53900.0, // 11% PPN
                'notes' => 'Faktur resmi pengadaan barang',
                'items' => [
                    [
                        'goods_receipt_item_id' => $grItemId,
                        'product_variant_id' => $variantId,
                        'quantity' => 20,
                        'unit_price' => 25000.0,
                    ],
                ],
            ]);

        $invoiceRes->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.status', 'unpaid');

        $invoiceData = $invoiceRes->json('data');
        $invoiceId = $invoiceData['id'];

        // Subtotal = 500,000; Total = 500,000 - 10,000 + 53,900 = 543,900
        $this->assertEquals(543900.0, (float) $invoiceData['total_amount']);
        $this->assertEquals(543900.0, (float) $invoiceData['outstanding_amount']);

        // Verifikasi tabel payables (Accounts Payable) di Modul Keuangan
        $this->assertDatabaseHas('payables', [
            'tenant_id' => $this->tenantId,
            'supplier_id' => $supplierId,
            'supplier_invoice_id' => $invoiceId,
            'original_amount' => 543900.0,
            'status' => 'unpaid',
        ]);

        // Verifikasi pivot supplier_invoice_receipts
        $this->assertDatabaseHas('supplier_invoice_receipts', [
            'tenant_id' => $this->tenantId,
            'supplier_invoice_id' => $invoiceId,
            'goods_receipt_id' => $grId,
        ]);
    }

    /**
     * Test 3: Query daftar dan detail Faktur Tagihan Supplier
     */
    public function test_can_query_supplier_invoices_and_detail(): void
    {
        // 1. List
        $listRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/procurement/invoices');

        $listRes->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $items = $listRes->json('data.data');
        $this->assertIsArray($items);
        $this->assertNotEmpty($items);

        $firstId = $items[0]['id'];

        // 2. Detail
        $detailRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson("/api/v2/procurement/invoices/{$firstId}");

        $detailRes->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.id', $firstId);

        $this->assertArrayHasKey('supplier', $detailRes->json('data'));
        $this->assertArrayHasKey('items', $detailRes->json('data'));
        $this->assertArrayHasKey('payable', $detailRes->json('data'));
    }
}
