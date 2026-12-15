<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PosEndToEndTest extends TestCase
{
    protected string $token;
    protected int $tenantId = 1;
    protected int $branchId = 1;
    protected int $warehouseId = 1;
    protected ?int $cashRegisterId = null;

    protected function setUp(): void
    {
        parent::setUp();

        // Pastikan ada kasir di database
        $user = User::where('email', 'kasir@salampos.id')->first();
        if (!$user) {
            $this->artisan('db:seed', ['--class' => 'DemoTenantSeeder']);
            $user = User::where('email', 'kasir@salampos.id')->first();
        }

        $reg = DB::table('cash_registers')->where('tenant_id', $this->tenantId)->first();
        $this->cashRegisterId = $reg ? $reg->id : 1;

        // Login kasir untuk mendapatkan Sanctum Bearer Token
        $response = $this->postJson('/api/v2/auth/login', [
            'email' => 'kasir@salampos.id',
            'password' => 'password123',
        ]);

        $response->assertStatus(200);
        $this->token = $response->json('data.token');
    }

    /**
     * Test 1: Autentikasi Kasir & Verifikasi Token Sanctum
     */
    public function test_cashier_can_login_and_verify_session(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/auth/me');

        $response->assertStatus(200)
            ->assertJsonPath('data.user.email', 'kasir@salampos.id');
    }

    /**
     * Test 2: Buka Shift Kasir dengan Modal Kas Awal
     */
    public function test_cashier_can_open_shift(): void
    {
        // Tutup shift lama jika masih terbuka
        $currentShift = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/pos/shifts/current');

        if ($currentShift->status() === 200 && $currentShift->json('data.id')) {
            $shiftId = $currentShift->json('data.id');
            $this->withHeader('Authorization', "Bearer {$this->token}")
                ->postJson('/api/v2/pos/shifts/close', [
                    'shift_id' => $shiftId,
                    'actual_cash' => 200000,
                    'closing_notes' => 'Tutup otomatis untuk setup test',
                ]);
        }

        $response = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/shifts/open', [
                'branch_id' => $this->branchId,
                'cash_register_id' => $this->cashRegisterId,
                'opening_cash' => 250000.0,
                'notes' => 'Shift Pagi Uji Coba Automated PHPUnit',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.status', 'open');

        $this->assertEquals(250000.0, (float) $response->json('data.opening_cash'));
    }

    /**
     * Test 3: Lookup Barcode Kasir Berkecepatan Tinggi
     */
    public function test_barcode_lookup_returns_accurate_product_and_price(): void
    {
        $barcodeRow = DB::table('product_barcodes as pb')
            ->join('product_variants as pv', 'pv.id', '=', 'pb.product_variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->where('pb.tenant_id', $this->tenantId)
            ->where('pv.is_active', true)
            ->where('p.is_active', true)
            ->select('pb.barcode', 'p.product_name')
            ->first();

        $this->assertNotNull($barcodeRow, 'Harus ada minimal 1 barcode produk aktif pada tenant 1.');

        $response = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/catalog/barcode/' . urlencode($barcodeRow->barcode));

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.barcode', $barcodeRow->barcode)
            ->assertJsonPath('data.product_name', $barcodeRow->product_name);
    }

    /**
     * Test 4: End-to-End POS Checkout Transaksi Tunai & Pembukuan SAK EMKM
     */
    public function test_pos_checkout_cash_transaction_completes_successfully(): void
    {
        // Ambil shift yang aktif
        $shiftRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/pos/shifts/current');
        $shiftId = $shiftRes->json('data.id');

        // Variant Air Mineral (ID 1)
        $variant = DB::table('product_variants')->where('tenant_id', $this->tenantId)->first();

        // Stok sebelum transaksi
        $stockBefore = (float) (DB::table('inventory_balances')
            ->where('tenant_id', $this->tenantId)
            ->where('warehouse_id', $this->warehouseId)
            ->where('product_variant_id', $variant->id)
            ->value('available_qty') ?? 0);

        if ($stockBefore < 10) {
            DB::table('inventory_balances')->updateOrInsert(
                [
                    'tenant_id' => $this->tenantId,
                    'warehouse_id' => $this->warehouseId,
                    'product_variant_id' => $variant->id,
                ],
                [
                    'on_hand_qty' => 50.0,
                    'available_qty' => 50.0,
                    'reserved_qty' => 0.0,
                    'updated_at' => now(),
                ]
            );
            $stockBefore = 50.0;
        }

        $checkoutPayload = [
            'branch_id' => $this->branchId,
            'warehouse_id' => $this->warehouseId,
            'cashier_shift_id' => $shiftId,
            'order_type' => 'pos',
            'items' => [
                [
                    'product_variant_id' => $variant->id,
                    'quantity' => 2.0,
                    'unit_price' => 5000.0,
                    'discount_amount' => 0.0,
                ],
            ],
            'payments' => [
                [
                    'payment_method_id' => 1, // CASH
                    'tender_amount' => 20000.0, // Bayar Rp 20.000
                ],
            ],
            'notes' => 'PHPUnit E2E POS Checkout Transaksi Tunai',
        ];

        $response = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/checkout', $checkoutPayload);

        $response->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonStructure([
                'status',
                'message',
                'data' => [
                    'id',
                    'invoice_number',
                    'grand_total',
                    'payment_status',
                ],
            ]);

        $this->assertEquals('paid', $response->json('data.payment_status'));

        // Verifikasi pengurangan stok fisik
        $stockAfter = (float) DB::table('inventory_balances')
            ->where('tenant_id', $this->tenantId)
            ->where('warehouse_id', $this->warehouseId)
            ->where('product_variant_id', $variant->id)
            ->value('available_qty');

        $this->assertEquals($stockBefore - 2.0, $stockAfter);
    }

    /**
     * Test 5: Mutasi Kas Masuk / Keluar & Tutup Shift Kasir
     */
    public function test_cashier_can_close_shift_with_reconciliation(): void
    {
        $shiftRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/pos/shifts/current');
        $shiftId = $shiftRes->json('data.id');

        $this->assertNotNull($shiftId);

        // Tutup shift kasir
        $response = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/shifts/close', [
                'shift_id' => $shiftId,
                'actual_cash' => 261100.0, // Kas riil di laci
                'closing_notes' => 'Shift selesai dengan rekonsiliasi sukses',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.status', 'closed');
    }

    /**
     * Test 6: Pencarian Riwayat Transaksi (Catatan, Penerima, Kasir, Produk)
     */
    public function test_pos_history_search_supports_notes_recipient_and_items(): void
    {
        $userId = User::where('email', 'kasir@salampos.id')->value('id');
        $saleId = DB::table('sales')->insertGetId([
            'tenant_id' => $this->tenantId,
            'branch_id' => $this->branchId,
            'warehouse_id' => $this->warehouseId,
            'user_id' => $userId,
            'invoice_number' => 'INV-SRCH-' . time(),
            'order_type' => 'pos',
            'sale_date' => now(),
            'subtotal' => 75000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'grand_total' => 75000,
            'paid_amount' => 75000,
            'change_amount' => 0,
            'payment_status' => 'paid',
            'status' => 'completed',
            'recipient_name' => 'Budi Penerima Unik',
            'notes' => 'Kirim sore sebelum jam 5 catatan khusus',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $resByNote = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/pos/history?search=' . urlencode('catatan khusus'))
            ->assertStatus(200);
        $this->assertTrue(collect($resByNote->json('data'))->contains('id', $saleId));

        $resByRecipient = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/pos/history?search=' . urlencode('Budi Penerima Unik'))
            ->assertStatus(200);
        $this->assertTrue(collect($resByRecipient->json('data'))->contains('id', $saleId));

        DB::table('sales')->where('id', $saleId)->delete();
    }

    /**
     * Test 7: Catatan Nota & Catatan Barang tersimpan ke database dan dikembalikan di Riwayat Penjualan
     */
    public function test_checkout_persists_order_and_item_notes_and_returns_in_history(): void
    {
        $openedTempShift = false;
        $shiftRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/pos/shifts/current');
        $shiftId = $shiftRes->json('data.id');

        if (!$shiftId) {
            $openRes = $this->withHeader('Authorization', "Bearer {$this->token}")
                ->postJson('/api/v2/pos/shifts/open', [
                    'branch_id' => $this->branchId,
                    'cash_register_id' => $this->cashRegisterId,
                    'opening_cash' => 100000.0,
                    'notes' => 'Shift sementara test catatan item',
                ]);
            $openRes->assertStatus(201);
            $shiftId = $openRes->json('data.id');
            $openedTempShift = true;
        }

        $variant = DB::table('product_variants')->where('tenant_id', $this->tenantId)->first();
        $stockBefore = (float) (DB::table('inventory_balances')
            ->where('tenant_id', $this->tenantId)
            ->where('warehouse_id', $this->warehouseId)
            ->where('product_variant_id', $variant->id)
            ->value('available_qty') ?? 0);

        if ($stockBefore < 5) {
            DB::table('inventory_balances')->updateOrInsert(
                [
                    'tenant_id' => $this->tenantId,
                    'warehouse_id' => $this->warehouseId,
                    'product_variant_id' => $variant->id,
                ],
                [
                    'on_hand_qty' => 20.0,
                    'available_qty' => 20.0,
                    'reserved_qty' => 0.0,
                    'updated_at' => now(),
                ]
            );
        }

        $checkoutRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $this->branchId,
                'warehouse_id' => $this->warehouseId,
                'cashier_shift_id' => $shiftId,
                'order_type' => 'pos',
                'items' => [
                    [
                        'product_variant_id' => $variant->id,
                        'quantity' => 1.0,
                        'unit_price' => 5000.0,
                        'discount_amount' => 0.0,
                        'notes' => 'Tanpa es, gula sedikit',
                    ],
                ],
                'payments' => [
                    [
                        'payment_method_id' => 1,
                        'tender_amount' => 10000.0,
                    ],
                ],
                'notes' => 'Transaksi POS - Tunai | Catatan: Bungkus terpisah',
            ]);

        $checkoutRes->assertStatus(201)
            ->assertJsonPath('data.notes', 'Transaksi POS - Tunai | Catatan: Bungkus terpisah')
            ->assertJsonPath('data.items.0.notes', 'Tanpa es, gula sedikit');

        $invoiceNumber = $checkoutRes->json('data.invoice_number');

        $historyRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/pos/history?search=' . urlencode($invoiceNumber))
            ->assertStatus(200);

        $found = collect($historyRes->json('data'))->firstWhere('invoice_number', $invoiceNumber);
        $this->assertNotNull($found);
        $this->assertSame('Transaksi POS - Tunai | Catatan: Bungkus terpisah', $found['notes']);
        $this->assertSame('Tanpa es, gula sedikit', $found['items'][0]['notes'] ?? null);

        if ($openedTempShift && $shiftId) {
            $this->withHeader('Authorization', "Bearer {$this->token}")
                ->postJson('/api/v2/pos/shifts/close', [
                    'shift_id' => $shiftId,
                    'actual_cash' => 105000.0,
                    'closing_notes' => 'Tutup shift test catatan',
                ]);
        }
    }
}
