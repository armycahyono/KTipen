import React, { useCallback, useEffect, useState } from 'react';
import {
  Users,
  Activity,
  Search,
  Eye,
  X,
  ShieldAlert,
  KeyRound,
  LogOut,
  Building2,
  Clock,
  CheckCircle2,
  Ban,
  Laptop,
  RefreshCw,
} from 'lucide-react';
import { apiClient } from '../../services/api/apiClient';

interface TenantRef {
  id: number;
  name: string;
  slug: string;
  membership_status?: string;
  tenant_status?: string;
  branches?: string[];
}

interface TenantUserRow {
  id: number;
  name: string;
  email: string;
  phone?: string | null;
  role: string;
  status: 'active' | 'inactive' | 'suspended' | string;
  last_login_at?: string | null;
  created_at?: string | null;
  active_sessions_count: number;
  tenants: TenantRef[];
}

interface UserDetailPayload {
  user: TenantUserRow;
  tenants: TenantRef[];
  sessions: Array<{
    id: number;
    name: string;
    last_used_at?: string | null;
    created_at?: string | null;
  }>;
  activities: Array<{
    id: number;
    action: string;
    module?: string | null;
    description?: string | null;
    ip_address?: string | null;
    created_at?: string | null;
    tenant_name?: string | null;
  }>;
}

interface UserActivityPayload {
  summary: {
    total_users: number;
    active_users: number;
    inactive_30d_users: number;
    blocked_users: number;
    active_sessions_total: number;
  };
  users_per_tenant: Array<{
    tenant_id: number;
    tenant_name: string;
    slug: string;
    tenant_status: string;
    total_users: number;
    active_users: number;
  }>;
  recent_logins: Array<{
    id: number;
    name: string;
    email: string;
    role: string;
    status: string;
    last_login_at?: string | null;
  }>;
  inactive_users: Array<{
    id: number;
    name: string;
    email: string;
    role: string;
    status: string;
    last_login_at?: string | null;
    created_at?: string | null;
  }>;
  recent_activities: Array<{
    id: number;
    action: string;
    module?: string | null;
    description?: string | null;
    ip_address?: string | null;
    created_at?: string | null;
    user_name?: string | null;
    user_email?: string | null;
    tenant_name?: string | null;
  }>;
}

const ROLE_LABELS: Record<string, string> = {
  owner: 'Owner',
  admin: 'Admin Toko',
  manager: 'Manager',
  supervisor: 'Supervisor',
  cashier: 'Kasir',
};

const formatDateTime = (val?: string | null): string => {
  if (!val) return 'Belum pernah';
  const d = new Date(val);
  if (Number.isNaN(d.getTime())) return val;
  return d.toLocaleString('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
};

const formatDateOnly = (val?: string | null): string => {
  if (!val) return '-';
  const d = new Date(val);
  if (Number.isNaN(d.getTime())) return val;
  return d.toLocaleDateString('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
  });
};

const statusBadge = (status: string) => {
  if (status === 'active') {
    return (
      <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
        <CheckCircle2 className="w-3 h-3" /> Aktif
      </span>
    );
  }
  if (status === 'suspended') {
    return (
      <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
        <Ban className="w-3 h-3" /> Terblokir
      </span>
    );
  }
  return (
    <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-600 border border-slate-200">
      Nonaktif
    </span>
  );
};

