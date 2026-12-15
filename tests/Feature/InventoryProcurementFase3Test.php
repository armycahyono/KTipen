<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Inventory\Application\Services\MovingAverageCostService;
use App\Modules\Inventory\Application\Services\StockOpnameService;
use App\Modules\Procurement\Application\Services\GoodsReceiptService;
use App\Modules\Procurement\Application\Services\PurchaseOrderService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InventoryProcurementFase3Test extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;
    protected int $tenantId = 1;
    protected int $branchId;
    protected int $warehouseId;
    protected int $variantId;
    protected int $supplierId;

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

        $this->variantId = (int) DB::table('product_variants as pv')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->where('p.tenant_id', $this->tenantId)
            ->where('p.is_active', true)
            ->value('pv.id');

        if (!$this->variantId) {
            $this->markTestSkipped('Tidak ada product_variant aktif untuk tenant 1.');
        }

        $this->supplierId = (int) (DB::table('suppliers')->where('tenant_id', $this->tenantId)->value('id')
            ?: DB::table('suppliers')->insertGetId([
                'tenant_id' => $this->tenantId,
                'supplier_code' => 'SUP-TEST-' . Str::random(4),
                'name' => 'Supplier Test Fase 3',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]));
    }

    public function test_moving_average_tracks_negative_quantity_and_reconciles_on_inbound(): void
    {
        $mac = app(MovingAverageCostService::class);

        DB::table('inventory_cost_balances')->updateOrInsert(
            [
                'tenant_id' => $this->tenantId,
                'warehouse_id' => $this->warehouseId,
                'product_variant_id' => $this->variantId,
            ],
            [
                'total_quantity' => 5,
                'total_value' => 50000,
                'moving_average_cost' => 10000,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        // Keluar 8 unit saat stok 5 -> saldo kuantitas menjadi -3
        $outCost = $mac->reduceOnOutbound($this->tenantId, $this->warehouseId, $this->variantId, 8);
        $this->assertEquals(10000.0, $outCost);

        $afterOut = DB::table('inventory_cost_balances')
            ->where('tenant_id', $this->tenantId)
            ->where('warehouse_id', $this->warehouseId)
            ->where('product_variant_id', $this->variantId)
            ->first();
        $this->assertEquals(-3.0, (float) $afterOut->total_quantity);

        // Masuk 10 unit @ 15.000 -> menutup defisit -3, sisa positif 7 unit @ 15.000
        $res = $mac->recalculateOnInbound($this->tenantId, $this->warehouseId, $this->variantId, 10, 15000);
        $this->assertEquals(7.0, (float) $res['new_total_qty']);
        $this->assertEquals(15000.0, (float) $res['new_cost']);
        $this->assertEquals(105000.0, (float) $res['new_total_value']);
    }

    public function test_goods_receipt_validates_warehouse_po_item_and_over_receiving(): void
    {
        $poService = app(PurchaseOrderService::class);
        $grService = app(GoodsReceiptService::class);

        $poA = $poService->createPurchaseOrder($this->tenantId, $this->branchId, $this->supplierId, [
            ['product_variant_id' => $this->variantId, 'ordered_qty' => 10, 'unit_price' => 10000],
        ], null, null, $this->admin->id);

        $poB = $poService->createPurchaseOrder($this->tenantId, $this->branchId, $this->supplierId, [
            ['product_variant_id' => $this->variantId, 'ordered_qty' => 10, 'unit_price' => 10000],
        ], null, null, $this->admin->id);

        $poAItemId = (int) $poA->items->first()->id;
        $poBItemId = (int) $poB->items->first()->id;

        // INV-02: Gudang tenant lain ditolak
        $foreignWarehouseId = (int) DB::table('warehouses')->where('tenant_id', '!=', $this->tenantId)->value('id');
        if ($foreignWarehouseId > 0) {
            try {
                $grService->receiveFromPurchaseOrder($this->tenantId, $poA->id, $foreignWarehouseId, [
                    ['purchase_order_item_id' => $poAItemId, 'received_qty' => 5, 'unit_cost' => 10000],
                ], null, null, 0.0, $this->admin->id);
                $this->fail('Seharusnya menolak gudang milik tenant lain.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('warehouse_id', $e->errors());
            }
        }

        // INV-03: Item milik PO B tidak boleh diterima di PO A
        try {
            $grService->receiveFromPurchaseOrder($this->tenantId, $poA->id, $this->warehouseId, [
                ['purchase_order_item_id' => $poBItemId, 'received_qty' => 5, 'unit_cost' => 10000],
            ], null, null, 0.0, $this->admin->id);
            $this->fail('Seharusnya menolak item milik PO lain.');
        } catch (ModelNotFoundException $e) {
            $this->assertTrue(true);
        }

        // INV-04: Penerimaan melebihi ordered_qty (12 > 10) ditolak
        try {
            $grService->receiveFromPurchaseOrder($this->tenantId, $poA->id, $this->warehouseId, [
                ['purchase_order_item_id' => $poAItemId, 'received_qty' => 12, 'unit_cost' => 10000],
            ], null, null, 0.0, $this->admin->id);
            $this->fail('Seharusnya menolak penerimaan melebihi ordered_qty.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('received_qty', $e->errors());
        }
    }

    public function test_stock_opname_snapshot_uses_on_hand_qty_instead_of_available_qty(): void
    {
        DB::table('inventory_balances')->updateOrInsert(
            [
                'tenant_id' => $this->tenantId,
                'warehouse_id' => $this->warehouseId,
                'product_variant_id' => $this->variantId,
                'warehouse_location_id' => null,
            ],
            [
                'on_hand_qty' => 100,
                'reserved_qty' => 20,
                'available_qty' => 80,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        $opnameService = app(StockOpnameService::class);
        $stockCount = $opnameService->createSession(
            tenantId: $this->tenantId,
            warehouseId: $this->warehouseId,
            userId: $this->admin->id,
            isBlindCount: false
        );

        $item = $stockCount->items->firstWhere('product_variant_id', $this->variantId);
        $this->assertNotNull($item);
        $this->assertEquals(100.0, (float) $item->system_qty);
    }
}
