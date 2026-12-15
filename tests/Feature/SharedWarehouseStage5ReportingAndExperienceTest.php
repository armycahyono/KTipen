<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SharedWarehouseStage5ReportingAndExperienceTest extends TestCase
{
    use DatabaseTransactions;

    private function seedEnvironment(): array
    {
        $suffix = substr((string) uniqid('', true), -6);

        $owner = User::factory()->create([
            'email' => "owner-s5-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);
        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko S5 {$suffix}",
            'slug' => "toko-s5-{$suffix}",
            'business_code' => 'S5-' . strtoupper($suffix),
            'email' => "s5-{$suffix}@example.test",
            'phone' => '0811111111',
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

        // Branches A and B
        $branchA = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'S5A-' . strtoupper($suffix),
            'name' => 'Cabang A',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $branchB = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'S5B-' . strtoupper($suffix),
            'name' => 'Cabang B',
            'is_main_branch' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Shared warehouse (mapped to A and B) + Exclusive warehouse B
        $whShared = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => null,
            'warehouse_code' => 'WHS5-' . strtoupper($suffix),
            'name' => 'Gudang Bersama S5',
            'warehouse_type' => 'storage',
            'is_default' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $whOnlyB = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => null,
            'warehouse_code' => 'WHB5-' . strtoupper($suffix),
            'name' => 'Gudang Lokal B S5',
            'warehouse_type' => 'sales',
            'is_default' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('branch_warehouse')->insert([
            [
                'tenant_id' => $tenantId,
                'branch_id' => $branchA,
                'warehouse_id' => $whShared,
                'is_default' => true,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenantId,
                'branch_id' => $branchB,
                'warehouse_id' => $whShared,
                'is_default' => true,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenantId,
                'branch_id' => $branchB,
                'warehouse_id' => $whOnlyB,
                'is_default' => false,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        // Admin scoped to Branch A + whShared only
        $adminA = User::factory()->create([
            'email' => "admina-s5-{$suffix}@example.test",
            'role' => 'admin',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $adminA->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_branch_access')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $adminA->id,
            'branch_id' => $branchA,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_warehouse_access')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $adminA->id,
            'warehouse_id' => $whShared,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $paymentMethodId = DB::table('payment_methods')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => 'CASH',
            'name' => 'Tunai',
            'type' => 'cash',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $catId = DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => "Kategori S5 {$suffix}",
            'slug' => "kat-s5-{$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $prodId = DB::table('products')->insertGetId([
            'tenant_id' => $tenantId,
            'product_category_id' => $catId,
            'product_code' => "P-S5-{$suffix}",
            'product_name' => "Produk S5 {$suffix}",
            'slug' => "p-s5-{$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $variantId = DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenantId,
            'product_id' => $prodId,
            'variant_name' => 'Default',
            'sku' => "V-S5-{$suffix}",
            'base_unit_id' => 1,
            'is_default' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Seed stock: whShared = 30 @ 10000, whOnlyB = 10 @ 12000
        $this->actingAs($owner, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->postJson('/api/v2/inventory/adjust', [
                'warehouse_id' => $whShared,
                'product_variant_id' => $variantId,
                'direction' => 'in',
                'quantity' => 30,
                'unit_cost' => 10000,
                'notes' => 'Seed whShared S5',
            ])
            ->assertStatus(201);

        $this->actingAs($owner, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->postJson('/api/v2/inventory/adjust', [
                'warehouse_id' => $whOnlyB,
                'product_variant_id' => $variantId,
                'direction' => 'in',
                'quantity' => 10,
                'unit_cost' => 12000,
                'notes' => 'Seed whOnlyB S5',
            ])
            ->assertStatus(201);

        return compact(
            'tenantId',
            'owner',
            'adminA',
            'branchA',
            'branchB',
            'whShared',
            'whOnlyB',
            'paymentMethodId',
            'variantId'
        );
    }

    public function test_sales_and_return_reports_by_branch_and_warehouse(): void
    {
        $ctx = $this->seedEnvironment();

        // Branch A sells 2 from whShared; Branch B sells 3 from whOnlyB
        $saleA = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $ctx['branchA'],
                'warehouse_id' => $ctx['whShared'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 2, 'unit_price' => 20000]],
                'payments' => [['payment_method_id' => $ctx['paymentMethodId'], 'tender_amount' => 40000]],
            ])
            ->assertStatus(201)
            ->json('data');

        $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $ctx['branchB'],
                'warehouse_id' => $ctx['whOnlyB'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 3, 'unit_price' => 20000]],
                'payments' => [['payment_method_id' => $ctx['paymentMethodId'], 'tender_amount' => 60000]],
            ])
            ->assertStatus(201);

        // Return 1 unit on saleA
        $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/pos/returns', [
                'sale_id' => $saleA['id'],
                'refund_method' => 'cash',
                'reason' => 'Retur S5',
                'items' => [['sale_item_id' => $saleA['items'][0]['id'], 'quantity' => 1]],
            ])
            ->assertStatus(201);

        // Sales summary filtered by branchA -> 40000
        $repA = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/reporting/center?report=sales_summary&branch_id=' . $ctx['branchA'])
            ->assertStatus(200)
            ->json('data');
        $this->assertEquals(40000.0, (float) $repA['kpis'][1]['value']);

        // Independent warehouse filter on sales_summary (whOnlyB -> 60000)
        $repWhB = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/reporting/center?report=sales_summary&warehouse_id=' . $ctx['whOnlyB'])
            ->assertStatus(200)
            ->json('data');
        $this->assertEquals(60000.0, (float) $repWhB['kpis'][1]['value']);

        // Sales returns report shows branchA & whShared
        $retRep = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/reporting/center?report=sales_returns')
            ->assertStatus(200)
            ->json('data');
        $this->assertCount(1, $retRep['rows']);
        $this->assertSame('Cabang A', $retRep['rows'][0]['branch_name']);
        $this->assertSame('Gudang Bersama S5', $retRep['rows'][0]['warehouse_name']);
        $this->assertEquals(1.0, (float) $retRep['rows'][0]['total_qty']);
    }

    public function test_stock_consolidation_no_duplication_and_in_transit_transfer_reporting(): void
    {
        $ctx = $this->seedEnvironment();

        // Create transfer: 10 units whShared -> whOnlyB, approve, ship, partial receive 4 (leaving 6 in_transit)
        $trfId = (int) $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/inventory/transfers', [
                'source_warehouse_id' => $ctx['whShared'],
                'destination_warehouse_id' => $ctx['whOnlyB'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 10]],
            ])
            ->assertStatus(201)
            ->json('data.id');

        $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson("/api/v2/inventory/transfers/{$trfId}/approve")
            ->assertStatus(200);

        $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson("/api/v2/inventory/transfers/{$trfId}/ship")
            ->assertStatus(200);

        $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson("/api/v2/inventory/transfers/{$trfId}/receive", [
                'items' => [['product_variant_id' => $ctx['variantId'], 'received_qty' => 4]],
            ])
            ->assertStatus(200);

        // Now: whShared available = 30 - 10 = 20; whOnlyB available = 10 + 4 = 14; total unique available = 34; in_transit = 6
        $consol = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/reporting/center?report=inventory_consolidation')
            ->assertStatus(200)
            ->json('data');

        $this->assertEquals(34.0, (float) $consol['kpis'][0]['value']); // Total Unit Tersedia (Unik)
        $this->assertEquals(6.0, (float) $consol['kpis'][2]['value']);  // Total Unit In-Transit
        $this->assertEquals(60000.0, (float) $consol['kpis'][3]['value']); // Nilai In-Transit (6 * 10000)
        $this->assertEquals(1, (int) $consol['kpis'][4]['value']); // 1 Shared Warehouse

        // inventory_by_branch: whShared appears under Branch A and Branch B, but KPI unique total is STILL 34 (not 34+20=54!)
        $byBranch = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/reporting/center?report=inventory_by_branch')
            ->assertStatus(200)
            ->json('data');

        $this->assertCount(3, $byBranch['rows']); // Branch A->whShared, Branch B->whShared, Branch B->whOnlyB
        $this->assertEquals(34.0, (float) $byBranch['kpis'][0]['value']); // Unique consolidated qty

        // inventory_transfers report shows partial transfer accurately
        $trfReport = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/reporting/center?report=inventory_transfers')
            ->assertStatus(200)
            ->json('data');

        $this->assertCount(1, $trfReport['rows']);
        $row = $trfReport['rows'][0];
        $this->assertSame('partially_received', $row['status']);
        $this->assertEquals(10.0, (float) $row['requested_qty']);
        $this->assertEquals(10.0, (float) $row['shipped_qty']);
        $this->assertEquals(4.0, (float) $row['received_qty']);
        $this->assertEquals(6.0, (float) $row['in_transit_qty']);
    }

    public function test_report_authorization_tenant_isolation_and_experience_mode_non_restrictive(): void
    {
        $ctx = $this->seedEnvironment();

        // adminA (Branch A + whShared) can view inventory_consolidation for whShared, but NOT whOnlyB (403)
        $consolA = $this->actingAs($ctx['adminA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/reporting/center?report=inventory_consolidation')
            ->assertStatus(200)
            ->json('data');
        $this->assertCount(1, $consolA['rows']);
        $this->assertSame($ctx['whShared'], (int) $consolA['rows'][0]['warehouse_id']);

        $this->actingAs($ctx['adminA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/reporting/center?report=inventory_consolidation&warehouse_id=' . $ctx['whOnlyB'])
            ->assertStatus(403);

        // Tenant isolation: another tenant cannot access this tenant's warehouses or reports
        $otherOwner = User::factory()->create(['role' => 'owner', 'status' => 'active']);
        $otherTenantId = DB::table('tenants')->insertGetId([
            'name' => 'Other Tenant S5',
            'slug' => 'other-s5-' . uniqid(),
            'business_code' => 'OT5-' . strtoupper(substr(uniqid(), -5)),
            'email' => 'ot5-' . uniqid() . '@example.test',
            'phone' => '0822222222',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'owner_user_id' => $otherOwner->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $otherTenantId,
            'user_id' => $otherOwner->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($otherOwner, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $otherTenantId)
            ->getJson('/api/v2/reporting/center?report=inventory_consolidation&warehouse_id=' . $ctx['whShared'])
            ->assertStatus(403);

        // Experience Mode: switching to 'simple' does NOT alter branches, warehouses, access, or block APIs
        $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->putJson('/api/v2/experience/settings', [
                'experience_mode' => 'simple',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.experience.mode', 'simple');

        // Branches, warehouses, mappings, and user access remain intact
        $this->assertSame(2, DB::table('branches')->where('tenant_id', $ctx['tenantId'])->count());
        $this->assertSame(2, DB::table('warehouses')->where('tenant_id', $ctx['tenantId'])->count());
        $this->assertSame(3, DB::table('branch_warehouse')->where('tenant_id', $ctx['tenantId'])->count());
        $this->assertSame(1, DB::table('user_warehouse_access')->where('tenant_id', $ctx['tenantId'])->where('user_id', $ctx['adminA']->id)->count());

        // Advanced reports API remains accessible even when Experience Mode is 'simple'
        $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/reporting/center?report=inventory_consolidation')
            ->assertStatus(200);
    }
}
