import React, { useCallback, useEffect, useState } from 'react';
import {
  Play,
  Shield,
  Users,
  RefreshCw,
  AlertCircle,
  Loader2,
  Sparkles,
  CheckCircle2,
  Clock,
  Lock,
} from 'lucide-react';
import {
  platformDemoService,
  type DemoAccessLevel,
  type PlatformDemoTenant,
} from '../../services/api/platformDemoService';
import { usePlatformStore } from '../../stores/usePlatformStore';
import { getUserStorageKey } from '../../utils/ecosystem';
import { normalizeUserRole, setHashRoute } from '../../utils/navigation';
import { useToast } from '../../components/ui';
import { PlatformDemoAccessModal } from './PlatformDemoAccessModal';

interface DemoSlotDefinition {
  key: 'simple' | 'business' | 'professional';
  title: string;
  modeLabel: string;
  description: string;
}

const CANONICAL_SLOTS: DemoSlotDefinition[] = [
  {
    key: 'simple',
    title: 'SalamPOS Demo Simple',
    modeLabel: 'Simple',
    description: 'Lingkungan demo kasir & stok ringkas untuk UMKM pemula.',
  },
  {
    key: 'business',
    title: 'SalamPOS Demo Business',
    modeLabel: 'Business',
    description: 'Lingkungan demo operasional ritel multi-cabang, PO, dan laporan.',
  },
  {
    key: 'professional',
    title: 'SalamPOS Demo Professional',
    modeLabel: 'Professional',
    description: 'Lingkungan demo enterprise lengkap dengan akuntansi & omnichannel.',
  },
];

const getLevelMeta = (level: DemoAccessLevel): { label: string; badgeClass: string } => {
  switch (level) {
    case 'full':
      return {
        label: 'Akses Penuh (full)',
        badgeClass: 'bg-teal-50 text-teal-800 border-teal-200',
      };
    case 'operational':
      return {
        label: 'Operasional (operational)',
        badgeClass: 'bg-indigo-50 text-indigo-800 border-indigo-200',
      };
    case 'view':
    default:
      return {
        label: 'Lihat Saja (view)',
        badgeClass: 'bg-amber-50 text-amber-800 border-amber-200',
      };
  }
};

