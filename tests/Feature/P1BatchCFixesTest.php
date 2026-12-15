<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use App\Modules\Finance\Application\Services\StandardCoaService;
use App\Modules\Inventory\Domain\Models\InventoryCostBalance;
use App\Modules\Procurement\Application\Services\GoodsReceiptService;
use App\Modules\Procurement\Application\Services\PurchaseOrderService;
use App\Modules\Procurement\Application\Services\SupplierInvoiceService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class P1BatchCFixesTest extends TestCase
{
    use DatabaseTransactions;

    private function seedFixture(string $suffix): array
    {
        $owner = User::factory()->create([
            'email' => "owner-p1c-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);

        $staff = User::factory()->create([
            'email' => "staff-p1c-{$suffix}@example.test",
            'role' => 'admin',
            'status' => 'active',
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko P1C {$suffix}",
            'slug' => "toko-p1c-{$suffix}",
            'business_code' => 'P1C-' . strtoupper($suffix),
            'email' => "toko-p1c-{$suffix}@example.test",
            'phone' => '081200000000',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'owner_user_id' => $owner->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branchId = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => "Cabang P1C {$suffix}",
            'branch_code' => "BR-P1C-{$suffix}",
            'branch_type' => 'store',
            'status' => 'active',
            'is_main_branch' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $warehouseId = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'name' => "Gudang P1C {$suffix}",
            'warehouse_code' => "GD-P1C-{$suffix}",
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('branch_warehouse')->insert([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'warehouse_id' => $warehouseId,
            'is_default' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $supplier1Id = DB::table('suppliers')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => "SUP1-{$suffix}",
            'name' => "Supplier Satu {$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $supplier2Id = DB::table('suppliers')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => "SUP2-{$suffix}",
            'name' => "Supplier Dua {$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $categoryId = DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Umum',
            'slug' => "umum-p1c-{$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $unitId = DB::table('units')->insertGetId([
            'tenant_id' => $tenantId,
            'unit_name' => 'Pieces',
            'unit_symbol' => 'PCS',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $product = Product::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'product_category_id' => $categoryId,
            'product_code' => "PRD-P1C-{$suffix}",
            'product_name' => "Produk P1C {$suffix}",
            'slug' => "produk-p1c-{$suffix}",
            'product_type' => 'goods',
            'is_active' => true,
        ]);

        $variant = ProductVariant::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'product_id' => $product->id,
            'variant_name' => "Varian P1C {$suffix}",
            'sku' => "VAR-P1C-{$suffix}",
            'base_unit_id' => $unitId,
            'is_default' => true,
            'is_active' => true,
        ]);

        app(StandardCoaService::class)->setupStandardAccounts($tenantId, $branchId);

        return [
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'warehouse_id' => $warehouseId,
            'owner' => $owner,
            'staff' => $staff,
            'supplier_1_id' => $supplier1Id,
            'supplier_2_id' => $supplier2Id,
            'unit_id' => $unitId,
            'variant_id' => $variant->id,
        ];
    }

    public function test_pro_01_02_03_05_06_full_procurement_controls(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $f = $this->seedFixture($sfx);

        $poService = app(PurchaseOrderService::class);
        $grService = app(GoodsReceiptService::class);
        $invService = app(SupplierInvoiceService::class);

        // PRO-01: Aktifkan kebijakan approval PO
        DB::table('tenant_settings')->insert([
            'tenant_id' => $f['tenant_id'],
            'setting_key' => 'procurement_settings',
            'setting_value' => json_encode([
                'require_po_approval' => true,
                'approval_threshold' => 50000,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $po = $poService->createPurchaseOrder(
            tenantId: $f['tenant_id'],
            branchId: $f['branch_id'],
            supplierId: $f['supplier_1_id'],
            items: [[
                'product_variant_id' => $f['variant_id'],
                'unit_id' => $f['unit_id'],
                'ordered_qty' => 10,
                'unit_price' => 10000,
            ]],
            userId: $f['staff']->id
        );

        $this->assertEquals('pending_approval', $po->status);
        $this->assertNull($po->approved_by_user_id);

        $poItemId = (int) $po->items->first()->id;

        // Penerimaan terhadap PO pending_approval harus ditolak
        $grRejectedPending = false;
        try {
            $grService->receiveFromPurchaseOrder($f['tenant_id'], $po->id, $f['warehouse_id'], [[
                'purchase_order_item_id' => $poItemId,
                'received_qty' => 6,
                'rejected_qty' => 0,
                'unit_cost' => 10000,
            ]], userId: $f['staff']->id);
        } catch (ValidationException $e) {
            $grRejectedPending = true;
        }
        $this->assertTrue($grRejectedPending, 'PO pending_approval tidak boleh diterima sebelum disetujui.');

        // Staff tidak boleh self-approve PO-nya sendiri
        $selfApproveBlocked = false;
        try {
            $poService->approvePurchaseOrder($f['tenant_id'], $po->id, $f['staff']->id);
        } catch (RuntimeException $e) {
            $selfApproveBlocked = true;
        }
        $this->assertTrue($selfApproveBlocked, 'Pembuat PO non-owner tidak boleh self-approve.');

        // Owner menyetujui PO
        $approvedPo = $poService->approvePurchaseOrder($f['tenant_id'], $po->id, $f['owner']->id);
        $this->assertEquals('approved', $approvedPo->status);
        $this->assertEquals($f['owner']->id, (int) $approvedPo->approved_by_user_id);

        // PRO-02: rejected_qty > received_qty harus ditolak
        $rejectedExceedsBlocked = false;
        try {
            $grService->receiveFromPurchaseOrder($f['tenant_id'], $po->id, $f['warehouse_id'], [[
                'purchase_order_item_id' => $poItemId,
                'received_qty' => 5,
                'rejected_qty' => 8,
                'unit_cost' => 10000,
            ]], userId: $f['staff']->id);
        } catch (ValidationException $e) {
            $rejectedExceedsBlocked = true;
        }
        $this->assertTrue($rejectedExceedsBlocked, 'rejected_qty melebihi received_qty harus ditolak.');

        // Terima 6 unit sah @ Rp10.000
        $gr = $grService->receiveFromPurchaseOrder($f['tenant_id'], $po->id, $f['warehouse_id'], [[
            'purchase_order_item_id' => $poItemId,
            'received_qty' => 6,
            'rejected_qty' => 0,
            'unit_cost' => 10000,
        ]], userId: $f['staff']->id);
        $grItemId = (int) $gr->items->first()->id;

        // PRO-06: Tambah Landed Cost Rp12.000 ke GR 6 unit -> HPP naik Rp2.000/unit menjadi Rp12.000
        $invService->recordLandedCost($f['tenant_id'], $gr->id, 'freight', 'Ongkir Ekspedisi', 12000.0, 'value');

        $updatedGrItem = DB::table('goods_receipt_items')->where('id', $grItemId)->first();
        $this->assertEquals(12000.0, (float) $updatedGrItem->unit_cost);

        $costBal = InventoryCostBalance::withoutGlobalScopes()
            ->where('tenant_id', $f['tenant_id'])
            ->where('warehouse_id', $f['warehouse_id'])
            ->where('product_variant_id', $f['variant_id'])
            ->firstOrFail();
        $this->assertEquals(12000.0, (float) $costBal->moving_average_cost);
        $this->assertEquals(72000.0, (float) $costBal->total_value);

        // PRO-05: Supplier tidak cocok dengan PO harus ditolak
        $supplierMismatchBlocked = false;
        try {
            $invService->createSupplierInvoice(
                tenantId: $f['tenant_id'],
                branchId: $f['branch_id'],
                supplierId: $f['supplier_2_id'],
                supplierInvoiceNumber: "INV-BAD-SUP-{$sfx}",
                invoiceDate: now()->toDateString(),
                dueDate: now()->addDays(14)->toDateString(),
                purchaseOrderId: $po->id,
                items: [[
                    'goods_receipt_item_id' => $grItemId,
                    'product_variant_id' => $f['variant_id'],
                    'quantity' => 6,
                    'unit_price' => 10000,
                ]],
                goodsReceiptIds: [$gr->id],
                userId: $f['owner']->id
            );
        } catch (RuntimeException $e) {
            $supplierMismatchBlocked = true;
        }
        $this->assertTrue($supplierMismatchBlocked, 'Invoice dengan supplier berbeda dari PO harus ditolak.');

        // PRO-03: 3-Way Matching menolak penagihan melebihi 6 unit yang diterima
        $overBillBlocked = false;
        try {
            $invService->createSupplierInvoice(
                tenantId: $f['tenant_id'],
                branchId: $f['branch_id'],
                supplierId: $f['supplier_1_id'],
                supplierInvoiceNumber: "INV-OVER-{$sfx}",
                invoiceDate: now()->toDateString(),
                dueDate: now()->addDays(14)->toDateString(),
                purchaseOrderId: $po->id,
                items: [[
                    'goods_receipt_item_id' => $grItemId,
                    'product_variant_id' => $f['variant_id'],
                    'quantity' => 10,
                    'unit_price' => 10000,
                ]],
                goodsReceiptIds: [$gr->id],
                userId: $f['owner']->id
            );
        } catch (RuntimeException $e) {
            $overBillBlocked = true;
        }
        $this->assertTrue($overBillBlocked, 'Penagihan melebihi kuantitas diterima pada BPB/PO harus ditolak.');

        // Penagihan 6 unit sesuai BPB berhasil & memperbarui billed_qty = 6
        $invoice = $invService->createSupplierInvoice(
            tenantId: $f['tenant_id'],
            branchId: $f['branch_id'],
            supplierId: $f['supplier_1_id'],
            supplierInvoiceNumber: "INV-OK-{$sfx}",
            invoiceDate: now()->toDateString(),
            dueDate: now()->addDays(14)->toDateString(),
            purchaseOrderId: $po->id,
            items: [[
                'goods_receipt_item_id' => $grItemId,
                'product_variant_id' => $f['variant_id'],
                'quantity' => 6,
                'unit_price' => 10000,
            ]],
            goodsReceiptIds: [$gr->id],
            userId: $f['owner']->id
        );

        $this->assertEquals(60000.0, (float) $invoice->total_amount);
        $this->assertEquals(6.0, (float) DB::table('purchase_order_items')->where('id', $poItemId)->value('billed_qty'));
    }
}
