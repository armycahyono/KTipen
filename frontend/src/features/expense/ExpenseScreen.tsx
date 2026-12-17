import React, { useCallback, useEffect, useState } from 'react';
import { Ban, FolderTree, Plus, Power, Receipt, Search, X } from 'lucide-react';
import {
  ktipenExpenseService,
  type ExpenseCategoryItem,
  type ExpenseRow,
} from '../../services/api/ktipenExpenseService';
import { organizationService, type BranchItem } from '../../services/api/organizationService';
import { ktipenPosService, type PosPaymentMethod } from '../../services/api/ktipenPosService';

type ExpTab = 'expenses' | 'categories';

const fmtDate = (val?: string | null): string => {
  if (!val) return '-';
  const d = new Date(val);
  if (Number.isNaN(d.getTime())) return String(val).slice(0, 10);
  return d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
};

const fmtIdr = (n: number | string | null | undefined): string => {
  const v = Number(n ?? 0);
  if (!Number.isFinite(v)) return '0';
  return 'Rp ' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Math.round(v));
};

const parseIdrInput = (raw: string): string => {
  const digits = raw.replace(/[^\d]/g, '');
  if (!digits) return '';
  return new Intl.NumberFormat('id-ID').format(Number(digits));
};

const toNum = (formatted: string): number => {
  const digits = formatted.replace(/[^\d]/g, '');
  return digits ? Number(digits) : 0;
};

const extractErr = (err: any, fallback: string): string => {
  const data = err?.response?.data;
  if (data?.errors && typeof data.errors === 'object') {
    const first = Object.values(data.errors).flat()[0];
    if (typeof first === 'string' && first.trim()) return first;
  }
  return data?.detail || data?.message || err?.message || fallback;
};

