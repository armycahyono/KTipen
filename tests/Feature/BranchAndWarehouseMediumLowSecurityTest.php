<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BranchAndWarehouseMediumLowSecurityTest extends TestCase
{
    use DatabaseTransactions;

    private function seedEnvironment(): array
    {
        $suffix = substr((string) uniqid('', true), -6);

        $owner1 = User::factory()->create([
            'email' => "owner1-ml-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);
        $tenant1Id = DB::table('tenants')->insertGetId([
            'name' => "Toko ML Satu {$suffix}",
            'slug' => "toko-ml-satu-{$suffix}",
            'business_code' => 'M1-' . strtoupper($suffix),
            'email' => "m1-{$suffix}@example.test",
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
        $entPlanId = DB::table('subscription_plans')->where('code', 'ENTERPRISE')->value('id');
        if ($entPlanId) {
            DB::table('tenant_subscriptions')->insert([
                'tenant_id' => $tenant1Id,
                'subscription_plan_id' => $entPlanId,
                'start_date' => now(),
                'end_date' => now()->addYear(),
                'billing_cycle' => 'yearly',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $branchA = DB::table('branches')->insertGetId([
            'tenant_id' => $tenant1Id,
            'branch_code' => 'MLA-' . strtoupper($suffix),
            'name' => 'Cabang A',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $branchB = DB::table('branches')->insertGetId([
            'tenant_id' => $tenant1Id,
            'branch_code' => 'MLB-' . strtoupper($suffix),
            'name' => 'Cabang B',
            'is_main_branch' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $branchEmpty = DB::table('branches')->insertGetId([
            'tenant_id' => $tenant1Id,
            'branch_code' => 'MLE-' . strtoupper($suffix),
            'name' => 'Cabang Tanpa Gudang',
            'is_main_branch' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $whA = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenant1Id,
            'branch_id' => $branchA,
            'warehouse_code' => 'WHA-' . strtoupper($suffix),
            'name' => 'Gudang A1',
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
            'name' => 'Gudang B1',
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
            'name' => 'Gudang Pusat Lintas Cabang',
            'warehouse_type' => 'storage',
            'is_default' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Tenant 2
        $owner2 = User::factory()->create([
            'email' => "owner2-ml-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);
        $tenant2Id = DB::table('tenants')->insertGetId([
            'name' => "Toko ML Dua {$suffix}",
            'slug' => "toko-ml-dua-{$suffix}",
            'business_code' => 'M2-' . strtoupper($suffix),
            'email' => "m2-{$suffix}@example.test",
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
        if ($entPlanId) {
            DB::table('tenant_subscriptions')->insert([
                'tenant_id' => $tenant2Id,
                'subscription_plan_id' => $entPlanId,
                'start_date' => now(),
                'end_date' => now()->addYear(),
                'billing_cycle' => 'yearly',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $branch2 = DB::table('branches')->insertGetId([
            'tenant_id' => $tenant2Id,
            'branch_code' => 'ML2-' . strtoupper($suffix),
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
            'email' => "usera-ml-{$suffix}@example.test",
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
            'email' => "usernobranch-ml-{$suffix}@example.test",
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

        return compact(
            'suffix',
            'owner1',
            'userA',
            'userNoBranch',
            'tenant1Id',
            'branchA',
            'branchB',
            'branchEmpty',
            'whA',
            'whB',
            'whGlobal',
            'owner2',
            'tenant2Id',
            'branch2',
            'wh2'
        );
    }

    public function test_1_branch_without_active_warehouse_does_not_fallback_to_other_branch_warehouse(): void
    {
        $ctx = $this->seedEnvironment();

        $variantId = (int) DB::table('product_variants')
            ->where('tenant_id', 1)
            ->orderBy('id')
            ->value('id');

        // Owner mengakses Cabang Tanpa Gudang pada adjust (resolveTenantWarehouse) -> wajib 422, bukan fallback ke whA / whGlobal
        $this->actingAs($ctx['owner1'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->withHeader('X-Branch-ID', (string) $ctx['branchEmpty'])
            ->postJson('/api/v2/inventory/adjust', [
                'product_variant_id' => $variantId,
                'direction' => 'in',
                'quantity' => 1,
                'notes' => 'Test cabang tanpa gudang',
            ])
            ->assertStatus(422);
    }

    public function test_2_3_4_7_8_warehouses_listing_enforces_branch_and_tenant_scope(): void
    {
        $ctx = $this->seedEnvironment();

        // 2 & 3: User Cabang A hanya melihat Gudang A, tidak melihat Gudang B, Gudang Global (null), atau Tenant 2
        $resA = $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->getJson('/api/v2/inventory/warehouses')
            ->assertStatus(200);

        $idsA = collect($resA->json('data'))->pluck('id')->all();
        $this->assertSame([$ctx['whA']], $idsA);

        $variantId = (int) DB::table('product_variants')
            ->where('tenant_id', 1)
            ->orderBy('id')
            ->value('id');

        // User Cabang A tidak bisa memakai warehouse_id milik Gudang Global (branch_id = null)
        $this->actingAs($ctx['userA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->postJson('/api/v2/inventory/adjust', [
                'warehouse_id' => $ctx['whGlobal'],
                'product_variant_id' => $variantId,
                'direction' => 'in',
                'quantity' => 1,
            ])
            ->assertStatus(403);

        // 4: User tanpa akses cabang tidak melihat gudang apa pun
        $resNone = $this->actingAs($ctx['userNoBranch'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->getJson('/api/v2/inventory/warehouses')
            ->assertStatus(200);

        $this->assertSame([], $resNone->json('data'));

        // 7 & 8: Owner melihat semua gudang milik Tenant 1 (termasuk branch_id = null), dan tidak melihat Tenant 2
        $resOwner = $this->actingAs($ctx['owner1'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->getJson('/api/v2/inventory/warehouses')
            ->assertStatus(200);

        $idsOwner = collect($resOwner->json('data'))->pluck('id')->all();
        $this->assertContains($ctx['whA'], $idsOwner);
        $this->assertContains($ctx['whB'], $idsOwner);
        $this->assertContains($ctx['whGlobal'], $idsOwner);
        $this->assertNotContains($ctx['wh2'], $idsOwner);
    }

    public function test_5_and_6_default_warehouse_is_scoped_per_branch(): void
    {
        $ctx = $this->seedEnvironment();

        // 5. Buat gudang baru di Cabang A dengan is_default = true
        $newWhARes = $this->actingAs($ctx['owner1'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->postJson('/api/v2/inventory/warehouses', [
                'warehouse_code' => 'WHA2-' . strtoupper($ctx['suffix']),
                'name' => 'Gudang A2 Default Baru',
                'branch_id' => $ctx['branchA'],
                'warehouse_type' => 'sales',
                'is_default' => true,
                'status' => 'active',
            ])
            ->assertStatus(201);

        $newWhAId = (int) $newWhARes->json('data.id');

        // Gudang A lama (whA) harus jadi non-default, Gudang A baru default, dan Gudang B (whB) tetap default!
        $this->assertFalse((bool) DB::table('warehouses')->where('id', $ctx['whA'])->value('is_default'));
        $this->assertTrue((bool) DB::table('warehouses')->where('id', $newWhAId)->value('is_default'));
        $this->assertTrue((bool) DB::table('warehouses')->where('id', $ctx['whB'])->value('is_default'));

        // 6. Ubah kembali whA menjadi default Cabang A via PUT -> whB di Cabang B tetap tidak berubah!
        $this->actingAs($ctx['owner1'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenant1Id'])
            ->putJson("/api/v2/inventory/warehouses/{$ctx['whA']}", [
                'warehouse_code' => 'WHA-' . strtoupper($ctx['suffix']),
                'name' => 'Gudang A1',
                'branch_id' => $ctx['branchA'],
                'warehouse_type' => 'sales',
                'is_default' => true,
                'status' => 'active',
            ])
            ->assertStatus(200);

        $this->assertTrue((bool) DB::table('warehouses')->where('id', $ctx['whA'])->value('is_default'));
        $this->assertFalse((bool) DB::table('warehouses')->where('id', $newWhAId)->value('is_default'));
        $this->assertTrue((bool) DB::table('warehouses')->where('id', $ctx['whB'])->value('is_default'));
    }
}
