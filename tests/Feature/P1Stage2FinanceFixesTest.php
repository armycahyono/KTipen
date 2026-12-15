<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Finance\Application\Services\AccountsPayableService;
use App\Modules\Finance\Application\Services\AccountsReceivableService;
use App\Modules\Finance\Application\Services\GeneralLedgerService;
use App\Modules\Finance\Application\Services\StandardCoaService;
use App\Modules\Finance\Domain\Models\AccountingPeriod;
use App\Modules\Finance\Domain\Models\AccountMapping;
use App\Modules\Finance\Domain\Models\FinancialAccount;
use App\Modules\Finance\Domain\Models\JournalEntry;
use App\Modules\Finance\Domain\Models\Payable;
use App\Modules\Finance\Domain\Models\Receivable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class P1Stage2FinanceFixesTest extends TestCase
{
    use DatabaseTransactions;

    private function seedTenant(string $suffix, bool $withCoa = true): array
    {
        $owner = User::factory()->create([
            'email' => "owner-fin-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko FIN {$suffix}",
            'slug' => "toko-fin-{$suffix}",
            'business_code' => 'FIN-' . strtoupper($suffix),
            'email' => "toko-fin-{$suffix}@example.test",
            'phone' => '081200000000',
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

        $branchAId = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => "Cabang A {$suffix}",
            'branch_code' => "FINA-{$suffix}",
            'branch_type' => 'store',
            'status' => 'active',
            'is_main_branch' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branchBId = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => "Cabang B {$suffix}",
            'branch_code' => "FINB-{$suffix}",
            'branch_type' => 'store',
            'status' => 'active',
            'is_main_branch' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cashMethodId = DB::table('payment_methods')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => 'TRANSFER',
            'name' => 'Transfer Bank',
            'type' => 'bank_transfer',
            'is_cash' => false,
            'is_active' => true,
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $bankAccount = FinancialAccount::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'branch_id' => $branchAId,
            'account_code' => "BNK-{$suffix}",
            'account_name' => 'Bank Operasional',
            'account_type' => 'bank',
            'currency_code' => 'IDR',
            'current_balance' => 1000000,
            'is_active' => true,
        ]);

        if ($withCoa) {
            app(StandardCoaService::class)->setupStandardAccounts($tenantId, $branchAId);
        }

        return [
            'tenant_id' => $tenantId,
            'owner' => $owner,
            'branch_a_id' => $branchAId,
            'branch_b_id' => $branchBId,
            'payment_method_id' => $cashMethodId,
            'bank_account' => $bankAccount,
        ];
    }

    public function test_fin_01_ar_and_ap_payments_roll_back_when_coa_mapping_missing(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $f = $this->seedTenant($sfx, withCoa: false);

        $customerId = DB::table('customers')->insertGetId([
            'tenant_id' => $f['tenant_id'],
            'customer_code' => "CUST-{$sfx}",
            'name' => "Pelanggan {$sfx}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $supplierId = DB::table('suppliers')->insertGetId([
            'tenant_id' => $f['tenant_id'],
            'code' => "SUP-{$sfx}",
            'name' => "Supplier {$sfx}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $receivable = Receivable::withoutGlobalScopes()->create([
            'tenant_id' => $f['tenant_id'],
            'branch_id' => $f['branch_a_id'],
            'customer_id' => $customerId,
            'receivable_number' => "AR-{$sfx}",
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'original_amount' => 50000,
            'paid_amount' => 0,
            'remaining_amount' => 50000,
            'status' => 'unpaid',
        ]);

        $payable = Payable::withoutGlobalScopes()->create([
            'tenant_id' => $f['tenant_id'],
            'branch_id' => $f['branch_a_id'],
            'supplier_id' => $supplierId,
            'payable_number' => "AP-{$sfx}",
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'original_amount' => 40000,
            'paid_amount' => 0,
            'remaining_amount' => 40000,
            'status' => 'unpaid',
        ]);

        // Pastikan ensureDefaultAccountMappings tidak auto-seed COA pada skenario uji COA hilang ini
        $this->partialMock(\App\Modules\Finance\Application\Services\GeneralLedgerService::class, function ($mock) {
            $mock->shouldReceive('ensureDefaultAccountMappings')->andReturn([]);
        });

        // AR gagal & rollback
        $arThrown = false;
        try {
            app(AccountsReceivableService::class)->collectPayment(
                tenantId: $f['tenant_id'],
                receivableId: $receivable->id,
                amount: 20000,
                financialAccountId: $f['bank_account']->id,
                paymentMethodId: $f['payment_method_id'],
                userId: $f['owner']->id
            );
        } catch (RuntimeException $e) {
            $arThrown = true;
        }
        $this->assertTrue($arThrown);
        $this->assertEquals(50000.0, (float) $receivable->fresh()->remaining_amount);
        $this->assertEquals(1000000.0, (float) $f['bank_account']->fresh()->current_balance);

        // AP gagal & rollback
        $apThrown = false;
        try {
            app(AccountsPayableService::class)->settlePayment(
                tenantId: $f['tenant_id'],
                payableId: $payable->id,
                amount: 20000,
                financialAccountId: $f['bank_account']->id,
                paymentMethodId: $f['payment_method_id'],
                userId: $f['owner']->id
            );
        } catch (RuntimeException $e) {
            $apThrown = true;
        }
        $this->assertTrue($apThrown);
        $this->assertEquals(40000.0, (float) $payable->fresh()->remaining_amount);
        $this->assertEquals(1000000.0, (float) $f['bank_account']->fresh()->current_balance);
    }

    public function test_fin_02_03_07_bank_coa_mapping_distinct_ar_ap_sources_and_idempotency(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $f = $this->seedTenant($sfx, withCoa: true);

        $bankCoaId = (int) AccountMapping::withoutGlobalScopes()
            ->where('tenant_id', $f['tenant_id'])
            ->where('event_type', 'bank_account')
            ->value('account_id');

        $customerId = DB::table('customers')->insertGetId([
            'tenant_id' => $f['tenant_id'],
            'customer_code' => "CUST2-{$sfx}",
            'name' => "Pelanggan 2 {$sfx}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $supplierId = DB::table('suppliers')->insertGetId([
            'tenant_id' => $f['tenant_id'],
            'code' => "SUP2-{$sfx}",
            'name' => "Supplier 2 {$sfx}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $receivable = Receivable::withoutGlobalScopes()->create([
            'tenant_id' => $f['tenant_id'],
            'branch_id' => $f['branch_a_id'],
            'customer_id' => $customerId,
            'receivable_number' => "AR2-{$sfx}",
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'original_amount' => 50000,
            'paid_amount' => 0,
            'remaining_amount' => 50000,
            'status' => 'unpaid',
        ]);

        $payable = Payable::withoutGlobalScopes()->create([
            'tenant_id' => $f['tenant_id'],
            'branch_id' => $f['branch_a_id'],
            'supplier_id' => $supplierId,
            'payable_number' => "AP2-{$sfx}",
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'original_amount' => 40000,
            'paid_amount' => 0,
            'remaining_amount' => 40000,
            'status' => 'unpaid',
        ]);

        // FIN-03 + FIN-07: Pelunasan AR masuk rekening Bank -> source_type = receivable_payment & debit bank_account
        $arRes = app(AccountsReceivableService::class)->collectPayment(
            tenantId: $f['tenant_id'],
            receivableId: $receivable->id,
            amount: 30000,
            financialAccountId: $f['bank_account']->id,
            paymentMethodId: $f['payment_method_id'],
            userId: $f['owner']->id
        );
        $this->assertEquals('receivable_payment', $arRes['journal_entry']->source_type);
        $this->assertTrue(
            $arRes['journal_entry']->lines->contains(fn ($l) => (int) $l->account_id === $bankCoaId && (float) $l->debit === 30000.0)
        );

        // FIN-03 + FIN-07: Pembayaran AP parsial 2x dari rekening Bank -> masing-masing punya jurnal sendiri (payable_payment) & kredit bank_account
        $apRes1 = app(AccountsPayableService::class)->settlePayment(
            tenantId: $f['tenant_id'],
            payableId: $payable->id,
            amount: 15000,
            financialAccountId: $f['bank_account']->id,
            paymentMethodId: $f['payment_method_id'],
            userId: $f['owner']->id
        );
        $apRes2 = app(AccountsPayableService::class)->settlePayment(
            tenantId: $f['tenant_id'],
            payableId: $payable->id,
            amount: 10000,
            financialAccountId: $f['bank_account']->id,
            paymentMethodId: $f['payment_method_id'],
            userId: $f['owner']->id
        );

        $this->assertEquals('payable_payment', $apRes1['journal_entry']->source_type);
        $this->assertEquals('payable_payment', $apRes2['journal_entry']->source_type);
        $this->assertNotEquals($apRes1['journal_entry']->id, $apRes2['journal_entry']->id);
        $this->assertTrue(
            $apRes1['journal_entry']->lines->contains(fn ($l) => (int) $l->account_id === $bankCoaId && (float) $l->credit === 15000.0)
        );

        // FIN-02: Idempotency jurnal dengan source_type & source_id yang sama mengembalikan jurnal yang sama tanpa duplikasi
        $gl = app(GeneralLedgerService::class);
        $dupCheck = $gl->postJournal(
            tenantId: $f['tenant_id'],
            lines: [
                ['account_id' => $bankCoaId, 'debit' => 30000, 'credit' => 0],
                ['account_id' => (int) AccountMapping::withoutGlobalScopes()->where('tenant_id', $f['tenant_id'])->where('event_type', 'accounts_receivable')->value('account_id'), 'debit' => 0, 'credit' => 30000],
            ],
            entryType: 'auto',
            sourceType: 'receivable_payment',
            sourceId: $arRes['payment']->id,
            referenceNumber: 'DUP-TEST'
        );
        $this->assertEquals($arRes['journal_entry']->id, $dupCheck->id);
        $this->assertEquals(
            1,
            JournalEntry::withoutGlobalScopes()
                ->where('tenant_id', $f['tenant_id'])
                ->where('source_type', 'receivable_payment')
                ->where('source_id', $arRes['payment']->id)
                ->count()
        );
    }

    public function test_fin_04_accounting_period_prevents_overlapping_dates(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $f = $this->seedTenant($sfx, withCoa: false);

        AccountingPeriod::withoutGlobalScopes()->create([
            'tenant_id' => $f['tenant_id'],
            'period_name' => 'Jan 2030',
            'start_date' => '2030-01-01',
            'end_date' => '2030-01-31',
            'status' => 'open',
        ]);

        $this->expectException(RuntimeException::class);
        AccountingPeriod::withoutGlobalScopes()->create([
            'tenant_id' => $f['tenant_id'],
            'period_name' => 'Overlap Jan-Feb 2030',
            'start_date' => '2030-01-15',
            'end_date' => '2030-02-15',
            'status' => 'open',
        ]);
    }

    public function test_fin_05_06_report_branch_access_and_tax_no_tenant_1_fallback(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $f = $this->seedTenant($sfx, withCoa: true);

        $cashierA = User::factory()->create([
            'email' => "kasir-fin-{$sfx}@example.test",
            'role' => 'cashier',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $f['tenant_id'],
            'user_id' => $cashierA->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_branch_access')->insert([
            'tenant_id' => $f['tenant_id'],
            'user_id' => $cashierA->id,
            'branch_id' => $f['branch_a_id'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // FIN-05: Kasir Cabang A mencoba query laporan Cabang B -> 403
        $this->actingAs($cashierA, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $f['tenant_id'])
            ->getJson('/api/v2/reporting/dashboard?branch_id=' . $f['branch_b_id'])
            ->assertStatus(403);

        $this->actingAs($cashierA, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $f['tenant_id'])
            ->getJson('/api/v2/finance/reports/profit-and-loss?branch_id=' . $f['branch_b_id'])
            ->assertStatus(403);

        // FIN-06: User tanpa tenant ke /api/v2/tax/calculate -> 400 (tanpa fallback ke tenant 1)
        $orphan = User::factory()->create([
            'email' => "orphan-tax-{$sfx}@example.test",
            'role' => 'admin',
            'status' => 'active',
        ]);
        $this->actingAs($orphan, 'sanctum')
            ->withoutHeaders(['X-Tenant-ID', 'X-Branch-ID'])
            ->postJson('/api/v2/tax/calculate', [
                'items' => [['quantity' => 1, 'unit_price' => 10000]],
            ])
            ->assertStatus(400);
    }
}
