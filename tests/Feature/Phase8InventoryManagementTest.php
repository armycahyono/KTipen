<?php

namespace Tests\Feature;

use App\Modules\Inventory\Application\Services\StockLedgerService;
use App\Modules\Inventory\Application\Services\StockTransferService;
use App\Modules\SaaS\Application\Services\TenantProvisioningService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase8InventoryManagementTest extends TestCase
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
            'store_name' => "Toko {$suffix}",
            'email' => "owner.p8.{$suffix}@ktipen.test",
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

    public function test_catalog_integration_opening_stock_mac_unit_conversion_and_reversal(): void
    {
        $t = $this->provisionTenant('mac');
        $tenantId = (int) $t['tenant']->id;
        $whId = (int) $t['warehouse']->id;
        $headers = $this->headers($t['token'], $tenantId, (int) $t['branch']->id);

        // Units: CUP (base) & KRT (1 KRT = 24 CUP)
        $unitCup = $this->withHeaders($headers)
            ->postJson('/api/v1/units', ['symbol' => 'CUP', 'name' => 'Cup'])
            ->assertStatus(201)->json('data');
        $unitKrt = $this->withHeaders($headers)
            ->postJson('/api/v1/units', ['symbol' => 'KRT', 'name' => 'Karton'])
            ->assertStatus(201)->json('data');

        // Goods product + alternative unit conversion + second variant
        $goods = $this->withHeaders($headers)
            ->postJson('/api/v1/products', [
                'product_name' => 'Air Mineral',
                'product_type' => 'goods',
                'base_unit_id' => $unitCup['id'],
                'sku' => 'AM-REG',
                'selling_price' => 15000,
                'min_stock_qty' => 5,
            ])
            ->assertStatus(201)->json('data');
        $varRegId = (int) $goods['variants'][0]['id'];

        $varLarge = $this->withHeaders($headers)
            ->postJson("/api/v1/products/{$goods['id']}/variants", [
                'variant_name' => 'Large',
                'sku' => 'AM-LRG',
                'selling_price' => 20000,
            ])
            ->assertStatus(201)->json('data');
        $varLargeId = (int) $varLarge['id'];

        $this->withHeaders($headers)
            ->postJson("/api/v1/products/{$goods['id']}/unit-conversions", [
                'unit_id' => $unitKrt['id'],
                'conversion_factor' => 24,
            ])
            ->assertStatus(201);

        // Service product MUST be rejected for stock mutations
        $serviceProd = $this->withHeaders($headers)
            ->postJson('/api/v1/products', [
                'product_name' => 'Jasa Pengiriman',
                'product_type' => 'service',
                'selling_price' => 10000,
            ])
            ->assertStatus(201)->json('data');

        $this->withHeaders($headers)
            ->postJson('/api/v1/inventory/opening-stock', [
                'warehouse_id' => $whId,
                'product_id' => $serviceProd['id'],
                'quantity' => 5,
                'unit_cost' => 1000,
            ])
            ->assertStatus(422);

        // 1. Opening Stock: 10 unit @ Rp 10.000 = Rp 100.000
        $openTx = $this->withHeaders($headers)
            ->postJson('/api/v1/inventory/opening-stock', [
                'warehouse_id' => $whId,
                'product_variant_id' => $varRegId,
                'quantity' => 10,
                'unit_cost' => 10000,
                'notes' => 'Stok awal',
            ])
            ->assertStatus(201)->json('data');

        // Duplicate opening stock rejected (422)
        $this->withHeaders($headers)
            ->postJson('/api/v1/inventory/opening-stock', [
                'warehouse_id' => $whId,
                'product_variant_id' => $varRegId,
                'quantity' => 5,
                'unit_cost' => 10000,
            ])
            ->assertStatus(422);

        // 2. Stock In: 10 unit @ Rp 14.000 -> Total 20 unit, Value Rp 240.000, MAC = Rp 12.000
        $inTx = $this->withHeaders($headers)
            ->postJson('/api/v1/inventory/stock-in', [
                'warehouse_id' => $whId,
                'product_variant_id' => $varRegId,
                'quantity' => 10,
                'unit_cost' => 14000,
            ])
            ->assertStatus(201)->json('data');

        $bal1 = DB::connection('operational')->table('inventory_cost_balances')
            ->where('tenant_id', $tenantId)
            ->where('warehouse_id', $whId)
            ->where('product_variant_id', $varRegId)
            ->first();
        $this->assertSame('20.0000', $bal1->on_hand_qty);
        $this->assertSame('12000.0000', $bal1->average_unit_cost);
        $this->assertSame('240000.0000', $bal1->total_inventory_value);

        // 3. Stock Out: 5 unit -> Balance 15, MAC stays 12.000, Value = Rp 180.000
        $outTx = $this->withHeaders($headers)
            ->postJson('/api/v1/inventory/stock-out', [
                'warehouse_id' => $whId,
                'product_variant_id' => $varRegId,
                'quantity' => 5,
            ])
            ->assertStatus(201)->json('data');

        $bal2 = DB::connection('operational')->table('inventory_cost_balances')
            ->where('tenant_id', $tenantId)
            ->where('warehouse_id', $whId)
            ->where('product_variant_id', $varRegId)
            ->first();
        $this->assertSame('15.0000', $bal2->on_hand_qty);
        $this->assertSame('12000.0000', $bal2->average_unit_cost);
        $this->assertSame('180000.0000', $bal2->total_inventory_value);

        // 4. Stock Out to zero (15 unit), then Stock In 4 unit @ Rp 16.000 -> MAC cleanly resets to Rp 16.000
        $this->withHeaders($headers)
            ->postJson('/api/v1/inventory/stock-out', [
                'warehouse_id' => $whId,
                'product_variant_id' => $varRegId,
                'quantity' => 15,
            ])
            ->assertStatus(201);

        $balZero = DB::connection('operational')->table('inventory_cost_balances')
            ->where('tenant_id', $tenantId)->where('warehouse_id', $whId)->where('product_variant_id', $varRegId)->first();
        $this->assertSame('0.0000', $balZero->on_hand_qty);
        $this->assertSame('0.0000', $balZero->total_inventory_value);

        // Out-of-stock check
        $this->withHeaders($headers)->getJson('/api/v1/inventory/out-of-stock')->assertStatus(200)
            ->assertJsonPath('data.pagination.total', 1);

        // Negative stock rejected
        $this->withHeaders($headers)
            ->postJson('/api/v1/inventory/stock-out', [
                'warehouse_id' => $whId,
                'product_variant_id' => $varRegId,
                'quantity' => 1,
            ])
            ->assertStatus(422);

        // Re-enter 4 units @ Rp 16.000 -> MAC = 16.000
        $reInTx = $this->withHeaders($headers)
            ->postJson('/api/v1/inventory/stock-in', [
                'warehouse_id' => $whId,
                'product_variant_id' => $varRegId,
                'quantity' => 4,
                'unit_cost' => 16000,
            ])
            ->assertStatus(201)->json('data');

        $balRe = DB::connection('operational')->table('inventory_cost_balances')
            ->where('tenant_id', $tenantId)->where('warehouse_id', $whId)->where('product_variant_id', $varRegId)->first();
        $this->assertSame('4.0000', $balRe->on_hand_qty);
        $this->assertSame('16000.0000', $balRe->average_unit_cost);

        // Low-stock alert (on_hand 4 <= min_stock 5)
        $this->withHeaders($headers)->getJson('/api/v1/inventory/low-stock')->assertStatus(200)
            ->assertJsonPath('data.pagination.total', 1);

        // 5. Reversal on $reInTx -> back to 0; second reversal rejected (422)
        $this->withHeaders($headers)
            ->postJson("/api/v1/inventory/ledger/{$reInTx['id']}/reverse", ['reason' => 'Salah input'])
            ->assertStatus(201);

        $this->withHeaders($headers)
            ->postJson("/api/v1/inventory/ledger/{$reInTx['id']}/reverse", ['reason' => 'Double reverse'])
            ->assertStatus(422);

        // 6. Alternative Unit Conversion: Stock In 2 KRT @ Rp 48.000/KRT -> 48 CUP @ Rp 2.000/CUP on Variant Large (isolated from Regular!)
        $this->withHeaders($headers)
            ->postJson('/api/v1/inventory/stock-in', [
                'warehouse_id' => $whId,
                'product_variant_id' => $varLargeId,
                'unit_id' => $unitKrt['id'],
                'quantity' => 2,
                'unit_cost' => 48000,
            ])
            ->assertStatus(201);

        $balLarge = DB::connection('operational')->table('inventory_cost_balances')
            ->where('tenant_id', $tenantId)->where('warehouse_id', $whId)->where('product_variant_id', $varLargeId)->first();
        $this->assertSame('48.0000', $balLarge->on_hand_qty);
        $this->assertSame('2000.0000', $balLarge->average_unit_cost);
        $this->assertSame('96000.0000', $balLarge->total_inventory_value);

        // Audit logs recorded
        $auditCount = DB::connection('operational')->table('operational_audit_logs')
            ->where('tenant_id', $tenantId)->where('module', 'inventory')->count();
        $this->assertGreaterThanOrEqual(5, $auditCount);
    }

    public function test_transfer_adjustment_opname_and_security_isolation(): void
    {
        $a = $this->provisionTenant('ops_a');
        $b = $this->provisionTenant('ops_b');

        $tenantA = (int) $a['tenant']->id;
        $whA1 = (int) $a['warehouse']->id;
        $headersA = $this->headers($a['token'], $tenantA, (int) $a['branch']->id);

        // Create second warehouse in Tenant A
        $whA2 = (int) $this->withHeaders($headersA)
            ->postJson('/api/v1/warehouses', [
                'name' => 'Gudang Cabang 2',
                'code' => 'WH-A2',
            ])
            ->assertStatus(201)->json('data.id');

        // Product in Tenant A
        $prodA = $this->withHeaders($headersA)
            ->postJson('/api/v1/products', [
                'product_name' => 'Kopi Arabika',
                'sku' => 'KOPI-01',
                'selling_price' => 35000,
            ])
            ->assertStatus(201)->json('data');
        $varA = (int) $prodA['variants'][0]['id'];

        // Seed 20 units @ Rp 15.000 in WH-A1 (Total value Rp 300.000)
        $this->withHeaders($headersA)
            ->postJson('/api/v1/inventory/opening-stock', [
                'warehouse_id' => $whA1,
                'product_variant_id' => $varA,
                'quantity' => 20,
                'unit_cost' => 15000,
            ])
            ->assertStatus(201);

        // 1. Transfer 8 units from WH-A1 -> WH-A2
        $trf = $this->withHeaders($headersA)
            ->postJson('/api/v1/inventory/transfers', [
                'source_warehouse_id' => $whA1,
                'destination_warehouse_id' => $whA2,
                'items' => [['product_variant_id' => $varA, 'quantity' => 8]],
            ])
            ->assertStatus(201)->json('data');

        $this->withHeaders($headersA)
            ->patchJson("/api/v1/inventory/transfers/{$trf['id']}/post")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'posted');

        // Double posting rejected (422)
        $this->withHeaders($headersA)
            ->patchJson("/api/v1/inventory/transfers/{$trf['id']}/post")
            ->assertStatus(422);

        // Verify total tenant qty == 20 and total tenant inventory value == 300.000 (preserved!)
        $sumA = $this->withHeaders($headersA)->getJson('/api/v1/inventory/summary')->assertStatus(200)->json('data');
        $this->assertSame('20.0000', $sumA['total_units_on_hand']);
        $this->assertSame('300000.0000', $sumA['total_inventory_value']);

        // 2. Stock Adjustment: -2 damaged in WH-A1 -> WH-A1 becomes 10
        $adj = $this->withHeaders($headersA)
            ->postJson('/api/v1/inventory/adjustments', [
                'warehouse_id' => $whA1,
                'reason' => 'Barang rusak',
                'items' => [['product_variant_id' => $varA, 'direction' => 'out', 'quantity' => 2]],
            ])
            ->assertStatus(201)->json('data');

        $this->withHeaders($headersA)->patchJson("/api/v1/inventory/adjustments/{$adj['id']}/post")->assertStatus(200);
        // Double posting rejected
        $this->withHeaders($headersA)->patchJson("/api/v1/inventory/adjustments/{$adj['id']}/post")->assertStatus(422);

        // 3. Stock Opname on WH-A1: system_qty=10, counted_qty=13 -> +3 adjustment_in
        $opname = $this->withHeaders($headersA)
            ->postJson('/api/v1/inventory/stock-opname', [
                'warehouse_id' => $whA1,
                'items' => [['product_variant_id' => $varA, 'counted_qty' => 13]],
            ])
            ->assertStatus(201)->json('data');

        $this->assertSame('10.0000', $opname['items'][0]['system_qty']);
        $this->assertSame('3.0000', $opname['items'][0]['difference_qty']);

        $this->withHeaders($headersA)->patchJson("/api/v1/inventory/stock-opname/{$opname['id']}/post")->assertStatus(200);
        // Double posting rejected
        $this->withHeaders($headersA)->patchJson("/api/v1/inventory/stock-opname/{$opname['id']}/post")->assertStatus(422);

        $whA1Qty = DB::connection('operational')->table('inventory_balances')
            ->where('tenant_id', $tenantA)->where('warehouse_id', $whA1)->where('product_variant_id', $varA)->value('on_hand_qty');
        $this->assertSame('13.0000', $whA1Qty);

        // 4. Security: Cashier in Tenant A only has access to WH-A1 (NOT WH-A2), NO cost visibility, NO write access
        $this->withHeaders($headersA)
            ->postJson('/api/v1/employees', [
                'name' => 'Kasir P8',
                'email' => 'kasir.p8@ktipen.test',
                'password' => 'KasirPass123!',
                'role' => 'cashier',
                'branch_ids' => [(int) $a['branch']->id],
                'warehouse_ids' => [$whA1],
            ])
            ->assertStatus(201);

        auth()->forgetGuards();
        $cashierToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'kasir.p8@ktipen.test',
            'password' => 'KasirPass123!',
        ])->assertStatus(200)->json('data.token');
        $cashierHeaders = $this->headers($cashierToken, $tenantA, (int) $a['branch']->id);
        auth()->forgetGuards();

        // Cashier sees WH-A1 only, and cost fields are masked (null)
        $cashierSum = $this->withHeaders($cashierHeaders)->getJson('/api/v1/inventory/summary')->assertStatus(200)->json('data');
        $this->assertFalse($cashierSum['can_view_cost']);
        $this->assertNull($cashierSum['total_inventory_value']);
        $this->assertSame('13.0000', $cashierSum['total_units_on_hand']);

        // Cashier requesting WH-A2 is rejected (403 default-deny!)
        $this->withHeaders($cashierHeaders)->getJson("/api/v1/inventory/balances?warehouse_id={$whA2}")->assertStatus(403);

        // Cashier write operations rejected (403)
        $this->withHeaders($cashierHeaders)->postJson('/api/v1/inventory/stock-in', [
            'warehouse_id' => $whA1,
            'product_variant_id' => $varA,
            'quantity' => 1,
            'unit_cost' => 1000,
        ])->assertStatus(403);

        // 5. Cross-Tenant Isolation: Tenant B cannot access Tenant A's transfer or warehouse
        auth()->forgetGuards();
        $headersB = $this->headers($b['token'], (int) $b['tenant']->id, (int) $b['branch']->id);
        $this->withHeaders($headersB)->getJson("/api/v1/inventory/transfers/{$trf['id']}")->assertStatus(404);
        $this->withHeaders($headersB)->getJson("/api/v1/inventory/balances?warehouse_id={$whA1}")->assertStatus(403);
    }

    public function test_concurrent_stock_out_and_parallel_transfer_prevent_negative_stock(): void
    {
        $t = $this->provisionTenant('conc');
        $tenantId = (int) $t['tenant']->id;
        $wh1 = (int) $t['warehouse']->id;
        $headers = $this->headers($t['token'], $tenantId, (int) $t['branch']->id);

        $wh2 = (int) $this->withHeaders($headers)
            ->postJson('/api/v1/warehouses', ['name' => 'Gudang Conc 2', 'code' => 'WH-C2'])
            ->assertStatus(201)->json('data.id');

        $prod = $this->withHeaders($headers)
            ->postJson('/api/v1/products', ['product_name' => 'Produk Race', 'sku' => 'RACE-01', 'selling_price' => 10000])
            ->assertStatus(201)->json('data');
        $varId = (int) $prod['variants'][0]['id'];

        // Seed exactly 10 units @ Rp 5.000
        $this->withHeaders($headers)
            ->postJson('/api/v1/inventory/opening-stock', [
                'warehouse_id' => $wh1,
                'product_variant_id' => $varId,
                'quantity' => 10,
                'unit_cost' => 5000,
            ])
            ->assertStatus(201);

        // Create two draft transfers each requesting 7 units (total 14 > 10)
        $trf1 = (int) $this->withHeaders($headers)
            ->postJson('/api/v1/inventory/transfers', [
                'source_warehouse_id' => $wh1,
                'destination_warehouse_id' => $wh2,
                'items' => [['product_variant_id' => $varId, 'quantity' => 7]],
            ])->assertStatus(201)->json('data.id');

        $trf2 = (int) $this->withHeaders($headers)
            ->postJson('/api/v1/inventory/transfers', [
                'source_warehouse_id' => $wh1,
                'destination_warehouse_id' => $wh2,
                'items' => [['product_variant_id' => $varId, 'quantity' => 7]],
            ])->assertStatus(201)->json('data.id');

        // Race 2 parallel PHP child processes posting trf1 and trf2 simultaneously
        $basePath = str_replace('\\', '\\\\', base_path());
        $transferIds = [$trf1, $trf2];
        $procs = [];
        $pipes = [];

        foreach ($transferIds as $i => $trfId) {
            $script = <<<PHP
require '{$basePath}/vendor/autoload.php';
\$app = require '{$basePath}/bootstrap/app.php';
\$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
config([
    'database.connections.platform.database' => 'ktipen_platform_test',
    'database.connections.operational.database' => 'ktipen_operational_test',
]);
\$svc = \$app->make(App\\Modules\\Inventory\\Application\\Services\\StockTransferService::class);
try {
    \$svc->post({$tenantId}, {$trfId}, {$t['user']->id}, [{$wh1}, {$wh2}]);
    echo 'POSTED';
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
        $this->assertSame(['INSUFFICIENT_STOCK', 'POSTED'], $outcomes);

        // Verify WH1 has 3.0000 and WH2 has 7.0000 (never negative, total preserved = 10.0000)
        $wh1Qty = DB::connection('operational')->table('inventory_balances')
            ->where('tenant_id', $tenantId)->where('warehouse_id', $wh1)->where('product_variant_id', $varId)->value('on_hand_qty');
        $wh2Qty = DB::connection('operational')->table('inventory_balances')
            ->where('tenant_id', $tenantId)->where('warehouse_id', $wh2)->where('product_variant_id', $varId)->value('on_hand_qty');

        $this->assertSame('3.0000', $wh1Qty);
        $this->assertSame('7.0000', $wh2Qty);
    }
}
