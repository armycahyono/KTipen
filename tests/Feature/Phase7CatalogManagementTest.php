<?php

namespace Tests\Feature;

use App\Modules\Catalog\Application\Services\ProductService;
use App\Modules\Catalog\Application\Services\UnitConversionService;
use App\Modules\SaaS\Application\Services\TenantProvisioningService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase7CatalogManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $platformDb = (string) config('database.connections.platform.database');
        $operationalDb = (string) config('database.connections.operational.database');

        $this->assertSame('ktipen_platform_test', $platformDb, 'Must only run on ktipen_platform_test.');
        $this->assertSame('ktipen_operational_test', $operationalDb, 'Must only run on ktipen_operational_test.');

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

    private function provisionTenant(string $suffix, array $limits = []): array
    {
        $service = app(TenantProvisioningService::class);
        $result = $service->registerAndProvision([
            'owner_name' => "Owner {$suffix}",
            'store_name' => "Toko {$suffix}",
            'email' => "owner.p7.{$suffix}@ktipen.test",
            'password' => 'SecretPass123!',
            'plan_code' => 'BUSINESS',
        ]);

        $result['token'] = $result['user']->createToken("owner-{$suffix}")->plainTextToken;
        $tenant = $result['tenant'];

        if (!empty($limits)) {
            $planId = DB::connection('platform')
                ->table('tenant_subscriptions')
                ->where('tenant_id', $tenant->id)
                ->value('subscription_plan_id');

            $customPlanId = DB::connection('platform')->table('subscription_plans')->insertGetId([
                'code' => 'CUSTOM_' . strtoupper($suffix) . '_' . rand(100, 999),
                'name' => 'Custom Plan ' . $suffix,
                'limits' => json_encode($limits),
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::connection('platform')
                ->table('tenant_subscriptions')
                ->where('tenant_id', $tenant->id)
                ->update(['subscription_plan_id' => $customPlanId ?: $planId]);
        }

        return $result;
    }

    private function authHeaders(string $token, int $tenantId, ?int $branchId = null): array
    {
        $headers = [
            'Authorization' => 'Bearer ' . $token,
            'X-Tenant-ID' => (string) $tenantId,
            'Accept' => 'application/json',
        ];
        if ($branchId !== null) {
            $headers['X-Branch-ID'] = (string) $branchId;
        }
        return $headers;
    }

    public function test_categories_units_products_variants_barcodes_and_conversions_full_lifecycle(): void
    {
        $t = $this->provisionTenant('core');
        $headers = $this->authHeaders($t['token'], (int) $t['tenant']->id, (int) $t['branch']->id);

        // 1. Categories: parent + child + sort_order
        $catParent = $this->withHeaders($headers)
            ->postJson('/api/v1/categories', [
                'name' => 'Minuman',
                'sort_order' => 1,
                'description' => 'Produk minuman segar',
            ])
            ->assertStatus(201)
            ->json('data');

        $catChild = $this->withHeaders($headers)
            ->postJson('/api/v1/categories', [
                'name' => 'Air Mineral',
                'parent_id' => $catParent['id'],
                'sort_order' => 2,
            ])
            ->assertStatus(201)
            ->json('data');

        // Reject circular parent
        $this->withHeaders($headers)
            ->putJson("/api/v1/categories/{$catParent['id']}", [
                'parent_id' => $catChild['id'],
            ])
            ->assertStatus(422);

        // Reject deleting parent with child
        $this->withHeaders($headers)
            ->deleteJson("/api/v1/categories/{$catParent['id']}")
            ->assertStatus(422);

        // 2. Units: CUP & KRT (BTL & BOX are already seeded by TenantProvisioningService)
        $unitBtl = $this->withHeaders($headers)
            ->postJson('/api/v1/units', [
                'symbol' => 'cup',
                'name' => 'Cup',
                'category' => 'quantity',
            ])
            ->assertStatus(201)
            ->json('data');
        $this->assertSame('CUP', $unitBtl['symbol']);

        $unitDus = $this->withHeaders($headers)
            ->postJson('/api/v1/units', [
                'symbol' => 'KRT',
                'name' => 'Karton',
                'category' => 'quantity',
            ])
            ->assertStatus(201)
            ->json('data');

        // Duplicate unit symbol rejected
        $this->withHeaders($headers)
            ->postJson('/api/v1/units', [
                'symbol' => 'CUP',
                'name' => 'Cup Duplikat',
            ])
            ->assertStatus(422);

        // 3. Create Goods product
        $goods = $this->withHeaders($headers)
            ->postJson('/api/v1/products', [
                'product_name' => 'Air Mineral 600ml',
                'product_code' => 'PRD-AM600',
                'category_id' => $catChild['id'],
                'base_unit_id' => $unitBtl['id'],
                'product_type' => 'goods',
                'sku' => 'SKU-AM600-BTL',
                'barcode' => '8991000100011',
                'selling_price' => 3000,
                'cost_price' => 2000,
                'min_stock_qty' => 10,
            ])
            ->assertStatus(201)
            ->json('data');

        $this->assertSame('goods', $goods['product_type']);
        $this->assertTrue((bool) $goods['track_inventory']);
        $defaultVariantId = (int) $goods['variants'][0]['id'];

        // Create Service product -> track_inventory MUST be false
        $serviceProd = $this->withHeaders($headers)
            ->postJson('/api/v1/products', [
                'product_name' => 'Jasa Antar Galon',
                'product_type' => 'service',
                'track_inventory' => true,
                'selling_price' => 5000,
            ])
            ->assertStatus(201)
            ->json('data');
        $this->assertSame('service', $serviceProd['product_type']);
        $this->assertFalse((bool) $serviceProd['track_inventory']);

        // Reject negative selling price
        $this->withHeaders($headers)
            ->postJson('/api/v1/products', [
                'product_name' => 'Produk Negatif',
                'selling_price' => -100,
            ])
            ->assertStatus(422);

        // 4. Unit Conversions: 1 DUS = 24 BTL with selling price 65000
        $conv = $this->withHeaders($headers)
            ->postJson("/api/v1/products/{$goods['id']}/unit-conversions", [
                'unit_id' => $unitDus['id'],
                'conversion_factor' => 24,
                'selling_price' => 65000,
            ])
            ->assertStatus(201)
            ->json('data');

        // Reject conversion_factor <= 0
        $this->withHeaders($headers)
            ->postJson("/api/v1/products/{$goods['id']}/unit-conversions", [
                'unit_id' => $unitDus['id'],
                'conversion_factor' => 0,
            ])
            ->assertStatus(422);

        // Reject duplicate unit conversion for same product
        $this->withHeaders($headers)
            ->postJson("/api/v1/products/{$goods['id']}/unit-conversions", [
                'unit_id' => $unitDus['id'],
                'conversion_factor' => 12,
            ])
            ->assertStatus(422);

        // Reject base unit as alternative unit
        $this->withHeaders($headers)
            ->postJson("/api/v1/products/{$goods['id']}/unit-conversions", [
                'unit_id' => $unitBtl['id'],
                'conversion_factor' => 1,
            ])
            ->assertStatus(422);

        // Verify decimal precision conversion service
        $convSvc = app(UnitConversionService::class);
        $this->assertSame('48.000000', $convSvc->convertToBaseUnit((int) $t['tenant']->id, $defaultVariantId, (int) $unitDus['id'], '2'));
        $this->assertSame('2.000000', $convSvc->convertFromBaseUnit((int) $t['tenant']->id, $defaultVariantId, (int) $unitDus['id'], '48'));

        // 5. Barcode bound to alternative unit (DUS)
        $this->withHeaders($headers)
            ->postJson("/api/v1/products/{$goods['id']}/barcodes", [
                'product_variant_id' => $defaultVariantId,
                'unit_id' => $unitDus['id'],
                'barcode' => '8991000100024',
            ])
            ->assertStatus(201);

        // Duplicate barcode in same tenant rejected
        $this->withHeaders($headers)
            ->postJson("/api/v1/products/{$goods['id']}/barcodes", [
                'product_variant_id' => $defaultVariantId,
                'barcode' => '8991000100024',
            ])
            ->assertStatus(422);

        // Lookup DUS barcode resolves conversion_factor=24 and selling_price=65000.0000
        $lookupDus = $this->withHeaders($headers)
            ->getJson('/api/v1/products/barcode/8991000100024')
            ->assertStatus(200)
            ->json('data');
        $this->assertSame('24.000000', $lookupDus['conversion_factor']);
        $this->assertSame('65000.0000', $lookupDus['selling_price']);
        $this->assertSame('KRT', $lookupDus['unit_symbol']);

        // 6. Variants: add Large variant & lookup its barcode
        $variantL = $this->withHeaders($headers)
            ->postJson("/api/v1/products/{$goods['id']}/variants", [
                'variant_name' => 'Botol 1.5L',
                'sku' => 'SKU-AM1500-BTL',
                'barcode' => '8991000150011',
                'selling_price' => 6000,
            ])
            ->assertStatus(201)
            ->json('data');

        $lookupVar = $this->withHeaders($headers)
            ->getJson('/api/v1/products/barcode/8991000150011')
            ->assertStatus(200)
            ->json('data');
        $this->assertSame((int) $variantL['id'], (int) $lookupVar['product_variant_id']);
        $this->assertSame('6000.0000', $lookupVar['selling_price']);

        // 7. Category & Unit deletion blocked while referenced by product
        $this->withHeaders($headers)
            ->deleteJson("/api/v1/categories/{$catChild['id']}")
            ->assertStatus(422);

        $this->withHeaders($headers)
            ->deleteJson("/api/v1/units/{$unitBtl['id']}")
            ->assertStatus(422);

        $this->withHeaders($headers)
            ->deleteJson("/api/v1/units/{$unitDus['id']}")
            ->assertStatus(422);

        // 8. Deactivating product hides it from barcode lookup
        $this->withHeaders($headers)
            ->patchJson("/api/v1/products/{$goods['id']}/status", ['is_active' => false])
            ->assertStatus(200);

        $this->withHeaders($headers)
            ->getJson('/api/v1/products/barcode/8991000100011')
            ->assertStatus(404);

        // 9. Product with historical reference cannot be deleted; unused product can be deleted
        $this->withHeaders($headers)
            ->deleteJson("/api/v1/products/{$serviceProd['id']}")
            ->assertStatus(200);

        $txId = DB::connection('operational')->table('inventory_transactions')->insertGetId([
            'tenant_id' => $t['tenant']->id,
            'warehouse_id' => $t['warehouse']->id,
            'transaction_number' => 'INV-TEST-001',
            'transaction_type' => 'opening_stock',
            'transaction_date' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::connection('operational')->table('inventory_transaction_items')->insert([
            'tenant_id' => $t['tenant']->id,
            'inventory_transaction_id' => $txId,
            'product_variant_id' => $defaultVariantId,
            'quantity_delta' => 10,
            'unit_cost' => 2000,
            'total_cost' => 20000,
            'balance_after' => 10,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withHeaders($headers)
            ->deleteJson("/api/v1/products/{$goods['id']}")
            ->assertStatus(422);
    }

    public function test_tenant_isolation_idor_and_granular_permissions(): void
    {
        $a = $this->provisionTenant('alpha');
        $b = $this->provisionTenant('beta');

        $headersA = $this->authHeaders($a['token'], (int) $a['tenant']->id, (int) $a['branch']->id);
        $headersB = $this->authHeaders($b['token'], (int) $b['tenant']->id, (int) $b['branch']->id);

        // Tenant B creates category, unit, and product with barcode
        $catB = $this->withHeaders($headersB)
            ->postJson('/api/v1/categories', ['name' => 'Kategori Beta'])
            ->assertStatus(201)
            ->json('data');

        $unitB = $this->withHeaders($headersB)
            ->postJson('/api/v1/units', ['symbol' => 'PAK', 'name' => 'Pak Beta'])
            ->assertStatus(201)
            ->json('data');

        $prodB = $this->withHeaders($headersB)
            ->postJson('/api/v1/products', [
                'product_name' => 'Produk Rahasia Beta',
                'category_id' => $catB['id'],
                'base_unit_id' => $unitB['id'],
                'sku' => 'BETA-SKU-01',
                'barcode' => '8998887776661',
                'selling_price' => 25000,
            ])
            ->assertStatus(201)
            ->json('data');

        auth()->forgetGuards();

        // Tenant A cannot read/update/delete Tenant B's product, category, or unit (IDOR)
        $this->withHeaders($headersA)->getJson("/api/v1/products/{$prodB['id']}")->assertStatus(404);
        $this->withHeaders($headersA)->putJson("/api/v1/products/{$prodB['id']}", ['product_name' => 'Hacked'])->assertStatus(404);
        $this->withHeaders($headersA)->deleteJson("/api/v1/products/{$prodB['id']}")->assertStatus(404);
        $this->withHeaders($headersA)->putJson("/api/v1/categories/{$catB['id']}", ['name' => 'Hacked'])->assertStatus(404);
        $this->withHeaders($headersA)->putJson("/api/v1/units/{$unitB['id']}", ['name' => 'Hacked'])->assertStatus(404);

        // Tenant A cannot lookup Tenant B's barcode
        $this->withHeaders($headersA)->getJson('/api/v1/products/barcode/8998887776661')->assertStatus(404);

        // Tenant A cannot create product referencing Tenant B's category_id or base_unit_id
        $this->withHeaders($headersA)
            ->postJson('/api/v1/products', [
                'product_name' => 'Cross Tenant Cat',
                'category_id' => $catB['id'],
                'selling_price' => 10000,
            ])
            ->assertStatus(422);

        $this->withHeaders($headersA)
            ->postJson('/api/v1/products', [
                'product_name' => 'Cross Tenant Unit',
                'base_unit_id' => $unitB['id'],
                'selling_price' => 10000,
            ])
            ->assertStatus(422);

        // Tenant A CAN use the exact same barcode (tenant-scoped uniqueness!)
        $this->withHeaders($headersA)
            ->postJson('/api/v1/products', [
                'product_name' => 'Produk Alpha Barcode Sama',
                'sku' => 'BETA-SKU-01',
                'barcode' => '8998887776661',
                'selling_price' => 15000,
            ])
            ->assertStatus(201);

        // Create Cashier employee in Tenant A
        $this->withHeaders($headersA)
            ->postJson('/api/v1/employees', [
                'name' => 'Kasir Alpha',
                'email' => 'kasir.p7.alpha@ktipen.test',
                'password' => 'KasirPass123!',
                'role' => 'cashier',
                'branch_ids' => [(int) $a['branch']->id],
                'warehouse_ids' => [(int) $a['warehouse']->id],
            ])
            ->assertStatus(201);

        auth()->forgetGuards();
        $cashierToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'kasir.p7.alpha@ktipen.test',
            'password' => 'KasirPass123!',
        ])->assertStatus(200)->json('data.token');

        $cashierHeaders = $this->authHeaders($cashierToken, (int) $a['tenant']->id, (int) $a['branch']->id);
        auth()->forgetGuards();

        // Cashier can view/search/lookup barcode
        $this->withHeaders($cashierHeaders)->getJson('/api/v1/products')->assertStatus(200);
        $this->withHeaders($cashierHeaders)->getJson('/api/v1/products/search?q=Alpha')->assertStatus(200);
        $this->withHeaders($cashierHeaders)->getJson('/api/v1/products/barcode/8998887776661')->assertStatus(200);
        $this->withHeaders($cashierHeaders)->getJson('/api/v1/categories')->assertStatus(200);
        $this->withHeaders($cashierHeaders)->getJson('/api/v1/units')->assertStatus(200);

        // Cashier is strictly DENIED (403) on all catalog write operations
        $this->withHeaders($cashierHeaders)->postJson('/api/v1/products', [
            'product_name' => 'Kasir Coba Tambah',
            'selling_price' => 5000,
        ])->assertStatus(403);

        $this->withHeaders($cashierHeaders)->postJson('/api/v1/categories', [
            'name' => 'Kasir Coba Kategori',
        ])->assertStatus(403);

        $this->withHeaders($cashierHeaders)->postJson('/api/v1/units', [
            'symbol' => 'KSR',
            'name' => 'Kasir Unit',
        ])->assertStatus(403);
    }

    public function test_product_capacity_enforcement_and_concurrent_lock(): void
    {
        $t = $this->provisionTenant('cap', ['max_products' => 2]);
        $tenantId = (int) $t['tenant']->id;
        $headers = $this->authHeaders($t['token'], $tenantId, (int) $t['branch']->id);

        // Create 1st product (used=1, limit=2)
        $p1 = $this->withHeaders($headers)
            ->postJson('/api/v1/products', [
                'product_name' => 'Produk Kapasitas 1',
                'selling_price' => 10000,
            ])
            ->assertStatus(201)
            ->json('data');

        // Race 2 parallel PHP child processes trying to create the 2nd product simultaneously
        $basePath = str_replace('\\', '\\\\', base_path());
        $workerScript = <<<PHP
require '{$basePath}/vendor/autoload.php';
\$app = require '{$basePath}/bootstrap/app.php';
\$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
config([
    'database.connections.platform.database' => 'ktipen_platform_test',
    'database.connections.operational.database' => 'ktipen_operational_test',
]);
\$svc = \$app->make(App\\Modules\\Catalog\\Application\\Services\\ProductService::class);
try {
    \$svc->create({$tenantId}, [
        'product_name' => 'Race Product ' . getmypid() . '-' . mt_rand(100, 999),
        'selling_price' => 12000,
    ]);
    echo 'CREATED';
} catch (Illuminate\\Validation\\ValidationException \$e) {
    echo 'CAPACITY_REJECTED';
} catch (Throwable \$e) {
    echo 'ERROR:' . \$e->getMessage();
}
PHP;

        $procs = [];
        $pipes = [];
        for ($i = 0; $i < 2; $i++) {
            $cmd = [PHP_BINARY, '-r', $workerScript];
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
            $stdout = trim((string) stream_get_contents($pipes[$i][1]));
            fclose($pipes[$i][1]);
            fclose($pipes[$i][2]);
            proc_close($proc);
            $outcomes[] = $stdout;
        }

        sort($outcomes);
        $this->assertSame(['CAPACITY_REJECTED', 'CREATED'], $outcomes);

        $activeCount = DB::connection('operational')
            ->table('products')
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->count();
        $this->assertSame(2, $activeCount);

        // Deactivating 1st product frees 1 slot -> creating 3rd product succeeds; reactivating 1st is then blocked
        $this->withHeaders($headers)
            ->patchJson("/api/v1/products/{$p1['id']}/status", ['is_active' => false])
            ->assertStatus(200);

        $this->withHeaders($headers)
            ->postJson('/api/v1/products', [
                'product_name' => 'Produk Kapasitas 3',
                'selling_price' => 15000,
            ])
            ->assertStatus(201);

        $this->withHeaders($headers)
            ->patchJson("/api/v1/products/{$p1['id']}/status", ['is_active' => true])
            ->assertStatus(422);
    }
}
