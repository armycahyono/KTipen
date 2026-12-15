import React, { useEffect, useState } from 'react';
import {
  DatabaseBackup,
  ShieldCheck,
  Download,
  Trash2,
  RefreshCw,
  CheckCircle2,
  AlertTriangle,
  Lock,
  Clock,
  HardDrive,
  FileArchive,
  X,
  ChevronDown,
  ChevronUp,
} from 'lucide-react';
import { apiClient } from '../../services/api/apiClient';

interface BackupRecord {
  id: number;
  filename: string;
  disk: string;
  type: 'manual' | 'scheduled' | 'pre_restore';
  status: 'completed' | 'failed';
  size_bytes: number;
  checksum_sha256: string | null;
  is_encrypted: boolean;
  tables_count: number;
  notes: string | null;
  error_message: string | null;
  verified_at: string | null;
  created_at: string;
  created_by_name?: string | null;
  created_by_email?: string | null;
}

interface BackupConfig {
  auto_backup_enabled: boolean;
  schedule_time: string;
  retention_days: number;
  encrypt_backups: boolean;
}

interface BackupStats {
  total_backups: number;
  completed_backups: number;
  failed_backups: number;
  total_size_bytes: number;
  last_backup_at: string | null;
  last_backup_filename: string | null;
  last_backup_checksum: string | null;
}

function formatBytes(bytes: number): string {
  if (!bytes || bytes <= 0) return '0 B';
  const units = ['B', 'KB', 'MB', 'GB'];
  const idx = Math.min(units.length - 1, Math.floor(Math.log(bytes) / Math.log(1024)));
  const value = bytes / Math.pow(1024, idx);
  return `${value.toLocaleString('id-ID', { maximumFractionDigits: 2 })} ${units[idx]}`;
}

