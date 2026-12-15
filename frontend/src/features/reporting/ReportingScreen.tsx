import React, { useCallback, useEffect, useState } from 'react';
import {
  AlertTriangle,
  ArrowDownRight,
  ArrowRight,
  ArrowUpRight,
  BarChart3,
  Clock,
  Download,
  Package,
  Printer,
  Receipt,
  RefreshCw,
  ShoppingBag,
  TrendingUp,
  Truck,
} from 'lucide-react';
import {
  ktipenReportingService,
  type DashboardReportData,
  type MetricComparison,
  type ReportFilterParams,
  type ReportPreset,
} from '../../services/api/ktipenReportingService';
import { organizationService, type BranchItem, type WarehouseItem } from '../../services/api/organizationService';

type ReportTab = 'sales' | 'profit' | 'products' | 'inventory' | 'procurement' | 'expenses' | 'shifts';

interface ReportingScreenProps {
  mode?: 'dashboard' | 'reports';
  onOpenReports?: () => void;
}

const fmtIdr = (val: number | string | null | undefined): string => {
  if (val === null || val === undefined) return 'Disembunyikan';
  const n = Number(val);
  if (!Number.isFinite(n)) return 'Rp 0';
  return 'Rp ' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Math.round(n));
};

const fmtNum = (val: number | string | null | undefined): string => {
  const n = Number(val ?? 0);
  if (!Number.isFinite(n)) return '0';
  return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(n);
};

const fmtDate = (val?: string | null): string => {
  if (!val) return '-';
  const d = new Date(val);
  if (Number.isNaN(d.getTime())) return String(val).slice(0, 10);
  return d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
};

