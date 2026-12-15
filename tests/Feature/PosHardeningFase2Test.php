<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PosHardeningFase2Test extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;
    protected int $tenantId = 1;
    protected int $branchId;
    protected int $warehouseId;
    protected int $variantId;
    protected int $paymentMethodId;
    protected int $shiftId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::where('email', 'admin@salampos.id')->firstOrFail();

        $this->branchId = (int) DB::table('branches')
            ->where('tenant_id', $this->tenantId)
            ->where('status', 'active')
            ->value('id');

        $this->warehouseId = (int) DB::table('warehouses')
            ->where('tenant_id', $this->tenantId)
            ->where('branch_id', $this->branchId)
            ->where('status', 'active')
            ->value('id');

        $this->paymentMethodId = (int) DB::table('payment_methods')
            ->where('tenant_id', $this->tenantId)
            ->where('is_active', true)
            ->where('type', 'cash')
            ->value('id');

        $variant = DB::table('product_variants as pv')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->where('p.tenant_id', $this->tenantId)
            ->where('p.is_active', true)
            ->where('pv.is_active', true)
            ->select('pv.id')
            ->first();

        if (!$variant) {
            $this->markTestSkipped('Tidak ada product_variant aktif untuk tenant 1.');
        }

        $this->variantId = (int) $variant->id;

        // Pastikan stok & HPP awal terisi bersih
        DB::table('inventory_balances')->updateOrInsert(
            [
                'tenant_id' => $this->tenantId,
                'warehouse_id' => $this->warehouseId,
                'product_variant_id' => $this->variantId,
                'warehouse_location_id' => null,
            ],
            [
                'on_hand_qty' => 20,
                'reserved_qty' => 0,
                'available_qty' => 20,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        DB::table('inventory_cost_balances')->updateOrInsert(
            [
                'tenant_id' => $this->tenantId,
                'warehouse_id' => $this->warehouseId,
                'product_variant_id' => $this->variantId,
            ],
            [
                'total_quantity' => 20,
                'total_value' => 240000,
                'moving_average_cost' => 12000,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        // Pastikan ada shift aktif untuk admin (atau buat register test bila register 1 sedang dipakai user lain)
        $existingShift = DB::table('cashier_shifts')
            ->where('tenant_id', $this->tenantId)
            ->where('branch_id', $this->branchId)
            ->where('status', 'open')
            ->first();

        if ($existingShift) {
            $this->shiftId = (int) $existingShift->id;
            $this->admin = User::findOrFail((int) $existingShift->user_id);
        } else {
            $registerId = (int) DB::table('cash_registers')->insertGetId([
                'tenant_id' => $this->tenantId,
                'branch_id' => $this->branchId,
                'code' => 'REG-TEST-' . Str::random(4),
                'name' => 'Register Test Fase 2',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $res = $this->actingAs($this->admin, 'sanctum')
                ->postJson('/api/v2/pos/shifts/open', [
                    'branch_id' => $this->branchId,
                    'cash_register_id' => $registerId,
                    'opening_cash' => 200000,
                ])->assertStatus(201);
            $this->shiftId = (int) $res->json('data.id');
        }
    }

    public function test_offline_sync_uses_checkout_pipeline_deducts_stock_is_idempotent_and_does_not_autocreate_terminal(): void
    {
        $saleUuid = (string) Str::uuid();
        $unknownDevice = 'UNKNOWN-DEVICE-' . Str::random(6);
        $beforeStock = (float) DB::table('inventory_balances')
            ->where('tenant_id', $this->tenantId)
            ->where('warehouse_id', $this->warehouseId)
            ->where('product_variant_id', $this->variantId)
            ->sum('on_hand_qty');

        $payload = [
            'batch_id' => 'batch_' . time(),
            'device_id' => $unknownDevice,
            'transactions' => [[
                'offline_sale_uuid' => $saleUuid,
                'cashier_shift_id' => $this->shiftId,
                'recipient_name' => 'Pelanggan Test',
                'items' => [[
                    'product_variant_id' => $this->variantId,
                    'quantity' => 2,
                    'unit_price' => 25000,
                ]],
                'payments' => [[
                    'payment_method_id' => $this->paymentMethodId,
                    'tender_amount' => 500000,
                ]],
            ]],
        ];

        // SEC-13: Perangkat tak terdaftar ditolak 403 & terminal tidak dibuat otomatis
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v2/pos/sync/batch', $payload)
            ->assertStatus(403);

        $this->assertDatabaseMissing('pos_terminals', [
            'tenant_id' => $this->tenantId,
            'terminal_code' => $unknownDevice,
        ]);

        // Daftarkan terminal resmi lalu sync ulang -> sukses 200
        $registeredCode = 'TERM-VALID-' . Str::random(4);
        DB::table('pos_terminals')->insert([
            'tenant_id' => $this->tenantId,
            'branch_id' => $this->branchId,
            'terminal_code' => $registeredCode,
            'terminal_name' => 'Terminal Resmi Test',
            'device_identifier' => $registeredCode,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $payload['device_id'] = $registeredCode;

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v2/pos/sync/batch', $payload)
            ->assertStatus(200)
            ->assertJsonPath('data.processed_count', 1)
            ->assertJsonPath('data.failed_count', 0);

        // POS-02: Stok berkurang melalui InventoryService
        $afterStock = (float) DB::table('inventory_balances')
            ->where('tenant_id', $this->tenantId)
            ->where('warehouse_id', $this->warehouseId)
            ->where('product_variant_id', $this->variantId)
            ->sum('on_hand_qty');
        $this->assertEquals($beforeStock - 2, $afterStock);

        // Retry sync yang sama -> idempotent, stok tidak terpotong dua kali
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v2/pos/sync/batch', $payload)
            ->assertStatus(200)
            ->assertJsonPath('data.processed_count', 1);

        $afterRetryStock = (float) DB::table('inventory_balances')
            ->where('tenant_id', $this->tenantId)
            ->where('warehouse_id', $this->warehouseId)
            ->where('product_variant_id', $this->variantId)
            ->sum('on_hand_qty');
        $this->assertEquals($afterStock, $afterRetryStock);
        $this->assertEquals(1, DB::table('sales')->where('tenant_id', $this->tenantId)->where('offline_sale_uuid', $saleUuid)->count());

        // POS-07: UUID tidak valid ditolak 422
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v2/pos/sync/batch', [
                'batch_id' => 'batch_invalid',
                'transactions' => [[
                    'offline_sale_uuid' => 'not-a-valid-uuid',
                    'items' => [['product_variant_id' => $this->variantId, 'quantity' => 1]],
                ]],
            ])->assertStatus(422);
    }

    public function test_checkout_rejects_underpayment_without_tempo_and_return_preserves_moving_average_cost(): void
    {
        // POS-01: Pembayaran kurang tanpa metode tempo wajib ditolak 422
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v2/pos/checkout', [
                'cashier_shift_id' => $this->shiftId,
                'warehouse_id' => $this->warehouseId,
                'items' => [['product_variant_id' => $this->variantId, 'quantity' => 1, 'unit_price' => 25000]],
                'payments' => [['payment_method_id' => $this->paymentMethodId, 'tender_amount' => 1]],
            ])->assertStatus(422);

        // Checkout normal 2 unit lalu retur 1 unit
        $checkoutRes = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v2/pos/checkout', [
                'cashier_shift_id' => $this->shiftId,
                'warehouse_id' => $this->warehouseId,
                'recipient_name' => 'Pelanggan Test',
                'items' => [['product_variant_id' => $this->variantId, 'quantity' => 2, 'unit_price' => 25000]],
                'payments' => [['payment_method_id' => $this->paymentMethodId, 'tender_amount' => 1000000]],
            ])->assertStatus(201);

        $saleId = (int) $checkoutRes->json('data.id');
        $saleItemId = (int) $checkoutRes->json('data.items.0.id');

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v2/pos/returns', [
                'sale_id' => $saleId,
                'refund_method' => 'cash',
                'reason' => 'Uji HPP retur',
                'items' => [['sale_item_id' => $saleItemId, 'quantity' => 1]],
            ])->assertStatus(201);

        // POS-03: Moving Average Cost tetap 12000, tidak turun menjadi 0 atau terdistorsi oleh unitCost=0
        $macAfterReturn = (float) DB::table('inventory_cost_balances')
            ->where('tenant_id', $this->tenantId)
            ->where('warehouse_id', $this->warehouseId)
            ->where('product_variant_id', $this->variantId)
            ->value('moving_average_cost');

        $this->assertEquals(12000.0, round($macAfterReturn, 2));
    }
}
