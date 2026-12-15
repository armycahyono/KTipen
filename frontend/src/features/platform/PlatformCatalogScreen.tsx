import React, { useCallback, useEffect, useState } from 'react';
import { apiClient } from '../../services/api/apiClient';
import { FormattedNumberInput } from '../../components/common/FormattedNumberInput';
import { CoreFeatureManagementPanel } from './CoreFeatureManagementPanel';
import {
  Check,
  Edit3,
  Gauge,
  History,
  Layers,
  Lock,
  PackagePlus,
  Plus,
  RefreshCw,
  ShieldCheck,
  Sliders,
  Trash2,
  X,
} from 'lucide-react';
import { getUserStorageKey } from '../../utils/ecosystem';
import { normalizeUserRole } from '../../utils/navigation';

export type CatalogSectionType =
  | 'plans'
  | 'features'
  | 'core_features'
  | 'plan_mapping'
  | 'functional_addons'
  | 'capacity_addons';

interface BillingTierConfig {
  months: number;
  label: string;
  discount_type: 'percent' | 'fixed_price';
  discount_value: number;
  is_active: boolean;
}

interface CommercialPlan {
  id: number;
  code: string;
  name: string;
  description: string | null;
  price_monthly: number;
  price_yearly: number;
  is_active: boolean;
  is_available_for_new: boolean;
  sort_order: number;
  subscribers_count: number;
  can_delete?: boolean;
  trial_days?: number | null;
  quotas: {
    max_branches: number;
    max_warehouses: number;
    max_cashiers: number;
    max_staff?: number;
    max_products: number;
    grace_period_days: number;
  };
  billing_tiers?: BillingTierConfig[];
  feature_ids: number[];
}

interface PlanHistoryRow {
  id: number;
  action: string;
  description: string;
  plan_id: number;
  plan_code: string | null;
  plan_name: string | null;
  reason: string | null;
  before: Record<string, any> | null;
  after: Record<string, any> | null;
  admin_name: string;
  admin_email: string | null;
  created_at: string;
}

interface CatalogFeature {
  id: number;
  feature_key: string;
  name: string;
  description: string | null;
  module_id: number;
  module_code: string | null;
  module_name: string | null;
  feature_type: 'core' | 'plan' | 'addon' | 'future';
  is_core: boolean;
  is_active: boolean;
  implementation_status: 'implemented' | 'planned';
}

interface CatalogAddon {
  id: number;
  addon_code: string;
  name: string;
  description: string | null;
  addon_type: 'functional' | 'capacity';
  unit: string | null;
  price_monthly: number;
  price_yearly: number;
  is_active: boolean;
  is_sellable: boolean;
  metering_ready: boolean;
  implementation_ready: boolean;
  entitlement_key: string | null;
  entitlement_value: number | null;
  features: Array<{ id: number; feature_key: string; name: string; is_active: boolean; feature_type: string }>;
  dependencies: Array<{ dependency_type: string; required_addon_code: string; required_addon_name: string }>;
}

const fmtIdr = (n: number) => `Rp ${Math.round(n || 0).toLocaleString('id-ID')}`;

const DEFAULT_BILLING_TIERS: BillingTierConfig[] = [
  { months: 1, label: 'Bulanan (1 Bulan)', discount_type: 'fixed_price', discount_value: 0, is_active: true },
  { months: 12, label: 'Tahunan (12 Bulan)', discount_type: 'fixed_price', discount_value: 0, is_active: true },
];

