import React, { useCallback, useEffect, useState } from 'react';
import { apiClient } from '../../services/api/apiClient';
import {
  ShieldCheck,
  Building2,
  Globe,
  Download,
  RefreshCw,
  Search,
  Eye,
  X,
  Lock,
  AlertTriangle,
  Headphones,
  Calendar,
} from 'lucide-react';

interface AuditItem {
  id: string;
  domain: 'internal' | 'platform';
  module: string;
  action: string;
  description: string;
  actor_id: number | null;
  actor_name: string;
  actor_role: string;
  branch_id: number | null;
  branch_name: string;
  severity: 'normal' | 'important' | 'critical';
  subject_type: string | null;
  subject_id: number | null;
  old_values: Record<string, any> | null;
  new_values: Record<string, any> | null;
  impersonated_by: string | null;
  is_support_session?: boolean;
  ip_address: string;
  created_at: string;
}

interface AuditPayload {
  summary: {
    internal_today_count: number;
    sensitive_count: number;
    platform_events_count: number;
    support_sessions_count: number;
  };
  branches: Array<{ id: number; name: string }>;
  actors: Array<{ id: number; name: string; role: string }>;
  internal_activities: AuditItem[];
  platform_activities: AuditItem[];
}

const MODULE_LABELS: Record<string, string> = {
  sales: 'Penjualan POS',
  shift: 'Shift Kasir',
  catalog: 'Produk & Harga',
  inventory: 'Stok & Gudang',
  tax: 'Pajak & Pembulatan',
  settings: 'Pengaturan Toko',
  auth: 'Autentikasi',
  platform: 'Platform SalamPOS',
  billing: 'Billing & Invoice',
  support: 'Bantuan Teknis',
  saas: 'Langganan SaaS',
};

const formatAuditValue = (val: any): string => {
  if (val === null || val === undefined || val === '') return '-';
  if (typeof val === 'boolean') return val ? 'Ya (Aktif)' : 'Tidak (Non-Aktif)';
  if (typeof val === 'number') return val.toLocaleString('id-ID');
  if (typeof val === 'object') return JSON.stringify(val);
  return String(val);
};

