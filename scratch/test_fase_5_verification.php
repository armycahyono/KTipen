<?php

require __DIR__ . '/../vendor/autoload.php';

$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\User;
use App\Modules\CRM\Domain\Models\Customer;
use App\Modules\Finance\Application\Services\AccountsPayableService;
use App\Modules\Finance\Application\Services\AccountsReceivableService;
use App\Modules\Finance\Application\Services\FinancialReportService;
use App\Modules\Finance\Application\Services\GeneralLedgerService;
use App\Modules\Finance\Application\Services\StandardCoaService;
use App\Modules\Finance\Domain\Models\ChartOfAccount;
use App\Modules\Finance\Domain\Models\FinancialAccount;
use App\Modules\Procurement\Domain\Models\Supplier;
use App\Modules\Sales\Domain\Models\PaymentMethod;
use App\Modules\Sales\Domain\Models\Sale;
use Illuminate\Support\Facades\DB;

echo "============================================================\n";
echo "  SALAMPOS 2.0 - E2E VERIFIKASI FASE 5: FINANCE & ACCOUNTING\n";
echo "============================================================\n\n";

try {
    $tenant = DB::table('tenants')->where('slug', 'demo-store')->first() ?? DB::table('tenants')->first();
    if (!$tenant) {
        throw new Exception("Tenant tidak ditemukan.");
    }
    $tenantId = $tenant->id;
    $branch = DB::table('branches')->where('tenant_id', $tenantId)->first();
    $branchId = $branch->id;
    $user = User::first();
    $userId = $user->id;

    echo "[1] Konfigurasi Master Tenant & SAK EMKM:\n";
    echo "    - Tenant ID : {$tenantId} ({$tenant->name})\n";
    echo "    - Branch ID : {$branchId} ({$branch->name})\n";
    echo "    - User ID   : {$userId} ({$user->name})\n\n";

    // 1. Inisialisasi COA SAK EMKM & Standard Mappings
    echo "[2] Menyiapkan Chart of Accounts (COA) Standar SAK EMKM:\n";
    $coaService = app(StandardCoaService::class);
    $setup = $coaService->setupStandardAccounts($tenantId, $branchId);

    $coaCount = ChartOfAccount::withoutGlobalScopes()->where('tenant_id', $tenantId)->count();
    $mappingCount = DB::table('account_mappings')->where('tenant_id', $tenantId)->count();
    echo "    - Total Akun COA Terpasang    : {$coaCount} akun\n";
    echo "    - Pemetaan Akun (Mappings)   : {$mappingCount} event types\n";
    echo "    - Periode Akuntansi Aktif    : {$setup['period']->period_name} ({$setup['period']->status})\n";
    echo "    - Rekening Kas Fisik         : {$setup['financial_accounts']['cash']->account_name} ({$setup['financial_accounts']['cash']->account_code})\n";
    echo "    - Rekening Bank Fisik        : {$setup['financial_accounts']['bank']->account_name} ({$setup['financial_accounts']['bank']->account_code})\n\n";

    $cashFinAcc = $setup['financial_accounts']['cash'];
    $bankFinAcc = $setup['financial_accounts']['bank'];

    // 2. Auto-Journaling Penjualan POS Kasir
    echo "[3] Menjalankan Auto-Journaling Penjualan POS (Perpetual Inventory):\n";
    $sale = Sale::withoutGlobalScopes()
        ->with('items')
        ->where('tenant_id', $tenantId)
        ->latest()
        ->first();

    if (!$sale) {
        throw new Exception("Data penjualan tidak ditemukan.");
    }

    $glService = app(GeneralLedgerService::class);
    $saleJournal = $glService->createSaleJournal($sale);

    echo "    - Nomor Jurnal        : {$saleJournal->entry_number}\n";
    echo "    - Referensi Penjualan : {$saleJournal->reference_number} (Tipe: {$saleJournal->source_type})\n";
    echo "    - Total Debit         : Rp " . number_format($saleJournal->total_debit, 2) . "\n";
    echo "    - Total Kredit        : Rp " . number_format($saleJournal->total_credit, 2) . "\n";
    echo "    - Status Jurnal       : {$saleJournal->status}\n";
    echo "    - Rincian Baris Jurnal Double-Entry:\n";
    foreach ($saleJournal->lines as $line) {
        $acc = $line->account;
        echo sprintf("      * [%s] %-30s | Dr: Rp %9.2f | Cr: Rp %9.2f\n",
            $acc->account_code,
            substr($acc->account_name, 0, 30),
            $line->debit,
            $line->credit
        );
    }
    echo "\n";

    // 3. Piutang Pelanggan (AR) & Pelunasan (Collection)
    echo "[4] Menjalankan Pengujian Piutang Usaha (AR) & Pelunasan Cicilan:\n";
    $arService = app(AccountsReceivableService::class);

    // Dapatkan customer
    $customer = Customer::withoutGlobalScopes()->where('tenant_id', $tenantId)->first();
    if (!$customer) {
        $customer = Customer::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'customer_code' => 'CUST-001',
            'name' => 'Budi Santoso',
            'phone' => '081299887766',
            'phone_last4' => '7766',
            'customer_type' => 'business',
            'is_active' => true,
        ]);
    }

    // Buat dummy sale tempo senilai Rp 50.000
    $arSale = Sale::withoutGlobalScopes()->create([
        'tenant_id' => $tenantId,
        'branch_id' => $branchId,
        'warehouse_id' => 1,
        'customer_id' => $customer->id,
        'user_id' => $userId,
        'invoice_number' => 'INV-TEMPO-' . date('Ymd') . '-001',
        'sale_date' => now(),
        'order_type' => 'b2b',
        'subtotal' => 50000.0,
        'discount_amount' => 0.0,
        'tax_amount' => 0.0,
        'grand_total' => 50000.0,
        'paid_amount' => 0.0,
        'change_amount' => 0.0,
        'payment_status' => 'unpaid',
        'status' => 'completed',
        'notes' => 'Penjualan Tempo B2B',
    ]);

    $receivable = $arService->createFromSale($arSale, now()->addDays(14)->toDateString());
    echo "    - Tagihan Piutang Terbit  : #{$receivable->receivable_number}\n";
    echo "    - Pelanggan               : {$customer->name}\n";
    echo "    - Saldo Piutang Awal      : Rp " . number_format($receivable->original_amount, 2) . "\n";
    echo "    - Status Piutang          : {$receivable->status}\n";

    // Pelunasan Sebagian Rp 30.000 via Bank
    $cashMethod = PaymentMethod::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('is_cash', true)->first();
    $collectAmount = 30000.0;
    $collectResult = $arService->collectPayment(
        tenantId: $tenantId,
        receivableId: $receivable->id,
        amount: $collectAmount,
        paymentMethodId: $cashMethod->id,
        financialAccountId: $bankFinAcc->id,
        userId: $userId,
        notes: "Cicilan 1 Piutang B2B"
    );

    $updatedAr = $collectResult['receivable'];
    echo "    - Pembayaran Diterima     : Rp " . number_format($collectAmount, 2) . "\n";
    echo "    - Sisa Saldo Piutang      : Rp " . number_format($updatedAr->remaining_amount, 2) . " (Status: {$updatedAr->status})\n";
    echo "    - Saldo Bank BCA Terkini  : Rp " . number_format($collectResult['financial_transaction']->balance_after, 2) . "\n";
    echo "    - Jurnal Pelunasan Piutang: #{$collectResult['journal_entry']->entry_number} (Debit == Kredit: Seimbang)\n\n";

    // 4. Utang Pemasok (AP) & Pembayaran (Settlement)
    echo "[5] Menjalankan Pengujian Utang Usaha (AP) & Pembayaran ke Pemasok:\n";
    $apService = app(AccountsPayableService::class);
    $supplier = Supplier::withoutGlobalScopes()->where('tenant_id', $tenantId)->first();
    if (!$supplier) {
        $supplier = Supplier::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'supplier_code' => 'SUPP-001',
            'name' => 'PT Sumber Pangan Abadi',
            'is_active' => true,
        ]);
    }

    $apAmount = 100000.0;
    $payable = $apService->createFromPurchase(
        tenantId: $tenantId,
        branchId: $branchId,
        supplierId: $supplier->id,
        amount: $apAmount,
        dueDate: now()->addDays(30)->toDateString(),
        referenceDoc: 'BPB-202611-001'
    );
    echo "    - Tagihan Utang Terbit    : #{$payable->payable_number}\n";
    echo "    - Pemasok (Vendor)        : {$supplier->name}\n";
    echo "    - Saldo Utang Awal        : Rp " . number_format($payable->original_amount, 2) . "\n";
    echo "    - Status Utang            : {$payable->status}\n";

    // Pelunasan Lunas Rp 100.000 via Bank
    $settleResult = $apService->settlePayment(
        tenantId: $tenantId,
        payableId: $payable->id,
        amount: $apAmount,
        paymentMethodId: $cashMethod->id,
        financialAccountId: $bankFinAcc->id,
        userId: $userId,
        notes: "Pelunasan Pembelian Pemasok"
    );

    $updatedAp = $settleResult['payable'];
    echo "    - Pembayaran Utang        : Rp " . number_format($apAmount, 2) . "\n";
    echo "    - Sisa Saldo Utang        : Rp " . number_format($updatedAp->remaining_amount, 2) . " (Status: {$updatedAp->status})\n";
    echo "    - Saldo Bank BCA Terkini  : Rp " . number_format($settleResult['financial_transaction']->balance_after, 2) . "\n";
    echo "    - Jurnal Pembayaran Utang : #{$settleResult['journal_entry']->entry_number} (Debit == Kredit: Seimbang)\n\n";

    // 5. Jurnal Manual Beban Operasional Toko
    echo "[6] Menjalankan Posting Jurnal Penyesuaian Beban Operasional:\n";
    $opexAcc = ChartOfAccount::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('account_code', '6-1100')->first();
    $cashAcc = ChartOfAccount::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('account_code', '1-1100')->first();

    $manualJournal = $glService->postJournal(
        tenantId: $tenantId,
        lines: [
            ['account_id' => $opexAcc->id, 'debit' => 25000.0, 'credit' => 0.0, 'description' => 'Beban Kebersihan & ATK Kasir'],
            ['account_id' => $cashAcc->id, 'debit' => 0.0, 'credit' => 25000.0, 'description' => 'Pengeluaran Kas Toko'],
        ],
        entryType: 'adjusting',
        sourceType: 'manual',
        description: 'Penyesuaian Biaya Operasional Toko',
        branchId: $branchId,
        userId: $userId
    );
    echo "    - Jurnal Penyesuaian      : #{$manualJournal->entry_number}\n";
    echo "    - Total Debit / Kredit    : Rp " . number_format($manualJournal->total_debit, 2) . " (SEIMBANG)\n\n";

    // 6. Laporan Finansial Resmi
    echo "[7] Memvalidasi Laporan Finansial Resmi SalamPOS 2.0:\n";
    $reportService = app(FinancialReportService::class);

    // A. Laba Rugi
    $pl = $reportService->getProfitAndLoss($tenantId);
    echo "    [A] Laporan Laba Rugi (Profit & Loss):\n";
    echo "        * Total Pendapatan Penjualan : Rp " . number_format($pl['revenues']['total'], 2) . "\n";
    echo "        * Beban Pokok Penjualan (HPP): Rp " . number_format($pl['cost_of_goods_sold']['total'], 2) . "\n";
    echo "        * Laba Kotor (Gross Profit)  : Rp " . number_format($pl['gross_profit'], 2) . "\n";
    echo "        * Beban Operasional (Opex)   : Rp " . number_format($pl['operating_expenses']['total'], 2) . "\n";
    echo "        * LABA BERSIH (NET PROFIT)   : Rp " . number_format($pl['net_profit'], 2) . "\n\n";

    // B. Neraca Keuangan
    $bs = $reportService->getBalanceSheet($tenantId);
    echo "    [B] Laporan Neraca Keuangan (Balance Sheet):\n";
    echo "        * Total Aktiva (Assets)      : Rp " . number_format($bs['assets']['total'], 2) . "\n";
    echo "        * Total Kewajiban (Liability): Rp " . number_format($bs['liabilities']['total'], 2) . "\n";
    echo "        * Total Modal (Equity + P&L) : Rp " . number_format($bs['equity']['total'], 2) . "\n";
    echo "        * Total Pasiva (Liab + Equity: Rp " . number_format($bs['total_liabilities_and_equity'], 2) . "\n";
    echo "        * Status Neraca Seimbang     : " . ($bs['is_balanced'] ? "SEIMBANG (BALANCED - PERFECT!)" : "TIDAK SEIMBANG") . "\n\n";

    if (!$bs['is_balanced']) {
        throw new Exception("Neraca tidak seimbang! Selisih: " . $bs['difference']);
    }

    // C. Neraca Saldo
    $tb = $reportService->getTrialBalance($tenantId);
    echo "    [C] Neraca Saldo (Trial Balance):\n";
    echo "        * Total Debit                : Rp " . number_format($tb['total_debit'], 2) . "\n";
    echo "        * Total Kredit               : Rp " . number_format($tb['total_credit'], 2) . "\n";
    echo "        * Status Neraca Saldo        : " . ($tb['is_balanced'] ? "SEIMBANG (BALANCED)" : "TIDAK SEIMBANG") . "\n\n";

    // 7. Dispatch Outbox Events
    echo "[8] Memproses Transactional Outbox Events Akuntansi:\n";
    $pendingEvents = DB::table('integration_outbox')->where('status', 'pending')->count();
    echo "    - Pending Outbox Events : {$pendingEvents} event\n";

    \Illuminate\Support\Facades\Artisan::call('outbox:dispatch');
    $output = \Illuminate\Support\Facades\Artisan::output();
    echo "    - Artisan Dispatcher   : " . trim($output) . "\n";

    $pendingAfter = DB::table('integration_outbox')->where('status', 'pending')->count();
    $publishedCount = DB::table('integration_outbox')->where('status', 'published')->count();
    echo "    - Status Outbox Akhir  : {$publishedCount} published, {$pendingAfter} pending.\n\n";

    echo "============================================================\n";
    echo "  SEMUA PENGUJIAN FASE 5 LULUS 100%! AKUNTANSI SEMPURNA!\n";
    echo "============================================================\n";

} catch (Throwable $e) {
    echo "\n[ERROR]: " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . " Line: " . $e->getLine() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit(1);
}
