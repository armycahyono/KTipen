import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { dashboardService, ExecutiveDashboardData } from '../../services/api/dashboardService';
import { usePosStore } from '../../stores/usePosStore';
import { useExperience } from '../../hooks/useExperience';
import { ExportReportModal } from './ExportReportModal';
import { DailySummaryModal } from './DailySummaryModal';
import {
  TrendingUp,
  DollarSign,
  ShoppingBag,
  AlertTriangle,
  CreditCard,
  Package,
  Calendar,
  RefreshCw,
  ArrowUpRight,
  Download,
  BarChart2,
  Send,
  Building2,
  LineChart,
  Receipt,
  FileBarChart2,
  ChevronRight,
} from 'lucide-react';

const getLocalIsoDate = (): string => {
  const now = new Date();
  const y = now.getFullYear();
  const m = String(now.getMonth() + 1).padStart(2, '0');
  const d = String(now.getDate()).padStart(2, '0');
  return `${y}-${m}-${d}`;
};

export interface DashboardReportNavOptions {
  group?: 'sales' | 'inventory' | 'procurement' | 'finance';
  report?: string;
  period?: 'today' | '7days' | 'month' | 'custom';
  startDate?: string;
  endDate?: string;
}

interface ExecutiveDashboardScreenProps {
  onNavigateToReport?: (opts?: DashboardReportNavOptions) => void;
}

