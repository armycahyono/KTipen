import React, { useEffect, useState } from 'react';
import { X, Plus, Loader2, AlertCircle } from 'lucide-react';
import { apiClient } from '../../services/api/apiClient';
import {
  FormattedNumberInput,
  OptionalFormattedNumberInput,
} from '../../components/common/FormattedNumberInput';

export interface CreatedQuickProductOption {
  product_variant_id: number;
  product_id: number;
  product_name: string;
  variant_name?: string;
  sku?: string;
  unit_symbol: string;
  cost_price?: number | null;
  price: number;
}

interface QuickCreateProductModalProps {
  isOpen: boolean;
  initialName?: string;
  onClose: () => void;
  onCreated: (created: CreatedQuickProductOption) => void;
}

export const QuickCreateProductModal: React.FC<QuickCreateProductModalProps> = ({
  isOpen,
  initialName = '',
  onClose,
  onCreated,
}) => {
  const [name, setName] = useState('');
  const [sellingPrice, setSellingPrice] = useState<number>(10000);
  const [costPrice, setCostPrice] = useState<number | null>(null);
  const [categoryId, setCategoryId] = useState<string>('');
  const [unitId, setUnitId] = useState<string>('');
  const [sku, setSku] = useState('');
  const [barcode, setBarcode] = useState('');
  const [categories, setCategories] = useState<Array<{ id: number; name: string }>>([]);
  const [units, setUnits] = useState<Array<{ id: number; unit_symbol: string; unit_name: string }>>([]);
  const [isSaving, setIsSaving] = useState(false);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);

  useEffect(() => {
    if (!isOpen) return;
    setName(initialName);
    setSellingPrice(10000);
    setCostPrice(null);
    setSku('');
    setBarcode('');
    setErrorMsg(null);

    apiClient
      .get('/catalog/form-options')
      .then((res: any) => {
        const opts = res?.data?.data ?? res?.data ?? {};
        const cats = Array.isArray(opts.categories) ? opts.categories : [];
        const unitList = Array.isArray(opts.units) ? opts.units : [];
        setCategories(cats);
        setUnits(unitList);
        if (cats.length > 0) setCategoryId(String(cats[0].id));
        if (unitList.length > 0) setUnitId(String(unitList[0].id));
      })
      .catch(() => {});
  }, [isOpen, initialName]);

  if (!isOpen) return null;

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!name.trim()) {
      setErrorMsg('Nama produk wajib diisi.');
      return;
    }
    setIsSaving(true);
    setErrorMsg(null);
    try {
      const res: any = await apiClient.post('/catalog/products', {
        product_name: name.trim(),
        selling_price: sellingPrice,
        cost_price: costPrice ?? 0,
        initial_stock: 0,
        ...(categoryId ? { product_category_id: Number(categoryId) } : {}),
        ...(unitId ? { base_unit_id: Number(unitId) } : {}),
        ...(sku.trim() ? { sku: sku.trim() } : {}),
        ...(barcode.trim() ? { barcode: barcode.trim() } : {}),
      });

      const payload = res?.data?.data ?? res?.data ?? {};
      const prod = payload.product ?? {};
      const variant = payload.variant ?? {};
      const matchedUnit = units.find((u) => String(u.id) === unitId);

      onCreated({
        product_variant_id: Number(variant.id),
        product_id: Number(prod.id),
        product_name: String(prod.product_name || name.trim()),
        variant_name: variant.variant_name || undefined,
        sku: variant.sku || sku.trim() || undefined,
        unit_symbol: matchedUnit?.unit_symbol || 'PCS',
        cost_price: costPrice ?? (payload.cost_price != null ? Number(payload.cost_price) : null),
        price: Number(payload.selling_price ?? sellingPrice),
      });
      onClose();
    } catch (err: any) {
      setErrorMsg(
        err?.response?.data?.message ||
          err?.message ||
          'Gagal menambahkan produk baru ke master katalog.'
      );
    } finally {
      setIsSaving(false);
    }
  };

  return (
    <div className="fixed inset-0 z-[70] bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
      <div className="bg-white rounded-3xl shadow-2xl w-full max-w-md overflow-hidden border border-slate-200 animate-scale-in">
        <div className="bg-gradient-to-r from-[#115E59] to-[#0D9488] p-4 sm:p-5 text-white flex items-center justify-between">
          <div>
            <h3 className="text-sm sm:text-base font-black flex items-center gap-2">
              <Plus className="w-4 h-4" />
              <span>Tambah Master Produk Baru</span>
            </h3>
            <p className="text-[11px] text-teal-100 mt-0.5">
              Langsung ditambahkan ke daftar pengadaan (stok awal = 0).
            </p>
          </div>
          <button
            type="button"
            onClick={onClose}
            className="p-1.5 rounded-full hover:bg-white/20 text-white cursor-pointer"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        <form onSubmit={handleSubmit} className="p-5 space-y-3.5 text-xs">
          {errorMsg && (
            <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 font-semibold flex items-start gap-2">
              <AlertCircle className="w-4 h-4 shrink-0 mt-0.5" />
              <span>{errorMsg}</span>
            </div>
          )}

          <div>
            <label className="block font-bold text-slate-700 mb-1">Nama Produk *</label>
            <input
              type="text"
              required
              autoFocus
              value={name}
              onChange={(e) => setName(e.target.value)}
              placeholder="Contoh: Minyak Goreng 1L"
              className="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-900 focus:outline-none focus:ring-2 focus:ring-[#0D9488]"
            />
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label className="block font-bold text-slate-700 mb-1">Harga Jual (Rp) *</label>
              <FormattedNumberInput
                min={0}
                required
                value={sellingPrice}
                onChange={(val) => setSellingPrice(val)}
                className="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl font-black text-[#0D9488] tabular-nums focus:outline-none focus:ring-2 focus:ring-[#0D9488]"
              />
            </div>
            <div>
              <label className="block font-bold text-slate-700 mb-1">Harga Beli Estimasi (Rp)</label>
              <OptionalFormattedNumberInput
                min={0}
                value={costPrice}
                onChange={(val) => setCostPrice(val)}
                placeholder="Mis. 14.000"
                className="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 tabular-nums focus:outline-none focus:ring-2 focus:ring-[#0D9488]"
              />
            </div>
          </div>

          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block font-bold text-slate-700 mb-1">Kategori</label>
              <select
                value={categoryId}
                onChange={(e) => setCategoryId(e.target.value)}
                className="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800"
              >
                {categories.map((c) => (
                  <option key={c.id} value={c.id}>
                    {c.name}
                  </option>
                ))}
              </select>
            </div>
            <div>
              <label className="block font-bold text-slate-700 mb-1">Satuan Dasar</label>
              <select
                value={unitId}
                onChange={(e) => setUnitId(e.target.value)}
                className="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800"
              >
                {units.map((u) => (
                  <option key={u.id} value={u.id}>
                    {u.unit_symbol} - {u.unit_name}
                  </option>
                ))}
              </select>
            </div>
          </div>

          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block font-bold text-slate-700 mb-1">SKU (Opsional)</label>
              <input
                type="text"
                value={sku}
                onChange={(e) => setSku(e.target.value)}
                placeholder="Otomatis jika kosong"
                className="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl font-mono text-slate-900"
              />
            </div>
            <div>
              <label className="block font-bold text-slate-700 mb-1">Barcode (Opsional)</label>
              <input
                type="text"
                value={barcode}
                onChange={(e) => setBarcode(e.target.value)}
                placeholder="Scan / isi barcode"
                className="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl font-mono text-slate-900"
              />
            </div>
          </div>

          <div className="flex justify-end gap-2 pt-2">
            <button
              type="button"
              onClick={onClose}
              className="px-4 py-2 rounded-xl text-slate-600 hover:bg-slate-100 font-bold cursor-pointer"
            >
              Batal
            </button>
            <button
              type="submit"
              disabled={isSaving}
              className="px-4 py-2 rounded-xl bg-[#0D9488] hover:bg-[#0F766E] text-white font-bold inline-flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
            >
              {isSaving && <Loader2 className="w-3.5 h-3.5 animate-spin" />}
              <span>{isSaving ? 'Menyimpan...' : 'Simpan & Tambahkan'}</span>
            </button>
          </div>
        </form>
      </div>
    </div>
  );
};
