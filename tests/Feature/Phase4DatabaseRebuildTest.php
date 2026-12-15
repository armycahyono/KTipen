<?php

namespace Tests\Feature;

use App\Core\Authentication\PlatformPersonalAccessToken;
use App\Core\Tenancy\TenantContext;
use App\Models\User;
use App\Modules\Customer\Domain\Models\Customer;
use App\Modules\Platform\Domain\Models\PlatformUser;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Phase4DatabaseRebuildTest extends TestCase
{
    private static bool $migrated = false;

    protected function setUp(): void
    {
        parent::setUp();

        // Pengaman keras: pastikan pengujian HANYA menyentuh database testing KTipen
        $platformDb = config('database.connections.platform.database');
        $operationalDb = config('database.connections.operational.database');

        $this->assertSame('ktipen_platform_test', $platformDb);
        $this->assertSame('ktipen_operational_test', $operationalDb);

        if (!self::$migrated) {
            Artisan::call('migrate:fresh', [
                '--database' => 'platform',
                '--path' => 'database/migrations/platform',
                '--force' => true,
            ]);
            Artisan::call('migrate:fresh', [
                '--database' => 'operational',
                '--path' => 'database/migrations/operational',
                '--force' => true,
            ]);
            self::$migrated = true;
        }
    }

    public function test_platform_and_operational_connections_and_rollback_work_cleanly(): void
    {
        $this->assertSame('ktipen_platform_test', DB::connection('platform')->getDatabaseName());
        $this->assertSame('ktipen_operational_test', DB::connection('operational')->getDatabaseName());

        // Uji rollback dan re-migrate pada kedua database testing
        $exitRollbackPlat = Artisan::call('migrate:rollback', [
            '--database' => 'platform',
            '--path' => 'database/migrations/platform',
            '--step' => 1,
            '--force' => true,
        ]);
        $this->assertSame(0, $exitRollbackPlat);

        $exitUpPlat = Artisan::call('migrate', [
            '--database' => 'platform',
            '--path' => 'database/migrations/platform',
            '--force' => true,
        ]);
        $this->assertSame(0, $exitUpPlat);

        $exitRollbackOp = Artisan::call('migrate:rollback', [
            '--database' => 'operational',
            '--path' => 'database/migrations/operational',
            '--step' => 1,
            '--force' => true,
        ]);
        $this->assertSame(0, $exitRollbackOp);

        $exitUpOp = Artisan::call('migrate', [
            '--database' => 'operational',
            '--path' => 'database/migrations/operational',
            '--force' => true,
        ]);
        $this->assertSame(0, $exitUpOp);
    }

    public function test_foreign_key_and_unique_constraints_enforced(): void
    {
        $platform = DB::connection('platform');
        $operational = DB::connection('operational');

        // 1. FK Platform: tenant_subscriptions menolak tenant_id tidak valid
        $fkFailed = false;
        try {
            $platform->table('tenant_subscriptions')->insert([
                'tenant_id' => 999999,
                'subscription_plan_id' => 999999,
                'billing_cycle' => 'free',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException) {
            $fkFailed = true;
        }
        $this->assertTrue($fkFailed, 'FK constraint pada ktipen_platform_test harus menolak tenant_id tidak valid.');

        // 2. Unique constraint per tenant: SKU sama di tenant berbeda BOLEH, di tenant sama DITOLAK
        $p1 = $operational->table('products')->insertGetId([
            'tenant_id' => 101,
            'product_code' => 'PRD-001',
            'product_name' => 'Kopi Susu',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $p2 = $operational->table('products')->insertGetId([
            'tenant_id' => 102,
            'product_code' => 'PRD-001',
            'product_name' => 'Kopi Susu Tenant B',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $operational->table('product_variants')->insert([
            'tenant_id' => 101,
            'product_id' => $p1,
            'sku' => 'SKU-KOPI-01',
            'variant_name' => 'Regular',
            'selling_price' => 18000,
            'cost_price' => 10000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        // Tenant berbeda dengan SKU sama harus diizinkan
        $operational->table('product_variants')->insert([
            'tenant_id' => 102,
            'product_id' => $p2,
            'sku' => 'SKU-KOPI-01',
            'variant_name' => 'Regular',
            'selling_price' => 20000,
            'cost_price' => 11000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $dupFailed = false;
        try {
            $operational->table('product_variants')->insert([
                'tenant_id' => 101,
                'product_id' => $p1,
                'sku' => 'SKU-KOPI-01',
                'variant_name' => 'Duplikat',
                'selling_price' => 18000,
                'cost_price' => 10000,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException) {
            $dupFailed = true;
        }
        $this->assertTrue($dupFailed, 'Unique constraint SKU per tenant harus menolak duplikat dalam tenant yang sama.');
    }

    public function test_platform_and_operational_authentication_are_strictly_isolated(): void
    {
        $platformAdmin = PlatformUser::on('platform')->create([
            'name' => 'Admin Platform Test',
            'email' => 'admin.platform@ktipen.test',
            'password' => Hash::make('StrongPlatformPass123!'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);
        $platformToken = $platformAdmin->createToken('console')->plainTextToken;

        $opUser = User::on('operational')->create([
            'name' => 'Kasir Test',
            'email' => 'kasir.op@ktipen.test',
            'password' => Hash::make('StrongOpPass123!'),
            'role' => 'cashier',
            'status' => 'active',
        ]);
        $opToken = $opUser->createToken('pos')->plainTextToken;

        // Pastikan token tersimpan di database masing-masing secara terpisah
        $this->assertDatabaseHas('platform_personal_access_tokens', ['name' => 'console'], 'platform');
        $this->assertDatabaseHas('personal_access_tokens', ['name' => 'pos'], 'operational');
        $this->assertNotNull(PlatformPersonalAccessToken::findToken($platformToken));
        $this->assertNull(PlatformPersonalAccessToken::findToken($opToken));

        // Token operasional ditolak di endpoint platform_sanctum
        $this->withToken($opToken)
            ->getJson('/api/v1/platform/health')
            ->assertStatus(401);

        // Reset in-memory guard cache antar request dalam 1 proses PHPUnit
        auth()->forgetGuards();

        // Token platform ditolak di endpoint auth:sanctum operasional
        $this->withToken($platformToken)
            ->getJson('/api/v1/auth/me')
            ->assertStatus(401);
    }

    public function test_tenant_isolation_branch_warehouse_shared_warehouse_and_default_deny(): void
    {
        $op = DB::connection('operational');
        $tenantA = 201;
        $tenantB = 202;

        // Tenant Isolation via BelongsToTenant + TenantContext
        Customer::withoutGlobalScopes()->create([
            'tenant_id' => $tenantA,
            'customer_code' => 'CUST-A1',
            'name' => 'Pelanggan A',
        ]);
        Customer::withoutGlobalScopes()->create([
            'tenant_id' => $tenantB,
            'customer_code' => 'CUST-B1',
            'name' => 'Pelanggan B',
        ]);

        $ctx = app(TenantContext::class);
        $ctx->setTenant((object) ['id' => $tenantA]);
        $visible = Customer::query()->pluck('name')->all();
        $this->assertSame(['Pelanggan A'], $visible);
        $ctx->setTenant(null);

        // Shared warehouse: 1 gudang pusat melayani 2 cabang + default-deny akses kasir
        $branch1 = $op->table('branches')->insertGetId([
            'tenant_id' => $tenantA, 'code' => 'BR-01', 'name' => 'Cabang Utama', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $branch2 = $op->table('branches')->insertGetId([
            'tenant_id' => $tenantA, 'code' => 'BR-02', 'name' => 'Cabang Timur', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $sharedWh = $op->table('warehouses')->insertGetId([
            'tenant_id' => $tenantA, 'code' => 'WH-CENTRAL', 'name' => 'Gudang Pusat', 'type' => 'central', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $op->table('branch_warehouse')->insert([
            ['tenant_id' => $tenantA, 'branch_id' => $branch1, 'warehouse_id' => $sharedWh, 'is_default' => true, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
            ['tenant_id' => $tenantA, 'branch_id' => $branch2, 'warehouse_id' => $sharedWh, 'is_default' => true, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $cashier = User::on('operational')->create([
            'name' => 'Kasir Cabang 1',
            'email' => 'kasir.b1@ktipen.test',
            'password' => Hash::make('Pass123456!'),
            'role' => 'cashier',
            'status' => 'active',
        ]);
        $op->table('tenant_users')->insert([
            'tenant_id' => $tenantA, 'user_id' => $cashier->id, 'role' => 'cashier', 'membership_status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        // Default-deny sebelum penugasan
        $this->assertFalse($cashier->canAccessBranch($branch1, $tenantA));
        $this->assertFalse($cashier->canAccessWarehouse($sharedWh, $branch1, $tenantA));

        // Beri akses cabang 1 & shared warehouse
        $op->table('user_branch_access')->insert([
            'tenant_id' => $tenantA, 'user_id' => $cashier->id, 'branch_id' => $branch1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $op->table('user_warehouse_access')->insert([
            'tenant_id' => $tenantA, 'user_id' => $cashier->id, 'warehouse_id' => $sharedWh, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $freshCashier = User::on('operational')->findOrFail($cashier->id);
        $this->assertTrue($freshCashier->canAccessBranch($branch1, $tenantA));
        $this->assertFalse($freshCashier->canAccessBranch($branch2, $tenantA));
        $this->assertTrue($freshCashier->canAccessWarehouse($sharedWh, $branch1, $tenantA));
        $this->assertFalse($freshCashier->canAccessWarehouse($sharedWh, $branch2, $tenantA));
    }

    public function test_sales_transaction_inventory_ledger_moving_average_cost_and_tx_rollback(): void
    {
        $op = DB::connection('operational');
        $tenantId = 301;

        $user = User::on('operational')->create([
            'name' => 'Owner POS',
            'email' => 'owner.pos@ktipen.test',
            'password' => Hash::make('Pass123456!'),
            'role' => 'owner',
            'status' => 'active',
        ]);
        $branchId = $op->table('branches')->insertGetId([
            'tenant_id' => $tenantId, 'code' => 'BR-POS', 'name' => 'Toko Pusat', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $whId = $op->table('warehouses')->insertGetId([
            'tenant_id' => $tenantId, 'code' => 'WH-POS', 'name' => 'Gudang Toko', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $prodId = $op->table('products')->insertGetId([
            'tenant_id' => $tenantId, 'product_code' => 'PRD-MAC', 'product_name' => 'Gula Pasir 1kg', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $varId = $op->table('product_variants')->insertGetId([
            'tenant_id' => $tenantId, 'product_id' => $prodId, 'sku' => 'SKU-GULA-1KG', 'variant_name' => '1kg', 'selling_price' => 17000, 'cost_price' => 10000, 'created_at' => now(), 'updated_at' => now(),
        ]);

        // 1. Moving Average Cost: masuk 10 @ 10.000, lalu masuk 10 @ 14.000 => MAC = 12.000
        $qty1 = 10.0; $cost1 = 10000.0;
        $qty2 = 10.0; $cost2 = 14000.0;
        $newQty = $qty1 + $qty2;
        $newVal = ($qty1 * $cost1) + ($qty2 * $cost2);
        $mac = round($newVal / $newQty, 4);
        $this->assertSame(12000.0, $mac);

        $op->table('inventory_balances')->insert([
            'tenant_id' => $tenantId, 'warehouse_id' => $whId, 'product_variant_id' => $varId,
            'on_hand_qty' => $newQty, 'available_qty' => $newQty, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $op->table('inventory_cost_balances')->insert([
            'tenant_id' => $tenantId, 'warehouse_id' => $whId, 'product_variant_id' => $varId,
            'on_hand_qty' => $newQty, 'average_unit_cost' => $mac, 'total_inventory_value' => $newVal, 'last_unit_cost' => $cost2,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // 2. Transaksi Penjualan POS + Snapshot HPP + Potong Stok & Ledger secara atomik
        $pmId = $op->table('payment_methods')->insertGetId([
            'tenant_id' => $tenantId, 'code' => 'CASH', 'name' => 'Tunai', 'type' => 'cash', 'is_cash' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $shiftId = $op->table('cashier_shifts')->insertGetId([
            'tenant_id' => $tenantId, 'branch_id' => $branchId, 'user_id' => $user->id,
            'shift_number' => 'SHF-001', 'opening_cash' => 200000, 'expected_cash' => 200000, 'status' => 'open',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $saleId = $op->transaction(function () use ($op, $tenantId, $branchId, $whId, $shiftId, $user, $varId, $pmId, $mac) {
            $sid = $op->table('sales')->insertGetId([
                'tenant_id' => $tenantId, 'branch_id' => $branchId, 'warehouse_id' => $whId,
                'cashier_shift_id' => $shiftId, 'user_id' => $user->id,
                'invoice_number' => 'INV-301-0001', 'idempotency_key' => 'idemp-301-0001',
                'subtotal' => 34000, 'discount_amount' => 2000, 'grand_total' => 32000,
                'paid_amount' => 32000, 'change_amount' => 18000, 'payment_status' => 'paid', 'status' => 'completed',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $op->table('sale_items')->insert([
                'tenant_id' => $tenantId, 'sale_id' => $sid, 'product_variant_id' => $varId,
                'product_name_snapshot' => 'Gula Pasir 1kg', 'sku_snapshot' => 'SKU-GULA-1KG',
                'quantity' => 2, 'unit_price' => 17000, 'unit_cost_snapshot' => $mac,
                'discount_amount' => 0, 'subtotal' => 34000, 'total' => 34000,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $op->table('payments')->insert([
                'tenant_id' => $tenantId, 'sale_id' => $sid, 'payment_method_id' => $pmId,
                'amount' => 32000, 'tender_amount' => 50000, 'change_amount' => 18000, 'status' => 'completed',
                'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $itxId = $op->table('inventory_transactions')->insertGetId([
                'tenant_id' => $tenantId, 'warehouse_id' => $whId, 'transaction_number' => 'TRX-301-0001',
                'transaction_type' => 'sale', 'reference_type' => 'sales', 'reference_id' => $sid,
                'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $op->table('inventory_transaction_items')->insert([
                'tenant_id' => $tenantId, 'inventory_transaction_id' => $itxId, 'product_variant_id' => $varId,
                'quantity_delta' => -2, 'unit_cost' => $mac, 'total_cost' => -2 * $mac, 'balance_after' => 18,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $op->table('inventory_balances')
                ->where('tenant_id', $tenantId)->where('warehouse_id', $whId)->where('product_variant_id', $varId)
                ->update(['on_hand_qty' => 18, 'available_qty' => 18]);

            return $sid;
        });

        $this->assertDatabaseHas('sales', ['id' => $saleId, 'invoice_number' => 'INV-301-0001'], 'operational');
        $this->assertDatabaseHas('sale_items', ['sale_id' => $saleId, 'unit_cost_snapshot' => 12000.0], 'operational');
        $this->assertDatabaseHas('inventory_balances', ['tenant_id' => $tenantId, 'on_hand_qty' => 18.0], 'operational');

        // 3. Uji rollback transaksi: exception dalam DB::transaction membatalkan seluruh perubahan
        try {
            $op->transaction(function () use ($op, $tenantId, $branchId, $whId, $user) {
                $op->table('sales')->insert([
                    'tenant_id' => $tenantId, 'branch_id' => $branchId, 'warehouse_id' => $whId, 'user_id' => $user->id,
                    'invoice_number' => 'INV-ROLLBACK-001', 'subtotal' => 10000, 'grand_total' => 10000, 'paid_amount' => 10000,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                throw new \RuntimeException('Simulated failure');
            });
        } catch (\RuntimeException) {
            // expected
        }

        $this->assertDatabaseMissing('sales', ['invoice_number' => 'INV-ROLLBACK-001'], 'operational');
    }
}
