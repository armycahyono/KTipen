<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ExpenseVoucherAndBankReconciliationTest extends TestCase
{
    use DatabaseTransactions;

    protected string $token;
    protected int $tenantId = 1;
    protected int $branchId = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::where('email', 'owner@salampos.id')->first()
            ?? User::where('tenant_id', $this->tenantId)->whereIn('role', ['owner', 'admin'])->firstOrFail();

        $this->tenantId = (int) ($user->tenant_id ?? 1);
        $this->token = $user->createToken('test-expense-recon')->plainTextToken;
    }

    /**
     * Test 1: Menampilkan kategori beban operasional default
     */
    public function test_can_list_and_auto_seed_expense_categories(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/finance/expense-categories');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $categories = $response->json('data');
        $this->assertIsArray($categories);
        $this->assertGreaterThanOrEqual(5, count($categories));
        $this->assertNotEmpty($categories[0]['code']);
    }

    /**
     * Test 2: Menerbitkan voucher beban operasional, memotong saldo kas/bank, dan posting jurnal double-entry
     */
    public function test_can_create_expense_voucher_and_deduct_account_balance(): void
    {
        // Pastikan akun kas ada dan memiliki saldo
        $account = DB::table('financial_accounts')
            ->where('tenant_id', $this->tenantId)
            ->first();

        if (!$account) {
            $accountId = DB::table('financial_accounts')->insertGetId([
                'tenant_id' => $this->tenantId,
                'account_code' => 'ACC-KAS-01',
                'account_name' => 'Kas Operasional Toko',
                'account_type' => 'cash',
                'current_balance' => 5000000.0,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $initialBalance = 5000000.0;
        } else {
            $accountId = $account->id;
            $initialBalance = (float) $account->current_balance;
            if ($initialBalance < 1000000) {
                DB::table('financial_accounts')->where('id', $accountId)->update(['current_balance' => 5000000.0]);
                $initialBalance = 5000000.0;
            }
        }

        // Ambil kategori beban pertama
        $category = DB::table('expense_categories')->where('tenant_id', $this->tenantId)->first();
        $categoryId = $category ? $category->id : 1;

        // 1. Post expense voucher
        $expenseRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/finance/expenses', [
                'financial_account_id' => $accountId,
                'expense_date' => now()->toDateString(),
                'payee_name' => 'PT PLN Persero Distribusi',
                'notes' => 'Pembayaran tagihan listrik operasional toko bulan ini',
                'items' => [
                    [
                        'expense_category_id' => $categoryId,
                        'description' => 'Tagihan listrik ruko toko lantai 1 & 2',
                        'amount' => 350000.0,
                    ],
                ],
            ]);

        $expenseRes->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.status', 'paid');

        $expenseData = $expenseRes->json('data');
        $this->assertNotEmpty($expenseData['expense_number']);
        $this->assertEquals(350000.0, (float) $expenseData['total_amount']);

        // 2. Verifikasi saldo akun kas terpotong
        $updatedBalance = (float) DB::table('financial_accounts')
            ->where('id', $accountId)
            ->value('current_balance');

        $this->assertEquals($initialBalance - 350000.0, $updatedBalance);

        // 3. Verifikasi catatan di Universal Cash Book (financial_transactions)
        $tx = DB::table('financial_transactions')
            ->where('tenant_id', $this->tenantId)
            ->where('source_type', 'expense')
            ->where('source_id', $expenseData['id'])
            ->first();

        $this->assertNotNull($tx);
        $this->assertEquals(350000.0, (float) $tx->amount);
        $this->assertEquals('out', $tx->direction);

        // 4. Verifikasi query daftar expenses (GET /api/v2/finance/expenses)
        $listRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/finance/expenses');

        $listRes->assertStatus(200)
            ->assertJsonPath('status', 'success');
        $this->assertNotEmpty($listRes->json('data.data'));
    }

    /**
     * Test 3: Membuat sesi rekonsiliasi bank dan menghitung selisih matematis
     */
    public function test_can_create_bank_reconciliation(): void
    {
        $featId = DB::table('features')->where('feature_key', 'accounting.bank_reconciliation')->value('id');
        if ($featId) {
            DB::table('tenant_entitlement_overrides')->updateOrInsert(
                ['tenant_id' => $this->tenantId, 'feature_id' => $featId, 'target_key' => 'accounting.bank_reconciliation'],
                ['override_type' => 'feature_grant', 'reason' => 'Test bank rec', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]
            );
            \Illuminate\Support\Facades\Cache::flush();
        }

        $account = DB::table('financial_accounts')
            ->where('tenant_id', $this->tenantId)
            ->first();

        $accountId = $account ? $account->id : 1;
        $bookBalance = (float) ($account ? $account->current_balance : 4650000.0);

        // Simulasi rekening koran bank dengan saldo persis sama (balanced)
        $recRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/finance/reconciliations', [
                'financial_account_id' => $accountId,
                'statement_date' => now()->toDateString(),
                'statement_balance' => $bookBalance,
                'notes' => 'Rekonsiliasi akhir bulan rekening koran BCA',
            ]);

        $recRes->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.status', 'reconciled');

        $recData = $recRes->json('data');
        $this->assertNotEmpty($recData['reconciliation_number']);
        $this->assertEquals(0.0, (float) $recData['difference']);

        // Verifikasi riwayat rekonsiliasi bank (GET /api/v2/finance/reconciliations)
        $listRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/finance/reconciliations');

        $listRes->assertStatus(200)
            ->assertJsonPath('status', 'success');
        $this->assertNotEmpty($listRes->json('data.data'));
    }
}