function formatDateTime(value: string | null): string {
  if (!value) return '—';
  const d = new Date(value);
  if (Number.isNaN(d.getTime())) return value;
  return d.toLocaleString('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
}

export const PlatformBackupScreen: React.FC = () => {
  const [backups, setBackups] = useState<BackupRecord[]>([]);
  const [stats, setStats] = useState<BackupStats>({
    total_backups: 0,
    completed_backups: 0,
    failed_backups: 0,
    total_size_bytes: 0,
    last_backup_at: null,
    last_backup_filename: null,
    last_backup_checksum: null,
  });
  const [config, setConfig] = useState<BackupConfig>({
    auto_backup_enabled: true,
    schedule_time: '02:00',
    retention_days: 14,
    encrypt_backups: false,
  });

  const [isLoading, setIsLoading] = useState(true);
  const [isPolicyOpen, setIsPolicyOpen] = useState(false);
  const [isCreating, setIsCreating] = useState(false);
  const [isSavingConfig, setIsSavingConfig] = useState(false);
  const [verifyingId, setVerifyingId] = useState<number | null>(null);
  const [notesInput, setNotesInput] = useState('');
  const [feedback, setFeedback] = useState<{ type: 'success' | 'error'; text: string } | null>(null);

  // Modal konfirmasi password untuk aksi sensitif (Download / Hapus)
  const [authModal, setAuthModal] = useState<{
    action: 'download' | 'delete';
    backup: BackupRecord;
  } | null>(null);
  const [confirmPassword, setConfirmPassword] = useState('');
  const [authSubmitting, setAuthSubmitting] = useState(false);
  const [authError, setAuthError] = useState<string | null>(null);

  const loadOverview = async () => {
    setIsLoading(true);
    try {
      const res = await apiClient.get('/platform/backups');
      const data = res?.data?.data;
      if (data) {
        setBackups(data.backups || []);
        if (data.stats) setStats(data.stats);
        if (data.config) setConfig(data.config);
      }
    } catch (err: any) {
      setFeedback({
        type: 'error',
        text: err?.response?.data?.detail || err?.response?.data?.message || 'Gagal memuat data backup platform.',
      });
    } finally {
      setIsLoading(false);
    }
  };

  useEffect(() => {
    loadOverview();
  }, []);

  const handleCreateBackup = async () => {
    setIsCreating(true);
    setFeedback(null);
    try {
      const res = await apiClient.post(
        '/platform/backups',
        { notes: notesInput.trim() || undefined },
        { timeout: 60000 }
      );
      setNotesInput('');
      setFeedback({
        type: 'success',
        text: res?.data?.message || 'Backup database berhasil dibuat dan diverifikasi.',
      });
      await loadOverview();
    } catch (err: any) {
      setFeedback({
        type: 'error',
        text: err?.response?.data?.detail || err?.response?.data?.message || 'Gagal membuat backup database.',
      });
    } finally {
      setIsCreating(false);
    }
  };

  const handleSaveConfig = async (e: React.FormEvent) => {
    e.preventDefault();
    setIsSavingConfig(true);
    setFeedback(null);
    try {
      const res = await apiClient.put('/platform/backups/config', config);
      if (res?.data?.data) {
        setConfig(res.data.data);
      }
      setFeedback({
        type: 'success',
        text: res?.data?.message || 'Konfigurasi jadwal dan keamanan backup berhasil disimpan.',
      });
    } catch (err: any) {
      setFeedback({
        type: 'error',
        text: err?.response?.data?.detail || err?.response?.data?.message || 'Gagal menyimpan konfigurasi backup.',
      });
    } finally {
      setIsSavingConfig(false);
    }
  };

  const handleVerifyBackup = async (backup: BackupRecord) => {
    setVerifyingId(backup.id);
    setFeedback(null);
    try {
      const res = await apiClient.post(`/platform/backups/${backup.id}/verify`);
      const data = res?.data?.data;
      setFeedback({
        type: data?.valid ? 'success' : 'error',
        text: `${backup.filename}: ${data?.reason || res?.data?.message}`,
      });
      await loadOverview();
    } catch (err: any) {
      setFeedback({
        type: 'error',
        text: err?.response?.data?.detail || err?.response?.data?.message || 'Gagal memverifikasi integritas backup.',
      });
    } finally {
      setVerifyingId(null);
    }
  };

  const handleConfirmSensitiveAction = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!authModal || !confirmPassword) {
      setAuthError('Masukkan kata sandi Super Admin untuk melanjutkan.');
      return;
    }

    setAuthSubmitting(true);
    setAuthError(null);

    try {
      if (authModal.action === 'download') {
        const res = await apiClient.post(
          `/platform/backups/${authModal.backup.id}/download`,
          { password: confirmPassword },
          { responseType: 'blob', timeout: 60000 }
        );
        const blobUrl = URL.createObjectURL(res.data);
        const link = document.createElement('a');
        link.href = blobUrl;
        link.setAttribute('download', authModal.backup.filename);
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        URL.revokeObjectURL(blobUrl);

        setFeedback({
          type: 'success',
          text: `File backup ${authModal.backup.filename} berhasil diunduh.`,
        });
      } else {
        const res = await apiClient.delete(`/platform/backups/${authModal.backup.id}`, {
          data: { password: confirmPassword },
        });
        setFeedback({
          type: 'success',
          text: res?.data?.message || `Backup ${authModal.backup.filename} berhasil dihapus.`,
        });
        await loadOverview();
      }

      setAuthModal(null);
      setConfirmPassword('');
    } catch (err: any) {
      let msg = err?.response?.data?.detail || err?.response?.data?.message || 'Verifikasi gagal.';
      if (err?.response?.data instanceof Blob) {
        try {
          const text = await err.response.data.text();
          const parsed = JSON.parse(text);
          msg = parsed?.detail || parsed?.message || msg;
        } catch {
          // ignore
        }
      }
      setAuthError(msg);
    } finally {
      setAuthSubmitting(false);
    }
  };

  return (
    <div className="p-3.5 sm:p-6 lg:p-8 max-w-7xl mx-auto space-y-5 sm:space-y-6">
      {/* Header */}
      <div className="flex flex-col md:flex-row md:items-center md:justify-between gap-4 pb-4 border-b border-slate-200">
        <div className="flex items-center gap-3">
          <div className="w-11 h-11 rounded-2xl bg-teal-50 border border-teal-200 flex items-center justify-center shrink-0">
            <DatabaseBackup className="w-6 h-6 text-[#0D9488]" />
          </div>
          <div>
            <h1 className="text-xl sm:text-2xl font-black text-slate-900 tracking-tight">
              Backup &amp; Keamanan Data
            </h1>
            <p className="text-xs sm:text-sm text-slate-500 mt-0.5">
              Cadangkan penuh database KTipen (`ktipen_platform` & `ktipen_operational`), verifikasi integritas SHA-256, dan kelola retensi otomatis.
            </p>
          </div>
        </div>

        <div className="flex flex-col sm:flex-row sm:flex-wrap sm:items-center gap-2 w-full md:w-auto">
          <input
            type="text"
            value={notesInput}
            onChange={(e) => setNotesInput(e.target.value)}
            placeholder="Catatan backup (opsional)..."
            className="min-h-[44px] px-3 py-2 text-xs bg-white border border-slate-300 rounded-xl focus:ring-2 focus:ring-[#0D9488] outline-none w-full sm:w-52"
          />
          <button
            type="button"
            onClick={handleCreateBackup}
            disabled={isCreating}
            className="min-h-[44px] w-full sm:w-auto px-4 py-2.5 bg-[#0D9488] hover:bg-[#0F766E] disabled:opacity-60 text-white text-xs font-bold rounded-xl shadow-xs flex items-center justify-center gap-2 transition-colors cursor-pointer"
          >
            <DatabaseBackup className={`w-4 h-4 ${isCreating ? 'animate-spin' : ''}`} />
            <span>{isCreating ? 'Membuat Backup...' : 'Backup Sekarang'}</span>
          </button>
        </div>
      </div>

      {/* Feedback Banner */}
      {feedback && (
        <div
          className={`p-3.5 rounded-xl border text-xs font-bold flex items-center justify-between gap-3 ${
            feedback.type === 'success'
              ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
              : 'bg-rose-50 border-rose-200 text-rose-700'
          }`}
        >
          <div className="flex items-center gap-2">
            {feedback.type === 'success' ? (
              <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
            ) : (
              <AlertTriangle className="w-4 h-4 text-rose-600 shrink-0" />
            )}
            <span>{feedback.text}</span>
          </div>
          <button type="button" onClick={() => setFeedback(null)} className="p-1 hover:opacity-70 cursor-pointer">
            <X className="w-3.5 h-3.5" />
          </button>
        </div>
      )}

      {/* KPI Summary Cards */}
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
        <div className="bg-white rounded-2xl border border-slate-200 p-3.5 sm:p-4 shadow-xs">
          <div className="flex items-center justify-between gap-1 text-[11px] sm:text-xs font-bold text-slate-500">
            <span>Total Arsip Backup</span>
            <FileArchive className="w-4 h-4 text-[#0D9488] shrink-0" />
          </div>
          <p className="text-lg sm:text-2xl font-black text-slate-900 mt-1.5 sm:mt-2 tabular-nums">
            {stats.completed_backups.toLocaleString('id-ID')}
          </p>
          <p className="text-[11px] text-slate-500 mt-1 tabular-nums">
            {stats.failed_backups > 0
              ? `${stats.failed_backups.toLocaleString('id-ID')} percobaan gagal`
              : 'Semua arsip siap dipulihkan'}
          </p>
        </div>

        <div className="bg-white rounded-2xl border border-slate-200 p-3.5 sm:p-4 shadow-xs">
          <div className="flex items-center justify-between gap-1 text-[11px] sm:text-xs font-bold text-slate-500">
            <span>Total Penyimpanan</span>
            <HardDrive className="w-4 h-4 text-indigo-600 shrink-0" />
          </div>
          <p className="text-lg sm:text-2xl font-black text-slate-900 mt-1.5 sm:mt-2 tabular-nums">
            {formatBytes(stats.total_size_bytes)}
          </p>
          <p className="text-[11px] text-slate-500 mt-1">Disimpan aman di disk privat</p>
        </div>

        <div className="bg-white rounded-2xl border border-slate-200 p-3.5 sm:p-4 shadow-xs">
          <div className="flex items-center justify-between gap-1 text-[11px] sm:text-xs font-bold text-slate-500">
            <span>Backup Terakhir</span>
            <Clock className="w-4 h-4 text-amber-600 shrink-0" />
          </div>
          <p className="text-xs sm:text-sm font-extrabold text-slate-900 mt-2 truncate">
            {formatDateTime(stats.last_backup_at)}
          </p>
          <p className="text-[11px] text-slate-500 mt-1 truncate">
            {stats.last_backup_filename || 'Belum ada backup'}
          </p>
        </div>

        <div className="bg-white rounded-2xl border border-slate-200 p-3.5 sm:p-4 shadow-xs">
          <div className="flex items-center justify-between gap-1 text-[11px] sm:text-xs font-bold text-slate-500">
            <span>Proteksi &amp; Retensi</span>
            <ShieldCheck className="w-4 h-4 text-emerald-600 shrink-0" />
          </div>
          <p className="text-xs sm:text-sm font-extrabold text-slate-900 mt-2">
            {config.encrypt_backups ? 'Enkripsi AES-256 Aktif' : 'Kompresi GZIP + SHA-256'}
          </p>
          <p className="text-[11px] text-slate-500 mt-1 tabular-nums">
            Retensi {config.retention_days.toLocaleString('id-ID')} hari · Jadwal {config.schedule_time}
          </p>
        </div>
      </div>

      {/* Kebijakan Backup Otomatis (Tertutup secara default) */}
      <div className="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <button
          type="button"
          onClick={() => setIsPolicyOpen((prev) => !prev)}
          className="w-full px-5 py-4 flex items-center justify-between text-left hover:bg-slate-50/80 transition-colors cursor-pointer"
        >
          <div className="flex items-center gap-2.5">
            <Lock className="w-4 h-4 text-[#0D9488] shrink-0" />
            <div>
              <h2 className="text-sm font-extrabold text-slate-900">Kebijakan Backup Otomatis</h2>
              <p className="text-[11px] text-slate-500 mt-0.5 tabular-nums">
                {config.auto_backup_enabled ? `Aktif · Jadwal ${config.schedule_time}` : 'Nonaktif'} · Retensi{' '}
                {config.retention_days.toLocaleString('id-ID')} hari ·{' '}
                {config.encrypt_backups ? 'Enkripsi AES-256' : 'Standar GZIP'}
              </p>
            </div>
          </div>
          <span className="inline-flex items-center gap-1.5 text-xs font-bold text-slate-600 px-3 py-1.5 rounded-xl border border-slate-200 bg-slate-50">
            <span>{isPolicyOpen ? 'Tutup' : 'Atur Kebijakan'}</span>
            {isPolicyOpen ? <ChevronUp className="w-4 h-4" /> : <ChevronDown className="w-4 h-4" />}
          </span>
        </button>

        {isPolicyOpen && (
          <form onSubmit={handleSaveConfig} className="px-5 pb-5 pt-3 border-t border-slate-100 space-y-4">
            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3">
              <label className="flex items-center justify-between p-3 rounded-xl bg-slate-50 border border-slate-200 cursor-pointer">
                <div>
                  <span className="text-xs font-bold text-slate-800 block">Backup Otomatis</span>
                  <span className="text-[11px] text-slate-500">Jalan harian terjadwal</span>
                </div>
                <input
                  type="checkbox"
                  checked={config.auto_backup_enabled}
                  onChange={(e) => setConfig({ ...config, auto_backup_enabled: e.target.checked })}
                  className="w-4 h-4 accent-[#0D9488] rounded cursor-pointer"
                />
              </label>

              <div className="p-3 rounded-xl bg-slate-50 border border-slate-200">
                <label className="block text-[11px] font-bold text-slate-700 mb-1">Jam Eksekusi</label>
                <input
                  type="time"
                  value={config.schedule_time}
                  onChange={(e) => setConfig({ ...config, schedule_time: e.target.value })}
                  className="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs font-semibold tabular-nums focus:ring-2 focus:ring-[#0D9488] outline-none"
                />
              </div>

              <div className="p-3 rounded-xl bg-slate-50 border border-slate-200">
                <label className="block text-[11px] font-bold text-slate-700 mb-1">Retensi (Hari)</label>
                <input
                  type="text"
                  inputMode="numeric"
                  value={config.retention_days ? config.retention_days.toLocaleString('id-ID') : ''}
                  onChange={(e) => {
                    const raw = e.target.value.replace(/\D/g, '');
                    const num = raw ? Math.min(365, Math.max(1, parseInt(raw, 10))) : 1;
                    setConfig({ ...config, retention_days: num });
                  }}
                  className="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs font-semibold tabular-nums focus:ring-2 focus:ring-[#0D9488] outline-none"
                />
              </div>

              <label className="flex items-center justify-between p-3 rounded-xl bg-slate-50 border border-slate-200 cursor-pointer">
                <div>
                  <span className="text-xs font-bold text-slate-800 block">Enkripsi AES-256</span>
                  <span className="text-[11px] text-slate-500">Kunci arsip .sql.gz</span>
                </div>
                <input
                  type="checkbox"
                  checked={config.encrypt_backups}
                  onChange={(e) => setConfig({ ...config, encrypt_backups: e.target.checked })}
                  className="w-4 h-4 accent-[#0D9488] rounded cursor-pointer"
                />
              </label>
            </div>

            <div className="flex justify-end">
              <button
                type="submit"
                disabled={isSavingConfig}
                className="min-h-[44px] w-full sm:w-auto py-2 px-5 bg-slate-900 hover:bg-slate-800 disabled:opacity-60 text-white text-xs font-bold rounded-xl transition-colors cursor-pointer"
              >
                {isSavingConfig ? 'Menyimpan...' : 'Simpan Kebijakan'}
              </button>
            </div>
          </form>
        )}
      </div>

      {/* Tabel Riwayat Backup (Full Width) */}
      <div className="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
          <div className="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
            <div>
              <h2 className="text-sm font-extrabold text-slate-900">Riwayat Arsip Backup</h2>
              <p className="text-[11px] text-slate-500">
                Unduh dan hapus file memerlukan verifikasi kata sandi Super Admin &amp; dicatat ke Audit Log.
              </p>
            </div>
            <button
              type="button"
              onClick={loadOverview}
              className="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-600 cursor-pointer shrink-0"
              title="Muat ulang"
              aria-label="Muat ulang arsip backup"
            >
              <RefreshCw className={`w-4 h-4 ${isLoading ? 'animate-spin' : ''}`} />
            </button>
          </div>

          {/* Mobile Compact Backup Cards */}
          <div className="md:hidden divide-y divide-slate-100">
            {isLoading ? (
              <div className="py-8 px-4 text-center text-xs text-slate-400 font-semibold">
                Memuat daftar arsip backup...
              </div>
            ) : backups.length === 0 ? (
              <div className="py-10 px-4 text-center text-xs text-slate-400 font-semibold">
                Belum ada arsip backup. Klik &ldquo;Backup Sekarang&rdquo; untuk membuat cadangan pertama.
              </div>
            ) : (
              backups.map((b) => (
                <div key={b.id} className="p-3.5 space-y-2.5 text-xs">
                  <div className="flex items-start justify-between gap-2">
                    <div className="min-w-0">
                      <div className="font-bold text-slate-900 break-all">{b.filename}</div>
                      <div className="text-[11px] text-slate-500 mt-0.5">
                        {formatDateTime(b.created_at)} · {b.tables_count.toLocaleString('id-ID')} tabel
                      </div>
                      {b.notes && <div className="text-[11px] text-slate-500 mt-0.5 break-words">{b.notes}</div>}
                    </div>
                    {b.is_encrypted && (
                      <span className="px-1.5 py-0.5 text-[10px] font-bold bg-indigo-50 text-indigo-700 rounded shrink-0">
                        AES-256
                      </span>
                    )}
                  </div>

                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex items-center gap-1.5 flex-wrap">
                      <span
                        className={`px-2 py-0.5 rounded-md text-[10.5px] font-bold ${
                          b.type === 'scheduled'
                            ? 'bg-teal-50 text-[#0F766E]'
                            : b.type === 'pre_restore'
                            ? 'bg-amber-50 text-amber-800'
                            : 'bg-slate-100 text-slate-700'
                        }`}
                      >
                        {b.type === 'scheduled' ? 'Terjadwal' : b.type === 'pre_restore' ? 'Pra-Restore' : 'Manual'}
                      </span>
                      <span className="font-bold text-slate-800 tabular-nums">{formatBytes(b.size_bytes)}</span>
                      {b.status === 'completed' ? (
                        <span className="inline-flex items-center gap-1 text-[11px] font-bold text-emerald-700">
                          <CheckCircle2 className="w-3.5 h-3.5" />
                          <span>Valid</span>
                        </span>
                      ) : (
                        <span className="inline-flex items-center gap-1 text-[11px] font-bold text-rose-600">
                          <AlertTriangle className="w-3.5 h-3.5" />
                          <span>Gagal</span>
                        </span>
                      )}
                    </div>
                  </div>

                  <div className="flex items-center gap-2 pt-1">
                    {b.status === 'completed' && (
                      <>
                        <button
                          type="button"
                          onClick={() => handleVerifyBackup(b)}
                          disabled={verifyingId === b.id}
                          className="flex-1 min-h-[44px] px-3 rounded-xl border border-slate-200 hover:bg-slate-100 text-slate-700 text-xs font-bold cursor-pointer"
                        >
                          {verifyingId === b.id ? '...' : 'Verifikasi'}
                        </button>
                        <button
                          type="button"
                          onClick={() => {
                            setAuthError(null);
                            setConfirmPassword('');
                            setAuthModal({ action: 'download', backup: b });
                          }}
                          className="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl bg-teal-50 hover:bg-teal-100 text-[#0F766E] border border-teal-200 cursor-pointer"
                          title="Unduh arsip backup"
                          aria-label="Unduh arsip backup"
                        >
                          <Download className="w-4 h-4" />
                        </button>
                      </>
                    )}
                    <button
                      type="button"
                      onClick={() => {
                        setAuthError(null);
                        setConfirmPassword('');
                        setAuthModal({ action: 'delete', backup: b });
                      }}
                      className="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-600 border border-rose-200 cursor-pointer"
                      title="Hapus arsip backup"
                      aria-label="Hapus arsip backup"
                    >
                      <Trash2 className="w-4 h-4" />
                    </button>
                  </div>
                </div>
              ))
            )}
          </div>

          <div className="hidden md:block overflow-x-auto">
            <table className="w-full text-left border-collapse">
              <thead>
                <tr className="bg-slate-50/80 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                  <th className="py-3 px-4">Waktu &amp; File</th>
                  <th className="py-3 px-3">Jenis</th>
                  <th className="py-3 px-3">Ukuran</th>
                  <th className="py-3 px-3">Integritas SHA-256</th>
                  <th className="py-3 px-4 text-right">Aksi</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100 text-xs">
                {isLoading ? (
                  <tr>
                    <td colSpan={5} className="py-8 text-center text-slate-400 font-semibold">
                      Memuat daftar arsip backup...
                    </td>
                  </tr>
                ) : backups.length === 0 ? (
                  <tr>
                    <td colSpan={5} className="py-10 text-center text-slate-400 font-semibold">
                      Belum ada arsip backup. Klik &ldquo;Backup Sekarang&rdquo; untuk membuat cadangan pertama.
                    </td>
                  </tr>
                ) : (
                  backups.map((b) => (
                    <tr key={b.id} className="hover:bg-slate-50/70 transition-colors">
                      <td className="py-3 px-4">
                        <div className="font-bold text-slate-900 flex items-center gap-1.5">
                          <span>{b.filename}</span>
                          {b.is_encrypted && (
                            <span className="px-1.5 py-0.5 text-[10px] font-bold bg-indigo-50 text-indigo-700 rounded">
                              AES-256
                            </span>
                          )}
                        </div>
                        <div className="text-[11px] text-slate-500 mt-0.5">
                          {formatDateTime(b.created_at)} · {b.tables_count.toLocaleString('id-ID')} tabel
                          {b.notes ? ` · ${b.notes}` : ''}
                        </div>
                      </td>
                      <td className="py-3 px-3">
                        <span
                          className={`px-2 py-0.5 rounded-md text-[10.5px] font-bold ${
                            b.type === 'scheduled'
                              ? 'bg-teal-50 text-[#0F766E]'
                              : b.type === 'pre_restore'
                              ? 'bg-amber-50 text-amber-800'
                              : 'bg-slate-100 text-slate-700'
                          }`}
                        >
                          {b.type === 'scheduled' ? 'Terjadwal' : b.type === 'pre_restore' ? 'Pra-Restore' : 'Manual'}
                        </span>
                      </td>
                      <td className="py-3 px-3 font-bold text-slate-800 tabular-nums whitespace-nowrap">
                        {formatBytes(b.size_bytes)}
                      </td>
                      <td className="py-3 px-3">
                        {b.status === 'completed' ? (
                          <div>
                            <span className="inline-flex items-center gap-1 text-[11px] font-bold text-emerald-700">
                              <CheckCircle2 className="w-3.5 h-3.5" />
                              <span>Valid</span>
                            </span>
                            <div className="text-[10px] font-mono text-slate-400 truncate max-w-[130px]" title={b.checksum_sha256 || ''}>
                              {b.checksum_sha256 ? `${b.checksum_sha256.slice(0, 12)}...` : '—'}
                            </div>
                          </div>
                        ) : (
                          <span className="inline-flex items-center gap-1 text-[11px] font-bold text-rose-600" title={b.error_message || ''}>
                            <AlertTriangle className="w-3.5 h-3.5" />
                            <span>Gagal</span>
                          </span>
                        )}
                      </td>
                      <td className="py-3 px-4 text-right whitespace-nowrap">
                        <div className="inline-flex items-center gap-1.5">
                          {b.status === 'completed' && (
                            <>
                              <button
                                type="button"
                                onClick={() => handleVerifyBackup(b)}
                                disabled={verifyingId === b.id}
                                className="px-2.5 py-1.5 rounded-lg border border-slate-200 hover:bg-slate-100 text-slate-700 text-[11px] font-bold cursor-pointer"
                                title="Verifikasi checksum SHA-256"
                              >
                                {verifyingId === b.id ? '...' : 'Verifikasi'}
                              </button>
                              <button
                                type="button"
                                onClick={() => {
                                  setAuthError(null);
                                  setConfirmPassword('');
                                  setAuthModal({ action: 'download', backup: b });
                                }}
                                className="p-1.5 rounded-lg bg-teal-50 hover:bg-teal-100 text-[#0F766E] border border-teal-200 cursor-pointer"
                                title="Unduh arsip backup"
                              >
                                <Download className="w-3.5 h-3.5" />
                              </button>
                            </>
                          )}
                          <button
                            type="button"
                            onClick={() => {
                              setAuthError(null);
                              setConfirmPassword('');
                              setAuthModal({ action: 'delete', backup: b });
                            }}
                            className="p-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-600 border border-rose-200 cursor-pointer"
                            title="Hapus arsip backup"
                          >
                            <Trash2 className="w-3.5 h-3.5" />
                          </button>
                        </div>
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        </div>

      {/* Modal Verifikasi Kata Sandi Super Admin */}
      {authModal && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-3 sm:p-4">
          <div className="bg-white rounded-2xl border border-slate-200 shadow-xl max-w-md w-full max-h-[90dvh] overflow-y-auto p-4 sm:p-5 space-y-4">
            <div className="flex items-center justify-between gap-2">
              <h3 className="text-sm font-extrabold text-slate-900 flex items-center gap-2">
                <Lock className="w-4 h-4 text-[#0D9488] shrink-0" />
                <span>
                  {authModal.action === 'download' ? 'Konfirmasi Unduh Backup' : 'Konfirmasi Hapus Backup'}
                </span>
              </h3>
              <button
                type="button"
                onClick={() => setAuthModal(null)}
                aria-label="Tutup modal"
                className="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl hover:bg-slate-100 text-slate-500 cursor-pointer shrink-0"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            <p className="text-xs text-slate-600 break-words">
              {authModal.action === 'download'
                ? `Masukkan kata sandi Super Admin untuk mengunduh arsip "${authModal.backup.filename}".`
                : `Masukkan kata sandi Super Admin untuk menghapus permanen arsip "${authModal.backup.filename}".`}
            </p>

            <form onSubmit={handleConfirmSensitiveAction} className="space-y-3">
              <input
                type="password"
                autoFocus
                value={confirmPassword}
                onChange={(e) => setConfirmPassword(e.target.value)}
                placeholder="Kata sandi Super Admin"
                className="w-full min-h-[44px] px-3 py-2.5 border border-slate-300 rounded-xl text-xs focus:ring-2 focus:ring-[#0D9488] outline-none"
              />

              {authError && <p className="text-xs font-bold text-rose-600">{authError}</p>}

              <div className="flex items-center justify-end gap-2 pt-1">
                <button
                  type="button"
                  onClick={() => setAuthModal(null)}
                  className="min-h-[44px] px-4 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-50 cursor-pointer"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={authSubmitting}
                  className={`min-h-[44px] px-4 py-2 rounded-xl text-xs font-bold text-white cursor-pointer ${
                    authModal.action === 'delete'
                      ? 'bg-rose-600 hover:bg-rose-700'
                      : 'bg-[#0D9488] hover:bg-[#0F766E]'
                  }`}
                >
                  {authSubmitting
                    ? 'Memproses...'
                    : authModal.action === 'download'
                    ? 'Unduh Sekarang'
                    : 'Hapus Permanen'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
