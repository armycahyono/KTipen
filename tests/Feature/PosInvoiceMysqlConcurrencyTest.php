<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Omnichannel\Application\Services\OmnichannelOrderService;
use App\Modules\Sales\Application\Services\PosSalesService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PosInvoiceMysqlConcurrencyTest extends TestCase
{
    private function seedRealMysqlPosTenant(string $suffix): array
    {
        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko Invoice Conc {$suffix}",
            'slug' => "toko-invc-{$suffix}",
            'email' => "invc-{$suffix}@salampos.test",
            'phone' => '081233334444',
            'business_code' => 'SLM-INV-' . strtoupper(Str::random(5)),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branchId = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'BR-INV-' . strtoupper(Str::random(4)),
            'name' => "Cabang {$suffix}",
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $warehouseId = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'warehouse_code' => 'WH-INV-' . strtoupper(Str::random(4)),
            'name' => "Gudang {$suffix}",
            'is_default' => true,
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

        DB::table('financial_accounts')->insert([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'account_code' => 'KAS-01',
            'account_name' => 'Kas Utama Toko',
            'account_type' => 'cash',
            'currency_code' => 'IDR',
            'current_balance' => 0,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(\App\Modules\Finance\Application\Services\GeneralLedgerService::class)
            ->ensureDefaultAccountMappings($tenantId);

        DB::table('accounting_periods')->insert([
            'tenant_id' => $tenantId,
            'period_name' => 'Periode ' . now()->format('M Y'),
            'start_date' => now()->startOfMonth()->toDateString(),
            'end_date' => now()->endOfMonth()->toDateString(),
            'status' => 'open',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (['pos.cashier_checkout', 'omnichannel.order_queue'] as $fk) {
            $fid = DB::table('features')->where('feature_key', $fk)->value('id');
            if ($fid) {
                DB::table('tenant_entitlement_overrides')->updateOrInsert(
                    ['tenant_id' => $tenantId, 'feature_id' => $fid, 'target_key' => $fk],
                    ['override_type' => 'feature_grant', 'reason' => 'MySQL Invoice Concurrency Test', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]
                );
            }
        }

        $cashMethodId = DB::table('payment_methods')->insertGetId([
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

        $unitId = DB::table('units')->insertGetId([
            'tenant_id' => $tenantId,
            'unit_name' => 'Pcs',
            'unit_symbol' => 'Pcs',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $categoryId = DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => "Kategori {$suffix}",
            'slug' => 'kat-inv-' . strtolower(Str::random(6)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $productId = DB::table('products')->insertGetId([
            'tenant_id' => $tenantId,
            'product_category_id' => $categoryId,
            'product_code' => 'PRD-' . strtoupper(Str::random(6)),
            'product_name' => "Produk Uji {$suffix}",
            'slug' => 'prd-inv-' . strtolower(Str::random(8)),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $variantId = DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenantId,
            'product_id' => $productId,
            'sku' => 'SKU-INV-' . strtoupper(Str::random(6)),
            'variant_name' => 'Regular',
            'base_unit_id' => $unitId,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $priceListId = DB::table('price_lists')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => 'PL-' . strtoupper(Str::random(5)),
            'name' => 'Default',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('price_list_items')->insert([
            'tenant_id' => $tenantId,
            'price_list_id' => $priceListId,
            'product_variant_id' => $variantId,
            'unit_id' => $unitId,
            'unit_price' => 15000,
            'min_quantity' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('inventory_balances')->insert([
            'tenant_id' => $tenantId,
            'warehouse_id' => $warehouseId,
            'product_variant_id' => $variantId,
            'on_hand_qty' => 50,
            'reserved_qty' => 0,
            'available_qty' => 50,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cashierIds = [];
        $tokens = [];
        foreach (['A', 'B'] as $label) {
            $uid = DB::table('users')->insertGetId([
                'name' => "Kasir {$label} {$suffix}",
                'email' => "kasir.{$label}.{$suffix}@salampos.test",
                'password' => bcrypt('password123'),
                'role' => 'cashier',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tenant_users')->insert([
                'tenant_id' => $tenantId,
                'user_id' => $uid,
                'membership_status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('user_branch_access')->insert([
                'tenant_id' => $tenantId,
                'user_id' => $uid,
                'branch_id' => $branchId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('user_warehouse_access')->insert([
                'tenant_id' => $tenantId,
                'user_id' => $uid,
                'warehouse_id' => $warehouseId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $cashierIds[] = $uid;
            $tokens[] = User::findOrFail($uid)->createToken("conc-{$label}")->plainTextToken;
        }

        return [
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'warehouse_id' => $warehouseId,
            'variant_id' => $variantId,
            'cash_method_id' => $cashMethodId,
            'cashier_ids' => $cashierIds,
            'tokens' => $tokens,
        ];
    }

    private function cleanupSeededTenant(int $tenantId): void
    {
        DB::table('personal_access_tokens')->where('tokenable_type', User::class)->whereIn(
            'tokenable_id',
            DB::table('tenant_users')->where('tenant_id', $tenantId)->pluck('user_id')
        )->delete();
        $tables = [
            'domain_outbox_events',
            'journal_entry_lines',
            'journal_entries',
            'account_mappings',
            'chart_of_accounts',
            'accounting_periods',
            'financial_transactions',
            'financial_accounts',
            'payment_allocations',
            'payments',
            'sale_items',
            'sales',
            'sale_number_sequences',
            'sales_order_items',
            'sales_orders',
            'sales_order_sequences',
            'inventory_reservations',
            'inventory_transaction_items',
            'inventory_transactions',
            'inventory_cost_balances',
            'inventory_balances',
            'price_list_items',
            'price_lists',
            'product_variants',
            'products',
            'product_categories',
            'units',
            'payment_methods',
            'tenant_capacity_usage',
            'tenant_settings',
            'tenant_entitlement_overrides',
            'branch_warehouse',
            'user_branch_access',
            'user_warehouse_access',
            'warehouses',
        ];
        foreach ($tables as $tbl) {
            if (\Illuminate\Support\Facades\Schema::hasTable($tbl)) {
                DB::table($tbl)->where('tenant_id', $tenantId)->delete();
            }
        }
        $userIds = DB::table('tenant_users')->where('tenant_id', $tenantId)->pluck('user_id');
        DB::table('tenant_users')->where('tenant_id', $tenantId)->delete();
        DB::table('users')->whereIn('id', $userIds)->delete();
        DB::table('branches')->where('tenant_id', $tenantId)->delete();
        DB::table('tenants')->where('id', $tenantId)->delete();
    }

    private function runParallelHttpWorkers(array $jobs): array
    {
        $tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'salampos_inv_conc_' . Str::random(8);
        mkdir($tmpDir, 0777, true);

        $workerScript = $tmpDir . DIRECTORY_SEPARATOR . 'worker.php';
        $goFile = $tmpDir . DIRECTORY_SEPARATOR . 'go.flag';

        $phpCode = <<<'PHP'
<?php
$basePath = $argv[1];
$uri = $argv[2];
$token = $argv[3];
$tenantId = $argv[4];
$branchId = $argv[5];
$payloadFile = $argv[6];
$readyFile = $argv[7];
$goFile = $argv[8];

require $basePath . '/vendor/autoload.php';
$app = require $basePath . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\DB::select('SELECT 1');

$payload = file_get_contents($payloadFile);
file_put_contents($readyFile, '1');

$deadline = microtime(true) + 15.0;
while (!file_exists($goFile) && microtime(true) < $deadline) {
    usleep(500);
}

$request = Illuminate\Http\Request::create(
    $uri,
    'POST',
    [],
    [],
    [],
    [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
        'HTTP_X_TENANT_ID' => $tenantId,
        'HTTP_X_BRANCH_ID' => $branchId,
        'REMOTE_ADDR' => '127.0.0.1',
    ],
    $payload
);

$response = $kernel->handle($request);
$status = $response->getStatusCode();
$content = $response->getContent();
$kernel->terminate($request, $response);

echo json_encode([
    'status' => $status,
    'body' => json_decode((string) $content, true),
]);
PHP;
        file_put_contents($workerScript, $phpCode);

        $procs = [];
        $pipesList = [];
        $readyFiles = [];
        $basePath = base_path();
        $phpBin = PHP_BINARY;

        foreach ($jobs as $idx => $job) {
            $payloadFile = $tmpDir . DIRECTORY_SEPARATOR . "payload_{$idx}.json";
            $readyFile = $tmpDir . DIRECTORY_SEPARATOR . "ready_{$idx}.flag";
            $readyFiles[] = $readyFile;
            file_put_contents($payloadFile, json_encode($job['payload'], JSON_THROW_ON_ERROR));

            $cmd = sprintf(
                '"%s" "%s" "%s" "%s" "%s" "%s" "%s" "%s" "%s" "%s"',
                $phpBin,
                $workerScript,
                $basePath,
                $job['uri'],
                $job['token'],
                (string) $job['tenant_id'],
                (string) $job['branch_id'],
                $payloadFile,
                $readyFile,
                $goFile
            );

            $procs[$idx] = proc_open($cmd, [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ], $pipesList[$idx], $basePath);
        }

        $waitDeadline = microtime(true) + 15.0;
        while (microtime(true) < $waitDeadline) {
            $allReady = true;
            foreach ($readyFiles as $rf) {
                if (!file_exists($rf)) {
                    $allReady = false;
                    break;
                }
            }
            if ($allReady) {
                break;
            }
            usleep(5000);
        }

        file_put_contents($goFile, 'GO');

        $results = [];
        foreach ($procs as $idx => $proc) {
            $out = stream_get_contents($pipesList[$idx][1]);
            $err = stream_get_contents($pipesList[$idx][2]);
            fclose($pipesList[$idx][0]);
            fclose($pipesList[$idx][1]);
            fclose($pipesList[$idx][2]);
            proc_close($proc);

            $decoded = json_decode((string) $out, true);
            $results[] = [
                'status' => $decoded['status'] ?? 0,
                'body' => $decoded['body'] ?? [],
                'stderr' => (string) $err,
                'raw' => (string) $out,
            ];
        }

        return $results;
    }

    public function test_mysql_concurrent_pos_checkout_and_order_confirm_generate_unique_sequences(): void
    {
        $this->assertEquals('mysql', DB::connection()->getDriverName(), 'Pengujian konkurensi ini wajib berjalan di MySQL.');

        $seed = $this->seedRealMysqlPosTenant(strtolower(Str::random(6)));
        $tenantId = $seed['tenant_id'];
        $branchId = $seed['branch_id'];
        $warehouseId = $seed['warehouse_id'];
        $variantId = $seed['variant_id'];
        $cashMethodId = $seed['cash_method_id'];

        try {
            // 1. Dua kasir checkout bersamaan pada cabang baru (inisialisasi sequence pertama hari ini)
            $posResults = $this->runParallelHttpWorkers([
                [
                    'uri' => '/api/v2/pos/checkout',
                    'token' => $seed['tokens'][0],
                    'tenant_id' => $tenantId,
                    'branch_id' => $branchId,
                    'payload' => [
                        'branch_id' => $branchId,
                        'warehouse_id' => $warehouseId,
                        'offline_sale_uuid' => (string) Str::uuid(),
                        'disable_rounding' => true,
                        'items' => [['product_variant_id' => $variantId, 'quantity' => 1]],
                        'payments' => [['payment_method_id' => $cashMethodId, 'tender_amount' => 15000]],
                    ],
                ],
                [
                    'uri' => '/api/v2/pos/checkout',
                    'token' => $seed['tokens'][1],
                    'tenant_id' => $tenantId,
                    'branch_id' => $branchId,
                    'payload' => [
                        'branch_id' => $branchId,
                        'warehouse_id' => $warehouseId,
                        'offline_sale_uuid' => (string) Str::uuid(),
                        'disable_rounding' => true,
                        'items' => [['product_variant_id' => $variantId, 'quantity' => 1]],
                        'payments' => [['payment_method_id' => $cashMethodId, 'tender_amount' => 15000]],
                    ],
                ],
            ]);

            $this->assertEquals(201, $posResults[0]['status'], $posResults[0]['raw']);
            $this->assertEquals(201, $posResults[1]['status'], $posResults[1]['raw']);

            $invA = $posResults[0]['body']['data']['invoice_number'] ?? null;
            $invB = $posResults[1]['body']['data']['invoice_number'] ?? null;
            $this->assertNotEmpty($invA);
            $this->assertNotEmpty($invB);
            $this->assertNotEquals($invA, $invB);

            // Pastikan hanya 1 baris sequence POS terbentuk (tidak ada duplikat NULL)
            $posSeqCount = DB::table('sale_number_sequences')
                ->where('tenant_id', $tenantId)
                ->where('branch_id', $branchId)
                ->where('prefix', 'INV')
                ->count();
            $this->assertEquals(1, $posSeqCount);
            $this->assertEquals(
                2,
                (int) DB::table('sale_number_sequences')
                    ->where('tenant_id', $tenantId)
                    ->where('branch_id', $branchId)
                    ->where('prefix', 'INV')
                    ->value('current_sequence')
            );

            // 2. Buat 2 order online lalu konfirmasi bersamaan
            $omniService = app(OmnichannelOrderService::class);
            $order1 = $omniService->createOnlineOrder([
                'tenant_id' => $tenantId,
                'warehouse_id' => $warehouseId,
                'customer_name' => 'Pembeli 1',
                'payment_method' => 'transfer',
                'items' => [['product_variant_id' => $variantId, 'quantity' => 1, 'unit_price' => 15000]],
            ]);
            $order2 = $omniService->createOnlineOrder([
                'tenant_id' => $tenantId,
                'warehouse_id' => $warehouseId,
                'customer_name' => 'Pembeli 2',
                'payment_method' => 'transfer',
                'items' => [['product_variant_id' => $variantId, 'quantity' => 1, 'unit_price' => 15000]],
            ]);

            $confirmResults = $this->runParallelHttpWorkers([
                [
                    'uri' => "/api/v2/omnichannel/orders/{$order1->id}/confirm",
                    'token' => $seed['tokens'][0],
                    'tenant_id' => $tenantId,
                    'branch_id' => $branchId,
                    'payload' => [
                        'branch_id' => $branchId,
                        'warehouse_id' => $warehouseId,
                        'payment_method_id' => $cashMethodId,
                    ],
                ],
                [
                    'uri' => "/api/v2/omnichannel/orders/{$order2->id}/confirm",
                    'token' => $seed['tokens'][1],
                    'tenant_id' => $tenantId,
                    'branch_id' => $branchId,
                    'payload' => [
                        'branch_id' => $branchId,
                        'warehouse_id' => $warehouseId,
                        'payment_method_id' => $cashMethodId,
                    ],
                ],
            ]);

            $this->assertEquals(200, $confirmResults[0]['status'], $confirmResults[0]['raw']);
            $this->assertEquals(200, $confirmResults[1]['status'], $confirmResults[1]['raw']);

            $onlA = $confirmResults[0]['body']['data']['sale']['invoice_number'] ?? null;
            $onlB = $confirmResults[1]['body']['data']['sale']['invoice_number'] ?? null;
            $this->assertNotEmpty($onlA);
            $this->assertNotEmpty($onlB);
            $this->assertNotEquals($onlA, $onlB);
            $this->assertStringStartsWith('INV-ONL-', $onlA);
            $this->assertStringStartsWith('INV-ONL-', $onlB);

            // 3. Rollback tidak merusak sequence
            try {
                DB::transaction(function () use ($tenantId, $branchId) {
                    app(PosSalesService::class)->generateNextInvoiceNumber($tenantId, $branchId, 'INV', 5);
                    throw new \RuntimeException('Simulated rollback');
                });
            } catch (\RuntimeException) {
                // expected
            }

            $seqAfterRollback = (int) DB::table('sale_number_sequences')
                ->where('tenant_id', $tenantId)
                ->where('branch_id', $branchId)
                ->where('prefix', 'INV')
                ->value('current_sequence');
            $this->assertEquals(2, $seqAfterRollback);
        } finally {
            $this->cleanupSeededTenant($tenantId);
        }
    }
}
