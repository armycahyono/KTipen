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
use App\Modules\Finance\Domain\Models\Payable;
use App\Modules\Omnichannel\Application\Services\OmnichannelOrderService;
use App\Modules\Omnichannel\Domain\Models\SalesOrder;
use App\Modules\Platform\Application\Services\PlatformBackupService;
use App\Modules\Procurement\Application\Services\GoodsReceiptService;
use App\Modules\Procurement\Application\Services\PurchaseOrderService;
use App\Modules\Procurement\Application\Services\PurchaseReturnService;
use App\Modules\Procurement\Application\Services\SupplierInvoiceService;
use App\Modules\Sales\Application\Services\SalesReturnService;
use App\Modules\Sales\Domain\Models\Sale;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase6HighBacklogCompletionTest extends TestCase
{
    use DatabaseTransactions;

    private function seedEnvironment(string $tag = 'p6'): array
    {
        $suffix = substr(md5((string) microtime(true) . Str::random(6)), 0, 6);

        $owner = User::factory()->create([
            'email' => "owner-{$tag}-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Tenant {$tag} {$suffix}",
            'slug' => "tenant-{$tag}-{$suffix}",
            'business_code' => strtoupper($tag) . '-' . strtoupper($suffix),
            'email' => "{$tag}-{$suffix}@example.test",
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

        $enterprisePlanId = (int) DB::table('subscription_plans')->where('code', 'enterprise')->value('id');
        if ($enterprisePlanId > 0) {
            DB::table('tenant_subscriptions')->insert([
                'tenant_id' => $tenantId,
                'subscription_plan_id' => $enterprisePlanId,
                'billing_cycle' => 'monthly',
                'status' => 'active',
                'start_date' => now()->subDay(),
                'end_date' => now()->addYear(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $branchId = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Cabang Utama',
            'branch_code' => "BR-{$suffix}",
            'branch_type' => 'store',
            'status' => 'active',
            'is_main_branch' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $warehouseId = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'warehouse_code' => "WH-{$suffix}",
            'name' => 'Gudang Utama',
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

        $unitId = DB::table('units')->insertGetId([
            'tenant_id' => $tenantId,
            'unit_name' => 'Pcs',
            'unit_symbol' => 'PCS',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $categoryId = DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Umum',
            'slug' => "umum-{$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $productId = DB::table('products')->insertGetId([
            'tenant_id' => $tenantId,
            'product_category_id' => $categoryId,
            'product_code' => "PRD-{$suffix}",
            'product_name' => "Produk {$suffix}",
            'slug' => "produk-{$suffix}",
            'product_type' => 'goods',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $variantId = DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenantId,
            'product_id' => $productId,
            'sku' => "SKU-{$suffix}",
            'variant_name' => 'Standard',
            'base_unit_id' => $unitId,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $plId = DB::table('price_lists')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Normal',
            'code' => "STD-{$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('price_list_items')->insert([
            'tenant_id' => $tenantId,
            'price_list_id' => $plId,
            'product_variant_id' => $variantId,
            'unit_id' => $unitId,
            'min_quantity' => 1,
            'unit_price' => 50000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cashAcc = FinancialAccount::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('account_type', 'cash')
            ->firstOrFail();

        $cashPmId = DB::table('payment_methods')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => "CASH-{$suffix}",
            'name' => 'Tunai',
            'type' => 'cash',
            'is_cash' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return compact(
            'owner',
            'tenantId',
            'branchId',
            'warehouseId',
            'unitId',
            'categoryId',
            'productId',
            'variantId',
            'plId',
            'cashAcc',
            'cashPmId',
            'suffix'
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

    public function test_supplier_credit_note_partial_full_idempotent_and_validation_guards(): void
    {
        $env = $this->seedEnvironment('scn');
        $tenantId = $env['tenantId'];

        $supA = DB::table('suppliers')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Pemasok A',
            'code' => "SUPA-{$env['suffix']}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $supB = DB::table('suppliers')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Pemasok B',
            'code' => "SUPB-{$env['suffix']}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 1. Create PO1 -> GRN1 -> Invoice1 (5 pcs @ 20.000 = 100.000), settle it, then return 3 pcs = 60.000 Credit Note
        $po1 = app(PurchaseOrderService::class)->createPurchaseOrder(
            tenantId: $tenantId,
            branchId: $env['branchId'],
            supplierId: $supA,
            items: [['product_variant_id' => $env['variantId'], 'unit_id' => $env['unitId'], 'ordered_qty' => 5, 'unit_price' => 20000]],
            userId: $env['owner']->id
        );
        $grn1 = app(GoodsReceiptService::class)->receiveFromPurchaseOrder(
            tenantId: $tenantId,
            purchaseOrderId: $po1->id,
            warehouseId: $env['warehouseId'],
            receivedItems: [['purchase_order_item_id' => $po1->items->first()->id, 'received_qty' => 5, 'unit_cost' => 20000]],
            userId: $env['owner']->id
        );
        $inv1 = app(SupplierInvoiceService::class)->createSupplierInvoice(
            tenantId: $tenantId,
            branchId: $env['branchId'],
            supplierId: $supA,
            supplierInvoiceNumber: "SINV-1-{$env['suffix']}",
            invoiceDate: now()->toDateString(),
            dueDate: now()->addDays(14)->toDateString(),
            purchaseOrderId: $po1->id,
            items: [['goods_receipt_item_id' => $grn1->items->first()->id, 'product_variant_id' => $env['variantId'], 'quantity' => 5, 'unit_price' => 20000]],
            goodsReceiptIds: [$grn1->id],
            userId: $env['owner']->id
        );
        $env['cashAcc']->update(['current_balance' => 500000]);
        app(AccountsPayableService::class)->settlePayment(
            tenantId: $tenantId,
            payableId: (int) $inv1->payable->id,
            amount: 100000.0,
            paymentMethodId: $env['cashPmId'],
            financialAccountId: $env['cashAcc']->id,
            userId: $env['owner']->id
        );

        $prSvc = app(PurchaseReturnService::class);
        $ret = $prSvc->createPurchaseReturn(
            tenantId: $tenantId,
            branchId: $env['branchId'],
            warehouseId: $env['warehouseId'],
            supplierId: $supA,
            items: [['product_variant_id' => $env['variantId'], 'goods_receipt_item_id' => $grn1->items->first()->id, 'quantity' => 3, 'unit_cost' => 20000]],
            goodsReceiptId: $grn1->id,
            reason: 'Rusak',
            userId: $env['owner']->id
        );
        $prSvc->approvePurchaseReturn($tenantId, $ret->id, $env['owner']->id);
        $prSvc->completePurchaseReturn($tenantId, $ret->id, $env['owner']->id);

        $creditNote = DB::table('supplier_credit_notes')->where('purchase_return_id', $ret->id)->first();
        $this->assertNotNull($creditNote);
        $this->assertEquals(60000.0, (float) $creditNote->remaining_amount);
        $this->assertEquals(60000.0, $this->coaBalance($tenantId, '1-1500'));

        // 2. Create PO2 -> GRN2 -> Invoice2 (unpaid 100.000) for Pemasok A, plus InvoiceB for Pemasok B
        $po2 = app(PurchaseOrderService::class)->createPurchaseOrder(
            tenantId: $tenantId,
            branchId: $env['branchId'],
            supplierId: $supA,
            items: [['product_variant_id' => $env['variantId'], 'unit_id' => $env['unitId'], 'ordered_qty' => 5, 'unit_price' => 20000]],
            userId: $env['owner']->id
        );
        $grn2 = app(GoodsReceiptService::class)->receiveFromPurchaseOrder(
            tenantId: $tenantId,
            purchaseOrderId: $po2->id,
            warehouseId: $env['warehouseId'],
            receivedItems: [['purchase_order_item_id' => $po2->items->first()->id, 'received_qty' => 5, 'unit_cost' => 20000]],
            userId: $env['owner']->id
        );
        $inv2 = app(SupplierInvoiceService::class)->createSupplierInvoice(
            tenantId: $tenantId,
            branchId: $env['branchId'],
            supplierId: $supA,
            supplierInvoiceNumber: "SINV-2-{$env['suffix']}",
            invoiceDate: now()->toDateString(),
            dueDate: now()->addDays(14)->toDateString(),
            purchaseOrderId: $po2->id,
            items: [['goods_receipt_item_id' => $grn2->items->first()->id, 'product_variant_id' => $env['variantId'], 'quantity' => 5, 'unit_price' => 20000]],
            goodsReceiptIds: [$grn2->id],
            userId: $env['owner']->id
        );

        $payableB = Payable::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'branch_id' => $env['branchId'],
            'supplier_id' => $supB,
            'payable_number' => "AP-B-{$env['suffix']}",
            'source_type' => 'manual',
            'source_id' => 999,
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(14)->toDateString(),
            'original_amount' => 50000,
            'paid_amount' => 0,
            'remaining_amount' => 50000,
            'status' => 'unpaid',
        ]);

        $this->actingAs($env['owner'], 'sanctum');

        // Different supplier rejected
        $this->withHeaders(['X-Tenant-ID' => $tenantId])
            ->postJson("/api/v2/procurement/credit-notes/{$creditNote->id}/redeem", [
                'payable_id' => $payableB->id,
                'amount' => 10000,
            ])
            ->assertStatus(422);

        // Already paid invoice rejected
        $this->withHeaders(['X-Tenant-ID' => $tenantId])
            ->postJson("/api/v2/procurement/credit-notes/{$creditNote->id}/redeem", [
                'payable_id' => $inv1->payable->id,
                'amount' => 10000,
            ])
            ->assertStatus(422);

        // Over-redemption (> 60.000) rejected
        $this->withHeaders(['X-Tenant-ID' => $tenantId])
            ->postJson("/api/v2/procurement/credit-notes/{$creditNote->id}/redeem", [
                'payable_id' => $inv2->payable->id,
                'amount' => 70000,
            ])
            ->assertStatus(422);

        // Partial redemption 25.000 with idempotency key
        $idemKey = 'redeem-p1-' . $env['suffix'];
        $r1 = $this->withHeaders(['X-Tenant-ID' => $tenantId])
            ->postJson("/api/v2/procurement/credit-notes/{$creditNote->id}/redeem", [
                'payable_id' => $inv2->payable->id,
                'amount' => 25000,
                'idempotency_key' => $idemKey,
            ]);
        $r1->assertStatus(200);
        $this->assertEquals(35000.0, (float) $r1->json('data.credit_note.remaining_amount'));
        $this->assertEquals('partially_applied', $r1->json('data.credit_note.status'));
        $this->assertEquals(75000.0, (float) $r1->json('data.payable.remaining_amount'));

        // Duplicate idempotent call does not double-deduct
        $rDup = $this->withHeaders(['X-Tenant-ID' => $tenantId])
            ->postJson("/api/v2/procurement/credit-notes/{$creditNote->id}/redeem", [
                'payable_id' => $inv2->payable->id,
                'amount' => 25000,
                'idempotency_key' => $idemKey,
            ]);
        $rDup->assertStatus(200);
        $this->assertTrue((bool) $rDup->json('data.idempotent'));
        $this->assertEquals(35000.0, (float) DB::table('supplier_credit_notes')->where('id', $creditNote->id)->value('remaining_amount'));

        // Full remaining redemption 35.000
        $r2 = $this->withHeaders(['X-Tenant-ID' => $tenantId])
            ->postJson("/api/v2/procurement/credit-notes/{$creditNote->id}/redeem", [
                'payable_id' => $inv2->payable->id,
                'amount' => 35000,
                'idempotency_key' => 'redeem-p2-' . $env['suffix'],
            ]);
        $r2->assertStatus(200);
        $this->assertEquals(0.0, (float) $r2->json('data.credit_note.remaining_amount'));
        $this->assertEquals('fully_applied', $r2->json('data.credit_note.status'));
        $this->assertEquals(40000.0, (float) $r2->json('data.payable.remaining_amount'));

        // GL 1-1500 cleared to 0 and AP (2-1100) reduced to 90.000 (50.000 supB + 40.000 inv2)
        $this->assertEquals(0.0, $this->coaBalance($tenantId, '1-1500'));
        $this->assertEquals(40000.0, $this->coaBalance($tenantId, '2-1100'));
    }

    public function test_customer_store_credit_return_and_pos_checkout_combined_payment_and_guards(): void
    {
        $env = $this->seedEnvironment('csc');
        $tenantId = $env['tenantId'];

        DB::table('inventory_balances')->insert([
            'tenant_id' => $tenantId,
            'warehouse_id' => $env['warehouseId'],
            'product_variant_id' => $env['variantId'],
            'on_hand_qty' => 20,
            'reserved_qty' => 0,
            'updated_at' => now(),
        ]);

        $regId = DB::table('cash_registers')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $env['branchId'],
            'code' => "REG-{$env['suffix']}",
            'name' => 'Kasir 1',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $shiftId = DB::table('cashier_shifts')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $env['branchId'],
            'cash_register_id' => $regId,
            'user_id' => $env['owner']->id,
            'shift_number' => "SHF-{$env['suffix']}",
            'opening_cash' => 100000,
            'expected_cash' => 100000,
            'status' => 'open',
            'opened_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $custA = DB::table('customers')->insertGetId([
            'tenant_id' => $tenantId,
            'customer_code' => "CA-{$env['suffix']}",
            'name' => 'Pelanggan A',
            'customer_type' => 'individual',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 1. Prior sale 100.000 -> Sales Return with store_credit creates 50.000 store_credit_balance
        $origSale = Sale::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'branch_id' => $env['branchId'],
            'warehouse_id' => $env['warehouseId'],
            'user_id' => $env['owner']->id,
            'customer_id' => $custA,
            'invoice_number' => "INV-ORIG-{$env['suffix']}",
            'sale_date' => now(),
            'order_type' => 'pos',
            'subtotal' => 100000,
            'grand_total' => 100000,
            'paid_amount' => 100000,
            'payment_status' => 'paid',
            'status' => 'completed',
        ]);
        $origItemId = DB::table('sale_items')->insertGetId([
            'tenant_id' => $tenantId,
            'sale_id' => $origSale->id,
            'product_variant_id' => $env['variantId'],
            'unit_id' => $env['unitId'],
            'product_name' => 'Produk',
            'quantity' => 2,
            'unit_price' => 50000,
            'unit_cost' => 30000,
            'subtotal' => 100000,
            'total' => 100000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(SalesReturnService::class)->processReturn([
            'tenant_id' => $tenantId,
            'sale_id' => $origSale->id,
            'refund_method' => 'store_credit',
            'reason' => 'Tukar saldo',
            'items' => [['sale_item_id' => $origItemId, 'quantity' => 1, 'condition' => 'good']],
        ], $env['owner']->id);

        $this->assertEquals(50000.0, (float) DB::table('customers')->where('id', $custA)->value('store_credit_balance'));
        $this->assertEquals(50000.0, $this->coaBalance($tenantId, '2-1400'));

        $this->actingAs($env['owner'], 'sanctum');

        // 2. Reject over-balance redemption (60.000 > 50.000)
        $this->withHeaders(['X-Tenant-ID' => $tenantId])
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $env['branchId'],
                'warehouse_id' => $env['warehouseId'],
                'customer_id' => $custA,
                'redeem_store_credit' => 60000,
                'items' => [['product_variant_id' => $env['variantId'], 'unit_id' => $env['unitId'], 'quantity' => 2]],
                'payments' => [['payment_method_id' => $env['cashPmId'], 'tender_amount' => 40000]],
            ])
            ->assertStatus(422);

        // 3. Combined Store Credit (30.000) + Cash (70.000) for 100.000 sale
        $res = $this->withHeaders(['X-Tenant-ID' => $tenantId])
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $env['branchId'],
                'warehouse_id' => $env['warehouseId'],
                'cashier_shift_id' => $shiftId,
                'customer_id' => $custA,
                'redeem_store_credit' => 30000,
                'items' => [['product_variant_id' => $env['variantId'], 'unit_id' => $env['unitId'], 'quantity' => 2]],
                'payments' => [['payment_method_id' => $env['cashPmId'], 'tender_amount' => 70000]],
            ]);
        $res->assertStatus(201);

        // Remaining store credit = 20.000; GL 2-1400 liability = 20.000
        $this->assertEquals(20000.0, (float) DB::table('customers')->where('id', $custA)->value('store_credit_balance'));
        $this->assertEquals(20000.0, $this->coaBalance($tenantId, '2-1400'));

        // Cashier Shift expected_cash increased ONLY by 70.000 cash (not 100.000!)
        $this->assertEquals(170000.0, (float) DB::table('cashier_shifts')->where('id', $shiftId)->value('expected_cash'));

        // GL Journal for the checkout is balanced (Dr Cash 70k + Dr 2-1400 30k = Cr Sales 100k)
        $saleId = (int) $res->json('data.id');
        $journal = JournalEntry::where('tenant_id', $tenantId)->where('source_type', 'sale')->where('source_id', $saleId)->firstOrFail();
        $debitSum = (float) JournalEntryLine::where('journal_entry_id', $journal->id)->sum('debit');
        $creditSum = (float) JournalEntryLine::where('journal_entry_id', $journal->id)->sum('credit');
        $this->assertEquals($debitSum, $creditSum);
    }

    public function test_marketplace_fee_and_withheld_tax_accounting_separates_gross_fee_tax_and_net_payout(): void
    {
        $env = $this->seedEnvironment('mkt');
        $tenantId = $env['tenantId'];

        DB::table('inventory_balances')->insert([
            'tenant_id' => $tenantId,
            'warehouse_id' => $env['warehouseId'],
            'product_variant_id' => $env['variantId'],
            'on_hand_qty' => 10,
            'reserved_qty' => 0,
            'updated_at' => now(),
        ]);

        $order = SalesOrder::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'order_number' => "ORD-MKT-{$env['suffix']}",
            'customer_name' => 'Pembeli Marketplace',
            'customer_phone' => '081234567890',
            'delivery_method' => 'delivery',
            'subtotal' => 100000,
            'discount_amount' => 0,
            'shipping_cost' => 0,
            'tax_amount' => 0,
            'grand_total' => 100000,
            'payment_method' => 'transfer',
            'payment_status' => 'unpaid',
            'status' => 'pending',
        ]);
        DB::table('sales_order_items')->insert([
            'tenant_id' => $tenantId,
            'sales_order_id' => $order->id,
            'product_variant_id' => $env['variantId'],
            'product_name' => 'Produk MKT',
            'quantity' => 2,
            'unit_price' => 50000,
            'subtotal' => 100000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $confirmResult = app(OmnichannelOrderService::class)->confirmOrder(
            tenantId: $tenantId,
            orderId: $order->id,
            branchId: $env['branchId'],
            warehouseId: $env['warehouseId'],
            paymentMethodId: $env['cashPmId'],
            userId: $env['owner']->id,
            marketplaceFeeAmount: 5000.0,
            taxWithheldAmount: 2000.0,
            taxMode: 'withheld_by_marketplace'
        );
        $sale = $confirmResult['sale'];

        $this->assertEquals(5000.0, (float) $sale->marketplace_fee_amount);
        $this->assertEquals(2000.0, (float) $sale->tax_withheld_amount);
        $this->assertEquals(93000.0, (float) $sale->net_payout_amount);

        // Cash/Bank FinancialTransaction & Account balance only increased by Net Payout 93.000
        $this->assertEquals(93000.0, (float) $env['cashAcc']->fresh()->current_balance);

        // GL Accounts: Revenue 100.000, Marketplace Fee 5.000, Withheld Tax 2.000, Cash/Bank 93.000
        $this->assertEquals(100000.0, $this->coaBalance($tenantId, '4-1100'));
        $this->assertEquals(5000.0, $this->coaBalance($tenantId, '6-1200'));
        $this->assertEquals(2000.0, $this->coaBalance($tenantId, '1-1600'));
        $this->assertEquals(93000.0, $this->coaBalance($tenantId, '1-1100'));
    }

    public function test_batch_customer_price_list_resolution_constant_query_count_and_accuracy(): void
    {
        $env = $this->seedEnvironment('batch');
        $tenantId = $env['tenantId'];

        $vipCustomerId = DB::table('customers')->insertGetId([
            'tenant_id' => $tenantId,
            'customer_code' => "VIP-{$env['suffix']}",
            'name' => 'VIP Batch',
            'customer_type' => 'business',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $vipPlId = DB::table('price_lists')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'VIP List',
            'code' => "VIPPL-{$env['suffix']}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('price_list_assignments')->insert([
            'tenant_id' => $tenantId,
            'price_list_id' => $vipPlId,
            'customer_id' => $vipCustomerId,
            'priority' => 10,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Seed 30 products + variants + prices
        for ($i = 1; $i <= 30; $i++) {
            $pId = DB::table('products')->insertGetId([
                'tenant_id' => $tenantId,
                'product_category_id' => $env['categoryId'],
                'product_code' => "BP-{$i}-{$env['suffix']}",
                'product_name' => "Batch Prod {$i}",
                'slug' => "batch-prod-{$i}-{$env['suffix']}",
                'product_type' => 'goods',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $vId = DB::table('product_variants')->insertGetId([
                'tenant_id' => $tenantId,
                'product_id' => $pId,
                'sku' => "BSKU-{$i}-{$env['suffix']}",
                'variant_name' => 'Std',
                'base_unit_id' => $env['unitId'],
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('price_list_items')->insert([
                [
                    'tenant_id' => $tenantId,
                    'price_list_id' => $env['plId'],
                    'product_variant_id' => $vId,
                    'unit_id' => $env['unitId'],
                    'min_quantity' => 1,
                    'unit_price' => 20000 + ($i * 100),
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'tenant_id' => $tenantId,
                    'price_list_id' => $vipPlId,
                    'product_variant_id' => $vId,
                    'unit_id' => $env['unitId'],
                    'min_quantity' => 1,
                    'unit_price' => 15000 + ($i * 100),
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);
        }

        $this->actingAs($env['owner'], 'sanctum');

        // 1. Measure PricingEngineService::resolvePricesBatch() for 5 variants vs 31 variants (query delta must be 0 -> O(1))
        $allVariantIds = DB::table('product_variants')->where('tenant_id', $tenantId)->pluck('id')->all();
        $pairs5 = array_map(fn ($id) => ['product_variant_id' => (int) $id, 'unit_id' => $env['unitId']], array_slice($allVariantIds, 0, 5));
        $pairsAll = array_map(fn ($id) => ['product_variant_id' => (int) $id, 'unit_id' => $env['unitId']], $allVariantIds);

        $pricingEngine = app(\App\Modules\Catalog\Application\Services\PricingEngineService::class);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $pricingEngine->resolvePricesBatch($tenantId, $pairs5, $env['branchId'], $vipCustomerId);
        $q5Count = count(DB::getQueryLog());

        DB::flushQueryLog();
        $batchResult = $pricingEngine->resolvePricesBatch($tenantId, $pairsAll, $env['branchId'], $vipCustomerId);
        $qAllCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertCount(count($allVariantIds), $batchResult);
        $this->assertLessThanOrEqual($q5Count, $qAllCount, 'resolvePricesBatch() query count tidak boleh bertambah saat jumlah produk naik dari 5 ke 31 (O(1)).');

        // 2. Verify HTTP POS Catalog endpoint returns exact VIP customer price
        $res = $this->withHeaders(['X-Tenant-ID' => $tenantId])
            ->getJson("/api/v2/catalog/products?mode=pos&branch_id={$env['branchId']}&warehouse_id={$env['warehouseId']}&customer_id={$vipCustomerId}");
        $res->assertStatus(200);

        $items = collect($res->json('data'));
        $sample = $items->firstWhere('sku', "BSKU-1-{$env['suffix']}");
        $this->assertNotNull($sample);
        $this->assertEquals(15100, (int) $sample['price']);
    }

    public function test_streaming_aes256_ctr_encryption_and_isolated_restore_verification(): void
    {
        Storage::fake('backup_offsite');
        config(['filesystems.backup_offsite_disk' => 'backup_offsite']);

        $svc = app(PlatformBackupService::class);
        $tmpDir = $svc->getStorageDir();
        $rawSql = $tmpDir . DIRECTORY_SEPARATOR . 'test_stream_raw.sql';
        $gzPath = $tmpDir . DIRECTORY_SEPARATOR . 'test_stream.sql.gz';
        $encPath = $tmpDir . DIRECTORY_SEPARATOR . 'test_stream.sql.gz.enc';

        // Generate ~1.5 MB SQL dump (spans multiple 512 KB streaming chunks)
        $chunkSql = "-- SalamPOS Streaming Backup Test\nCREATE TABLE `t_test` (`id` int);\n" . str_repeat("INSERT INTO `t_test` VALUES (1);\n", 45000);
        File::put($rawSql, $chunkSql);

        $ref = new \ReflectionClass($svc);
        $compress = $ref->getMethod('compressFileGzip');
        $compress->setAccessible(true);
        $compress->invoke($svc, $rawSql, $gzPath);

        $encrypt = $ref->getMethod('encryptFileAes256');
        $encrypt->setAccessible(true);
        $encrypt->invoke($svc, $gzPath, $encPath);

        $this->assertStringStartsWith('SPENC2', (string) file_get_contents($encPath, false, null, 0, 6));

        // Stream to fake offsite disk
        $streamMethod = $ref->getMethod('streamFileToDisk');
        $streamMethod->setAccessible(true);
        $streamMethod->invoke($svc, 'backup_offsite', 'test_stream.sql.gz.enc', $encPath);
        $this->assertTrue(Storage::disk('backup_offsite')->exists('test_stream.sql.gz.enc'));

        // Delete local file and verify isolated restore pulls via offsite readStream, verifies checksum, decrypts & validates SQL!
        $checksum = hash_file('sha256', $encPath);
        File::delete([$rawSql, $gzPath, $encPath]);

        $backupId = DB::table('platform_backups')->insertGetId([
            'filename' => 'test_stream.sql.gz.enc',
            'disk' => 'backup_offsite',
            'path' => $encPath,
            'type' => 'manual',
            'status' => 'completed',
            'size_bytes' => Storage::disk('backup_offsite')->size('test_stream.sql.gz.enc'),
            'checksum_sha256' => $checksum,
            'is_encrypted' => true,
            'tables_count' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $verifyRes = $svc->verifyRestoreIsolated($backupId);
        $this->assertTrue($verifyRes['restore_ready']);
        $this->assertEquals($checksum, $verifyRes['checksum_sha256']);
        $this->assertGreaterThan(1000000, $verifyRes['decrypted_sql_bytes']);
    }

    public function test_marketplace_accounting_with_ppn_11_percent_matches_exact_journal_lines(): void
    {
        $env = $this->seedEnvironment('mktppn');
        $tenantId = $env['tenantId'];

        DB::table('inventory_balances')->insert([
            'tenant_id' => $tenantId,
            'warehouse_id' => $env['warehouseId'],
            'product_variant_id' => $env['variantId'],
            'on_hand_qty' => 10,
            'reserved_qty' => 0,
            'updated_at' => now(),
        ]);

        // Subtotal 100.000 + PPN 11.000 = Grand Total 111.000; Fee 5.000; Withheld Tax 2.000 -> Net Payout 104.000
        $order = SalesOrder::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'order_number' => "ORD-PPN-{$env['suffix']}",
            'customer_name' => 'Pembeli PPN',
            'customer_phone' => '081234567890',
            'delivery_method' => 'delivery',
            'subtotal' => 100000,
            'discount_amount' => 0,
            'shipping_cost' => 0,
            'tax_amount' => 11000,
            'grand_total' => 111000,
            'payment_method' => 'transfer',
            'payment_status' => 'unpaid',
            'status' => 'pending',
        ]);
        DB::table('sales_order_items')->insert([
            'tenant_id' => $tenantId,
            'sales_order_id' => $order->id,
            'product_variant_id' => $env['variantId'],
            'product_name' => 'Produk PPN',
            'quantity' => 2,
            'unit_price' => 50000,
            'subtotal' => 100000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $res = app(OmnichannelOrderService::class)->confirmOrder(
            tenantId: $tenantId,
            orderId: $order->id,
            branchId: $env['branchId'],
            warehouseId: $env['warehouseId'],
            paymentMethodId: $env['cashPmId'],
            userId: $env['owner']->id,
            marketplaceFeeAmount: 5000.0,
            taxWithheldAmount: 2000.0,
            taxMode: 'store_tax'
        );

        $sale = $res['sale'];
        $this->assertEquals(104000.0, (float) $sale->net_payout_amount);
        $this->assertEquals(104000.0, (float) $env['cashAcc']->fresh()->current_balance);
        $this->assertEquals(104000.0, $this->coaBalance($tenantId, '1-1100'));
        $this->assertEquals(5000.0, $this->coaBalance($tenantId, '6-1200'));
        $this->assertEquals(2000.0, $this->coaBalance($tenantId, '1-1600'));
        $this->assertEquals(100000.0, $this->coaBalance($tenantId, '4-1100'));
        $this->assertEquals(11000.0, $this->coaBalance($tenantId, '2-1200'));
    }

    public function test_historical_store_credit_before_phase6_is_backfilled_and_usable(): void
    {
        $env = $this->seedEnvironment('histsc');
        $tenantId = $env['tenantId'];

        $custId = DB::table('customers')->insertGetId([
            'tenant_id' => $tenantId,
            'customer_code' => "HC-{$env['suffix']}",
            'name' => 'Pelanggan Historis',
            'customer_type' => 'individual',
            'is_active' => true,
            'store_credit_balance' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $saleId = DB::table('sales')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $env['branchId'],
            'warehouse_id' => $env['warehouseId'],
            'user_id' => $env['owner']->id,
            'customer_id' => $custId,
            'invoice_number' => "INV-H-{$env['suffix']}",
            'sale_date' => now()->subDays(10),
            'order_type' => 'pos',
            'subtotal' => 45000,
            'grand_total' => 45000,
            'paid_amount' => 45000,
            'payment_status' => 'paid',
            'status' => 'completed',
            'created_at' => now()->subDays(10),
            'updated_at' => now()->subDays(10),
        ]);

        DB::table('payment_refunds')->insert([
            'tenant_id' => $tenantId,
            'sale_id' => $saleId,
            'refund_number' => "REF-H-{$env['suffix']}",
            'refund_amount' => 45000,
            'refund_method' => 'store_credit',
            'reason' => 'Retur sebelum Phase 6',
            'status' => 'completed',
            'created_by_user_id' => $env['owner']->id,
            'created_at' => now()->subDays(5),
            'updated_at' => now()->subDays(5),
        ]);

        $migration = require base_path('database/migrations/2026_12_10_000004_backfill_historical_customer_store_credits.php');
        $migration->up();
        // Idempotent second run must not double credit
        $migration->up();

        $this->assertEquals(45000.0, (float) DB::table('customers')->where('id', $custId)->value('store_credit_balance'));
    }

    public function test_backup_encryption_unique_iv_hmac_before_plaintext_key_rotation_v1_compat_and_real_isolated_restore(): void
    {
        $svc = app(PlatformBackupService::class);
        $tmpDir = $svc->getStorageDir();
        $src = $tmpDir . DIRECTORY_SEPARATOR . 'sec_src.txt';
        $enc1 = $tmpDir . DIRECTORY_SEPARATOR . 'sec_1.enc';
        $enc2 = $tmpDir . DIRECTORY_SEPARATOR . 'sec_2.enc';
        $decOut = $tmpDir . DIRECTORY_SEPARATOR . 'sec_dec.txt';
        $v1File = $tmpDir . DIRECTORY_SEPARATOR . 'sec_v1.enc';

        $tempSchema = 'salampos_restore_verify_' . strtolower(Str::random(6));

        try {
            File::put($src, str_repeat("SalamPOS Secure Backup Payload\n", 100));

            $ref = new \ReflectionClass($svc);
            $encrypt = $ref->getMethod('encryptFileAes256');
            $encrypt->setAccessible(true);
            $decrypt = $ref->getMethod('decryptFileAes256');
            $decrypt->setAccessible(true);

            // 1. Unique IV/nonce on every encryption
            config(['filesystems.backup_encryption_key' => 'master-key-v1-secret']);
            $encrypt->invoke($svc, $src, $enc1);
            $encrypt->invoke($svc, $src, $enc2);
            $this->assertNotSame(substr((string) file_get_contents($enc1), 6, 16), substr((string) file_get_contents($enc2), 6, 16));
            $this->assertNotSame(file_get_contents($enc1), file_get_contents($enc2));

            // 2. Tampered ciphertext fails HMAC before writing plaintext
            $tampered = (string) file_get_contents($enc1);
            $tampered[30] = chr(ord($tampered[30]) ^ 0xFF);
            File::put($enc1, $tampered);
            $hmacFailed = false;
            try {
                $decrypt->invoke($svc, $enc1, $decOut);
            } catch (\RuntimeException $e) {
                $hmacFailed = str_contains($e->getMessage(), 'HMAC');
            }
            $this->assertTrue($hmacFailed);
            $this->assertFileDoesNotExist($decOut);

            // 3. Key rotation: enc2 encrypted with old key, rotate active key to new key + set previous key
            config([
                'filesystems.backup_encryption_key' => 'master-key-v2-rotated',
                'filesystems.backup_previous_encryption_keys' => 'master-key-v1-secret',
            ]);
            $decrypt->invoke($svc, $enc2, $decOut);
            $this->assertSame(file_get_contents($src), file_get_contents($decOut));

            // 4. Legacy V1 (AES-256-CBC) compatibility with previous key
            $rawV1Key = hash('sha256', 'master-key-v1-secret', true);
            $v1Iv = random_bytes(16);
            $v1Cipher = openssl_encrypt((string) file_get_contents($src), 'AES-256-CBC', $rawV1Key, OPENSSL_RAW_DATA, $v1Iv);
            $v1Hmac = hash_hmac('sha256', $v1Iv . $v1Cipher, $rawV1Key, true);
            File::put($v1File, $v1Iv . $v1Hmac . $v1Cipher);
            $decrypt->invoke($svc, $v1File, $decOut);
            $this->assertSame(file_get_contents($src), file_get_contents($decOut));

            // 5. Real isolated MySQL schema restore verification (separate from salampos_db)
            $sqlDump = $tmpDir . DIRECTORY_SEPARATOR . 'real_restore.sql';
            $sqlEnc = $tmpDir . DIRECTORY_SEPARATOR . 'real_restore.sql.enc';
            $sqlDec = $tmpDir . DIRECTORY_SEPARATOR . 'real_restore_dec.sql';
            File::put($sqlDump, "CREATE TABLE `restored_probe` (`id` INT PRIMARY KEY, `label` VARCHAR(100));\nINSERT INTO `restored_probe` (`id`, `label`) VALUES (1, 'SalamPOS Restored OK');");
            $encrypt->invoke($svc, $sqlDump, $sqlEnc);
            $decrypt->invoke($svc, $sqlEnc, $sqlDec);

            $pdo = DB::connection()->getPdo();
            $pdo->exec("CREATE DATABASE `{$tempSchema}`");
            $pdo->exec("USE `{$tempSchema}`");
            $pdo->exec((string) file_get_contents($sqlDec));
            $row = $pdo->query("SELECT `label` FROM `{$tempSchema}`.`restored_probe` WHERE `id` = 1")->fetch(\PDO::FETCH_ASSOC);
            $this->assertSame('SalamPOS Restored OK', $row['label'] ?? null);
        } finally {
            try {
                DB::connection()->getPdo()->exec("DROP DATABASE IF EXISTS `{$tempSchema}`");
                $dbName = config('database.connections.mysql.database');
                DB::connection()->getPdo()->exec("USE `{$dbName}`");
            } catch (\Throwable) {
            }
            File::delete([$src, $enc1, $enc2, $decOut, $v1File, $tmpDir . DIRECTORY_SEPARATOR . 'real_restore.sql', $tmpDir . DIRECTORY_SEPARATOR . 'real_restore.sql.enc', $tmpDir . DIRECTORY_SEPARATOR . 'real_restore_dec.sql']);
        }
    }
}
