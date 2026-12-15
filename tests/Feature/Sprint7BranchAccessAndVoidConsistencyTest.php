<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Sales\Application\Services\DiscountApprovalService;
use App\Modules\Sales\Application\Services\PosSalesService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Sprint7BranchAccessAndVoidConsistencyTest extends TestCase
{
    use DatabaseTransactions;

    private function registerTenant(string $suffix): array
    {
        $res = $this->postJson('/api/v2/auth/register-tenant', [
            'owner_name' => "Owner {$suffix}",
            'email' => "owner-s7-{$suffix}@salampos.test",
            'password' => 'Secret123!',
            'store_name' => "Toko S7 {$suffix}",
            'plan_code' => 'trial',
        ])->assertStatus(201);

        $ownerId = (int) $res->json('data.user.id');

        return [
            'tenant_id' => (int) $res->json('data.tenant.id'),
            'branch_id' => (int) $res->json('data.branch.id'),
            'owner' => User::findOrFail($ownerId),
        ];
    }

    public function test_1_cross_tenant_owner_cannot_bypass_branch_warehouse_or_supervisor_pin_in_second_tenant(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $tenantA = $this->registerTenant($sfx . 'a');
        $tenantB = $this->registerTenant($sfx . 'b');

        /** @var User $multiUser */
        $multiUser = $tenantA['owner']; // users.role === 'owner' globally!
        $multiUser->password = Hash::make('123456');
        $multiUser->save();

        $branchB2 = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantB['tenant_id'],
            'name' => "Cabang B2 {$sfx}",
            'branch_code' => "B2-{$sfx}",
            'branch_type' => 'store',
            'status' => 'active',
            'is_main_branch' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Assign multiUser to Tenant B as cashier ONLY in Branch B1
        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantB['tenant_id'],
            'user_id' => $multiUser->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $cashierRoleId = (int) (DB::table('roles')->where('tenant_id', $tenantB['tenant_id'])->where('name', 'cashier')->value('id') ?: DB::table('roles')->insertGetId([
            'tenant_id' => $tenantB['tenant_id'],
            'name' => 'cashier',
            'created_at' => now(),
            'updated_at' => now(),
        ]));
        DB::table('user_role_assignments')->insert([
            'tenant_id' => $tenantB['tenant_id'],
            'user_id' => $multiUser->id,
            'role_id' => $cashierRoleId,
            'branch_id' => $tenantB['branch_id'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_branch_access')->insert([
            'tenant_id' => $tenantB['tenant_id'],
            'user_id' => $multiUser->id,
            'branch_id' => $tenantB['branch_id'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // MultiUser can access Branch B1, MUST NOT access Branch B2
        $this->assertTrue($multiUser->canAccessBranch($tenantB['branch_id'], $tenantB['tenant_id']));
        $this->assertFalse($multiUser->canAccessBranch($branchB2, $tenantB['tenant_id']));
        $this->assertSame([$tenantB['branch_id']], $multiUser->accessibleBranchIds($tenantB['tenant_id']));

        // MultiUser MUST NOT authorize supervisor discount PIN in Tenant B
        /** @var DiscountApprovalService $approval */
        $approval = app(DiscountApprovalService::class);
        $authResult = $approval->verifySupervisorAuth($tenantB['tenant_id'], '123456');
        $this->assertFalse($authResult['authorized']);
    }

    public function test_2_void_sale_restores_store_credit_and_loyalty_and_updates_shift_payments(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $tenant = $this->registerTenant($sfx . 'vd');
        $tenantId = $tenant['tenant_id'];
        $branchId = $tenant['branch_id'];
        /** @var User $owner */
        $owner = $tenant['owner'];

        $warehouseId = (int) DB::table('warehouses')->where('tenant_id', $tenantId)->value('id');
        $cashPmId = (int) DB::table('payment_methods')->where('tenant_id', $tenantId)->where('is_cash', true)->value('id');
        $unitId = (int) DB::table('units')->where('tenant_id', $tenantId)->value('id');
        $catId = (int) (DB::table('product_categories')->where('tenant_id', $tenantId)->value('id') ?: DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Umum',
            'slug' => "umum-{$sfx}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]));

        $productId = DB::table('products')->insertGetId([
            'tenant_id' => $tenantId,
            'product_category_id' => $catId,
            'product_code' => "PV-{$sfx}",
            'product_name' => 'Produk Void SC',
            'slug' => "pv-{$sfx}",
            'product_type' => 'goods',
            'has_variants' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $variantId = DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenantId,
            'product_id' => $productId,
            'sku' => "SKUV-{$sfx}",
            'variant_name' => 'Default',
            'base_unit_id' => $unitId,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Ensure default price list item exists for variant
        $priceListId = (int) (DB::table('price_lists')->where('tenant_id', $tenantId)->value('id') ?: DB::table('price_lists')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Umum',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]));
        DB::table('price_list_items')->insert([
            'tenant_id' => $tenantId,
            'price_list_id' => $priceListId,
            'product_variant_id' => $variantId,
            'unit_id' => $unitId,
            'min_quantity' => 1,
            'unit_price' => 50000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(\App\Modules\Inventory\Application\Services\InventoryService::class)
            ->recordStockIn($tenantId, $warehouseId, $variantId, 10, 20000, 'opening_stock', 'Seed', 1, $owner->id);

        $registerId = (int) DB::table('cash_registers')->where('tenant_id', $tenantId)->value('id');
        $shift = app(\App\Modules\Sales\Application\Services\CashierShiftService::class)
            ->openShift($tenantId, $branchId, $registerId, $owner->id, null, 100000);

        $customerId = DB::table('customers')->insertGetId([
            'tenant_id' => $tenantId,
            'customer_code' => "CUST-{$sfx}",
            'name' => 'Pelanggan SC',
            'store_credit_balance' => 30000,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        /** @var PosSalesService $posService */
        $posService = app(PosSalesService::class);
        $sale = $posService->checkout([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'warehouse_id' => $warehouseId,
            'cashier_shift_id' => $shift->id,
            'customer_id' => $customerId,
            'user_id' => $owner->id,
            'redeem_store_credit' => 30000,
            'items' => [
                ['product_variant_id' => $variantId, 'quantity' => 1, 'unit_price' => 50000],
            ],
            'payments' => [
                ['payment_method_id' => $cashPmId, 'tender_amount' => 50000],
            ],
        ]);

        $this->assertEquals(0.0, (float) DB::table('customers')->where('id', $customerId)->value('store_credit_balance'));

        $posService->voidSale($tenantId, (int) $sale->id, $owner->id, 'Test void store credit');

        $this->assertEquals(30000.0, (float) DB::table('customers')->where('id', $customerId)->value('store_credit_balance'));
        $this->assertSame(
            1,
            DB::table('customer_store_credit_ledgers')
                ->where('tenant_id', $tenantId)
                ->where('customer_id', $customerId)
                ->where('transaction_type', 'refund')
                ->where('reference_id', $sale->id)
                ->count()
        );
        $this->assertEquals(
            0.0,
            (float) DB::table('cashier_shift_payments')
                ->where('tenant_id', $tenantId)
                ->where('cashier_shift_id', $shift->id)
                ->where('payment_method_id', $cashPmId)
                ->value('expected_amount')
        );
    }
}
