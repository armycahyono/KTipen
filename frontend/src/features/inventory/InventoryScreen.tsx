import React, { useCallback, useEffect, useMemo, useState } from 'react';
import {
  AlertTriangle,
  ArrowDownLeft,
  ArrowLeftRight,
  ArrowUpRight,
  CheckCircle2,
  ClipboardCheck,
  History,
  Package,
  RotateCcw,
  Search,
  Sliders,
  X,
} from 'lucide-react';
import {
  ktipenInventoryService,
  type InventoryBalanceRow,
  type InventoryLedgerRow,
  type InventorySummary,
  type StockAdjustmentRow,
  type StockOpnameRow,
  type StockTransferRow,
} from '../../services/api/ktipenInventoryService';
import { ktipenCatalogService, type CatalogProduct } from '../../services/api/ktipenCatalogService';
import { organizationService, type WarehouseItem } from '../../services/api/organizationService';

type InvTab =
  | 'balances'
  | 'ledger'
  | 'stock_in'
  | 'stock_out'
  | 'transfers'
  | 'adjustments'
  | 'opname'
  | 'minimum';

const fmtNum = (val: string | number | null | undefined, maxDecimals = 2): string => {
  const n = Number(val ?? 0);
  if (!Number.isFinite(n)) return '0';
  return new Intl.NumberFormat('id-ID', { maximumFractionDigits: maxDecimals }).format(n);
};

const fmtIdr = (val: string | number | null | undefined): string => {
  if (val === null || val === undefined) return '-';
  const n = Number(val);
  if (!Number.isFinite(n)) return '0';
  return 'Rp ' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Math.round(n));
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

