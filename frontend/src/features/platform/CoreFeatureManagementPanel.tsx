import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { apiClient } from '../../services/api/apiClient';
import {
  AlertTriangle,
  CheckCircle2,
  History,
  Lock,
  RefreshCw,
  Search,
  ShieldAlert,
  ShieldCheck,
  Sparkles,
  X,
} from 'lucide-react';

interface CoreFeatureRow {
  id: number;
  feature_key: string;
  name: string;
  description: string | null;
  module_id: number;
  module_code: string | null;
  module_name: string | null;
  feature_type: 'core' | 'plan' | 'addon' | 'future';
  is_active: boolean;
  is_legacy_core: boolean;
  is_core_enabled: boolean;
  implementation_status: 'implemented' | 'planned';
  reason: string | null;
  updated_by_name: string | null;
  updated_at: string | null;
}

interface ModuleOption {
  id: number;
  code: string;
  name: string;
}

interface CoreFeatureHistoryRow {
  id: number;
  action: string;
  description: string;
  feature_id: number;
  feature_key: string | null;
  feature_name: string | null;
  previous_is_enabled: boolean | null;
  new_is_enabled: boolean | null;
  reason: string | null;
  admin_name: string;
  admin_email: string | null;
  created_at: string;
}

export const CoreFeatureManagementPanel: React.FC = () => {
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [feedback, setFeedback] = useState<{ type: 'ok' | 'err'; text: string } | null>(null);

  const [features, setFeatures] = useState<CoreFeatureRow[]>([]);
  const [modules, setModules] = useState<ModuleOption[]>([]);
  const [summary, setSummary] = useState({
    total_features: 0,
    enabled_core_count: 0,
    free_tenants_count: 0,
  });
  const [canManage, setCanManage] = useState(false);
  const [history, setHistory] = useState<CoreFeatureHistoryRow[]>([]);
  const [activeView, setActiveView] = useState<'list' | 'history'>('list');

  // Filters
  const [searchQuery, setSearchQuery] = useState('');
  const [moduleFilter, setModuleFilter] = useState<string>('all');
  const [statusFilter, setStatusFilter] = useState<string>('all');

  // Confirmation Modal
  const [pendingAction, setPendingAction] = useState<{
    feature: CoreFeatureRow;
    targetEnable: boolean;
  } | null>(null);
  const [reason, setReason] = useState('');

  const loadAll = useCallback(async () => {
    setLoading(true);
    try {
      const [cfgRes, histRes]: any[] = await Promise.all([
        apiClient.get('/platform/commercial/core-features'),
        apiClient.get('/platform/commercial/core-features/history'),
      ]);

      const payload = cfgRes?.data ?? {};
      setFeatures(Array.isArray(payload.features) ? payload.features : []);
      setModules(Array.isArray(payload.modules) ? payload.modules : []);
      setSummary(
        payload.summary ?? { total_features: 0, enabled_core_count: 0, free_tenants_count: 0 }
      );
      setCanManage(Boolean(payload.can_manage));
      setHistory(Array.isArray(histRes?.data) ? histRes.data : []);
    } catch (err: any) {
      setFeedback({
        type: 'err',
        text: err?.message || 'Gagal memuat konfigurasi Fasilitas Dasar.',
      });
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void loadAll();
  }, [loadAll]);

  const filteredFeatures = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    return features.filter((f) => {
      if (moduleFilter !== 'all' && String(f.module_id) !== moduleFilter) {
        return false;
      }
      if (statusFilter === 'core_enabled' && !f.is_core_enabled) {
        return false;
      }
      if (statusFilter === 'not_core' && (f.is_core_enabled || f.implementation_status === 'planned')) {
        return false;
      }
      if (statusFilter === 'future' && f.implementation_status !== 'planned') {
        return false;
      }
      if (q) {
        const matchKey = f.feature_key.toLowerCase().includes(q);
        const matchName = f.name.toLowerCase().includes(q);
        const matchMod = (f.module_name ?? '').toLowerCase().includes(q);
        if (!matchKey && !matchName && !matchMod) {
          return false;
        }
      }
      return true;
    });
  }, [features, moduleFilter, statusFilter, searchQuery]);

  const openConfirmModal = (feature: CoreFeatureRow, targetEnable: boolean) => {
    setPendingAction({ feature, targetEnable });
    setReason('');
    setFeedback(null);
  };

  const submitCoreChange = async () => {
    if (!pendingAction) return;
    const trimmedReason = reason.trim();
    if (trimmedReason.length < 3) {
      setFeedback({
        type: 'err',
        text: 'Alasan perubahan wajib diisi minimal 3 karakter.',
      });
      return;
    }

    setSaving(true);
    setFeedback(null);
    try {
      const endpoint = pendingAction.targetEnable
        ? `/platform/commercial/core-features/${pendingAction.feature.id}/enable`
        : `/platform/commercial/core-features/${pendingAction.feature.id}/disable`;

      await apiClient.post(endpoint, { reason: trimmedReason });
      setFeedback({
        type: 'ok',
        text: pendingAction.targetEnable
          ? `${pendingAction.feature.name} berhasil diaktifkan sebagai Fasilitas Dasar.`
          : `${pendingAction.feature.name} berhasil dihapus dari Fasilitas Dasar.`,
      });
      setPendingAction(null);
      setReason('');
      await loadAll();
    } catch (err: any) {
      setFeedback({
        type: 'err',
        text: err?.message || 'Gagal memperbarui status Fasilitas Dasar.',
      });
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="space-y-6">
      {/* Header & Summary */}
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <div className="inline-flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-teal-700 mb-1">
            <Sparkles className="w-3.5 h-3.5" />
            <span>Produk &amp; Monetisasi</span>
          </div>
          <h1 className="text-2xl font-extrabold text-slate-900 tracking-tight">
            Fasilitas Dasar (Core Features)
          </h1>
          <p className="text-sm text-slate-500 mt-1">
            Kelola fitur yang diberikan secara global kepada seluruh tenant (termasuk paket Free) tanpa mengubah kode aplikasi.
          </p>
        </div>

        <div className="flex items-center gap-2 self-start sm:self-auto">
          <button
            type="button"
            onClick={() => setActiveView(activeView === 'list' ? 'history' : 'list')}
            className={`inline-flex items-center gap-2 px-3.5 py-2 text-xs font-bold rounded-xl border transition-colors cursor-pointer ${
              activeView === 'history'
                ? 'bg-teal-600 text-white border-teal-600'
                : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'
            }`}
          >
            <History className="w-4 h-4" />
            <span>{activeView === 'history' ? 'Kembali ke Daftar Fitur' : `Riwayat Perubahan (${history.length})`}</span>
          </button>
          <button
            type="button"
            onClick={() => void loadAll()}
            className="inline-flex items-center gap-2 px-3.5 py-2 text-xs font-bold rounded-xl border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 cursor-pointer"
          >
            <RefreshCw className={`w-4 h-4 ${loading ? 'animate-spin' : ''}`} />
            <span>Muat Ulang</span>
          </button>
        </div>
      </div>

      {/* KPI Summary Cards */}
      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div className="bg-white rounded-xl border border-slate-200 p-4">
          <p className="text-xs font-semibold text-slate-500">Fasilitas Dasar Aktif</p>
          <p className="mt-1 text-2xl font-extrabold text-teal-700 tabular-nums">
            {summary.enabled_core_count}{' '}
            <span className="text-xs font-medium text-slate-400">/ {summary.total_features} fitur</span>
          </p>
        </div>
        <div className="bg-white rounded-xl border border-slate-200 p-4">
          <p className="text-xs font-semibold text-slate-500">Tenant Free / Trial Terdampak</p>
          <p className="mt-1 text-2xl font-extrabold text-slate-900 tabular-nums">
            {summary.free_tenants_count.toLocaleString('id-ID')}{' '}
            <span className="text-xs font-medium text-slate-400">tenant</span>
          </p>
        </div>
        <div className="bg-white rounded-xl border border-slate-200 p-4">
          <p className="text-xs font-semibold text-slate-500">Hak Akses Pengelolaan</p>
          <p className="mt-1 text-sm font-bold text-slate-900 flex items-center gap-1.5">
            {canManage ? (
              <>
                <ShieldCheck className="w-4 h-4 text-teal-600" />
                <span>Super Admin (Aktif &amp; Edit)</span>
              </>
            ) : (
              <>
                <Lock className="w-4 h-4 text-amber-600" />
                <span>Hanya Baca (Super Admin untuk ubah)</span>
              </>
            )}
          </p>
        </div>
      </div>

      {feedback && (
        <div
          className={`flex items-center justify-between gap-3 px-4 py-3 rounded-xl border text-sm font-medium ${
            feedback.type === 'ok'
              ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
              : 'bg-rose-50 border-rose-200 text-rose-800'
          }`}
        >
          <span>{feedback.text}</span>
          <button type="button" onClick={() => setFeedback(null)} className="text-xs font-bold opacity-70 hover:opacity-100">
            <X className="w-4 h-4" />
          </button>
        </div>
      )}

      {activeView === 'list' ? (
        <div className="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
          {/* Filter Bar */}
          <div className="p-4 border-b border-slate-200 flex flex-col md:flex-row md:items-center gap-3 bg-slate-50/70">
            <div className="relative flex-1">
              <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
              <input
                type="text"
                value={searchQuery}
                onChange={(e) => setSearchQuery(e.target.value)}
                placeholder="Cari nama fitur, feature key, atau modul..."
                className="w-full pl-9 pr-3 py-2 text-sm bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-teal-500"
              />
            </div>

            <select
              value={moduleFilter}
              onChange={(e) => setModuleFilter(e.target.value)}
              className="px-3 py-2 text-sm bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-teal-500"
            >
              <option value="all">Semua Modul</option>
              {modules.map((m) => (
                <option key={m.id} value={String(m.id)}>
                  {m.name}
                </option>
              ))}
            </select>

            <select
              value={statusFilter}
              onChange={(e) => setStatusFilter(e.target.value)}
              className="px-3 py-2 text-sm bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-teal-500"
            >
              <option value="all">Semua Status</option>
              <option value="core_enabled">Fasilitas Dasar Aktif</option>
              <option value="not_core">Bukan Fasilitas Dasar</option>
              <option value="future">Belum Diimplementasikan (Future)</option>
            </select>
          </div>

          {/* Feature Table */}
          <div className="overflow-x-auto">
            <table className="w-full text-sm text-left">
              <thead className="bg-slate-50 text-slate-600 text-xs uppercase border-b border-slate-200">
                <tr>
                  <th className="px-4 py-3 font-bold">Feature</th>
                  <th className="px-4 py-3 font-bold">Modul</th>
                  <th className="px-4 py-3 font-bold">Status Dasar</th>
                  <th className="px-4 py-3 font-bold">Status Implementasi</th>
                  <th className="px-4 py-3 font-bold text-right">Aksi</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {loading ? (
                  <tr>
                    <td colSpan={5} className="px-4 py-10 text-center text-slate-500">
                      Memuat daftar fitur...
                    </td>
                  </tr>
                ) : filteredFeatures.length === 0 ? (
                  <tr>
                    <td colSpan={5} className="px-4 py-10 text-center text-slate-500">
                      Tidak ada fitur yang cocok dengan filter pencarian.
                    </td>
                  </tr>
                ) : (
                  filteredFeatures.map((f) => {
                    const cannotEnable =
                      !f.is_active || f.implementation_status === 'planned';

                    return (
                      <tr key={f.id} className="hover:bg-slate-50/70">
                        <td className="px-4 py-3">
                          <div className="font-semibold text-slate-900">{f.name}</div>
                          <div className="font-mono text-xs text-slate-500">{f.feature_key}</div>
                          {f.reason && (
                            <div className="mt-1 text-[11px] text-slate-500 line-clamp-1">
                              Catatan: {f.reason}
                            </div>
                          )}
                        </td>
                        <td className="px-4 py-3 text-slate-700 font-medium">
                          {f.module_name || '-'}
                        </td>
                        <td className="px-4 py-3">
                          {f.is_core_enabled ? (
                            <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-teal-100 text-teal-800">
                              <CheckCircle2 className="w-3.5 h-3.5" />
                              <span>Fasilitas Dasar</span>
                            </span>
                          ) : (
                            <span className="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-600">
                              Komersial / Paket
                            </span>
                          )}
                        </td>
                        <td className="px-4 py-3">
                          {f.implementation_status === 'planned' ? (
                            <span className="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-amber-100 text-amber-800">
                              Belum Siap (Future)
                            </span>
                          ) : !f.is_active ? (
                            <span className="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-rose-100 text-rose-700">
                              Nonaktif di Katalog
                            </span>
                          ) : (
                            <span className="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-emerald-100 text-emerald-800">
                              Siap (Implemented)
                            </span>
                          )}
                        </td>
                        <td className="px-4 py-3 text-right whitespace-nowrap">
                          {!canManage ? (
                            <span className="text-xs text-slate-400">Hanya Super Admin</span>
                          ) : f.is_core_enabled ? (
                            <button
                              type="button"
                              onClick={() => openConfirmModal(f, false)}
                              className="px-3 py-1.5 text-xs font-bold rounded-lg border border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100 cursor-pointer"
                            >
                              Hapus dari Dasar
                            </button>
                          ) : (
                            <button
                              type="button"
                              disabled={cannotEnable}
                              onClick={() => openConfirmModal(f, true)}
                              title={
                                cannotEnable
                                  ? 'Fitur nonaktif atau Future tidak dapat dijadikan Fasilitas Dasar'
                                  : 'Aktifkan sebagai Fasilitas Dasar'
                              }
                              className="px-3 py-1.5 text-xs font-bold rounded-lg bg-teal-600 text-white hover:bg-teal-700 disabled:bg-slate-200 disabled:text-slate-400 disabled:cursor-not-allowed cursor-pointer"
                            >
                              Aktifkan Dasar
                            </button>
                          )}
                        </td>
                      </tr>
                    );
                  })
                )}
              </tbody>
            </table>
          </div>
        </div>
      ) : (
        /* History Table */
        <div className="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
          <div className="px-4 py-3 border-b border-slate-200 bg-slate-50 flex items-center justify-between">
            <h2 className="text-sm font-bold text-slate-900">
              Riwayat Perubahan Fasilitas Dasar
            </h2>
            <span className="text-xs text-slate-500">{history.length} catatan</span>
          </div>
          <div className="overflow-x-auto">
            <table className="w-full text-sm text-left">
              <thead className="bg-slate-50 text-slate-600 text-xs uppercase border-b border-slate-200">
                <tr>
                  <th className="px-4 py-3 font-bold">Waktu</th>
                  <th className="px-4 py-3 font-bold">Feature</th>
                  <th className="px-4 py-3 font-bold">Perubahan Status</th>
                  <th className="px-4 py-3 font-bold">Alasan</th>
                  <th className="px-4 py-3 font-bold">Administrator</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {history.length === 0 ? (
                  <tr>
                    <td colSpan={5} className="px-4 py-10 text-center text-slate-500">
                      Belum ada riwayat perubahan Fasilitas Dasar.
                    </td>
                  </tr>
                ) : (
                  history.map((item) => (
                    <tr key={item.id} className="hover:bg-slate-50/70">
                      <td className="px-4 py-3 text-xs text-slate-500 whitespace-nowrap tabular-nums">
                        {item.created_at}
                      </td>
                      <td className="px-4 py-3">
                        <div className="font-semibold text-slate-900">
                          {item.feature_name || item.feature_key || `#${item.feature_id}`}
                        </div>
                        {item.feature_key && (
                          <div className="font-mono text-xs text-slate-500">{item.feature_key}</div>
                        )}
                      </td>
                      <td className="px-4 py-3 text-xs">
                        <span className="font-semibold text-slate-600">
                          {item.previous_is_enabled ? 'Aktif (Core)' : 'Nonaktif'}
                        </span>
                        <span className="mx-1.5 text-slate-400">→</span>
                        <span
                          className={`font-bold ${
                            item.new_is_enabled ? 'text-teal-700' : 'text-rose-700'
                          }`}
                        >
                          {item.new_is_enabled ? 'Aktif (Core)' : 'Nonaktif'}
                        </span>
                      </td>
                      <td className="px-4 py-3 text-xs text-slate-700 max-w-xs">
                        {item.reason || item.description}
                      </td>
                      <td className="px-4 py-3 text-xs">
                        <div className="font-semibold text-slate-900">{item.admin_name}</div>
                        {item.admin_email && (
                          <div className="text-slate-500">{item.admin_email}</div>
                        )}
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* Confirmation Modal */}
      {pendingAction && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
          <div className="bg-white rounded-2xl border border-slate-200 shadow-xl max-w-lg w-full overflow-hidden">
            <div className="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
              <div className="flex items-center gap-2">
                {pendingAction.targetEnable ? (
                  <ShieldCheck className="w-5 h-5 text-teal-600" />
                ) : (
                  <ShieldAlert className="w-5 h-5 text-rose-600" />
                )}
                <h3 className="text-base font-extrabold text-slate-900">
                  {pendingAction.targetEnable
                    ? 'Aktifkan sebagai Fasilitas Dasar'
                    : 'Hapus dari Fasilitas Dasar'}
                </h3>
              </div>
              <button
                type="button"
                onClick={() => setPendingAction(null)}
                className="text-slate-400 hover:text-slate-600"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <div className="p-6 space-y-4">
              <div className="rounded-xl bg-slate-50 border border-slate-200 p-3.5">
                <div className="text-sm font-bold text-slate-900">{pendingAction.feature.name}</div>
                <div className="font-mono text-xs text-slate-500 mt-0.5">
                  {pendingAction.feature.feature_key} · {pendingAction.feature.module_name}
                </div>
              </div>

              {/* Impact Warning */}
              <div
                className={`rounded-xl border p-3.5 text-xs leading-relaxed flex items-start gap-2.5 ${
                  pendingAction.targetEnable
                    ? 'bg-teal-50 border-teal-200 text-teal-900'
                    : 'bg-amber-50 border-amber-200 text-amber-900'
                }`}
              >
                <AlertTriangle className="w-4 h-4 shrink-0 mt-0.5" />
                <div>
                  {pendingAction.targetEnable ? (
                    <span>
                      <strong>Dampak Perubahan:</strong> Seluruh tenant aktif (termasuk{' '}
                      <strong>{summary.free_tenants_count.toLocaleString('id-ID')} tenant Free/Trial</strong>)
                      akan langsung mendapatkan akses fitur ini secara global kecuali dicabut melalui Tenant Revoke.
                    </span>
                  ) : (
                    <span>
                      <strong>Peringatan Dampak Tenant Free:</strong> Menonaktifkan fitur ini dari
                      Fasilitas Dasar berpotensi menghilangkan akses pada{' '}
                      <strong>{summary.free_tenants_count.toLocaleString('id-ID')} tenant Free/Trial</strong>{' '}
                      yang tidak memiliki hak dari paket langganan, add-on aktif, atau Tenant Grant.
                      Tenant berbayar dengan paket/add-on terkait tetap mempertahankan aksesnya.
                    </span>
                  )}
                </div>
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1.5">
                  Alasan Perubahan <span className="text-rose-600">*</span>
                </label>
                <textarea
                  rows={3}
                  value={reason}
                  onChange={(e) => setReason(e.target.value)}
                  placeholder="Jelaskan alasan bisnis atau operasional perubahan ini (min. 3 karakter)..."
                  className="w-full px-3 py-2 text-sm border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-teal-500"
                />
              </div>
            </div>

            <div className="px-6 py-4 bg-slate-50 border-t border-slate-200 flex items-center justify-end gap-2.5">
              <button
                type="button"
                disabled={saving}
                onClick={() => setPendingAction(null)}
                className="px-4 py-2 text-xs font-bold rounded-xl border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 cursor-pointer"
              >
                Batal
              </button>
              <button
                type="button"
                disabled={saving || reason.trim().length < 3}
                onClick={() => void submitCoreChange()}
                className={`px-4 py-2 text-xs font-bold rounded-xl text-white cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed ${
                  pendingAction.targetEnable
                    ? 'bg-teal-600 hover:bg-teal-700'
                    : 'bg-rose-600 hover:bg-rose-700'
                }`}
              >
                {saving
                  ? 'Menyimpan...'
                  : pendingAction.targetEnable
                    ? 'Konfirmasi Aktifkan'
                    : 'Konfirmasi Nonaktifkan'}
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
