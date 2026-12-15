import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { apiClient } from '../../services/api/apiClient';
import { useExperience } from '../../hooks/useExperience';
import {
  FileBarChart2,
  Download,
  FileText,
  RefreshCw,
  Search,
  Calendar,
  Building2,
  Warehouse,
  ShoppingBag,
  Boxes,
  Truck,
  Landmark,
} from 'lucide-react';

type ReportGroupId = 'sales' | 'inventory' | 'procurement' | 'finance';
type DatePresetId = 'today' | '7days' | 'month' | 'custom';

interface ReportColumn {
  key: string;
  label: string;
  align?: 'left' | 'right' | 'center';
  format?: 'currency' | 'number' | 'percent' | 'text';
}

interface ReportKpi {
  label: string;
  value: number;
  format: 'currency' | 'number' | 'percent';
}

interface ReportCenterPayload {
  group: ReportGroupId;
  report: string;
  title: string;
  subtitle: string;
  start_date: string;
  end_date: string;
  timezone?: string;
  total_rows?: number;
  kpis: ReportKpi[];
  columns: ReportColumn[];
  rows: Record<string, any>[];
  branches: Array<{ id: number; name: string }>;
  warehouses: Array<{ id: number; name: string; warehouse_code: string }>;
}

const SIMPLE_REPORTS: Array<{
  group: ReportGroupId;
  id: string;
  label: string;
}> = [
  { group: 'sales', id: 'sales_summary', label: 'Rekap Penjualan' },
  { group: 'sales', id: 'sales_by_product', label: 'Penjualan Produk' },
  { group: 'inventory', id: 'inventory_critical', label: 'Stok Menipis' },
];

const REPORT_GROUPS: Array<{
  id: ReportGroupId;
  label: string;
  icon: React.ComponentType<{ className?: string }>;
  reports: Array<{ id: string; label: string }>;
}> = [
  {
    id: 'sales',
    label: 'Penjualan',
    icon: ShoppingBag,
    reports: [
      { id: 'sales_summary', label: 'Rekap Harian & Cabang' },
      { id: 'sales_by_payment', label: 'Per Metode Bayar' },
      { id: 'sales_by_cashier', label: 'Kinerja Kasir' },
      { id: 'sales_by_product', label: 'Produk & Laba Kotor' },
      { id: 'sales_by_customer', label: 'Top Pelanggan' },
      { id: 'sales_discounts_returns', label: 'Diskon & Pajak' },
      { id: 'sales_returns', label: 'Retur Penjualan' },
    ],
  },
  {
    id: 'inventory',
    label: 'Stok & Gudang',
    icon: Boxes,
    reports: [
      { id: 'inventory_valuation', label: 'Valuasi Aset Stok (MAC)' },
      { id: 'inventory_consolidation', label: 'Konsolidasi Stok & In-Transit' },
      { id: 'inventory_by_branch', label: 'Stok per Cabang' },
      { id: 'inventory_transfers', label: 'Transfer Antar Gudang' },
      { id: 'inventory_stock_card', label: 'Kartu Stok & Mutasi' },
      { id: 'inventory_turnover', label: 'Fast vs Slow / Dead Stock' },
      { id: 'inventory_critical', label: 'Stok Kritis & Rekomendasi' },
      { id: 'inventory_opname', label: 'Selisih Stok Opname' },
    ],
  },
  {
    id: 'procurement',
    label: 'Pembelian & Supplier',
    icon: Truck,
    reports: [
      { id: 'procurement_orders', label: 'Rekap Purchase Order (PO)' },
      { id: 'procurement_by_supplier', label: 'Pembelian & Utang Supplier' },
    ],
  },
  {
    id: 'finance',
    label: 'Keuangan & Pajak',
    icon: Landmark,
    reports: [
      { id: 'finance_pnl', label: 'Laba Rugi Toko (SAK)' },
      { id: 'finance_cashflow', label: 'Arus Kas Masuk & Keluar' },
      { id: 'finance_ar_ap', label: 'Piutang & Utang' },
      { id: 'finance_tax', label: 'Rekap Pajak (PPN)' },
    ],
  },
];