export const PlatformUsersScreen: React.FC = () => {
  const [subTab, setSubTab] = useState<'list' | 'activity'>('list');

  // List state
  const [loading, setLoading] = useState(true);
  const [items, setItems] = useState<TenantUserRow[]>([]);
  const [tenants, setTenants] = useState<Array<{ id: number; name: string }>>([]);
  const [summary, setSummary] = useState({ total: 0, active: 0, inactive: 0, blocked: 0, inactive_30d: 0 });
  const [search, setSearch] = useState('');
  const [statusFilter, setStatusFilter] = useState('all');
  const [tenantFilter, setTenantFilter] = useState('');
  const [roleFilter, setRoleFilter] = useState('all');

  // Activity state
  const [activityLoading, setActivityLoading] = useState(false);
  const [activityData, setActivityData] = useState<UserActivityPayload | null>(null);

  // Detail modal state
  const [detailOpen, setDetailOpen] = useState(false);
  const [detailLoading, setDetailLoading] = useState(false);
  const [detail, setDetail] = useState<UserDetailPayload | null>(null);
  const [actionBusy, setActionBusy] = useState(false);
  const [toastMsg, setToastMsg] = useState<string | null>(null);

  // Security action forms inside detail modal
  const [newStatus, setNewStatus] = useState<'active' | 'inactive' | 'suspended'>('suspended');
  const [statusReason, setStatusReason] = useState('');
  const [resetPwd, setResetPwd] = useState('');
  const [resetPwdConfirm, setResetPwdConfirm] = useState('');
  const [resetReason, setResetReason] = useState('');
  const [resetFeedback, setResetFeedback] = useState<{ type: 'ok' | 'err'; text: string } | null>(null);

  const showToast = (msg: string) => {
    setToastMsg(msg);
    setTimeout(() => setToastMsg(null), 4000);
  };

  const fetchUsers = useCallback(async () => {
    setLoading(true);
    try {
      const params: Record<string, string> = {};
      if (search.trim()) params.search = search.trim();
      if (statusFilter !== 'all') params.status = statusFilter;
      if (tenantFilter) params.tenant_id = tenantFilter;
      if (roleFilter !== 'all') params.role = roleFilter;

      const res: any = await apiClient.get('/platform/users', { params });
      const data = res?.data?.data ?? res?.data ?? {};
      setItems(data.items ?? []);
      setTenants(data.tenants ?? []);
      if (data.summary) setSummary(data.summary);
    } catch (err: any) {
      showToast(err?.response?.data?.detail || 'Gagal memuat daftar pengguna toko.');
    } finally {
      setLoading(false);
    }
  }, [search, statusFilter, tenantFilter, roleFilter]);

  const fetchActivity = useCallback(async () => {
    setActivityLoading(true);
    try {
      const res: any = await apiClient.get('/platform/user-activity');
      setActivityData(res?.data?.data ?? res?.data ?? null);
    } catch (err: any) {
      showToast(err?.response?.data?.detail || 'Gagal memuat aktivitas pengguna.');
    } finally {
      setActivityLoading(false);
    }
  }, []);

  useEffect(() => {
    if (subTab === 'list') {
      fetchUsers();
    } else {
      fetchActivity();
    }
  }, [subTab, fetchUsers, fetchActivity]);

  const openDetail = async (userId: number, keepResetFeedback = false) => {
    setDetailOpen(true);
    setDetailLoading(true);
    setStatusReason('');
    setResetPwd('');
    setResetPwdConfirm('');
    setResetReason('');
    if (!keepResetFeedback) {
      setResetFeedback(null);
    }
    try {
      const res: any = await apiClient.get(`/platform/users/${userId}`);
      const data: UserDetailPayload = res?.data?.data ?? res?.data;
      setDetail(data);
      setNewStatus(data.user.status === 'active' ? 'suspended' : 'active');
    } catch (err: any) {
      showToast(err?.response?.data?.detail || 'Gagal memuat detail pengguna.');
      setDetailOpen(false);
    } finally {
      setDetailLoading(false);
    }
  };

  const handleUpdateStatus = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!detail) return;
    if (!statusReason.trim()) {
      alert('Alasan perubahan status wajib diisi.');
      return;
    }
    setActionBusy(true);
    try {
      await apiClient.post(`/platform/users/${detail.user.id}/status`, {
        status: newStatus,
        reason: statusReason.trim(),
      });
      showToast('Status akun pengguna berhasil diperbarui.');
      await openDetail(detail.user.id);
      fetchUsers();
    } catch (err: any) {
      alert(err?.response?.data?.detail || err?.response?.data?.message || 'Gagal memperbarui status.');
    } finally {
      setActionBusy(false);
    }
  };

  const handleRevokeSessions = async (tokenId?: number) => {
    if (!detail) return;
    setActionBusy(true);
    try {
      await apiClient.post(`/platform/users/${detail.user.id}/revoke-sessions`, tokenId ? { token_id: tokenId } : {});
      showToast(tokenId ? 'Sesi perangkat berhasil dicabut.' : 'Seluruh sesi perangkat pengguna berhasil dicabut.');
      await openDetail(detail.user.id);
      fetchUsers();
    } catch (err: any) {
      alert(err?.response?.data?.detail || 'Gagal mencabut sesi perangkat.');
    } finally {
      setActionBusy(false);
    }
  };

  const handleResetPassword = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!detail) return;
    setResetFeedback(null);
    if (resetPwd.length < 6) {
      setResetFeedback({ type: 'err', text: 'Kata sandi baru minimal 6 karakter.' });
      return;
    }
    if (resetPwd !== resetPwdConfirm) {
      setResetFeedback({ type: 'err', text: 'Konfirmasi kata sandi tidak cocok.' });
      return;
    }
    setActionBusy(true);
    try {
      await apiClient.post(`/platform/users/${detail.user.id}/reset-password`, {
        password: resetPwd,
        password_confirmation: resetPwdConfirm,
        reason: resetReason.trim() || undefined,
      });
      const okMsg = 'Kata sandi pengguna berhasil direset & sesi lama dicabut.';
      setResetFeedback({ type: 'ok', text: okMsg });
      showToast(okMsg);
      setResetPwd('');
      setResetPwdConfirm('');
      setResetReason('');
      await openDetail(detail.user.id, true);
    } catch (err: any) {
      const errMsg =
        err?.data?.detail ||
        err?.data?.message ||
        err?.message ||
        err?.response?.data?.detail ||
        err?.response?.data?.message ||
        'Gagal mereset kata sandi.';
      setResetFeedback({ type: 'err', text: errMsg });
      showToast(errMsg);
    } finally {
      setActionBusy(false);
    }
  };

  return (
    <div className="space-y-6">
      {toastMsg && (
        <div className="fixed bottom-5 right-5 z-[70] bg-[#115E59] text-white text-xs font-bold px-4 py-3 rounded-xl shadow-lg">
          {toastMsg}
        </div>
      )}

      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div className="min-w-0">
          <h1 className="text-lg sm:text-xl font-black text-slate-900 tracking-tight">Pengguna Toko (Ekosistem)</h1>
          <p className="text-xs text-slate-500 mt-0.5 sm:mt-1">
            Pengawasan seluruh pemilik toko &amp; karyawan lintas tenant SalamPOS (terpisah dari Tim Platform).
          </p>
        </div>
        <div className="inline-flex bg-slate-100 p-1 rounded-xl border border-slate-200 self-start shrink-0">
          <button
            type="button"
            onClick={() => setSubTab('list')}
            className={`min-h-[44px] inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg text-xs font-bold transition-all cursor-pointer ${
              subTab === 'list' ? 'bg-[#0D9488] text-white shadow-xs' : 'text-slate-600 hover:text-slate-900'
            }`}
          >
            <Users className="w-3.5 h-3.5" />
            <span>Daftar Pengguna</span>
          </button>
          <button
            type="button"
            onClick={() => setSubTab('activity')}
            className={`min-h-[44px] inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg text-xs font-bold transition-all cursor-pointer ${
              subTab === 'activity' ? 'bg-[#0D9488] text-white shadow-xs' : 'text-slate-600 hover:text-slate-900'
            }`}
          >
            <Activity className="w-3.5 h-3.5" />
            <span>User Activity</span>
          </button>
        </div>
      </div>

      {subTab === 'list' && (
        <>
          {/* Summary Cards */}
          <div className="grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-4">
            <div className="bg-white rounded-2xl border border-slate-200 p-3.5 sm:p-4 min-w-0">
              <p className="text-[11px] font-bold uppercase tracking-wider text-slate-500 truncate">Total Pengguna</p>
              <p className="text-lg sm:text-2xl font-black text-slate-900 mt-1 tabular-nums">{summary.total.toLocaleString('id-ID')}</p>
            </div>
            <div className="bg-white rounded-2xl border border-slate-200 p-3.5 sm:p-4 min-w-0">
              <p className="text-[11px] font-bold uppercase tracking-wider text-emerald-600 truncate">Aktif</p>
              <p className="text-lg sm:text-2xl font-black text-emerald-700 mt-1 tabular-nums">{summary.active.toLocaleString('id-ID')}</p>
            </div>
            <div className="bg-white rounded-2xl border border-slate-200 p-3.5 sm:p-4 min-w-0">
              <p className="text-[11px] font-bold uppercase tracking-wider text-rose-600 truncate">Nonaktif / Blokir</p>
              <p className="text-lg sm:text-2xl font-black text-rose-700 mt-1 tabular-nums">
                {(summary.inactive + summary.blocked).toLocaleString('id-ID')}
              </p>
            </div>
            <div className="bg-white rounded-2xl border border-slate-200 p-3.5 sm:p-4 min-w-0">
              <p className="text-[11px] font-bold uppercase tracking-wider text-amber-600 truncate">Pasif &gt;30 Hari</p>
              <p className="text-lg sm:text-2xl font-black text-amber-700 mt-1 tabular-nums">
                {summary.inactive_30d.toLocaleString('id-ID')}
              </p>
            </div>
          </div>

          {/* Filters */}
          <div className="bg-white rounded-2xl border border-slate-200 p-3 sm:p-4 space-y-3">
            <div className="flex flex-wrap items-center gap-1.5 sm:gap-2">
              {[
                { id: 'all', label: 'Semua' },
                { id: 'active', label: 'Pengguna Aktif' },
                { id: 'non_active', label: 'Nonaktif / Terblokir' },
              ].map((pill) => (
                <button
                  key={pill.id}
                  type="button"
                  onClick={() => setStatusFilter(pill.id)}
                  className={`min-h-[40px] px-3 py-1.5 rounded-lg text-xs font-bold transition-colors cursor-pointer ${
                    statusFilter === pill.id
                      ? 'bg-[#CCFBF1] text-[#115E59] border border-[#0D9488]/30'
                      : 'bg-slate-50 text-slate-600 hover:bg-slate-100 border border-slate-200'
                  }`}
                >
                  {pill.label}
                </button>
              ))}
              <button
                type="button"
                onClick={fetchUsers}
                className="ml-auto min-h-[44px] inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold text-slate-600 hover:text-[#0F766E] bg-slate-50 border border-slate-200 cursor-pointer"
              >
                <RefreshCw className="w-3.5 h-3.5" /> Muat Ulang
              </button>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-4 gap-2.5 sm:gap-3 text-xs">
              <div className="relative md:col-span-2">
                <Search className="w-4 h-4 text-slate-400 absolute left-3 top-3.5 pointer-events-none" />
                <input
                  type="text"
                  value={search}
                  onChange={(e) => setSearch(e.target.value)}
                  placeholder="Cari nama, email, atau toko..."
                  className="w-full min-h-[44px] pl-9 pr-3 py-2 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-[#0D9488]"
                />
              </div>
              <select
                value={tenantFilter}
                onChange={(e) => setTenantFilter(e.target.value)}
                className="min-h-[44px] px-3 py-2 border border-slate-300 rounded-xl bg-white font-semibold outline-none focus:ring-2 focus:ring-[#0D9488]"
              >
                <option value="">Semua Tenant</option>
                {tenants.map((t) => (
                  <option key={t.id} value={t.id}>
                    {t.name}
                  </option>
                ))}
              </select>
              <select
                value={roleFilter}
                onChange={(e) => setRoleFilter(e.target.value)}
                className="min-h-[44px] px-3 py-2 border border-slate-300 rounded-xl bg-white font-semibold outline-none focus:ring-2 focus:ring-[#0D9488]"
              >
                <option value="all">Semua Role</option>
                <option value="owner">Owner</option>
                <option value="admin">Admin Toko</option>
                <option value="supervisor">Supervisor</option>
                <option value="cashier">Kasir</option>
              </select>
            </div>
          </div>

          {/* Mobile Compact List & Desktop Table */}
          <div className="bg-white rounded-2xl border border-slate-200 overflow-hidden">
            <div className="md:hidden divide-y divide-slate-100">
              {loading ? (
                <div className="py-10 text-center text-xs text-slate-400 font-semibold">
                  Memuat daftar pengguna ekosistem...
                </div>
              ) : items.length === 0 ? (
                <div className="py-10 text-center text-xs text-slate-400 font-semibold">
                  Tidak ada pengguna yang cocok dengan filter.
                </div>
              ) : (
                items.map((u) => (
                  <div key={u.id} className="p-3.5 space-y-2">
                    <div className="flex items-start justify-between gap-2">
                      <div className="min-w-0 flex-1">
                        <p className="text-[13px] font-bold text-slate-900 truncate">{u.name}</p>
                        <p className="text-[11px] text-slate-500 truncate">{u.email}</p>
                      </div>
                      <div className="flex items-center gap-1.5 shrink-0">
                        <span className="px-2 py-0.5 rounded-md bg-teal-50 text-[#0F766E] font-bold text-[10px] uppercase">
                          {ROLE_LABELS[u.role] || u.role}
                        </span>
                        {statusBadge(u.status)}
                      </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-1 text-[11px]">
                      {u.tenants.length === 0 ? (
                        <span className="text-slate-400 italic">Belum terhubung tenant</span>
                      ) : (
                        u.tenants.map((t) => (
                          <span
                            key={t.id}
                            className="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 font-semibold"
                          >
                            {t.name}
                          </span>
                        ))
                      )}
                    </div>

                    <div className="flex items-center justify-between gap-2 pt-1">
                      <span className="text-[10px] text-slate-500 tabular-nums truncate">
                        Login: {formatDateTime(u.last_login_at)}
                        {u.active_sessions_count > 0 ? ` · ${u.active_sessions_count} sesi` : ''}
                      </span>
                      <button
                        type="button"
                        onClick={() => openDetail(u.id)}
                        className="min-h-[44px] inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-[#CCFBF1] text-slate-700 hover:text-[#115E59] font-bold text-xs cursor-pointer shrink-0"
                      >
                        <Eye className="w-3.5 h-3.5" />
                        <span>Detail</span>
                      </button>
                    </div>
                  </div>
                ))
              )}
            </div>

            <div className="hidden md:block overflow-x-auto">
              <table className="w-full text-left text-xs">
                <thead className="bg-slate-50 border-b border-slate-200 text-slate-600 font-bold uppercase text-[10px]">
                  <tr>
                    <th className="py-3 px-4">Nama</th>
                    <th className="py-3 px-4">Email</th>
                    <th className="py-3 px-4">Tenant</th>
                    <th className="py-3 px-4">Role</th>
                    <th className="py-3 px-4 text-center">Status</th>
                    <th className="py-3 px-4">Terakhir Login</th>
                    <th className="py-3 px-4">Terdaftar</th>
                    <th className="py-3 px-4 text-center">Aksi</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {loading ? (
                    <tr>
                      <td colSpan={8} className="py-10 text-center text-slate-400 font-semibold">
                        Memuat daftar pengguna ekosistem...
                      </td>
                    </tr>
                  ) : items.length === 0 ? (
                    <tr>
                      <td colSpan={8} className="py-10 text-center text-slate-400 font-semibold">
                        Tidak ada pengguna yang cocok dengan filter.
                      </td>
                    </tr>
                  ) : (
                    items.map((u) => (
                      <tr key={u.id} className="hover:bg-slate-50/70">
                        <td className="py-3 px-4">
                          <div className="font-bold text-slate-900">{u.name}</div>
                          {u.active_sessions_count > 0 && (
                            <div className="text-[10px] text-teal-700 font-semibold tabular-nums">
                              {u.active_sessions_count} sesi aktif
                            </div>
                          )}
                        </td>
                        <td className="py-3 px-4 text-slate-600">{u.email}</td>
                        <td className="py-3 px-4">
                          {u.tenants.length === 0 ? (
                            <span className="text-slate-400 italic">Belum terhubung</span>
                          ) : (
                            <div className="flex flex-wrap gap-1">
                              {u.tenants.map((t) => (
                                <span
                                  key={t.id}
                                  className="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 font-semibold text-[11px]"
                                >
                                  {t.name}
                                </span>
                              ))}
                            </div>
                          )}
                        </td>
                        <td className="py-3 px-4">
                          <span className="px-2 py-0.5 rounded-md bg-teal-50 text-[#0F766E] font-bold text-[10px] uppercase">
                            {ROLE_LABELS[u.role] || u.role}
                          </span>
                        </td>
                        <td className="py-3 px-4 text-center">{statusBadge(u.status)}</td>
                        <td className="py-3 px-4 text-slate-600 tabular-nums">{formatDateTime(u.last_login_at)}</td>
                        <td className="py-3 px-4 text-slate-500 tabular-nums">{formatDateOnly(u.created_at)}</td>
                        <td className="py-3 px-4 text-center">
                          <button
                            type="button"
                            onClick={() => openDetail(u.id)}
                            className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-[#CCFBF1] text-slate-700 hover:text-[#115E59] font-bold text-[11px] cursor-pointer"
                          >
                            <Eye className="w-3.5 h-3.5" />
                            <span>Detail</span>
                          </button>
                        </td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          </div>
        </>
      )}

      {subTab === 'activity' && (
        <div className="space-y-5">
          {activityLoading || !activityData ? (
            <div className="bg-white rounded-2xl border border-slate-200 p-10 text-center text-xs text-slate-400 font-semibold">
              Memuat analitik aktivitas pengguna...
            </div>
          ) : (
            <>
              <div className="grid grid-cols-2 lg:grid-cols-5 gap-4">
                <div className="bg-white rounded-2xl border border-slate-200 p-4">
                  <p className="text-[11px] font-bold uppercase text-slate-500">Total Pengguna</p>
                  <p className="text-2xl font-black text-slate-900 mt-1 tabular-nums">
                    {activityData.summary.total_users.toLocaleString('id-ID')}
                  </p>
                </div>
                <div className="bg-white rounded-2xl border border-slate-200 p-4">
                  <p className="text-[11px] font-bold uppercase text-emerald-600">Aktif</p>
                  <p className="text-2xl font-black text-emerald-700 mt-1 tabular-nums">
                    {activityData.summary.active_users.toLocaleString('id-ID')}
                  </p>
                </div>
                <div className="bg-white rounded-2xl border border-slate-200 p-4">
                  <p className="text-[11px] font-bold uppercase text-teal-600">Sesi Perangkat Aktif</p>
                  <p className="text-2xl font-black text-[#0F766E] mt-1 tabular-nums">
                    {activityData.summary.active_sessions_total.toLocaleString('id-ID')}
                  </p>
                </div>
                <div className="bg-white rounded-2xl border border-slate-200 p-4">
                  <p className="text-[11px] font-bold uppercase text-amber-600">Tidak Aktif &gt;30 Hari</p>
                  <p className="text-2xl font-black text-amber-700 mt-1 tabular-nums">
                    {activityData.summary.inactive_30d_users.toLocaleString('id-ID')}
                  </p>
                </div>
                <div className="bg-white rounded-2xl border border-slate-200 p-4">
                  <p className="text-[11px] font-bold uppercase text-rose-600">Nonaktif / Terblokir</p>
                  <p className="text-2xl font-black text-rose-700 mt-1 tabular-nums">
                    {activityData.summary.blocked_users.toLocaleString('id-ID')}
                  </p>
                </div>
              </div>

              <div className="grid grid-cols-1 lg:grid-cols-2 gap-5">
                {/* Jumlah Pengguna per Tenant */}
                <div className="bg-white rounded-2xl border border-slate-200 p-5">
                  <h3 className="text-sm font-black text-slate-900 flex items-center gap-2 mb-3">
                    <Building2 className="w-4 h-4 text-[#0D9488]" />
                    <span>Jumlah Pengguna per Tenant</span>
                  </h3>
                  <div className="space-y-2 max-h-72 overflow-y-auto">
                    {activityData.users_per_tenant.map((row) => (
                      <div
                        key={row.tenant_id}
                        className="flex items-center justify-between px-3 py-2 rounded-xl bg-slate-50 border border-slate-100 text-xs"
                      >
                        <div>
                          <div className="font-bold text-slate-800">{row.tenant_name}</div>
                          <div className="text-[10px] text-slate-400">{row.slug}</div>
                        </div>
                        <div className="text-right tabular-nums">
                          <span className="font-black text-slate-900">{row.total_users.toLocaleString('id-ID')}</span>
                          <span className="text-slate-400 text-[11px]"> ({row.active_users.toLocaleString('id-ID')} aktif)</span>
                        </div>
                      </div>
                    ))}
                  </div>
                </div>

                {/* Login Terakhir */}
                <div className="bg-white rounded-2xl border border-slate-200 p-5">
                  <h3 className="text-sm font-black text-slate-900 flex items-center gap-2 mb-3">
                    <Clock className="w-4 h-4 text-[#0D9488]" />
                    <span>Login Terakhir Pengguna</span>
                  </h3>
                  <div className="space-y-2 max-h-72 overflow-y-auto">
                    {activityData.recent_logins.length === 0 ? (
                      <p className="text-xs text-slate-400">Belum ada catatan login.</p>
                    ) : (
                      activityData.recent_logins.map((u) => (
                        <div
                          key={u.id}
                          onClick={() => openDetail(u.id)}
                          className="flex items-center justify-between px-3 py-2 rounded-xl bg-slate-50 hover:bg-teal-50/50 border border-slate-100 text-xs cursor-pointer"
                        >
                          <div>
                            <div className="font-bold text-slate-800">{u.name}</div>
                            <div className="text-[11px] text-slate-500">{u.email}</div>
                          </div>
                          <div className="text-right">
                            <div className="text-[11px] font-semibold text-slate-700 tabular-nums">
                              {formatDateTime(u.last_login_at)}
                            </div>
                            <div className="text-[10px] uppercase font-bold text-[#0F766E]">
                              {ROLE_LABELS[u.role] || u.role}
                            </div>
                          </div>
                        </div>
                      ))
                    )}
                  </div>
                </div>
              </div>

              {/* Aktivitas Penting Terbaru */}
              <div className="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5">
                <h3 className="text-sm font-black text-slate-900 mb-3">Aktivitas Penting Pengguna Terbaru</h3>
                <div className="md:hidden divide-y divide-slate-100">
                  {activityData.recent_activities.map((act) => (
                    <div key={act.id} className="py-2.5 space-y-1 text-xs">
                      <div className="flex items-center justify-between gap-2">
                        <span className="font-semibold text-slate-800 truncate">{act.user_name || '-'}</span>
                        <span className="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-mono text-[10px] shrink-0">
                          {act.action}
                        </span>
                      </div>
                      <p className="text-[11px] text-slate-600">{act.description || '-'}</p>
                      <div className="flex items-center justify-between text-[10px] text-slate-400">
                        <span className="truncate">{act.tenant_name || 'Platform'}</span>
                        <span className="tabular-nums shrink-0">{formatDateTime(act.created_at)}</span>
                      </div>
                    </div>
                  ))}
                </div>
                <div className="hidden md:block overflow-x-auto">
                  <table className="w-full text-left text-xs">
                    <thead className="bg-slate-50 border-b border-slate-200 text-[10px] font-bold uppercase text-slate-500">
                      <tr>
                        <th className="py-2.5 px-3">Waktu</th>
                        <th className="py-2.5 px-3">Pengguna</th>
                        <th className="py-2.5 px-3">Tenant</th>
                        <th className="py-2.5 px-3">Aksi</th>
                        <th className="py-2.5 px-3">Keterangan</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                      {activityData.recent_activities.map((act) => (
                        <tr key={act.id}>
                          <td className="py-2.5 px-3 text-slate-500 tabular-nums whitespace-nowrap">
                            {formatDateTime(act.created_at)}
                          </td>
                          <td className="py-2.5 px-3 font-semibold text-slate-800">{act.user_name || '-'}</td>
                          <td className="py-2.5 px-3 text-slate-600">{act.tenant_name || 'Platform'}</td>
                          <td className="py-2.5 px-3">
                            <span className="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-mono text-[10px]">
                              {act.action}
                            </span>
                          </td>
                          <td className="py-2.5 px-3 text-slate-600">{act.description || '-'}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </div>
            </>
          )}
        </div>
      )}

      {/* Detail Pengguna Modal */}
      {detailOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-3 sm:p-4 pb-[max(0.75rem,env(safe-area-inset-bottom,0px))]">
          <div className="bg-white rounded-3xl shadow-2xl w-full max-w-3xl max-h-[90dvh] flex flex-col overflow-hidden border border-slate-200">
            <div className="px-4 sm:px-6 py-3 sm:py-4 border-b border-slate-100 flex items-center justify-between shrink-0">
              <div className="min-w-0">
                <h3 className="text-base font-black text-slate-900 truncate">Detail Pengguna Toko</h3>
                <p className="text-[11px] text-slate-500">
                  Pengawasan akun, sesi perangkat aktif, dan tindakan keamanan Console.
                </p>
              </div>
              <button
                type="button"
                onClick={() => setDetailOpen(false)}
                aria-label="Tutup Detail Pengguna"
                className="w-11 h-11 min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100 cursor-pointer shrink-0"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <div className="p-4 sm:p-6 overflow-y-auto flex-1 min-h-0 space-y-4 sm:space-y-5 text-xs">
              {detailLoading || !detail ? (
                <div className="py-10 text-center text-slate-400 font-semibold">Memuat detail pengguna...</div>
              ) : (
                <>
                  {/* Profil & Tenant */}
                  <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div className="p-4 rounded-2xl bg-slate-50 border border-slate-200 space-y-1.5">
                      <div className="flex items-center justify-between">
                        <span className="text-sm font-black text-slate-900">{detail.user.name}</span>
                        {statusBadge(detail.user.status)}
                      </div>
                      <p className="text-slate-600">{detail.user.email}</p>
                      <p className="text-slate-500 tabular-nums">No. HP: {detail.user.phone || '-'}</p>
                      <p className="text-slate-500">
                        Role: <strong className="text-[#0F766E]">{ROLE_LABELS[detail.user.role] || detail.user.role}</strong>
                      </p>
                      <p className="text-slate-500 tabular-nums">Terakhir Login: {formatDateTime(detail.user.last_login_at)}</p>
                    </div>

                    <div className="p-4 rounded-2xl bg-slate-50 border border-slate-200 space-y-2">
                      <p className="text-[11px] font-bold uppercase text-slate-500">Keanggotaan Tenant & Cabang</p>
                      {detail.tenants.length === 0 ? (
                        <p className="text-slate-400 italic">Belum terhubung ke tenant manapun.</p>
                      ) : (
                        detail.tenants.map((t) => (
                          <div key={t.id} className="p-2.5 rounded-xl bg-white border border-slate-200">
                            <div className="font-bold text-slate-800">{t.name}</div>
                            <div className="text-[11px] text-slate-500 mt-0.5">
                              Cabang: {(t.branches || ['Semua Cabang']).join(', ')}
                            </div>
                          </div>
                        ))
                      )}
                    </div>
                  </div>

                  {/* Sesi Perangkat Aktif */}
                  <div className="p-4 rounded-2xl border border-slate-200 space-y-3">
                    <div className="flex items-center justify-between">
                      <h4 className="font-black text-slate-900 flex items-center gap-1.5">
                        <Laptop className="w-4 h-4 text-[#0D9488]" />
                        <span>Sesi Perangkat Aktif ({detail.sessions.length})</span>
                      </h4>
                      {detail.sessions.length > 0 && (
                        <button
                          type="button"
                          disabled={actionBusy}
                          onClick={() => handleRevokeSessions()}
                          className="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 font-bold text-[11px] border border-rose-200 cursor-pointer"
                        >
                          <LogOut className="w-3.5 h-3.5" /> Cabut Semua Sesi
                        </button>
                      )}
                    </div>
                    {detail.sessions.length === 0 ? (
                      <p className="text-slate-400">Tidak ada perangkat yang sedang login.</p>
                    ) : (
                      <div className="space-y-1.5">
                        {detail.sessions.map((s) => (
                          <div
                            key={s.id}
                            className="flex items-center justify-between px-3 py-2 rounded-xl bg-slate-50 border border-slate-100"
                          >
                            <div>
                              <div className="font-bold text-slate-800">{s.name || 'Perangkat POS'}</div>
                              <div className="text-[10px] text-slate-500 tabular-nums">
                                Aktif terakhir: {formatDateTime(s.last_used_at || s.created_at)}
                              </div>
                            </div>
                            <button
                              type="button"
                              disabled={actionBusy}
                              onClick={() => handleRevokeSessions(s.id)}
                              className="px-2.5 py-1 rounded-lg bg-white hover:bg-rose-50 text-rose-700 border border-slate-200 font-bold text-[10px] cursor-pointer"
                            >
                              Cabut
                            </button>
                          </div>
                        ))}
                      </div>
                    )}
                  </div>

                  {/* Tindakan Keamanan: Ubah Status & Reset Password */}
                  <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <form onSubmit={handleUpdateStatus} className="p-4 rounded-2xl border border-slate-200 space-y-2.5">
                      <h4 className="font-black text-slate-900 flex items-center gap-1.5">
                        <ShieldAlert className="w-4 h-4 text-amber-600" />
                        <span>Ubah Status Akun</span>
                      </h4>
                      <select
                        value={newStatus}
                        onChange={(e) => setNewStatus(e.target.value as any)}
                        className="w-full min-h-[44px] px-3 py-2 border border-slate-300 rounded-xl bg-white font-bold"
                      >
                        <option value="active">Aktifkan Akun</option>
                        <option value="inactive">Nonaktifkan Akun</option>
                        <option value="suspended">Blokir Akun (Suspended)</option>
                      </select>
                      <input
                        type="text"
                        required
                        value={statusReason}
                        onChange={(e) => setStatusReason(e.target.value)}
                        placeholder="Alasan perubahan status (wajib dicatat di audit log)"
                        className="w-full min-h-[44px] px-3 py-2 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-[#0D9488]"
                      />
                      <button
                        type="submit"
                        disabled={actionBusy}
                        className="w-full min-h-[44px] py-2 rounded-xl bg-[#0D9488] hover:bg-[#0F766E] text-white font-bold cursor-pointer"
                      >
                        Simpan Status Akun
                      </button>
                    </form>

                    <form onSubmit={handleResetPassword} className="p-4 rounded-2xl border border-slate-200 space-y-2.5">
                      <h4 className="font-black text-slate-900 flex items-center gap-1.5">
                        <KeyRound className="w-4 h-4 text-[#0D9488]" />
                        <span>Reset Password Darurat</span>
                      </h4>
                      {resetFeedback && (
                        <div
                          role="alert"
                          className={`p-2.5 rounded-xl border text-[11px] font-semibold ${
                            resetFeedback.type === 'ok'
                              ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
                              : 'bg-rose-50 border-rose-200 text-rose-700'
                          }`}
                        >
                          {resetFeedback.text}
                        </div>
                      )}
                      <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <input
                          type="password"
                          required
                          minLength={6}
                          value={resetPwd}
                          onChange={(e) => setResetPwd(e.target.value)}
                          placeholder="Password baru"
                          className="w-full min-h-[44px] px-3 py-2 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-[#0D9488]"
                        />
                        <input
                          type="password"
                          required
                          minLength={6}
                          value={resetPwdConfirm}
                          onChange={(e) => setResetPwdConfirm(e.target.value)}
                          placeholder="Konfirmasi"
                          className="w-full min-h-[44px] px-3 py-2 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-[#0D9488]"
                        />
                      </div>
                      <input
                        type="text"
                        value={resetReason}
                        onChange={(e) => setResetReason(e.target.value)}
                        placeholder="Catatan / nomor tiket bantuan (opsional)"
                        className="w-full min-h-[44px] px-3 py-2 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-[#0D9488]"
                      />
                      <button
                        type="submit"
                        disabled={actionBusy}
                        className="w-full min-h-[44px] py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold cursor-pointer"
                      >
                        Reset Password & Cabut Sesi
                      </button>
                    </form>
                  </div>

                  {/* Riwayat Aktivitas */}
                  <div className="p-4 rounded-2xl border border-slate-200 space-y-2">
                    <h4 className="font-black text-slate-900">Riwayat Aktivitas Terbaru</h4>
                    {detail.activities.length === 0 ? (
                      <p className="text-slate-400">Belum ada riwayat aktivitas tercatat.</p>
                    ) : (
                      <div className="space-y-1.5 max-h-48 overflow-y-auto">
                        {detail.activities.map((a) => (
                          <div key={a.id} className="px-3 py-2 rounded-xl bg-slate-50 border border-slate-100">
                            <div className="flex items-center justify-between text-[10px] text-slate-500">
                              <span className="font-mono font-bold text-slate-700">{a.action}</span>
                              <span className="tabular-nums">{formatDateTime(a.created_at)}</span>
                            </div>
                            <p className="text-slate-700 mt-0.5">{a.description || '-'}</p>
                          </div>
                        ))}
                      </div>
                    )}
                  </div>
                </>
              )}
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
