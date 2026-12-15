<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class QuickPurchaseTest extends TestCase
{
    use DatabaseTransactions;

    private function seedEnvironment(bool $seedCoa = true): array
    {
        $suffix = substr((string) uniqid('', true), -6);

        $owner = User::factory()->create([
            'email' => "owner-qp-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);
        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko QP {$suffix}",
            'slug' => "toko-qp-{$suffix}",
            'business_code' => 'QP-' . strtoupper($suffix),
            'email' => "qp-{$suffix}@example.test",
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

        // Branches: A (1 warehouse: whShared) & B (2 warehouses: whShared + whOnlyB)
        $branchA = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'QPA-' . strtoupper($suffix),
            'name' => 'Cabang A QP',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $branchB = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'QPB-' . strtoupper($suffix),
            'name' => 'Cabang B QP',
            'is_main_branch' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $whShared = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => null,
            'warehouse_code' => 'WHQS-' . strtoupper($suffix),
            'name' => 'Gudang Bersama QP',
            'warehouse_type' => 'storage',
            'is_default' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $whOnlyB = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => null,
            'warehouse_code' => 'WHQB-' . strtoupper($suffix),
            'name' => 'Gudang Lokal B QP',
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

        // Admin A without access to whOnlyB
        $adminA = User::factory()->create([
            'email' => "admina-qp-{$suffix}@example.test",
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

        // Supplier
        $supplierId = DB::table('suppliers')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => 'SUP-QP-' . strtoupper($suffix),
            'name' => 'PT Pemasok Jaya',
            'phone' => '08123456789',
            'payment_terms_days' => 14,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Financial Accounts: Cash (1.000.000) & Bank (2.000.000)
        $cashAccountId = DB::table('financial_accounts')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => null,
            'account_code' => 'CASH-' . strtoupper($suffix),
            'account_name' => 'Kas Toko Utama',
            'account_type' => 'cash',
            'current_balance' => 1000000,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $bankAccountId = DB::table('financial_accounts')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => null,
            'account_code' => 'BANK-' . strtoupper($suffix),
            'account_name' => 'Bank BCA Operasional',
            'account_type' => 'bank',
            'current_balance' => 2000000,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // COA + Account Mappings
        $coaInvId = null;
        $coaCashId = null;
        $coaBankId = null;
        $coaApId = null;

        if ($seedCoa) {
            $coaCashId = DB::table('chart_of_accounts')->insertGetId([
                'tenant_id' => $tenantId,
                'account_code' => '1101',
                'account_name' => 'Kas',
                'type' => 'asset',
                'normal_balance' => 'debit',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $coaBankId = DB::table('chart_of_accounts')->insertGetId([
                'tenant_id' => $tenantId,
                'account_code' => '1102',
                'account_name' => 'Bank',
                'type' => 'asset',
                'normal_balance' => 'debit',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $coaInvId = DB::table('chart_of_accounts')->insertGetId([
                'tenant_id' => $tenantId,
                'account_code' => '1104',
                'account_name' => 'Persediaan Barang Dagang',
                'type' => 'asset',
                'normal_balance' => 'debit',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $coaApId = DB::table('chart_of_accounts')->insertGetId([
                'tenant_id' => $tenantId,
                'account_code' => '2101',
                'account_name' => 'Utang Usaha',
                'type' => 'liability',
                'normal_balance' => 'credit',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('account_mappings')->insert([
                [
                    'tenant_id' => $tenantId,
                    'event_type' => 'cash_account',
                    'account_id' => $coaCashId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'tenant_id' => $tenantId,
                    'event_type' => 'bank_account',
                    'account_id' => $coaBankId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'tenant_id' => $tenantId,
                    'event_type' => 'inventory_asset',
                    'account_id' => $coaInvId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'tenant_id' => $tenantId,
                    'event_type' => 'accounts_payable',
                    'account_id' => $coaApId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);
        }

        // Product & Variant
        $catId = DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => "Kat QP {$suffix}",
            'slug' => "kat-qp-{$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $prodId = DB::table('products')->insertGetId([
            'tenant_id' => $tenantId,
            'product_category_id' => $catId,
            'product_code' => "P-QP-{$suffix}",
            'product_name' => "Produk QP {$suffix}",
            'slug' => "p-qp-{$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $variantId = DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenantId,
            'product_id' => $prodId,
            'variant_name' => 'Default',
            'sku' => "V-QP-{$suffix}",
            'base_unit_id' => 1,
            'is_default' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return compact(
            'tenantId',
            'owner',
            'adminA',
            'branchA',
            'branchB',
            'whShared',
            'whOnlyB',
            'supplierId',
            'cashAccountId',
            'bankAccountId',
            'coaInvId',
            'coaCashId',
            'coaBankId',
            'coaApId',
            'variantId'
        );
    }

    public function test_1_to_4_cash_bank_credit_and_partial_quick_purchases(): void
    {
        $ctx = $this->seedEnvironment();

        // 1. Pembelian Tunai (tanpa supplier, auto-select single warehouse on Branch A)
        $resCash = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/procurement/quick-purchases', [
                'client_purchase_uuid' => (string) Str::uuid(),
                'branch_id' => $ctx['branchA'],
                'purchase_date' => now()->toDateString(),
                'payment_method' => 'cash',
                'financial_account_id' => $ctx['cashAccountId'],
                'items' => [
                    ['product_variant_id' => $ctx['variantId'], 'quantity' => 10, 'unit_price' => 10000],
                ],
            ])
            ->assertStatus(201)
            ->json('data');

        $this->assertEquals(100000.0, (float) $resCash['total_amount']);
        $this->assertEquals(100000.0, (float) $resCash['paid_amount']);
        $this->assertEquals(0.0, (float) $resCash['remaining_amount']);
        $this->assertSame('paid', $resCash['payment_status']);
        $this->assertSame($ctx['whShared'], (int) $resCash['warehouse']['id']);

        $this->assertEquals(900000.0, (float) DB::table('financial_accounts')->where('id', $ctx['cashAccountId'])->value('current_balance'));
        $this->assertEquals(10.0, (float) DB::table('inventory_balances')->where('warehouse_id', $ctx['whShared'])->where('product_variant_id', $ctx['variantId'])->value('on_hand_qty'));
        $this->assertEquals(10000.0, (float) DB::table('inventory_cost_balances')->where('warehouse_id', $ctx['whShared'])->where('product_variant_id', $ctx['variantId'])->value('moving_average_cost'));

        // Verify Journal: Debit Persediaan 100.000, Kredit Kas 100.000
        $jCash = DB::table('journal_entries')->where('tenant_id', $ctx['tenantId'])->where('source_type', 'quick_purchase')->where('source_id', $resCash['goods_receipt_id'])->first();
        $this->assertNotNull($jCash);
        $this->assertEquals(100000.0, (float) DB::table('journal_entry_lines')->where('journal_entry_id', $jCash->id)->where('account_id', $ctx['coaInvId'])->value('debit'));
        $this->assertEquals(100000.0, (float) DB::table('journal_entry_lines')->where('journal_entry_id', $jCash->id)->where('account_id', $ctx['coaCashId'])->value('credit'));

        // 2. Pembelian Transfer Bank (MAC updates from 10@10000 + 10@20000 -> 15000)
        $resBank = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/procurement/quick-purchases', [
                'client_purchase_uuid' => (string) Str::uuid(),
                'branch_id' => $ctx['branchA'],
                'warehouse_id' => $ctx['whShared'],
                'supplier_id' => $ctx['supplierId'],
                'purchase_date' => now()->toDateString(),
                'payment_method' => 'bank',
                'financial_account_id' => $ctx['bankAccountId'],
                'items' => [
                    ['product_variant_id' => $ctx['variantId'], 'quantity' => 10, 'unit_price' => 20000],
                ],
            ])
            ->assertStatus(201)
            ->json('data');

        $this->assertEquals(1800000.0, (float) DB::table('financial_accounts')->where('id', $ctx['bankAccountId'])->value('current_balance'));
        $this->assertEquals(20.0, (float) DB::table('inventory_balances')->where('warehouse_id', $ctx['whShared'])->where('product_variant_id', $ctx['variantId'])->value('on_hand_qty'));
        $this->assertEquals(15000.0, (float) DB::table('inventory_cost_balances')->where('warehouse_id', $ctx['whShared'])->where('product_variant_id', $ctx['variantId'])->value('moving_average_cost'));

        // 3. Pembelian Kredit tanpa supplier ditolak (422)
        $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/procurement/quick-purchases', [
                'client_purchase_uuid' => (string) Str::uuid(),
                'branch_id' => $ctx['branchA'],
                'purchase_date' => now()->toDateString(),
                'payment_method' => 'credit',
                'items' => [
                    ['product_variant_id' => $ctx['variantId'], 'quantity' => 5, 'unit_price' => 10000],
                ],
            ])
            ->assertStatus(422);

        // Pembelian Kredit dengan supplier berhasil & membuat Payable + Jurnal Utang Usaha
        $resCredit = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/procurement/quick-purchases', [
                'client_purchase_uuid' => (string) Str::uuid(),
                'branch_id' => $ctx['branchA'],
                'supplier_id' => $ctx['supplierId'],
                'purchase_date' => now()->toDateString(),
                'payment_method' => 'credit',
                'items' => [
                    ['product_variant_id' => $ctx['variantId'], 'quantity' => 5, 'unit_price' => 10000],
                ],
            ])
            ->assertStatus(201)
            ->json('data');

        $this->assertEquals(50000.0, (float) $resCredit['remaining_amount']);
        $this->assertSame('unpaid', $resCredit['payment_status']);
        $this->assertEquals(50000.0, (float) DB::table('payables')->where('source_type', 'goods_receipt')->where('source_id', $resCredit['goods_receipt_id'])->value('remaining_amount'));

        // 4. Pembelian Sebagian Tunai (30.000) & Kredit (70.000)
        $resPartial = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/procurement/quick-purchases', [
                'client_purchase_uuid' => (string) Str::uuid(),
                'branch_id' => $ctx['branchA'],
                'supplier_id' => $ctx['supplierId'],
                'purchase_date' => now()->toDateString(),
                'payment_method' => 'partial',
                'financial_account_id' => $ctx['cashAccountId'],
                'paid_amount' => 30000,
                'items' => [
                    ['product_variant_id' => $ctx['variantId'], 'quantity' => 5, 'unit_price' => 20000],
                ],
            ])
            ->assertStatus(201)
            ->json('data');

        $this->assertEquals(100000.0, (float) $resPartial['total_amount']);
        $this->assertEquals(30000.0, (float) $resPartial['paid_amount']);
        $this->assertEquals(70000.0, (float) $resPartial['remaining_amount']);
        $this->assertSame('partially_paid', $resPartial['payment_status']);
        $this->assertEquals(870000.0, (float) DB::table('financial_accounts')->where('id', $ctx['cashAccountId'])->value('current_balance'));
        $this->assertEquals(70000.0, (float) DB::table('payables')->where('source_type', 'goods_receipt')->where('source_id', $resPartial['goods_receipt_id'])->value('remaining_amount'));
    }

    public function test_5_to_9_shared_warehouse_access_cross_tenant_and_idempotency(): void
    {
        $ctx = $this->seedEnvironment();

        // 5. Form options: Branch A -> 1 warehouse (requires_warehouse_selection = false); Branch B -> 2 warehouses (true)
        $optA = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/procurement/quick-purchases/form-options?branch_id=' . $ctx['branchA'])
            ->assertStatus(200)
            ->json('data');
        $this->assertFalse($optA['requires_warehouse_selection']);
        $this->assertCount(1, $optA['warehouses']);

        $optB = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/procurement/quick-purchases/form-options?branch_id=' . $ctx['branchB'])
            ->assertStatus(200)
            ->json('data');
        $this->assertTrue($optB['requires_warehouse_selection']);
        $this->assertCount(2, $optB['warehouses']);

        // Branch B without warehouse_id must be rejected (422) because >1 warehouse
        $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/procurement/quick-purchases', [
                'client_purchase_uuid' => (string) Str::uuid(),
                'branch_id' => $ctx['branchB'],
                'purchase_date' => now()->toDateString(),
                'payment_method' => 'cash',
                'financial_account_id' => $ctx['cashAccountId'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 2, 'unit_price' => 10000]],
            ])
            ->assertStatus(422);

        // 6. adminA cannot use whOnlyB (422 unmapped to branchA / 403)
        $this->actingAs($ctx['adminA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/procurement/quick-purchases', [
                'client_purchase_uuid' => (string) Str::uuid(),
                'branch_id' => $ctx['branchA'],
                'warehouse_id' => $ctx['whOnlyB'],
                'purchase_date' => now()->toDateString(),
                'payment_method' => 'cash',
                'financial_account_id' => $ctx['cashAccountId'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 1, 'unit_price' => 10000]],
            ])
            ->assertStatus(422);

        // Revoke whShared from adminA -> 403 ERR_FORBIDDEN_WAREHOUSE_ACCESS
        DB::table('user_warehouse_access')
            ->where('tenant_id', $ctx['tenantId'])
            ->where('user_id', $ctx['adminA']->id)
            ->delete();

        $this->actingAs($ctx['adminA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/procurement/quick-purchases', [
                'client_purchase_uuid' => (string) Str::uuid(),
                'branch_id' => $ctx['branchA'],
                'warehouse_id' => $ctx['whShared'],
                'purchase_date' => now()->toDateString(),
                'payment_method' => 'cash',
                'financial_account_id' => $ctx['cashAccountId'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 1, 'unit_price' => 10000]],
            ])
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ERR_FORBIDDEN_WAREHOUSE_ACCESS');

        // 7 & 8. Foreign tenant supplier & financial account rejected (422)
        $otherTenant = $this->seedEnvironment();
        $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/procurement/quick-purchases', [
                'client_purchase_uuid' => (string) Str::uuid(),
                'branch_id' => $ctx['branchA'],
                'supplier_id' => $otherTenant['supplierId'],
                'purchase_date' => now()->toDateString(),
                'payment_method' => 'cash',
                'financial_account_id' => $ctx['cashAccountId'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 1, 'unit_price' => 10000]],
            ])
            ->assertStatus(422);

        $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/procurement/quick-purchases', [
                'client_purchase_uuid' => (string) Str::uuid(),
                'branch_id' => $ctx['branchA'],
                'purchase_date' => now()->toDateString(),
                'payment_method' => 'cash',
                'financial_account_id' => $otherTenant['cashAccountId'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 1, 'unit_price' => 10000]],
            ])
            ->assertStatus(422);

        // 9. Idempotency: duplicate client_purchase_uuid creates only 1 document & 1 stock/cash mutation
        $dupUuid = (string) Str::uuid();
        $first = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/procurement/quick-purchases', [
                'client_purchase_uuid' => $dupUuid,
                'branch_id' => $ctx['branchA'],
                'purchase_date' => now()->toDateString(),
                'payment_method' => 'cash',
                'financial_account_id' => $ctx['cashAccountId'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 4, 'unit_price' => 10000]],
            ])
            ->assertStatus(201)
            ->json('data');

        $second = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/procurement/quick-purchases', [
                'client_purchase_uuid' => $dupUuid,
                'branch_id' => $ctx['branchA'],
                'purchase_date' => now()->toDateString(),
                'payment_method' => 'cash',
                'financial_account_id' => $ctx['cashAccountId'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 4, 'unit_price' => 10000]],
            ])
            ->assertStatus(200)
            ->json('data');

        $this->assertSame($first['goods_receipt_id'], $second['goods_receipt_id']);
        $this->assertTrue((bool) $second['idempotent_replay']);
        $this->assertEquals(4.0, (float) DB::table('inventory_balances')->where('warehouse_id', $ctx['whShared'])->where('product_variant_id', $ctx['variantId'])->value('on_hand_qty'));
        $this->assertEquals(960000.0, (float) DB::table('financial_accounts')->where('id', $ctx['cashAccountId'])->value('current_balance'));
    }

    public function test_10_journal_failure_rolls_back_stock_goods_receipt_and_cash_mutation(): void
    {
        // Seed tenant WITHOUT COA mappings -> postQuickPurchaseJournal throws RuntimeException
        $ctx = $this->seedEnvironment(seedCoa: false);

        $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/procurement/quick-purchases', [
                'client_purchase_uuid' => (string) Str::uuid(),
                'branch_id' => $ctx['branchA'],
                'purchase_date' => now()->toDateString(),
                'payment_method' => 'cash',
                'financial_account_id' => $ctx['cashAccountId'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 5, 'unit_price' => 10000]],
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_QUICK_PURCHASE_FAILED');

        // Everything must be rolled back atomically
        $this->assertSame(0, DB::table('goods_receipts')->where('tenant_id', $ctx['tenantId'])->count());
        $this->assertSame(0, DB::table('inventory_balances')->where('tenant_id', $ctx['tenantId'])->count());
        $this->assertSame(0, DB::table('financial_transactions')->where('tenant_id', $ctx['tenantId'])->count());
        $this->assertEquals(1000000.0, (float) DB::table('financial_accounts')->where('id', $ctx['cashAccountId'])->value('current_balance'));
    }

    public function test_11_concurrent_duplicate_uuid_enforced_by_unique_constraint_without_duplicating_records(): void
    {
        $ctx = $this->seedEnvironment();
        $raceUuid = (string) Str::uuid();
        $deterministicReceipt = 'QP-' . strtoupper(str_replace('-', '', $raceUuid));

        $payload = [
            'client_purchase_uuid' => $raceUuid,
            'branch_id' => $ctx['branchA'],
            'supplier_id' => $ctx['supplierId'],
            'purchase_date' => now()->toDateString(),
            'payment_method' => 'partial',
            'financial_account_id' => $ctx['cashAccountId'],
            'paid_amount' => 25000,
            'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 5, 'unit_price' => 10000]],
        ];

        $first = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/procurement/quick-purchases', $payload)
            ->assertStatus(201)
            ->json('data');

        $this->assertSame($deterministicReceipt, $first['receipt_number']);

        // Simulate sub-millisecond race bypassing SELECT check: DB unique(tenant_id, receipt_number) MUST reject a second insert
        $duplicateRejectedByDb = false;
        try {
            DB::table('goods_receipts')->insert([
                'tenant_id' => $ctx['tenantId'],
                'branch_id' => $ctx['branchA'],
                'warehouse_id' => $ctx['whShared'],
                'supplier_id' => $ctx['supplierId'],
                'purchase_order_id' => null,
                'receipt_number' => $deterministicReceipt,
                'receipt_date' => now()->toDateString(),
                'delivery_order_number' => 'QP:' . $raceUuid,
                'status' => 'billed',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            $duplicateRejectedByDb = true;
        }
        $this->assertTrue($duplicateRejectedByDb, 'DB unique(tenant_id, receipt_number) must reject concurrent duplicate UUID.');

        // Replay request returns exact same document without duplicating any side effects
        $replay = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/procurement/quick-purchases', $payload)
            ->assertStatus(200)
            ->json('data');

        $this->assertSame($first['goods_receipt_id'], $replay['goods_receipt_id']);
        $this->assertTrue((bool) $replay['idempotent_replay']);

        $this->assertSame(1, DB::table('goods_receipts')->where('tenant_id', $ctx['tenantId'])->count());
        $this->assertSame(1, DB::table('inventory_transactions')->where('tenant_id', $ctx['tenantId'])->where('transaction_type', 'quick_purchase')->count());
        $this->assertSame(1, DB::table('financial_transactions')->where('tenant_id', $ctx['tenantId'])->where('source_type', 'quick_purchase')->count());
        $this->assertSame(1, DB::table('payables')->where('tenant_id', $ctx['tenantId'])->where('source_type', 'goods_receipt')->count());
        $this->assertSame(1, DB::table('journal_entries')->where('tenant_id', $ctx['tenantId'])->where('source_type', 'quick_purchase')->count());
        $this->assertSame(1, DB::table('integration_outbox')->where('tenant_id', $ctx['tenantId'])->where('event_type', 'procurement.quick_purchase.posted')->count());
    }

    public function test_12_quick_purchase_history_detail_excludes_po_grn_updates_on_settlement_and_enforces_scope(): void
    {
        $ctx = $this->seedEnvironment();

        // 1. Create a PO + GRN on Branch A -> MUST NOT appear in Quick Purchase history
        $po = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->withHeader('X-Branch-ID', (string) $ctx['branchA'])
            ->postJson('/api/v2/procurement/orders', [
                'supplier_id' => $ctx['supplierId'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'ordered_qty' => 2, 'unit_price' => 10000]],
            ])
            ->assertStatus(201)
            ->json('data');

        $poGrn = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/procurement/receipts', [
                'purchase_order_id' => $po['id'],
                'warehouse_id' => $ctx['whShared'],
                'items' => [['purchase_order_item_id' => $po['items'][0]['id'], 'received_qty' => 2, 'unit_cost' => 10000]],
            ])
            ->assertStatus(201)
            ->json('data');

        // 2. Create Quick Purchase Cash (Branch A, whShared), Credit (Branch A, whShared), Partial (Branch B, whOnlyB)
        $qpCash = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/procurement/quick-purchases', [
                'client_purchase_uuid' => (string) Str::uuid(),
                'branch_id' => $ctx['branchA'],
                'purchase_date' => now()->toDateString(),
                'payment_method' => 'cash',
                'financial_account_id' => $ctx['cashAccountId'],
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 3, 'unit_price' => 10000]],
            ])
            ->assertStatus(201)
            ->json('data');

        $qpCredit = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/procurement/quick-purchases', [
                'client_purchase_uuid' => (string) Str::uuid(),
                'branch_id' => $ctx['branchA'],
                'supplier_id' => $ctx['supplierId'],
                'purchase_date' => now()->toDateString(),
                'payment_method' => 'credit',
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 5, 'unit_price' => 10000]],
            ])
            ->assertStatus(201)
            ->json('data');

        $qpPartialB = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/procurement/quick-purchases', [
                'client_purchase_uuid' => (string) Str::uuid(),
                'branch_id' => $ctx['branchB'],
                'warehouse_id' => $ctx['whOnlyB'],
                'supplier_id' => $ctx['supplierId'],
                'purchase_date' => now()->toDateString(),
                'payment_method' => 'partial',
                'financial_account_id' => $ctx['cashAccountId'],
                'paid_amount' => 15000,
                'items' => [['product_variant_id' => $ctx['variantId'], 'quantity' => 4, 'unit_price' => 10000]],
            ])
            ->assertStatus(201)
            ->json('data');

        // Owner sees 3 Quick Purchases, PO GRN excluded
        $listOwner = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/procurement/quick-purchases')
            ->assertStatus(200)
            ->json('data');
        $this->assertSame(3, (int) $listOwner['total']);
        $listedIds = array_column($listOwner['data'], 'id');
        $this->assertNotContains((int) $poGrn['id'], $listedIds);

        // Filter by payment_status=unpaid -> only qpCredit
        $listUnpaid = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/procurement/quick-purchases?payment_status=unpaid')
            ->assertStatus(200)
            ->json('data');
        $this->assertSame(1, (int) $listUnpaid['total']);
        $this->assertSame((int) $qpCredit['goods_receipt_id'], (int) $listUnpaid['data'][0]['id']);

        // Filter by branch_id=branchB & warehouse_id=whOnlyB -> only qpPartialB
        $listB = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/procurement/quick-purchases?branch_id=' . $ctx['branchB'] . '&warehouse_id=' . $ctx['whOnlyB'])
            ->assertStatus(200)
            ->json('data');
        $this->assertSame(1, (int) $listB['total']);
        $this->assertSame((int) $qpPartialB['goods_receipt_id'], (int) $listB['data'][0]['id']);

        // Settle 20.000 on qpCredit -> detail updates to partially_paid (paid 20k, remaining 30k, 1 payment, 2 journals)
        $pmId = DB::table('payment_methods')->insertGetId([
            'tenant_id' => $ctx['tenantId'],
            'code' => 'CASH',
            'name' => 'Tunai',
            'type' => 'cash',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $payableId = (int) DB::table('payables')
            ->where('tenant_id', $ctx['tenantId'])
            ->where('source_type', 'goods_receipt')
            ->where('source_id', $qpCredit['goods_receipt_id'])
            ->value('id');

        app(\App\Modules\Finance\Application\Services\AccountsPayableService::class)->settlePayment(
            tenantId: $ctx['tenantId'],
            payableId: $payableId,
            amount: 20000,
            paymentMethodId: $pmId,
            financialAccountId: $ctx['cashAccountId'],
            userId: $ctx['owner']->id
        );

        $detailCredit = $this->actingAs($ctx['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/procurement/quick-purchases/' . $qpCredit['goods_receipt_id'])
            ->assertStatus(200)
            ->json('data');

        $this->assertSame('partially_paid', $detailCredit['payment_status']);
        $this->assertEquals(50000.0, (float) $detailCredit['total_amount']);
        $this->assertEquals(20000.0, (float) $detailCredit['paid_amount']);
        $this->assertEquals(30000.0, (float) $detailCredit['remaining_amount']);
        $this->assertCount(1, $detailCredit['payments']);
        $this->assertCount(2, $detailCredit['journals']);

        // adminA (Branch A + whShared) sees only 2 items, cannot view qpPartialB detail (403)
        $listAdminA = $this->actingAs($ctx['adminA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/procurement/quick-purchases')
            ->assertStatus(200)
            ->json('data');
        $this->assertSame(2, (int) $listAdminA['total']);

        $this->actingAs($ctx['adminA'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/procurement/quick-purchases/' . $qpPartialB['goods_receipt_id'])
            ->assertStatus(403);

        // Tenant isolation: another tenant gets 404 on qpCash ID
        $otherTenant = $this->seedEnvironment();
        $crossTenantRes = $this->actingAs($otherTenant['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $otherTenant['tenantId'])
            ->getJson('/api/v2/procurement/quick-purchases/' . $qpCash['goods_receipt_id']);
        $this->assertContains($crossTenantRes->status(), [403, 404]);
    }
}
