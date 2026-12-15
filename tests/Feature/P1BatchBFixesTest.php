<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use App\Modules\Inventory\Application\Services\MovingAverageCostService;
use App\Modules\Inventory\Application\Services\StockOpnameService;
use App\Modules\Inventory\Domain\Models\InventoryCostBalance;
use App\Modules\Inventory\Domain\Models\StockCount;
use App\Modules\Procurement\Application\Services\SupplierInvoiceService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class P1BatchBFixesTest extends TestCase
{
    use DatabaseTransactions;

    private function seedFixture(string $suffix): array
    {
        $owner = User::factory()->create([
            'email' => "owner-p1b-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko P1B {$suffix}",
            'slug' => "toko-p1b-{$suffix}",
            'business_code' => 'P1B-' . strtoupper($suffix),
            'email' => "toko-p1b-{$suffix}@example.test",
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
            'name' => "Cabang P1B {$suffix}",
            'branch_code' => "BR-P1B-{$suffix}",
            'branch_type' => 'store',
            'status' => 'active',
            'is_main_branch' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $whAId = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'name' => "Gudang A {$suffix}",
            'warehouse_code' => "GDA-P1B-{$suffix}",
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $whBId = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'name' => "Gudang B {$suffix}",
            'warehouse_code' => "GDB-P1B-{$suffix}",
            'status' => 'active',
            'is_default' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $categoryId = DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Umum',
            'slug' => "umum-p1b-{$suffix}",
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
            'product_code' => "PRD-P1B-{$suffix}",
            'product_name' => "Produk P1B {$suffix}",
            'slug' => "produk-p1b-{$suffix}",
            'product_type' => 'goods',
            'is_active' => true,
        ]);

        $variant = ProductVariant::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'product_id' => $product->id,
            'variant_name' => "Varian P1B {$suffix}",
            'sku' => "VAR-P1B-{$suffix}",
            'base_unit_id' => $unitId,
            'is_default' => true,
            'is_active' => true,
        ]);

        return [
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'owner' => $owner,
            'wh_a_id' => $whAId,
            'wh_b_id' => $whBId,
            'variant_id' => $variant->id,
        ];
    }

    public function test_inv_01_02_negative_stock_outbound_creates_consistent_cost_balance(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $f = $this->seedFixture($sfx);
        $macService = app(MovingAverageCostService::class);

        // Gudang A punya HPP Rp10.000
        $macService->recalculateOnInbound($f['tenant_id'], $f['wh_a_id'], $f['variant_id'], 10.0, 10000.0);

        // Gudang B belum punya InventoryCostBalance sama sekali, lalu terjual 5 unit (stok minus -5)
        $unitCost = $macService->reduceOnOutbound($f['tenant_id'], $f['wh_b_id'], $f['variant_id'], 5.0);

        $this->assertEquals(10000.0, $unitCost);

        $balB = InventoryCostBalance::withoutGlobalScopes()
            ->where('tenant_id', $f['tenant_id'])
            ->where('warehouse_id', $f['wh_b_id'])
            ->where('product_variant_id', $f['variant_id'])
            ->first();

        $this->assertNotNull($balB);
        $this->assertEquals(-5.0, (float) $balB->total_quantity);
        $this->assertEquals(10000.0, (float) $balB->moving_average_cost);
        $this->assertEquals(-50000.0, (float) $balB->total_value);

        // Penerimaan 10 unit @ Rp12.000 menutup defisit -5 -> sisa +5 @ Rp12.000
        $res = $macService->recalculateOnInbound($f['tenant_id'], $f['wh_b_id'], $f['variant_id'], 10.0, 12000.0);
        $this->assertEquals(5.0, $res['new_total_qty']);
        $this->assertEquals(12000.0, $res['new_cost']);
        $this->assertEquals(60000.0, $res['new_total_value']);
    }

    public function test_inv_03_04_stock_opname_rejects_invalid_item_and_stays_incomplete(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $f = $this->seedFixture($sfx);
        $opnameService = app(StockOpnameService::class);

        $session = $opnameService->createSession($f['tenant_id'], $f['wh_a_id'], 'full', null, 'Uji P1B', $f['owner']->id);
        $originalStatus = $session->status;

        $this->expectException(RuntimeException::class);
        try {
            $opnameService->updateCountItems($f['tenant_id'], $session->id, [
                ['item_id' => 999999999, 'counted_qty' => 10],
            ]);
        } finally {
            $fresh = StockCount::withoutGlobalScopes()->find($session->id);
            $this->assertEquals($originalStatus, $fresh->status);
            $this->assertNotEquals('completed', $fresh->status);
        }
    }

    public function test_pro_04_supplier_invoice_rolls_back_atomically_when_gl_posting_fails(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $f = $this->seedFixture($sfx);

        $supplierId = DB::table('suppliers')->insertGetId([
            'tenant_id' => $f['tenant_id'],
            'code' => "SUP-P1B-{$sfx}",
            'name' => "Supplier P1B {$sfx}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Tenant baru ini sengaja belum memiliki COA/AccountMapping, sehingga posting GL harus gagal & rollback
        $invoiceNumberInput = "SINV-FAIL-{$sfx}";
        $invoiceService = app(SupplierInvoiceService::class);

        $thrown = false;
        try {
            $invoiceService->createSupplierInvoice(
                tenantId: $f['tenant_id'],
                branchId: $f['branch_id'],
                supplierId: $supplierId,
                supplierInvoiceNumber: $invoiceNumberInput,
                invoiceDate: now()->toDateString(),
                dueDate: now()->addDays(14)->toDateString(),
                purchaseOrderId: null,
                items: [[
                    'product_variant_id' => $f['variant_id'],
                    'quantity' => 5,
                    'unit_price' => 10000,
                ]],
                userId: $f['owner']->id
            );
        } catch (RuntimeException $e) {
            $thrown = true;
        }

        $this->assertTrue($thrown, 'Pembuatan faktur pemasok harus gagal bila posting GL tidak dapat dilakukan.');
        $this->assertDatabaseMissing('supplier_invoices', [
            'tenant_id' => $f['tenant_id'],
            'supplier_invoice_number' => $invoiceNumberInput,
        ]);
        $this->assertDatabaseMissing('payables', [
            'tenant_id' => $f['tenant_id'],
            'supplier_id' => $supplierId,
        ]);
    }
}
