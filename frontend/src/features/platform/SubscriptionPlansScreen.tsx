import React, { useEffect, useState } from 'react';
import { apiClient } from '../../services/api/apiClient';
import { FormattedNumberInput } from '../../components/common/FormattedNumberInput';
import { Layers, Plus, Check, Zap, CheckCircle2, X, Clock, Percent } from 'lucide-react';

interface ModuleOption {
  id: number;
  code: string;
  name: string;
  description: string;
  is_core: boolean | number;
}

interface BillingTier {
  months: number;
  label: string;
  discount_type: 'percent' | 'fixed_price';
  discount_value: number;
  is_active: boolean;
  normal_price?: number;
  final_price?: number;
  savings_amount?: number;
  savings_percent?: number;
}

interface PlanItem {
  id: number;
  code: string;
  name: string;
  description: string;
  price_monthly: number;
  price_yearly: number;
  is_active: boolean;
  max_branches: number;
  max_cashiers: number;
  max_products: number;
  trial_days: number;
  grace_period_days: number;
  billing_tiers: BillingTier[];
  module_ids: number[];
  module_names: string[];
  features: string[];
  subscribers_count: number;
}

const formatThousand = (val: string | number) => {
  const digits = String(val).replace(/\D/g, '');
  if (!digits) return '0';
  return Number(digits).toLocaleString('id-ID');
};

const parseThousand = (val: string) => Number(val.replace(/\D/g, '') || 0);

const DEFAULT_TIERS: BillingTier[] = [
  { months: 1, label: 'Bulanan (1 Bulan)', discount_type: 'fixed_price', discount_value: 0, is_active: true },
  { months: 12, label: 'Tahunan (12 Bulan)', discount_type: 'fixed_price', discount_value: 0, is_active: true },
];

