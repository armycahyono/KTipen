import React, { useEffect, useMemo, useState } from 'react';
import { PackagePlus, X, Search, Loader2, Info } from 'lucide-react';
import { inventoryService } from '../../services/api/inventoryService';
import {
  FormattedNumberInput,
  OptionalFormattedNumberInput,
} from '../../components/common/FormattedNumberInput';

export interface QuickStockProductOption {
  product_variant_id: number;
  product_name: string;
  sku?: string;
  stock_available?: number;
  unit_symbol?: string;
  cost_price?: number | null;
}

interface QuickAddStockModalProps {
  isOpen: boolean;
  onClose: () => void;
  onSuccess: (message: string) => void;
  products: QuickStockProductOption[];
  initialVariantId?: number | null;
  warehouseId?: number | null;
  branchId?: number | null;
}

export const QuickAddStockModal: React.FC<QuickAddStockModalProps> = ({
  isOpen,
  onClose,
  onSuccess,
  products,
  initialVariantId,
  warehouseId,
  branchId,
}) => {
  const [searchQuery, setSearchQuery] = useState('');
  const [selectedVariantId, setSelectedVariantId] = useState<number>(0);
  const [quantity, setQuantity] = useState<number>(1);
  const [unitCost, setUnitCost] = useState<number | null>(null);
  const [notes, setNotes] = useState('');
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);

  useEffect(() => {
    if (!isOpen) return;
    setSearchQuery('');
    setQuantity(1);
    setUnitCost(null);
    setNotes('');
    setErrorMsg(null);
    if (initialVariantId && products.some((p) => p.product_variant_id === initialVariantId)) {
      setSelectedVariantId(initialVariantId);
    } else if (products.length > 0) {
      setSelectedVariantId(products[0].product_variant_id);
    } else {
      setSelectedVariantId(0);
    }
  }, [isOpen, initialVariantId, products]);

  const filteredProducts = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    if (!q) return products;
    return products.filter(
      (p) =>
        (p.product_name || '').toLowerCase().includes(q) ||
        (p.sku || '').toLowerCase().includes(q)
    );
  }, [products, searchQuery]);

  const selectedProduct = useMemo(
    () => products.find((p) => p.product_variant_id === selectedVariantId) || null,
    [products, selectedVariantId]
  );

  if (!isOpen) return null;

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!selectedVariantId || quantity <= 0) {
      setErrorMsg('Pilih barang dan masukkan jumlah tambahan minimal 1.');
      return;
    }

    setIsSubmitting(true);
    setErrorMsg(null);

    try {
      const payload: Parameters<typeof inventoryService.adjustStock>[0] = {
        product_variant_id: selectedVariantId,
        direction: 'in',
        quantity,
        adjustment_type: 'increase',
        notes: notes.trim() || 'Tambah stok langsung',
        transaction_type: 'direct_restock',
      };

      if (warehouseId && warehouseId > 0) {
        payload.warehouse_id = warehouseId;
      } else if (branchId && branchId > 0) {
        payload.branch_id = branchId;
      }

      if (unitCost !== null && unitCost > 0) {
        payload.unit_cost = unitCost;
      }

      await inventoryService.adjustStock(payload);

      const itemName = selectedProduct?.product_name || 'Barang';
      const unitLabel = selectedProduct?.unit_symbol || 'unit';
      onSuccess(
        `Stok "${itemName}" berhasil ditambah +${quantity.toLocaleString('id-ID')} ${unitLabel}.`
      );
      onClose();
    } catch (err: any) {
      setErrorMsg(
        err?.response?.data?.detail ||
          err?.response?.data?.message ||
          err?.message ||
          'Gagal menambah stok barang.'
      );
    } finally {
      setIsSubmitting(false);
    }
  };

  return (
    <div
      onClick={() => !isSubmitting && onClose()}
      className="fixed inset-0 z-50 flex items-start sm:items-center justify-center bg-slate-900/60 backdrop-blur-xs p-3 sm:p-4 overflow-y-auto animate-fade-in"
    >
      <div
        onClick={(e) => e.stopPropagation()}
        className="bg-white rounded-3xl shadow-2xl w-full max-w-md overflow-hidden border border-slate-100 my-2 sm:my-6"
      >
        <div className="bg-gradient-to-r from-[#115E59] to-[#0D9488] px-6 py-4 text-white flex items-center justify-between">
          <div className="flex items-center gap-2.5">
            <div className="w-9 h-9 rounded-xl bg-white/15 flex items-center justify-center shrink-0">
              <PackagePlus className="w-5 h-5 text-white" />
            </div>
            <div>
              <h3 className="text-base font-black">Tambah Stok</h3>
              <p className="text-[11px] text-teal-100">
                Catat barang masuk langsung tanpa dokumen pembelian
              </p>
            </div>
          </div>
          <button
            type="button"
            disabled={isSubmitting}
            onClick={onClose}
            aria-label="Tutup modal tambah stok"
            className="p-1.5 rounded-full hover:bg-white/20 text-white/80 hover:text-white cursor-pointer"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        <form onSubmit={handleSubmit} className="p-6 space-y-4 text-xs">
          {errorMsg && (
            <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 font-semibold">
              {errorMsg}
            </div>
          )}

          <div>
            <label className="block font-bold text-slate-700 mb-1">
              Pilih Barang <span className="text-rose-500">*</span>
            </label>
            <div className="relative mb-2">
              <Search className="w-3.5 h-3.5 text-slate-400 absolute left-3 top-2.5 pointer-events-none" />
              <input
                type="text"
                value={searchQuery}
                onChange={(e) => setSearchQuery(e.target.value)}
                placeholder="Cari nama barang..."
                className="w-full pl-8 pr-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-[#0D9488] outline-none"
              />
            </div>
            <select
              required
              value={selectedVariantId}
              onChange={(e) => setSelectedVariantId(Number(e.target.value))}
              className="w-full px-3 py-2.5 border border-slate-300 rounded-xl bg-white font-bold text-slate-800 focus:ring-2 focus:ring-[#0D9488] outline-none"
            >
              {filteredProducts.length === 0 ? (
                <option value={0}>Barang tidak ditemukan</option>
              ) : (
                filteredProducts.map((p) => (
                  <option key={p.product_variant_id} value={p.product_variant_id}>
                    {p.product_name} — Sisa Stok:{' '}
                    {Number(p.stock_available ?? 0).toLocaleString('id-ID')}{' '}
                    {p.unit_symbol || 'PCS'}
                  </option>
                ))
              )}
            </select>
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label className="block font-bold text-slate-700 mb-1">
                Jumlah Tambahan <span className="text-rose-500">*</span>
              </label>
              <FormattedNumberInput
                required
                min={1}
                value={quantity}
                onChange={(val) => setQuantity(val)}
                className="w-full px-3 py-2.5 border border-slate-300 rounded-xl font-black text-slate-900 focus:ring-2 focus:ring-[#0D9488] outline-none"
              />
            </div>

            <div>
              <label className="block font-bold text-slate-700 mb-1">
                Harga Modal per Unit (Opsional)
              </label>
              <OptionalFormattedNumberInput
                min={0}
                value={unitCost}
                onChange={(val) => setUnitCost(val)}
                placeholder="Kosongkan jika sama"
                className="w-full px-3 py-2.5 border border-slate-300 rounded-xl font-bold text-slate-900 focus:ring-2 focus:ring-[#0D9488] outline-none"
              />
            </div>
          </div>

          <div className="p-3 rounded-xl bg-slate-50 border border-slate-200 text-[11px] text-slate-600 flex items-start gap-2">
            <Info className="w-4 h-4 text-[#0D9488] shrink-0 mt-0.5" />
            <div className="space-y-0.5">
              <p>
                Jika harga modal diisi, sistem memperbarui rata-rata harga pokok secara otomatis.
                Jika dikosongkan, harga pokok sebelumnya tetap terjaga.
              </p>
              {selectedProduct && (
                <p className="font-bold text-slate-800 tabular-nums pt-0.5">
                  Perkiraan stok setelah ditambah:{' '}
                  {(Number(selectedProduct.stock_available ?? 0) + quantity).toLocaleString('id-ID')}{' '}
                  {selectedProduct.unit_symbol || 'PCS'}
                </p>
              )}
            </div>
          </div>

          <div>
            <label className="block font-bold text-slate-700 mb-1">Catatan (Opsional)</label>
            <input
              type="text"
              value={notes}
              onChange={(e) => setNotes(e.target.value)}
              placeholder="Contoh: Belanja di grosir pagi"
              className="w-full px-3 py-2.5 border border-slate-300 rounded-xl focus:ring-2 focus:ring-[#0D9488] outline-none"
            />
          </div>

          <div className="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
            <button
              type="button"
              disabled={isSubmitting}
              onClick={onClose}
              className="px-4 py-2.5 border border-slate-200 text-slate-600 rounded-xl font-bold hover:bg-slate-50 cursor-pointer"
            >
              Batal
            </button>
            <button
              type="submit"
              disabled={isSubmitting || products.length === 0 || !selectedVariantId}
              className="px-5 py-2.5 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl font-extrabold shadow-md shadow-teal-900/20 flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
            >
              {isSubmitting && <Loader2 className="w-3.5 h-3.5 animate-spin" />}
              <span>{isSubmitting ? 'Menyimpan...' : 'Simpan Tambah Stok'}</span>
            </button>
          </div>
        </form>
      </div>
    </div>
  );
};
