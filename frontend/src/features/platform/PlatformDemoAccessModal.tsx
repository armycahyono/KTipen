import React, { useCallback, useEffect, useState } from 'react';
import {
  X,
  UserPlus,
  Trash2,
  Shield,
  Clock,
  Loader2,
  AlertCircle,
  CheckCircle2,
} from 'lucide-react';
import {
  platformDemoService,
  type DemoAccessGrant,
  type DemoAccessLevel,
  type PlatformDemoTenant,
  type PlatformTeamMember,
} from '../../services/api/platformDemoService';
import { useToast } from '../../components/ui';

interface PlatformDemoAccessModalProps {
  tenant: PlatformDemoTenant | null;
  onClose: () => void;
  onChanged?: () => void;
}

const LEVEL_OPTIONS: Array<{ value: DemoAccessLevel; label: string; desc: string }> = [
  { value: 'view', label: 'Lihat Saja (view)', desc: 'Hanya membaca data & laporan' },
  { value: 'operational', label: 'Operasional (operational)', desc: 'Transaksi & operasional harian' },
  { value: 'full', label: 'Akses Penuh (full)', desc: 'Penuh di dalam tenant demo ini' },
];

export const PlatformDemoAccessModal: React.FC<PlatformDemoAccessModalProps> = ({
  tenant,
  onClose,
  onChanged,
}) => {
  const toast = useToast();
  const [grants, setGrants] = useState<DemoAccessGrant[]>([]);
  const [team, setTeam] = useState<PlatformTeamMember[]>([]);
  const [loading, setLoading] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const [selectedUserId, setSelectedUserId] = useState<string>('');
  const [selectedLevel, setSelectedLevel] = useState<DemoAccessLevel>('view');
  const [expiresAt, setExpiresAt] = useState<string>('');

  const loadData = useCallback(async (tenantId: number) => {
    setLoading(true);
    setError(null);
    try {
      const [grantList, teamList] = await Promise.all([
        platformDemoService.getDemoGrants(tenantId),
        platformDemoService.getPlatformTeam(),
      ]);
      setGrants(grantList);
      const assignable = (teamList || []).filter(
        (m) => m.status === 'active' && m.role !== 'super_admin'
      );
      setTeam(assignable);
    } catch (err: any) {
      setError(err?.message || 'Gagal memuat daftar akses tim platform.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    if (tenant) {
      loadData(tenant.id);
    } else {
      setGrants([]);
      setSelectedUserId('');
      setSelectedLevel('view');
      setExpiresAt('');
    }
  }, [tenant, loadData]);

  useEffect(() => {
    if (!tenant) return;
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') {
        e.preventDefault();
        onClose();
      }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [tenant, onClose]);

  if (!tenant) return null;

  const handleGrantSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!selectedUserId) {
      toast.warning('Pilih anggota tim platform terlebih dahulu.');
      return;
    }

    setSubmitting(true);
    try {
      await platformDemoService.grantDemoAccess({
        user_id: Number(selectedUserId),
        tenant_id: tenant.id,
        access_level: selectedLevel,
        expires_at: expiresAt ? new Date(expiresAt).toISOString() : null,
      });
      toast.success('Izin akses demo berhasil disimpan.');
      setSelectedUserId('');
      setExpiresAt('');
      await loadData(tenant.id);
      onChanged?.();
    } catch (err: any) {
      toast.error(err?.message || 'Gagal menyimpan izin akses demo.');
    } finally {
      setSubmitting(false);
    }
  };

  const handleUpdateLevel = async (grant: DemoAccessGrant, nextLevel: DemoAccessLevel) => {
    if (grant.access_level === nextLevel) return;
    try {
      await platformDemoService.grantDemoAccess({
        user_id: grant.user_id,
        tenant_id: tenant.id,
        access_level: nextLevel,
        expires_at: grant.expires_at,
      });
      toast.success(`Level akses ${grant.user_name} diperbarui ke ${nextLevel}.`);
      await loadData(tenant.id);
      onChanged?.();
    } catch (err: any) {
      toast.error(err?.message || 'Gagal memperbarui level akses.');
    }
  };

  const handleRevoke = async (grant: DemoAccessGrant) => {
    try {
      await platformDemoService.revokeDemoAccess(tenant.id, grant.user_id);
      toast.success(`Akses ${grant.user_name} telah dicabut.`);
      await loadData(tenant.id);
      onChanged?.();
    } catch (err: any) {
      toast.error(err?.message || 'Gagal mencabut akses.');
    }
  };

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-3 sm:p-4"
      role="dialog"
      aria-modal="true"
      aria-label="Kelola Akses Tim Platform"
    >
      <div className="bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-2xl max-h-[90dvh] flex flex-col overflow-hidden">
        {/* Header */}
        <div className="px-5 py-4 border-b border-slate-200 bg-slate-50/80 flex items-center justify-between gap-3">
          <div className="flex items-center gap-3 min-w-0">
            <div className="w-10 h-10 rounded-xl bg-teal-50 border border-teal-200 flex items-center justify-center shrink-0">
              <Shield className="w-5 h-5 text-[#0D9488]" />
            </div>
            <div className="min-w-0">
              <h3 className="text-base font-extrabold text-slate-900 truncate">
                Kelola Akses Demo — {tenant.name}
              </h3>
              <p className="text-xs text-slate-500 mt-0.5">
                Atur izin eksplisit anggota tim platform. Super Admin otomatis memiliki akses penuh.
              </p>
            </div>
          </div>
          <button
            type="button"
            onClick={onClose}
            aria-label="Tutup modal"
            className="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-200/70 transition-colors cursor-pointer shrink-0"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        {/* Body */}
        <div className="flex-1 overflow-y-auto p-4 sm:p-5 space-y-5 bg-[#F8FAFC]">
          {/* Grant Form */}
          <form
            onSubmit={handleGrantSubmit}
            className="bg-white rounded-2xl border border-slate-200 p-4 space-y-3"
          >
            <h4 className="text-xs font-extrabold uppercase tracking-wider text-slate-500 flex items-center gap-1.5">
              <UserPlus className="w-3.5 h-3.5 text-[#0D9488]" />
              <span>Berikan / Perbarui Akses Anggota Platform</span>
            </h4>

            <div className="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
              <select
                value={selectedUserId}
                onChange={(e) => setSelectedUserId(e.target.value)}
                aria-label="Pilih Anggota Tim Platform"
                className="min-h-[44px] px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:border-[#0D9488] font-semibold text-slate-700"
              >
                <option value="">-- Pilih Anggota Tim --</option>
                {team.map((m) => (
                  <option key={m.id} value={m.id}>
                    {m.name} ({m.role})
                  </option>
                ))}
              </select>

              <select
                value={selectedLevel}
                onChange={(e) => setSelectedLevel(e.target.value as DemoAccessLevel)}
                aria-label="Pilih Level Akses"
                className="min-h-[44px] px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:border-[#0D9488] font-semibold text-slate-700"
              >
                {LEVEL_OPTIONS.map((opt) => (
                  <option key={opt.value} value={opt.value}>
                    {opt.label}
                  </option>
                ))}
              </select>

              <input
                type="datetime-local"
                value={expiresAt}
                onChange={(e) => setExpiresAt(e.target.value)}
                aria-label="Masa Berlaku Opsional"
                title="Masa berlaku akses (kosongkan jika permanen)"
                className="min-h-[44px] px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:border-[#0D9488] text-slate-700"
              />
            </div>

            <div className="flex flex-wrap items-center justify-between gap-2 pt-1">
              <p className="text-[11px] text-slate-500">
                Kosongkan tanggal kedaluwarsa untuk akses permanen hingga dicabut.
              </p>
              <button
                type="submit"
                disabled={submitting || !selectedUserId}
                className="min-h-[44px] w-full sm:w-auto px-4 py-2 rounded-xl bg-[#0D9488] hover:bg-[#0F766E] disabled:opacity-50 text-white text-xs font-extrabold transition-colors flex items-center justify-center gap-1.5 cursor-pointer"
              >
                {submitting ? (
                  <Loader2 className="w-3.5 h-3.5 animate-spin" />
                ) : (
                  <CheckCircle2 className="w-3.5 h-3.5" />
                )}
                <span>Simpan Izin Akses</span>
              </button>
            </div>
          </form>

          {/* Existing Grants */}
          <div className="bg-white rounded-2xl border border-slate-200 overflow-hidden">
            <div className="px-4 py-3 border-b border-slate-100 flex items-center justify-between">
              <h4 className="text-xs font-extrabold uppercase tracking-wider text-slate-500">
                Daftar Anggota dengan Akses ({grants.length})
              </h4>
            </div>

            {loading ? (
              <div className="py-10 flex items-center justify-center gap-2 text-xs text-slate-500">
                <Loader2 className="w-4 h-4 animate-spin text-[#0D9488]" />
                <span>Memuat daftar akses...</span>
              </div>
            ) : error ? (
              <div className="p-4 text-xs text-rose-700 bg-rose-50 flex items-center gap-2">
                <AlertCircle className="w-4 h-4 shrink-0" />
                <span>{error}</span>
              </div>
            ) : grants.length === 0 ? (
              <div className="p-8 text-center text-xs text-slate-400">
                Belum ada anggota tim platform yang diberikan akses ke tenant demo ini.
              </div>
            ) : (
              <div className="divide-y divide-slate-100">
                {grants.map((g) => (
                  <div
                    key={g.id}
                    className="p-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs"
                  >
                    <div className="min-w-0 space-y-0.5">
                      <div className="flex flex-wrap items-center gap-1.5">
                        <p className="font-extrabold text-slate-900">{g.user_name}</p>
                        <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600">
                          {g.user_role}
                        </span>
                        {g.is_expired && (
                          <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                            Kedaluwarsa
                          </span>
                        )}
                      </div>
                      <p className="text-[11px] text-slate-500">{g.user_email}</p>
                      <p className="text-[11px] text-slate-400 flex items-center gap-1">
                        <Clock className="w-3 h-3" />
                        <span>
                          {g.expires_at
                            ? `Berlaku s/d ${new Date(g.expires_at).toLocaleString('id-ID')}`
                            : 'Berlaku permanen (tanpa batas waktu)'}
                        </span>
                      </p>
                    </div>

                    <div className="flex items-center gap-2 shrink-0">
                      <select
                        value={g.access_level}
                        onChange={(e) =>
                          handleUpdateLevel(g, e.target.value as DemoAccessLevel)
                        }
                        aria-label={`Ubah level akses ${g.user_name}`}
                        className="px-2.5 py-1.5 text-xs bg-slate-50 border border-slate-200 rounded-lg font-bold text-slate-700 focus:outline-none focus:border-[#0D9488]"
                      >
                        <option value="view">view</option>
                        <option value="operational">operational</option>
                        <option value="full">full</option>
                      </select>

                      <button
                        type="button"
                        onClick={() => handleRevoke(g)}
                        className="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-bold flex items-center gap-1 transition-colors cursor-pointer"
                      >
                        <Trash2 className="w-3.5 h-3.5" />
                        <span>Cabut</span>
                      </button>
                    </div>
                  </div>
                ))}
              </div>
            )}
          </div>
        </div>

        {/* Footer */}
        <div className="px-5 py-3 border-t border-slate-200 bg-white flex justify-end">
          <button
            type="button"
            onClick={onClose}
            className="min-h-[40px] px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold cursor-pointer"
          >
            Tutup
          </button>
        </div>
      </div>
    </div>
  );
};
