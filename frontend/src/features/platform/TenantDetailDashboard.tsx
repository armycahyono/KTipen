import React, { useEffect, useState } from 'react';
import { type TenantItem } from '../../stores/usePlatformStore';
import { apiClient } from '../../services/api/apiClient';
import { FormattedNumberInput } from '../../components/common/FormattedNumberInput';
import {
  ArrowLeft,
  Building2,
  LogIn,
  KeyRound,
  Ban,
  RefreshCw,
  CheckCircle2,
  Sliders,
  Globe,
  History,
  Users,
  Receipt,
  TrendingUp,
  CreditCard,
  Activity,
  Trash2,
  X,
} from 'lucide-react';

interface Tenant360Payload {
  tenant: {
    id: number;
    name: string;
    slug: string;
    business_code: string | null;
    legal_name: string | null;
    tax_number: string | null;
    timezone: string | null;
    currency: string | null;
    email: string | null;
    phone: string | null;
    address: string | null;
    status: string;
    created_at: string | null;
    owner_name: string;
    owner_email: string;
    owner_phone: string;
    branches_count: number;
    users_count: number;
    products_count: number;
    sales_count: number;
    total_gmv: number;
    sales_30d: number;
    gmv_30d: number;
    last_sale_at: string | null;
    last_activity_at: string | null;
    last_activity_label: string | null;
    risk_status: 'healthy' | 'at_risk';
  };
  subscription: {
    subscription_plan_id: number;
    billing_cycle: 'monthly' | 'yearly';
    status: 'trial' | 'active' | 'past_due' | 'suspended';
    end_date: string | null;
    plan_name: string | null;
  } | null;
  entitlements?: {
    lifecycle_state: 'trial' | 'active' | 'grace_period' | 'suspended';
    grace_period_days: number;
    grace_until: string | null;
    days_remaining: number | null;
    quotas: {
      max_branches: number;
      used_branches: number;
      addon_extra_branches: number;
      max_cashiers: number;
      used_cashiers: number;
      addon_extra_cashiers: number;
      max_products: number;
      used_products: number;
      addon_extra_products: number;
      max_staff?: number;
      used_staff?: number;
      max_storage_gb?: number;
      used_storage_gb?: number;
      max_transactions?: number;
      used_transactions?: number;
    };
  };
  available_plans: Array<{
    id: number;
    code: string;
    name: string;
    price_monthly: number;
    price_yearly?: number;
    trial_days?: number;
    billing_tiers?: Array<{
      months: number;
      label: string;
      is_active?: boolean;
      normal_price: number;
      final_price: number;
      savings_amount: number;
      savings_percent: number;
    }>;
  }>;
  modules: Array<{ id: number; code: string; name: string; description: string; is_core: boolean; is_enabled: boolean }>;
  domains: Array<{ id: number; domain: string; domain_type: string; is_primary: boolean }>;
  branches: Array<{
    id: number;
    branch_code: string;
    name: string;
    branch_type: string;
    phone: string | null;
    address: string | null;
    is_main_branch: boolean;
    status: string;
  }>;
  staff: Array<{
    id: number;
    name: string;
    email: string;
    phone: string | null;
    role: string;
    membership_status: string;
    joined_at: string | null;
  }>;
  invoices: Array<{
    id: number;
    invoice_number: string;
    plan_name: string | null;
    duration_months: number;
    total_payable: number;
    payment_mode: string;
    status: string;
    due_date: string | null;
    paid_at: string | null;
  }>;
  recent_sales: Array<{
    id: number;
    invoice_number: string;
    sale_date: string;
    order_type: string;
    grand_total: number;
    payment_status: string;
    status: string;
    cashier_name: string | null;
    branch_name: string | null;
  }>;
  activity_logs: Array<{
    id: number;
    module: string;
    action: string;
    description: string;
    ip_address: string | null;
    created_at: string;
    actor_name: string | null;
    actor_role: string | null;
  }>;
  tickets: Array<{
    id: number;
    subject: string;
    description: string;
    priority: string;
    delivery_status: string;
    assigned_to_name: string | null;
    follow_up_note: string | null;
    created_at: string;
  }>;
}

interface TenantDetailDashboardProps {
  tenantId: number;
  onBack: () => void;
  onImpersonate: (tenant: TenantItem) => void;
  onOpenResetPassword: (tenant: TenantItem) => void;
  onToggleSuspend: (tenantId: number) => Promise<void>;
  onRefreshList: () => Promise<void>;
}

type DetailTab = 'identity' | 'history' | 'org' | 'invoices' | 'modules' | 'domains';

