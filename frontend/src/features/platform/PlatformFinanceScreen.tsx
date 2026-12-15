import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { apiClient } from '../../services/api/apiClient';
import { FormattedNumberInput } from '../../components/common/FormattedNumberInput';
import {
  Landmark,
  TrendingUp,
  TrendingDown,
  Wallet,
  ArrowLeftRight,
  Plus,
  RefreshCw,
  Search,
  Eye,
  Download,
  Lock,
  Pencil,
  X,
  Upload,
  FileText,
  AlertTriangle,
  CheckCircle2,
  Building2,
  Tag,
} from 'lucide-react';

type FinanceSubTab = 'overview' | 'ledger' | 'accounts' | 'pnl';
type TxTypeFilter = 'all' | 'income' | 'expense' | 'transfer';

interface FinanceSummary {
  total_balance: number;
  income_this_month: number;
  expense_this_month: number;
  net_profit_this_month: number;
  profit_margin_pct: number;
}

interface MonthlyTrendItem {
  month: string;
  label: string;
  income: number;
  expense: number;
  net: number;
}

interface FinanceAccount {
  id: number;
  code: string;
  name: string;
  account_type: 'bank' | 'cash' | 'ewallet' | 'gateway';
  bank_name?: string | null;
  account_number?: string | null;
  account_holder?: string | null;
  opening_balance: number;
  current_balance: number;
  total_in: number;
  total_out: number;
  is_active: boolean;
  is_billing_channel?: boolean;
  notes?: string | null;
}

interface FinanceTransaction {
  id: number;
  tx_number: string;
  account_id: number;
  account_name: string;
  to_account_id?: number | null;
  to_account_name?: string | null;
  tx_type: 'income' | 'expense' | 'transfer';
  category: string;
  amount: number;
  tx_date: string;
  description: string;
  reference_number?: string | null;
  saas_invoice_id?: number | null;
  linked_invoice_number?: string | null;
  has_proof: boolean;
  creator_name?: string | null;
  created_at: string;
}

interface PnlBreakdownItem {
  category: string;
  total: number;
}

interface FinancePnl {
  period: string;
  income_by_category: PnlBreakdownItem[];
  expense_by_category: PnlBreakdownItem[];
  total_income: number;
  total_expense: number;
  net_profit: number;
}

interface FinanceCategories {
  income: string[];
  expense: string[];
}

interface FinanceOverviewPayload {
  summary: FinanceSummary;
  monthly_trend: MonthlyTrendItem[];
  accounts: FinanceAccount[];
  transactions: FinanceTransaction[];
  pnl: FinancePnl;
  categories: FinanceCategories;
}

const formatIdr = (val: number | string | null | undefined): string => {
  const num = Number(val ?? 0);
  return `Rp ${Math.round(num).toLocaleString('id-ID')}`;
};

const formatNum = (val: number | string | null | undefined): string => {
  const num = Number(val ?? 0);
  return Math.round(num).toLocaleString('id-ID');
};

const getCurrentMonthPeriod = (): string => {
  const now = new Date();
  const y = now.getFullYear();
  const m = String(now.getMonth() + 1).padStart(2, '0');
  return `${y}-${m}`;
};

const getTodayDate = (): string => {
  const now = new Date();
  const y = now.getFullYear();
  const m = String(now.getMonth() + 1).padStart(2, '0');
  const d = String(now.getDate()).padStart(2, '0');
  return `${y}-${m}-${d}`;
};

const ACCOUNT_TYPE_LABELS: Record<FinanceAccount['account_type'], string> = {
  bank: 'Rekening Bank',
  cash: 'Kas Tunai',
  ewallet: 'E-Wallet / Payment Gateway',
  gateway: 'Settlement Gateway & QRIS',
};

const TX_TYPE_BADGE: Record<FinanceTransaction['tx_type'], { label: string; cls: string }> = {
  income: { label: 'Pemasukan', cls: 'bg-emerald-50 text-emerald-700 border-emerald-200' },
  expense: { label: 'Pengeluaran', cls: 'bg-rose-50 text-rose-700 border-rose-200' },
  transfer: { label: 'Transfer', cls: 'bg-sky-50 text-sky-700 border-sky-200' },
};

