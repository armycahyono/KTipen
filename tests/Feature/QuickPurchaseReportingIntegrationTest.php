<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Finance\Application\Services\AccountsPayableService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class QuickPurchaseReportingIntegrationTest extends TestCase
{
    use DatabaseTransactions;

    private function seedEnvironment(): array
    {
        $suffix = substr((string) uniqid('', true), -6);

        $owner = User::factory()->create([
            'email' => "owner-qpr-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);
        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko QPR {$suffix}",
            'slug' => "toko-qpr-{$suffix}",
            'business_code' => 'QPR-' . strtoupper($suffix),
            'email' => "qpr-{$suffix}@example.test",
            'phone' => '0811111111',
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
        $entPlanId = DB::table('subscription_plans')->where('code', 'ENTERPRISE')->value('id');
        if ($entPlanId) {
            DB::table('tenant_subscriptions')->insert([
                'tenant_id' => $tenantId,
                'subscription_plan_id' => $entPlanId,
                'start_date' => now(),
                'end_date' => now()->addYear(),
                'billing_cycle' => 'yearly',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $branchA = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'QPRA-' . strtoupper($suffix),
            'name' => 'Cabang A QPR',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $branchB = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'QPRB-' . strtoupper($suffix),
            'name' => 'Cabang B QPR',
            'is_main_branch' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $whA = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => null,
            'warehouse_code' => 'WHQRA-' . strtoupper($suffix),
            'name' => 'Gudang A QPR',
            'warehouse_type' => 'storage',
            'is_default' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $whB = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => null,
            'warehouse_code' => 'WHQRB-' . strtoupper($suffix),
            'name' => 'Gudang B QPR',
            'warehouse_type' => 'sales',
            'is_default' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('branch_warehouse')->insert([
            [
                'tenant_id' => $tenantId,
                'branch_id' => $branchA,
                'warehouse_id' => $whA,
                'is_default' => true,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenantId,
                'branch_id' => $branchB,
                'warehouse_id' => $whB,
                'is_default' => true,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        // Admin scoped strictly to Branch A + whA
        $adminA = User::factory()->create([
            'email' => "admina-qpr-{$suffix}@example.test",
            'role' => 'admin',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $adminA->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_branch_access')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $adminA->id,
            'branch_id' => $branchA,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_warehouse_access')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $adminA->id,
            'warehouse_id' => $whA,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $supplierId = DB::table('suppliers')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => 'SUP-QPR-' . strtoupper($suffix),
            'name' => 'Supplier Utama QPR',
            'phone' => '08123456789',
            'payment_terms_days' => 14,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cashAccountId = DB::table('financial_accounts')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => null,
            'account_code' => 'CASH-QPR-' . strtoupper($suffix),
            'account_name' => 'Kas Toko QPR',
            'account_type' => 'cash',
            'current_balance' => 5000000,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $paymentMethodId = DB::table('payment_methods')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => 'CASH',
            'name' => 'Tunai',
            'type' => 'cash',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $coaCashId = DB::table('chart_of_accounts')->insertGetId([
            'tenant_id' => $tenantId,
            'account_code' => '1101',
            'account_name' => 'Kas',
            'type' => 'asset',
            'normal_balance' => 'debit',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $coaInvId = DB::table('chart_of_accounts')->insertGetId([
            'tenant_id' => $tenantId,
            'account_code' => '1104',
            'account_name' => 'Persediaan Barang Dagang',
            'type' => 'asset',
            'normal_balance' => 'debit',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $coaApId = DB::table('chart_of_accounts')->insertGetId([
            'tenant_id' => $tenantId,
            'account_code' => '2101',
            'account_name' => 'Utang Usaha',
            'type' => 'liability',
            'normal_balance' => 'credit',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('account_mappings')->insert([
            [
                'tenant_id' => $tenantId,
                'event_type' => 'cash_account',
                'account_id' => $coaCashId,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenantId,
                'event_type' => 'inventory_asset',
                'account_id' => $coaInvId,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenantId,
                'event_type' => 'accounts_payable',
                'account_id' => $coaApId,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $catId = DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => "Kat QPR {$suffix}",
            'slug' => "kat-qpr-{$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $prodId = DB::table('products')->insertGetId([
            'tenant_id' => $tenantId,
            'product_category_id' => $catId,
            'product_code' => "P-QPR-{$suffix}",
            'product_name' => "Produk QPR {$suffix}",
            'slug' => "p-qpr-{$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $variantId = DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenantId,
            'product_id' => $prodId,
            'variant_name' => 'Default',
            'sku' => "V-QPR-{$suffix}",
            'base_unit_id' => 1,
            'is_default' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return compact(
            'tenantId',
            'owner',
            'adminA',
            'branchA',
            'branchB',
            'whA',
            'whB',
            'supplierId',
            'cashAccountId',
            'paymentMethodId',
            'variantId'
        );
    }

    public function test_quick_purchase_reports_po_no_duplication_cashflow_ap_and_scope(): void
    {
        $ctx = $this->seedEnvironment();

        // 1. Create PO (100.000) + GRN for Branch A -> must appear ONCE as 'Pembelian melalui PO'
        $poA = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->withHeader('X-Branch-ID', (string) $ctx['branchA'])
            ->postJson('/api/v2/procurement/orders', [
                'supplier_id' => $ctx['supplierId'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'ordered_qty' => 10, 'unit_price' => 10000]],
            ])
            ->assertStatus(201)
            ->json('data');

        $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/procurement/receipts', [
                'purchase_order_id' => $poA['id'],
                'warehouse_id' => $ctx['whA'],
                'items' => [[
                    'purchase_order_item_id' => $poA['items'][0]['id'],
                    'received_qty' => 10,
                    'unit_cost' => 10000,
                ]],
            ])
            ->assertStatus(201);

        // 2. Quick Purchase Cash WITHOUT supplier (50.000) on Branch A
        $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/procurement/quick-purchases', [
                'client_purchase_uuid' => (string) Str::uuid(),
                'branch_id' => $ctx['branchA'],
                'warehouse_id' => $ctx['whA'],
                'purchase_date' => now()->toDateString(),
                'payment_method' => 'cash',
                'financial_account_id' => $ctx['cashAccountId'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 5, 'unit_price' => 10000]],
            ])
            ->assertStatus(201);

        // 3. Quick Purchase Credit WITH supplier (80.000) on Branch A
        $qpCredit = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/procurement/quick-purchases', [
                'client_purchase_uuid' => (string) Str::uuid(),
                'branch_id' => $ctx['branchA'],
                'warehouse_id' => $ctx['whA'],
                'supplier_id' => $ctx['supplierId'],
                'purchase_date' => now()->toDateString(),
                'payment_method' => 'credit',
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 4, 'unit_price' => 20000]],
            ])
            ->assertStatus(201)
            ->json('data');

        // 4. Quick Purchase Partial WITH supplier (total 60.000, paid 20.000, remaining 40.000) on Branch B
        $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/procurement/quick-purchases', [
                'client_purchase_uuid' => (string) Str::uuid(),
                'branch_id' => $ctx['branchB'],
                'warehouse_id' => $ctx['whB'],
                'supplier_id' => $ctx['supplierId'],
                'purchase_date' => now()->toDateString(),
                'payment_method' => 'partial',
                'financial_account_id' => $ctx['cashAccountId'],
                'paid_amount' => 20000,
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 3, 'unit_price' => 20000]],
            ])
            ->assertStatus(201);

        // Check procurement_orders as owner (all branches):
        // 1 PO (100k) + 3 Quick Purchases (50k + 80k + 60k) = 4 docs, 290.000 total (GRN of PO NOT counted twice!)
        $repOrders = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/reporting/center?report=procurement_orders')
            ->assertStatus(200)
            ->json('data');

        $this->assertSame(4, (int) $repOrders['kpis'][0]['value']);
        $this->assertEquals(290000.0, (float) $repOrders['kpis'][1]['value']);
        $types = array_column($repOrders['rows'], 'purchase_type');
        $this->assertContains('Pembelian melalui PO', $types);
        $this->assertContains('Pembelian Cepat', $types);

        // Check procurement_by_supplier:
        // Supplier Utama QPR = 100k (PO) + 80k (QP credit) + 60k (QP partial) = 240.000 (3 tx)
        // Overall KPI Total Pembelian = 240.000 + 50.000 (without supplier) = 290.000
        $repSup = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/reporting/center?report=procurement_by_supplier')
            ->assertStatus(200)
            ->json('data');

        $this->assertCount(1, $repSup['rows']);
        $this->assertEquals(240000.0, (float) $repSup['rows'][0]['total_purchase']);
        $this->assertEquals(290000.0, (float) $repSup['kpis'][1]['value']);
        $this->assertEquals(120000.0, (float) $repSup['kpis'][2]['value']); // 80k + 40k remaining AP

        // Check finance_cashflow BEFORE payable settlement:
        // Cash out = 50.000 (cash QP) + 20.000 (partial QP) = 70.000 (80.000 credit NOT included!)
        $cashflow1 = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/reporting/center?report=finance_cashflow')
            ->assertStatus(200)
            ->json('data');
        $this->assertEquals(70000.0, (float) $cashflow1['kpis'][1]['value']);

        // Check finance_ar_ap: shows 80k (unpaid) and 40k (partially_paid) with original_amount, paid_amount, remaining_amount
        $arAp = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/reporting/center?report=finance_ar_ap')
            ->assertStatus(200)
            ->json('data');
        $this->assertEquals(120000.0, (float) $arAp['kpis'][1]['value']);
        $apRowCredit = collect($arAp['rows'])->firstWhere('original_amount', 80000);
        $this->assertNotNull($apRowCredit);
        $this->assertEquals(0.0, (float) $apRowCredit['paid_amount']);
        $this->assertEquals(80000.0, (float) $apRowCredit['remaining_amount']);

        // 5. Settle 30.000 of the 80.000 payable -> appears in cashflow, does NOT create new payable or new purchase
        $payableId = (int) DB::table('payables')
            ->where('tenant_id', $ctx['tenantId'])
            ->where('source_type', 'goods_receipt')
            ->where('source_id', $qpCredit['goods_receipt_id'])
            ->value('id');

        app(AccountsPayableService::class)->settlePayment(
            tenantId: $ctx['tenantId'],
            payableId: $payableId,
            amount: 30000,
            paymentMethodId: $ctx['paymentMethodId'],
            financialAccountId: $ctx['cashAccountId'],
            userId: $ctx['owner']->id
        );

        $cashflow2 = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/reporting/center?report=finance_cashflow')
            ->assertStatus(200)
            ->json('data');
        // 70.000 + 30.000 (payable settlement) = 100.000
        $this->assertEquals(100000.0, (float) $cashflow2['kpis'][1]['value']);
        $this->assertContains('Kas Keluar (Pelunasan Utang)', array_column($cashflow2['rows'], 'tx_type'));

        // Purchases total must STILL be 290.000 (payable settlement is NOT a new purchase)
        $repOrdersAfterPay = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/reporting/center?report=procurement_orders')
            ->assertStatus(200)
            ->json('data');
        $this->assertEquals(290000.0, (float) $repOrdersAfterPay['kpis'][1]['value']);

        // 6. Scope check: adminA (Branch A + whA only) sees ONLY Branch A purchases (100k + 50k + 80k = 230k), NOT Branch B (60k)
        $repAdminA = $this->actingAs($ctx['adminA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/reporting/center?report=procurement_orders')
            ->assertStatus(200)
            ->json('data');
        $this->assertSame(3, (int) $repAdminA['kpis'][0]['value']);
        $this->assertEquals(230000.0, (float) $repAdminA['kpis'][1]['value']);

        // adminA cannot request Branch B (403)
        $this->actingAs($ctx['adminA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/reporting/center?report=procurement_orders&branch_id=' . $ctx['branchB'])
            ->assertStatus(403);
    }

    public function test_procurement_reports_warehouse_filter_and_cross_branch_form_options(): void
    {
        $ctx = $this->seedEnvironment();
        $today = now()->toDateString();

        // PO A (100.000) dengan 2 GRN di whA (tidak boleh dihitung ganda)
        $poAId = DB::table('purchase_orders')->insertGetId([
            'tenant_id' => $ctx['tenantId'],
            'branch_id' => $ctx['branchA'],
            'supplier_id' => $ctx['supplierId'],
            'po_number' => 'PO-WHA-001',
            'po_date' => $today,
            'status' => 'received',
            'subtotal' => 100000,
            'total_amount' => 100000,
            'created_by_user_id' => $ctx['owner']->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        foreach (['GRN-WHA-1', 'GRN-WHA-2'] as $grNum) {
            DB::table('goods_receipts')->insert([
                'tenant_id' => $ctx['tenantId'],
                'branch_id' => $ctx['branchA'],
                'warehouse_id' => $ctx['whA'],
                'supplier_id' => $ctx['supplierId'],
                'purchase_order_id' => $poAId,
                'receipt_number' => $grNum,
                'receipt_date' => $today,
                'status' => 'received',
                'received_by_user_id' => $ctx['owner']->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // PO B (60.000) dengan GRN di whB
        $poBId = DB::table('purchase_orders')->insertGetId([
            'tenant_id' => $ctx['tenantId'],
            'branch_id' => $ctx['branchB'],
            'supplier_id' => $ctx['supplierId'],
            'po_number' => 'PO-WHB-001',
            'po_date' => $today,
            'status' => 'received',
            'subtotal' => 60000,
            'total_amount' => 60000,
            'created_by_user_id' => $ctx['owner']->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('goods_receipts')->insert([
            'tenant_id' => $ctx['tenantId'],
            'branch_id' => $ctx['branchB'],
            'warehouse_id' => $ctx['whB'],
            'supplier_id' => $ctx['supplierId'],
            'purchase_order_id' => $poBId,
            'receipt_number' => 'GRN-WHB-1',
            'receipt_date' => $today,
            'status' => 'received',
            'received_by_user_id' => $ctx['owner']->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // PO C (40.000) belum memiliki GRN sama sekali
        DB::table('purchase_orders')->insert([
            'tenant_id' => $ctx['tenantId'],
            'branch_id' => $ctx['branchA'],
            'supplier_id' => $ctx['supplierId'],
            'po_number' => 'PO-NOGRN-001',
            'po_date' => $today,
            'status' => 'approved',
            'subtotal' => 40000,
            'total_amount' => 40000,
            'created_by_user_id' => $ctx['owner']->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 1. Filter warehouse_id = whA -> hanya PO A (100k, tidak dihitung ganda, tanpa PO B & PO C)
        $ordersWhA = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/reporting/center?report=procurement_orders&warehouse_id=' . $ctx['whA'])
            ->assertStatus(200)
            ->json('data');
        $this->assertSame(1, (int) $ordersWhA['kpis'][0]['value']);
        $this->assertEquals(100000.0, (float) $ordersWhA['kpis'][1]['value']);
        $this->assertSame(['PO-WHA-001'], array_column($ordersWhA['rows'], 'po_number'));

        $bySupWhA = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/reporting/center?report=procurement_by_supplier&warehouse_id=' . $ctx['whA'])
            ->assertStatus(200)
            ->json('data');
        $this->assertEquals(100000.0, (float) $bySupWhA['kpis'][1]['value']);
        $this->assertSame(1, (int) $bySupWhA['rows'][0]['po_count']);

        // 2. Tanpa filter gudang -> PO A + PO B + PO C (termasuk PO tanpa GRN) = 200.000
        $ordersAll = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/reporting/center?report=procurement_orders')
            ->assertStatus(200)
            ->json('data');
        $this->assertSame(3, (int) $ordersAll['kpis'][0]['value']);
        $this->assertEquals(200000.0, (float) $ordersAll['kpis'][1]['value']);

        $bySupAll = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/reporting/center?report=procurement_by_supplier')
            ->assertStatus(200)
            ->json('data');
        $this->assertEquals(200000.0, (float) $bySupAll['kpis'][1]['value']);

        // 3. adminA (hanya whA & branchA) tidak dapat memanipulasi warehouse_id=whB -> 403
        $this->actingAs($ctx['adminA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/reporting/center?report=procurement_orders&warehouse_id=' . $ctx['whB'])
            ->assertStatus(403);

        // adminA tanpa filter gudang: melihat PO A (whA) + PO C (tanpa GRN di branchA) = 140k, bukan PO B (branchB/whB)
        $ordersAdminA = $this->actingAs($ctx['adminA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/reporting/center?report=procurement_orders')
            ->assertStatus(200)
            ->json('data');
        $this->assertSame(2, (int) $ordersAdminA['kpis'][0]['value']);
        $this->assertEquals(140000.0, (float) $ordersAdminA['kpis'][1]['value']);

        // 4. Form options lintas cabang untuk filter riwayat
        $ownerAllBranchesOpts = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/procurement/quick-purchases/form-options?all_branches=1')
            ->assertStatus(200)
            ->json('data');
        $ownerWhIds = array_column($ownerAllBranchesOpts['warehouses'], 'id');
        $this->assertContains($ctx['whA'], $ownerWhIds);
        $this->assertContains($ctx['whB'], $ownerWhIds);

        // Dengan branch_id spesifik -> hanya gudang cabang tsb
        $ownerBranchAOpts = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/procurement/quick-purchases/form-options?branch_id=' . $ctx['branchA'])
            ->assertStatus(200)
            ->json('data');
        $this->assertSame([$ctx['whA']], array_column($ownerBranchAOpts['warehouses'], 'id'));

        // adminA dengan all_branches=1 -> hanya gudang yang boleh diakses (whA)
        $adminAllOpts = $this->actingAs($ctx['adminA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/procurement/quick-purchases/form-options?all_branches=1')
            ->assertStatus(200)
            ->json('data');
        $this->assertSame([$ctx['whA']], array_column($adminAllOpts['warehouses'], 'id'));
    }
}
