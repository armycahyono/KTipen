<?php

namespace Tests\Feature;

use App\Modules\SaaS\Application\Services\TenantProvisioningService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase11ReportingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('ktipen_platform_test', (string) config('database.connections.platform.database'));
        $this->assertSame('ktipen_operational_test', (string) config('database.connections.operational.database'));

        Artisan::call('migrate:fresh', [
            '--database' => 'platform',
            '--path' => 'database/migrations/platform',
        ]);
        Artisan::call('migrate:fresh', [
            '--database' => 'operational',
            '--path' => 'database/migrations/operational',
        ]);
        Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\PlatformSeeder']);
        Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\OperationalSeeder']);
    }

    private function provisionTenant(string $suffix): array
    {
        $res = app(TenantProvisioningService::class)->registerAndProvision([
            'owner_name' => "Owner {$suffix}",
            'store_name' => "KTipen Mart {$suffix}",
            'email' => "owner.p11.{$suffix}@ktipen.test",
            'password' => 'SecretPass123!',
            'plan_code' => 'BUSINESS',
        ]);
        $res['token'] = $res['user']->createToken("owner-{$suffix}")->plainTextToken;

        return $res;
    }

    private function headers(string $token, int $tenantId, ?int $branchId = null): array
    {
        $h = [
            'Authorization' => 'Bearer ' . $token,
            'X-Tenant-ID' => (string) $tenantId,
            'Accept' => 'application/json',
        ];
        if ($branchId !== null) {
            $h['X-Branch-ID'] = (string) $branchId;
        }
        return $h;
    }

    public function test_dashboard_sales_profit_products_shift_and_hpp_snapshot_immutability(): void
    {
        $t = $this->provisionTenant('core');
        $tenantId = (int) $t['tenant']->id;
        $branchId = (int) $t['branch']->id;
        $whId = (int) $t['warehouse']->id;
        $headers = $this->headers($t['token'], $tenantId, $branchId);

        // Payment methods
        $ctx = $this->withHeaders($headers)->getJson('/api/v1/pos/context')->assertStatus(200)->json('data');
        $pm = collect($ctx['payment_methods'])->keyBy('code');
        $cashPmId = (int) $pm['CASH']['id'];
        $transferPmId = (int) $pm['TRANSFER']['id'];

        // Goods + Service products
        $goods = $this->withHeaders($headers)->postJson('/api/v1/products', [
            'product_name' => 'Kopi Arabika',
            'product_type' => 'goods',
            'sku' => 'KOPI-11',
            'selling_price' => 20000,
        ])->assertStatus(201)->json('data');
        $varId = (int) $goods['variants'][0]['id'];

        $service = $this->withHeaders($headers)->postJson('/api/v1/products', [
            'product_name' => 'Jasa Seduh Manual',
            'product_type' => 'service',
            'sku' => 'SRV-11',
            'selling_price' => 15000,
        ])->assertStatus(201)->json('data');
        $srvVarId = (int) $service['variants'][0]['id'];

        // Opening stock: 20 @ Rp 10.000
        $this->withHeaders($headers)->postJson('/api/v1/inventory/opening-stock', [
            'warehouse_id' => $whId,
            'product_variant_id' => $varId,
            'quantity' => 20,
            'unit_cost' => 10000,
        ])->assertStatus(201);

        // Open Shift (opening cash Rp 200.000)
        $shift = $this->withHeaders($headers)->postJson('/api/v1/shifts/open', [
            'branch_id' => $branchId,
            'opening_cash' => 200000,
        ])->assertStatus(201)->json('data');

        // Sale 1 (CASH): 5 Kopi (100.000) + 1 Jasa (15.000) = 115.000 - tx discount 10.000 = 105.000
        $sale1 = $this->withHeaders($headers)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'payment_method_id' => $cashPmId,
            'tender_amount' => 105000,
            'discount_amount' => 10000,
            'items' => [
                ['product_id' => $goods['id'], 'product_variant_id' => $varId, 'quantity' => 5],
                ['product_id' => $service['id'], 'product_variant_id' => $srvVarId, 'quantity' => 1],
            ],
        ])->assertStatus(201)->json('data');
        $sale1GoodsItemId = collect($sale1['items'])->firstWhere('product_variant_id', $varId)['id'];

        // Sale 2 (TRANSFER / non-cash): 2 Kopi @ 20.000 = 40.000
        $this->withHeaders($headers)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'payment_method_id' => $transferPmId,
            'tender_amount' => 40000,
            'items' => [
                ['product_id' => $goods['id'], 'product_variant_id' => $varId, 'quantity' => 2],
            ],
        ])->assertStatus(201);

        // Sale 3 (CASH, then VOIDED): 3 Kopi = 60.000 -> MUST NOT count in sales or profit
        $sale3 = $this->withHeaders($headers)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'payment_method_id' => $cashPmId,
            'tender_amount' => 60000,
            'items' => [
                ['product_id' => $goods['id'], 'product_variant_id' => $varId, 'quantity' => 3],
            ],
        ])->assertStatus(201)->json('data');
        $this->withHeaders($headers)->postJson("/api/v1/sales/{$sale3['id']}/void", [
            'reason' => 'Salah input',
        ])->assertStatus(200);

        // Raise current MAC via stock-in (20 @ Rp 20.000) -> historical HPP MUST stay Rp 10.000!
        $this->withHeaders($headers)->postJson('/api/v1/inventory/stock-in', [
            'warehouse_id' => $whId,
            'product_variant_id' => $varId,
            'quantity' => 20,
            'unit_cost' => 20000,
            'notes' => 'Beli baru harga naik',
        ])->assertStatus(201);

        // Partial Return on Sale 1: 1 Kopi returned (refund Rp 20.000, returned COGS Rp 10.000)
        $this->withHeaders($headers)->postJson("/api/v1/sales/{$sale1['id']}/returns", [
            'reason' => 'Cacat kemasan',
            'refund_method_id' => $cashPmId,
            'items' => [[
                'sale_item_id' => $sale1GoodsItemId,
                'quantity' => 1,
                'restock' => true,
            ]],
        ])->assertStatus(201);

        // 1. Sales Report verification
        $salesRep = $this->withHeaders($headers)->getJson('/api/v1/reports/sales?preset=today')->assertStatus(200)->json('data');
        $this->assertSame(2, $salesRep['summary']['transactions_count']); // Sale 1 & Sale 2 (Sale 3 voided excluded)
        $this->assertSame(1, $salesRep['summary']['voided_count']);
        $this->assertEquals(145000.0, (float) $salesRep['summary']['gross_sales']); // 105k + 40k
        $this->assertEquals(20000.0, (float) $salesRep['summary']['return_amount']);
        $this->assertEquals(125000.0, (float) $salesRep['summary']['net_sales']); // 145k - 20k
        $this->assertEquals(105000.0, (float) $salesRep['summary']['cash_payments_total']);
        $this->assertEquals(40000.0, (float) $salesRep['summary']['non_cash_payments_total']);

        // 2. Profit Report verification (HPP snapshot 10.000, unaffected by later 20.000 MAC, zero double-discount)
        $profitRep = $this->withHeaders($headers)->getJson('/api/v1/reports/profit?preset=today')->assertStatus(200)->json('data');
        $this->assertEquals(125000.0, (float) $profitRep['summary']['net_sales']);
        // Sold 7 Kopi @ 10.000 = 70.000 minus 1 returned Kopi @ 10.000 = 60.000 (Service has 0 COGS)
        $this->assertEquals(60000.0, (float) $profitRep['summary']['cogs']);
        $this->assertEquals(65000.0, (float) $profitRep['summary']['gross_profit']);
        $this->assertFalse($profitRep['summary']['has_incomplete_cost_data']);
        // Sum of product net_sales MUST equal total net_sales (proportional tx-discount allocation)
        $sumProdNet = round(collect($profitRep['by_product'])->sum('net_sales'), 2);
        $this->assertEquals(125000.0, $sumProdNet);

        // 3. Product Report verification
        $prodRep = $this->withHeaders($headers)->getJson('/api/v1/reports/products?preset=today&sort_by=quantity')->assertStatus(200)->json('data');
        $this->assertSame('Kopi Arabika', $prodRep['top_products'][0]['product_name']);
        $this->assertEquals(6.0, (float) $prodRep['top_products'][0]['net_quantity']); // 5 + 2 - 1

        // 4. Dashboard verification (previous period empty -> delta_percent null)
        $dash = $this->withHeaders($headers)->getJson('/api/v1/reports/dashboard?preset=today')->assertStatus(200)->json('data');
        $this->assertEquals(125000.0, (float) $dash['kpis']['sales']['current']);
        $this->assertNull($dash['kpis']['sales']['delta_percent']);
        $this->assertEquals(65000.0, (float) $dash['kpis']['gross_profit']['current']);

        // 5. Shift Report verification (cash vs non-cash separated, expected cash = 200k + 105k - 20k refund = 285k)
        $shiftRep = $this->withHeaders($headers)->getJson('/api/v1/reports/shifts?preset=today')->assertStatus(200)->json('data');
        $this->assertSame(1, $shiftRep['summary']['shifts_count']);
        $this->assertEquals(105000.0, (float) $shiftRep['shifts']['items'][0]['cash_sales_total']);
        $this->assertEquals(40000.0, (float) $shiftRep['shifts']['items'][0]['non_cash_sales_total']);
        $this->assertEquals(285000.0, (float) $shiftRep['shifts']['items'][0]['expected_cash']);
    }

    public function test_inventory_shared_warehouse_deduplication_procurement_and_expenses_reports(): void
    {
        $t = $this->provisionTenant('ops');
        $tenantId = (int) $t['tenant']->id;
        $branch1Id = (int) $t['branch']->id;
        $wh1Id = (int) $t['warehouse']->id;
        $headers = $this->headers($t['token'], $tenantId, $branch1Id);

        // Create Branch 2 and share Warehouse 1 with BOTH Branch 1 and Branch 2
        $branch2 = $this->withHeaders($headers)->postJson('/api/v1/branches', [
            'name' => 'Cabang Kedua',
            'code' => 'CBG-02',
        ])->assertStatus(201)->json('data');

        $this->withHeaders($headers)->putJson("/api/v1/warehouses/{$wh1Id}/branches", [
            'branch_ids' => [$branch1Id, $branch2['id']],
        ])->assertStatus(200);

        // Goods + Service product
        $goods = $this->withHeaders($headers)->postJson('/api/v1/products', [
            'product_name' => 'Susu UHT',
            'product_type' => 'goods',
            'sku' => 'SUSU-01',
            'selling_price' => 18000,
        ])->assertStatus(201)->json('data');
        $varId = (int) $goods['variants'][0]['id'];

        $this->withHeaders($headers)->postJson('/api/v1/products', [
            'product_name' => 'Jasa Pengiriman',
            'product_type' => 'service',
            'sku' => 'SRV-DEL',
            'selling_price' => 10000,
        ])->assertStatus(201);

        // Opening stock 10 @ Rp 12.000 = Rp 120.000 in shared warehouse
        $this->withHeaders($headers)->postJson('/api/v1/inventory/opening-stock', [
            'warehouse_id' => $wh1Id,
            'product_variant_id' => $varId,
            'quantity' => 10,
            'unit_cost' => 12000,
        ])->assertStatus(201);

        // Inventory Report MUST NOT double-count shared warehouse across Branch 1 & Branch 2
        $inv = $this->withHeaders($headers)->getJson('/api/v1/reports/inventory?preset=today')->assertStatus(200)->json('data');
        $this->assertEquals(10.0, (float) $inv['summary']['total_on_hand_qty']);
        $this->assertEquals(120000.0, (float) $inv['summary']['total_inventory_value']);
        $this->assertSame(1, $inv['summary']['total_sku_warehouse_rows']);

        // Procurement Report: 1 received (50k), 1 draft (30k), 1 cancelled (40k), 1 payment (20k)
        $ctx = $this->withHeaders($headers)->getJson('/api/v1/pos/context')->assertStatus(200)->json('data');
        $cashPmId = (int) collect($ctx['payment_methods'])->firstWhere('code', 'CASH')['id'];
        $sup = $this->withHeaders($headers)->postJson('/api/v1/suppliers', ['name' => 'PT Supplier P11'])->assertStatus(201)->json('data');

        $poRec = $this->withHeaders($headers)->postJson('/api/v1/purchases', [
            'branch_id' => $branch1Id, 'warehouse_id' => $wh1Id, 'supplier_id' => $sup['id'],
            'items' => [['product_id' => $goods['id'], 'product_variant_id' => $varId, 'quantity' => 5, 'unit_cost' => 10000]],
        ])->assertStatus(201)->json('data');
        $this->withHeaders($headers)->patchJson("/api/v1/purchases/{$poRec['id']}/receive")->assertStatus(200);
        $this->withHeaders($headers)->postJson("/api/v1/purchases/{$poRec['id']}/payments", [
            'payment_method_id' => $cashPmId, 'amount' => 20000,
        ])->assertStatus(201);

        $this->withHeaders($headers)->postJson('/api/v1/purchases', [
            'branch_id' => $branch1Id, 'warehouse_id' => $wh1Id, 'supplier_id' => $sup['id'],
            'items' => [['product_id' => $goods['id'], 'product_variant_id' => $varId, 'quantity' => 3, 'unit_cost' => 10000]],
        ])->assertStatus(201);

        $poCan = $this->withHeaders($headers)->postJson('/api/v1/purchases', [
            'branch_id' => $branch1Id, 'warehouse_id' => $wh1Id, 'supplier_id' => $sup['id'],
            'items' => [['product_id' => $goods['id'], 'product_variant_id' => $varId, 'quantity' => 4, 'unit_cost' => 10000]],
        ])->assertStatus(201)->json('data');
        $this->withHeaders($headers)->patchJson("/api/v1/purchases/{$poCan['id']}/cancel")->assertStatus(200);

        $procRep = $this->withHeaders($headers)->getJson('/api/v1/reports/procurement?preset=today')->assertStatus(200)->json('data');
        $this->assertSame(1, $procRep['summary']['received_count']);
        $this->assertEquals(50000.0, (float) $procRep['summary']['received_total']);
        $this->assertSame(1, $procRep['summary']['draft_count']);
        $this->assertSame(1, $procRep['summary']['cancelled_count']);
        $this->assertEquals(20000.0, (float) $procRep['summary']['supplier_payments_in_period']);
        $this->assertEquals(30000.0, (float) $procRep['summary']['outstanding_balance']);

        // Expense Report: recorded expense in later-deactivated category + cancelled expense
        $cat = $this->withHeaders($headers)->postJson('/api/v1/expenses/categories', ['name' => 'Kategori Historis'])->assertStatus(201)->json('data');
        $this->withHeaders($headers)->postJson('/api/v1/expenses', [
            'branch_id' => $branch1Id, 'expense_category_id' => $cat['id'], 'amount' => 100000, 'description' => 'Biaya Valid',
        ])->assertStatus(201);
        $expCan = $this->withHeaders($headers)->postJson('/api/v1/expenses', [
            'branch_id' => $branch1Id, 'expense_category_id' => $cat['id'], 'amount' => 999999, 'description' => 'Biaya Batal',
        ])->assertStatus(201)->json('data');
        $this->withHeaders($headers)->patchJson("/api/v1/expenses/{$expCan['id']}/cancel", ['reason' => 'Salah'])->assertStatus(200);
        // Deactivate category -> must STILL show in historical expense report
        $this->withHeaders($headers)->patchJson("/api/v1/expenses/categories/{$cat['id']}/status", ['is_active' => false])->assertStatus(200);

        $expRep = $this->withHeaders($headers)->getJson('/api/v1/reports/expenses?preset=today')->assertStatus(200)->json('data');
        $this->assertEquals(100000.0, (float) $expRep['summary']['total_expenses']);
        $this->assertSame(1, $expRep['summary']['cancelled_count']);
        $this->assertSame('Kategori Historis', $expRep['by_category'][0]['category_name']);
    }

    public function test_reporting_security_tenant_isolation_permissions_and_csv_export(): void
    {
        $a = $this->provisionTenant('secA');
        $b = $this->provisionTenant('secB');
        $tenantA = (int) $a['tenant']->id;
        $branchA = (int) $a['branch']->id;
        $whA = (int) $a['warehouse']->id;
        $headersA = $this->headers($a['token'], $tenantA, $branchA);
        $headersB = $this->headers($b['token'], (int) $b['tenant']->id, (int) $b['branch']->id);

        // Seed an expense with formula-injection payload in Tenant A
        $cats = $this->withHeaders($headersA)->getJson('/api/v1/expenses/categories')->assertStatus(200)->json('data');
        $this->withHeaders($headersA)->postJson('/api/v1/expenses', [
            'branch_id' => $branchA,
            'expense_category_id' => $cats[0]['id'],
            'amount' => 50000,
            'description' => '=CMD|calc!A0',
        ])->assertStatus(201);

        // Owner A CSV export -> 200 text/csv & formula injection neutralized with leading apostrophe
        $csvRes = $this->withHeaders($headersA)->get('/api/v1/reports/export?type=expenses&preset=today');
        $csvRes->assertStatus(200);
        $csvContent = $csvRes->streamedContent();
        $this->assertStringContainsString("'=CMD|calc!A0", $csvContent);

        // Unbounded range > 366 days rejected (422)
        $this->withHeaders($headersA)->getJson('/api/v1/reports/export?type=expenses&preset=custom&date_from=2024-01-01&date_to=2026-12-31')
            ->assertStatus(422);

        // Tenant B sees ZERO expenses from Tenant A
        auth()->forgetGuards();
        $expB = $this->withHeaders($headersB)->getJson('/api/v1/reports/expenses?preset=today')->assertStatus(200)->json('data');
        $this->assertEquals(0.0, (float) $expB['summary']['total_expenses']);
        auth()->forgetGuards();

        // Cashier in Tenant A: denied on profit/sales/inventory/procurement/expenses/export, allowed ONLY on shifts
        $this->withHeaders($headersA)->postJson('/api/v1/employees', [
            'name' => 'Kasir P11',
            'email' => 'kasir.p11@ktipen.test',
            'password' => 'KasirPass123!',
            'role' => 'cashier',
            'branch_ids' => [$branchA],
            'warehouse_ids' => [$whA],
        ])->assertStatus(201);

        auth()->forgetGuards();
        $cashierToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'kasir.p11@ktipen.test',
            'password' => 'KasirPass123!',
        ])->assertStatus(200)->json('data.token');
        $cashierHeaders = $this->headers($cashierToken, $tenantA, $branchA);
        auth()->forgetGuards();

        $this->withHeaders($cashierHeaders)->getJson('/api/v1/reports/dashboard')->assertStatus(403);
        $this->withHeaders($cashierHeaders)->getJson('/api/v1/reports/profit')->assertStatus(403);
        $this->withHeaders($cashierHeaders)->getJson('/api/v1/reports/sales')->assertStatus(403);
        $this->withHeaders($cashierHeaders)->getJson('/api/v1/reports/inventory')->assertStatus(403);
        $this->withHeaders($cashierHeaders)->getJson('/api/v1/reports/procurement')->assertStatus(403);
        $this->withHeaders($cashierHeaders)->getJson('/api/v1/reports/expenses')->assertStatus(403);
        $this->withHeaders($cashierHeaders)->getJson('/api/v1/reports/export?type=sales')->assertStatus(403);
        $this->withHeaders($cashierHeaders)->getJson('/api/v1/reports/shifts?preset=today')->assertStatus(200);
    }
}
