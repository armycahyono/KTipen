<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Finance\Application\Services\ExpenseService;
use App\Modules\Finance\Application\Services\GeneralLedgerService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class FinanceHardeningFase4Test extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;
    protected int $tenantId = 1;
    protected int $branchId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::where('email', 'admin@salampos.id')->firstOrFail();
        $this->branchId = (int) DB::table('branches')
            ->where('tenant_id', $this->tenantId)
            ->where('status', 'active')
            ->value('id');
    }

    public function test_post_journal_validates_lines_ownership_and_idempotency(): void
    {
        $gl = app(GeneralLedgerService::class);
        $hasOpenToday = DB::table('accounting_periods')
            ->where('tenant_id', $this->tenantId)
            ->where('start_date', '<=', now()->toDateString())
            ->where('end_date', '>=', now()->toDateString())
            ->exists();
        if (!$hasOpenToday) {
            DB::table('accounting_periods')->insert([
                'tenant_id' => $this->tenantId,
                'period_name' => 'Periode Test ' . now()->format('Y-m'),
                'start_date' => now()->startOfMonth()->toDateString(),
                'end_date' => now()->endOfMonth()->toDateString(),
                'status' => 'open',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $accounts = DB::table('chart_of_accounts')
            ->where('tenant_id', $this->tenantId)
            ->where('is_active', true)
            ->limit(2)
            ->pluck('id')
            ->all();

        if (count($accounts) < 2) {
            $this->markTestSkipped('COA tenant 1 belum tersedia.');
        }

        // FIN-07: Tolak debit negatif
        try {
            $gl->postJournal($this->tenantId, [
                ['account_id' => $accounts[0], 'debit' => -100, 'credit' => 0],
                ['account_id' => $accounts[1], 'debit' => 0, 'credit' => -100],
            ], 'manual', null, null, null, 'Negatif', $this->branchId, $this->admin->id);
            $this->fail('Seharusnya menolak nilai negatif.');
        } catch (InvalidArgumentException $e) {
            $this->assertTrue(true);
        }

        // FIN-07: Tolak baris debit & kredit sekaligus
        try {
            $gl->postJournal($this->tenantId, [
                ['account_id' => $accounts[0], 'debit' => 100, 'credit' => 100],
            ], 'manual', null, null, null, 'Debit+Kredit', $this->branchId, $this->admin->id);
            $this->fail('Seharusnya menolak debit dan kredit dalam 1 baris.');
        } catch (InvalidArgumentException $e) {
            $this->assertTrue(true);
        }

        // FIN-03: Tolak akun COA milik tenant lain
        $foreignAccId = (int) DB::table('chart_of_accounts')->where('tenant_id', '!=', $this->tenantId)->value('id');
        if ($foreignAccId > 0) {
            try {
                $gl->postJournal($this->tenantId, [
                    ['account_id' => $foreignAccId, 'debit' => 100, 'credit' => 0],
                    ['account_id' => $accounts[1], 'debit' => 0, 'credit' => 100],
                ], 'manual', null, null, null, 'Foreign COA', $this->branchId, $this->admin->id);
                $this->fail('Seharusnya menolak COA tenant lain.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('COA', $e->getMessage());
            }
        }

        // FIN-04: Idempotency berdasarkan (tenant_id, source_type, source_id)
        $sourceId = 999001;
        $first = $gl->postJournal($this->tenantId, [
            ['account_id' => $accounts[0], 'debit' => 50000, 'credit' => 0],
            ['account_id' => $accounts[1], 'debit' => 0, 'credit' => 50000],
        ], 'auto', 'test_idempotent_source', $sourceId, 'REF-1', 'Test Idempotent', $this->branchId, $this->admin->id);

        $second = $gl->postJournal($this->tenantId, [
            ['account_id' => $accounts[0], 'debit' => 50000, 'credit' => 0],
            ['account_id' => $accounts[1], 'debit' => 0, 'credit' => 50000],
        ], 'auto', 'test_idempotent_source', $sourceId, 'REF-1', 'Test Idempotent', $this->branchId, $this->admin->id);

        $this->assertEquals($first->id, $second->id);
    }

    public function test_expense_voucher_rolls_back_cash_balance_if_journal_fails(): void
    {
        $expenseService = app(ExpenseService::class);
        $account = DB::table('financial_accounts')
            ->where('tenant_id', $this->tenantId)
            ->where('current_balance', '>=', 50000)
            ->first();

        if (!$account) {
            $this->markTestSkipped('Tidak ada financial_account dengan saldo cukup.');
        }

        $categoryId = (int) DB::table('expense_categories')->where('tenant_id', $this->tenantId)->value('id');
        if ($categoryId <= 0) {
            $expenseService->ensureDefaultCategories($this->tenantId);
            $categoryId = (int) DB::table('expense_categories')->where('tenant_id', $this->tenantId)->value('id');
        }

        // Tutup periode hari ini untuk memaksa kegagalan jurnal
        $existingPeriodIds = DB::table('accounting_periods')
            ->where('tenant_id', $this->tenantId)
            ->where('start_date', '<=', now()->toDateString())
            ->where('end_date', '>=', now()->toDateString())
            ->pluck('id');

        if ($existingPeriodIds->isNotEmpty()) {
            DB::table('accounting_periods')->whereIn('id', $existingPeriodIds)->update(['status' => 'locked']);
        } else {
            DB::table('accounting_periods')->insert([
                'tenant_id' => $this->tenantId,
                'period_name' => 'Test Locked Period',
                'start_date' => now()->toDateString(),
                'end_date' => now()->toDateString(),
                'status' => 'locked',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $balanceBefore = (float) $account->current_balance;

        try {
            $expenseService->createExpenseVoucher(
                tenantId: $this->tenantId,
                branchId: $this->branchId,
                financialAccountId: (int) $account->id,
                expenseDate: now()->toDateString(),
                items: [['expense_category_id' => $categoryId, 'description' => 'Uji Atomik', 'amount' => 10000]],
                payeeName: 'PLN',
                notes: 'Test Rollback',
                userId: $this->admin->id
            );
            $this->fail('Seharusnya gagal karena periode terkunci.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('locked', $e->getMessage());
        }

        // FIN-02: Saldo kas tidak boleh berkurang bila jurnal gagal
        $balanceAfter = (float) DB::table('financial_accounts')->where('id', $account->id)->value('current_balance');
        $this->assertEquals($balanceBefore, $balanceAfter);
    }
}