export const PlatformDemoEnvironmentScreen: React.FC = () => {
  const toast = useToast();
  const { enterDemoMode } = usePlatformStore();

  const [tenants, setTenants] = useState<PlatformDemoTenant[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [enteringTenantId, setEnteringTenantId] = useState<number | null>(null);
  const [manageTenant, setManageTenant] = useState<PlatformDemoTenant | null>(null);

  const currentRole = (() => {
    try {
      const raw = localStorage.getItem(getUserStorageKey());
      const parsed = raw ? JSON.parse(raw) : null;
      return normalizeUserRole(parsed?.role, parsed?.email);
    } catch {
      return 'platform_support' as const;
    }
  })();

  const isSuperAdmin = currentRole === 'super_admin';

  const loadDemoTenants = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const list = await platformDemoService.getAccessibleDemoTenants();
      setTenants(list);
    } catch (err: any) {
      setError(err?.message || 'Gagal memuat daftar Platform Demo Environment.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    loadDemoTenants();
  }, [loadDemoTenants]);

  const handleEnterDemo = async (tenant: PlatformDemoTenant) => {
    setEnteringTenantId(tenant.id);
    try {
      const res = await platformDemoService.enterDemoTenant(tenant.id);
      enterDemoMode({
        token: res.token,
        accessLevel: res.access_level,
        experienceMode: tenant.experience_mode || null,
        subscriptionPlan: tenant.subscription_plan || null,
        tenant: res.tenant,
      });
      setHashRoute('tenant', 'dashboard');
      toast.success(`Memasuki ${res.tenant.name} (${res.access_level}).`);
    } catch (err: any) {
      toast.error(err?.message || 'Gagal memasuki tenant demo.');
    } finally {
      setEnteringTenantId(null);
    }
  };

  const matchTenantToSlot = (slot: DemoSlotDefinition): PlatformDemoTenant | null => {
    return (
      tenants.find(
        (t) =>
          String(t.experience_mode || '').toLowerCase() === slot.key ||
          t.name.toLowerCase().includes(slot.key)
      ) || null
    );
  };

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div className="space-y-1">
          <div className="flex items-center gap-2">
            <div className="w-9 h-9 rounded-xl bg-teal-50 border border-teal-200 flex items-center justify-center">
              <Sparkles className="w-5 h-5 text-[#0D9488]" />
            </div>
            <div>
              <h1 className="text-lg font-extrabold text-slate-900">
                Platform Demo Environment
              </h1>
              <p className="text-xs text-slate-500">
                Akses lingkungan demo resmi SalamPOS berdasarkan izin dan tingkat akses Anda.
              </p>
            </div>
          </div>
        </div>

        <button
          type="button"
          onClick={loadDemoTenants}
          disabled={loading}
          className="min-h-[44px] px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 flex items-center justify-center gap-1.5 transition-colors cursor-pointer shrink-0 w-full sm:w-auto"
        >
          <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin text-[#0D9488]' : ''}`} />
          <span>Segarkan</span>
        </button>
      </div>

      {error && (
        <div className="bg-rose-50 border border-rose-200 rounded-2xl p-4 flex items-center justify-between gap-3">
          <div className="flex items-center gap-2.5 text-xs text-rose-800">
            <AlertCircle className="w-4 h-4 text-rose-600 shrink-0" />
            <span className="font-semibold">{error}</span>
          </div>
          <button
            type="button"
            onClick={loadDemoTenants}
            className="px-3 py-1.5 rounded-lg bg-rose-600 text-white text-xs font-bold cursor-pointer"
          >
            Coba Lagi
          </button>
        </div>
      )}

      {loading ? (
        <div className="bg-white rounded-2xl border border-slate-200 p-12 flex flex-col items-center justify-center gap-3 text-slate-500">
          <Loader2 className="w-7 h-7 animate-spin text-[#0D9488]" />
          <p className="text-xs font-semibold">Memuat daftar tenant demo...</p>
        </div>
      ) : (
        <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
          {CANONICAL_SLOTS.map((slot) => {
            const tenant = matchTenantToSlot(slot);
            const levelMeta = tenant ? getLevelMeta(tenant.access_level) : null;

            return (
              <div
                key={slot.key}
                className={`bg-white rounded-2xl border p-5 flex flex-col justify-between gap-4 shadow-xs transition-all ${
                  tenant
                    ? 'border-slate-200 hover:border-teal-300'
                    : 'border-dashed border-slate-300 bg-slate-50/70'
                }`}
              >
                <div className="space-y-3">
                  {/* Top Row */}
                  <div className="flex items-start justify-between gap-2">
                    <div className="min-w-0">
                      <span className="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wider bg-teal-50 text-[#0F766E] border border-teal-200">
                        Mode {slot.modeLabel}
                      </span>
                      <h2 className="text-base font-extrabold text-slate-900 mt-1.5">
                        {tenant ? tenant.name : slot.title}
                      </h2>
                      <p className="text-xs text-slate-500 mt-0.5">{slot.description}</p>
                    </div>
                  </div>

                  {/* Metadata Rows */}
                  <div className="space-y-2 pt-3 border-t border-slate-100 text-xs">
                    <div className="flex items-center justify-between gap-2">
                      <span className="text-slate-500">Experience Mode</span>
                      <span className="font-bold text-slate-800 capitalize">
                        {tenant?.experience_mode || slot.modeLabel}
                      </span>
                    </div>
                    <div className="flex items-center justify-between gap-2">
                      <span className="text-slate-500">Paket Langganan</span>
                      <span className="font-bold text-slate-800">
                        {tenant ? tenant.subscription_plan || 'Belum Ditentukan' : '-'}
                      </span>
                    </div>
                    <div className="flex items-center justify-between gap-2">
                      <span className="text-slate-500">Status Tenant</span>
                      {tenant ? (
                        <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                          <CheckCircle2 className="w-3 h-3" />
                          <span>{tenant.status === 'active' ? 'Aktif' : tenant.status}</span>
                        </span>
                      ) : (
                        <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-slate-200/70 text-slate-600">
                          <Lock className="w-3 h-3" />
                          <span>Belum Tersedia</span>
                        </span>
                      )}
                    </div>
                    <div className="flex items-center justify-between gap-2">
                      <span className="text-slate-500">Status Akses Anda</span>
                      {tenant ? (
                        <span className="font-bold text-emerald-700">
                          {isSuperAdmin ? 'Akses Otomatis Super Admin' : 'Aktif'}
                        </span>
                      ) : (
                        <span className="font-semibold text-slate-400">
                          {isSuperAdmin ? 'Menunggu Provisioning' : 'Belum Tersedia / Belum Diberi Izin'}
                        </span>
                      )}
                    </div>
                    <div className="flex items-center justify-between gap-2">
                      <span className="text-slate-500">Level Akses</span>
                      {tenant && levelMeta ? (
                        <span
                          className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border ${levelMeta.badgeClass}`}
                        >
                          {levelMeta.label}
                        </span>
                      ) : (
                        <span className="text-slate-400 font-semibold">-</span>
                      )}
                    </div>
                    {tenant?.expires_at && (
                      <div className="flex items-center justify-between gap-2 text-[11px] text-slate-500">
                        <span className="inline-flex items-center gap-1">
                          <Clock className="w-3 h-3" />
                          <span>Berlaku s/d</span>
                        </span>
                        <span className="font-semibold text-slate-700">
                          {new Date(tenant.expires_at).toLocaleString('id-ID')}
                        </span>
                      </div>
                    )}
                  </div>
                </div>

                {/* Actions */}
                <div className="pt-3 border-t border-slate-100 flex flex-col gap-2">
                  <button
                    type="button"
                    disabled={!tenant || enteringTenantId === tenant?.id}
                    onClick={() => tenant && handleEnterDemo(tenant)}
                    className="w-full min-h-[44px] px-4 py-2 rounded-xl bg-[#0D9488] hover:bg-[#0F766E] disabled:bg-slate-200 disabled:text-slate-400 text-white text-xs font-extrabold transition-colors flex items-center justify-center gap-2 cursor-pointer disabled:cursor-not-allowed"
                  >
                    {enteringTenantId === tenant?.id ? (
                      <Loader2 className="w-4 h-4 animate-spin" />
                    ) : (
                      <Play className="w-4 h-4" />
                    )}
                    <span>{tenant ? 'Masuk ke Demo' : 'Belum Tersedia'}</span>
                  </button>

                  {isSuperAdmin && tenant && (
                    <button
                      type="button"
                      onClick={() => setManageTenant(tenant)}
                      className="w-full min-h-[44px] px-4 py-2 rounded-xl bg-teal-50 hover:bg-teal-100 text-[#0F766E] border border-teal-200 text-xs font-bold transition-colors flex items-center justify-center gap-1.5 cursor-pointer"
                    >
                      <Users className="w-3.5 h-3.5" />
                      <span>Kelola Akses Tim</span>
                    </button>
                  )}
                </div>
              </div>
            );
          })}
        </div>
      )}

      {/* Info Banner */}
      <div className="bg-white rounded-2xl border border-slate-200 p-4 flex items-start gap-3 text-xs text-slate-600">
        <Shield className="w-4 h-4 text-[#0D9488] shrink-0 mt-0.5" />
        <p>
          Seluruh perpindahan ke tenant demo menggunakan token sesi terikat (*pinned*) yang divalidasi oleh backend tanpa mengubah kepemilikan tenant maupun peran akun platform Anda.
        </p>
      </div>

      {/* Super Admin Access Management Modal */}
      {isSuperAdmin && (
        <PlatformDemoAccessModal
          tenant={manageTenant}
          onClose={() => setManageTenant(null)}
          onChanged={loadDemoTenants}
        />
      )}
    </div>
  );
};
