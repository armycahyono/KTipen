<?php

namespace Tests\Feature;

use App\Modules\Procurement\Application\Services\KtipenPurchaseService;
use App\Modules\SaaS\Application\Services\TenantProvisioningService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase10ProcurementExpenseTest extends TestCase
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
            'email' => "owner.p10.{$suffix}@ktipen.test",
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

    public function test_procurement_supplier_draft_receive_mac_unit_conversion_return_and_payments(): void
    {
        $t = $this->provisionTenant('proc');
        $tenantId = (int) $t['tenant']->id;
        $branchId = (int) $t['branch']->id;
        $whId = (int) $t['warehouse']->id;
        $headers = $this->headers($t['token'], $tenantId, $branchId);

        // Initialize payment methods via POS context & verify store-settings 200 fix
        $ctx = $this->withHeaders($headers)->getJson('/api/v1/pos/context')->assertStatus(200)->json('data');
        $pmByCode = collect($ctx['payment_methods'])->keyBy('code');
        $cashPmId = (int) $pmByCode['CASH']['id'];
        $transferPmId = (int) $pmByCode['TRANSFER']['id'];

        $this->withHeaders($headers)->getJson('/api/v1/saas/store-settings')
            ->assertStatus(200)
            ->assertJsonPath('data.profile.name', 'KTipen Mart proc');

        // 1. Supplier CRUD + status toggle
        $sup = $this->withHeaders($headers)->postJson('/api/v1/suppliers', [
            'name' => 'PT Sumber Makmur',
            'phone' => '08123456789',
            'email' => 'sales@sumbermakmur.test',
            'address' => 'Jl. Raya Industri No. 10',
        ])->assertStatus(201)->json('data');
        $supId = (int) $sup['id'];

        $this->withHeaders($headers)->putJson("/api/v1/suppliers/{$supId}", [
            'contact_person' => 'Budi Santoso',
        ])->assertStatus(200)->assertJsonPath('data.contact_person', 'Budi Santoso');

        $this->withHeaders($headers)->patchJson("/api/v1/suppliers/{$supId}/status", [
            'is_active' => false,
        ])->assertStatus(200)->assertJsonPath('data.is_active', false);

        // Reactivate supplier
        $this->withHeaders($headers)->patchJson("/api/v1/suppliers/{$supId}/status", [
            'is_active' => true,
        ])->assertStatus(200)->assertJsonPath('data.is_active', true);

        // 2. Units & Goods Product (1 KRT = 10 CUP)
        $unitPcs = $this->withHeaders($headers)->postJson('/api/v1/units', ['symbol' => 'CUP', 'name' => 'Cup'])->assertStatus(201)->json('data');
        $unitDus = $this->withHeaders($headers)->postJson('/api/v1/units', ['symbol' => 'KRT', 'name' => 'Karton'])->assertStatus(201)->json('data');

        $prod = $this->withHeaders($headers)->postJson('/api/v1/products', [
            'product_name' => 'Biji Kopi Arabika',
            'product_type' => 'goods',
            'base_unit_id' => $unitPcs['id'],
            'sku' => 'KOPI-ARB-01',
            'selling_price' => 25000,
        ])->assertStatus(201)->json('data');
        $varId = (int) $prod['variants'][0]['id'];

        $this->withHeaders($headers)->postJson("/api/v1/products/{$prod['id']}/unit-conversions", [
            'unit_id' => $unitDus['id'],
            'conversion_factor' => 10,
            'selling_price' => 240000,
        ])->assertStatus(201);

        // Opening stock: 10 PCS @ Rp 10.000 = Rp 100.000
        $this->withHeaders($headers)->postJson('/api/v1/inventory/opening-stock', [
            'warehouse_id' => $whId,
            'product_variant_id' => $varId,
            'quantity' => 10,
            'unit_cost' => 10000,
        ])->assertStatus(201);

        // 3. Draft Purchase (create -> update -> receive) with alternative unit:
        //    1 DUS (= 10 PCS) @ Rp 140.000/DUS => Rp 14.000/PCS
        //    Expected MAC: (10*10.000 + 10*14.000) / 20 = 240.000 / 20 = 12.000
        $draft = $this->withHeaders($headers)->postJson('/api/v1/purchases', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'supplier_id' => $supId,
            'notes' => 'Draft awal',
            'items' => [[
                'product_id' => $prod['id'],
                'product_variant_id' => $varId,
                'unit_id' => $unitPcs['id'],
                'quantity' => 5,
                'unit_cost' => 12000,
            ]],
        ])->assertStatus(201)->json('data');
        $poId = (int) $draft['id'];
        $this->assertSame('draft', $draft['status']);

        // Update draft to 1 DUS @ 140.000
        $updated = $this->withHeaders($headers)->putJson("/api/v1/purchases/{$poId}", [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'supplier_id' => $supId,
            'notes' => 'Pembelian 1 DUS',
            'items' => [[
                'product_id' => $prod['id'],
                'product_variant_id' => $varId,
                'unit_id' => $unitDus['id'],
                'quantity' => 1,
                'unit_cost' => 140000,
            ]],
        ])->assertStatus(200)->json('data');
        $this->assertSame('140000.00', number_format((float) $updated['total_amount'], 2, '.', ''));
        $poItemId = (int) $updated['items'][0]['id'];

        // Receive Goods -> atomic StockLedgerService::postInWithinTransaction() + MAC update
        $received = $this->withHeaders($headers)->patchJson("/api/v1/purchases/{$poId}/receive")
            ->assertStatus(200)
            ->json('data');
        $this->assertSame('received', $received['status']);
        $this->assertSame('unpaid', $received['payment_status']);

        // Verify Inventory Balance & MAC (20.0000 @ 12000.0000 = 240000.0000)
        $bal = DB::connection('operational')->table('inventory_balances')
            ->where('tenant_id', $tenantId)
            ->where('warehouse_id', $whId)
            ->where('product_variant_id', $varId)
            ->first();
        $cost = DB::connection('operational')->table('inventory_cost_balances')
            ->where('tenant_id', $tenantId)
            ->where('warehouse_id', $whId)
            ->where('product_variant_id', $varId)
            ->first();
        $this->assertSame('20.0000', $bal->on_hand_qty);
        $this->assertSame('12000.0000', $cost->average_unit_cost);
        $this->assertSame('240000.0000', $cost->total_inventory_value);

        // Anti double-receipt & immutability of received PO
        $this->withHeaders($headers)->patchJson("/api/v1/purchases/{$poId}/receive")->assertStatus(422);
        $this->withHeaders($headers)->putJson("/api/v1/purchases/{$poId}", [
            'items' => [[
                'product_id' => $prod['id'],
                'product_variant_id' => $varId,
                'quantity' => 2,
                'unit_cost' => 10000,
            ]],
        ])->assertStatus(422);
        $this->withHeaders($headers)->patchJson("/api/v1/purchases/{$poId}/cancel")->assertStatus(422);

        // Draft cancel should NOT affect stock
        $draftCancel = $this->withHeaders($headers)->postJson('/api/v1/purchases', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'supplier_id' => $supId,
            'items' => [[
                'product_id' => $prod['id'],
                'product_variant_id' => $varId,
                'quantity' => 3,
                'unit_cost' => 11000,
            ]],
        ])->assertStatus(201)->json('data');
        $this->withHeaders($headers)->patchJson("/api/v1/purchases/{$draftCancel['id']}/cancel")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'cancelled');

        // 4. Purchase Return (return 0.4 DUS = 4 PCS, then over-return 0.8 DUS rejected)
        $this->withHeaders($headers)->postJson("/api/v1/purchases/{$poId}/returns", [
            'reason' => 'Kemasan sobek',
            'items' => [[
                'purchase_order_item_id' => $poItemId,
                'quantity' => 0.4,
            ]],
        ])->assertStatus(201);

        // Over-return (> remaining 0.6 DUS) rejected
        $this->withHeaders($headers)->postJson("/api/v1/purchases/{$poId}/returns", [
            'reason' => 'Coba retur berlebih',
            'items' => [[
                'purchase_order_item_id' => $poItemId,
                'quantity' => 0.7,
            ]],
        ])->assertStatus(422);

        // Stock after return: 20 - 4 = 16.0000
        $qtyAfterReturn = DB::connection('operational')->table('inventory_balances')
            ->where('tenant_id', $tenantId)->where('warehouse_id', $whId)->where('product_variant_id', $varId)->value('on_hand_qty');
        $this->assertSame('16.0000', $qtyAfterReturn);

        // 5. Supplier Payments (unpaid -> partially_paid -> paid, overpayment rejected)
        $this->withHeaders($headers)->postJson("/api/v1/purchases/{$poId}/payments", [
            'payment_method_id' => $cashPmId,
            'amount' => 50000,
            'reference_number' => 'PAY-01',
        ])->assertStatus(201);

        $afterPartial = $this->withHeaders($headers)->getJson("/api/v1/purchases/{$poId}")->assertStatus(200)->json('data');
        $this->assertSame('partially_paid', $afterPartial['payment_status']);
        $this->assertSame('50000.00', number_format((float) $afterPartial['paid_amount'], 2, '.', ''));

        // Overpayment (100.000 > remaining 90.000) rejected
        $this->withHeaders($headers)->postJson("/api/v1/purchases/{$poId}/payments", [
            'payment_method_id' => $transferPmId,
            'amount' => 100000,
        ])->assertStatus(422);

        // Pay remaining 90.000 -> paid
        $this->withHeaders($headers)->postJson("/api/v1/purchases/{$poId}/payments", [
            'payment_method_id' => $transferPmId,
            'amount' => 90000,
            'reference_number' => 'TRF-02',
        ])->assertStatus(201);

        $afterFull = $this->withHeaders($headers)->getJson("/api/v1/purchases/{$poId}")->assertStatus(200)->json('data');
        $this->assertSame('paid', $afterFull['payment_status']);
        $this->assertSame('140000.00', number_format((float) $afterFull['paid_amount'], 2, '.', ''));

        // Audit logs recorded
        $auditCount = DB::connection('operational')->table('operational_audit_logs')
            ->where('tenant_id', $tenantId)
            ->whereIn('action', ['PURCHASE_DRAFT_CREATED', 'PURCHASE_RECEIVED', 'PURCHASE_RETURNED', 'SUPPLIER_PAYMENT_RECORDED'])
            ->count();
        $this->assertGreaterThanOrEqual(4, $auditCount);
    }

    public function test_expense_lifecycle_permissions_cost_masking_and_tenant_isolation(): void
    {
        $a = $this->provisionTenant('expA');
        $b = $this->provisionTenant('expB');
        $tenantA = (int) $a['tenant']->id;
        $branchA = (int) $a['branch']->id;
        $whA = (int) $a['warehouse']->id;
        $headersA = $this->headers($a['token'], $tenantA, $branchA);
        $headersB = $this->headers($b['token'], (int) $b['tenant']->id, (int) $b['branch']->id);

        // 1. Default 9 expense categories auto-seeded
        $cats = $this->withHeaders($headersA)->getJson('/api/v1/expenses/categories')->assertStatus(200)->json('data');
        $this->assertGreaterThanOrEqual(9, count($cats));
        $catId = (int) $cats[0]['id'];

        // Create custom category & deactivate it
        $customCat = $this->withHeaders($headersA)->postJson('/api/v1/expenses/categories', [
            'name' => 'Biaya Promosi',
            'description' => 'Iklan lokal',
        ])->assertStatus(201)->json('data');
        $customCatId = (int) $customCat['id'];

        $this->withHeaders($headersA)->patchJson("/api/v1/expenses/categories/{$customCatId}/status", [
            'is_active' => false,
        ])->assertStatus(200)->assertJsonPath('data.is_active', false);

        // Inactive category rejected on expense create
        $this->withHeaders($headersA)->postJson('/api/v1/expenses', [
            'branch_id' => $branchA,
            'expense_category_id' => $customCatId,
            'amount' => 75000,
            'description' => 'Cetak brosur',
        ])->assertStatus(422);

        // Invalid amount <= 0 rejected
        $this->withHeaders($headersA)->postJson('/api/v1/expenses', [
            'branch_id' => $branchA,
            'expense_category_id' => $catId,
            'amount' => 0,
            'description' => 'Invalid amount',
        ])->assertStatus(422);

        // Valid expense create -> update -> soft cancel
        $exp = $this->withHeaders($headersA)->postJson('/api/v1/expenses', [
            'branch_id' => $branchA,
            'expense_category_id' => $catId,
            'amount' => 250000,
            'recipient' => 'PLN',
            'description' => 'Tagihan Listrik Bulan Ini',
        ])->assertStatus(201)->json('data');
        $expId = (int) $exp['id'];
        $this->assertSame('recorded', $exp['status']);

        $this->withHeaders($headersA)->putJson("/api/v1/expenses/{$expId}", [
            'amount' => 275000,
            'description' => 'Tagihan Listrik + Admin',
        ])->assertStatus(200)->assertJsonPath('data.description', 'Tagihan Listrik + Admin');

        $this->withHeaders($headersA)->patchJson("/api/v1/expenses/{$expId}/cancel", [
            'reason' => 'Salah input nominal',
        ])->assertStatus(200)->assertJsonPath('data.status', 'cancelled');

        // Cancelled expense cannot be edited or re-cancelled
        $this->withHeaders($headersA)->putJson("/api/v1/expenses/{$expId}", [
            'description' => 'Try edit cancelled',
        ])->assertStatus(422);
        $this->withHeaders($headersA)->patchJson("/api/v1/expenses/{$expId}/cancel", [
            'reason' => 'Double cancel',
        ])->assertStatus(422);

        // 2. Cross-tenant isolation (Tenant B cannot see Tenant A's expense or category)
        auth()->forgetGuards();
        $this->withHeaders($headersB)->getJson("/api/v1/expenses/{$expId}")->assertStatus(404);
        $this->withHeaders($headersB)->putJson("/api/v1/expenses/categories/{$catId}", ['name' => 'Hack'])->assertStatus(404);
        auth()->forgetGuards();

        // 3. Cashier permission denial (403 on Procurement & Expense)
        $this->withHeaders($headersA)->postJson('/api/v1/employees', [
            'name' => 'Kasir P10',
            'email' => 'kasir.p10@ktipen.test',
            'password' => 'KasirPass123!',
            'role' => 'cashier',
            'branch_ids' => [$branchA],
            'warehouse_ids' => [$whA],
        ])->assertStatus(201);

        auth()->forgetGuards();
        $cashierToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'kasir.p10@ktipen.test',
            'password' => 'KasirPass123!',
        ])->assertStatus(200)->json('data.token');
        $cashierHeaders = $this->headers($cashierToken, $tenantA, $branchA);
        auth()->forgetGuards();

        $this->withHeaders($cashierHeaders)->getJson('/api/v1/suppliers')->assertStatus(403);
        $this->withHeaders($cashierHeaders)->getJson('/api/v1/purchases')->assertStatus(403);
        $this->withHeaders($cashierHeaders)->getJson('/api/v1/expenses')->assertStatus(403);
    }

    public function test_parallel_double_receipt_concurrency_prevents_duplicate_stock(): void
    {
        $t = $this->provisionTenant('conc');
        $tenantId = (int) $t['tenant']->id;
        $branchId = (int) $t['branch']->id;
        $whId = (int) $t['warehouse']->id;
        $userId = (int) $t['user']->id;
        $headers = $this->headers($t['token'], $tenantId, $branchId);

        $sup = $this->withHeaders($headers)->postJson('/api/v1/suppliers', [
            'name' => 'PT Concurrency Supply',
        ])->assertStatus(201)->json('data');

        $prod = $this->withHeaders($headers)->postJson('/api/v1/products', [
            'product_name' => 'Gula Pasir 1kg',
            'product_type' => 'goods',
            'sku' => 'GULA-01',
            'selling_price' => 18000,
        ])->assertStatus(201)->json('data');
        $varId = (int) $prod['variants'][0]['id'];

        $draft = $this->withHeaders($headers)->postJson('/api/v1/purchases', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'supplier_id' => $sup['id'],
            'items' => [[
                'product_id' => $prod['id'],
                'product_variant_id' => $varId,
                'quantity' => 25,
                'unit_cost' => 14000,
            ]],
        ])->assertStatus(201)->json('data');
        $poId = (int) $draft['id'];

        $basePath = base_path();
        $script = <<<PHP