export const TenantAuditScreen: React.FC = () => {
  const [activeDomain, setActiveDomain] = useState<'internal' | 'platform'>('internal');
  const [loading, setLoading] = useState(true);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);
  const [payload, setPayload] = useState<AuditPayload | null>(null);

  // Filter States
  const [search, setSearch] = useState('');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');
  const [severityFilter, setSeverityFilter] = useState<'all' | 'sensitive'>('all');
  const [branchId, setBranchId] = useState('');
  const [actorId, setActorId] = useState('');
  const [moduleFilter, setModuleFilter] = useState('all');

  // Detail Modal State
  const [selectedItem, setSelectedItem] = useState<AuditItem | null>(null);

  const loadAuditTrail = useCallback(async () => {
    setLoading(true);
    setErrorMsg(null);
    try {
      const params: Record<string, string> = {};
      if (search.trim()) params.search = search.trim();
      if (dateFrom) params.date_from = dateFrom;
      if (dateTo) params.date_to = dateTo;
      if (severityFilter !== 'all') params.severity = severityFilter;
      if (branchId) params.branch_id = branchId;
      if (actorId) params.actor_id = actorId;
      if (moduleFilter !== 'all') params.module = moduleFilter;

      const res: any = await apiClient.get('/saas/audit-trail', { params });
      const data = res?.data?.summary ? res.data : res?.data?.data;
      if (data) {
        setPayload(data);
      }
    } catch (err: any) {
      setErrorMsg(err?.message || 'Gagal memuat riwayat audit aktivitas.');
    } finally {
      setLoading(false);
    }
  }, [search, dateFrom, dateTo, severityFilter, branchId, actorId, moduleFilter]);

  useEffect(() => {
    loadAuditTrail();
  }, [loadAuditTrail]);

  useEffect(() => {
    if (!selectedItem) return;
    const onKeyDown = (e: KeyboardEvent) => {
      if (e.key === 'Escape') setSelectedItem(null);
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [selectedItem]);

  const activeRows =
    activeDomain === 'internal'
      ? payload?.internal_activities ?? []
      : payload?.platform_activities ?? [];

  const handleExportCsv = () => {
    const rows = activeRows;
    const headers = [
      'Waktu',
      'Ranah',
      'Modul',
      'Kode Aksi',
      'Tingkat Risiko',
      'Pelaku',
      'Peran',
      'Cabang',
      'Deskripsi',
      'IP Address',
    ];

    const escapeCsv = (cell: any) => {
      const str = String(cell ?? '').replace(/"/g, '""');
      return `"${str}"`;
    };

    const csvLines = [
      headers.map(escapeCsv).join(','),
      ...rows.map((r) =>
        [
          r.created_at,
          r.domain === 'internal' ? 'Aktivitas Internal Toko' : 'Aktivitas dengan Platform',
          MODULE_LABELS[r.module] || r.module,
          r.action,
          r.severity === 'critical' ? 'Kritis' : r.severity === 'important' ? 'Penting' : 'Normal',
          r.actor_name,
          r.actor_role,
          r.branch_name,
          r.description,
          r.ip_address,
        ]
          .map(escapeCsv)
          .join(',')
      ),
    ];

    const blob = new Blob(['\uFEFF' + csvLines.join('\r\n')], {
      type: 'text/csv;charset=utf-8;',
    });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `SalamPOS-Audit-${activeDomain}-${new Date().toISOString().slice(0, 10)}.csv`;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
  };

  const resetFilters = () => {
    setSearch('');
    setDateFrom('');
    setDateTo('');
    setSeverityFilter('all');
    setBranchId('');
    setActorId('');
    setModuleFilter('all');
  };

  const severityBadge = (sev: AuditItem['severity']) => {
    switch (sev) {
      case 'critical':
        return { label: 'Kritis', cls: 'bg-rose-50 text-rose-700 border-rose-200' };
      case 'important':
        return { label: 'Penting', cls: 'bg-amber-50 text-amber-800 border-amber-200' };
      default:
        return { label: 'Normal', cls: 'bg-slate-100 text-slate-600 border-slate-200' };
    }
  };

  const summary = payload?.summary ?? {
    internal_today_count: 0,
    sensitive_count: 0,
    platform_events_count: 0,
    support_sessions_count: 0,
  };

  return (
    <div className="flex-1 flex flex-col h-full bg-[#F8FAFC] p-4 sm:p-6 lg:p-8 overflow-y-auto animate-fade-in">
      <div className="max-w-6xl mx-auto w-full space-y-6">
        {/* Header */}
        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b border-slate-200">
          <div>
            <div className="flex flex-wrap items-center gap-2">
              <h1 className="text-xl sm:text-2xl font-black text-slate-900 tracking-tight flex items-center gap-2">
                <ShieldCheck className="w-6 h-6 text-[#0D9488]" />
                <span>Audit &amp; Riwayat Aktivitas Sistem</span>
              </h1>
              <span className="inline-flex items-center space-x-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-teal-50 text-teal-800 border border-teal-200">
                <Lock className="w-3 h-3" />
                <span>Read-Only · Log Permanen</span>
              </span>
            </div>
            <p className="text-xs sm:text-sm text-slate-500 mt-1">
              Pemisahan transparan antara audit operasional staf internal toko dan seluruh riwayat layanan dengan Platform SalamPOS.
            </p>
          </div>

          <div className="flex items-center space-x-2 shrink-0">
            <button
              type="button"
              onClick={loadAuditTrail}
              disabled={loading}
              className="px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 rounded-xl text-xs font-bold flex items-center space-x-1.5 cursor-pointer"
            >
              <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin' : ''}`} />
              <span>Muat Ulang</span>
            </button>
            <button
              type="button"
              onClick={handleExportCsv}
              disabled={activeRows.length === 0}
              className="px-4 py-2 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-bold flex items-center space-x-1.5 cursor-pointer disabled:opacity-40 shadow-xs"
            >
              <Download className="w-3.5 h-3.5" />
              <span>Ekspor CSV</span>
            </button>
          </div>
        </div>

        {/* 4 KPI Summary Cards */}
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          <div className="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
            <p className="text-[11px] font-bold uppercase tracking-wider text-slate-400">
              Aktivitas Internal Hari Ini
            </p>
            <h2 className="text-2xl font-black text-slate-900 mt-2 tabular-nums">
              {summary.internal_today_count.toLocaleString('id-ID')}
            </h2>
            <p className="text-[11px] text-slate-500 mt-1">Operasional kasir, stok &amp; pengaturan</p>
          </div>

          <div className="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
            <p className="text-[11px] font-bold uppercase tracking-wider text-slate-400">
              Aksi Sensitif &amp; Kritis
            </p>
            <h2 className="text-2xl font-black text-rose-700 mt-2 tabular-nums">
              {summary.sensitive_count.toLocaleString('id-ID')}
            </h2>
            <p className="text-[11px] text-slate-500 mt-1">Ubah harga, pajak, retur &amp; selisih kas</p>
          </div>

          <div className="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
            <p className="text-[11px] font-bold uppercase tracking-wider text-slate-400">
              Riwayat Layanan Platform
            </p>
            <h2 className="text-2xl font-black text-teal-800 mt-2 tabular-nums">
              {summary.platform_events_count.toLocaleString('id-ID')}
            </h2>
            <p className="text-[11px] text-slate-500 mt-1">Billing, paket, modul &amp; tiket bantuan</p>
          </div>

          <div className="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
            <p className="text-[11px] font-bold uppercase tracking-wider text-slate-400">
              Sesi Bantuan Teknis
            </p>
            <h2 className="text-2xl font-black text-amber-700 mt-2 tabular-nums">
              {summary.support_sessions_count.toLocaleString('id-ID')}
            </h2>
            <p className="text-[11px] text-slate-500 mt-1">Akses Mode Bantuan tim SalamPOS</p>
          </div>
        </div>

        {/* 2 Domain Tabs */}
        <div className="flex flex-wrap gap-2 border-b border-slate-200 pb-3">
          <button
            type="button"
            onClick={() => setActiveDomain('internal')}
            className={`px-4 py-2.5 rounded-xl text-xs font-bold flex items-center space-x-2 cursor-pointer ${
              activeDomain === 'internal'
                ? 'bg-[#0D9488] text-white shadow-xs'
                : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-50'
            }`}
          >
            <Building2 className={`w-4 h-4 ${activeDomain === 'internal' ? 'text-white' : 'text-[#0D9488]'}`} />
            <span className={activeDomain === 'internal' ? 'text-white' : 'text-slate-700'}>
              Aktivitas Internal Toko (Operasional &amp; Staf)
            </span>
          </button>

          <button
            type="button"
            onClick={() => setActiveDomain('platform')}
            className={`px-4 py-2.5 rounded-xl text-xs font-bold flex items-center space-x-2 cursor-pointer ${
              activeDomain === 'platform'
                ? 'bg-[#0D9488] text-white shadow-xs'
                : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-50'
            }`}
          >
            <Globe className={`w-4 h-4 ${activeDomain === 'platform' ? 'text-white' : 'text-[#0D9488]'}`} />
            <span className={activeDomain === 'platform' ? 'text-white' : 'text-slate-700'}>
              Aktivitas dengan Platform (Ekosistem SalamPOS)
            </span>
          </button>
        </div>

        {/* Filter Bar */}
        <div className="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs space-y-3 text-xs">
          <div className="grid grid-cols-1 lg:grid-cols-12 gap-3">
            <div className="lg:col-span-4 relative min-w-0">
              <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
              <input
                type="text"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                placeholder="Cari deskripsi, pelaku, kode aksi, no. invoice..."
                className="w-full pl-9 pr-3 py-2 border border-slate-200 rounded-xl bg-slate-50 focus:bg-white focus:border-[#0D9488] outline-none"
              />
            </div>

            <div className="lg:col-span-4 flex items-center gap-1.5 min-w-0">
              <Calendar className="w-3.5 h-3.5 text-slate-400 shrink-0" />
              <input
                type="date"
                value={dateFrom}
                onChange={(e) => setDateFrom(e.target.value)}
                title="Dari Tanggal"
                className="flex-1 min-w-0 px-2.5 py-2 border border-slate-200 rounded-xl bg-slate-50"
              />
              <span className="text-slate-400 shrink-0">-</span>
              <input
                type="date"
                value={dateTo}
                onChange={(e) => setDateTo(e.target.value)}
                title="Sampai Tanggal"
                className="flex-1 min-w-0 px-2.5 py-2 border border-slate-200 rounded-xl bg-slate-50"
              />
            </div>

            <div className="lg:col-span-2 min-w-0">
              <select
                value={severityFilter}
                onChange={(e) => setSeverityFilter(e.target.value as 'all' | 'sensitive')}
                className="w-full px-3 py-2 border border-slate-200 rounded-xl bg-slate-50 font-semibold"
              >
                <option value="all">Semua Risiko</option>
                <option value="sensitive">Sensitif / Kritis</option>
              </select>
            </div>

            <div className="lg:col-span-2 flex justify-end">
              <button
                type="button"
                onClick={resetFilters}
                className="w-full px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl font-bold cursor-pointer"
              >
                Reset Filter
              </button>
            </div>
          </div>

          {activeDomain === 'internal' && (
            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-2 border-t border-slate-100">
              <select
                value={branchId}
                onChange={(e) => setBranchId(e.target.value)}
                className="px-3 py-2 border border-slate-200 rounded-xl bg-white font-semibold"
              >
                <option value="">Semua Cabang</option>
                {(payload?.branches ?? []).map((b) => (
                  <option key={b.id} value={String(b.id)}>
                    {b.name}
                  </option>
                ))}
              </select>

              <select
                value={actorId}
                onChange={(e) => setActorId(e.target.value)}
                className="px-3 py-2 border border-slate-200 rounded-xl bg-white font-semibold"
              >
                <option value="">Semua Staf / Pelaku</option>
                {(payload?.actors ?? []).map((a) => (
                  <option key={a.id} value={String(a.id)}>
                    {a.name} ({a.role})
                  </option>
                ))}
              </select>

              <select
                value={moduleFilter}
                onChange={(e) => setModuleFilter(e.target.value)}
                className="px-3 py-2 border border-slate-200 rounded-xl bg-white font-semibold"
              >
                <option value="all">Semua Modul Operasional</option>
                <option value="sales">Penjualan POS</option>
                <option value="shift">Shift Kasir</option>
                <option value="catalog">Produk &amp; Harga</option>
                <option value="inventory">Stok &amp; Gudang</option>
                <option value="tax">Pajak &amp; Pembulatan</option>
                <option value="settings">Pengaturan Toko</option>
                <option value="auth">Autentikasi Login</option>
              </select>
            </div>
          )}
        </div>

        {errorMsg && (
          <div className="p-4 bg-rose-50 border border-rose-200 text-rose-800 rounded-2xl text-xs font-bold flex items-center space-x-2">
            <AlertTriangle className="w-4 h-4 text-rose-600 shrink-0" />
            <span>{errorMsg}</span>
          </div>
        )}

        {/* Audit Trail Table */}
        <div className="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-left border-collapse text-xs">
              <thead>
                <tr className="bg-slate-50/90 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                  <th className="py-3.5 px-4">Waktu</th>
                  <th className="py-3.5 px-4">Pelaku &amp; Sumber</th>
                  <th className="py-3.5 px-4">Modul / Aksi</th>
                  <th className="py-3.5 px-4">Rincian Aktivitas</th>
                  <th className="py-3.5 px-4 text-center">Risiko</th>
                  <th className="py-3.5 px-4 text-right">Detail</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {loading && (
                  <tr>
                    <td colSpan={6} className="py-10 text-center text-slate-400">
                      Memuat catatan audit sistem...
                    </td>
                  </tr>
                )}
                {!loading && activeRows.length === 0 && (
                  <tr>
                    <td colSpan={6} className="py-10 text-center text-slate-400">
                      Belum ada catatan aktivitas yang cocok dengan filter saat ini.
                    </td>
                  </tr>
                )}
                {!loading &&
                  activeRows.map((item) => {
                    const sev = severityBadge(item.severity);
                    const hasDiff = Boolean(
                      (item.old_values && Object.keys(item.old_values).length > 0) ||
                        (item.new_values && Object.keys(item.new_values).length > 0)
                    );
                    const isSupport = Boolean(item.is_support_session || item.impersonated_by);

                    return (
                      <tr key={item.id} className="hover:bg-slate-50/80 transition-colors">
                        <td className="py-3.5 px-4 font-mono text-[11px] text-slate-500 whitespace-nowrap tabular-nums">
                          {item.created_at
                            ? new Date(item.created_at).toLocaleString('id-ID', {
                                day: '2-digit',
                                month: '2-digit',
                                year: 'numeric',
                                hour: '2-digit',
                                minute: '2-digit',
                              })
                            : '-'}
                        </td>
                        <td className="py-3.5 px-4">
                          <p className="font-bold text-slate-800">{item.actor_name}</p>
                          <p className="text-[10px] text-slate-400 mt-0.5">{item.branch_name}</p>
                          {isSupport && (
                            <span className="mt-1 inline-flex items-center space-x-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-200">
                              <Headphones className="w-3 h-3" />
                              <span>Mode Bantuan SalamPOS</span>
                            </span>
                          )}
                        </td>
                        <td className="py-3.5 px-4 whitespace-nowrap">
                          <span className="font-bold text-teal-800 block">
                            {MODULE_LABELS[item.module] || item.module}
                          </span>
                          <span className="text-[10px] font-mono text-slate-400">{item.action}</span>
                        </td>
                        <td className="py-3.5 px-4 text-slate-700 max-w-md">
                          <p className="leading-relaxed">{item.description}</p>
                          {hasDiff && (
                            <span className="inline-block mt-1 text-[10px] font-bold text-teal-700">
                              Tersedia perbandingan nilai sebelum &amp; sesudah
                            </span>
                          )}
                        </td>
                        <td className="py-3.5 px-4 text-center whitespace-nowrap">
                          <span className={`px-2.5 py-0.5 rounded-full text-[10px] font-bold border ${sev.cls}`}>
                            {sev.label}
                          </span>
                        </td>
                        <td className="py-3.5 px-4 text-right whitespace-nowrap">
                          <button
                            type="button"
                            onClick={() => setSelectedItem(item)}
                            className="px-3 py-1.5 bg-slate-100 hover:bg-teal-50 text-slate-700 hover:text-teal-800 border border-slate-200 hover:border-teal-200 rounded-xl text-[11px] font-bold inline-flex items-center space-x-1 cursor-pointer"
                          >
                            <Eye className="w-3.5 h-3.5" />
                            <span>Detail</span>
                          </button>
                        </td>
                      </tr>
                    );
                  })}
              </tbody>
            </table>
          </div>
        </div>
      </div>

      {/* Modal Detail Audit (100% Read-Only) */}
      {selectedItem && (
        <div
          onClick={() => setSelectedItem(null)}
          className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
        >
          <div
            onClick={(e) => e.stopPropagation()}
            className="bg-white rounded-2xl shadow-2xl w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden border border-slate-200"
          >
            <div className="p-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/80">
              <div className="flex items-center space-x-2">
                <ShieldCheck className="w-5 h-5 text-[#0D9488]" />
                <div>
                  <h3 className="font-bold text-sm text-slate-900">Detail Catatan Audit</h3>
                  <p className="text-[11px] font-mono text-slate-500">
                    {selectedItem.action} · {selectedItem.id}
                  </p>
                </div>
              </div>
              <button
                type="button"
                onClick={() => setSelectedItem(null)}
                className="p-1.5 text-slate-400 hover:text-slate-700 rounded-lg hover:bg-slate-200/70 cursor-pointer"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            <div className="p-5 overflow-y-auto space-y-4 text-xs">
              <div className="p-3.5 bg-slate-50 rounded-2xl border border-slate-200">
                <p className="text-[10px] font-bold uppercase text-slate-400 mb-1">Deskripsi Kejadian</p>
                <p className="font-semibold text-slate-800 leading-relaxed">{selectedItem.description}</p>
              </div>

              <div className="grid grid-cols-2 sm:grid-cols-3 gap-3 bg-white p-3.5 rounded-2xl border border-slate-200">
                <div>
                  <span className="text-[10px] font-bold uppercase text-slate-400 block">Waktu Presisi</span>
                  <strong className="text-slate-800 tabular-nums">
                    {selectedItem.created_at
                      ? new Date(selectedItem.created_at).toLocaleString('id-ID')
                      : '-'}
                  </strong>
                </div>
                <div>
                  <span className="text-[10px] font-bold uppercase text-slate-400 block">Pelaku</span>
                  <strong className="text-slate-800">{selectedItem.actor_name}</strong>
                </div>
                <div>
                  <span className="text-[10px] font-bold uppercase text-slate-400 block">Peran</span>
                  <strong className="text-slate-800 uppercase">{selectedItem.actor_role}</strong>
                </div>
                <div>
                  <span className="text-[10px] font-bold uppercase text-slate-400 block">Lokasi / Sumber</span>
                  <strong className="text-slate-800">{selectedItem.branch_name}</strong>
                </div>
                <div>
                  <span className="text-[10px] font-bold uppercase text-slate-400 block">IP Address</span>
                  <strong className="font-mono text-slate-800">{selectedItem.ip_address}</strong>
                </div>
                <div>
                  <span className="text-[10px] font-bold uppercase text-slate-400 block">Subjek Data</span>
                  <strong className="font-mono text-slate-800">
                    {selectedItem.subject_type ? `${selectedItem.subject_type} #${selectedItem.subject_id ?? '-'}` : '-'}
                  </strong>
                </div>
              </div>

              {Boolean(selectedItem.impersonated_by || selectedItem.is_support_session) && (
                <div className="p-3.5 bg-amber-50 border border-amber-200 rounded-2xl flex items-center space-x-2 text-amber-900">
                  <Headphones className="w-4 h-4 text-amber-600 shrink-0" />
                  <p className="font-semibold">
                    Aktivitas ini terjadi dalam <strong>Mode Bantuan Teknis SalamPOS</strong>
                    {selectedItem.impersonated_by ? ` oleh ${selectedItem.impersonated_by}` : ''}.
                  </p>
                </div>
              )}

              {(selectedItem.old_values || selectedItem.new_values) && (
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                  <div className="p-3.5 bg-rose-50/50 border border-rose-200 rounded-2xl space-y-2">
                    <p className="font-black text-rose-900 text-[11px] uppercase">Nilai Sebelum (Old)</p>
                    {selectedItem.old_values && Object.keys(selectedItem.old_values).length > 0 ? (
                      <div className="space-y-1.5">
                        {Object.entries(selectedItem.old_values).map(([k, v]) => (
                          <div key={k} className="flex justify-between gap-2 text-[11px] border-b border-rose-100 pb-1">
                            <span className="text-slate-500 font-mono">{k}</span>
                            <span className="font-bold text-slate-800 tabular-nums text-right">
                              {formatAuditValue(v)}
                            </span>
                          </div>
                        ))}
                      </div>
                    ) : (
                      <p className="text-slate-400 italic">Tidak ada nilai sebelumnya</p>
                    )}
                  </div>

                  <div className="p-3.5 bg-emerald-50/50 border border-emerald-200 rounded-2xl space-y-2">
                    <p className="font-black text-emerald-900 text-[11px] uppercase">Nilai Sesudah (New)</p>
                    {selectedItem.new_values && Object.keys(selectedItem.new_values).length > 0 ? (
                      <div className="space-y-1.5">
                        {Object.entries(selectedItem.new_values).map(([k, v]) => (
                          <div key={k} className="flex justify-between gap-2 text-[11px] border-b border-emerald-100 pb-1">
                            <span className="text-slate-500 font-mono">{k}</span>
                            <span className="font-bold text-slate-900 tabular-nums text-right">
                              {formatAuditValue(v)}
                            </span>
                          </div>
                        ))}
                      </div>
                    ) : (
                      <p className="text-slate-400 italic">Tidak ada nilai baru</p>
                    )}
                  </div>
                </div>
              )}
            </div>

            <div className="p-4 border-t border-slate-100 bg-slate-50/70 flex justify-between items-center text-xs">
              <span className="text-[11px] text-slate-400 flex items-center space-x-1">
                <Lock className="w-3 h-3" />
                <span>Log audit tidak dapat diubah atau dihapus</span>
              </span>
              <button
                type="button"
                onClick={() => setSelectedItem(null)}
                className="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white rounded-xl font-bold cursor-pointer"
              >
                Tutup
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
