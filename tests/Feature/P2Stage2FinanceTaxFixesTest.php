<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Finance\Application\Services\ExpenseService;
use App\Modules\Finance\Application\Services\StandardCoaService;
use App\Modules\Finance\Domain\Models\AccountMapping;
use App\Modules\Finance\Domain\Models\ChartOfAccount;
use App\Modules\Finance\Domain\Models\ExpenseCategory;
use App\Modules\Finance\Domain\Models\FinancialAccount;
use App\Modules\Finance\Domain\Models\JournalEntry;
use App\Modules\Tax\Application\Services\TransactionCalculationPipeline;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class P2Stage2FinanceTaxFixesTest extends TestCase
{
    use DatabaseTransactions;

    private function seedTenant(string $suffix): array
    {
        $owner = User::factory()->create([
            'email' => "owner-p2-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);
        $staff = User::factory()->create([
            'email' => "staff-p2-{$suffix}@example.test",
            'role' => 'admin',
            'status' => 'active',
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko P2 {$suffix}",
            'slug' => "toko-p2-{$suffix}",
            'business_code' => 'P2-' . strtoupper($suffix),
            'email' => "toko-p2-{$suffix}@example.test",
            'phone' => '081200000000',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'owner_user_id' => $owner->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branchId = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => "Cabang P2 {$suffix}",
            'branch_code' => "BRP2-{$suffix}",
            'branch_type' => 'store',
            'status' => 'active',
            'is_main_branch' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(StandardCoaService::class)->setupStandardAccounts($tenantId, $branchId);

        $cashAccount = FinancialAccount::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->firstOrFail();
        $cashAccount->update(['current_balance' => 500000]);

        return [
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'owner' => $owner,
            'staff' => $staff,
            'cash_account' => $cashAccount,
        ];
    }

    public function test_fin_10_and_11_expense_category_coa_mapping_and_approval_policy(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $f = $this->seedTenant($sfx);
        $expenseService = app(ExpenseService::class);
        $expenseService->ensureDefaultCategories($f['tenant_id']);

        $catListrik = ExpenseCategory::withoutGlobalScopes()
            ->where('tenant_id', $f['tenant_id'])
            ->where('code', 'EXP-LISTRIK')
            ->firstOrFail();

        $coaListrik = ChartOfAccount::withoutGlobalScopes()->create([
            'tenant_id' => $f['tenant_id'],
            'account_code' => '6-1200',
            'account_name' => 'Beban Listrik & Utilitas',
            'type' => 'expense',
            'normal_balance' => 'debit',
            'is_system' => false,
            'is_active' => true,
        ]);

        AccountMapping::withoutGlobalScopes()->create([
            'tenant_id' => $f['tenant_id'],
            'event_type' => 'expense_category:exp-listrik',
            'account_id' => $coaListrik->id,
            'description' => 'Mapping kategori listrik',
        ]);

        // FIN-11: Aktifkan approval pengeluaran >= 100.000
        DB::table('tenant_settings')->insert([
            'tenant_id' => $f['tenant_id'],
            'setting_key' => 'finance_settings',
            'setting_value' => json_encode([
                'require_expense_approval' => true,
                'expense_approval_threshold' => 100000,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $voucher = $expenseService->createExpenseVoucher(
            tenantId: $f['tenant_id'],
            branchId: $f['branch_id'],
            financialAccountId: $f['cash_account']->id,
            expenseDate: now()->toDateString(),
            items: [[
                'expense_category_id' => $catListrik->id,
                'description' => 'Tagihan PLN Bulan Ini',
                'amount' => 150000,
            ]],
            payeeName: 'PLN',
            userId: $f['staff']->id
        );

        // Status masih pending_approval & kas belum terpotong
        $this->assertEquals('pending_approval', $voucher->status);
        $this->assertNull($voucher->approved_by_user_id);
        $this->assertEquals(500000.0, (float) $f['cash_account']->fresh()->current_balance);

        // Pembuat non-owner tidak boleh self-approve
        $selfBlocked = false;
        try {
            $expenseService->approveExpenseVoucher($f['tenant_id'], $voucher->id, $f['staff']->id);
        } catch (RuntimeException $e) {
            $selfBlocked = true;
        }
        $this->assertTrue($selfBlocked);

        // Owner menyetujui -> kas terpotong & jurnal masuk ke COA 6-1200 (FIN-10)
        $approved = $expenseService->approveExpenseVoucher($f['tenant_id'], $voucher->id, $f['owner']->id);
        $this->assertEquals('paid', $approved->status);
        $this->assertEquals($f['owner']->id, (int) $approved->approved_by_user_id);
        $this->assertEquals(350000.0, (float) $f['cash_account']->fresh()->current_balance);

        $journal = JournalEntry::withoutGlobalScopes()
            ->with('lines')
            ->where('tenant_id', $f['tenant_id'])
            ->where('source_type', 'expense')
            ->where('source_id', $voucher->id)
            ->firstOrFail();

        $this->assertTrue(
            $journal->lines->contains(fn ($l) => (int) $l->account_id === $coaListrik->id && (float) $l->debit === 150000.0)
        );
    }

    public function test_fin_08_and_09_tax_pipeline_uses_calculation_settings_and_server_charge_taxability(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $f = $this->seedTenant($sfx);
        $pipeline = app(TransactionCalculationPipeline::class);

        // Aktifkan PPN 10% eksklusif
        DB::table('tenant_settings')->insert([
            'tenant_id' => $f['tenant_id'],
            'setting_key' => 'store_tax_settings',
            'setting_value' => json_encode([
                'tax_enabled' => true,
                'tax_rate' => 10,
                'tax_inclusive' => false,
                'rounding_mode' => 0,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // FIN-08: calculate_tax_after_discount = false (pajak dihitung dari subtotal sebelum diskon)
        DB::table('calculation_settings')->insert([
            'tenant_id' => $f['tenant_id'],
            'decimal_places_currency' => 2,
            'decimal_places_quantity' => 4,
            'tax_calculation_method' => 'total_level',
            'discount_calculation_method' => 'compound',
            'calculate_tax_after_discount' => false,
            'service_charge_taxable' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // FIN-09: Server menetapkan Service Charge is_taxable = true meski klien mengirim false
        $chargeTypeId = DB::table('additional_charge_types')->insertGetId([
            'tenant_id' => $f['tenant_id'],
            'code' => 'SVC-' . $sfx,
            'name' => 'Service Charge',
            'calculation_type' => 'fixed',
            'default_rate' => 0,
            'default_amount' => 5000,
            'is_taxable' => true,
            'is_mandatory' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $res = $pipeline->calculate(
            tenantId: $f['tenant_id'],
            items: [[
                'quantity' => 1,
                'unit_price' => 100000,
                'discount_amount' => 20000,
            ]],
            additionalCharges: [[
                'charge_type_id' => $chargeTypeId,
                'amount' => 10000,
                'is_taxable' => false, // Klien mencoba menonaktifkan pajak -> harus diabaikan oleh config server!
            ]],
            branchId: $f['branch_id']
        );

        // Pajak item = 10% x 100.000 (sebelum diskon) = 10.000
        // Pajak service charge = 10% x 10.000 (server is_taxable = true) = 1.000
        // Total pajak = 11.000
        $this->assertEquals(11000.0, (float) $res['tax_total']);
    }
}