export const InventoryScreen: React.FC = () => {
  const [tab, setTab] = useState<InvTab>('balances');
  const [toast, setToast] = useState<{ type: 'success' | 'error'; text: string } | null>(null);

  // References (from KTipen Catalog & Organization APIs - zero legacy catalogService)
  const [warehouses, setWarehouses] = useState<WarehouseItem[]>([]);
  const [products, setProducts] = useState<CatalogProduct[]>([]);

  // Overview & Balances
  const [summary, setSummary] = useState<InventorySummary | null>(null);
  const [balances, setBalances] = useState<InventoryBalanceRow[]>([]);
  const [canViewCost, setCanViewCost] = useState(false);
  const [filterWarehouse, setFilterWarehouse] = useState('');
  const [filterStatus, setFilterStatus] = useState<'all' | 'normal' | 'low_stock' | 'out_of_stock'>('all');
  const [search, setSearch] = useState('');
  const [loading, setLoading] = useState(false);

  // Ledger
  const [ledgerRows, setLedgerRows] = useState<InventoryLedgerRow[]>([]);

  // Stock In / Opening Stock form
  const [inMode, setInMode] = useState<'stock_in' | 'opening_stock'>('stock_in');
  const [inWhId, setInWhId] = useState('');
  const [inVariantId, setInVariantId] = useState('');
  const [inUnitId, setInUnitId] = useState('');
  const [inQty, setInQty] = useState('');
  const [inCost, setInCost] = useState('');
  const [inNotes, setInNotes] = useState('');

  // Stock Out form
  const [outWhId, setOutWhId] = useState('');
  const [outVariantId, setOutVariantId] = useState('');
  const [outUnitId, setOutUnitId] = useState('');
  const [outQty, setOutQty] = useState('');
  const [outNotes, setOutNotes] = useState('');

  // Transfers
  const [transfers, setTransfers] = useState<StockTransferRow[]>([]);
  const [trfSrcId, setTrfSrcId] = useState('');
  const [trfDstId, setTrfDstId] = useState('');
  const [trfVariantId, setTrfVariantId] = useState('');
  const [trfQty, setTrfQty] = useState('');
  const [trfNotes, setTrfNotes] = useState('');

  // Adjustments
  const [adjustments, setAdjustments] = useState<StockAdjustmentRow[]>([]);
  const [adjWhId, setAdjWhId] = useState('');
  const [adjVariantId, setAdjVariantId] = useState('');
  const [adjDir, setAdjDir] = useState<'in' | 'out'>('out');
  const [adjQty, setAdjQty] = useState('');
  const [adjCost, setAdjCost] = useState('');
  const [adjReason, setAdjReason] = useState('Selisih stok');

  // Opname
  const [opnames, setOpnames] = useState<StockOpnameRow[]>([]);
  const [opWhId, setOpWhId] = useState('');
  const [opVariantId, setOpVariantId] = useState('');
  const [opCounted, setOpCounted] = useState('');
  const [opNotes, setOpNotes] = useState('');

  // Minimum stock inline edit
  const [minEdits, setMinEdits] = useState<Record<number, string>>({});

  const notify = useCallback((type: 'success' | 'error', text: string) => {
    setToast({ type, text });
    window.setTimeout(() => setToast((p) => (p?.text === text ? null : p)), 4500);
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

  const loadReferences = useCallback(async () => {
    try {
      const [whRes, prodRes] = await Promise.all([
        organizationService.listWarehouses({ status: 'active' }),
        ktipenCatalogService.listProducts({ status: 'active', product_type: 'goods', per_page: 100 }),
      ]);
      const whList = Array.isArray(whRes) ? whRes : [];
      setWarehouses(whList);
      setProducts(prodRes.items || []);
      const defaultWh = whList[0]?.id ? String(whList[0].id) : '';
      if (defaultWh) {
        setInWhId((prev) => prev || defaultWh);
        setOutWhId((prev) => prev || defaultWh);
        setTrfSrcId((prev) => prev || defaultWh);
        setAdjWhId((prev) => prev || defaultWh);
        setOpWhId((prev) => prev || defaultWh);
      }
      if (whList[1]?.id) {
        setTrfDstId((prev) => prev || String(whList[1].id));
      }
    } catch {
      // ignore if user has restricted permission on one of the lists
    }
  }, []);

  const loadOverviewAndBalances = useCallback(async () => {
    setLoading(true);
    try {
      const whId = filterWarehouse ? Number(filterWarehouse) : undefined;
      const [sum, bal] = await Promise.all([
        ktipenInventoryService.getSummary(whId),
        ktipenInventoryService.listBalances({
          warehouse_id: whId,
          search: search.trim() || undefined,
          stock_status: filterStatus,
          per_page: 50,
        }),
      ]);
      setSummary(sum);
      setBalances(bal.items || []);
      setCanViewCost(Boolean(bal.can_view_cost || sum.can_view_cost));
    } catch (err) {
      notify('error', extractErr(err, 'Gagal memuat data persediaan.'));
    } finally {
      setLoading(false);
    }
  }, [filterWarehouse, search, filterStatus, notify]);

  const loadLedger = useCallback(async () => {
    try {
      const res = await ktipenInventoryService.listLedger({
        warehouse_id: filterWarehouse || undefined,
        per_page: 30,
      });
      setLedgerRows(res.items || []);
    } catch (err) {
      notify('error', extractErr(err, 'Gagal memuat kartu stok.'));
    }
  }, [filterWarehouse, notify]);

  const loadTransfers = useCallback(async () => {
    try {
      const res = await ktipenInventoryService.listTransfers();
      setTransfers(res.items || []);
    } catch (err) {
      notify('error', extractErr(err, 'Gagal memuat daftar transfer.'));
    }
  }, [notify]);

  const loadAdjustments = useCallback(async () => {
    try {
      const res = await ktipenInventoryService.listAdjustments();
      setAdjustments(res.items || []);
    } catch (err) {
      notify('error', extractErr(err, 'Gagal memuat penyesuaian stok.'));
    }
  }, [notify]);

  const loadOpnames = useCallback(async () => {
    try {
      const res = await ktipenInventoryService.listOpnames();
      setOpnames(res.items || []);
    } catch (err) {
      notify('error', extractErr(err, 'Gagal memuat daftar stock opname.'));
    }
  }, [notify]);

  useEffect(() => {
    loadReferences();
  }, [loadReferences]);

  useEffect(() => {
    loadOverviewAndBalances();
  }, [loadOverviewAndBalances]);

  useEffect(() => {
    if (tab === 'ledger') loadLedger();
    if (tab === 'transfers') loadTransfers();
    if (tab === 'adjustments') loadAdjustments();
    if (tab === 'opname') loadOpnames();
  }, [tab, loadLedger, loadTransfers, loadAdjustments, loadOpnames]);

  const selectedInProduct = useMemo(
    () => goodsVariants.find((g) => String(g.variant.id) === inVariantId)?.product,
    [goodsVariants, inVariantId]
  );

  const selectedOutProduct = useMemo(
    () => goodsVariants.find((g) => String(g.variant.id) === outVariantId)?.product,
    [goodsVariants, outVariantId]
  );

  const handleStockInSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!inWhId || !inVariantId || !inQty) return;
    try {
      const payload = {
        warehouse_id: Number(inWhId),
        product_variant_id: Number(inVariantId),
        unit_id: inUnitId ? Number(inUnitId) : undefined,
        quantity: Number(inQty),
        unit_cost: toNum(inCost),
        notes: inNotes.trim() || undefined,
      };
      if (inMode === 'opening_stock') {
        await ktipenInventoryService.createOpeningStock(payload);
        notify('success', 'Stok awal berhasil dicatat.');
      } else {
        await ktipenInventoryService.createStockIn(payload);
        notify('success', 'Stok masuk berhasil dicatat.');
      }
      setInQty('');
      setInCost('');
      setInNotes('');
      await loadOverviewAndBalances();
    } catch (err) {
      notify('error', extractErr(err, 'Gagal mencatat stok masuk.'));
    }
  };

  const handleStockOutSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!outWhId || !outVariantId || !outQty) return;
    try {
      await ktipenInventoryService.createStockOut({
        warehouse_id: Number(outWhId),
        product_variant_id: Number(outVariantId),
        unit_id: outUnitId ? Number(outUnitId) : undefined,
        quantity: Number(outQty),
        notes: outNotes.trim() || undefined,
      });
      notify('success', 'Stok keluar berhasil dicatat.');
      setOutQty('');
      setOutNotes('');
      await loadOverviewAndBalances();
    } catch (err) {
      notify('error', extractErr(err, 'Gagal mencatat stok keluar.'));
    }
  };

  const handleCreateTransfer = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!trfSrcId || !trfDstId || !trfVariantId || !trfQty) return;
    try {
      await ktipenInventoryService.createTransfer({
        source_warehouse_id: Number(trfSrcId),
        destination_warehouse_id: Number(trfDstId),
        notes: trfNotes.trim() || undefined,
        items: [{ product_variant_id: Number(trfVariantId), quantity: Number(trfQty) }],
      });
      notify('success', 'Draft transfer stok berhasil dibuat.');
      setTrfQty('');
      setTrfNotes('');
      await loadTransfers();
    } catch (err) {
      notify('error', extractErr(err, 'Gagal membuat draft transfer.'));
    }
  };

  const handleCreateAdjustment = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!adjWhId || !adjVariantId || !adjQty) return;
    try {
      await ktipenInventoryService.createAdjustment({
        warehouse_id: Number(adjWhId),
        reason: adjReason.trim() || 'Koreksi stok',
        items: [
          {
            product_variant_id: Number(adjVariantId),
            direction: adjDir,
            quantity: Number(adjQty),
            unit_cost: adjDir === 'in' && adjCost ? toNum(adjCost) : undefined,
          },
        ],
      });
      notify('success', 'Draft penyesuaian stok berhasil dibuat.');
      setAdjQty('');
      setAdjCost('');
      await loadAdjustments();
    } catch (err) {
      notify('error', extractErr(err, 'Gagal membuat penyesuaian stok.'));
    }
  };

  const handleCreateOpname = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!opWhId || !opVariantId || opCounted === '') return;
    try {
      await ktipenInventoryService.createOpname({
        warehouse_id: Number(opWhId),
        notes: opNotes.trim() || undefined,
        items: [{ product_variant_id: Number(opVariantId), counted_qty: Number(opCounted) }],
      });
      notify('success', 'Draft stock opname berhasil dibuat.');
      setOpCounted('');
      setOpNotes('');
      await loadOpnames();
    } catch (err) {
      notify('error', extractErr(err, 'Gagal membuat draft opname.'));
    }
  };

  const handleSaveMinStock = async (row: InventoryBalanceRow) => {
    const raw = minEdits[row.id];
    if (raw === undefined) return;
    try {
      await ktipenInventoryService.updateMinimumStock(row.product_id, {
        product_variant_id: row.product_variant_id,
        warehouse_id: row.warehouse_id,
        min_stock_qty: Number(raw) || 0,
      });
      notify('success', 'Stok minimum diperbarui.');
      await loadOverviewAndBalances();
    } catch (err) {
      notify('error', extractErr(err, 'Gagal memperbarui stok minimum.'));
    }
  };

  return (
    <div className="min-h-full bg-slate-50 px-3 py-4 sm:px-6 sm:py-5 max-w-full overflow-x-hidden">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-4">
        <div>
          <h1 className="text-[20px] font-bold text-slate-900 leading-tight">Persediaan & Stok</h1>
          <p className="text-[13px] text-slate-500 mt-0.5">
            Saldo multi-gudang, kartu stok immutable, Moving Average Cost, transfer & stock opname
          </p>
        </div>
        <select
          value={filterWarehouse}
          onChange={(e) => setFilterWarehouse(e.target.value)}
          className="h-10 px-3 rounded-lg border border-slate-300 bg-white text-[14px] focus:outline-none focus:border-teal-600 w-full sm:w-56"
        >
          <option value="">Semua Gudang Diizinkan</option>
          {warehouses.map((w) => (
            <option key={w.id} value={w.id}>
              {w.name} ({w.code})
            </option>
          ))}
        </select>
      </div>

      {/* Compact Summary Bar */}
      {summary && (
        <div className="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-5 gap-2.5 mb-4">
          <div className="bg-white rounded-xl border border-slate-200 p-3">
            <div className="text-[12px] text-slate-500">Item Berstok</div>
            <div className="text-[20px] font-bold text-slate-900 tabular-nums mt-0.5">
              {fmtNum(summary.total_tracked_items, 0)}
            </div>
          </div>
          <div className="bg-white rounded-xl border border-slate-200 p-3">
            <div className="text-[12px] text-slate-500">Total Unit</div>
            <div className="text-[20px] font-bold text-slate-900 tabular-nums mt-0.5">
              {fmtNum(summary.total_units_on_hand)}
            </div>
          </div>
          {summary.can_view_cost && (
            <div className="bg-white rounded-xl border border-slate-200 p-3 col-span-2 sm:col-span-1">
              <div className="text-[12px] text-slate-500">Nilai Persediaan</div>
              <div className="text-[18px] font-bold text-teal-700 tabular-nums mt-0.5 truncate">
                {fmtIdr(summary.total_inventory_value)}
              </div>
            </div>
          )}
          <div className="bg-white rounded-xl border border-amber-200 p-3">
            <div className="text-[12px] text-amber-700">Stok Menipis</div>
            <div className="text-[20px] font-bold text-amber-700 tabular-nums mt-0.5">
              {fmtNum(summary.low_stock_count, 0)}
            </div>
          </div>
          <div className="bg-white rounded-xl border border-rose-200 p-3">
            <div className="text-[12px] text-rose-700">Stok Habis</div>
            <div className="text-[20px] font-bold text-rose-700 tabular-nums mt-0.5">
              {fmtNum(summary.out_of_stock_count, 0)}
            </div>
          </div>
        </div>
      )}

      {/* Toast */}
      {toast && (
        <div
          className={`mb-4 px-3.5 py-2.5 rounded-lg text-[13px] font-medium flex items-center justify-between border ${
            toast.type === 'success'
              ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
              : 'bg-rose-50 text-rose-800 border-rose-200'
          }`}
        >
          <span>{toast.text}</span>
          <button type="button" onClick={() => setToast(null)}>
            <X className="w-4 h-4" />
          </button>
        </div>
      )}

      <div className="mb-3 px-3.5 py-2.5 rounded-xl bg-teal-50/70 border border-teal-200 text-[12px] text-teal-900 flex items-center justify-between gap-2">
        <span>
          <strong>Panduan UMKM:</strong> Kulakan dari supplier? Catat lewat menu <strong>Pembelian</strong> agar stok & modal otomatis masuk. Menu di bawah ini untuk cek saldo, koreksi rusak/hilang, transfer antar gudang, atau hitung fisik.
        </span>
      </div>

      {/* Scrollable Compact Tabs */}
      <div className="flex gap-1.5 overflow-x-auto pb-1 mb-4">
        {(
          [
            { key: 'balances', label: 'Stok Produk', icon: Package },
            { key: 'ledger', label: 'Riwayat Stok', icon: History },
            { key: 'stock_in', label: 'Stok Masuk', icon: ArrowDownLeft },
            { key: 'stock_out', label: 'Stok Keluar', icon: ArrowUpRight },
            { key: 'transfers', label: 'Transfer Gudang', icon: ArrowLeftRight },
            { key: 'adjustments', label: 'Penyesuaian', icon: Sliders },
            { key: 'opname', label: 'Hitung Fisik', icon: ClipboardCheck },
            { key: 'minimum', label: 'Stok Minimum', icon: AlertTriangle },
          ] as const
        ).map((t) => {
          const Icon = t.icon;
          const active = tab === t.key;
          return (
            <button
              key={t.key}
              type="button"
              onClick={() => setTab(t.key)}
              className={`shrink-0 h-10 px-3 rounded-lg text-[13px] font-medium inline-flex items-center gap-1.5 border transition ${
                active
                  ? 'bg-teal-600 text-white border-teal-600'
                  : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-100'
              }`}
            >
              <Icon className="w-4 h-4" />
              <span>{t.label}</span>
            </button>
          );
        })}
      </div>

      {/* TAB: BALANCES */}
      {tab === 'balances' && (
        <div className="bg-white rounded-xl border border-slate-200 overflow-hidden">
          <div className="p-3 border-b border-slate-200 flex flex-col sm:flex-row gap-2">
            <div className="relative flex-1">
              <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
              <input
                type="text"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                placeholder="Cari produk atau SKU..."
                className="w-full h-10 pl-9 pr-3 rounded-lg border border-slate-300 text-[14px]"
              />
            </div>
            <select
              value={filterStatus}
              onChange={(e) => setFilterStatus(e.target.value as any)}
              className="h-10 px-3 rounded-lg border border-slate-300 text-[14px] bg-white"
            >
              <option value="all">Semua Status Stok</option>
              <option value="normal">Normal</option>
              <option value="low_stock">Stok Menipis</option>
              <option value="out_of_stock">Stok Habis</option>
            </select>
          </div>

          {loading ? (
            <div className="p-8 text-center text-[14px] text-slate-500">Memuat saldo stok...</div>
          ) : balances.length === 0 ? (
            <div className="p-8 text-center text-[14px] text-slate-500">Belum ada data saldo stok.</div>
          ) : (
            <>
              <div className="hidden md:block overflow-x-auto">
                <table className="w-full text-left border-collapse">
                  <thead>
                    <tr className="bg-slate-50 border-b border-slate-200 text-[12px] font-semibold text-slate-600">
                      <th className="py-2.5 px-3">Produk / SKU</th>
                      <th className="py-2.5 px-3">Gudang</th>
                      <th className="py-2.5 px-3 text-right">Saldo</th>
                      {canViewCost && <th className="py-2.5 px-3 text-right">MAC (Rata-Rata)</th>}
                      {canViewCost && <th className="py-2.5 px-3 text-right">Nilai Persediaan</th>}
                      <th className="py-2.5 px-3">Status</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100 text-[14px]">
                    {balances.map((b) => (
                      <tr key={b.id} className="hover:bg-slate-50/70">
                        <td className="py-2.5 px-3">
                          <div className="font-medium text-slate-900">{b.product_name}</div>
                          <div className="text-[12px] text-slate-500 font-mono">
                            {b.sku} • {b.variant_name}
                          </div>
                        </td>
                        <td className="py-2.5 px-3 text-[13px] text-slate-700">{b.warehouse_name}</td>
                        <td className="py-2.5 px-3 text-right font-semibold tabular-nums">
                          {fmtNum(b.on_hand_qty)} {b.unit_symbol || ''}
                        </td>
                        {canViewCost && (
                          <td className="py-2.5 px-3 text-right tabular-nums text-[13px]">
                            {fmtIdr(b.average_cost)}
                          </td>
                        )}
                        {canViewCost && (
                          <td className="py-2.5 px-3 text-right tabular-nums font-medium text-teal-700">
                            {fmtIdr(b.inventory_value)}
                          </td>
                        )}
                        <td className="py-2.5 px-3">
                          <span
                            className={`inline-flex px-2 py-0.5 rounded-full text-[12px] font-medium ${
                              b.stock_status === 'out_of_stock'
                                ? 'bg-rose-50 text-rose-700'
                                : b.stock_status === 'low_stock'
                                ? 'bg-amber-50 text-amber-700'
                                : 'bg-emerald-50 text-emerald-700'
                            }`}
                          >
                            {b.stock_status === 'out_of_stock'
                              ? 'Habis'
                              : b.stock_status === 'low_stock'
                              ? 'Menipis'
                              : 'Normal'}
                          </span>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>

              <div className="md:hidden divide-y divide-slate-100">
                {balances.map((b) => (
                  <div key={b.id} className="p-3 flex items-center justify-between gap-2">
                    <div className="min-w-0">
                      <div className="font-medium text-[14px] text-slate-900 truncate">{b.product_name}</div>
                      <div className="text-[12px] text-slate-500 truncate">
                        {b.warehouse_name} • {b.sku}
                      </div>
                      {canViewCost && (
                        <div className="text-[12px] text-teal-700 tabular-nums mt-0.5">
                          MAC: {fmtIdr(b.average_cost)} • Nilai: {fmtIdr(b.inventory_value)}
                        </div>
                      )}
                    </div>
                    <div className="text-right shrink-0">
                      <div className="text-[15px] font-bold text-slate-900 tabular-nums">
                        {fmtNum(b.on_hand_qty)} {b.unit_symbol || ''}
                      </div>
                      <span
                        className={`inline-flex px-1.5 py-0.5 rounded text-[11px] font-medium ${
                          b.stock_status === 'out_of_stock'
                            ? 'bg-rose-50 text-rose-700'
                            : b.stock_status === 'low_stock'
                            ? 'bg-amber-50 text-amber-700'
                            : 'bg-emerald-50 text-emerald-700'
                        }`}
                      >
                        {b.stock_status === 'out_of_stock'
                          ? 'Habis'
                          : b.stock_status === 'low_stock'
                          ? 'Menipis'
                          : 'Normal'}
                      </span>
                    </div>
                  </div>
                ))}
              </div>
            </>
          )}
        </div>
      )}

      {/* TAB: LEDGER */}
      {tab === 'ledger' && (
        <div className="bg-white rounded-xl border border-slate-200 overflow-hidden">
          {ledgerRows.length === 0 ? (
            <div className="p-8 text-center text-[14px] text-slate-500">Belum ada histori mutasi stok.</div>
          ) : (
            <div className="divide-y divide-slate-100">
              {ledgerRows.map((row) => (
                <div key={row.id} className="p-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                  <div className="min-w-0">
                    <div className="flex items-center gap-2 flex-wrap">
                      <span className="font-mono text-[12px] font-semibold text-slate-800">{row.transaction_number}</span>
                      <span className="px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-[11px] font-medium">
                        {row.transaction_type}
                      </span>
                      <span className="text-[12px] text-slate-500">{row.warehouse_name}</span>
                    </div>
                    <div className="text-[14px] font-medium text-slate-900 mt-0.5">
                      {row.product_name} ({row.sku})
                    </div>
                    {row.notes && <div className="text-[12px] text-slate-500">{row.notes}</div>}
                  </div>
                  <div className="flex items-center justify-between sm:justify-end gap-3 shrink-0">
                    <div className="text-right tabular-nums">
                      <div
                        className={`text-[14px] font-bold ${
                          Number(row.quantity_delta) >= 0 ? 'text-emerald-700' : 'text-rose-700'
                        }`}
                      >
                        {Number(row.quantity_delta) >= 0 ? '+' : ''}
                        {fmtNum(row.quantity_delta)}
                      </div>
                      <div className="text-[12px] text-slate-500">Saldo: {fmtNum(row.balance_after)}</div>
                      {canViewCost && row.unit_cost !== null && (
                        <div className="text-[11px] text-slate-500">@ {fmtIdr(row.unit_cost)}</div>
                      )}
                    </div>
                    {row.transaction_type !== 'reversal' && !row.reversed_transaction_id && (
                      <button
                        type="button"
                        onClick={async () => {
                          if (!window.confirm(`Buat transaksi reversal untuk ${row.transaction_number}?`)) return;
                          try {
                            await ktipenInventoryService.reverseLedger(row.id, 'Koreksi operasional');
                            notify('success', 'Reversal berhasil diposting.');
                            await Promise.all([loadLedger(), loadOverviewAndBalances()]);
                          } catch (err) {
                            notify('error', extractErr(err, 'Gagal melakukan reversal.'));
                          }
                        }}
                        title="Reversal"
                        className="h-9 px-2.5 rounded-lg border border-slate-300 text-[12px] inline-flex items-center gap-1 hover:bg-slate-100"
                      >
                        <RotateCcw className="w-3.5 h-3.5" />
                        <span>Reverse</span>
                      </button>
                    )}
                  </div>
                </div>
              ))}
            </div>
          )}
        </div>
      )}

      {/* TAB: STOCK IN / OPENING STOCK */}
      {tab === 'stock_in' && (
        <form onSubmit={handleStockInSubmit} className="bg-white rounded-xl border border-slate-200 p-4 max-w-xl space-y-3">
          <div className="flex gap-2">
            <button
              type="button"
              onClick={() => setInMode('stock_in')}
              className={`flex-1 h-10 rounded-lg text-[13px] font-medium border ${
                inMode === 'stock_in' ? 'bg-teal-600 text-white border-teal-600' : 'bg-white text-slate-700 border-slate-300'
              }`}
            >
              Stok Masuk
            </button>
            <button
              type="button"
              onClick={() => setInMode('opening_stock')}
              className={`flex-1 h-10 rounded-lg text-[13px] font-medium border ${
                inMode === 'opening_stock' ? 'bg-teal-600 text-white border-teal-600' : 'bg-white text-slate-700 border-slate-300'
              }`}
            >
              Stok Awal (Opening Stock)
            </button>
          </div>
          <div>
            <label className="block text-[13px] font-medium text-slate-700 mb-1">Gudang *</label>
            <select value={inWhId} onChange={(e) => setInWhId(e.target.value)} required className="w-full h-10 px-3 rounded-lg border border-slate-300 bg-white text-[14px]">
              <option value="">Pilih Gudang</option>
              {warehouses.map((w) => (
                <option key={w.id} value={w.id}>{w.name} ({w.code})</option>
              ))}
            </select>
          </div>
          <div>
            <label className="block text-[13px] font-medium text-slate-700 mb-1">Produk / Varian *</label>
            <select value={inVariantId} onChange={(e) => { setInVariantId(e.target.value); setInUnitId(''); }} required className="w-full h-10 px-3 rounded-lg border border-slate-300 bg-white text-[14px]">
              <option value="">Pilih Produk Barang</option>
              {goodsVariants.map((g) => (
                <option key={g.variant.id} value={g.variant.id}>{g.label}</option>
              ))}
            </select>
          </div>
          <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div>
              <label className="block text-[13px] font-medium text-slate-700 mb-1">Jumlah *</label>
              <input type="number" step="any" min="0.0001" required value={inQty} onChange={(e) => setInQty(e.target.value)} className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px] tabular-nums" />
            </div>
            <div>
              <label className="block text-[13px] font-medium text-slate-700 mb-1">Satuan</label>
              <select value={inUnitId} onChange={(e) => setInUnitId(e.target.value)} className="w-full h-10 px-2.5 rounded-lg border border-slate-300 bg-white text-[14px]">
                <option value="">{selectedInProduct?.base_unit?.symbol || 'Satuan Dasar'}</option>
                {(selectedInProduct?.unit_conversions || []).map((c) => (
                  <option key={c.id} value={c.unit_id}>
                    {c.unit?.symbol} (1 = {Number(c.conversion_factor)} {selectedInProduct?.base_unit?.symbol})
                  </option>
                ))}
              </select>
            </div>
            <div>
              <label className="block text-[13px] font-medium text-slate-700 mb-1">Harga Modal (Rp) *</label>
              <input type="text" inputMode="numeric" required value={inCost} onChange={(e) => setInCost(parseIdrInput(e.target.value))} className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px] tabular-nums" placeholder="0" />
            </div>
          </div>
          <div>
            <label className="block text-[13px] font-medium text-slate-700 mb-1">Catatan</label>
            <input type="text" value={inNotes} onChange={(e) => setInNotes(e.target.value)} className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px]" placeholder="Opsional" />
          </div>
          <button type="submit" className="h-10 px-4 rounded-lg bg-teal-600 hover:bg-teal-700 text-white text-[14px] font-medium">
            {inMode === 'opening_stock' ? 'Simpan Stok Awal' : 'Catat Stok Masuk'}
          </button>
        </form>
      )}

      {/* TAB: STOCK OUT */}
      {tab === 'stock_out' && (
        <form onSubmit={handleStockOutSubmit} className="bg-white rounded-xl border border-slate-200 p-4 max-w-xl space-y-3">
          <div>
            <label className="block text-[13px] font-medium text-slate-700 mb-1">Gudang *</label>
            <select value={outWhId} onChange={(e) => setOutWhId(e.target.value)} required className="w-full h-10 px-3 rounded-lg border border-slate-300 bg-white text-[14px]">
              <option value="">Pilih Gudang</option>
              {warehouses.map((w) => (
                <option key={w.id} value={w.id}>{w.name} ({w.code})</option>
              ))}
            </select>
          </div>
          <div>
            <label className="block text-[13px] font-medium text-slate-700 mb-1">Produk / Varian *</label>
            <select value={outVariantId} onChange={(e) => { setOutVariantId(e.target.value); setOutUnitId(''); }} required className="w-full h-10 px-3 rounded-lg border border-slate-300 bg-white text-[14px]">
              <option value="">Pilih Produk Barang</option>
              {goodsVariants.map((g) => (
                <option key={g.variant.id} value={g.variant.id}>{g.label}</option>
              ))}
            </select>
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-[13px] font-medium text-slate-700 mb-1">Jumlah Keluar *</label>
              <input type="number" step="any" min="0.0001" required value={outQty} onChange={(e) => setOutQty(e.target.value)} className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px] tabular-nums" />
            </div>
            <div>
              <label className="block text-[13px] font-medium text-slate-700 mb-1">Satuan</label>
              <select value={outUnitId} onChange={(e) => setOutUnitId(e.target.value)} className="w-full h-10 px-2.5 rounded-lg border border-slate-300 bg-white text-[14px]">
                <option value="">{selectedOutProduct?.base_unit?.symbol || 'Satuan Dasar'}</option>
                {(selectedOutProduct?.unit_conversions || []).map((c) => (
                  <option key={c.id} value={c.unit_id}>
                    {c.unit?.symbol} (1 = {Number(c.conversion_factor)} {selectedOutProduct?.base_unit?.symbol})
                  </option>
                ))}
              </select>
            </div>
          </div>
          <div>
            <label className="block text-[13px] font-medium text-slate-700 mb-1">Catatan</label>
            <input type="text" value={outNotes} onChange={(e) => setOutNotes(e.target.value)} className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px]" />
          </div>
          <button type="submit" className="h-10 px-4 rounded-lg bg-teal-600 hover:bg-teal-700 text-white text-[14px] font-medium">
            Catat Stok Keluar
          </button>
        </form>
      )}

      {/* TAB: TRANSFERS */}
      {tab === 'transfers' && (
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
          <form onSubmit={handleCreateTransfer} className="bg-white rounded-xl border border-slate-200 p-4 space-y-3 h-fit">
            <h2 className="text-[16px] font-bold text-slate-900">Buat Transfer Gudang</h2>
            <select value={trfSrcId} onChange={(e) => setTrfSrcId(e.target.value)} required className="w-full h-10 px-3 rounded-lg border border-slate-300 bg-white text-[14px]">
              <option value="">Gudang Asal</option>
              {warehouses.map((w) => <option key={w.id} value={w.id}>{w.name}</option>)}
            </select>
            <select value={trfDstId} onChange={(e) => setTrfDstId(e.target.value)} required className="w-full h-10 px-3 rounded-lg border border-slate-300 bg-white text-[14px]">
              <option value="">Gudang Tujuan</option>
              {warehouses.map((w) => <option key={w.id} value={w.id}>{w.name}</option>)}
            </select>
            <select value={trfVariantId} onChange={(e) => setTrfVariantId(e.target.value)} required className="w-full h-10 px-3 rounded-lg border border-slate-300 bg-white text-[14px]">
              <option value="">Pilih Produk</option>
              {goodsVariants.map((g) => <option key={g.variant.id} value={g.variant.id}>{g.label}</option>)}
            </select>
            <input type="number" step="any" min="0.0001" required placeholder="Jumlah (satuan dasar)" value={trfQty} onChange={(e) => setTrfQty(e.target.value)} className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px] tabular-nums" />
            <input type="text" placeholder="Catatan transfer" value={trfNotes} onChange={(e) => setTrfNotes(e.target.value)} className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px]" />
            <button type="submit" className="w-full h-10 rounded-lg bg-teal-600 text-white text-[14px] font-medium">Simpan Draft Transfer</button>
          </form>

          <div className="lg:col-span-2 bg-white rounded-xl border border-slate-200 divide-y divide-slate-100">
            {transfers.length === 0 ? (
              <div className="p-8 text-center text-[14px] text-slate-500">Belum ada dokumen transfer.</div>
            ) : (
              transfers.map((tr) => (
                <div key={tr.id} className="p-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                  <div>
                    <div className="flex items-center gap-2">
                      <span className="font-mono text-[13px] font-bold">{tr.transfer_number}</span>
                      <span className={`px-2 py-0.5 rounded-full text-[11px] font-medium ${tr.status === 'posted' ? 'bg-emerald-50 text-emerald-700' : tr.status === 'cancelled' ? 'bg-slate-100 text-slate-500' : 'bg-amber-50 text-amber-700'}`}>
                        {tr.status}
                      </span>
                    </div>
                    <div className="text-[13px] text-slate-700 mt-0.5">
                      {tr.source_warehouse?.name} → {tr.destination_warehouse?.name}
                    </div>
                  </div>
                  {tr.status === 'draft' && (
                    <div className="flex gap-1.5">
                      <button
                        type="button"
                        onClick={async () => {
                          try {
                            await ktipenInventoryService.postTransfer(tr.id);
                            notify('success', 'Transfer berhasil diposting.');
                            await Promise.all([loadTransfers(), loadOverviewAndBalances()]);
                          } catch (err) {
                            notify('error', extractErr(err, 'Gagal memposting transfer.'));
                          }
                        }}
                        className="h-9 px-3 rounded-lg bg-teal-600 text-white text-[13px] font-medium inline-flex items-center gap-1"
                      >
                        <CheckCircle2 className="w-4 h-4" /> Posting
                      </button>
                      <button
                        type="button"
                        onClick={async () => {
                          try {
                            await ktipenInventoryService.cancelTransfer(tr.id);
                            notify('success', 'Draft transfer dibatalkan.');
                            await loadTransfers();
                          } catch (err) {
                            notify('error', extractErr(err, 'Gagal membatalkan transfer.'));
                          }
                        }}
                        className="h-9 px-3 rounded-lg border border-slate-300 text-[13px]"
                      >
                        Batal
                      </button>
                    </div>
                  )}
                </div>
              ))
            )}
          </div>
        </div>
      )}

      {/* TAB: ADJUSTMENTS */}
      {tab === 'adjustments' && (
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
          <form onSubmit={handleCreateAdjustment} className="bg-white rounded-xl border border-slate-200 p-4 space-y-3 h-fit">
            <h2 className="text-[16px] font-bold text-slate-900">Buat Penyesuaian Stok</h2>
            <select value={adjWhId} onChange={(e) => setAdjWhId(e.target.value)} required className="w-full h-10 px-3 rounded-lg border border-slate-300 bg-white text-[14px]">
              <option value="">Pilih Gudang</option>
              {warehouses.map((w) => <option key={w.id} value={w.id}>{w.name}</option>)}
            </select>
            <select value={adjVariantId} onChange={(e) => setAdjVariantId(e.target.value)} required className="w-full h-10 px-3 rounded-lg border border-slate-300 bg-white text-[14px]">
              <option value="">Pilih Produk</option>
              {goodsVariants.map((g) => <option key={g.variant.id} value={g.variant.id}>{g.label}</option>)}
            </select>
            <div className="grid grid-cols-2 gap-2">
              <select value={adjDir} onChange={(e) => setAdjDir(e.target.value as 'in' | 'out')} className="h-10 px-2.5 rounded-lg border border-slate-300 bg-white text-[14px]">
                <option value="out">Kurang (-)</option>
                <option value="in">Tambah (+)</option>
              </select>
              <input type="number" step="any" min="0.0001" required placeholder="Jumlah" value={adjQty} onChange={(e) => setAdjQty(e.target.value)} className="h-10 px-3 rounded-lg border border-slate-300 text-[14px] tabular-nums" />
            </div>
            {adjDir === 'in' && (
              <input type="text" inputMode="numeric" placeholder="Harga modal satuan (Rp)" value={adjCost} onChange={(e) => setAdjCost(parseIdrInput(e.target.value))} className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px] tabular-nums" />
            )}
            <input type="text" required placeholder="Alasan (mis. Barang rusak)" value={adjReason} onChange={(e) => setAdjReason(e.target.value)} className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px]" />
            <button type="submit" className="w-full h-10 rounded-lg bg-teal-600 text-white text-[14px] font-medium">Simpan Draft Penyesuaian</button>
          </form>

          <div className="lg:col-span-2 bg-white rounded-xl border border-slate-200 divide-y divide-slate-100">
            {adjustments.length === 0 ? (
              <div className="p-8 text-center text-[14px] text-slate-500">Belum ada penyesuaian stok.</div>
            ) : (
              adjustments.map((adj) => (
                <div key={adj.id} className="p-3 flex items-center justify-between gap-2">
                  <div>
                    <div className="flex items-center gap-2">
                      <span className="font-mono text-[13px] font-bold">{adj.adjustment_number}</span>
                      <span className={`px-2 py-0.5 rounded-full text-[11px] font-medium ${adj.status === 'posted' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700'}`}>
                        {adj.status}
                      </span>
                    </div>
                    <div className="text-[13px] text-slate-700">{adj.warehouse?.name} • {adj.reason}</div>
                  </div>
                  {adj.status === 'draft' && (
                    <button
                      type="button"
                      onClick={async () => {
                        try {
                          await ktipenInventoryService.postAdjustment(adj.id);
                          notify('success', 'Penyesuaian stok diposting.');
                          await Promise.all([loadAdjustments(), loadOverviewAndBalances()]);
                        } catch (err) {
                          notify('error', extractErr(err, 'Gagal memposting penyesuaian.'));
                        }
                      }}
                      className="h-9 px-3 rounded-lg bg-teal-600 text-white text-[13px] font-medium"
                    >
                      Posting
                    </button>
                  )}
                </div>
              ))
            )}
          </div>
        </div>
      )}

      {/* TAB: STOCK OPNAME */}
      {tab === 'opname' && (
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
          <form onSubmit={handleCreateOpname} className="bg-white rounded-xl border border-slate-200 p-4 space-y-3 h-fit">
            <h2 className="text-[16px] font-bold text-slate-900">Buat Draft Stock Opname</h2>
            <select value={opWhId} onChange={(e) => setOpWhId(e.target.value)} required className="w-full h-10 px-3 rounded-lg border border-slate-300 bg-white text-[14px]">
              <option value="">Pilih Gudang</option>
              {warehouses.map((w) => <option key={w.id} value={w.id}>{w.name}</option>)}
            </select>
            <select value={opVariantId} onChange={(e) => setOpVariantId(e.target.value)} required className="w-full h-10 px-3 rounded-lg border border-slate-300 bg-white text-[14px]">
              <option value="">Pilih Produk</option>
              {goodsVariants.map((g) => <option key={g.variant.id} value={g.variant.id}>{g.label}</option>)}
            </select>
            <input type="number" step="any" min="0" required placeholder="Hasil hitung fisik" value={opCounted} onChange={(e) => setOpCounted(e.target.value)} className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px] tabular-nums" />
            <input type="text" placeholder="Catatan opname" value={opNotes} onChange={(e) => setOpNotes(e.target.value)} className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px]" />
            <button type="submit" className="w-full h-10 rounded-lg bg-teal-600 text-white text-[14px] font-medium">Simpan Draft Opname</button>
          </form>

          <div className="lg:col-span-2 bg-white rounded-xl border border-slate-200 divide-y divide-slate-100">
            {opnames.length === 0 ? (
              <div className="p-8 text-center text-[14px] text-slate-500">Belum ada dokumen stock opname.</div>
            ) : (
              opnames.map((op) => (
                <div key={op.id} className="p-3 flex items-center justify-between gap-2">
                  <div>
                    <div className="flex items-center gap-2">
                      <span className="font-mono text-[13px] font-bold">{op.opname_number}</span>
                      <span className={`px-2 py-0.5 rounded-full text-[11px] font-medium ${op.status === 'posted' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700'}`}>
                        {op.status}
                      </span>
                    </div>
                    <div className="text-[13px] text-slate-700">{op.warehouse?.name} • {op.items?.length || 0} item</div>
                  </div>
                  {op.status === 'draft' && (
                    <button
                      type="button"
                      onClick={async () => {
                        try {
                          await ktipenInventoryService.postOpname(op.id);
                          notify('success', 'Stock opname berhasil diposting.');
                          await Promise.all([loadOpnames(), loadOverviewAndBalances()]);
                        } catch (err) {
                          notify('error', extractErr(err, 'Gagal memposting opname.'));
                        }
                      }}
                      className="h-9 px-3 rounded-lg bg-teal-600 text-white text-[13px] font-medium"
                    >
                      Posting Opname
                    </button>
                  )}
                </div>
              ))
            )}
          </div>
        </div>
      )}

      {/* TAB: MINIMUM STOCK */}
      {tab === 'minimum' && (
        <div className="bg-white rounded-xl border border-slate-200 divide-y divide-slate-100">
          {balances.length === 0 ? (
            <div className="p-8 text-center text-[14px] text-slate-500">Belum ada saldo stok untuk diatur batas minimumnya.</div>
          ) : (
            balances.map((b) => (
              <div key={b.id} className="p-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <div>
                  <div className="font-medium text-[14px] text-slate-900">{b.product_name} ({b.sku})</div>
                  <div className="text-[12px] text-slate-500">
                    {b.warehouse_name} • Saldo: <strong className="tabular-nums">{fmtNum(b.on_hand_qty)}</strong> {b.unit_symbol || ''}
                  </div>
                </div>
                <div className="flex items-center gap-2">
                  <input
                    type="number"
                    min="0"
                    step="any"
                    value={minEdits[b.id] ?? String(Number(b.min_stock_qty))}
                    onChange={(e) => setMinEdits((prev) => ({ ...prev, [b.id]: e.target.value }))}
                    className="w-24 h-10 px-2.5 rounded-lg border border-slate-300 text-[14px] tabular-nums"
                  />
                  <button
                    type="button"
                    onClick={() => handleSaveMinStock(b)}
                    className="h-10 px-3 rounded-lg bg-teal-600 text-white text-[13px] font-medium"
                  >
                    Simpan
                  </button>
                </div>
              </div>
            ))
          )}
        </div>
      )}
    </div>
  );
};