require '{$basePath}/vendor/autoload.php';
\$app = require '{$basePath}/bootstrap/app.php';
\$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
config([
    'database.connections.platform.database' => 'ktipen_platform_test',
    'database.connections.operational.database' => 'ktipen_operational_test',
]);
\\Illuminate\\Support\\Facades\\DB::purge('platform');
\\Illuminate\\Support\\Facades\\DB::purge('operational');
try {
    app(App\\Modules\\Procurement\\Application\\Services\\KtipenPurchaseService::class)->receive({$tenantId}, {$poId}, {$userId}, [{$branchId}], [{$whId}]);
    echo "RECEIVED";
} catch (\\Illuminate\\Validation\\ValidationException \$e) {
    echo "ALREADY_RECEIVED";
} catch (\\Throwable \$e) {
    echo "ERR:" . \$e->getMessage();
}
PHP;

        $procs = [];
        $pipes = [];
        for ($i = 0; $i < 2; $i++) {
            $cmd = [PHP_BINARY, '-r', $script];
            $proc = proc_open($cmd, [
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
        $this->assertSame(['ALREADY_RECEIVED', 'RECEIVED'], $outcomes);

        // Stock MUST be exactly 25.0000 (not 50.0000)
        $qty = DB::connection('operational')->table('inventory_balances')
            ->where('tenant_id', $tenantId)
            ->where('warehouse_id', $whId)
            ->where('product_variant_id', $varId)
            ->value('on_hand_qty');
        $this->assertSame('25.0000', $qty);
    }
}
