import React, { useCallback, useEffect, useState } from 'react';
import {
  Search,
  Filter,
  Eye,
  Plus,
  ChevronLeft,
  ChevronRight,
  AlertCircle,
  Loader2,
  ShoppingBag,
  RotateCcw,
  X,
} from 'lucide-react';
import {
  procurementService,
  type QuickPurchaseFormOptions,
  type QuickPurchaseListItem,
  type QuickPurchaseListParams,
} from '../../services/api/procurementService';
import {
  getCachedStoreSettings,
  storeSettingsService,
  type StoreBranch,
} from '../../services/api/storeSettingsService';
import {
  QuickPurchaseDetailModal,
  getQuickPurchaseStatusMeta,
} from './QuickPurchaseDetailModal';

interface QuickPurchaseHistorySectionProps {
  onOpenCreate?: () => void;
  refreshTrigger?: number;
}

const formatIdr = (val: number): string =>
  `Rp ${Math.round(Number(val || 0)).toLocaleString('id-ID')}`;

const formatDateId = (dateStr?: string | null): string => {
  if (!dateStr) return '-';
  const d = new Date(dateStr);
  if (Number.isNaN(d.getTime())) return dateStr;
  return d.toLocaleDateString('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
  });
};

export const QuickPurchaseHistorySection: React.FC<QuickPurchaseHistorySectionProps> = ({
  onOpenCreate,
  refreshTrigger = 0,
}) => {
  const [branches, setBranches] = useState<StoreBranch[]>(() => {
    return getCachedStoreSettings()?.branches?.filter((b) => b.status === 'active') || [];
  });
  const [formOptions, setFormOptions] = useState<QuickPurchaseFormOptions | null>(null);

  const [branchId, setBranchId] = useState<string>('');
  const [warehouseId, setWarehouseId] = useState<string>('');
  const [supplierId, setSupplierId] = useState<string>('');
  const [paymentStatus, setPaymentStatus] = useState<
    '' | 'paid' | 'partially_paid' | 'unpaid'
  >('');
  const [dateFrom, setDateFrom] = useState<string>('');
  const [dateTo, setDateTo] = useState<string>('');
  const [searchInput, setSearchInput] = useState<string>('');
  const [debouncedSearch, setDebouncedSearch] = useState<string>('');

  const [page, setPage] = useState<number>(1);
  const perPage = 15;

  const [items, setItems] = useState<QuickPurchaseListItem[]>([]);
  const [total, setTotal] = useState<number>(0);
  const [lastPage, setLastPage] = useState<number>(1);
  const [loading, setLoading] = useState<boolean>(true);
  const [error, setError] = useState<string | null>(null);

  const [selectedDetailId, setSelectedDetailId] = useState<number | null>(null);

  // Load branches if not cached yet
  useEffect(() => {
    if (branches.length > 0) return;
    storeSettingsService
      .getAll()
      .then((bundle) => {
        if (bundle?.branches) {
          setBranches(bundle.branches.filter((b) => b.status === 'active'));
        }
      })
      .catch(() => {
        // Non-blocking fallback: branch filter just stays optional
      });
  }, [branches.length]);

  // Load warehouse & supplier options whenever selected branch changes
  useEffect(() => {
    let active = true;
    const parsedBranch = branchId ? Number(branchId) : undefined;
    procurementService
      .getQuickPurchaseFormOptions(parsedBranch, { allBranches: !parsedBranch })
      .then((opts) => {
        if (!active) return;
        setFormOptions(opts);
        setWarehouseId((prev) => {
          if (!prev) return '';
          const stillValid = (opts?.warehouses || []).some((w) => String(w.id) === prev);
          return stillValid ? prev : '';
        });
      })
      .catch(() => {
        if (!active) return;
        setFormOptions(null);
      });
    return () => {
      active = false;
    };
  }, [branchId]);

  // Debounce search input
  useEffect(() => {
    const timer = window.setTimeout(() => {
      setDebouncedSearch(searchInput.trim());
      setPage(1);
    }, 300);
    return () => window.clearTimeout(timer);
  }, [searchInput]);

  const fetchHistory = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const params: QuickPurchaseListParams = {
        page,
        per_page: perPage,
      };
      if (branchId) params.branch_id = Number(branchId);
      if (warehouseId) params.warehouse_id = Number(warehouseId);
      if (supplierId) params.supplier_id = Number(supplierId);
      if (paymentStatus) params.payment_status = paymentStatus;
      if (dateFrom) params.date_from = dateFrom;
      if (dateTo) params.date_to = dateTo;
      if (debouncedSearch) params.search = debouncedSearch;

      const res = await procurementService.listQuickPurchases(params);
      setItems(Array.isArray(res?.data) ? res.data : []);
      setTotal(Number(res?.total || 0));
      setLastPage(Math.max(1, Number(res?.last_page || 1)));
    } catch (err: any) {
      setError(
        err?.response?.data?.detail ||
          err?.response?.data?.message ||
          'Gagal memuat riwayat pembelian cepat.'
      );
      setItems([]);
    } finally {
      setLoading(false);
    }
  }, [
    page,
    perPage,
    branchId,
    warehouseId,
    supplierId,
    paymentStatus,
    dateFrom,
    dateTo,
    debouncedSearch,
    refreshTrigger,
  ]);

  useEffect(() => {
    fetchHistory();
  }, [fetchHistory]);

  const hasActiveFilters = Boolean(
    branchId || warehouseId || supplierId || paymentStatus || dateFrom || dateTo || searchInput
  );

  const handleResetFilters = () => {
    setBranchId('');
    setWarehouseId('');
    setSupplierId('');
    setPaymentStatus('');
    setDateFrom('');
    setDateTo('');
    setSearchInput('');
    setDebouncedSearch('');
    setPage(1);
  };

  const startIndex = total === 0 ? 0 : (page - 1) * perPage + 1;
  const endIndex = Math.min(total, page * perPage);

  return (
    <div className="space-y-4">
      {/* Header & Filter Bar */}
      <div className="bg-white rounded-2xl border border-slate-200 p-4 space-y-3 shadow-xs">
        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
          <div>
            <h2 className="text-sm sm:text-base font-extrabold text-slate-900 flex items-center gap-2">
              <ShoppingBag className="w-4 h-4 text-[#0D9488]" />
              <span>Riwayat Pembelian Cepat</span>
            </h2>
            <p className="text-xs text-slate-500 mt-0.5">
              Pantau transaksi pembelian cepat, status pelunasan, sisa utang, dan rincian jurnal.
            </p>
          </div>
          {onOpenCreate && (
            <button
              type="button"
              onClick={onOpenCreate}
              className="min-h-[44px] px-4 py-2 rounded-xl bg-[#0D9488] hover:bg-[#0F766E] text-white text-xs font-extrabold transition-colors flex items-center justify-center gap-1.5 cursor-pointer shrink-0 shadow-xs"
            >
              <Plus className="w-4 h-4" />
              <span>Pembelian Cepat Baru</span>
            </button>
          )}
        </div>

        {/* Search & Filters Grid */}
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5 pt-2 border-t border-slate-100">
          {/* Search */}
          <div className="sm:col-span-2 relative">
            <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
            <input
              type="text"
              value={searchInput}
              onChange={(e) => setSearchInput(e.target.value)}
              placeholder="Cari no. pembelian, supplier, produk, SKU..."
              className="w-full pl-9 pr-8 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-teal-500/20 focus:border-[#0D9488] focus:bg-white"
            />
            {searchInput && (
              <button
                type="button"
                onClick={() => setSearchInput('')}
                aria-label="Hapus pencarian"
                className="absolute right-2.5 top-1/2 -translate-y-1/2 p-0.5 rounded-full text-slate-400 hover:text-slate-700 cursor-pointer"
              >
                <X className="w-3.5 h-3.5" />
              </button>
            )}
          </div>

          {/* Branch */}
          <select
            value={branchId}
            onChange={(e) => {
              setBranchId(e.target.value);
              setWarehouseId('');
              setPage(1);
            }}
            aria-label="Filter Cabang"
            className="px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-teal-500/20 focus:border-[#0D9488] text-slate-700 font-semibold"
          >
            <option value="">Semua Cabang</option>
            {branches.map((b) => (
              <option key={b.id} value={b.id}>
                {b.name}
              </option>
            ))}
          </select>

          {/* Warehouse */}
          <select
            value={warehouseId}
            onChange={(e) => {
              setWarehouseId(e.target.value);
              setPage(1);
            }}
            aria-label="Filter Gudang"
            className="px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-teal-500/20 focus:border-[#0D9488] text-slate-700 font-semibold"
          >
            <option value="">Semua Gudang</option>
            {(formOptions?.warehouses || []).map((w) => (
              <option key={w.id} value={w.id}>
                {w.name}
              </option>
            ))}
          </select>

          {/* Supplier */}
          <select
            value={supplierId}
            onChange={(e) => {
              setSupplierId(e.target.value);
              setPage(1);
            }}
            aria-label="Filter Supplier"
            className="px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-teal-500/20 focus:border-[#0D9488] text-slate-700 font-semibold"
          >
            <option value="">Semua Supplier</option>
            {(formOptions?.suppliers || []).map((s) => (
              <option key={s.id} value={s.id}>
                {s.name}
              </option>
            ))}
          </select>

          {/* Payment Status */}
          <select
            value={paymentStatus}
            onChange={(e) => {
              setPaymentStatus(
                e.target.value as '' | 'paid' | 'partially_paid' | 'unpaid'
              );
              setPage(1);
            }}
            aria-label="Filter Status Pembayaran"
            className="px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-teal-500/20 focus:border-[#0D9488] text-slate-700 font-semibold"
          >
            <option value="">Semua Status</option>
            <option value="paid">Lunas</option>
            <option value="partially_paid">Belum Lunas Sebagian</option>
            <option value="unpaid">Belum Dibayar</option>
          </select>
        </div>

        {/* Date Range & Reset */}
        <div className="flex flex-wrap items-center justify-between gap-2.5">
          <div className="flex flex-wrap items-center gap-2 text-xs">
            <span className="inline-flex items-center gap-1 text-slate-500 font-semibold">
              <Filter className="w-3.5 h-3.5 text-[#0D9488]" />
              <span>Tanggal:</span>
            </span>
            <input
              type="date"
              value={dateFrom}
              onChange={(e) => {
                setDateFrom(e.target.value);
                setPage(1);
              }}
              aria-label="Tanggal Mulai"
              className="px-2.5 py-1.5 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:border-[#0D9488]"
            />
            <span className="text-slate-400">s/d</span>
            <input
              type="date"
              value={dateTo}
              onChange={(e) => {
                setDateTo(e.target.value);
                setPage(1);
              }}
              aria-label="Tanggal Akhir"
              className="px-2.5 py-1.5 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:border-[#0D9488]"
            />
          </div>

          {hasActiveFilters && (
            <button
              type="button"
              onClick={handleResetFilters}
              className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold text-slate-600 hover:text-slate-900 hover:bg-slate-100 transition-colors cursor-pointer"
            >
              <RotateCcw className="w-3.5 h-3.5" />
              <span>Reset Filter</span>
            </button>
          )}
        </div>
      </div>

      {/* Content Area */}
      {loading ? (
        <div className="bg-white rounded-2xl border border-slate-200 p-12 flex flex-col items-center justify-center gap-3 text-slate-500">
          <Loader2 className="w-8 h-8 animate-spin text-[#0D9488]" />
          <p className="text-xs font-semibold">Memuat riwayat pembelian cepat...</p>
        </div>
      ) : error ? (
        <div className="bg-rose-50 rounded-2xl border border-rose-200 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
          <div className="flex items-start gap-3">
            <AlertCircle className="w-5 h-5 text-rose-600 shrink-0 mt-0.5" />
            <div>
              <p className="text-sm font-bold text-rose-800">Gagal Memuat Data</p>
              <p className="text-xs text-rose-700 mt-0.5">{error}</p>
            </div>
          </div>
          <button
            type="button"
            onClick={fetchHistory}
            className="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold transition-colors cursor-pointer shrink-0"
          >
            Coba Lagi
          </button>
        </div>
      ) : items.length === 0 ? (
        <div className="bg-white rounded-2xl border border-dashed border-slate-300 p-12 text-center space-y-2">
          <ShoppingBag className="w-10 h-10 text-slate-300 mx-auto" />
          <p className="text-sm font-bold text-slate-700">
            {hasActiveFilters
              ? 'Tidak ada transaksi yang cocok dengan filter.'
              : 'Belum ada riwayat Pembelian Cepat.'}
          </p>
          <p className="text-xs text-slate-500">
            {hasActiveFilters
              ? 'Ubah kata kunci pencarian atau reset filter untuk melihat semua transaksi.'
              : 'Transaksi pembelian cepat yang Anda buat akan muncul di halaman ini.'}
          </p>
        </div>
      ) : (
        <>
          {/* Desktop Table */}
          <div className="hidden md:block bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
            <div className="overflow-x-auto">
              <table className="w-full text-left border-collapse">
                <thead>
                  <tr className="bg-slate-50 border-b border-slate-200 text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                    <th className="py-3 px-4">Nomor Pembelian</th>
                    <th className="py-3 px-4">Tanggal</th>
                    <th className="py-3 px-4">Supplier</th>
                    <th className="py-3 px-4">Cabang</th>
                    <th className="py-3 px-4">Gudang</th>
                    <th className="py-3 px-4 text-right">Total Pembelian</th>
                    <th className="py-3 px-4 text-right">Total Dibayar</th>
                    <th className="py-3 px-4 text-right">Sisa Utang</th>
                    <th className="py-3 px-4">Status Pembayaran</th>
                    <th className="py-3 px-4 text-center">Aksi</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100 text-xs">
                  {items.map((row) => {
                    const statusMeta = getQuickPurchaseStatusMeta(row.payment_status);
                    return (
                      <tr
                        key={row.id}
                        className="hover:bg-teal-50/30 transition-colors"
                      >
                        <td className="py-3 px-4">
                          <p className="font-extrabold text-slate-900 tabular-nums">
                            {row.receipt_number}
                          </p>
                          <p className="text-[11px] text-slate-400 tabular-nums">
                            {row.item_count.toLocaleString('id-ID')} item
                          </p>
                        </td>
                        <td className="py-3 px-4 text-slate-700 whitespace-nowrap">
                          {formatDateId(row.purchase_date)}
                        </td>
                        <td className="py-3 px-4 font-semibold text-slate-800">
                          {row.supplier?.name || (
                            <span className="text-slate-400 font-normal">Tanpa Supplier</span>
                          )}
                        </td>
                        <td className="py-3 px-4 text-slate-700">{row.branch?.name || '-'}</td>
                        <td className="py-3 px-4 text-slate-700">{row.warehouse?.name || '-'}</td>
                        <td className="py-3 px-4 text-right font-extrabold text-slate-900 tabular-nums whitespace-nowrap">
                          {formatIdr(row.total_amount)}
                        </td>
                        <td className="py-3 px-4 text-right font-bold text-emerald-700 tabular-nums whitespace-nowrap">
                          {formatIdr(row.paid_amount)}
                        </td>
                        <td className="py-3 px-4 text-right font-bold tabular-nums whitespace-nowrap">
                          <span
                            className={
                              row.remaining_amount > 0 ? 'text-rose-600' : 'text-slate-500'
                            }
                          >
                            {formatIdr(row.remaining_amount)}
                          </span>
                        </td>
                        <td className="py-3 px-4">
                          <span
                            className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border whitespace-nowrap ${statusMeta.badgeClass}`}
                          >
                            {statusMeta.label}
                          </span>
                        </td>
                        <td className="py-3 px-4 text-center">
                          <button
                            type="button"
                            onClick={() => setSelectedDetailId(row.id)}
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-teal-50 hover:bg-teal-100 text-[#0F766E] border border-teal-200 text-xs font-bold transition-colors cursor-pointer"
                          >
                            <Eye className="w-3.5 h-3.5" />
                            <span>Detail</span>
                          </button>
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          </div>

          {/* Mobile Card Layout */}
          <div className="md:hidden space-y-3">
            {items.map((row) => {
              const statusMeta = getQuickPurchaseStatusMeta(row.payment_status);
              return (
                <div
                  key={row.id}
                  className="bg-white rounded-2xl border border-slate-200 p-4 space-y-3 shadow-xs"
                >
                  <div className="flex items-start justify-between gap-2">
                    <div className="min-w-0">
                      <p className="text-sm font-extrabold text-slate-900 truncate tabular-nums">
                        {row.receipt_number}
                      </p>
                      <p className="text-[11px] text-slate-500 mt-0.5">
                        {formatDateId(row.purchase_date)} •{' '}
                        {row.item_count.toLocaleString('id-ID')} item
                      </p>
                    </div>
                    <span
                      className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border shrink-0 ${statusMeta.badgeClass}`}
                    >
                      {statusMeta.label}
                    </span>
                  </div>

                  <div className="grid grid-cols-2 gap-2 text-xs pt-2 border-t border-slate-100">
                    <div>
                      <p className="text-[11px] text-slate-400">Supplier</p>
                      <p className="font-semibold text-slate-800 truncate">
                        {row.supplier?.name || 'Tanpa Supplier'}
                      </p>
                    </div>
                    <div>
                      <p className="text-[11px] text-slate-400">Lokasi</p>
                      <p className="font-semibold text-slate-800 truncate">
                        {row.branch?.name || '-'} • {row.warehouse?.name || '-'}
                      </p>
                    </div>
                  </div>

                  <div className="grid grid-cols-3 gap-2 text-xs pt-2 border-t border-slate-100">
                    <div>
                      <p className="text-[11px] text-slate-400">Total</p>
                      <p className="font-extrabold text-slate-900 tabular-nums">
                        {formatIdr(row.total_amount)}
                      </p>
                    </div>
                    <div>
                      <p className="text-[11px] text-slate-400">Dibayar</p>
                      <p className="font-bold text-emerald-700 tabular-nums">
                        {formatIdr(row.paid_amount)}
                      </p>
                    </div>
                    <div>
                      <p className="text-[11px] text-slate-400">Sisa Utang</p>
                      <p
                        className={`font-bold tabular-nums ${
                          row.remaining_amount > 0 ? 'text-rose-600' : 'text-slate-600'
                        }`}
                      >
                        {formatIdr(row.remaining_amount)}
                      </p>
                    </div>
                  </div>

                  <button
                    type="button"
                    onClick={() => setSelectedDetailId(row.id)}
                    className="w-full min-h-[44px] rounded-xl bg-teal-50 hover:bg-teal-100 text-[#0F766E] border border-teal-200 text-xs font-extrabold flex items-center justify-center gap-1.5 transition-colors cursor-pointer"
                  >
                    <Eye className="w-4 h-4" />
                    <span>Lihat Detail Transaksi</span>
                  </button>
                </div>
              );
            })}
          </div>

          {/* Pagination */}
          <div className="bg-white rounded-2xl border border-slate-200 px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
            <p className="text-slate-500 tabular-nums">
              Menampilkan{' '}
              <span className="font-bold text-slate-800">
                {startIndex.toLocaleString('id-ID')}–{endIndex.toLocaleString('id-ID')}
              </span>{' '}
              dari{' '}
              <span className="font-bold text-slate-800">
                {total.toLocaleString('id-ID')}
              </span>{' '}
              transaksi
            </p>

            <div className="flex items-center justify-between sm:justify-end gap-2">
              <button
                type="button"
                disabled={page <= 1}
                onClick={() => setPage((p) => Math.max(1, p - 1))}
                className="min-h-[38px] px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed font-bold text-slate-700 flex items-center gap-1 cursor-pointer"
              >
                <ChevronLeft className="w-4 h-4" />
                <span>Sebelumnya</span>
              </button>
              <span className="px-2.5 font-bold text-slate-700 tabular-nums">
                Hal {page.toLocaleString('id-ID')} / {lastPage.toLocaleString('id-ID')}
              </span>
              <button
                type="button"
                disabled={page >= lastPage}
                onClick={() => setPage((p) => Math.min(lastPage, p + 1))}
                className="min-h-[38px] px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed font-bold text-slate-700 flex items-center gap-1 cursor-pointer"
              >
                <span>Berikutnya</span>
                <ChevronRight className="w-4 h-4" />
              </button>
            </div>
          </div>
        </>
      )}

      {/* Read-Only Detail Modal */}
      <QuickPurchaseDetailModal
        purchaseId={selectedDetailId}
        onClose={() => setSelectedDetailId(null)}
      />
    </div>
  );
};