const fmtDateTime = (val?: string | null): string => {
  if (!val) return '-';
  const d = new Date(val);
  if (Number.isNaN(d.getTime())) return String(val);
  return d.toLocaleString('id-ID', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' });
};

const extractErr = (err: any, fallback: string): string => {
  const data = err?.response?.data;
  if (err?.response?.status === 403) return 'Anda tidak memiliki izin untuk melihat laporan ini.';
  return data?.detail || data?.message || fallback;
};

const DeltaBadge: React.FC<{ metric: MetricComparison | null | undefined }> = ({ metric }) => {
  if (!metric || metric.delta_percent === null) {
    return <span className="text-[11px] font-medium text-slate-400">— vs periode lalu</span>;
  }
  const color =
    metric.sentiment === 'positive'
      ? 'text-emerald-700 bg-emerald-50'
      : metric.sentiment === 'negative'
      ? 'text-rose-700 bg-rose-50'
      : 'text-slate-600 bg-slate-100';
  return (
    <span className={`inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded text-[11px] font-semibold tabular-nums ${color}`}>
      {metric.direction === 'up' && <ArrowUpRight className="w-3 h-3" />}
      {metric.direction === 'down' && <ArrowDownRight className="w-3 h-3" />}
      {metric.delta_percent > 0 ? `+${metric.delta_percent}%` : `${metric.delta_percent}%`}
    </span>
  );
};

const MiniBarChart: React.FC<{ data: Array<{ label: string; value: number }> }> = ({ data }) => {
  if (!data.length) {
    return <div className="h-36 flex items-center justify-center text-[13px] text-slate-400">Belum ada data tren pada periode ini.</div>;
  }
  const max = Math.max(...data.map((d) => Math.max(0, d.value)), 1);
  return (
    <div className="w-full overflow-x-auto">
      <div className="flex items-end gap-1.5 h-36 min-w-[260px] pt-4 pb-1 px-1">
        {data.map((d) => {
          const pct = Math.max(4, Math.round((Math.max(0, d.value) / max) * 100));
          return (
            <div key={d.label} className="flex-1 min-w-[28px] flex flex-col items-center gap-1 group">
              <div className="w-full flex items-end justify-center h-24">
                <div
                  className="w-full max-w-[34px] rounded-t-md bg-teal-600/90 group-hover:bg-teal-700 transition-all"
                  style={{ height: `${pct}%` }}
                  title={`${d.label}: ${fmtIdr(d.value)}`}
                />
              </div>
              <span className="text-[10px] text-slate-500 truncate max-w-full">{d.label}</span>
            </div>
          );
        })}
      </div>
    </div>
  );
};

export const ReportingScreen: React.FC<ReportingScreenProps> = ({ mode = 'reports', onOpenReports }) => {
  const [activeTab, setActiveTab] = useState<ReportTab>('sales');
  const [preset, setPreset] = useState<ReportPreset>(mode === 'dashboard' ? 'today' : 'last_30_days');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');
  const [branchId, setBranchId] = useState('');
  const [warehouseId, setWarehouseId] = useState('');
  const [stockSubTab, setStockSubTab] = useState<'balances' | 'movements'>('balances');
  const [productSort, setProductSort] = useState<'quantity' | 'sales' | 'profit'>('quantity');
  const [page, setPage] = useState(1);

  const [branches, setBranches] = useState<BranchItem[]>([]);
  const [warehouses, setWarehouses] = useState<WarehouseItem[]>([]);

  const [loading, setLoading] = useState(false);
  const [exporting, setExporting] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const [dashboardData, setDashboardData] = useState<DashboardReportData | null>(null);
  const [reportData, setReportData] = useState<any>(null);

  useEffect(() => {
    setPreset(mode === 'dashboard' ? 'today' : 'last_30_days');
    setPage(1);
  }, [mode]);

  useEffect(() => {
    Promise.all([
      organizationService.listBranches().catch(() => []),
      organizationService.listWarehouses().catch(() => []),
    ]).then(([b, w]) => {
      setBranches(Array.isArray(b) ? b : []);
      setWarehouses(Array.isArray(w) ? w : []);
    });
  }, []);

  const buildParams = useCallback((): ReportFilterParams => {
    const p: ReportFilterParams = { preset, page, per_page: 15 };
    if (preset === 'custom') {
      if (dateFrom) p.date_from = dateFrom;
      if (dateTo) p.date_to = dateTo;
    }
    if (branchId) p.branch_id = branchId;
    if (warehouseId && (activeTab === 'inventory' || activeTab === 'procurement')) {
      p.warehouse_id = warehouseId;
    }
    if (activeTab === 'products') {
      p.sort_by = productSort;
    }
    return p;
  }, [preset, dateFrom, dateTo, branchId, warehouseId, activeTab, productSort, page]);

  const loadData = useCallback(async () => {
    setLoading(true);
    setError(null);
    if (mode === 'reports') setReportData(null);
    const params = buildParams();
    try {
      if (mode === 'dashboard') {
        const res = await ktipenReportingService.getDashboard(params);
        setDashboardData(res);
      } else {
        let res: any;
        if (activeTab === 'sales') res = await ktipenReportingService.getSales(params);
        else if (activeTab === 'profit') res = await ktipenReportingService.getProfit(params);
        else if (activeTab === 'products') res = await ktipenReportingService.getProducts(params);
        else if (activeTab === 'inventory') {
          res = stockSubTab === 'movements'
            ? await ktipenReportingService.getInventoryMovements(params)
            : await ktipenReportingService.getInventory(params);
        } else if (activeTab === 'procurement') res = await ktipenReportingService.getProcurement(params);
        else if (activeTab === 'expenses') res = await ktipenReportingService.getExpenses(params);
        else res = await ktipenReportingService.getShifts(params);
        setReportData(res);
      }
    } catch (err) {
      setError(extractErr(err, 'Gagal memuat data laporan.'));
      if (mode === 'dashboard') setDashboardData(null);
      else setReportData(null);
    } finally {
      setLoading(false);
    }
  }, [mode, activeTab, stockSubTab, buildParams]);

  useEffect(() => {
    loadData();
  }, [loadData]);

  const handleExport = async () => {
    setExporting(true);
    try {
      await ktipenReportingService.exportCsv(activeTab, buildParams());
    } catch (err) {
      setError(extractErr(err, 'Gagal mengekspor CSV.'));
    } finally {
      setExporting(false);
    }
  };

  const tabs: Array<{ id: ReportTab; label: string; icon: React.ReactNode }> = [
    { id: 'sales', label: 'Penjualan', icon: <BarChart3 className="w-4 h-4" /> },
    { id: 'profit', label: 'Laba Kotor', icon: <TrendingUp className="w-4 h-4" /> },
    { id: 'products', label: 'Produk', icon: <ShoppingBag className="w-4 h-4" /> },
    { id: 'inventory', label: 'Persediaan', icon: <Package className="w-4 h-4" /> },
    { id: 'procurement', label: 'Pembelian', icon: <Truck className="w-4 h-4" /> },
    { id: 'expenses', label: 'Pengeluaran', icon: <Receipt className="w-4 h-4" /> },
    { id: 'shifts', label: 'Shift Kasir', icon: <Clock className="w-4 h-4" /> },
  ];

  const pagination =
    reportData?.transactions?.pagination ||
    reportData?.items?.pagination ||
    reportData?.pagination ||
    reportData?.purchases?.pagination ||
    reportData?.expenses?.pagination ||
    reportData?.shifts?.pagination;

  return (
    <div className="min-h-full bg-slate-50 px-3 py-4 sm:px-6 sm:py-5 max-w-full overflow-x-hidden">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5 mb-4">
        <div>
          <h1 className="text-[20px] font-bold text-slate-900">
            {mode === 'dashboard' ? 'Beranda Operasional' : 'Laporan Usaha KTipen'}
          </h1>
          <p className="text-[13px] text-slate-500 mt-0.5">
            {mode === 'dashboard'
              ? 'Ringkasan performa penjualan, laba kotor, pengeluaran, dan peringatan stok harian'
              : 'Analisis data transaksi aktual penjualan, HPP snapshot, persediaan MAC, pembelian, pengeluaran & shift'}
          </p>
        </div>
        <div className="flex items-center gap-2 shrink-0">
          {mode === 'dashboard' && onOpenReports && (
            <button
              type="button"
              onClick={onOpenReports}
              className="h-10 px-3.5 rounded-lg bg-teal-600 hover:bg-teal-700 text-white text-[13px] font-medium inline-flex items-center gap-1.5 whitespace-nowrap"
            >
              Lihat Semua Laporan <ArrowRight className="w-4 h-4" />
            </button>
          )}
          {mode === 'reports' && (
            <>
              <button
                type="button"
                onClick={() => window.print()}
                className="h-10 px-3 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-[13px] font-medium inline-flex items-center gap-1.5 whitespace-nowrap"
              >
                <Printer className="w-4 h-4" /> Cetak
              </button>
              <button
                type="button"
                onClick={handleExport}
                disabled={exporting || loading}
                className="h-10 px-3.5 rounded-lg bg-teal-600 hover:bg-teal-700 disabled:opacity-50 text-white text-[13px] font-medium inline-flex items-center gap-1.5 whitespace-nowrap"
              >
                <Download className="w-4 h-4" /> {exporting ? 'Mengekspor...' : 'Ekspor CSV'}
              </button>
            </>
          )}
        </div>
      </div>

      {/* Global Filter Bar */}
      <div className="bg-white rounded-xl border border-slate-200 p-3 mb-4 flex flex-wrap items-center gap-2">
        <select
          aria-label="Filter Periode"
          value={preset}
          onChange={(e) => {
            setPreset(e.target.value as ReportPreset);
            setPage(1);
          }}
          className="h-10 px-3 rounded-lg border border-slate-300 bg-white text-[13px] font-medium text-slate-700"
        >
          <option value="today">Hari Ini</option>
          <option value="yesterday">Kemarin</option>
          <option value="last_7_days">7 Hari Terakhir</option>
          <option value="last_30_days">30 Hari Terakhir</option>
          <option value="this_month">Bulan Ini</option>
          <option value="last_month">Bulan Lalu</option>
          <option value="custom">Rentang Kustom</option>
        </select>

        {preset === 'custom' && (
          <div className="flex flex-wrap items-center gap-1.5">
            <input
              type="date"
              value={dateFrom}
              onChange={(e) => {
                setDateFrom(e.target.value);
                setPage(1);
              }}
              className="h-10 px-2.5 rounded-lg border border-slate-300 text-[13px]"
            />
            <span className="text-[12px] text-slate-400">s/d</span>
            <input
              type="date"
              value={dateTo}
              onChange={(e) => {
                setDateTo(e.target.value);
                setPage(1);
              }}
              className="h-10 px-2.5 rounded-lg border border-slate-300 text-[13px]"
            />
          </div>
        )}

        <select
          aria-label="Filter Cabang"
          value={branchId}
          onChange={(e) => {
            setBranchId(e.target.value);
            setPage(1);
          }}
          className="h-10 px-3 rounded-lg border border-slate-300 bg-white text-[13px] text-slate-700"
        >
          <option value="">Semua Cabang</option>
          {branches.map((b) => (
            <option key={b.id} value={b.id}>{b.name}</option>
          ))}
        </select>

        {mode === 'reports' && (activeTab === 'inventory' || activeTab === 'procurement') && (
          <select
            aria-label="Filter Gudang"
            value={warehouseId}
            onChange={(e) => {
              setWarehouseId(e.target.value);
              setPage(1);
            }}
            className="h-10 px-3 rounded-lg border border-slate-300 bg-white text-[13px] text-slate-700"
          >
            <option value="">Semua Gudang</option>
            {warehouses.map((w) => (
              <option key={w.id} value={w.id}>{w.name}</option>
            ))}
          </select>
        )}

        <button
          type="button"
          onClick={loadData}
          disabled={loading}
          className="h-10 px-3 rounded-lg border border-slate-200 hover:bg-slate-50 text-slate-600 text-[13px] inline-flex items-center gap-1.5 ml-auto"
        >
          <RefreshCw className={`w-4 h-4 ${loading ? 'animate-spin' : ''}`} /> Muat Ulang
        </button>
      </div>

      {/* Report Tabs (Reports mode only) */}
      {mode === 'reports' && (
        <div className="flex gap-1.5 overflow-x-auto bg-white p-1.5 rounded-xl border border-slate-200 mb-4">
          {tabs.map((t) => (
            <button
              key={t.id}
              type="button"
              onClick={() => {
                setReportData(null);
                setActiveTab(t.id);
                setPage(1);
              }}
              className={`h-10 px-3 rounded-lg text-[13px] font-medium inline-flex items-center gap-1.5 whitespace-nowrap shrink-0 transition-colors ${
                activeTab === t.id ? 'bg-teal-600 text-white' : 'text-slate-600 hover:bg-slate-100'
              }`}
            >
              {t.icon} {t.label}
            </button>
          ))}
        </div>
      )}

      {/* Error State */}
      {error && (
        <div className="mb-4 p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-[13px] flex items-center gap-2">
          <AlertTriangle className="w-4 h-4 shrink-0" />
          <span>{error}</span>
        </div>
      )}

      {/* Loading State */}
      {loading && (
        <div className="bg-white rounded-xl border border-slate-200 p-10 text-center text-[14px] text-slate-500">
          Memuat data laporan...
        </div>
      )}

      {/* ==================== DASHBOARD MODE ==================== */}
      {!loading && !error && mode === 'dashboard' && dashboardData && (
        <div className="space-y-4">
          {/* Primary KPIs */}
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            <div className="bg-white rounded-xl border border-slate-200 p-3.5">
              <div className="text-[12px] font-medium text-slate-500">Penjualan Bersih</div>
              <div className="text-[20px] font-bold text-slate-900 tabular-nums mt-1">{fmtIdr(dashboardData.kpis.sales.current)}</div>
              <div className="mt-1.5"><DeltaBadge metric={dashboardData.kpis.sales} /></div>
            </div>
            <div className="bg-white rounded-xl border border-slate-200 p-3.5">
              <div className="text-[12px] font-medium text-slate-500">Estimasi Laba Kotor</div>
              <div className="text-[20px] font-bold text-teal-700 tabular-nums mt-1">
                {dashboardData.kpis.gross_profit ? fmtIdr(dashboardData.kpis.gross_profit.current) : 'Disembunyikan'}
              </div>
              <div className="mt-1.5 flex items-center justify-between gap-2">
                <DeltaBadge metric={dashboardData.kpis.gross_profit} />
                {dashboardData.kpis.gross_profit?.margin_percent !== undefined && (
                  <span className="text-[11px] text-slate-500 tabular-nums">Margin {dashboardData.kpis.gross_profit.margin_percent}%</span>
                )}
              </div>
            </div>
            <div className="bg-white rounded-xl border border-slate-200 p-3.5">
              <div className="text-[12px] font-medium text-slate-500">Jumlah Transaksi</div>
              <div className="text-[20px] font-bold text-slate-900 tabular-nums mt-1">{fmtNum(dashboardData.kpis.transactions_count.current)}</div>
              <div className="mt-1.5 flex items-center justify-between gap-2">
                <DeltaBadge metric={dashboardData.kpis.transactions_count} />
                <span className="text-[11px] text-slate-500 tabular-nums">Rata-rata {fmtIdr(dashboardData.kpis.average_transaction.current)}</span>
              </div>
            </div>
            <div className="bg-white rounded-xl border border-slate-200 p-3.5">
              <div className="text-[12px] font-medium text-slate-500">Total Pengeluaran</div>
              <div className="text-[20px] font-bold text-slate-900 tabular-nums mt-1">{fmtIdr(dashboardData.kpis.expenses.current)}</div>
              <div className="mt-1.5"><DeltaBadge metric={dashboardData.kpis.expenses} /></div>
            </div>
          </div>

          {/* Secondary Operational Strip */}
          <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div className="bg-white rounded-xl border border-slate-200 p-3 flex items-center justify-between">
              <div>
                <div className="text-[12px] text-slate-500">Pembelian Diterima</div>
                <div className="text-[16px] font-bold text-slate-900 tabular-nums mt-0.5">
                  {dashboardData.kpis.purchases ? fmtIdr(dashboardData.kpis.purchases.current) : 'Disembunyikan'}
                </div>
              </div>
              <Truck className="w-5 h-5 text-teal-600 shrink-0" />
            </div>
            <div className="bg-white rounded-xl border border-slate-200 p-3 flex items-center justify-between">
              <div>
                <div className="text-[12px] text-slate-500">Produk Terjual</div>
                <div className="text-[16px] font-bold text-slate-900 tabular-nums mt-0.5">{fmtNum(dashboardData.kpis.items_sold_qty.current)} item</div>
              </div>
              <ShoppingBag className="w-5 h-5 text-teal-600 shrink-0" />
            </div>
            <div className="bg-white rounded-xl border border-slate-200 p-3 flex items-center justify-between">
              <div>
                <div className="text-[12px] text-slate-500">Peringatan Stok</div>
                <div className="text-[16px] font-bold text-amber-700 tabular-nums mt-0.5">
                  {dashboardData.kpis.low_stock_count} menipis • {dashboardData.kpis.out_of_stock_count} habis
                </div>
              </div>
              <AlertTriangle className="w-5 h-5 text-amber-500 shrink-0" />
            </div>
          </div>

          {/* Trend + Top Products */}
          <div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
            <div className="lg:col-span-2 bg-white rounded-xl border border-slate-200 p-4">
              <div className="flex items-center justify-between mb-2">
                <h2 className="text-[15px] font-bold text-slate-900">Tren Penjualan Bersih</h2>
                <span className="text-[12px] text-slate-500">{fmtDate(dashboardData.period.start_date)} – {fmtDate(dashboardData.period.end_date)}</span>
              </div>
              <MiniBarChart
                data={dashboardData.sales_trend.map((d) => ({
                  label: d.date.slice(5),
                  value: d.net_sales,
                }))}
              />
            </div>

            <div className="bg-white rounded-xl border border-slate-200 p-4">
              <h2 className="text-[15px] font-bold text-slate-900 mb-2.5">Produk Terlaris</h2>
              {dashboardData.top_products.length === 0 ? (
                <div className="text-[13px] text-slate-400 py-6 text-center">Belum ada penjualan pada periode ini.</div>
              ) : (
                <div className="divide-y divide-slate-100">
                  {dashboardData.top_products.map((p, idx) => (
                    <div key={`${p.product_id}-${idx}`} className="py-2 flex items-center justify-between gap-2">
                      <div className="min-w-0">
                        <div className="text-[13px] font-semibold text-slate-900 truncate">{p.product_name}</div>
                        <div className="text-[11px] text-slate-500">{fmtNum(p.net_quantity)} terjual</div>
                      </div>
                      <div className="text-[13px] font-bold text-teal-700 tabular-nums shrink-0">{fmtIdr(p.net_sales)}</div>
                    </div>
                  ))}
                </div>
              )}
            </div>
          </div>
        </div>
      )}

      {/* ==================== REPORTS MODE ==================== */}
      {!loading && !error && mode === 'reports' && reportData && (
        <div className="space-y-4">
          {/* TAB 1: SALES */}
          {activeTab === 'sales' && (
            <>
              <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                <div className="bg-white rounded-xl border border-slate-200 p-3.5">
                  <div className="text-[12px] text-slate-500">Penjualan Bersih</div>
                  <div className="text-[18px] font-bold text-teal-700 tabular-nums mt-1">{fmtIdr(reportData.summary.net_sales)}</div>
                </div>
                <div className="bg-white rounded-xl border border-slate-200 p-3.5">
                  <div className="text-[12px] text-slate-500">Transaksi / Rata-rata</div>
                  <div className="text-[18px] font-bold text-slate-900 tabular-nums mt-1">{fmtNum(reportData.summary.transactions_count)} tx</div>
                  <div className="text-[11px] text-slate-500 tabular-nums">{fmtIdr(reportData.summary.average_transaction)} / tx</div>
                </div>
                <div className="bg-white rounded-xl border border-slate-200 p-3.5">
                  <div className="text-[12px] text-slate-500">Tunai / Non-Tunai</div>
                  <div className="text-[14px] font-bold text-slate-900 tabular-nums mt-1">{fmtIdr(reportData.summary.cash_payments_total)}</div>
                  <div className="text-[12px] text-slate-500 tabular-nums">Non-tunai: {fmtIdr(reportData.summary.non_cash_payments_total)}</div>
                </div>
                <div className="bg-white rounded-xl border border-slate-200 p-3.5">
                  <div className="text-[12px] text-slate-500">Diskon / Retur</div>
                  <div className="text-[14px] font-bold text-slate-900 tabular-nums mt-1">Diskon: {fmtIdr(reportData.summary.discount_total)}</div>
                  <div className="text-[12px] text-rose-600 tabular-nums">Retur ({reportData.summary.returns_count}): {fmtIdr(reportData.summary.return_amount)}</div>
                </div>
              </div>

              <div className="bg-white rounded-xl border border-slate-200 p-4">
                <h2 className="text-[15px] font-bold text-slate-900 mb-2">Tren Penjualan Harian</h2>
                <MiniBarChart
                  data={(reportData.daily_trend || []).map((d: any) => ({
                    label: String(d.date).slice(5),
                    value: Number(d.net_sales || 0),
                  }))}
                />
              </div>

              <div className="bg-white rounded-xl border border-slate-200 overflow-hidden">
                <div className="px-4 py-3 border-b border-slate-200 font-bold text-[14px] text-slate-900">Daftar Transaksi Penjualan</div>
                {(reportData.transactions?.items || []).length === 0 ? (
                  <div className="p-8 text-center text-[13px] text-slate-500">Belum ada transaksi penjualan pada periode ini.</div>
                ) : (
                  <>
                    <div className="hidden lg:block overflow-x-auto">
                      <table className="w-full text-left border-collapse">
                        <thead>
                          <tr className="bg-slate-50 border-b border-slate-200 text-[12px] font-semibold text-slate-600">
                            <th className="py-2.5 px-3">Invoice</th>
                            <th className="py-2.5 px-3">Tanggal</th>
                            <th className="py-2.5 px-3">Cabang / Kasir</th>
                            <th className="py-2.5 px-3 text-right">Diskon</th>
                            <th className="py-2.5 px-3 text-right">Grand Total</th>
                            <th className="py-2.5 px-3">Status</th>
                          </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100 text-[13px]">
                          {reportData.transactions.items.map((tx: any) => (
                            <tr key={tx.id} className="hover:bg-slate-50">
                              <td className="py-2.5 px-3 font-mono font-semibold">{tx.invoice_number}</td>
                              <td className="py-2.5 px-3 text-slate-600">{fmtDateTime(tx.sale_date)}</td>
                              <td className="py-2.5 px-3">{tx.branch_name} • {tx.cashier_name}</td>
                              <td className="py-2.5 px-3 text-right tabular-nums">{fmtIdr(tx.discount_amount)}</td>
                              <td className="py-2.5 px-3 text-right font-bold tabular-nums">{fmtIdr(tx.grand_total)}</td>
                              <td className="py-2.5 px-3">
                                <span className={`px-2 py-0.5 rounded-full text-[11px] font-medium ${tx.status === 'voided' ? 'bg-rose-50 text-rose-700' : 'bg-emerald-50 text-emerald-700'}`}>
                                  {tx.status}
                                </span>
                              </td>
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </div>
                    <div className="lg:hidden divide-y divide-slate-100">
                      {reportData.transactions.items.map((tx: any) => (
                        <div key={tx.id} className="p-3 flex items-center justify-between gap-2">
                          <div className="min-w-0">
                            <div className="font-mono text-[13px] font-bold truncate">{tx.invoice_number}</div>
                            <div className="text-[12px] text-slate-500 truncate">{tx.branch_name} • {fmtDateTime(tx.sale_date)}</div>
                          </div>
                          <div className="text-right shrink-0">
                            <div className="text-[14px] font-bold text-teal-700 tabular-nums">{fmtIdr(tx.grand_total)}</div>
                            <span className="text-[11px] text-slate-500">{tx.status}</span>
                          </div>
                        </div>
                      ))}
                    </div>
                  </>
                )}
              </div>
            </>
          )}

          {/* TAB 2: PROFIT */}
          {activeTab === 'profit' && (
            <>
              <div className="p-3 rounded-xl bg-teal-50 border border-teal-200 text-teal-900 text-[12px]">
                {reportData.disclaimer}
              </div>
              {reportData.summary.has_incomplete_cost_data && (
                <div className="p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-[12px] flex items-center gap-2">
                  <AlertTriangle className="w-4 h-4 shrink-0" />
                  <span>Terdapat {reportData.summary.incomplete_cost_items_count} item barang dengan snapshot HPP tidak lengkap.</span>
                </div>
              )}
              <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                <div className="bg-white rounded-xl border border-slate-200 p-3.5">
                  <div className="text-[12px] text-slate-500">Penjualan Bersih</div>
                  <div className="text-[18px] font-bold text-slate-900 tabular-nums mt-1">{fmtIdr(reportData.summary.net_sales)}</div>
                </div>
                <div className="bg-white rounded-xl border border-slate-200 p-3.5">
                  <div className="text-[12px] text-slate-500">HPP Barang Terjual</div>
                  <div className="text-[18px] font-bold text-slate-900 tabular-nums mt-1">{fmtIdr(reportData.summary.cogs)}</div>
                </div>
                <div className="bg-white rounded-xl border border-slate-200 p-3.5">
                  <div className="text-[12px] text-slate-500">Laba Kotor Operasional</div>
                  <div className="text-[18px] font-bold text-teal-700 tabular-nums mt-1">{fmtIdr(reportData.summary.gross_profit)}</div>
                  <div className="text-[11px] text-slate-500 tabular-nums">Margin {reportData.summary.margin_percent}%</div>
                </div>
                <div className="bg-white rounded-xl border border-slate-200 p-3.5">
                  <div className="text-[12px] text-slate-500">Pengeluaran (Terpisah)</div>
                  <div className="text-[18px] font-bold text-rose-700 tabular-nums mt-1">{fmtIdr(reportData.summary.operational_expenses_reference)}</div>
                </div>
              </div>

              <div className="bg-white rounded-xl border border-slate-200 overflow-hidden">
                <div className="px-4 py-3 border-b border-slate-200 font-bold text-[14px] text-slate-900">Laba Kotor per Produk</div>
                {(reportData.by_product || []).length === 0 ? (
                  <div className="p-8 text-center text-[13px] text-slate-500">Belum ada data laba kotor pada periode ini.</div>
                ) : (
                  <>
                    <div className="hidden lg:block overflow-x-auto">
                      <table className="w-full text-left border-collapse">
                        <thead>
                          <tr className="bg-slate-50 border-b border-slate-200 text-[12px] font-semibold text-slate-600">
                            <th className="py-2.5 px-3">Produk</th>
                            <th className="py-2.5 px-3">Kategori</th>
                            <th className="py-2.5 px-3 text-right">Qty</th>
                            <th className="py-2.5 px-3 text-right">Penjualan Bersih</th>
                            <th className="py-2.5 px-3 text-right">HPP</th>
                            <th className="py-2.5 px-3 text-right">Laba Kotor</th>
                            <th className="py-2.5 px-3 text-right">Margin</th>
                          </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100 text-[13px]">
                          {reportData.by_product.map((row: any, idx: number) => (
                            <tr key={`${row.product_id}-${idx}`}>
                              <td className="py-2.5 px-3 font-medium">{row.product_name}</td>
                              <td className="py-2.5 px-3 text-slate-600">{row.category_name}</td>
                              <td className="py-2.5 px-3 text-right tabular-nums">{fmtNum(row.net_quantity)}</td>
                              <td className="py-2.5 px-3 text-right tabular-nums">{fmtIdr(row.net_sales)}</td>
                              <td className="py-2.5 px-3 text-right tabular-nums">{fmtIdr(row.cogs)}</td>
                              <td className="py-2.5 px-3 text-right font-bold text-teal-700 tabular-nums">{fmtIdr(row.gross_profit)}</td>
                              <td className="py-2.5 px-3 text-right tabular-nums">{row.margin_percent}%</td>
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </div>
                    <div className="lg:hidden divide-y divide-slate-100">
                      {reportData.by_product.map((row: any, idx: number) => (
                        <div key={`${row.product_id}-${idx}`} className="p-3 flex items-center justify-between gap-2">
                          <div className="min-w-0">
                            <div className="font-semibold text-[13px] truncate">{row.product_name}</div>
                            <div className="text-[12px] text-slate-500">Qty {fmtNum(row.net_quantity)} • HPP {fmtIdr(row.cogs)}</div>
                          </div>
                          <div className="text-right shrink-0">
                            <div className="text-[14px] font-bold text-teal-700 tabular-nums">{fmtIdr(row.gross_profit)}</div>
                            <div className="text-[11px] text-slate-500">{row.margin_percent}%</div>
                          </div>
                        </div>
                      ))}
                    </div>
                  </>
                )}
              </div>
            </>
          )}

          {/* TAB 3: PRODUCTS */}
          {activeTab === 'products' && (
            <div className="space-y-4">
              <div className="flex items-center gap-2">
                <span className="text-[13px] text-slate-600">Urutkan:</span>
                {(['quantity', 'sales', 'profit'] as const).map((s) => (
                  <button
                    key={s}
                    type="button"
                    onClick={() => setProductSort(s)}
                    className={`h-9 px-3 rounded-lg text-[12px] font-medium ${
                      productSort === s ? 'bg-teal-600 text-white' : 'bg-white border border-slate-200 text-slate-700'
                    }`}
                  >
                    {s === 'quantity' ? 'Terlaris (Qty)' : s === 'sales' ? 'Nilai Penjualan' : 'Laba Kotor'}
                  </button>
                ))}
              </div>
              <div className="bg-white rounded-xl border border-slate-200 overflow-hidden">
                <div className="px-4 py-3 border-b border-slate-200 font-bold text-[14px]">Peringkat Produk Terjual</div>
                {(reportData.top_products || []).length === 0 ? (
                  <div className="p-8 text-center text-[13px] text-slate-500">Belum ada produk terjual pada periode ini.</div>
                ) : (
                  <div className="divide-y divide-slate-100">
                    {reportData.top_products.map((p: any, idx: number) => (
                      <div key={`${p.product_id}-${idx}`} className="p-3 flex items-center justify-between gap-2">
                        <div className="min-w-0">
                          <div className="font-semibold text-[13px] text-slate-900 truncate">{idx + 1}. {p.product_name}</div>
                          <div className="text-[12px] text-slate-500">{p.category_name} • {fmtNum(p.net_quantity)} terjual</div>
                        </div>
                        <div className="text-right shrink-0">
                          <div className="text-[14px] font-bold text-slate-900 tabular-nums">{fmtIdr(p.net_sales)}</div>
                          {p.gross_profit !== null && (
                            <div className="text-[11px] text-teal-700 tabular-nums">Laba: {fmtIdr(p.gross_profit)}</div>
                          )}
                        </div>
                      </div>
                    ))}
                  </div>
                )}
              </div>
            </div>
          )}

          {/* TAB 4: INVENTORY */}
          {activeTab === 'inventory' && (
            <>
              <div className="flex gap-2">
                <button
                  type="button"
                  onClick={() => { setReportData(null); setStockSubTab('balances'); setPage(1); }}
                  className={`h-9 px-3 rounded-lg text-[13px] font-medium ${stockSubTab === 'balances' ? 'bg-teal-600 text-white' : 'bg-white border border-slate-200 text-slate-700'}`}
                >
                  Saldo & Valuasi Stok
                </button>
                <button
                  type="button"
                  onClick={() => { setReportData(null); setStockSubTab('movements'); setPage(1); }}
                  className={`h-9 px-3 rounded-lg text-[13px] font-medium ${stockSubTab === 'movements' ? 'bg-teal-600 text-white' : 'bg-white border border-slate-200 text-slate-700'}`}
                >
                  Riwayat Mutasi
                </button>
              </div>

              {stockSubTab === 'balances' && reportData.summary && (
                <>
                  <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    <div className="bg-white rounded-xl border border-slate-200 p-3.5">
                      <div className="text-[12px] text-slate-500">Total Stok (Qty)</div>
                      <div className="text-[18px] font-bold text-slate-900 tabular-nums mt-1">{fmtNum(reportData.summary.total_on_hand_qty)}</div>
                    </div>
                    <div className="bg-white rounded-xl border border-slate-200 p-3.5">
                      <div className="text-[12px] text-slate-500">Nilai Persediaan (MAC)</div>
                      <div className="text-[18px] font-bold text-teal-700 tabular-nums mt-1">{fmtIdr(reportData.summary.total_inventory_value)}</div>
                    </div>
                    <div className="bg-white rounded-xl border border-slate-200 p-3.5">
                      <div className="text-[12px] text-slate-500">Stok Menipis</div>
                      <div className="text-[18px] font-bold text-amber-600 tabular-nums mt-1">{reportData.summary.low_stock_count}</div>
                    </div>
                    <div className="bg-white rounded-xl border border-slate-200 p-3.5">
                      <div className="text-[12px] text-slate-500">Stok Habis</div>
                      <div className="text-[18px] font-bold text-rose-600 tabular-nums mt-1">{reportData.summary.out_of_stock_count}</div>
                    </div>
                  </div>
                  <div className="bg-white rounded-xl border border-slate-200 overflow-hidden">
                    <div className="px-4 py-3 border-b border-slate-200 font-bold text-[14px]">Saldo Stok per Gudang</div>
                    {(reportData.items?.items || []).length === 0 ? (
                      <div className="p-8 text-center text-[13px] text-slate-500">Belum ada data persediaan.</div>
                    ) : (
                      <div className="divide-y divide-slate-100">
                        {reportData.items.items.map((it: any) => (
                          <div key={it.id} className="p-3 flex items-center justify-between gap-2">
                            <div className="min-w-0">
                              <div className="font-semibold text-[13px] truncate">{it.product_name}</div>
                              <div className="text-[12px] text-slate-500">{it.warehouse_name} • {it.sku}</div>
                            </div>
                            <div className="text-right shrink-0">
                              <div className="text-[14px] font-bold tabular-nums">{fmtNum(it.on_hand_qty)}</div>
                              <div className="text-[11px] text-teal-700 tabular-nums">{fmtIdr(it.total_inventory_value)}</div>
                            </div>
                          </div>
                        ))}
                      </div>
                    )}
                  </div>
                </>
              )}

              {stockSubTab === 'movements' && (
                <div className="bg-white rounded-xl border border-slate-200 overflow-hidden">
                  <div className="px-4 py-3 border-b border-slate-200 font-bold text-[14px]">Riwayat Mutasi Stok</div>
                  {(!Array.isArray(reportData.items) || reportData.items.length === 0) ? (
                    <div className="p-8 text-center text-[13px] text-slate-500">Belum ada mutasi stok pada periode ini.</div>
                  ) : (
                    <div className="divide-y divide-slate-100">
                      {reportData.items.map((m: any) => (
                        <div key={m.id} className="p-3 flex items-center justify-between gap-2">
                          <div className="min-w-0">
                            <div className="font-semibold text-[13px] truncate">{m.product_name} ({m.transaction_type})</div>
                            <div className="text-[12px] text-slate-500">{m.warehouse_name} • {fmtDateTime(m.transaction_date)}</div>
                          </div>
                          <div className="text-right shrink-0 tabular-nums">
                            <div className="text-[13px] font-bold text-slate-900">
                              {m.quantity_in > 0 ? `+${fmtNum(m.quantity_in)}` : `-${fmtNum(m.quantity_out)}`}
                            </div>
                            <div className="text-[11px] text-slate-500">Saldo: {fmtNum(m.balance_after)}</div>
                          </div>
                        </div>
                      ))}
                    </div>
                  )}
                </div>
              )}
            </>
          )}

          {/* TAB 5: PROCUREMENT */}
          {activeTab === 'procurement' && (
            <>
              <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                <div className="bg-white rounded-xl border border-slate-200 p-3.5">
                  <div className="text-[12px] text-slate-500">Pembelian Diterima</div>
                  <div className="text-[18px] font-bold text-teal-700 tabular-nums mt-1">{fmtIdr(reportData.summary.received_total)}</div>
                  <div className="text-[11px] text-slate-500">{reportData.summary.received_count} dokumen</div>
                </div>
                <div className="bg-white rounded-xl border border-slate-200 p-3.5">
                  <div className="text-[12px] text-slate-500">Retur Pembelian</div>
                  <div className="text-[18px] font-bold text-rose-700 tabular-nums mt-1">{fmtIdr(reportData.summary.return_total)}</div>
                </div>
                <div className="bg-white rounded-xl border border-slate-200 p-3.5">
                  <div className="text-[12px] text-slate-500">Pembayaran Supplier</div>
                  <div className="text-[18px] font-bold text-slate-900 tabular-nums mt-1">{fmtIdr(reportData.summary.supplier_payments_in_period)}</div>
                </div>
                <div className="bg-white rounded-xl border border-slate-200 p-3.5">
                  <div className="text-[12px] text-slate-500">Sisa Tagihan</div>
                  <div className="text-[18px] font-bold text-amber-700 tabular-nums mt-1">{fmtIdr(reportData.summary.outstanding_balance)}</div>
                </div>
              </div>
              <div className="bg-white rounded-xl border border-slate-200 overflow-hidden">
                <div className="px-4 py-3 border-b border-slate-200 font-bold text-[14px]">Dokumen Pembelian</div>
                {(reportData.purchases?.items || []).length === 0 ? (
                  <div className="p-8 text-center text-[13px] text-slate-500">Belum ada transaksi pembelian pada periode ini.</div>
                ) : (
                  <div className="divide-y divide-slate-100">
                    {reportData.purchases.items.map((po: any) => (
                      <div key={po.id} className="p-3 flex items-center justify-between gap-2">
                        <div className="min-w-0">
                          <div className="font-mono text-[13px] font-bold">{po.po_number} • <span className="font-sans font-normal">{po.supplier_name}</span></div>
                          <div className="text-[12px] text-slate-500">{fmtDate(po.po_date)} • {po.warehouse_name} • {po.status} / {po.payment_status}</div>
                        </div>
                        <div className="text-right shrink-0">
                          <div className="text-[14px] font-bold text-teal-700 tabular-nums">{fmtIdr(po.total_amount)}</div>
                          <div className="text-[11px] text-slate-500 tabular-nums">Sisa: {fmtIdr(po.outstanding_amount)}</div>
                        </div>
                      </div>
                    ))}
                  </div>
                )}
              </div>
            </>
          )}

          {/* TAB 6: EXPENSES */}
          {activeTab === 'expenses' && (
            <>
              <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div className="bg-white rounded-xl border border-slate-200 p-3.5">
                  <div className="text-[12px] text-slate-500">Total Pengeluaran</div>
                  <div className="text-[18px] font-bold text-rose-700 tabular-nums mt-1">{fmtIdr(reportData.summary.total_expenses)}</div>
                  <div className="mt-1"><DeltaBadge metric={reportData.comparison?.total_expenses} /></div>
                </div>
                <div className="bg-white rounded-xl border border-slate-200 p-3.5">
                  <div className="text-[12px] text-slate-500">Transaksi Tercatat</div>
                  <div className="text-[18px] font-bold text-slate-900 tabular-nums mt-1">{reportData.summary.expenses_count}</div>
                </div>
                <div className="bg-white rounded-xl border border-slate-200 p-3.5">
                  <div className="text-[12px] text-slate-500">Dibatalkan (Dikecualikan)</div>
                  <div className="text-[18px] font-bold text-slate-500 tabular-nums mt-1">{reportData.summary.cancelled_count}</div>
                </div>
              </div>
              <div className="bg-white rounded-xl border border-slate-200 overflow-hidden">
                <div className="px-4 py-3 border-b border-slate-200 font-bold text-[14px]">Daftar Pengeluaran</div>
                {(reportData.expenses?.items || []).length === 0 ? (
                  <div className="p-8 text-center text-[13px] text-slate-500">Belum ada pengeluaran pada periode ini.</div>
                ) : (
                  <div className="divide-y divide-slate-100">
                    {reportData.expenses.items.map((ex: any) => (
                      <div key={ex.id} className="p-3 flex items-center justify-between gap-2">
                        <div className="min-w-0">
                          <div className="font-semibold text-[13px] text-slate-900 truncate">{ex.description}</div>
                          <div className="text-[12px] text-slate-500">{ex.category_name} • {fmtDate(ex.expense_date)} • {ex.branch_name}</div>
                        </div>
                        <div className="text-[14px] font-bold text-rose-700 tabular-nums shrink-0">{fmtIdr(ex.amount)}</div>
                      </div>
                    ))}
                  </div>
                )}
              </div>
            </>
          )}

          {/* TAB 7: SHIFTS */}
          {activeTab === 'shifts' && (
            <>
              <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                <div className="bg-white rounded-xl border border-slate-200 p-3.5">
                  <div className="text-[12px] text-slate-500">Jumlah Shift</div>
                  <div className="text-[18px] font-bold text-slate-900 tabular-nums mt-1">{reportData.summary.shifts_count}</div>
                </div>
                <div className="bg-white rounded-xl border border-slate-200 p-3.5">
                  <div className="text-[12px] text-slate-500">Penjualan Tunai</div>
                  <div className="text-[18px] font-bold text-teal-700 tabular-nums mt-1">{fmtIdr(reportData.summary.total_cash_sales)}</div>
                </div>
                <div className="bg-white rounded-xl border border-slate-200 p-3.5">
                  <div className="text-[12px] text-slate-500">Penjualan Non-Tunai</div>
                  <div className="text-[18px] font-bold text-slate-900 tabular-nums mt-1">{fmtIdr(reportData.summary.total_non_cash_sales)}</div>
                </div>
                <div className="bg-white rounded-xl border border-slate-200 p-3.5">
                  <div className="text-[12px] text-slate-500">Total Selisih Kas</div>
                  <div className="text-[18px] font-bold text-slate-900 tabular-nums mt-1">{fmtIdr(reportData.summary.total_cash_difference)}</div>
                </div>
              </div>
              <div className="bg-white rounded-xl border border-slate-200 overflow-hidden">
                <div className="px-4 py-3 border-b border-slate-200 font-bold text-[14px]">Rekap Shift Kasir</div>
                {(reportData.shifts?.items || []).length === 0 ? (
                  <div className="p-8 text-center text-[13px] text-slate-500">Belum ada shift kasir pada periode ini.</div>
                ) : (
                  <div className="divide-y divide-slate-100">
                    {reportData.shifts.items.map((sh: any) => (
                      <div key={sh.id} className="p-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                        <div className="min-w-0">
                          <div className="font-mono text-[13px] font-bold">{sh.shift_number} • <span className="font-sans">{sh.cashier_name}</span></div>
                          <div className="text-[12px] text-slate-500">{sh.branch_name} • Buka: {fmtDateTime(sh.opened_at)} • {sh.status}</div>
                          <div className="text-[12px] text-slate-600 tabular-nums mt-0.5">
                            Modal: {fmtIdr(sh.opening_cash)} • Tunai: {fmtIdr(sh.cash_sales_total)} • Non-Tunai: {fmtIdr(sh.non_cash_sales_total)}
                          </div>
                        </div>
                        <div className="text-left sm:text-right shrink-0 tabular-nums">
                          <div className="text-[13px] font-bold text-teal-700">Diharapkan: {fmtIdr(sh.expected_cash)}</div>
                          <div className="text-[12px] text-slate-600">
                            Aktual: {sh.actual_cash !== null ? fmtIdr(sh.actual_cash) : '-'} • Selisih: {sh.cash_difference !== null ? fmtIdr(sh.cash_difference) : '-'}
                          </div>
                        </div>
                      </div>
                    ))}
                  </div>
                )}
              </div>
            </>
          )}

          {/* Pagination */}
          {pagination && pagination.last_page > 1 && (
            <div className="flex items-center justify-between bg-white rounded-xl border border-slate-200 px-3.5 py-2.5 text-[13px]">
              <span className="text-slate-500">Halaman {pagination.current_page} dari {pagination.last_page} ({pagination.total} data)</span>
              <div className="flex gap-1.5">
                <button
                  type="button"
                  disabled={pagination.current_page <= 1}
                  onClick={() => setPage((p) => Math.max(1, p - 1))}
                  className="h-9 px-3 rounded-lg border border-slate-300 disabled:opacity-40"
                >
                  Sebelumnya
                </button>
                <button
                  type="button"
                  disabled={pagination.current_page >= pagination.last_page}
                  onClick={() => setPage((p) => p + 1)}
                  className="h-9 px-3 rounded-lg border border-slate-300 disabled:opacity-40"
                >
                  Berikutnya
                </button>
              </div>
            </div>
          )}
        </div>
      )}
    </div>
  );
};