export const PlatformCatalogScreen: React.FC<{ section: CatalogSectionType }> = ({ section }) => {
  if (section === 'core_features') {
    return <CoreFeatureManagementPanel />;
  }

  const isSuperAdmin = (() => {
    try {
      const raw = localStorage.getItem(getUserStorageKey());
      const parsed = raw ? JSON.parse(raw) : null;
      return normalizeUserRole(parsed?.role, parsed?.email) === 'super_admin';
    } catch {
      return false;
    }
  })();

  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [feedback, setFeedback] = useState<{ type: 'ok' | 'err'; text: string } | null>(null);

  const [plans, setPlans] = useState<CommercialPlan[]>([]);
  const [planHistory, setPlanHistory] = useState<PlanHistoryRow[]>([]);
  const [showPlanHistory, setShowPlanHistory] = useState(false);
  const [features, setFeatures] = useState<CatalogFeature[]>([]);
  const [addons, setAddons] = useState<CatalogAddon[]>([]);
  const [mappingMatrix, setMappingMatrix] = useState<Record<number, number[]>>({});
  const [selectedPlanId, setSelectedPlanId] = useState<number | null>(null);
  const [featureFilter, setFeatureFilter] = useState<string>('all');

  // Create / Edit plan modals
  const [creatingPlan, setCreatingPlan] = useState(false);
  const [editingPlan, setEditingPlan] = useState<CommercialPlan | null>(null);
  const [planForm, setPlanForm] = useState<{
    code: string;
    name: string;
    description: string;
    price_monthly: number;
    price_yearly: number;
    is_active: boolean;
    is_available_for_new: boolean;
    sort_order: number;
    trial_days: number;
    quotas: {
      max_branches: number;
      max_warehouses: number;
      max_cashiers: number;
      max_staff: number;
      max_products: number;
      grace_period_days: number;
    };
    billing_tiers: BillingTierConfig[];
    reason: string;
  }>({
    code: '',
    name: '',
    description: '',
    price_monthly: 0,
    price_yearly: 0,
    is_active: false,
    is_available_for_new: false,
    sort_order: 10,
    trial_days: 30,
    quotas: {
      max_branches: 1,
      max_warehouses: 1,
      max_cashiers: 2,
      max_staff: 0,
      max_products: 100,
      grace_period_days: 5,
    },
    billing_tiers: DEFAULT_BILLING_TIERS,
    reason: '',
  });

  const [editingFeature, setEditingFeature] = useState<CatalogFeature | null>(null);
  const [featureForm, setFeatureForm] = useState({ name: '', description: '', is_active: true });

  const [editingAddon, setEditingAddon] = useState<CatalogAddon | null>(null);
  const [addonForm, setAddonForm] = useState({ name: '', description: '', price_monthly: 0, price_yearly: 0, is_active: true, is_sellable: true });

  const loadData = useCallback(async () => {
    setLoading(true);
    try {
      if (section === 'plans') {
        const [plansRes, histRes]: any[] = await Promise.all([
          apiClient.get('/platform/commercial/plans'),
          apiClient.get('/platform/commercial/plans/history'),
        ]);
        setPlans(Array.isArray(plansRes?.data) ? plansRes.data : (plansRes?.data?.data ?? []));
        setPlanHistory(Array.isArray(histRes?.data) ? histRes.data : []);
      } else if (section === 'features') {
        const res: any = await apiClient.get('/platform/commercial/features');
        setFeatures(Array.isArray(res?.data) ? res.data : (res?.data?.data ?? []));
      } else if (section === 'plan_mapping') {
        const res: any = await apiClient.get('/platform/commercial/plan-mapping');
        const data = res?.data?.plans ? res.data : (res?.data?.data ?? {});
        const loadedPlans: CommercialPlan[] = data.plans ?? [];
        setPlans(loadedPlans);
        setFeatures(data.features ?? []);
        setMappingMatrix(data.mappings ?? {});
        if (loadedPlans.length > 0 && !selectedPlanId) {
          setSelectedPlanId(loadedPlans[0].id);
        }
      } else {
        const res: any = await apiClient.get('/platform/commercial/addons');
        setAddons(Array.isArray(res?.data) ? res.data : (res?.data?.data ?? []));
      }
    } catch (e: any) {
      setFeedback({ type: 'err', text: e?.response?.data?.message || 'Gagal memuat data katalog komersial.' });
    } finally {
      setLoading(false);
    }
  }, [section, selectedPlanId]);

  useEffect(() => {
    setFeedback(null);
    loadData();
  }, [loadData]);

  const openCreatePlanModal = () => {
    setEditingPlan(null);
    setCreatingPlan(true);
    setPlanForm({
      code: '',
      name: '',
      description: '',
      price_monthly: 0,
      price_yearly: 0,
      is_active: false,
      is_available_for_new: false,
      sort_order: plans.length + 1,
      trial_days: 30,
      quotas: {
        max_branches: 1,
        max_warehouses: 1,
        max_cashiers: 2,
        max_staff: 0,
        max_products: 100,
        grace_period_days: 5,
      },
      billing_tiers: DEFAULT_BILLING_TIERS.map((t) => ({ ...t })),
      reason: '',
    });
  };

  const handleSavePlan = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!editingPlan && !creatingPlan) return;

    const confirmMsg = creatingPlan
      ? `Buat paket baru ${planForm.code.toUpperCase()}?`
      : `Simpan perubahan paket ${editingPlan?.code}? Perubahan harga hanya berlaku untuk invoice baru.`;
    if (!window.confirm(confirmMsg)) return;

    setSaving(true);
    setFeedback(null);
    try {
      if (creatingPlan) {
        await apiClient.post('/platform/commercial/plans', {
          code: planForm.code.trim().toUpperCase(),
          name: planForm.name,
          description: planForm.description,
          price_monthly: planForm.price_monthly,
          price_yearly: planForm.price_yearly,
          is_active: planForm.is_active,
          is_available_for_new: planForm.is_available_for_new,
          sort_order: planForm.sort_order,
          quotas: planForm.quotas,
          billing_tiers: planForm.price_monthly > 0 ? planForm.billing_tiers : undefined,
          reason: planForm.reason || undefined,
        });
        setCreatingPlan(false);
        setFeedback({ type: 'ok', text: `Paket ${planForm.code.toUpperCase()} berhasil dibuat.` });
      } else if (editingPlan) {
        const isTrial = editingPlan.code.toUpperCase() === 'TRIAL';
        await apiClient.put(`/platform/commercial/plans/${editingPlan.id}`, {
          name: planForm.name,
          description: planForm.description,
          price_monthly: planForm.price_monthly,
          price_yearly: planForm.price_yearly,
          is_active: planForm.is_active,
          is_available_for_new: planForm.is_available_for_new,
          sort_order: planForm.sort_order,
          quotas: planForm.quotas,
          trial_days: isTrial ? planForm.trial_days : undefined,
          billing_tiers: planForm.price_monthly > 0 ? planForm.billing_tiers : undefined,
          reason: planForm.reason || undefined,
        });
        setEditingPlan(null);
        setFeedback({ type: 'ok', text: `Paket ${editingPlan.code} berhasil diperbarui.` });
      }
      await loadData();
    } catch (err: any) {
      setFeedback({ type: 'err', text: err?.response?.data?.message || err?.message || 'Gagal menyimpan paket.' });
    } finally {
      setSaving(false);
    }
  };

  const handleDeletePlan = async (plan: CommercialPlan) => {
    if (!window.confirm(`Hapus permanen paket "${plan.name}" (${plan.code})? Tindakan ini tidak dapat dibatalkan.`)) {
      return;
    }
    setSaving(true);
    try {
      await apiClient.delete(`/platform/commercial/plans/${plan.id}`);
      setFeedback({ type: 'ok', text: `Paket ${plan.code} berhasil dihapus.` });
      await loadData();
    } catch (err: any) {
      setFeedback({ type: 'err', text: err?.response?.data?.message || err?.message || 'Gagal menghapus paket.' });
    } finally {
      setSaving(false);
    }
  };

  const handleSaveFeature = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!editingFeature) return;
    setSaving(true);
    try {
      await apiClient.put(`/platform/commercial/features/${editingFeature.id}`, featureForm);
      setEditingFeature(null);
      setFeedback({ type: 'ok', text: `Feature ${editingFeature.feature_key} berhasil diperbarui.` });
      await loadData();
    } catch (err: any) {
      setFeedback({ type: 'err', text: err?.response?.data?.message || 'Gagal memperbarui feature.' });
    } finally {
      setSaving(false);
    }
  };

  const handleSaveAddon = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!editingAddon) return;
    if (!window.confirm(`Simpan perubahan Add-on ${editingAddon.addon_code}? Invoice lama tidak akan berubah.`)) return;
    setSaving(true);
    try {
      await apiClient.put(`/platform/commercial/addons/${editingAddon.id}`, addonForm);
      setEditingAddon(null);
      setFeedback({ type: 'ok', text: `Add-on ${editingAddon.addon_code} berhasil diperbarui.` });
      await loadData();
    } catch (err: any) {
      setFeedback({ type: 'err', text: err?.response?.data?.message || 'Gagal memperbarui add-on.' });
    } finally {
      setSaving(false);
    }
  };

  const toggleFeatureInPlan = (planId: number, featureId: number) => {
    setMappingMatrix((prev) => {
      const current = prev[planId] ?? [];
      const exists = current.includes(featureId);
      return {
        ...prev,
        [planId]: exists ? current.filter((id) => id !== featureId) : [...current, featureId],
      };
    });
  };

  const handleSavePlanMapping = async (planId: number) => {
    const plan = plans.find((p) => p.id === planId);
    if (!window.confirm(`Simpan pemetaan feature untuk paket ${plan?.code ?? planId}?`)) return;
    setSaving(true);
    try {
      await apiClient.put(`/platform/commercial/plan-mapping/${planId}`, {
        feature_ids: mappingMatrix[planId] ?? [],
      });
      setFeedback({ type: 'ok', text: `Pemetaan feature paket ${plan?.code ?? ''} berhasil disimpan.` });
    } catch (err: any) {
      setFeedback({ type: 'err', text: err?.response?.data?.message || 'Gagal menyimpan pemetaan.' });
    } finally {
      setSaving(false);
    }
  };

  const sectionMeta: Record<CatalogSectionType, { title: string; desc: string; icon: React.ReactNode }> = {
    plans: { title: 'Subscription Plans', desc: 'Kelola harga bulanan/tahunan, urutan tampilan, kuota dasar, dan status paket langganan.', icon: <Layers className="w-5 h-5 text-teal-600" /> },
    features: { title: 'Feature Catalog', desc: 'Master daftar fitur SalamPOS berdasarkan modul, jenis (core/plan/addon/future), dan status implementasi.', icon: <Sliders className="w-5 h-5 text-teal-600" /> },
    core_features: { title: 'Fasilitas Dasar', desc: 'Pengelolaan dinamis Core Features yang aktif secara global untuk seluruh tenant.', icon: <ShieldCheck className="w-5 h-5 text-teal-600" /> },
    plan_mapping: { title: 'Plan Feature Mapping', desc: 'Atur hak fitur untuk paket Starter, Professional, Business, dan Enterprise melalui tabel plan_features.', icon: <ShieldCheck className="w-5 h-5 text-teal-600" /> },
    functional_addons: { title: 'Functional Add-ons', desc: 'Kelola harga, status jual, dependency, dan feature yang dibuka oleh 10 Functional Add-on.', icon: <PackagePlus className="w-5 h-5 text-teal-600" /> },
    capacity_addons: { title: 'Capacity Add-ons', desc: 'Kelola harga dan kesiapan metering untuk 8 Capacity Add-on (cabang, gudang, kasir, produk, dll.).', icon: <Gauge className="w-5 h-5 text-teal-600" /> },
  };

  const meta = sectionMeta[section];
  const filteredAddons = addons.filter((a) =>
    section === 'functional_addons' ? a.addon_type === 'functional' : a.addon_type === 'capacity'
  );
  const filteredFeatures = features.filter((f) => featureFilter === 'all' || f.feature_type === featureFilter);

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 bg-white p-5 rounded-xl border border-slate-200 shadow-sm">
        <div className="flex items-start gap-3">
          <div className="p-2.5 rounded-lg bg-teal-50 border border-teal-100">{meta.icon}</div>
          <div>
            <h1 className="text-xl font-bold text-slate-900">{meta.title}</h1>
            <p className="text-sm text-slate-500 mt-0.5">{meta.desc}</p>
          </div>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          {section === 'plans' && (
            <>
              <button
                type="button"
                onClick={() => setShowPlanHistory((v) => !v)}
                className={`min-h-[44px] inline-flex items-center gap-2 px-3.5 py-2 text-xs sm:text-sm font-semibold rounded-lg border cursor-pointer ${
                  showPlanHistory
                    ? 'bg-teal-600 text-white border-teal-600'
                    : 'border-slate-200 text-slate-700 hover:bg-slate-50'
                }`}
              >
                <History className="w-4 h-4" />
                {showPlanHistory ? 'Kembali ke Daftar Paket' : `Riwayat (${planHistory.length})`}
              </button>
              {isSuperAdmin && (
                <button
                  type="button"
                  onClick={openCreatePlanModal}
                  className="min-h-[44px] inline-flex items-center gap-2 px-3.5 py-2 text-xs sm:text-sm font-semibold rounded-lg bg-teal-600 text-white hover:bg-teal-700 cursor-pointer"
                >
                  <Plus className="w-4 h-4" />
                  Tambah Paket
                </button>
              )}
            </>
          )}
          <button
            type="button"
            onClick={loadData}
            className="min-h-[44px] inline-flex items-center gap-2 px-3.5 py-2 text-xs sm:text-sm font-semibold rounded-lg border border-slate-200 text-slate-700 hover:bg-slate-50 cursor-pointer"
          >
            <RefreshCw className="w-4 h-4" />
            Muat Ulang
          </button>
        </div>
      </div>

      {feedback && (
        <div className={`px-4 py-3 rounded-lg border text-sm font-medium flex items-center justify-between ${
          feedback.type === 'ok' ? 'bg-teal-50 border-teal-200 text-teal-800' : 'bg-rose-50 border-rose-200 text-rose-800'
        }`}>
          <span>{feedback.text}</span>
          <button type="button" onClick={() => setFeedback(null)}><X className="w-4 h-4" /></button>
        </div>
      )}

      {loading ? (
        <div className="bg-white rounded-xl border border-slate-200 p-12 text-center text-sm text-slate-500">Memuat data katalog...</div>
      ) : null}

      {/* SECTION: PLANS */}
      {!loading && section === 'plans' && !showPlanHistory && (
        <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
          {plans.map((p) => (
            <div key={p.id} className="bg-white rounded-xl border border-slate-200 p-5 shadow-sm flex flex-col justify-between space-y-4">
              <div>
                <div className="flex flex-wrap items-center justify-between gap-1.5">
                  <span className="text-xs font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-slate-100 text-slate-700">{p.code}</span>
                  <div className="flex flex-wrap items-center gap-1">
                    <span className={`text-[11px] font-semibold px-2 py-0.5 rounded-full ${p.is_active ? 'bg-teal-100 text-teal-800' : 'bg-slate-200 text-slate-600'}`}>
                      {p.is_active ? 'Aktif' : 'Nonaktif'}
                    </span>
                    <span className={`text-[11px] font-semibold px-2 py-0.5 rounded-full ${p.is_available_for_new ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'}`}>
                      {p.is_available_for_new ? 'Terbuka' : 'Tertutup (Lama Saja)'}
                    </span>
                  </div>
                </div>
                <h3 className="text-lg font-bold text-slate-900 mt-2">{p.name}</h3>
                <p className="text-xs text-slate-500 mt-1 line-clamp-2">{p.description || '—'}</p>

                <div className="mt-4 pt-3 border-t border-slate-100 space-y-1 tabular-nums">
                  <div className="flex justify-between text-sm">
                    <span className="text-slate-500">Bulanan</span>
                    <span className="font-bold text-slate-900">{fmtIdr(p.price_monthly)}</span>
                  </div>
                  <div className="flex justify-between text-sm">
                    <span className="text-slate-500">Tahunan</span>
                    <span className="font-bold text-teal-700">{fmtIdr(p.price_yearly)}</span>
                  </div>
                </div>

                <div className="mt-3 pt-3 border-t border-slate-100 text-xs text-slate-600 space-y-1 tabular-nums">
                  <div className="flex justify-between"><span>Cabang / Gudang</span><span>{p.quotas.max_branches} / {p.quotas.max_warehouses}</span></div>
                  <div className="flex justify-between"><span>Kasir / Produk</span><span>{p.quotas.max_cashiers} / {p.quotas.max_products || 'Unlimited'}</span></div>
                  {p.code.toUpperCase() === 'TRIAL' && (
                    <div className="flex justify-between"><span>Durasi Trial</span><span className="font-semibold text-teal-700">{p.trial_days ?? 30} hari</span></div>
                  )}
                  <div className="flex justify-between"><span>Grace Period</span><span>{p.quotas.grace_period_days} hari</span></div>
                  <div className="flex justify-between"><span>Feature Terpetakan</span><span className="font-semibold">{p.feature_ids.length} fitur</span></div>
                  <div className="flex justify-between"><span>Tenant Aktif</span><span className="font-semibold">{p.subscribers_count} toko</span></div>
                </div>
              </div>

              {isSuperAdmin && (
                <div className="flex items-center gap-2">
                  <button
                    type="button"
                    onClick={() => {
                      setCreatingPlan(false);
                      setEditingPlan(p);
                      setPlanForm({
                        code: p.code,
                        name: p.name,
                        description: p.description || '',
                        price_monthly: p.price_monthly,
                        price_yearly: p.price_yearly,
                        is_active: p.is_active,
                        is_available_for_new: Boolean(p.is_available_for_new),
                        sort_order: p.sort_order,
                        trial_days: p.trial_days ?? 30,
                        quotas: {
                          max_branches: p.quotas.max_branches,
                          max_warehouses: p.quotas.max_warehouses,
                          max_cashiers: p.quotas.max_cashiers,
                          max_staff: p.quotas.max_staff ?? 0,
                          max_products: p.quotas.max_products,
                          grace_period_days: p.quotas.grace_period_days,
                        },
                        billing_tiers: p.billing_tiers && p.billing_tiers.length > 0
                          ? p.billing_tiers.map((t) => ({ ...t }))
                          : DEFAULT_BILLING_TIERS.map((t) => ({ ...t })),
                        reason: '',
                      });
                    }}
                    className="flex-1 min-h-[44px] inline-flex items-center justify-center gap-2 px-3 py-2 text-sm font-semibold rounded-lg bg-teal-600 text-white hover:bg-teal-700 cursor-pointer"
                  >
                    <Edit3 className="w-4 h-4" />
                    Ubah Paket
                  </button>
                  {p.can_delete && (
                    <button
                      type="button"
                      disabled={saving}
                      onClick={() => handleDeletePlan(p)}
                      title={`Hapus paket ${p.code}`}
                      className="min-h-[44px] inline-flex items-center justify-center gap-1.5 px-3 py-2 text-sm font-semibold rounded-lg border border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100 disabled:opacity-50 cursor-pointer"
                    >
                      <Trash2 className="w-4 h-4" />
                      Hapus
                    </button>
                  )}
                </div>
              )}
            </div>
          ))}
        </div>
      )}

      {/* SECTION: PLAN CHANGE HISTORY */}
      {!loading && section === 'plans' && showPlanHistory && (
        <div className="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
          <div className="px-4 py-3 border-b border-slate-200 bg-slate-50 flex items-center justify-between">
            <h2 className="text-sm font-bold text-slate-900">Riwayat Perubahan Paket Langganan</h2>
            <span className="text-xs text-slate-500">{planHistory.length} catatan</span>
          </div>
          <div className="md:hidden divide-y divide-slate-100">
            {planHistory.length === 0 ? (
              <div className="px-4 py-10 text-center text-xs text-slate-500">
                Belum ada riwayat perubahan paket.
              </div>
            ) : (
              planHistory.map((item) => (
                <div key={item.id} className="p-3.5 space-y-1 text-xs">
                  <div className="flex items-center justify-between gap-2">
                    <span className="font-bold px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-[10px]">
                      {item.action}
                    </span>
                    <span className="text-[11px] text-slate-500 tabular-nums">{item.created_at}</span>
                  </div>
                  <div className="font-semibold text-slate-900">
                    {item.plan_code ? `${item.plan_code} — ` : ''}{item.plan_name || item.description}
                  </div>
                  <div className="text-[11px] text-slate-500">
                    Admin: <strong className="text-slate-700">{item.admin_name}</strong>
                  </div>
                  {item.reason && <div className="text-[11px] text-slate-600">Alasan: {item.reason}</div>}
                </div>
              ))
            )}
          </div>
          <div className="hidden md:block overflow-x-auto">
            <table className="w-full text-sm text-left">
              <thead className="bg-slate-50 text-slate-600 text-xs uppercase border-b border-slate-200">
                <tr>
                  <th className="px-4 py-3 font-bold">Waktu</th>
                  <th className="px-4 py-3 font-bold">Administrator</th>
                  <th className="px-4 py-3 font-bold">Perubahan &amp; Paket</th>
                  <th className="px-4 py-3 font-bold">Alasan</th>
                  <th className="px-4 py-3 font-bold">Ringkasan Sebelum → Sesudah</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {planHistory.length === 0 ? (
                  <tr>
                    <td colSpan={5} className="px-4 py-10 text-center text-slate-500">
                      Belum ada riwayat perubahan paket.
                    </td>
                  </tr>
                ) : (
                  planHistory.map((item) => (
                    <tr key={item.id} className="hover:bg-slate-50/70 align-top">
                      <td className="px-4 py-3 text-xs text-slate-500 whitespace-nowrap tabular-nums">{item.created_at}</td>
                      <td className="px-4 py-3 text-xs">
                        <div className="font-semibold text-slate-900">{item.admin_name}</div>
                        {item.admin_email && <div className="text-slate-500">{item.admin_email}</div>}
                      </td>
                      <td className="px-4 py-3 text-xs">
                        <span className="inline-block font-bold px-2 py-0.5 rounded bg-slate-100 text-slate-700 mb-1">
                          {item.action}
                        </span>
                        <div className="font-semibold text-slate-900">
                          {item.plan_code ? `${item.plan_code} — ` : ''}{item.plan_name || item.description}
                        </div>
                      </td>
                      <td className="px-4 py-3 text-xs text-slate-700 max-w-xs">{item.reason || '—'}</td>
                      <td className="px-4 py-3 text-xs text-slate-600 tabular-nums space-y-0.5">
                        {item.before && item.after ? (
                          <>
                            <div>
                              Harga/bln: <span className="text-slate-500">{fmtIdr(Number(item.before.price_monthly ?? 0))}</span> →{' '}
                              <strong className="text-slate-900">{fmtIdr(Number(item.after.price_monthly ?? 0))}</strong>
                            </div>
                            <div>
                              Status: <span className="text-slate-500">{item.before.is_active ? 'Aktif' : 'Nonaktif'}</span> →{' '}
                              <strong className="text-slate-900">{item.after.is_active ? 'Aktif' : 'Nonaktif'}</strong>
                              {' · '}
                              Baru: <span className="text-slate-500">{item.before.is_available_for_new ? 'Ya' : 'Tidak'}</span> →{' '}
                              <strong className="text-slate-900">{item.after.is_available_for_new ? 'Ya' : 'Tidak'}</strong>
                            </div>
                          </>
                        ) : item.after ? (
                          <div>
                            Dibuat: <strong>{fmtIdr(Number(item.after.price_monthly ?? 0))}/bln</strong> ·{' '}
                            {item.after.is_active ? 'Aktif' : 'Draft/Nonaktif'}
                          </div>
                        ) : (
                          <span className="text-slate-500">{item.description}</span>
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

      {/* SECTION: FEATURES */}
      {!loading && section === 'features' && (
        <div className="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
          <div className="p-3 sm:p-4 border-b border-slate-200 flex flex-wrap gap-1.5 sm:gap-2">
            {['all', 'core', 'plan', 'addon', 'future'].map((t) => (
              <button
                key={t}
                type="button"
                onClick={() => setFeatureFilter(t)}
                className={`min-h-[40px] px-3 py-1.5 rounded-lg text-xs font-semibold uppercase cursor-pointer ${
                  featureFilter === t ? 'bg-teal-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
                }`}
              >
                {t === 'all' ? `Semua (${features.length})` : t}
              </button>
            ))}
          </div>
          {/* Mobile Compact Feature List (< 768px) */}
          <div className="md:hidden divide-y divide-slate-100">
            {filteredFeatures.map((f) => (
              <div key={f.id} className="p-3.5 space-y-2 text-xs">
                <div className="flex items-start justify-between gap-2">
                  <div className="min-w-0 flex-1">
                    <div className="font-semibold text-slate-900">{f.name}</div>
                    <div className="font-mono text-[11px] text-slate-500 truncate">{f.feature_key}</div>
                  </div>
                  <span className={`px-2 py-0.5 rounded-full text-[10px] font-semibold shrink-0 ${
                    f.is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600'
                  }`}>
                    {f.is_active ? 'Aktif' : 'Nonaktif'}
                  </span>
                </div>
                <p className="text-[11px] text-slate-500">{f.description || '—'}</p>
                <div className="flex items-center justify-between gap-2 pt-0.5">
                  <div className="flex flex-wrap items-center gap-1.5">
                    <span className={`px-2 py-0.5 rounded text-[10px] font-semibold uppercase ${
                      f.feature_type === 'core' ? 'bg-teal-100 text-teal-800'
                        : f.feature_type === 'future' ? 'bg-amber-100 text-amber-800'
                        : f.feature_type === 'addon' ? 'bg-indigo-100 text-indigo-800'
                        : 'bg-sky-100 text-sky-800'
                    }`}>{f.feature_type}</span>
                    <span className="text-[11px] text-slate-500">{f.module_name || f.module_code}</span>
                  </div>
                  <button
                    type="button"
                    onClick={() => {
                      setEditingFeature(f);
                      setFeatureForm({ name: f.name, description: f.description || '', is_active: f.is_active });
                    }}
                    className="min-h-[44px] inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-lg border border-slate-200 text-slate-700 hover:bg-slate-100 shrink-0 cursor-pointer"
                  >
                    <Edit3 className="w-3.5 h-3.5" /> Edit
                  </button>
                </div>
              </div>
            ))}
          </div>
          <div className="hidden md:block overflow-x-auto">
            <table className="w-full text-sm text-left">
              <thead className="bg-slate-50 text-slate-600 text-xs uppercase border-b border-slate-200">
                <tr>
                  <th className="px-4 py-3">Feature Key</th>
                  <th className="px-4 py-3">Nama & Keterangan</th>
                  <th className="px-4 py-3">Modul</th>
                  <th className="px-4 py-3">Jenis</th>
                  <th className="px-4 py-3">Implementasi</th>
                  <th className="px-4 py-3">Status</th>
                  <th className="px-4 py-3 text-right">Aksi</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {filteredFeatures.map((f) => (
                  <tr key={f.id} className="hover:bg-slate-50">
                    <td className="px-4 py-3 font-mono text-xs text-slate-800">{f.feature_key}</td>
                    <td className="px-4 py-3">
                      <div className="font-semibold text-slate-900">{f.name}</div>
                      <div className="text-xs text-slate-500">{f.description || '—'}</div>
                    </td>
                    <td className="px-4 py-3 text-xs text-slate-600">{f.module_name || f.module_code}</td>
                    <td className="px-4 py-3">
                      <span className={`px-2 py-0.5 rounded text-xs font-semibold uppercase ${
                        f.feature_type === 'core' ? 'bg-teal-100 text-teal-800'
                          : f.feature_type === 'future' ? 'bg-amber-100 text-amber-800'
                          : f.feature_type === 'addon' ? 'bg-indigo-100 text-indigo-800'
                          : 'bg-sky-100 text-sky-800'
                      }`}>{f.feature_type}</span>
                    </td>
                    <td className="px-4 py-3 text-xs">
                      {f.implementation_status === 'implemented' ? 'Tersedia' : 'Planned (Future)'}
                    </td>
                    <td className="px-4 py-3">
                      <span className={`px-2 py-0.5 rounded-full text-xs font-semibold ${f.is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600'}`}>
                        {f.is_active ? 'Aktif' : 'Nonaktif'}
                      </span>
                    </td>
                    <td className="px-4 py-3 text-right">
                      <button
                        type="button"
                        onClick={() => {
                          setEditingFeature(f);
                          setFeatureForm({ name: f.name, description: f.description || '', is_active: f.is_active });
                        }}
                        className="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold rounded-lg border border-slate-200 text-slate-700 hover:bg-slate-100"
                      >
                        <Edit3 className="w-3.5 h-3.5" /> Edit
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* SECTION: PLAN MAPPING */}
      {!loading && section === 'plan_mapping' && (
        <div className="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
          <div className="p-3 sm:p-4 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div className="flex overflow-x-auto sm:flex-wrap gap-1.5 sm:gap-2 pb-1 sm:pb-0">
              {plans.map((p) => (
                <button
                  key={p.id}
                  type="button"
                  onClick={() => setSelectedPlanId(p.id)}
                  className={`min-h-[44px] px-3.5 py-2 rounded-lg text-xs sm:text-sm font-semibold whitespace-nowrap shrink-0 cursor-pointer ${
                    selectedPlanId === p.id ? 'bg-teal-600 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'
                  }`}
                >
                  {p.code} ({(mappingMatrix[p.id] ?? []).length})
                </button>
              ))}
            </div>
            {selectedPlanId && (
              <button
                type="button"
                disabled={saving}
                onClick={() => handleSavePlanMapping(selectedPlanId)}
                className="w-full sm:w-auto min-h-[44px] inline-flex items-center justify-center gap-2 px-4 py-2 rounded-lg bg-teal-600 text-white text-sm font-semibold hover:bg-teal-700 disabled:opacity-50 shrink-0 cursor-pointer"
              >
                <Check className="w-4 h-4" />
                Simpan Mapping Paket
              </button>
            )}
          </div>

          {/* Mobile: Package Selector + Compact Feature Mapping List (< 768px) */}
          <div className="md:hidden divide-y divide-slate-100">
            {features.map((f) => {
              const locked = f.feature_type === 'future' || !f.is_active;
              const checked = selectedPlanId
                ? (mappingMatrix[selectedPlanId] ?? []).includes(f.id) || f.is_core
                : false;
              return (
                <div
                  key={f.id}
                  className={`px-3.5 py-2.5 flex items-center justify-between gap-3 ${
                    locked ? 'bg-slate-50 opacity-60' : ''
                  }`}
                >
                  <div className="min-w-0 flex-1">
                    <div className="text-xs font-semibold text-slate-900 truncate">{f.name}</div>
                    <div className="flex items-center gap-1.5 mt-0.5">
                      <span className="font-mono text-[10px] text-slate-500 truncate">{f.feature_key}</span>
                      <span className="text-[10px] uppercase font-semibold px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 shrink-0">
                        {f.feature_type}
                      </span>
                    </div>
                  </div>
                  <div className="shrink-0">
                    {f.is_core ? (
                      <span
                        title="Core selalu aktif"
                        className="w-11 h-11 min-w-[44px] min-h-[44px] inline-flex items-center justify-center rounded-xl bg-teal-100 text-teal-700"
                      >
                        <Lock className="w-4 h-4" />
                      </span>
                    ) : (
                      <label className="w-11 h-11 min-w-[44px] min-h-[44px] inline-flex items-center justify-center cursor-pointer">
                        <input
                          type="checkbox"
                          disabled={locked || !selectedPlanId}
                          checked={checked}
                          onChange={() => selectedPlanId && toggleFeatureInPlan(selectedPlanId, f.id)}
                          className="w-5 h-5 accent-teal-600 rounded cursor-pointer disabled:cursor-not-allowed"
                        />
                      </label>
                    )}
                  </div>
                </div>
              );
            })}
          </div>

          <div className="hidden md:block overflow-x-auto">
            <table className="w-full text-sm text-left">
              <thead className="bg-slate-50 text-slate-600 text-xs uppercase border-b border-slate-200">
                <tr>
                  <th className="px-4 py-3">Feature</th>
                  <th className="px-4 py-3">Jenis</th>
                  {plans.map((p) => (
                    <th key={p.id} className="px-4 py-3 text-center">{p.code}</th>
                  ))}
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {features.map((f) => {
                  const locked = f.feature_type === 'future' || !f.is_active;
                  return (
                    <tr key={f.id} className={locked ? 'bg-slate-50 opacity-60' : 'hover:bg-slate-50'}>
                      <td className="px-4 py-2.5">
                        <div className="font-semibold text-slate-900">{f.name}</div>
                        <div className="font-mono text-xs text-slate-500">{f.feature_key}</div>
                      </td>
                      <td className="px-4 py-2.5 text-xs uppercase font-semibold text-slate-600">{f.feature_type}</td>
                      {plans.map((p) => {
                        const checked = (mappingMatrix[p.id] ?? []).includes(f.id) || f.is_core;
                        return (
                          <td key={p.id} className="px-4 py-2.5 text-center">
                            {f.is_core ? (
                              <span title="Core selalu aktif" className="inline-flex items-center justify-center w-5 h-5 rounded bg-teal-100 text-teal-700">
                                <Lock className="w-3 h-3" />
                              </span>
                            ) : (
                              <input
                                type="checkbox"
                                disabled={locked || p.id !== selectedPlanId}
                                checked={checked}
                                onChange={() => toggleFeatureInPlan(p.id, f.id)}
                                className="w-4 h-4 accent-teal-600 rounded cursor-pointer disabled:cursor-not-allowed"
                              />
                            )}
                          </td>
                        );
                      })}
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* SECTION: FUNCTIONAL & CAPACITY ADDONS */}
      {!loading && (section === 'functional_addons' || section === 'capacity_addons') && (
        <div className="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
          {/* Mobile Compact Add-on Cards (< 768px) */}
          <div className="md:hidden divide-y divide-slate-100">
            {filteredAddons.map((a) => (
              <div key={a.id} className="p-3.5 space-y-2 text-xs">
                <div className="flex items-start justify-between gap-2">
                  <div className="min-w-0 flex-1">
                    <div className="font-mono text-[11px] font-bold text-teal-700">{a.addon_code}</div>
                    <div className="text-[13px] font-bold text-slate-900">{a.name}</div>
                  </div>
                  <div className="flex flex-wrap gap-1 justify-end shrink-0">
                    <span className={`px-2 py-0.5 rounded-full text-[10px] font-semibold ${a.is_active ? 'bg-teal-100 text-teal-800' : 'bg-slate-200 text-slate-600'}`}>
                      {a.is_active ? 'Aktif' : 'Nonaktif'}
                    </span>
                    <span className={`px-2 py-0.5 rounded-full text-[10px] font-semibold ${a.is_sellable ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-700'}`}>
                      {a.is_sellable ? 'Dijual' : 'Tertutup'}
                    </span>
                  </div>
                </div>

                {a.description && <p className="text-[11px] text-slate-500">{a.description}</p>}

                <div className="grid grid-cols-2 gap-2 bg-slate-50 rounded-xl p-2.5 border border-slate-100 tabular-nums">
                  <div>
                    <div className="text-[10px] text-slate-400 font-bold uppercase">Bulanan</div>
                    <div className="font-bold text-slate-900">{fmtIdr(a.price_monthly)}</div>
                  </div>
                  <div className="text-right">
                    <div className="text-[10px] text-slate-400 font-bold uppercase">Tahunan</div>
                    <div className="font-bold text-teal-700">{fmtIdr(a.price_yearly)}</div>
                  </div>
                </div>

                <div className="flex items-center justify-between gap-2 pt-0.5">
                  <div className="min-w-0 flex-1">
                    {section === 'functional_addons' ? (
                      <div className="flex flex-wrap gap-1">
                        {a.features.map((f) => (
                          <span key={f.id} className="px-1.5 py-0.5 bg-slate-100 rounded font-mono text-[10px]">{f.feature_key}</span>
                        ))}
                      </div>
                    ) : (
                      <div className="font-mono text-[11px] text-slate-700">
                        {a.entitlement_key} <strong>(+{a.entitlement_value} {a.unit})</strong>
                      </div>
                    )}
                  </div>
                  <button
                    type="button"
                    onClick={() => {
                      setEditingAddon(a);
                      setAddonForm({
                        name: a.name,
                        description: a.description || '',
                        price_monthly: a.price_monthly,
                        price_yearly: a.price_yearly,
                        is_active: a.is_active,
                        is_sellable: a.is_sellable,
                      });
                    }}
                    className="min-h-[44px] inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-lg border border-slate-200 text-slate-700 hover:bg-slate-100 shrink-0 cursor-pointer"
                  >
                    <Edit3 className="w-3.5 h-3.5" /> Kelola
                  </button>
                </div>
              </div>
            ))}
          </div>

          <div className="hidden md:block overflow-x-auto">
            <table className="w-full text-sm text-left">
              <thead className="bg-slate-50 text-slate-600 text-xs uppercase border-b border-slate-200">
                <tr>
                  <th className="px-4 py-3">Kode & Nama</th>
                  <th className="px-4 py-3 whitespace-nowrap">Harga Bulanan</th>
                  <th className="px-4 py-3 whitespace-nowrap">Harga Tahunan</th>
                  <th className="px-4 py-3">{section === 'functional_addons' ? 'Feature & Dependency' : 'Entitlement & Metering'}</th>
                  <th className="px-4 py-3 min-w-[140px] whitespace-nowrap">Status</th>
                  <th className="px-4 py-3 text-right whitespace-nowrap">Aksi</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {filteredAddons.map((a) => (
                  <tr key={a.id} className="hover:bg-slate-50">
                    <td className="px-4 py-3">
                      <div className="font-mono text-xs font-bold text-teal-700">{a.addon_code}</div>
                      <div className="font-semibold text-slate-900">{a.name}</div>
                      <div className="text-xs text-slate-500">{a.description || '—'}</div>
                    </td>
                    <td className="px-4 py-3 font-semibold tabular-nums whitespace-nowrap">{fmtIdr(a.price_monthly)}</td>
                    <td className="px-4 py-3 font-semibold tabular-nums text-teal-700 whitespace-nowrap">{fmtIdr(a.price_yearly)}</td>
                    <td className="px-4 py-3 text-xs space-y-1">
                      {section === 'functional_addons' ? (
                        <>
                          <div className="flex flex-wrap gap-1">
                            {a.features.map((f) => (
                              <span key={f.id} className="px-1.5 py-0.5 bg-slate-100 rounded font-mono text-[11px]">{f.feature_key}</span>
                            ))}
                          </div>
                          {a.dependencies.length > 0 && (
                            <div className="text-amber-700 font-medium">
                              Requires: {a.dependencies.map((d) => d.required_addon_code).join(', ')}
                            </div>
                          )}
                        </>
                      ) : (
                        <>
                          <div className="font-mono">{a.entitlement_key} (+{a.entitlement_value} {a.unit})</div>
                          <span className={`inline-block px-2 py-0.5 rounded text-[11px] font-semibold ${
                            a.metering_ready ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'
                          }`}>
                            {a.metering_ready ? 'Metering Siap' : 'Belum Ada Metering'}
                          </span>
                        </>
                      )}
                    </td>
                    <td className="px-4 py-3 text-xs min-w-[140px] whitespace-nowrap space-y-1.5">
                      <div>
                        <span className={`inline-flex items-center px-2.5 py-0.5 rounded-full font-semibold whitespace-nowrap ${a.is_active ? 'bg-teal-100 text-teal-800' : 'bg-slate-200 text-slate-600'}`}>
                          {a.is_active ? 'Aktif' : 'Nonaktif'}
                        </span>
                      </div>
                      <div>
                        <span className={`inline-flex items-center px-2.5 py-0.5 rounded-full font-semibold whitespace-nowrap ${a.is_sellable ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-700'}`}>
                          {a.is_sellable ? 'Dapat Dijual' : 'Tidak Dijual'}
                        </span>
                      </div>
                    </td>
                    <td className="px-4 py-3 text-right whitespace-nowrap">
                      <button
                        type="button"
                        onClick={() => {
                          setEditingAddon(a);
                          setAddonForm({
                            name: a.name,
                            description: a.description || '',
                            price_monthly: a.price_monthly,
                            price_yearly: a.price_yearly,
                            is_active: a.is_active,
                            is_sellable: a.is_sellable,
                          });
                        }}
                        className="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold rounded-lg border border-slate-200 text-slate-700 hover:bg-slate-100"
                      >
                        <Edit3 className="w-3.5 h-3.5" /> Kelola
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* MODAL: CREATE / EDIT PLAN */}
      {(editingPlan || creatingPlan) && (() => {
        const activeCode = creatingPlan ? planForm.code.toUpperCase() : (editingPlan?.code.toUpperCase() || '');
        const isFreePlan = activeCode === 'FREE';
        const isTrialPlan = activeCode === 'TRIAL';
        const isZeroPriceSystemPlan = isFreePlan || isTrialPlan;

        return (
          <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-4">
            <form onSubmit={handleSavePlan} className="bg-white rounded-xl max-w-2xl w-full max-h-[90vh] flex flex-col shadow-xl overflow-hidden">
              <div className="flex items-center justify-between px-6 py-4 border-b border-slate-200">
                <h3 className="text-lg font-bold text-slate-900">
                  {creatingPlan ? 'Tambah Paket Langganan Baru' : `Edit Paket ${editingPlan?.code}`}
                </h3>
                <button type="button" onClick={() => { setEditingPlan(null); setCreatingPlan(false); }}>
                  <X className="w-5 h-5 text-slate-400" />
                </button>
              </div>

              <div className="p-6 space-y-4 overflow-y-auto">
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                  {creatingPlan && (
                    <div>
                      <label className="block text-xs font-semibold text-slate-700 mb-1">Kode Paket (Unik)</label>
                      <input
                        type="text"
                        required
                        value={planForm.code}
                        onChange={(e) => setPlanForm({ ...planForm, code: e.target.value.toUpperCase().replace(/[^A-Z0-9_-]/g, '') })}
                        placeholder="MISAL: GROWTH"
                        className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm font-mono uppercase"
                      />
                    </div>
                  )}
                  <div className={creatingPlan ? '' : 'sm:col-span-2'}>
                    <label className="block text-xs font-semibold text-slate-700 mb-1">Nama Paket</label>
                    <input
                      type="text"
                      required
                      value={planForm.name}
                      onChange={(e) => setPlanForm({ ...planForm, name: e.target.value })}
                      className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm"
                    />
                  </div>
                </div>

                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1">Deskripsi</label>
                  <textarea
                    rows={2}
                    value={planForm.description}
                    onChange={(e) => setPlanForm({ ...planForm, description: e.target.value })}
                    className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm"
                  />
                </div>

                {!isZeroPriceSystemPlan && (
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                      <label className="block text-xs font-semibold text-slate-700 mb-1">Harga Bulanan (Rp)</label>
                      <FormattedNumberInput
                        value={planForm.price_monthly}
                        onChange={(v: number) => setPlanForm({ ...planForm, price_monthly: v })}
                        className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm tabular-nums"
                      />
                    </div>
                    <div>
                      <label className="block text-xs font-semibold text-slate-700 mb-1">Harga Tahunan (Rp)</label>
                      <FormattedNumberInput
                        value={planForm.price_yearly}
                        onChange={(v: number) => setPlanForm({ ...planForm, price_yearly: v })}
                        className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm tabular-nums"
                      />
                    </div>
                  </div>
                )}

                <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 items-center pt-1">
                  <div>
                    <label className="block text-xs font-semibold text-slate-700 mb-1">Urutan Tampilan</label>
                    <input
                      type="number"
                      min={0}
                      value={planForm.sort_order}
                      onChange={(e) => setPlanForm({ ...planForm, sort_order: Number(e.target.value) })}
                      className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm tabular-nums"
                    />
                  </div>
                  <label className="inline-flex items-center gap-2 text-xs sm:text-sm font-semibold text-slate-700 sm:mt-5">
                    <input
                      type="checkbox"
                      disabled={isFreePlan}
                      checked={planForm.is_active}
                      onChange={(e) => setPlanForm({ ...planForm, is_active: e.target.checked })}
                      className="w-4 h-4 accent-teal-600 disabled:opacity-50"
                    />
                    <span>Paket Aktif {isFreePlan ? '(Terkunci)' : ''}</span>
                  </label>
                  <label className="inline-flex items-center gap-2 text-xs sm:text-sm font-semibold text-slate-700 sm:mt-5">
                    <input
                      type="checkbox"
                      checked={planForm.is_available_for_new}
                      onChange={(e) => setPlanForm({ ...planForm, is_available_for_new: e.target.checked })}
                      className="w-4 h-4 accent-teal-600"
                    />
                    <span>Tersedia Pelanggan Baru</span>
                  </label>
                </div>

                {/* Quotas Section */}
                <div className="border-t border-slate-200 pt-4">
                  <h4 className="text-xs font-bold uppercase tracking-wider text-slate-700 mb-2.5">
                    Batas Kuota &amp; Masa Tenggang
                  </h4>
                  <div className="grid grid-cols-2 sm:grid-cols-3 gap-3">
                    <div>
                      <label className="block text-xs font-semibold text-slate-600 mb-1">Maks. Cabang</label>
                      <input
                        type="number"
                        min={1}
                        value={planForm.quotas.max_branches}
                        onChange={(e) => setPlanForm({ ...planForm, quotas: { ...planForm.quotas, max_branches: Number(e.target.value) } })}
                        className="w-full px-3 py-1.5 border border-slate-300 rounded-lg text-sm tabular-nums"
                      />
                    </div>
                    <div>
                      <label className="block text-xs font-semibold text-slate-600 mb-1">Maks. Gudang</label>
                      <input
                        type="number"
                        min={1}
                        value={planForm.quotas.max_warehouses}
                        onChange={(e) => setPlanForm({ ...planForm, quotas: { ...planForm.quotas, max_warehouses: Number(e.target.value) } })}
                        className="w-full px-3 py-1.5 border border-slate-300 rounded-lg text-sm tabular-nums"
                      />
                    </div>
                    <div>
                      <label className="block text-xs font-semibold text-slate-600 mb-1">Maks. Kasir</label>
                      <input
                        type="number"
                        min={1}
                        value={planForm.quotas.max_cashiers}
                        onChange={(e) => setPlanForm({ ...planForm, quotas: { ...planForm.quotas, max_cashiers: Number(e.target.value) } })}
                        className="w-full px-3 py-1.5 border border-slate-300 rounded-lg text-sm tabular-nums"
                      />
                    </div>
                    <div>
                      <label className="block text-xs font-semibold text-slate-600 mb-1">Maks. Staf (0=∞)</label>
                      <input
                        type="number"
                        min={0}
                        value={planForm.quotas.max_staff}
                        onChange={(e) => setPlanForm({ ...planForm, quotas: { ...planForm.quotas, max_staff: Number(e.target.value) } })}
                        className="w-full px-3 py-1.5 border border-slate-300 rounded-lg text-sm tabular-nums"
                      />
                    </div>
                    <div>
                      <label className="block text-xs font-semibold text-slate-600 mb-1">Maks. Produk (0=∞)</label>
                      <input
                        type="number"
                        min={0}
                        value={planForm.quotas.max_products}
                        onChange={(e) => setPlanForm({ ...planForm, quotas: { ...planForm.quotas, max_products: Number(e.target.value) } })}
                        className="w-full px-3 py-1.5 border border-slate-300 rounded-lg text-sm tabular-nums"
                      />
                    </div>
                    {!isFreePlan && (
                      <div>
                        <label className="block text-xs font-semibold text-slate-600 mb-1">Grace Period (Hari)</label>
                        <input
                          type="number"
                          min={0}
                          max={60}
                          value={planForm.quotas.grace_period_days}
                          onChange={(e) => setPlanForm({ ...planForm, quotas: { ...planForm.quotas, grace_period_days: Number(e.target.value) } })}
                          className="w-full px-3 py-1.5 border border-slate-300 rounded-lg text-sm tabular-nums"
                        />
                      </div>
                    )}
                    {isTrialPlan && (
                      <div>
                        <label className="block text-xs font-semibold text-teal-700 mb-1">Durasi Trial (Hari)</label>
                        <input
                          type="number"
                          min={1}
                          max={365}
                          value={planForm.trial_days}
                          onChange={(e) => setPlanForm({ ...planForm, trial_days: Number(e.target.value) })}
                          className="w-full px-3 py-1.5 border border-teal-300 rounded-lg text-sm tabular-nums"
                        />
                      </div>
                    )}
                  </div>
                </div>

                {/* Info Skema Durasi */}
                {!isZeroPriceSystemPlan && planForm.price_monthly > 0 && (
                  <div className="border-t border-slate-200 pt-3 text-xs text-slate-600 bg-slate-50 rounded-lg p-3">
                    Durasi langganan resmi hanya <strong>Bulanan (1 Bulan)</strong> dan <strong>Tahunan (12 Bulan)</strong> menggunakan <em>Harga Bulanan</em> dan <em>Harga Tahunan</em> di atas tanpa potongan persen terpisah.
                  </div>
                )}

                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1">Alasan Perubahan (Audit Trail)</label>
                  <input
                    type="text"
                    value={planForm.reason}
                    onChange={(e) => setPlanForm({ ...planForm, reason: e.target.value })}
                    placeholder="Opsional: jelaskan alasan perubahan paket..."
                    className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm"
                  />
                </div>
              </div>

              <div className="flex justify-end gap-2 px-6 py-4 bg-slate-50 border-t border-slate-200">
                <button
                  type="button"
                  onClick={() => { setEditingPlan(null); setCreatingPlan(false); }}
                  className="px-4 py-2 text-sm font-semibold rounded-lg border border-slate-200 bg-white text-slate-700 cursor-pointer"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={saving}
                  className="px-4 py-2 text-sm font-semibold rounded-lg bg-teal-600 text-white hover:bg-teal-700 cursor-pointer"
                >
                  {saving ? 'Menyimpan...' : creatingPlan ? 'Buat Paket' : 'Simpan Perubahan'}
                </button>
              </div>
            </form>
          </div>
        );
      })()}

      {/* MODAL: EDIT FEATURE */}
      {editingFeature && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-3 sm:p-4 pb-[max(0.75rem,env(safe-area-inset-bottom,0px))]">
          <form onSubmit={handleSaveFeature} className="bg-white rounded-2xl max-w-md w-full max-h-[90dvh] flex flex-col overflow-hidden shadow-xl">
            <div className="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between shrink-0">
              <h3 className="text-base sm:text-lg font-bold text-slate-900">Edit Feature</h3>
              <button
                type="button"
                onClick={() => setEditingFeature(null)}
                aria-label="Tutup"
                className="w-11 h-11 min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100 cursor-pointer"
              >
                <X className="w-5 h-5" />
              </button>
            </div>
            <div className="p-5 space-y-3 overflow-y-auto flex-1 min-h-0">
              <div className="text-xs font-mono bg-slate-100 px-3 py-2 rounded text-slate-700 break-all">{editingFeature.feature_key}</div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Nama Feature</label>
                <input type="text" required value={featureForm.name} onChange={(e) => setFeatureForm({ ...featureForm, name: e.target.value })} className="w-full min-h-[44px] px-3 py-2 border border-slate-300 rounded-lg text-sm" />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Keterangan</label>
                <textarea rows={2} value={featureForm.description} onChange={(e) => setFeatureForm({ ...featureForm, description: e.target.value })} className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm" />
              </div>
              <label className="inline-flex items-center gap-2 min-h-[44px] text-sm font-semibold text-slate-700 cursor-pointer">
                <input
                  type="checkbox"
                  disabled={editingFeature.is_core || editingFeature.feature_type === 'future'}
                  checked={featureForm.is_active}
                  onChange={(e) => setFeatureForm({ ...featureForm, is_active: e.target.checked })}
                  className="w-4 h-4 accent-teal-600"
                />
                Status Aktif {editingFeature.is_core ? '(Core terkunci)' : editingFeature.feature_type === 'future' ? '(Future terkunci)' : ''}
              </label>
            </div>
            <div className="px-5 py-3.5 border-t border-slate-100 flex justify-end gap-2 shrink-0 bg-slate-50/70">
              <button type="button" onClick={() => setEditingFeature(null)} className="min-h-[44px] px-4 py-2 text-sm font-semibold rounded-lg border border-slate-200 bg-white text-slate-700 cursor-pointer">Batal</button>
              <button type="submit" disabled={saving} className="min-h-[44px] px-4 py-2 text-sm font-semibold rounded-lg bg-teal-600 text-white hover:bg-teal-700 cursor-pointer">Simpan</button>
            </div>
          </form>
        </div>
      )}

      {/* MODAL: EDIT ADDON */}
      {editingAddon && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-3 sm:p-4 pb-[max(0.75rem,env(safe-area-inset-bottom,0px))]">
          <form onSubmit={handleSaveAddon} className="bg-white rounded-2xl max-w-lg w-full max-h-[90dvh] flex flex-col overflow-hidden shadow-xl">
            <div className="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between shrink-0">
              <h3 className="text-base sm:text-lg font-bold text-slate-900 truncate">Kelola Add-on {editingAddon.addon_code}</h3>
              <button
                type="button"
                onClick={() => setEditingAddon(null)}
                aria-label="Tutup"
                className="w-11 h-11 min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100 cursor-pointer shrink-0"
              >
                <X className="w-5 h-5" />
              </button>
            </div>
            <div className="p-5 space-y-3 overflow-y-auto flex-1 min-h-0">
              {!editingAddon.implementation_ready && (
                <div className="p-3 rounded-lg bg-amber-50 border border-amber-200 text-xs text-amber-800">
                  Add-on ini belum memiliki implementasi/metering yang siap sehingga tidak dapat diaktifkan untuk penjualan.
                </div>
              )}
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Nama Produk</label>
                <input type="text" required value={addonForm.name} onChange={(e) => setAddonForm({ ...addonForm, name: e.target.value })} className="w-full min-h-[44px] px-3 py-2 border border-slate-300 rounded-lg text-sm" />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Deskripsi</label>
                <textarea rows={2} value={addonForm.description} onChange={(e) => setAddonForm({ ...addonForm, description: e.target.value })} className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm" />
              </div>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1">Harga Bulanan (Rp)</label>
                  <FormattedNumberInput value={addonForm.price_monthly} onChange={(v: number) => setAddonForm({ ...addonForm, price_monthly: v })} className="w-full min-h-[44px] px-3 py-2 border border-slate-300 rounded-lg text-sm tabular-nums" />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1">Harga Tahunan (Rp)</label>
                  <FormattedNumberInput value={addonForm.price_yearly} onChange={(v: number) => setAddonForm({ ...addonForm, price_yearly: v })} className="w-full min-h-[44px] px-3 py-2 border border-slate-300 rounded-lg text-sm tabular-nums" />
                </div>
              </div>
              <div className="flex flex-wrap gap-4 sm:gap-6 pt-1">
                <label className="inline-flex items-center gap-2 min-h-[44px] text-sm font-semibold text-slate-700 cursor-pointer">
                  <input type="checkbox" disabled={!editingAddon.implementation_ready} checked={addonForm.is_active} onChange={(e) => setAddonForm({ ...addonForm, is_active: e.target.checked })} className="w-4 h-4 accent-teal-600" />
                  Katalog Aktif
                </label>
                <label className="inline-flex items-center gap-2 min-h-[44px] text-sm font-semibold text-slate-700 cursor-pointer">
                  <input type="checkbox" disabled={!editingAddon.implementation_ready} checked={addonForm.is_sellable} onChange={(e) => setAddonForm({ ...addonForm, is_sellable: e.target.checked })} className="w-4 h-4 accent-teal-600" />
                  Dapat Dijual
                </label>
              </div>
            </div>
            <div className="px-5 py-3.5 border-t border-slate-100 flex justify-end gap-2 shrink-0 bg-slate-50/70">
              <button type="button" onClick={() => setEditingAddon(null)} className="min-h-[44px] px-4 py-2 text-sm font-semibold rounded-lg border border-slate-200 bg-white text-slate-700 cursor-pointer">Batal</button>
              <button type="submit" disabled={saving} className="min-h-[44px] px-4 py-2 text-sm font-semibold rounded-lg bg-teal-600 text-white hover:bg-teal-700 cursor-pointer">Simpan</button>
            </div>
          </form>
        </div>
      )}
    </div>
  );
};