export const TenantDetailDashboard: React.FC<TenantDetailDashboardProps> = ({
  tenantId,
  onBack,
  onImpersonate,
  onOpenResetPassword,
  onToggleSuspend,
  onRefreshList,
}) => {
  const [data, setData] = useState<Tenant360Payload | null>(null);
  const [loading, setLoading] = useState(true);
  const [activeTab, setActiveTab] = useState<DetailTab>('identity');
  const [feedback, setFeedback] = useState<string | null>(null);

  // Edit-locked states
  const [isEditingSubscription, setIsEditingSubscription] = useState(false);
  const [planIdInput, setPlanIdInput] = useState('');
  const [durationMonthsInput, setDurationMonthsInput] = useState<number>(1);
  const [tenantTrialDaysInput, setTenantTrialDaysInput] = useState('14');
  const [customEndDateInput, setCustomEndDateInput] = useState('');
  const [subStatusInput, setSubStatusInput] = useState<'trial' | 'active' | 'past_due' | 'suspended'>('active');
  const [savingPlan, setSavingPlan] = useState(false);

  const [isEditingAddons, setIsEditingAddons] = useState(false);
  const [addonBranches, setAddonBranches] = useState('0');
  const [addonCashiers, setAddonCashiers] = useState('0');
  const [addonProducts, setAddonProducts] = useState('0');
  const [savingAddons, setSavingAddons] = useState(false);

  const [domainInput, setDomainInput] = useState('');
  const [addingDomain, setAddingDomain] = useState(false);

  const [pendingModuleToggle, setPendingModuleToggle] = useState<{
    id: number;
    name: string;
    is_enabled: boolean;
  } | null>(null);
  const [togglingModule, setTogglingModule] = useState(false);

  const loadDetail = async () => {
    setLoading(true);
    try {
      const res: any = await apiClient.get(`/platform/tenants/${tenantId}`);
      const payload: Tenant360Payload = res?.data?.tenant ? res.data : res?.data?.data;
      if (payload) {
        setData(payload);
        const selectedPlanId = String(
          payload.subscription?.subscription_plan_id ?? payload.available_plans?.[0]?.id ?? ''
        );
        const matchedPlan = payload.available_plans?.find((p) => String(p.id) === selectedPlanId);
        setPlanIdInput(selectedPlanId);
        setDurationMonthsInput(payload.subscription?.billing_cycle === 'yearly' ? 12 : 1);
        setTenantTrialDaysInput(String(matchedPlan?.trial_days ?? 14));
        setCustomEndDateInput('');
        setSubStatusInput((payload.subscription?.status as any) || 'active');
        setAddonBranches(String(payload.entitlements?.quotas?.addon_extra_branches ?? 0));
        setAddonCashiers(String(payload.entitlements?.quotas?.addon_extra_cashiers ?? 0));
        setAddonProducts(String(payload.entitlements?.quotas?.addon_extra_products ?? 0));
        setIsEditingSubscription(false);
        setIsEditingAddons(false);
      }
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadDetail();
  }, [tenantId]);

  const notify = (msg: string) => {
    setFeedback(msg);
    setTimeout(() => setFeedback(null), 4000);
  };

  const handleSaveSubscription = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!data || !planIdInput) return;
    setSavingPlan(true);
    try {
      await apiClient.post(`/platform/tenants/${data.tenant.id}/subscription`, {
        subscription_plan_id: Number(planIdInput),
        duration_months: durationMonthsInput,
        trial_days: subStatusInput === 'trial' ? Math.max(1, Number(tenantTrialDaysInput) || 14) : undefined,
        custom_end_date: customEndDateInput || undefined,
        status: subStatusInput,
      });
      await Promise.all([loadDetail(), onRefreshList()]);
      notify('Paket & masa aktif tenant berhasil diperbarui.');
    } finally {
      setSavingPlan(false);
    }
  };

  const handleSaveAddons = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!data) return;
    setSavingAddons(true);
    try {
      await apiClient.post(`/platform/tenants/${data.tenant.id}/addons`, {
        addon_extra_branches: Math.max(0, Number(addonBranches) || 0),
        addon_extra_cashiers: Math.max(0, Number(addonCashiers) || 0),
        addon_extra_products: Math.max(0, Number(addonProducts) || 0),
      });
      await loadDetail();
      notify('Add-On kuota khusus tenant berhasil disimpan.');
    } finally {
      setSavingAddons(false);
    }
  };

  const handleConfirmToggleModule = async () => {
    if (!data || !pendingModuleToggle) return;
    setTogglingModule(true);
    try {
      await apiClient.post(`/platform/tenants/${data.tenant.id}/modules/${pendingModuleToggle.id}/toggle`, {});
      notify(
        `Modul "${pendingModuleToggle.name}" berhasil ${
          pendingModuleToggle.is_enabled ? 'dinonaktifkan' : 'diaktifkan'
        }.`
      );
      setPendingModuleToggle(null);
      await loadDetail();
    } finally {
      setTogglingModule(false);
    }
  };

  const handleAddDomain = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!data || !domainInput.trim()) return;
    setAddingDomain(true);
    try {
      await apiClient.post(`/platform/tenants/${data.tenant.id}/domains`, {
        domain: domainInput.trim(),
        domain_type: 'custom',
      });
      setDomainInput('');
      await loadDetail();
      notify('Domain webstore berhasil ditambahkan.');
    } finally {
      setAddingDomain(false);
    }
  };

  const handleDeleteDomain = async (domainId: number) => {
    if (!data) return;
    await apiClient.delete(`/platform/tenants/${data.tenant.id}/domains/${domainId}`);
    await loadDetail();
    notify('Domain webstore dihapus.');
  };

  if (loading && !data) {
    return (
      <div className="bg-white rounded-2xl border border-slate-200 p-12 text-center text-xs text-slate-400">
        Memuat Dashboard Tenant 360°...
      </div>
    );
  }

  if (!data) {
    return (
      <div className="bg-white rounded-2xl border border-slate-200 p-8 text-center text-xs">
        <p className="text-slate-500">Gagal memuat detail tenant.</p>
        <button type="button" onClick={onBack} className="mt-3 px-4 py-2 bg-[#0D9488] text-white rounded-xl font-bold cursor-pointer">
          Kembali ke Direktori Tenant
        </button>
      </div>
    );
  }

  const t = data.tenant;
  const q = data.entitlements?.quotas;
  const lifecycle = data.entitlements?.lifecycle_state ?? 'active';

  const tenantActionItem: TenantItem = {
    id: t.id,
    slug: t.slug,
    name: t.name,
    business_code: t.business_code || '',
    owner_name: t.owner_name,
    owner_email: t.owner_email,
    owner_phone: t.owner_phone,
    status: (t.status as any) || 'active',
    current_plan: data.subscription?.plan_name || 'Standar',
    branches_count: t.branches_count,
    active_cashiers_count: t.users_count,
    created_at: t.created_at || '',
  };

  const statusBadge = () => {
    switch (lifecycle) {
      case 'trial':
        return { label: 'Uji Coba', cls: 'bg-teal-50 text-teal-800 border-teal-200' };
      case 'grace_period':
        return { label: 'Masa Tenggang', cls: 'bg-amber-50 text-amber-800 border-amber-200' };
      case 'suspended':
        return { label: 'Ditangguhkan', cls: 'bg-rose-50 text-rose-700 border-rose-200' };
      default:
        return { label: 'Aktif', cls: 'bg-emerald-50 text-emerald-700 border-emerald-200' };
    }
  };
  const badge = statusBadge();

  return (
    <div className="space-y-6 animate-fade-in">
      {/* Top Breadcrumb & Quick Actions */}
      <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-4 bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
        <div className="space-y-1.5">
          <button
            type="button"
            onClick={onBack}
            className="min-h-[44px] inline-flex items-center space-x-1.5 text-xs font-bold text-teal-700 hover:text-teal-900 cursor-pointer"
          >
            <ArrowLeft className="w-3.5 h-3.5" />
            <span>Kembali ke Direktori Tenant</span>
          </button>

          <div className="flex flex-wrap items-center gap-2">
            <h1 className="text-lg sm:text-2xl font-black text-slate-800 tracking-tight">{t.name}</h1>
            <span className="px-2.5 py-0.5 rounded-lg bg-slate-100 text-teal-800 font-mono text-xs font-bold">
              {t.business_code || `ID-${t.id}`}
            </span>
            <span className={`px-2.5 py-0.5 rounded-full text-[11px] font-bold border ${badge.cls}`}>
              {badge.label}
            </span>
          </div>

          <p className="text-xs text-slate-500">
            Pemilik: <strong className="text-slate-700">{t.owner_name}</strong> · {t.owner_email} · {t.owner_phone} ·
            Bergabung {t.created_at ? new Date(t.created_at).toLocaleDateString('id-ID') : '-'}
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <button
            type="button"
            onClick={loadDetail}
            className="min-h-[44px] px-3 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 rounded-xl text-xs font-bold inline-flex items-center space-x-1.5 cursor-pointer"
          >
            <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin' : ''}`} />
            <span>Segarkan</span>
          </button>
          <button
            type="button"
            onClick={() => onImpersonate(tenantActionItem)}
            className="min-h-[44px] px-3.5 py-2 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-bold inline-flex items-center space-x-1.5 cursor-pointer"
          >
            <LogIn className="w-3.5 h-3.5" />
            <span>Masuk Mode Bantuan</span>
          </button>
          <button
            type="button"
            onClick={() => onOpenResetPassword(tenantActionItem)}
            className="min-h-[44px] px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold inline-flex items-center space-x-1.5 cursor-pointer"
          >
            <KeyRound className="w-3.5 h-3.5" />
            <span>Reset Sandi</span>
          </button>
          <button
            type="button"
            onClick={async () => {
              await onToggleSuspend(t.id);
              await loadDetail();
            }}
            className={`min-h-[44px] px-3.5 py-2 rounded-xl text-xs font-bold inline-flex items-center space-x-1.5 cursor-pointer ${
              t.status === 'suspended'
                ? 'bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200'
                : 'bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200'
            }`}
          >
            <Ban className="w-3.5 h-3.5" />
            <span>{t.status === 'suspended' ? 'Aktifkan' : 'Tangguhkan'}</span>
          </button>
        </div>
      </div>

      {feedback && (
        <div className="p-3 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl text-xs font-bold flex items-center space-x-2">
          <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
          <span>{feedback}</span>
        </div>
      )}

      {/* 4 KPI Summary Cards */}
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-4">
        <div className="bg-white p-3.5 sm:p-5 rounded-2xl border border-slate-200 shadow-xs min-w-0">
          <div className="flex justify-between items-start">
            <span className="text-[11px] font-bold uppercase text-slate-400">Performa Penjualan</span>
            <TrendingUp className="w-4 h-4 text-teal-600" />
          </div>
          <h2 className="text-xl font-black text-slate-800 mt-2 tabular-nums">
            Rp {Math.round(t.total_gmv).toLocaleString('id-ID')}
          </h2>
          <p className="text-xs text-slate-500 mt-1 tabular-nums">
            {t.sales_count.toLocaleString('id-ID')} Tx total · 30hr: {t.sales_30d} Tx (Rp{' '}
            {Math.round(t.gmv_30d).toLocaleString('id-ID')})
          </p>
        </div>

        <div className="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
          <div className="flex justify-between items-start">
            <span className="text-[11px] font-bold uppercase text-slate-400">Paket &amp; Masa Aktif</span>
            <CreditCard className="w-4 h-4 text-indigo-600" />
          </div>
          <h2 className="text-base font-black text-slate-800 mt-2 truncate">
            {data.subscription?.plan_name || 'Standar / Belum Berlangganan'}
          </h2>
          <p className="text-xs text-slate-500 mt-1 tabular-nums">
            {data.subscription?.end_date
              ? `s/d ${new Date(data.subscription.end_date).toLocaleDateString('id-ID')} (${data.entitlements?.days_remaining ?? 0} hr · Grace ${data.entitlements?.grace_period_days ?? 5} hr)`
              : 'Tanpa batas tanggal berakhir'}
          </p>
        </div>

        <div className="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
          <div className="flex justify-between items-start">
            <span className="text-[11px] font-bold uppercase text-slate-400">Pemakaian Kuota</span>
            <Building2 className="w-4 h-4 text-emerald-600" />
          </div>
          <div className="mt-2 space-y-0.5 text-xs font-bold text-slate-800 tabular-nums">
            <p>
              Cabang: {q ? `${q.used_branches} / ${q.max_branches}` : t.branches_count} · Kasir:{' '}
              {q ? `${q.used_cashiers} / ${q.max_cashiers}` : t.users_count}
            </p>
            <p className="text-slate-600 font-semibold">
              Staf: {q ? `${q.used_staff ?? 0} / ${(q.max_staff ?? 0) > 0 ? q.max_staff : '∞'}` : '—'} · Produk:{' '}
              {q ? `${q.used_products.toLocaleString('id-ID')} / ${q.max_products > 0 ? q.max_products.toLocaleString('id-ID') : '∞'}` : `${t.products_count} SKU`}
            </p>
            {q && (
              <p className="text-[11px] text-slate-500 font-medium">
                Storage: {(q.used_storage_gb ?? 0).toLocaleString('id-ID', { maximumFractionDigits: 3 })} / {(q.max_storage_gb ?? 0) > 0 ? `${q.max_storage_gb} GB` : '∞'}
                {(q.max_storage_gb ?? 0) > 0 ? ` (${Math.round(((q.used_storage_gb ?? 0) / (q.max_storage_gb || 1)) * 100)}%)` : ''}
                {' · '}
                Trx/Bln: {(q.used_transactions ?? 0).toLocaleString('id-ID')} / {(q.max_transactions ?? 0) > 0 ? q.max_transactions?.toLocaleString('id-ID') : '∞'}
                {(q.max_transactions ?? 0) > 0 ? ` (${Math.round(((q.used_transactions ?? 0) / (q.max_transactions || 1)) * 100)}%)` : ''}
              </p>
            )}
          </div>
        </div>

        <div className="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
          <div className="flex justify-between items-start">
            <span className="text-[11px] font-bold uppercase text-slate-400">Retensi &amp; Aktivitas Terakhir</span>
            <Activity className="w-4 h-4 text-amber-600" />
          </div>
          <h2 className={`text-base font-black mt-2 ${t.risk_status === 'healthy' ? 'text-emerald-700' : 'text-rose-700'}`}>
            {t.risk_status === 'healthy' ? 'Aktif Sehat' : 'Perlu Follow-Up'}
          </h2>
          <p className="text-xs text-slate-500 mt-1 tabular-nums">
            {t.last_activity_label || '-'}:{' '}
            {t.last_activity_at ? new Date(t.last_activity_at).toLocaleString('id-ID') : '-'}
          </p>
        </div>
      </div>

      {/* 6 Navigation Tabs */}
      <div className="flex overflow-x-auto sm:flex-wrap gap-1.5 sm:gap-2 border-b border-slate-200 pb-3">
        {[
          { id: 'identity', label: 'Identitas & Paket', icon: Building2 },
          { id: 'history', label: 'Histori Aktivitas & Transaksi', icon: History },
          { id: 'org', label: 'Cabang & Pengguna', icon: Users },
          { id: 'invoices', label: 'Riwayat Tagihan', icon: Receipt },
          { id: 'modules', label: 'Modul Aktif', icon: Sliders },
          { id: 'domains', label: 'Domain Webstore', icon: Globe },
        ].map((tab) => {
          const Icon = tab.icon;
          return (
            <button
              key={tab.id}
              type="button"
              onClick={() => setActiveTab(tab.id as DetailTab)}
              className={`min-h-[44px] px-3.5 py-2 rounded-xl text-xs font-bold flex items-center space-x-1.5 cursor-pointer whitespace-nowrap shrink-0 ${
                activeTab === tab.id
                  ? 'bg-[#0D9488] text-white shadow-xs'
                  : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50'
              }`}
            >
              <Icon className="w-3.5 h-3.5 shrink-0" />
              <span>{tab.label}</span>
            </button>
          );
        })}
      </div>

      {/* TAB 1: IDENTITAS & PAKET */}
      {activeTab === 'identity' && (
        <div className="space-y-4 text-xs">
          {/* Read-only Identitas Lengkap */}
          <div className="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
            <h3 className="font-bold text-sm text-slate-800 border-b border-slate-100 pb-2">
              Identitas Lengkap Organisasi Tenant
            </h3>
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
              <div>
                <p className="text-[10px] font-bold uppercase text-slate-400">Nama Usaha</p>
                <p className="font-bold text-slate-800 mt-0.5">{t.name}</p>
              </div>
              <div>
                <p className="text-[10px] font-bold uppercase text-slate-400">Kode Bisnis &amp; Slug</p>
                <p className="font-mono font-bold text-teal-800 mt-0.5">
                  {t.business_code || '-'} · /{t.slug}
                </p>
              </div>
              <div>
                <p className="text-[10px] font-bold uppercase text-slate-400">Nama Legal / NPWP</p>
                <p className="font-semibold text-slate-700 mt-0.5">
                  {t.legal_name || '-'} / {t.tax_number || '-'}
                </p>
              </div>
              <div>
                <p className="text-[10px] font-bold uppercase text-slate-400">Kontak Toko</p>
                <p className="font-semibold text-slate-700 mt-0.5">
                  {t.email || '-'} · {t.phone || '-'}
                </p>
              </div>
              <div>
                <p className="text-[10px] font-bold uppercase text-slate-400">Zona Waktu &amp; Mata Uang</p>
                <p className="font-semibold text-slate-700 mt-0.5">
                  {t.timezone || 'Asia/Jakarta'} ({t.currency || 'IDR'})
                </p>
              </div>
              <div>
                <p className="text-[10px] font-bold uppercase text-slate-400">Alamat Usaha</p>
                <p className="font-semibold text-slate-700 mt-0.5">{t.address || '-'}</p>
              </div>
            </div>
          </div>

          {/* Edit-Locked Paket & Masa Aktif */}
          {!isEditingSubscription ? (
            <div className="bg-white p-5 rounded-2xl border border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
              <div className="space-y-1">
                <p className="text-[10px] font-bold uppercase text-slate-400">Paket &amp; Masa Aktif Tersimpan</p>
                <p className="font-black text-sm text-slate-800">
                  {data.subscription?.plan_name || 'Belum Berlangganan'}
                  {data.subscription?.status && (
                    <span className="ml-2 px-2 py-0.5 rounded-full text-[10px] font-bold bg-teal-50 text-teal-800 border border-teal-200 uppercase">
                      {data.subscription.status === 'active'
                        ? 'Aktif'
                        : data.subscription.status === 'trial'
                        ? 'Uji Coba'
                        : data.subscription.status === 'past_due'
                        ? 'Jatuh Tempo'
                        : 'Ditangguhkan'}
                    </span>
                  )}
                </p>
                <p className="text-[11px] text-slate-500 tabular-nums">
                  {data.subscription?.end_date
                    ? `Berakhir: ${new Date(data.subscription.end_date).toLocaleDateString('id-ID')} (${data.subscription.billing_cycle === 'yearly' ? 'Tahunan' : 'Bulanan'})`
                    : 'Belum ada tanggal berakhir'}
                </p>
              </div>
              <button
                type="button"
                onClick={() => setIsEditingSubscription(true)}
                className="px-4 py-2 bg-white hover:bg-slate-50 text-slate-800 border border-slate-300 rounded-xl font-bold text-xs cursor-pointer shrink-0"
              >
                Edit Paket &amp; Durasi
              </button>
            </div>
          ) : (
            <form onSubmit={handleSaveSubscription} className="bg-white p-5 rounded-2xl border border-teal-300 space-y-3">
              <div className="flex items-center justify-between">
                <p className="font-bold text-slate-800">Ubah / Assign Paket, Durasi &amp; Uji Coba Tenant</p>
                <button
                  type="button"
                  onClick={() => setIsEditingSubscription(false)}
                  className="text-[11px] font-bold text-slate-500 hover:text-slate-800 cursor-pointer"
                >
                  Batal Edit
                </button>
              </div>
              <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                  <label className="block text-[10px] font-bold text-slate-500 mb-1">Paket Langganan</label>
                  <select
                    value={planIdInput}
                    onChange={(e) => {
                      setPlanIdInput(e.target.value);
                      const mp = data.available_plans.find((p) => String(p.id) === e.target.value);
                      if (mp?.trial_days) setTenantTrialDaysInput(String(mp.trial_days));
                    }}
                    className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl font-semibold"
                  >
                    {data.available_plans.map((p) => (
                      <option key={p.id} value={p.id}>
                        {p.name} (Rp {Math.round(p.price_monthly).toLocaleString('id-ID')}/bln)
                      </option>
                    ))}
                  </select>
                </div>

                <div>
                  <label className="block text-[10px] font-bold text-slate-500 mb-1">Status Langganan</label>
                  <select
                    value={subStatusInput}
                    onChange={(e) => setSubStatusInput(e.target.value as any)}
                    className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl font-semibold"
                  >
                    <option value="active">Aktif (Berbayar)</option>
                    <option value="trial">Uji Coba (Trial)</option>
                    <option value="past_due">Jatuh Tempo</option>
                    <option value="suspended">Ditangguhkan</option>
                  </select>
                </div>

                {subStatusInput === 'trial' ? (
                  <div>
                    <label className="block text-[10px] font-bold text-teal-700 mb-1">Durasi Uji Coba Tenant (Hari)</label>
                    <div className="flex space-x-1.5">
                      <FormattedNumberInput
                        min={1}
                        max={365}
                        value={Number(tenantTrialDaysInput) || 0}
                        onChange={(val) => setTenantTrialDaysInput(String(val))}
                        className="w-full px-3 py-2 bg-white border border-teal-300 rounded-xl font-bold tabular-nums"
                      />
                      {[7, 14, 30].map((d) => (
                        <button
                          key={d}
                          type="button"
                          onClick={() => setTenantTrialDaysInput(String(d))}
                          className="px-2 py-1 bg-teal-50 hover:bg-teal-100 text-teal-800 border border-teal-200 rounded-lg text-[10px] font-bold cursor-pointer"
                        >
                          {d}h
                        </button>
                      ))}
                    </div>
                  </div>
                ) : (
                  <div>
                    <label className="block text-[10px] font-bold text-slate-500 mb-1">Durasi Berlangganan</label>
                    <select
                      value={durationMonthsInput}
                      onChange={(e) => setDurationMonthsInput(Number(e.target.value))}
                      className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl font-semibold"
                    >
                      {(
                        data.available_plans
                          .find((p) => String(p.id) === planIdInput)
                          ?.billing_tiers?.filter((tier) => (tier.months === 1 || tier.months === 12) && tier.is_active !== false) ?? [
                          { months: 1, label: 'Bulanan' },
                          { months: 12, label: 'Tahunan' },
                        ]
                      ).map((tier) => (
                        <option key={tier.months} value={tier.months}>
                          {tier.months === 12 ? 'Tahunan (12 Bulan)' : 'Bulanan (1 Bulan)'}
                        </option>
                      ))}
                    </select>
                  </div>
                )}
              </div>

              <div className="flex flex-wrap items-center justify-between gap-3 pt-1">
                <div className="flex items-center space-x-2">
                  <label className="text-[10px] font-bold text-slate-500 whitespace-nowrap">Atau Tanggal Berakhir Manual:</label>
                  <input
                    type="date"
                    value={customEndDateInput}
                    onChange={(e) => setCustomEndDateInput(e.target.value)}
                    className="px-2.5 py-1 bg-white border border-slate-200 rounded-lg text-[11px]"
                  />
                </div>
                <button
                  type="submit"
                  disabled={savingPlan}
                  className="px-4 py-2 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl font-bold cursor-pointer disabled:opacity-50"
                >
                  {savingPlan ? 'Menyimpan...' : 'Simpan Perubahan Paket'}
                </button>
              </div>
            </form>
          )}

          {/* Edit-Locked Add-On Kuota */}
          {!isEditingAddons ? (
            <div className="bg-teal-50/40 p-5 rounded-2xl border border-teal-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
              <div className="space-y-1">
                <p className="text-[10px] font-bold uppercase text-teal-800">Add-On Kuota Tambahan Tersimpan</p>
                <p className="font-bold text-xs text-slate-800 tabular-nums">
                  +{addonBranches} Cabang · +{addonCashiers} Kasir · +{addonProducts} Produk
                </p>
                {data.entitlements && (
                  <p className="text-[11px] text-slate-500">Grace Period: {data.entitlements.grace_period_days} Hari</p>
                )}
              </div>
              <button
                type="button"
                onClick={() => setIsEditingAddons(true)}
                className="px-4 py-2 bg-white hover:bg-teal-50 text-teal-900 border border-teal-300 rounded-xl font-bold text-xs cursor-pointer shrink-0"
              >
                Edit Add-On Kuota
              </button>
            </div>
          ) : (
            <form onSubmit={handleSaveAddons} className="bg-teal-50/40 p-5 rounded-2xl border border-teal-300 space-y-3">
              <div className="flex items-center justify-between">
                <p className="font-bold text-slate-800">Edit Add-On Kuota Tambahan (Khusus Tenant Ini)</p>
                <button
                  type="button"
                  onClick={() => setIsEditingAddons(false)}
                  className="text-[11px] font-bold text-slate-500 hover:text-slate-800 cursor-pointer"
                >
                  Batal Edit
                </button>
              </div>
              <div className="grid grid-cols-3 gap-3">
                <div>
                  <label className="block text-[10px] font-bold text-slate-600 mb-1">+ Cabang Ekstra</label>
                  <FormattedNumberInput
                    min={0}
                    value={Number(addonBranches) || 0}
                    onChange={(val) => setAddonBranches(String(val))}
                    className="w-full px-3 py-1.5 bg-white border border-slate-200 rounded-xl tabular-nums font-bold"
                  />
                </div>
                <div>
                  <label className="block text-[10px] font-bold text-slate-600 mb-1">+ Kasir Ekstra</label>
                  <FormattedNumberInput
                    min={0}
                    value={Number(addonCashiers) || 0}
                    onChange={(val) => setAddonCashiers(String(val))}
                    className="w-full px-3 py-1.5 bg-white border border-slate-200 rounded-xl tabular-nums font-bold"
                  />
                </div>
                <div>
                  <label className="block text-[10px] font-bold text-slate-600 mb-1">+ Produk Ekstra</label>
                  <FormattedNumberInput
                    min={0}
                    value={Number(addonProducts) || 0}
                    onChange={(val) => setAddonProducts(String(val))}
                    className="w-full px-3 py-1.5 bg-white border border-slate-200 rounded-xl tabular-nums font-bold"
                  />
                </div>
              </div>
              <button
                type="submit"
                disabled={savingAddons}
                className="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white rounded-xl font-bold cursor-pointer disabled:opacity-50"
              >
                {savingAddons ? 'Menyimpan...' : 'Simpan Add-On Kuota'}
              </button>
            </form>
          )}
        </div>
      )}

      {/* TAB 2: HISTORI AKTIVITAS & TRANSAKSI */}
      {activeTab === 'history' && (
        <div className="space-y-6 text-xs">
          {/* Activity Logs */}
          <div className="bg-white rounded-2xl border border-slate-200 overflow-hidden">
            <div className="p-4 border-b border-slate-100 bg-slate-50/70">
              <h3 className="font-bold text-sm text-slate-800">Timeline Log Aktivitas Tenant</h3>
              <p className="text-[11px] text-slate-500">30 catatan aktivitas sistem terbaru milik toko ini</p>
            </div>
            <div className="md:hidden divide-y divide-slate-100">
              {data.activity_logs.length === 0 ? (
                <p className="py-6 text-center text-slate-400">
                  Belum ada log aktivitas tercatat untuk tenant ini.
                </p>
              ) : (
                data.activity_logs.map((log) => (
                  <div key={log.id} className="p-3.5 space-y-1">
                    <div className="flex items-center justify-between gap-2">
                      <span className="font-bold text-slate-800 truncate">{log.actor_name || 'System'}</span>
                      <span className="px-2 py-0.5 rounded bg-slate-100 font-mono text-[10px] font-bold text-slate-700 shrink-0">
                        {log.action.toUpperCase()}
                      </span>
                    </div>
                    <p className="text-slate-600">{log.description}</p>
                    <p className="font-mono text-[10px] text-slate-400 tabular-nums">
                      {new Date(log.created_at).toLocaleString('id-ID')}
                    </p>
                  </div>
                ))
              )}
            </div>
            <div className="hidden md:block overflow-x-auto">
              <table className="w-full text-left border-collapse">
                <thead>
                  <tr className="bg-slate-50 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase">
                    <th className="py-3 px-4">Waktu</th>
                    <th className="py-3 px-4">Pelaku</th>
                    <th className="py-3 px-4">Aksi</th>
                    <th className="py-3 px-4">Deskripsi</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {data.activity_logs.length === 0 ? (
                    <tr>
                      <td colSpan={4} className="py-6 text-center text-slate-400">
                        Belum ada log aktivitas tercatat untuk tenant ini.
                      </td>
                    </tr>
                  ) : (
                    data.activity_logs.map((log) => (
                      <tr key={log.id} className="hover:bg-slate-50/70">
                        <td className="py-3 px-4 font-mono text-[11px] text-slate-500 whitespace-nowrap tabular-nums">
                          {new Date(log.created_at).toLocaleString('id-ID')}
                        </td>
                        <td className="py-3 px-4 font-bold text-slate-800 whitespace-nowrap">
                          {log.actor_name || 'System'}
                        </td>
                        <td className="py-3 px-4 whitespace-nowrap">
                          <span className="px-2 py-0.5 rounded bg-slate-100 font-mono text-[10px] font-bold text-slate-700">
                            {log.action.toUpperCase()}
                          </span>
                        </td>
                        <td className="py-3 px-4 text-slate-600">{log.description}</td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          </div>

          {/* Recent POS Sales */}
          <div className="bg-white rounded-2xl border border-slate-200 overflow-hidden">
            <div className="p-4 border-b border-slate-100 bg-slate-50/70">
              <h3 className="font-bold text-sm text-slate-800">Transaksi POS Terbaru (20 Terakhir)</h3>
            </div>
            <div className="md:hidden divide-y divide-slate-100">
              {data.recent_sales.length === 0 ? (
                <p className="py-6 text-center text-slate-400">Belum ada transaksi POS tercatat.</p>
              ) : (
                data.recent_sales.map((s) => (
                  <div key={s.id} className="p-3.5 space-y-1">
                    <div className="flex items-center justify-between gap-2">
                      <span className="font-mono font-bold text-teal-800 truncate">{s.invoice_number}</span>
                      <span className="font-black text-slate-900 tabular-nums shrink-0">
                        Rp {Math.round(Number(s.grand_total)).toLocaleString('id-ID')}
                      </span>
                    </div>
                    <div className="flex items-center justify-between gap-2 text-[11px] text-slate-500">
                      <span className="truncate">{s.branch_name || '-'} · {s.cashier_name || '-'}</span>
                      <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 uppercase shrink-0">
                        {s.status}
                      </span>
                    </div>
                  </div>
                ))
              )}
            </div>
            <div className="hidden md:block overflow-x-auto">
              <table className="w-full text-left border-collapse">
                <thead>
                  <tr className="bg-slate-50 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase">
                    <th className="py-3 px-4">No. Nota</th>
                    <th className="py-3 px-4">Tanggal</th>
                    <th className="py-3 px-4">Cabang / Kasir</th>
                    <th className="py-3 px-4 text-right">Total</th>
                    <th className="py-3 px-4 text-center">Status</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {data.recent_sales.length === 0 ? (
                    <tr>
                      <td colSpan={5} className="py-6 text-center text-slate-400">
                        Belum ada transaksi POS tercatat.
                      </td>
                    </tr>
                  ) : (
                    data.recent_sales.map((s) => (
                      <tr key={s.id} className="hover:bg-slate-50/70">
                        <td className="py-3 px-4 font-mono font-bold text-teal-800">{s.invoice_number}</td>
                        <td className="py-3 px-4 text-slate-500 tabular-nums">
                          {new Date(s.sale_date).toLocaleString('id-ID')}
                        </td>
                        <td className="py-3 px-4 text-slate-700">
                          {s.branch_name || '-'} · {s.cashier_name || '-'}
                        </td>
                        <td className="py-3 px-4 text-right font-black text-slate-900 tabular-nums">
                          Rp {Math.round(Number(s.grand_total)).toLocaleString('id-ID')}
                        </td>
                        <td className="py-3 px-4 text-center">
                          <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 uppercase">
                            {s.status}
                          </span>
                        </td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      )}

      {/* TAB 3: CABANG & PENGGUNA */}
      {activeTab === 'org' && (
        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6 text-xs">
          <div className="bg-white rounded-2xl border border-slate-200 overflow-hidden">
            <div className="p-4 border-b border-slate-100 bg-slate-50/70">
              <h3 className="font-bold text-sm text-slate-800">Daftar Cabang &amp; Outlet ({data.branches.length})</h3>
            </div>
            <div className="divide-y divide-slate-100">
              {data.branches.length === 0 ? (
                <p className="p-6 text-center text-slate-400">Belum ada cabang terdaftar.</p>
              ) : (
                data.branches.map((b) => (
                  <div key={b.id} className="p-4 flex items-center justify-between">
                    <div>
                      <p className="font-bold text-slate-800">
                        {b.name}{' '}
                        {Boolean(b.is_main_branch) && (
                          <span className="ml-1 px-1.5 py-0.5 bg-teal-50 text-teal-800 rounded text-[10px]">Utama</span>
                        )}
                      </p>
                      <p className="text-[11px] font-mono text-slate-500">{b.branch_code} · {b.branch_type}</p>
                      <p className="text-[11px] text-slate-400 mt-0.5">{b.address || '-'}</p>
                    </div>
                    <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                      {b.status === 'active' ? 'Aktif' : 'Nonaktif'}
                    </span>
                  </div>
                ))
              )}
            </div>
          </div>

          <div className="bg-white rounded-2xl border border-slate-200 overflow-hidden">
            <div className="p-4 border-b border-slate-100 bg-slate-50/70">
              <h3 className="font-bold text-sm text-slate-800">Daftar Pengguna &amp; Kasir ({data.staff.length})</h3>
            </div>
            <div className="divide-y divide-slate-100">
              {data.staff.length === 0 ? (
                <p className="p-6 text-center text-slate-400">Belum ada pengguna terhubung.</p>
              ) : (
                data.staff.map((u) => (
                  <div key={u.id} className="p-4 flex items-center justify-between">
                    <div>
                      <p className="font-bold text-slate-800">{u.name}</p>
                      <p className="text-[11px] text-slate-500">{u.email} · {u.phone || '-'}</p>
                    </div>
                    <span className="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700 uppercase">
                      {u.role}
                    </span>
                  </div>
                ))
              )}
            </div>
          </div>
        </div>
      )}

      {/* TAB 4: RIWAYAT TAGIHAN */}
      {activeTab === 'invoices' && (
        <div className="bg-white rounded-2xl border border-slate-200 overflow-hidden text-xs">
          <div className="p-4 border-b border-slate-100 bg-slate-50/70">
            <h3 className="font-bold text-sm text-slate-800">Riwayat Invoice Langganan Tenant</h3>
          </div>
          <div className="md:hidden divide-y divide-slate-100">
            {data.invoices.length === 0 ? (
              <p className="py-8 text-center text-slate-400">
                Belum ada riwayat invoice langganan untuk tenant ini.
              </p>
            ) : (
              data.invoices.map((inv) => (
                <div key={inv.id} className="p-3.5 space-y-1">
                  <div className="flex items-center justify-between gap-2">
                    <span className="font-mono font-bold text-teal-800 truncate">{inv.invoice_number}</span>
                    <span className="font-black text-slate-900 tabular-nums shrink-0">
                      Rp {Math.round(Number(inv.total_payable)).toLocaleString('id-ID')}
                    </span>
                  </div>
                  <div className="flex items-center justify-between gap-2 text-[11px] text-slate-500">
                    <span className="font-semibold text-slate-700 truncate">
                      {inv.plan_name || '-'} ({inv.duration_months} Bulan)
                    </span>
                    <span className="uppercase text-[10px] font-bold shrink-0">{inv.status}</span>
                  </div>
                </div>
              ))
            )}
          </div>
          <div className="hidden md:block overflow-x-auto">
            <table className="w-full text-left border-collapse">
              <thead>
                <tr className="bg-slate-50 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase">
                  <th className="py-3 px-4">No. Invoice</th>
                  <th className="py-3 px-4">Paket &amp; Durasi</th>
                  <th className="py-3 px-4 text-right">Total Tagihan</th>
                  <th className="py-3 px-4 text-center">Status</th>
                  <th className="py-3 px-4">Tanggal Bayar / Jatuh Tempo</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {data.invoices.length === 0 ? (
                  <tr>
                    <td colSpan={5} className="py-8 text-center text-slate-400">
                      Belum ada riwayat invoice langganan untuk tenant ini.
                    </td>
                  </tr>
                ) : (
                  data.invoices.map((inv) => (
                    <tr key={inv.id} className="hover:bg-slate-50/70">
                      <td className="py-3 px-4 font-mono font-bold text-teal-800">{inv.invoice_number}</td>
                      <td className="py-3 px-4 font-semibold text-slate-700">
                        {inv.plan_name || '-'} ({inv.duration_months} Bulan)
                      </td>
                      <td className="py-3 px-4 text-right font-black text-slate-900 tabular-nums">
                        Rp {Math.round(Number(inv.total_payable)).toLocaleString('id-ID')}
                      </td>
                      <td className="py-3 px-4 text-center uppercase text-[10px] font-bold">{inv.status}</td>
                      <td className="py-3 px-4 text-slate-500 tabular-nums">
                        {inv.paid_at
                          ? `Lunas ${new Date(inv.paid_at).toLocaleDateString('id-ID')}`
                          : inv.due_date
                          ? `Jatuh tempo ${new Date(inv.due_date).toLocaleDateString('id-ID')}`
                          : '-'}
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* TAB 5: MODUL AKTIF */}
      {activeTab === 'modules' && (
        <div className="bg-white rounded-2xl border border-slate-200 p-5 space-y-2.5 text-xs">
          {data.modules.map((mod) => (
            <div key={mod.id} className="p-3 bg-slate-50 rounded-xl border border-slate-200 flex items-center justify-between">
              <div>
                <p className="font-bold text-slate-800">{mod.name}</p>
                <p className="text-[11px] text-slate-500">{mod.description}</p>
              </div>
              <button
                type="button"
                onClick={() => setPendingModuleToggle({ id: mod.id, name: mod.name, is_enabled: mod.is_enabled })}
                className={`px-3 py-1.5 rounded-xl font-bold text-[11px] cursor-pointer ${
                  mod.is_enabled
                    ? 'bg-emerald-100 text-emerald-800 border border-emerald-200 hover:bg-emerald-200/70'
                    : 'bg-slate-200 text-slate-600 hover:bg-slate-300/70'
                }`}
              >
                {mod.is_enabled ? 'Aktif' : 'Non-Aktif'}
              </button>
            </div>
          ))}
        </div>
      )}

      {/* TAB 6: DOMAIN WEBSTORE */}
      {activeTab === 'domains' && (
        <div className="bg-white rounded-2xl border border-slate-200 p-5 space-y-4 text-xs">
          <div className="p-3 bg-teal-50/50 border border-teal-200 rounded-xl">
            <p className="text-[10px] font-bold uppercase text-teal-800">Storefront Bawaan</p>
            <p className="font-mono font-bold text-slate-800 mt-0.5">/toko/{t.slug}</p>
          </div>
          <form onSubmit={handleAddDomain} className="flex gap-2">
            <input
              type="text"
              required
              value={domainInput}
              onChange={(e) => setDomainInput(e.target.value)}
              placeholder="contoh: tokoanda.com"
              className="flex-1 px-3 py-2 border border-slate-200 rounded-xl"
            />
            <button
              type="submit"
              disabled={addingDomain}
              className="px-4 py-2 bg-[#0D9488] text-white rounded-xl font-bold cursor-pointer disabled:opacity-50"
            >
              {addingDomain ? 'Menambah...' : 'Tambah Domain'}
            </button>
          </form>

          {data.domains.length === 0 ? (
            <p className="text-center py-6 text-slate-400">Belum ada custom domain terdaftar.</p>
          ) : (
            <div className="space-y-2">
              {data.domains.map((dom) => (
                <div key={dom.id} className="p-3 bg-slate-50 rounded-xl border border-slate-200 flex items-center justify-between">
                  <div>
                    <p className="font-mono font-bold text-slate-800">{dom.domain}</p>
                    <p className="text-[10px] text-slate-400 uppercase">
                      {dom.domain_type} {dom.is_primary ? '· Utama' : ''}
                    </p>
                  </div>
                  <button
                    type="button"
                    onClick={() => handleDeleteDomain(dom.id)}
                    className="p-1.5 text-rose-600 hover:bg-rose-50 rounded-lg cursor-pointer"
                  >
                    <Trash2 className="w-4 h-4" />
                  </button>
                </div>
              ))}
            </div>
          )}
        </div>
      )}

      {/* Modal Konfirmasi Toggle Modul Tenant */}
      {pendingModuleToggle && (
        <div className="fixed inset-0 z-[60] bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-3 sm:p-4 pb-[max(0.75rem,env(safe-area-inset-bottom,0px))]">
          <div className="bg-white rounded-2xl shadow-2xl w-full max-w-md max-h-[90dvh] flex flex-col overflow-hidden border border-slate-200">
            <div className="px-4 py-3 border-b border-slate-100 flex items-center justify-between shrink-0">
              <h3 className="font-bold text-sm text-slate-800">Konfirmasi Perubahan Modul</h3>
              <button
                type="button"
                onClick={() => setPendingModuleToggle(null)}
                aria-label="Tutup Konfirmasi"
                className="w-11 h-11 min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-slate-400 hover:text-slate-600 hover:bg-slate-100 cursor-pointer"
              >
                <X className="w-4 h-4" />
              </button>
            </div>
            <div className="p-4 sm:p-5 space-y-4 text-xs overflow-y-auto flex-1 min-h-0">
              <p className="text-slate-700 leading-relaxed">
                Apakah Anda yakin ingin{' '}
                <strong className={pendingModuleToggle.is_enabled ? 'text-rose-700' : 'text-emerald-700'}>
                  {pendingModuleToggle.is_enabled ? 'menonaktifkan' : 'mengaktifkan'}
                </strong>{' '}
                modul <strong>{pendingModuleToggle.name}</strong> untuk tenant <strong>{t.name}</strong>?
              </p>
              <div className="flex justify-end space-x-2 pt-2">
                <button
                  type="button"
                  disabled={togglingModule}
                  onClick={() => setPendingModuleToggle(null)}
                  className="min-h-[44px] px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl font-bold cursor-pointer"
                >
                  Batal
                </button>
                <button
                  type="button"
                  disabled={togglingModule}
                  onClick={handleConfirmToggleModule}
                  className={`min-h-[44px] px-4 py-2 text-white rounded-xl font-bold cursor-pointer disabled:opacity-50 ${
                    pendingModuleToggle.is_enabled
                      ? 'bg-rose-600 hover:bg-rose-700'
                      : 'bg-[#0D9488] hover:bg-[#0F766E]'
                  }`}
                >
                  {togglingModule
                    ? 'Memproses...'
                    : pendingModuleToggle.is_enabled
                    ? 'Ya, Nonaktifkan'
                    : 'Ya, Aktifkan'}
                </button>
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
