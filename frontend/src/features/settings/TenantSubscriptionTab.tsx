import React, { useCallback, useEffect, useState } from 'react';
import { apiClient } from '../../services/api/apiClient';
import { useExperienceStore } from '../../stores/useExperienceStore';
import {
  AlertTriangle,
  Check,
  CheckCircle2,
  Clock,
  CreditCard,
  Eye,
  Gauge,
  Layers,
  PackagePlus,
  Receipt,
  RefreshCw,
  ShieldCheck,
  Sparkles,
  Upload,
  X,
} from 'lucide-react';

type PortalTab = 'overview' | 'my_plan' | 'browse_addons' | 'active_addons' | 'invoices';

const fmtRp = (v: number) => `Rp${Math.round(v || 0).toLocaleString('id-ID')}`;

const fmtCapacityUnit = (unit?: string | null): string => {
  switch (unit) {
    case 'branch':
      return 'cabang';
    case 'warehouse':
      return 'gudang';
    case 'cashier':
      return 'kasir';
    case 'staff':
      return 'staf non-kasir';
    case 'product':
      return 'produk';
    case 'transaction':
      return 'transaksi';
    case 'request':
      return 'request API';
    default:
      return unit || 'unit';
  }
};
const fmtDate = (d: string | null | undefined) => (d ? String(d).slice(0, 10) : '—');

