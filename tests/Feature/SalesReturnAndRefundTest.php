<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SalesReturnAndRefundTest extends TestCase
{
    protected string $token;
    protected int $tenantId = 1;
    protected int $branchId = 1;

    protected function setUp(): void
    {
        parent::setUp();

        // Autentikasi kasir
        $response = $this->postJson('/api/v2/auth/login', [
            'email' => 'kasir@salampos.id',
            'password' => 'password123',
        ]);

        $response->assertStatus(200);
        $this->token = $response->json('data.token');
    }

    /**
     * Helper untuk membuat transaksi penjualan baru
     */
    protected function createSale(): array
    {
        // Pastikan shift aktif
        $currentShift = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/pos/shifts/current');
        $shiftId = $currentShift->json('data.id');
        if (!$shiftId) {
            $open = $this->withHeader('Authorization', "Bearer {$this->token}")
                ->postJson('/api/v2/pos/shifts/open', [
                    'branch_id' => 1,
                    'cash_register_id' => 1,
                    'opening_cash' => 200000.0,
                ]);
            $shiftId = $open->json('data.id');
        }

        $variantId = (int) DB::table('product_variants')
            ->where('tenant_id', $this->tenantId)
            ->orderBy('id')
            ->value('id');
        $this->assertGreaterThan(0, $variantId);

        // Top up stok
        DB::table('inventory_balances')
            ->where('warehouse_id', 1)
            ->where('product_variant_id', $variantId)
            ->update(['available_qty' => 50, 'on_hand_qty' => 50, 'reserved_qty' => 0]);

        $checkoutRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/checkout', [
                'cashier_shift_id' => $shiftId,
                'items' => [
                    [
                        'product_variant_id' => $variantId,
                        'quantity' => 2,
                        'unit_price' => 74000.0,
                    ],
                ],
                'payments' => [
                    [
                        'payment_method_id' => 1,
                        'tender_amount' => 200000.0,
                    ],
                ],
            ]);

        $checkoutRes->assertStatus(201);
        return $checkoutRes->json('data');
    }

    /**
     * Test 1: Cari faktur penjualan untuk retur
     */
    public function test_can_lookup_sale_by_invoice(): void
    {
        $sale = $this->createSale();
        $invoice = $sale['invoice_number'];

        $response = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson("/api/v2/pos/returns/lookup?invoice_number={$invoice}");

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.invoice_number', $invoice);

        $items = $response->json('data.items');
        $this->assertNotEmpty($items);
        $this->assertEquals(2, $items[0]['max_returnable_qty']);
    }

    /**
     * Test 2: Eksekusi retur penjualan, pengembalian dana, dan restorasi stok
     */
    public function test_can_process_sales_return_and_restore_stock(): void
    {
        $sale = $this->createSale();
        $saleId = $sale['id'];
        $saleItemId = $sale['items'][0]['id'];

        $variantId = (int) $sale['items'][0]['product_variant_id'];

        $initialStock = (float) DB::table('inventory_balances')
            ->where('warehouse_id', 1)
            ->where('product_variant_id', $variantId)
            ->value('available_qty');

        // Retur 1 unit barang
        $response = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/returns', [
                'sale_id' => $saleId,
                'refund_method' => 'cash',
                'reason' => 'Barang kemasan penyok',
                'supervisor_pin' => 'password123',
                'items' => [
                    [
                        'sale_item_id' => $saleItemId,
                        'quantity' => 1,
                        'return_reason' => 'Kemasan rusak',
                    ],
                ],
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('status', 'success');

        $expectedUnitRefund = (float) $sale['items'][0]['unit_price'];
        $returnData = $response->json('data');
        $this->assertArrayHasKey('return_number', $returnData);
        $this->assertEquals('completed', $returnData['status']);
        $this->assertEquals($expectedUnitRefund, (float) $returnData['total_refund_amount']);

        // Verifikasi stok bertambah kembali +1 unit
        $newStock = (float) DB::table('inventory_balances')
            ->where('warehouse_id', 1)
            ->where('product_variant_id', $variantId)
            ->value('available_qty');

        $this->assertEquals($initialStock + 1, $newStock);

        // Verifikasi PaymentRefund tercatat
        $refund = DB::table('payment_refunds')->where('sale_id', $saleId)->first();
        $this->assertNotNull($refund);
        $this->assertEquals($expectedUnitRefund, (float) $refund->refund_amount);
        $this->assertEquals('cash', $refund->refund_method);
    }

    /**
     * Test 3: Validasi retur tidak boleh melebihi sisa pembelian
     */
    public function test_cannot_return_more_than_purchased_qty(): void
    {
        $sale = $this->createSale();
        $saleId = $sale['id'];
        $saleItemId = $sale['items'][0]['id'];

        // Coba retur 5 unit padahal hanya beli 2 unit
        $response = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/returns', [
                'sale_id' => $saleId,
                'refund_method' => 'cash',
                'reason' => 'Tes kelebihan retur',
                'supervisor_pin' => 'password123',
                'items' => [
                    [
                        'sale_item_id' => $saleItemId,
                        'quantity' => 5,
                    ],
                ],
            ]);

        $response->assertStatus(422);
    }
}
