<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Finance\Application\Services\GeneralLedgerService;
use App\Modules\Finance\Application\Services\StandardCoaService;
use App\Modules\Finance\Domain\Models\FinancialAccount;
use App\Modules\Finance\Domain\Models\JournalEntry;
use App\Modules\Finance\Domain\Models\JournalEntryLine;
use App\Modules\Inventory\Domain\Models\InventoryCostBalance;
use App\Modules\Procurement\Application\Services\GoodsReceiptService;
use App\Modules\Procurement\Application\Services\PurchaseOrderService;
use App\Modules\Procurement\Application\Services\PurchaseReturnService;
use App\Modules\Procurement\Application\Services\SupplierInvoiceService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase4FeatureCompletionTest extends TestCase
{
    use DatabaseTransactions;

    private function seedEnvironment(string $tag = 'p4'): array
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

        // Activate Enterprise subscription so all Phase 4 features are entitled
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

        $unitId = (int) DB::table('units')->where('tenant_id', $tenantId)->value('id');
        if ($unitId === 0) {
            $unitId = DB::table('units')->insertGetId([
                'tenant_id' => $tenantId,
                'unit_name' => 'Pcs',
                'unit_symbol' => 'PCS',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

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
            'product_code' => "SKU-{$suffix}",
            'product_name' => "Produk Uji {$suffix}",
            'slug' => "produk-uji-{$suffix}",
            'product_type' => 'goods',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $variantId = DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenantId,
            'product_id' => $productId,
            'sku' => "VAR-{$suffix}",
            'variant_name' => 'Standard',
            'base_unit_id' => $unitId,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $defaultPriceListId = DB::table('price_lists')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Harga Normal',
            'code' => "STD-{$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('price_list_items')->insert([
            'tenant_id' => $tenantId,
            'price_list_id' => $defaultPriceListId,
            'product_variant_id' => $variantId,
            'unit_id' => $unitId,
            'min_quantity' => 1,
            'unit_price' => 25000,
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
            'defaultPriceListId',
            'suffix'
        );
    }

    // =========================================================================
    // 1. SHIPPING CRUD & STOREFRONT INTEGRATION
    // =========================================================================

    public function test_shipping_crud_and_tenant_isolation_and_storefront_integration(): void
    {
        $envA = $this->seedEnvironment('shipA');
        $envB = $this->seedEnvironment('shipB');

        // Omnichannel settings & Online Store for Tenant A
        DB::table('tenant_settings')->updateOrInsert(
            ['tenant_id' => $envA['tenantId'], 'setting_key' => 'omnichannel_settings'],
            [
                'setting_value' => json_encode([
                    'default_branch_id' => $envA['branchId'],
                    'default_warehouse_id' => $envA['warehouseId'],
                    'pickup_in_store_enabled' => true,
                    'delivery_enabled' => true,
                    'bank_transfer_enabled' => true,
                    'qris_enabled' => true,
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        DB::table('online_stores')->insert([
            'tenant_id' => $envA['tenantId'],
            'slug' => "toko-{$envA['suffix']}",
            'name' => 'Toko Uji Shipping',
            'template_key' => 'default',
            'template_version' => '1.0.0',
            'is_published' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($envA['owner'], 'sanctum');

        // Create provider
        $provRes = $this->withHeaders(['X-Tenant-ID' => $envA['tenantId']])
            ->postJson('/api/v2/omnichannel/shipping/providers', [
                'code' => 'jne',
                'name' => 'JNE Express',
                'is_active' => true,
            ]);
        $provRes->assertStatus(201);
        $providerId = (int) $provRes->json('data.id');

        // Duplicate code rejected
        $dupRes = $this->withHeaders(['X-Tenant-ID' => $envA['tenantId']])
            ->postJson('/api/v2/omnichannel/shipping/providers', [
                'code' => 'jne',
                'name' => 'JNE Duplicate',
            ]);
        $dupRes->assertStatus(422);

        // Create rate
        $rateRes = $this->withHeaders(['X-Tenant-ID' => $envA['tenantId']])
            ->postJson('/api/v2/omnichannel/shipping/rates', [
                'shipping_provider_id' => $providerId,
                'rate_type' => 'flat',
                'destination_city' => 'Jakarta',
                'base_rate' => 15000,
                'per_kg_rate' => 5000,
                'estimated_delivery_days' => '2-3 hari',
                'is_active' => true,
            ]);
        $rateRes->assertStatus(201);
        $rateId = (int) $rateRes->json('data.id');

        // Negative rate rejected
        $negRes = $this->withHeaders(['X-Tenant-ID' => $envA['tenantId']])
            ->postJson('/api/v2/omnichannel/shipping/rates', [
                'shipping_provider_id' => $providerId,
                'rate_type' => 'flat',
                'base_rate' => -1000,
            ]);
        $negRes->assertStatus(422);

        // Tenant B cannot update or delete Tenant A's provider/rate
        $this->actingAs($envB['owner'], 'sanctum');
        $this->withHeaders(['X-Tenant-ID' => $envB['tenantId']])
            ->putJson("/api/v2/omnichannel/shipping/rates/{$rateId}", ['base_rate' => 1000])
            ->assertStatus(404);

        // Inactive rate must not appear in storefront show()
        $this->actingAs($envA['owner'], 'sanctum');
        $inactiveRateRes = $this->withHeaders(['X-Tenant-ID' => $envA['tenantId']])
            ->postJson('/api/v2/omnichannel/shipping/rates', [
                'shipping_provider_id' => $providerId,
                'rate_type' => 'flat',
                'destination_city' => 'Bandung',
                'base_rate' => 25000,
                'is_active' => false,
            ]);
        $inactiveRateRes->assertStatus(201);
        $inactiveRateId = (int) $inactiveRateRes->json('data.id');

        // Public Storefront show exposes active shipping rate, excludes inactive rate
        $showRes = $this->getJson("/api/v2/omnichannel/public/store/toko-{$envA['suffix']}");
        $showRes->assertStatus(200);
        $rates = $showRes->json('data.settings.shipping_options') ?? [];
        $this->assertNotEmpty(array_filter($rates, fn ($r) => (int) ($r['id'] ?? 0) === $rateId));
        $this->assertEmpty(array_filter($rates, fn ($r) => (int) ($r['id'] ?? 0) === $inactiveRateId));

        // Update active rate does not affect historical sales_orders
        DB::table('inventory_balances')->insert([
            'tenant_id' => $envA['tenantId'],
            'warehouse_id' => $envA['warehouseId'],
            'product_variant_id' => $envA['variantId'],
            'on_hand_qty' => 10,
            'reserved_qty' => 0,
            'updated_at' => now(),
        ]);
        $checkoutRes = $this->postJson("/api/v2/omnichannel/public/store/toko-{$envA['suffix']}/checkout", [
            'customer_name' => 'Pembeli Uji',
            'customer_phone' => '081234567890',
            'delivery_method' => 'delivery',
            'shipping_address' => 'Jl. Merdeka No. 1',
            'shipping_rate_id' => $rateId,
            'payment_method' => 'transfer',
            'items' => [['product_variant_id' => $envA['variantId'], 'quantity' => 1]],
        ]);
        $checkoutRes->assertStatus(201);
        $orderRow = DB::table('sales_orders')->where('tenant_id', $envA['tenantId'])->latest('id')->first();
        $this->assertNotNull($orderRow);
        $orderId = (int) $orderRow->id;
        $this->assertEquals(15000, (float) $orderRow->shipping_cost);

        // Updating rate to 30.000 must not alter historical order
        $this->actingAs($envA['owner'], 'sanctum');
        $this->withHeaders(['X-Tenant-ID' => $envA['tenantId']])
            ->putJson("/api/v2/omnichannel/shipping/rates/{$rateId}", ['base_rate' => 30000])
            ->assertStatus(200);
        $this->assertEquals(15000, (float) DB::table('sales_orders')->where('id', $orderId)->value('shipping_cost'));
    }

    // =========================================================================
    // 2. PURCHASE RETURN (PARTIAL/FULL, AP REDUCTION, CREDIT NOTE, IDEMPOTENCY)
    // =========================================================================

    public function test_purchase_return_partial_unpaid_ap_reduction_and_idempotency(): void
    {
        $env = $this->seedEnvironment('pr1');
        $tenantId = $env['tenantId'];
        $branchId = $env['branchId'];
        $warehouseId = $env['warehouseId'];

        $supplierId = DB::table('suppliers')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'PT Pemasok Uji',
            'code' => "SUP-{$env['suffix']}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Create PO + Receive GRN (10 pcs @ 10.000 = 100.000) + Supplier Invoice (unpaid)
        $po = app(PurchaseOrderService::class)->createPurchaseOrder(
            tenantId: $tenantId,
            branchId: $branchId,
            supplierId: $supplierId,
            items: [[
                'product_variant_id' => $env['variantId'],
                'unit_id' => $env['unitId'],
                'ordered_qty' => 10,
                'unit_price' => 10000,
            ]],
            userId: $env['owner']->id
        );

        $poItem = $po->items->first();
        $grn = app(GoodsReceiptService::class)->receiveFromPurchaseOrder(
            tenantId: $tenantId,
            purchaseOrderId: $po->id,
            warehouseId: $warehouseId,
            receivedItems: [[
                'purchase_order_item_id' => $poItem->id,
                'received_qty' => 10,
                'unit_cost' => 10000,
            ]],
            userId: $env['owner']->id
        );

        $grnItem = $grn->items->first();
        $invoice = app(SupplierInvoiceService::class)->createSupplierInvoice(
            tenantId: $tenantId,
            branchId: $branchId,
            supplierId: $supplierId,
            supplierInvoiceNumber: "INV-SUP-{$env['suffix']}",
            invoiceDate: now()->toDateString(),
            dueDate: now()->addDays(14)->toDateString(),
            purchaseOrderId: $po->id,
            items: [[
                'goods_receipt_item_id' => $grnItem->id,
                'product_variant_id' => $env['variantId'],
                'quantity' => 10,
                'unit_price' => 10000,
            ]],
            goodsReceiptIds: [$grn->id],
            userId: $env['owner']->id
        );

        $prService = app(PurchaseReturnService::class);
        $grnItem = $grn->items->first();

        // Attempt over-return (> 10) must fail
        $overThrown = false;
        try {
            $prService->createPurchaseReturn(
                tenantId: $tenantId,
                branchId: $branchId,
                warehouseId: $warehouseId,
                supplierId: $supplierId,
                items: [[
                    'product_variant_id' => $env['variantId'],
                    'goods_receipt_item_id' => $grnItem->id,
                    'quantity' => 11,
                    'unit_cost' => 10000,
                ]],
                goodsReceiptId: $grn->id,
                reason: 'Terlalu banyak',
                userId: $env['owner']->id
            );
        } catch (\Throwable $e) {
            $overThrown = true;
        }
        $this->assertTrue($overThrown, 'Seharusnya menolak retur melebihi kuantitas diterima.');

        // Valid partial return: 3 pcs @ 10.000 = 30.000
        $draft = $prService->createPurchaseReturn(
            tenantId: $tenantId,
            branchId: $branchId,
            warehouseId: $warehouseId,
            supplierId: $supplierId,
            items: [[
                'product_variant_id' => $env['variantId'],
                'goods_receipt_item_id' => $grnItem->id,
                'unit_id' => $env['unitId'],
                'quantity' => 3,
                'unit_cost' => 10000,
            ]],
            goodsReceiptId: $grn->id,
            reason: 'Barang cacat',
            userId: $env['owner']->id
        );

        $prService->approvePurchaseReturn($tenantId, $draft->id, $env['owner']->id);
        $completed = $prService->completePurchaseReturn($tenantId, $draft->id, $env['owner']->id);

        $this->assertSame('completed', $completed->status);
        $this->assertEquals(30000, (float) $completed->total_amount);

        // Stock reduced from 10 to 7
        $qtyAfter = (float) DB::table('inventory_balances')
            ->where('tenant_id', $tenantId)
            ->where('warehouse_id', $warehouseId)
            ->where('product_variant_id', $env['variantId'])
            ->value('on_hand_qty');
        $this->assertEquals(7, $qtyAfter);

        // MAC preserved at 10.000
        $costBalance = InventoryCostBalance::where('tenant_id', $tenantId)
            ->where('warehouse_id', $warehouseId)
            ->where('product_variant_id', $env['variantId'])
            ->first();
        $this->assertEquals(10000, (float) $costBalance->moving_average_cost);
        $this->assertEquals(7, (float) $costBalance->total_quantity);

        // Payable reduced from 100.000 to 70.000
        $payable = DB::table('payables')->where('supplier_invoice_id', $invoice->id)->first();
        $this->assertEquals(70000, (float) $payable->remaining_amount);
        $this->assertSame('partially_paid', $payable->status);

        // Balanced GL Journal exists for purchase_return
        $journal = JournalEntry::where('tenant_id', $tenantId)
            ->where('source_type', 'purchase_return')
            ->where('source_id', $completed->id)
            ->first();
        $this->assertNotNull($journal);
        $debit = (float) JournalEntryLine::where('journal_entry_id', $journal->id)->sum('debit');
        $credit = (float) JournalEntryLine::where('journal_entry_id', $journal->id)->sum('credit');
        $this->assertEquals(30000, $debit);
        $this->assertEquals(30000, $credit);

        // Double completion must fail without reducing stock or creating duplicate journal
        $doubleThrown = false;
        try {
            $prService->completePurchaseReturn($tenantId, $draft->id, $env['owner']->id);
        } catch (\Throwable $e) {
            $doubleThrown = true;
        }
        $this->assertTrue($doubleThrown, 'Double completion seharusnya ditolak.');
        $this->assertEquals(
            1,
            JournalEntry::where('tenant_id', $tenantId)->where('source_type', 'purchase_return')->where('source_id', $completed->id)->count()
        );

        // Sequential return exceeding remaining returnable qty (10 - 3 = 7, trying 8) must fail
        $seqOverThrown = false;
        try {
            $prService->createPurchaseReturn(
                tenantId: $tenantId,
                branchId: $branchId,
                warehouseId: $warehouseId,
                supplierId: $supplierId,
                items: [[
                    'product_variant_id' => $env['variantId'],
                    'goods_receipt_item_id' => $grnItem->id,
                    'quantity' => 8,
                    'unit_cost' => 10000,
                ]],
                goodsReceiptId: $grn->id,
                reason: 'Melebihi sisa retur',
                userId: $env['owner']->id
            );
        } catch (\Throwable $e) {
            $seqOverThrown = true;
        }
        $this->assertTrue($seqOverThrown, 'Retur kedua yang melebihi sisa qty harus ditolak.');
    }

    public function test_purchase_return_for_paid_invoice_creates_supplier_credit_note_and_rejects_insufficient_stock(): void
    {
        $env = $this->seedEnvironment('pr2');
        $tenantId = $env['tenantId'];
        $branchId = $env['branchId'];
        $warehouseId = $env['warehouseId'];

        $supplierId = DB::table('suppliers')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'PT Pemasok Lunas',
            'code' => "SUPL-{$env['suffix']}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $po = app(PurchaseOrderService::class)->createPurchaseOrder(
            tenantId: $tenantId,
            branchId: $branchId,
            supplierId: $supplierId,
            items: [[
                'product_variant_id' => $env['variantId'],
                'unit_id' => $env['unitId'],
                'ordered_qty' => 5,
                'unit_price' => 20000,
            ]],
            userId: $env['owner']->id
        );
        $poItem = $po->items->first();
        $grn = app(GoodsReceiptService::class)->receiveFromPurchaseOrder(
            tenantId: $tenantId,
            purchaseOrderId: $po->id,
            warehouseId: $warehouseId,
            receivedItems: [['purchase_order_item_id' => $poItem->id, 'received_qty' => 5, 'unit_cost' => 20000]],
            userId: $env['owner']->id
        );

        $grnItem = $grn->items->first();
        $invoice = app(SupplierInvoiceService::class)->createSupplierInvoice(
            tenantId: $tenantId,
            branchId: $branchId,
            supplierId: $supplierId,
            supplierInvoiceNumber: "INV-LUNAS-{$env['suffix']}",
            invoiceDate: now()->toDateString(),
            dueDate: now()->addDays(7)->toDateString(),
            purchaseOrderId: $po->id,
            items: [[
                'goods_receipt_item_id' => $grnItem->id,
                'product_variant_id' => $env['variantId'],
                'quantity' => 5,
                'unit_price' => 20000,
            ]],
            goodsReceiptIds: [$grn->id],
            userId: $env['owner']->id
        );

        // Mark payable as fully paid
        DB::table('payables')->where('supplier_invoice_id', $invoice->id)->update([
            'paid_amount' => 100000,
            'status' => 'paid',
        ]);

        $prService = app(PurchaseReturnService::class);
        $grnItem = $grn->items->first();

        $draft = $prService->createPurchaseReturn(
            tenantId: $tenantId,
            branchId: $branchId,
            warehouseId: $warehouseId,
            supplierId: $supplierId,
            items: [[
                'product_variant_id' => $env['variantId'],
                'goods_receipt_item_id' => $grnItem->id,
                'quantity' => 2,
                'unit_cost' => 20000,
            ]],
            goodsReceiptId: $grn->id,
            reason: 'Retur setelah lunas',
            userId: $env['owner']->id
        );

        $prService->approvePurchaseReturn($tenantId, $draft->id, $env['owner']->id);
        $completed = $prService->completePurchaseReturn($tenantId, $draft->id, $env['owner']->id);

        // Credit Note created for 40.000
        $cn = DB::table('supplier_credit_notes')->where('purchase_return_id', $completed->id)->first();
        $this->assertNotNull($cn);
        $this->assertEquals(40000, (float) $cn->amount);
        $this->assertEquals(40000, (float) $cn->remaining_amount);

        // Insufficient stock test: reduce balance to 1, then try to return 2
        DB::table('inventory_balances')
            ->where('tenant_id', $tenantId)
            ->where('warehouse_id', $warehouseId)
            ->where('product_variant_id', $env['variantId'])
            ->update(['on_hand_qty' => 1]);

        $draftInsufficient = $prService->createPurchaseReturn(
            tenantId: $tenantId,
            branchId: $branchId,
            warehouseId: $warehouseId,
            supplierId: $supplierId,
            items: [[
                'product_variant_id' => $env['variantId'],
                'goods_receipt_item_id' => $grnItem->id,
                'quantity' => 2,
                'unit_cost' => 20000,
            ]],
            goodsReceiptId: $grn->id,
            reason: 'Stok kurang',
            userId: $env['owner']->id
        );
        $prService->approvePurchaseReturn($tenantId, $draftInsufficient->id, $env['owner']->id);

        $insuffThrown = false;
        try {
            $prService->completePurchaseReturn($tenantId, $draftInsufficient->id, $env['owner']->id);
        } catch (\Throwable $e) {
            $insuffThrown = true;
        }
        $this->assertTrue($insuffThrown, 'Seharusnya gagal saat stok gudang tidak mencukupi.');
    }

    // =========================================================================
    // 3. IMPORT / EXPORT (TEMPLATE, PREVIEW, SKIP/UPDATE/REJECT, SANITIZATION)
    // =========================================================================

    public function test_import_export_template_preview_execute_and_formula_injection_protection(): void
    {
        $envA = $this->seedEnvironment('impA');
        $envB = $this->seedEnvironment('impB');

        $this->actingAs($envA['owner'], 'sanctum');

        // 1. Download template
        $tplRes = $this->withHeaders(['X-Tenant-ID' => $envA['tenantId']])
            ->get('/api/v2/catalog/import-export/products/template');
        $tplRes->assertStatus(200);
        $tplContent = $tplRes->streamedContent();
        $this->assertStringContainsString('product_code,product_name,category_name', $tplContent);

        // 2. Preview CSV with 1 valid row and 1 invalid row (missing product_name)
        $csvContent = "product_code,product_name,category_name,sku,barcode,unit_name,selling_price,cost_price,opening_stock,is_active\n"
            . "PRD-IMP1,Kopi Susu Gula Aren,Minuman,IMP-001,8990001,Pcs,18000,9000,0,1\n"
            . "PRD-BAD,,Minuman,IMP-BAD,8990002,Pcs,15000,7000,0,1\n";
        $file = UploadedFile::fake()->createWithContent('products.csv', $csvContent);

        $previewRes = $this->withHeaders(['X-Tenant-ID' => $envA['tenantId']])
            ->post('/api/v2/catalog/import-export/products/preview', [
                'file' => $file,
                'duplicate_mode' => 'skip',
            ]);
        $previewRes->assertStatus(200);
        $this->assertEquals(1, $previewRes->json('data.valid_count'));
        $this->assertEquals(1, $previewRes->json('data.invalid_count'));

        // 3. Execute import (skip)
        $fileExec = UploadedFile::fake()->createWithContent('products.csv', $csvContent);
        $execRes = $this->withHeaders(['X-Tenant-ID' => $envA['tenantId']])
            ->post('/api/v2/catalog/import-export/products/execute', [
                'file' => $fileExec,
                'duplicate_mode' => 'skip',
            ]);
        $execRes->assertStatus(200);
        $this->assertEquals(1, $execRes->json('data.created'));
        $this->assertEquals(1, $execRes->json('data.failed'));

        // 4. Execute duplicate with update mode
        $csvUpdate = "product_code,product_name,category_name,sku,barcode,unit_name,selling_price,cost_price,opening_stock,is_active\n"
            . "PRD-IMP1,Kopi Susu Updated,Minuman,IMP-001,8990001,Pcs,21000,9500,0,1\n";
        $fileUpd = UploadedFile::fake()->createWithContent('update.csv', $csvUpdate);
        $updRes = $this->withHeaders(['X-Tenant-ID' => $envA['tenantId']])
            ->post('/api/v2/catalog/import-export/products/execute', [
                'file' => $fileUpd,
                'duplicate_mode' => 'update',
            ]);
        $updRes->assertStatus(200);
        $this->assertEquals(1, $updRes->json('data.updated'));
        $this->assertDatabaseHas('products', [
            'tenant_id' => $envA['tenantId'],
            'product_name' => 'Kopi Susu Updated',
        ]);

        // 5. Formula injection protection & tenant isolation on Customer export
        DB::table('customers')->insert([
            'tenant_id' => $envA['tenantId'],
            'customer_code' => "CUST-A-{$envA['suffix']}",
            'name' => '=CMD("calc")',
            'customer_type' => 'individual',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('customers')->insert([
            'tenant_id' => $envB['tenantId'],
            'customer_code' => "CUST-B-{$envB['suffix']}",
            'name' => 'Pelanggan Tenant B Rahasia',
            'customer_type' => 'individual',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $expRes = $this->withHeaders(['X-Tenant-ID' => $envA['tenantId']])
            ->get('/api/v2/catalog/import-export/customers/export');
        $expRes->assertStatus(200);
        $expCsv = $expRes->streamedContent();
        $this->assertStringContainsString("'=CMD", $expCsv);
        $this->assertStringNotContainsString('Pelanggan Tenant B Rahasia', $expCsv);

        // 6. Numeric negative value is preserved without formula-quote corruption
        $this->assertSame('-1500', \App\Core\Support\CsvSpreadsheetHelper::sanitizeCell('-1500'));
        $this->assertSame("'-1+1", \App\Core\Support\CsvSpreadsheetHelper::sanitizeCell('-1+1'));

        // 7. Reject mode aborts entire batch if duplicate exists
        $csvReject = "product_code,product_name,category_name,sku,barcode,unit_name,selling_price,cost_price,opening_stock,is_active\n"
            . "PRD-NEW9,Produk Baru Reject,Minuman,NEW-999,8999999,Pcs,12000,6000,0,1\n"
            . "PRD-IMP1,Kopi Susu Duplicate,Minuman,IMP-001,8990001,Pcs,21000,9500,0,1\n";
        $fileReject = UploadedFile::fake()->createWithContent('reject.csv', $csvReject);
        $rejRes = $this->withHeaders(['X-Tenant-ID' => $envA['tenantId']])
            ->post('/api/v2/catalog/import-export/products/execute', [
                'file' => $fileReject,
                'duplicate_mode' => 'reject',
            ]);
        $rejRes->assertStatus(200);
        $this->assertEquals(0, $rejRes->json('data.created'));
        $this->assertGreaterThan(0, $rejRes->json('data.failed'));
        $this->assertDatabaseMissing('product_variants', [
            'tenant_id' => $envA['tenantId'],
            'sku' => 'NEW-999',
        ]);
    }

    // =========================================================================
    // 4. CUSTOMER PRICE LIST + POS RESOLUTION + SERVER AUTHORITATIVE CHECKOUT
    // =========================================================================

    public function test_customer_price_list_crud_resolution_and_server_authoritative_pos_checkout(): void
    {
        $env = $this->seedEnvironment('cpl');
        $tenantId = $env['tenantId'];
        $branchId = $env['branchId'];
        $warehouseId = $env['warehouseId'];

        // Seed stock 10 pcs + Cash account + open Cashier Shift
        DB::table('inventory_balances')->insert([
            'tenant_id' => $tenantId,
            'warehouse_id' => $warehouseId,
            'product_variant_id' => $env['variantId'],
            'on_hand_qty' => 10,
            'reserved_qty' => 0,
            'updated_at' => now(),
        ]);

        $cashAccount = FinancialAccount::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('account_type', 'cash')
            ->firstOrFail();

        $registerId = DB::table('cash_registers')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'code' => "REG-{$env['suffix']}",
            'name' => 'Kasir Utama',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('cashier_shifts')->insert([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'cash_register_id' => $registerId,
            'user_id' => $env['owner']->id,
            'shift_number' => "SHF-{$env['suffix']}",
            'opening_cash' => 100000,
            'status' => 'open',
            'opened_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $vipCustomerId = DB::table('customers')->insertGetId([
            'tenant_id' => $tenantId,
            'customer_code' => "VIP-C-{$env['suffix']}",
            'name' => 'Reseller VIP',
            'customer_type' => 'business',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($env['owner'], 'sanctum');

        // Create Customer Price List via API (18.000 instead of default 25.000)
        $plRes = $this->withHeaders(['X-Tenant-ID' => $tenantId])
            ->postJson('/api/v2/catalog/price-lists', [
                'name' => 'Harga Reseller VIP',
                'code' => "VIP-{$env['suffix']}",
                'is_active' => true,
            ]);
        $plRes->assertStatus(201);
        $vipPriceListId = (int) $plRes->json('data.id');

        $this->withHeaders(['X-Tenant-ID' => $tenantId])
            ->postJson("/api/v2/catalog/price-lists/{$vipPriceListId}/items", [
                'product_variant_id' => $env['variantId'],
                'unit_id' => $env['unitId'],
                'min_quantity' => 1,
                'unit_price' => 18000,
            ])
            ->assertStatus(200);

        $this->withHeaders(['X-Tenant-ID' => $tenantId])
            ->postJson("/api/v2/catalog/price-lists/{$vipPriceListId}/assignments", [
                'customer_id' => $vipCustomerId,
            ])
            ->assertStatus(201);

        // Inactive/expired price list with lower price (5.000) must be ignored
        $expiredPlId = DB::table('price_lists')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Promo Expired',
            'code' => "EXP-{$env['suffix']}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('price_list_items')->insert([
            'tenant_id' => $tenantId,
            'price_list_id' => $expiredPlId,
            'product_variant_id' => $env['variantId'],
            'unit_id' => $env['unitId'],
            'min_quantity' => 1,
            'unit_price' => 5000,
            'valid_until' => now()->subDay()->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('price_list_assignments')->insert([
            'tenant_id' => $tenantId,
            'price_list_id' => $expiredPlId,
            'customer_id' => $vipCustomerId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Guest POS catalog returns generic default price 25.000
        $guestCat = $this->withHeaders(['X-Tenant-ID' => $tenantId])
            ->getJson("/api/v2/catalog/products?mode=pos&branch_id={$branchId}&warehouse_id={$warehouseId}");
        $guestCat->assertStatus(200);
        $this->assertEquals(25000, (float) $guestCat->json('data.0.price'));

        // VIP Customer POS catalog returns 18.000
        $vipCat = $this->withHeaders(['X-Tenant-ID' => $tenantId])
            ->getJson("/api/v2/catalog/products?mode=pos&branch_id={$branchId}&warehouse_id={$warehouseId}&customer_id={$vipCustomerId}");
        $vipCat->assertStatus(200);
        $this->assertEquals(18000, (float) $vipCat->json('data.0.price'));

        // Barcode lookup uses the exact same customer-specific pricing rule
        $barcodeVip = $this->withHeaders(['X-Tenant-ID' => $tenantId])
            ->getJson("/api/v2/catalog/barcode/VAR-{$env['suffix']}?branch_id={$branchId}&warehouse_id={$warehouseId}&customer_id={$vipCustomerId}");
        $barcodeVip->assertStatus(200);
        $this->assertEquals(18000, (float) $barcodeVip->json('data.selling_price'));

        // Regular customer without price list must NOT receive VIP price
        $regCustomerId = DB::table('customers')->insertGetId([
            'tenant_id' => $tenantId,
            'customer_code' => "REG-C-{$env['suffix']}",
            'name' => 'Pelanggan Biasa',
            'customer_type' => 'individual',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $regCat = $this->withHeaders(['X-Tenant-ID' => $tenantId])
            ->getJson("/api/v2/catalog/products?mode=pos&branch_id={$branchId}&warehouse_id={$warehouseId}&customer_id={$regCustomerId}");
        $regCat->assertStatus(200);
        $this->assertEquals(25000, (float) $regCat->json('data.0.price'));

        $cashPmId = DB::table('payment_methods')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => "CASH-{$env['suffix']}",
            'name' => 'Tunai',
            'type' => 'cash',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // POS Checkout with manipulated client unit_price=100 must still charge server VIP price 18.000 * 2 = 36.000
        $checkoutRes = $this->withHeaders(['X-Tenant-ID' => $tenantId])
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $branchId,
                'warehouse_id' => $warehouseId,
                'customer_id' => $vipCustomerId,
                'items' => [
                    [
                        'product_id' => $env['productId'],
                        'product_variant_id' => $env['variantId'],
                        'unit_id' => $env['unitId'],
                        'quantity' => 2,
                        'unit_price' => 100, // tampered client price
                    ],
                ],
                'payments' => [
                    [
                        'payment_method_id' => $cashPmId,
                        'tender_amount' => 36000,
                        'financial_account_id' => $cashAccount->id,
                    ],
                ],
            ]);
        $checkoutRes->assertStatus(201);
        $this->assertEquals(36000, (float) $checkoutRes->json('data.grand_total'));
        $saleId = (int) $checkoutRes->json('data.id');

        // Updating VIP price list after checkout must NOT alter historical sale_items or sales.grand_total
        $this->withHeaders(['X-Tenant-ID' => $tenantId])
            ->postJson("/api/v2/catalog/price-lists/{$vipPriceListId}/items", [
                'product_variant_id' => $env['variantId'],
                'unit_id' => $env['unitId'],
                'min_quantity' => 1,
                'unit_price' => 22000,
            ])
            ->assertStatus(200);
        $this->assertEquals(36000, (float) DB::table('sales')->where('id', $saleId)->value('grand_total'));
        $this->assertEquals(18000, (float) DB::table('sale_items')->where('sale_id', $saleId)->value('unit_price'));
    }
}
