<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Finance\Application\Services\AccountsPayableService;
use App\Modules\Finance\Application\Services\GeneralLedgerService;
use App\Modules\Finance\Application\Services\StandardCoaService;
use App\Modules\Finance\Domain\Models\ChartOfAccount;
use App\Modules\Finance\Domain\Models\FinancialAccount;
use App\Modules\Finance\Domain\Models\JournalEntry;
use App\Modules\Finance\Domain\Models\JournalEntryLine;
use App\Modules\Finance\Domain\Models\Receivable;
use App\Modules\Inventory\Application\Services\InventoryService;
use App\Modules\Inventory\Domain\Models\InventoryCostBalance;
use App\Modules\Procurement\Application\Services\GoodsReceiptService;
use App\Modules\Procurement\Application\Services\PurchaseOrderService;
use App\Modules\Procurement\Application\Services\SupplierInvoiceService;
use App\Modules\Sales\Application\Services\SalesReturnService;
use App\Modules\Sales\Domain\Models\Sale;
use App\Modules\Sales\Domain\Models\SaleItem;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase3BatchAKelompok3ReturnsAndGrniTest extends TestCase
{
    use DatabaseTransactions;

    private function seedEnvironment(): array
    {
        $suffix = substr(md5((string) microtime(true)), 0, 6);

        $owner = User::factory()->create([
            'email' => "owner-p3k3-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Tenant K3 {$suffix}",
            'slug' => "tenant-k3-{$suffix}",
            'business_code' => 'K3-' . strtoupper($suffix),
            'email' => "k3-{$suffix}@example.test",
            'phone' => '0813000099',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'owner_user_id' => $owner->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $owner->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branchId = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Cabang K3',
            'branch_code' => "BK3-{$suffix}",
            'branch_type' => 'store',
            'status' => 'active',
            'is_main_branch' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $warehouseId = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'warehouse_code' => "WHK3-{$suffix}",
            'name' => 'Gudang K3',
            'warehouse_type' => 'sales',
            'status' => 'active',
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

        app(StandardCoaService::class)->setupStandardAccounts($tenantId, $branchId);
        app(GeneralLedgerService::class)->ensureDefaultAccountMappings($tenantId);

        $cashPmId = DB::table('payment_methods')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => 'CASH',
            'name' => 'Tunai',
            'type' => 'cash',
            'is_cash' => true,
            'is_active' => true,
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cashAcc = FinancialAccount::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('account_type', 'cash')
            ->firstOrFail();
        $cashAcc->update(['current_balance' => 1000000]);

        $bankAcc = FinancialAccount::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('account_type', 'bank')
            ->firstOrFail();
        $bankAcc->update(['current_balance' => 1000000]);

        $unitId = DB::table('units')->insertGetId([
            'tenant_id' => $tenantId,
            'unit_name' => 'Pcs',
            'unit_symbol' => 'pcs',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $categoryId = DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Umum',
            'slug' => "umum-{$suffix}",
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $productId = DB::table('products')->insertGetId([
            'tenant_id' => $tenantId,
            'product_category_id' => $categoryId,
            'product_code' => "PK3-{$suffix}",
            'product_name' => "Produk K3 {$suffix}",
            'slug' => "produk-k3-{$suffix}",
            'product_type' => 'goods',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $variantId = DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenantId,
            'product_id' => $productId,
            'sku' => "VK3-{$suffix}",
            'variant_name' => 'Default',
            'base_unit_id' => $unitId,
            'is_default' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $customerId = DB::table('customers')->insertGetId([
            'tenant_id' => $tenantId,
            'customer_code' => "CK3-{$suffix}",
            'name' => 'Pelanggan K3',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $supplierId = DB::table('suppliers')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => "SK3-{$suffix}",
            'name' => 'Supplier K3',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return compact(
            'suffix',
            'owner',
            'tenantId',
            'branchId',
            'warehouseId',
            'cashPmId',
            'cashAcc',
            'bankAcc',
            'variantId',
            'customerId',
            'supplierId'
        );
    }

    private function coaBalance(int $tenantId, string $code): float
    {
        $coa = ChartOfAccount::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('account_code', $code)
            ->firstOrFail();

        $debit = (float) JournalEntryLine::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('account_id', $coa->id)
            ->sum('debit');
        $credit = (float) JournalEntryLine::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('account_id', $coa->id)
            ->sum('credit');

        return $coa->normal_balance === 'debit'
            ? round($debit - $credit, 2)
            : round($credit - $debit, 2);
    }

    public function test_crit_04_partial_paid_return_splits_ar_and_cash_refund_in_gl(): void
    {
        $env = $this->seedEnvironment();
        $tenantId = $env['tenantId'];

        // Sale: 10 x 10.000 = 100.000; DP 40.000, Piutang 60.000
        $sale = Sale::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'branch_id' => $env['branchId'],
            'warehouse_id' => $env['warehouseId'],
            'user_id' => $env['owner']->id,
            'customer_id' => $env['customerId'],
            'invoice_number' => 'INV-PP-' . $env['suffix'],
            'sale_date' => now(),
            'order_type' => 'pos',
            'subtotal' => 100000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'additional_charges_amount' => 0,
            'rounding_amount' => 0,
            'grand_total' => 100000,
            'paid_amount' => 40000,
            'change_amount' => 0,
            'payment_status' => 'partially_paid',
            'status' => 'completed',
        ]);

        $saleItem = SaleItem::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'sale_id' => $sale->id,
            'product_variant_id' => $env['variantId'],
            'product_name' => 'Produk K3',
            'quantity' => 10,
            'unit_price' => 10000,
            'unit_cost' => 6000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'subtotal' => 100000,
            'total' => 100000,
        ]);

        $receivable = Receivable::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'branch_id' => $env['branchId'],
            'customer_id' => $env['customerId'],
            'sale_id' => $sale->id,
            'receivable_number' => 'AR-PP-' . $env['suffix'],
            'source_type' => 'sale',
            'source_id' => $sale->id,
            'original_amount' => 60000,
            'paid_amount' => 0,
            'remaining_amount' => 60000,
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => 'unpaid',
        ]);

        // Retur 7 unit = 70.000 -> potong AR 60.000 + refund tunai 10.000
        $ret = app(SalesReturnService::class)->processReturn([
            'tenant_id' => $tenantId,
            'sale_id' => $sale->id,
            'refund_method' => 'cash',
            'reason' => 'Retur sebagian',
            'items' => [
                ['sale_item_id' => $saleItem->id, 'quantity' => 7, 'condition' => 'good'],
            ],
        ], $env['owner']->id);

        $receivable->refresh();
        $this->assertEquals(0.0, (float) $receivable->remaining_amount);
        $this->assertSame('paid', $receivable->status);

        $entry = JournalEntry::withoutGlobalScopes()
            ->with('lines.account')
            ->where('tenant_id', $tenantId)
            ->where('source_type', 'sales_return')
            ->where('source_id', $ret->id)
            ->firstOrFail();

        $arLine = $entry->lines->first(fn ($l) => $l->account->account_code === '1-1300');
        $cashLine = $entry->lines->first(fn ($l) => $l->account->account_code === '1-1100');

        $this->assertNotNull($arLine);
        $this->assertNotNull($cashLine);
        $this->assertEquals(60000.0, (float) $arLine->credit);
        $this->assertEquals(10000.0, (float) $cashLine->credit);

        // Saldo kas fisik berkurang hanya 10.000 (bukan 70.000)
        $this->assertEquals(990000.0, (float) $env['cashAcc']->fresh()->current_balance);
    }

    public function test_crit_04_store_credit_and_bank_transfer_returns_use_correct_accounts(): void
    {
        $env = $this->seedEnvironment();
        $tenantId = $env['tenantId'];

        // 1. Store Credit return (50.000) -> TIDAK memotong kas/bank fisik, kredit ke 2-1400
        $saleSc = Sale::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'branch_id' => $env['branchId'],
            'warehouse_id' => $env['warehouseId'],
            'user_id' => $env['owner']->id,
            'customer_id' => $env['customerId'],
            'invoice_number' => 'INV-SC-' . $env['suffix'],
            'sale_date' => now(),
            'order_type' => 'pos',
            'subtotal' => 50000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'additional_charges_amount' => 0,
            'rounding_amount' => 0,
            'grand_total' => 50000,
            'paid_amount' => 50000,
            'change_amount' => 0,
            'payment_status' => 'paid',
            'status' => 'completed',
        ]);

        $itemSc = SaleItem::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'sale_id' => $saleSc->id,
            'product_variant_id' => $env['variantId'],
            'product_name' => 'Produk K3',
            'quantity' => 5,
            'unit_price' => 10000,
            'unit_cost' => 6000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'subtotal' => 50000,
            'total' => 50000,
        ]);

        $retSc = app(SalesReturnService::class)->processReturn([
            'tenant_id' => $tenantId,
            'sale_id' => $saleSc->id,
            'refund_method' => 'store_credit',
            'reason' => 'Tukar saldo',
            'items' => [['sale_item_id' => $itemSc->id, 'quantity' => 5, 'condition' => 'good']],
        ], $env['owner']->id);

        $this->assertEquals(1000000.0, (float) $env['cashAcc']->fresh()->current_balance);
        $this->assertEquals(1000000.0, (float) $env['bankAcc']->fresh()->current_balance);
        $this->assertDatabaseMissing('financial_transactions', [
            'tenant_id' => $tenantId,
            'source_type' => 'sales_return',
            'source_id' => $retSc->id,
        ]);

        $scEntry = JournalEntry::withoutGlobalScopes()
            ->with('lines.account')
            ->where('tenant_id', $tenantId)
            ->where('source_type', 'sales_return')
            ->where('source_id', $retSc->id)
            ->firstOrFail();
        $scLine = $scEntry->lines->first(fn ($l) => $l->account->account_code === '2-1400');
        $this->assertNotNull($scLine);
        $this->assertEquals(50000.0, (float) $scLine->credit);

        // 2. Bank transfer return (80.000) -> memotong rekening bank & kredit COA bank 1-1200
        $saleBank = Sale::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'branch_id' => $env['branchId'],
            'warehouse_id' => $env['warehouseId'],
            'user_id' => $env['owner']->id,
            'customer_id' => $env['customerId'],
            'invoice_number' => 'INV-BK-' . $env['suffix'],
            'sale_date' => now(),
            'order_type' => 'pos',
            'subtotal' => 80000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'additional_charges_amount' => 0,
            'rounding_amount' => 0,
            'grand_total' => 80000,
            'paid_amount' => 80000,
            'change_amount' => 0,
            'payment_status' => 'paid',
            'status' => 'completed',
        ]);

        $itemBank = SaleItem::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'sale_id' => $saleBank->id,
            'product_variant_id' => $env['variantId'],
            'product_name' => 'Produk K3',
            'quantity' => 8,
            'unit_price' => 10000,
            'unit_cost' => 6000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'subtotal' => 80000,
            'total' => 80000,
        ]);

        $retBank = app(SalesReturnService::class)->processReturn([
            'tenant_id' => $tenantId,
            'sale_id' => $saleBank->id,
            'refund_method' => 'bank_transfer',
            'reason' => 'Transfer balik',
            'items' => [['sale_item_id' => $itemBank->id, 'quantity' => 8, 'condition' => 'good']],
        ], $env['owner']->id);

        $this->assertEquals(1000000.0, (float) $env['cashAcc']->fresh()->current_balance);
        $this->assertEquals(920000.0, (float) $env['bankAcc']->fresh()->current_balance);

        $bankEntry = JournalEntry::withoutGlobalScopes()
            ->with('lines.account')
            ->where('tenant_id', $tenantId)
            ->where('source_type', 'sales_return')
            ->where('source_id', $retBank->id)
            ->firstOrFail();
        $bankLine = $bankEntry->lines->first(fn ($l) => $l->account->account_code === '1-1200');
        $this->assertNotNull($bankLine);
        $this->assertEquals(80000.0, (float) $bankLine->credit);
    }

    public function test_crit_05_grni_full_cycle_and_landed_cost_with_partial_sold_stock(): void
    {
        $env = $this->seedEnvironment();
        $tenantId = $env['tenantId'];

        $po = app(PurchaseOrderService::class)->createPurchaseOrder(
            tenantId: $tenantId,
            branchId: $env['branchId'],
            supplierId: $env['supplierId'],
            items: [['product_variant_id' => $env['variantId'], 'ordered_qty' => 10, 'unit_price' => 10000]],
            userId: $env['owner']->id
        );
        $poItemId = (int) $po->items->first()->id;

        // 1. Goods Receipt 10 unit @ 10.000 = 100.000 -> Dr Persediaan 100.000 / Cr GRNI 100.000
        $gr = app(GoodsReceiptService::class)->receiveFromPurchaseOrder(
            tenantId: $tenantId,
            purchaseOrderId: $po->id,
            warehouseId: $env['warehouseId'],
            receivedItems: [['purchase_order_item_id' => $poItemId, 'received_qty' => 10, 'unit_cost' => 10000]],
            userId: $env['owner']->id
        );
        $grItemId = (int) $gr->items->first()->id;

        $this->assertEquals(100000.0, $this->coaBalance($tenantId, '1-1400'));
        $this->assertEquals(100000.0, $this->coaBalance($tenantId, '2-1300'));

        // 2. Supplier Invoice 10 unit @ 10.000 = 100.000 -> Dr GRNI 100.000 / Cr Hutang Usaha 100.000
        $invoice = app(SupplierInvoiceService::class)->createSupplierInvoice(
            tenantId: $tenantId,
            branchId: $env['branchId'],
            supplierId: $env['supplierId'],
            supplierInvoiceNumber: 'SINV-GRNI-' . $env['suffix'],
            invoiceDate: now()->toDateString(),
            dueDate: now()->addDays(14)->toDateString(),
            purchaseOrderId: $po->id,
            items: [[
                'goods_receipt_item_id' => $grItemId,
                'product_variant_id' => $env['variantId'],
                'quantity' => 10,
                'unit_price' => 10000,
            ]],
            goodsReceiptIds: [$gr->id],
            userId: $env['owner']->id
        );

        // GRNI harus bersih 0, Persediaan tetap 100.000 (tidak double-debit!), Hutang Usaha 100.000
        $this->assertEquals(0.0, $this->coaBalance($tenantId, '2-1300'));
        $this->assertEquals(100000.0, $this->coaBalance($tenantId, '1-1400'));
        $this->assertEquals(100000.0, $this->coaBalance($tenantId, '2-1100'));

        // 3. Supplier Payment 100.000 -> Dr Hutang Usaha 100.000 / Cr Kas 100.000
        app(AccountsPayableService::class)->settlePayment(
            tenantId: $tenantId,
            payableId: (int) $invoice->payable->id,
            amount: 100000.0,
            paymentMethodId: $env['cashPmId'],
            financialAccountId: $env['cashAcc']->id,
            userId: $env['owner']->id
        );
        $this->assertEquals(0.0, $this->coaBalance($tenantId, '2-1100'));

        // 4. Simulasi 4 unit sudah keluar/terjual sebelum Landed Cost dicatat (sisa 6 unit di gudang)
        app(InventoryService::class)->recordStockOut(
            tenantId: $tenantId,
            warehouseId: $env['warehouseId'],
            productVariantId: $env['variantId'],
            quantity: 4,
            transactionType: 'sale',
            referenceType: 'Sale',
            referenceId: 9999,
            userId: $env['owner']->id
        );

        // Catat Landed Cost Rp20.000 (Rp2.000/unit): 6 unit di gudang -> 12.000 ke Persediaan, 4 unit terjual -> 8.000 ke COGS
        $lc = app(SupplierInvoiceService::class)->recordLandedCost(
            tenantId: $tenantId,
            goodsReceiptId: $gr->id,
            costType: 'freight',
            costName: 'Ongkir K3',
            amount: 20000.0,
            allocationMethod: 'value'
        );

        $costBal = InventoryCostBalance::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('warehouse_id', $env['warehouseId'])
            ->where('product_variant_id', $env['variantId'])
            ->firstOrFail();

        // 6 unit x (10.000 + 2.000) = 72.000
        $this->assertEquals(12000.0, (float) $costBal->moving_average_cost);
        $this->assertEquals(72000.0, (float) $costBal->total_value);

        $lcEntry = JournalEntry::withoutGlobalScopes()
            ->with('lines.account')
            ->where('tenant_id', $tenantId)
            ->where('source_type', 'purchase_landed_cost')
            ->where('source_id', $lc->id)
            ->firstOrFail();

        $invLine = $lcEntry->lines->first(fn ($l) => $l->account->account_code === '1-1400');
        $cogsLine = $lcEntry->lines->first(fn ($l) => $l->account->account_code === '5-1100');
        $grniLine = $lcEntry->lines->first(fn ($l) => $l->account->account_code === '2-1300');

        $this->assertEquals(12000.0, (float) $invLine->debit);
        $this->assertEquals(8000.0, (float) $cogsLine->debit);
        $this->assertEquals(20000.0, (float) $grniLine->credit);
    }
}
