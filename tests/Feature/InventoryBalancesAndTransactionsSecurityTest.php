<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InventoryBalancesAndTransactionsSecurityTest extends TestCase
{
    use DatabaseTransactions;

    private function seedEnvironment(): array
    {
        $suffix = substr((string) uniqid('', true), -6);

        $owner1 = User::factory()->create([
            'email' => "owner1-ibt-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);
        $tenant1Id = DB::table('tenants')->insertGetId([
            'name' => "Toko IBT Satu {$suffix}",
            'slug' => "toko-ibt-satu-{$suffix}",
            'business_code' => 'I1-' . strtoupper($suffix),
            'email' => "i1-{$suffix}@example.test",
            'phone' => '0811111111',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'owner_user_id' => $owner1->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $tenant1Id,
            'user_id' => $owner1->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branchA = DB::table('branches')->insertGetId([
            'tenant_id' => $tenant1Id,
            'branch_code' => 'IBA-' . strtoupper($suffix),
            'name' => 'Cabang A',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $branchB = DB::table('branches')->insertGetId([
            'tenant_id' => $tenant1Id,
            'branch_code' => 'IBB-' . strtoupper($suffix),
            'name' => 'Cabang B',
            'is_main_branch' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $whA = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenant1Id,
            'branch_id' => $branchA,
            'warehouse_code' => 'WHA-' . strtoupper($suffix),
            'name' => 'Gudang A',
            'warehouse_type' => 'sales',
            'is_default' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $whB = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenant1Id,
            'branch_id' => $branchB,
            'warehouse_code' => 'WHB-' . strtoupper($suffix),
            'name' => 'Gudang B',
            'warehouse_type' => 'sales',
            'is_default' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $whGlobal = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenant1Id,
            'branch_id' => null,
            'warehouse_code' => 'WHG-' . strtoupper($suffix),
            'name' => 'Gudang Global Null',
            'warehouse_type' => 'storage',
            'is_default' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Tenant 2
        $owner2 = User::factory()->create([
            'email' => "owner2-ibt-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);
        $tenant2Id = DB::table('tenants')->insertGetId([
            'name' => "Toko IBT Dua {$suffix}",
            'slug' => "toko-ibt-dua-{$suffix}",
            'business_code' => 'I2-' . strtoupper($suffix),
            'email' => "i2-{$suffix}@example.test",
            'phone' => '0822222222',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'owner_user_id' => $owner2->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $tenant2Id,
            'user_id' => $owner2->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $branch2 = DB::table('branches')->insertGetId([
            'tenant_id' => $tenant2Id,
            'branch_code' => 'IB2-' . strtoupper($suffix),
            'name' => 'Cabang T2',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $wh2 = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenant2Id,
            'branch_id' => $branch2,
            'warehouse_code' => 'WH2-' . strtoupper($suffix),
            'name' => 'Gudang T2',
            'warehouse_type' => 'sales',
            'is_default' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $userA = User::factory()->create([
            'email' => "usera-ibt-{$suffix}@example.test",
            'role' => 'admin',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $tenant1Id,
            'user_id' => $userA->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_branch_access')->insert([
            'tenant_id' => $tenant1Id,
            'user_id' => $userA->id,
            'branch_id' => $branchA,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('branch_warehouse')->insert([
            [
                'tenant_id' => $tenant1Id,
                'branch_id' => $branchA,
                'warehouse_id' => $whA,
                'is_default' => true,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenant1Id,
                'branch_id' => $branchB,
                'warehouse_id' => $whB,
                'is_default' => true,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        DB::table('user_warehouse_access')->insert([
            'tenant_id' => $tenant1Id,
            'user_id' => $userA->id,
            'warehouse_id' => $whA,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $userNoBranch = User::factory()->create([
            'email' => "usernobranch-ibt-{$suffix}@example.test",
            'role' => 'admin',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $tenant1Id,
            'user_id' => $userNoBranch->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $variantId = (int) DB::table('product_variants')
            ->where('tenant_id', 1)
            ->orderBy('id')
            ->value('id');
        $this->assertGreaterThan(0, $variantId);

        // Seed saldo & mutasi stok pada Gudang A, Gudang B, Gudang Global, dan Gudang Tenant 2
        DB::table('inventory_balances')->insert([
            [
                'tenant_id' => $tenant1Id,
                'warehouse_id' => $whA,
                'product_variant_id' => $variantId,
                'on_hand_qty' => 10,
                'reserved_qty' => 0,
                'available_qty' => 10,
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenant1Id,
                'warehouse_id' => $whB,
                'product_variant_id' => $variantId,
                'on_hand_qty' => 20,
                'reserved_qty' => 0,
                'available_qty' => 20,
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenant1Id,
                'warehouse_id' => $whGlobal,
                'product_variant_id' => $variantId,
                'on_hand_qty' => 30,
                'reserved_qty' => 0,
                'available_qty' => 30,
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenant2Id,
                'warehouse_id' => $wh2,
                'product_variant_id' => $variantId,
                'on_hand_qty' => 40,
                'reserved_qty' => 0,
                'available_qty' => 40,
                'updated_at' => now(),
            ],
        ]);

        DB::table('inventory_transactions')->insert([
            [
                'tenant_id' => $tenant1Id,
                'warehouse_id' => $whA,
                'transaction_number' => "TRX-A-{$suffix}",
                'transaction_type' => 'adjustment_in',
                'transaction_date' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenant1Id,
                'warehouse_id' => $whB,
                'transaction_number' => "TRX-B-{$suffix}",
                'transaction_type' => 'adjustment_in',
                'transaction_date' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenant1Id,
                'warehouse_id' => $whGlobal,
                'transaction_number' => "TRX-G-{$suffix}",
                'transaction_type' => 'adjustment_in',
                'transaction_date' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenant2Id,
                'warehouse_id' => $wh2,
                'transaction_number' => "TRX-T2-{$suffix}",
                'transaction_type' => 'adjustment_in',
                'transaction_date' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        return compact(
            'owner1',
            'userA',
            'userNoBranch',
            'tenant1Id',
            'branchA',
            'branchB',
            'whA',
            'whB',
            'whGlobal',
            'tenant2Id',
            'wh2'
        );
    }

    public function test_branch_a_user_only_sees_wh_a_balances_and_transactions_and_cannot_query_wh_b_or_global(): void
    {
        $ctx = $this->seedEnvironment();

        // 1. Tanpa warehouse_id -> hanya melihat Gudang A (tidak melihat Gudang B, Global, atau Tenant 2)
        $balRes = $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->getJson('/api/v2/inventory/balances')
            ->assertStatus(200);

        $balWhIds = collect($balRes->json('data.data'))->pluck('warehouse_id')->all();
        $this->assertSame([$ctx['whA']], $balWhIds);

        $trxRes = $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->getJson('/api/v2/inventory/transactions')
            ->assertStatus(200);

        $trxWhIds = collect($trxRes->json('data.data'))->pluck('warehouse_id')->all();
        $this->assertSame([$ctx['whA']], $trxWhIds);

        // 2. Request eksplisit warehouse_id Gudang B -> 403
        $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->getJson('/api/v2/inventory/balances?warehouse_id=' . $ctx['whB'])
            ->assertStatus(403);

        $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->getJson('/api/v2/inventory/transactions?warehouse_id=' . $ctx['whB'])
            ->assertStatus(403);

        // 3. Request eksplisit warehouse_id Gudang Global (branch_id = null) -> 403
        $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->getJson('/api/v2/inventory/balances?warehouse_id=' . $ctx['whGlobal'])
            ->assertStatus(403);

        $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->getJson('/api/v2/inventory/transactions?warehouse_id=' . $ctx['whGlobal'])
            ->assertStatus(403);

        // 4. Request eksplisit warehouse_id milik Tenant 2 -> 422
        $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->getJson('/api/v2/inventory/balances?warehouse_id=' . $ctx['wh2'])
            ->assertStatus(422);
    }

    public function test_owner_sees_all_tenant_warehouses_and_respects_x_branch_id_filter(): void
    {
        $ctx = $this->seedEnvironment();

        // Owner tanpa X-Branch-ID -> melihat konsolidasi semua gudang Tenant 1 (tidak melihat Tenant 2)
        $balOwner = $this->actingAs($ctx['owner1'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->getJson('/api/v2/inventory/balances')
            ->assertStatus(200);

        $ownerBalWhIds = collect($balOwner->json('data.data'))->pluck('warehouse_id')->all();
        $this->assertContains($ctx['whA'], $ownerBalWhIds);
        $this->assertContains($ctx['whB'], $ownerBalWhIds);
        $this->assertContains($ctx['whGlobal'], $ownerBalWhIds);
        $this->assertNotContains($ctx['wh2'], $ownerBalWhIds);

        // Owner dengan X-Branch-ID Cabang B -> hanya melihat Gudang Cabang B
        $balBranchB = $this->actingAs($ctx['owner1'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->withHeader('X-Branch-ID', (string) $ctx['branchB'])
            ->getJson('/api/v2/inventory/balances')
            ->assertStatus(200);

        $this->assertSame([$ctx['whB']], collect($balBranchB->json('data.data'))->pluck('warehouse_id')->all());

        $trxBranchB = $this->actingAs($ctx['owner1'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->withHeader('X-Branch-ID', (string) $ctx['branchB'])
            ->getJson('/api/v2/inventory/transactions')
            ->assertStatus(200);

        $this->assertSame([$ctx['whB']], collect($trxBranchB->json('data.data'))->pluck('warehouse_id')->all());
    }

    public function test_user_without_branch_access_receives_empty_paginated_result(): void
    {
        $ctx = $this->seedEnvironment();

        $balNone = $this->actingAs($ctx['userNoBranch'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->getJson('/api/v2/inventory/balances')
            ->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'data' => ['current_page', 'data', 'total', 'per_page'],
            ]);

        $this->assertSame([], $balNone->json('data.data'));
        $this->assertSame(0, $balNone->json('data.total'));

        $trxNone = $this->actingAs($ctx['userNoBranch'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->getJson('/api/v2/inventory/transactions')
            ->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'data' => ['current_page', 'data', 'total', 'per_page'],
            ]);

        $this->assertSame([], $trxNone->json('data.data'));
        $this->assertSame(0, $trxNone->json('data.total'));
    }
}
