<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class StorefrontMysqlConcurrencyTest extends TestCase
{
    private function seedRealMysqlStorefront(string $suffix): array
    {
        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko Concurrency {$suffix}",
            'slug' => "toko-conc-{$suffix}",
            'email' => "conc-{$suffix}@salampos.test",
            'phone' => '081211119999',
            'business_code' => 'SLM-CNC-' . strtoupper(Str::random(5)),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branchId = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'BR-CNC-' . strtoupper(Str::random(4)),
            'name' => "Cabang {$suffix}",
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $warehouseId = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'warehouse_code' => 'WH-CNC-' . strtoupper(Str::random(4)),
            'name' => "Gudang {$suffix}",
            'is_default' => true,
            'status' => 'active',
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

        foreach (['omnichannel.online_store', 'store.templates'] as $fk) {
            $fid = DB::table('features')->where('feature_key', $fk)->value('id');
            if ($fid) {
                DB::table('tenant_entitlement_overrides')->updateOrInsert(
                    ['tenant_id' => $tenantId, 'feature_id' => $fid, 'target_key' => $fk],
                    ['override_type' => 'feature_grant', 'reason' => 'MySQL Concurrency Test', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]
                );
            }
        }

        DB::table('tenant_settings')->updateOrInsert(
            ['tenant_id' => $tenantId, 'setting_key' => 'omnichannel_settings'],
            ['setting_value' => json_encode([
                'default_branch_id' => $branchId,
                'default_warehouse_id' => $warehouseId,
                'pickup_in_store_enabled' => true,
                'delivery_enabled' => true,
                'min_order_amount' => 0,
                'reservation_ttl_minutes' => 30,
            ]), 'created_at' => now(), 'updated_at' => now()]
        );

        $slug = 'store-conc-' . strtolower(Str::random(8));
        DB::table('online_stores')->insert([
            'tenant_id' => $tenantId,
            'slug' => $slug,
            'name' => "Storefront {$suffix}",
            'template_key' => 'default',
            'template_version' => '1.0.0',
            'is_published' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $categoryId = DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => "Kategori {$suffix}",
            'slug' => 'kat-' . strtolower(Str::random(6)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $productId = DB::table('products')->insertGetId([
            'tenant_id' => $tenantId,
            'product_category_id' => $categoryId,
            'product_code' => 'PRD-' . strtoupper(Str::random(6)),
            'product_name' => "Produk Uji {$suffix}",
            'slug' => 'prd-' . strtolower(Str::random(8)),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $variantId = DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenantId,
            'product_id' => $productId,
            'base_unit_id' => $unitId,
            'sku' => 'SKU-' . strtoupper(Str::random(8)),
            'variant_name' => 'Default',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $priceListId = DB::table('price_lists')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Retail',
            'code' => 'RETAIL',
            'currency' => 'IDR',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('price_list_items')->insert([
            'tenant_id' => $tenantId,
            'price_list_id' => $priceListId,
            'product_variant_id' => $variantId,
            'unit_id' => $unitId,
            'min_quantity' => 1,
            'unit_price' => 25000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('inventory_balances')->insert([
            'tenant_id' => $tenantId,
            'warehouse_id' => $warehouseId,
            'product_variant_id' => $variantId,
            'on_hand_qty' => 100,
            'available_qty' => 100,
            'reserved_qty' => 0,
            'updated_at' => now(),
        ]);

        \Illuminate\Support\Facades\Cache::flush();

        return compact('tenantId', 'branchId', 'warehouseId', 'slug', 'variantId');
    }

    private function cleanupRealMysqlStorefront(int $tenantId): void
    {
        $orderIds = DB::table('sales_orders')->where('tenant_id', $tenantId)->pluck('id')->all();
        if (!empty($orderIds)) {
            DB::table('sales_order_items')->whereIn('sales_order_id', $orderIds)->delete();
        }
        DB::table('integration_outbox')->where('tenant_id', $tenantId)->delete();
        DB::table('inventory_reservations')->where('tenant_id', $tenantId)->delete();
        DB::table('inventory_transactions')->where('tenant_id', $tenantId)->delete();
        DB::table('inventory_balances')->where('tenant_id', $tenantId)->delete();
        DB::table('sales_orders')->where('tenant_id', $tenantId)->delete();
        DB::table('sales_order_sequences')->where('tenant_id', $tenantId)->delete();
        DB::table('online_stores')->where('tenant_id', $tenantId)->delete();
        DB::table('price_list_items')->where('tenant_id', $tenantId)->delete();
        DB::table('price_lists')->where('tenant_id', $tenantId)->delete();
        DB::table('product_variants')->where('tenant_id', $tenantId)->delete();
        DB::table('products')->where('tenant_id', $tenantId)->delete();
        DB::table('product_categories')->where('tenant_id', $tenantId)->delete();
        DB::table('units')->where('tenant_id', $tenantId)->delete();
        DB::table('tenant_capacity_usage')->where('tenant_id', $tenantId)->delete();
        DB::table('tenant_settings')->where('tenant_id', $tenantId)->delete();
        DB::table('tenant_entitlement_overrides')->where('tenant_id', $tenantId)->delete();
        DB::table('warehouses')->where('tenant_id', $tenantId)->delete();
        DB::table('branches')->where('tenant_id', $tenantId)->delete();
        DB::table('tenants')->where('id', $tenantId)->delete();
    }

    /**
     * Spawn two independent PHP processes (two independent MySQL/InnoDB connections)
     * that synchronize via a barrier file and execute POST /checkout simultaneously.
     *
     * @return array<int, array{status:int, body:array<string,mixed>, stderr:string}>
     */
    private function runConcurrentCheckoutPair(string $slug, array $payloadA, array $payloadB): array
    {
        $tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'salampos_conc_' . Str::random(8);
        mkdir($tmpDir, 0777, true);

        $workerScript = $tmpDir . DIRECTORY_SEPARATOR . 'worker.php';
        $goFile = $tmpDir . DIRECTORY_SEPARATOR . 'go.flag';

        $phpCode = <<<'PHP'
<?php
$basePath = $argv[1];
$slug = $argv[2];
$payloadFile = $argv[3];
$readyFile = $argv[4];
$goFile = $argv[5];

require $basePath . '/vendor/autoload.php';
$app = require $basePath . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);

// Boot application & establish independent MySQL connection before barrier
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\DB::select('SELECT 1');

$payload = file_get_contents($payloadFile);
file_put_contents($readyFile, '1');

$deadline = microtime(true) + 15.0;
while (!file_exists($goFile) && microtime(true) < $deadline) {
    usleep(500);
}

$request = Illuminate\Http\Request::create(
    "/api/v2/omnichannel/public/store/{$slug}/checkout",
    'POST',
    [],
    [],
    [],
    [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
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

        $payloadFileA = $tmpDir . DIRECTORY_SEPARATOR . 'payloadA.json';
        $payloadFileB = $tmpDir . DIRECTORY_SEPARATOR . 'payloadB.json';
        $readyFileA = $tmpDir . DIRECTORY_SEPARATOR . 'readyA.flag';
        $readyFileB = $tmpDir . DIRECTORY_SEPARATOR . 'readyB.flag';

        file_put_contents($payloadFileA, json_encode($payloadA, JSON_THROW_ON_ERROR));
        file_put_contents($payloadFileB, json_encode($payloadB, JSON_THROW_ON_ERROR));

        $phpBin = PHP_BINARY;
        $basePath = base_path();

        $cmdA = sprintf('"%s" "%s" "%s" "%s" "%s" "%s" "%s"', $phpBin, $workerScript, $basePath, $slug, $payloadFileA, $readyFileA, $goFile);
        $cmdB = sprintf('"%s" "%s" "%s" "%s" "%s" "%s" "%s"', $phpBin, $workerScript, $basePath, $slug, $payloadFileB, $readyFileB, $goFile);

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $procA = proc_open($cmdA, $descriptors, $pipesA, $basePath);
        $procB = proc_open($cmdB, $descriptors, $pipesB, $basePath);

        $waitDeadline = microtime(true) + 15.0;
        while ((!file_exists($readyFileA) || !file_exists($readyFileB)) && microtime(true) < $waitDeadline) {
            usleep(5000);
        }

        // Release both independent MySQL connections at the exact same instant
        file_put_contents($goFile, 'GO');

        $outA = stream_get_contents($pipesA[1]);
        $errA = stream_get_contents($pipesA[2]);
        fclose($pipesA[0]);
        fclose($pipesA[1]);
        fclose($pipesA[2]);
        proc_close($procA);

        $outB = stream_get_contents($pipesB[1]);
        $errB = stream_get_contents($pipesB[2]);
        fclose($pipesB[0]);
        fclose($pipesB[1]);
        fclose($pipesB[2]);
        proc_close($procB);

        foreach (glob($tmpDir . DIRECTORY_SEPARATOR . '*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($tmpDir);

        $decA = json_decode((string) $outA, true);
        $decB = json_decode((string) $outB, true);

        $this->assertIsArray($decA, "Worker A invalid output: {$outA} | stderr: {$errA}");
        $this->assertIsArray($decB, "Worker B invalid output: {$outB} | stderr: {$errB}");

        return [
            ['status' => (int) $decA['status'], 'body' => $decA['body'] ?? [], 'stderr' => (string) $errA],
            ['status' => (int) $decB['status'], 'body' => $decB['body'] ?? [], 'stderr' => (string) $errB],
        ];
    }

    public function test_mysql_innodb_concurrent_checkouts_across_independent_connections(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());

        $ctx = $this->seedRealMysqlStorefront(Str::random(6));
        $tenantId = $ctx['tenantId'];
        $slug = $ctx['slug'];
        $variantId = $ctx['variantId'];

        try {
            // 1. Dua checkout pertama ketika sequence tenant/tanggal belum tersedia (key berbeda)
            $this->assertSame(0, DB::table('sales_order_sequences')->where('tenant_id', $tenantId)->count());

            $basePayload = [
                'customer_name' => 'Pembeli Konkuren',
                'customer_phone' => '+6281234567890',
                'delivery_method' => 'pickup',
                'payment_method' => 'transfer',
                'items' => [
                    ['product_variant_id' => $variantId, 'quantity' => 1],
                ],
            ];

            $resFirst = $this->runConcurrentCheckoutPair(
                $slug,
                array_merge($basePayload, ['idempotency_key' => (string) Str::uuid()]),
                array_merge($basePayload, ['idempotency_key' => (string) Str::uuid()])
            );

            $statuses1 = [$resFirst[0]['status'], $resFirst[1]['status']];
            $this->assertSame([201, 201], $statuses1, json_encode($resFirst));

            $numA = $resFirst[0]['body']['data']['order']['order_number'] ?? null;
            $numB = $resFirst[1]['body']['data']['order']['order_number'] ?? null;
            $this->assertNotNull($numA);
            $this->assertNotNull($numB);
            $this->assertNotSame($numA, $numB);
            $this->assertSame(2, DB::table('sales_orders')->where('tenant_id', $tenantId)->count());
            $this->assertSame(2, (int) DB::table('sales_order_sequences')->where('tenant_id', $tenantId)->value('last_number'));
            $this->assertSame(2, DB::table('inventory_reservations')->where('tenant_id', $tenantId)->count());
            $this->assertSame(2, DB::table('integration_outbox')->where('tenant_id', $tenantId)->where('event_type', 'omnichannel.order.created')->count());

            // 2. Dua checkout bersamaan dengan idempotency key berbeda (sequence sudah tersedia)
            $resDiff = $this->runConcurrentCheckoutPair(
                $slug,
                array_merge($basePayload, ['idempotency_key' => (string) Str::uuid()]),
                array_merge($basePayload, ['idempotency_key' => (string) Str::uuid()])
            );
            $this->assertSame([201, 201], [$resDiff[0]['status'], $resDiff[1]['status']], json_encode($resDiff));
            $this->assertNotSame(
                $resDiff[0]['body']['data']['order']['order_number'],
                $resDiff[1]['body']['data']['order']['order_number']
            );
            $this->assertSame(4, DB::table('sales_orders')->where('tenant_id', $tenantId)->count());
            $this->assertSame(4, (int) DB::table('sales_order_sequences')->where('tenant_id', $tenantId)->value('last_number'));
            $this->assertSame(4, DB::table('inventory_reservations')->where('tenant_id', $tenantId)->count());
            $this->assertSame(4, DB::table('integration_outbox')->where('tenant_id', $tenantId)->where('event_type', 'omnichannel.order.created')->count());

            // 3. Dua checkout bersamaan dengan idempotency key SAMA dan payload SAMA
            $sameKey = (string) Str::uuid();
            $samePayload = array_merge($basePayload, ['idempotency_key' => $sameKey]);
            $resSame = $this->runConcurrentCheckoutPair($slug, $samePayload, $samePayload);

            $sameStatuses = [$resSame[0]['status'], $resSame[1]['status']];
            sort($sameStatuses);
            $this->assertSame([200, 201], $sameStatuses, json_encode($resSame));
            $this->assertSame(
                $resSame[0]['body']['data']['order']['id'],
                $resSame[1]['body']['data']['order']['id']
            );
            $this->assertSame(
                $resSame[0]['body']['data']['order']['order_number'],
                $resSame[1]['body']['data']['order']['order_number']
            );
            $this->assertSame(1, DB::table('sales_orders')->where('tenant_id', $tenantId)->where('idempotency_key', $sameKey)->count());
            $this->assertSame(5, DB::table('sales_orders')->where('tenant_id', $tenantId)->count());
            $this->assertSame(5, DB::table('inventory_reservations')->where('tenant_id', $tenantId)->count());
            $this->assertSame(5, DB::table('integration_outbox')->where('tenant_id', $tenantId)->where('event_type', 'omnichannel.order.created')->count());

            // 4. Dua checkout bersamaan dengan idempotency key SAMA tetapi payload BERBEDA
            $conflictKey = (string) Str::uuid();
            $payloadOne = array_merge($basePayload, [
                'idempotency_key' => $conflictKey,
                'items' => [['product_variant_id' => $variantId, 'quantity' => 1]],
            ]);
            $payloadTwo = array_merge($basePayload, [
                'idempotency_key' => $conflictKey,
                'items' => [['product_variant_id' => $variantId, 'quantity' => 2]],
            ]);
            $resConflict = $this->runConcurrentCheckoutPair($slug, $payloadOne, $payloadTwo);

            $conflictStatuses = [$resConflict[0]['status'], $resConflict[1]['status']];
            sort($conflictStatuses);
            $this->assertSame([201, 409], $conflictStatuses, json_encode($resConflict));

            $conflictResp = $resConflict[0]['status'] === 409 ? $resConflict[0]['body'] : $resConflict[1]['body'];
            $this->assertSame('ERR_IDEMPOTENCY_CONFLICT', $conflictResp['error_code'] ?? null);

            $this->assertSame(1, DB::table('sales_orders')->where('tenant_id', $tenantId)->where('idempotency_key', $conflictKey)->count());
            $this->assertSame(6, DB::table('sales_orders')->where('tenant_id', $tenantId)->count());
            $this->assertSame(6, DB::table('inventory_reservations')->where('tenant_id', $tenantId)->count());
            $this->assertSame(6, DB::table('integration_outbox')->where('tenant_id', $tenantId)->where('event_type', 'omnichannel.order.created')->count());
        } finally {
            $this->cleanupRealMysqlStorefront($tenantId);
        }
    }
}
