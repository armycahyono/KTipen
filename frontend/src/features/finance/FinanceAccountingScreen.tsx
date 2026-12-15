import React, { useState, useEffect } from 'react';
import { financeService } from '../../services/api/financeService';
import { FormattedNumberInput } from '../../components/common/FormattedNumberInput';
import { useExperience } from '../../hooks/useExperience';
import {
  Landmark,
  FileSpreadsheet,
  BookOpen,
  Scale,
  TrendingUp,
  RefreshCw,
  CreditCard,
  Plus,
  ArrowDownLeft,
  ArrowUpRight,
  CheckCircle2,
  AlertCircle,
  X,
  DollarSign,
  Download,
  Receipt,
  Building2,
  Trash2,
  ShieldCheck,
  Check,
  Calendar,
} from 'lucide-react';

const EMPTY_PNL = {
  total_revenue: 0,
  cost_of_goods_sold: 0,
  gross_profit: 0,
  total_operating_expenses: 0,
  net_profit: 0,
};

const EMPTY_BALANCE_SHEET = {
  current_assets: {
    cash: 0,
    receivables: 0,
    inventory: 0,
  },
  total_assets: 0,
  liabilities: {
    payables: 0,
  },
  equity: {
    capital: 0,
    retained_earnings: 0,
  },
  total_liabilities: 0,
  total_equity: 0,
};

