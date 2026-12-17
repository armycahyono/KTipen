import React, { useCallback, useEffect, useMemo, useState } from 'react';
import {
  Ban,
  CheckCircle2,
  CreditCard,
  Eye,
  PackageCheck,
  Plus,
  Power,
  RotateCcw,
  Search,
  Trash2,
  Truck,
  Users,
  X,
} from 'lucide-react';
import {
  ktipenProcurementService,
  type PurchaseOrderRow,
  type SupplierItem,
} from '../../services/api/ktipenProcurementService';
import { ktipenCatalogService, type CatalogProduct } from '../../services/api/ktipenCatalogService';
import { ktipenPosService, type PosPaymentMethod } from '../../services/api/ktipenPosService';
import { organizationService, type BranchItem, type WarehouseItem } from '../../services/api/organizationService';

type ProcTab = 'purchases' | 'suppliers';

interface DraftLine {
  product_id: number;
  product_variant_id: number;
  product_name: string;
  sku: string;
  unit_id: number | null;
  unit_symbol: string;
  quantity: number;
  unit_cost: number;
}

const fmtIdr = (n: number | string | null | undefined): string => {
  if (n === null || n === undefined) return '-';
  const v = Number(n);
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

const statusBadge = (status: string) => {
  if (status === 'received') return { label: 'Diterima', cls: 'bg-emerald-50 text-emerald-700' };
  if (status === 'cancelled') return { label: 'Dibatalkan', cls: 'bg-rose-50 text-rose-700' };
  return { label: 'Draft', cls: 'bg-amber-50 text-amber-700' };
};

const payBadge = (status: string) => {
  if (status === 'paid') return { label: 'Lunas', cls: 'bg-emerald-50 text-emerald-700' };
  if (status === 'partially_paid') return { label: 'Sebagian', cls: 'bg-sky-50 text-sky-700' };
  return { label: 'Belum Bayar', cls: 'bg-slate-100 text-slate-600' };
};

export const ProcurementScreen: React.FC = () => {
  const [tab, setTab] = useState<ProcTab>('purchases');
  const [toast, setToast] = useState<{ type: 'success' | 'error'; text: string } | null>(null);

  // References (KTipen APIs only - zero legacy catalogService)
  const [branches, setBranches] = useState<BranchItem[]>([]);
  const [warehouses, setWarehouses] = useState<WarehouseItem[]>([]);
  const [products, setProducts] = useState<CatalogProduct[]>([]);
  const [paymentMethods, setPaymentMethods] = useState<PosPaymentMethod[]>([]);

  // Suppliers
  const [suppliers, setSuppliers] = useState<SupplierItem[]>([]);
  const [suppSearch, setSuppSearch] = useState('');
  const [suppModalOpen, setSuppModalOpen] = useState(false);
  const [editingSupp, setEditingSupp] = useState<SupplierItem | null>(null);
  const [sName, setSName] = useState('');
  const [sPhone, setSPhone] = useState('');
  const [sEmail, setSEmail] = useState('');
  const [sAddress, setSAddress] = useState('');
  const [sNotes, setSNotes] = useState('');

  // Purchases
  const [purchases, setPurchases] = useState<PurchaseOrderRow[]>([]);
  const [poSearch, setPoSearch] = useState('');
  const [poStatus, setPoStatus] = useState('');
  const [loading, setLoading] = useState(false);
  const [selectedPo, setSelectedPo] = useState<PurchaseOrderRow | null>(null);

  // New Purchase modal
  const [poModalOpen, setPoModalOpen] = useState(false);
  const [pBranchId, setPBranchId] = useState('');
  const [pWarehouseId, setPWarehouseId] = useState('');
  const [pSupplierId, setPSupplierId] = useState('');
  const [pNotes, setPNotes] = useState('');
  const [lines, setLines] = useState<DraftLine[]>([]);
  const [selVarId, setSelVarId] = useState('');
  const [selUnitId, setSelUnitId] = useState('');
  const [selQty, setSelQty] = useState('1');
  const [selCost, setSelCost] = useState('');
  const [savingPo, setSavingPo] = useState(false);

  // Payment modal
  const [payModalPo, setPayModalPo] = useState<PurchaseOrderRow | null>(null);
  const [payMethodId, setPayMethodId] = useState('');
  const [payAmount, setPayAmount] = useState('');
  const [payRef, setPayRef] = useState('');

  const notify = useCallback((type: 'success' | 'error', text: string) => {
    setToast({ type, text });
    window.setTimeout(() => setToast((p) => (p?.text === text ? null : p)), 4000);
  }, []);

  const goodsVariants = useMemo(() => {
    return products
      .filter((p) => p.product_type === 'goods' && p.track_inventory && p.is_active)
      .flatMap((p) =>
        (p.variants || []).map((v) => ({
          product: p,
          variant: v,
          label: `${p.product_name}${v.variant_name && v.variant_name !== 'Default' ? ` - ${v.variant_name}` : ''} (${v.sku})`,
        }))
      );
  }, [products]);

  const selectedProduct = useMemo(
    () => goodsVariants.find((g) => String(g.variant.id) === selVarId)?.product,
    [goodsVariants, selVarId]
  );

  const loadRefs = useCallback(async () => {
    try {
      const [br, wh, prod, posCtx] = await Promise.all([
        organizationService.listBranches({ status: 'active' }),
        organizationService.listWarehouses({ status: 'active' }),
        ktipenCatalogService.listProducts({ status: 'active', product_type: 'goods', per_page: 100 }),
        ktipenPosService.getContext().catch(() => null),
      ]);
      const brList = Array.isArray(br) ? br : [];
      const whList = Array.isArray(wh) ? wh : [];
      setBranches(brList);
      setWarehouses(whList);
      setProducts(prod.items || []);
      if (posCtx?.payment_methods) {
        setPaymentMethods(posCtx.payment_methods);
        setPayMethodId((p) => p || String(posCtx.payment_methods[0]?.id || ''));
      }
      setPBranchId((p) => p || String(brList[0]?.id || ''));
      setPWarehouseId((p) => p || String(whList[0]?.id || ''));
    } catch {
      // ignore restricted sub-calls
    }
  }, []);

  const loadSuppliers = useCallback(async () => {
    try {
      const res = await ktipenProcurementService.listSuppliers({
        search: suppSearch.trim() || undefined,
        per_page: 50,
      });
      setSuppliers(res.items || []);
      if (res.items?.[0]?.id) {
        setPSupplierId((p) => p || String(res.items[0].id));
      }
    } catch (err) {
      notify('error', extractErr(err, 'Gagal memuat daftar supplier.'));
    }
  }, [suppSearch, notify]);

  const loadPurchases = useCallback(async () => {
    setLoading(true);
    try {
      const res = await ktipenProcurementService.listPurchases({
        search: poSearch.trim() || undefined,
        status: poStatus || undefined,
        per_page: 30,
      });
      setPurchases(res.items || []);
    } catch (err) {
      notify('error', extractErr(err, 'Gagal memuat daftar pembelian.'));
    } finally {
      setLoading(false);
    }
  }, [poSearch, poStatus, notify]);

  useEffect(() => {
    loadRefs();
    loadSuppliers();
  }, [loadRefs, loadSuppliers]);

  useEffect(() => {
    loadPurchases();
  }, [loadPurchases]);

  const handleAddLine = () => {
    const found = goodsVariants.find((g) => String(g.variant.id) === selVarId);
    if (!found || Number(selQty) <= 0) return;
    const conv = selUnitId ? found.product.unit_conversions?.find((u) => String(u.unit_id) === selUnitId) : null;
    const unitId = conv ? conv.unit_id : found.product.base_unit_id;
    const unitSym = conv ? (conv.unit?.symbol || 'UNIT') : (found.product.base_unit?.symbol || 'PCS');

    setLines((prev) => [
      ...prev,
      {
        product_id: found.product.id,
        product_variant_id: found.variant.id,
        product_name: found.product.product_name,
        sku: found.variant.sku,
        unit_id: unitId,
        unit_symbol: unitSym,
        quantity: Number(selQty),
        unit_cost: toNum(selCost),
      },
    ]);
    setSelQty('1');
    setSelCost('');
  };

  const draftTotal = useMemo(() => lines.reduce((acc, l) => acc + l.quantity * l.unit_cost, 0), [lines]);

  const savePurchase = async (autoReceive: boolean) => {
    if (!pBranchId || !pWarehouseId || !pSupplierId || lines.length === 0) {
      notify('error', 'Lengkapi supplier, cabang, gudang, dan minimal 1 item.');
      return;
    }
    setSavingPo(true);
    try {
      await ktipenProcurementService.createPurchase({
        branch_id: Number(pBranchId),
        warehouse_id: Number(pWarehouseId),
        supplier_id: Number(pSupplierId),
        notes: pNotes.trim() || undefined,
        auto_receive: autoReceive,
        items: lines.map((l) => ({
          product_id: l.product_id,
          product_variant_id: l.product_variant_id,
          unit_id: l.unit_id,
          quantity: l.quantity,
          unit_cost: l.unit_cost,
        })),
      });
      setPoModalOpen(false);
      setLines([]);
      setPNotes('');
      notify(
        'success',
        autoReceive
          ? 'Pembelian disimpan dan stok gudang otomatis bertambah.'
          : 'Draft pembelian berhasil dibuat.'
      );
      await loadPurchases();
    } catch (err) {
      notify('error', extractErr(err, 'Gagal menyimpan pembelian.'));
    } finally {
      setSavingPo(false);
    }
  };

  const handleSavePurchase = async (e: React.FormEvent) => {
    e.preventDefault();
    await savePurchase(true);
  };

  const handleReceive = async (po: PurchaseOrderRow) => {
    if (!window.confirm(`Terima barang untuk ${po.po_number}? Stok gudang dan MAC akan diperbarui otomatis.`)) return;
    try {
      await ktipenProcurementService.receivePurchase(po.id);
      notify('success', `Barang ${po.po_number} berhasil diterima ke stok.`);
      setSelectedPo(null);
      await loadPurchases();
    } catch (err) {
      notify('error', extractErr(err, 'Gagal menerima barang pembelian.'));
    }
  };

  const handleCancelPo = async (po: PurchaseOrderRow) => {
    if (!window.confirm(`Batalkan draft pembelian ${po.po_number}?`)) return;
    try {
      await ktipenProcurementService.cancelPurchase(po.id);
      notify('success', `Draft ${po.po_number} dibatalkan.`);
      setSelectedPo(null);
      await loadPurchases();
    } catch (err) {
      notify('error', extractErr(err, 'Gagal membatalkan draft pembelian.'));
    }
  };

  const handleRecordPayment = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!payModalPo || !payMethodId) return;
    try {
      await ktipenProcurementService.recordPayment(payModalPo.id, {
        payment_method_id: Number(payMethodId),
        amount: toNum(payAmount),
        reference_number: payRef.trim() || undefined,
      });
      notify('success', 'Pembayaran supplier berhasil dicatat.');
      setPayModalPo(null);
      setPayAmount('');
      setPayRef('');
      await loadPurchases();
    } catch (err) {
      notify('error', extractErr(err, 'Gagal mencatat pembayaran supplier.'));
    }
  };

  const handleSaveSupplier = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!sName.trim()) return;
    try {
      const payload = {
        name: sName.trim(),
        phone: sPhone.trim() || undefined,
        email: sEmail.trim() || undefined,
        address: sAddress.trim() || undefined,
        notes: sNotes.trim() || undefined,
      };
      if (editingSupp) {
        await ktipenProcurementService.updateSupplier(editingSupp.id, payload);
        notify('success', 'Data supplier diperbarui.');
      } else {
        await ktipenProcurementService.createSupplier(payload);
        notify('success', 'Supplier baru ditambahkan.');
      }
      setSuppModalOpen(false);
      await loadSuppliers();
    } catch (err) {
      notify('error', extractErr(err, 'Gagal menyimpan supplier.'));
    }
  };

  return (
    <div className="min-h-full bg-slate-50 px-3 py-4 sm:px-6 sm:py-5 max-w-full overflow-x-hidden">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5 mb-4">
        <div>
          <h1 className="text-[20px] font-bold text-slate-900">Pembelian & Supplier</h1>
          <p className="text-[13px] text-slate-500 mt-0.5">Kelola supplier, pembelian stok, penerimaan barang (MAC), retur & pembayaran</p>
        </div>
        {tab === 'purchases' ? (
          <button
            type="button"
            onClick={() => {
              setLines([]);
              setPoModalOpen(true);
            }}
            className="h-10 px-3.5 rounded-lg bg-teal-600 hover:bg-teal-700 text-white text-[14px] font-medium inline-flex items-center justify-center gap-1.5 whitespace-nowrap shrink-0"
          >
            <Plus className="w-4 h-4" /> Buat Pembelian
          </button>
        ) : (
          <button
            type="button"
            onClick={() => {
              setEditingSupp(null);
              setSName('');
              setSPhone('');
              setSEmail('');
              setSAddress('');
              setSNotes('');
              setSuppModalOpen(true);
            }}
            className="h-10 px-3.5 rounded-lg bg-teal-600 hover:bg-teal-700 text-white text-[14px] font-medium inline-flex items-center justify-center gap-1.5 whitespace-nowrap shrink-0"
          >
            <Plus className="w-4 h-4" /> Tambah Supplier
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

      {/* Tabs */}
      <div className="flex gap-1.5 bg-white p-1 rounded-xl border border-slate-200 mb-4 w-full sm:w-fit">
        <button
          type="button"
          onClick={() => setTab('purchases')}
          className={`flex-1 sm:flex-none h-10 px-3.5 rounded-lg text-[14px] font-medium inline-flex items-center justify-center gap-1.5 ${
            tab === 'purchases' ? 'bg-teal-600 text-white' : 'text-slate-600 hover:bg-slate-100'
          }`}
        >
          <Truck className="w-4 h-4" /> Pembelian
        </button>
        <button
          type="button"
          onClick={() => setTab('suppliers')}
          className={`flex-1 sm:flex-none h-10 px-3.5 rounded-lg text-[14px] font-medium inline-flex items-center justify-center gap-1.5 ${
            tab === 'suppliers' ? 'bg-teal-600 text-white' : 'text-slate-600 hover:bg-slate-100'
          }`}
        >
          <Users className="w-4 h-4" /> Supplier
        </button>
      </div>

      {/* TAB: PURCHASES */}
      {tab === 'purchases' && (
        <div className="bg-white rounded-xl border border-slate-200 overflow-hidden">
          <div className="p-3 border-b border-slate-200 flex flex-col sm:flex-row gap-2">
            <div className="relative flex-1">
              <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
              <input
                type="text"
                value={poSearch}
                onChange={(e) => setPoSearch(e.target.value)}
                placeholder="Cari nomor pembelian atau supplier..."
                className="w-full h-10 pl-9 pr-3 rounded-lg border border-slate-300 text-[14px]"
              />
            </div>
            <select
              value={poStatus}
              onChange={(e) => setPoStatus(e.target.value)}
              className="h-10 px-3 py-0 leading-normal rounded-lg border border-slate-300 bg-white text-[14px]"
            >
              <option value="">Semua Status</option>
              <option value="draft">Draft</option>
              <option value="received">Diterima</option>
              <option value="cancelled">Dibatalkan</option>
            </select>
          </div>

          {loading ? (
            <div className="p-8 text-center text-[14px] text-slate-500">Memuat daftar pembelian...</div>
          ) : purchases.length === 0 ? (
            <div className="p-8 text-center text-[14px] text-slate-500">Belum ada transaksi pembelian.</div>
          ) : (
            <>
              <div className="hidden lg:block overflow-x-auto">
                <table className="w-full text-left border-collapse">
                  <thead>
                    <tr className="bg-slate-50 border-b border-slate-200 text-[12px] font-semibold text-slate-600">
                      <th className="py-2.5 px-3">No. Pembelian</th>
                      <th className="py-2.5 px-3">Supplier</th>
                      <th className="py-2.5 px-3">Gudang</th>
                      <th className="py-2.5 px-3 text-right">Total</th>
                      <th className="py-2.5 px-3">Status</th>
                      <th className="py-2.5 px-3">Pembayaran</th>
                      <th className="py-2.5 px-3 text-right">Aksi</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100 text-[14px]">
                    {purchases.map((po) => {
                      const sb = statusBadge(po.status);
                      const pb = payBadge(po.payment_status);
                      return (
                        <tr key={po.id} className="hover:bg-slate-50/70">
                          <td className="py-2.5 px-3 font-mono text-[13px] font-semibold">{po.po_number}</td>
                          <td className="py-2.5 px-3 text-[13px]">{po.supplier?.name || '-'}</td>
                          <td className="py-2.5 px-3 text-[13px] text-slate-600">{po.warehouse?.name || '-'}</td>
                          <td className="py-2.5 px-3 text-right font-bold tabular-nums">{fmtIdr(po.total_amount)}</td>
                          <td className="py-2.5 px-3">
                            <span className={`inline-flex px-2 py-0.5 rounded-full text-[11px] font-medium ${sb.cls}`}>{sb.label}</span>
                          </td>
                          <td className="py-2.5 px-3">
                            <span className={`inline-flex px-2 py-0.5 rounded-full text-[11px] font-medium ${pb.cls}`}>{pb.label}</span>
                          </td>
                          <td className="py-2.5 px-3 text-right">
                            <div className="inline-flex gap-1">
                              <button
                                type="button"
                                onClick={async () => setSelectedPo(await ktipenProcurementService.getPurchase(po.id))}
                                className="h-9 w-9 rounded-lg inline-flex items-center justify-center text-slate-600 hover:bg-slate-100"
                                title="Detail"
                              >
                                <Eye className="w-4 h-4" />
                              </button>
                              {po.status === 'draft' && (
                                <button
                                  type="button"
                                  onClick={() => handleReceive(po)}
                                  className="h-9 px-2.5 rounded-lg bg-teal-600 text-white text-[12px] font-medium inline-flex items-center gap-1"
                                >
                                  <PackageCheck className="w-3.5 h-3.5" /> Terima
                                </button>
                              )}
                              {po.status === 'received' && po.payment_status !== 'paid' && (
                                <button
                                  type="button"
                                  onClick={() => {
                                    setPayModalPo(po);
                                    const rem = Math.max(0, Number(po.total_amount || 0) - Number(po.paid_amount || 0));
                                    setPayAmount(parseIdrInput(String(Math.round(rem))));
                                  }}
                                  className="h-9 px-2.5 rounded-lg border border-teal-600 text-teal-700 text-[12px] font-medium inline-flex items-center gap-1"
                                >
                                  <CreditCard className="w-3.5 h-3.5" /> Bayar
                                </button>
                              )}
                            </div>
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>

              <div className="lg:hidden divide-y divide-slate-100">
                {purchases.map((po) => {
                  const sb = statusBadge(po.status);
                  const pb = payBadge(po.payment_status);
                  return (
                    <div key={po.id} className="p-3 flex items-center justify-between gap-2">
                      <div className="min-w-0">
                        <div className="flex flex-wrap items-center gap-1.5">
                          <span className="font-mono text-[13px] font-bold truncate">{po.po_number}</span>
                          <span className={`px-1.5 py-0.5 rounded text-[11px] font-medium ${sb.cls}`}>{sb.label}</span>
                          <span className={`px-1.5 py-0.5 rounded text-[11px] font-medium ${pb.cls}`}>{pb.label}</span>
                        </div>
                        <div className="text-[12px] text-slate-500 truncate mt-0.5">{po.supplier?.name} • {po.warehouse?.name}</div>
                        <div className="text-[14px] font-bold text-teal-700 tabular-nums mt-0.5">{fmtIdr(po.total_amount)}</div>
                      </div>
                      <div className="flex gap-1.5 shrink-0">
                        <button
                          type="button"
                          onClick={async () => setSelectedPo(await ktipenProcurementService.getPurchase(po.id))}
                          className="h-10 w-10 rounded-lg bg-slate-100 inline-flex items-center justify-center"
                          title="Detail"
                        >
                          <Eye className="w-4 h-4" />
                        </button>
                        {po.status === 'draft' && (
                          <button
                            type="button"
                            onClick={() => handleReceive(po)}
                            className="h-10 px-2.5 rounded-lg bg-teal-600 text-white text-[12px] font-semibold whitespace-nowrap"
                          >
                            Terima
                          </button>
                        )}
                        {po.status === 'received' && po.payment_status !== 'paid' && (
                          <button
                            type="button"
                            onClick={() => {
                              setPayModalPo(po);
                              const rem = Math.max(0, Number(po.total_amount || 0) - Number(po.paid_amount || 0));
                              setPayAmount(parseIdrInput(String(Math.round(rem))));
                            }}
                            className="h-10 px-2.5 rounded-lg border border-teal-600 text-teal-700 text-[12px] font-semibold whitespace-nowrap"
                          >
                            Bayar
                          </button>
                        )}
                      </div>
                    </div>
                  );
                })}
              </div>
            </>
          )}
        </div>
      )}

      {/* TAB: SUPPLIERS */}
      {tab === 'suppliers' && (
        <div className="bg-white rounded-xl border border-slate-200 overflow-hidden">
          <div className="p-3 border-b border-slate-200">
            <div className="relative max-w-md">
              <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
              <input
                type="text"
                value={suppSearch}
                onChange={(e) => setSuppSearch(e.target.value)}
                placeholder="Cari nama atau telepon supplier..."
                className="w-full h-10 pl-9 pr-3 rounded-lg border border-slate-300 text-[14px]"
              />
            </div>
          </div>
          <div className="divide-y divide-slate-100">
            {suppliers.length === 0 ? (
              <div className="p-8 text-center text-[14px] text-slate-500">Belum ada supplier.</div>
            ) : (
              suppliers.map((s) => (
                <div key={s.id} className="p-3 flex items-center justify-between gap-2">
                  <div className="min-w-0">
                    <div className="flex items-center gap-2">
                      <span className="font-semibold text-[14px] text-slate-900 truncate">{s.name}</span>
                      <span className={`px-2 py-0.5 rounded-full text-[11px] font-medium ${s.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'}`}>
                        {s.is_active ? 'Aktif' : 'Nonaktif'}
                      </span>
                    </div>
                    <div className="text-[12px] text-slate-500 truncate">{s.code} • {s.phone || 'Tanpa telepon'}</div>
                  </div>
                  <div className="flex gap-1 shrink-0">
                    <button
                      type="button"
                      onClick={() => {
                        setEditingSupp(s);
                        setSName(s.name);
                        setSPhone(s.phone || '');
                        setSEmail(s.email || '');
                        setSAddress(s.address || '');
                        setSNotes(s.notes || '');
                        setSuppModalOpen(true);
                      }}
                      className="h-9 px-2.5 rounded-lg border border-slate-200 text-[12px]"
                    >
                      Edit
                    </button>
                    <button
                      type="button"
                      onClick={async () => {
                        await ktipenProcurementService.updateSupplierStatus(s.id, !s.is_active);
                        await loadSuppliers();
                      }}
                      className="h-9 w-9 rounded-lg border border-slate-200 inline-flex items-center justify-center"
                    >
                      <Power className="w-4 h-4" />
                    </button>
                  </div>
                </div>
              ))
            )}
          </div>
        </div>
      )}

      {/* MODAL: NEW PURCHASE */}
      {poModalOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-end sm:items-center justify-center p-0 sm:p-4">
          <div className="bg-white w-full sm:max-w-xl rounded-t-2xl sm:rounded-xl overflow-hidden max-h-[90vh] flex flex-col">
            <div className="px-4 py-3 border-b border-slate-200 flex items-center justify-between">
              <div>
                <h2 className="text-[17px] font-bold">Catat Pembelian Barang</h2>
                <p className="text-[11px] text-slate-500">Pilih supplier, barang, jumlah & harga beli — stok otomatis bertambah.</p>
              </div>
              <button type="button" onClick={() => setPoModalOpen(false)}><X className="w-5 h-5" /></button>
            </div>
            <form onSubmit={handleSavePurchase} className="p-4 space-y-3 overflow-y-auto">
              <div className="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                <select value={pSupplierId} onChange={(e) => setPSupplierId(e.target.value)} required className="h-10 px-2.5 py-0 leading-normal rounded-lg border border-slate-300 bg-white text-[13px]">
                  <option value="">Pilih Supplier *</option>
                  {suppliers.filter((s) => s.is_active).map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                </select>
                <select value={pBranchId} onChange={(e) => setPBranchId(e.target.value)} required className="h-10 px-2.5 py-0 leading-normal rounded-lg border border-slate-300 bg-white text-[13px]">
                  <option value="">Pilih Cabang *</option>
                  {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                </select>
                <select value={pWarehouseId} onChange={(e) => setPWarehouseId(e.target.value)} required className="h-10 px-2.5 py-0 leading-normal rounded-lg border border-slate-300 bg-white text-[13px]">
                  <option value="">Gudang Tujuan *</option>
                  {warehouses.map((w) => <option key={w.id} value={w.id}>{w.name}</option>)}
                </select>
              </div>

              {/* Add Item Row */}
              <div className="p-3 rounded-xl bg-slate-50 border border-slate-200 space-y-2">
                <select value={selVarId} onChange={(e) => { setSelVarId(e.target.value); setSelUnitId(''); }} className="w-full h-10 px-2.5 py-0 leading-normal rounded-lg border border-slate-300 bg-white text-[13px]">
                  <option value="">Pilih Produk Barang</option>
                  {goodsVariants.map((g) => <option key={g.variant.id} value={g.variant.id}>{g.label}</option>)}
                </select>
                <div className="grid grid-cols-2 sm:grid-cols-4 gap-2">
                  <select value={selUnitId} onChange={(e) => setSelUnitId(e.target.value)} className="h-10 px-2 py-0 leading-normal rounded-lg border border-slate-300 bg-white text-[13px]">
                    <option value="">{selectedProduct?.base_unit?.symbol || 'Satuan Dasar'}</option>
                    {(selectedProduct?.unit_conversions || []).map((c) => (
                      <option key={c.id} value={c.unit_id}>{c.unit?.symbol} ({Number(c.conversion_factor)}x)</option>
                    ))}
                  </select>
                  <input type="number" step="any" min="0.0001" value={selQty} onChange={(e) => setSelQty(e.target.value)} placeholder="Qty" className="h-10 px-2.5 rounded-lg border border-slate-300 bg-white text-[13px] tabular-nums" />
                  <input type="text" inputMode="numeric" value={selCost} onChange={(e) => setSelCost(parseIdrInput(e.target.value))} placeholder="Harga Beli (Rp)" className="h-10 px-2.5 rounded-lg border border-slate-300 bg-white text-[13px] tabular-nums" />
                  <button type="button" onClick={handleAddLine} className="h-10 rounded-lg bg-teal-600 text-white text-[13px] font-semibold">+ Item</button>
                </div>
              </div>

              {lines.length > 0 && (
                <div className="divide-y divide-slate-100 border border-slate-200 rounded-xl">
                  {lines.map((l, idx) => (
                    <div key={idx} className="p-2.5 flex items-center justify-between gap-2 text-[13px]">
                      <div className="min-w-0">
                        <div className="font-medium truncate">{l.product_name}</div>
                        <div className="text-slate-500 tabular-nums">{l.quantity} {l.unit_symbol} × {fmtIdr(l.unit_cost)}</div>
                      </div>
                      <div className="flex items-center gap-2 shrink-0">
                        <span className="font-bold tabular-nums">{fmtIdr(l.quantity * l.unit_cost)}</span>
                        <button type="button" onClick={() => setLines((p) => p.filter((_, i) => i !== idx))} className="text-rose-600">
                          <Trash2 className="w-4 h-4" />
                        </button>
                      </div>
                    </div>
                  ))}
                </div>
              )}

              <input type="text" value={pNotes} onChange={(e) => setPNotes(e.target.value)} placeholder="Catatan pembelian (opsional)" className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px]" />

              <div className="flex flex-wrap justify-between items-center gap-2 pt-2 border-t border-slate-200">
                <div className="text-[15px] font-bold tabular-nums">Total: <span className="text-teal-700">{fmtIdr(draftTotal)}</span></div>
                <div className="flex items-center gap-2">
                  <button
                    type="button"
                    onClick={() => savePurchase(false)}
                    disabled={savingPo || lines.length === 0}
                    className="h-10 px-3.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 disabled:opacity-40 text-slate-700 text-[13px] font-semibold"
                  >
                    Simpan Draft
                  </button>
                  <button
                    type="submit"
                    disabled={savingPo || lines.length === 0}
                    className="h-10 px-4 rounded-lg bg-teal-600 hover:bg-teal-700 disabled:opacity-40 text-white text-[14px] font-bold"
                  >
                    {savingPo ? 'Menyimpan...' : 'Simpan & Tambah Stok'}
                  </button>
                </div>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* MODAL: PURCHASE DETAIL */}
      {selectedPo && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-end sm:items-center justify-center p-0 sm:p-4">
          <div className="bg-white w-full sm:max-w-lg rounded-t-2xl sm:rounded-xl overflow-hidden max-h-[90vh] flex flex-col">
            <div className="px-4 py-3 border-b border-slate-200 flex items-center justify-between">
              <h2 className="text-[17px] font-bold">{selectedPo.po_number}</h2>
              <button type="button" onClick={() => setSelectedPo(null)}><X className="w-5 h-5" /></button>
            </div>
            <div className="p-4 space-y-3 overflow-y-auto text-[13px]">
              <div>Supplier: <strong>{selectedPo.supplier?.name}</strong> • Gudang: <strong>{selectedPo.warehouse?.name}</strong></div>
              <div className="divide-y divide-slate-100 border border-slate-200 rounded-xl">
                {(selectedPo.items || []).map((it) => (
                  <div key={it.id} className="p-2.5 flex items-center justify-between gap-2">
                    <div>
                      <div className="font-semibold">{it.product_name_snapshot}</div>
                      <div className="text-slate-500 tabular-nums">{Number(it.ordered_qty)} {it.unit_symbol_snapshot || 'PCS'} × {fmtIdr(it.unit_cost)}</div>
                    </div>
                    <div className="flex items-center gap-2">
                      <span className="font-bold tabular-nums">{fmtIdr(it.subtotal)}</span>
                      {selectedPo.status === 'received' && (
                        <button
                          type="button"
                          onClick={async () => {
                            const qty = Number(window.prompt(`Jumlah retur untuk ${it.product_name_snapshot}:`, '1'));
                            if (!qty || qty <= 0) return;
                            const reason = window.prompt('Alasan retur ke supplier:', 'Barang cacat');
                            if (!reason) return;
                            try {
                              await ktipenProcurementService.createReturn(selectedPo.id, {
                                reason,
                                items: [{ purchase_order_item_id: it.id, quantity: qty }],
                              });
                              notify('success', 'Retur pembelian berhasil diproses.');
                              setSelectedPo(await ktipenProcurementService.getPurchase(selectedPo.id));
                            } catch (err) {
                              notify('error', extractErr(err, 'Gagal memproses retur pembelian.'));
                            }
                          }}
                          className="h-8 px-2 rounded border border-amber-300 text-amber-800 text-[11px] inline-flex items-center gap-1"
                        >
                          <RotateCcw className="w-3 h-3" /> Retur
                        </button>
                      )}
                    </div>
                  </div>
                ))}
              </div>
              <div className="flex justify-between font-bold text-[15px] tabular-nums">
                <span>Total Pembelian</span>
                <span className="text-teal-700">{fmtIdr(selectedPo.total_amount)}</span>
              </div>
              {selectedPo.status === 'draft' && (
                <div className="flex gap-2">
                  <button type="button" onClick={() => handleReceive(selectedPo)} className="flex-1 h-10 rounded-lg bg-teal-600 text-white font-semibold inline-flex items-center justify-center gap-1">
                    <CheckCircle2 className="w-4 h-4" /> Terima Barang
                  </button>
                  <button type="button" onClick={() => handleCancelPo(selectedPo)} className="h-10 px-3 rounded-lg border border-rose-300 text-rose-700 font-semibold inline-flex items-center gap-1">
                    <Ban className="w-4 h-4" /> Batal
                  </button>
                </div>
              )}
            </div>
          </div>
        </div>
      )}

      {/* MODAL: SUPPLIER PAYMENT */}
      {payModalPo && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-end sm:items-center justify-center p-0 sm:p-4">
          <div className="bg-white w-full sm:max-w-md rounded-t-2xl sm:rounded-xl overflow-hidden">
            <div className="px-4 py-3 border-b border-slate-200 flex items-center justify-between">
              <h2 className="text-[16px] font-bold">Bayar {payModalPo.po_number}</h2>
              <button type="button" onClick={() => setPayModalPo(null)}><X className="w-5 h-5" /></button>
            </div>
            <form onSubmit={handleRecordPayment} className="p-4 space-y-3">
              <select value={payMethodId} onChange={(e) => setPayMethodId(e.target.value)} required className="w-full h-10 px-3 py-0 leading-normal rounded-lg border border-slate-300 bg-white text-[14px]">
                {paymentMethods.map((pm) => <option key={pm.id} value={pm.id}>{pm.name}</option>)}
              </select>
              <input type="text" inputMode="numeric" required value={payAmount} onChange={(e) => setPayAmount(parseIdrInput(e.target.value))} placeholder="Nominal bayar (Rp)" className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px] tabular-nums" />
              <input type="text" value={payRef} onChange={(e) => setPayRef(e.target.value)} placeholder="No. Referensi (opsional)" className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px]" />
              <button type="submit" className="w-full h-11 rounded-lg bg-teal-600 text-white text-[14px] font-bold">Simpan Pembayaran</button>
            </form>
          </div>
        </div>
      )}

      {/* MODAL: SUPPLIER FORM */}
      {suppModalOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-end sm:items-center justify-center p-0 sm:p-4">
          <div className="bg-white w-full sm:max-w-md rounded-t-2xl sm:rounded-xl overflow-hidden">
            <div className="px-4 py-3 border-b border-slate-200 flex items-center justify-between">
              <h2 className="text-[17px] font-bold">{editingSupp ? 'Edit Supplier' : 'Tambah Supplier'}</h2>
              <button type="button" onClick={() => setSuppModalOpen(false)}><X className="w-5 h-5" /></button>
            </div>
            <form onSubmit={handleSaveSupplier} className="p-4 space-y-3">
              <input type="text" required value={sName} onChange={(e) => setSName(e.target.value)} placeholder="Nama Supplier *" className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px]" />
              <input type="text" value={sPhone} onChange={(e) => setSPhone(e.target.value)} placeholder="Nomor Telepon" className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px]" />
              <input type="email" value={sEmail} onChange={(e) => setSEmail(e.target.value)} placeholder="Email (opsional)" className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px]" />
              <input type="text" value={sAddress} onChange={(e) => setSAddress(e.target.value)} placeholder="Alamat" className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px]" />
              <input type="text" value={sNotes} onChange={(e) => setSNotes(e.target.value)} placeholder="Catatan" className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px]" />
              <button type="submit" className="w-full h-10 rounded-lg bg-teal-600 text-white text-[14px] font-semibold">Simpan Supplier</button>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