const formatValue = (val: any, format?: string): string => {
  if (val === null || val === undefined || val === '') return '-';
  const num = Number(val);
  if (format === 'currency') {
    return `Rp ${Math.round(num).toLocaleString('id-ID')}`;
  }
  if (format === 'number') {
    return Number.isInteger(num)
      ? num.toLocaleString('id-ID')
      : num.toLocaleString('id-ID', { maximumFractionDigits: 2 });
  }
  if (format === 'percent') {
    return `${num.toLocaleString('id-ID', { maximumFractionDigits: 1 })}%`;
  }
  return String(val);
};

const formatLocalIsoDate = (date: Date): string => {
  const y = date.getFullYear();
  const m = String(date.getMonth() + 1).padStart(2, '0');
  const d = String(date.getDate()).padStart(2, '0');
  return `${y}-${m}-${d}`;
};

const getTodayIso = (): string => formatLocalIsoDate(new Date());
const getMonthStartIso = (): string => {
  const now = new Date();
  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-01`;
};

export interface ReportCenterNavigationTarget {
  group?: ReportGroupId;
  report?: string;
  period?: DatePresetId;
  startDate?: string;
  endDate?: string;
  nonce: number;
}

interface ReportCenterScreenProps {
  initialTarget?: ReportCenterNavigationTarget | null;
}

export const ReportCenterScreen: React.FC<ReportCenterScreenProps> = ({ initialTarget }) => {
  const { mode: experienceMode, reports: allowedReports, hasFeature } = useExperience();
  const canCsvExport = hasFeature('reporting.csv_export');
  const isSimpleMode = experienceMode === 'simple';

  const [group, setGroup] = useState<ReportGroupId>(() => initialTarget?.group ?? 'sales');
  const [report, setReport] = useState<string>(() => initialTarget?.report ?? 'sales_summary');
  const [datePreset, setDatePreset] = useState<DatePresetId>(
    () => initialTarget?.period ?? (isSimpleMode ? 'today' : 'month')
  );
  const [startDate, setStartDate] = useState<string>(
    () => initialTarget?.startDate ?? (isSimpleMode ? getTodayIso() : getMonthStartIso())
  );
  const [endDate, setEndDate] = useState<string>(() => initialTarget?.endDate ?? getTodayIso());
  const [branchId, setBranchId] = useState<string>('all');
  const [warehouseId, setWarehouseId] = useState<string>('all');
  const [search, setSearch] = useState<string>('');
  const [loading, setLoading] = useState<boolean>(true);
  const [payload, setPayload] = useState<ReportCenterPayload | null>(null);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);

  const allowedReportSet = useMemo(() => {
    if (!allowedReports || allowedReports.length === 0) return null;
    return new Set(allowedReports);
  }, [allowedReports]);

  const simpleVisibleReports = useMemo(() => {
    if (!allowedReportSet) return SIMPLE_REPORTS;
    const filtered = SIMPLE_REPORTS.filter((r) => allowedReportSet.has(r.id));
    return filtered.length > 0 ? filtered : SIMPLE_REPORTS;
  }, [allowedReportSet]);

  const visibleGroups = useMemo(() => {
    if (!allowedReportSet) return REPORT_GROUPS;
    const filtered = REPORT_GROUPS.map((g) => ({
      ...g,
      reports: g.reports.filter((r) => allowedReportSet.has(r.id)),
    })).filter((g) => g.reports.length > 0);
    return filtered.length > 0 ? filtered : REPORT_GROUPS;
  }, [allowedReportSet]);

  const activeGroupObj = useMemo(
    () => visibleGroups.find((g) => g.id === group) || visibleGroups[0],
    [visibleGroups, group]
  );

  // Sinkronkan laporan aktif ketika mode berubah atau saat Simple mode aktif
  useEffect(() => {
    if (isSimpleMode) {
      const currentSimple = simpleVisibleReports.find((r) => r.id === report);
      if (!currentSimple && simpleVisibleReports.length > 0) {
        setGroup(simpleVisibleReports[0].group);
        setReport(simpleVisibleReports[0].id);
      }
    } else {
      const hasCurrent = visibleGroups.some((g) => g.reports.some((r) => r.id === report));
      if (!hasCurrent && visibleGroups.length > 0 && visibleGroups[0].reports.length > 0) {
        setGroup(visibleGroups[0].id);
        setReport(visibleGroups[0].reports[0].id);
      }
    }
  }, [isSimpleMode, simpleVisibleReports, visibleGroups, report]);

  useEffect(() => {
    if (!initialTarget) return;
    if (initialTarget.group) setGroup(initialTarget.group);
    if (initialTarget.report) setReport(initialTarget.report);
    if (initialTarget.period) {
      setDatePreset(initialTarget.period);
    }
    if (initialTarget.startDate) {
      setStartDate(initialTarget.startDate);
    }
    if (initialTarget.endDate) {
      setEndDate(initialTarget.endDate);
    }
  }, [initialTarget]);

  const fetchReport = useCallback(async () => {
    setLoading(true);
    setErrorMsg(null);
    try {
      const params: Record<string, string> = {
        group,
        report,
        start_date: startDate,
        end_date: endDate,
      };
      if (branchId !== 'all') params.branch_id = branchId;
      if (warehouseId !== 'all') params.warehouse_id = warehouseId;
      if (search.trim() !== '') params.search = search.trim();

      const res: any = await apiClient.get('/reporting/center', { params });
      const data: ReportCenterPayload = res?.data?.columns ? res.data : res?.data?.data;
      if (data) setPayload(data);
    } catch (err: any) {
      setErrorMsg(err?.response?.data?.detail || err?.response?.data?.message || 'Gagal memuat laporan.');
    } finally {
      setLoading(false);
    }
  }, [group, report, startDate, endDate, branchId, warehouseId, search]);

  useEffect(() => {
    const timer = window.setTimeout(() => {
      fetchReport();
    }, search.trim() === '' ? 0 : 300);
    return () => window.clearTimeout(timer);
  }, [fetchReport, search]);

  const handleSelectGroup = (nextGroup: ReportGroupId) => {
    setGroup(nextGroup);
    const grp = visibleGroups.find((g) => g.id === nextGroup);
    if (grp && grp.reports.length > 0) {
      setReport(grp.reports[0].id);
    }
  };

  const applyDatePreset = (preset: DatePresetId) => {
    setDatePreset(preset);
    if (preset === 'custom') return;
    const now = new Date();
    const today = formatLocalIsoDate(now);
    if (preset === 'today') {
      setStartDate(today);
      setEndDate(today);
    } else if (preset === '7days') {
      const past = new Date(now);
      past.setDate(now.getDate() - 6);
      setStartDate(formatLocalIsoDate(past));
      setEndDate(today);
    } else {
      setStartDate(getMonthStartIso());
      setEndDate(today);
    }
  };

  const [isExportingCsv, setIsExportingCsv] = useState(false);

  const handleExportCsv = async () => {
    if (!payload) return;
    setIsExportingCsv(true);
    try {
      const exportType =
        group === 'inventory'
          ? 'inventory'
          : report === 'sales_by_product'
            ? 'sales_items'
            : 'sales';
      const res = await apiClient.get('/reporting/export/stream', {
        params: {
          type: exportType,
          start_date: payload.start_date,
          end_date: payload.end_date,
          ...(branchId ? { branch_id: branchId } : {}),
        },
        responseType: 'blob',
      });
      const blob = new Blob([res.data], { type: 'text/csv;charset=utf-8;' });
      const url = URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.href = url;
      link.download = `salampos-${exportType}-${payload.start_date}.csv`;
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
      URL.revokeObjectURL(url);
    } finally {
      setIsExportingCsv(false);
    }
  };

  const handleExportExcel = () => {
    if (!payload) return;
    const escapeHtml = (str: string) =>
      String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

    const headerCells = payload.columns
      .map(
        (c) =>
          `<th style="text-align:${c.align || 'left'};background:#115e59;color:#fff;">${escapeHtml(
            c.label
          )}</th>`
      )
      .join('');

    const bodyRows =
      payload.rows.length === 0
        ? `<tr><td colspan="${payload.columns.length}" style="text-align:center;color:#64748b;font-style:italic;">Belum ada data pada periode ini.</td></tr>`
        : payload.rows
            .map(
              (row) =>
                `<tr>${payload.columns
                  .map((col) => {
                    const raw = row[col.key];
                    if (col.format === 'currency' || col.format === 'number') {
                      const num = Number(raw ?? 0);
                      return `<td style="text-align:right;mso-number-format:'\\#\\,\\#\\#0';">${Math.round(
                        num
                      )}</td>`;
                    }
                    return `<td style="text-align:${col.align || 'left'};">${escapeHtml(
                      formatValue(raw, col.format)
                    )}</td>`;
                  })
                  .join('')}</tr>`
            )
            .join('');

    const html = `
      <html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">
      <head>
        <meta charset="UTF-8" />
        <!--[if gte mso 9]><xml><x:ExcelWorkbook><x:ExcelWorksheets><x:ExcelWorksheet><x:Name>Laporan</x:Name><x:WorksheetOptions><x:DisplayGridlines/></x:WorksheetOptions></x:ExcelWorksheet></x:ExcelWorksheets></x:ExcelWorkbook></xml><![endif]-->
        <style>
          body { font-family: 'Plus Jakarta Sans', Arial, sans-serif; font-size: 10.5pt; color: #0f172a; }
          table { border-collapse: collapse; width: 100%; }
          th, td { border: 1px solid #cbd5e1; padding: 6px 10px; }
          .title { font-size: 14pt; font-weight: bold; color: #115e59; border: none; padding: 4px 0; }
          .subtitle { font-size: 10pt; color: #475569; border: none; padding: 2px 0 12px 0; }
        </style>
      </head>
      <body>
        <table>
          <tr><td colspan="${payload.columns.length}" class="title">${escapeHtml(payload.title)} - SalamPOS</td></tr>
          <tr><td colspan="${payload.columns.length}" class="subtitle">Periode: ${escapeHtml(
      payload.start_date
    )} s.d. ${escapeHtml(payload.end_date)} | Dicetak: ${escapeHtml(
      new Date().toLocaleString('id-ID')
    )}</td></tr>
          <tr>${headerCells}</tr>
          ${bodyRows}
        </table>
      </body>
      </html>
    `;

    const blob = new Blob(['\uFEFF' + html], { type: 'application/vnd.ms-excel;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `salampos-${payload.report}-${payload.start_date}.xls`;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(url);
  };

  const handleExportPdf = () => {
    if (!payload) return;
    const escapeHtml = (str: string) =>
      String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

    const kpiHtml = payload.kpis
      .map(
        (k) =>
          `<div class="kpi"><span class="kpi-lbl">${escapeHtml(k.label)}</span><span class="kpi-val">${escapeHtml(
            formatValue(k.value, k.format)
          )}</span></div>`
      )
      .join('');

    const thHtml = payload.columns
      .map((c) => `<th style="text-align:${c.align || 'left'};">${escapeHtml(c.label)}</th>`)
      .join('');

    const trHtml =
      payload.rows.length === 0
        ? `<tr><td colspan="${payload.columns.length}" style="text-align:center;color:#64748b;padding:18px;">Belum ada data pada periode ini.</td></tr>`
        : payload.rows
            .map(
              (row) =>
                `<tr>${payload.columns
                  .map(
                    (col) =>
                      `<td style="text-align:${col.align || 'left'};" class="${
                        col.format ? 'num' : ''
                      }">${escapeHtml(formatValue(row[col.key], col.format))}</td>`
                  )
                  .join('')}</tr>`
            )
            .join('');

    const win = window.open('', '_blank', 'width=980,height=740');
    if (!win) {
      alert('Popup diblokir browser. Izinkan popup untuk mencetak/simpan PDF.');
      return;
    }
    win.document.open();
    win.document.write(`
      <!DOCTYPE html>
      <html lang="id">
      <head>
        <meta charset="UTF-8" />
        <title>${escapeHtml(payload.title)} - SalamPOS</title>
        <style>
          @page { size: A4 landscape; margin: 14mm; }
          body { font-family: 'Plus Jakarta Sans', 'Segoe UI', Arial, sans-serif; color: #0f172a; margin: 0; padding: 20px; }
          .header { display: flex; justify-content: space-between; border-bottom: 2px solid #0d9488; padding-bottom: 12px; margin-bottom: 16px; }
          .brand { font-size: 18px; font-weight: 800; color: #115e59; }
          .title { font-size: 15px; font-weight: 700; margin-top: 2px; }
          .meta { text-align: right; font-size: 11.5px; color: #475569; line-height: 1.5; }
          .kpis { display: flex; flex-wrap: wrap; gap: 12px; margin-bottom: 16px; }
          .kpi { padding: 10px 14px; border: 1px solid #e2e8f0; border-radius: 8px; background: #f8fafc; min-width: 150px; }
          .kpi-lbl { display: block; font-size: 10px; font-weight: 700; text-transform: uppercase; color: #64748b; }
          .kpi-val { display: block; font-size: 14px; font-weight: 800; color: #0f172a; margin-top: 2px; font-variant-numeric: tabular-nums; }
          table { width: 100%; border-collapse: collapse; font-size: 11.5px; }
          th { background: #115e59; color: #fff; padding: 8px 10px; font-size: 10.5px; text-transform: uppercase; }
          td { padding: 7px 10px; border-bottom: 1px solid #e2e8f0; }
          .num { font-variant-numeric: tabular-nums; font-weight: 600; }
          @media print { body { padding: 0; } }
        </style>
      </head>
      <body>
        <div class="header">
          <div>
            <div class="brand">SalamPOS</div>
            <div class="title">${escapeHtml(payload.title)}</div>
          </div>
          <div class="meta">
            <div><strong>Periode:</strong> ${escapeHtml(payload.start_date)} s.d. ${escapeHtml(
      payload.end_date
    )}</div>
            <div><strong>Tanggal Cetak:</strong> ${escapeHtml(new Date().toLocaleString('id-ID'))}</div>
          </div>
        </div>
        <div class="kpis">${kpiHtml}</div>
        <table>
          <thead><tr>${thHtml}</tr></thead>
          <tbody>${trHtml}</tbody>
        </table>
        <script>window.onload = function(){ setTimeout(function(){ window.print(); }, 250); };</script>
      </body>
      </html>
    `);
    win.document.close();
  };

  return (
    <div className="flex-1 bg-slate-50 p-4 sm:p-6 lg:p-8 overflow-y-auto font-['Plus_Jakarta_Sans']">
      <div className="max-w-7xl mx-auto space-y-5">
        {/* Header Card */}
        <div className="bg-white p-5 rounded-3xl border border-slate-200 shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
          <div className="flex items-start gap-3.5">
            <div className="w-11 h-11 rounded-2xl bg-[#0D9488] text-white flex items-center justify-center shrink-0 shadow-xs">
              <FileBarChart2 className="w-5 h-5" />
            </div>
            <div>
              <div className="flex flex-wrap items-center gap-2">
                <h2 className="text-xl font-black text-slate-900 tracking-tight">
                  {isSimpleMode ? 'Laporan Penjualan & Stok' : 'Pusat Laporan Bisnis'}
                </h2>
                {isSimpleMode && (
                  <span className="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wider bg-teal-50 text-[#0F766E] border border-teal-200">
                    Mode Simple
                  </span>
                )}
              </div>
              <p className="text-xs sm:text-sm text-slate-500 mt-0.5">
                {isSimpleMode
                  ? 'Rekap penjualan, produk terjual, dan stok menipis. Siap ekspor Excel & PDF.'
                  : 'Laporan lengkap Penjualan, Stok & Gudang, Pembelian, serta Keuangan & Pajak siap ekspor Excel & PDF.'}
              </p>
            </div>
          </div>

          <div className="flex flex-wrap items-center gap-2">
            {canCsvExport && (
              <>
                <button
                  type="button"
                  onClick={handleExportCsv}
                  disabled={!payload || loading || isExportingCsv}
                  className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold transition-colors cursor-pointer disabled:opacity-50"
                >
                  <Download className="w-4 h-4 text-[#0D9488]" />
                  <span>{isExportingCsv ? 'Mengunduh...' : 'Ekspor CSV'}</span>
                </button>
                <button
                  type="button"
                  onClick={handleExportExcel}
                  disabled={!payload || loading}
                  className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs font-bold transition-colors"
                >
                  <Download className="w-4 h-4 text-emerald-700" />
                  <span>Ekspor Excel (.xls)</span>
                </button>
                <button
                  type="button"
                  onClick={handleExportPdf}
                  disabled={!payload || loading}
                  className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-[#0D9488] hover:bg-[#0F766E] text-white text-xs font-bold shadow-xs transition-colors"
                >
                  <FileText className="w-4 h-4" />
                  <span>Ekspor PDF</span>
                </button>
              </>
            )}
            <button
              type="button"
              onClick={fetchReport}
              disabled={loading}
              className="p-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-600"
              title="Muat Ulang"
            >
              <RefreshCw className={`w-4 h-4 ${loading ? 'animate-spin text-[#0D9488]' : ''}`} />
            </button>
          </div>
        </div>

        {/* Pilihan Laporan & Filter */}
        <div className="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs space-y-3.5">
          {isSimpleMode ? (
            <div className="flex flex-wrap items-center gap-2 pb-1">
              {simpleVisibleReports.map((r) => {
                const isActive = report === r.id;
                return (
                  <button
                    key={r.id}
                    type="button"
                    onClick={() => {
                      setGroup(r.group);
                      setReport(r.id);
                    }}
                    className={`px-4 py-2 rounded-xl text-xs font-bold transition-all cursor-pointer ${
                      isActive
                        ? 'bg-[#0D9488] text-white shadow-xs'
                        : 'bg-slate-100 text-slate-700 hover:bg-slate-200'
                    }`}
                  >
                    {r.label}
                  </button>
                );
              })}
            </div>
          ) : (
            <>
              {/* 4 Group Tabs */}
              <div className="flex flex-wrap items-center gap-2 border-b border-slate-100 pb-3">
                {visibleGroups.map((g) => {
                  const Icon = g.icon;
                  const isActive = group === g.id;
                  return (
                    <button
                      key={g.id}
                      type="button"
                      onClick={() => handleSelectGroup(g.id)}
                      className={`inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold transition-all ${
                        isActive
                          ? 'bg-[#0D9488] text-white shadow-xs'
                          : 'bg-slate-100 text-slate-700 hover:bg-slate-200'
                      }`}
                    >
                      <Icon className="w-4 h-4" />
                      <span>{g.label}</span>
                    </button>
                  );
                })}
              </div>

              {/* Report Pills inside active Group */}
              <div className="flex flex-wrap items-center gap-1.5">
                {activeGroupObj.reports.map((r) => (
                  <button
                    key={r.id}
                    type="button"
                    onClick={() => setReport(r.id)}
                    className={`px-3 py-1.5 rounded-lg text-xs font-semibold border transition-all ${
                      report === r.id
                        ? 'bg-teal-50 text-teal-900 border-teal-300 font-bold'
                        : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'
                    }`}
                  >
                    {r.label}
                  </button>
                ))}
              </div>
            </>
          )}

          {/* Filter Universal */}
          <div className="flex flex-wrap items-center gap-2.5 pt-2 border-t border-slate-100">
            <div className="flex flex-wrap bg-slate-100 p-1 rounded-xl border border-slate-200 text-xs font-bold">
              {(
                isSimpleMode
                  ? [
                      { id: 'today', label: 'Hari Ini' },
                      { id: '7days', label: '7 Hari' },
                      { id: 'month', label: 'Bulan Ini' },
                      { id: 'custom', label: 'Rentang Tanggal' },
                    ]
                  : [
                      { id: 'today', label: 'Hari Ini' },
                      { id: '7days', label: '7 Hari' },
                      { id: 'month', label: 'Bulan Ini' },
                    ]
              ).map((p) => (
                <button
                  key={p.id}
                  type="button"
                  onClick={() => applyDatePreset(p.id as DatePresetId)}
                  className={`px-2.5 py-1 rounded-lg transition-all cursor-pointer ${
                    datePreset === p.id
                      ? 'bg-white text-[#0F766E] shadow-xs'
                      : 'text-slate-600 hover:bg-white/60 hover:text-slate-900'
                  }`}
                >
                  {p.label}
                </button>
              ))}
            </div>

            {(!isSimpleMode || datePreset === 'custom') && (
              <div className="flex items-center gap-1.5 text-xs">
                <Calendar className="w-3.5 h-3.5 text-slate-400" />
                <input
                  type="date"
                  value={startDate}
                  onChange={(e) => {
                    setDatePreset('custom');
                    setStartDate(e.target.value);
                  }}
                  aria-label="Tanggal Mulai"
                  className="px-2.5 py-1.5 rounded-xl border border-slate-200 bg-slate-50 font-semibold text-slate-700"
                />
                <span className="text-slate-400">s.d.</span>
                <input
                  type="date"
                  value={endDate}
                  onChange={(e) => {
                    setDatePreset('custom');
                    setEndDate(e.target.value);
                  }}
                  aria-label="Tanggal Akhir"
                  className="px-2.5 py-1.5 rounded-xl border border-slate-200 bg-slate-50 font-semibold text-slate-700"
                />
              </div>
            )}

            {group === 'inventory' ? (
              (!isSimpleMode || (payload?.warehouses?.length ?? 0) > 1) && (
                <div className="flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl border border-slate-200 bg-slate-50 text-xs font-semibold text-slate-700">
                  <Warehouse className="w-3.5 h-3.5 text-teal-600" />
                  <select
                    value={warehouseId}
                    onChange={(e) => setWarehouseId(e.target.value)}
                    aria-label="Filter Gudang"
                    className="bg-transparent outline-none cursor-pointer"
                  >
                    <option value="all">Semua Gudang</option>
                    {(payload?.warehouses || []).map((w) => (
                      <option key={w.id} value={String(w.id)}>
                        {w.name}
                      </option>
                    ))}
                  </select>
                </div>
              )
            ) : (
              (!isSimpleMode || (payload?.branches?.length ?? 0) > 1) && (
                <div className="flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl border border-slate-200 bg-slate-50 text-xs font-semibold text-slate-700">
                  <Building2 className="w-3.5 h-3.5 text-teal-600" />
                  <select
                    value={branchId}
                    onChange={(e) => setBranchId(e.target.value)}
                    aria-label="Filter Cabang"
                    className="bg-transparent outline-none cursor-pointer"
                  >
                    <option value="all">Semua Cabang</option>
                    {(payload?.branches || []).map((b) => (
                      <option key={b.id} value={String(b.id)}>
                        {b.name}
                      </option>
                    ))}
                  </select>
                </div>
              )
            )}

            <div className="relative flex-1 min-w-[180px] sm:max-w-xs">
              <Search className="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
              <input
                type="text"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                placeholder={isSimpleMode ? 'Cari barang atau cabang...' : 'Cari di laporan ini...'}
                className="w-full pl-8 pr-3 py-1.5 rounded-xl border border-slate-200 bg-slate-50 text-xs focus:outline-none focus:ring-2 focus:ring-[#0D9488]"
              />
            </div>
          </div>
        </div>

        {errorMsg && (
          <div className="bg-rose-50 border border-rose-200 text-rose-700 px-4 py-3 rounded-xl text-xs font-medium">
            {errorMsg}
          </div>
        )}

        {/* KPI Ringkas */}
        {payload && payload.kpis.length > 0 && (
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            {payload.kpis.map((kpi, idx) => (
              <div key={idx} className="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs">
                <p className="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{kpi.label}</p>
                <p className="text-xl font-black text-slate-900 mt-1 tabular-nums">
                  {formatValue(kpi.value, kpi.format)}
                </p>
              </div>
            ))}
          </div>
        )}

        {/* Tabel Laporan */}
        {payload && (
          <div className="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
            <div className="px-5 py-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
              <div>
                <h3 className="text-sm font-black text-slate-900">{payload.title}</h3>
                <p className="text-xs text-slate-500">{payload.subtitle}</p>
              </div>
              <span className="text-xs text-slate-500 font-semibold tabular-nums">
                {payload.total_rows && payload.total_rows > payload.rows.length
                  ? `Menampilkan ${payload.rows.length.toLocaleString('id-ID')} dari ${payload.total_rows.toLocaleString('id-ID')} baris`
                  : `${payload.rows.length.toLocaleString('id-ID')} baris`}
              </span>
            </div>

            <div className="overflow-x-auto">
              <table className="w-full text-left border-collapse text-xs">
                <thead>
                  <tr className="bg-slate-50 border-b border-slate-200 text-slate-500 font-black uppercase tracking-wider">
                    {payload.columns.map((col) => (
                      <th
                        key={col.key}
                        className={`py-3.5 px-4 ${
                          col.align === 'right'
                            ? 'text-right'
                            : col.align === 'center'
                            ? 'text-center'
                            : 'text-left'
                        }`}
                      >
                        {col.label}
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {loading ? (
                    <tr>
                      <td colSpan={payload.columns.length} className="py-10 text-center text-slate-400">
                        Memuat data laporan...
                      </td>
                    </tr>
                  ) : payload.rows.length === 0 ? (
                    <tr>
                      <td colSpan={payload.columns.length} className="py-10 text-center text-slate-400">
                        Belum ada data untuk kriteria filter ini.
                      </td>
                    </tr>
                  ) : (
                    payload.rows.map((row, rIdx) => (
                      <tr key={rIdx} className="hover:bg-slate-50/70 transition-colors">
                        {payload.columns.map((col) => (
                          <td
                            key={col.key}
                            className={`py-3 px-4 ${
                              col.align === 'right'
                                ? 'text-right font-semibold tabular-nums'
                                : col.align === 'center'
                                ? 'text-center'
                                : 'text-left'
                            } ${col.format ? 'tabular-nums' : ''}`}
                          >
                            {formatValue(row[col.key], col.format)}
                          </td>
                        ))}
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          </div>
        )}
      </div>
    </div>
  );
};