export const TenantSubscriptionTab: React.FC = () => {
  const [activeTab, setActiveTab] = useState<PortalTab>('overview');
  const [loading, setLoading] = useState(true);
  const [feedback, setFeedback] = useState<{ type: 'ok' | 'err'; text: string } | null>(null);

  const [overview, setOverview] = useState<any>(null);
  const [plans, setPlans] = useState<any[]>([]);
  const [addonsData, setAddonsData] = useState<any>(null);
  const [invoices, setInvoices] = useState<any[]>([]);
  const [paymentConfig, setPaymentConfig] = useState<any>(null);

  // Add-on Detail & Purchase modal
  const [detailAddon, setDetailAddon] = useState<any>(null);
  const [buyAddon, setBuyAddon] = useState<any>(null);
  const [buyCycle, setBuyCycle] = useState<'monthly' | 'yearly'>('monthly');
  const [buyQty, setBuyQty] = useState(1);
  const [buyPaymentMode, setBuyPaymentMode] = useState<'manual_transfer' | 'qris' | 'payment_gateway'>('manual_transfer');
  const [quote, setQuote] = useState<any>(null);
  const [quoting, setQuoting] = useState(false);
  const [submitting, setSubmitting] = useState(false);

  // Plan Renew / Upgrade modal
  const [planModal, setPlanModal] = useState<any>(null);
  const [planMonths, setPlanMonths] = useState(1);
  const [planPayMode, setPlanPayMode] = useState<'manual_transfer' | 'qris' | 'payment_gateway'>('manual_transfer');
  const [renewAddonsToo, setRenewAddonsToo] = useState(true);

  // Invoice detail & proof upload
  const [selectedInvoice, setSelectedInvoice] = useState<any>(null);
  const [proofSender, setProofSender] = useState('');
  const [proofBank, setProofBank] = useState('');
  const [proofFile, setProofFile] = useState<File | null>(null);

  const loadAll = useCallback(async () => {
    setLoading(true);
    try {
      const [ovRes, plansRes, addonsRes, invRes] = await Promise.all([
        apiClient.get('/saas/subscription-portal/overview'),
        apiClient.get('/saas/subscription-plans'),
        apiClient.get('/saas/subscription-portal/addons'),
        apiClient.get('/saas/invoices'),
      ]);
      setOverview(ovRes?.data ?? null);
      setPlans(Array.isArray(plansRes?.data) ? plansRes.data : []);
      setAddonsData(addonsRes?.data ?? null);
      setInvoices(invRes?.data?.invoices ?? []);
      setPaymentConfig(invRes?.data?.payment_config ?? null);
      useExperienceStore.getState().fetchConfiguration().catch(() => {});
    } catch (e: any) {
      setFeedback({
        type: 'err',
        text: e?.data?.detail || e?.data?.message || e?.message || e?.response?.data?.message || 'Gagal memuat portal langganan.',
      });
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    loadAll();
  }, [loadAll]);

  // Fetch backend quote whenever buyAddon, buyCycle, or buyQty changes
  useEffect(() => {
    if (!buyAddon) {
      setQuote(null);
      return;
    }
    setQuoting(true);
    apiClient
      .post('/saas/subscription-portal/addons/quote', {
        addon_code: buyAddon.addon_code,
        billing_cycle: buyCycle,
        quantity: buyAddon.addon_type === 'capacity' ? buyQty : 1,
      })
      .then((res: any) => setQuote(res?.data ?? null))
      .catch(() => setQuote(null))
      .finally(() => setQuoting(false));
  }, [buyAddon, buyCycle, buyQty]);

  const handleConfirmBuyAddon = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!buyAddon) return;
    setSubmitting(true);
    try {
      await apiClient.post('/saas/invoices/addons', {
        billing_cycle: buyCycle,
        payment_mode: buyPaymentMode,
        items: [
          {
            addon_code: buyAddon.addon_code,
            quantity: buyAddon.addon_type === 'capacity' ? buyQty : 1,
          },
        ],
      });
      setBuyAddon(null);
      setFeedback({ type: 'ok', text: `Tagihan untuk ${buyAddon.name} berhasil diterbitkan. Silakan selesaikan pembayaran.` });
      setActiveTab('invoices');
      await loadAll();
    } catch (err: any) {
      setFeedback({
        type: 'err',
        text: err?.data?.detail || err?.data?.message || err?.message || err?.response?.data?.message || 'Gagal membuat tagihan add-on.',
      });
    } finally {
      setSubmitting(false);
    }
  };

  const handleConfirmPlanPurchase = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!planModal) return;
    setSubmitting(true);
    try {
      await apiClient.post('/saas/invoices', {
        subscription_plan_id: planModal.id,
        duration_months: planMonths,
        payment_mode: planPayMode,
        renew_active_addons: renewAddonsToo,
      });
      setPlanModal(null);
      setFeedback({ type: 'ok', text: `Tagihan paket ${planModal.name} berhasil dibuat.` });
      setActiveTab('invoices');
      await loadAll();
    } catch (err: any) {
      setFeedback({
        type: 'err',
        text: err?.data?.detail || err?.data?.message || err?.message || err?.response?.data?.message || 'Gagal membuat tagihan paket.',
      });
    } finally {
      setSubmitting(false);
    }
  };

  const handleCancelInvoice = async (invoiceId: number) => {
    if (!window.confirm('Batalkan tagihan ini? Langganan atau add-on yang sedang aktif tidak akan terganggu.')) return;
    try {
      await apiClient.post(`/saas/invoices/${invoiceId}/cancel`, { reason: 'Dibatalkan oleh toko' });
      setSelectedInvoice(null);
      setFeedback({ type: 'ok', text: 'Tagihan berhasil dibatalkan.' });
      await loadAll();
    } catch (err: any) {
      setFeedback({
        type: 'err',
        text: err?.data?.detail || err?.data?.message || err?.message || err?.response?.data?.message || 'Gagal membatalkan tagihan.',
      });
    }
  };

  const handleUploadProof = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!selectedInvoice || !proofFile) return;
    setSubmitting(true);
    try {
      const fd = new FormData();
      fd.append('sender_name', proofSender);
      fd.append('sender_bank', proofBank);
      fd.append('proof', proofFile);
      await apiClient.post(`/saas/invoices/${selectedInvoice.id}/upload-proof`, fd);
      setSelectedInvoice(null);
      setProofSender('');
      setProofBank('');
      setProofFile(null);
      setFeedback({ type: 'ok', text: 'Bukti pembayaran berhasil dikirim dan menunggu verifikasi tim platform.' });
      await loadAll();
    } catch (err: any) {
      setFeedback({
        type: 'err',
        text: err?.data?.detail || err?.data?.message || err?.message || err?.response?.data?.message || 'Gagal mengunggah bukti pembayaran.',
      });
    } finally {
      setSubmitting(false);
    }
  };

  const effective = overview?.effective;
  const details = overview?.details;
  const tenantAddons: any[] = overview?.tenant_addons ?? [];
  const counts = overview?.summary_counts ?? { active_functional_addons: 0, active_capacity_addons: 0, unpaid_invoices: 0 };
  const warnings: any[] = overview?.warnings ?? [];
  const currentPlan = plans.find((p) => p.code === effective?.plan?.code) ?? null;
  const purchasablePlans = plans.filter(
    (p) => p.code !== 'FREE' && p.code !== 'TRIAL' && Number(p.price_monthly || 0) > 0
  );
  const isFreePlan = effective?.plan?.code === 'FREE';
  const isTrialPlan = effective?.plan?.code === 'TRIAL';
  const canRenewCurrentPlan = Boolean(currentPlan && !isFreePlan && !isTrialPlan && Number(currentPlan.price_monthly || 0) > 0);

  const tabs: Array<{ id: PortalTab; label: string; icon: React.ReactNode }> = [
    { id: 'overview', label: 'Ringkasan', icon: <Sparkles className="w-4 h-4" /> },
    { id: 'my_plan', label: 'Paket Saya', icon: <Layers className="w-4 h-4" /> },
    { id: 'browse_addons', label: 'Jelajahi Add-on', icon: <PackagePlus className="w-4 h-4" /> },
    { id: 'active_addons', label: 'Add-on Aktif', icon: <ShieldCheck className="w-4 h-4" /> },
    { id: 'invoices', label: `Invoice & Pembayaran${counts.unpaid_invoices > 0 ? ` (${counts.unpaid_invoices})` : ''}`, icon: <Receipt className="w-4 h-4" /> },
  ];

  const addonFeaturesFromSources = Object.values(details?.features ?? {}).filter(
    (f: any) => f.enabled && (f.sources ?? []).some((s: any) => s.source === 'addon' || s.source === 'override')
  ) as any[];

  return (
    <div className="space-y-6 font-sans">
      {/* Navigation Tabs */}
      <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
        <div className="flex flex-wrap gap-2">
          {tabs.map((t) => (
            <button
              key={t.id}
              type="button"
              onClick={() => setActiveTab(t.id)}
              className={`inline-flex items-center gap-2 px-3.5 py-2 rounded-lg text-sm font-semibold transition ${
                activeTab === t.id
                  ? 'bg-teal-600 text-white shadow-sm'
                  : 'bg-slate-100 text-slate-700 hover:bg-slate-200'
              }`}
            >
              {t.icon}
              {t.label}
            </button>
          ))}
        </div>
        <button
          type="button"
          onClick={loadAll}
          className="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50"
        >
          <RefreshCw className="w-3.5 h-3.5" /> Muat Ulang
        </button>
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
        <div className="bg-white rounded-xl border border-slate-200 p-12 text-center text-sm text-slate-500">
          Memuat informasi langganan toko...
        </div>
      ) : null}

      {/* TAB 1: RINGKASAN */}
      {!loading && activeTab === 'overview' && effective && (
        <div className="space-y-5">
          {warnings.length > 0 && (
            <div className="space-y-2">
              {warnings.map((w, idx) => (
                <div
                  key={idx}
                  className={`p-3.5 rounded-xl border flex items-start gap-3 text-sm ${
                    w.level === 'danger'
                      ? 'bg-rose-50 border-rose-200 text-rose-800'
                      : w.level === 'warning'
                      ? 'bg-amber-50 border-amber-200 text-amber-800'
                      : 'bg-sky-50 border-sky-200 text-sky-800'
                  }`}
                >
                  <AlertTriangle className="w-4 h-4 shrink-0 mt-0.5" />
                  <span>{w.message}</span>
                </div>
              ))}
            </div>
          )}

          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
            <div className="bg-white p-5 rounded-xl border border-slate-200 shadow-sm">
              <div className="text-xs text-slate-500">Paket Aktif</div>
              <div className="text-xl font-bold text-slate-900 mt-1">{effective.plan?.name ?? 'Belum Berlangganan'}</div>
              <div className="mt-2 inline-block px-2 py-0.5 rounded-full text-xs font-semibold uppercase bg-teal-100 text-teal-800">
                {effective.lifecycle_state}
              </div>
            </div>

            <div className="bg-white p-5 rounded-xl border border-slate-200 shadow-sm tabular-nums">
              <div className="text-xs text-slate-500">Masa Berlaku</div>
              {isFreePlan ? (
                <>
                  <div className="text-sm font-semibold text-teal-700 mt-1">Permanen (Aktif Selamanya)</div>
                  <div className="text-xs text-slate-500 mt-2">
                    Paket Free tidak memiliki masa kedaluwarsa. Upgrade kapan saja sesuai kebutuhan.
                  </div>
                </>
              ) : (
                <>
                  <div className="text-sm font-semibold text-slate-800 mt-1">
                    {fmtDate(effective.plan?.start_date)} s/d {fmtDate(effective.plan?.end_date)}
                  </div>
                  <div className="text-xs text-slate-500 mt-2">
                    Sisa waktu: <span className="font-bold text-slate-900">{effective.days_remaining ?? '—'} hari</span> · Masa tenggang: {effective.grace_period_days} hari
                  </div>
                </>
              )}
            </div>

            <div className="bg-white p-5 rounded-xl border border-slate-200 shadow-sm tabular-nums">
              <div className="text-xs text-slate-500">Add-on Aktif</div>
              <div className="text-xl font-bold text-teal-700 mt-1">
                {counts.active_functional_addons + counts.active_capacity_addons} Add-on
              </div>
              <div className="text-xs text-slate-500 mt-2">
                {counts.active_functional_addons} Fitur Tambahan · {counts.active_capacity_addons} Kapasitas
              </div>
            </div>

            <div className="bg-white p-5 rounded-xl border border-slate-200 shadow-sm tabular-nums">
              <div className="text-xs text-slate-500">Pembayaran Terakhir</div>
              {overview?.last_invoice ? (
                <>
                  <div className="text-base font-bold text-slate-900 mt-1">{fmtRp(overview.last_invoice.total_payable)}</div>
                  <div className="text-xs text-slate-500 mt-2">
                    {overview.last_invoice.invoice_number} · <span className="uppercase font-semibold">{overview.last_invoice.status}</span>
                  </div>
                </>
              ) : (
                <div className="text-sm text-slate-400 mt-2">Belum ada transaksi</div>
              )}
            </div>
          </div>

          <div className="flex flex-wrap gap-3">
            {canRenewCurrentPlan ? (
              <button
                type="button"
                onClick={() => {
                  setPlanModal(currentPlan);
                  setPlanMonths(1);
                }}
                className="px-4 py-2.5 rounded-lg bg-teal-600 text-white text-sm font-semibold hover:bg-teal-700"
              >
                Perpanjang Paket Sekarang
              </button>
            ) : (
              <button
                type="button"
                onClick={() => setActiveTab('my_plan')}
                className="px-4 py-2.5 rounded-lg bg-teal-600 text-white text-sm font-semibold hover:bg-teal-700"
              >
                Upgrade Paket Berbayar
              </button>
            )}
            <button
              type="button"
              onClick={() => setActiveTab('browse_addons')}
              className="px-4 py-2.5 rounded-lg border border-teal-600 text-teal-700 text-sm font-semibold hover:bg-teal-50"
            >
              Jelajahi Add-on Tanpa Upgrade Paket
            </button>
          </div>
        </div>
      )}

      {/* TAB 2: PAKET SAYA */}
      {!loading && activeTab === 'my_plan' && (
        <div className="space-y-6">
          {currentPlan && (
            <div className="bg-white rounded-xl border border-teal-200 p-6 shadow-sm space-y-4">
              <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                  <span className="text-xs font-bold uppercase px-2.5 py-0.5 rounded-full bg-teal-100 text-teal-800">Paket Saat Ini</span>
                  <h2 className="text-2xl font-bold text-slate-900 mt-2">{currentPlan.name}</h2>
                  <p className="text-sm text-slate-500">{currentPlan.description}</p>
                </div>
                <div className="text-left sm:text-right tabular-nums">
                  <div className="text-xl font-bold text-teal-700">
                    {isFreePlan ? 'Gratis Permanen' : isTrialPlan ? 'Gratis 30 Hari' : `${fmtRp(currentPlan.price_monthly)}/bulan`}
                  </div>
                  {!isFreePlan && !isTrialPlan && currentPlan.price_yearly > 0 && (
                    <div className="text-xs text-slate-500">atau {fmtRp(currentPlan.price_yearly)}/tahun</div>
                  )}
                  {canRenewCurrentPlan && (
                    <button
                      type="button"
                      onClick={() => {
                        setPlanModal(currentPlan);
                        setPlanMonths(1);
                      }}
                      className="mt-3 px-4 py-2 rounded-lg bg-teal-600 text-white text-sm font-semibold hover:bg-teal-700"
                    >
                      Perpanjang Paket
                    </button>
                  )}
                </div>
              </div>

              <div className="grid grid-cols-2 sm:grid-cols-4 gap-3 pt-4 border-t border-slate-100 text-sm tabular-nums">
                <div><span className="text-xs text-slate-500 block">Cabang Dasar</span><span className="font-bold">{currentPlan.max_branches}</span></div>
                <div><span className="text-xs text-slate-500 block">Gudang Dasar</span><span className="font-bold">{currentPlan.max_warehouses}</span></div>
                <div><span className="text-xs text-slate-500 block">Kasir Dasar</span><span className="font-bold">{currentPlan.max_cashiers}</span></div>
                <div><span className="text-xs text-slate-500 block">Produk Dasar</span><span className="font-bold">{currentPlan.max_products || 'Unlimited'}</span></div>
              </div>

              {addonFeaturesFromSources.length > 0 && (
                <div className="pt-4 border-t border-slate-100">
                  <div className="text-xs font-bold text-slate-700 uppercase mb-2">Fitur Tambahan dari Add-on / Kebijakan Khusus</div>
                  <div className="flex flex-wrap gap-2">
                    {addonFeaturesFromSources.map((f: any) => (
                      <span key={f.feature_key} className="px-2.5 py-1 rounded-full bg-indigo-50 border border-indigo-200 text-indigo-800 text-xs font-semibold">
                        + {f.name}
                      </span>
                    ))}
                  </div>
                </div>
              )}
            </div>
          )}

          <div>
            <h3 className="text-base font-bold text-slate-900 mb-3">Perbandingan & Pilihan Paket</h3>
            <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
              {purchasablePlans.map((p) => {
                const isCurrent = p.code === effective?.plan?.code;
                return (
                  <div key={p.id} className={`bg-white rounded-xl border p-5 flex flex-col justify-between space-y-4 ${isCurrent ? 'border-teal-500 ring-1 ring-teal-500' : 'border-slate-200'}`}>
                    <div>
                      <div className="flex items-center justify-between">
                        <span className="text-xs font-bold uppercase text-slate-500">{p.code}</span>
                        {isCurrent && <span className="text-xs font-semibold px-2 py-0.5 rounded bg-teal-100 text-teal-800">Aktif</span>}
                      </div>
                      <h4 className="text-lg font-bold text-slate-900 mt-1">{p.name}</h4>
                      <div className="text-lg font-bold text-teal-700 tabular-nums mt-2">{fmtRp(p.price_monthly)}<span className="text-xs font-normal text-slate-500">/bulan</span></div>
                      <ul className="mt-4 space-y-1.5 text-xs text-slate-600">
                        {(p.mapped_features ?? p.module_names ?? []).slice(0, 8).map((fname: string, idx: number) => (
                          <li key={idx} className="flex items-start gap-1.5">
                            <Check className="w-3.5 h-3.5 text-teal-600 shrink-0 mt-0.5" />
                            <span>{fname}</span>
                          </li>
                        ))}
                      </ul>
                    </div>
                    <button
                      type="button"
                      onClick={() => {
                        setPlanModal(p);
                        setPlanMonths(1);
                      }}
                      className={`w-full py-2 rounded-lg text-sm font-semibold ${
                        isCurrent ? 'bg-teal-50 text-teal-700 border border-teal-200 hover:bg-teal-100' : 'bg-teal-600 text-white hover:bg-teal-700'
                      }`}
                    >
                      {isCurrent ? 'Perpanjang Paket Ini' : 'Pilih / Upgrade Paket'}
                    </button>
                  </div>
                );
              })}
            </div>
          </div>
        </div>
      )}

      {/* TAB 3: JELAJAHI ADD-ON */}
      {!loading && activeTab === 'browse_addons' && addonsData && (
        <div className="space-y-8">
          {addonsData.proration?.is_prorated && (
            <div className="p-4 rounded-xl bg-teal-50 border border-teal-200 text-sm text-teal-900">
              Pembelian add-on di tengah periode berjalan akan dihitung <strong>secara prorata</strong> menyesuaikan sisa masa aktif paket Anda hingga <strong>{fmtDate(addonsData.proration.period_end)}</strong>.
            </div>
          )}

          {/* Functional Add-ons */}
          <div className="space-y-3">
            <div>
              <h3 className="text-lg font-bold text-slate-900 flex items-center gap-2">
                <PackagePlus className="w-5 h-5 text-teal-600" />
                Add-on Fitur Bisnis (Functional Add-ons)
              </h3>
              <p className="text-xs text-slate-500">Aktifkan kemampuan bisnis tambahan tanpa perlu mengganti paket langganan Anda.</p>
            </div>
            <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
              {(addonsData.functional_addons ?? []).map((a: any) => (
                <div key={a.id} className="bg-white rounded-xl border border-slate-200 p-5 shadow-sm flex flex-col justify-between space-y-4">
                  <div>
                    <div className="flex items-center justify-between gap-2">
                      <span className="text-xs font-bold text-teal-700">{a.addon_code}</span>
                      {a.already_active ? (
                        <span className="px-2 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800">Sudah Aktif</span>
                      ) : a.can_purchase ? (
                        <span className="px-2 py-0.5 rounded-full text-xs font-semibold bg-teal-100 text-teal-800">Tersedia</span>
                      ) : (
                        <span className="px-2 py-0.5 rounded-full text-xs font-semibold bg-slate-200 text-slate-600">Belum Tersedia</span>
                      )}
                    </div>
                    <h4 className="text-base font-bold text-slate-900 mt-1">{a.name}</h4>
                    <p className="text-xs text-slate-500 mt-1">{a.description}</p>
                    <div className="mt-3 text-sm font-bold text-slate-900 tabular-nums">
                      {a.is_sellable ? `${fmtRp(a.price_monthly)}/bulan` : 'Belum tersedia untuk dibeli'}
                    </div>
                    {a.required_addons?.length > 0 && (
                      <div className="mt-2 text-xs text-amber-700 font-medium">
                        Memerlukan: {a.required_addons.map((r: any) => r.addon_name || r.addon_code).join(', ')}
                      </div>
                    )}
                    {a.unavailable_reason && !a.already_active && (
                      <div className="mt-1 text-xs text-rose-600">{a.unavailable_reason}</div>
                    )}
                  </div>
                  <div className="flex gap-2">
                    <button
                      type="button"
                      onClick={() => setDetailAddon(a)}
                      className="flex-1 py-2 rounded-lg border border-slate-200 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    >
                      Detail
                    </button>
                    {a.can_purchase && !a.already_active && (
                      <button
                        type="button"
                        onClick={() => {
                          setBuyAddon(a);
                          setBuyCycle(addonsData.proration?.default_cycle || 'monthly');
                          setBuyQty(1);
                        }}
                        className="flex-1 py-2 rounded-lg bg-teal-600 text-white text-xs font-semibold hover:bg-teal-700"
                      >
                        Beli
                      </button>
                    )}
                  </div>
                </div>
              ))}
            </div>
          </div>

          {/* Capacity Add-ons */}
          <div className="space-y-3">
            <div>
              <h3 className="text-lg font-bold text-slate-900 flex items-center gap-2">
                <Gauge className="w-5 h-5 text-teal-600" />
                Add-on Tambahan Kapasitas (Capacity Add-ons)
              </h3>
              <p className="text-xs text-slate-500">Tambah batas cabang, gudang, kasir, atau produk. Pembelian kapasitas tidak membuka fitur tambahan berbayar.</p>
            </div>
            <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
              {(addonsData.capacity_addons ?? []).map((a: any) => (
                <div key={a.id} className="bg-white rounded-xl border border-slate-200 p-5 shadow-sm flex flex-col justify-between space-y-4">
                  <div>
                    <div className="flex items-center justify-between gap-2">
                      <span className="text-xs font-bold text-slate-500">{a.addon_code}</span>
                      <span className={`px-2 py-0.5 rounded-full text-xs font-semibold ${
                        a.can_purchase ? 'bg-teal-100 text-teal-800' : 'bg-slate-200 text-slate-600'
                      }`}>
                        {a.can_purchase ? 'Tersedia' : 'Belum Tersedia'}
                      </span>
                    </div>
                    <h4 className="text-base font-bold text-slate-900 mt-1">{a.name}</h4>
                    <div className="text-xs text-slate-600 mt-1">
                      +{Math.round(a.capacity_increment ?? 1).toLocaleString('id-ID')} {fmtCapacityUnit(a.unit)} per unit pembelian
                    </div>
                    <div className="mt-3 text-sm font-bold text-slate-900 tabular-nums">
                      {a.can_purchase
                        ? `${fmtRp(a.price_monthly)} per ${Math.round(a.capacity_increment ?? 1).toLocaleString('id-ID')} ${fmtCapacityUnit(a.unit)}/bulan`
                        : 'Belum tersedia untuk dibeli'}
                    </div>
                  </div>
                  <div className="flex gap-2">
                    <button
                      type="button"
                      onClick={() => setDetailAddon(a)}
                      className="flex-1 py-2 rounded-lg border border-slate-200 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    >
                      Detail
                    </button>
                    {a.can_purchase && (
                      <button
                        type="button"
                        onClick={() => {
                          setBuyAddon(a);
                          setBuyCycle(addonsData.proration?.default_cycle || 'monthly');
                          setBuyQty(1);
                        }}
                        className="flex-1 py-2 rounded-lg bg-teal-600 text-white text-xs font-semibold hover:bg-teal-700"
                      >
                        Beli
                      </button>
                    )}
                  </div>
                </div>
              ))}
            </div>
          </div>
        </div>
      )}

      {/* TAB 4: ADD-ON AKTIF & SUMBER KAPASITAS */}
      {!loading && activeTab === 'active_addons' && effective && (
        <div className="space-y-6">
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
            {[
              { label: 'Cabang', qkey: 'max_branches', fallbackMax: effective.quotas?.max_branches ?? 0, fallbackUsed: effective.quotas?.used_branches ?? 0, suffix: '' },
              { label: 'Gudang', qkey: 'max_warehouses', fallbackMax: effective.quotas?.max_warehouses ?? 0, fallbackUsed: effective.quotas?.used_warehouses ?? 0, suffix: '' },
              { label: 'Kasir', qkey: 'max_cashiers', fallbackMax: effective.quotas?.max_cashiers ?? 0, fallbackUsed: effective.quotas?.used_cashiers ?? 0, suffix: '' },
              { label: 'Staf Non-Kasir', qkey: 'max_staff', fallbackMax: effective.quotas?.max_staff ?? 0, fallbackUsed: effective.quotas?.used_staff ?? 0, suffix: '' },
              { label: 'Produk', qkey: 'max_products', fallbackMax: effective.quotas?.max_products ?? 0, fallbackUsed: effective.quotas?.used_products ?? 0, suffix: '' },
              { label: 'Storage', qkey: 'max_storage_gb', fallbackMax: 0, fallbackUsed: 0, suffix: ' GB' },
              { label: 'Transaksi/Bulan', qkey: 'max_transactions', fallbackMax: 0, fallbackUsed: 0, suffix: '' },
            ].map((item) => {
              const qDetail = details?.quotas?.[item.qkey];
              const maxVal = Number(qDetail?.effective ?? item.fallbackMax ?? 0);
              const usedVal = Number(qDetail?.used ?? item.fallbackUsed ?? 0);
              const baseVal = Number(qDetail?.base_plan ?? maxVal);
              const addonVal = Number(qDetail?.capacity_addons ?? 0) + Number(qDetail?.legacy_settings_extra ?? 0);
              const isUnlimited = qDetail?.is_unlimited ?? maxVal <= 0;
              const available = !isUnlimited && maxVal > 0 ? Math.max(0, Number((maxVal - usedVal).toFixed(2))) : 'Unlimited';
              const fmtVal = (n: number) => `${n.toLocaleString('id-ID')}${item.suffix}`;
              return (
                <div key={item.label} className="bg-white p-4 rounded-xl border border-slate-200 shadow-sm space-y-2 tabular-nums">
                  <div className="font-bold text-slate-900">{item.label}</div>
                  <div className="text-xs text-slate-600 space-y-1">
                    <div className="flex justify-between"><span>Kuota Paket</span><span>{baseVal > 0 ? fmtVal(baseVal) : 'Unlimited'}</span></div>
                    <div className="flex justify-between"><span>Tambahan Add-on</span><span className="text-teal-700 font-semibold">+{fmtVal(addonVal)}</span></div>
                    <div className="flex justify-between border-t border-slate-100 pt-1 font-bold text-slate-900"><span>Total Kuota</span><span>{!isUnlimited && maxVal > 0 ? fmtVal(maxVal) : 'Unlimited'}</span></div>
                    <div className="flex justify-between"><span>Terpakai</span><span>{fmtVal(usedVal)}</span></div>
                    <div className="flex justify-between"><span>Tersedia</span><span className="font-semibold text-emerald-700">{typeof available === 'number' ? fmtVal(available) : available}</span></div>
                  </div>
                </div>
              );
            })}
          </div>

          <div className="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div className="px-5 py-3.5 border-b border-slate-200 font-bold text-slate-900">Daftar Add-on Toko Anda</div>
            <div className="overflow-x-auto">
              <table className="w-full text-sm text-left">
                <thead className="bg-slate-50 text-xs uppercase text-slate-600 border-b border-slate-200">
                  <tr>
                    <th className="px-4 py-3">Nama Add-on</th>
                    <th className="px-4 py-3">Jenis</th>
                    <th className="px-4 py-3 text-center">Jumlah</th>
                    <th className="px-4 py-3">Masa Berlaku</th>
                    <th className="px-4 py-3">Invoice Asal</th>
                    <th className="px-4 py-3">Status</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {tenantAddons.length === 0 ? (
                    <tr><td colSpan={6} className="px-4 py-8 text-center text-xs text-slate-400">Belum ada add-on yang aktif pada toko Anda.</td></tr>
                  ) : tenantAddons.map((ta) => (
                    <tr key={ta.id}>
                      <td className="px-4 py-3 font-semibold text-slate-900">{ta.addon_name}</td>
                      <td className="px-4 py-3 text-xs">{ta.addon_type === 'capacity' ? 'Kapasitas' : 'Fitur Tambahan'}</td>
                      <td className="px-4 py-3 text-center tabular-nums font-semibold">{ta.quantity} {ta.unit || ''}</td>
                      <td className="px-4 py-3 text-xs tabular-nums">{fmtDate(ta.starts_at)} s/d {fmtDate(ta.expires_at)}</td>
                      <td className="px-4 py-3 font-mono text-xs text-slate-600">{ta.invoice_number || '—'}</td>
                      <td className="px-4 py-3">
                        <span className={`px-2 py-0.5 rounded-full text-xs font-semibold ${
                          ta.group === 'active' ? 'bg-emerald-100 text-emerald-800'
                            : ta.group === 'expiring_soon' ? 'bg-amber-100 text-amber-800'
                            : 'bg-rose-100 text-rose-800'
                        }`}>
                          {ta.group === 'expiring_soon' ? 'Akan Berakhir' : ta.group === 'active' ? 'Aktif' : ta.status}
                        </span>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      )}

      {/* TAB 5: INVOICE & PEMBAYARAN */}
      {!loading && activeTab === 'invoices' && (
        <div className="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-sm text-left">
              <thead className="bg-slate-50 text-xs uppercase text-slate-600 border-b border-slate-200">
                <tr>
                  <th className="px-4 py-3">No. Invoice</th>
                  <th className="px-4 py-3">Pembelian</th>
                  <th className="px-4 py-3">Total</th>
                  <th className="px-4 py-3">Jatuh Tempo</th>
                  <th className="px-4 py-3">Status</th>
                  <th className="px-4 py-3 text-right">Aksi</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {invoices.length === 0 ? (
                  <tr><td colSpan={6} className="px-4 py-8 text-center text-xs text-slate-400">Belum ada tagihan.</td></tr>
                ) : invoices.map((inv) => (
                  <tr key={inv.id} className="hover:bg-slate-50">
                    <td className="px-4 py-3">
                      <div className="font-mono text-xs font-bold text-slate-900">{inv.invoice_number}</div>
                      <div className="text-xs text-slate-500">{fmtDate(inv.created_at)}</div>
                    </td>
                    <td className="px-4 py-3 text-xs">
                      <div className="font-semibold text-slate-800">{inv.plan_name || (inv.purchase_type === 'addon' ? 'Pembelian Add-on' : 'Langganan')}</div>
                      <div className="text-slate-500">{(inv.items ?? []).map((i: any) => `${i.product_name} (x${i.quantity})`).join(', ') || `${inv.duration_months} bulan`}</div>
                    </td>
                    <td className="px-4 py-3 font-bold tabular-nums text-slate-900">{fmtRp(inv.total_payable)}</td>
                    <td className="px-4 py-3 text-xs tabular-nums text-slate-600">{fmtDate(inv.due_date)}</td>
                    <td className="px-4 py-3">
                      <span className={`px-2 py-0.5 rounded-full text-xs font-semibold uppercase ${
                        inv.status === 'paid' ? 'bg-emerald-100 text-emerald-800'
                          : inv.status === 'pending_verification' ? 'bg-amber-100 text-amber-800'
                          : inv.status === 'unpaid' ? 'bg-sky-100 text-sky-800'
                          : 'bg-slate-200 text-slate-600'
                      }`}>
                        {inv.status}
                      </span>
                    </td>
                    <td className="px-4 py-3 text-right">
                      <button
                        type="button"
                        onClick={() => setSelectedInvoice(inv)}
                        className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-200 text-xs font-semibold text-slate-700 hover:bg-slate-100"
                      >
                        <Eye className="w-3.5 h-3.5" /> Detail
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* MODAL: DETAIL ADDON */}
      {detailAddon && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-4">
          <div className="bg-white rounded-xl max-w-lg w-full p-6 space-y-4 shadow-xl">
            <div className="flex items-center justify-between">
              <h3 className="text-lg font-bold text-slate-900">{detailAddon.name}</h3>
              <button type="button" onClick={() => setDetailAddon(null)}><X className="w-5 h-5 text-slate-400" /></button>
            </div>
            <p className="text-sm text-slate-600">{detailAddon.description}</p>
            <div className="p-3 rounded-lg bg-slate-50 border border-slate-200 text-xs text-slate-700 space-y-1">
              <div><strong>Jenis:</strong> {detailAddon.addon_type === 'capacity' ? 'Add-on Kapasitas (hanya menambah batas jumlah, tidak membuka fitur baru)' : 'Add-on Fitur (membuka kemampuan bisnis baru)'}</div>
              <div><strong>Harga Bulanan:</strong> {detailAddon.is_sellable ? `${fmtRp(detailAddon.price_monthly)}/bulan` : 'Belum tersedia untuk dibeli'}</div>
              <div><strong>Harga Tahunan:</strong> {detailAddon.is_sellable ? `${fmtRp(detailAddon.price_yearly)}/tahun` : 'Belum tersedia untuk dibeli'}</div>
              <div><strong>Masa Berlaku:</strong> Diselaraskan dengan tanggal berakhir paket utama Anda (dihitung prorata bila dibeli di tengah periode).</div>
            </div>
            {detailAddon.features?.length > 0 && (
              <div>
                <div className="text-xs font-bold text-slate-700 mb-1">Fitur yang Dibuka:</div>
                <ul className="space-y-1 text-xs text-slate-600">
                  {detailAddon.features.map((f: any, idx: number) => (
                    <li key={idx} className="flex items-center gap-1.5"><CheckCircle2 className="w-3.5 h-3.5 text-teal-600" /> {f.name}</li>
                  ))}
                </ul>
              </div>
            )}
            <div className="flex justify-end gap-2 pt-2">
              <button type="button" onClick={() => setDetailAddon(null)} className="px-4 py-2 rounded-lg border border-slate-200 text-sm font-semibold">Tutup</button>
              {detailAddon.can_purchase && !detailAddon.already_active && (
                <button
                  type="button"
                  onClick={() => {
                    const target = detailAddon;
                    setDetailAddon(null);
                    setBuyAddon(target);
                    setBuyCycle(addonsData?.proration?.default_cycle || 'monthly');
                    setBuyQty(1);
                  }}
                  className="px-4 py-2 rounded-lg bg-teal-600 text-white text-sm font-semibold hover:bg-teal-700"
                >
                  Lanjut Beli
                </button>
              )}
            </div>
          </div>
        </div>
      )}

      {/* MODAL: BUY ADDON */}
      {buyAddon && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-4">
          <form onSubmit={handleConfirmBuyAddon} className="bg-white rounded-xl max-w-md w-full p-6 space-y-4 shadow-xl">
            <div className="flex items-center justify-between">
              <h3 className="text-lg font-bold text-slate-900">Beli {buyAddon.name}</h3>
              <button type="button" onClick={() => setBuyAddon(null)}><X className="w-5 h-5 text-slate-400" /></button>
            </div>
            <div className="space-y-3">
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Periode Tagihan</label>
                <select value={buyCycle} onChange={(e) => setBuyCycle(e.target.value as any)} className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm">
                  <option value="monthly">Bulanan</option>
                  <option value="yearly">Tahunan</option>
                </select>
              </div>
              {buyAddon.addon_type === 'capacity' && (
                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1">Jumlah Unit ({buyAddon.unit})</label>
                  <input type="number" min={1} max={100} value={buyQty} onChange={(e) => setBuyQty(Math.max(1, Number(e.target.value)))} className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm tabular-nums" />
                </div>
              )}
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Metode Pembayaran</label>
                <select value={buyPaymentMode} onChange={(e) => setBuyPaymentMode(e.target.value as any)} className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm">
                  <option value="manual_transfer">Transfer Bank Manual</option>
                  <option value="qris">QRIS</option>
                  <option value="payment_gateway">Payment Gateway Otomatis</option>
                </select>
              </div>

              <div className="p-3.5 rounded-lg bg-slate-50 border border-slate-200 text-xs space-y-1.5 tabular-nums">
                {quoting || !quote ? (
                  <div className="text-slate-500">Menghitung rincian harga dari server...</div>
                ) : (
                  <>
                    <div className="flex justify-between"><span>Harga Satuan</span><span>{fmtRp(quote.unit_price)}</span></div>
                    <div className="flex justify-between"><span>Kuantitas</span><span>x{quote.quantity}</span></div>
                    {quote.is_prorated && (
                      <div className="flex justify-between text-teal-700"><span>Penyesuaian Prorata</span><span>{(quote.proration_factor * 100).toFixed(1)}%</span></div>
                    )}
                    <div className="flex justify-between"><span>Berlaku s/d</span><span>{fmtDate(quote.period_end)}</span></div>
                    <div className="flex justify-between border-t border-slate-200 pt-1.5 font-bold text-sm text-slate-900">
                      <span>Estimasi Tagihan</span>
                      <span>{fmtRp(quote.estimated_total)}</span>
                    </div>
                  </>
                )}
              </div>
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <button type="button" onClick={() => setBuyAddon(null)} className="px-4 py-2 rounded-lg border border-slate-200 text-sm font-semibold">Batal</button>
              <button type="submit" disabled={submitting || quoting} className="px-4 py-2 rounded-lg bg-teal-600 text-white text-sm font-semibold hover:bg-teal-700 disabled:opacity-50">
                Terbitkan Invoice
              </button>
            </div>
          </form>
        </div>
      )}

      {/* MODAL: RENEW / UPGRADE PLAN */}
      {planModal && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-4">
          <form onSubmit={handleConfirmPlanPurchase} className="bg-white rounded-xl max-w-md w-full p-6 space-y-4 shadow-xl">
            <div className="flex items-center justify-between">
              <h3 className="text-lg font-bold text-slate-900">Langganan Paket {planModal.name}</h3>
              <button type="button" onClick={() => setPlanModal(null)}><X className="w-5 h-5 text-slate-400" /></button>
            </div>
            <div className="space-y-3">
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Durasi Langganan</label>
                <select value={planMonths} onChange={(e) => setPlanMonths(Number(e.target.value))} className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm">
                  {(planModal.billing_tiers ?? [{ months: 1, label: '1 Bulan', final_price: planModal.price_monthly }]).map((t: any) => (
                    <option key={t.months} value={t.months}>{t.label} — {fmtRp(t.final_price)}</option>
                  ))}
                </select>
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Metode Pembayaran</label>
                <select value={planPayMode} onChange={(e) => setPlanPayMode(e.target.value as any)} className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm">
                  <option value="manual_transfer">Transfer Bank Manual</option>
                  <option value="qris">QRIS</option>
                  <option value="payment_gateway">Payment Gateway Otomatis</option>
                </select>
              </div>
              <label className="inline-flex items-center gap-2 text-xs font-semibold text-slate-700">
                <input type="checkbox" checked={renewAddonsToo} onChange={(e) => setRenewAddonsToo(e.target.checked)} className="w-4 h-4 accent-teal-600" />
                Sertakan perpanjangan Add-on aktif agar masa berlaku selaras
              </label>
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <button type="button" onClick={() => setPlanModal(null)} className="px-4 py-2 rounded-lg border border-slate-200 text-sm font-semibold">Batal</button>
              <button type="submit" disabled={submitting} className="px-4 py-2 rounded-lg bg-teal-600 text-white text-sm font-semibold hover:bg-teal-700">
                Buat Invoice
              </button>
            </div>
          </form>
        </div>
      )}

      {/* MODAL: INVOICE DETAIL & PAYMENT */}
      {selectedInvoice && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-4">
          <div className="bg-white rounded-xl max-w-lg w-full p-6 space-y-4 shadow-xl max-h-[90vh] overflow-y-auto">
            <div className="flex items-center justify-between">
              <h3 className="text-lg font-bold text-slate-900">Detail Invoice {selectedInvoice.invoice_number}</h3>
              <button type="button" onClick={() => setSelectedInvoice(null)}><X className="w-5 h-5 text-slate-400" /></button>
            </div>

            <div className="text-xs space-y-1 text-slate-600 tabular-nums">
              <div><strong>Status:</strong> <span className="uppercase font-bold">{selectedInvoice.status}</span></div>
              <div><strong>Total Tagihan:</strong> <span className="font-bold text-slate-900">{fmtRp(selectedInvoice.total_payable)}</span></div>
              <div><strong>Jatuh Tempo:</strong> {fmtDate(selectedInvoice.due_date)}</div>
            </div>

            {selectedInvoice.items?.length > 0 && (
              <div className="border border-slate-200 rounded-lg overflow-hidden">
                <table className="w-full text-xs text-left">
                  <thead className="bg-slate-50 border-b border-slate-200">
                    <tr><th className="px-3 py-2">Item</th><th className="px-3 py-2 text-center">Qty</th><th className="px-3 py-2 text-right">Total</th></tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100 tabular-nums">
                    {selectedInvoice.items.map((it: any) => (
                      <tr key={it.id}>
                        <td className="px-3 py-2 font-medium">{it.product_name}</td>
                        <td className="px-3 py-2 text-center">{it.quantity}</td>
                        <td className="px-3 py-2 text-right font-semibold">{fmtRp(it.total)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}

            {selectedInvoice.status === 'unpaid' && paymentConfig?.manual_banks?.length > 0 && (
              <div className="p-3 rounded-lg bg-slate-50 border border-slate-200 text-xs space-y-1">
                <div className="font-bold text-slate-800">Instruksi Transfer Manual:</div>
                {paymentConfig.manual_banks.map((b: any, idx: number) => (
                  <div key={idx}>{b.bank_name} · {b.account_number} (a.n. {b.account_holder})</div>
                ))}
              </div>
            )}

            {selectedInvoice.status === 'unpaid' && (
              <form onSubmit={handleUploadProof} className="space-y-3 border-t border-slate-200 pt-3">
                <div className="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                  <Upload className="w-3.5 h-3.5 text-teal-600" /> Unggah Bukti Pembayaran
                </div>
                <div className="grid grid-cols-2 gap-2">
                  <input type="text" required placeholder="Nama Pengirim" value={proofSender} onChange={(e) => setProofSender(e.target.value)} className="px-3 py-2 border border-slate-300 rounded-lg text-xs" />
                  <input type="text" required placeholder="Bank / Kanal" value={proofBank} onChange={(e) => setProofBank(e.target.value)} className="px-3 py-2 border border-slate-300 rounded-lg text-xs" />
                </div>
                <input type="file" required accept=".jpg,.jpeg,.png,.pdf" onChange={(e) => setProofFile(e.target.files?.[0] ?? null)} className="text-xs w-full" />
                <div className="flex justify-between gap-2">
                  <button type="button" onClick={() => handleCancelInvoice(selectedInvoice.id)} className="px-3 py-2 rounded-lg border border-rose-200 text-rose-700 text-xs font-semibold hover:bg-rose-50">
                    Batalkan Tagihan
                  </button>
                  <button type="submit" disabled={submitting} className="px-4 py-2 rounded-lg bg-teal-600 text-white text-xs font-semibold hover:bg-teal-700">
                    Kirim Bukti
                  </button>
                </div>
              </form>
            )}

            {selectedInvoice.status === 'pending_verification' && (
              <div className="p-3 rounded-lg bg-amber-50 border border-amber-200 text-xs text-amber-800 flex items-center gap-2">
                <Clock className="w-4 h-4" /> Bukti pembayaran telah diterima dan sedang menunggu verifikasi administrator platform.
              </div>
            )}

            {selectedInvoice.status === 'paid' && (
              <div className="p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-xs text-emerald-800 flex items-center gap-2">
                <CreditCard className="w-4 h-4" /> Pembayaran lunas pada {fmtDate(selectedInvoice.paid_at)} dan layanan telah aktif.
              </div>
            )}
          </div>
        </div>
      )}
    </div>
  );
};
