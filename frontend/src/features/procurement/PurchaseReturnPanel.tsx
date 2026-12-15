import React, { useEffect, useState } from 'react';
import { RotateCcw, Plus, CheckCircle2, XCircle, Loader2, CreditCard, PackageMinus } from 'lucide-react';
import { procurementService } from '../../services/api/procurementService';
import { apiClient } from '../../services/api/apiClient';

interface PurchaseReturnPanelProps {
  suppliers: Array<{ id: number; name: string }>;
  goodsReceipts: Array<{ id: number; receipt_number: string; supplier_id: number; warehouse_id?: number; items?: any[] }>;
}

export const PurchaseReturnPanel: React.FC<PurchaseReturnPanelProps> = ({ suppliers, goodsReceipts }) => {
  const [returns, setReturns] = useState<any[]>([]);
  const [creditNotes, setCreditNotes] = useState<any[]>([]);
  const [openPayables, setOpenPayables] = useState<any[]>([]);
  const [redeemTargetCn, setRedeemTargetCn] = useState<any | null>(null);
  const [redeemPayableId, setRedeemPayableId] = useState('');
  const [redeemAmount, setRedeemAmount] = useState('');
  const [products, setProducts] = useState<any[]>([]);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);
  const [successMsg, setSuccessMsg] = useState<string | null>(null);

  // Form state
  const [supplierId, setSupplierId] = useState('');
  const [goodsReceiptId, setGoodsReceiptId] = useState('');
  const [productId, setProductId] = useState('');
  const [quantity, setQuantity] = useState('1');
  const [unitCost, setUnitCost] = useState('0');
  const [reason, setReason] = useState('Barang rusak / cacat produksi');

  const loadData = async () => {
    setLoading(true);
    setErrorMsg(null);
    try {
      const [retList, cnList, prodRes, payList] = await Promise.all([
        procurementService.getPurchaseReturns(),
        procurementService.getSupplierCreditNotes(),
        apiClient.get('/catalog/products', { params: { per_page: 200 } }),
        procurementService.getOpenPayables().catch(() => []),
      ]);
      setReturns(retList);
      setCreditNotes(cnList);
      setOpenPayables(payList);
      const rawProds = (prodRes as any).data?.data || (prodRes as any).data || [];
      setProducts(Array.isArray(rawProds) ? rawProds : []);
    } catch (err: any) {
      setErrorMsg(err?.response?.data?.detail || err?.message || 'Gagal memuat data retur pembelian.');
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadData();
  }, []);

  const handleCreateReturn = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!supplierId || !productId || Number(quantity) <= 0) {
      setErrorMsg('Pilih pemasok, produk, dan jumlah retur yang valid.');
      return;
    }
    setSaving(true);
    setErrorMsg(null);
    setSuccessMsg(null);
    try {
      const selectedGr = goodsReceipts.find((g) => String(g.id) === goodsReceiptId);
      await procurementService.createPurchaseReturn({
        supplier_id: Number(supplierId),
        goods_receipt_id: goodsReceiptId ? Number(goodsReceiptId) : null,
        warehouse_id: selectedGr?.warehouse_id || null,
        reason: reason.trim(),
        items: [
          {
            product_id: Number(productId),
            quantity: Number(quantity),
            unit_cost: Number(unitCost) > 0 ? Number(unitCost) : undefined,
          },
        ],
      });
      setSuccessMsg('Draft retur pembelian berhasil dibuat.');
      setQuantity('1');
      await loadData();
    } catch (err: any) {
      setErrorMsg(err?.response?.data?.detail || err?.message || 'Gagal membuat retur pembelian.');
    } finally {
      setSaving(false);
    }
  };

  const handleAction = async (id: number, action: 'approve' | 'complete' | 'cancel') => {
    setSaving(true);
    setErrorMsg(null);
    setSuccessMsg(null);
    try {
      if (action === 'approve') {
        await procurementService.approvePurchaseReturn(id);
        setSuccessMsg('Retur disetujui.');
      } else if (action === 'complete') {
        await procurementService.completePurchaseReturn(id);
        setSuccessMsg('Retur diselesaikan: stok, hutang usaha, dan jurnal GL telah diperbarui.');
      } else {
        await procurementService.cancelPurchaseReturn(id, 'Dibatalkan oleh pengguna');
        setSuccessMsg('Retur dibatalkan.');
      }
      await loadData();
    } catch (err: any) {
      setErrorMsg(err?.response?.data?.detail || err?.message || `Gagal memproses retur (${action}).`);
    } finally {
      setSaving(false);
    }
  };

  if (loading) {
    return (
      <div className="flex items-center justify-center py-16 text-slate-500 gap-2">
        <Loader2 size={18} className="animate-spin text-teal-600" />
        <span className="text-sm">Memuat data retur pembelian...</span>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      {errorMsg && (
        <div className="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm">{errorMsg}</div>
      )}
      {successMsg && (
        <div className="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm">
          {successMsg}
        </div>
      )}

      {/* Form Buat Retur */}
      <div className="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
        <div className="flex items-center gap-2.5">
          <div className="w-9 h-9 rounded-xl bg-teal-50 text-teal-600 flex items-center justify-center">
            <PackageMinus size={18} />
          </div>
          <div>
            <h3 className="text-sm font-bold text-slate-900">Buat Retur Pembelian ke Pemasok</h3>
            <p className="text-xs text-slate-500">
              Terintegrasi dengan Goods Receipt, Moving Average Cost, Accounts Payable & Supplier Credit Note
            </p>
          </div>
        </div>

        <form onSubmit={handleCreateReturn} className="grid grid-cols-1 md:grid-cols-6 gap-3">
          <select
            value={supplierId}
            onChange={(e) => setSupplierId(e.target.value)}
            required
            className="px-3 py-2 text-sm border border-slate-200 rounded-xl bg-white"
          >
            <option value="">-- Pemasok --</option>
            {suppliers.map((s) => (
              <option key={s.id} value={s.id}>
                {s.name}
              </option>
            ))}
          </select>

          <select
            value={goodsReceiptId}
            onChange={(e) => setGoodsReceiptId(e.target.value)}
            className="px-3 py-2 text-sm border border-slate-200 rounded-xl bg-white"
          >
            <option value="">-- GRN (Opsional) --</option>
            {goodsReceipts
              .filter((g) => !supplierId || String(g.supplier_id) === supplierId)
              .map((g) => (
                <option key={g.id} value={g.id}>
                  {g.receipt_number}
                </option>
              ))}
          </select>

          <select
            value={productId}
            onChange={(e) => setProductId(e.target.value)}
            required
            className="px-3 py-2 text-sm border border-slate-200 rounded-xl bg-white"
          >
            <option value="">-- Produk --</option>
            {products.map((p: any) => (
              <option key={p.id} value={p.id}>
                {p.name}
              </option>
            ))}
          </select>

          <input
            type="number"
            min="0.01"
            step="0.01"
            required
            value={quantity}
            onChange={(e) => setQuantity(e.target.value)}
            placeholder="Qty Retur"
            className="px-3 py-2 text-sm border border-slate-200 rounded-xl tabular-nums"
          />

          <input
            type="number"
            min="0"
            value={unitCost}
            onChange={(e) => setUnitCost(e.target.value)}
            placeholder="Harga Modal (opsional)"
            className="px-3 py-2 text-sm border border-slate-200 rounded-xl tabular-nums"
          />

          <button
            type="submit"
            disabled={saving}
            className="px-4 py-2 rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-sm font-semibold flex items-center justify-center gap-1.5"
          >
            <Plus size={15} /> Buat Draft
          </button>

          <input
            type="text"
            required
            value={reason}
            onChange={(e) => setReason(e.target.value)}
            placeholder="Alasan retur pembelian"
            className="md:col-span-6 px-3 py-2 text-sm border border-slate-200 rounded-xl"
          />
        </form>
      </div>

      {/* Daftar Retur Pembelian */}
      <div className="bg-white rounded-2xl border border-slate-200 overflow-hidden">
        <div className="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between">
          <h4 className="text-sm font-bold text-slate-800 flex items-center gap-2">
            <RotateCcw size={16} className="text-teal-600" /> Daftar Retur Pembelian
          </h4>
        </div>
        <div className="overflow-x-auto">
          <table className="w-full text-sm text-left">
            <thead className="bg-slate-50 border-b border-slate-200 text-xs text-slate-600">
              <tr>
                <th className="px-4 py-3 font-semibold">No. Retur</th>
                <th className="px-4 py-3 font-semibold">Pemasok</th>
                <th className="px-4 py-3 font-semibold">Tanggal</th>
                <th className="px-4 py-3 font-semibold text-right">Total Nilai</th>
                <th className="px-4 py-3 font-semibold">Status</th>
                <th className="px-4 py-3 font-semibold text-right">Aksi</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {returns.length === 0 ? (
                <tr>
                  <td colSpan={6} className="px-4 py-8 text-center text-xs text-slate-400">
                    Belum ada dokumen retur pembelian.
                  </td>
                </tr>
              ) : (
                returns.map((ret) => (
                  <tr key={ret.id} className="hover:bg-slate-50/70">
                    <td className="px-4 py-3 font-mono text-xs font-semibold text-slate-800">{ret.return_number}</td>
                    <td className="px-4 py-3 text-slate-700">{ret.supplier?.name || `#${ret.supplier_id}`}</td>
                    <td className="px-4 py-3 text-xs text-slate-500">{ret.return_date}</td>
                    <td className="px-4 py-3 text-right font-semibold tabular-nums">
                      Rp {Number(ret.total_amount || 0).toLocaleString('id-ID')}
                    </td>
                    <td className="px-4 py-3">
                      <span className="px-2.5 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-700 capitalize">
                        {ret.status}
                      </span>
                    </td>
                    <td className="px-4 py-3 text-right space-x-1.5">
                      {ret.status === 'draft' && (
                        <>
                          <button
                            type="button"
                            disabled={saving}
                            onClick={() => handleAction(ret.id, 'approve')}
                            className="px-2.5 py-1 rounded-lg bg-teal-50 text-teal-700 hover:bg-teal-100 text-xs font-semibold"
                          >
                            Setujui
                          </button>
                          <button
                            type="button"
                            disabled={saving}
                            onClick={() => handleAction(ret.id, 'cancel')}
                            className="px-2.5 py-1 rounded-lg bg-rose-50 text-rose-700 hover:bg-rose-100 text-xs font-semibold"
                          >
                            Batal
                          </button>
                        </>
                      )}
                      {ret.status === 'approved' && (
                        <>
                          <button
                            type="button"
                            disabled={saving}
                            onClick={() => handleAction(ret.id, 'complete')}
                            className="px-2.5 py-1 rounded-lg bg-emerald-600 text-white hover:bg-emerald-700 text-xs font-semibold inline-flex items-center gap-1"
                          >
                            <CheckCircle2 size={12} /> Selesaikan
                          </button>
                          <button
                            type="button"
                            disabled={saving}
                            onClick={() => handleAction(ret.id, 'cancel')}
                            className="px-2.5 py-1 rounded-lg bg-rose-50 text-rose-700 hover:bg-rose-100 text-xs font-semibold inline-flex items-center gap-1"
                          >
                            <XCircle size={12} /> Batal
                          </button>
                        </>
                      )}
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      </div>

      {/* Supplier Credit Notes */}
      {creditNotes.length > 0 && (
        <div className="bg-white rounded-2xl border border-slate-200 overflow-hidden">
          <div className="px-5 py-3.5 border-b border-slate-100 flex items-center gap-2">
            <CreditCard size={16} className="text-teal-600" />
            <h4 className="text-sm font-bold text-slate-800">Nota Kredit Pemasok (Supplier Credit Notes)</h4>
          </div>
          <div className="divide-y divide-slate-100">
            {creditNotes.map((cn) => (
              <div key={cn.id} className="px-5 py-3 space-y-2 text-sm">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <div>
                    <span className="font-mono text-xs font-semibold text-slate-800">{cn.credit_note_number}</span>
                    <span className="text-xs text-slate-500 ml-2">{cn.supplier?.name || ''}</span>
                    <span className="text-[11px] px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 ml-2 capitalize">
                      {cn.status}
                    </span>
                  </div>
                  <div className="flex items-center gap-3 tabular-nums text-right">
                    <div>
                      <span className="font-bold text-teal-700">
                        Sisa: Rp {Number(cn.remaining_amount || 0).toLocaleString('id-ID')}
                      </span>
                      <span className="text-xs text-slate-400 ml-2">
                        / Rp {Number(cn.amount || 0).toLocaleString('id-ID')}
                      </span>
                    </div>
                    {Number(cn.remaining_amount || 0) > 0 && ['active', 'partially_applied'].includes(cn.status) && (
                      <button
                        type="button"
                        onClick={() => {
                          setRedeemTargetCn(redeemTargetCn?.id === cn.id ? null : cn);
                          setRedeemPayableId('');
                          setRedeemAmount(String(Number(cn.remaining_amount || 0)));
                        }}
                        className="px-3 py-1 rounded-lg bg-teal-600 hover:bg-teal-700 text-white text-xs font-semibold"
                      >
                        Gunakan ke Tagihan
                      </button>
                    )}
                  </div>
                </div>
                {redeemTargetCn?.id === cn.id && (
                  <div className="p-3 rounded-xl bg-teal-50/70 border border-teal-200 flex flex-wrap items-center gap-2">
                    <select
                      value={redeemPayableId}
                      onChange={(e) => setRedeemPayableId(e.target.value)}
                      className="flex-1 min-w-[200px] px-3 py-1.5 text-xs border border-slate-200 rounded-lg bg-white"
                    >
                      <option value="">-- Pilih Hutang / Invoice Pemasok --</option>
                      {openPayables
                        .filter((p) => Number(p.supplier_id) === Number(cn.supplier_id))
                        .map((p) => (
                          <option key={p.id} value={p.id}>
                            {p.payable_number} — Sisa Rp {Number(p.remaining_amount || 0).toLocaleString('id-ID')}
                          </option>
                        ))}
                    </select>
                    <input
                      type="number"
                      min="1"
                      max={Number(cn.remaining_amount || 0)}
                      value={redeemAmount}
                      onChange={(e) => setRedeemAmount(e.target.value)}
                      placeholder="Nominal"
                      className="w-36 px-3 py-1.5 text-xs border border-slate-200 rounded-lg bg-white tabular-nums"
                    />
                    <button
                      type="button"
                      disabled={saving || !redeemPayableId || Number(redeemAmount) <= 0}
                      onClick={async () => {
                        setSaving(true);
                        setErrorMsg(null);
                        setSuccessMsg(null);
                        try {
                          await procurementService.redeemCreditNote(cn.id, {
                            payable_id: Number(redeemPayableId),
                            amount: Number(redeemAmount),
                            idempotency_key: `cn_${cn.id}_${redeemPayableId}_${Date.now()}`,
                          });
                          setRedeemTargetCn(null);
                          setSuccessMsg('Nota kredit berhasil digunakan untuk mengurangi tagihan hutang.');
                          await loadData();
                        } catch (err: any) {
                          setErrorMsg(err?.response?.data?.message || err?.message || 'Gagal menggunakan nota kredit.');
                        } finally {
                          setSaving(false);
                        }
                      }}
                      className="px-3 py-1.5 rounded-lg bg-teal-700 text-white text-xs font-semibold disabled:opacity-50"
                    >
                      Konfirmasi
                    </button>
                  </div>
                )}
              </div>
            ))}
          </div>
        </div>
      )}
    </div>
  );
};
