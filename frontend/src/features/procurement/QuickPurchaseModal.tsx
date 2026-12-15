import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
  X,
  ShoppingBag,
  Plus,
  Trash2,
  Search,
  CheckCircle2,
  AlertCircle,
  WifiOff,
  Loader2,
  Building2,
  Warehouse,
  CreditCard,
  RotateCcw,
} from 'lucide-react';
import { v4 as uuidv4 } from 'uuid';
import {
  procurementService,
  type QuickPurchaseFormOptions,
  type QuickPurchaseResult,
} from '../../services/api/procurementService';
import { isNetworkRequestError } from '../../services/api/apiClient';
import { FormattedNumberInput } from '../../components/common/FormattedNumberInput';
import { usePosStore } from '../../stores/usePosStore';
import {
  QuickCreateProductModal,
  type CreatedQuickProductOption,
} from '../catalog/QuickCreateProductModal';

export interface QuickPurchaseProductOption {
  product_variant_id: number;
  product_name: string;
  variant_name?: string;
  sku?: string;
  unit_symbol?: string;
  cost_price?: number | null;
  price?: number | null;
}

interface QuickPurchaseLineItem {
  rowId: string;
  product_variant_id: number;
  product_name: string;
  sku: string;
  unit_symbol: string;
  quantity: number;
  unit_price: number;
  discount_amount: number;
}

interface QuickPurchaseModalProps {
  isOpen: boolean;
  onClose: () => void;
  onSuccess?: (result: QuickPurchaseResult) => void;
  products: QuickPurchaseProductOption[];
  backButtonLabel?: string;
}

