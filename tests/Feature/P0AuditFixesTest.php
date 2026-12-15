<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use App\Modules\Finance\Application\Services\GeneralLedgerService;
use App\Modules\Finance\Application\Services\StandardCoaService;
use App\Modules\Sales\Application\Services\PosSalesService;
use App\Modules\Sales\Domain\Models\CashierShift;
use App\Modules\Sales\Domain\Models\Sale;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class P0AuditFixesTest extends TestCase
{
    use DatabaseTransactions;

    private function seedTenantFixture(string $suffix): array
    {
        $owner = User::factory()->create([
            'email' => "owner-p0-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko P0 {$suffix}",
            'slug' => "toko-p0-{$suffix}",
            'business_code' => 'P0-' . strtoupper($suffix),
            'email' => "toko-p0-{$suffix}@example.test",
            'phone' => '081200000000',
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

        $enterprisePlanId = DB::table('subscription_plans')->where('code', 'ENTERPRISE')->value('id');
        if ($enterprisePlanId) {
            DB::table('tenant_subscriptions')->insert([
                'tenant_id' => $tenantId,
                'subscription_plan_id' => $enterprisePlanId,
                'billing_cycle' => 'monthly',
                'status' => 'active',
                'start_date' => now()->subDay(),
                'end_date' => now()->addDays(29),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $branchAId = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => "Cabang A {$suffix}",
            'branch_code' => "BRA-{$suffix}",
            'branch_type' => 'store',
            'status' => 'active',
            'is_main_branch' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branchBId = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => "Cabang B {$suffix}",
            'branch_code' => "BRB-{$suffix}",
            'branch_type' => 'store',
            'status' => 'active',
            'is_main_branch' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $warehouseAId = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchAId,
            'name' => "Gudang A {$suffix}",
            'warehouse_code' => "GDA-{$suffix}",
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $warehouseBId = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchBId,
            'name' => "Gudang B {$suffix}",
            'warehouse_code' => "GDB-{$suffix}",
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('branch_warehouse')->insert([
            [
                'tenant_id' => $tenantId,
                'branch_id' => $branchAId,
                'warehouse_id' => $warehouseAId,
                'is_default' => true,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenantId,
                'branch_id' => $branchBId,
                'warehouse_id' => $warehouseBId,
                'is_default' => true,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $terminalAId = DB::table('pos_terminals')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchAId,
            'terminal_code' => "TERM-A-{$suffix}",
            'terminal_name' => "Terminal A {$suffix}",
            'device_identifier' => "DEV-A-{$suffix}",
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $registerAId = DB::table('cash_registers')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchAId,
            'code' => "REG-A-{$suffix}",
            'name' => "Laci A {$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $registerBId = DB::table('cash_registers')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchBId,
            'code' => "REG-B-{$suffix}",
            'name' => "Laci B {$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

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

        $qrisMethodId = DB::table('payment_methods')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => 'QRIS',
            'name' => 'QRIS',
            'type' => 'ewallet',
            'is_cash' => false,
            'is_active' => true,
            'sort_order' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $categoryId = DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Umum',
            'slug' => "umum-{$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $unitId = DB::table('units')->insertGetId([
            'tenant_id' => $tenantId,
            'unit_name' => 'Pieces',
            'unit_symbol' => 'PCS',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $product = Product::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'product_category_id' => $categoryId,
            'product_code' => "PRD-{$suffix}",
            'product_name' => "Produk Uji {$suffix}",
            'slug' => "produk-uji-{$suffix}",
            'product_type' => 'goods',
            'is_active' => true,
        ]);

        $variant = ProductVariant::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'product_id' => $product->id,
            'variant_name' => "Varian Uji {$suffix}",
            'sku' => "VAR-{$suffix}",
            'base_unit_id' => $unitId,
            'is_default' => true,
            'is_active' => true,
        ]);

        foreach ([$warehouseAId, $warehouseBId] as $whId) {
            DB::table('inventory_balances')->insert([
                'tenant_id' => $tenantId,
                'warehouse_id' => $whId,
                'product_variant_id' => $variant->id,
                'warehouse_location_id' => null,
                'on_hand_qty' => 100,
                'reserved_qty' => 0,
                'available_qty' => 100,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('inventory_cost_balances')->insert([
                'tenant_id' => $tenantId,
                'warehouse_id' => $whId,
                'product_variant_id' => $variant->id,
                'total_quantity' => 100,
                'total_value' => 500000,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        app(StandardCoaService::class)->setupStandardAccounts($tenantId, $branchAId);

        return [
            'tenant_id' => $tenantId,
            'owner' => $owner,
            'branch_a_id' => $branchAId,
            'branch_b_id' => $branchBId,
            'warehouse_a_id' => $warehouseAId,
            'warehouse_b_id' => $warehouseBId,
            'terminal_a_id' => $terminalAId,
            'terminal_a_code' => "TERM-A-{$suffix}",
            'register_a_id' => $registerAId,
            'register_b_id' => $registerBId,
            'cash_method_id' => $cashMethodId,
            'qris_method_id' => $qrisMethodId,
            'variant_id' => $variant->id,
        ];
    }

    private function createMember(int $tenantId, string $role, array $branchIds, string $suffix): User
    {
        $user = User::factory()->create([
            'email' => "user-{$role}-{$suffix}@example.test",
            'role' => $role,
            'status' => 'active',
        ]);

        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $user->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($branchIds as $bId) {
            DB::table('user_branch_access')->insert([
                'tenant_id' => $tenantId,
                'user_id' => $user->id,
                'branch_id' => $bId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $whIds = DB::table('branch_warehouse')
                ->where('tenant_id', $tenantId)
                ->where('branch_id', $bId)
                ->pluck('warehouse_id');
            foreach ($whIds as $whId) {
                DB::table('user_warehouse_access')->updateOrInsert(
                    ['tenant_id' => $tenantId, 'user_id' => $user->id, 'warehouse_id' => $whId],
                    ['created_at' => now(), 'updated_at' => now()]
                );
            }
        }

        return $user;
    }

    // =========================================================================
    // P0-01: HAK AKSES CABANG
    // =========================================================================

    public function test_p0_01_branch_access_enforcement(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $t1 = $this->seedTenantFixture($sfx . 'a');
        $t2 = $this->seedTenantFixture($sfx . 'b');

        $branchCId = DB::table('branches')->insertGetId([
            'tenant_id' => $t1['tenant_id'],
            'name' => 'Cabang C',
            'branch_code' => "BRC-{$sfx}",
            'branch_type' => 'store',
            'status' => 'active',
            'is_main_branch' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 1. Kasir Cabang A mencoba mengakses Cabang B -> 403
        $cashierA = $this->createMember($t1['tenant_id'], 'cashier', [$t1['branch_a_id']], $sfx . 'a');
        $this->actingAs($cashierA, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $t1['tenant_id'])
            ->withHeader('X-Branch-ID', (string) $t1['branch_b_id'])
            ->getJson('/api/v2/pos/history')
            ->assertStatus(403);

        // 2. Kasir dengan akses dua cabang (A & B) -> 200 di A & B, 403 di C
        $cashierAB = $this->createMember($t1['tenant_id'], 'cashier', [$t1['branch_a_id'], $t1['branch_b_id']], $sfx . 'ab');
        $this->actingAs($cashierAB, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $t1['tenant_id'])
            ->withHeader('X-Branch-ID', (string) $t1['branch_a_id'])
            ->getJson('/api/v2/pos/history')
            ->assertStatus(200);
        $this->actingAs($cashierAB, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $t1['tenant_id'])
            ->withHeader('X-Branch-ID', (string) $t1['branch_b_id'])
            ->getJson('/api/v2/pos/history')
            ->assertStatus(200);
        $this->actingAs($cashierAB, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $t1['tenant_id'])
            ->withHeader('X-Branch-ID', (string) $branchCId)
            ->getJson('/api/v2/pos/history')
            ->assertStatus(403);

        // 3. Owner mengakses seluruh cabang tenant-nya -> 200
        $this->actingAs($t1['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $t1['tenant_id'])
            ->withHeader('X-Branch-ID', (string) $branchCId)
            ->getJson('/api/v2/pos/history')
            ->assertStatus(200);

        // 4. Pengguna tenant 2 mencoba branch ID tenant 1 -> 403
        $this->actingAs($t2['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $t2['tenant_id'])
            ->withHeader('X-Branch-ID', (string) $t1['branch_a_id'])
            ->getJson('/api/v2/pos/history')
            ->assertStatus(403);
    }

    // =========================================================================
    // P0-02: SINKRONISASI OFFLINE
    // =========================================================================

    public function test_p0_02_offline_sync_hardening(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $t1 = $this->seedTenantFixture($sfx . 's1');
        $t2 = $this->seedTenantFixture($sfx . 's2');

        $sharedBatchUuid = (string) Str::uuid();
        $saleUuid1 = (string) Str::uuid();
        $saleUuid2 = (string) Str::uuid();

        $payload1 = [
            'batch_id' => $sharedBatchUuid,
            'device_id' => $t1['terminal_a_code'],
            'transactions' => [[
                'offline_sale_uuid' => $saleUuid1,
                'items' => [[
                    'product_variant_id' => $t1['variant_id'],
                    'quantity' => 1,
                    'unit_price' => 10100,
                ]],
                'payments' => [[
                    'payment_method_id' => $t1['cash_method_id'],
                    'tender_amount' => 10100,
                ]],
            ]],
        ];

        // 1. Batch normal
        $this->actingAs($t1['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $t1['tenant_id'])
            ->withHeader('X-Branch-ID', (string) $t1['branch_a_id'])
            ->postJson('/api/v2/pos/sync/batch', $payload1)
            ->assertStatus(200)
            ->assertJsonPath('data.processed_count', 1)
            ->assertJsonPath('data.failed_count', 0);

        $this->assertEquals(1, Sale::withoutGlobalScopes()->where('tenant_id', $t1['tenant_id'])->where('offline_sale_uuid', $saleUuid1)->count());

        // 2. Retry batch yang sama & batch berbeda dengan item_uuid sama -> tidak membuat transaksi ganda
        $this->actingAs($t1['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $t1['tenant_id'])
            ->withHeader('X-Branch-ID', (string) $t1['branch_a_id'])
            ->postJson('/api/v2/pos/sync/batch', $payload1)
            ->assertStatus(200)
            ->assertJsonPath('data.processed_count', 1);

        $payloadRetryNewBatch = $payload1;
        $payloadRetryNewBatch['batch_id'] = (string) Str::uuid();
        $this->actingAs($t1['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $t1['tenant_id'])
            ->withHeader('X-Branch-ID', (string) $t1['branch_a_id'])
            ->postJson('/api/v2/pos/sync/batch', $payloadRetryNewBatch)
            ->assertStatus(200)
            ->assertJsonPath('data.processed_count', 1);

        $this->assertEquals(1, Sale::withoutGlobalScopes()->where('tenant_id', $t1['tenant_id'])->where('offline_sale_uuid', $saleUuid1)->count());

        // 3. Batch UUID yang sama persis pada dua tenant berbeda -> keduanya sukses terisolasi
        $payload2 = [
            'batch_id' => $sharedBatchUuid,
            'device_id' => $t2['terminal_a_code'],
            'transactions' => [[
                'offline_sale_uuid' => $saleUuid2,
                'items' => [[
                    'product_variant_id' => $t2['variant_id'],
                    'quantity' => 1,
                    'unit_price' => 10100,
                ]],
                'payments' => [[
                    'payment_method_id' => $t2['cash_method_id'],
                    'tender_amount' => 10100,
                ]],
            ]],
        ];

        $this->actingAs($t2['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $t2['tenant_id'])
            ->withHeader('X-Branch-ID', (string) $t2['branch_a_id'])
            ->postJson('/api/v2/pos/sync/batch', $payload2)
            ->assertStatus(200)
            ->assertJsonPath('data.processed_count', 1);

        $this->assertEquals(1, DB::table('offline_sync_batches')->where('tenant_id', $t1['tenant_id'])->where('batch_uuid', $sharedBatchUuid)->count());
        $this->assertEquals(1, DB::table('offline_sync_batches')->where('tenant_id', $t2['tenant_id'])->where('batch_uuid', $sharedBatchUuid)->count());

        // 4. Pengguna dengan beberapa tenant tanpa X-Tenant-ID -> ditolak eksplisit (HTTP 400)
        DB::table('tenant_users')->insert([
            'tenant_id' => $t2['tenant_id'],
            'user_id' => $t1['owner']->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($t1['owner'], 'sanctum')
            ->withoutHeaders(['X-Tenant-ID', 'X-Branch-ID'])
            ->postJson('/api/v2/pos/sync/batch', $payload1)
            ->assertStatus(400)
            ->assertJsonPath('error_code', 'ERR_TENANT_EXPLICIT_REQUIRED');

        // 5. Terminal tidak sah -> 403
        $badTerminalPayload = $payload1;
        $badTerminalPayload['device_id'] = 'TERM-PALSU-999';
        $this->actingAs($t1['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $t1['tenant_id'])
            ->withHeader('X-Branch-ID', (string) $t1['branch_a_id'])
            ->postJson('/api/v2/pos/sync/batch', $badTerminalPayload)
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ERR_TERMINAL_NOT_REGISTERED');
    }

    // =========================================================================
    // P0-03: VALIDASI SHIFT KASIR
    // =========================================================================

    public function test_p0_03_cashier_shift_validation(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $t1 = $this->seedTenantFixture($sfx . 'sh');

        $cashier1 = $this->createMember($t1['tenant_id'], 'cashier', [$t1['branch_a_id']], $sfx . 'c1');
        $cashier2 = $this->createMember($t1['tenant_id'], 'cashier', [$t1['branch_a_id']], $sfx . 'c2');
        $supervisor = $this->createMember($t1['tenant_id'], 'supervisor', [$t1['branch_a_id']], $sfx . 'spv');

        $shiftC1 = CashierShift::withoutGlobalScopes()->create([
            'tenant_id' => $t1['tenant_id'],
            'branch_id' => $t1['branch_a_id'],
            'cash_register_id' => $t1['register_a_id'],
            'user_id' => $cashier1->id,
            'pos_terminal_id' => $t1['terminal_a_id'],
            'shift_number' => "SHF-A-{$sfx}",
            'opened_at' => now(),
            'opening_cash' => 100000,
            'expected_cash' => 100000,
            'status' => 'open',
        ]);

        $shiftBranchB = CashierShift::withoutGlobalScopes()->create([
            'tenant_id' => $t1['tenant_id'],
            'branch_id' => $t1['branch_b_id'],
            'cash_register_id' => $t1['register_b_id'],
            'user_id' => $cashier1->id,
            'shift_number' => "SHF-B-{$sfx}",
            'opened_at' => now(),
            'opening_cash' => 100000,
            'expected_cash' => 100000,
            'status' => 'open',
        ]);

        $shiftClosed = CashierShift::withoutGlobalScopes()->create([
            'tenant_id' => $t1['tenant_id'],
            'branch_id' => $t1['branch_a_id'],
            'cash_register_id' => $t1['register_a_id'],
            'user_id' => $cashier1->id,
            'shift_number' => "SHF-CL-{$sfx}",
            'opened_at' => now()->subHours(8),
            'closed_at' => now()->subHour(),
            'opening_cash' => 100000,
            'expected_cash' => 100000,
            'status' => 'closed',
        ]);

        $baseBody = fn (int $shiftId) => [
            'branch_id' => $t1['branch_a_id'],
            'warehouse_id' => $t1['warehouse_a_id'],
            'pos_terminal_id' => $t1['terminal_a_id'],
            'cashier_shift_id' => $shiftId,
            'items' => [[
                'product_variant_id' => $t1['variant_id'],
                'quantity' => 1,
                'unit_price' => 10100,
            ]],
            'payments' => [[
                'payment_method_id' => $t1['cash_method_id'],
                'tender_amount' => 10100,
            ]],
        ];

        // 1. Shift milik kasir sendiri -> 201
        $this->actingAs($cashier1, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $t1['tenant_id'])
            ->withHeader('X-Branch-ID', (string) $t1['branch_a_id'])
            ->postJson('/api/v2/pos/checkout', $baseBody($shiftC1->id))
            ->assertStatus(201);

        $stockBeforeFailed = (float) DB::table('inventory_balances')
            ->where('warehouse_id', $t1['warehouse_a_id'])
            ->where('product_variant_id', $t1['variant_id'])
            ->value('on_hand_qty');

        // 2. Shift kasir lain dipakai cashier2 -> 422, stok & kas tidak berubah
        $this->actingAs($cashier2, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $t1['tenant_id'])
            ->withHeader('X-Branch-ID', (string) $t1['branch_a_id'])
            ->postJson('/api/v2/pos/checkout', $baseBody($shiftC1->id))
            ->assertStatus(422);

        // 3. Shift dari cabang lain -> 422
        $this->actingAs($cashier1, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $t1['tenant_id'])
            ->withHeader('X-Branch-ID', (string) $t1['branch_a_id'])
            ->postJson('/api/v2/pos/checkout', $baseBody($shiftBranchB->id))
            ->assertStatus(422);

        // 4. Shift sudah ditutup -> 422
        $this->actingAs($cashier1, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $t1['tenant_id'])
            ->withHeader('X-Branch-ID', (string) $t1['branch_a_id'])
            ->postJson('/api/v2/pos/checkout', $baseBody($shiftClosed->id))
            ->assertStatus(422);

        $stockAfterFailed = (float) DB::table('inventory_balances')
            ->where('warehouse_id', $t1['warehouse_a_id'])
            ->where('product_variant_id', $t1['variant_id'])
            ->value('on_hand_qty');
        $this->assertEquals($stockBeforeFailed, $stockAfterFailed);

        // 5. Supervisor yang berwenang melakukan transaksi pada shift kasir lain -> 201
        $this->actingAs($supervisor, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $t1['tenant_id'])
            ->withHeader('X-Branch-ID', (string) $t1['branch_a_id'])
            ->postJson('/api/v2/pos/checkout', $baseBody($shiftC1->id))
            ->assertStatus(201);

        // 6. require_open_shift = true tanpa cashier_shift_id -> 422
        DB::table('tenant_settings')->updateOrInsert(
            ['tenant_id' => $t1['tenant_id'], 'setting_key' => 'store_shift_settings'],
            [
                'setting_value' => json_encode(['require_open_shift' => true]),
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
        $noShiftBody = $baseBody($shiftC1->id);
        unset($noShiftBody['cashier_shift_id']);
        $this->actingAs($cashier1, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $t1['tenant_id'])
            ->withHeader('X-Branch-ID', (string) $t1['branch_a_id'])
            ->postJson('/api/v2/pos/checkout', $noShiftBody)
            ->assertStatus(422);
    }

    // =========================================================================
    // P0-04: KONSISTENSI JURNAL PEMBULATAN
    // =========================================================================

    public function test_p0_04_rounding_journal_consistency(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $t1 = $this->seedTenantFixture($sfx . 'jr');
        $posService = app(PosSalesService::class);
        $glService = app(GeneralLedgerService::class);

        $cases = [
            'positive_cash' => ['rounding' => 400.0, 'method' => $t1['cash_method_id'], 'paid' => 10500.0, 'grand' => 10500.0],
            'negative_cash' => ['rounding' => -100.0, 'method' => $t1['cash_method_id'], 'paid' => 10000.0, 'grand' => 10000.0],
            'zero_cash' => ['rounding' => 0.0, 'method' => $t1['cash_method_id'], 'paid' => 10100.0, 'grand' => 10100.0],
            'positive_non_cash' => ['rounding' => 400.0, 'method' => $t1['qris_method_id'], 'paid' => 10500.0, 'grand' => 10500.0],
        ];

        foreach ($cases as $label => $cfg) {
            DB::table('tenant_settings')->updateOrInsert(
                ['tenant_id' => $t1['tenant_id'], 'setting_key' => 'store_tax_settings'],
                [
                    'setting_value' => json_encode([
                        'tax_enabled' => false,
                        'tax_rate' => 0,
                        'tax_inclusive' => false,
                        'rounding_mode' => $cfg['rounding'] == 0.0 ? 0 : 500,
                        'rounding_direction' => $cfg['rounding'] > 0 ? 'ceil' : 'nearest',
                    ]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );

            $sale = $posService->checkout([
                'tenant_id' => $t1['tenant_id'],
                'branch_id' => $t1['branch_a_id'],
                'warehouse_id' => $t1['warehouse_a_id'],
                'user_id' => $t1['owner']->id,
                'items' => [[
                    'product_variant_id' => $t1['variant_id'],
                    'quantity' => 1,
                    'unit_price' => 10100,
                ]],
                'payments' => [[
                    'payment_method_id' => $cfg['method'],
                    'tender_amount' => $cfg['paid'],
                ]],
            ]);

            $this->assertEquals($cfg['rounding'], (float) $sale->rounding_amount, "Rounding mismatch for {$label}");
            $this->assertEquals($cfg['grand'], (float) $sale->grand_total, "Grand total mismatch for {$label}");

            $journal = $glService->createSaleJournal($sale);
            $totalDebit = (float) $journal->lines->sum('debit');
            $totalCredit = (float) $journal->lines->sum('credit');

            $this->assertEqualsWithDelta($totalDebit, $totalCredit, 0.0001, "Journal unbalanced for {$label}");
        }
    }
}