export const ExpenseScreen: React.FC = () => {
  const [tab, setTab] = useState<ExpTab>('expenses');
  const [toast, setToast] = useState<{ type: 'success' | 'error'; text: string } | null>(null);

  const [branches, setBranches] = useState<BranchItem[]>([]);
  const [paymentMethods, setPaymentMethods] = useState<PosPaymentMethod[]>([]);
  const [categories, setCategories] = useState<ExpenseCategoryItem[]>([]);
  const [expenses, setExpenses] = useState<ExpenseRow[]>([]);
  const [search, setSearch] = useState('');
  const [statusFilter, setStatusFilter] = useState('');
  const [loading, setLoading] = useState(false);

  // Expense modal
  const [expModalOpen, setExpModalOpen] = useState(false);
  const [eBranchId, setEBranchId] = useState('');
  const [eCatId, setECatId] = useState('');
  const [ePmId, setEPmId] = useState('');
  const [eAmount, setEAmount] = useState('');
  const [eDesc, setEDesc] = useState('');
  const [eRecipient, setERecipient] = useState('');
  const [eDate, setEDate] = useState(() => new Date().toISOString().slice(0, 10));
  const [savingExp, setSavingExp] = useState(false);

  // Category modal
  const [catModalOpen, setCatModalOpen] = useState(false);
  const [cName, setCName] = useState('');
  const [cDesc, setCDesc] = useState('');

  const notify = useCallback((type: 'success' | 'error', text: string) => {
    setToast({ type, text });
    window.setTimeout(() => setToast((p) => (p?.text === text ? null : p)), 4000);
  }, []);

  const loadRefs = useCallback(async () => {
    try {
      const [br, cats, posCtx] = await Promise.all([
        organizationService.listBranches({ status: 'active' }),
        ktipenExpenseService.listCategories(),
        ktipenPosService.getContext().catch(() => null),
      ]);
      const brList = Array.isArray(br) ? br : [];
      setBranches(brList);
      setCategories(cats);
      setEBranchId((p) => p || String(brList[0]?.id || ''));
      const activeCat = cats.find((c) => c.is_active);
      setECatId((p) => p || String(activeCat?.id || ''));
      if (posCtx?.payment_methods) {
        setPaymentMethods(posCtx.payment_methods);
        setEPmId((p) => p || String(posCtx.payment_methods[0]?.id || ''));
      }
    } catch {
      // ignore restricted sub-calls
    }
  }, []);

  const loadExpenses = useCallback(async () => {
    setLoading(true);
    try {
      const res = await ktipenExpenseService.listExpenses({
        search: search.trim() || undefined,
        status: statusFilter || undefined,
        per_page: 30,
      });
      setExpenses(res.items || []);
    } catch (err) {
      notify('error', extractErr(err, 'Gagal memuat daftar pengeluaran.'));
    } finally {
      setLoading(false);
    }
  }, [search, statusFilter, notify]);

  useEffect(() => {
    loadRefs();
  }, [loadRefs]);

  useEffect(() => {
    loadExpenses();
  }, [loadExpenses]);

  const handleSaveExpense = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!eBranchId || !eCatId || toNum(eAmount) <= 0 || !eDesc.trim()) return;
    setSavingExp(true);
    try {
      await ktipenExpenseService.createExpense({
        branch_id: Number(eBranchId),
        expense_category_id: Number(eCatId),
        expense_date: eDate,
        amount: toNum(eAmount),
        payment_method_id: ePmId ? Number(ePmId) : null,
        recipient: eRecipient.trim() || undefined,
        description: eDesc.trim(),
      });
      setExpModalOpen(false);
      setEAmount('');
      setEDesc('');
      setERecipient('');
      notify('success', 'Pengeluaran berhasil dicatat.');
      await loadExpenses();
    } catch (err) {
      notify('error', extractErr(err, 'Gagal mencatat pengeluaran.'));
    } finally {
      setSavingExp(false);
    }
  };

  const handleCancelExpense = async (row: ExpenseRow) => {
    const reason = window.prompt(`Alasan pembatalan pengeluaran ${row.expense_number}:`);
    if (!reason || !reason.trim()) return;
    try {
      await ktipenExpenseService.cancelExpense(row.id, reason.trim());
      notify('success', `Pengeluaran ${row.expense_number} dibatalkan.`);
      await loadExpenses();
    } catch (err) {
      notify('error', extractErr(err, 'Gagal membatalkan pengeluaran.'));
    }
  };

  const handleSaveCategory = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!cName.trim()) return;
    try {
      await ktipenExpenseService.createCategory({ name: cName.trim(), description: cDesc.trim() || undefined });
      setCatModalOpen(false);
      setCName('');
      setCDesc('');
      notify('success', 'Kategori pengeluaran ditambahkan.');
      setCategories(await ktipenExpenseService.listCategories());
    } catch (err) {
      notify('error', extractErr(err, 'Gagal menambah kategori pengeluaran.'));
    }
  };

  return (
    <div className="min-h-full bg-slate-50 px-3 py-4 sm:px-6 sm:py-5 max-w-full overflow-x-hidden">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5 mb-4">
        <div>
          <h1 className="text-[20px] font-bold text-slate-900">Pengeluaran Operasional</h1>
          <p className="text-[13px] text-slate-500 mt-0.5">Catat biaya listrik, sewa, perlengkapan, transportasi & operasional harian</p>
        </div>
        {tab === 'expenses' ? (
          <button
            type="button"
            onClick={() => setExpModalOpen(true)}
            className="h-10 px-3.5 rounded-lg bg-teal-600 hover:bg-teal-700 text-white text-[14px] font-medium inline-flex items-center justify-center gap-1.5 whitespace-nowrap shrink-0"
          >
            <Plus className="w-4 h-4" /> Catat Pengeluaran
          </button>
        ) : (
          <button
            type="button"
            onClick={() => setCatModalOpen(true)}
            className="h-10 px-3.5 rounded-lg bg-teal-600 hover:bg-teal-700 text-white text-[14px] font-medium inline-flex items-center justify-center gap-1.5 whitespace-nowrap shrink-0"
          >
            <Plus className="w-4 h-4" /> Tambah Kategori
          </button>
        )}
      </div>

      {toast && (
        <div
          className={`fixed top-16 right-4 z-40 max-w-sm px-3.5 py-2.5 rounded-lg text-[13px] font-medium flex items-center justify-between gap-2 border shadow-md ${
            toast.type === 'success' ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-rose-50 text-rose-800 border-rose-200'
          }`}
        >
          <span>{toast.text}</span>
          <button type="button" onClick={() => setToast(null)}><X className="w-4 h-4" /></button>
        </div>
      )}

      <div className="flex gap-1.5 bg-white p-1 rounded-xl border border-slate-200 mb-4 w-full sm:w-fit">
        <button
          type="button"
          onClick={() => setTab('expenses')}
          className={`flex-1 sm:flex-none h-10 px-3.5 rounded-lg text-[14px] font-medium inline-flex items-center justify-center gap-1.5 ${
            tab === 'expenses' ? 'bg-teal-600 text-white' : 'text-slate-600 hover:bg-slate-100'
          }`}
        >
          <Receipt className="w-4 h-4" /> Pengeluaran
        </button>
        <button
          type="button"
          onClick={() => setTab('categories')}
          className={`flex-1 sm:flex-none h-10 px-3.5 rounded-lg text-[14px] font-medium inline-flex items-center justify-center gap-1.5 ${
            tab === 'categories' ? 'bg-teal-600 text-white' : 'text-slate-600 hover:bg-slate-100'
          }`}
        >
          <FolderTree className="w-4 h-4" /> Kategori
        </button>
      </div>

      {tab === 'expenses' && (
        <div className="bg-white rounded-xl border border-slate-200 overflow-hidden">
          <div className="p-3 border-b border-slate-200 flex flex-col sm:flex-row gap-2">
            <div className="relative flex-1">
              <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
              <input
                type="text"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                placeholder="Cari nomor, deskripsi, atau penerima..."
                className="w-full h-10 pl-9 pr-3 rounded-lg border border-slate-300 text-[14px]"
              />
            </div>
            <select
              value={statusFilter}
              onChange={(e) => setStatusFilter(e.target.value)}
              className="h-10 px-3 py-0 leading-normal rounded-lg border border-slate-300 bg-white text-[14px]"
            >
              <option value="">Semua Status</option>
              <option value="recorded">Tercatat</option>
              <option value="cancelled">Dibatalkan</option>
            </select>
          </div>

          {loading ? (
            <div className="p-8 text-center text-[14px] text-slate-500">Memuat daftar pengeluaran...</div>
          ) : expenses.length === 0 ? (
            <div className="p-8 text-center text-[14px] text-slate-500">Belum ada pengeluaran tercatat.</div>
          ) : (
            <>
              <div className="hidden lg:block overflow-x-auto">
                <table className="w-full text-left border-collapse">
                  <thead>
                    <tr className="bg-slate-50 border-b border-slate-200 text-[12px] font-semibold text-slate-600">
                      <th className="py-2.5 px-3">No. / Tanggal</th>
                      <th className="py-2.5 px-3">Kategori</th>
                      <th className="py-2.5 px-3">Deskripsi</th>
                      <th className="py-2.5 px-3">User</th>
                      <th className="py-2.5 px-3 text-right">Nominal</th>
                      <th className="py-2.5 px-3">Status</th>
                      <th className="py-2.5 px-3 text-right">Aksi</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100 text-[14px]">
                    {expenses.map((ex) => (
                      <tr key={ex.id} className="hover:bg-slate-50/70">
                        <td className="py-2.5 px-3">
                          <div className="font-mono text-[13px] font-semibold">{ex.expense_number}</div>
                          <div className="text-[12px] text-slate-500">{fmtDate(ex.expense_date)}</div>
                        </td>
                        <td className="py-2.5 px-3 text-[13px]">{ex.category?.name || '-'}</td>
                        <td className="py-2.5 px-3 text-[13px]">
                          <div className="font-medium text-slate-900">{ex.description}</div>
                          {ex.recipient && <div className="text-[12px] text-slate-500">Penerima: {ex.recipient}</div>}
                        </td>
                        <td className="py-2.5 px-3 text-[13px] text-slate-700 font-medium">
                          {ex.creator?.name || '-'}
                        </td>
                        <td className="py-2.5 px-3 text-right font-bold tabular-nums">{fmtIdr(ex.amount)}</td>
                        <td className="py-2.5 px-3">
                          <span className={`inline-flex px-2 py-0.5 rounded-full text-[11px] font-medium ${ex.status === 'cancelled' ? 'bg-rose-50 text-rose-700' : 'bg-emerald-50 text-emerald-700'}`}>
                            {ex.status === 'cancelled' ? 'Dibatalkan' : 'Tercatat'}
                          </span>
                        </td>
                        <td className="py-2.5 px-3 text-right">
                          {ex.status === 'recorded' && (
                            <button
                              type="button"
                              onClick={() => handleCancelExpense(ex)}
                              className="h-9 px-2.5 rounded-lg border border-rose-200 text-rose-700 text-[12px] inline-flex items-center gap-1 hover:bg-rose-50"
                            >
                              <Ban className="w-3.5 h-3.5" /> Batalkan
                            </button>
                          )}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>

              <div className="lg:hidden divide-y divide-slate-100">
                {expenses.map((ex) => (
                  <div key={ex.id} className="p-3 flex items-center justify-between gap-2">
                    <div className="min-w-0">
                      <div className="font-semibold text-[14px] text-slate-900 truncate">{ex.description}</div>
                      <div className="text-[12px] text-slate-500">
                        {ex.category?.name} • {fmtDate(ex.expense_date)}
                        {ex.creator?.name ? ` • Oleh: ${ex.creator.name}` : ''}
                      </div>
                      <div className="text-[14px] font-bold text-teal-700 tabular-nums mt-0.5">{fmtIdr(ex.amount)}</div>
                    </div>
                    {ex.status === 'recorded' && (
                      <button type="button" onClick={() => handleCancelExpense(ex)} className="h-9 w-9 rounded-lg border border-rose-200 text-rose-700 inline-flex items-center justify-center shrink-0">
                        <Ban className="w-4 h-4" />
                      </button>
                    )}
                  </div>
                ))}
              </div>
            </>
          )}
        </div>
      )}

      {tab === 'categories' && (
        <div className="bg-white rounded-xl border border-slate-200 divide-y divide-slate-100">
          {categories.map((cat) => (
            <div key={cat.id} className="p-3 flex items-center justify-between gap-2">
              <div className="min-w-0">
                <div className="flex items-center gap-2">
                  <span className="font-semibold text-[14px] text-slate-900">{cat.name}</span>
                  <span className={`px-2 py-0.5 rounded-full text-[11px] font-medium ${cat.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'}`}>
                    {cat.is_active ? 'Aktif' : 'Nonaktif'}
                  </span>
                </div>
                <div className="text-[12px] text-slate-500">{cat.description || cat.code}</div>
              </div>
              <button
                type="button"
                onClick={async () => {
                  await ktipenExpenseService.updateCategoryStatus(cat.id, !cat.is_active);
                  setCategories(await ktipenExpenseService.listCategories());
                }}
                className="h-9 w-9 rounded-lg border border-slate-200 inline-flex items-center justify-center shrink-0"
              >
                <Power className="w-4 h-4" />
              </button>
            </div>
          ))}
        </div>
      )}

      {/* MODAL: NEW EXPENSE */}
      {expModalOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-end sm:items-center justify-center p-0 sm:p-4">
          <div className="bg-white w-full sm:max-w-md rounded-t-2xl sm:rounded-xl overflow-hidden max-h-[90vh] flex flex-col">
            <div className="px-4 py-3 border-b border-slate-200 flex items-center justify-between">
              <h2 className="text-[17px] font-bold">Catat Pengeluaran</h2>
              <button type="button" onClick={() => setExpModalOpen(false)}><X className="w-5 h-5" /></button>
            </div>
            <form onSubmit={handleSaveExpense} className="p-4 space-y-3 overflow-y-auto">
              <div className="grid grid-cols-2 gap-2.5">
                <select value={eBranchId} onChange={(e) => setEBranchId(e.target.value)} required className="h-10 px-2.5 py-0 leading-normal rounded-lg border border-slate-300 bg-white text-[13px]">
                  {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                </select>
                <input type="date" value={eDate} onChange={(e) => setEDate(e.target.value)} required className="h-10 px-2.5 rounded-lg border border-slate-300 text-[13px]" />
              </div>
              <select value={eCatId} onChange={(e) => setECatId(e.target.value)} required className="w-full h-10 px-3 py-0 leading-normal rounded-lg border border-slate-300 bg-white text-[14px]">
                <option value="">Pilih Kategori *</option>
                {categories.filter((c) => c.is_active).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
              </select>
              <input type="text" inputMode="numeric" required value={eAmount} onChange={(e) => setEAmount(parseIdrInput(e.target.value))} placeholder="Nominal Pengeluaran (Rp) *" className="w-full h-11 px-3 rounded-lg border border-slate-300 text-[15px] font-semibold tabular-nums" />
              <select value={ePmId} onChange={(e) => setEPmId(e.target.value)} className="w-full h-10 px-3 py-0 leading-normal rounded-lg border border-slate-300 bg-white text-[14px]">
                <option value="">Metode Pembayaran</option>
                {paymentMethods.map((pm) => <option key={pm.id} value={pm.id}>{pm.name}</option>)}
              </select>
              <input type="text" required value={eDesc} onChange={(e) => setEDesc(e.target.value)} placeholder="Deskripsi (mis. Token Listrik PLN) *" className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px]" />
              <input type="text" value={eRecipient} onChange={(e) => setERecipient(e.target.value)} placeholder="Penerima (opsional)" className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px]" />
              <button type="submit" disabled={savingExp} className="w-full h-11 rounded-lg bg-teal-600 text-white text-[14px] font-bold">
                {savingExp ? 'Menyimpan...' : 'Simpan Pengeluaran'}
              </button>
            </form>
          </div>
        </div>
      )}

      {/* MODAL: NEW CATEGORY */}
      {catModalOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-end sm:items-center justify-center p-0 sm:p-4">
          <div className="bg-white w-full sm:max-w-md rounded-t-2xl sm:rounded-xl overflow-hidden">
            <div className="px-4 py-3 border-b border-slate-200 flex items-center justify-between">
              <h2 className="text-[17px] font-bold">Tambah Kategori Pengeluaran</h2>
              <button type="button" onClick={() => setCatModalOpen(false)}><X className="w-5 h-5" /></button>
            </div>
            <form onSubmit={handleSaveCategory} className="p-4 space-y-3">
              <input type="text" required value={cName} onChange={(e) => setCName(e.target.value)} placeholder="Nama Kategori *" className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px]" />
              <input type="text" value={cDesc} onChange={(e) => setCDesc(e.target.value)} placeholder="Deskripsi (opsional)" className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px]" />
              <button type="submit" className="w-full h-10 rounded-lg bg-teal-600 text-white text-[14px] font-semibold">Simpan Kategori</button>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
