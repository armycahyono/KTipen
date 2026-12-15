<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SharedWarehouseStage3AStockTransferWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    private function seedEnvironment(): array
    {
        $suffix = substr((string) uniqid('', true), -6);

        $owner = User::factory()->create([
            'email' => "owner-s3a-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);
        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko S3A {$suffix}",
            'slug' => "toko-s3a-{$suffix}",
            'business_code' => 'S3A-' . strtoupper($suffix),
            'email' => "s3a-{$suffix}@example.test",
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

        $branchA = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'S3AA-' . strtoupper($suffix),
            'name' => 'Cabang Pusat',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $branchB = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'S3AB-' . strtoupper($suffix),
            'name' => 'Cabang Timur',
            'is_main_branch' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Shared warehouse (Cabang A & B) + Exclusive warehouse B
        $whShared = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => null,
            'warehouse_code' => 'WHSS-' . strtoupper($suffix),
            'name' => 'Gudang Pusat Shared',
            'warehouse_type' => 'storage',
            'is_default' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $whDestB = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => null,
            'warehouse_code' => 'WHDB-' . strtoupper($suffix),
            'name' => 'Gudang Cabang Timur',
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
                'warehouse_id' => $whDestB,
                'is_default' => false,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        // User Source Only (Branch A + whShared)
        $userSource = User::factory()->create([
            'email' => "src-s3a-{$suffix}@example.test",
            'role' => 'admin',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $userSource->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_branch_access')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $userSource->id,
            'branch_id' => $branchA,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_warehouse_access')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $userSource->id,
            'warehouse_id' => $whShared,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // User Dest Only (Branch B + whDestB)
        $userDest = User::factory()->create([
            'email' => "dst-s3a-{$suffix}@example.test",
            'role' => 'admin',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $userDest->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_branch_access')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $userDest->id,
            'branch_id' => $branchB,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_warehouse_access')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $userDest->id,
            'warehouse_id' => $whDestB,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Cashier (has branch A + whShared, but role=cashier)
        $cashier = User::factory()->create([
            'email' => "cashier-s3a-{$suffix}@example.test",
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
            'branch_id' => $branchA,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_warehouse_access')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $cashier->id,
            'warehouse_id' => $whShared,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Product & Variant
        $catId = DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => "Kategori S3A {$suffix}",
            'slug' => "kat-s3a-{$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $prodId = DB::table('products')->insertGetId([
            'tenant_id' => $tenantId,
            'product_category_id' => $catId,
            'product_code' => "P-S3A-{$suffix}",
            'product_name' => "Produk S3A {$suffix}",
            'slug' => "p-s3a-{$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $variantId = DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenantId,
            'product_id' => $prodId,
            'variant_name' => 'Default',
            'sku' => "V-S3A-{$suffix}",
            'base_unit_id' => 1,
            'is_default' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Seed stock balances via adjust: whShared = 20 @ 10000, whDestB = 5 @ 16000
        $this->actingAs($owner, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->postJson('/api/v2/inventory/adjust', [
                'warehouse_id' => $whShared,
                'product_variant_id' => $variantId,
                'direction' => 'in',
                'quantity' => 20,
                'unit_cost' => 10000,
                'notes' => 'Seed source stock',
            ])
            ->assertStatus(201);

        $this->actingAs($owner, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->postJson('/api/v2/inventory/adjust', [
                'warehouse_id' => $whDestB,
                'product_variant_id' => $variantId,
                'direction' => 'in',
                'quantity' => 5,
                'unit_cost' => 16000,
                'notes' => 'Seed dest stock',
            ])
            ->assertStatus(201);

        return compact(
            'tenantId',
            'owner',
            'userSource',
            'userDest',
            'cashier',
            'branchA',
            'branchB',
            'whShared',
            'whDestB',
            'variantId'
        );
    }

    public function test_full_stock_transfer_workflow_draft_approve_ship_partial_receive_complete_and_mac(): void
    {
        $ctx = $this->seedEnvironment();

        // 1. Create Draft (does not mutate stock)
        $createRes = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/inventory/transfers', [
                'source_warehouse_id' => $ctx['whShared'],
                'destination_warehouse_id' => $ctx['whDestB'],
                'notes' => 'Transfer bertahap S3A',
                'items' => [
                    ['product_variant_id' => $ctx['variantId'], 'quantity' => 10],
                ],
            ])
            ->assertStatus(201)
            ->json('data');

        $transferId = (int) $createRes['id'];
        $this->assertSame('draft', $createRes['status']);
        $this->assertNull($createRes['shipped_at']);
        $this->assertNull($createRes['completed_at']);
        $this->assertSame($ctx['owner']->id, (int) $createRes['created_by_user_id']);
        $this->assertEquals(10, (float) $createRes['items'][0]['requested_qty']);
        $this->assertEquals(0, (float) $createRes['items'][0]['shipped_qty']);
        $this->assertEquals(0, (float) $createRes['items'][0]['received_qty']);

        $this->assertEquals(20, (float) DB::table('inventory_balances')
            ->where('warehouse_id', $ctx['whShared'])
            ->where('product_variant_id', $ctx['variantId'])
            ->value('on_hand_qty'));
        $this->assertEquals(5, (float) DB::table('inventory_balances')
            ->where('warehouse_id', $ctx['whDestB'])
            ->where('product_variant_id', $ctx['variantId'])
            ->value('on_hand_qty'));

        // 2. Approve (draft -> approved, does not mutate stock)
        $approveRes = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson("/api/v2/inventory/transfers/{$transferId}/approve")
            ->assertStatus(200)
            ->json('data');

        $this->assertSame('approved', $approveRes['status']);
        $this->assertSame($ctx['owner']->id, (int) $approveRes['approved_by_user_id']);
        $this->assertEquals(20, (float) DB::table('inventory_balances')
            ->where('warehouse_id', $ctx['whShared'])
            ->where('product_variant_id', $ctx['variantId'])
            ->value('on_hand_qty'));

        // Double approve rejected
        $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson("/api/v2/inventory/transfers/{$transferId}/approve")
            ->assertStatus(422);

        // 3. Ship (approved -> in_transit, deducts source stock once, dest unchanged)
        $shipRes = $this->actingAs($ctx['userSource'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson("/api/v2/inventory/transfers/{$transferId}/ship")
            ->assertStatus(200)
            ->json('data');

        $this->assertSame('in_transit', $shipRes['status']);
        $this->assertNotNull($shipRes['shipped_at']);
        $this->assertEquals(10, (float) $shipRes['items'][0]['shipped_qty']);
        $this->assertEquals(0, (float) $shipRes['items'][0]['received_qty']);
        $this->assertEquals(10000, (float) $shipRes['items'][0]['unit_cost']);

        // Source reduced from 20 -> 10, dest still 5
        $this->assertEquals(10, (float) DB::table('inventory_balances')
            ->where('warehouse_id', $ctx['whShared'])
            ->where('product_variant_id', $ctx['variantId'])
            ->value('on_hand_qty'));
        $this->assertEquals(5, (float) DB::table('inventory_balances')
            ->where('warehouse_id', $ctx['whDestB'])
            ->where('product_variant_id', $ctx['variantId'])
            ->value('on_hand_qty'));

        // Double ship rejected (cannot deduct source stock twice)
        $this->actingAs($ctx['userSource'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson("/api/v2/inventory/transfers/{$transferId}/ship")
            ->assertStatus(422);

        // Cannot cancel once in_transit
        $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson("/api/v2/inventory/transfers/{$transferId}/cancel")
            ->assertStatus(422);

        // 4. Partial Receive 4 units (in_transit -> partially_received)
        $rec1Res = $this->actingAs($ctx['userDest'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson("/api/v2/inventory/transfers/{$transferId}/receive", [
                'notes' => 'Penerimaan tahap 1',
                'items' => [
                    ['product_variant_id' => $ctx['variantId'], 'received_qty' => 4],
                ],
            ])
            ->assertStatus(200)
            ->json('data');

        $this->assertSame('partially_received', $rec1Res['status']);
        $this->assertNull($rec1Res['completed_at']);
        $this->assertEquals(4, (float) $rec1Res['items'][0]['received_qty']);

        // Dest increased 5 -> 9, MAC = (5*16000 + 4*10000) / 9 = 120000 / 9 = 13333.3333
        $destBalance1 = DB::table('inventory_balances')
            ->where('warehouse_id', $ctx['whDestB'])
            ->where('product_variant_id', $ctx['variantId'])
            ->first();
        $destCost1 = DB::table('inventory_cost_balances')
            ->where('warehouse_id', $ctx['whDestB'])
            ->where('product_variant_id', $ctx['variantId'])
            ->first();
        $this->assertEquals(9, (float) $destBalance1->on_hand_qty);
        $this->assertEqualsWithDelta(13333.3333, (float) $destCost1->moving_average_cost, 0.01);

        // Over-receiving (> remaining 6) rejected
        $this->actingAs($ctx['userDest'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson("/api/v2/inventory/transfers/{$transferId}/receive", [
                'items' => [
                    ['product_variant_id' => $ctx['variantId'], 'received_qty' => 7],
                ],
            ])
            ->assertStatus(422);

        // 5. Final Receive 6 units (partially_received -> completed)
        $rec2Res = $this->actingAs($ctx['userDest'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson("/api/v2/inventory/transfers/{$transferId}/receive", [
                'notes' => 'Penerimaan tahap 2',
                'items' => [
                    ['product_variant_id' => $ctx['variantId'], 'received_qty' => 6],
                ],
            ])
            ->assertStatus(200)
            ->json('data');

        $this->assertSame('completed', $rec2Res['status']);
        $this->assertNotNull($rec2Res['completed_at']);
        $this->assertEquals(10, (float) $rec2Res['items'][0]['received_qty']);

        // Dest increased 9 -> 15, MAC = (5*16000 + 10*10000) / 15 = 180000 / 15 = 12000
        $destBalance2 = DB::table('inventory_balances')
            ->where('warehouse_id', $ctx['whDestB'])
            ->where('product_variant_id', $ctx['variantId'])
            ->first();
        $destCost2 = DB::table('inventory_cost_balances')
            ->where('warehouse_id', $ctx['whDestB'])
            ->where('product_variant_id', $ctx['variantId'])
            ->first();
        $this->assertEquals(15, (float) $destBalance2->on_hand_qty);
        $this->assertEqualsWithDelta(12000, (float) $destCost2->moving_average_cost, 0.01);

        // Two receipts recorded in stock_transfer_receipts & returned in showTransfer
        $detailRes = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson("/api/v2/inventory/transfers/{$transferId}")
            ->assertStatus(200)
            ->json('data');

        $this->assertCount(2, $detailRes['receipts']);

        // Cannot receive after completed
        $this->actingAs($ctx['userDest'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson("/api/v2/inventory/transfers/{$transferId}/receive", [
                'items' => [
                    ['product_variant_id' => $ctx['variantId'], 'received_qty' => 1],
                ],
            ])
            ->assertStatus(422);
    }

    public function test_cancellation_from_draft_and_approved_does_not_mutate_stock(): void
    {
        $ctx = $this->seedEnvironment();

        // Cancel from draft
        $draftId = (int) $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/inventory/transfers', [
                'source_warehouse_id' => $ctx['whShared'],
                'destination_warehouse_id' => $ctx['whDestB'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 5]],
            ])
            ->assertStatus(201)
            ->json('data.id');

        $cancelDraft = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson("/api/v2/inventory/transfers/{$draftId}/cancel")
            ->assertStatus(200)
            ->json('data');
        $this->assertSame('cancelled', $cancelDraft['status']);

        // Cancel from approved
        $approvedId = (int) $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/inventory/transfers', [
                'source_warehouse_id' => $ctx['whShared'],
                'destination_warehouse_id' => $ctx['whDestB'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 5]],
            ])
            ->assertStatus(201)
            ->json('data.id');

        $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson("/api/v2/inventory/transfers/{$approvedId}/approve")
            ->assertStatus(200);

        $cancelApproved = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson("/api/v2/inventory/transfers/{$approvedId}/cancel")
            ->assertStatus(200)
            ->json('data');
        $this->assertSame('cancelled', $cancelApproved['status']);

        // Stock untouched
        $this->assertEquals(20, (float) DB::table('inventory_balances')
            ->where('warehouse_id', $ctx['whShared'])
            ->where('product_variant_id', $ctx['variantId'])
            ->value('on_hand_qty'));
    }

    public function test_transfer_authorization_and_cross_tenant_isolation(): void
    {
        $ctx = $this->seedEnvironment();

        // Owner creates & approves transfer
        $transferId = (int) $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/inventory/transfers', [
                'source_warehouse_id' => $ctx['whShared'],
                'destination_warehouse_id' => $ctx['whDestB'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 4]],
            ])
            ->assertStatus(201)
            ->json('data.id');

        // Cashier cannot approve (403)
        $this->actingAs($ctx['cashier'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson("/api/v2/inventory/transfers/{$transferId}/approve")
            ->assertStatus(403);

        // Owner approves
        $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson("/api/v2/inventory/transfers/{$transferId}/approve")
            ->assertStatus(200);

        // userDest does NOT have access to source warehouse whShared -> cannot ship (403)
        $this->actingAs($ctx['userDest'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson("/api/v2/inventory/transfers/{$transferId}/ship")
            ->assertStatus(403);

        // userSource CAN ship
        $this->actingAs($ctx['userSource'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson("/api/v2/inventory/transfers/{$transferId}/ship")
            ->assertStatus(200);

        // userSource does NOT have access to dest warehouse whDestB -> cannot receive (403)
        $this->actingAs($ctx['userSource'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson("/api/v2/inventory/transfers/{$transferId}/receive", [
                'items' => [['product_variant_id' => $ctx['variantId'], 'received_qty' => 4]],
            ])
            ->assertStatus(403);

        // Other tenant cannot view or act on transfer
        $otherOwner = User::factory()->create(['role' => 'owner', 'status' => 'active']);
        $otherTenantId = DB::table('tenants')->insertGetId([
            'name' => 'Other Tenant S3A',
            'slug' => 'other-s3a-' . uniqid(),
            'business_code' => 'OTH-' . strtoupper(substr(uniqid(), -5)),
            'email' => 'oth-' . uniqid() . '@example.test',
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
        $entPlanId = DB::table('subscription_plans')->where('code', 'ENTERPRISE')->value('id');
        if ($entPlanId) {
            DB::table('tenant_subscriptions')->insert([
                'tenant_id' => $otherTenantId,
                'subscription_plan_id' => $entPlanId,
                'start_date' => now(),
                'end_date' => now()->addYear(),
                'billing_cycle' => 'yearly',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($otherOwner, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $otherTenantId)
            ->getJson("/api/v2/inventory/transfers/{$transferId}")
            ->assertStatus(404);
    }

    public function test_historical_completed_transfers_remain_readable(): void
    {
        $ctx = $this->seedEnvironment();

        $legacyId = DB::table('stock_transfers')->insertGetId([
            'tenant_id' => $ctx['tenantId'],
            'transfer_number' => 'TRF-LEGACY-' . strtoupper(substr(uniqid(), -5)),
            'source_warehouse_id' => $ctx['whShared'],
            'destination_warehouse_id' => $ctx['whDestB'],
            'transfer_date' => now()->subDays(5)->toDateString(),
            'status' => 'completed',
            'notes' => 'Transfer historis sebelum Tahap 3A',
            'created_by_user_id' => $ctx['owner']->id,
            'approved_by_user_id' => $ctx['owner']->id,
            'shipped_at' => now()->subDays(5),
            'completed_at' => now()->subDays(5),
            'created_at' => now()->subDays(5),
            'updated_at' => now()->subDays(5),
        ]);
        DB::table('stock_transfer_items')->insert([
            'tenant_id' => $ctx['tenantId'],
            'stock_transfer_id' => $legacyId,
            'product_variant_id' => $ctx['variantId'],
            'requested_qty' => 3,
            'shipped_qty' => 3,
            'received_qty' => 3,
            'unit_cost' => 10000,
            'created_at' => now()->subDays(5),
            'updated_at' => now()->subDays(5),
        ]);

        $listRes = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/inventory/transfers')
            ->assertStatus(200)
            ->json('data.data');

        $ids = array_map(fn ($row) => (int) $row['id'], $listRes);
        $this->assertContains($legacyId, $ids);

        $detail = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson("/api/v2/inventory/transfers/{$legacyId}")
            ->assertStatus(200)
            ->json('data');

        $this->assertSame('completed', $detail['status']);
        $this->assertEquals(3, (float) $detail['items'][0]['received_qty']);
    }
}
