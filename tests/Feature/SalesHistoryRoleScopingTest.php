<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Sales\Domain\Models\Sale;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SalesHistoryRoleScopingTest extends TestCase
{
    use DatabaseTransactions;

    public function test_sales_history_is_scoped_by_role_for_cashier_branch_admin_and_owner(): void
    {
        $sfx = substr((string) uniqid(), -6);

        $owner = User::factory()->create([
            'name' => 'Owner Toko',
            'email' => "owner-sh-{$sfx}@test.id",
            'role' => 'owner',
            'status' => 'active',
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko SH {$sfx}",
            'slug' => "toko-sh-{$sfx}",
            'business_code' => 'SH-' . strtoupper($sfx),
            'email' => "toko-sh-{$sfx}@test.id",
            'phone' => '081200000011',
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

        $planId = DB::table('subscription_plans')->where('code', 'BUSINESS')->value('id');
        if ($planId) {
            DB::table('tenant_subscriptions')->insert([
                'tenant_id' => $tenantId,
                'subscription_plan_id' => $planId,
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
            'name' => 'Cabang A',
            'branch_code' => "BRA-{$sfx}",
            'branch_type' => 'store',
            'status' => 'active',
            'is_main_branch' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branchBId = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Cabang B',
            'branch_code' => "BRB-{$sfx}",
            'branch_type' => 'store',
            'status' => 'active',
            'is_main_branch' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $warehouseAId = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchAId,
            'warehouse_code' => "WHA-{$sfx}",
            'name' => 'Gudang A',
            'warehouse_type' => 'sales',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $warehouseBId = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchBId,
            'warehouse_code' => "WHB-{$sfx}",
            'name' => 'Gudang B',
            'warehouse_type' => 'sales',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cashierA1 = User::factory()->create([
            'name' => 'Kasir Satu',
            'email' => "k1-{$sfx}@test.id",
            'role' => 'cashier',
            'status' => 'active',
        ]);
        $cashierA2 = User::factory()->create([
            'name' => 'Kasir Dua',
            'email' => "k2-{$sfx}@test.id",
            'role' => 'cashier',
            'status' => 'active',
        ]);
        $adminBranchA = User::factory()->create([
            'name' => 'Admin Cabang A',
            'email' => "adma-{$sfx}@test.id",
            'role' => 'admin',
            'status' => 'active',
        ]);

        foreach ([$cashierA1, $cashierA2, $adminBranchA] as $u) {
            DB::table('tenant_users')->insert([
                'tenant_id' => $tenantId,
                'user_id' => $u->id,
                'membership_status' => 'active',
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('user_branch_access')->insert([
                'tenant_id' => $tenantId,
                'user_id' => $u->id,
                'branch_id' => $branchAId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $saleK1 = Sale::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'branch_id' => $branchAId,
            'warehouse_id' => $warehouseAId,
            'user_id' => $cashierA1->id,
            'invoice_number' => "INV-K1-{$sfx}",
            'sale_date' => now(),
            'order_type' => 'pos',
            'subtotal' => 10000,
            'grand_total' => 10000,
            'paid_amount' => 10000,
            'payment_status' => 'paid',
            'status' => 'completed',
        ]);

        $saleK2 = Sale::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'branch_id' => $branchAId,
            'warehouse_id' => $warehouseAId,
            'user_id' => $cashierA2->id,
            'invoice_number' => "INV-K2-{$sfx}",
            'sale_date' => now(),
            'order_type' => 'pos',
            'subtotal' => 20000,
            'grand_total' => 20000,
            'paid_amount' => 20000,
            'payment_status' => 'paid',
            'status' => 'completed',
        ]);

        $saleBranchB = Sale::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'branch_id' => $branchBId,
            'warehouse_id' => $warehouseBId,
            'user_id' => $owner->id,
            'invoice_number' => "INV-BRB-{$sfx}",
            'sale_date' => now(),
            'order_type' => 'pos',
            'subtotal' => 30000,
            'grand_total' => 30000,
            'paid_amount' => 30000,
            'payment_status' => 'paid',
            'status' => 'completed',
        ]);

        // 1. Kasir 1 hanya melihat transaksi miliknya sendiri (meski mengirim cashier_id atau branch_id=all)
        $resK1 = $this->actingAs($cashierA1, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->withHeader('X-Branch-ID', (string) $branchAId)
            ->getJson("/api/v2/pos/history?branch_id=all&cashier_id={$cashierA2->id}")
            ->assertStatus(200)
            ->json('data');

        $this->assertCount(1, $resK1);
        $this->assertSame($saleK1->id, $resK1[0]['id']);
        $this->assertSame('Kasir Satu', $resK1[0]['cashier_name']);

        // 2. Admin Cabang A melihat semua kasir di Cabang A, tidak melihat Cabang B, dan bisa filter per kasir
        app('auth')->forgetGuards();
        $resAdminAll = $this->actingAs($adminBranchA, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->withHeader('X-Branch-ID', (string) $branchAId)
            ->getJson('/api/v2/pos/history?branch_id=all')
            ->assertStatus(200)
            ->json('data');

        $adminIds = array_column($resAdminAll, 'id');
        $this->assertContains($saleK1->id, $adminIds);
        $this->assertContains($saleK2->id, $adminIds);
        $this->assertNotContains($saleBranchB->id, $adminIds);

        $resAdminFiltered = $this->actingAs($adminBranchA, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->withHeader('X-Branch-ID', (string) $branchAId)
            ->getJson("/api/v2/pos/history?cashier_id={$cashierA2->id}")
            ->assertStatus(200)
            ->json('data');
        $this->assertCount(1, $resAdminFiltered);
        $this->assertSame($saleK2->id, $resAdminFiltered[0]['id']);

        // 3. Owner melihat semua transaksi lintas Cabang A dan Cabang B saat branch_id=all
        app('auth')->forgetGuards();
        $resOwnerAll = $this->actingAs($owner, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->getJson('/api/v2/pos/history?branch_id=all')
            ->assertStatus(200)
            ->json('data');

        $ownerSaleIds = array_column($resOwnerAll, 'id');
        $this->assertContains($saleK1->id, $ownerSaleIds);
        $this->assertContains($saleK2->id, $ownerSaleIds);
        $this->assertContains($saleBranchB->id, $ownerSaleIds);

        $branchBItem = collect($resOwnerAll)->firstWhere('id', $saleBranchB->id);
        $this->assertSame('Cabang B', $branchBItem['branch_name']);
        $this->assertSame('Owner Toko', $branchBItem['cashier_name']);
    }
}
