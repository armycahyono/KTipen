import React, { useEffect, useState } from 'react';
import {
  X,
  FileText,
  Building2,
  Calendar,
  Truck,
  Package,
  CreditCard,
  BookOpen,
  AlertCircle,
  Loader2,
  CheckCircle2,
  Clock,
  Receipt,
} from 'lucide-react';
import {
  procurementService,
  type QuickPurchaseDetail,
} from '../../services/api/procurementService';

interface QuickPurchaseDetailModalProps {
  purchaseId: number | null;
  onClose: () => void;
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

export const getQuickPurchaseStatusMeta = (
  status: 'paid' | 'partially_paid' | 'unpaid' | string
): { label: string; badgeClass: string } => {
  switch (status) {
    case 'paid':
      return {
        label: 'Lunas',
        badgeClass: 'bg-emerald-50 text-emerald-700 border-emerald-200',
      };
    case 'partially_paid':
      return {
        label: 'Belum Lunas Sebagian',
        badgeClass: 'bg-amber-50 text-amber-700 border-amber-200',
      };
    case 'unpaid':
    default:
      return {
        label: 'Belum Dibayar',
        badgeClass: 'bg-rose-50 text-rose-700 border-rose-200',
      };
  }
};

export const QuickPurchaseDetailModal: React.FC<QuickPurchaseDetailModalProps> = ({
  purchaseId,
  onClose,
}) => {
  const [detail, setDetail] = useState<QuickPurchaseDetail | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const loadDetail = async (id: number) => {
    setLoading(true);
    setError(null);
    try {
      const data = await procurementService.getQuickPurchaseDetail(id);
      setDetail(data);
    } catch (err: any) {
      setError(
        err?.response?.data?.detail ||
          err?.response?.data?.message ||
          'Gagal memuat detail pembelian cepat.'
      );
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    if (purchaseId) {
      loadDetail(purchaseId);
    } else {
      setDetail(null);
      setError(null);
    }
  }, [purchaseId]);

  useEffect(() => {
    if (!purchaseId) return;
    const handleKeyDown = (e: KeyboardEvent) => {
      if (e.key === 'Escape') {
        e.preventDefault();
        onClose();
      }
    };
    window.addEventListener('keydown', handleKeyDown);
    return () => window.removeEventListener('keydown', handleKeyDown);
  }, [purchaseId, onClose]);

  if (!purchaseId) return null;

  const statusMeta = getQuickPurchaseStatusMeta(detail?.payment_status || 'unpaid');

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-3 sm:p-4"
      role="dialog"
      aria-modal="true"
      aria-label="Detail Pembelian Cepat"
    >
      <div className="bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-4xl max-h-[92vh] flex flex-col overflow-hidden">
        {/* Header */}
        <div className="px-5 py-4 border-b border-slate-200 bg-slate-50/80 flex items-center justify-between gap-3">
          <div className="flex items-center gap-3 min-w-0">
            <div className="w-10 h-10 rounded-xl bg-teal-50 border border-teal-200 flex items-center justify-center shrink-0">
              <FileText className="w-5 h-5 text-[#0D9488]" />
            </div>
            <div className="min-w-0">
              <div className="flex flex-wrap items-center gap-2">
                <h2 className="text-base font-extrabold text-slate-900 truncate tabular-nums">
                  {detail?.receipt_number || 'Detail Pembelian Cepat'}
                </h2>
                {detail && (
                  <span
                    className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border ${statusMeta.badgeClass}`}
                  >
                    {statusMeta.label}
                  </span>
                )}
              </div>
              <p className="text-xs text-slate-500 mt-0.5">
                Rincian dokumen pembelian cepat, pembayaran, utang usaha, dan referensi jurnal.
              </p>
            </div>
          </div>

          <button
            type="button"
            onClick={onClose}
            aria-label="Tutup detail"
            className="p-2 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-200/70 transition-colors cursor-pointer shrink-0"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        {/* Body */}
        <div className="flex-1 overflow-y-auto p-4 sm:p-6 space-y-5 bg-[#F8FAFC]">
          {loading && (
            <div className="py-16 flex flex-col items-center justify-center text-slate-500 gap-3">
              <Loader2 className="w-8 h-8 animate-spin text-[#0D9488]" />
              <p className="text-xs font-semibold">Memuat detail transaksi...</p>
            </div>
          )}

          {!loading && error && (
            <div className="bg-rose-50 border border-rose-200 rounded-2xl p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
              <div className="flex items-start gap-3">
                <AlertCircle className="w-5 h-5 text-rose-600 shrink-0 mt-0.5" />
                <div>
                  <p className="text-sm font-bold text-rose-800">Gagal Memuat Detail</p>
                  <p className="text-xs text-rose-700 mt-0.5">{error}</p>
                </div>
              </div>
              <button
                type="button"
                onClick={() => loadDetail(purchaseId)}
                className="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold transition-colors cursor-pointer shrink-0"
              >
                Coba Lagi
              </button>
            </div>
          )}

          {!loading && !error && detail && (
            <>
              {/* Document Info + Summary */}
              <div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <div className="lg:col-span-2 bg-white rounded-2xl border border-slate-200 p-4 space-y-3">
                  <h3 className="text-xs font-extrabold uppercase tracking-wider text-slate-500 flex items-center gap-1.5">
                    <Receipt className="w-3.5 h-3.5 text-[#0D9488]" />
                    <span>Informasi Dokumen</span>
                  </h3>
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                    <div className="flex items-start gap-2.5">
                      <Calendar className="w-4 h-4 text-slate-400 mt-0.5 shrink-0" />
                      <div>
                        <p className="text-slate-400 font-medium">Tanggal Pembelian</p>
                        <p className="font-bold text-slate-800 mt-0.5">
                          {formatDateId(detail.purchase_date)}
                        </p>
                      </div>
                    </div>
                    <div className="flex items-start gap-2.5">
                      <Truck className="w-4 h-4 text-slate-400 mt-0.5 shrink-0" />
                      <div>
                        <p className="text-slate-400 font-medium">Supplier</p>
                        <p className="font-bold text-slate-800 mt-0.5">
                          {detail.supplier?.name || 'Tanpa Supplier'}
                        </p>
                      </div>
                    </div>
                    <div className="flex items-start gap-2.5">
                      <Building2 className="w-4 h-4 text-slate-400 mt-0.5 shrink-0" />
                      <div>
                        <p className="text-slate-400 font-medium">Cabang</p>
                        <p className="font-bold text-slate-800 mt-0.5">
                          {detail.branch?.name || '-'}
                        </p>
                      </div>
                    </div>
                    <div className="flex items-start gap-2.5">
                      <Package className="w-4 h-4 text-slate-400 mt-0.5 shrink-0" />
                      <div>
                        <p className="text-slate-400 font-medium">Gudang Penerimaan</p>
                        <p className="font-bold text-slate-800 mt-0.5">
                          {detail.warehouse?.name || '-'}{' '}
                          {detail.warehouse?.warehouse_code
                            ? `(${detail.warehouse.warehouse_code})`
                            : ''}
                        </p>
                      </div>
                    </div>
                  </div>
                  {detail.notes && (
                    <div className="pt-2 border-t border-slate-100 text-xs">
                      <p className="text-slate-400 font-medium">Catatan</p>
                      <p className="text-slate-700 mt-0.5 whitespace-pre-line">{detail.notes}</p>
                    </div>
                  )}
                </div>

                {/* Payment Summary */}
                <div className="bg-white rounded-2xl border border-slate-200 p-4 flex flex-col justify-between space-y-3">
                  <h3 className="text-xs font-extrabold uppercase tracking-wider text-slate-500">
                    Ringkasan Pembayaran
                  </h3>
                  <div className="space-y-2.5 text-xs">
                    <div className="flex items-center justify-between">
                      <span className="text-slate-500 font-medium">Total Pembelian</span>
                      <span className="font-extrabold text-slate-900 tabular-nums text-sm">
                        {formatIdr(detail.total_amount)}
                      </span>
                    </div>
                    <div className="flex items-center justify-between">
                      <span className="text-slate-500 font-medium">Total Dibayar</span>
                      <span className="font-bold text-emerald-700 tabular-nums">
                        {formatIdr(detail.paid_amount)}
                      </span>
                    </div>
                    <div className="flex items-center justify-between pt-2 border-t border-slate-100">
                      <span className="text-slate-600 font-bold">Sisa Utang</span>
                      <span
                        className={`font-extrabold tabular-nums text-sm ${
                          detail.remaining_amount > 0 ? 'text-rose-600' : 'text-slate-700'
                        }`}
                      >
                        {formatIdr(detail.remaining_amount)}
                      </span>
                    </div>
                  </div>
                  <div className="pt-2 border-t border-slate-100 flex items-center justify-between text-xs">
                    <span className="text-slate-500 font-medium">Status</span>
                    <span
                      className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border ${statusMeta.badgeClass}`}
                    >
                      {statusMeta.label}
                    </span>
                  </div>
                </div>
              </div>

              {/* Items */}
              <div className="bg-white rounded-2xl border border-slate-200 overflow-hidden">
                <div className="px-4 py-3 border-b border-slate-100 flex items-center justify-between">
                  <h3 className="text-xs font-extrabold uppercase tracking-wider text-slate-500 flex items-center gap-1.5">
                    <Package className="w-3.5 h-3.5 text-[#0D9488]" />
                    <span>Daftar Barang ({detail.items.length})</span>
                  </h3>
                </div>

                {/* Desktop Table */}
                <div className="hidden sm:block overflow-x-auto">
                  <table className="w-full text-left border-collapse">
                    <thead>
                      <tr className="bg-slate-50 border-b border-slate-200 text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                        <th className="py-2.5 px-4">Produk / Varian</th>
                        <th className="py-2.5 px-4">SKU</th>
                        <th className="py-2.5 px-4 text-right">Qty</th>
                        <th className="py-2.5 px-4 text-right">Harga Satuan</th>
                        <th className="py-2.5 px-4 text-right">Subtotal</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100 text-xs">
                      {detail.items.map((item) => (
                        <tr key={item.id} className="hover:bg-slate-50/70">
                          <td className="py-2.5 px-4 font-bold text-slate-800">
                            {item.product_name}
                          </td>
                          <td className="py-2.5 px-4 text-slate-500 font-mono text-[11px]">
                            {item.sku || '-'}
                          </td>
                          <td className="py-2.5 px-4 text-right font-bold text-slate-800 tabular-nums">
                            {Number(item.quantity).toLocaleString('id-ID')}
                          </td>
                          <td className="py-2.5 px-4 text-right text-slate-700 tabular-nums">
                            {formatIdr(item.unit_price)}
                          </td>
                          <td className="py-2.5 px-4 text-right font-extrabold text-slate-900 tabular-nums">
                            {formatIdr(item.total_cost)}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>

                {/* Mobile Cards */}
                <div className="sm:hidden divide-y divide-slate-100">
                  {detail.items.map((item) => (
                    <div key={item.id} className="p-3.5 space-y-1 text-xs">
                      <div className="flex items-start justify-between gap-2">
                        <p className="font-bold text-slate-800">{item.product_name}</p>
                        <p className="font-extrabold text-slate-900 tabular-nums shrink-0">
                          {formatIdr(item.total_cost)}
                        </p>
                      </div>
                      <div className="flex items-center justify-between text-[11px] text-slate-500">
                        <span>SKU: {item.sku || '-'}</span>
                        <span className="tabular-nums">
                          {Number(item.quantity).toLocaleString('id-ID')} × {formatIdr(item.unit_price)}
                        </span>
                      </div>
                    </div>
                  ))}
                </div>
              </div>

              {/* Payment History & Payable */}
              <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
                {/* Payment History */}
                <div className="bg-white rounded-2xl border border-slate-200 p-4 space-y-3">
                  <h3 className="text-xs font-extrabold uppercase tracking-wider text-slate-500 flex items-center gap-1.5">
                    <CreditCard className="w-3.5 h-3.5 text-[#0D9488]" />
                    <span>Riwayat Pembayaran ({detail.payments.length})</span>
                  </h3>

                  {detail.payments.length === 0 ? (
                    <div className="py-6 text-center text-xs text-slate-400 border border-dashed border-slate-200 rounded-xl">
                      Belum ada pembayaran tercatat (pembelian tempo penuh).
                    </div>
                  ) : (
                    <div className="space-y-2.5">
                      {detail.payments.map((pay) => (
                        <div
                          key={pay.id}
                          className="p-3 rounded-xl border border-slate-100 bg-slate-50/70 flex items-start justify-between gap-3 text-xs"
                        >
                          <div className="min-w-0 space-y-1">
                            <div className="flex flex-wrap items-center gap-1.5">
                              <span className="font-bold text-slate-800 tabular-nums">
                                {pay.transaction_number}
                              </span>
                              <span
                                className={`px-2 py-0.5 rounded-full text-[10px] font-bold ${
                                  pay.source_type === 'quick_purchase'
                                    ? 'bg-teal-50 text-teal-700 border border-teal-200'
                                    : 'bg-indigo-50 text-indigo-700 border border-indigo-200'
                                }`}
                              >
                                {pay.source_type === 'quick_purchase'
                                  ? 'Pembayaran Awal'
                                  : 'Pelunasan Utang'}
                              </span>
                            </div>
                            <p className="text-[11px] text-slate-500">
                              {formatDateId(pay.transaction_date)}
                              {pay.account_name ? ` • ${pay.account_name}` : ''}
                            </p>
                            {pay.notes && (
                              <p className="text-[11px] text-slate-500 italic">{pay.notes}</p>
                            )}
                          </div>
                          <span className="font-extrabold text-emerald-700 tabular-nums shrink-0">
                            {formatIdr(pay.amount)}
                          </span>
                        </div>
                      ))}
                    </div>
                  )}
                </div>

                {/* Payable + Journal References */}
                <div className="space-y-4">
                  {/* Payable Info */}
                  <div className="bg-white rounded-2xl border border-slate-200 p-4 space-y-3">
                    <h3 className="text-xs font-extrabold uppercase tracking-wider text-slate-500 flex items-center gap-1.5">
                      <Clock className="w-3.5 h-3.5 text-[#0D9488]" />
                      <span>Informasi Utang Usaha</span>
                    </h3>
                    {detail.payable ? (
                      <div className="space-y-2 text-xs">
                        <div className="flex items-center justify-between">
                          <span className="text-slate-500">No. Utang</span>
                          <span className="font-bold text-slate-800 tabular-nums">
                            {detail.payable.payable_number}
                          </span>
                        </div>
                        <div className="flex items-center justify-between">
                          <span className="text-slate-500">Jatuh Tempo</span>
                          <span className="font-semibold text-slate-700">
                            {formatDateId(detail.payable.due_date)}
                          </span>
                        </div>
                        <div className="flex items-center justify-between">
                          <span className="text-slate-500">Nilai Awal Utang</span>
                          <span className="font-bold text-slate-800 tabular-nums">
                            {formatIdr(detail.payable.original_amount)}
                          </span>
                        </div>
                        <div className="flex items-center justify-between">
                          <span className="text-slate-500">Sudah Dilunasi</span>
                          <span className="font-bold text-emerald-700 tabular-nums">
                            {formatIdr(detail.payable.paid_amount)}
                          </span>
                        </div>
                        <div className="flex items-center justify-between pt-2 border-t border-slate-100">
                          <span className="font-bold text-slate-700">Sisa Utang</span>
                          <span className="font-extrabold text-rose-600 tabular-nums">
                            {formatIdr(detail.payable.remaining_amount)}
                          </span>
                        </div>
                      </div>
                    ) : (
                      <div className="py-4 text-center text-xs text-slate-500 border border-dashed border-slate-200 rounded-xl flex items-center justify-center gap-1.5">
                        <CheckCircle2 className="w-4 h-4 text-emerald-600" />
                        <span>Tidak ada utang usaha (pembelian lunas saat transaksi).</span>
                      </div>
                    )}
                  </div>

                  {/* Journal References */}
                  <div className="bg-white rounded-2xl border border-slate-200 p-4 space-y-3">
                    <h3 className="text-xs font-extrabold uppercase tracking-wider text-slate-500 flex items-center gap-1.5">
                      <BookOpen className="w-3.5 h-3.5 text-[#0D9488]" />
                      <span>Referensi Jurnal ({detail.journals.length})</span>
                    </h3>
                    {detail.journals.length === 0 ? (
                      <p className="text-xs text-slate-400">Belum ada referensi jurnal.</p>
                    ) : (
                      <div className="space-y-2">
                        {detail.journals.map((j) => (
                          <div
                            key={j.id}
                            className="p-2.5 rounded-xl border border-slate-100 bg-slate-50/70 flex items-start justify-between gap-2 text-xs"
                          >
                            <div className="min-w-0">
                              <p className="font-bold text-slate-800 tabular-nums">
                                {j.entry_number}
                              </p>
                              <p className="text-[11px] text-slate-500 truncate">
                                {j.description || j.source_type}
                              </p>
                            </div>
                            <div className="text-right shrink-0">
                              <p className="text-[11px] text-slate-500">
                                {formatDateId(j.entry_date)}
                              </p>
                              <span className="inline-block mt-0.5 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 uppercase">
                                {j.status}
                              </span>
                            </div>
                          </div>
                        ))}
                      </div>
                    )}
                  </div>
                </div>
              </div>
            </>
          )}
        </div>

        {/* Footer */}
        <div className="px-5 py-3 border-t border-slate-200 bg-white flex justify-end">
          <button
            type="button"
            onClick={onClose}
            className="min-h-[44px] px-5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition-colors cursor-pointer"
          >
            Tutup
          </button>
        </div>
      </div>
    </div>
  );
};