export const QuickPurchaseModal: React.FC<QuickPurchaseModalProps> = ({
  isOpen,
  onClose,
  onSuccess,
  products,
  backButtonLabel = 'Kembali ke Daftar',
}) => {
  const { activeBranchId } = usePosStore();

  const [branchId, setBranchId] = useState<number>(activeBranchId || 0);
  const [formOptions, setFormOptions] = useState<QuickPurchaseFormOptions | null>(null);
  const [isLoadingOptions, setIsLoadingOptions] = useState(false);

  // Form fields
  const [purchaseDate, setPurchaseDate] = useState<string>(new Date().toISOString().slice(0, 10));
  const [dueDate, setDueDate] = useState<string>('');
  const [warehouseId, setWarehouseId] = useState<number | ''>('');
  const [supplierId, setSupplierId] = useState<number | ''>('');
  const [notes, setNotes] = useState<string>('');
  const [discountAmount, setDiscountAmount] = useState<number>(0);
  const [additionalCost, setAdditionalCost] = useState<number>(0);
  const [paymentMethod, setPaymentMethod] = useState<'cash' | 'bank' | 'ewallet' | 'credit' | 'partial'>('cash');
  const [financialAccountId, setFinancialAccountId] = useState<number | ''>('');
  const [paidAmount, setPaidAmount] = useState<number>(0);

  // Line items & search
  const [items, setItems] = useState<QuickPurchaseLineItem[]>([]);
  const [productSearch, setProductSearch] = useState('');

  // Submission & Idempotency state
  const clientPurchaseUuidRef = useRef<string>(uuidv4());
  const submitLockRef = useRef(false);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [errorState, setErrorState] = useState<{
    kind: 'validation' | 'forbidden' | 'network' | 'general';
    message: string;
  } | null>(null);
  const [result, setResult] = useState<QuickPurchaseResult | null>(null);

  const loadOptions = useCallback(async (targetBranchId?: number) => {
    setIsLoadingOptions(true);
    try {
      const opts = await procurementService.getQuickPurchaseFormOptions(
        targetBranchId && targetBranchId > 0 ? targetBranchId : undefined
      );
      setFormOptions(opts);
      if (opts.branch_id && opts.branch_id > 0) {
        setBranchId(opts.branch_id);
      }
      if (opts.warehouses.length === 1) {
        setWarehouseId(opts.warehouses[0].id);
      } else {
        setWarehouseId((prev) =>
          prev && opts.warehouses.some((w) => w.id === Number(prev)) ? prev : ''
        );
      }
    } catch (err: any) {
      setErrorState({
        kind: err?.status === 403 ? 'forbidden' : isNetworkRequestError(err) ? 'network' : 'general',
        message: err?.message || 'Gagal memuat opsi gudang, supplier, dan akun pembayaran.',
      });
    } finally {
      setIsLoadingOptions(false);
    }
  }, []);

  const [isQuickCreateProductOpen, setIsQuickCreateProductOpen] = useState(false);
  const [localCreatedProducts, setLocalCreatedProducts] = useState<QuickPurchaseProductOption[]>([]);

  const resetForNewPurchase = useCallback(() => {
    clientPurchaseUuidRef.current = uuidv4();
    submitLockRef.current = false;
    setResult(null);
    setErrorState(null);
    setPurchaseDate(new Date().toISOString().slice(0, 10));
    setDueDate('');
    setSupplierId('');
    setNotes('');
    setDiscountAmount(0);
    setAdditionalCost(0);
    setPaymentMethod('cash');
    setFinancialAccountId('');
    setPaidAmount(0);
    setItems([]);
    setProductSearch('');
    setLocalCreatedProducts([]);
  }, []);

  useEffect(() => {
    if (!isOpen) return;
    resetForNewPurchase();
    const initialBranch = activeBranchId > 0 ? activeBranchId : undefined;
    void loadOptions(initialBranch);
  }, [isOpen, activeBranchId, resetForNewPurchase, loadOptions]);

  // Filter akun keuangan sesuai metode pembayaran
  const filteredAccounts = useMemo(() => {
    const accounts = formOptions?.financial_accounts || [];
    if (paymentMethod === 'cash' || paymentMethod === 'bank' || paymentMethod === 'ewallet') {
      return accounts.filter((a) => a.account_type === paymentMethod);
    }
    if (paymentMethod === 'partial') {
      return accounts.filter((a) => ['cash', 'bank', 'ewallet'].includes(a.account_type));
    }
    return [];
  }, [formOptions, paymentMethod]);

  // Auto-select akun jika hanya ada 1 yang cocok atau reset jika tidak lagi cocok
  useEffect(() => {
    if (paymentMethod === 'credit') {
      setFinancialAccountId('');
      return;
    }
    if (filteredAccounts.length === 1) {
      setFinancialAccountId(filteredAccounts[0].id);
    } else if (
      financialAccountId &&
      !filteredAccounts.some((a) => a.id === Number(financialAccountId))
    ) {
      setFinancialAccountId('');
    }
  }, [paymentMethod, filteredAccounts, financialAccountId]);

  const mergedProducts = useMemo(() => {
    const seen = new Set(products.map((p) => p.product_variant_id));
    const extras = localCreatedProducts.filter((p) => !seen.has(p.product_variant_id));
    return [...extras, ...products];
  }, [products, localCreatedProducts]);

  const filteredProducts = useMemo(() => {
    const q = productSearch.trim().toLowerCase();
    const list = !q
      ? mergedProducts
      : mergedProducts.filter(
          (p) =>
            (p.product_name || '').toLowerCase().includes(q) ||
            (p.variant_name || '').toLowerCase().includes(q) ||
            (p.sku || '').toLowerCase().includes(q)
        );
    return list.slice(0, 12);
  }, [products, productSearch]);

  const itemsSubtotal = useMemo(
    () =>
      items.reduce((sum, item) => {
        const gross = item.quantity * item.unit_price;
        const net = Math.max(0, gross - item.discount_amount);
        return sum + net;
      }, 0),
    [items]
  );

  const estimatedTotal = useMemo(
    () => Math.max(0, itemsSubtotal - discountAmount + additionalCost),
    [itemsSubtotal, discountAmount, additionalCost]
  );

  const effectivePaidPreview = useMemo(() => {
    if (paymentMethod === 'credit') return 0;
    if (paymentMethod === 'partial') return Math.min(estimatedTotal, Math.max(0, paidAmount));
    return estimatedTotal;
  }, [paymentMethod, paidAmount, estimatedTotal]);

  const estimatedRemainingDebt = useMemo(
    () => Math.max(0, estimatedTotal - effectivePaidPreview),
    [estimatedTotal, effectivePaidPreview]
  );

  if (!isOpen) return null;

  const handleAddProduct = (prod: QuickPurchaseProductOption) => {
    setErrorState(null);
    setItems((prev) => {
      const existing = prev.find((i) => i.product_variant_id === prod.product_variant_id);
      if (existing) {
        return prev.map((i) =>
          i.product_variant_id === prod.product_variant_id
            ? { ...i, quantity: i.quantity + 1 }
            : i
        );
      }
      const displayName =
        prod.variant_name && prod.variant_name !== 'Default'
          ? `${prod.product_name} (${prod.variant_name})`
          : prod.product_name;
      return [
        ...prev,
        {
          rowId: `${prod.product_variant_id}-${Date.now()}`,
          product_variant_id: prod.product_variant_id,
          product_name: displayName,
          sku: prod.sku || '-',
          unit_symbol: prod.unit_symbol || 'Pcs',
          quantity: 1,
          unit_price: Number(prod.cost_price || prod.price || 0),
          discount_amount: 0,
        },
      ];
    });
    setProductSearch('');
  };

  const handleUpdateItem = (
    rowId: string,
    field: 'quantity' | 'unit_price' | 'discount_amount',
    value: number
  ) => {
    setItems((prev) =>
      prev.map((item) =>
        item.rowId === rowId ? { ...item, [field]: Math.max(0, value) } : item
      )
    );
  };

  const handleRemoveItem = (rowId: string) => {
    setItems((prev) => prev.filter((item) => item.rowId !== rowId));
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (result || isSubmitting || submitLockRef.current) return;

    // Validasi ringan sebelum kirim
    if (branchId <= 0) {
      setErrorState({ kind: 'validation', message: 'Cabang transaksi belum teridentifikasi.' });
      return;
    }
    if ((formOptions?.warehouses.length || 0) > 1 && !warehouseId) {
      setErrorState({ kind: 'validation', message: 'Pilih gudang penerimaan terlebih dahulu.' });
      return;
    }
    if (items.length === 0) {
      setErrorState({ kind: 'validation', message: 'Tambahkan minimal satu barang pembelian.' });
      return;
    }
    if (items.some((i) => i.quantity <= 0)) {
      setErrorState({ kind: 'validation', message: 'Kuantitas setiap barang harus lebih besar dari 0.' });
      return;
    }
    if ((paymentMethod === 'credit' || paymentMethod === 'partial') && !supplierId) {
      setErrorState({
        kind: 'validation',
        message: 'Supplier wajib dipilih untuk pembelian kredit atau sebagian kredit.',
      });
      return;
    }
    if (paymentMethod !== 'credit' && !financialAccountId) {
      setErrorState({
        kind: 'validation',
        message: 'Pilih akun kas, bank, atau e-wallet sesuai metode pembayaran.',
      });
      return;
    }
    if (paymentMethod === 'partial' && (paidAmount <= 0 || paidAmount >= estimatedTotal)) {
      setErrorState({
        kind: 'validation',
        message: 'Jumlah dibayar untuk pembayaran sebagian harus > 0 dan < total pembelian.',
      });
      return;
    }

    submitLockRef.current = true;
    setIsSubmitting(true);
    setErrorState(null);

    try {
      const response = await procurementService.createQuickPurchase({
        client_purchase_uuid: clientPurchaseUuidRef.current,
        branch_id: branchId,
        warehouse_id: warehouseId ? Number(warehouseId) : null,
        supplier_id: supplierId ? Number(supplierId) : null,
        purchase_date: purchaseDate,
        due_date:
          (paymentMethod === 'credit' || paymentMethod === 'partial') && dueDate
            ? dueDate
            : null,
        discount_amount: discountAmount,
        additional_cost: additionalCost,
        payment_method: paymentMethod,
        financial_account_id:
          paymentMethod !== 'credit' && financialAccountId
            ? Number(financialAccountId)
            : null,
        paid_amount: paymentMethod === 'partial' ? paidAmount : undefined,
        notes: notes.trim() || undefined,
        items: items.map((i) => ({
          product_variant_id: i.product_variant_id,
          quantity: i.quantity,
          unit_price: i.unit_price,
          discount_amount: i.discount_amount,
        })),
      });

      setResult(response);
      onSuccess?.(response);
    } catch (err: any) {
      if (isNetworkRequestError(err)) {
        setErrorState({
          kind: 'network',
          message:
            'Koneksi jaringan terputus atau timeout. ID transaksi tetap dipertahankan agar aman saat Coba Lagi tanpa membuat pembelian ganda.',
        });
      } else if (err?.status === 403) {
        setErrorState({
          kind: 'forbidden',
          message: err?.message || 'Anda tidak memiliki hak akses ke gudang atau cabang ini.',
        });
        void loadOptions(branchId);
      } else if (err?.status === 422) {
        setErrorState({
          kind: 'validation',
          message: err?.message || 'Data pembelian cepat tidak valid. Periksa kembali isian Anda.',
        });
        if (String(err?.message || '').toLowerCase().includes('gudang')) {
          void loadOptions(branchId);
        }
      } else {
        setErrorState({
          kind: 'general',
          message: err?.message || 'Gagal memproses pembelian cepat.',
        });
      }
    } finally {
      submitLockRef.current = false;
      setIsSubmitting(false);
    }
  };

  const warehousesList = formOptions?.warehouses || [];
  const suppliersList = formOptions?.suppliers || [];
  const requiresSupplier = paymentMethod === 'credit' || paymentMethod === 'partial';

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center p-2 sm:p-4 bg-slate-900/50 backdrop-blur-xs animate-fade-in">
      <div className="bg-white rounded-2xl shadow-2xl w-full max-w-4xl max-h-[94vh] flex flex-col border border-slate-200 overflow-hidden">
        {/* Header */}
        <div className="px-4 sm:px-6 py-4 bg-gradient-to-r from-[#0F766E] to-[#0D9488] text-white flex items-center justify-between shrink-0">
          <div className="flex items-center space-x-2.5">
            <div className="w-9 h-9 rounded-xl bg-white/15 flex items-center justify-center">
              <ShoppingBag className="w-5 h-5" />
            </div>
            <div>
              <h2 className="text-base sm:text-lg font-extrabold tracking-tight">
                Pembelian Cepat
              </h2>
              <p className="text-[11px] text-teal-100">
                Catat belanja barang, tambah stok gudang, &amp; pembukuan dalam satu langkah
              </p>
            </div>
          </div>
          <button
            type="button"
            onClick={onClose}
            className="w-9 h-9 rounded-xl hover:bg-white/15 flex items-center justify-center transition-colors cursor-pointer"
            aria-label="Tutup"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        {/* Body */}
        {result ? (
          /* E. HASIL TRANSAKSI */
          <div className="p-5 sm:p-8 overflow-y-auto space-y-6">
            <div className="bg-emerald-50 border border-emerald-200 rounded-2xl p-5 flex items-start space-x-3">
              <CheckCircle2 className="w-6 h-6 text-emerald-600 shrink-0 mt-0.5" />
              <div>
                <h3 className="text-base font-black text-emerald-900">
                  Pembelian Cepat Berhasil Dicatat
                </h3>
                <p className="text-xs text-emerald-700 mt-0.5">
                  {result.idempotent_replay
                    ? 'Transaksi ini sudah tercatat sebelumnya (idempotent replay aman tanpa duplikasi).'
                    : 'Stok gudang, HPP Moving Average, dan pembukuan keuangan telah diperbarui.'}
                </p>
              </div>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 bg-slate-50 border border-slate-200 rounded-2xl p-4 text-xs">
              <div>
                <p className="text-slate-500">Nomor Pembelian</p>
                <p className="font-black text-slate-900 text-sm mt-0.5">{result.receipt_number}</p>
              </div>
              <div>
                <p className="text-slate-500">Tanggal Pembelian</p>
                <p className="font-bold text-slate-800 mt-0.5">{result.purchase_date}</p>
              </div>
              <div>
                <p className="text-slate-500">Supplier</p>
                <p className="font-bold text-slate-800 mt-0.5">
                  {result.supplier ? result.supplier.name : 'Tanpa Supplier'}
                </p>
              </div>
              <div>
                <p className="text-slate-500">Cabang &amp; Gudang</p>
                <p className="font-bold text-slate-800 mt-0.5">
                  {result.branch.name} — {result.warehouse.name}
                </p>
              </div>
              <div>
                <p className="text-slate-500">Total Pembelian</p>
                <p className="font-black text-teal-800 text-base tabular-nums mt-0.5">
                  Rp {result.total_amount.toLocaleString('id-ID')}
                </p>
              </div>
              <div>
                <p className="text-slate-500">Status Pembayaran</p>
                <span
                  className={`inline-block mt-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold uppercase ${
                    result.payment_status === 'paid'
                      ? 'bg-emerald-100 text-emerald-800'
                      : result.payment_status === 'partially_paid'
                      ? 'bg-amber-100 text-amber-800'
                      : 'bg-rose-100 text-rose-800'
                  }`}
                >
                  {result.payment_status === 'paid'
                    ? 'Lunas'
                    : result.payment_status === 'partially_paid'
                    ? 'Dibayar Sebagian'
                    : 'Kredit / Belum Lunas'}
                </span>
              </div>
              <div>
                <p className="text-slate-500">Jumlah Dibayar</p>
                <p className="font-bold text-slate-800 tabular-nums mt-0.5">
                  Rp {result.paid_amount.toLocaleString('id-ID')}
                </p>
              </div>
              <div>
                <p className="text-slate-500">Sisa Utang</p>
                <p className="font-bold text-rose-700 tabular-nums mt-0.5">
                  Rp {result.remaining_amount.toLocaleString('id-ID')}
                </p>
              </div>
            </div>

            <div className="flex flex-col sm:flex-row justify-end gap-2.5 pt-2">
              <button
                type="button"
                onClick={onClose}
                className="min-h-[48px] px-5 py-2.5 rounded-xl border border-slate-300 text-xs font-bold text-slate-700 hover:bg-slate-50 cursor-pointer"
              >
                {backButtonLabel}
              </button>
              <button
                type="button"
                onClick={() => {
                  resetForNewPurchase();
                  void loadOptions(branchId);
                }}
                className="min-h-[48px] px-5 py-2.5 rounded-xl bg-[#0D9488] hover:bg-[#0F766E] text-white text-xs font-bold shadow-sm cursor-pointer flex items-center justify-center space-x-1.5"
              >
                <Plus className="w-4 h-4" />
                <span>Buat Pembelian Berikutnya</span>
              </button>
            </div>
          </div>
        ) : (
          <form onSubmit={handleSubmit} className="flex-1 overflow-y-auto p-4 sm:p-6 space-y-5">
            {errorState && (
              <div
                className={`p-3.5 rounded-xl border text-xs flex items-start justify-between gap-3 ${
                  errorState.kind === 'network'
                    ? 'bg-amber-50 border-amber-300 text-amber-900'
                    : 'bg-rose-50 border-rose-200 text-rose-800'
                }`}
              >
                <div className="flex items-start space-x-2">
                  {errorState.kind === 'network' ? (
                    <WifiOff className="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                  ) : (
                    <AlertCircle className="w-4 h-4 text-rose-600 shrink-0 mt-0.5" />
                  )}
                  <span className="font-semibold leading-relaxed">{errorState.message}</span>
                </div>
                {errorState.kind === 'network' && (
                  <button
                    type="submit"
                    className="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-bold shrink-0 flex items-center space-x-1 cursor-pointer"
                  >
                    <RotateCcw className="w-3.5 h-3.5" />
                    <span>Coba Lagi</span>
                  </button>
                )}
              </div>
            )}

            {/* 1. Informasi Pembelian */}
            <section className="bg-slate-50 border border-slate-200 rounded-2xl p-4 space-y-3">
              <h3 className="text-xs font-black uppercase tracking-wider text-slate-600 flex items-center space-x-1.5">
                <Building2 className="w-3.5 h-3.5 text-[#0D9488]" />
                <span>1. Informasi Pembelian</span>
              </h3>

              <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                <div>
                  <label className="block text-[11px] font-bold text-slate-600 mb-1">
                    Tanggal Pembelian
                  </label>
                  <input
                    type="date"
                    value={purchaseDate}
                    onChange={(e) => setPurchaseDate(e.target.value)}
                    required
                    className="w-full h-10 px-3 rounded-xl border border-slate-300 bg-white text-xs font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-teal-500/30 focus:border-[#0D9488]"
                  />
                </div>

                <div>
                  <label className="block text-[11px] font-bold text-slate-600 mb-1 flex items-center justify-between">
                    <span>Gudang Penerimaan</span>
                    <Warehouse className="w-3.5 h-3.5 text-slate-400" />
                  </label>
                  {isLoadingOptions ? (
                    <div className="h-10 px-3 rounded-xl border border-slate-200 bg-white flex items-center text-xs text-slate-400">
                      Memuat gudang...
                    </div>
                  ) : warehousesList.length === 1 ? (
                    <div className="h-10 px-3 rounded-xl border border-teal-200 bg-teal-50/70 flex items-center justify-between text-xs font-bold text-teal-900">
                      <span className="truncate">
                        {warehousesList[0].name} ({warehousesList[0].warehouse_code})
                      </span>
                      <span className="text-[10px] px-1.5 py-0.5 rounded bg-teal-100 text-teal-800 ml-2">
                        Otomatis
                      </span>
                    </div>
                  ) : (
                    <select
                      value={warehouseId}
                      onChange={(e) =>
                        setWarehouseId(e.target.value ? Number(e.target.value) : '')
                      }
                      required
                      className="w-full h-10 px-3 rounded-xl border border-slate-300 bg-white text-xs font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-teal-500/30 focus:border-[#0D9488]"
                    >
                      <option value="">-- Pilih Gudang --</option>
                      {warehousesList.map((w) => (
                        <option key={w.id} value={w.id}>
                          {w.name} ({w.warehouse_code}){w.is_default ? ' — Default' : ''}
                        </option>
                      ))}
                    </select>
                  )}
                </div>

                <div>
                  <label className="block text-[11px] font-bold text-slate-600 mb-1">
                    Supplier {requiresSupplier ? <span className="text-rose-500">*</span> : '(Opsional)'}
                  </label>
                  <select
                    value={supplierId}
                    onChange={(e) =>
                      setSupplierId(e.target.value ? Number(e.target.value) : '')
                    }
                    required={requiresSupplier}
                    className="w-full h-10 px-3 rounded-xl border border-slate-300 bg-white text-xs font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-teal-500/30 focus:border-[#0D9488]"
                  >
                    <option value="">
                      {requiresSupplier ? '-- Pilih Supplier (Wajib) --' : 'Tanpa Supplier'}
                    </option>
                    {suppliersList.map((s) => (
                      <option key={s.id} value={s.id}>
                        {s.name}
                      </option>
                    ))}
                  </select>
                </div>
              </div>

              <div>
                <label className="block text-[11px] font-bold text-slate-600 mb-1">
                  Catatan Transaksi (Opsional)
                </label>
                <input
                  type="text"
                  value={notes}
                  onChange={(e) => setNotes(e.target.value)}
                  placeholder="Contoh: Belanja harian pasar / nota toko"
                  className="w-full h-10 px-3 rounded-xl border border-slate-300 bg-white text-xs text-slate-800 focus:outline-none focus:ring-2 focus:ring-teal-500/30 focus:border-[#0D9488]"
                />
              </div>
            </section>

            {/* 2. Daftar Barang */}
            <section className="bg-white border border-slate-200 rounded-2xl p-4 space-y-3">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <h3 className="text-xs font-black uppercase tracking-wider text-slate-600">
                  2. Daftar Barang
                </h3>
                <button
                  type="button"
                  onClick={() => setIsQuickCreateProductOpen(true)}
                  className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-teal-200 bg-teal-50 hover:bg-[#0D9488] text-[#0F766E] hover:text-white text-xs font-bold transition-colors cursor-pointer"
                >
                  <Plus className="w-3.5 h-3.5" />
                  <span>Produk Baru</span>
                </button>
              </div>

              {/* Pencarian produk */}
              <div className="relative">
                <Search className="w-4 h-4 text-slate-400 absolute left-3 top-3" />
                <input
                  type="text"
                  value={productSearch}
                  onChange={(e) => setProductSearch(e.target.value)}
                  placeholder="Cari nama barang atau SKU untuk ditambahkan..."
                  className="w-full h-10 pl-9 pr-3 rounded-xl border border-slate-300 text-xs text-slate-800 focus:outline-none focus:ring-2 focus:ring-teal-500/30 focus:border-[#0D9488]"
                />
                {productSearch.trim() !== '' && (
                  <div className="mt-1.5 border border-slate-200 rounded-xl bg-white shadow-lg max-h-48 overflow-y-auto divide-y divide-slate-100">
                    {filteredProducts.length === 0 ? (
                      <div className="p-3 flex items-center justify-between gap-2 text-xs">
                        <span className="text-slate-400">Barang tidak ditemukan.</span>
                        <button
                          type="button"
                          onClick={() => setIsQuickCreateProductOpen(true)}
                          className="text-[#0D9488] hover:underline font-bold inline-flex items-center gap-1 cursor-pointer"
                        >
                          <Plus className="w-3.5 h-3.5" />
                          <span>Buat &quot;{productSearch.trim()}&quot;</span>
                        </button>
                      </div>
                    ) : (
                      filteredProducts.map((p) => (
                        <button
                          key={p.product_variant_id}
                          type="button"
                          onClick={() => handleAddProduct(p)}
                          className="w-full text-left px-3 py-2 hover:bg-teal-50 flex items-center justify-between text-xs cursor-pointer"
                        >
                          <div>
                            <p className="font-bold text-slate-800">
                              {p.product_name}
                              {p.variant_name && p.variant_name !== 'Default'
                                ? ` (${p.variant_name})`
                                : ''}
                            </p>
                            <p className="text-[11px] text-slate-500">{p.sku || '-'}</p>
                          </div>
                          <span className="text-[#0D9488] font-bold flex items-center space-x-1">
                            <Plus className="w-3.5 h-3.5" />
                            <span>Tambah</span>
                          </span>
                        </button>
                      ))
                    )}
                  </div>
                )}
              </div>

              {/* Baris barang */}
              {items.length === 0 ? (
                <div className="p-6 text-center border border-dashed border-slate-200 rounded-xl text-xs text-slate-400">
                  Belum ada barang ditambahkan. Gunakan kotak pencarian di atas untuk memilih barang.
                </div>
              ) : (
                <div className="space-y-2.5">
                  {items.map((item) => {
                    const lineSubtotal = Math.max(
                      0,
                      item.quantity * item.unit_price - item.discount_amount
                    );
                    return (
                      <div
                        key={item.rowId}
                        className="p-3 rounded-xl bg-slate-50 border border-slate-200 grid grid-cols-1 md:grid-cols-12 gap-2.5 items-end"
                      >
                        <div className="md:col-span-4">
                          <p className="text-xs font-bold text-slate-900 truncate">
                            {item.product_name}
                          </p>
                          <p className="text-[11px] text-slate-500">
                            {item.sku} · {item.unit_symbol}
                          </p>
                        </div>

                        <div className="md:col-span-2">
                          <label className="block text-[10px] font-bold text-slate-500 mb-1">
                            Jumlah
                          </label>
                          <FormattedNumberInput
                            value={item.quantity}
                            onChange={(val) => handleUpdateItem(item.rowId, 'quantity', val)}
                            className="w-full h-9 px-2.5 rounded-lg border border-slate-300 bg-white text-xs font-bold text-right tabular-nums"
                          />
                        </div>

                        <div className="md:col-span-2">
                          <label className="block text-[10px] font-bold text-slate-500 mb-1">
                            Harga Beli (Rp)
                          </label>
                          <FormattedNumberInput
                            value={item.unit_price}
                            onChange={(val) => handleUpdateItem(item.rowId, 'unit_price', val)}
                            className="w-full h-9 px-2.5 rounded-lg border border-slate-300 bg-white text-xs font-bold text-right tabular-nums"
                          />
                        </div>

                        <div className="md:col-span-2">
                          <label className="block text-[10px] font-bold text-slate-500 mb-1">
                            Diskon Item (Rp)
                          </label>
                          <FormattedNumberInput
                            value={item.discount_amount}
                            onChange={(val) => handleUpdateItem(item.rowId, 'discount_amount', val)}
                            className="w-full h-9 px-2.5 rounded-lg border border-slate-300 bg-white text-xs font-bold text-right tabular-nums"
                          />
                        </div>

                        <div className="md:col-span-2 flex items-center justify-between md:justify-end gap-2">
                          <div className="text-right">
                            <p className="text-[10px] text-slate-500">Subtotal</p>
                            <p className="text-xs font-black text-slate-900 tabular-nums">
                              Rp {lineSubtotal.toLocaleString('id-ID')}
                            </p>
                          </div>
                          <button
                            type="button"
                            onClick={() => handleRemoveItem(item.rowId)}
                            className="w-8 h-8 rounded-lg hover:bg-rose-100 text-rose-500 flex items-center justify-center cursor-pointer"
                            title="Hapus baris"
                          >
                            <Trash2 className="w-4 h-4" />
                          </button>
                        </div>
                      </div>
                    );
                  })}
                </div>
              )}
            </section>

            {/* 3. Ringkasan & 4. Pembayaran */}
            <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
              {/* 3. Ringkasan */}
              <section className="bg-slate-50 border border-slate-200 rounded-2xl p-4 space-y-3">
                <h3 className="text-xs font-black uppercase tracking-wider text-slate-600">
                  3. Ringkasan Nilai
                </h3>

                <div className="grid grid-cols-2 gap-3">
                  <div>
                    <label className="block text-[11px] font-bold text-slate-600 mb-1">
                      Diskon Keseluruhan (Rp)
                    </label>
                    <FormattedNumberInput
                      value={discountAmount}
                      onChange={(val) => setDiscountAmount(Math.max(0, val))}
                      className="w-full h-10 px-3 rounded-xl border border-slate-300 bg-white text-xs font-bold text-right tabular-nums"
                    />
                  </div>
                  <div>
                    <label className="block text-[11px] font-bold text-slate-600 mb-1">
                      Biaya Tambahan (Rp)
                    </label>
                    <FormattedNumberInput
                      value={additionalCost}
                      onChange={(val) => setAdditionalCost(Math.max(0, val))}
                      className="w-full h-10 px-3 rounded-xl border border-slate-300 bg-white text-xs font-bold text-right tabular-nums"
                    />
                  </div>
                </div>

                <div className="pt-2 border-t border-slate-200 space-y-1.5 text-xs">
                  <div className="flex justify-between text-slate-600">
                    <span>Subtotal Barang</span>
                    <span className="font-bold tabular-nums">
                      Rp {itemsSubtotal.toLocaleString('id-ID')}
                    </span>
                  </div>
                  <div className="flex justify-between text-slate-900 text-sm font-black pt-1">
                    <span>Estimasi Total Pembelian</span>
                    <span className="text-[#0F766E] tabular-nums">
                      Rp {estimatedTotal.toLocaleString('id-ID')}
                    </span>
                  </div>
                </div>
              </section>

              {/* 4. Pembayaran */}
              <section className="bg-slate-50 border border-slate-200 rounded-2xl p-4 space-y-3">
                <h3 className="text-xs font-black uppercase tracking-wider text-slate-600 flex items-center space-x-1.5">
                  <CreditCard className="w-3.5 h-3.5 text-[#0D9488]" />
                  <span>4. Pembayaran</span>
                </h3>

                <div className="grid grid-cols-2 sm:grid-cols-3 gap-1.5">
                  {(
                    [
                      { code: 'cash', label: 'Tunai' },
                      { code: 'bank', label: 'Bank' },
                      { code: 'ewallet', label: 'E-Wallet' },
                      { code: 'credit', label: 'Kredit' },
                      { code: 'partial', label: 'Sebagian' },
                    ] as const
                  ).map((m) => (
                    <button
                      key={m.code}
                      type="button"
                      onClick={() => setPaymentMethod(m.code)}
                      className={`h-9 px-2.5 rounded-xl text-xs font-bold border transition-all cursor-pointer ${
                        paymentMethod === m.code
                          ? 'bg-[#0D9488] text-white border-[#0D9488] shadow-xs'
                          : 'bg-white text-slate-700 border-slate-200 hover:border-teal-400'
                      }`}
                    >
                      {m.label}
                    </button>
                  ))}
                </div>

                {paymentMethod !== 'credit' && (
                  <div>
                    <label className="block text-[11px] font-bold text-slate-600 mb-1">
                      Akun Keuangan ({paymentMethod.toUpperCase()}) <span className="text-rose-500">*</span>
                    </label>
                    <select
                      value={financialAccountId}
                      onChange={(e) =>
                        setFinancialAccountId(e.target.value ? Number(e.target.value) : '')
                      }
                      required
                      className="w-full h-10 px-3 rounded-xl border border-slate-300 bg-white text-xs font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-teal-500/30 focus:border-[#0D9488]"
                    >
                      <option value="">-- Pilih Akun Keuangan --</option>
                      {filteredAccounts.map((acc) => (
                        <option key={acc.id} value={acc.id}>
                          {acc.account_name} (Saldo: Rp{' '}
                          {acc.current_balance.toLocaleString('id-ID')})
                        </option>
                      ))}
                    </select>
                  </div>
                )}

                {paymentMethod === 'partial' && (
                  <div className="grid grid-cols-2 gap-3">
                    <div>
                      <label className="block text-[11px] font-bold text-slate-600 mb-1">
                        Jumlah Dibayar (Rp) <span className="text-rose-500">*</span>
                      </label>
                      <FormattedNumberInput
                        value={paidAmount}
                        onChange={(val) => setPaidAmount(Math.max(0, val))}
                        className="w-full h-10 px-3 rounded-xl border border-slate-300 bg-white text-xs font-bold text-right tabular-nums"
                      />
                    </div>
                    <div>
                      <label className="block text-[11px] font-bold text-slate-600 mb-1">
                        Sisa Utang (Rp)
                      </label>
                      <div className="h-10 px-3 rounded-xl border border-rose-200 bg-rose-50 flex items-center justify-end text-xs font-black text-rose-700 tabular-nums">
                        Rp {estimatedRemainingDebt.toLocaleString('id-ID')}
                      </div>
                    </div>
                  </div>
                )}

                {(paymentMethod === 'credit' || paymentMethod === 'partial') && (
                  <div>
                    <label className="block text-[11px] font-bold text-slate-600 mb-1">
                      Jatuh Tempo Utang (Opsional)
                    </label>
                    <input
                      type="date"
                      value={dueDate}
                      onChange={(e) => setDueDate(e.target.value)}
                      className="w-full h-10 px-3 rounded-xl border border-slate-300 bg-white text-xs font-semibold text-slate-800"
                    />
                  </div>
                )}
              </section>
            </div>

            {/* Footer Action */}
            <div className="flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-end gap-2.5 pt-2 border-t border-slate-200">
              <button
                type="button"
                onClick={onClose}
                disabled={isSubmitting}
                className="min-h-[48px] px-5 py-2.5 rounded-xl border border-slate-300 text-xs font-bold text-slate-700 hover:bg-slate-50 cursor-pointer"
              >
                Batal
              </button>
              <button
                type="submit"
                disabled={isSubmitting || items.length === 0}
                className="min-h-[48px] px-6 py-2.5 rounded-xl bg-[#0D9488] hover:bg-[#0F766E] disabled:opacity-50 text-white text-xs font-extrabold shadow-md shadow-teal-900/20 flex items-center justify-center space-x-2 cursor-pointer"
              >
                {isSubmitting ? (
                  <>
                    <Loader2 className="w-4 h-4 animate-spin" />
                    <span>Memproses Pembelian...</span>
                  </>
                ) : (
                  <>
                    <ShoppingBag className="w-4 h-4" />
                    <span>Simpan Pembelian Cepat</span>
                  </>
                )}
              </button>
            </div>
          </form>
        )}
      </div>

      <QuickCreateProductModal
        isOpen={isQuickCreateProductOpen}
        initialName={productSearch.trim()}
        onClose={() => setIsQuickCreateProductOpen(false)}
        onCreated={(created: CreatedQuickProductOption) => {
          const newOption: QuickPurchaseProductOption = {
            product_variant_id: created.product_variant_id,
            product_name: created.product_name,
            variant_name: created.variant_name,
            sku: created.sku,
            unit_symbol: created.unit_symbol,
            cost_price: created.cost_price,
            price: created.price,
          };
          setLocalCreatedProducts((prev) => [newOption, ...prev]);
          handleAddProduct(newOption);
        }}
      />
    </div>
  );
};
