import React, { useEffect, useState } from 'react';
import { usePlatformStore, type TenantItem } from '../../stores/usePlatformStore';
import { apiClient } from '../../services/api/apiClient';
import { getAppUrl, getEcosystemInfo } from '../../utils/ecosystem';
import { setHashRoute } from '../../utils/navigation';
import { TenantDetailDashboard } from './TenantDetailDashboard';
import {
  Building2,
  Search,
  LogIn,
  KeyRound,
  Ban,
  CheckCircle2,
  RefreshCw,
  X,
  Copy,
  Check,
  Eye,
  ShieldAlert,
  AlertCircle,
} from 'lucide-react';

export const TenantDirectoryScreen: React.FC = () => {
  const { startImpersonation, tenantsResetTick } = usePlatformStore();
  const [tenants, setTenants] = useState<TenantItem[]>([]);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState('');
  const [statusFilter, setStatusFilter] = useState<string>('all');
  const [selectedTenantId, setSelectedTenantId] = useState<number | null>(null);

  const [resetModalTenant, setResetModalTenant] = useState<TenantItem | null>(null);
  const [generatedPassword, setGeneratedPassword] = useState<string | null>(null);
  const [resetting, setResetting] = useState(false);
  const [resetFeedback, setResetFeedback] = useState<{ type: 'ok' | 'err'; text: string } | null>(null);
  const [isCopied, setIsCopied] = useState(false);
  const [actionSuccessMessage, setActionSuccessMessage] = useState<string | null>(null);
  const [togglingId, setTogglingId] = useState<number | null>(null);
  const [impersonateConfirmTenant, setImpersonateConfirmTenant] = useState<TenantItem | null>(null);
  const [supportReason, setSupportReason] = useState('');
  const [enteringSupport, setEnteringSupport] = useState(false);

  const loadTenants = async () => {
    setLoading(true);
    try {
      const res: any = await apiClient.get('/platform/tenants');
      const list = Array.isArray(res?.data) ? res.data : (res?.data?.data ?? []);
      setTenants(list);
    } catch {
      // ignore
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadTenants();
  }, []);

  useEffect(() => {
    if (tenantsResetTick > 0) {
      setSelectedTenantId(null);
    }
  }, [tenantsResetTick]);

  useEffect(() => {
    if (!impersonateConfirmTenant) return;
    const onKeyDown = (e: KeyboardEvent) => {
      if (e.key === 'Escape' && !enteringSupport) {
        setImpersonateConfirmTenant(null);
      }
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [impersonateConfirmTenant, enteringSupport]);

  const filteredTenants = tenants.filter((t) => {
    const q = search.toLowerCase();
    const matchSearch =
      t.name.toLowerCase().includes(q) ||
      (t.business_code || '').toLowerCase().includes(q) ||
      (t.owner_email || '').toLowerCase().includes(q) ||
      (t.owner_name || '').toLowerCase().includes(q);

    const matchStatus = statusFilter === 'all' || t.status === statusFilter;
    return matchSearch && matchStatus;
  });

  const handleRequestImpersonate = (tenant: TenantItem) => {
    setSupportReason('');
    setImpersonateConfirmTenant(tenant);
  };

  const handleConfirmImpersonate = async () => {
    const tenant = impersonateConfirmTenant;
    if (!tenant || enteringSupport) return;

    setEnteringSupport(true);
    const reason = supportReason.trim() || undefined;
    try {
      const eco = getEcosystemInfo();
      if (!eco.is_multi_host) {
        await apiClient.post(`/platform/tenants/${tenant.id}/impersonate-session`, { reason }).catch(() => {});
        setImpersonateConfirmTenant(null);
        startImpersonation(tenant);
        setHashRoute('tenant', 'dashboard');
        return;
      }

      try {
        const res: any = await apiClient.post('/auth/impersonate-ticket', {
          tenant: {
            id: tenant.id,
            slug: tenant.slug,
            name: tenant.name,
            business_code: tenant.business_code,
          },
          reason,
        });
        setImpersonateConfirmTenant(null);
        const ticket = res.data?.ticket;
        if (ticket) {
          window.open(`${getAppUrl()}/#/?impersonate_ticket=${encodeURIComponent(ticket)}`, '_blank');
          return;
        }
      } catch {
        // Fallback membuka origin app
      }
      setImpersonateConfirmTenant(null);
      window.open(getAppUrl(), '_blank');
    } finally {
      setEnteringSupport(false);
    }
  };

  const handleOpenResetModal = (tenant: TenantItem) => {
    setResetModalTenant(tenant);
    setGeneratedPassword(null);
    setResetFeedback(null);
    setIsCopied(false);
  };

  const handleExecuteResetPassword = async () => {
    if (!resetModalTenant) return;
    setResetting(true);
    setResetFeedback(null);
    try {
      const res: any = await apiClient.post(`/platform/tenants/${resetModalTenant.id}/reset-password`, {});
      const tempPass = res?.data?.temporary_password ?? res?.data?.data?.temporary_password;
      if (tempPass) {
        const okMsg = res?.message || `Kata sandi pemilik ${resetModalTenant.name} berhasil direset.`;
        setGeneratedPassword(tempPass);
        setResetFeedback({ type: 'ok', text: okMsg });
        setActionSuccessMessage(okMsg);
        setTimeout(() => setActionSuccessMessage(null), 4000);
      } else {
        setResetFeedback({
          type: 'err',
          text: 'Kata sandi baru tidak diterima dari server. Silakan coba lagi.',
        });
      }
    } catch (err: any) {
      const errMsg =
        err?.data?.detail ||
        err?.data?.message ||
        err?.message ||
        err?.response?.data?.detail ||
        err?.response?.data?.message ||
        'Gagal mereset kata sandi pemilik tenant.';
      setResetFeedback({ type: 'err', text: errMsg });
    } finally {
      setResetting(false);
    }
  };

  const handleCopyPassword = () => {
    if (generatedPassword) {
      navigator.clipboard.writeText(generatedPassword);
      setIsCopied(true);
      setTimeout(() => setIsCopied(false), 2000);
    }
  };

  const handleToggleSuspend = async (tenantId: number) => {
    setTogglingId(tenantId);
    try {
      const res: any = await apiClient.post(`/platform/tenants/${tenantId}/toggle-status`, {});
      setActionSuccessMessage(res?.message || res?.data?.message || 'Status tenant berhasil diperbarui.');
      await loadTenants();
      setTimeout(() => setActionSuccessMessage(null), 3500);
    } catch {
      setActionSuccessMessage('Gagal memperbarui status tenant.');
      setTimeout(() => setActionSuccessMessage(null), 3500);
    } finally {
      setTogglingId(null);
    }
  };

  const getStatusBadge = (status: string) => {
    switch (status) {
      case 'active':
        return { label: 'Aktif', cls: 'bg-emerald-50 text-emerald-700 border border-emerald-200' };
      case 'trial':
        return { label: 'Uji Coba', cls: 'bg-teal-50 text-teal-700 border border-teal-200' };
      case 'past_due':
        return { label: 'Jatuh Tempo', cls: 'bg-amber-50 text-amber-800 border border-amber-200' };
      case 'suspended':
        return { label: 'Ditangguhkan', cls: 'bg-rose-50 text-rose-700 border border-rose-200' };
      default:
        return { label: status, cls: 'bg-slate-100 text-slate-600 border border-slate-200' };
    }
  };

  return (
    <div className="space-y-6 animate-fade-in">
      {selectedTenantId !== null ? (
        <TenantDetailDashboard
          tenantId={selectedTenantId}
          onBack={() => setSelectedTenantId(null)}
          onImpersonate={handleRequestImpersonate}
          onOpenResetPassword={handleOpenResetModal}
          onToggleSuspend={handleToggleSuspend}
          onRefreshList={loadTenants}
        />
      ) : (
        <>
          <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div className="min-w-0">
              <h1 className="text-lg sm:text-xl lg:text-2xl font-black text-slate-800 tracking-tight flex items-center space-x-2">
                <Building2 className="w-5 h-5 sm:w-6 sm:h-6 text-[#0D9488] shrink-0" />
                <span>Direktori Tenant &amp; Organisasi</span>
              </h1>
              <p className="text-xs text-slate-500 mt-0.5 sm:mt-1">
                Klik nama toko atau tombol Detail untuk membuka Dashboard Tenant 360° lengkap dengan histori aktivitasnya.
              </p>
            </div>

            <button
              type="button"
              onClick={loadTenants}
              disabled={loading}
              className="min-h-[44px] px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 rounded-xl text-xs font-bold flex items-center space-x-1.5 cursor-pointer w-fit shrink-0"
            >
              <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin' : ''}`} />
              <span>Muat Ulang</span>
            </button>
          </div>

          {actionSuccessMessage && (
            <div className="p-3 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl text-xs font-bold flex items-center space-x-2">
              <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
              <span>{actionSuccessMessage}</span>
            </div>
          )}

          {/* Filter & Search Bar */}
          <div className="bg-white p-3 sm:p-4 rounded-2xl border border-slate-200 shadow-xs flex flex-col md:flex-row gap-2.5 sm:gap-3 items-stretch md:items-center justify-between">
            <div className="relative w-full md:w-80">
              <Search className="w-4 h-4 text-slate-400 absolute left-3.5 top-3.5 pointer-events-none" />
              <input
                type="text"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                placeholder="Cari toko, kode, atau pemilik..."
                className="w-full min-h-[44px] pl-10 pr-4 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-teal-500 focus:bg-white outline-none"
              />
            </div>

            <div className="flex flex-wrap gap-1.5 w-full md:w-auto">
              {[
                { id: 'all', label: 'Semua Status' },
                { id: 'active', label: 'Aktif' },
                { id: 'trial', label: 'Uji Coba' },
                { id: 'past_due', label: 'Jatuh Tempo' },
                { id: 'suspended', label: 'Ditangguhkan' },
              ].map((s) => (
                <button
                  key={s.id}
                  type="button"
                  onClick={() => setStatusFilter(s.id)}
                  className={`min-h-[40px] px-3 py-1.5 rounded-xl text-xs font-bold whitespace-nowrap transition-all cursor-pointer ${
                    statusFilter === s.id
                      ? 'bg-[#0D9488] text-white shadow-xs'
                      : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
                  }`}
                >
                  {s.label}
                </button>
              ))}
            </div>
          </div>

          {/* Tenant List (Mobile) & Table (Tablet/Desktop) */}
          <div className="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
            {/* Mobile Compact Tenant Cards (< 768px) */}
            <div className="md:hidden divide-y divide-slate-100">
              {!loading && filteredTenants.length === 0 && (
                <div className="py-8 text-center text-xs text-slate-400">
                  Tidak ada tenant yang sesuai filter.
                </div>
              )}
              {filteredTenants.map((tenant) => {
                const badge = getStatusBadge(tenant.status);
                return (
                  <div key={tenant.id} className="p-3.5 space-y-2.5">
                    <div className="flex items-start justify-between gap-2">
                      <button
                        type="button"
                        onClick={() => setSelectedTenantId(tenant.id)}
                        className="text-left min-w-0 flex-1 cursor-pointer"
                      >
                        <p className="text-[13px] font-bold text-slate-800 truncate">
                          {tenant.name}
                        </p>
                        <p className="text-[11px] font-mono text-teal-700 font-semibold truncate">
                          {tenant.business_code}
                        </p>
                      </button>
                      <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold shrink-0 ${badge.cls}`}>
                        {badge.label}
                      </span>
                    </div>

                    <div className="grid grid-cols-2 gap-2 text-[11px] bg-slate-50/80 rounded-xl p-2.5 border border-slate-100">
                      <div className="min-w-0">
                        <p className="text-[10px] font-bold uppercase text-slate-400">Pemilik</p>
                        <p className="font-semibold text-slate-700 truncate">{tenant.owner_name}</p>
                        <p className="text-[10px] text-slate-500 truncate">{tenant.owner_email}</p>
                      </div>
                      <div className="min-w-0 text-right">
                        <p className="text-[10px] font-bold uppercase text-slate-400">Paket &amp; Kapasitas</p>
                        <p className="font-bold text-slate-800 truncate">{tenant.current_plan}</p>
                        <p className="text-[10px] text-slate-500 tabular-nums">
                          {tenant.branches_count} Cabang · {tenant.active_cashiers_count} User
                        </p>
                      </div>
                    </div>

                    <div className="flex items-center justify-between gap-1.5">
                      <div className="flex items-center gap-1.5 flex-1">
                        <button
                          type="button"
                          onClick={() => setSelectedTenantId(tenant.id)}
                          className="flex-1 min-h-[44px] px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-800 rounded-xl text-xs font-bold inline-flex items-center justify-center space-x-1.5 cursor-pointer"
                        >
                          <Eye className="w-3.5 h-3.5" />
                          <span>Detail</span>
                        </button>
                        <button
                          type="button"
                          onClick={() => handleRequestImpersonate(tenant)}
                          className="flex-1 min-h-[44px] px-3 py-2 bg-teal-50 hover:bg-teal-100 text-teal-800 border border-teal-200 rounded-xl text-xs font-bold inline-flex items-center justify-center space-x-1.5 cursor-pointer"
                        >
                          <LogIn className="w-3.5 h-3.5" />
                          <span>Masuk</span>
                        </button>
                      </div>
                      <button
                        type="button"
                        onClick={() => handleOpenResetModal(tenant)}
                        title="Reset Kata Sandi Pemilik"
                        aria-label="Reset Kata Sandi Pemilik"
                        className="w-11 h-11 min-w-[44px] min-h-[44px] flex items-center justify-center bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl cursor-pointer shrink-0"
                      >
                        <KeyRound className="w-4 h-4" />
                      </button>
                      <button
                        type="button"
                        disabled={togglingId === tenant.id}
                        onClick={() => handleToggleSuspend(tenant.id)}
                        title={tenant.status === 'suspended' ? 'Aktifkan Tenant' : 'Tangguhkan Tenant'}
                        aria-label={tenant.status === 'suspended' ? 'Aktifkan Tenant' : 'Tangguhkan Tenant'}
                        className={`w-11 h-11 min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl cursor-pointer disabled:opacity-50 shrink-0 ${
                          tenant.status === 'suspended'
                            ? 'bg-emerald-50 hover:bg-emerald-100 text-emerald-700'
                            : 'bg-rose-50 hover:bg-rose-100 text-rose-700'
                        }`}
                      >
                        <Ban className="w-4 h-4" />
                      </button>
                    </div>
                  </div>
                );
              })}
            </div>

            <div className="hidden md:block overflow-x-auto">
              <table className="w-full text-left border-collapse text-xs">
                <thead>
                  <tr className="bg-slate-50/80 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                    <th className="py-3 px-3 text-center w-12">No</th>
                    <th className="py-3 px-3.5">Nama Toko &amp; Kode</th>
                    <th className="py-3 px-3.5">Pemilik &amp; Kontak</th>
                    <th className="py-3 px-3.5">Paket Langganan</th>
                    <th className="py-3 px-3 text-center">Cabang / User</th>
                    <th className="py-3 px-3 text-center">Status</th>
                    <th className="py-3 px-3.5 text-right">Aksi Super Admin</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {!loading && filteredTenants.length === 0 && (
                    <tr>
                      <td colSpan={7} className="py-8 text-center text-slate-400">
                        Tidak ada tenant yang sesuai filter.
                      </td>
                    </tr>
                  )}
                  {filteredTenants.map((tenant, idx) => {
                    const badge = getStatusBadge(tenant.status);
                    return (
                      <tr key={tenant.id} className="hover:bg-slate-50/70 transition-colors">
                        <td className="py-3 px-3 text-center font-bold text-slate-500 tabular-nums">
                          {(idx + 1).toLocaleString('id-ID')}
                        </td>
                        <td className="py-3 px-3.5">
                          <button
                            type="button"
                            onClick={() => setSelectedTenantId(tenant.id)}
                            className="text-left group cursor-pointer"
                          >
                            <p className="font-bold text-slate-800 group-hover:text-teal-700 group-hover:underline">
                              {tenant.name}
                            </p>
                            <p className="text-[11px] font-mono text-teal-700 font-semibold">
                              {tenant.business_code}
                            </p>
                          </button>
                        </td>
                        <td className="py-3 px-3.5">
                          <p className="font-semibold text-slate-700">{tenant.owner_name}</p>
                          <p className="text-[11px] text-slate-500">{tenant.owner_email}</p>
                          <p className="text-[10px] text-slate-400 font-mono">{tenant.owner_phone}</p>
                        </td>
                        <td className="py-3 px-3.5">
                          <p className="font-bold text-slate-700">{tenant.current_plan}</p>
                          <p className="text-[11px] text-slate-400 tabular-nums">
                            {tenant.subscription_expires_at
                              ? `s/d ${new Date(tenant.subscription_expires_at).toLocaleDateString('id-ID')}`
                              : 'Tanpa batas waktu'}
                          </p>
                        </td>
                        <td className="py-3 px-3 text-center font-bold text-slate-700 tabular-nums whitespace-nowrap">
                          {tenant.branches_count} / {tenant.active_cashiers_count}
                        </td>
                        <td className="py-3 px-3 text-center whitespace-nowrap">
                          <span className={`px-2.5 py-0.5 rounded-full text-[10px] font-bold ${badge.cls}`}>
                            {badge.label}
                          </span>
                        </td>
                        <td className="py-3 px-3.5 text-right whitespace-nowrap">
                          <div className="inline-flex items-center space-x-1.5">
                            <button
                              type="button"
                              onClick={() => setSelectedTenantId(tenant.id)}
                              title="Buka Dashboard Detail Tenant 360°"
                              className="px-2.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-800 rounded-lg text-[11px] font-bold inline-flex items-center space-x-1 cursor-pointer"
                            >
                              <Eye className="w-3.5 h-3.5" />
                              <span>Detail</span>
                            </button>
                            <button
                              type="button"
                              onClick={() => handleRequestImpersonate(tenant)}
                              title="Masuk ke Aplikasi Toko (Mode Bantuan)"
                              className="px-2.5 py-1.5 bg-teal-50 hover:bg-teal-100 text-teal-800 border border-teal-200 rounded-lg text-[11px] font-bold inline-flex items-center space-x-1 cursor-pointer"
                            >
                              <LogIn className="w-3.5 h-3.5" />
                              <span>Masuk</span>
                            </button>
                            <button
                              type="button"
                              onClick={() => handleOpenResetModal(tenant)}
                              title="Reset Kata Sandi Pemilik"
                              className="p-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg cursor-pointer"
                            >
                              <KeyRound className="w-3.5 h-3.5" />
                            </button>
                            <button
                              type="button"
                              disabled={togglingId === tenant.id}
                              onClick={() => handleToggleSuspend(tenant.id)}
                              title={tenant.status === 'suspended' ? 'Aktifkan Tenant' : 'Tangguhkan Tenant'}
                              className={`p-1.5 rounded-lg cursor-pointer disabled:opacity-50 ${
                                tenant.status === 'suspended'
                                  ? 'bg-emerald-50 hover:bg-emerald-100 text-emerald-700'
                                  : 'bg-rose-50 hover:bg-rose-100 text-rose-700'
                              }`}
                            >
                              <Ban className="w-3.5 h-3.5" />
                            </button>
                          </div>
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          </div>
        </>
      )}

      {/* Modal Reset Password Pemilik */}
      {resetModalTenant && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-3 sm:p-4 pb-[max(0.75rem,env(safe-area-inset-bottom,0px))]">
          <div className="bg-white rounded-2xl shadow-2xl w-full max-w-md max-h-[90dvh] flex flex-col overflow-hidden border border-slate-200">
            <div className="px-4 py-3 border-b border-slate-100 flex items-center justify-between shrink-0">
              <h3 className="font-bold text-sm text-slate-800">Reset Kata Sandi Pemilik Toko</h3>
              <button
                type="button"
                onClick={() => setResetModalTenant(null)}
                aria-label="Tutup Modal"
                className="w-11 h-11 min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-slate-400 hover:text-slate-600 hover:bg-slate-100 cursor-pointer"
              >
                <X className="w-4 h-4" />
              </button>
            </div>
            <div className="p-4 sm:p-5 space-y-4 text-xs overflow-y-auto flex-1 min-h-0">
              <div className="p-3 bg-slate-50 rounded-xl border border-slate-200">
                <p className="font-bold text-slate-800">{resetModalTenant.name}</p>
                <p className="text-slate-500 mt-0.5">
                  Pemilik: {resetModalTenant.owner_name} ({resetModalTenant.owner_email})
                </p>
              </div>

              {resetFeedback && (
                <div
                  role="alert"
                  className={`p-3 rounded-xl border font-semibold flex items-start space-x-2 ${
                    resetFeedback.type === 'ok'
                      ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
                      : 'bg-rose-50 border-rose-200 text-rose-700'
                  }`}
                >
                  {resetFeedback.type === 'ok' ? (
                    <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0 mt-0.5" />
                  ) : (
                    <AlertCircle className="w-4 h-4 text-rose-600 shrink-0 mt-0.5" />
                  )}
                  <span>{resetFeedback.text}</span>
                </div>
              )}

              {!generatedPassword ? (
                <p className="text-slate-600">
                  Klik tombol di bawah untuk langsung mengatur ulang kata sandi pemilik toko di database dengan kata sandi acak sementara yang aman.
                </p>
              ) : (
                <div className="p-3.5 bg-emerald-50 border border-emerald-200 rounded-xl space-y-2">
                  <p className="font-bold text-emerald-800">Kata Sandi Baru (Sudah Tersimpan di Database):</p>
                  <div className="flex items-center justify-between bg-white px-3 py-2 rounded-lg border border-emerald-200 font-mono text-sm font-black text-slate-900">
                    <span>{generatedPassword}</span>
                    <button
                      type="button"
                      onClick={handleCopyPassword}
                      className="text-teal-700 hover:text-teal-900 inline-flex items-center space-x-1 text-xs font-bold cursor-pointer"
                    >
                      {isCopied ? <Check className="w-4 h-4" /> : <Copy className="w-4 h-4" />}
                      <span>{isCopied ? 'Tersalin' : 'Salin'}</span>
                    </button>
                  </div>
                </div>
              )}

              <div className="flex justify-end space-x-2 pt-2">
                <button
                  type="button"
                  onClick={() => setResetModalTenant(null)}
                  className="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl font-bold cursor-pointer"
                >
                  Tutup
                </button>
                {!generatedPassword && (
                  <button
                    type="button"
                    disabled={resetting}
                    onClick={handleExecuteResetPassword}
                    className="px-4 py-2 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl font-bold cursor-pointer disabled:opacity-50"
                  >
                    {resetting ? 'Mereset...' : 'Reset Kata Sandi Sekarang'}
                  </button>
                )}
              </div>
            </div>
          </div>
        </div>
      )}

      {/* Modal Peringatan & Konfirmasi Masuk Mode Bantuan */}
      {impersonateConfirmTenant && (
        <div
          onClick={() => !enteringSupport && setImpersonateConfirmTenant(null)}
          className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-3 sm:p-4 pb-[max(0.75rem,env(safe-area-inset-bottom,0px))] animate-fade-in"
        >
          <div
            onClick={(e) => e.stopPropagation()}
            className="bg-white rounded-2xl shadow-2xl w-full max-w-md max-h-[90dvh] flex flex-col overflow-hidden border border-slate-200"
          >
            <div className="px-4 py-3 border-b border-slate-100 flex items-center justify-between bg-amber-50/70 shrink-0">
              <div className="flex items-center space-x-2 min-w-0">
                <div className="w-8 h-8 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center shrink-0">
                  <ShieldAlert className="w-4 h-4" />
                </div>
                <h3 className="font-bold text-sm text-slate-900 truncate">Konfirmasi Akses Mode Bantuan</h3>
              </div>
              <button
                type="button"
                disabled={enteringSupport}
                onClick={() => setImpersonateConfirmTenant(null)}
                aria-label="Tutup Konfirmasi"
                className="w-11 h-11 min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-slate-400 hover:text-slate-600 hover:bg-amber-100/50 cursor-pointer disabled:opacity-40 shrink-0"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            <div className="p-4 sm:p-5 space-y-4 text-xs overflow-y-auto flex-1 min-h-0">
              <div className="p-3 bg-slate-50 rounded-xl border border-slate-200">
                <p className="font-bold text-slate-900 text-sm">{impersonateConfirmTenant.name}</p>
                <p className="text-slate-500 mt-0.5">
                  Kode: <span className="font-mono font-bold text-teal-800">{impersonateConfirmTenant.business_code}</span>
                  {' · '}Pemilik: <strong>{impersonateConfirmTenant.owner_name}</strong>
                </p>
              </div>

              <div className="p-3.5 bg-amber-50 border border-amber-200 rounded-xl space-y-1.5 text-amber-950">
                <p className="font-black text-amber-900 flex items-center space-x-1.5">
                  <ShieldAlert className="w-4 h-4 text-amber-600 shrink-0" />
                  <span>Peringatan Privasi &amp; Transparansi Audit</span>
                </p>
                <p className="leading-relaxed text-amber-900">
                  Anda akan masuk ke halaman aplikasi toko <strong>{impersonateConfirmTenant.name}</strong> dengan{' '}
                  <strong>Mode Bantuan</strong>. Demi keamanan dan transparansi,{' '}
                  <strong>
                    seluruh sesi kunjungan serta aktivitas Anda selama berada di toko ini akan tercatat secara permanen dan dapat diketahui oleh Pemilik Tenant
                  </strong>{' '}
                  pada menu Audit &amp; Aktivitas.
                </p>
              </div>

              <div>
                <label className="block font-bold text-slate-700 mb-1">
                  Catatan / Keperluan Pendampingan (Opsional)
                </label>
                <input
                  type="text"
                  value={supportReason}
                  onChange={(e) => setSupportReason(e.target.value)}
                  placeholder="Contoh: Pendampingan printer / stok"
                  className="w-full min-h-[44px] px-3 py-2 border border-slate-200 rounded-xl focus:border-[#0D9488] outline-none"
                />
              </div>

              <div className="flex justify-end space-x-2 pt-2 border-t border-slate-100">
                <button
                  type="button"
                  disabled={enteringSupport}
                  onClick={() => setImpersonateConfirmTenant(null)}
                  className="min-h-[44px] px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl font-bold cursor-pointer disabled:opacity-50"
                >
                  Batal
                </button>
                <button
                  type="button"
                  disabled={enteringSupport}
                  onClick={handleConfirmImpersonate}
                  className="min-h-[44px] px-4 py-2 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl font-bold inline-flex items-center space-x-1.5 cursor-pointer disabled:opacity-50"
                >
                  <LogIn className="w-3.5 h-3.5" />
                  <span>{enteringSupport ? 'Membuka Mode Bantuan...' : 'Ya, Masuk Mode Bantuan'}</span>
                </button>
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