export const SubscriptionPlansScreen: React.FC = () => {
  const [plans, setPlans] = useState<PlanItem[]>([]);
  const [modules, setModules] = useState<ModuleOption[]>([]);
  const [loading, setLoading] = useState(true);
  const [feedback, setFeedback] = useState<string | null>(null);

  const [editingPlan, setEditingPlan] = useState<PlanItem | null>(null);
  const [isCreating, setIsCreating] = useState(false);
  const [saving, setSaving] = useState(false);

  const [formCode, setFormCode] = useState('');
  const [formName, setFormName] = useState('');
  const [formDesc, setFormDesc] = useState('');
  const [formPriceMonthly, setFormPriceMonthly] = useState('0');
  const [formMaxBranches, setFormMaxBranches] = useState('1');
  const [formMaxCashiers, setFormMaxCashiers] = useState('2');
  const [formMaxProducts, setFormMaxProducts] = useState('0');
  const [formTrialDays, setFormTrialDays] = useState('14');
  const [formGraceDays, setFormGraceDays] = useState('5');
  const [formTiers, setFormTiers] = useState<BillingTier[]>(DEFAULT_TIERS);
  const [selectedModuleIds, setSelectedModuleIds] = useState<number[]>([]);

  // Dynamic Add-On Pricing (Protected by Edit Lock)
  const [addonPricing, setAddonPricing] = useState({
    branch_monthly: 50000,
    cashier_monthly: 25000,
    product_500_monthly: 20000,
    is_active: true,
  });
  const [isEditingAddons, setIsEditingAddons] = useState(false);
  const [addonBranchInput, setAddonBranchInput] = useState('50.000');
  const [addonCashierInput, setAddonCashierInput] = useState('25.000');
  const [addonProductInput, setAddonProductInput] = useState('20.000');
  const [savingAddons, setSavingAddons] = useState(false);

  const loadData = async () => {
    setLoading(true);
    try {
      const [pRes, mRes, aRes]: any = await Promise.all([
        apiClient.get('/platform/plans'),
        apiClient.get('/platform/modules'),
        apiClient.get('/platform/addon-pricing'),
      ]);
      const pList = Array.isArray(pRes?.data) ? pRes.data : (pRes?.data?.data ?? []);
      const mList = Array.isArray(mRes?.data) ? mRes.data : (mRes?.data?.data ?? []);
      const aData = aRes?.data?.branch_monthly !== undefined ? aRes.data : aRes?.data?.data;
      setPlans(pList);
      setModules(mList);
      if (aData) {
        setAddonPricing(aData);
        setAddonBranchInput(formatThousand(Math.round(aData.branch_monthly)));
        setAddonCashierInput(formatThousand(Math.round(aData.cashier_monthly)));
        setAddonProductInput(formatThousand(Math.round(aData.product_500_monthly)));
      }
    } catch {
      // ignore
    } finally {
      setLoading(false);
    }
  };

  const handleSaveAddonPricing = async (e: React.FormEvent) => {
    e.preventDefault();
    setSavingAddons(true);
    try {
      await apiClient.put('/platform/addon-pricing', {
        branch_monthly: parseThousand(addonBranchInput),
        cashier_monthly: parseThousand(addonCashierInput),
        product_500_monthly: parseThousand(addonProductInput),
        is_active: true,
      });
      setIsEditingAddons(false);
      await loadData();
      setFeedback('Harga Add-On kuota berhasil diperbarui dan langsung berlaku di etalase tenant.');
      setTimeout(() => setFeedback(null), 4000);
    } finally {
      setSavingAddons(false);
    }
  };

  useEffect(() => {
    loadData();
  }, []);

  const openEditModal = (plan: PlanItem) => {
    setIsCreating(false);
    setEditingPlan(plan);
    setFormCode(plan.code);
    setFormName(plan.name);
    setFormDesc(plan.description);
    setFormPriceMonthly(formatThousand(Math.round(plan.price_monthly)));
    setFormMaxBranches(String(plan.max_branches));
    setFormMaxCashiers(String(plan.max_cashiers));
    setFormMaxProducts(String(plan.max_products ?? 0));
    setFormTrialDays(String(plan.trial_days ?? 14));
    setFormGraceDays(String(plan.grace_period_days ?? 5));
    setFormTiers(
      DEFAULT_TIERS.map((def) => {
        const found = plan.billing_tiers?.find((t) => t.months === def.months);
        return found ? { ...def, ...found, is_active: found.is_active ?? true } : def;
      })
    );
    setSelectedModuleIds(plan.module_ids ?? []);
  };

  const openCreateModal = () => {
    setIsCreating(true);
    setEditingPlan(null);
    setFormCode('');
    setFormName('');
    setFormDesc('');
    setFormPriceMonthly('150.000');
    setFormMaxBranches('1');
    setFormMaxCashiers('2');
    setFormMaxProducts('500');
    setFormTrialDays('14');
    setFormGraceDays('5');
    setFormTiers(DEFAULT_TIERS);
    setSelectedModuleIds(modules.filter((m) => Boolean(m.is_core)).map((m) => m.id));
  };

  const closeModal = () => {
    setIsCreating(false);
    setEditingPlan(null);
  };

  const toggleModule = (modId: number) => {
    setSelectedModuleIds((prev) =>
      prev.includes(modId) ? prev.filter((id) => id !== modId) : [...prev, modId]
    );
  };

  const updateTier = (months: number, patch: Partial<BillingTier>) => {
    setFormTiers((prev) =>
      prev.map((t) => (t.months === months ? { ...t, ...patch } : t))
    );
  };

  const computeTierPreview = (tier: BillingTier) => {
    const monthly = parseThousand(formPriceMonthly);
    const normal = monthly * tier.months;
    let final = normal;
    if (tier.months > 1) {
      if (tier.discount_type === 'fixed_price') {
        final = normal > 0 ? Math.min(normal, Math.max(0, tier.discount_value)) : Math.max(0, tier.discount_value);
      } else {
        const pct = Math.min(100, Math.max(0, tier.discount_value));
        final = Math.round(normal * (1 - pct / 100));
      }
    }
    const savings = Math.max(0, normal - final);
    const pct = normal > 0 ? Math.round((savings / normal) * 100) : 0;
    return { normal, final, savings, pct };
  };

  const handleSave = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    setFeedback(null);

    const selectedNames = modules
      .filter((m) => selectedModuleIds.includes(m.id))
      .map((m) => m.name);

    const yearlyTier = formTiers.find((t) => t.months === 12);
    const yearlyFinal = yearlyTier ? computeTierPreview(yearlyTier).final : parseThousand(formPriceMonthly) * 10;

    const payload = {
      code: formCode.trim().toUpperCase(),
      name: formName.trim(),
      description: formDesc.trim(),
      price_monthly: parseThousand(formPriceMonthly),
      price_yearly: yearlyFinal,
      max_branches: Math.max(1, Number(formMaxBranches) || 1),
      max_cashiers: Math.max(1, Number(formMaxCashiers) || 1),
      max_products: Math.max(0, Number(formMaxProducts) || 0),
      trial_days: Math.max(1, Math.min(365, Number(formTrialDays) || 14)),
      grace_period_days: Math.max(0, Math.min(60, Number(formGraceDays) || 0)),
      billing_tiers: formTiers.map((t) => ({
        months: t.months,
        discount_type: t.discount_type,
        discount_value: t.discount_value,
        is_active: t.months === 1 ? true : Boolean(t.is_active),
      })),
      module_ids: selectedModuleIds,
      features: selectedNames,
      is_active: true,
    };

    try {
      if (isCreating) {
        await apiClient.post('/platform/plans', payload);
        setFeedback(`Paket "${payload.name}" berhasil ditambahkan dengan ${selectedModuleIds.length} modul aktif.`);
      } else if (editingPlan) {
        await apiClient.put(`/platform/plans/${editingPlan.id}`, payload);
        setFeedback(`Parameter paket "${payload.name}" berhasil diperbarui.`);
      }
      closeModal();
      await loadData();
      setTimeout(() => setFeedback(null), 4000);
    } catch {
      setFeedback('Gagal menyimpan parameter paket langganan.');
    } finally {
      setSaving(false);
    }
  };

  const addOns = [
    {
      name: '+1 Cabang Tambahan',
      price: 'Rp 50.000 / bulan',
      description: 'Dapat ditambahkan per tenant melalui Detail Tenant 360° tanpa upgrade paket penuh.',
    },
    {
      name: '+1 Mesin Kasir / Pengguna',
      price: 'Rp 25.000 / bulan',
      description: 'Menambah slot kasir/operator aktif pada tenant tertentu melalui Detail 360°.',
    },
    {
      name: 'Add-On Modul Fitur Spesifik',
      price: 'Custom / bulan',
      description: 'Nyalakan modul tertentu (mis. Akuntansi SAK EMKM atau Omnichannel) khusus untuk 1 tenant.',
    },
  ];

  return (
    <div className="space-y-6 animate-fade-in">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-black text-slate-800 tracking-tight flex items-center space-x-2">
            <Layers className="w-6 h-6 text-[#0D9488]" />
            <span>Katalog Paket Langganan & Add-On Kuota</span>
          </h1>
          <p className="text-xs text-slate-500 mt-1">
            Atur harga bulanan, potongan periode (3/6/12 bulan), durasi uji coba, masa tenggang, dan centang modul nyata per paket.
          </p>
        </div>

        <button
          type="button"
          onClick={openCreateModal}
          className="px-4 py-2.5 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-bold flex items-center space-x-2 shadow-xs cursor-pointer w-fit"
        >
          <Plus className="w-4 h-4" />
          <span>Tambah Paket Baru</span>
        </button>
      </div>

      {feedback && (
        <div className="p-3 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl text-xs font-bold flex items-center space-x-2">
          <CheckCircle2 className="w-4 h-4 text-emerald-600" />
          <span>{feedback}</span>
        </div>
      )}

      {/* Plans Pricing Grid */}
      <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
        {!loading && plans.length === 0 && (
          <div className="md:col-span-3 p-8 bg-white rounded-2xl border border-slate-200 text-center text-xs text-slate-400">
            Belum ada paket langganan di database. Klik "Tambah Paket Baru" untuk membuat paket pertama.
          </div>
        )}
        {plans.map((p) => (
          <div
            key={p.id}
            className="bg-white rounded-3xl border border-slate-200 shadow-xs hover:border-teal-400 p-6 flex flex-col justify-between transition-all relative"
          >
            <div>
              <div className="flex items-center justify-between">
                <span className="px-2.5 py-0.5 rounded-full bg-teal-50 text-teal-800 font-mono text-[10px] font-bold">
                  {p.code}
                </span>
                <span className="text-[11px] font-bold text-slate-400 tabular-nums">
                  {p.subscribers_count} Tenant
                </span>
              </div>
              <h3 className="text-lg font-black text-slate-800 mt-2">{p.name}</h3>
              <p className="text-xs text-slate-500 mt-1 min-h-[32px]">{p.description}</p>

              <div className="mt-4 pt-4 border-t border-slate-100 flex items-baseline space-x-1">
                <span className="text-2xl font-black text-slate-900 tabular-nums">
                  Rp {Math.round(p.price_monthly).toLocaleString('id-ID')}
                </span>
                <span className="text-xs text-slate-400 font-semibold">/ bulan</span>
              </div>

              {p.price_monthly > 0 && p.billing_tiers?.some((t) => t.months > 1 && t.is_active !== false) && (
                <div className="mt-2 space-y-1 text-[11px] text-slate-600 bg-slate-50 p-2.5 rounded-xl border border-slate-100">
                  {p.billing_tiers
                    .filter((t) => t.months > 1 && t.is_active !== false)
                    .map((t) => (
                      <div key={t.months} className="flex items-center justify-between tabular-nums">
                        <span className="font-semibold">{t.label}:</span>
                        <span className="font-bold text-teal-800">
                          Rp {Math.round(t.final_price ?? 0).toLocaleString('id-ID')}
                          {(t.savings_percent ?? 0) > 0 && (
                            <span className="ml-1 text-[10px] text-emerald-700 font-extrabold">
                              (Hemat {t.savings_percent}%)
                            </span>
                          )}
                        </span>
                      </div>
                    ))}
                </div>
              )}

              <div className="mt-3 p-3 bg-slate-50 rounded-2xl grid grid-cols-3 gap-2 border border-slate-100 text-xs text-center">
                <div>
                  <p className="text-[10px] text-slate-400 font-bold uppercase">Cabang</p>
                  <p className="font-black text-slate-800 text-sm tabular-nums">{p.max_branches}</p>
                </div>
                <div className="border-x border-slate-200">
                  <p className="text-[10px] text-slate-400 font-bold uppercase">Kasir</p>
                  <p className="font-black text-slate-800 text-sm tabular-nums">{p.max_cashiers}</p>
                </div>
                <div>
                  <p className="text-[10px] text-slate-400 font-bold uppercase">Produk</p>
                  <p className="font-black text-slate-800 text-sm tabular-nums">
                    {p.max_products > 0 ? p.max_products.toLocaleString('id-ID') : '∞'}
                  </p>
                </div>
              </div>

              <div className="mt-2.5 grid grid-cols-2 gap-2 text-[11px] font-semibold">
                <div className="flex items-center space-x-1.5 text-teal-800 bg-teal-50 border border-teal-200 px-2.5 py-1.5 rounded-xl">
                  <Clock className="w-3.5 h-3.5 shrink-0" />
                  <span>Trial: {p.trial_days ?? 14} Hari</span>
                </div>
                <div className="flex items-center space-x-1.5 text-amber-800 bg-amber-50 border border-amber-200 px-2.5 py-1.5 rounded-xl">
                  <Clock className="w-3.5 h-3.5 shrink-0" />
                  <span>Grace: {p.grace_period_days ?? 5} Hari</span>
                </div>
              </div>

              <ul className="mt-4 space-y-2 text-xs text-slate-600">
                {(p.module_names?.length ? p.module_names : p.features).map((feat, idx) => (
                  <li key={idx} className="flex items-start space-x-2">
                    <Check className="w-4 h-4 text-teal-600 shrink-0 mt-0.5" />
                    <span>{feat}</span>
                  </li>
                ))}
              </ul>
            </div>

            <button
              type="button"
              onClick={() => openEditModal(p)}
              className="mt-6 w-full py-2.5 border border-slate-200 hover:border-teal-600 hover:text-teal-700 font-bold text-xs rounded-xl transition-all cursor-pointer"
            >
              Ubah Parameter & Modul Paket
            </button>
          </div>
        ))}
      </div>

      {/* Dynamic Add-On Pricing Section (Protected by Edit Lock) */}
      <div className="bg-white rounded-3xl border border-slate-200 shadow-xs p-6">
        <div className="border-b border-slate-100 pb-3 mb-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
          <div>
            <h3 className="text-base font-bold text-slate-800 flex items-center space-x-2">
              <Zap className="w-4 h-4 text-amber-500" />
              <span>Harga Add-On Kuota Fleksibel (Tersinkron ke Etalase Tenant)</span>
            </h3>
            <p className="text-xs text-slate-500">
              Harga bulanan per unit Add-On yang dapat ditambahkan tenant saat perpanjangan atau upgrade paket
            </p>
          </div>
          {!isEditingAddons ? (
            <button
              type="button"
              onClick={() => setIsEditingAddons(true)}
              className="px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-800 border border-slate-300 rounded-xl text-xs font-bold cursor-pointer w-fit"
            >
              Edit Harga Add-On
            </button>
          ) : (
            <button
              type="button"
              onClick={() => setIsEditingAddons(false)}
              className="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold cursor-pointer w-fit"
            >
              Batal Edit
            </button>
          )}
        </div>

        {!isEditingAddons ? (
          <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div className="p-4 bg-slate-50 rounded-2xl border border-slate-100">
              <p className="font-bold text-xs text-slate-800">+1 Cabang Tambahan</p>
              <p className="text-sm font-black text-teal-700 mt-1 tabular-nums">
                Rp {Math.round(addonPricing.branch_monthly).toLocaleString('id-ID')} / bulan
              </p>
              <p className="text-[11px] text-slate-500 mt-1.5">Membuka 1 slot cabang/outlet fisik tambahan.</p>
            </div>
            <div className="p-4 bg-slate-50 rounded-2xl border border-slate-100">
              <p className="font-bold text-xs text-slate-800">+1 Kasir / Operator</p>
              <p className="text-sm font-black text-teal-700 mt-1 tabular-nums">
                Rp {Math.round(addonPricing.cashier_monthly).toLocaleString('id-ID')} / bulan
              </p>
              <p className="text-[11px] text-slate-500 mt-1.5">Menambah 1 akun kasir/operator aktif.</p>
            </div>
            <div className="p-4 bg-slate-50 rounded-2xl border border-slate-100">
              <p className="font-bold text-xs text-slate-800">+500 Produk / SKU</p>
              <p className="text-sm font-black text-teal-700 mt-1 tabular-nums">
                Rp {Math.round(addonPricing.product_500_monthly).toLocaleString('id-ID')} / bulan
              </p>
              <p className="text-[11px] text-slate-500 mt-1.5">Menambah kapasitas katalog sebanyak 500 SKU.</p>
            </div>
          </div>
        ) : (
          <form onSubmit={handleSaveAddonPricing} className="space-y-4 text-xs">
            <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
              <div>
                <label className="block font-bold text-slate-700 mb-1">Harga +1 Cabang / Bulan (Rp)</label>
                <input
                  type="text"
                  required
                  value={addonBranchInput}
                  onChange={(e) => setAddonBranchInput(formatThousand(e.target.value))}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl font-bold tabular-nums"
                />
              </div>
              <div>
                <label className="block font-bold text-slate-700 mb-1">Harga +1 Kasir / Bulan (Rp)</label>
                <input
                  type="text"
                  required
                  value={addonCashierInput}
                  onChange={(e) => setAddonCashierInput(formatThousand(e.target.value))}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl font-bold tabular-nums"
                />
              </div>
              <div>
                <label className="block font-bold text-slate-700 mb-1">Harga +500 Produk / Bulan (Rp)</label>
                <input
                  type="text"
                  required
                  value={addonProductInput}
                  onChange={(e) => setAddonProductInput(formatThousand(e.target.value))}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl font-bold tabular-nums"
                />
              </div>
            </div>
            <div className="flex justify-end">
              <button
                type="submit"
                disabled={savingAddons}
                className="px-5 py-2.5 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl font-bold cursor-pointer disabled:opacity-50"
              >
                {savingAddons ? 'Menyimpan...' : 'Simpan Harga Add-On'}
              </button>
            </div>
          </form>
        )}
      </div>

      {/* Modal Create / Edit Plan */}
      {(isCreating || editingPlan) && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl shadow-2xl w-full max-w-2xl overflow-hidden border border-slate-200">
            <div className="p-4 border-b border-slate-100 flex items-center justify-between">
              <h3 className="font-bold text-sm text-slate-800">
                {isCreating ? 'Tambah Paket Langganan Baru' : `Ubah Parameter Paket: ${editingPlan?.name}`}
              </h3>
              <button
                type="button"
                onClick={closeModal}
                className="p-1 text-slate-400 hover:text-slate-600 cursor-pointer"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            <form onSubmit={handleSave} className="p-5 space-y-4 text-xs max-h-[82vh] overflow-y-auto">
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block font-bold text-slate-700 mb-1">Kode Paket</label>
                  <input
                    type="text"
                    required
                    disabled={!isCreating}
                    value={formCode}
                    onChange={(e) => setFormCode(e.target.value)}
                    placeholder="PRO"
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl font-mono uppercase disabled:bg-slate-100"
                  />
                </div>
                <div>
                  <label className="block font-bold text-slate-700 mb-1">Nama Paket</label>
                  <input
                    type="text"
                    required
                    value={formName}
                    onChange={(e) => setFormName(e.target.value)}
                    placeholder="Paket Pro Bisnis"
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl"
                  />
                </div>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="block font-bold text-slate-700 mb-1">Harga Dasar Bulanan (Rp)</label>
                  <input
                    type="text"
                    required
                    value={formPriceMonthly}
                    onChange={(e) => setFormPriceMonthly(formatThousand(e.target.value))}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl tabular-nums font-bold"
                  />
                </div>
                <div>
                  <label className="block font-bold text-slate-700 mb-1">Deskripsi Singkat</label>
                  <input
                    type="text"
                    value={formDesc}
                    onChange={(e) => setFormDesc(e.target.value)}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl"
                  />
                </div>
              </div>

              <div className="grid grid-cols-2 sm:grid-cols-5 gap-2.5">
                <div>
                  <label className="block font-bold text-slate-700 mb-1">Maks Cabang</label>
                  <FormattedNumberInput
                    min={1}
                    required
                    value={Number(formMaxBranches) || 0}
                    onChange={(val) => setFormMaxBranches(String(val))}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl tabular-nums"
                  />
                </div>
                <div>
                  <label className="block font-bold text-slate-700 mb-1">Maks Kasir</label>
                  <FormattedNumberInput
                    min={1}
                    required
                    value={Number(formMaxCashiers) || 0}
                    onChange={(val) => setFormMaxCashiers(String(val))}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl tabular-nums"
                  />
                </div>
                <div>
                  <label className="block font-bold text-slate-700 mb-1">Produk (0=∞)</label>
                  <FormattedNumberInput
                    min={0}
                    required
                    value={Number(formMaxProducts) || 0}
                    onChange={(val) => setFormMaxProducts(String(val))}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl tabular-nums"
                  />
                </div>
                <div>
                  <label className="block font-bold text-teal-800 mb-1">Uji Coba (Hr)</label>
                  <FormattedNumberInput
                    min={1}
                    max={365}
                    required
                    value={Number(formTrialDays) || 0}
                    onChange={(val) => setFormTrialDays(String(val))}
                    className="w-full px-3 py-2 border border-teal-200 bg-teal-50/40 rounded-xl tabular-nums font-bold text-teal-900"
                  />
                </div>
                <div>
                  <label className="block font-bold text-amber-800 mb-1">Grace (Hr)</label>
                  <FormattedNumberInput
                    min={0}
                    max={60}
                    required
                    value={Number(formGraceDays) || 0}
                    onChange={(val) => setFormGraceDays(String(val))}
                    className="w-full px-3 py-2 border border-amber-200 bg-amber-50/40 rounded-xl tabular-nums font-bold text-amber-900"
                  />
                </div>
              </div>

              {/* Dual-Mode Multi-Period Discount Table */}
              <div className="p-3.5 bg-slate-50 rounded-2xl border border-slate-200 space-y-2.5">
                <div className="flex items-center space-x-1.5 font-bold text-slate-800">
                  <Percent className="w-4 h-4 text-[#0D9488]" />
                  <span>Skema Potongan Periode Berlangganan (Dual Mode: % atau Harga Khusus Rp)</span>
                </div>
                <div className="space-y-2">
                  {formTiers
                    .filter((t) => t.months > 1)
                    .map((tier) => {
                      const prev = computeTierPreview(tier);
                      return (
                        <div
                          key={tier.months}
                          className={`grid grid-cols-1 sm:grid-cols-12 gap-2 items-center p-2.5 rounded-xl border transition-all ${
                            tier.is_active
                              ? 'bg-white border-slate-200'
                              : 'bg-slate-100/70 border-slate-200 opacity-60'
                          }`}
                        >
                          <label className="sm:col-span-3 flex items-center space-x-2 font-bold text-slate-800 cursor-pointer">
                            <input
                              type="checkbox"
                              checked={Boolean(tier.is_active)}
                              onChange={(e) => updateTier(tier.months, { is_active: e.target.checked })}
                              className="rounded border-slate-300 text-teal-600"
                            />
                            <span>{tier.label}</span>
                          </label>
                          <div className="sm:col-span-3">
                            <select
                              disabled={!tier.is_active}
                              value={tier.discount_type}
                              onChange={(e) =>
                                updateTier(tier.months, {
                                  discount_type: e.target.value as 'percent' | 'fixed_price',
                                  discount_value:
                                    e.target.value === 'fixed_price'
                                      ? prev.final
                                      : prev.pct,
                                })
                              }
                              className="w-full px-2 py-1.5 border border-slate-200 rounded-lg text-[11px] font-semibold bg-slate-50 disabled:opacity-50"
                            >
                              <option value="percent">Potongan (%)</option>
                              <option value="fixed_price">Harga Khusus (Rp)</option>
                            </select>
                          </div>
                          <div className="sm:col-span-2">
                            <input
                              type="text"
                              disabled={!tier.is_active}
                              value={
                                tier.discount_type === 'fixed_price'
                                  ? formatThousand(tier.discount_value)
                                  : String(tier.discount_value)
                              }
                              onChange={(e) =>
                                updateTier(tier.months, {
                                  discount_value:
                                    tier.discount_type === 'fixed_price'
                                      ? parseThousand(e.target.value)
                                      : Math.min(100, Math.max(0, Number(e.target.value.replace(/[^\d.]/g, '')) || 0)),
                                })
                              }
                              className="w-full px-2.5 py-1.5 border border-slate-200 rounded-lg tabular-nums font-bold text-right disabled:bg-slate-100"
                            />
                          </div>
                          <div className="sm:col-span-4 text-right tabular-nums">
                            {tier.is_active ? (
                              <>
                                <p className="font-black text-teal-800">
                                  Bayar: Rp {prev.final.toLocaleString('id-ID')}
                                </p>
                                <p className="text-[10px] text-emerald-700 font-semibold">
                                  Normal Rp {prev.normal.toLocaleString('id-ID')} · Hemat {prev.pct}%
                                </p>
                              </>
                            ) : (
                              <p className="text-[11px] font-bold text-slate-400">Non-Aktif (Disembunyikan)</p>
                            )}
                          </div>
                        </div>
                      );
                    })}
                </div>
              </div>

              {/* Real Module Checkboxes */}
              <div>
                <label className="block font-bold text-slate-700 mb-2">
                  Pilih Modul Fitur yang Termasuk dalam Paket ({selectedModuleIds.length} dipilih)
                </label>
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                  {modules.map((mod) => {
                    const checked = selectedModuleIds.includes(mod.id);
                    return (
                      <label
                        key={mod.id}
                        className={`p-2.5 rounded-xl border flex items-start space-x-2.5 cursor-pointer transition-all ${
                          checked
                            ? 'bg-teal-50/70 border-teal-400 text-teal-950'
                            : 'bg-slate-50 border-slate-200 text-slate-600 hover:bg-slate-100'
                        }`}
                      >
                        <input
                          type="checkbox"
                          checked={checked}
                          onChange={() => toggleModule(mod.id)}
                          className="mt-0.5 rounded border-slate-300 text-teal-600"
                        />
                        <div className="leading-tight">
                          <p className="font-bold text-xs flex items-center space-x-1.5">
                            <span>{mod.name}</span>
                            {Boolean(mod.is_core) && (
                              <span className="px-1.5 py-0.5 bg-teal-100 text-teal-800 rounded text-[9px] uppercase">
                                Inti
                              </span>
                            )}
                          </p>
                          <p className="text-[10px] text-slate-500 mt-0.5">{mod.description}</p>
                        </div>
                      </label>
                    );
                  })}
                </div>
              </div>

              <div className="flex justify-end space-x-2 pt-2 border-t border-slate-100">
                <button
                  type="button"
                  onClick={closeModal}
                  className="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl font-bold cursor-pointer"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={saving}
                  className="px-4 py-2 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl font-bold cursor-pointer disabled:opacity-50"
                >
                  {saving ? 'Menyimpan...' : 'Simpan Parameter Paket'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