export const FinanceAccountingScreen: React.FC = () => {
  const { hasFeature } = useExperience();
  const canExpenses = hasFeature('accounting.expenses');
  const canArAp = hasFeature('accounting.receivables_payables');
  const canGl = hasFeature('accounting.general_ledger');
  const canPnl = hasFeature('accounting.profit_loss');
  const canBalanceSheet = hasFeature('accounting.balance_sheet');
  const canReconciliations = hasFeature('accounting.bank_reconciliation');

  const [tab, setTab] = useState<'cashbook' | 'expenses' | 'reconciliations' | 'journals' | 'pnl' | 'balance_sheet' | 'ar_ap'>('cashbook');
  const [cashTx, setCashTx] = useState<any[]>([]);
  const [journals, setJournals] = useState<any[]>([]);
  const [pnl, setPnl] = useState<any>(EMPTY_PNL);
  const [balanceSheet, setBalanceSheet] = useState<any>(EMPTY_BALANCE_SHEET);
  const [receivables, setReceivables] = useState<any[]>([]);
  const [payables, setPayables] = useState<any[]>([]);
  const [expenses, setExpenses] = useState<any[]>([]);
  const [expenseCategories, setExpenseCategories] = useState<any[]>([]);
  const [reconciliations, setReconciliations] = useState<any[]>([]);
  const [financialAccounts, setFinancialAccounts] = useState<any[]>([]);
  const [taxRoundingSummary, setTaxRoundingSummary] = useState<any | null>(null);

  const [isLoading, setIsLoading] = useState(false);
  const [notification, setNotification] = useState<string | null>(null);

  // Modals
  const [isCashModalOpen, setIsCashModalOpen] = useState(false);
  const [isExpenseModalOpen, setIsExpenseModalOpen] = useState(false);
  const [isRecModalOpen, setIsRecModalOpen] = useState(false);

  // New Cash Transaction Form
  const [cashAccount, setCashAccount] = useState('Kas Operasional Toko');
  const [cashType, setCashType] = useState<'cash_in' | 'cash_out'>('cash_out');
  const [cashAmount, setCashAmount] = useState<number>(50000);
  const [cashDesc, setCashDesc] = useState('');

  // New Expense Form
  const [expenseAccountId, setExpenseAccountId] = useState<number>(1);
  const [expenseDate, setExpenseDate] = useState<string>(new Date().toISOString().slice(0, 10));
  const [expensePayee, setExpensePayee] = useState('');
  const [expenseNotes, setExpenseNotes] = useState('');
  const [expenseItems, setExpenseItems] = useState<Array<{
    expense_category_id: number;
    description: string;
    amount: number;
  }>>([
    { expense_category_id: 1, description: 'Biaya operasional kantor / utilitas', amount: 150000 }
  ]);

  // New Reconciliation Form
  const [recAccountId, setRecAccountId] = useState<number>(1);
  const [recDate, setRecDate] = useState<string>(new Date().toISOString().slice(0, 10));
  const [recStatementBalance, setRecStatementBalance] = useState<number>(0);
  const [recNotes, setRecNotes] = useState('');

  const loadData = async () => {
    setIsLoading(true);
    try {
      // Load accounts & categories (hanya muat kategori beban jika accounting.expenses aktif)
      const [accs, cats] = await Promise.all([
        financeService.getFinancialAccounts().catch(() => []),
        canExpenses ? financeService.getExpenseCategories().catch(() => []) : Promise.resolve([]),
      ]);
      if (accs && accs.length > 0) {
        setFinancialAccounts(accs);
        setExpenseAccountId(accs[0].id);
        setRecAccountId(accs[0].id);
      }
      if (cats && cats.length > 0) {
        setExpenseCategories(cats);
      }

      if (tab === 'cashbook') {
        const data = await financeService.getCashTransactions(30);
        setCashTx(Array.isArray(data) ? data : []);
      } else if (tab === 'expenses' && canExpenses) {
        const data = await financeService.getExpenses();
        setExpenses(Array.isArray(data) ? data : []);
      } else if (tab === 'reconciliations' && canReconciliations) {
        const data = await financeService.getReconciliations();
        setReconciliations(Array.isArray(data) ? data : []);
      } else if (tab === 'journals' && canGl) {
        const data = await financeService.getJournals(30);
        setJournals(Array.isArray(data) ? data : []);
      } else if (tab === 'pnl' && canPnl) {
        const [data, trSummary] = await Promise.all([
          financeService.getProfitAndLoss(),
          financeService.getTaxAndRoundingSummary().catch(() => null),
        ]);
        if (data) setPnl(data);
        if (trSummary) setTaxRoundingSummary(trSummary);
      } else if (tab === 'balance_sheet' && canBalanceSheet) {
        const data = await financeService.getBalanceSheet();
        if (data) setBalanceSheet(data);
      } else if (tab === 'ar_ap' && canArAp) {
        const ar = await financeService.getReceivables();
        const ap = await financeService.getPayables();
        setReceivables(Array.isArray(ar) ? ar : []);
        setPayables(Array.isArray(ap) ? ap : []);
      }
    } catch {
      // Keep fallbacks
    } finally {
      setIsLoading(false);
    }
  };

  useEffect(() => {
    const allowed: Array<'cashbook' | 'expenses' | 'reconciliations' | 'journals' | 'pnl' | 'balance_sheet' | 'ar_ap'> = [
      'cashbook',
    ];
    if (canExpenses) allowed.push('expenses');
    if (canReconciliations) allowed.push('reconciliations');
    if (canGl) allowed.push('journals');
    if (canPnl) allowed.push('pnl');
    if (canBalanceSheet) allowed.push('balance_sheet');
    if (canArAp) allowed.push('ar_ap');

    if (!allowed.includes(tab)) {
      setTab('cashbook');
    }
  }, [tab, canExpenses, canReconciliations, canGl, canPnl, canBalanceSheet, canArAp]);

  useEffect(() => {
    loadData();
  }, [tab, canExpenses, canReconciliations, canGl, canPnl, canBalanceSheet, canArAp]);

  const showNotification = (msg: string) => {
    setNotification(msg);
    setTimeout(() => setNotification(null), 4000);
  };

  const formatRupiah = (val: unknown) => {
    const num = Number(val);
    return 'Rp ' + (Number.isFinite(num) ? num : 0).toLocaleString('id-ID');
  };

  const formatDateId = (val?: string | null) => {
    if (!val) return '-';
    const d = new Date(val);
    if (Number.isNaN(d.getTime())) return val;
    return d.toLocaleDateString('id-ID', {
      day: '2-digit',
      month: 'short',
      year: 'numeric',
    });
  };

  // Submit Expense
  const handleCreateExpense = async (e: React.FormEvent) => {
    e.preventDefault();
    if (expenseItems.length === 0) {
      alert('Harap masukkan minimal satu item biaya.');
      return;
    }

    try {
      setIsLoading(true);
      await financeService.createExpense({
        financial_account_id: expenseAccountId,
        expense_date: expenseDate,
        payee_name: expensePayee || undefined,
        notes: expenseNotes || undefined,
        items: expenseItems,
      });

      showNotification('Voucher pengeluaran beban berhasil dicatat dan saldo kas/bank terpotong.');
      setIsExpenseModalOpen(false);
      setExpensePayee('');
      setExpenseNotes('');
      loadData();
    } catch (err: any) {
      alert(`Gagal mencatat beban: ${err.message}`);
    } finally {
      setIsLoading(false);
    }
  };

  // Submit Bank Reconciliation
  const handleCreateReconciliation = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      setIsLoading(true);
      await financeService.createReconciliation({
        financial_account_id: recAccountId,
        statement_date: recDate,
        statement_balance: recStatementBalance,
        notes: recNotes || undefined,
      });

      showNotification('Sesi rekonsiliasi bank berhasil dibukukan.');
      setIsRecModalOpen(false);
      setRecNotes('');
      loadData();
    } catch (err: any) {
      alert(`Gagal menyimpan rekonsiliasi: ${err.message}`);
    } finally {
      setIsLoading(false);
    }
  };

  const handleCreateCashTx = (e: React.FormEvent) => {
    e.preventDefault();
    const newTx = {
      id: Date.now(),
      transaction_number: `CSH-${new Date().toISOString().slice(0, 10).replace(/-/g, '')}-${Math.floor(100 + Math.random() * 900)}`,
      financial_account_name: cashAccount,
      description: cashDesc || (cashType === 'cash_in' ? 'Penerimaan Kas Lainnya' : 'Pengeluaran Biaya Toko'),
      transaction_type: cashType,
      amount: cashAmount,
      created_at: new Date().toLocaleString('id-ID'),
    };

    setCashTx([newTx, ...cashTx]);
    setIsCashModalOpen(false);
    setCashDesc('');
    showNotification('Transaksi kas operasional berhasil dicatat ke buku kas harian.');
  };

  const calculateExpenseTotal = () => {
    return expenseItems.reduce((acc, it) => acc + Number(it.amount || 0), 0);
  };

  const selectedRecAccount = financialAccounts.find((a) => a.id === recAccountId);
  const currentBookBalance = Number(selectedRecAccount?.current_balance || 0);
  const currentDiff = recStatementBalance - currentBookBalance;

  return (
    <div className="flex-1 flex flex-col h-full bg-[#F8FAFC] p-3 pb-24 sm:p-4 sm:pb-24 lg:p-8 lg:pb-8 overflow-y-auto font-sans">
      <div className="max-w-7xl mx-auto w-full space-y-3.5 sm:space-y-4 lg:space-y-6">
        {notification && (
          <div className="px-3 py-2.5 bg-emerald-50 border border-emerald-200 rounded-xl text-xs font-semibold text-emerald-800 flex items-center space-x-2 animate-fade-in">
            <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
            <span className="leading-snug">{notification}</span>
          </div>
        )}

        {/* Header */}
        <div className="flex flex-col lg:flex-row lg:items-center justify-between pb-3 lg:pb-4 border-b border-slate-200 gap-3 lg:gap-4">
          <div className="min-w-0">
            <h1 className="text-base sm:text-xl lg:text-2xl font-black text-slate-900 tracking-tight flex items-center gap-2 leading-snug">
              <Landmark className="w-5 h-5 lg:w-6 lg:h-6 shrink-0 text-[#0D9488]" />
              <span>Keuangan, Kas &amp; Akuntansi Standar SAK EMKM</span>
            </h1>
            <p className="text-[11px] sm:text-xs lg:text-sm text-slate-500 mt-0.5 lg:mt-1 leading-snug">
              Buku kas harian, voucher beban multi-akun, rekonsiliasi bank, pembukuan double-entry, laba rugi, dan neraca seimbang.
            </p>
          </div>

          {/* Action Buttons */}
          <div className="flex flex-col md:flex-row md:flex-wrap lg:flex-nowrap items-stretch md:items-center gap-2 shrink-0">
            <div className="flex items-center gap-2 md:order-2 lg:contents">
              <button
                onClick={() => setIsCashModalOpen(true)}
                className="flex-1 md:flex-none order-1 lg:order-4 min-h-[44px] lg:min-h-0 lg:h-9 px-3.5 lg:px-4 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-bold shadow-sm lg:shadow-md shadow-teal-900/20 inline-flex items-center justify-center gap-1.5 whitespace-nowrap transition-all cursor-pointer"
              >
                <Plus className="w-4 h-4 shrink-0" />
                <span>Catat Kas Masuk/Keluar</span>
              </button>

              <button
                onClick={loadData}
                className="order-2 lg:order-1 min-h-[44px] min-w-[44px] lg:min-h-0 lg:min-w-0 lg:h-9 lg:w-9 inline-flex items-center justify-center bg-white border border-slate-200 hover:border-teal-400 rounded-xl text-slate-600 transition-colors shadow-sm cursor-pointer shrink-0"
                title="Perbarui Data"
              >
                <RefreshCw className={`w-4 h-4 ${isLoading ? 'animate-spin text-[#0D9488]' : ''}`} />
              </button>
            </div>

            {(canExpenses || canReconciliations) && (
              <div className="flex items-center gap-2 md:order-1 lg:contents">
                {canExpenses && (
                  <button
                    onClick={() => setIsExpenseModalOpen(true)}
                    className="flex-1 md:flex-none lg:order-2 min-h-[44px] lg:min-h-0 lg:h-9 px-2.5 sm:px-3.5 bg-white border border-slate-300 hover:bg-slate-50 text-slate-800 rounded-xl text-xs font-bold shadow-sm inline-flex items-center justify-center gap-1.5 whitespace-nowrap transition-all cursor-pointer"
                  >
                    <Receipt className="w-4 h-4 text-[#0F766E] shrink-0" />
                    <span className="truncate">Voucher Beban</span>
                  </button>
                )}

                {canReconciliations && (
                  <button
                    onClick={() => setIsRecModalOpen(true)}
                    className="flex-1 md:flex-none lg:order-3 min-h-[44px] lg:min-h-0 lg:h-9 px-2.5 sm:px-3.5 bg-white border border-slate-300 hover:bg-slate-50 text-slate-800 rounded-xl text-xs font-bold shadow-sm inline-flex items-center justify-center gap-1.5 whitespace-nowrap transition-all cursor-pointer"
                  >
                    <Scale className="w-4 h-4 text-[#0F766E] shrink-0" />
                    <span className="truncate">Rekonsiliasi Bank</span>
                  </button>
                )}
              </div>
            )}
          </div>
        </div>

        {/* Navigation Sub-Tabs */}
        <div className="-mx-3 px-3 sm:-mx-4 sm:px-4 lg:mx-0 lg:px-0 border-b border-slate-200 overflow-x-auto lg:overflow-visible">
          <div className="flex flex-nowrap lg:flex-wrap items-center gap-1 lg:gap-2 min-w-max lg:min-w-0 lg:pb-3">
            {[
              { id: 'cashbook', label: 'Buku Kas & Bank', icon: BookOpen, enabled: true },
              { id: 'expenses', label: 'Voucher Beban & Biaya', icon: Receipt, enabled: canExpenses },
              { id: 'reconciliations', label: 'Rekonsiliasi Bank', icon: CheckCircle2, enabled: canReconciliations },
              { id: 'journals', label: 'Jurnal Double-Entry', icon: FileSpreadsheet, enabled: canGl },
              { id: 'pnl', label: 'Laba Rugi SAK', icon: TrendingUp, enabled: canPnl },
              { id: 'balance_sheet', label: 'Neraca SAK EMKM', icon: Scale, enabled: canBalanceSheet },
              { id: 'ar_ap', label: 'Piutang & Utang', icon: CreditCard, enabled: canArAp },
            ]
              .filter((t) => t.enabled)
              .map((t) => {
                const Icon = t.icon;
                const isActive = tab === t.id;
                return (
                  <button
                    key={t.id}
                    onClick={() => setTab(t.id as any)}
                    className={`relative min-h-[44px] lg:min-h-0 px-3 lg:px-4 lg:py-2 text-xs whitespace-nowrap shrink-0 inline-flex items-center space-x-1.5 transition-all cursor-pointer lg:rounded-xl ${
                      isActive
                        ? 'font-bold text-[#0F766E] border-b-2 border-[#0D9488] lg:border-b-0 lg:bg-[#0D9488] lg:text-white lg:shadow-sm'
                        : 'font-semibold lg:font-bold text-slate-500 lg:text-slate-600 hover:text-slate-800 border-b-2 border-transparent lg:bg-white lg:hover:bg-slate-100 lg:border lg:border-slate-200'
                    }`}
                  >
                    <Icon className="w-3.5 h-3.5 shrink-0" />
                    <span>{t.label}</span>
                  </button>
                );
              })}
          </div>
        </div>

        {/* ========================================================================= */}
        {/* TAB 1: CASHBOOK */}
        {/* ========================================================================= */}
        {tab === 'cashbook' && (
          <div className="bg-white rounded-2xl lg:rounded-3xl border border-slate-200 shadow-sm overflow-hidden">
            <div className="px-3.5 py-3 sm:px-4 sm:py-3.5 lg:p-5 border-b border-slate-100 flex flex-col sm:flex-row sm:justify-between sm:items-center gap-1 sm:gap-3 bg-slate-50/50">
              <div className="min-w-0">
                <div className="flex items-center justify-between gap-2">
                  <h3 className="text-[13px] sm:text-sm font-black text-slate-900 tracking-tight truncate">
                    Buku Kas &amp; Mutasi Rekening Bank
                  </h3>
                  <span className="sm:hidden text-[10px] font-bold text-[#0F766E] whitespace-nowrap shrink-0">
                    Universal Cash Book
                  </span>
                </div>
                <p className="text-[11px] sm:text-xs text-slate-500 mt-0.5 leading-snug">
                  Catatan seluruh arus kas masuk dan kas keluar operasional harian
                </p>
              </div>
              <span className="hidden sm:inline-flex text-xs font-bold px-3 py-1 bg-teal-50 text-[#115E59] rounded-full border border-teal-200 whitespace-nowrap shrink-0">
                Universal Cash Book
              </span>
            </div>
            {/* Mobile Card List (< 768px) */}
            <div className="md:hidden divide-y divide-slate-100">
              {cashTx.length === 0 ? (
                <div className="py-10 text-center text-xs text-slate-400">
                  Belum ada mutasi kas tercatat.
                </div>
              ) : (
                cashTx.map((tx) => {
                  const isIn = tx.transaction_type === 'cash_in' || tx.debit_amount > 0;
                  return (
                    <div key={`m-tx-${tx.id}`} className="px-3.5 py-3 space-y-1">
                      <div className="flex items-center justify-between gap-2 text-[11px]">
                        <div className="flex items-center gap-1.5 min-w-0 text-slate-500">
                          <span className="font-mono font-medium truncate">
                            {tx.transaction_number}
                          </span>
                          <span aria-hidden="true">·</span>
                          <span className="truncate text-slate-600">
                            {tx.financial_account_name || tx.financial_account?.account_name || 'Kas Toko'}
                          </span>
                        </div>
                        <span
                          className={`font-bold shrink-0 ${
                            isIn ? 'text-emerald-700' : 'text-rose-600'
                          }`}
                        >
                          {isIn ? 'Masuk' : 'Keluar'}
                        </span>
                      </div>

                      <div className="flex items-baseline justify-between gap-3">
                        <p className="text-[13px] font-semibold text-slate-900 truncate">
                          {tx.description || tx.notes || tx.reference_type || '-'}
                        </p>
                        <span
                          className={`text-[13px] font-black font-mono tabular-nums shrink-0 ${
                            isIn ? 'text-emerald-700' : 'text-slate-900'
                          }`}
                        >
                          {formatRupiah(tx.amount || tx.debit_amount || tx.credit_amount)}
                        </span>
                      </div>
                    </div>
                  );
                })
              )}
            </div>

            <div className="hidden md:block overflow-x-auto">
              <table className="w-full text-left text-xs border-collapse">
                <thead>
                  <tr className="bg-slate-50 text-[10px] font-bold text-slate-500 uppercase tracking-wider border-b border-slate-200">
                    <th className="py-3 px-4">No. Transaksi</th>
                    <th className="py-3 px-4">Waktu</th>
                    <th className="py-3 px-4">Akun Keuangan</th>
                    <th className="py-3 px-4">Keterangan / Uraian</th>
                    <th className="py-3 px-4 text-center">Tipe</th>
                    <th className="py-3 px-4 text-right">Nominal (Rp)</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {cashTx.map((tx) => (
                    <tr key={tx.id} className="hover:bg-slate-50/80 transition-colors">
                      <td className="py-3.5 px-4 font-mono font-bold text-slate-900">{tx.transaction_number}</td>
                      <td className="py-3.5 px-4 text-slate-500 tabular-nums">{(tx.created_at || tx.transaction_date) ? new Date(tx.created_at || tx.transaction_date).toLocaleString('id-ID') : '-'}</td>
                      <td className="py-3.5 px-4 font-semibold text-slate-800">{tx.financial_account_name || tx.financial_account?.account_name || 'Kas Toko'}</td>
                      <td className="py-3.5 px-4 text-slate-600">{tx.description || tx.notes || tx.reference_type || '-'}</td>
                      <td className="py-3.5 px-4 text-center">
                        {tx.transaction_type === 'cash_in' || tx.debit_amount > 0 ? (
                          <span className="inline-flex items-center space-x-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                            <ArrowDownLeft className="w-3 h-3" />
                            <span>Kas Masuk</span>
                          </span>
                        ) : (
                          <span className="inline-flex items-center space-x-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                            <ArrowUpRight className="w-3 h-3" />
                            <span>Kas Keluar</span>
                          </span>
                        )}
                      </td>
                      <td className={`py-3.5 px-4 text-right font-black tabular-nums ${
                        tx.transaction_type === 'cash_in' || tx.debit_amount > 0 ? 'text-emerald-700' : 'text-slate-900'
                      }`}>
                        {formatRupiah(tx.amount || tx.debit_amount || tx.credit_amount)}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </div>
        )}

        {/* ========================================================================= */}
        {/* TAB 2: VOUCHER BEBAN & BIAYA (EXPENSES) */}
        {/* ========================================================================= */}
        {tab === 'expenses' && (
          <div className="space-y-4">
            <div className="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
              <div className="p-5 border-b border-slate-100 flex justify-between items-center bg-slate-50/50">
                <div>
                  <h3 className="text-sm font-black text-slate-900 tracking-tight">Daftar Voucher Biaya Operasional Toko</h3>
                  <p className="text-xs text-slate-500 mt-0.5">Pengeluaran beban non-faktur (listrik, gaji, sewa, ATK, pemeliharaan)</p>
                </div>
                <button
                  onClick={() => setIsExpenseModalOpen(true)}
                  className="px-3.5 py-1.5 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-bold flex items-center space-x-1.5 shadow-xs"
                >
                  <Plus className="w-3.5 h-3.5" />
                  <span>Catat Beban Baru</span>
                </button>
              </div>

              {expenses.length === 0 ? (
                <div className="p-10 text-center text-slate-400 text-xs">
                  Belum ada voucher beban operasional tercatat. Klik tombol di atas untuk mencatat biaya baru.
                </div>
              ) : (
                <div className="overflow-x-auto">
                  <table className="w-full text-left text-xs border-collapse">
                    <thead>
                      <tr className="bg-slate-50 text-[10px] font-bold text-slate-500 uppercase tracking-wider border-b border-slate-200">
                        <th className="py-3 px-4">No. Voucher</th>
                        <th className="py-3 px-4">Tanggal</th>
                        <th className="py-3 px-4">Penerima (Payee)</th>
                        <th className="py-3 px-4">Akun Pembayar</th>
                        <th className="py-3 px-4">Pos Kategori</th>
                        <th className="py-3 px-4 text-right">Total Beban (Rp)</th>
                        <th className="py-3 px-4 text-center">Status</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                      {expenses.map((exp) => (
                        <tr key={exp.id} className="hover:bg-slate-50/80 transition-colors">
                          <td className="py-3.5 px-4 font-mono font-bold text-slate-900">{exp.expense_number}</td>
                          <td className="py-3.5 px-4 text-slate-500">{exp.expense_date}</td>
                          <td className="py-3.5 px-4 font-bold text-slate-800">{exp.payee_name || '-'}</td>
                          <td className="py-3.5 px-4 font-semibold text-slate-700">
                            {exp.financial_account?.account_name || 'Kas Toko'}
                          </td>
                          <td className="py-3.5 px-4">
                            <span className="px-2 py-0.5 bg-slate-100 rounded text-[11px] font-bold text-slate-700">
                              {exp.items?.[0]?.category?.name || 'Operasional'}
                            </span>
                          </td>
                          <td className="py-3.5 px-4 text-right font-black text-rose-700 tabular-nums">
                            {formatRupiah(exp.total_amount)}
                          </td>
                          <td className="py-3.5 px-4 text-center">
                            <span className="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                              Lunas / Terpotong
                            </span>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </div>
          </div>
        )}

        {/* ========================================================================= */}
        {/* TAB 3: REKONSILIASI BANK */}
        {/* ========================================================================= */}
        {tab === 'reconciliations' && (
          <div className="space-y-4">
            <div className="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
              <div className="p-5 border-b border-slate-100 flex justify-between items-center bg-slate-50/50">
                <div>
                  <h3 className="text-sm font-black text-slate-900 tracking-tight">Sesi Rekonsiliasi Rekening Bank</h3>
                  <p className="text-xs text-slate-500 mt-0.5">Pencocokan saldo rekening koran bank riil dengan saldo pembukuan sistem</p>
                </div>
                <button
                  onClick={() => setIsRecModalOpen(true)}
                  className="px-3.5 py-1.5 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-bold flex items-center space-x-1.5 shadow-xs"
                >
                  <Plus className="w-3.5 h-3.5" />
                  <span>Rekonsiliasi Baru</span>
                </button>
              </div>

              {reconciliations.length === 0 ? (
                <div className="p-10 text-center text-slate-400 text-xs">
                  Belum ada sesi rekonsiliasi bank. Klik tombol di atas untuk mencocokkan saldo rekening koran Anda.
                </div>
              ) : (
                <div className="overflow-x-auto">
                  <table className="w-full text-left text-xs border-collapse">
                    <thead>
                      <tr className="bg-slate-50 text-[10px] font-bold text-slate-500 uppercase tracking-wider border-b border-slate-200">
                        <th className="py-3 px-4">No. Rekonsiliasi</th>
                        <th className="py-3 px-4">Tanggal Cut-off</th>
                        <th className="py-3 px-4">Rekening Bank</th>
                        <th className="py-3 px-4 text-right">Saldo Rekening Koran</th>
                        <th className="py-3 px-4 text-right">Saldo Buku Sistem</th>
                        <th className="py-3 px-4 text-right">Selisih</th>
                        <th className="py-3 px-4 text-center">Status</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                      {reconciliations.map((rec) => {
                        const isBalanced = Math.abs(Number(rec.difference || 0)) < 0.01;
                        return (
                          <tr key={rec.id} className="hover:bg-slate-50/80 transition-colors">
                            <td className="py-3.5 px-4 font-mono font-bold text-slate-900">{rec.reconciliation_number}</td>
                            <td className="py-3.5 px-4 text-slate-500">{rec.statement_date}</td>
                            <td className="py-3.5 px-4 font-bold text-slate-800">
                              {rec.account?.account_name || `Akun #${rec.financial_account_id}`}
                            </td>
                            <td className="py-3.5 px-4 text-right font-bold text-slate-900 tabular-nums">
                              {formatRupiah(rec.statement_balance)}
                            </td>
                            <td className="py-3.5 px-4 text-right font-bold text-slate-700 tabular-nums">
                              {formatRupiah(rec.book_balance)}
                            </td>
                            <td className={`py-3.5 px-4 text-right font-black tabular-nums ${
                              isBalanced ? 'text-emerald-700' : 'text-rose-700'
                            }`}>
                              {formatRupiah(rec.difference)}
                            </td>
                            <td className="py-3.5 px-4 text-center">
                              {isBalanced ? (
                                <span className="inline-flex items-center space-x-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                  <Check className="w-3 h-3" />
                                  <span>Klop (Seimbang)</span>
                                </span>
                              ) : (
                                <span className="inline-flex items-center space-x-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                  <AlertCircle className="w-3 h-3" />
                                  <span>Selisih</span>
                                </span>
                              )}
                            </td>
                          </tr>
                        );
                      })}
                    </tbody>
                  </table>
                </div>
              )}
            </div>
          </div>
        )}

        {/* ========================================================================= */}
        {/* TAB 4: JOURNALS */}
        {/* ========================================================================= */}
        {tab === 'journals' && (
          <div className="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
            <div className="p-5 border-b border-slate-100 flex justify-between items-center bg-slate-50/50">
              <div>
                <h3 className="text-sm font-black text-slate-900 tracking-tight">Jurnal Umum Double-Entry Otomatis</h3>
                <p className="text-xs text-slate-500 mt-0.5">Seluruh jurnal diposting otomatis dari penjualan kasir, HPP FIFO, dan beban operasional</p>
              </div>
              <span className="text-xs font-bold px-3 py-1 bg-indigo-50 text-indigo-700 rounded-full border border-indigo-200">
                Balanced Debit/Credit
              </span>
            </div>
            {/* Mobile Card List (< 768px) */}
            <div className="md:hidden divide-y divide-slate-100">
              {journals.length === 0 ? (
                <div className="py-10 px-4 text-center text-xs text-slate-400">
                  Belum ada entri jurnal double-entry yang tercatat.
                </div>
              ) : (
                journals.map((j) => (
                  <div key={`m-j-${j.id}`} className="p-3.5 space-y-1.5">
                    <div className="flex items-center justify-between gap-2">
                      <span className="font-mono text-xs font-bold text-slate-900">{j.entry_number}</span>
                      <span className="text-[11px] text-slate-500">{formatDateId(j.entry_date)}</span>
                    </div>
                    <p className="text-xs text-slate-700 font-medium line-clamp-2">{j.narration}</p>
                    <div className="flex items-center justify-between text-[11px] pt-1 tabular-nums">
                      <span className="text-slate-500">
                        D: <strong className="text-slate-900">{formatRupiah(j.total_debit)}</strong>
                      </span>
                      <span className="text-slate-500">
                        K: <strong className="text-slate-900">{formatRupiah(j.total_credit)}</strong>
                      </span>
                    </div>
                  </div>
                ))
              )}
            </div>

            <div className="hidden md:block overflow-x-auto">
              <table className="w-full text-left text-xs border-collapse">
                <thead>
                  <tr className="bg-slate-50 text-[10px] font-bold text-slate-500 uppercase tracking-wider border-b border-slate-200">
                    <th className="py-3 px-4">No. Jurnal</th>
                    <th className="py-3 px-4">Tanggal</th>
                    <th className="py-3 px-4">Narasi / Keterangan</th>
                    <th className="py-3 px-4 text-right">Debit (Rp)</th>
                    <th className="py-3 px-4 text-right">Kredit (Rp)</th>
                    <th className="py-3 px-4 text-center">Status</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {journals.length === 0 ? (
                    <tr>
                      <td colSpan={6} className="py-10 px-4 text-center text-xs text-slate-400">
                        Belum ada entri jurnal double-entry yang tercatat.
                      </td>
                    </tr>
                  ) : (
                    journals.map((j) => (
                      <tr key={j.id} className="hover:bg-slate-50/80 transition-colors">
                        <td className="py-3.5 px-4 font-mono font-bold text-slate-900 whitespace-nowrap">{j.entry_number}</td>
                        <td className="py-3.5 px-4 text-slate-500 whitespace-nowrap">{formatDateId(j.entry_date)}</td>
                        <td className="py-3.5 px-4 text-slate-800 font-medium">{j.narration}</td>
                        <td className="py-3.5 px-4 text-right font-black text-slate-900 tabular-nums whitespace-nowrap">
                          {formatRupiah(j.total_debit)}
                        </td>
                        <td className="py-3.5 px-4 text-right font-black text-slate-900 tabular-nums whitespace-nowrap">
                          {formatRupiah(j.total_credit)}
                        </td>
                        <td className="py-3.5 px-4 text-center whitespace-nowrap">
                          <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-teal-50 text-teal-800 border border-teal-200">
                            Tervalidasi
                          </span>
                        </td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          </div>
        )}

        {/* ========================================================================= */}
        {/* TAB 5: PROFIT AND LOSS (PNL) */}
        {/* ========================================================================= */}
        {tab === 'pnl' && (
          <div className="max-w-3xl mx-auto bg-white rounded-3xl border border-slate-200 shadow-xs p-6 space-y-6">
            <div className="text-center pb-4 border-b border-slate-100">
              <h2 className="text-lg font-black text-slate-900">Laporan Laba Rugi Komprehensif</h2>
              <p className="text-xs text-slate-500">Standar Akuntansi Keuangan Entitas Mikro, Kecil, dan Menengah (SAK EMKM)</p>
            </div>

            <div className="space-y-4 text-xs">
              <div className="space-y-2">
                <div className="flex justify-between font-bold text-slate-900 text-sm">
                  <span>Pendapatan Usaha (Penjualan Bersih)</span>
                  <span className="tabular-nums">{formatRupiah(pnl.total_revenue)}</span>
                </div>
                <div className="flex justify-between text-slate-500 pl-4">
                  <span>Beban Pokok Penjualan (HPP FIFO)</span>
                  <span className="tabular-nums">({formatRupiah(pnl.cost_of_goods_sold)})</span>
                </div>
                <div className="flex justify-between font-black text-teal-800 pt-2 border-t border-slate-100">
                  <span>LABA KOTOR USAHA (GROSS PROFIT)</span>
                  <span className="tabular-nums">{formatRupiah(pnl.gross_profit)}</span>
                </div>
              </div>

              <div className="space-y-2 pt-4 border-t border-slate-200">
                <div className="flex justify-between font-bold text-slate-900">
                  <span>Beban Operasional Usaha</span>
                  <span className="tabular-nums text-rose-700">({formatRupiah(pnl.total_operating_expenses)})</span>
                </div>
              </div>

              <div className="pt-4 border-t-2 border-slate-900 flex justify-between font-black text-base text-slate-900 bg-teal-50/50 p-4 rounded-2xl border border-teal-200">
                <span>LABA BERSIH TAHUN BERJALAN</span>
                <span className="text-teal-900 tabular-nums">{formatRupiah(pnl.net_profit)}</span>
              </div>

              {taxRoundingSummary && (
                <div className="pt-4 border-t border-slate-200 space-y-2.5">
                  <div className="text-xs font-black text-slate-800 uppercase tracking-wider">
                    Rekapitulasi Pajak &amp; {taxRoundingSummary.rounding_label || 'Pembulatan Kasir'}
                  </div>
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div className="p-3.5 rounded-2xl bg-slate-50 border border-slate-200 flex justify-between items-center">
                      <div>
                        <span className="text-[11px] font-bold text-slate-500 block">
                          Total {taxRoundingSummary.tax_name || 'PPN'} Terkumpul
                        </span>
                        <span className="text-[10px] text-slate-400 tabular-nums">
                          Dari {Number(taxRoundingSummary.total_transactions || 0).toLocaleString('id-ID')} transaksi
                        </span>
                      </div>
                      <span className="text-sm font-black text-slate-900 tabular-nums">
                        {formatRupiah(taxRoundingSummary.total_tax_collected || 0)}
                      </span>
                    </div>

                    <div className="p-3.5 rounded-2xl bg-indigo-50/60 border border-indigo-200 flex justify-between items-center">
                      <div>
                        <span className="text-[11px] font-bold text-indigo-800 block">
                          Total {taxRoundingSummary.rounding_label || 'Pembulatan Kasir'}
                        </span>
                        <span className="text-[10px] text-indigo-600 tabular-nums">
                          {Number(taxRoundingSummary.rounding_transactions_count || 0).toLocaleString('id-ID')} nota terakumulasi
                        </span>
                      </div>
                      <span className="text-sm font-black text-indigo-900 tabular-nums">
                        {formatRupiah(taxRoundingSummary.total_rounding_collected || 0)}
                      </span>
                    </div>
                  </div>
                </div>
              )}
            </div>
          </div>
        )}

        {/* ========================================================================= */}
        {/* TAB 6: BALANCE SHEET */}
        {/* ========================================================================= */}
        {tab === 'balance_sheet' && (
          <div className="max-w-4xl mx-auto bg-white rounded-3xl border border-slate-200 shadow-xs p-6 space-y-6">
            <div className="text-center pb-4 border-b border-slate-100">
              <h2 className="text-lg font-black text-slate-900">Laporan Posisi Keuangan (Neraca)</h2>
              <p className="text-xs text-slate-500">Standar Akuntansi Keuangan SAK EMKM Ritel Indonesia</p>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-2 gap-6 text-xs">
              <div className="bg-slate-50 p-5 rounded-2xl border border-slate-200 space-y-3">
                <h3 className="font-black text-slate-900 uppercase tracking-wider text-xs">ASET (AKTIVA)</h3>
                <div className="space-y-1.5 pl-2">
                  <div className="flex justify-between text-slate-600">
                    <span>Kas & Rekening Bank</span>
                    <span className="font-bold tabular-nums">{formatRupiah(balanceSheet.current_assets?.cash)}</span>
                  </div>
                  <div className="flex justify-between text-slate-600">
                    <span>Piutang Usaha Pelanggan</span>
                    <span className="font-bold tabular-nums">{formatRupiah(balanceSheet.current_assets?.receivables)}</span>
                  </div>
                  <div className="flex justify-between text-slate-600">
                    <span>Persediaan Barang Dagang (FIFO)</span>
                    <span className="font-bold tabular-nums">{formatRupiah(balanceSheet.current_assets?.inventory)}</span>
                  </div>
                </div>
                <div className="pt-3 border-t border-slate-300 flex justify-between font-black text-slate-900 text-sm">
                  <span>TOTAL ASET</span>
                  <span className="tabular-nums text-teal-800">{formatRupiah(balanceSheet.total_assets)}</span>
                </div>
              </div>

              <div className="bg-slate-50 p-5 rounded-2xl border border-slate-200 space-y-3">
                <h3 className="font-black text-slate-900 uppercase tracking-wider text-xs">KEWAJIBAN & EKUITAS (PASIVA)</h3>
                <div className="space-y-1.5 pl-2">
                  <div className="flex justify-between text-slate-600">
                    <span>Utang Usaha Pemasok (AP)</span>
                    <span className="font-bold tabular-nums">{formatRupiah(balanceSheet.liabilities?.payables)}</span>
                  </div>
                  <div className="flex justify-between text-slate-600">
                    <span>Modal Disetor Pemilik Toko</span>
                    <span className="font-bold tabular-nums">{formatRupiah(balanceSheet.equity?.capital)}</span>
                  </div>
                  <div className="flex justify-between text-slate-600">
                    <span>Laba Ditahan & Berjalan</span>
                    <span className="font-bold tabular-nums">{formatRupiah(balanceSheet.equity?.retained_earnings)}</span>
                  </div>
                </div>
                <div className="pt-3 border-t border-slate-300 flex justify-between font-black text-slate-900 text-sm">
                  <span>TOTAL KEWAJIBAN & EKUITAS</span>
                  <span className="tabular-nums text-teal-800">{formatRupiah(balanceSheet.total_liabilities + balanceSheet.total_equity)}</span>
                </div>
              </div>
            </div>
          </div>
        )}

        {/* ========================================================================= */}
        {/* TAB 7: AR / AP */}
        {/* ========================================================================= */}
        {tab === 'ar_ap' && (
          <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div className="bg-white rounded-3xl border border-slate-200 p-5 shadow-xs space-y-3">
              <div className="flex justify-between items-center pb-2 border-b border-slate-100">
                <h3 className="text-sm font-black text-slate-900">Piutang Usaha Pelanggan (AR)</h3>
                <span className="text-[10px] bg-teal-50 text-teal-800 font-bold px-2 py-0.5 rounded-full">Penjualan Tempo</span>
              </div>
              <div className="space-y-2">
                {receivables.length === 0 ? (
                  <div className="py-10 px-4 text-center rounded-2xl bg-slate-50 border border-dashed border-slate-200 text-xs text-slate-500">
                    Belum ada piutang usaha pelanggan yang tercatat.
                  </div>
                ) : (
                  receivables.map((ar) => (
                    <div key={ar.id} className="p-3 bg-slate-50 rounded-xl border border-slate-200 text-xs flex justify-between items-center gap-3">
                      <div className="min-w-0">
                        <div className="font-bold text-slate-800 truncate">{ar.customer_name}</div>
                        <div className="text-[10px] text-slate-500 font-mono">
                          {ar.invoice_number} | JT: {formatDateId(ar.due_date)}
                        </div>
                      </div>
                      <span className="font-black text-teal-800 tabular-nums whitespace-nowrap">{formatRupiah(ar.remaining_balance)}</span>
                    </div>
                  ))
                )}
              </div>
            </div>

            <div className="bg-white rounded-3xl border border-slate-200 p-5 shadow-xs space-y-3">
              <div className="flex justify-between items-center pb-2 border-b border-slate-100">
                <h3 className="text-sm font-black text-slate-900">Utang Usaha Supplier (AP)</h3>
                <span className="text-[10px] bg-rose-50 text-rose-800 font-bold px-2 py-0.5 rounded-full">Faktur Pemasok</span>
              </div>
              <div className="space-y-2">
                {payables.length === 0 ? (
                  <div className="py-10 px-4 text-center rounded-2xl bg-slate-50 border border-dashed border-slate-200 text-xs text-slate-500">
                    Belum ada utang usaha pemasok yang tercatat.
                  </div>
                ) : (
                  payables.map((ap) => (
                    <div key={ap.id} className="p-3 bg-slate-50 rounded-xl border border-slate-200 text-xs flex justify-between items-center gap-3">
                      <div className="min-w-0">
                        <div className="font-bold text-slate-800 truncate">{ap.supplier_name}</div>
                        <div className="text-[10px] text-slate-500 font-mono">
                          {ap.po_number} | JT: {formatDateId(ap.due_date)}
                        </div>
                      </div>
                      <span className="font-black text-rose-700 tabular-nums whitespace-nowrap">{formatRupiah(ap.remaining_balance)}</span>
                    </div>
                  ))
                )}
              </div>
            </div>
          </div>
        )}
      </div>

      {/* ========================================================================= */}
      {/* MODAL 1: CATAT BEBAN / EXPENSE VOUCHER BARU */}
      {/* ========================================================================= */}
      {isExpenseModalOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl shadow-2xl max-w-lg w-full flex flex-col overflow-hidden border border-slate-100 animate-scale-in">
            <div className="bg-gradient-to-r from-teal-800 to-[#0D9488] p-5 text-white flex items-center justify-between shrink-0">
              <div className="flex items-center space-x-3">
                <div className="p-2 bg-white/10 rounded-xl">
                  <Receipt className="w-5 h-5 text-teal-200" />
                </div>
                <div>
                  <h3 className="text-base font-black tracking-tight">Voucher Pengeluaran Beban</h3>
                  <p className="text-xs text-teal-100 mt-0.5">Catat biaya operasional toko mandiri & potong saldo kas/bank</p>
                </div>
              </div>
              <button
                onClick={() => setIsExpenseModalOpen(false)}
                className="p-1.5 rounded-full hover:bg-white/20 transition-colors text-white"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleCreateExpense} className="p-6 space-y-4 overflow-y-auto">
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">
                    Akun Pembayar <span className="text-rose-500">*</span>
                  </label>
                  <select
                    value={expenseAccountId}
                    onChange={(e) => setExpenseAccountId(Number(e.target.value))}
                    className="w-full text-xs p-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-teal-500 font-medium"
                  >
                    {financialAccounts.map((acc) => (
                      <option key={acc.id} value={acc.id}>
                        {acc.account_name} ({formatRupiah(acc.current_balance)})
                      </option>
                    ))}
                  </select>
                </div>

                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">Tanggal Beban</label>
                  <input
                    type="date"
                    required
                    value={expenseDate}
                    onChange={(e) => setExpenseDate(e.target.value)}
                    className="w-full text-xs p-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-teal-500 font-medium"
                  />
                </div>
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Penerima Dana (Payee / Vendor)</label>
                <input
                  type="text"
                  placeholder="Contoh: PT PLN Persero / Pemilik Ruko / Bpk. Joko"
                  value={expensePayee}
                  onChange={(e) => setExpensePayee(e.target.value)}
                  className="w-full text-xs p-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-teal-500 font-medium"
                />
              </div>

              {/* Rincian Pos Beban */}
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-2">
                  Pos Kategori & Nilai Biaya
                </label>
                <div className="space-y-2">
                  {expenseItems.map((item, idx) => (
                    <div key={idx} className="p-3 bg-slate-50 rounded-xl border border-slate-200 space-y-2">
                      <div className="grid grid-cols-2 gap-2">
                        <select
                          value={item.expense_category_id}
                          onChange={(e) => {
                            const val = Number(e.target.value);
                            setExpenseItems(
                              expenseItems.map((it, i) => (i === idx ? { ...it, expense_category_id: val } : it))
                            );
                          }}
                          className="w-full text-xs p-1.5 bg-white border border-slate-200 rounded-lg font-medium"
                        >
                          {expenseCategories.map((c) => (
                            <option key={c.id} value={c.id}>
                              {c.name}
                            </option>
                          ))}
                        </select>

                        <FormattedNumberInput
                          min={1}
                          required
                          value={item.amount}
                          onChange={(val) => {
                            setExpenseItems(
                              expenseItems.map((it, i) => (i === idx ? { ...it, amount: val } : it))
                            );
                          }}
                          className="w-full text-xs p-1.5 bg-white border border-slate-200 rounded-lg text-right font-black tabular-nums"
                          placeholder="Nominal Rp"
                        />
                      </div>

                      <input
                        type="text"
                        required
                        value={item.description}
                        onChange={(e) => {
                          const val = e.target.value;
                          setExpenseItems(
                            expenseItems.map((it, i) => (i === idx ? { ...it, description: val } : it))
                          );
                        }}
                        className="w-full text-xs p-1.5 bg-white border border-slate-200 rounded-lg"
                        placeholder="Uraian keperluan biaya..."
                      />
                    </div>
                  ))}
                </div>
              </div>

              {/* Total Banner */}
              <div className="p-3.5 bg-teal-50 border border-teal-200 rounded-2xl flex justify-between items-center text-xs">
                <span className="font-bold text-teal-800">Total Pengeluaran Beban:</span>
                <span className="font-black text-base text-teal-900 tabular-nums">
                  {formatRupiah(calculateExpenseTotal())}
                </span>
              </div>

              <div className="flex items-center justify-end space-x-2 pt-3 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => setIsExpenseModalOpen(false)}
                  className="px-4 py-2 border border-slate-200 text-slate-600 rounded-xl text-xs font-bold hover:bg-slate-50 cursor-pointer"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={isLoading || calculateExpenseTotal() <= 0}
                  className="px-4 py-2 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-bold shadow-md shadow-teal-900/20 cursor-pointer"
                >
                  Simpan Voucher Beban
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* ========================================================================= */}
      {/* MODAL 2: REKONSILIASI BANK BARU */}
      {/* ========================================================================= */}
      {isRecModalOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl shadow-2xl max-w-lg w-full flex flex-col overflow-hidden border border-slate-100 animate-scale-in">
            <div className="bg-gradient-to-r from-teal-800 to-[#0D9488] p-5 text-white flex items-center justify-between shrink-0">
              <div className="flex items-center space-x-3">
                <div className="p-2 bg-white/10 rounded-xl">
                  <Scale className="w-5 h-5 text-teal-200" />
                </div>
                <div>
                  <h3 className="text-base font-black tracking-tight">Sesi Rekonsiliasi Bank</h3>
                  <p className="text-xs text-teal-100 mt-0.5">Pencocokan saldo mutasi rekening koran bank riil</p>
                </div>
              </div>
              <button
                onClick={() => setIsRecModalOpen(false)}
                className="p-1.5 rounded-full hover:bg-white/20 transition-colors text-white"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleCreateReconciliation} className="p-6 space-y-4">
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">
                    Rekening Bank <span className="text-rose-500">*</span>
                  </label>
                  <select
                    value={recAccountId}
                    onChange={(e) => setRecAccountId(Number(e.target.value))}
                    className="w-full text-xs p-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-teal-500 font-medium"
                  >
                    {financialAccounts.map((acc) => (
                      <option key={acc.id} value={acc.id}>
                        {acc.account_name}
                      </option>
                    ))}
                  </select>
                </div>

                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">Tanggal Cut-off Koran</label>
                  <input
                    type="date"
                    required
                    value={recDate}
                    onChange={(e) => setRecDate(e.target.value)}
                    className="w-full text-xs p-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-teal-500 font-medium"
                  />
                </div>
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  Saldo Akhir Rekening Koran Bank Riil (Rp) <span className="text-rose-500">*</span>
                </label>
                <FormattedNumberInput
                  required
                  min={0}
                  value={recStatementBalance}
                  onChange={(val) => setRecStatementBalance(val)}
                  placeholder="0"
                  className="w-full text-xs p-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-teal-500 font-bold tabular-nums text-slate-900"
                />
              </div>

              {/* Komparasi Real-Time */}
              <div className="bg-slate-50 p-4 rounded-2xl border border-slate-200 space-y-2 text-xs">
                <div className="flex justify-between">
                  <span className="text-slate-500">Saldo Buku Sistem Saat Ini:</span>
                  <span className="font-bold text-slate-800 tabular-nums">{formatRupiah(currentBookBalance)}</span>
                </div>
                <div className="flex justify-between">
                  <span className="text-slate-500">Saldo Rekening Koran Bank:</span>
                  <span className="font-bold text-slate-800 tabular-nums">{formatRupiah(recStatementBalance)}</span>
                </div>
                <div className="flex justify-between pt-2 border-t border-slate-200 font-black">
                  <span>Selisih Rekonsiliasi:</span>
                  <span className={`tabular-nums ${Math.abs(currentDiff) < 0.01 ? 'text-emerald-700' : 'text-rose-700'}`}>
                    {formatRupiah(currentDiff)} {Math.abs(currentDiff) < 0.01 ? '(KLOP)' : '(SELISIH)'}
                  </span>
                </div>
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Catatan Audit Rekonsiliasi</label>
                <textarea
                  rows={2}
                  value={recNotes}
                  onChange={(e) => setRecNotes(e.target.value)}
                  placeholder="Keterangan setoran dalam proses atau kliring..."
                  className="w-full text-xs p-2 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-teal-500"
                />
              </div>

              <div className="flex items-center justify-end space-x-2 pt-3 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => setIsRecModalOpen(false)}
                  className="px-4 py-2 border border-slate-200 text-slate-600 rounded-xl text-xs font-bold hover:bg-slate-50 cursor-pointer"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={isLoading}
                  className="px-4 py-2 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-bold shadow-md shadow-teal-900/20 cursor-pointer"
                >
                  Simpan Rekonsiliasi Bank
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* ========================================================================= */}
      {/* MODAL 3: TRANSAKSI KAS LAMA */}
      {/* ========================================================================= */}
      {isCashModalOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl shadow-2xl max-w-md w-full flex flex-col overflow-hidden border border-slate-100 animate-scale-in">
            <div className="bg-slate-900 p-5 text-white flex items-center justify-between">
              <div>
                <h3 className="text-base font-black tracking-tight">Catat Transaksi Kas Harian</h3>
                <p className="text-xs text-slate-400 mt-0.5">Mutasi uang tunai operasional kasir / toko</p>
              </div>
              <button
                onClick={() => setIsCashModalOpen(false)}
                className="p-1.5 rounded-full hover:bg-white/10 transition-colors text-slate-400 hover:text-white"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleCreateCashTx} className="p-6 space-y-4">
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Pilih Titik Kas / Bank</label>
                <select
                  value={cashAccount}
                  onChange={(e) => setCashAccount(e.target.value)}
                  className="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs font-semibold text-slate-800 focus:ring-2 focus:ring-[#0D9488] focus:outline-none"
                >
                  <option value="Kas Operasional Toko">Kas Operasional Toko</option>
                  <option value="Bank BCA Giro">Bank BCA Giro</option>
                  <option value="Bank Mandiri Giro">Bank Mandiri Giro</option>
                  <option value="Kas Laci Kasir Shift">Kas Laci Kasir Shift</option>
                </select>
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">Arah Arus Kas</label>
                  <div className="grid grid-cols-2 gap-2">
                    <button
                      type="button"
                      onClick={() => setCashType('cash_in')}
                      className={`py-2 px-2 text-xs font-bold rounded-xl border text-center transition-all ${
                        cashType === 'cash_in'
                          ? 'bg-teal-50 border-[#0D9488] text-teal-900 shadow-xs'
                          : 'border-slate-200 text-slate-600'
                      }`}
                    >
                      Masuk (+)
                    </button>
                    <button
                      type="button"
                      onClick={() => setCashType('cash_out')}
                      className={`py-2 px-2 text-xs font-bold rounded-xl border text-center transition-all ${
                        cashType === 'cash_out'
                          ? 'bg-rose-50 border-rose-500 text-rose-900 shadow-xs'
                          : 'border-slate-200 text-slate-600'
                      }`}
                    >
                      Keluar (-)
                    </button>
                  </div>
                </div>

                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">Nominal (Rp)</label>
                  <FormattedNumberInput
                    required
                    min={1000}
                    value={cashAmount}
                    onChange={(val) => setCashAmount(val)}
                    className="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs font-bold text-slate-900 focus:ring-2 focus:ring-[#0D9488] focus:outline-none"
                  />
                </div>
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Uraian / Keterangan Keperluan</label>
                <input
                  type="text"
                  required
                  value={cashDesc}
                  onChange={(e) => setCashDesc(e.target.value)}
                  placeholder="Contoh: Beli lakban & kantong plastik kresek"
                  className="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs focus:ring-2 focus:ring-[#0D9488] focus:outline-none"
                />
              </div>

              <div className="flex items-center justify-end space-x-2 pt-3 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => setIsCashModalOpen(false)}
                  className="px-4 py-2 border border-slate-200 text-slate-600 rounded-xl text-xs font-bold hover:bg-slate-50"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  className="px-4 py-2 bg-[#0D9488] text-white rounded-xl text-xs font-bold hover:bg-[#0F766E] shadow-md shadow-teal-900/20"
                >
                  Simpan Transaksi Kas
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