export const PlatformFinanceScreen: React.FC = () => {
  const [subTab, setSubTab] = useState<FinanceSubTab>('overview');
  const [loading, setLoading] = useState<boolean>(true);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);
  const [forbiddenMsg, setForbiddenMsg] = useState<string | null>(null);
  const [toast, setToast] = useState<{ type: 'success' | 'error'; text: string } | null>(null);

  // Filters
  const [period, setPeriod] = useState<string>(getCurrentMonthPeriod());
  const [accountIdFilter, setAccountIdFilter] = useState<string>('all');
  const [txTypeFilter, setTxTypeFilter] = useState<TxTypeFilter>('all');
  const [searchQuery, setSearchQuery] = useState<string>('');

  // Data
  const [data, setData] = useState<FinanceOverviewPayload | null>(null);

  // Transaction Modal
  const [txModalMode, setTxModalMode] = useState<'income_expense' | 'transfer' | null>(null);
  const [txType, setTxType] = useState<'income' | 'expense'>('expense');
  const [txAccountId, setTxAccountId] = useState<number>(0);
  const [txToAccountId, setTxToAccountId] = useState<number>(0);
  const [txCategory, setTxCategory] = useState<string>('');
  const [txAmount, setTxAmount] = useState<number>(0);
  const [txDate, setTxDate] = useState<string>(getTodayDate());
  const [txDescription, setTxDescription] = useState<string>('');
  const [txRefNumber, setTxRefNumber] = useState<string>('');
  const [txProofFile, setTxProofFile] = useState<File | null>(null);
  const [txSubmitting, setTxSubmitting] = useState<boolean>(false);

  // Account Modal & Edit Lock
  const [editingAccountId, setEditingAccountId] = useState<number | null>(null);
  const [editAccName, setEditAccName] = useState<string>('');
  const [editAccType, setEditAccType] = useState<'bank' | 'cash' | 'ewallet' | 'gateway'>('bank');
  const [editAccBankName, setEditAccBankName] = useState<string>('');
  const [editAccNumber, setEditAccNumber] = useState<string>('');
  const [editAccHolder, setEditAccHolder] = useState<string>('');
  const [editAccOpening, setEditAccOpening] = useState<number>(0);
  const [editAccActive, setEditAccActive] = useState<boolean>(true);
  const [editAccBilling, setEditAccBilling] = useState<boolean>(false);
  const [editAccNotes, setEditAccNotes] = useState<string>('');
  const [accSubmitting, setAccSubmitting] = useState<boolean>(false);

  const [showAddAccountModal, setShowAddAccountModal] = useState<boolean>(false);
  const [newAccCode, setNewAccCode] = useState<string>('');
  const [newAccName, setNewAccName] = useState<string>('');
  const [newAccType, setNewAccType] = useState<'bank' | 'cash' | 'ewallet' | 'gateway'>('bank');
  const [newAccBankName, setNewAccBankName] = useState<string>('');
  const [newAccNumber, setNewAccNumber] = useState<string>('');
  const [newAccHolder, setNewAccHolder] = useState<string>('');
  const [newAccOpening, setNewAccOpening] = useState<number>(0);
  const [newAccBilling, setNewAccBilling] = useState<boolean>(false);
  const [newAccNotes, setNewAccNotes] = useState<string>('');

  // Proof Preview Modal
  const [proofPreview, setProofPreview] = useState<{
    txNumber: string;
    url: string;
    mime: string;
  } | null>(null);
  const [proofLoading, setProofLoading] = useState<boolean>(false);

  const showToast = (type: 'success' | 'error', text: string) => {
    setToast({ type, text });
    window.setTimeout(() => setToast(null), 4000);
  };

  const fetchOverview = useCallback(async () => {
    setLoading(true);
    setErrorMsg(null);
    setForbiddenMsg(null);
    try {
      const params: Record<string, string> = {
        period,
        tx_type: txTypeFilter,
      };
      if (accountIdFilter !== 'all') {
        params.account_id = accountIdFilter;
      }
      if (searchQuery.trim() !== '') {
        params.search = searchQuery.trim();
      }
      const res: any = await apiClient.get('/platform/finance/overview', { params });
      const payload: FinanceOverviewPayload = res?.data?.summary ? res.data : res?.data?.data;
      if (payload) {
        setData(payload);
      }
    } catch (err: any) {
      const status = err?.response?.status;
      const code = err?.response?.data?.error_code || err?.response?.data?.code || err?.response?.data?.title;
      const detail = err?.response?.data?.message || err?.response?.data?.detail || err?.message;
      if (status === 403 || code === 'ERR_PLATFORM_FINANCE_ONLY') {
        setForbiddenMsg(detail || 'Akses ditolak. Modul Keuangan Platform hanya untuk Super Admin & Platform Finance.');
      } else {
        setErrorMsg(detail || 'Gagal memuat data Keuangan Platform.');
      }
    } finally {
      setLoading(false);
    }
  }, [period, accountIdFilter, txTypeFilter, searchQuery]);

  useEffect(() => {
    fetchOverview();
  }, [fetchOverview]);

  useEffect(() => {
    return () => {
      if (proofPreview?.url) {
        URL.revokeObjectURL(proofPreview.url);
      }
    };
  }, [proofPreview]);

  const monthOptions = useMemo(() => {
    const opts: { value: string; label: string }[] = [{ value: 'all', label: 'Semua Periode' }];
    const now = new Date();
    const formatter = new Intl.DateTimeFormat('id-ID', { month: 'long', year: 'numeric' });
    for (let i = 0; i < 12; i++) {
      const d = new Date(now.getFullYear(), now.getMonth() - i, 1);
      const val = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
      opts.push({ value: val, label: formatter.format(d) });
    }
    return opts;
  }, []);

  const maxTrendVal = useMemo(() => {
    if (!data?.monthly_trend?.length) return 1;
    const maxVal = Math.max(
      ...data.monthly_trend.map((m) => Math.max(Number(m.income || 0), Number(m.expense || 0))),
      1
    );
    return maxVal;
  }, [data]);

  const openTxModal = (mode: 'income_expense' | 'transfer') => {
    const activeAccs = (data?.accounts || []).filter((a) => a.is_active);
    const firstId = activeAccs[0]?.id || data?.accounts?.[0]?.id || 0;
    const secondId = activeAccs[1]?.id || firstId;
    setTxModalMode(mode);
    setTxType('expense');
    setTxAccountId(firstId);
    setTxToAccountId(secondId);
    const defaultCats = mode === 'transfer' ? ['Transfer Antar Rekening'] : (data?.categories?.expense || []);
    setTxCategory(defaultCats[0] || 'Lain-lain');
    setTxAmount(0);
    setTxDate(getTodayDate());
    setTxDescription('');
    setTxRefNumber('');
    setTxProofFile(null);
  };

  const handleTxTypeChange = (nextType: 'income' | 'expense') => {
    setTxType(nextType);
    const cats = nextType === 'income' ? (data?.categories?.income || []) : (data?.categories?.expense || []);
    setTxCategory(cats[0] || '');
  };

  const handleSubmitTransaction = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!txAccountId || txAmount <= 0 || !txDescription.trim()) {
      showToast('error', 'Lengkapi rekening, nominal (> 0), dan keterangan transaksi.');
      return;
    }
    if (txModalMode === 'transfer' && (!txToAccountId || txToAccountId === txAccountId)) {
      showToast('error', 'Rekening tujuan harus berbeda dari rekening sumber.');
      return;
    }

    setTxSubmitting(true);
    try {
      const formData = new FormData();
      formData.append('tx_type', txModalMode === 'transfer' ? 'transfer' : txType);
      formData.append('account_id', String(txAccountId));
      if (txModalMode === 'transfer') {
        formData.append('to_account_id', String(txToAccountId));
        formData.append('category', 'Transfer Antar Rekening');
      } else {
        formData.append('category', txCategory);
      }
      formData.append('amount', String(txAmount));
      formData.append('tx_date', txDate);
      formData.append('description', txDescription.trim());
      if (txRefNumber.trim()) {
        formData.append('reference_number', txRefNumber.trim());
      }
      if (txProofFile) {
        formData.append('proof', txProofFile);
      }

      await apiClient.post('/platform/finance/transactions', formData, {
        headers: { 'Content-Type': 'multipart/form-data' },
      });
      setTxModalMode(null);
      showToast('success', 'Transaksi kas platform berhasil dicatat.');
      await fetchOverview();
    } catch (err: any) {
      const msg = err?.response?.data?.detail || err?.response?.data?.message || 'Gagal menyimpan transaksi.';
      showToast('error', msg);
    } finally {
      setTxSubmitting(false);
    }
  };

  const handleViewProof = async (tx: FinanceTransaction) => {
    setProofLoading(true);
    try {
      const res: any = await apiClient.get(`/platform/finance/transactions/${tx.id}/proof`, {
        responseType: 'blob',
      });
      const blob = res instanceof Blob ? res : new Blob([res]);
      const url = URL.createObjectURL(blob);
      setProofPreview({
        txNumber: tx.tx_number,
        url,
        mime: blob.type || 'image/jpeg',
      });
    } catch {
      showToast('error', 'Gagal membuka lampiran bukti transaksi.');
    } finally {
      setProofLoading(false);
    }
  };

  const startEditAccount = (acc: FinanceAccount) => {
    setEditingAccountId(acc.id);
    setEditAccName(acc.name);
    setEditAccType(acc.account_type);
    setEditAccBankName(acc.bank_name || '');
    setEditAccNumber(acc.account_number || '');
    setEditAccHolder(acc.account_holder || '');
    setEditAccOpening(Number(acc.opening_balance || 0));
    setEditAccActive(Boolean(acc.is_active));
    setEditAccBilling(Boolean(acc.is_billing_channel));
    setEditAccNotes(acc.notes || '');
  };

  const cancelEditAccount = () => {
    setEditingAccountId(null);
  };

  const handleSaveAccountEdit = async (accId: number) => {
    if (!editAccName.trim()) {
      showToast('error', 'Nama rekening tidak boleh kosong.');
      return;
    }
    setAccSubmitting(true);
    try {
      await apiClient.put(`/platform/finance/accounts/${accId}`, {
        name: editAccName.trim(),
        account_type: editAccType,
        bank_name: editAccType === 'bank' ? editAccBankName.trim() || null : null,
        account_number: editAccNumber.trim() || null,
        account_holder: editAccHolder.trim() || null,
        opening_balance: editAccOpening,
        is_active: editAccActive,
        is_billing_channel: editAccType === 'bank' && editAccActive ? editAccBilling : false,
        notes: editAccNotes.trim() || null,
      });
      setEditingAccountId(null);
      showToast('success', 'Rekening kas/bank berhasil diperbarui & disinkronkan.');
      await fetchOverview();
    } catch (err: any) {
      const msg = err?.response?.data?.detail || err?.response?.data?.message || 'Gagal memperbarui rekening.';
      showToast('error', msg);
    } finally {
      setAccSubmitting(false);
    }
  };

  const handleCreateAccount = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!newAccCode.trim() || !newAccName.trim()) {
      showToast('error', 'Kode rekening dan nama rekening wajib diisi.');
      return;
    }
    setAccSubmitting(true);
    try {
      await apiClient.post('/platform/finance/accounts', {
        code: newAccCode.trim().toUpperCase(),
        name: newAccName.trim(),
        account_type: newAccType,
        bank_name: newAccType === 'bank' ? newAccBankName.trim() || null : null,
        account_number: newAccNumber.trim() || null,
        account_holder: newAccHolder.trim() || null,
        opening_balance: newAccOpening,
        is_billing_channel: newAccType === 'bank' ? newAccBilling : false,
        notes: newAccNotes.trim() || null,
      });
      setShowAddAccountModal(false);
      setNewAccCode('');
      setNewAccName('');
      setNewAccBankName('');
      setNewAccNumber('');
      setNewAccHolder('');
      setNewAccOpening(0);
      setNewAccBilling(false);
      setNewAccNotes('');
      showToast('success', 'Rekening baru berhasil ditambahkan.');
      await fetchOverview();
    } catch (err: any) {
      const msg = err?.response?.data?.detail || err?.response?.data?.message || 'Gagal menambah rekening.';
      showToast('error', msg);
    } finally {
      setAccSubmitting(false);
    }
  };

  const handleExportPnlExcel = () => {
    if (!data?.pnl) return;
    const periodLabel = data.pnl.period === 'all' ? 'Semua Periode' : data.pnl.period;
    const escapeHtml = (str: string) =>
      String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

    const incomeRows =
      data.pnl.income_by_category.length === 0
        ? `<tr><td colspan="2" style="color:#64748b;font-style:italic;">Belum ada pendapatan pada periode ini.</td></tr>`
        : data.pnl.income_by_category
            .map(
              (item) =>
                `<tr><td>${escapeHtml(item.category)}</td><td style="text-align:right;mso-number-format:'\\#\\,\\#\\#0';">${Math.round(
                  item.total
                )}</td></tr>`
            )
            .join('');

    const expenseRows =
      data.pnl.expense_by_category.length === 0
        ? `<tr><td colspan="2" style="color:#64748b;font-style:italic;">Belum ada pengeluaran pada periode ini.</td></tr>`
        : data.pnl.expense_by_category
            .map(
              (item) =>
                `<tr><td>${escapeHtml(item.category)}</td><td style="text-align:right;mso-number-format:'\\#\\,\\#\\#0';">${Math.round(
                  item.total
                )}</td></tr>`
            )
            .join('');

    const html = `
      <html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">
      <head>
        <meta charset="UTF-8" />
        <!--[if gte mso 9]><xml><x:ExcelWorkbook><x:ExcelWorksheets><x:ExcelWorksheet><x:Name>Laba Rugi</x:Name><x:WorksheetOptions><x:DisplayGridlines/></x:WorksheetOptions></x:ExcelWorksheet></x:ExcelWorksheets></x:ExcelWorkbook></xml><![endif]-->
        <style>
          body { font-family: 'Plus Jakarta Sans', Arial, sans-serif; font-size: 11pt; color: #0f172a; }
          table { border-collapse: collapse; width: 100%; }
          th, td { border: 1px solid #cbd5e1; padding: 6px 10px; }
          .title { font-size: 14pt; font-weight: bold; color: #115e59; border: none; padding: 4px 0; }
          .subtitle { font-size: 10pt; color: #475569; border: none; padding: 2px 0 12px 0; }
          .section-inc { background-color: #ecfdf5; color: #065f46; font-weight: bold; }
          .section-exp { background-color: #fff1f2; color: #9f1239; font-weight: bold; }
          .total-row { background-color: #f8fafc; font-weight: bold; }
          .net-row { background-color: #0d9488; color: #ffffff; font-weight: bold; font-size: 12pt; }
        </style>
      </head>
      <body>
        <table>
          <tr><td colspan="2" class="title">Laporan Laba Rugi (Profit &amp; Loss) - SalamPOS Platform</td></tr>
          <tr><td colspan="2" class="subtitle">Periode: ${escapeHtml(periodLabel)} | Dicetak: ${escapeHtml(
      new Date().toLocaleString('id-ID')
    )}</td></tr>
          <tr><th style="background:#115e59;color:#fff;text-align:left;">Uraian / Kategori</th><th style="background:#115e59;color:#fff;text-align:right;">Nominal (Rp)</th></tr>
          <tr><td colspan="2" class="section-inc">PENDAPATAN (REVENUE)</td></tr>
          ${incomeRows}
          <tr class="total-row"><td>Total Pendapatan</td><td style="text-align:right;mso-number-format:'\\#\\,\\#\\#0';">${Math.round(
            data.pnl.total_income
          )}</td></tr>
          <tr><td colspan="2" style="border:none;height:10px;"></td></tr>
          <tr><td colspan="2" class="section-exp">BEBAN OPERASIONAL (OPEX)</td></tr>
          ${expenseRows}
          <tr class="total-row"><td>Total Beban Operasional</td><td style="text-align:right;mso-number-format:'\\#\\,\\#\\#0';">${Math.round(
            data.pnl.total_expense
          )}</td></tr>
          <tr><td colspan="2" style="border:none;height:10px;"></td></tr>
          <tr class="net-row"><td>LABA / RUGI BERSIH PLATFORM</td><td style="text-align:right;mso-number-format:'\\#\\,\\#\\#0';">${Math.round(
            data.pnl.net_profit
          )}</td></tr>
        </table>
      </body>
      </html>
    `;

    const blob = new Blob(['\uFEFF' + html], { type: 'application/vnd.ms-excel;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `salampos-laba-rugi-${data.pnl.period}.xls`;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(url);
  };

  const handleExportPnlPdf = () => {
    if (!data?.pnl) return;
    const periodLabel = data.pnl.period === 'all' ? 'Semua Periode' : data.pnl.period;
    const escapeHtml = (str: string) =>
      String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

    const incomeRows =
      data.pnl.income_by_category.length === 0
        ? `<tr><td colspan="2" class="empty">Belum ada pendapatan pada periode ini.</td></tr>`
        : data.pnl.income_by_category
            .map(
              (item) =>
                `<tr><td>${escapeHtml(item.category)}</td><td class="num">${formatIdr(item.total)}</td></tr>`
            )
            .join('');

    const expenseRows =
      data.pnl.expense_by_category.length === 0
        ? `<tr><td colspan="2" class="empty">Belum ada pengeluaran pada periode ini.</td></tr>`
        : data.pnl.expense_by_category
            .map(
              (item) =>
                `<tr><td>${escapeHtml(item.category)}</td><td class="num">${formatIdr(item.total)}</td></tr>`
            )
            .join('');

    const printWin = window.open('', '_blank', 'width=900,height=700');
    if (!printWin) {
      showToast('error', 'Popup diblokir browser. Izinkan popup untuk mencetak/simpan PDF.');
      return;
    }

    printWin.document.open();
    printWin.document.write(`
      <!DOCTYPE html>
      <html lang="id">
      <head>
        <meta charset="UTF-8" />
        <title>Laporan Laba Rugi Platform SalamPOS - ${escapeHtml(periodLabel)}</title>
        <style>
          @page { size: A4 portrait; margin: 16mm; }
          body { font-family: 'Plus Jakarta Sans', 'Segoe UI', Arial, sans-serif; color: #0f172a; margin: 0; padding: 24px; background: #fff; }
          .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #0d9488; padding-bottom: 14px; margin-bottom: 20px; }
          .brand { font-size: 20px; font-weight: 800; color: #115e59; }
          .doc-title { font-size: 15px; font-weight: 700; color: #0f172a; margin-top: 4px; }
          .meta { text-align: right; font-size: 12px; color: #475569; line-height: 1.5; }
          .section-title { font-size: 13px; font-weight: 700; padding: 8px 12px; border-radius: 6px; margin: 18px 0 8px; }
          .inc-title { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
          .exp-title { background: #fff1f2; color: #9f1239; border: 1px solid #fecdd3; }
          table { width: 100%; border-collapse: collapse; font-size: 12.5px; }
          th, td { padding: 8px 12px; border-bottom: 1px solid #e2e8f0; }
          .num { text-align: right; font-variant-numeric: tabular-nums; font-weight: 600; }
          .empty { color: #64748b; font-style: italic; }
          .subtotal td { font-weight: 700; background: #f8fafc; border-top: 1.5px solid #cbd5e1; border-bottom: 1.5px solid #cbd5e1; }
          .net-box { margin-top: 24px; padding: 16px 20px; border-radius: 10px; background: #115e59; color: #fff; display: flex; justify-content: space-between; align-items: center; }
          .net-label { font-size: 13px; font-weight: 700; letter-spacing: 0.04em; text-transform: uppercase; }
          .net-sub { font-size: 11px; color: #ccfbf1; margin-top: 2px; }
          .net-val { font-size: 20px; font-weight: 800; font-variant-numeric: tabular-nums; }
          @media print { body { padding: 0; } }
        </style>
      </head>
      <body>
        <div class="header">
          <div>
            <div class="brand">SalamPOS</div>
            <div class="doc-title">Laporan Laba Rugi Platform (Profit &amp; Loss)</div>
          </div>
          <div class="meta">
            <div><strong>Periode:</strong> ${escapeHtml(periodLabel)}</div>
            <div><strong>Tanggal Cetak:</strong> ${escapeHtml(new Date().toLocaleString('id-ID'))}</div>
          </div>
        </div>

        <div class="section-title inc-title">Pendapatan (Revenue)</div>
        <table>
          <tbody>
            ${incomeRows}
            <tr class="subtotal">
              <td>Total Pendapatan</td>
              <td class="num">${formatIdr(data.pnl.total_income)}</td>
            </tr>
          </tbody>
        </table>

        <div class="section-title exp-title">Beban Operasional (OPEX)</div>
        <table>
          <tbody>
            ${expenseRows}
            <tr class="subtotal">
              <td>Total Beban Operasional</td>
              <td class="num">${formatIdr(data.pnl.total_expense)}</td>
            </tr>
          </tbody>
        </table>

        <div class="net-box">
          <div>
            <div class="net-label">Laba / Rugi Bersih Platform</div>
            <div class="net-sub">Total Pendapatan dikurangi Total Beban Operasional</div>
          </div>
          <div class="net-val">${formatIdr(data.pnl.net_profit)}</div>
        </div>

        <script>
          window.onload = function() {
            setTimeout(function() { window.print(); }, 250);
          };
        </script>
      </body>
      </html>
    `);
    printWin.document.close();
  };

  const handleExportLedgerExcel = () => {
    if (!data?.transactions) return;
    const periodLabel = period === 'all' ? 'Semua Periode' : period;
    const escapeHtml = (str: string) =>
      String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

    const totalIn = data.transactions
      .filter((t) => t.tx_type === 'income')
      .reduce((acc, t) => acc + Number(t.amount || 0), 0);
    const totalOut = data.transactions
      .filter((t) => t.tx_type === 'expense')
      .reduce((acc, t) => acc + Number(t.amount || 0), 0);

    const rowsHtml =
      data.transactions.length === 0
        ? `<tr><td colspan="7" style="color:#64748b;font-style:italic;text-align:center;">Tidak ada mutasi kas pada filter ini.</td></tr>`
        : data.transactions
            .map((tx) => {
              const typeLabel = TX_TYPE_BADGE[tx.tx_type]?.label || tx.tx_type;
              const accountLabel =
                tx.tx_type === 'transfer' && tx.to_account_name
                  ? `${tx.account_name} -> ${tx.to_account_name}`
                  : tx.account_name;
              const signedAmount =
                tx.tx_type === 'expense' ? -Math.round(tx.amount) : Math.round(tx.amount);
              return `<tr>
                <td>${escapeHtml(tx.tx_date)}</td>
                <td>${escapeHtml(tx.tx_number)}</td>
                <td>${escapeHtml(typeLabel)}</td>
                <td>${escapeHtml(accountLabel)}</td>
                <td>${escapeHtml(tx.category)}</td>
                <td>${escapeHtml(tx.description)}${tx.reference_number ? ` (Ref: ${escapeHtml(tx.reference_number)})` : ''}</td>
                <td style="text-align:right;mso-number-format:'\\#\\,\\#\\#0';">${signedAmount}</td>
              </tr>`;
            })
            .join('');

    const html = `
      <html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">
      <head>
        <meta charset="UTF-8" />
        <!--[if gte mso 9]><xml><x:ExcelWorkbook><x:ExcelWorksheets><x:ExcelWorksheet><x:Name>Buku Kas</x:Name><x:WorksheetOptions><x:DisplayGridlines/></x:WorksheetOptions></x:ExcelWorksheet></x:ExcelWorksheets></x:ExcelWorkbook></xml><![endif]-->
        <style>
          body { font-family: 'Plus Jakarta Sans', Arial, sans-serif; font-size: 10.5pt; color: #0f172a; }
          table { border-collapse: collapse; width: 100%; }
          th, td { border: 1px solid #cbd5e1; padding: 6px 9px; vertical-align: top; }
          th { background-color: #115e59; color: #ffffff; text-align: left; }
          .title { font-size: 14pt; font-weight: bold; color: #115e59; border: none; padding: 4px 0; }
          .subtitle { font-size: 10pt; color: #475569; border: none; padding: 2px 0 12px 0; }
          .summary { background-color: #f8fafc; font-weight: bold; }
        </style>
      </head>
      <body>
        <table>
          <tr><td colspan="7" class="title">Buku Kas &amp; Mutasi Platform - SalamPOS</td></tr>
          <tr><td colspan="7" class="subtitle">Periode: ${escapeHtml(periodLabel)} | Jumlah Mutasi: ${data.transactions.length} | Dicetak: ${escapeHtml(
      new Date().toLocaleString('id-ID')
    )}</td></tr>
          <tr>
            <th>Tanggal</th>
            <th>No. Mutasi</th>
            <th>Tipe</th>
            <th>Rekening</th>
            <th>Kategori</th>
            <th>Keterangan</th>
            <th style="text-align:right;">Nominal (Rp)</th>
          </tr>
          ${rowsHtml}
          <tr class="summary">
            <td colspan="6" style="text-align:right;">Total Pemasukan</td>
            <td style="text-align:right;mso-number-format:'\\#\\,\\#\\#0';">${Math.round(totalIn)}</td>
          </tr>
          <tr class="summary">
            <td colspan="6" style="text-align:right;">Total Pengeluaran</td>
            <td style="text-align:right;mso-number-format:'\\#\\,\\#\\#0';">${Math.round(totalOut)}</td>
          </tr>
        </table>
      </body>
      </html>
    `;

    const blob = new Blob(['\uFEFF' + html], { type: 'application/vnd.ms-excel;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `salampos-buku-kas-${period}.xls`;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(url);
  };

  const handleExportLedgerPdf = () => {
    if (!data?.transactions) return;
    const periodLabel = period === 'all' ? 'Semua Periode' : period;
    const escapeHtml = (str: string) =>
      String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

    const totalIn = data.transactions
      .filter((t) => t.tx_type === 'income')
      .reduce((acc, t) => acc + Number(t.amount || 0), 0);
    const totalOut = data.transactions
      .filter((t) => t.tx_type === 'expense')
      .reduce((acc, t) => acc + Number(t.amount || 0), 0);

    const rowsHtml =
      data.transactions.length === 0
        ? `<tr><td colspan="6" style="text-align:center;color:#64748b;font-style:italic;padding:18px;">Tidak ada mutasi kas pada filter ini.</td></tr>`
        : data.transactions
            .map((tx) => {
              const typeLabel = TX_TYPE_BADGE[tx.tx_type]?.label || tx.tx_type;
              const accountLabel =
                tx.tx_type === 'transfer' && tx.to_account_name
                  ? `${tx.account_name} &rarr; ${tx.to_account_name}`
                  : tx.account_name;
              const sign = tx.tx_type === 'income' ? '+' : tx.tx_type === 'expense' ? '-' : '';
              const amtCls =
                tx.tx_type === 'income'
                  ? 'amt-in'
                  : tx.tx_type === 'expense'
                  ? 'amt-out'
                  : 'amt-trf';
              return `<tr>
                <td class="nowrap">${escapeHtml(tx.tx_date)}<br/><span class="mono">${escapeHtml(
                tx.tx_number
              )}</span></td>
                <td>${escapeHtml(typeLabel)}</td>
                <td>${escapeHtml(accountLabel)}</td>
                <td><strong>${escapeHtml(tx.category)}</strong><br/><span class="desc">${escapeHtml(
                tx.description
              )}</span></td>
                <td class="num ${amtCls}">${sign}${formatIdr(tx.amount)}</td>
              </tr>`;
            })
            .join('');

    const printWin = window.open('', '_blank', 'width=960,height=720');
    if (!printWin) {
      showToast('error', 'Popup diblokir browser. Izinkan popup untuk mencetak/simpan PDF.');
      return;
    }

    printWin.document.open();
    printWin.document.write(`
      <!DOCTYPE html>
      <html lang="id">
      <head>
        <meta charset="UTF-8" />
        <title>Buku Kas &amp; Mutasi Platform SalamPOS - ${escapeHtml(periodLabel)}</title>
        <style>
          @page { size: A4 landscape; margin: 14mm; }
          body { font-family: 'Plus Jakarta Sans', 'Segoe UI', Arial, sans-serif; color: #0f172a; margin: 0; padding: 20px; background: #fff; }
          .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #0d9488; padding-bottom: 12px; margin-bottom: 16px; }
          .brand { font-size: 18px; font-weight: 800; color: #115e59; }
          .doc-title { font-size: 14px; font-weight: 700; margin-top: 3px; }
          .meta { text-align: right; font-size: 11.5px; color: #475569; line-height: 1.5; }
          .summary-bar { display: flex; gap: 16px; margin-bottom: 14px; font-size: 12px; }
          .sum-pill { padding: 8px 12px; border-radius: 8px; border: 1px solid #e2e8f0; background: #f8fafc; font-variant-numeric: tabular-nums; }
          table { width: 100%; border-collapse: collapse; font-size: 11.5px; }
          th { background: #115e59; color: #fff; text-align: left; padding: 8px 10px; font-size: 10.5px; text-transform: uppercase; letter-spacing: 0.03em; }
          td { padding: 7px 10px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
          .nowrap { white-space: nowrap; }
          .mono { font-family: monospace; font-size: 10px; color: #64748b; }
          .desc { font-size: 11px; color: #475569; }
          .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; font-weight: 700; }
          .amt-in { color: #047857; }
          .amt-out { color: #be123c; }
          .amt-trf { color: #0369a1; }
          @media print { body { padding: 0; } }
        </style>
      </head>
      <body>
        <div class="header">
          <div>
            <div class="brand">SalamPOS</div>
            <div class="doc-title">Buku Kas &amp; Mutasi Keuangan Platform</div>
          </div>
          <div class="meta">
            <div><strong>Periode:</strong> ${escapeHtml(periodLabel)}</div>
            <div><strong>Jumlah Mutasi:</strong> ${data.transactions.length.toLocaleString('id-ID')}</div>
            <div><strong>Tanggal Cetak:</strong> ${escapeHtml(new Date().toLocaleString('id-ID'))}</div>
          </div>
        </div>

        <div class="summary-bar">
          <div class="sum-pill"><strong>Total Pemasukan:</strong> <span class="amt-in">${formatIdr(totalIn)}</span></div>
          <div class="sum-pill"><strong>Total Pengeluaran:</strong> <span class="amt-out">${formatIdr(totalOut)}</span></div>
        </div>

        <table>
          <thead>
            <tr>
              <th>Tanggal &amp; No.</th>
              <th>Tipe</th>
              <th>Rekening</th>
              <th>Kategori &amp; Keterangan</th>
              <th style="text-align:right;">Nominal</th>
            </tr>
          </thead>
          <tbody>
            ${rowsHtml}
          </tbody>
        </table>

        <script>
          window.onload = function() {
            setTimeout(function() { window.print(); }, 250);
          };
        </script>
      </body>
      </html>
    `);
    printWin.document.close();
  };

  if (forbiddenMsg) {
    return (
      <div className="bg-white rounded-2xl border border-rose-200 p-8 text-center max-w-xl mx-auto mt-8 shadow-sm">
        <div className="w-12 h-12 rounded-2xl bg-rose-50 text-rose-600 flex items-center justify-center mx-auto mb-4">
          <Lock className="w-6 h-6" />
        </div>
        <h2 className="text-lg font-bold text-slate-900">Akses Keuangan Platform Terbatas</h2>
        <p className="text-sm text-slate-600 mt-2">{forbiddenMsg}</p>
      </div>
    );
  }

  return (
    <div className="space-y-6 font-['Plus_Jakarta_Sans']">
      {/* Toast */}
      {toast && (
        <div
          className={`fixed bottom-5 right-5 z-50 flex items-center gap-2.5 px-4 py-3 rounded-xl shadow-lg border text-sm font-medium ${
            toast.type === 'success'
              ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
              : 'bg-rose-50 border-rose-200 text-rose-800'
          }`}
        >
          {toast.type === 'success' ? (
            <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
          ) : (
            <AlertTriangle className="w-4 h-4 text-rose-600 shrink-0" />
          )}
          <span>{toast.text}</span>
        </div>
      )}

      {/* Header */}
      <div className="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
        <div className="flex items-start gap-3.5">
          <div className="w-11 h-11 rounded-xl bg-teal-600 text-white flex items-center justify-center shadow-sm shrink-0">
            <Landmark className="w-5 h-5" />
          </div>
          <div>
            <h1 className="text-xl font-bold text-slate-900 tracking-tight">Keuangan Platform</h1>
            <p className="text-xs sm:text-sm text-slate-500 mt-0.5">
              Kas, rekening bank, biaya operasional (OPEX), dan laporan laba rugi internal SalamPOS.
            </p>
          </div>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <select
            value={period}
            onChange={(e) => setPeriod(e.target.value)}
            aria-label="Filter Periode"
            className="min-h-[44px] px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-teal-500"
          >
            {monthOptions.map((opt) => (
              <option key={opt.value} value={opt.value}>
                {opt.label}
              </option>
            ))}
          </select>

          <button
            type="button"
            onClick={() => openTxModal('transfer')}
            className="min-h-[44px] inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition-colors cursor-pointer"
          >
            <ArrowLeftRight className="w-4 h-4 text-sky-600" />
            Transfer Antar Rekening
          </button>

          <button
            type="button"
            onClick={() => openTxModal('income_expense')}
            className="min-h-[44px] inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-xs font-semibold shadow-sm transition-colors cursor-pointer"
          >
            <Plus className="w-4 h-4" />
            Catat Pemasukan / Pengeluaran
          </button>

          <button
            type="button"
            onClick={fetchOverview}
            disabled={loading}
            aria-label="Muat ulang"
            className="w-11 h-11 min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 transition-colors cursor-pointer"
            title="Muat ulang"
          >
            <RefreshCw className={`w-4 h-4 ${loading ? 'animate-spin' : ''}`} />
          </button>
        </div>
      </div>

      {/* Sub-Tabs */}
      <div className="flex overflow-x-auto sm:flex-wrap items-center gap-1.5 sm:gap-2 bg-white p-1.5 rounded-2xl border border-slate-200 shadow-sm w-full sm:w-fit">
        {[
          { id: 'overview' as FinanceSubTab, label: 'Ringkasan & Arus Kas' },
          { id: 'ledger' as FinanceSubTab, label: 'Buku Kas & Mutasi' },
          { id: 'accounts' as FinanceSubTab, label: 'Rekening & Kategori' },
          { id: 'pnl' as FinanceSubTab, label: 'Laporan Laba Rugi (P&L)' },
        ].map((tab) => (
          <button
            key={tab.id}
            type="button"
            onClick={() => setSubTab(tab.id)}
            className={`min-h-[44px] px-3.5 sm:px-4 py-2 rounded-xl text-xs font-semibold transition-all whitespace-nowrap shrink-0 cursor-pointer ${
              subTab === tab.id
                ? 'bg-teal-600 text-white shadow-sm'
                : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
            }`}
          >
            {tab.label}
          </button>
        ))}
      </div>

      {errorMsg && (
        <div className="bg-rose-50 border border-rose-200 text-rose-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
          <AlertTriangle className="w-4 h-4 shrink-0" />
          <span>{errorMsg}</span>
        </div>
      )}

      {/* TAB 1: RINGKASAN & ARUS KAS */}
      {subTab === 'overview' && data && (
        <div className="space-y-4 sm:space-y-6">
          {/* 4 KPI Cards */}
          <div className="grid grid-cols-2 xl:grid-cols-4 gap-2.5 sm:gap-4">
            <div className="bg-white rounded-2xl border border-slate-200 p-3.5 sm:p-5 shadow-sm min-w-0">
              <div className="flex items-center justify-between gap-1.5">
                <span className="text-[11px] sm:text-xs font-semibold text-slate-500 leading-tight">Saldo Kas &amp; Bank</span>
                <span className="w-7 h-7 sm:w-8 sm:h-8 rounded-lg bg-teal-50 text-teal-600 flex items-center justify-center shrink-0">
                  <Wallet className="w-4 h-4" />
                </span>
              </div>
              <p className="text-base sm:text-2xl font-bold text-slate-900 mt-1.5 sm:mt-2 tabular-nums truncate">
                {formatIdr(data.summary.total_balance)}
              </p>
              <p className="text-[10px] sm:text-[11px] text-slate-500 mt-1 truncate">
                {data.accounts.filter((a) => a.is_active).length} rekening aktif
              </p>
            </div>

            <div className="bg-white rounded-2xl border border-slate-200 p-3.5 sm:p-5 shadow-sm min-w-0">
              <div className="flex items-center justify-between gap-1.5">
                <span className="text-[11px] sm:text-xs font-semibold text-slate-500 leading-tight">Pemasukan</span>
                <span className="w-7 h-7 sm:w-8 sm:h-8 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                  <TrendingUp className="w-4 h-4" />
                </span>
              </div>
              <p className="text-base sm:text-2xl font-bold text-emerald-700 mt-1.5 sm:mt-2 tabular-nums truncate">
                {formatIdr(data.summary.income_this_month)}
              </p>
              <p className="text-[10px] sm:text-[11px] text-slate-500 mt-1 truncate">Langganan &amp; lain</p>
            </div>

            <div className="bg-white rounded-2xl border border-slate-200 p-3.5 sm:p-5 shadow-sm min-w-0">
              <div className="flex items-center justify-between gap-1.5">
                <span className="text-[11px] sm:text-xs font-semibold text-slate-500 leading-tight">Pengeluaran</span>
                <span className="w-7 h-7 sm:w-8 sm:h-8 rounded-lg bg-rose-50 text-rose-600 flex items-center justify-center shrink-0">
                  <TrendingDown className="w-4 h-4" />
                </span>
              </div>
              <p className="text-base sm:text-2xl font-bold text-rose-700 mt-1.5 sm:mt-2 tabular-nums truncate">
                {formatIdr(data.summary.expense_this_month)}
              </p>
              <p className="text-[10px] sm:text-[11px] text-slate-500 mt-1 truncate">OPEX &amp; server</p>
            </div>

            <div className="bg-white rounded-2xl border border-slate-200 p-3.5 sm:p-5 shadow-sm min-w-0">
              <div className="flex items-center justify-between gap-1.5">
                <span className="text-[11px] sm:text-xs font-semibold text-slate-500 leading-tight">Laba Bersih</span>
                <span className="w-7 h-7 sm:w-8 sm:h-8 rounded-lg bg-teal-50 text-teal-700 flex items-center justify-center shrink-0">
                  <Landmark className="w-4 h-4" />
                </span>
              </div>
              <p
                className={`text-base sm:text-2xl font-bold mt-1.5 sm:mt-2 tabular-nums truncate ${
                  data.summary.net_profit_this_month >= 0 ? 'text-teal-700' : 'text-rose-700'
                }`}
              >
                {formatIdr(data.summary.net_profit_this_month)}
              </p>
              <p className="text-[10px] sm:text-[11px] text-slate-500 mt-1 tabular-nums truncate">
                Margin: {data.summary.profit_margin_pct.toLocaleString('id-ID')}%
              </p>
            </div>
          </div>

          {/* 6-Month Cashflow Trend & Account Balances */}
          <div className="grid grid-cols-1 xl:grid-cols-3 gap-6">
            <div className="xl:col-span-2 bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
              <div className="flex items-center justify-between mb-4">
                <div>
                  <h2 className="text-sm font-bold text-slate-900">Tren Arus Kas 6 Bulan Terakhir</h2>
                  <p className="text-xs text-slate-500">Perbandingan pemasukan dan pengeluaran operasional</p>
                </div>
                <div className="flex items-center gap-4 text-xs font-medium">
                  <span className="inline-flex items-center gap-1.5 text-emerald-700">
                    <span className="w-2.5 h-2.5 rounded-full bg-emerald-500" /> Pemasukan
                  </span>
                  <span className="inline-flex items-center gap-1.5 text-rose-700">
                    <span className="w-2.5 h-2.5 rounded-full bg-rose-500" /> Pengeluaran
                  </span>
                </div>
              </div>

              <div className="grid grid-cols-6 gap-3 items-end h-52 pt-4 border-t border-slate-100">
                {data.monthly_trend.map((item) => {
                  const incPct = Math.max(4, Math.round((item.income / maxTrendVal) * 100));
                  const expPct = Math.max(4, Math.round((item.expense / maxTrendVal) * 100));
                  return (
                    <div key={item.month} className="flex flex-col items-center h-full justify-end gap-2">
                      <div className="w-full flex items-end justify-center gap-1.5 h-36">
                        <div
                          className="w-4 sm:w-5 bg-emerald-500 rounded-t-md transition-all"
                          style={{ height: `${item.income > 0 ? incPct : 3}%` }}
                          title={`Pemasukan ${item.label}: ${formatIdr(item.income)}`}
                        />
                        <div
                          className="w-4 sm:w-5 bg-rose-400 rounded-t-md transition-all"
                          style={{ height: `${item.expense > 0 ? expPct : 3}%` }}
                          title={`Pengeluaran ${item.label}: ${formatIdr(item.expense)}`}
                        />
                      </div>
                      <div className="text-center">
                        <p className="text-[11px] font-semibold text-slate-700">{item.label}</p>
                        <p className="text-[10px] text-slate-400 tabular-nums">
                          {item.net >= 0 ? '+' : ''}
                          {formatNum(item.net)}
                        </p>
                      </div>
                    </div>
                  );
                })}
              </div>
            </div>

            <div className="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
              <div className="flex items-center justify-between mb-4">
                <h2 className="text-sm font-bold text-slate-900">Saldo Per Rekening</h2>
                <button
                  type="button"
                  onClick={() => setSubTab('accounts')}
                  className="text-xs font-semibold text-teal-600 hover:text-teal-700"
                >
                  Kelola Rekening
                </button>
              </div>
              <div className="space-y-3">
                {data.accounts.map((acc) => (
                  <div
                    key={acc.id}
                    className="p-3.5 rounded-xl border border-slate-100 bg-slate-50/70 flex items-center justify-between gap-3"
                  >
                    <div className="min-w-0">
                      <div className="flex items-center gap-2">
                        <span className="text-xs font-bold text-slate-900 truncate">{acc.name}</span>
                        {!acc.is_active && (
                          <span className="px-1.5 py-0.5 text-[10px] font-semibold rounded bg-slate-200 text-slate-600">
                            Nonaktif
                          </span>
                        )}
                      </div>
                      <p className="text-[11px] text-slate-500 mt-0.5">
                        {ACCOUNT_TYPE_LABELS[acc.account_type]}
                        {acc.account_number ? ` · ${acc.account_number}` : ''}
                      </p>
                    </div>
                    <p className="text-sm font-bold text-slate-900 tabular-nums shrink-0">
                      {formatIdr(acc.current_balance)}
                    </p>
                  </div>
                ))}
              </div>
            </div>
          </div>
        </div>
      )}

      {/* TAB 2: BUKU KAS & MUTASI */}
      {subTab === 'ledger' && data && (
        <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
          <div className="p-4 sm:p-5 border-b border-slate-200 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
            <div className="flex flex-wrap items-center gap-2.5">
              <div className="relative">
                <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                <input
                  type="text"
                  value={searchQuery}
                  onChange={(e) => setSearchQuery(e.target.value)}
                  placeholder="Cari no. mutasi, kategori, atau keterangan..."
                  className="pl-9 pr-3 py-2 rounded-xl border border-slate-200 text-xs w-64 focus:outline-none focus:ring-2 focus:ring-teal-500"
                />
              </div>

              <select
                value={accountIdFilter}
                onChange={(e) => setAccountIdFilter(e.target.value)}
                aria-label="Filter Rekening"
                className="px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs font-medium text-slate-700"
              >
                <option value="all">Semua Rekening</option>
                {data.accounts.map((acc) => (
                  <option key={acc.id} value={String(acc.id)}>
                    {acc.name}
                  </option>
                ))}
              </select>

              <select
                value={txTypeFilter}
                onChange={(e) => setTxTypeFilter(e.target.value as TxTypeFilter)}
                aria-label="Filter Tipe Mutasi"
                className="px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs font-medium text-slate-700"
              >
                <option value="all">Semua Tipe</option>
                <option value="income">Pemasukan</option>
                <option value="expense">Pengeluaran</option>
                <option value="transfer">Transfer Antar Rekening</option>
              </select>
            </div>

            <div className="flex flex-wrap items-center gap-2">
              <span className="text-xs text-slate-500 font-medium tabular-nums mr-1">
                Menampilkan {data.transactions.length.toLocaleString('id-ID')} mutasi
              </span>
              <button
                type="button"
                onClick={handleExportLedgerExcel}
                className="min-h-[44px] inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs font-semibold transition-colors cursor-pointer"
              >
                <Download className="w-3.5 h-3.5 text-emerald-700" />
                Ekspor Excel (.xls)
              </button>
              <button
                type="button"
                onClick={handleExportLedgerPdf}
                className="min-h-[44px] inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-xs font-semibold shadow-xs transition-colors cursor-pointer"
              >
                <FileText className="w-3.5 h-3.5" />
                Ekspor PDF
              </button>
            </div>
          </div>

          {/* Mobile Compact Ledger List (< 768px) */}
          <div className="md:hidden divide-y divide-slate-100">
            {data.transactions.length === 0 ? (
              <div className="py-10 text-center text-xs text-slate-400">
                Belum ada mutasi keuangan pada filter ini.
              </div>
            ) : (
              data.transactions.map((tx) => {
                const badge = TX_TYPE_BADGE[tx.tx_type];
                return (
                  <div key={tx.id} className="p-3.5 space-y-1.5 text-xs">
                    <div className="flex items-start justify-between gap-2">
                      <div className="min-w-0 flex-1">
                        <div className="flex items-center gap-1.5 flex-wrap">
                          <span className="font-semibold text-slate-900">{tx.category}</span>
                          <span className={`inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border ${badge.cls}`}>
                            {badge.label}
                          </span>
                        </div>
                        <p className="text-[11px] text-slate-500 font-mono tabular-nums mt-0.5">
                          {tx.tx_date} · {tx.tx_number}
                        </p>
                      </div>
                      <span
                        className={`font-bold tabular-nums shrink-0 ${
                          tx.tx_type === 'income'
                            ? 'text-emerald-700'
                            : tx.tx_type === 'expense'
                            ? 'text-rose-700'
                            : 'text-sky-700'
                        }`}
                      >
                        {tx.tx_type === 'income' ? '+' : tx.tx_type === 'expense' ? '-' : ''}
                        {formatIdr(tx.amount)}
                      </span>
                    </div>
                    <p className="text-[11px] text-slate-600 line-clamp-2">{tx.description}</p>
                    <div className="flex items-center justify-between gap-2 text-[11px] text-slate-500">
                      <span className="truncate">
                        {tx.account_name}
                        {tx.tx_type === 'transfer' && tx.to_account_name ? ` → ${tx.to_account_name}` : ''}
                      </span>
                      {tx.has_proof && (
                        <button
                          type="button"
                          onClick={() => handleViewProof(tx)}
                          disabled={proofLoading}
                          className="min-h-[44px] inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-teal-50 text-slate-700 hover:text-teal-700 font-semibold shrink-0 cursor-pointer"
                        >
                          <Eye className="w-3.5 h-3.5" /> Lihat
                        </button>
                      )}
                    </div>
                  </div>
                );
              })
            )}
          </div>

          <div className="hidden md:block overflow-x-auto">
            <table className="w-full text-left border-collapse">
              <thead>
                <tr className="bg-slate-50 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                  <th className="py-3 px-4">Tanggal & No.</th>
                  <th className="py-3 px-4">Tipe</th>
                  <th className="py-3 px-4">Rekening</th>
                  <th className="py-3 px-4">Kategori & Keterangan</th>
                  <th className="py-3 px-4 text-right">Nominal</th>
                  <th className="py-3 px-4 text-center">Bukti</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100 text-xs">
                {data.transactions.length === 0 ? (
                  <tr>
                    <td colSpan={6} className="py-10 text-center text-slate-400">
                      Belum ada mutasi keuangan pada filter ini.
                    </td>
                  </tr>
                ) : (
                  data.transactions.map((tx) => {
                    const badge = TX_TYPE_BADGE[tx.tx_type];
                    return (
                      <tr key={tx.id} className="hover:bg-slate-50/80 transition-colors">
                        <td className="py-3 px-4 whitespace-nowrap">
                          <div className="font-semibold text-slate-900 tabular-nums">{tx.tx_date}</div>
                          <div className="text-[11px] text-slate-500 font-mono">{tx.tx_number}</div>
                        </td>
                        <td className="py-3 px-4 whitespace-nowrap">
                          <span
                            className={`inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold border ${badge.cls}`}
                          >
                            {badge.label}
                          </span>
                        </td>
                        <td className="py-3 px-4">
                          <div className="font-medium text-slate-800">{tx.account_name}</div>
                          {tx.tx_type === 'transfer' && tx.to_account_name && (
                            <div className="text-[11px] text-sky-600">→ {tx.to_account_name}</div>
                          )}
                        </td>
                        <td className="py-3 px-4 max-w-md">
                          <div className="flex flex-wrap items-center gap-1.5">
                            <span className="font-semibold text-slate-900">{tx.category}</span>
                            {tx.linked_invoice_number && (
                              <span className="px-1.5 py-0.5 rounded bg-teal-50 text-teal-700 border border-teal-200 text-[10px] font-semibold">
                                Auto: {tx.linked_invoice_number}
                              </span>
                            )}
                          </div>
                          <p className="text-slate-600 mt-0.5 line-clamp-2">{tx.description}</p>
                          {tx.reference_number && (
                            <p className="text-[10px] text-slate-400 mt-0.5">Ref: {tx.reference_number}</p>
                          )}
                        </td>
                        <td className="py-3 px-4 text-right whitespace-nowrap font-bold tabular-nums">
                          <span
                            className={
                              tx.tx_type === 'income'
                                ? 'text-emerald-700'
                                : tx.tx_type === 'expense'
                                ? 'text-rose-700'
                                : 'text-sky-700'
                            }
                          >
                            {tx.tx_type === 'income' ? '+' : tx.tx_type === 'expense' ? '-' : ''}
                            {formatIdr(tx.amount)}
                          </span>
                        </td>
                        <td className="py-3 px-4 text-center whitespace-nowrap">
                          {tx.has_proof ? (
                            <button
                              type="button"
                              onClick={() => handleViewProof(tx)}
                              disabled={proofLoading}
                              className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-teal-50 text-slate-700 hover:text-teal-700 font-semibold transition-colors"
                            >
                              <Eye className="w-3.5 h-3.5" />
                              Lihat
                            </button>
                          ) : (
                            <span className="text-slate-300">-</span>
                          )}
                        </td>
                      </tr>
                    );
                  })
                )}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* TAB 3: REKENING & KATEGORI (EDIT-LOCKED) */}
      {subTab === 'accounts' && data && (
        <div className="space-y-6">
          <div className="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-5">
              <div>
                <h2 className="text-base font-bold text-slate-900 flex items-center gap-2">
                  <Building2 className="w-4 h-4 text-teal-600" />
                  Daftar Rekening Kas & Bank Platform
                </h2>
                <p className="text-xs text-slate-500 mt-0.5">
                  Rekening tersimpan terkunci secara default. Klik <strong>Edit</strong> untuk membuka kunci perubahan.
                </p>
              </div>
              <button
                type="button"
                onClick={() => setShowAddAccountModal(true)}
                className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-xs font-semibold shadow-sm transition-colors"
              >
                <Plus className="w-4 h-4" />
                Tambah Rekening
              </button>
            </div>

            <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
              {data.accounts.map((acc) => {
                const isEditing = editingAccountId === acc.id;
                return (
                  <div
                    key={acc.id}
                    className={`rounded-2xl border p-4 transition-all ${
                      isEditing ? 'border-teal-400 bg-teal-50/20' : 'border-slate-200 bg-slate-50/50'
                    }`}
                  >
                    {!isEditing ? (
                      <div className="space-y-3">
                        <div className="flex items-start justify-between gap-3">
                          <div>
                            <div className="flex items-center gap-2">
                              <span className="px-2 py-0.5 rounded bg-slate-200/80 text-slate-700 text-[10px] font-mono font-bold">
                                {acc.code}
                              </span>
                              <h3 className="text-sm font-bold text-slate-900">{acc.name}</h3>
                              <span
                                className={`px-2 py-0.5 rounded-full text-[10px] font-semibold ${
                                  acc.is_active
                                    ? 'bg-emerald-50 text-emerald-700'
                                    : 'bg-slate-200 text-slate-600'
                                }`}
                              >
                                {acc.is_active ? 'Aktif' : 'Nonaktif'}
                              </span>
                              {acc.is_billing_channel && (
                                <span className="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-teal-50 text-teal-700 border border-teal-200">
                                  Kanal Pembayaran
                                </span>
                              )}
                            </div>
                            <p className="text-xs text-slate-500 mt-1">
                              {ACCOUNT_TYPE_LABELS[acc.account_type]}
                              {acc.account_number ? ` · No: ${acc.account_number}` : ''}
                              {acc.account_holder ? ` · a.n. ${acc.account_holder}` : ''}
                            </p>
                          </div>
                          <button
                            type="button"
                            onClick={() => startEditAccount(acc)}
                            className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-100 text-slate-700 text-xs font-semibold shrink-0"
                          >
                            <Pencil className="w-3.5 h-3.5" />
                            Edit
                          </button>
                        </div>

                        <div className="grid grid-cols-3 gap-2 pt-2 border-t border-slate-200/70 text-xs">
                          <div>
                            <span className="text-[11px] text-slate-400 block">Saldo Awal</span>
                            <span className="font-semibold text-slate-700 tabular-nums">
                              {formatIdr(acc.opening_balance)}
                            </span>
                          </div>
                          <div>
                            <span className="text-[11px] text-slate-400 block">Masuk / Keluar</span>
                            <span className="font-semibold text-slate-700 tabular-nums">
                              +{formatNum(acc.total_in)} / -{formatNum(acc.total_out)}
                            </span>
                          </div>
                          <div className="text-right">
                            <span className="text-[11px] text-slate-400 block">Saldo Saat Ini</span>
                            <span className="font-bold text-teal-700 tabular-nums">
                              {formatIdr(acc.current_balance)}
                            </span>
                          </div>
                        </div>
                        {acc.notes && <p className="text-[11px] text-slate-500 italic">{acc.notes}</p>}
                      </div>
                    ) : (
                      <div className="space-y-3">
                        <div className="flex items-center justify-between">
                          <span className="text-xs font-bold text-teal-800">Edit Rekening ({acc.code})</span>
                          <button
                            type="button"
                            onClick={cancelEditAccount}
                            className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-200 hover:bg-slate-300 text-slate-700 text-xs font-semibold"
                          >
                            <X className="w-3.5 h-3.5" />
                            Batal Edit
                          </button>
                        </div>
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                          <div>
                            <label className="block font-semibold text-slate-700 mb-1">Nama Rekening</label>
                            <input
                              type="text"
                              value={editAccName}
                              onChange={(e) => setEditAccName(e.target.value)}
                              className="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white"
                            />
                          </div>
                          <div>
                            <label className="block font-semibold text-slate-700 mb-1">Tipe</label>
                            <select
                              value={editAccType}
                              onChange={(e) =>
                                setEditAccType(e.target.value as 'bank' | 'cash' | 'ewallet' | 'gateway')
                              }
                              className="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white"
                            >
                              <option value="bank">Rekening Bank</option>
                              <option value="cash">Kas Tunai</option>
                              <option value="ewallet">E-Wallet / Payment Gateway</option>
                              <option value="gateway">Settlement Gateway &amp; QRIS</option>
                            </select>
                          </div>
                          {editAccType === 'bank' && (
                            <div>
                              <label className="block font-semibold text-slate-700 mb-1">Nama Singkat Bank</label>
                              <input
                                type="text"
                                value={editAccBankName}
                                onChange={(e) => setEditAccBankName(e.target.value)}
                                placeholder="Misal: BCA, Mandiri, BRI"
                                className="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white"
                              />
                            </div>
                          )}
                          <div>
                            <label className="block font-semibold text-slate-700 mb-1">Nomor Rekening</label>
                            <input
                              type="text"
                              value={editAccNumber}
                              onChange={(e) => setEditAccNumber(e.target.value)}
                              className="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white"
                            />
                          </div>
                          <div>
                            <label className="block font-semibold text-slate-700 mb-1">Atas Nama</label>
                            <input
                              type="text"
                              value={editAccHolder}
                              onChange={(e) => setEditAccHolder(e.target.value)}
                              className="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white"
                            />
                          </div>
                          <div>
                            <label className="block font-semibold text-slate-700 mb-1">Saldo Awal (Rp)</label>
                            <FormattedNumberInput
                              value={editAccOpening}
                              onChange={setEditAccOpening}
                              min={0}
                              className="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white tabular-nums"
                            />
                          </div>
                          <div className="flex flex-col justify-end gap-2 pb-1">
                            <label className="inline-flex items-center gap-2 cursor-pointer">
                              <input
                                type="checkbox"
                                checked={editAccActive}
                                onChange={(e) => setEditAccActive(e.target.checked)}
                                className="rounded text-teal-600"
                              />
                              <span className="font-semibold text-slate-700">Rekening Aktif</span>
                            </label>
                            {editAccType === 'bank' && editAccActive && (
                              <label className="inline-flex items-center gap-2 cursor-pointer">
                                <input
                                  type="checkbox"
                                  checked={editAccBilling}
                                  onChange={(e) => setEditAccBilling(e.target.checked)}
                                  className="rounded text-teal-600"
                                />
                                <span className="font-semibold text-teal-700">Tampilkan di Kanal Pembayaran</span>
                              </label>
                            )}
                          </div>
                        </div>
                        <div className="flex justify-end gap-2 pt-2">
                          <button
                            type="button"
                            onClick={() => handleSaveAccountEdit(acc.id)}
                            disabled={accSubmitting}
                            className="px-4 py-2 rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-xs font-semibold"
                          >
                            {accSubmitting ? 'Menyimpan...' : 'Simpan Perubahan'}
                          </button>
                        </div>
                      </div>
                    )}
                  </div>
                );
              })}
            </div>
          </div>

          {/* Categories Reference */}
          <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div className="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
              <h3 className="text-sm font-bold text-slate-900 flex items-center gap-2 mb-3">
                <Tag className="w-4 h-4 text-emerald-600" />
                Kategori Pemasukan Platform
              </h3>
              <div className="flex flex-wrap gap-2">
                {data.categories.income.map((cat) => (
                  <span
                    key={cat}
                    className="px-3 py-1.5 rounded-xl bg-emerald-50 text-emerald-800 border border-emerald-200 text-xs font-semibold"
                  >
                    {cat}
                  </span>
                ))}
              </div>
            </div>

            <div className="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
              <h3 className="text-sm font-bold text-slate-900 flex items-center gap-2 mb-3">
                <Tag className="w-4 h-4 text-rose-600" />
                Kategori Biaya Operasional (OPEX)
              </h3>
              <div className="flex flex-wrap gap-2">
                {data.categories.expense.map((cat) => (
                  <span
                    key={cat}
                    className="px-3 py-1.5 rounded-xl bg-rose-50 text-rose-800 border border-rose-200 text-xs font-semibold"
                  >
                    {cat}
                  </span>
                ))}
              </div>
            </div>
          </div>
        </div>
      )}

      {/* TAB 4: LAPORAN LABA RUGI (P&L) */}
      {subTab === 'pnl' && data && (
        <div className="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-6">
          <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-4 border-b border-slate-200">
            <div>
              <h2 className="text-base font-bold text-slate-900">Laporan Laba Rugi (Profit & Loss)</h2>
              <p className="text-xs text-slate-500 mt-0.5">
                Periode:{' '}
                <span className="font-semibold text-slate-800">
                  {data.pnl.period === 'all' ? 'Semua Periode' : data.pnl.period}
                </span>
              </p>
            </div>

            <div className="flex flex-wrap items-center gap-2">
              <button
                type="button"
                onClick={handleExportPnlExcel}
                className="min-h-[44px] inline-flex items-center gap-1.5 px-4 py-2 rounded-xl border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs font-semibold transition-colors cursor-pointer"
              >
                <Download className="w-4 h-4 text-emerald-700" />
                Ekspor Excel (.xls)
              </button>
              <button
                type="button"
                onClick={handleExportPnlPdf}
                className="min-h-[44px] inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-xs font-semibold shadow-sm transition-colors cursor-pointer"
              >
                <FileText className="w-4 h-4" />
                Ekspor PDF
              </button>
            </div>
          </div>

          <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
            {/* Revenue Breakdown */}
            <div className="rounded-2xl border border-emerald-200 bg-emerald-50/30 p-5">
              <h3 className="text-sm font-bold text-emerald-900 mb-3">Pendapatan (Revenue)</h3>
              <div className="space-y-2.5 text-xs">
                {data.pnl.income_by_category.length === 0 ? (
                  <p className="text-slate-500 italic">Belum ada pendapatan pada periode ini.</p>
                ) : (
                  data.pnl.income_by_category.map((row) => (
                    <div key={row.category} className="flex items-center justify-between py-1.5 border-b border-emerald-100">
                      <span className="text-slate-700 font-medium">{row.category}</span>
                      <span className="font-bold text-emerald-700 tabular-nums">{formatIdr(row.total)}</span>
                    </div>
                  ))
                )}
              </div>
              <div className="flex items-center justify-between pt-3 mt-3 border-t border-emerald-200 text-sm font-bold text-emerald-900">
                <span>Total Pendapatan</span>
                <span className="tabular-nums">{formatIdr(data.pnl.total_income)}</span>
              </div>
            </div>

            {/* OPEX Breakdown */}
            <div className="rounded-2xl border border-rose-200 bg-rose-50/30 p-5">
              <h3 className="text-sm font-bold text-rose-900 mb-3">Beban Operasional (OPEX)</h3>
              <div className="space-y-2.5 text-xs">
                {data.pnl.expense_by_category.length === 0 ? (
                  <p className="text-slate-500 italic">Belum ada pengeluaran pada periode ini.</p>
                ) : (
                  data.pnl.expense_by_category.map((row) => (
                    <div key={row.category} className="flex items-center justify-between py-1.5 border-b border-rose-100">
                      <span className="text-slate-700 font-medium">{row.category}</span>
                      <span className="font-bold text-rose-700 tabular-nums">{formatIdr(row.total)}</span>
                    </div>
                  ))
                )}
              </div>
              <div className="flex items-center justify-between pt-3 mt-3 border-t border-rose-200 text-sm font-bold text-rose-900">
                <span>Total Beban Operasional</span>
                <span className="tabular-nums">{formatIdr(data.pnl.total_expense)}</span>
              </div>
            </div>
          </div>

          <div className="rounded-2xl bg-slate-900 text-white p-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div>
              <span className="text-xs text-slate-300 uppercase tracking-wider font-semibold">
                Laba / Rugi Bersih Platform
              </span>
              <p className="text-xs text-slate-400 mt-0.5">Total Pendapatan dikurangi Total Beban Operasional</p>
            </div>
            <div
              className={`text-2xl font-bold tabular-nums ${
                data.pnl.net_profit >= 0 ? 'text-teal-300' : 'text-rose-300'
              }`}
            >
              {formatIdr(data.pnl.net_profit)}
            </div>
          </div>
        </div>
      )}

      {/* MODAL: CATAT TRANSAKSI / TRANSFER */}
      {txModalMode && data && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl border border-slate-200 shadow-xl w-full max-w-lg overflow-hidden">
            <div className="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
              <h3 className="text-base font-bold text-slate-900">
                {txModalMode === 'transfer' ? 'Transfer Antar Rekening' : 'Catat Pemasukan / Pengeluaran'}
              </h3>
              <button
                type="button"
                onClick={() => setTxModalMode(null)}
                className="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            <form onSubmit={handleSubmitTransaction} className="p-5 space-y-4 text-xs">
              {txModalMode === 'income_expense' && (
                <div className="grid grid-cols-2 gap-2">
                  <button
                    type="button"
                    onClick={() => handleTxTypeChange('income')}
                    className={`py-2.5 rounded-xl font-bold border transition-colors ${
                      txType === 'income'
                        ? 'bg-emerald-600 text-white border-emerald-600'
                        : 'bg-slate-50 text-slate-700 border-slate-200'
                    }`}
                  >
                    + Pemasukan
                  </button>
                  <button
                    type="button"
                    onClick={() => handleTxTypeChange('expense')}
                    className={`py-2.5 rounded-xl font-bold border transition-colors ${
                      txType === 'expense'
                        ? 'bg-rose-600 text-white border-rose-600'
                        : 'bg-slate-50 text-slate-700 border-slate-200'
                    }`}
                  >
                    - Pengeluaran
                  </button>
                </div>
              )}

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="block font-semibold text-slate-700 mb-1">
                    {txModalMode === 'transfer' ? 'Dari Rekening' : 'Rekening Kas / Bank'}
                  </label>
                  <select
                    value={txAccountId}
                    onChange={(e) => setTxAccountId(Number(e.target.value))}
                    className="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white"
                    required
                  >
                    {data.accounts
                      .filter((a) => a.is_active)
                      .map((acc) => (
                        <option key={acc.id} value={acc.id}>
                          {acc.name} ({formatIdr(acc.current_balance)})
                        </option>
                      ))}
                  </select>
                </div>

                {txModalMode === 'transfer' ? (
                  <div>
                    <label className="block font-semibold text-slate-700 mb-1">Ke Rekening Tujuan</label>
                    <select
                      value={txToAccountId}
                      onChange={(e) => setTxToAccountId(Number(e.target.value))}
                      className="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white"
                      required
                    >
                      {data.accounts
                        .filter((a) => a.is_active)
                        .map((acc) => (
                          <option key={acc.id} value={acc.id}>
                            {acc.name} ({formatIdr(acc.current_balance)})
                          </option>
                        ))}
                    </select>
                  </div>
                ) : (
                  <div>
                    <label className="block font-semibold text-slate-700 mb-1">Kategori</label>
                    <select
                      value={txCategory}
                      onChange={(e) => setTxCategory(e.target.value)}
                      className="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white"
                      required
                    >
                      {(txType === 'income' ? data.categories.income : data.categories.expense).map((cat) => (
                        <option key={cat} value={cat}>
                          {cat}
                        </option>
                      ))}
                    </select>
                  </div>
                )}
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="block font-semibold text-slate-700 mb-1">Nominal (Rp)</label>
                  <FormattedNumberInput
                    value={txAmount}
                    onChange={setTxAmount}
                    min={1}
                    placeholder="0"
                    className="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white font-bold tabular-nums"
                    required
                  />
                </div>
                <div>
                  <label className="block font-semibold text-slate-700 mb-1">Tanggal Transaksi</label>
                  <input
                    type="date"
                    value={txDate}
                    onChange={(e) => setTxDate(e.target.value)}
                    className="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white"
                    required
                  />
                </div>
              </div>

              <div>
                <label className="block font-semibold text-slate-700 mb-1">Keterangan</label>
                <textarea
                  rows={2}
                  value={txDescription}
                  onChange={(e) => setTxDescription(e.target.value)}
                  placeholder="Contoh: Biaya server VPS cloud bulan ini"
                  className="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white"
                  required
                />
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="block font-semibold text-slate-700 mb-1">No. Referensi (Opsional)</label>
                  <input
                    type="text"
                    value={txRefNumber}
                    onChange={(e) => setTxRefNumber(e.target.value)}
                    placeholder="Misal: INV-VPS-001"
                    className="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white"
                  />
                </div>
                <div>
                  <label className="block font-semibold text-slate-700 mb-1">Bukti / Nota (Opsional)</label>
                  <label className="flex items-center gap-2 px-3 py-2 rounded-xl border border-dashed border-slate-300 bg-slate-50 hover:bg-slate-100 cursor-pointer text-slate-600">
                    <Upload className="w-4 h-4 shrink-0" />
                    <span className="truncate">{txProofFile ? txProofFile.name : 'Pilih JPG/PNG/PDF'}</span>
                    <input
                      type="file"
                      accept="image/*,application/pdf"
                      className="hidden"
                      onChange={(e) => setTxProofFile(e.target.files?.[0] || null)}
                    />
                  </label>
                </div>
              </div>

              <div className="flex justify-end gap-2 pt-2 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => setTxModalMode(null)}
                  className="px-4 py-2 rounded-xl border border-slate-200 text-slate-700 font-semibold"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={txSubmitting}
                  className="px-4 py-2 rounded-xl bg-teal-600 hover:bg-teal-700 text-white font-semibold"
                >
                  {txSubmitting ? 'Menyimpan...' : 'Simpan Mutasi'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* MODAL: TAMBAH REKENING */}
      {showAddAccountModal && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl border border-slate-200 shadow-xl w-full max-w-md overflow-hidden">
            <div className="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
              <h3 className="text-base font-bold text-slate-900">Tambah Rekening Kas / Bank</h3>
              <button
                type="button"
                onClick={() => setShowAddAccountModal(false)}
                className="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100"
              >
                <X className="w-4 h-4" />
              </button>
            </div>
            <form onSubmit={handleCreateAccount} className="p-5 space-y-3.5 text-xs">
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block font-semibold text-slate-700 mb-1">Kode Rekening</label>
                  <input
                    type="text"
                    value={newAccCode}
                    onChange={(e) => setNewAccCode(e.target.value)}
                    placeholder="BANK-MANDIRI"
                    className="w-full px-3 py-2 rounded-xl border border-slate-300 uppercase"
                    required
                  />
                </div>
                <div>
                  <label className="block font-semibold text-slate-700 mb-1">Tipe</label>
                  <select
                    value={newAccType}
                    onChange={(e) =>
                      setNewAccType(e.target.value as 'bank' | 'cash' | 'ewallet' | 'gateway')
                    }
                    className="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white"
                  >
                    <option value="bank">Rekening Bank</option>
                    <option value="cash">Kas Tunai</option>
                    <option value="ewallet">E-Wallet / Payment Gateway</option>
                    <option value="gateway">Settlement Gateway &amp; QRIS</option>
                  </select>
                </div>
              </div>
              {newAccType === 'bank' && (
                <div>
                  <label className="block font-semibold text-slate-700 mb-1">Nama Singkat Bank</label>
                  <input
                    type="text"
                    value={newAccBankName}
                    onChange={(e) => setNewAccBankName(e.target.value)}
                    placeholder="Misal: BCA, Mandiri, BRI"
                    className="w-full px-3 py-2 rounded-xl border border-slate-300"
                  />
                </div>
              )}
              <div>
                <label className="block font-semibold text-slate-700 mb-1">Nama Rekening</label>
                <input
                  type="text"
                  value={newAccName}
                  onChange={(e) => setNewAccName(e.target.value)}
                  placeholder="Bank Mandiri Operasional"
                  className="w-full px-3 py-2 rounded-xl border border-slate-300"
                  required
                />
              </div>
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block font-semibold text-slate-700 mb-1">No. Rekening</label>
                  <input
                    type="text"
                    value={newAccNumber}
                    onChange={(e) => setNewAccNumber(e.target.value)}
                    className="w-full px-3 py-2 rounded-xl border border-slate-300"
                  />
                </div>
                <div>
                  <label className="block font-semibold text-slate-700 mb-1">Atas Nama</label>
                  <input
                    type="text"
                    value={newAccHolder}
                    onChange={(e) => setNewAccHolder(e.target.value)}
                    className="w-full px-3 py-2 rounded-xl border border-slate-300"
                  />
                </div>
              </div>
              <div>
                <label className="block font-semibold text-slate-700 mb-1">Saldo Awal (Rp)</label>
                <FormattedNumberInput
                  value={newAccOpening}
                  onChange={setNewAccOpening}
                  min={0}
                  className="w-full px-3 py-2 rounded-xl border border-slate-300 tabular-nums font-semibold"
                />
              </div>
              {newAccType === 'bank' && (
                <label className="inline-flex items-center gap-2 cursor-pointer pt-1">
                  <input
                    type="checkbox"
                    checked={newAccBilling}
                    onChange={(e) => setNewAccBilling(e.target.checked)}
                    className="rounded text-teal-600"
                  />
                  <span className="font-semibold text-teal-700">
                    Tampilkan sebagai Kanal Pembayaran Transfer Manual (Billing)
                  </span>
                </label>
              )}
              <div>
                <label className="block font-semibold text-slate-700 mb-1">Catatan</label>
                <input
                  type="text"
                  value={newAccNotes}
                  onChange={(e) => setNewAccNotes(e.target.value)}
                  className="w-full px-3 py-2 rounded-xl border border-slate-300"
                />
              </div>
              <div className="flex justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setShowAddAccountModal(false)}
                  className="px-4 py-2 rounded-xl border border-slate-200 text-slate-700 font-semibold"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={accSubmitting}
                  className="px-4 py-2 rounded-xl bg-teal-600 hover:bg-teal-700 text-white font-semibold"
                >
                  {accSubmitting ? 'Menyimpan...' : 'Simpan Rekening'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* MODAL: PREVIEW BUKTI TRANSAKSI */}
      {proofPreview && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-2xl overflow-hidden">
            <div className="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between">
              <div className="flex items-center gap-2 text-sm font-bold text-slate-900">
                <FileText className="w-4 h-4 text-teal-600" />
                Bukti Transaksi {proofPreview.txNumber}
              </div>
              <button
                type="button"
                onClick={() => {
                  URL.revokeObjectURL(proofPreview.url);
                  setProofPreview(null);
                }}
                className="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100"
              >
                <X className="w-4 h-4" />
              </button>
            </div>
            <div className="p-4 bg-slate-50 flex items-center justify-center max-h-[75vh] overflow-auto">
              {proofPreview.mime.includes('pdf') ? (
                <iframe src={proofPreview.url} title={proofPreview.txNumber} className="w-full h-[65vh] rounded-lg" />
              ) : (
                <img
                  src={proofPreview.url}
                  alt={proofPreview.txNumber}
                  className="max-w-full max-h-[68vh] rounded-lg object-contain"
                />
              )}
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
