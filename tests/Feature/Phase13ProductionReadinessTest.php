<?php

namespace Tests\Feature;

use App\Modules\SaaS\Application\Services\TenantProvisioningService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase13ProductionReadinessTest extends TestCase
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

    public function test_health_check_security_headers_and_no_secret_leakage(): void
    {
        $res = $this->getJson('/api/v1/health');
        $res->assertStatus(200)
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.platform_db', 'up')
            ->assertJsonPath('checks.operational_db', 'up');

        $raw = $res->getContent();
        $this->assertStringNotContainsString('ktipen_platform', $raw);
        $this->assertStringNotContainsString('ktipen_operational', $raw);
        $this->assertStringNotContainsString('127.0.0.1', $raw);
        $res->assertHeader('X-Content-Type-Options', 'nosniff');
        $res->assertHeader('X-Frame-Options', 'SAMEORIGIN');

        // 404 RFC 7807 error does not leak internal SQL/trace
        $err = $this->getJson('/api/v1/nonexistent-endpoint-13');
        $err->assertStatus(404);
        $this->assertStringNotContainsString('vendor', (string) $err->getContent());
    }

    public function test_end_to_end_business_flows_1_to_6_and_cross_tenant_isolation(): void
    {
        // FLOW 1: Tenant A Registration & Organization Setup
        $reg = $this->postJson('/api/v1/auth/register-tenant', [
            'owner_name' => 'Owner E2E',
            'store_name' => 'KTipen E2E Store',
            'email' => 'owner.e2e@ktipen.test',
            'password' => 'SecretPass123!',
            'plan_code' => 'BUSINESS',
        ])->assertStatus(201)->json('data');

        $tokenA = $reg['token'];
        $tenantA = (int) $reg['tenant']['id'];
        $branchA1 = (int) $reg['branch']['id'];
        $whA1 = (int) $reg['warehouse']['id'];

        $headersA = [
            'Authorization' => 'Bearer ' . $tokenA,
            'X-Tenant-ID' => (string) $tenantA,
            'X-Branch-ID' => (string) $branchA1,
            'Accept' => 'application/json',
        ];

        $branchA2 = $this->withHeaders($headersA)->postJson('/api/v1/branches', [
            'name' => 'Cabang Timur',
            'code' => 'CBG-TMR',
        ])->assertStatus(201)->json('data');

        $whA2 = $this->withHeaders($headersA)->postJson('/api/v1/warehouses', [
            'name' => 'Gudang Timur',
            'code' => 'GDG-TMR',
            'branch_ids' => [$branchA1, $branchA2['id']],
        ])->assertStatus(201)->json('data');

        $emp = $this->withHeaders($headersA)->postJson('/api/v1/employees', [
            'name' => 'Kasir E2E',
            'email' => 'kasir.e2e@ktipen.test',
            'password' => 'KasirPass123!',
            'role' => 'cashier',
            'branch_ids' => [$branchA1],
            'warehouse_ids' => [$whA1],
        ])->assertStatus(201)->json('data');
        $this->assertSame('Kasir E2E', $emp['name']);

        // FLOW 2: Catalog & Inventory (Category, Unit, Product, Opening Stock, Adjustment, Transfer)
        $cat = $this->withHeaders($headersA)->postJson('/api/v1/categories', ['name' => 'Minuman'])->assertStatus(201)->json('data');
        $unit = $this->withHeaders($headersA)->postJson('/api/v1/units', ['symbol' => 'GLS', 'name' => 'Gelas'])->assertStatus(201)->json('data');
        $prod = $this->withHeaders($headersA)->postJson('/api/v1/products', [
            'product_name' => 'Kopi Botol 250ml',
            'product_type' => 'goods',
            'category_id' => $cat['id'],
            'base_unit_id' => $unit['id'],
            'sku' => 'KOPI-BTL-13',
            'selling_price' => 15000,
        ])->assertStatus(201)->json('data');
        $varId = (int) $prod['variants'][0]['id'];

        $this->withHeaders($headersA)->postJson('/api/v1/inventory/opening-stock', [
            'warehouse_id' => $whA1,
            'product_variant_id' => $varId,
            'quantity' => 20,
            'unit_cost' => 8000,
        ])->assertStatus(201);

        $this->withHeaders($headersA)->postJson('/api/v1/inventory/adjustments', [
            'branch_id' => $branchA1,
            'warehouse_id' => $whA1,
            'reason' => 'Bonus stok awal',
            'items' => [['product_variant_id' => $varId, 'direction' => 'in', 'quantity' => 5, 'unit_cost' => 8000]],
        ])->assertStatus(201);

        $this->withHeaders($headersA)->postJson('/api/v1/inventory/transfers', [
            'source_warehouse_id' => $whA1,
            'destination_warehouse_id' => $whA2['id'],
            'items' => [['product_variant_id' => $varId, 'quantity' => 5]],
        ])->assertStatus(201);

        // whA1 now has 20, whA2 has 5, MAC = 8000
        $wh1Qty = DB::connection('operational')->table('inventory_balances')
            ->where('tenant_id', $tenantA)->where('warehouse_id', $whA1)->where('product_variant_id', $varId)->value('on_hand_qty');
        $this->assertSame('20.0000', $wh1Qty);

        // FLOW 3: POS & Sales (Open Shift, Cash + Non-Cash, Void, Partial Return, Idempotency)
        $ctx = $this->withHeaders($headersA)->getJson('/api/v1/pos/context')->assertStatus(200)->json('data');
        $pm = collect($ctx['payment_methods'])->keyBy('code');
        $cashPmId = (int) $pm['CASH']['id'];
        $qrisPmId = (int) $pm['QRIS']['id'];

        $this->withHeaders($headersA)->postJson('/api/v1/shifts/open', [
            'branch_id' => $branchA1,
            'opening_cash' => 100000,
        ])->assertStatus(201);

        $saleCash = $this->withHeaders($headersA)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchA1,
            'warehouse_id' => $whA1,
            'payment_method_id' => $cashPmId,
            'tender_amount' => 60000,
            'idempotency_key' => 'e2e-idem-1',
            'items' => [['product_id' => $prod['id'], 'product_variant_id' => $varId, 'quantity' => 4]],
        ])->assertStatus(201)->json('data');
        $saleItemId = (int) $saleCash['items'][0]['id'];

        // Idempotent replay returns same sale without deducting stock again
        $replay = $this->withHeaders($headersA)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchA1,
            'warehouse_id' => $whA1,
            'payment_method_id' => $cashPmId,
            'tender_amount' => 60000,
            'idempotency_key' => 'e2e-idem-1',
            'items' => [['product_id' => $prod['id'], 'product_variant_id' => $varId, 'quantity' => 4]],
        ])->assertStatus(200)->json('data');
        $this->assertSame($saleCash['id'], $replay['id']);

        $saleQris = $this->withHeaders($headersA)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchA1,
            'warehouse_id' => $whA1,
            'payment_method_id' => $qrisPmId,
            'tender_amount' => 30000,
            'items' => [['product_id' => $prod['id'], 'product_variant_id' => $varId, 'quantity' => 2]],
        ])->assertStatus(201)->json('data');

        // Void QRIS sale
        $this->withHeaders($headersA)->postJson("/api/v1/sales/{$saleQris['id']}/void", [
            'reason' => 'Batal QRIS',
        ])->assertStatus(200);

        // Partial Return 1 unit from Cash sale (net qty sold = 3, net sales = 45.000, COGS = 24.000, Gross Profit = 21.000)
        $this->withHeaders($headersA)->postJson("/api/v1/sales/{$saleCash['id']}/returns", [
            'reason' => 'Retur 1 botol',
            'refund_method_id' => $cashPmId,
            'items' => [['sale_item_id' => $saleItemId, 'quantity' => 1, 'restock' => true]],
        ])->assertStatus(201);

        // FLOW 4: Procurement (Supplier, PO, Receive, Partial Payment, Return)
        $sup = $this->withHeaders($headersA)->postJson('/api/v1/suppliers', ['name' => 'PT Kopi E2E'])->assertStatus(201)->json('data');
        $po = $this->withHeaders($headersA)->postJson('/api/v1/purchases', [
            'branch_id' => $branchA1,
            'warehouse_id' => $whA1,
            'supplier_id' => $sup['id'],
            'items' => [['product_id' => $prod['id'], 'product_variant_id' => $varId, 'quantity' => 10, 'unit_cost' => 10000]],
        ])->assertStatus(201)->json('data');
        $poItemId = (int) $po['items'][0]['id'];

        $this->withHeaders($headersA)->patchJson("/api/v1/purchases/{$po['id']}/receive")->assertStatus(200);
        $this->withHeaders($headersA)->postJson("/api/v1/purchases/{$po['id']}/payments", [
            'payment_method_id' => $cashPmId,
            'amount' => 40000,
        ])->assertStatus(201);
        $this->withHeaders($headersA)->postJson("/api/v1/purchases/{$po['id']}/returns", [
            'reason' => 'Kemasan rusak',
            'items' => [['purchase_order_item_id' => $poItemId, 'quantity' => 2]],
        ])->assertStatus(201);

        // FLOW 5: Expense & Reporting Consistency
        $expCats = $this->withHeaders($headersA)->getJson('/api/v1/expenses/categories')->assertStatus(200)->json('data');
        $exp = $this->withHeaders($headersA)->postJson('/api/v1/expenses', [
            'branch_id' => $branchA1,
            'expense_category_id' => $expCats[0]['id'],
            'amount' => 50000,
            'description' => 'Listrik E2E',
        ])->assertStatus(201)->json('data');

        $dash = $this->withHeaders($headersA)->getJson('/api/v1/reports/dashboard?preset=today')->assertStatus(200)->json('data');
        $this->assertEquals(45000.0, (float) $dash['kpis']['sales']['current']);
        $this->assertEquals(21000.0, (float) $dash['kpis']['gross_profit']['current']);
        $this->assertEquals(50000.0, (float) $dash['kpis']['expenses']['current']);

        // FLOW 6: Cross-Tenant Isolation (Tenant B cannot access Tenant A's resources)
        auth()->forgetGuards();
        $b = app(TenantProvisioningService::class)->registerAndProvision([
            'owner_name' => 'Owner B',
            'store_name' => 'Tenant B Store',
            'email' => 'owner.b.e2e@ktipen.test',
            'password' => 'SecretPass123!',
            'plan_code' => 'FREE',
        ]);
        $tokenB = $b['user']->createToken('owner-b')->plainTextToken;
        $headersB = [
            'Authorization' => 'Bearer ' . $tokenB,
            'X-Tenant-ID' => (string) $b['tenant']->id,
            'X-Branch-ID' => (string) $b['branch']->id,
            'Accept' => 'application/json',
        ];

        $this->withHeaders($headersB)->getJson("/api/v1/products/{$prod['id']}")->assertStatus(404);
        $this->withHeaders($headersB)->getJson("/api/v1/sales/{$saleCash['id']}")->assertStatus(404);
        $this->withHeaders($headersB)->getJson("/api/v1/purchases/{$po['id']}")->assertStatus(404);
        $this->withHeaders($headersB)->getJson("/api/v1/expenses/{$exp['id']}")->assertStatus(404);
        $this->withHeaders($headersB)->getJson("/api/v1/suppliers/{$sup['id']}")->assertStatus(404);
        $this->withHeaders($headersB)->getJson("/api/v1/branches/{$branchA1}")->assertStatus(404);
        $this->withHeaders($headersB)->getJson("/api/v1/warehouses/{$whA1}")->assertStatus(404);
    }
}
