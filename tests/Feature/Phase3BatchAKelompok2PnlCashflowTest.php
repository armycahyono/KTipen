<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Finance\Application\Services\GeneralLedgerService;
use App\Modules\Finance\Application\Services\StandardCoaService;
use App\Modules\Finance\Domain\Models\ChartOfAccount;
use App\Modules\Finance\Domain\Models\FinancialAccount;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase3BatchAKelompok2PnlCashflowTest extends TestCase
{
    use DatabaseTransactions;

    private function seedTenant(): array
    {
        $suffix = substr(md5((string) microtime(true)), 0, 6);

        $owner = User::factory()->create([
            'email' => "owner-p3k2-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Tenant K2 {$suffix}",
            'slug' => "tenant-k2-{$suffix}",
            'business_code' => 'K2-' . strtoupper($suffix),
            'email' => "k2-{$suffix}@example.test",
            'phone' => '0812000099',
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

        $branchId = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Cabang Utama K2',
            'branch_code' => "BK2-{$suffix}",
            'branch_type' => 'store',
            'status' => 'active',
            'is_main_branch' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $warehouseId = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'warehouse_code' => "WHK2-{$suffix}",
            'name' => 'Gudang K2',
            'warehouse_type' => 'sales',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $planId = DB::table('subscription_plans')->where('code', 'ENTERPRISE')->value('id');
        if (!$planId) {
            $planId = DB::table('subscription_plans')->insertGetId([
                'code' => 'ENTERPRISE',
                'name' => 'Enterprise',
                'price_monthly' => 0,
                'price_yearly' => 0,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('tenant_subscriptions')->insert([
            'tenant_id' => $tenantId,
            'subscription_plan_id' => $planId,
            'status' => 'active',
            'billing_cycle' => 'monthly',
            'start_date' => now()->subDay(),
            'end_date' => now()->addMonth(),
            'auto_renew' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(StandardCoaService::class)->setupStandardAccounts($tenantId, $branchId);
        app(GeneralLedgerService::class)->ensureDefaultAccountMappings($tenantId);

        $cashMethodId = DB::table('payment_methods')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => 'CASH',
            'name' => 'Tunai',
            'type' => 'cash',
            'is_cash' => true,
            'is_active' => true,
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $finAccount = FinancialAccount::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('account_type', 'cash')
            ->firstOrFail();

        return compact('suffix', 'owner', 'tenantId', 'branchId', 'warehouseId', 'cashMethodId', 'finAccount');
    }

    public function test_profit_and_loss_classifies_cogs_5_1xxx_separately_from_5_2xxx_and_6_xxxx(): void
    {
        $env = $this->seedTenant();
        $tenantId = $env['tenantId'];
        $branchId = $env['branchId'];
        $glService = app(GeneralLedgerService::class);

        $cashCoa = ChartOfAccount::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('account_code', '1-1100')->firstOrFail();
        $revCoa = ChartOfAccount::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('account_code', '4-1100')->firstOrFail();
        $cogsCoa = ChartOfAccount::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('account_code', '5-1100')->firstOrFail();
        $adjCoa = ChartOfAccount::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('account_code', '5-2900')->firstOrFail();
        $opexCoa = ChartOfAccount::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('account_code', '6-1100')->firstOrFail();

        $packCoa = ChartOfAccount::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'account_code' => '5-2100',
            'account_name' => 'Beban Pengemasan',
            'type' => 'expense',
            'normal_balance' => 'debit',
            'is_system' => false,
            'is_active' => true,
        ]);

        $today = now()->toDateString();

        // Revenue = 1.000.000
        $glService->postJournal(
            tenantId: $tenantId,
            lines: [
                ['account_id' => $cashCoa->id, 'debit' => 1000000, 'credit' => 0],
                ['account_id' => $revCoa->id, 'debit' => 0, 'credit' => 1000000],
            ],
            entryType: 'manual',
            sourceType: 'manual',
            sourceId: 1,
            referenceNumber: 'REV-' . $env['suffix'],
            description: 'Pendapatan',
            branchId: $branchId,
            userId: $env['owner']->id,
            entryDate: $today
        );

        // HPP (5-1100) = 400.000, Selisih Persediaan (5-2900) = 50.000, Kemasan (5-2100) = 25.000, Opex (6-1100) = 100.000
        $glService->postJournal(
            tenantId: $tenantId,
            lines: [
                ['account_id' => $cogsCoa->id, 'debit' => 400000, 'credit' => 0],
                ['account_id' => $adjCoa->id, 'debit' => 50000, 'credit' => 0],
                ['account_id' => $packCoa->id, 'debit' => 25000, 'credit' => 0],
                ['account_id' => $opexCoa->id, 'debit' => 100000, 'credit' => 0],
                ['account_id' => $cashCoa->id, 'debit' => 0, 'credit' => 575000],
            ],
            entryType: 'manual',
            sourceType: 'manual',
            sourceId: 2,
            referenceNumber: 'EXP-' . $env['suffix'],
            description: 'Beban dan HPP',
            branchId: $branchId,
            userId: $env['owner']->id,
            entryDate: $today
        );

        $res = $this->actingAs($env['owner'], 'sanctum')
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->getJson("/api/v2/finance/reports/profit-and-loss?start_date={$today}&end_date={$today}")
            ->assertOk();

        $data = $res->json('data');
        $this->assertEquals(1000000.0, (float) $data['revenues']['total']);
        $this->assertEquals(400000.0, (float) $data['cost_of_goods_sold']['total']);
        $this->assertEquals(600000.0, (float) $data['gross_profit']);
        $this->assertEquals(175000.0, (float) $data['operating_expenses']['total']);
        $this->assertEquals(425000.0, (float) $data['net_profit']);
    }

    public function test_cashflow_aggregates_over_150_rows_without_truncation(): void
    {
        $env = $this->seedTenant();
        $tenantId = $env['tenantId'];
        $today = now()->toDateString();

        $salesInsert = [];
        for ($i = 1; $i <= 160; $i++) {
            $salesInsert[] = [
                'tenant_id' => $tenantId,
                'branch_id' => $env['branchId'],
                'warehouse_id' => $env['warehouseId'],
                'user_id' => $env['owner']->id,
                'invoice_number' => sprintf('INV-CF-%s-%04d', $env['suffix'], $i),
                'sale_date' => now(),
                'order_type' => 'pos',
                'subtotal' => 10000,
                'discount_amount' => 0,
                'tax_amount' => 0,
                'additional_charges_amount' => 0,
                'rounding_amount' => 0,
                'grand_total' => 10000,
                'paid_amount' => 10000,
                'change_amount' => 0,
                'payment_status' => 'paid',
                'status' => 'completed',
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        DB::table('sales')->insert($salesInsert);

        $res = $this->actingAs($env['owner'], 'sanctum')
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->getJson("/api/v2/reporting/center?report=finance_cashflow&start_date={$today}&end_date={$today}")
            ->assertOk();

        $cashflow = $res->json('data');
        $kpis = collect($cashflow['kpis'])->keyBy('label');

        // 160 x 10.000 = 1.600.000 (tidak boleh terpotong di 150 x 10.000 = 1.500.000)
        $this->assertEquals(1600000.0, (float) $kpis['Total Kas Masuk']['value']);
        $this->assertCount(150, $cashflow['rows']);
    }

    public function test_cashflow_excludes_change_includes_ar_without_double_count_and_includes_return_refund(): void
    {
        $env = $this->seedTenant();
        $tenantId = $env['tenantId'];
        $today = now()->toDateString();

        $customerId = DB::table('customers')->insertGetId([
            'tenant_id' => $tenantId,
            'customer_code' => 'CUST-CF-' . $env['suffix'],
            'name' => 'Pelanggan Cashflow',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Sale 1: grand_total 100.000, bayar tunai 150.000, kembalian 50.000 (kas masuk bersih = 100.000)
        $sale1Id = DB::table('sales')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $env['branchId'],
            'warehouse_id' => $env['warehouseId'],
            'user_id' => $env['owner']->id,
            'customer_id' => $customerId,
            'invoice_number' => 'INV-CF1-' . $env['suffix'],
            'sale_date' => now(),
            'order_type' => 'pos',
            'subtotal' => 100000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'additional_charges_amount' => 0,
            'rounding_amount' => 0,
            'grand_total' => 100000,
            'paid_amount' => 150000,
            'change_amount' => 50000,
            'payment_status' => 'paid',
            'status' => 'completed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $pay1Id = DB::table('payments')->insertGetId([
            'tenant_id' => $tenantId,
            'payment_number' => 'PAY-CF1-' . $env['suffix'],
            'payment_method_id' => $env['cashMethodId'],
            'payment_date' => now(),
            'tender_amount' => 150000,
            'change_amount' => 50000,
            'net_amount' => 100000,
            'payment_type' => 'sale',
            'status' => 'completed',
            'idempotency_key' => (string) Str::uuid(),
            'user_id' => $env['owner']->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('payment_allocations')->insert([
            'tenant_id' => $tenantId,
            'payment_id' => $pay1Id,
            'allocatable_type' => 'sale',
            'allocatable_id' => $sale1Id,
            'amount' => 100000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Sale 2: Kredit 200.000, DP awal 50.000, lalu pelunasan piutang 150.000
        // sales.paid_amount terupdate menjadi 200.000 oleh collectPayment
        $sale2Id = DB::table('sales')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $env['branchId'],
            'warehouse_id' => $env['warehouseId'],
            'user_id' => $env['owner']->id,
            'customer_id' => $customerId,
            'invoice_number' => 'INV-CF2-' . $env['suffix'],
            'sale_date' => now(),
            'order_type' => 'pos',
            'subtotal' => 200000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'additional_charges_amount' => 0,
            'rounding_amount' => 0,
            'grand_total' => 200000,
            'paid_amount' => 200000,
            'change_amount' => 0,
            'payment_status' => 'paid',
            'status' => 'completed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $pay2Id = DB::table('payments')->insertGetId([
            'tenant_id' => $tenantId,
            'payment_number' => 'PAY-CF2-' . $env['suffix'],
            'payment_method_id' => $env['cashMethodId'],
            'payment_date' => now(),
            'tender_amount' => 50000,
            'change_amount' => 0,
            'net_amount' => 50000,
            'payment_type' => 'sale',
            'status' => 'completed',
            'idempotency_key' => (string) Str::uuid(),
            'user_id' => $env['owner']->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('payment_allocations')->insert([
            'tenant_id' => $tenantId,
            'payment_id' => $pay2Id,
            'allocatable_type' => 'sale',
            'allocatable_id' => $sale2Id,
            'amount' => 50000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $receivableId = DB::table('receivables')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $env['branchId'],
            'customer_id' => $customerId,
            'sale_id' => $sale2Id,
            'receivable_number' => 'AR-CF-' . $env['suffix'],
            'source_type' => 'sale',
            'source_id' => $sale2Id,
            'original_amount' => 150000,
            'paid_amount' => 150000,
            'remaining_amount' => 0,
            'issue_date' => $today,
            'due_date' => $today,
            'status' => 'paid',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('financial_transactions')->insert([
            'tenant_id' => $tenantId,
            'financial_account_id' => $env['finAccount']->id,
            'transaction_number' => 'TX-AR-CF-' . $env['suffix'],
            'transaction_date' => now(),
            'direction' => 'in',
            'amount' => 150000,
            'balance_after' => 150000,
            'source_type' => 'receivable_payment',
            'source_id' => $receivableId,
            'notes' => 'Pelunasan AR',
            'created_by_user_id' => $env['owner']->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Retur Penjualan dengan refund tunai 30.000
        $returnId = DB::table('sales_returns')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $env['branchId'],
            'sale_id' => $sale1Id,
            'return_number' => 'RET-CF-' . $env['suffix'],
            'return_date' => now(),
            'total_refund_amount' => 30000,
            'reason' => 'Rusak',
            'status' => 'completed',
            'processed_by_user_id' => $env['owner']->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('financial_transactions')->insert([
            'tenant_id' => $tenantId,
            'financial_account_id' => $env['finAccount']->id,
            'transaction_number' => 'TX-RET-CF-' . $env['suffix'],
            'transaction_date' => now(),
            'direction' => 'out',
            'amount' => 30000,
            'balance_after' => 120000,
            'source_type' => 'sales_return',
            'source_id' => $returnId,
            'notes' => 'Refund Retur',
            'created_by_user_id' => $env['owner']->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $res = $this->actingAs($env['owner'], 'sanctum')
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->getJson("/api/v2/reporting/center?report=finance_cashflow&start_date={$today}&end_date={$today}")
            ->assertOk();

        $cashflow = $res->json('data');
        $kpis = collect($cashflow['kpis'])->keyBy('label');

        // Kas masuk = 100.000 (Sale 1 tanpa kembalian) + 50.000 (DP Sale 2) + 150.000 (Pelunasan AR) = 300.000
        $this->assertEquals(300000.0, (float) $kpis['Total Kas Masuk']['value']);
        // Kas keluar = 30.000 (Refund retur)
        $this->assertEquals(30000.0, (float) $kpis['Total Kas Keluar']['value']);
        // Arus kas bersih = 270.000
        $this->assertEquals(270000.0, (float) $kpis['Arus Kas Bersih']['value']);
    }
}
