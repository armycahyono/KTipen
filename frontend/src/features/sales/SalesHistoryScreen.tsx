import React, { useCallback, useEffect, useState } from 'react';
import { Ban, ChevronLeft, ChevronRight, Eye, Printer, RotateCcw, Search, X } from 'lucide-react';
import { ktipenPosService, type ReceiptData } from '../../services/api/ktipenPosService';

const fmtIdr = (n: number | string | null | undefined): string => {
  const v = Number(n ?? 0);
  if (!Number.isFinite(v)) return '0';
  return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Math.round(v));
};

const extractErr = (err: any, fallback: string): string => {
  const data = err?.response?.data;
  if (data?.errors && typeof data.errors === 'object') {
    const first = Object.values(data.errors).flat()[0];
    if (typeof first === 'string' && first.trim()) return first;
  }
  return data?.detail || data?.message || err?.message || fallback;
};

const formatStatusLabel = (status: string): string => {
  switch (status) {
    case 'completed':
      return 'Selesai';
    case 'voided':
      return 'Dibatalkan';
    case 'returned':
      return 'Retur Penuh';
    case 'partially_returned':
      return 'Retur Sebagian';
    default:
      return status;
  }
};

export const SalesHistoryScreen: React.FC = () => {
  const [sales, setSales] = useState<any[]>([]);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [search, setSearch] = useState('');
  const [statusFilter, setStatusFilter] = useState('');
  const [loading, setLoading] = useState(false);
  const [toast, setToast] = useState<{ type: 'success' | 'error'; text: string } | null>(null);

  const [selectedSale, setSelectedSale] = useState<any | null>(null);
  const [receiptData, setReceiptData] = useState<ReceiptData | null>(null);

  const notify = useCallback((type: 'success' | 'error', text: string) => {
    setToast({ type, text });
    window.setTimeout(() => setToast((p) => (p?.text === text ? null : p)), 4000);
  }, []);

  const loadSales = useCallback(async () => {
    setLoading(true);
    try {
      const res = await ktipenPosService.listSales({
        search: search.trim() || undefined,
        status: statusFilter || undefined,
        page,
        per_page: 20,
      });
      setSales(res.items || []);
      setLastPage(res.pagination?.last_page || 1);
    } catch (err) {
      notify('error', extractErr(err, 'Gagal memuat riwayat transaksi.'));
    } finally {
      setLoading(false);
    }
  }, [search, statusFilter, page, notify]);

  useEffect(() => {
    loadSales();
  }, [loadSales]);

  const openDetail = async (id: number) => {
    try {
      const detail = await ktipenPosService.getSale(id);
      setSelectedSale(detail);
    } catch (err) {
      notify('error', extractErr(err, 'Gagal memuat detail transaksi.'));
    }
  };

  const openReceipt = async (id: number) => {
    try {
      const rec = await ktipenPosService.getReceipt(id);
      setReceiptData(rec);
    } catch (err) {
      notify('error', extractErr(err, 'Gagal memuat struk.'));
    }
  };

  const handleVoid = async (sale: any) => {
    const reason = window.prompt(`Alasan pembatalan (void) nota ${sale.invoice_number}:`);
    if (!reason || !reason.trim()) return;
    try {
      await ktipenPosService.voidSale(sale.id, reason.trim());
      notify('success', `Nota ${sale.invoice_number} berhasil dibatalkan.`);
      setSelectedSale(null);
      await loadSales();
    } catch (err) {
      notify('error', extractErr(err, 'Gagal membatalkan transaksi.'));
    }
  };

  const handleReturnItem = async (sale: any, item: any) => {
    const qtyStr = window.prompt(`Jumlah retur untuk "${item.product_name_snapshot}" (maks ${Number(item.quantity)}):`, '1');
    if (!qtyStr) return;
    const qty = Number(qtyStr);
    if (!Number.isFinite(qty) || qty <= 0) return;
    const reason = window.prompt('Alasan retur:', 'Barang dikembalikan pelanggan');
    if (!reason || !reason.trim()) return;
    const restock = window.confirm('Kembalikan barang ke stok tersedia? (OK = Ya, Cancel = Tidak/Rusak)');
    try {
      await ktipenPosService.processReturn(sale.id, {
        reason: reason.trim(),
        items: [{ sale_item_id: item.id, quantity: qty, restock }],
      });
      notify('success', 'Retur penjualan berhasil diproses.');
      const refreshed = await ktipenPosService.getSale(sale.id);
      setSelectedSale(refreshed);
      await loadSales();
    } catch (err) {
      notify('error', extractErr(err, 'Gagal memproses retur.'));
    }
  };

  return (
    <div className="min-h-full bg-slate-50 px-3 py-4 sm:px-6 sm:py-5 max-w-full overflow-x-hidden">
      <div className="mb-4">
        <h1 className="text-[20px] font-bold text-slate-900">Riwayat Transaksi</h1>
        <p className="text-[13px] text-slate-500 mt-0.5">Daftar penjualan, cetak ulang struk, void, dan retur</p>
      </div>

      {toast && (
        <div
          className={`mb-4 px-3.5 py-2.5 rounded-lg text-[13px] font-medium flex items-center justify-between border ${
            toast.type === 'success'
              ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
              : 'bg-rose-50 text-rose-800 border-rose-200'
          }`}
        >
          <span>{toast.text}</span>
          <button type="button" onClick={() => setToast(null)}><X className="w-4 h-4" /></button>
        </div>
      )}

      <div className="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div className="p-3 border-b border-slate-200 flex flex-col sm:flex-row gap-2">
          <div className="relative flex-1">
            <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
            <input
              type="text"
              value={search}
              onChange={(e) => {
                setSearch(e.target.value);
                setPage(1);
              }}
              placeholder="Cari nomor transaksi (INV-...)..."
              className="w-full h-10 pl-9 pr-3 rounded-lg border border-slate-300 text-[14px]"
            />
          </div>
          <select
            value={statusFilter}
            onChange={(e) => {
              setStatusFilter(e.target.value);
              setPage(1);
            }}
            className="h-10 px-3 py-0 leading-normal rounded-lg border border-slate-300 text-[14px] bg-white"
          >
            <option value="">Semua Status</option>
            <option value="completed">Selesai</option>
            <option value="partially_returned">Retur Sebagian</option>
            <option value="returned">Retur Penuh</option>
            <option value="voided">Dibatalkan (Void)</option>
          </select>
        </div>

        {loading ? (
          <div className="p-8 text-center text-[14px] text-slate-500">Memuat riwayat transaksi...</div>
        ) : sales.length === 0 ? (
          <div className="p-8 text-center text-[14px] text-slate-500">Belum ada transaksi penjualan.</div>
        ) : (
          <>
            <div className="hidden md:block overflow-x-auto">
              <table className="w-full text-left border-collapse">
                <thead>
                  <tr className="bg-slate-50 border-b border-slate-200 text-[12px] font-semibold text-slate-600">
                    <th className="py-2.5 px-3">No. Transaksi</th>
                    <th className="py-2.5 px-3">Tanggal</th>
                    <th className="py-2.5 px-3">Kasir / Cabang</th>
                    <th className="py-2.5 px-3 text-right">Total</th>
                    <th className="py-2.5 px-3">Status</th>
                    <th className="py-2.5 px-3 text-right">Aksi</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100 text-[14px]">
                  {sales.map((s) => (
                    <tr key={s.id} className="hover:bg-slate-50/70">
                      <td className="py-2.5 px-3 font-mono text-[13px] font-semibold text-slate-900">{s.invoice_number}</td>
                      <td className="py-2.5 px-3 text-[13px] text-slate-600">
                        {new Date(s.sale_date).toLocaleString('id-ID')}
                      </td>
                      <td className="py-2.5 px-3 text-[13px] text-slate-700">
                        {s.cashier?.name || '-'} • {s.branch?.name || '-'}
                      </td>
                      <td className="py-2.5 px-3 text-right font-bold text-slate-900 tabular-nums">
                        Rp {fmtIdr(s.grand_total)}
                      </td>
                      <td className="py-2.5 px-3">
                        <span
                          className={`inline-flex px-2 py-0.5 rounded-full text-[11px] font-medium ${
                            s.status === 'voided'
                              ? 'bg-rose-50 text-rose-700'
                              : s.status === 'completed'
                              ? 'bg-emerald-50 text-emerald-700'
                              : 'bg-amber-50 text-amber-700'
                          }`}
                        >
                          {formatStatusLabel(s.status)}
                        </span>
                      </td>
                      <td className="py-2.5 px-3 text-right">
                        <div className="inline-flex gap-1">
                          <button type="button" onClick={() => openDetail(s.id)} className="h-9 w-9 rounded-lg inline-flex items-center justify-center text-slate-600 hover:bg-slate-100" title="Detail">
                            <Eye className="w-4 h-4" />
                          </button>
                          <button type="button" onClick={() => openReceipt(s.id)} className="h-9 w-9 rounded-lg inline-flex items-center justify-center text-teal-700 hover:bg-teal-50" title="Struk">
                            <Printer className="w-4 h-4" />
                          </button>
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>

            <div className="md:hidden divide-y divide-slate-100">
              {sales.map((s) => (
                <div key={s.id} className="p-3 flex items-center justify-between gap-2">
                  <div className="min-w-0">
                    <div className="font-mono text-[13px] font-bold text-slate-900 truncate">{s.invoice_number}</div>
                    <div className="text-[12px] text-slate-500">{new Date(s.sale_date).toLocaleString('id-ID')}</div>
                    <div className="text-[14px] font-bold text-teal-700 tabular-nums mt-0.5">Rp {fmtIdr(s.grand_total)}</div>
                  </div>
                  <div className="flex gap-1 shrink-0">
                    <button type="button" onClick={() => openDetail(s.id)} className="h-10 w-10 rounded-lg bg-slate-100 inline-flex items-center justify-center text-slate-700">
                      <Eye className="w-4 h-4" />
                    </button>
                    <button type="button" onClick={() => openReceipt(s.id)} className="h-10 w-10 rounded-lg bg-teal-50 inline-flex items-center justify-center text-teal-700">
                      <Printer className="w-4 h-4" />
                    </button>
                  </div>
                </div>
              ))}
            </div>

            <div className="px-3 py-2.5 border-t border-slate-200 flex items-center justify-between text-[13px] text-slate-600">
              <span>Halaman {page} / {lastPage}</span>
              <div className="flex gap-1.5">
                <button type="button" disabled={page <= 1} onClick={() => setPage((p) => p - 1)} className="h-9 px-2.5 rounded-lg border border-slate-300 disabled:opacity-40">
                  <ChevronLeft className="w-4 h-4" />
                </button>
                <button type="button" disabled={page >= lastPage} onClick={() => setPage((p) => p + 1)} className="h-9 px-2.5 rounded-lg border border-slate-300 disabled:opacity-40">
                  <ChevronRight className="w-4 h-4" />
                </button>
              </div>
            </div>
          </>
        )}
      </div>

      {/* DETAIL MODAL */}
      {selectedSale && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-end sm:items-center justify-center p-0 sm:p-4">
          <div className="bg-white w-full sm:max-w-lg rounded-t-2xl sm:rounded-xl overflow-hidden max-h-[90vh] flex flex-col">
            <div className="px-4 py-3 border-b border-slate-200 flex items-center justify-between">
              <h2 className="text-[17px] font-bold text-slate-900">{selectedSale.invoice_number}</h2>
              <button type="button" onClick={() => setSelectedSale(null)} className="h-9 w-9 inline-flex items-center justify-center text-slate-500">
                <X className="w-5 h-5" />
              </button>
            </div>
            <div className="p-4 space-y-3 overflow-y-auto">
              <div className="text-[13px] text-slate-600 space-y-1">
                <div>Kasir: <strong>{selectedSale.cashier?.name}</strong> • Cabang: <strong>{selectedSale.branch?.name}</strong></div>
                <div>Status: <strong className="uppercase">{selectedSale.status}</strong></div>
              </div>
              <div className="divide-y divide-slate-100 border border-slate-200 rounded-xl">
                {(selectedSale.items || []).map((it: any) => (
                  <div key={it.id} className="p-2.5 flex items-center justify-between gap-2 text-[13px]">
                    <div>
                      <div className="font-semibold text-slate-900">{it.product_name_snapshot}</div>
                      <div className="text-slate-500 tabular-nums">
                        {Number(it.quantity)} {it.unit_symbol_snapshot || 'PCS'} × Rp {fmtIdr(it.unit_price)}
                      </div>
                    </div>
                    <div className="flex items-center gap-2">
                      <span className="font-bold tabular-nums">Rp {fmtIdr(it.total)}</span>
                      {selectedSale.status !== 'voided' && (
                        <button
                          type="button"
                          onClick={() => handleReturnItem(selectedSale, it)}
                          className="h-8 px-2 rounded-lg border border-amber-300 text-amber-800 text-[11px] font-medium inline-flex items-center gap-1"
                        >
                          <RotateCcw className="w-3 h-3" /> Retur
                        </button>
                      )}
                    </div>
                  </div>
                ))}
              </div>
              <div className="flex justify-between font-bold text-[16px] tabular-nums pt-2 border-t border-slate-200">
                <span>Grand Total</span>
                <span className="text-teal-700">Rp {fmtIdr(selectedSale.grand_total)}</span>
              </div>
              {selectedSale.status === 'completed' && (
                <button
                  type="button"
                  onClick={() => handleVoid(selectedSale)}
                  className="w-full h-10 rounded-xl border border-rose-300 text-rose-700 text-[13px] font-semibold inline-flex items-center justify-center gap-1.5"
                >
                  <Ban className="w-4 h-4" /> Batalkan (Void) Transaksi
                </button>
              )}
            </div>
          </div>
        </div>
      )}

      {/* RECEIPT MODAL */}
      {receiptData && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-4">
          <div className="bg-white w-full max-w-sm rounded-xl overflow-hidden">
            <div className="px-4 py-3 border-b border-slate-200 flex items-center justify-between">
              <span className="font-bold text-[15px]">Struk {receiptData.invoice_number}</span>
              <button type="button" onClick={() => setReceiptData(null)}><X className="w-5 h-5" /></button>
            </div>
            <div className="p-4 font-mono text-[12px] space-y-1.5">
              <div className="text-center font-bold text-[14px]">{receiptData.store_name}</div>
              <div className="text-center text-[11px]">{receiptData.branch_name}</div>
              <div className="border-t border-dashed border-slate-400 pt-2 space-y-1">
                {receiptData.items.map((it, i) => (
                  <div key={i} className="flex justify-between tabular-nums">
                    <span>{it.product_name} ({Number(it.quantity)})</span>
                    <span>{fmtIdr(it.total)}</span>
                  </div>
                ))}
              </div>
              <div className="border-t border-dashed border-slate-400 pt-2 flex justify-between font-bold tabular-nums">
                <span>TOTAL</span><span>Rp {fmtIdr(receiptData.grand_total)}</span>
              </div>
            </div>
            <div className="p-3 border-t border-slate-200 flex gap-2">
              <button type="button" onClick={() => window.print()} className="flex-1 h-10 rounded-lg bg-teal-600 text-white text-[13px] font-semibold">
                Cetak
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
