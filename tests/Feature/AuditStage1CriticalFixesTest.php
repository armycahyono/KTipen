<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Inventory\Application\Services\InventoryService;
use App\Modules\Inventory\Application\Services\StockOpnameService;
use App\Modules\Inventory\Domain\Models\InventoryBalance;
use App\Modules\Inventory\Domain\Models\InventoryCostBalance;
use App\Modules\Inventory\Domain\Models\InventoryReservation;
use App\Modules\Omnichannel\Application\Services\OmnichannelOrderService;
use App\Modules\Omnichannel\Domain\Models\SalesOrder;
use App\Modules\Sales\Application\Services\DiscountApprovalService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuditStage1CriticalFixesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_1_onboarding_blocks_deleted_pro_creates_branch_warehouse_and_does_not_activate_paid_for_free(): void
    {
        $sfx = substr(uniqid(), -6);

        // 1. Deleted PRO plan must be rejected (422)
        $this->postJson('/api/v2/auth/register-tenant', [
            'owner_name' => 'Owner Pro',
            'email' => "owner-pro-{$sfx}@salampos.test",
            'password' => 'Secret123!',
            'store_name' => "Toko Pro {$sfx}",
            'plan_code' => 'pro',
        ])->assertStatus(422);

        // 2. Requesting paid STARTER plan creates TRIAL + unpaid invoice (NOT active paid for free)
        $res = $this->postJson('/api/v2/auth/register-tenant', [
            'owner_name' => 'Owner Starter',
            'email' => "owner-starter-{$sfx}@salampos.test",
            'password' => 'Secret123!',
            'store_name' => "Toko Starter {$sfx}",
            'plan_code' => 'starter',
        ])->assertStatus(201);

        $tenantId = (int) $res->json('data.tenant.id');
        $branchId = (int) $res->json('data.branch.id');
        $ownerId = (int) $res->json('data.user.id');

        // branch_warehouse & user_warehouse_access must exist so POS checkout works immediately
        $this->assertTrue(
            DB::table('branch_warehouse')
                ->where('tenant_id', $tenantId)
                ->where('branch_id', $branchId)
                ->where('is_default', true)
                ->where('status', 'active')
                ->exists()
        );
        $this->assertTrue(
            DB::table('user_warehouse_access')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $ownerId)
                ->exists()
        );

        // Subscription must be TRIAL (not free active STARTER) and unpaid STARTER invoice must exist
        $this->assertSame('trial', $res->json('data.subscription.status'));
        $starterPlanId = (int) DB::table('subscription_plans')->where('code', 'STARTER')->value('id');
        $this->assertTrue(
            DB::table('saas_invoices')
                ->where('tenant_id', $tenantId)
                ->where('subscription_plan_id', $starterPlanId)
                ->where('status', 'unpaid')
                ->exists()
        );

        // 3. Last active branch_warehouse cannot be detached
        $bwId = (int) DB::table('branch_warehouse')->where('tenant_id', $tenantId)->where('branch_id', $branchId)->value('id');
        $owner = User::findOrFail($ownerId);
        Sanctum::actingAs($owner, ["tenant:{$tenantId}", "branch:{$branchId}", 'role:owner']);
        $this->withHeader('X-Tenant-ID', (string) $tenantId)
            ->deleteJson("/api/v2/inventory/branch-warehouses/{$bwId}")
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_LAST_BRANCH_WAREHOUSE');
    }

    public function test_2_cashier_blocked_from_reporting_bi_catalog_and_inventory_write_routes(): void
    {
        $sfx = substr(uniqid(), -6);
        $res = $this->postJson('/api/v2/auth/register-tenant', [
            'owner_name' => 'Owner RBAC',
            'email' => "owner-rbac-{$sfx}@salampos.test",
            'password' => 'Secret123!',
            'store_name' => "Toko RBAC {$sfx}",
            'plan_code' => 'trial',
        ])->assertStatus(201);

        $tenantId = (int) $res->json('data.tenant.id');
        $branchId = (int) $res->json('data.branch.id');

        $cashier = User::create([
            'name' => 'Kasir RBAC',
            'email' => "kasir-rbac-{$sfx}@salampos.test",
            'password' => Hash::make('Secret123!'),
            'role' => 'cashier',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $cashier->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_branch_access')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $cashier->id,
            'branch_id' => $branchId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($cashier, ["tenant:{$tenantId}", "branch:{$branchId}", 'role:cashier']);
        $headers = ['X-Tenant-ID' => (string) $tenantId];

        $this->withHeaders($headers)->getJson('/api/v2/reporting/dashboard')->assertStatus(403);
        $this->withHeaders($headers)->getJson('/api/v2/reporting/export/stream')->assertStatus(403);
        $this->withHeaders($headers)->postJson('/api/v2/catalog/products', [])->assertStatus(403);
        $this->withHeaders($headers)->postJson('/api/v2/catalog/branch-prices', [])->assertStatus(403);
        $this->withHeaders($headers)->postJson('/api/v2/inventory/adjust', [])->assertStatus(403);
        $this->withHeaders($headers)->postJson('/api/v2/inventory/warehouses', [])->assertStatus(403);
    }

    public function test_3_pos_discount_approval_enforced_on_server_and_single_use(): void
    {
        $sfx = substr(uniqid(), -6);
        $res = $this->postJson('/api/v2/auth/register-tenant', [
            'owner_name' => 'Owner Disc',
            'email' => "owner-disc-{$sfx}@salampos.test",
            'password' => 'Secret123!',
            'store_name' => "Toko Disc {$sfx}",
            'plan_code' => 'trial',
        ])->assertStatus(201);

        $tenantId = (int) $res->json('data.tenant.id');
        $branchId = (int) $res->json('data.branch.id');
        $ownerId = (int) $res->json('data.user.id');
        $warehouseId = (int) DB::table('warehouses')->where('tenant_id', $tenantId)->value('id');
        $paymentMethodId = (int) DB::table('payment_methods')->where('tenant_id', $tenantId)->where('is_active', true)->value('id');
        $unitId = (int) DB::table('units')->where('tenant_id', $tenantId)->value('id');

        // Create product + stock
        $catId = (int) (DB::table('product_categories')->where('tenant_id', $tenantId)->value('id') ?: DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Umum',
            'slug' => "umum-{$sfx}",
            'created_at' => now(),
            'updated_at' => now(),
        ]));
        $productId = DB::table('products')->insertGetId([
            'tenant_id' => $tenantId,
            'product_category_id' => $catId,
            'product_code' => "PRD-{$sfx}",
            'product_name' => 'Produk Diskon',
            'slug' => "prd-{$sfx}",
            'product_type' => 'goods',
            'has_variants' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $variantId = DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenantId,
            'product_id' => $productId,
            'sku' => "SKU-{$sfx}",
            'variant_name' => 'Default',
            'base_unit_id' => $unitId,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(InventoryService::class)->recordStockIn($tenantId, $warehouseId, $variantId, 20, 10000, 'opening_stock', 'Seed', 1, $ownerId);

        // Configure discount rule: max 10% for cashier
        $supervisorRoleId = (int) (DB::table('roles')->where('tenant_id', $tenantId)->where('name', 'supervisor')->value('id') ?: 1);
        DB::table('discount_approval_rules')->insert([
            'tenant_id' => $tenantId,
            'threshold_type' => 'percentage',
            'threshold_value' => 10,
            'approver_role_id' => $supervisorRoleId,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Cashier user
        $cashier = User::create([
            'name' => 'Kasir Disc',
            'email' => "kasir-disc-{$sfx}@salampos.test",
            'password' => Hash::make('Secret123!'),
            'role' => 'cashier',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $cashier->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_branch_access')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $cashier->id,
            'branch_id' => $branchId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_warehouse_access')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $cashier->id,
            'warehouse_id' => $warehouseId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($cashier, ["tenant:{$tenantId}", "branch:{$branchId}", 'role:cashier']);
        $headers = ['X-Tenant-ID' => (string) $tenantId];

        // 50% discount without approval_request_number -> 403 DISCOUNT_APPROVAL_REQUIRED
        $r1 = $this->withHeaders($headers)->postJson('/api/v2/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $warehouseId,
            'transaction_discount_percent' => 50,
            'items' => [['product_variant_id' => $variantId, 'quantity' => 1, 'unit_price' => 20000]],
            'payments' => [['payment_method_id' => $paymentMethodId, 'tender_amount' => 15000]],
        ]);
        $this->assertSame(403, $r1->status(), $r1->getContent());
        $r1->assertJsonPath('error_code', 'DISCOUNT_APPROVAL_REQUIRED');

        // Obtain supervisor approval
        $approval = app(DiscountApprovalService::class)->recordApprovalRequest(
            tenantId: $tenantId,
            branchId: $branchId,
            requestedBy: $cashier->id,
            actionRequested: 'manual_discount',
            thresholdAmount: 10000,
            reason: 'Test approval',
            status: 'approved',
            respondedBy: $ownerId
        );

        // Checkout with valid approval_request_number -> 201
        $r2 = $this->withHeaders($headers)->postJson('/api/v2/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $warehouseId,
            'transaction_discount_percent' => 50,
            'approval_request_number' => $approval->request_number,
            'items' => [['product_variant_id' => $variantId, 'quantity' => 1, 'unit_price' => 20000]],
            'payments' => [['payment_method_id' => $paymentMethodId, 'tender_amount' => 15000]],
        ]);
        $this->assertSame(201, $r2->status(), $r2->getContent());

        // Reusing the same approval_request_number must be rejected (403)
        $this->withHeaders($headers)->postJson('/api/v2/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $warehouseId,
            'transaction_discount_percent' => 50,
            'approval_request_number' => $approval->request_number,
            'items' => [['product_variant_id' => $variantId, 'quantity' => 1, 'unit_price' => 20000]],
            'payments' => [['payment_method_id' => $paymentMethodId, 'tender_amount' => 15000]],
        ])->assertStatus(403);
    }

    public function test_4_stock_opname_preserves_moving_average_cost_and_expired_reservation_releases_and_cancel_guard_blocks_confirmed(): void
    {
        $sfx = substr(uniqid(), -6);
        $res = $this->postJson('/api/v2/auth/register-tenant', [
            'owner_name' => 'Owner Opname',
            'email' => "owner-opn-{$sfx}@salampos.test",
            'password' => 'Secret123!',
            'store_name' => "Toko Opname {$sfx}",
            'plan_code' => 'trial',
        ])->assertStatus(201);

        $tenantId = (int) $res->json('data.tenant.id');
        $branchId = (int) $res->json('data.branch.id');
        $ownerId = (int) $res->json('data.user.id');
        $warehouseId = (int) DB::table('warehouses')->where('tenant_id', $tenantId)->value('id');
        $unitId = (int) DB::table('units')->where('tenant_id', $tenantId)->value('id');

        $catId = (int) (DB::table('product_categories')->where('tenant_id', $tenantId)->value('id') ?: DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Umum',
            'slug' => "umum-{$sfx}",
            'created_at' => now(),
            'updated_at' => now(),
        ]));
        $productId = DB::table('products')->insertGetId([
            'tenant_id' => $tenantId,
            'product_category_id' => $catId,
            'product_code' => "OPN-{$sfx}",
            'product_name' => 'Produk Opname',
            'slug' => "opn-{$sfx}",
            'product_type' => 'goods',
            'has_variants' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $variantId = DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenantId,
            'product_id' => $productId,
            'sku' => "OSKU-{$sfx}",
            'variant_name' => 'Default',
            'base_unit_id' => $unitId,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Seed 10 units @ Rp 15.000 MAC
        $invService = app(InventoryService::class);
        $invService->recordStockIn($tenantId, $warehouseId, $variantId, 10, 15000, 'opening_stock', 'Seed', 1, $ownerId);

        // 1. Stock Opname surplus (+2 units): MAC must stay 15000 (not diluted to 0!)
        $opnameService = app(StockOpnameService::class);
        $session = $opnameService->createSession($tenantId, $warehouseId, 'partial', null, null, $ownerId, [$variantId], false);
        $countItemId = (int) DB::table('stock_count_items')
            ->where('stock_count_id', $session->id)
            ->where('product_variant_id', $variantId)
            ->value('id');
        $opnameService->updateCountItems($tenantId, $session->id, [['item_id' => $countItemId, 'counted_qty' => 12]]);
        $opnameService->reconcileAndAdjust($tenantId, $session->id, $ownerId);

        $costBal = InventoryCostBalance::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('warehouse_id', $warehouseId)
            ->where('product_variant_id', $variantId)
            ->firstOrFail();
        $this->assertEquals(15000.0, (float) $costBal->moving_average_cost);

        // 2. Expired online reservation is released and pending order cancelled by scheduler command
        $channelId = (int) DB::table('sales_channels')->where('tenant_id', $tenantId)->value('id');
        $order = SalesOrder::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'sales_channel_id' => $channelId ?: null,
            'branch_id' => $branchId,
            'order_number' => "SO-EXP-{$sfx}",
            'customer_name' => 'Pembeli Online Expired',
            'order_date' => now()->subHour(),
            'subtotal' => 40000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'shipping_cost' => 0,
            'grand_total' => 40000,
            'status' => 'pending',
        ]);
        $reservation = $invService->reserveStock($tenantId, $warehouseId, $variantId, 2, 'omnichannel', $order->id, 1);
        DB::table('inventory_reservations')->where('id', $reservation->id)->update(['expires_at' => now()->subMinutes(5)]);

        $this->artisan('inventory:release-expired-reservations')->assertExitCode(0);

        $this->assertSame('cancelled', InventoryReservation::withoutGlobalScopes()->where('id', $reservation->id)->value('status'));
        $this->assertSame('cancelled', SalesOrder::withoutGlobalScopes()->where('id', $order->id)->value('status'));
        $balAfter = InventoryBalance::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('warehouse_id', $warehouseId)
            ->where('product_variant_id', $variantId)
            ->firstOrFail();
        $this->assertEquals(0.0, (float) $balAfter->reserved_qty);

        // 3. Omnichannel cancelOrder must reject already-confirmed order
        $confirmedOrder = SalesOrder::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'sales_channel_id' => $channelId ?: null,
            'branch_id' => $branchId,
            'order_number' => "SO-CNF-{$sfx}",
            'customer_name' => 'Pembeli Online Confirmed',
            'order_date' => now(),
            'subtotal' => 20000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'shipping_cost' => 0,
            'grand_total' => 20000,
            'status' => 'confirmed',
        ]);
        $this->expectException(\RuntimeException::class);
        app(OmnichannelOrderService::class)->cancelOrder($tenantId, $confirmedOrder->id);
    }
}