export const ExecutiveDashboardScreen: React.FC<ExecutiveDashboardScreenProps> = ({
  onNavigateToReport,
}) => {
  const { activeBranchId } = usePosStore();
  const { mode: experienceMode, dashboard: dashboardConfig, userPreferences } = useExperience();
  const [data, setData] = useState<ExecutiveDashboardData | null>(null);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);

  const isSimpleMode = experienceMode === 'simple';
  const enabledWidgets = useMemo(() => {
    const backendAllowed =
      dashboardConfig?.widgets && dashboardConfig.widgets.length > 0
        ? dashboardConfig.widgets
        : [
            'today_sales',
            'gross_profit',
            'transaction_count',
            'ar_ap_summary',
            'branch_trends',
            'top_products',
            'low_stock',
            'export_report',
            'daily_summary',
          ];

    const prefWidgets = userPreferences?.effective_dashboard_widgets;
    if (prefWidgets && prefWidgets.length > 0 && dashboardConfig?.widgets?.length) {
      const allowedSet = new Set<string>(dashboardConfig.widgets);
      return new Set<string>(prefWidgets.filter((w) => allowedSet.has(w)));
    }

    return new Set<string>(prefWidgets ?? backendAllowed);
  }, [dashboardConfig, userPreferences]);

  const showTodaySales = enabledWidgets.has('today_sales');
  const showTransactionCount = enabledWidgets.has('transaction_count');
  const showProductsSold = enabledWidgets.has('products_sold');
  const showEstimatedProfit = enabledWidgets.has('estimated_profit');
  const showGrossProfit = enabledWidgets.has('gross_profit');
  const showTopProducts = enabledWidgets.has('top_products');
  const showLowStock = enabledWidgets.has('low_stock');
  const showArAp = enabledWidgets.has('ar_ap_summary');
  const showBranchTrends = enabledWidgets.has('branch_trends');
  const showExportReport = enabledWidgets.has('export_report');
  const showDailySummary = enabledWidgets.has('daily_summary');
  const showRecordedExpenses = enabledWidgets.has('recorded_expenses');

  const totalUnitsSold = Number(data?.kpis?.total_units_sold ?? 0);
  const lowStockCount = Number(data?.low_stock_count ?? data?.low_stock_alerts?.length ?? 0);
  const recordedExpenses = Number(data?.kpis?.recorded_expenses ?? 0);
  const recordedExpensesCount = Number(data?.kpis?.recorded_expenses_count ?? 0);

  const dashboardTitle =
    dashboardConfig?.title ||
    (isSimpleMode
      ? 'Ringkasan Usaha Hari Ini'
      : experienceMode === 'business'
      ? 'Dashboard Bisnis'
      : 'Executive Business Intelligence');

  const dashboardSubtitle =
    dashboardConfig?.subtitle ||
    (isSimpleMode
      ? 'Pantau penjualan, jumlah transaksi, barang terjual, perkiraan laba kotor, pengeluaran tercatat, produk terlaris, dan stok menipis secara praktis.'
      : 'Ikhtisar metrik omset finansial, laba SAK EMKM, perputaran stok, dan tren penjualan antar cabang.');
  const [isLoading, setIsLoading] = useState(true);
  const [period, setPeriod] = useState<'today' | 'yesterday' | '7days' | 'month' | 'custom'>('today');
  const [selectedDate, setSelectedDate] = useState<string>(() => getLocalIsoDate());
  const [chartMode, setChartMode] = useState<'stacked' | 'line'>('stacked');
  const [isExportModalOpen, setIsExportModalOpen] = useState(false);
  const [isSummaryModalOpen, setIsSummaryModalOpen] = useState(false);

  const simpleSalesLabel =
    period === 'today'
      ? 'Penjualan Hari Ini'
      : period === 'yesterday'
      ? 'Penjualan Kemarin'
      : period === '7days'
      ? 'Penjualan 7 Hari'
      : period === 'month'
      ? 'Penjualan Bulan Ini'
      : 'Penjualan';

  const loadDashboard = useCallback(async () => {
    setIsLoading(true);
    setErrorMsg(null);
    try {
      const res = await dashboardService.getExecutiveDashboard(
        period === 'custom' ? selectedDate : undefined,
        activeBranchId || undefined,
        period
      );
      setData(res);
    } catch (err: any) {
      setErrorMsg(
        err?.response?.data?.detail ||
          err?.response?.data?.message ||
          'Gagal memuat ringkasan dashboard. Silakan coba lagi.'
      );
      setData((prev) =>
        prev ?? {
          date: selectedDate,
          branch_id: activeBranchId || undefined,
          low_stock_count: 0,
          kpis: {
            total_orders: 0,
            total_units_sold: 0,
            gross_sales: 0,
            discounts: 0,
            net_sales: 0,
            cogs: 0,
            gross_profit: 0,
            recorded_expenses: 0,
            recorded_expenses_count: 0,
            average_order_value: 0,
            margin_percent: 0,
          },
          weekly_branch_trends: { branches: [], days: [], peak_day: null },
          top_products: [],
          low_stock_alerts: [],
          finance_summary: {
            unpaid_receivables: 0,
            unpaid_payables: 0,
          },
        }
      );
    } finally {
      setIsLoading(false);
    }
  }, [selectedDate, period, activeBranchId]);

  const buildReportPeriodOpts = useCallback((): Pick<
    DashboardReportNavOptions,
    'period' | 'startDate' | 'endDate'
  > => {
    const start = data?.start_date || data?.date || selectedDate;
    const end = data?.end_date || data?.date || selectedDate;
    const mappedPeriod: 'today' | '7days' | 'month' | 'custom' =
      period === 'today' || period === '7days' || period === 'month' ? period : 'custom';
    return {
      period: mappedPeriod,
      startDate: start,
      endDate: end,
    };
  }, [data, period, selectedDate]);

  useEffect(() => {
    loadDashboard();
  }, [loadDashboard]);

  const trendBranches = data?.weekly_branch_trends?.branches ?? [];
  const trendDays = data?.weekly_branch_trends?.days ?? [];
  const peakDay = data?.weekly_branch_trends?.peak_day ?? null;

  const maxChartValue = useMemo(() => {
    if (trendDays.length === 0) return 100000;
    if (chartMode === 'stacked') {
      const maxTotal = Math.max(...trendDays.map((d) => d.total_sales), 0);
      return maxTotal > 0 ? maxTotal : 100000;
    }
    const maxSingleBranch = Math.max(
      ...trendDays.flatMap((d) => d.by_branch.map((b) => b.net_sales)),
      0
    );
    return maxSingleBranch > 0 ? maxSingleBranch : 100000;
  }, [trendDays, chartMode]);

  const periodRangeLabel = useMemo(() => {
    if (!data?.start_date || !data?.end_date || data.start_date === data.end_date) {
      return data?.date || selectedDate;
    }
    return `${data.start_date} s.d. ${data.end_date}`;
  }, [data, selectedDate]);

  return (
    <div className="flex-1 bg-slate-50 p-4 sm:p-6 lg:p-8 overflow-y-auto font-['Plus_Jakarta_Sans']">
      <div className="max-w-7xl mx-auto space-y-5">
        {/* Kartu 1: Judul Halaman dengan Animasi Animated Revenue Bars (Opsi 3) */}
        <div className="relative overflow-hidden bg-gradient-to-r from-[#115E59] via-[#0F766E] to-[#0D9488] text-white p-6 rounded-3xl shadow-sm flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
          <style>{`
            @keyframes salamposBarEqualizer {
              0%, 100% { transform: scaleY(0.35); opacity: 0.25; }
              50% { transform: scaleY(1); opacity: 0.6; }
            }
            .salampos-rev-bar {
              transform-origin: bottom;
              animation: salamposBarEqualizer 2.8s ease-in-out infinite;
            }
          `}</style>

          {/* Background Animated Revenue Bars */}
          <div
            aria-hidden="true"
            className="pointer-events-none select-none absolute inset-y-0 right-4 flex items-end gap-2 sm:gap-2.5 pt-6 opacity-70"
          >
            {[
              { h: '42%', delay: '0s', dur: '2.6s' },
              { h: '68%', delay: '0.35s', dur: '3.1s' },
              { h: '52%', delay: '0.7s', dur: '2.4s' },
              { h: '86%', delay: '0.2s', dur: '2.9s' },
              { h: '62%', delay: '0.55s', dur: '3.3s' },
              { h: '94%', delay: '0.9s', dur: '2.7s' },
              { h: '74%', delay: '0.4s', dur: '3.0s' },
              { h: '88%', delay: '0.15s', dur: '2.5s' },
              { h: '58%', delay: '0.65s', dur: '3.2s' },
              { h: '78%', delay: '0.8s', dur: '2.8s' },
            ].map((bar, idx) => (
              <div
                key={idx}
                style={{
                  height: bar.h,
                  animationDelay: bar.delay,
                  animationDuration: bar.dur,
                }}
                className="salampos-rev-bar w-2.5 sm:w-3.5 rounded-t-lg bg-gradient-to-t from-teal-200/10 via-teal-100/35 to-white/60"
              />
            ))}
          </div>

          <div className="relative z-10 flex items-start gap-3.5">
            <div className="w-12 h-12 rounded-2xl bg-white/15 backdrop-blur-xs flex items-center justify-center shrink-0 border border-white/20">
              <TrendingUp className="w-6 h-6 text-white" />
            </div>
            <div>
              <div className="flex flex-wrap items-center gap-2">
                <h2 className="text-xl sm:text-2xl font-black tracking-tight">
                  {dashboardTitle}
                </h2>
                <span className="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wider bg-white/20 border border-white/25 text-white">
                  Mode {experienceMode === 'simple' ? 'Simple' : experienceMode === 'business' ? 'Business' : 'Professional'}
                </span>
              </div>
              <p className="text-xs sm:text-sm text-teal-100 mt-1">
                {dashboardSubtitle}
              </p>
            </div>
          </div>

          <div className="relative z-10 flex items-center gap-2 bg-white/15 border border-white/20 px-4 py-2 rounded-2xl text-xs font-bold self-start sm:self-center shrink-0 tabular-nums">
            <Calendar className="w-4 h-4 text-teal-100" />
            <span>Periode: {periodRangeLabel}</span>
          </div>
        </div>

        {/* Kartu 2: Kontrol Filter & Tombol Aksi (Dipindahkan ke Kartu Baru di Bawah Judul) */}
        <div className="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
          <div className="flex flex-wrap items-center gap-2.5">
            <div className="flex bg-slate-100 p-1 rounded-2xl border border-slate-200">
              {[
                { id: 'today', label: 'Hari Ini' },
                { id: 'yesterday', label: 'Kemarin' },
                { id: '7days', label: '7 Hari' },
                { id: 'month', label: 'Bulan Ini' },
              ].map((p) => (
                <button
                  key={p.id}
                  type="button"
                  onClick={() => setPeriod(p.id as any)}
                  className={`px-3 py-1.5 rounded-xl text-xs font-bold transition-all ${
                    period === p.id
                      ? 'bg-white text-teal-900 shadow-xs'
                      : 'text-slate-600 hover:text-slate-900'
                  }`}
                >
                  {p.label}
                </button>
              ))}
            </div>

            <div className="relative flex items-center">
              <Calendar className="w-4 h-4 text-slate-400 absolute left-3 pointer-events-none" />
              <input
                type="date"
                value={selectedDate}
                onChange={(e) => {
                  setSelectedDate(e.target.value);
                  setPeriod('custom');
                }}
                aria-label="Pilih Tanggal"
                className="pl-9 pr-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-[#0D9488]"
              />
            </div>
          </div>

          <div className="flex flex-wrap items-center gap-2">
            {showDailySummary && (
              <button
                type="button"
                onClick={() => setIsSummaryModalOpen(true)}
                className="px-3.5 py-2 bg-emerald-50 border border-emerald-200 hover:bg-emerald-100 text-emerald-800 rounded-xl text-xs font-bold flex items-center space-x-1.5 shadow-xs transition-colors"
                title="Kirim Ringkasan Eksekutif Harian via Email"
              >
                <Send className="w-3.5 h-3.5 text-emerald-600" />
                <span>Ringkasan Harian</span>
              </button>
            )}

            {showExportReport && (
              <button
                type="button"
                onClick={() => setIsExportModalOpen(true)}
                className="px-3.5 py-2 bg-white border border-slate-200 hover:border-teal-400 text-slate-700 rounded-xl text-xs font-bold flex items-center space-x-1.5 shadow-xs transition-colors"
                title="Unduh Laporan Excel / CSV"
              >
                <Download className="w-3.5 h-3.5 text-[#0D9488]" />
                <span>Ekspor Excel</span>
              </button>
            )}

            {onNavigateToReport && (
              <button
                type="button"
                onClick={() =>
                  onNavigateToReport({
                    group: 'sales',
                    report: 'sales_summary',
                    ...buildReportPeriodOpts(),
                  })
                }
                className="px-3.5 py-2 bg-teal-50 border border-teal-200 hover:bg-teal-100 text-[#0F766E] rounded-xl text-xs font-bold flex items-center space-x-1.5 shadow-xs transition-colors cursor-pointer"
                title="Buka Pusat Laporan"
              >
                <FileBarChart2 className="w-3.5 h-3.5 text-[#0D9488]" />
                <span>Buka Laporan</span>
              </button>
            )}

            <button
              type="button"
              onClick={loadDashboard}
              disabled={isLoading}
              className="px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold flex items-center gap-1.5 transition-colors cursor-pointer"
              title="Segarkan Data"
            >
              <RefreshCw className={`w-4 h-4 ${isLoading ? 'animate-spin text-[#0D9488]' : ''}`} />
              <span className="hidden sm:inline">Segarkan</span>
            </button>
          </div>
        </div>

        {errorMsg && (
          <div className="bg-rose-50 border border-rose-200 text-rose-700 px-4 py-3 rounded-2xl text-xs font-semibold flex flex-wrap items-center justify-between gap-2">
            <span>{errorMsg}</span>
            <button
              type="button"
              onClick={loadDashboard}
              className="px-3 py-1 rounded-lg bg-white border border-rose-200 hover:bg-rose-100 text-rose-800 font-bold cursor-pointer"
            >
              Coba Lagi
            </button>
          </div>
        )}

        {isLoading && !data && (
          <div className="bg-white p-8 rounded-3xl border border-slate-200 shadow-xs text-center text-xs font-semibold text-slate-400">
            Memuat ringkasan usaha...
          </div>
        )}

        {/* Main KPI Cards */}
        {data && isSimpleMode && (
          <div className={`grid grid-cols-2 md:grid-cols-3 ${showRecordedExpenses ? 'xl:grid-cols-5' : 'xl:grid-cols-4'} gap-3 sm:gap-4`}>
            {/* Simple KPI 1: Penjualan Hari Ini */}
            {showTodaySales && (
            <div className="bg-white p-5 rounded-3xl border border-slate-200 shadow-xs flex flex-col justify-between">
              <div className="flex justify-between items-start gap-2">
                <div className="min-w-0">
                  <p className="text-[11px] font-black text-slate-400 uppercase tracking-wider">
                    {simpleSalesLabel}
                  </p>
                  <h3 className="text-xl font-black text-slate-900 mt-1 tabular-nums truncate">
                    Rp {data.kpis.net_sales.toLocaleString('id-ID')}
                  </h3>
                </div>
                <div className="w-10 h-10 rounded-2xl bg-teal-500/10 text-[#0D9488] flex items-center justify-center shrink-0">
                  <DollarSign className="w-5 h-5" />
                </div>
              </div>
              <div className="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500 tabular-nums">
                <span>Diskon:</span>
                <span className="font-bold text-slate-700">
                  Rp {data.kpis.discounts.toLocaleString('id-ID')}
                </span>
              </div>
            </div>
            )}

            {/* Simple KPI 2: Jumlah Transaksi */}
            {showTransactionCount && (
            <div className="bg-white p-5 rounded-3xl border border-slate-200 shadow-xs flex flex-col justify-between">
              <div className="flex justify-between items-start gap-2">
                <div className="min-w-0">
                  <p className="text-[11px] font-black text-slate-400 uppercase tracking-wider">
                    Jumlah Transaksi
                  </p>
                  <h3 className="text-xl font-black text-slate-900 mt-1 tabular-nums">
                    {data.kpis.total_orders.toLocaleString('id-ID')}{' '}
                    <span className="text-xs font-semibold text-slate-500">nota</span>
                  </h3>
                </div>
                <div className="w-10 h-10 rounded-2xl bg-indigo-500/10 text-indigo-600 flex items-center justify-center shrink-0">
                  <ShoppingBag className="w-5 h-5" />
                </div>
              </div>
              <div className="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500 tabular-nums">
                <span>Rata-rata belanja:</span>
                <span className="font-bold text-slate-800">
                  Rp {data.kpis.average_order_value.toLocaleString('id-ID')}
                </span>
              </div>
            </div>
            )}

            {/* Simple KPI 3: Seluruh Barang Terjual */}
            {showProductsSold && (
            <div className="bg-white p-5 rounded-3xl border border-slate-200 shadow-xs flex flex-col justify-between">
              <div className="flex justify-between items-start gap-2">
                <div className="min-w-0">
                  <p className="text-[11px] font-black text-slate-400 uppercase tracking-wider">
                    Barang Terjual
                  </p>
                  <h3 className="text-xl font-black text-slate-900 mt-1 tabular-nums">
                    {totalUnitsSold.toLocaleString('id-ID')}{' '}
                    <span className="text-xs font-semibold text-slate-500">unit</span>
                  </h3>
                </div>
                <div className="w-10 h-10 rounded-2xl bg-amber-500/10 text-amber-600 flex items-center justify-center shrink-0">
                  <Package className="w-5 h-5" />
                </div>
              </div>
              <div className="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500 tabular-nums">
                <span>Stok menipis:</span>
                <span className="font-bold text-amber-700">
                  {lowStockCount.toLocaleString('id-ID')} barang
                </span>
              </div>
            </div>
            )}

            {/* Simple KPI 4: Perkiraan Laba Kotor (bukan laba bersih) */}
            {showEstimatedProfit && (
            <div className="bg-white p-5 rounded-3xl border border-slate-200 shadow-xs flex flex-col justify-between">
              <div className="flex justify-between items-start gap-2">
                <div className="min-w-0">
                  <p className="text-[11px] font-black text-slate-400 uppercase tracking-wider">
                    Perkiraan Laba Kotor
                  </p>
                  <h3 className="text-xl font-black text-[#0D9488] mt-1 tabular-nums truncate">
                    Rp {data.kpis.gross_profit.toLocaleString('id-ID')}
                  </h3>
                </div>
                <div className="w-10 h-10 rounded-2xl bg-teal-500/10 text-[#0D9488] flex items-center justify-center shrink-0">
                  <TrendingUp className="w-5 h-5" />
                </div>
              </div>
              <div className="mt-4 pt-3 border-t border-slate-100 space-y-1 text-xs text-slate-500 tabular-nums">
                <div className="flex items-center justify-between">
                  <span>Estimasi modal (HPP):</span>
                  <span className="font-bold text-slate-800">
                    Rp {data.kpis.cogs.toLocaleString('id-ID')}
                  </span>
                </div>
                <p className="text-[10px] text-slate-400">
                  Belum dikurangi biaya operasional
                </p>
              </div>
            </div>
            )}

            {/* Simple KPI 5: Pengeluaran Tercatat */}
            {showRecordedExpenses && (
              <div className="bg-white p-5 rounded-3xl border border-slate-200 shadow-xs flex flex-col justify-between">
                <div className="flex justify-between items-start gap-2">
                  <div className="min-w-0">
                    <p className="text-[11px] font-black text-slate-400 uppercase tracking-wider">
                      Pengeluaran Tercatat
                    </p>
                    <h3 className="text-xl font-black text-rose-700 mt-1 tabular-nums truncate">
                      Rp {recordedExpenses.toLocaleString('id-ID')}
                    </h3>
                  </div>
                  <div className="w-10 h-10 rounded-2xl bg-rose-500/10 text-rose-600 flex items-center justify-center shrink-0">
                    <Receipt className="w-5 h-5" />
                  </div>
                </div>
                <div className="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500 tabular-nums">
                  <span>Catatan periode ini:</span>
                  <span className="font-bold text-slate-800">
                    {recordedExpensesCount > 0
                      ? `${recordedExpensesCount.toLocaleString('id-ID')} catatan`
                      : 'Belum ada'}
                  </span>
                </div>
              </div>
            )}
          </div>
        )}

        {/* 4 Main KPI Cards (Business & Professional) */}
        {data && !isSimpleMode && (
          <div className="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
            {/* KPI 1: Net Sales */}
            {showTodaySales && (
            <div className="bg-white p-5 rounded-3xl border border-slate-200 shadow-xs flex flex-col justify-between">
              <div className="flex justify-between items-start">
                <div>
                  <p className="text-[11px] font-black text-slate-400 uppercase tracking-wider">
                    Penjualan Bersih (Net Sales)
                  </p>
                  <h3 className="text-xl sm:text-2xl font-black text-slate-900 mt-1 tabular-nums">
                    Rp {data.kpis.net_sales.toLocaleString('id-ID')}
                  </h3>
                </div>
                <div className="w-11 h-11 rounded-2xl bg-teal-500/10 text-[#0D9488] flex items-center justify-center font-bold">
                  <DollarSign className="w-5 h-5" />
                </div>
              </div>
              <div className="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs tabular-nums">
                <span className="text-slate-500">
                  Kotor: Rp {data.kpis.gross_sales.toLocaleString('id-ID')}
                </span>
                <span className="text-[#0D9488] font-bold flex items-center">
                  <ArrowUpRight className="w-3.5 h-3.5 mr-0.5" /> Margin {data.kpis.margin_percent}%
                </span>
              </div>
            </div>
            )}

            {/* KPI 2: Gross Profit */}
            {showGrossProfit && (
            <div className="bg-white p-5 rounded-3xl border border-slate-200 shadow-xs flex flex-col justify-between">
              <div className="flex justify-between items-start">
                <div>
                  <p className="text-[11px] font-black text-slate-400 uppercase tracking-wider">
                    Laba Kotor Toko
                  </p>
                  <h3 className="text-xl sm:text-2xl font-black text-[#0D9488] mt-1 tabular-nums">
                    Rp {data.kpis.gross_profit.toLocaleString('id-ID')}
                  </h3>
                </div>
                <div className="w-11 h-11 rounded-2xl bg-teal-500/10 text-[#0D9488] flex items-center justify-center font-bold">
                  <TrendingUp className="w-5 h-5" />
                </div>
              </div>
              <div className="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500 tabular-nums">
                <span>HPP (Modal Pokok):</span>
                <span className="font-bold text-slate-800">
                  Rp {data.kpis.cogs.toLocaleString('id-ID')}
                </span>
              </div>
            </div>
            )}

            {/* KPI 3: Orders & AOV */}
            {showTransactionCount && (
            <div className="bg-white p-5 rounded-3xl border border-slate-200 shadow-xs flex flex-col justify-between">
              <div className="flex justify-between items-start">
                <div>
                  <p className="text-[11px] font-black text-slate-400 uppercase tracking-wider">
                    Total Transaksi Kasir
                  </p>
                  <h3 className="text-xl sm:text-2xl font-black text-slate-900 mt-1 tabular-nums">
                    {data.kpis.total_orders.toLocaleString('id-ID')}{' '}
                    <span className="text-xs font-semibold text-slate-500">nota</span>
                  </h3>
                </div>
                <div className="w-11 h-11 rounded-2xl bg-indigo-500/10 text-indigo-600 flex items-center justify-center font-bold">
                  <ShoppingBag className="w-5 h-5" />
                </div>
              </div>
              <div className="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500 tabular-nums">
                <span>Rata-rata/Struk (AOV):</span>
                <span className="font-bold text-slate-800">
                  Rp {data.kpis.average_order_value.toLocaleString('id-ID')}
                </span>
              </div>
            </div>
            )}

            {/* KPI 4: AR & AP Balance (Business/Pro) atau Barang Terjual (fallback non-finance) */}
            {showArAp ? (
              <div className="bg-white p-5 rounded-3xl border border-slate-200 shadow-xs flex flex-col justify-between">
                <div className="flex justify-between items-start">
                  <div>
                    <p className="text-[11px] font-black text-slate-400 uppercase tracking-wider">
                      Piutang Pelanggan (AR)
                    </p>
                    <h3 className="text-xl sm:text-2xl font-black text-amber-600 mt-1 tabular-nums">
                      Rp {data.finance_summary.unpaid_receivables.toLocaleString('id-ID')}
                    </h3>
                  </div>
                  <div className="w-11 h-11 rounded-2xl bg-amber-500/10 text-amber-600 flex items-center justify-center font-bold">
                    <CreditCard className="w-5 h-5" />
                  </div>
                </div>
                <div className="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500 tabular-nums">
                  <span>Utang Supplier (AP):</span>
                  <span className="font-bold text-slate-800">
                    Rp {data.finance_summary.unpaid_payables.toLocaleString('id-ID')}
                  </span>
                </div>
              </div>
            ) : (
              <div className="bg-white p-5 rounded-3xl border border-slate-200 shadow-xs flex flex-col justify-between">
                <div className="flex justify-between items-start">
                  <div>
                    <p className="text-[11px] font-black text-slate-400 uppercase tracking-wider">
                      Barang Terjual
                    </p>
                    <h3 className="text-xl sm:text-2xl font-black text-slate-900 mt-1 tabular-nums">
                      {totalUnitsSold.toLocaleString('id-ID')}{' '}
                      <span className="text-xs font-semibold text-slate-500">unit</span>
                    </h3>
                  </div>
                  <div className="w-11 h-11 rounded-2xl bg-amber-500/10 text-amber-600 flex items-center justify-center font-bold">
                    <Package className="w-5 h-5" />
                  </div>
                </div>
                <div className="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500 tabular-nums">
                  <span>Stok perlu restock:</span>
                  <span className="font-bold text-amber-700">
                    {lowStockCount.toLocaleString('id-ID')} barang
                  </span>
                </div>
              </div>
            )}
          </div>
        )}

        {/* Section 1.5: Tren Penjualan 7 Hari Terakhir Per Cabang */}
        {showBranchTrends && (
        <div className="bg-white p-6 rounded-3xl border border-slate-200 shadow-xs">
          <div className="flex flex-col md:flex-row md:items-center md:justify-between gap-3 mb-5">
            <div>
              <h4 className="text-base font-black text-slate-900 flex items-center space-x-2">
                <BarChart2 className="w-5 h-5 text-[#0D9488]" />
                <span>Tren Penjualan 7 Hari Terakhir per Cabang</span>
              </h4>
              <p className="text-xs text-slate-500 mt-0.5">
                Kontribusi dan perbandingan omset harian tiap cabang aktif
              </p>
            </div>

            <div className="flex flex-wrap items-center gap-2">
              {peakDay && (
                <span className="text-xs font-bold px-3 py-1.5 bg-teal-50 text-teal-800 rounded-full border border-teal-200 tabular-nums">
                  Puncak: {peakDay.day}, {peakDay.label} (Rp{' '}
                  {Math.round(peakDay.total_sales).toLocaleString('id-ID')})
                </span>
              )}

              <div className="flex bg-slate-100 p-1 rounded-xl border border-slate-200 text-xs font-bold">
                <button
                  type="button"
                  onClick={() => setChartMode('stacked')}
                  className={`px-2.5 py-1 rounded-lg flex items-center gap-1 transition-all ${
                    chartMode === 'stacked' ? 'bg-white text-teal-900 shadow-xs' : 'text-slate-600'
                  }`}
                >
                  <BarChart2 className="w-3.5 h-3.5" />
                  <span>Batang Cabang</span>
                </button>
                <button
                  type="button"
                  onClick={() => setChartMode('line')}
                  className={`px-2.5 py-1 rounded-lg flex items-center gap-1 transition-all ${
                    chartMode === 'line' ? 'bg-white text-teal-900 shadow-xs' : 'text-slate-600'
                  }`}
                >
                  <LineChart className="w-3.5 h-3.5" />
                  <span>Garis Tren</span>
                </button>
              </div>
            </div>
          </div>

          {/* Legenda Cabang */}
          {trendBranches.length > 0 && (
            <div className="flex flex-wrap items-center gap-3 mb-4 pb-3 border-b border-slate-100">
              <span className="text-[11px] font-bold text-slate-400 uppercase tracking-wider flex items-center gap-1">
                <Building2 className="w-3.5 h-3.5" /> Cabang:
              </span>
              {trendBranches.map((b) => (
                <span
                  key={b.id}
                  className="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-700 bg-slate-50 px-2.5 py-1 rounded-lg border border-slate-200"
                >
                  <span
                    className="w-2.5 h-2.5 rounded-full shrink-0"
                    style={{ backgroundColor: b.color }}
                  />
                  {b.name}
                </span>
              ))}
            </div>
          )}

          {/* Chart Body */}
          {trendDays.length === 0 ? (
            <div className="h-52 flex items-center justify-center text-xs text-slate-400">
              Belum ada data penjualan 7 hari terakhir.
            </div>
          ) : chartMode === 'stacked' ? (
            <div className="grid grid-cols-7 gap-2 sm:gap-4 items-end h-56 pt-4 px-2 border-b border-slate-100">
              {trendDays.map((dayItem) => {
                const totalHeightPct =
                  dayItem.total_sales > 0
                    ? Math.max(6, Math.round((dayItem.total_sales / maxChartValue) * 100))
                    : 3;

                return (
                  <div
                    key={dayItem.date}
                    className="flex flex-col items-center h-full justify-end group"
                  >
                    <div className="text-[10px] font-bold text-slate-600 mb-1.5 tabular-nums whitespace-nowrap">
                      Rp {Math.round(dayItem.total_sales).toLocaleString('id-ID')}
                    </div>
                    <div
                      style={{ height: `${totalHeightPct}%` }}
                      className="w-full max-w-[46px] rounded-t-xl overflow-hidden flex flex-col-reverse bg-slate-100 shadow-xs transition-all group-hover:ring-2 group-hover:ring-teal-400"
                    >
                      {dayItem.total_sales > 0 ? (
                        dayItem.by_branch.map((b) => {
                          const segPct =
                            dayItem.total_sales > 0
                              ? (b.net_sales / dayItem.total_sales) * 100
                              : 0;
                          if (segPct <= 0) return null;
                          return (
                            <div
                              key={b.branch_id}
                              style={{
                                height: `${segPct}%`,
                                backgroundColor: b.color,
                              }}
                              title={`${b.branch_name}: Rp ${Math.round(b.net_sales).toLocaleString(
                                'id-ID'
                              )}`}
                            />
                          );
                        })
                      ) : (
                        <div className="w-full h-full bg-slate-200" />
                      )}
                    </div>
                    <span className="text-[11px] font-bold text-slate-700 mt-2 block">
                      {dayItem.day}
                    </span>
                    <span className="text-[10px] text-slate-400 block">{dayItem.label}</span>
                  </div>
                );
              })}
            </div>
          ) : (
            <div className="pt-2">
              <div className="w-full overflow-x-auto">
                <svg viewBox="0 0 700 220" className="w-full h-56 min-w-[520px]">
                  {[0, 0.25, 0.5, 0.75, 1].map((tick, idx) => {
                    const y = 180 - tick * 150;
                    const val = Math.round(maxChartValue * tick);
                    return (
                      <g key={idx}>
                        <line
                          x1={65}
                          y1={y}
                          x2={675}
                          y2={y}
                          stroke="#e2e8f0"
                          strokeDasharray={tick === 0 ? undefined : '4 4'}
                        />
                        <text
                          x={58}
                          y={y + 4}
                          textAnchor="end"
                          fontSize="10"
                          fill="#64748b"
                        >
                          {val >= 1000000
                            ? `${(val / 1000000).toFixed(1)}jt`
                            : val >= 1000
                            ? `${Math.round(val / 1000)}rb`
                            : '0'}
                        </text>
                      </g>
                    );
                  })}

                  {trendBranches.map((branch) => {
                    const points = trendDays
                      .map((d, i) => {
                        const x = 95 + i * 92;
                        const cell = d.by_branch.find((b) => b.branch_id === branch.id);
                        const val = cell ? cell.net_sales : 0;
                        const y = 180 - (val / maxChartValue) * 150;
                        return `${x},${y}`;
                      })
                      .join(' ');

                    return (
                      <g key={branch.id}>
                        <polyline
                          fill="none"
                          stroke={branch.color}
                          strokeWidth="3"
                          strokeLinecap="round"
                          strokeLinejoin="round"
                          points={points}
                        />
                        {trendDays.map((d, i) => {
                          const x = 95 + i * 92;
                          const cell = d.by_branch.find((b) => b.branch_id === branch.id);
                          const val = cell ? cell.net_sales : 0;
                          const y = 180 - (val / maxChartValue) * 150;
                          return (
                            <circle
                              key={`${branch.id}-${d.date}`}
                              cx={x}
                              cy={y}
                              r={4}
                              fill={branch.color}
                              stroke="#ffffff"
                              strokeWidth="2"
                            >
                              <title>
                                {`${branch.name} (${d.day}, ${d.label}): Rp ${Math.round(
                                  val
                                ).toLocaleString('id-ID')}`}
                              </title>
                            </circle>
                          );
                        })}
                      </g>
                    );
                  })}

                  {trendDays.map((d, i) => {
                    const x = 95 + i * 92;
                    return (
                      <g key={d.date}>
                        <text
                          x={x}
                          y={198}
                          textAnchor="middle"
                          fontSize="11"
                          fontWeight="700"
                          fill="#334155"
                        >
                          {d.day}
                        </text>
                        <text x={x} y={212} textAnchor="middle" fontSize="10" fill="#94a3b8">
                          {d.label}
                        </text>
                      </g>
                    );
                  })}
                </svg>
              </div>
            </div>
          )}
        </div>
        )}

        {/* Section 2: Product Performance & Low Stock Warning */}
        {data && (showTopProducts || showLowStock) && (
          <div className={`grid grid-cols-1 ${showTopProducts && showLowStock ? 'lg:grid-cols-2' : ''} gap-6`}>
            {/* Top Products */}
            {showTopProducts && (
            <div className="bg-white p-6 rounded-3xl border border-slate-200 shadow-xs">
              <div className="flex items-center justify-between gap-2 mb-4">
                <div className="flex items-center space-x-2 min-w-0">
                  <Package className="w-5 h-5 text-[#0D9488] shrink-0" />
                  <h4 className="text-sm font-black text-slate-900 truncate">
                    {isSimpleMode ? 'Produk Terlaris' : 'Produk Terlaris (Top Movers)'}
                  </h4>
                </div>
                <div className="flex items-center gap-2 shrink-0">
                  <span className="text-xs text-slate-500 font-medium hidden sm:inline">
                    {isSimpleMode ? '5 Teratas' : 'Berdasarkan Volume'}
                  </span>
                  {onNavigateToReport && (
                    <button
                      type="button"
                      onClick={() =>
                        onNavigateToReport({
                          group: 'sales',
                          report: 'sales_by_product',
                          ...buildReportPeriodOpts(),
                        })
                      }
                      className="inline-flex items-center gap-0.5 px-2.5 py-1 rounded-lg bg-teal-50 hover:bg-teal-100 text-[#0F766E] text-xs font-bold transition-colors cursor-pointer"
                    >
                      <span>Laporan Produk</span>
                      <ChevronRight className="w-3.5 h-3.5" />
                    </button>
                  )}
                </div>
              </div>

              <div className="space-y-3">
                {data.top_products.length === 0 ? (
                  <p className="text-xs text-slate-400 text-center py-6">
                    Belum ada penjualan produk pada periode ini.
                  </p>
                ) : (
                  data.top_products.map((p, idx) => (
                    <div
                      key={p.variant_id}
                      className="flex items-center justify-between p-3.5 rounded-2xl bg-slate-50 border border-slate-100 text-xs"
                    >
                      <div className="flex items-center space-x-3">
                        <div className="w-7 h-7 rounded-xl bg-teal-500/10 text-[#0D9488] font-black flex items-center justify-center text-xs">
                          {idx + 1}
                        </div>
                        <div>
                          <h5 className="font-bold text-slate-900">{p.product_name}</h5>
                          <p className="text-[11px] text-slate-500">{p.variant_name}</p>
                        </div>
                      </div>
                      <div className="text-right tabular-nums">
                        <p className="font-black text-slate-900">
                          {p.quantity_sold.toLocaleString('id-ID')} unit
                        </p>
                        <p className="text-[11px] font-bold text-[#0D9488]">
                          {isSimpleMode ? 'Laba kotor: ' : 'Laba: '}Rp {p.profit.toLocaleString('id-ID')}
                        </p>
                      </div>
                    </div>
                  ))
                )}
              </div>
            </div>
            )}

            {/* Low Stock Alerts */}
            {showLowStock && (
            <div className="bg-white p-6 rounded-3xl border border-slate-200 shadow-xs">
              <div className="flex items-center justify-between gap-2 mb-4">
                <div className="flex items-center space-x-2 min-w-0">
                  <AlertTriangle className="w-5 h-5 text-amber-500 shrink-0" />
                  <h4 className="text-sm font-black text-slate-900 truncate">
                    {isSimpleMode ? 'Stok Menipis' : 'Peringatan Stok Gudang Kritis'}
                  </h4>
                </div>
                <div className="flex items-center gap-2 shrink-0">
                  <span className="text-xs text-amber-800 bg-amber-50 px-2.5 py-0.5 rounded-full font-bold border border-amber-200 hidden sm:inline">
                    Perlu Restock
                  </span>
                  {onNavigateToReport && (
                    <button
                      type="button"
                      onClick={() =>
                        onNavigateToReport({
                          group: 'inventory',
                          report: 'inventory_critical',
                        })
                      }
                      className="inline-flex items-center gap-0.5 px-2.5 py-1 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-900 border border-amber-200 text-xs font-bold transition-colors cursor-pointer"
                    >
                      <span>Laporan Stok</span>
                      <ChevronRight className="w-3.5 h-3.5" />
                    </button>
                  )}
                </div>
              </div>

              <div className="space-y-3">
                {data.low_stock_alerts.length === 0 ? (
                  <p className="text-xs text-slate-400 text-center py-6">
                    Semua stok gudang dalam kondisi aman.
                  </p>
                ) : (
                  data.low_stock_alerts.map((alert, idx) => (
                    <div
                      key={idx}
                      className="flex items-center justify-between p-3.5 rounded-2xl bg-amber-50/40 border border-amber-200 text-xs"
                    >
                      <div>
                        <h5 className="font-bold text-slate-900">{alert.product_name}</h5>
                        <p className="text-[11px] text-slate-500 tabular-nums">
                          {isSimpleMode ? 'Batas min: ' : 'Batas Minimum: '}
                          {alert.reorder_point.toLocaleString('id-ID')} unit
                        </p>
                      </div>
                      <div className="text-right tabular-nums">
                        <span className="px-2.5 py-1 rounded-xl bg-rose-100 text-rose-800 font-black text-xs">
                          Sisa: {alert.available_qty.toLocaleString('id-ID')} unit
                        </span>
                      </div>
                    </div>
                  ))
                )}
              </div>
            </div>
            )}
          </div>
        )}
      </div>

      <ExportReportModal
        isOpen={isExportModalOpen}
        onClose={() => setIsExportModalOpen(false)}
        defaultType="executive_summary"
      />

      <DailySummaryModal
        isOpen={isSummaryModalOpen}
        onClose={() => setIsSummaryModalOpen(false)}
        defaultDate={data?.date || selectedDate}
      />
    </div>
  );
};
