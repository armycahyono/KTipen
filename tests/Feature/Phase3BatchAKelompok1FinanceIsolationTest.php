<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Finance\Application\Services\StandardCoaService;
use App\Modules\Finance\Domain\Models\ChartOfAccount;
use App\Modules\Finance\Domain\Models\Expense;
use App\Modules\Finance\Domain\Models\ExpenseCategory;
use App\Modules\Finance\Domain\Models\FinancialAccount;
use App\Modules\Finance\Domain\Models\FinancialTransaction;
use App\Modules\Finance\Domain\Models\JournalEntry;
use App\Modules\Finance\Domain\Models\Payable;
use App\Modules\Finance\Domain\Models\Receivable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase3BatchAKelompok1FinanceIsolationTest extends TestCase
{
    use DatabaseTransactions;

    private function seedEnvironment(): array
    {
        $suffix = substr(md5((string) microtime(true)), 0, 6);

        $owner1 = User::factory()->create([
            'email' => "owner1-p3a-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);
        $owner2 = User::factory()->create([
            'email' => "owner2-p3a-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);

        $tenant1Id = DB::table('tenants')->insertGetId([
            'name' => "Tenant Satu {$suffix}",
            'slug' => "tenant-satu-{$suffix}",
            'business_code' => 'T1-' . strtoupper($suffix),
            'email' => "t1-{$suffix}@example.test",
            'phone' => '0811000001',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'owner_user_id' => $owner1->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $tenant2Id = DB::table('tenants')->insertGetId([
            'name' => "Tenant Dua {$suffix}",
            'slug' => "tenant-dua-{$suffix}",
            'business_code' => 'T2-' . strtoupper($suffix),
            'email' => "t2-{$suffix}@example.test",
            'phone' => '0811000002',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'owner_user_id' => $owner2->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branch1A = DB::table('branches')->insertGetId([
            'tenant_id' => $tenant1Id,
            'name' => 'Cabang 1A',
            'branch_code' => "B1A-{$suffix}",
            'branch_type' => 'store',
            'status' => 'active',
            'is_main_branch' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branch1B = DB::table('branches')->insertGetId([
            'tenant_id' => $tenant1Id,
            'name' => 'Cabang 1B',
            'branch_code' => "B1B-{$suffix}",
            'branch_type' => 'store',
            'status' => 'active',
            'is_main_branch' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branch2A = DB::table('branches')->insertGetId([
            'tenant_id' => $tenant2Id,
            'name' => 'Cabang 2A',
            'branch_code' => "B2A-{$suffix}",
            'branch_type' => 'store',
            'status' => 'active',
            'is_main_branch' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $admin1A = User::factory()->create([
            'email' => "admin1a-p3a-{$suffix}@example.test",
            'role' => 'admin',
            'status' => 'active',
        ]);

        foreach ([[$tenant1Id, $owner1->id], [$tenant1Id, $admin1A->id], [$tenant2Id, $owner2->id]] as [$tid, $uid]) {
            DB::table('tenant_users')->insert([
                'tenant_id' => $tid,
                'user_id' => $uid,
                'membership_status' => 'active',
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // admin1A hanya boleh mengakses branch1A
        DB::table('user_branch_access')->insert([
            'tenant_id' => $tenant1Id,
            'user_id' => $admin1A->id,
            'branch_id' => $branch1A,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->grantEnterpriseSubscription($tenant1Id);
        $this->grantEnterpriseSubscription($tenant2Id);

        $coaService = app(StandardCoaService::class);
        $coaService->setupStandardAccounts($tenant1Id, $branch1A);
        $coaService->setupStandardAccounts($tenant2Id, $branch2A);

        $pm1 = DB::table('payment_methods')->insertGetId([
            'tenant_id' => $tenant1Id,
            'code' => 'CASH',
            'name' => 'Tunai',
            'type' => 'cash',
            'is_cash' => true,
            'is_active' => true,
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $acc1A = FinancialAccount::withoutGlobalScopes()->create([
            'tenant_id' => $tenant1Id,
            'branch_id' => $branch1A,
            'account_code' => "KAS-1A-{$suffix}",
            'account_name' => 'Kas Cabang 1A',
            'account_type' => 'cash',
            'currency_code' => 'IDR',
            'current_balance' => 5000000,
            'is_active' => true,
        ]);

        $acc1B = FinancialAccount::withoutGlobalScopes()->create([
            'tenant_id' => $tenant1Id,
            'branch_id' => $branch1B,
            'account_code' => "KAS-1B-{$suffix}",
            'account_name' => 'Kas Cabang 1B',
            'account_type' => 'cash',
            'currency_code' => 'IDR',
            'current_balance' => 5000000,
            'is_active' => true,
        ]);

        $acc1Shared = FinancialAccount::withoutGlobalScopes()->create([
            'tenant_id' => $tenant1Id,
            'branch_id' => null,
            'account_code' => "BANK-SHARED-{$suffix}",
            'account_name' => 'Rekening Pusat Bersama',
            'account_type' => 'bank',
            'currency_code' => 'IDR',
            'current_balance' => 10000000,
            'is_active' => true,
        ]);

        return compact(
            'suffix',
            'owner1',
            'owner2',
            'admin1A',
            'tenant1Id',
            'tenant2Id',
            'branch1A',
            'branch1B',
            'branch2A',
            'pm1',
            'acc1A',
            'acc1B',
            'acc1Shared'
        );
    }

    private function grantEnterpriseSubscription(int $tenantId): void
    {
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
    }

    public function test_resolve_active_tenant_id_rejects_unauthorized_x_tenant_header(): void
    {
        $env = $this->seedEnvironment();

        $request = Request::create('/api/v2/finance/coa', 'GET');
        $request->headers->set('X-Tenant-ID', (string) $env['tenant2Id']);
        $this->app->instance('request', $request);

        /** @var User $admin1A */
        $admin1A = $env['admin1A'];
        $this->assertNull($admin1A->resolveActiveTenantId());

        $this->actingAs($admin1A, 'sanctum')
            ->withHeaders(['X-Tenant-ID' => (string) $env['tenant2Id']])
            ->getJson('/api/v2/finance/coa')
            ->assertStatus(403);
    }

    public function test_multi_tenant_user_uses_active_x_tenant_id_on_finance_endpoints(): void
    {
        $env = $this->seedEnvironment();
        /** @var User $owner1 */
        $owner1 = $env['owner1'];

        // Jadikan owner1 sebagai anggota aktif tenant2 juga
        DB::table('tenant_users')->insert([
            'tenant_id' => $env['tenant2Id'],
            'user_id' => $owner1->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $coaT2 = ChartOfAccount::withoutGlobalScopes()
            ->where('tenant_id', $env['tenant2Id'])
            ->where('account_code', '1-1100')
            ->firstOrFail();

        $res = $this->actingAs($owner1, 'sanctum')
            ->withHeaders(['X-Tenant-ID' => (string) $env['tenant2Id']])
            ->getJson('/api/v2/finance/coa');

        $res->assertOk();
        $ids = collect($res->json('data'))->pluck('id')->all();
        $this->assertContains($coaT2->id, $ids);
    }

    public function test_receivables_payables_and_shared_accounts_respect_branch_isolation(): void
    {
        $env = $this->seedEnvironment();
        /** @var User $admin1A */
        $admin1A = $env['admin1A'];

        $supplierId = DB::table('suppliers')->insertGetId([
            'tenant_id' => $env['tenant1Id'],
            'code' => 'SUP-' . $env['suffix'],
            'name' => 'Supplier Test',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $customerId = DB::table('customers')->insertGetId([
            'tenant_id' => $env['tenant1Id'],
            'customer_code' => 'CUST-' . $env['suffix'],
            'name' => 'Customer Test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $ar1A = Receivable::withoutGlobalScopes()->create([
            'tenant_id' => $env['tenant1Id'],
            'branch_id' => $env['branch1A'],
            'customer_id' => $customerId,
            'receivable_number' => 'AR-1A-' . $env['suffix'],
            'source_type' => 'manual',
            'source_id' => 1,
            'original_amount' => 100000,
            'paid_amount' => 0,
            'remaining_amount' => 100000,
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => 'unpaid',
        ]);

        $ar1B = Receivable::withoutGlobalScopes()->create([
            'tenant_id' => $env['tenant1Id'],
            'branch_id' => $env['branch1B'],
            'customer_id' => $customerId,
            'receivable_number' => 'AR-1B-' . $env['suffix'],
            'source_type' => 'manual',
            'source_id' => 2,
            'original_amount' => 200000,
            'paid_amount' => 0,
            'remaining_amount' => 200000,
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => 'unpaid',
        ]);

        $ap1A = Payable::withoutGlobalScopes()->create([
            'tenant_id' => $env['tenant1Id'],
            'branch_id' => $env['branch1A'],
            'supplier_id' => $supplierId,
            'payable_number' => 'AP-1A-' . $env['suffix'],
            'source_type' => 'manual',
            'source_id' => 1,
            'original_amount' => 150000,
            'paid_amount' => 0,
            'remaining_amount' => 150000,
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => 'unpaid',
        ]);

        $ap1B = Payable::withoutGlobalScopes()->create([
            'tenant_id' => $env['tenant1Id'],
            'branch_id' => $env['branch1B'],
            'supplier_id' => $supplierId,
            'payable_number' => 'AP-1B-' . $env['suffix'],
            'source_type' => 'manual',
            'source_id' => 2,
            'original_amount' => 250000,
            'paid_amount' => 0,
            'remaining_amount' => 250000,
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => 'unpaid',
        ]);

        $headers = ['X-Tenant-ID' => (string) $env['tenant1Id']];

        // List AR & AP hanya menampilkan cabang 1A
        $arList = $this->actingAs($admin1A, 'sanctum')->withHeaders($headers)->getJson('/api/v2/finance/receivables')->assertOk();
        $arIds = collect($arList->json('data.data'))->pluck('id')->all();
        $this->assertContains($ar1A->id, $arIds);
        $this->assertNotContains($ar1B->id, $arIds);

        $apList = $this->actingAs($admin1A, 'sanctum')->withHeaders($headers)->getJson('/api/v2/finance/payables')->assertOk();
        $apIds = collect($apList->json('data.data'))->pluck('id')->all();
        $this->assertContains($ap1A->id, $apIds);
        $this->assertNotContains($ap1B->id, $apIds);

        // Collect AR cabang 1B ditolak (403)
        $this->actingAs($admin1A, 'sanctum')->withHeaders($headers)
            ->postJson("/api/v2/finance/receivables/{$ar1B->id}/collect", [
                'amount' => 50000,
                'payment_method_id' => $env['pm1'],
                'financial_account_id' => $env['acc1A']->id,
            ])->assertStatus(403);

        // Collect AR cabang 1A ke rekening cabang 1B ditolak (403)
        $this->actingAs($admin1A, 'sanctum')->withHeaders($headers)
            ->postJson("/api/v2/finance/receivables/{$ar1A->id}/collect", [
                'amount' => 50000,
                'payment_method_id' => $env['pm1'],
                'financial_account_id' => $env['acc1B']->id,
            ])->assertStatus(403);

        // Collect AR cabang 1A ke rekening bersama (branch_id = null) BERHASIL
        $this->actingAs($admin1A, 'sanctum')->withHeaders($headers)
            ->postJson("/api/v2/finance/receivables/{$ar1A->id}/collect", [
                'amount' => 50000,
                'payment_method_id' => $env['pm1'],
                'financial_account_id' => $env['acc1Shared']->id,
            ])->assertOk();

        // Settle AP cabang 1B ditolak (403), settle AP cabang 1A via rekening bersama BERHASIL
        $this->actingAs($admin1A, 'sanctum')->withHeaders($headers)
            ->postJson("/api/v2/finance/payables/{$ap1B->id}/settle", [
                'amount' => 50000,
                'payment_method_id' => $env['pm1'],
                'financial_account_id' => $env['acc1A']->id,
            ])->assertStatus(403);

        $this->actingAs($admin1A, 'sanctum')->withHeaders($headers)
            ->postJson("/api/v2/finance/payables/{$ap1A->id}/settle", [
                'amount' => 50000,
                'payment_method_id' => $env['pm1'],
                'financial_account_id' => $env['acc1Shared']->id,
            ])->assertOk();
    }

    public function test_financial_accounts_and_transactions_allow_shared_accounts_and_block_other_branches(): void
    {
        $env = $this->seedEnvironment();
        /** @var User $admin1A */
        $admin1A = $env['admin1A'];
        $headers = ['X-Tenant-ID' => (string) $env['tenant1Id']];

        $tx1A = FinancialTransaction::withoutGlobalScopes()->create([
            'tenant_id' => $env['tenant1Id'],
            'financial_account_id' => $env['acc1A']->id,
            'transaction_number' => 'TX-1A-' . $env['suffix'],
            'transaction_date' => now(),
            'direction' => 'in',
            'amount' => 10000,
            'balance_after' => 5010000,
            'source_type' => 'other_income',
            'source_id' => 1,
        ]);

        $tx1B = FinancialTransaction::withoutGlobalScopes()->create([
            'tenant_id' => $env['tenant1Id'],
            'financial_account_id' => $env['acc1B']->id,
            'transaction_number' => 'TX-1B-' . $env['suffix'],
            'transaction_date' => now(),
            'direction' => 'in',
            'amount' => 20000,
            'balance_after' => 5020000,
            'source_type' => 'other_income',
            'source_id' => 2,
        ]);

        $txShared = FinancialTransaction::withoutGlobalScopes()->create([
            'tenant_id' => $env['tenant1Id'],
            'financial_account_id' => $env['acc1Shared']->id,
            'transaction_number' => 'TX-SH-' . $env['suffix'],
            'transaction_date' => now(),
            'direction' => 'in',
            'amount' => 30000,
            'balance_after' => 10030000,
            'source_type' => 'other_income',
            'source_id' => 3,
        ]);

        $accRes = $this->actingAs($admin1A, 'sanctum')->withHeaders($headers)
            ->getJson('/api/v2/finance/accounts')->assertOk();
        $accIds = collect($accRes->json('data'))->pluck('id')->all();
        $this->assertContains($env['acc1A']->id, $accIds);
        $this->assertContains($env['acc1Shared']->id, $accIds);
        $this->assertNotContains($env['acc1B']->id, $accIds);

        $txRes = $this->actingAs($admin1A, 'sanctum')->withHeaders($headers)
            ->getJson('/api/v2/finance/transactions')->assertOk();
        $txIds = collect($txRes->json('data.data'))->pluck('id')->all();
        $this->assertContains($tx1A->id, $txIds);
        $this->assertContains($txShared->id, $txIds);
        $this->assertNotContains($tx1B->id, $txIds);

        // Filter spesifik ke rekening cabang 1B ditolak (403)
        $this->actingAs($admin1A, 'sanctum')->withHeaders($headers)
            ->getJson('/api/v2/finance/transactions?financial_account_id=' . $env['acc1B']->id)
            ->assertStatus(403);
    }

    public function test_coa_is_tenant_wide_and_journal_and_expenses_enforce_branch_access_without_branch_1_fallback(): void
    {
        $env = $this->seedEnvironment();
        /** @var User $admin1A */
        $admin1A = $env['admin1A'];
        $headers = ['X-Tenant-ID' => (string) $env['tenant1Id']];

        // COA bersifat tenant-wide
        $this->actingAs($admin1A, 'sanctum')->withHeaders($headers)
            ->getJson('/api/v2/finance/coa')
            ->assertOk();

        $cashCoa = ChartOfAccount::withoutGlobalScopes()
            ->where('tenant_id', $env['tenant1Id'])
            ->where('account_code', '1-1100')
            ->firstOrFail();
        $opexCoa = ChartOfAccount::withoutGlobalScopes()
            ->where('tenant_id', $env['tenant1Id'])
            ->where('account_code', '6-1100')
            ->firstOrFail();

        // Jurnal manual ke cabang 1B ditolak (403)
        $this->actingAs($admin1A, 'sanctum')->withHeaders($headers)
            ->postJson('/api/v2/finance/journals', [
                'branch_id' => $env['branch1B'],
                'description' => 'Jurnal Cabang 1B',
                'lines' => [
                    ['account_id' => $opexCoa->id, 'debit' => 10000, 'credit' => 0],
                    ['account_id' => $cashCoa->id, 'debit' => 0, 'credit' => 10000],
                ],
            ])->assertStatus(403);

        $cat = ExpenseCategory::withoutGlobalScopes()->create([
            'tenant_id' => $env['tenant1Id'],
            'code' => 'EXP-TEST-' . $env['suffix'],
            'name' => 'Operasional Test',
            'is_active' => true,
        ]);

        // User admin tanpa penugasan cabang: storeExpense tanpa branch_id TIDAK fallback ke branch 1 (ditolak 422)
        $adminNoBranch = User::factory()->create([
            'email' => "admin-nobr-{$env['suffix']}@example.test",
            'role' => 'admin',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $env['tenant1Id'],
            'user_id' => $adminNoBranch->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($adminNoBranch, 'sanctum')->withHeaders($headers)
            ->postJson('/api/v2/finance/expenses', [
                'financial_account_id' => $env['acc1Shared']->id,
                'expense_date' => now()->toDateString(),
                'items' => [
                    ['expense_category_id' => $cat->id, 'description' => 'Beli ATK', 'amount' => 25000],
                ],
            ])->assertStatus(422);

        // storeExpense ke cabang 1B ditolak (403)
        $this->actingAs($admin1A, 'sanctum')->withHeaders($headers)
            ->postJson('/api/v2/finance/expenses', [
                'branch_id' => $env['branch1B'],
                'financial_account_id' => $env['acc1A']->id,
                'expense_date' => now()->toDateString(),
                'items' => [
                    ['expense_category_id' => $cat->id, 'description' => 'Beli ATK', 'amount' => 25000],
                ],
            ])->assertStatus(403);

        // storeExpense ke cabang 1A dengan rekening bersama (branch_id = null) BERHASIL
        $this->actingAs($admin1A, 'sanctum')->withHeaders($headers)
            ->postJson('/api/v2/finance/expenses', [
                'branch_id' => $env['branch1A'],
                'financial_account_id' => $env['acc1Shared']->id,
                'expense_date' => now()->toDateString(),
                'items' => [
                    ['expense_category_id' => $cat->id, 'description' => 'Beli ATK', 'amount' => 25000],
                ],
            ])->assertStatus(201);

        // Expense cabang 1B tersembunyi dari admin1A
        $exp1B = Expense::withoutGlobalScopes()->create([
            'tenant_id' => $env['tenant1Id'],
            'branch_id' => $env['branch1B'],
            'financial_account_id' => $env['acc1B']->id,
            'expense_number' => 'EXP-1B-' . $env['suffix'],
            'expense_date' => now()->toDateString(),
            'total_amount' => 50000,
            'status' => 'pending_approval',
            'created_by_user_id' => $env['owner1']->id,
        ]);

        $expList = $this->actingAs($admin1A, 'sanctum')->withHeaders($headers)
            ->getJson('/api/v2/finance/expenses')->assertOk();
        $expIds = collect($expList->json('data.data'))->pluck('id')->all();
        $this->assertNotContains($exp1B->id, $expIds);

        // Approve / Reject expense cabang 1B ditolak (403)
        $this->actingAs($admin1A, 'sanctum')->withHeaders($headers)
            ->postJson("/api/v2/finance/expenses/{$exp1B->id}/approve")
            ->assertStatus(403);
    }
}
