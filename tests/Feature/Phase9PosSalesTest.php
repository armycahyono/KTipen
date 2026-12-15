<?php

namespace Tests\Feature;

use App\Modules\SaaS\Application\Services\TenantProvisioningService;
use App\Modules\Sales\Application\Services\PosCheckoutService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase9PosSalesTest extends TestCase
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
            'email' => "owner.p9.{$suffix}@ktipen.test",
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

    public function test_shift_pos_checkout_payments_unit_conversion_service_and_hpp_snapshot_immutability(): void
    {
        $t = $this->provisionTenant('core');
        $tenantId = (int) $t['tenant']->id;
        $branchId = (int) $t['branch']->id;
        $whId = (int) $t['warehouse']->id;
        $headers = $this->headers($t['token'], $tenantId, $branchId);

        // POS context initializes default payment methods (CASH, TRANSFER, QRIS)
        $ctx = $this->withHeaders($headers)->getJson('/api/v1/pos/context')->assertStatus(200)->json('data');
        $pmByCode = collect($ctx['payment_methods'])->keyBy('code');
        $cashPmId = (int) $pmByCode['CASH']['id'];
        $transferPmId = (int) $pmByCode['TRANSFER']['id'];
        $qrisPmId = (int) $pmByCode['QRIS']['id'];

        // Units + Goods product (1 KRT = 24 CUP) + Service product + Inactive product
        $unitCup = $this->withHeaders($headers)->postJson('/api/v1/units', ['symbol' => 'CUP', 'name' => 'Cup'])->assertStatus(201)->json('data');
        $unitKrt = $this->withHeaders($headers)->postJson('/api/v1/units', ['symbol' => 'KRT', 'name' => 'Karton'])->assertStatus(201)->json('data');

        $goods = $this->withHeaders($headers)->postJson('/api/v1/products', [
            'product_name' => 'Teh Botol',
            'product_type' => 'goods',
            'base_unit_id' => $unitCup['id'],
            'sku' => 'TEH-01',
            'barcode' => '8999900010001',
            'selling_price' => 5000,
        ])->assertStatus(201)->json('data');
        $varId = (int) $goods['variants'][0]['id'];

        $this->withHeaders($headers)->postJson("/api/v1/products/{$goods['id']}/unit-conversions", [
            'unit_id' => $unitKrt['id'],
            'conversion_factor' => 24,
            'selling_price' => 110000,
        ])->assertStatus(201);

        $serviceProd = $this->withHeaders($headers)->postJson('/api/v1/products', [
            'product_name' => 'Jasa Bungkus Kado',
            'product_type' => 'service',
            'sku' => 'SRV-01',
            'selling_price' => 10000,
        ])->assertStatus(201)->json('data');
        $srvVarId = (int) $serviceProd['variants'][0]['id'];

        $inactiveProd = $this->withHeaders($headers)->postJson('/api/v1/products', [
            'product_name' => 'Produk Nonaktif',
            'sku' => 'INACT-01',
            'selling_price' => 8000,
            'is_active' => false,
        ])->assertStatus(201)->json('data');

        // Seed 50 CUP @ Rp 3.000
        $this->withHeaders($headers)->postJson('/api/v1/inventory/opening-stock', [
            'warehouse_id' => $whId,
            'product_variant_id' => $varId,
            'quantity' => 50,
            'unit_cost' => 3000,
        ])->assertStatus(201);

        // Checkout without open shift MUST fail (422)
        $this->withHeaders($headers)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'payment_method_id' => $cashPmId,
            'tender_amount' => 10000,
            'items' => [['product_variant_id' => $varId, 'quantity' => 2]],
        ])->assertStatus(422);

        // Open shift with opening cash Rp 100.000
        $shift = $this->withHeaders($headers)->postJson('/api/v1/shifts/open', [
            'branch_id' => $branchId,
            'opening_cash' => 100000,
        ])->assertStatus(201)->json('data');

        // Duplicate active shift rejected (422)
        $this->withHeaders($headers)->postJson('/api/v1/shifts/open', [
            'branch_id' => $branchId,
            'opening_cash' => 50000,
        ])->assertStatus(422);

        // POS barcode lookup returns live stock
        $this->withHeaders($headers)
            ->getJson("/api/v1/pos/products/barcode/8999900010001?warehouse_id={$whId}")
            ->assertStatus(200)
            ->assertJsonPath('data.stock_available', '50.0000');

        // Inactive product checkout rejected (422)
        $this->withHeaders($headers)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'payment_method_id' => $cashPmId,
            'tender_amount' => 10000,
            'items' => [['product_variant_id' => $inactiveProd['variants'][0]['id'], 'quantity' => 1]],
        ])->assertStatus(422);

        // Cash Checkout: 1 KRT (24 CUP @ 110.000) + 1 Jasa (10.000) = 120.000, discount 10.000 -> grand_total 110.000, tender 150.000 -> change 40.000
        $saleCash = $this->withHeaders($headers)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'payment_method_id' => $cashPmId,
            'tender_amount' => 150000,
            'discount_amount' => 10000,
            'idempotency_key' => 'KEY-CASH-001',
            'items' => [
                ['product_variant_id' => $varId, 'unit_id' => $unitKrt['id'], 'quantity' => 1],
                ['product_variant_id' => $srvVarId, 'quantity' => 1],
            ],
        ])->assertStatus(201)->json('data');

        $this->assertSame('120000.0000', $saleCash['subtotal']);
        $this->assertSame('10000.0000', $saleCash['discount_amount']);
        $this->assertSame('110000.0000', $saleCash['grand_total']);
        $this->assertSame('40000.0000', $saleCash['change_amount']);

        // Stock reduced by 24 CUP (50 - 24 = 26)
        $stockAfter = DB::connection('operational')->table('inventory_balances')
            ->where('tenant_id', $tenantId)->where('warehouse_id', $whId)->where('product_variant_id', $varId)->value('on_hand_qty');
        $this->assertSame('26.0000', $stockAfter);

        // Verify MAC HPP snapshot = 3000.0000 and total_cost_snapshot = 72000.0000 (24 * 3000)
        $goodsLine = collect($saleCash['items'])->firstWhere('product_variant_id', $varId);
        $this->assertSame('3000.0000', $goodsLine['unit_cost_snapshot']);
        $this->assertSame('72000.0000', $goodsLine['total_cost_snapshot']);

        // Later Stock In at Rp 6.000 changes future MAC -> historical sale HPP snapshot MUST NOT change!
        $this->withHeaders($headers)->postJson('/api/v1/inventory/stock-in', [
            'warehouse_id' => $whId,
            'product_variant_id' => $varId,
            'quantity' => 26,
            'unit_cost' => 6000,
        ])->assertStatus(201);

        $snapshotCheck = DB::connection('operational')->table('sale_items')->where('id', $goodsLine['id'])->value('unit_cost_snapshot');
        $this->assertSame('3000.0000', $snapshotCheck);

        // Non-cash (Transfer) with tender != grand_total rejected (422)
        $this->withHeaders($headers)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'payment_method_id' => $transferPmId,
            'tender_amount' => 20000,
            'items' => [['product_variant_id' => $varId, 'quantity' => 2]],
        ])->assertStatus(422);

        // QRIS checkout (10.000 exact)
        $this->withHeaders($headers)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'payment_method_id' => $qrisPmId,
            'tender_amount' => 10000,
            'items' => [['product_variant_id' => $varId, 'quantity' => 2]],
        ])->assertStatus(201);

        // Close shift: expected_cash = 100.000 opening + 110.000 cash sales = 210.000 (QRIS 10.000 excluded!)
        // Actual cash = 205.000 -> cash_difference = -5000.0000
        $closed = $this->withHeaders($headers)->postJson("/api/v1/shifts/{$shift['id']}/close", [
            'actual_cash' => 205000,
        ])->assertStatus(200)->json('data');

        $this->assertSame('210000.0000', $closed['summary']['expected_cash']);
        $this->assertSame('10000.0000', $closed['summary']['non_cash_sales']);
        $this->assertSame('-5000.0000', $closed['summary']['cash_difference']);

        // Checkout after shift closed rejected (422)
        $this->withHeaders($headers)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'cashier_shift_id' => $shift['id'],
            'payment_method_id' => $cashPmId,
            'tender_amount' => 5000,
            'items' => [['product_variant_id' => $varId, 'quantity' => 1]],
        ])->assertStatus(422);
    }

    public function test_held_transactions_receipt_void_and_partial_returns(): void
    {
        $t = $this->provisionTenant('ops');
        $tenantId = (int) $t['tenant']->id;
        $branchId = (int) $t['branch']->id;
        $whId = (int) $t['warehouse']->id;
        $headers = $this->headers($t['token'], $tenantId, $branchId);

        $ctx = $this->withHeaders($headers)->getJson('/api/v1/pos/context')->assertStatus(200)->json('data');
        $cashPmId = (int) collect($ctx['payment_methods'])->firstWhere('code', 'CASH')['id'];

        $this->withHeaders($headers)->postJson('/api/v1/shifts/open', ['branch_id' => $branchId, 'opening_cash' => 0])->assertStatus(201);

        $prod = $this->withHeaders($headers)->postJson('/api/v1/products', [
            'product_name' => 'Gula Pasir 1Kg',
            'sku' => 'GULA-1KG',
            'selling_price' => 18000,
        ])->assertStatus(201)->json('data');
        $varId = (int) $prod['variants'][0]['id'];

        $this->withHeaders($headers)->postJson('/api/v1/inventory/opening-stock', [
            'warehouse_id' => $whId,
            'product_variant_id' => $varId,
            'quantity' => 20,
            'unit_cost' => 12000,
        ])->assertStatus(201);

        // 1. Held Transaction: create, update, does NOT deduct stock
        $held = $this->withHeaders($headers)->postJson('/api/v1/held-transactions', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'label' => 'Ibu Ani',
            'cart_payload' => ['items' => [['product_variant_id' => $varId, 'quantity' => 5]]],
        ])->assertStatus(201)->json('data');

        $this->withHeaders($headers)->putJson("/api/v1/held-transactions/{$held['id']}", [
            'label' => 'Ibu Ani Updated',
        ])->assertStatus(200);

        $stockWhileHeld = DB::connection('operational')->table('inventory_balances')
            ->where('tenant_id', $tenantId)->where('warehouse_id', $whId)->where('product_variant_id', $varId)->value('on_hand_qty');
        $this->assertSame('20.0000', $stockWhileHeld);

        // Complete checkout from held -> held deleted, stock becomes 15
        $sale1 = $this->withHeaders($headers)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'payment_method_id' => $cashPmId,
            'tender_amount' => 100000,
            'held_transaction_id' => $held['id'],
            'items' => [['product_variant_id' => $varId, 'quantity' => 5]],
        ])->assertStatus(201)->json('data');

        $this->assertDatabaseMissing('held_transactions', ['id' => $held['id']], 'operational');

        // Receipt check (KTipen branding, zero SalamPOS)
        $receipt = $this->withHeaders($headers)->getJson("/api/v1/sales/{$sale1['id']}/receipt")->assertStatus(200)->json('data');
        $this->assertStringContainsString('KTipen Mart', $receipt['store_name']);
        $this->assertStringNotContainsString('SalamPOS', json_encode($receipt));

        // 2. Partial Return (2 units restocked -> stock 15 + 2 = 17), then 1 unit damaged (restock=false -> stock stays 17), then over-return 3 units rejected (422)
        $saleItemId = (int) $sale1['items'][0]['id'];

        $this->withHeaders($headers)->postJson("/api/v1/sales/{$sale1['id']}/returns", [
            'reason' => 'Tukar barang',
            'refund_method_id' => $cashPmId,
            'items' => [['sale_item_id' => $saleItemId, 'quantity' => 2, 'restock' => true]],
        ])->assertStatus(201);

        $stockAfterRet1 = DB::connection('operational')->table('inventory_balances')
            ->where('tenant_id', $tenantId)->where('warehouse_id', $whId)->where('product_variant_id', $varId)->value('on_hand_qty');
        $this->assertSame('17.0000', $stockAfterRet1);

        $this->withHeaders($headers)->postJson("/api/v1/sales/{$sale1['id']}/returns", [
            'reason' => 'Kemasan sobek',
            'items' => [['sale_item_id' => $saleItemId, 'quantity' => 1, 'restock' => false]],
        ])->assertStatus(201);

        $stockAfterRet2 = DB::connection('operational')->table('inventory_balances')
            ->where('tenant_id', $tenantId)->where('warehouse_id', $whId)->where('product_variant_id', $varId)->value('on_hand_qty');
        $this->assertSame('17.0000', $stockAfterRet2);

        // Over-return (remaining is 2, requesting 3) -> 422
        $this->withHeaders($headers)->postJson("/api/v1/sales/{$sale1['id']}/returns", [
            'reason' => 'Over return',
            'items' => [['sale_item_id' => $saleItemId, 'quantity' => 3, 'restock' => true]],
        ])->assertStatus(422);

        // 3. Void sale: checkout 4 units -> stock 13 -> void -> stock back to 17 -> double void rejected (422)
        $sale2 = $this->withHeaders($headers)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'payment_method_id' => $cashPmId,
            'tender_amount' => 80000,
            'items' => [['product_variant_id' => $varId, 'quantity' => 4]],
        ])->assertStatus(201)->json('data');

        $this->withHeaders($headers)->postJson("/api/v1/sales/{$sale2['id']}/void", ['reason' => 'Salah input kasir'])->assertStatus(200);
        $this->withHeaders($headers)->postJson("/api/v1/sales/{$sale2['id']}/void", ['reason' => 'Double void'])->assertStatus(422);

        $stockAfterVoid = DB::connection('operational')->table('inventory_balances')
            ->where('tenant_id', $tenantId)->where('warehouse_id', $whId)->where('product_variant_id', $varId)->value('on_hand_qty');
        $this->assertSame('17.0000', $stockAfterVoid);
    }

    public function test_security_idempotency_and_parallel_checkout_concurrency(): void
    {
        $a = $this->provisionTenant('sec_a');
        $b = $this->provisionTenant('sec_b');

        $tenantA = (int) $a['tenant']->id;
        $branchA = (int) $a['branch']->id;
        $whA = (int) $a['warehouse']->id;
        $headersA = $this->headers($a['token'], $tenantA, $branchA);

        $ctx = $this->withHeaders($headersA)->getJson('/api/v1/pos/context')->assertStatus(200)->json('data');
        $cashPmId = (int) collect($ctx['payment_methods'])->firstWhere('code', 'CASH')['id'];

        $shiftA = $this->withHeaders($headersA)->postJson('/api/v1/shifts/open', ['branch_id' => $branchA, 'opening_cash' => 0])->assertStatus(201)->json('data');

        $prod = $this->withHeaders($headersA)->postJson('/api/v1/products', [
            'product_name' => 'Minyak Goreng 1L',
            'sku' => 'MYK-1L',
            'selling_price' => 20000,
        ])->assertStatus(201)->json('data');
        $varId = (int) $prod['variants'][0]['id'];

        // Seed 12 units @ Rp 14.000
        $this->withHeaders($headersA)->postJson('/api/v1/inventory/opening-stock', [
            'warehouse_id' => $whA,
            'product_variant_id' => $varId,
            'quantity' => 12,
            'unit_cost' => 14000,
        ])->assertStatus(201);

        // 1. Idempotency: exact replay returns 200 with same invoice_number, stock only reduced ONCE (12 - 2 = 10)
        $payload = [
            'branch_id' => $branchA,
            'warehouse_id' => $whA,
            'payment_method_id' => $cashPmId,
            'tender_amount' => 50000,
            'idempotency_key' => 'IDEMP-POS-100',
            'items' => [['product_variant_id' => $varId, 'quantity' => 2]],
        ];

        $first = $this->withHeaders($headersA)->postJson('/api/v1/pos/checkout', $payload)->assertStatus(201)->json('data');
        $replay = $this->withHeaders($headersA)->postJson('/api/v1/pos/checkout', $payload)->assertStatus(200)->json('data');
        $this->assertSame($first['invoice_number'], $replay['invoice_number']);

        // Same key with DIFFERENT payload -> 409 Conflict
        $conflictPayload = array_merge($payload, ['items' => [['product_variant_id' => $varId, 'quantity' => 3]]]);
        $this->withHeaders($headersA)->postJson('/api/v1/pos/checkout', $conflictPayload)->assertStatus(409);

        // 2. Parallel checkout concurrency: 2 PHP processes racing for 7 units each when only 10 remain
        $basePath = str_replace('\\', '\\\\', base_path());
        $procs = [];
        $pipes = [];

        for ($i = 0; $i < 2; $i++) {
            $key = "RACE-POS-{$i}-" . mt_rand(1000, 9999);
            $script = <<<PHP
require '{$basePath}/vendor/autoload.php';
\$app = require '{$basePath}/bootstrap/app.php';
\$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
config([
    'database.connections.platform.database' => 'ktipen_platform_test',
    'database.connections.operational.database' => 'ktipen_operational_test',
]);
\$svc = \$app->make(App\\Modules\\Sales\\Application\\Services\\PosCheckoutService::class);
try {
    \$svc->checkout({$tenantA}, {$a['user']->id}, [
        'branch_id' => {$branchA},
        'warehouse_id' => {$whA},
        'cashier_shift_id' => {$shiftA['id']},
        'payment_method_id' => {$cashPmId},
        'tender_amount' => 140000,
        'idempotency_key' => '{$key}',
        'items' => [['product_variant_id' => {$varId}, 'quantity' => 7]],
    ], [{$branchA}], [{$whA}], true, true);
    echo 'CHECKOUT_OK';
} catch (Illuminate\\Validation\\ValidationException \$e) {
    echo 'INSUFFICIENT_STOCK';
} catch (Throwable \$e) {
    echo 'ERROR:' . \$e->getMessage();
}
PHP;
            $proc = proc_open([PHP_BINARY, '-r', $script], [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ], $p);
            $this->assertIsResource($proc);
            fclose($p[0]);
            $procs[$i] = $proc;
            $pipes[$i] = $p;
        }

        $outcomes = [];
        foreach ($procs as $i => $proc) {
            $outcomes[] = trim((string) stream_get_contents($pipes[$i][1]));
            fclose($pipes[$i][1]);
            fclose($pipes[$i][2]);
            proc_close($proc);
        }

        sort($outcomes);
        $this->assertSame(['CHECKOUT_OK', 'INSUFFICIENT_STOCK'], $outcomes);

        // Remaining stock MUST be 3.0000 (10 - 7 = 3)
        $remaining = DB::connection('operational')->table('inventory_balances')
            ->where('tenant_id', $tenantA)->where('warehouse_id', $whA)->where('product_variant_id', $varId)->value('on_hand_qty');
        $this->assertSame('3.0000', $remaining);

        // 3. Cashier permission restrictions (cost masked, discount denied, void denied) + Cross-tenant isolation
        $this->withHeaders($headersA)->postJson('/api/v1/employees', [
            'name' => 'Kasir P9',
            'email' => 'kasir.p9@ktipen.test',
            'password' => 'KasirPass123!',
            'role' => 'cashier',
            'branch_ids' => [$branchA],
            'warehouse_ids' => [$whA],
        ])->assertStatus(201);

        auth()->forgetGuards();
        $cashierToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'kasir.p9@ktipen.test',
            'password' => 'KasirPass123!',
        ])->assertStatus(200)->json('data.token');
        $cashierHeaders = $this->headers($cashierToken, $tenantA, $branchA);
        auth()->forgetGuards();

        // Cashier views sale -> HPP snapshot MUST be masked (null)
        $cashierSale = $this->withHeaders($cashierHeaders)->getJson("/api/v1/sales/{$first['id']}")->assertStatus(200)->json('data');
        $this->assertNull($cashierSale['items'][0]['unit_cost_snapshot']);

        // Cashier cannot void (403)
        $this->withHeaders($cashierHeaders)->postJson("/api/v1/sales/{$first['id']}/void", ['reason' => 'Try void'])->assertStatus(403);

        // Tenant B cannot access Tenant A's sale or receipt (404)
        auth()->forgetGuards();
        $headersB = $this->headers($b['token'], (int) $b['tenant']->id, (int) $b['branch']->id);
        $this->withHeaders($headersB)->getJson("/api/v1/sales/{$first['id']}")->assertStatus(404);
        $this->withHeaders($headersB)->getJson("/api/v1/sales/{$first['id']}/receipt")->assertStatus(404);
    }

    public function test_pos_split_payment_cash_movement_recipients_and_fnb_tables(): void
    {
        $prov = $this->provisionTenant('pos_plus');
        $tenantId = (int) $prov['tenant']->id;
        $branchId = (int) $prov['branch']->id;
        $whId = (int) $prov['warehouse']->id;
        $headers = $this->headers($prov['token'], $tenantId, $branchId);

        // 1. Customer & Recipients CRUD
        $cust = $this->withHeaders($headers)->postJson('/api/v1/customers', [
            'name' => 'PT Maju Jaya',
            'phone' => '081234567890',
        ])->assertStatus(201)->json('data');

        $rec = $this->withHeaders($headers)->postJson("/api/v1/customers/{$cust['id']}/recipients", [
            'name' => 'Gudang Penerima Selatan',
            'phone' => '081298765432',
            'notes' => 'Titip di pos satpam',
            'is_default' => true,
        ])->assertStatus(201)->json('data');

        $this->withHeaders($headers)->getJson("/api/v1/customers/{$cust['id']}/recipients")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        // 2. F&B Table CRUD
        $table = $this->withHeaders($headers)->postJson('/api/v1/pos/tables', [
            'branch_id' => $branchId,
            'table_number' => 'A-01',
            'section' => 'Indoor',
            'capacity' => 4,
        ])->assertStatus(201)->json('data');

        // 3. Open Shift + Cash Movement (cash_in & cash_out)
        $shift = $this->withHeaders($headers)->postJson('/api/v1/shifts/open', [
            'branch_id' => $branchId,
            'opening_cash' => 100000,
        ])->assertStatus(201)->json('data');

        $this->withHeaders($headers)->postJson("/api/v1/shifts/{$shift['id']}/cash-movements", [
            'type' => 'cash_in',
            'amount' => 50000,
            'reason' => 'Tambah receh',
        ])->assertStatus(201);

        $movResp = $this->withHeaders($headers)->postJson("/api/v1/shifts/{$shift['id']}/cash-movements", [
            'type' => 'cash_out',
            'amount' => 20000,
            'reason' => 'Beli plastik',
        ])->assertStatus(201)->json('data');

        $this->assertSame('130000.0000', $movResp['summary']['expected_cash']);

        // 4. Create product & stock, then checkout with Split Payment + Recipient + F&B Table + Item Notes
        $ctx = $this->withHeaders($headers)->getJson('/api/v1/pos/context')->assertStatus(200)->json('data');
        $cashPmId = (int) collect($ctx['payment_methods'])->firstWhere('code', 'CASH')['id'];
        $qrisPmId = (int) collect($ctx['payment_methods'])->firstWhere('code', 'QRIS')['id'];

        $prod = $this->withHeaders($headers)->postJson('/api/v1/products', [
            'product_name' => 'Es Kopi Susu',
            'sku' => 'KOPI-01',
            'product_type' => 'goods',
            'selling_price' => 25000,
            'track_inventory' => true,
        ])->assertStatus(201)->json('data');

        $varId = (int) $prod['variants'][0]['id'];
        $this->withHeaders($headers)->postJson('/api/v1/inventory/opening-stock', [
            'warehouse_id' => $whId,
            'product_variant_id' => $varId,
            'quantity' => 10,
            'unit_cost' => 10000,
        ])->assertStatus(201);

        $sale = $this->withHeaders($headers)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'cashier_shift_id' => $shift['id'],
            'customer_id' => $cust['id'],
            'recipient_id' => $rec['id'],
            'recipient_name' => $rec['name'],
            'recipient_phone' => $rec['phone'],
            'recipient_notes' => $rec['notes'],
            'order_type' => 'dine_in',
            'table_id' => $table['id'],
            'table_number' => $table['table_number'],
            'discount_percent' => 10,
            'notes' => 'Order meja A-01',
            'payments' => [
                ['payment_method_id' => $cashPmId, 'tender_amount' => 25000],
                ['payment_method_id' => $qrisPmId, 'tender_amount' => 20000],
            ],
            'items' => [
                ['product_variant_id' => $varId, 'quantity' => 2, 'notes' => 'Less sugar'],
            ],
        ])->assertStatus(201)->json('data');

        // 2 * 25000 = 50000; 10% discount = 5000; grand_total = 45000; split 25000 + 20000 = 45000
        $this->assertSame('45000.0000', $sale['grand_total']);
        $this->assertSame('Gudang Penerima Selatan', $sale['recipient_name']);
        $this->assertSame('A-01', $sale['table_number']);
        $this->assertCount(2, $sale['payments']);
    }
}
