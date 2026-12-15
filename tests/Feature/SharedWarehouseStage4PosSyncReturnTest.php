<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SharedWarehouseStage4PosSyncReturnTest extends TestCase
{
    use DatabaseTransactions;

    private function seedEnvironment(): array
    {
        $suffix = substr((string) uniqid('', true), -6);

        $owner = User::factory()->create([
            'email' => "owner-s4-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);
        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko S4 {$suffix}",
            'slug' => "toko-s4-{$suffix}",
            'business_code' => 'S4-' . strtoupper($suffix),
            'email' => "s4-{$suffix}@example.test",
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

        // Branches: A, B, and C (no warehouse mapped)
        $branchA = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'S4A-' . strtoupper($suffix),
            'name' => 'Food Truck A',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $branchB = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'S4B-' . strtoupper($suffix),
            'name' => 'Food Truck B',
            'is_main_branch' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $branchNoWh = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'S4C-' . strtoupper($suffix),
            'name' => 'Cabang Tanpa Gudang',
            'is_main_branch' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Warehouses: whShared (mapped to A & B, default for both), whOnlyB (mapped only to B)
        $whShared = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => null,
            'warehouse_code' => 'WHS4-' . strtoupper($suffix),
            'name' => 'Gudang Pusat Bersama',
            'warehouse_type' => 'storage',
            'is_default' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $whOnlyB = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => null,
            'warehouse_code' => 'WHB4-' . strtoupper($suffix),
            'name' => 'Gudang Eksklusif B',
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

        // Cashier A: has access to branchA + whShared
        $cashierA = User::factory()->create([
            'email' => "cashiera-s4-{$suffix}@example.test",
            'role' => 'cashier',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $cashierA->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_branch_access')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $cashierA->id,
            'branch_id' => $branchA,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_warehouse_access')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $cashierA->id,
            'warehouse_id' => $whShared,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Cashier B: has access to branchB + whOnlyB (NOT whShared!)
        $cashierB = User::factory()->create([
            'email' => "cashierb-s4-{$suffix}@example.test",
            'role' => 'cashier',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $cashierB->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_branch_access')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $cashierB->id,
            'branch_id' => $branchB,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_warehouse_access')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $cashierB->id,
            'warehouse_id' => $whOnlyB,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Payment Method (Cash) + POS Terminal for Branch A
        $paymentMethodId = DB::table('payment_methods')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => 'CASH',
            'name' => 'Tunai',
            'type' => 'cash',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $terminalCodeA = 'TERM-A-' . strtoupper($suffix);
        DB::table('pos_terminals')->insert([
            'tenant_id' => $tenantId,
            'branch_id' => $branchA,
            'terminal_code' => $terminalCodeA,
            'terminal_name' => 'Terminal A',
            'device_identifier' => 'dev-' . $terminalCodeA,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Product & Variant
        $catId = DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => "Kategori S4 {$suffix}",
            'slug' => "kat-s4-{$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $prodId = DB::table('products')->insertGetId([
            'tenant_id' => $tenantId,
            'product_category_id' => $catId,
            'product_code' => "P-S4-{$suffix}",
            'product_name' => "Produk S4 {$suffix}",
            'slug' => "p-s4-{$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $variantId = DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenantId,
            'product_id' => $prodId,
            'variant_name' => 'Default',
            'sku' => "V-S4-{$suffix}",
            'base_unit_id' => 1,
            'is_default' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Seed stock: whShared = 50 @ 10000, whOnlyB = 20 @ 12000
        $this->actingAs($owner, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->postJson('/api/v2/inventory/adjust', [
                'warehouse_id' => $whShared,
                'product_variant_id' => $variantId,
                'direction' => 'in',
                'quantity' => 50,
                'unit_cost' => 10000,
                'notes' => 'Seed whShared',
            ])
            ->assertStatus(201);

        $this->actingAs($owner, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->postJson('/api/v2/inventory/adjust', [
                'warehouse_id' => $whOnlyB,
                'product_variant_id' => $variantId,
                'direction' => 'in',
                'quantity' => 20,
                'unit_cost' => 12000,
                'notes' => 'Seed whOnlyB',
            ])
            ->assertStatus(201);

        return compact(
            'tenantId',
            'owner',
            'cashierA',
            'cashierB',
            'branchA',
            'branchB',
            'branchNoWh',
            'whShared',
            'whOnlyB',
            'paymentMethodId',
            'terminalCodeA',
            'variantId'
        );
    }

    public function test_pos_online_shared_warehouse_checkout_and_validations(): void
    {
        $ctx = $this->seedEnvironment();

        // 1. Branch A sells 3 units from shared warehouse (explicit warehouse_id)
        $saleA = $this->actingAs($ctx['cashierA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $ctx['branchA'],
                'warehouse_id' => $ctx['whShared'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 3, 'unit_price' => 25000]],
                'payments' => [['payment_method_id' => $ctx['paymentMethodId'], 'tender_amount' => 75000]],
            ])
            ->assertStatus(201)
            ->json('data');

        $this->assertSame($ctx['branchA'], (int) $saleA['branch_id']);
        $this->assertSame($ctx['whShared'], (int) $saleA['warehouse_id']);

        // 2. Branch B sells 2 units from the SAME shared warehouse (owner)
        $saleB = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $ctx['branchB'],
                'warehouse_id' => $ctx['whShared'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 2, 'unit_price' => 25000]],
                'payments' => [['payment_method_id' => $ctx['paymentMethodId'], 'tender_amount' => 50000]],
            ])
            ->assertStatus(201)
            ->json('data');

        $this->assertSame($ctx['branchB'], (int) $saleB['branch_id']);
        $this->assertSame($ctx['whShared'], (int) $saleB['warehouse_id']);

        // Stock in whShared = 50 - 3 - 2 = 45
        $this->assertEquals(45, (float) DB::table('inventory_balances')
            ->where('warehouse_id', $ctx['whShared'])
            ->where('product_variant_id', $ctx['variantId'])
            ->value('on_hand_qty'));

        // 3. Rejected if warehouse is not mapped to branch (Branch A trying to use whOnlyB)
        $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $ctx['branchA'],
                'warehouse_id' => $ctx['whOnlyB'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 1, 'unit_price' => 25000]],
                'payments' => [['payment_method_id' => $ctx['paymentMethodId'], 'tender_amount' => 25000]],
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_WAREHOUSE_NOT_FOUND');

        // 4. Rejected if user lacks warehouse access (cashierB trying to use whShared on branchB)
        $this->actingAs($ctx['cashierB'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $ctx['branchB'],
                'warehouse_id' => $ctx['whShared'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 1, 'unit_price' => 25000]],
                'payments' => [['payment_method_id' => $ctx['paymentMethodId'], 'tender_amount' => 25000]],
            ])
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ERR_FORBIDDEN_WAREHOUSE_ACCESS');

        // 5. Checkout without warehouse_id uses active default from branch_warehouse (whShared for Branch A)
        $saleDefault = $this->actingAs($ctx['cashierA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $ctx['branchA'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 1, 'unit_price' => 25000]],
                'payments' => [['payment_method_id' => $ctx['paymentMethodId'], 'tender_amount' => 25000]],
            ])
            ->assertStatus(201)
            ->json('data');

        $this->assertSame($ctx['whShared'], (int) $saleDefault['warehouse_id']);

        // 6. Checkout rejected with 422 ERR_WAREHOUSE_NOT_FOUND when branch has no default/active warehouse
        $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $ctx['branchNoWh'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 1, 'unit_price' => 25000]],
                'payments' => [['payment_method_id' => $ctx['paymentMethodId'], 'tender_amount' => 25000]],
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_WAREHOUSE_NOT_FOUND');
    }

    public function test_offline_sync_shared_warehouse_idempotency_legacy_and_partial_batch_failure(): void
    {
        $ctx = $this->seedEnvironment();

        $uuidValid = (string) Str::uuid();
        $uuidLegacy = (string) Str::uuid();
        $uuidInactiveMap = (string) Str::uuid();

        // 7 & 9 & 11. Batch with: valid warehouse_id, legacy payload (no warehouse_id), and unmapped warehouse_id
        $syncRes = $this->actingAs($ctx['cashierA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->withHeader('X-Branch-ID', (string) $ctx['branchA'])
            ->withHeader('X-Device-ID', $ctx['terminalCodeA'])
            ->postJson('/api/v2/pos/sync/batch', [
                'batch_id' => 'batch-s4-1',
                'device_id' => $ctx['terminalCodeA'],
                'transactions' => [
                    [
                        'offline_sale_uuid' => $uuidValid,
                        'branch_id' => $ctx['branchA'],
                        'warehouse_id' => $ctx['whShared'],
                        'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 2, 'unit_price' => 25000]],
                        'payments' => [['payment_method_id' => $ctx['paymentMethodId'], 'tender_amount' => 50000]],
                    ],
                    [
                        'offline_sale_uuid' => $uuidLegacy,
                        // legacy: no warehouse_id -> resolves default active whShared
                        'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 1, 'unit_price' => 25000]],
                        'payments' => [['payment_method_id' => $ctx['paymentMethodId'], 'tender_amount' => 25000]],
                    ],
                    [
                        'offline_sale_uuid' => $uuidInactiveMap,
                        'branch_id' => $ctx['branchA'],
                        'warehouse_id' => $ctx['whOnlyB'], // not mapped to branchA -> fails only this item
                        'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 1, 'unit_price' => 25000]],
                        'payments' => [['payment_method_id' => $ctx['paymentMethodId'], 'tender_amount' => 25000]],
                    ],
                ],
            ])
            ->assertStatus(200)
            ->json('data');

        $this->assertSame('partially_failed', $syncRes['status']);
        $this->assertSame(2, (int) $syncRes['processed_count']);
        $this->assertSame(1, (int) $syncRes['failed_count']);
        $this->assertContains($uuidValid, $syncRes['synced_uuids']);
        $this->assertContains($uuidLegacy, $syncRes['synced_uuids']);
        $this->assertSame('ERR_BRANCH_WAREHOUSE_INACTIVE', $syncRes['errors'][0]['error_code']);

        // Stock in whShared reduced by 2 + 1 = 3 -> 47
        $this->assertEquals(47, (float) DB::table('inventory_balances')
            ->where('warehouse_id', $ctx['whShared'])
            ->where('product_variant_id', $ctx['variantId'])
            ->value('on_hand_qty'));

        // 8. Re-syncing the same batch / UUID does not duplicate sale or stock deduction
        $resyncRes = $this->actingAs($ctx['cashierA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->withHeader('X-Branch-ID', (string) $ctx['branchA'])
            ->withHeader('X-Device-ID', $ctx['terminalCodeA'])
            ->postJson('/api/v2/pos/sync/batch', [
                'batch_id' => 'batch-s4-2',
                'device_id' => $ctx['terminalCodeA'],
                'transactions' => [
                    [
                        'offline_sale_uuid' => $uuidValid,
                        'branch_id' => $ctx['branchA'],
                        'warehouse_id' => $ctx['whShared'],
                        'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 2, 'unit_price' => 25000]],
                        'payments' => [['payment_method_id' => $ctx['paymentMethodId'], 'tender_amount' => 50000]],
                    ],
                ],
            ])
            ->assertStatus(200)
            ->json('data');

        $this->assertSame(1, (int) $resyncRes['processed_count']);
        $this->assertEquals(47, (float) DB::table('inventory_balances')
            ->where('warehouse_id', $ctx['whShared'])
            ->where('product_variant_id', $ctx['variantId'])
            ->value('on_hand_qty'));
        $this->assertSame(1, DB::table('sales')->where('tenant_id', $ctx['tenantId'])->where('offline_sale_uuid', $uuidValid)->count());

        // 10. Revoking user warehouse access rejects sync with ERR_WAREHOUSE_ACCESS_REVOKED (no silent fallback)
        DB::table('user_warehouse_access')
            ->where('tenant_id', $ctx['tenantId'])
            ->where('user_id', $ctx['cashierA']->id)
            ->where('warehouse_id', $ctx['whShared'])
            ->delete();

        $uuidRevoked = (string) Str::uuid();
        $revokedRes = $this->actingAs($ctx['cashierA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->withHeader('X-Branch-ID', (string) $ctx['branchA'])
            ->withHeader('X-Device-ID', $ctx['terminalCodeA'])
            ->postJson('/api/v2/pos/sync/batch', [
                'batch_id' => 'batch-s4-3',
                'device_id' => $ctx['terminalCodeA'],
                'transactions' => [
                    [
                        'offline_sale_uuid' => $uuidRevoked,
                        'branch_id' => $ctx['branchA'],
                        'warehouse_id' => $ctx['whShared'],
                        'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 1, 'unit_price' => 25000]],
                        'payments' => [['payment_method_id' => $ctx['paymentMethodId'], 'tender_amount' => 25000]],
                    ],
                ],
            ])
            ->assertStatus(200)
            ->json('data');

        $this->assertSame('failed', $revokedRes['status']);
        $this->assertSame('ERR_WAREHOUSE_ACCESS_REVOKED', $revokedRes['errors'][0]['error_code']);
    }

    public function test_sales_return_original_warehouse_historical_auth_duplicate_guard_and_tenant_isolation(): void
    {
        $ctx = $this->seedEnvironment();

        // Create sale at Branch A from whShared (qty 4)
        $sale = $this->actingAs($ctx['cashierA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $ctx['branchA'],
                'warehouse_id' => $ctx['whShared'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 4, 'unit_price' => 25000]],
                'payments' => [['payment_method_id' => $ctx['paymentMethodId'], 'tender_amount' => 100000]],
            ])
            ->assertStatus(201)
            ->json('data');

        $saleId = (int) $sale['id'];
        $saleItemId = (int) $sale['items'][0]['id'];
        $invoiceNumber = $sale['invoice_number'];

        // Stock is now 46 in whShared
        $this->assertEquals(46, (float) DB::table('inventory_balances')
            ->where('warehouse_id', $ctx['whShared'])
            ->where('product_variant_id', $ctx['variantId'])
            ->value('on_hand_qty'));

        // 12. Return 2 units even if payload attempts to pass branch_id = branchB -> still uses sale's branchA & whShared
        $ret1 = $this->actingAs($ctx['cashierA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/pos/returns', [
                'sale_id' => $saleId,
                'branch_id' => $ctx['branchB'], // ignored!
                'refund_method' => 'cash',
                'reason' => 'Barang rusak sebagian',
                'supervisor_pin' => 'password',
                'items' => [['sale_item_id' => $saleItemId, 'quantity' => 2]],
            ])
            ->assertStatus(201)
            ->json('data');

        $this->assertSame($ctx['branchA'], (int) $ret1['branch_id']);
        $this->assertEquals(48, (float) DB::table('inventory_balances')
            ->where('warehouse_id', $ctx['whShared'])
            ->where('product_variant_id', $ctx['variantId'])
            ->value('on_hand_qty'));

        // 14. Over-return (> remaining 2) rejected
        $this->actingAs($ctx['cashierA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/pos/returns', [
                'sale_id' => $saleId,
                'refund_method' => 'cash',
                'reason' => 'Retur berlebih',
                'supervisor_pin' => 'password',
                'items' => [['sale_item_id' => $saleItemId, 'quantity' => 3]],
            ])
            ->assertStatus(422);

        // 13. Deactivate branch_warehouse mapping for (branchA, whShared) -> Historical return scenario
        DB::table('branch_warehouse')
            ->where('tenant_id', $ctx['tenantId'])
            ->where('branch_id', $ctx['branchA'])
            ->where('warehouse_id', $ctx['whShared'])
            ->update(['status' => 'inactive']);

        // Regular cashier is blocked from historical return (403)
        $this->actingAs($ctx['cashierA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/pos/returns', [
                'sale_id' => $saleId,
                'refund_method' => 'cash',
                'reason' => 'Retur historis kasir',
                'items' => [['sale_item_id' => $saleItemId, 'quantity' => 1]],
            ])
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ERR_FORBIDDEN_RETURN_ACCESS');

        // Owner/supervisor with special authorization CAN process historical return to original warehouse
        $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/pos/returns', [
                'sale_id' => $saleId,
                'refund_method' => 'cash',
                'reason' => 'Retur historis otorisasi owner',
                'items' => [['sale_item_id' => $saleItemId, 'quantity' => 2]],
            ])
            ->assertStatus(201);

        $this->assertEquals(50, (float) DB::table('inventory_balances')
            ->where('warehouse_id', $ctx['whShared'])
            ->where('product_variant_id', $ctx['variantId'])
            ->value('on_hand_qty'));

        // Duplicate return after full quantity returned is rejected (422)
        $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/pos/returns', [
                'sale_id' => $saleId,
                'refund_method' => 'cash',
                'reason' => 'Retur ganda',
                'items' => [['sale_item_id' => $saleItemId, 'quantity' => 1]],
            ])
            ->assertStatus(422);

        // 15. Cross-tenant isolation: another tenant cannot lookup or return this sale
        $otherOwner = User::factory()->create(['role' => 'owner', 'status' => 'active']);
        $otherTenantId = DB::table('tenants')->insertGetId([
            'name' => 'Other Tenant S4',
            'slug' => 'other-s4-' . uniqid(),
            'business_code' => 'OT4-' . strtoupper(substr(uniqid(), -5)),
            'email' => 'ot4-' . uniqid() . '@example.test',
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
            ->getJson('/api/v2/pos/returns/lookup?invoice_number=' . urlencode($invoiceNumber))
            ->assertStatus(404);
    }

    public function test_cashier_warehouse_selection_and_offline_warehouse_consistency(): void
    {
        $ctx = $this->seedEnvironment();

        // Terminal for Branch B
        $terminalCodeB = 'TERM-B-' . strtoupper(substr((string) uniqid('', true), -6));
        DB::table('pos_terminals')->insert([
            'tenant_id' => $ctx['tenantId'],
            'branch_id' => $ctx['branchB'],
            'terminal_code' => $terminalCodeB,
            'terminal_name' => 'Terminal B',
            'device_identifier' => 'dev-' . $terminalCodeB,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 1. Branch A (1 active warehouse) -> returns 1 warehouse (whShared)
        $whListA = $this->actingAs($ctx['cashierA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/pos/warehouses?branch_id=' . $ctx['branchA'])
            ->assertStatus(200)
            ->json('data');

        $this->assertCount(1, $whListA);
        $this->assertSame($ctx['whShared'], (int) $whListA[0]['id']);
        $this->assertTrue((bool) $whListA[0]['is_default']);

        // 2. Branch B (2 active warehouses): owner sees both, cashierB sees only whOnlyB
        $whListBOwner = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/pos/warehouses?branch_id=' . $ctx['branchB'])
            ->assertStatus(200)
            ->json('data');
        $this->assertCount(2, $whListBOwner);

        $whListBCashier = $this->actingAs($ctx['cashierB'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/pos/warehouses?branch_id=' . $ctx['branchB'])
            ->assertStatus(200)
            ->json('data');
        $this->assertCount(1, $whListBCashier);
        $this->assertSame($ctx['whOnlyB'], (int) $whListBCashier[0]['id']);

        // 3. Offline transaction created with explicit non-default warehouse (whOnlyB) on Branch B
        //    Sync preserves whOnlyB (does not fall back to default whShared)
        $uuidChosen = (string) Str::uuid();
        $syncRes = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->withHeader('X-Branch-ID', (string) $ctx['branchB'])
            ->withHeader('X-Device-ID', $terminalCodeB)
            ->postJson('/api/v2/pos/sync/batch', [
                'batch_id' => 'batch-s4b-1',
                'transactions' => [
                    [
                        'offline_sale_uuid' => $uuidChosen,
                        'branch_id' => $ctx['branchB'],
                        'warehouse_id' => $ctx['whOnlyB'],
                        'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 3, 'unit_price' => 25000]],
                        'payments' => [['payment_method_id' => $ctx['paymentMethodId'], 'tender_amount' => 75000]],
                    ],
                ],
            ])
            ->assertStatus(200)
            ->json('data');

        $this->assertSame('completed', $syncRes['status']);
        $this->assertEquals(17, (float) DB::table('inventory_balances')
            ->where('warehouse_id', $ctx['whOnlyB'])
            ->where('product_variant_id', $ctx['variantId'])
            ->value('on_hand_qty'));
        $this->assertEquals(50, (float) DB::table('inventory_balances')
            ->where('warehouse_id', $ctx['whShared'])
            ->where('product_variant_id', $ctx['variantId'])
            ->value('on_hand_qty'));
    }
}
