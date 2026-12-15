<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WarehouseDeleteTest extends TestCase
{
    use DatabaseTransactions;

    public function test_delete_warehouse_only_allowed_when_no_relations_and_not_default(): void
    {
        $suffix = substr((string) uniqid('', true), -6);

        $owner = User::factory()->create([
            'email' => "owner-whdel-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko WHDel {$suffix}",
            'slug' => "toko-whdel-{$suffix}",
            'business_code' => 'WHD-' . strtoupper($suffix),
            'owner_user_id' => $owner->id,
            'email' => "whdel-{$suffix}@example.test",
            'phone' => '0811111111',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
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

        $entPlanId = DB::table('subscription_plans')->where('code', 'ENTERPRISE')->value('id');
        if ($entPlanId) {
            DB::table('tenant_subscriptions')->insert([
                'tenant_id' => $tenantId,
                'subscription_plan_id' => $entPlanId,
                'start_date' => now(),
                'end_date' => now()->addYear(),
                'billing_cycle' => 'yearly',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $branchId = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'BR-001',
            'name' => 'Cabang Utama',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $defaultWhId = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'warehouse_code' => 'WH-DEF',
            'name' => 'Gudang Default',
            'warehouse_type' => 'sales',
            'is_default' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $linkedWhId = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => null,
            'warehouse_code' => 'WH-LNK',
            'name' => 'Gudang Terhubung',
            'warehouse_type' => 'storage',
            'is_default' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('branch_warehouse')->insert([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'warehouse_id' => $linkedWhId,
            'is_default' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $orphanWhId = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => null,
            'warehouse_code' => 'WH-ORP',
            'name' => 'Gudang Kosong Tanpa Relasi',
            'warehouse_type' => 'storage',
            'is_default' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 1. List warehouses memunculkan can_delete secara akurat
        $list = $this->actingAs($owner, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->getJson('/api/v2/inventory/warehouses')
            ->assertStatus(200)
            ->json('data');

        $byId = collect($list)->keyBy('id');
        $this->assertFalse((bool) $byId->get($defaultWhId)['can_delete']);
        $this->assertFalse((bool) $byId->get($linkedWhId)['can_delete']);
        $this->assertTrue((bool) $byId->get($orphanWhId)['can_delete']);

        // 2. Gudang default ditolak
        $this->actingAs($owner, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->deleteJson("/api/v2/inventory/warehouses/{$defaultWhId}")
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_DEFAULT_WAREHOUSE_PROTECTED');

        // 3. Gudang yang masih punya relasi ditolak
        $this->actingAs($owner, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->deleteJson("/api/v2/inventory/warehouses/{$linkedWhId}")
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_WAREHOUSE_HAS_RELATIONS');

        // 4. Gudang tanpa relasi berhasil dihapus
        $this->actingAs($owner, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->deleteJson("/api/v2/inventory/warehouses/{$orphanWhId}")
            ->assertStatus(200)
            ->assertJsonPath('data.deleted', true);

        $this->assertFalse(DB::table('warehouses')->where('id', $orphanWhId)->exists());
    }
}
