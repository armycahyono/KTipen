import React, { useEffect, useState } from 'react';
import { apiClient } from '../../services/api/apiClient';
import {
  Receipt,
  CheckCircle2,
  RefreshCw,
  Plus,
  Settings2,
  CreditCard,
  Building2,
  X,
  Trash2,
  ShieldCheck,
  QrCode,
  Upload,
  FileText,
  ExternalLink,
  AlertTriangle,
  Eye,
} from 'lucide-react';

interface InvoiceItem {
  id: number;
  invoice_number: string;
  tenant_id: number;
  tenant_name: string;
  business_code: string | null;
  plan_name: string;
  duration_months: number;
  amount: number;
  unique_code: number;
  total_payable: number;
  payment_mode: 'manual_transfer' | 'qris' | 'payment_gateway';
  payment_channel: string | null;
  status: string;
  due_date: string | null;
  paid_at: string | null;
  sender_name: string | null;
  sender_bank: string | null;
  proof_path: string | null;
  notes: string | null;
  rejection_reason: string | null;
  gateway_reference: string | null;
  addon_payload: string | null;
  verified_by_name: string | null;
  created_at: string | null;
  updated_at: string | null;
}

interface SubscriptionRow {
  id: number;
  tenant_id: number;
  tenant_name: string;
  business_code: string | null;
  plan_name: string;
  billing_cycle: string;
  status: string;
  end_date: string | null;
}

interface BankAccount {
  account_id?: number;
  bank_name: string;
  account_number: string;
  account_holder: string;
}

interface AvailableBankAccount {
  id: number;
  code: string;
  name: string;
  bank_name: string;
  account_number: string;
  account_holder: string;
  is_billing_channel: boolean;
}

interface PaymentConfig {
  manual_transfer_enabled: boolean;
  manual_banks: BankAccount[];
  available_bank_accounts?: AvailableBankAccount[];
  qris_enabled: boolean;
  qris_merchant_name: string;
  qris_nmid: string;
  qris_notes: string;
  has_qris_image: boolean;
  qris_image_url: string | null;
  gateway_enabled: boolean;
  gateway_provider: 'midtrans' | 'xendit' | 'tripay';
  gateway_mode: 'sandbox' | 'production';
  gateway_client_key: string;
  gateway_server_key: string;
}

export const PlatformBillingScreen: React.FC = () => {
  const [subTab, setSubTab] = useState<'invoices' | 'subscriptions' | 'channels'>('invoices');
  const [statusFilter, setStatusFilter] = useState('all');
  const [loading, setLoading] = useState(true);
  const [feedback, setFeedback] = useState<string | null>(null);

  const [summary, setSummary] = useState({
    paid_this_month: 0,
    pending_verification_count: 0,
    unpaid_count: 0,
    overdue_count: 0,
  });
  const [invoices, setInvoices] = useState<InvoiceItem[]>([]);
  const [subscriptions, setSubscriptions] = useState<SubscriptionRow[]>([]);
  const [paymentConfig, setPaymentConfig] = useState<PaymentConfig | null>(null);
  const [isEditingConfig, setIsEditingConfig] = useState(false);
  const [savingConfig, setSavingConfig] = useState(false);
  const [uploadingQris, setUploadingQris] = useState(false);

  // Modal Verifikasi & Audit Pembayaran
  const [verifyModalInv, setVerifyModalInv] = useState<InvoiceItem | null>(null);
  const [rejectReason, setRejectReason] = useState('');
  const [mutationChecked, setMutationChecked] = useState(false);
  const [manualSenderName, setManualSenderName] = useState('');
  const [manualSenderBank, setManualSenderBank] = useState('');
  const [paymentRef, setPaymentRef] = useState('');
  const [adminNotes, setAdminNotes] = useState('');
  const [adminProofFile, setAdminProofFile] = useState<File | null>(null);
  const [proofBlobUrl, setProofBlobUrl] = useState<string | null>(null);
  const [proofMime, setProofMime] = useState<string>('');
  const [loadingProof, setLoadingProof] = useState(false);
  const [localAdminProofUrl, setLocalAdminProofUrl] = useState<string | null>(null);
  const [verifyError, setVerifyError] = useState<string | null>(null);
  const [verifying, setVerifying] = useState(false);

  // Modal Terbitkan Invoice Manual
  const [isCreateInvOpen, setIsCreateInvOpen] = useState(false);
  const [tenantsOpt, setTenantsOpt] = useState<Array<{ id: number; name: string }>>([]);
  const [plansOpt, setPlansOpt] = useState<Array<{ id: number; name: string; price_monthly: number }>>([]);
  const [newInvTenantId, setNewInvTenantId] = useState('');
  const [newInvPlanId, setNewInvPlanId] = useState('');
  const [newInvMonths, setNewInvMonths] = useState(1);
  const [newInvMode, setNewInvMode] = useState<'manual_transfer' | 'qris' | 'payment_gateway'>('manual_transfer');
  const [newInvNotes, setNewInvNotes] = useState('');
  const [creatingInv, setCreatingInv] = useState(false);

  const loadBilling = async (filter = statusFilter) => {
    setLoading(true);
    try {
      const res: any = await apiClient.get('/platform/billing/overview', {
        params: filter !== 'all' ? { status: filter } : undefined,
      });
      const data = res?.data?.summary ? res.data : res?.data?.data;
      if (data) {
        setSummary(data.summary);
        setInvoices(data.invoices ?? []);
        setSubscriptions(data.subscriptions ?? []);
        setPaymentConfig(data.payment_config ?? null);
      }
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadBilling(statusFilter);
  }, [statusFilter]);

  const openCreateInvoiceModal = async () => {
    setIsCreateInvOpen(true);
    try {
      const [tRes, pRes]: any = await Promise.all([
        apiClient.get('/platform/tenants'),
        apiClient.get('/platform/plans'),
      ]);
      const tList = Array.isArray(tRes?.data) ? tRes.data : (tRes?.data?.data ?? []);
      const pList = Array.isArray(pRes?.data) ? pRes.data : (pRes?.data?.data ?? []);
      setTenantsOpt(tList);
      setPlansOpt(pList);
      if (tList.length > 0 && !newInvTenantId) setNewInvTenantId(String(tList[0].id));
      if (pList.length > 0 && !newInvPlanId) setNewInvPlanId(String(pList[0].id));
    } catch {
      // ignore
    }
  };

  const handleCreateInvoice = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!newInvTenantId || !newInvPlanId) return;
    setCreatingInv(true);
    try {
      await apiClient.post('/platform/billing/invoices', {
        tenant_id: Number(newInvTenantId),
        subscription_plan_id: Number(newInvPlanId),
        duration_months: newInvMonths,
        payment_mode: newInvMode,
        notes: newInvNotes.trim() || undefined,
      });
      setIsCreateInvOpen(false);
      setNewInvNotes('');
      setFeedback('Invoice tagihan baru berhasil diterbitkan.');
      await loadBilling();
      setTimeout(() => setFeedback(null), 4000);
    } finally {
      setCreatingInv(false);
    }
  };

  // Load remote proof blob whenever verification modal opens for an invoice with proof_path
  useEffect(() => {
    let active = true;
    let currentUrl: string | null = null;

    if (!verifyModalInv || !verifyModalInv.proof_path) {
      setProofBlobUrl(null);
      setProofMime('');
      setLoadingProof(false);
      return;
    }

    setLoadingProof(true);
    apiClient
      .get(`/platform/billing/invoices/${verifyModalInv.id}/proof`, { responseType: 'blob' })
      .then((res: any) => {
        if (!active) return;
        const blob = res instanceof Blob ? res : new Blob([res]);
        currentUrl = URL.createObjectURL(blob);
        setProofMime(blob.type || '');
        setProofBlobUrl(currentUrl);
      })
      .catch(() => {
        if (active) {
          setProofBlobUrl(null);
          setProofMime('');
        }
      })
      .finally(() => {
        if (active) setLoadingProof(false);
      });

    return () => {
      active = false;
      if (currentUrl) URL.revokeObjectURL(currentUrl);
    };
  }, [verifyModalInv?.id, verifyModalInv?.proof_path]);

  // Preview local admin proof file if selected during manual settlement
  useEffect(() => {
    if (!adminProofFile) {
      setLocalAdminProofUrl(null);
      return;
    }
    const url = URL.createObjectURL(adminProofFile);
    setLocalAdminProofUrl(url);
    return () => URL.revokeObjectURL(url);
  }, [adminProofFile]);

  const openVerificationModal = (inv: InvoiceItem) => {
    setVerifyModalInv(inv);
    setRejectReason('');
    setMutationChecked(false);
    setManualSenderName(inv.sender_name || '');
    setManualSenderBank(inv.sender_bank || (inv.payment_mode === 'qris' ? 'QRIS' : ''));
    setPaymentRef(inv.gateway_reference || '');
    setAdminNotes('');
    setAdminProofFile(null);
    setVerifyError(null);
  };

  const handleVerifyInvoice = async (action: 'approve' | 'reject') => {
    if (!verifyModalInv) return;
    setVerifyError(null);

    if (action === 'approve' && verifyModalInv.status !== 'pending_verification') {
      if (!manualSenderName.trim() || !manualSenderBank.trim()) {
        setVerifyError('Nama Pembayar dan Bank / Kanal Penerimaan wajib diisi untuk arsip verifikasi.');
        return;
      }
    }

    setVerifying(true);
    try {
      const formData = new FormData();
      formData.append('action', action);
      if (action === 'reject') {
        formData.append('rejection_reason', rejectReason.trim() || 'Dana belum masuk / bukti tidak sesuai.');
      } else {
        if (manualSenderName.trim()) formData.append('sender_name', manualSenderName.trim());
        if (manualSenderBank.trim()) formData.append('sender_bank', manualSenderBank.trim());
        if (paymentRef.trim()) formData.append('payment_reference', paymentRef.trim());
        if (adminNotes.trim()) formData.append('admin_notes', adminNotes.trim());
        if (adminProofFile) formData.append('proof', adminProofFile);
      }

      await apiClient.post(`/platform/billing/invoices/${verifyModalInv.id}/verify`, formData, {
        headers: { 'Content-Type': 'multipart/form-data' },
      });

      setFeedback(
        action === 'approve'
          ? `Invoice ${verifyModalInv.invoice_number} lunas & masa aktif tenant diperpanjang.`
          : `Invoice ${verifyModalInv.invoice_number} ditolak.`
      );
      setVerifyModalInv(null);
      setRejectReason('');
      await loadBilling();
      setTimeout(() => setFeedback(null), 4500);
    } catch (err: any) {
      setVerifyError(err?.message || 'Gagal memproses verifikasi pembayaran.');
    } finally {
      setVerifying(false);
    }
  };

  const handleSavePaymentConfig = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!paymentConfig) return;
    setSavingConfig(true);
    try {
      const selectedIds = paymentConfig.manual_banks
        .map((b) => b.account_id)
        .filter((id): id is number => typeof id === 'number' && id > 0);
      const res: any = await apiClient.put('/platform/billing/payment-config', {
        ...paymentConfig,
        selected_bank_account_ids: selectedIds,
      });
      const updated = res?.data?.manual_banks ? res.data : res?.data?.data;
      if (updated) setPaymentConfig(updated);
      setIsEditingConfig(false);
      setFeedback('Konfigurasi kanal pembayaran (Otomatis, QRIS & Transfer Bank) berhasil disimpan.');
      setTimeout(() => setFeedback(null), 4000);
    } finally {
      setSavingConfig(false);
    }
  };

  const handleUploadQrisImage = async (file: File | null) => {
    if (!file) return;
    setUploadingQris(true);
    try {
      const formData = new FormData();
      formData.append('qris_image', file);
      const res: any = await apiClient.post('/platform/billing/qris-image', formData, {
        headers: { 'Content-Type': 'multipart/form-data' },
      });
      const updated = res?.data?.manual_banks ? res.data : res?.data?.data;
      if (updated) setPaymentConfig(updated);
      setFeedback('Gambar kode QRIS berhasil diunggah dan siap digunakan oleh tenant.');
      setTimeout(() => setFeedback(null), 4000);
    } finally {
      setUploadingQris(false);
    }
  };

  const invoiceBadge = (status: string) => {
    switch (status) {
      case 'paid':
        return { text: 'Lunas', cls: 'bg-emerald-50 text-emerald-700 border-emerald-200' };
      case 'pending_verification':
        return { text: 'Perlu Verifikasi', cls: 'bg-indigo-50 text-indigo-800 border-indigo-200' };
      case 'rejected':
        return { text: 'Ditolak', cls: 'bg-rose-50 text-rose-700 border-rose-200' };
      case 'overdue':
        return { text: 'Menunggak', cls: 'bg-rose-50 text-rose-700 border-rose-200' };
      default:
        return { text: 'Belum Bayar', cls: 'bg-amber-50 text-amber-800 border-amber-200' };
    }
  };

  const webhookUrl =
    typeof window !== 'undefined'
      ? `${window.location.origin}/api/v1/platform/billing/webhook/${paymentConfig?.gateway_provider || 'midtrans'}`
      : '/api/v1/platform/billing/webhook/midtrans';

  return (
    <div className="space-y-6 animate-fade-in">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-black text-slate-800 tracking-tight flex items-center space-x-2">
            <Receipt className="w-6 h-6 text-[#0D9488]" />
            <span>Billing, Invoice &amp; Pembayaran SaaS</span>
          </h1>
          <p className="text-xs text-slate-500 mt-1">
            Kelola tagihan invoice, verifikasi transfer manual, masa aktif tenant, dan integrasi Payment Gateway otomatis.
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <button
            type="button"
            onClick={() => loadBilling()}
            disabled={loading}
            className="min-h-[44px] px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 rounded-xl text-xs font-bold flex items-center space-x-1.5 cursor-pointer"
          >
            <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin' : ''}`} />
            <span>Muat Ulang</span>
          </button>
          <button
            type="button"
            onClick={openCreateInvoiceModal}
            className="min-h-[44px] px-4 py-2 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-bold flex items-center space-x-1.5 cursor-pointer"
          >
            <Plus className="w-4 h-4" />
            <span>Terbitkan Invoice</span>
          </button>
        </div>
      </div>

      {/* 4 KPI Summary Cards */}
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-4">
        <div className="bg-white p-3.5 sm:p-5 rounded-2xl border border-slate-200 shadow-xs min-w-0">
          <p className="text-[11px] sm:text-xs font-bold uppercase text-slate-400 leading-tight">Pendapatan Lunas</p>
          <h2 className="text-lg sm:text-2xl font-black text-emerald-700 mt-1.5 sm:mt-2 tabular-nums truncate">
            Rp {Math.round(summary.paid_this_month).toLocaleString('id-ID')}
          </h2>
          <p className="text-[10px] sm:text-[11px] text-slate-500 mt-1 truncate">Akumulasi lunas bulan ini</p>
        </div>
        <div className="bg-white p-3.5 sm:p-5 rounded-2xl border border-slate-200 shadow-xs min-w-0">
          <p className="text-[11px] sm:text-xs font-bold uppercase text-slate-400 leading-tight">Perlu Verifikasi</p>
          <h2 className="text-lg sm:text-2xl font-black text-indigo-800 mt-1.5 sm:mt-2 tabular-nums">
            {summary.pending_verification_count} Invoice
          </h2>
          <p className="text-[10px] sm:text-[11px] text-slate-500 mt-1 truncate">Menunggu cek mutasi bank</p>
        </div>
        <div className="bg-white p-3.5 sm:p-5 rounded-2xl border border-slate-200 shadow-xs min-w-0">
          <p className="text-[11px] sm:text-xs font-bold uppercase text-slate-400 leading-tight">Belum Dibayar</p>
          <h2 className="text-lg sm:text-2xl font-black text-amber-700 mt-1.5 sm:mt-2 tabular-nums">
            {summary.unpaid_count} Invoice
          </h2>
          <p className="text-[10px] sm:text-[11px] text-slate-500 mt-1 truncate">Menunggu bayar tenant</p>
        </div>
        <div className="bg-white p-3.5 sm:p-5 rounded-2xl border border-slate-200 shadow-xs min-w-0">
          <p className="text-[11px] sm:text-xs font-bold uppercase text-slate-400 leading-tight">Jatuh Tempo</p>
          <h2 className="text-lg sm:text-2xl font-black text-rose-700 mt-1.5 sm:mt-2 tabular-nums">
            {summary.overdue_count} Invoice
          </h2>
          <p className="text-[10px] sm:text-[11px] text-slate-500 mt-1 truncate">Perlu tindak lanjut</p>
        </div>
      </div>

      {feedback && (
        <div className="p-3 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl text-xs font-bold flex items-center space-x-2">
          <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
          <span>{feedback}</span>
        </div>
      )}

      {/* Sub-Tabs */}
      <div className="flex overflow-x-auto sm:flex-wrap gap-1.5 sm:gap-2 border-b border-slate-200 pb-3">
        {[
          { id: 'invoices', label: 'Invoice & Verifikasi', icon: Receipt },
          { id: 'subscriptions', label: 'Status Langganan Tenant', icon: Building2 },
          { id: 'channels', label: 'Kanal Pembayaran (Otomatis & Manual)', icon: Settings2 },
        ].map((t) => {
          const Icon = t.icon;
          return (
            <button
              key={t.id}
              type="button"
              onClick={() => setSubTab(t.id as any)}
              className={`min-h-[44px] px-4 py-2 rounded-xl text-xs font-bold flex items-center space-x-1.5 cursor-pointer whitespace-nowrap shrink-0 ${
                subTab === t.id
                  ? 'bg-[#0D9488] text-white shadow-xs'
                  : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50'
              }`}
            >
              <Icon className="w-3.5 h-3.5 shrink-0" />
              <span>{t.label}</span>
            </button>
          );
        })}
      </div>

      {/* TAB 1: INVOICE & VERIFIKASI */}
      {subTab === 'invoices' && (
        <div className="space-y-4">
          <div className="flex flex-wrap gap-1.5">
            {[
              { id: 'all', label: 'Semua' },
              { id: 'pending_verification', label: 'Perlu Verifikasi' },
              { id: 'unpaid', label: 'Belum Bayar' },
              { id: 'paid', label: 'Lunas' },
              { id: 'rejected', label: 'Ditolak' },
            ].map((f) => (
              <button
                key={f.id}
                type="button"
                onClick={() => setStatusFilter(f.id)}
                className={`min-h-[40px] px-3 py-1.5 rounded-xl text-xs font-bold cursor-pointer ${
                  statusFilter === f.id
                    ? 'bg-slate-800 text-white'
                    : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50'
                }`}
              >
                {f.label}
              </button>
            ))}
          </div>

          <div className="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
            {/* Mobile Compact Invoice List (< 768px) */}
            <div className="md:hidden divide-y divide-slate-100">
              {!loading && invoices.length === 0 && (
                <div className="py-8 px-4 text-center text-xs text-slate-400">
                  Belum ada invoice pada filter ini.
                </div>
              )}
              {invoices.map((inv) => {
                const badge = invoiceBadge(inv.status);
                const modeLabel =
                  inv.payment_mode === 'payment_gateway'
                    ? 'Otomatis (Gateway)'
                    : inv.payment_mode === 'qris'
                    ? 'QRIS Statis'
                    : 'Transfer Manual';
                return (
                  <div key={inv.id} className="p-3.5 space-y-2 text-xs">
                    <div className="flex items-start justify-between gap-2">
                      <div className="min-w-0 flex-1">
                        <p className="font-mono font-bold text-teal-800 truncate">{inv.invoice_number}</p>
                        <p className="font-bold text-slate-800 truncate">{inv.tenant_name}</p>
                      </div>
                      <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold border shrink-0 ${badge.cls}`}>
                        {badge.text}
                      </span>
                    </div>

                    <div className="flex items-center justify-between gap-2 bg-slate-50 rounded-xl p-2.5 border border-slate-100">
                      <div className="min-w-0">
                        <p className="font-semibold text-slate-700 truncate">
                          {inv.plan_name} ({inv.duration_months} Bln)
                        </p>
                        <p className="text-[11px] text-slate-500 truncate">
                          {modeLabel}{inv.proof_path ? ' · Bukti Terlampir' : ''}
                        </p>
                      </div>
                      <div className="text-right shrink-0 tabular-nums">
                        <p className="text-sm font-black text-slate-900">
                          Rp {Math.round(inv.total_payable).toLocaleString('id-ID')}
                        </p>
                        {inv.unique_code > 0 && (
                          <p className="text-[10px] text-slate-400">+{inv.unique_code} unik</p>
                        )}
                      </div>
                    </div>

                    <div className="flex items-center justify-between gap-2">
                      <span className="text-[11px] text-slate-400 font-mono tabular-nums">
                        {inv.paid_at ? `Bayar: ${new Date(inv.paid_at).toLocaleDateString('id-ID')}` : inv.business_code || '-'}
                      </span>
                      {inv.status === 'pending_verification' ? (
                        <button
                          type="button"
                          onClick={() => openVerificationModal(inv)}
                          className="min-h-[44px] px-3.5 py-2 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-bold cursor-pointer inline-flex items-center space-x-1.5 shrink-0"
                        >
                          <ShieldCheck className="w-3.5 h-3.5" />
                          <span>Periksa &amp; Verifikasi</span>
                        </button>
                      ) : inv.status !== 'paid' ? (
                        <button
                          type="button"
                          onClick={() => openVerificationModal(inv)}
                          className="min-h-[44px] px-3.5 py-2 bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 rounded-xl text-xs font-bold cursor-pointer shrink-0"
                        >
                          Pelunasan Manual
                        </button>
                      ) : (
                        <button
                          type="button"
                          onClick={() => openVerificationModal(inv)}
                          className="min-h-[44px] px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold cursor-pointer inline-flex items-center space-x-1.5 shrink-0"
                        >
                          <Eye className="w-3.5 h-3.5" />
                          <span>Detail &amp; Bukti</span>
                        </button>
                      )}
                    </div>
                  </div>
                );
              })}
            </div>

            <div className="hidden md:block overflow-x-auto">
              <table className="w-full text-left border-collapse text-xs">
                <thead>
                  <tr className="bg-slate-50/80 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                    <th className="py-3.5 px-4">No. Invoice</th>
                    <th className="py-3.5 px-4">Tenant</th>
                    <th className="py-3.5 px-4">Paket &amp; Durasi</th>
                    <th className="py-3.5 px-4">Jalur Bayar</th>
                    <th className="py-3.5 px-4 text-right">Total Tagihan</th>
                    <th className="py-3.5 px-4 text-center">Status</th>
                    <th className="py-3.5 px-4 text-right">Aksi</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {!loading && invoices.length === 0 && (
                    <tr>
                      <td colSpan={7} className="py-8 text-center text-slate-400">
                        Belum ada invoice pada filter ini. Klik "Terbitkan Invoice" atau ajukan dari sisi toko.
                      </td>
                    </tr>
                  )}
                  {invoices.map((inv) => {
                    const badge = invoiceBadge(inv.status);
                    return (
                      <tr key={inv.id} className="hover:bg-slate-50/70">
                        <td className="py-3.5 px-4 font-mono font-bold text-teal-800 whitespace-nowrap">
                          {inv.invoice_number}
                        </td>
                        <td className="py-3.5 px-4">
                          <p className="font-bold text-slate-800">{inv.tenant_name}</p>
                          <p className="text-[10px] font-mono text-slate-400">{inv.business_code || '-'}</p>
                        </td>
                        <td className="py-3.5 px-4">
                          <p className="font-semibold text-slate-700">{inv.plan_name}</p>
                          <p className="text-[10px] text-slate-400">{inv.duration_months} Bulan</p>
                        </td>
                        <td className="py-3.5 px-4 text-slate-600">
                          <span className="font-semibold text-slate-700">
                            {inv.payment_mode === 'payment_gateway'
                              ? 'Otomatis (Gateway)'
                              : inv.payment_mode === 'qris'
                              ? 'QRIS Statis'
                              : 'Transfer Manual'}
                          </span>
                          {inv.proof_path && (
                            <span className="block text-[10px] font-bold text-teal-700 mt-0.5">
                              Bukti Terlampir
                            </span>
                          )}
                        </td>
                        <td className="py-3.5 px-4 text-right font-black text-slate-900 tabular-nums whitespace-nowrap">
                          Rp {Math.round(inv.total_payable).toLocaleString('id-ID')}
                          {inv.unique_code > 0 && (
                            <span className="block text-[10px] font-normal text-slate-400">
                              (Kode unik +{inv.unique_code})
                            </span>
                          )}
                        </td>
                        <td className="py-3.5 px-4 text-center whitespace-nowrap">
                          <span className={`px-2.5 py-0.5 rounded-full text-[10px] font-bold border ${badge.cls}`}>
                            {badge.text}
                          </span>
                        </td>
                        <td className="py-3.5 px-4 text-right whitespace-nowrap">
                          {inv.status === 'pending_verification' ? (
                            <button
                              type="button"
                              onClick={() => openVerificationModal(inv)}
                              className="px-3 py-1.5 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-[11px] font-bold cursor-pointer inline-flex items-center space-x-1"
                            >
                              <ShieldCheck className="w-3.5 h-3.5" />
                              <span>Periksa &amp; Verifikasi</span>
                            </button>
                          ) : inv.status !== 'paid' ? (
                            <button
                              type="button"
                              onClick={() => openVerificationModal(inv)}
                              className="px-3 py-1.5 bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 rounded-xl text-[11px] font-bold cursor-pointer"
                            >
                              Pelunasan Manual
                            </button>
                          ) : (
                            <div className="inline-flex items-center space-x-2">
                              <span className="text-[11px] text-slate-400 font-mono tabular-nums">
                                {inv.paid_at ? new Date(inv.paid_at).toLocaleDateString('id-ID') : 'Lunas'}
                              </span>
                              <button
                                type="button"
                                onClick={() => openVerificationModal(inv)}
                                className="px-2.5 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg text-[10px] font-bold cursor-pointer inline-flex items-center space-x-1"
                              >
                                <Eye className="w-3 h-3" />
                                <span>Detail &amp; Bukti</span>
                              </button>
                            </div>
                          )}
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      )}

      {/* TAB 2: STATUS LANGGANAN TENANT */}
      {subTab === 'subscriptions' && (
        <div className="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
          <div className="md:hidden divide-y divide-slate-100">
            {subscriptions.map((s) => (
              <div key={s.id} className="p-3.5 space-y-1 text-xs">
                <div className="flex items-start justify-between gap-2">
                  <div className="min-w-0 flex-1">
                    <p className="font-bold text-slate-800 truncate">{s.tenant_name}</p>
                    <p className="text-[10px] font-mono text-slate-400">{s.business_code || '-'}</p>
                  </div>
                  <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-teal-50 text-teal-800 border border-teal-200 uppercase shrink-0">
                    {s.status}
                  </span>
                </div>
                <div className="flex items-center justify-between text-[11px] text-slate-600">
                  <span className="font-semibold text-slate-700">
                    {s.plan_name} · {s.billing_cycle === 'yearly' ? 'Tahunan' : 'Bulanan'}
                  </span>
                  <span className="font-mono text-slate-500 tabular-nums">
                    {s.end_date ? new Date(s.end_date).toLocaleDateString('id-ID') : '-'}
                  </span>
                </div>
              </div>
            ))}
          </div>
          <div className="hidden md:block overflow-x-auto">
            <table className="w-full text-left border-collapse text-xs">
              <thead>
                <tr className="bg-slate-50/80 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                  <th className="py-3.5 px-4">Tenant</th>
                  <th className="py-3.5 px-4">Paket Aktif</th>
                  <th className="py-3.5 px-4">Siklus</th>
                  <th className="py-3.5 px-4 text-center">Status</th>
                  <th className="py-3.5 px-4">Berakhir Pada</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {subscriptions.map((s) => (
                  <tr key={s.id} className="hover:bg-slate-50/70">
                    <td className="py-3.5 px-4">
                      <p className="font-bold text-slate-800">{s.tenant_name}</p>
                      <p className="text-[10px] font-mono text-slate-400">{s.business_code || '-'}</p>
                    </td>
                    <td className="py-3.5 px-4 font-semibold text-slate-700">{s.plan_name}</td>
                    <td className="py-3.5 px-4 text-slate-600">
                      {s.billing_cycle === 'yearly' ? 'Tahunan' : 'Bulanan'}
                    </td>
                    <td className="py-3.5 px-4 text-center">
                      <span className="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-teal-50 text-teal-800 border border-teal-200 uppercase">
                        {s.status}
                      </span>
                    </td>
                    <td className="py-3.5 px-4 font-mono text-slate-500 tabular-nums">
                      {s.end_date ? new Date(s.end_date).toLocaleDateString('id-ID') : '-'}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* TAB 3: KANAL PEMBAYARAN (OTOMATIS & MANUAL) - DILINDUNGI EDIT LOCK */}
      {subTab === 'channels' && paymentConfig && (
        <div className="bg-white rounded-2xl border border-slate-200 shadow-xs p-6 space-y-5 text-xs">
          <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 pb-4">
            <div>
              <h3 className="text-base font-bold text-slate-800 flex items-center space-x-2">
                <CreditCard className="w-5 h-5 text-[#0D9488]" />
                <span>Pengaturan Kanal Pembayaran (Otomatis &amp; Manual)</span>
              </h3>
              <p className="text-slate-500 mt-0.5">
                Rekening bank untuk verifikasi manual dan kredensial Payment Gateway untuk aktivasi otomatis via webhook.
              </p>
            </div>
            {!isEditingConfig ? (
              <button
                type="button"
                onClick={() => setIsEditingConfig(true)}
                className="px-4 py-2 bg-white hover:bg-slate-50 text-slate-800 border border-slate-300 rounded-xl font-bold cursor-pointer"
              >
                Edit Konfigurasi Pembayaran
              </button>
            ) : (
              <button
                type="button"
                onClick={() => {
                  setIsEditingConfig(false);
                  loadBilling();
                }}
                className="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl font-bold cursor-pointer"
              >
                Batal Edit
              </button>
            )}
          </div>

          {!isEditingConfig ? (
            <div className="grid grid-cols-1 lg:grid-cols-3 gap-5">
              {/* 1. Transfer Bank Manual */}
              <div className="p-4 bg-slate-50 rounded-2xl border border-slate-200 space-y-3">
                <div className="flex items-center justify-between">
                  <p className="font-bold text-slate-800">1. Transfer Bank Manual</p>
                  <span
                    className={`px-2 py-0.5 rounded-full text-[10px] font-bold ${
                      paymentConfig.manual_transfer_enabled
                        ? 'bg-emerald-100 text-emerald-800'
                        : 'bg-slate-200 text-slate-600'
                    }`}
                  >
                    {paymentConfig.manual_transfer_enabled ? 'Aktif' : 'Non-Aktif'}
                  </span>
                </div>
                <div className="space-y-2">
                  {paymentConfig.manual_banks.length === 0 ? (
                    <p className="text-[11px] text-slate-400 italic">
                      Belum ada rekening bank dipilih. Klik Edit Konfigurasi untuk memilih rekening.
                    </p>
                  ) : (
                    paymentConfig.manual_banks.map((b, i) => (
                      <div key={i} className="p-2.5 bg-white rounded-xl border border-slate-200">
                        <p className="font-bold text-slate-800">
                          {b.bank_name} — <span className="font-mono text-teal-800">{b.account_number}</span>
                        </p>
                        <p className="text-[11px] text-slate-500">a.n. {b.account_holder}</p>
                      </div>
                    ))
                  )}
                </div>
              </div>

              {/* 2. Pembayaran QRIS Statis */}
              <div className="p-4 bg-slate-50 rounded-2xl border border-slate-200 space-y-3">
                <div className="flex items-center justify-between">
                  <p className="font-bold text-slate-800 flex items-center space-x-1.5">
                    <QrCode className="w-4 h-4 text-[#0D9488]" />
                    <span>2. Pembayaran QRIS Statis</span>
                  </p>
                  <span
                    className={`px-2 py-0.5 rounded-full text-[10px] font-bold ${
                      paymentConfig.qris_enabled
                        ? 'bg-emerald-100 text-emerald-800'
                        : 'bg-slate-200 text-slate-600'
                    }`}
                  >
                    {paymentConfig.qris_enabled ? 'Aktif' : 'Non-Aktif'}
                  </span>
                </div>
                <div className="p-3 bg-white rounded-xl border border-slate-200 space-y-2">
                  <div>
                    <p className="text-[10px] font-bold uppercase text-slate-400">Nama Merchant</p>
                    <p className="font-bold text-slate-800">{paymentConfig.qris_merchant_name || '-'}</p>
                  </div>
                  {paymentConfig.qris_nmid && (
                    <div>
                      <p className="text-[10px] font-bold uppercase text-slate-400">NMID</p>
                      <p className="font-mono text-teal-800 font-semibold">{paymentConfig.qris_nmid}</p>
                    </div>
                  )}
                  {paymentConfig.has_qris_image && paymentConfig.qris_image_url ? (
                    <div className="pt-1 flex justify-center">
                      <img
                        src={paymentConfig.qris_image_url}
                        alt="QRIS SalamPOS"
                        className="w-32 h-32 object-contain rounded-lg border border-slate-200 bg-white p-1"
                      />
                    </div>
                  ) : (
                    <p className="text-[11px] text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-2.5 py-1.5">
                      Belum ada gambar kode QRIS yang diunggah.
                    </p>
                  )}
                </div>
              </div>

              {/* 3. Payment Gateway Otomatis */}
              <div className="p-4 bg-slate-50 rounded-2xl border border-slate-200 space-y-3">
                <div className="flex items-center justify-between">
                  <p className="font-bold text-slate-800">3. Payment Gateway Otomatis</p>
                  <span
                    className={`px-2 py-0.5 rounded-full text-[10px] font-bold ${
                      paymentConfig.gateway_enabled
                        ? 'bg-emerald-100 text-emerald-800'
                        : 'bg-slate-200 text-slate-600'
                    }`}
                  >
                    {paymentConfig.gateway_enabled ? 'Aktif' : 'Non-Aktif'}
                  </span>
                </div>
                <div className="p-3 bg-white rounded-xl border border-slate-200 space-y-1.5">
                  <p>
                    Provider: <strong className="uppercase">{paymentConfig.gateway_provider}</strong> ({paymentConfig.gateway_mode})
                  </p>
                  <p>
                    Webhook URL: <code className="text-[10px] bg-slate-100 px-1.5 py-0.5 rounded break-all">{webhookUrl}</code>
                  </p>
                </div>
              </div>
            </div>
          ) : (
            <form onSubmit={handleSavePaymentConfig} className="space-y-5">
              <div className="grid grid-cols-1 lg:grid-cols-3 gap-5">
                {/* Manual Banks Form */}
                <div className="p-4 bg-slate-50 rounded-2xl border border-slate-200 space-y-3">
                  <label className="flex items-center space-x-2 font-bold text-slate-800 cursor-pointer">
                    <input
                      type="checkbox"
                      checked={paymentConfig.manual_transfer_enabled}
                      onChange={(e) =>
                        setPaymentConfig({ ...paymentConfig, manual_transfer_enabled: e.target.checked })
                      }
                    />
                    <span>1. Transfer Bank Manual</span>
                  </label>
                  <p className="text-[11px] text-slate-500">
                    Pilih rekening bank dari modul <strong>Keuangan Platform → Rekening &amp; Kategori</strong> yang akan ditampilkan ke tenant:
                  </p>
                  <div className="space-y-2">
                    {(paymentConfig.available_bank_accounts || []).length === 0 ? (
                      <p className="text-[11px] text-amber-700 bg-amber-50 border border-amber-200 rounded-xl p-2.5">
                        Belum ada rekening bank aktif. Tambahkan atau edit rekening melalui menu{' '}
                        <strong>Keuangan Platform → Rekening &amp; Kategori</strong>.
                      </p>
                    ) : (
                      (paymentConfig.available_bank_accounts || []).map((acc) => {
                        const isSelected = paymentConfig.manual_banks.some(
                          (mb) => mb.account_id === acc.id || mb.account_number === acc.account_number
                        );
                        return (
                          <label
                            key={acc.id}
                            className={`flex items-start gap-2.5 p-3 rounded-xl border cursor-pointer transition-colors ${
                              isSelected
                                ? 'bg-teal-50/70 border-teal-300'
                                : 'bg-white border-slate-200 hover:bg-slate-50'
                            }`}
                          >
                            <input
                              type="checkbox"
                              checked={isSelected}
                              onChange={(e) => {
                                const checked = e.target.checked;
                                const nextManualBanks = checked
                                  ? [
                                      ...paymentConfig.manual_banks.filter(
                                        (mb) => mb.account_id !== acc.id
                                      ),
                                      {
                                        account_id: acc.id,
                                        bank_name: acc.bank_name,
                                        account_number: acc.account_number,
                                        account_holder: acc.account_holder,
                                      },
                                    ]
                                  : paymentConfig.manual_banks.filter(
                                      (mb) => mb.account_id !== acc.id && mb.account_number !== acc.account_number
                                    );
                                setPaymentConfig({
                                  ...paymentConfig,
                                  manual_banks: nextManualBanks,
                                });
                              }}
                              className="mt-0.5 rounded text-teal-600"
                            />
                            <div className="min-w-0 flex-1">
                              <div className="flex items-center justify-between gap-2">
                                <span className="font-bold text-slate-900">{acc.name}</span>
                                <span className="text-[10px] font-mono px-1.5 py-0.5 rounded bg-slate-100 text-slate-600">
                                  {acc.code}
                                </span>
                              </div>
                              <p className="text-[11px] text-slate-600 font-mono mt-0.5">
                                {acc.bank_name} · {acc.account_number}
                              </p>
                              <p className="text-[11px] text-slate-500">a.n. {acc.account_holder}</p>
                            </div>
                          </label>
                        );
                      })
                    )}
                  </div>
                  <p className="text-[11px] text-slate-500">
                    Untuk menambah atau mengubah data rekening, silakan kelola melalui{' '}
                    <strong>Keuangan Platform → Rekening &amp; Kategori</strong>.
                  </p>
                </div>

                {/* QRIS Statis Form */}
                <div className="p-4 bg-slate-50 rounded-2xl border border-slate-200 space-y-3">
                  <label className="flex items-center space-x-2 font-bold text-slate-800 cursor-pointer">
                    <input
                      type="checkbox"
                      checked={paymentConfig.qris_enabled}
                      onChange={(e) => setPaymentConfig({ ...paymentConfig, qris_enabled: e.target.checked })}
                    />
                    <span>2. Pembayaran QRIS Statis</span>
                  </label>
                  <div>
                    <label className="block font-bold text-slate-600 mb-1">Nama Merchant QRIS</label>
                    <input
                      type="text"
                      value={paymentConfig.qris_merchant_name}
                      onChange={(e) => setPaymentConfig({ ...paymentConfig, qris_merchant_name: e.target.value })}
                      placeholder="PT SalamPOS Teknologi Indonesia"
                      className="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl"
                    />
                  </div>
                  <div>
                    <label className="block font-bold text-slate-600 mb-1">NMID (Opsional)</label>
                    <input
                      type="text"
                      value={paymentConfig.qris_nmid}
                      onChange={(e) => setPaymentConfig({ ...paymentConfig, qris_nmid: e.target.value })}
                      placeholder="ID1020304050607"
                      className="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl font-mono"
                    />
                  </div>
                  <div>
                    <label className="block font-bold text-slate-600 mb-1">Instruksi Singkat untuk Tenant</label>
                    <textarea
                      rows={2}
                      value={paymentConfig.qris_notes}
                      onChange={(e) => setPaymentConfig({ ...paymentConfig, qris_notes: e.target.value })}
                      className="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl"
                    />
                  </div>
                  <div className="p-3 bg-white rounded-xl border border-slate-200 space-y-2">
                    <p className="font-bold text-slate-700">Gambar Kode QRIS (PNG/JPG)</p>
                    {paymentConfig.has_qris_image && paymentConfig.qris_image_url && (
                      <div className="flex justify-center">
                        <img
                          src={paymentConfig.qris_image_url}
                          alt="Preview QRIS"
                          className="w-28 h-28 object-contain rounded-lg border border-slate-200 p-1"
                        />
                      </div>
                    )}
                    <label className="w-full py-2 px-3 bg-teal-50 hover:bg-teal-100 text-teal-800 border border-teal-200 rounded-xl font-bold flex items-center justify-center space-x-1.5 cursor-pointer">
                      <Upload className="w-3.5 h-3.5" />
                      <span>{uploadingQris ? 'Mengunggah QRIS...' : paymentConfig.has_qris_image ? 'Ganti Gambar QRIS' : 'Unggah Gambar QRIS'}</span>
                      <input
                        type="file"
                        accept=".jpg,.jpeg,.png,.webp"
                        disabled={uploadingQris}
                        onChange={(e) => handleUploadQrisImage(e.target.files?.[0] || null)}
                        className="hidden"
                      />
                    </label>
                  </div>
                </div>

                {/* Gateway Form */}
                <div className="p-4 bg-slate-50 rounded-2xl border border-slate-200 space-y-3">
                  <label className="flex items-center space-x-2 font-bold text-slate-800 cursor-pointer">
                    <input
                      type="checkbox"
                      checked={paymentConfig.gateway_enabled}
                      onChange={(e) => setPaymentConfig({ ...paymentConfig, gateway_enabled: e.target.checked })}
                    />
                    <span>3. Payment Gateway Otomatis</span>
                  </label>
                  <div className="grid grid-cols-2 gap-3">
                    <div>
                      <label className="block font-bold text-slate-600 mb-1">Provider</label>
                      <select
                        value={paymentConfig.gateway_provider}
                        onChange={(e) =>
                          setPaymentConfig({ ...paymentConfig, gateway_provider: e.target.value as any })
                        }
                        className="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl"
                      >
                        <option value="midtrans">Midtrans</option>
                        <option value="xendit">Xendit</option>
                        <option value="tripay">Tripay</option>
                      </select>
                    </div>
                    <div>
                      <label className="block font-bold text-slate-600 mb-1">Mode</label>
                      <select
                        value={paymentConfig.gateway_mode}
                        onChange={(e) => setPaymentConfig({ ...paymentConfig, gateway_mode: e.target.value as any })}
                        className="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl"
                      >
                        <option value="sandbox">Sandbox (Uji Coba)</option>
                        <option value="production">Production (Live)</option>
                      </select>
                    </div>
                  </div>
                  <div>
                    <label className="block font-bold text-slate-600 mb-1">Client Key / Public Key</label>
                    <input
                      type="text"
                      value={paymentConfig.gateway_client_key}
                      onChange={(e) => setPaymentConfig({ ...paymentConfig, gateway_client_key: e.target.value })}
                      className="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl font-mono"
                    />
                  </div>
                  <div>
                    <label className="block font-bold text-slate-600 mb-1">Server Key / Secret Key</label>
                    <input
                      type="password"
                      value={paymentConfig.gateway_server_key}
                      onChange={(e) => setPaymentConfig({ ...paymentConfig, gateway_server_key: e.target.value })}
                      className="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl font-mono"
                    />
                  </div>
                </div>
              </div>

              <div className="flex justify-end">
                <button
                  type="submit"
                  disabled={savingConfig}
                  className="px-5 py-2.5 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl font-bold cursor-pointer disabled:opacity-50"
                >
                  {savingConfig ? 'Menyimpan...' : 'Simpan Konfigurasi Pembayaran'}
                </button>
              </div>
            </form>
          )}
        </div>
      )}

      {/* Modal Verifikasi & Audit Pembayaran Invoice (2-Column Workspace) */}
      {verifyModalInv && (() => {
        let parsedAddons: {
          addon_extra_branches?: number;
          addon_extra_cashiers?: number;
          addon_extra_products?: number;
          addon_amount?: number;
        } | null = null;
        if (verifyModalInv.addon_payload) {
          try {
            parsedAddons = JSON.parse(verifyModalInv.addon_payload);
          } catch {
            parsedAddons = null;
          }
        }
        const isPaid = verifyModalInv.status === 'paid';
        const isPendingVerif = verifyModalInv.status === 'pending_verification';
        const activePreviewUrl = localAdminProofUrl || proofBlobUrl;
        const activePreviewIsPdf = localAdminProofUrl
          ? adminProofFile?.type === 'application/pdf'
          : proofMime.includes('pdf');

        return (
          <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-3 sm:p-4 pb-[max(0.75rem,env(safe-area-inset-bottom,0px))]">
            <div className="bg-white rounded-2xl shadow-2xl w-full max-w-4xl max-h-[90dvh] flex flex-col overflow-hidden border border-slate-200">
              {/* Header */}
              <div className="px-4 py-3 border-b border-slate-100 flex items-center justify-between bg-slate-50/80 shrink-0 gap-2">
                <div className="flex items-center space-x-2.5 min-w-0">
                  <ShieldCheck className="w-5 h-5 text-[#0D9488] shrink-0" />
                  <div className="min-w-0">
                    <h3 className="font-bold text-sm text-slate-900 truncate">
                      {isPaid
                        ? `Arsip Audit Pembayaran ${verifyModalInv.invoice_number}`
                        : isPendingVerif
                        ? `Verifikasi Bukti Pembayaran ${verifyModalInv.invoice_number}`
                        : `Pelunasan Manual Admin ${verifyModalInv.invoice_number}`}
                    </h3>
                    <p className="text-[11px] text-slate-500 truncate">
                      {verifyModalInv.tenant_name} · {verifyModalInv.plan_name} ({verifyModalInv.duration_months} Bulan)
                    </p>
                  </div>
                </div>
                <button
                  type="button"
                  onClick={() => setVerifyModalInv(null)}
                  aria-label="Tutup Modal Verifikasi"
                  className="w-11 h-11 min-w-[44px] min-h-[44px] flex items-center justify-center text-slate-400 hover:text-slate-700 hover:bg-slate-200/70 rounded-xl cursor-pointer shrink-0"
                >
                  <X className="w-4 h-4" />
                </button>
              </div>

              {/* Body: 2 Columns */}
              <div className="p-4 sm:p-5 overflow-y-auto flex-1 min-h-0 grid grid-cols-1 lg:grid-cols-12 gap-5 text-xs">
                {/* Left Column: Invoice Breakdown & Audit Form */}
                <div className="lg:col-span-7 space-y-4">
                  {/* Invoice Summary Card */}
                  <div className="p-4 bg-slate-50 rounded-2xl border border-slate-200 space-y-2 tabular-nums">
                    <div className="flex items-center justify-between">
                      <span className="text-slate-500 font-semibold">Nominal Paket &amp; Add-On</span>
                      <span className="font-bold text-slate-800">
                        Rp {Math.round(verifyModalInv.amount).toLocaleString('id-ID')}
                      </span>
                    </div>
                    {parsedAddons && (
                      <p className="text-[11px] text-teal-800 font-semibold">
                        Termasuk Add-On:{' '}
                        {parsedAddons.addon_extra_branches ? `+${parsedAddons.addon_extra_branches} Cabang ` : ''}
                        {parsedAddons.addon_extra_cashiers ? `+${parsedAddons.addon_extra_cashiers} Kasir ` : ''}
                        {parsedAddons.addon_extra_products ? `+${parsedAddons.addon_extra_products} Produk` : ''}
                      </p>
                    )}
                    <div className="flex items-center justify-between">
                      <span className="text-slate-500 font-semibold">Kode Unik Identifikasi</span>
                      <span className="font-mono font-bold text-slate-700">
                        +{Number(verifyModalInv.unique_code || 0).toLocaleString('id-ID')}
                      </span>
                    </div>
                    <div className="pt-2 border-t border-slate-200 flex items-center justify-between">
                      <span className="font-bold text-slate-700">Total Wajib Masuk Rekening</span>
                      <span className="text-lg font-black text-teal-800">
                        Rp {Math.round(verifyModalInv.total_payable).toLocaleString('id-ID')}
                      </span>
                    </div>
                    <div className="flex flex-wrap gap-x-4 gap-y-1 pt-1 text-[11px] text-slate-500">
                      <span>
                        Jalur: <strong className="text-slate-700">{verifyModalInv.payment_channel || verifyModalInv.payment_mode}</strong>
                      </span>
                      {verifyModalInv.due_date && (
                        <span>
                          Jatuh Tempo: <strong>{new Date(verifyModalInv.due_date).toLocaleDateString('id-ID')}</strong>
                        </span>
                      )}
                    </div>
                  </div>

                  {/* Mode C: Paid Read-Only Audit Record */}
                  {isPaid ? (
                    <div className="p-4 bg-emerald-50/70 rounded-2xl border border-emerald-200 space-y-2">
                      <p className="font-black text-emerald-900 flex items-center space-x-1.5">
                        <CheckCircle2 className="w-4 h-4 text-emerald-600" />
                        <span>Invoice Telah Lunas &amp; Terverifikasi</span>
                      </p>
                      <div className="grid grid-cols-2 gap-2 text-[11px]">
                        <div>
                          <span className="text-slate-500 block">Waktu Lunas</span>
                          <strong className="text-slate-800">
                            {verifyModalInv.paid_at ? new Date(verifyModalInv.paid_at).toLocaleString('id-ID') : '-'}
                          </strong>
                        </div>
                        <div>
                          <span className="text-slate-500 block">Diverifikasi Oleh</span>
                          <strong className="text-slate-800">
                            {verifyModalInv.verified_by_name || 'Webhook Payment Gateway'}
                          </strong>
                        </div>
                        <div>
                          <span className="text-slate-500 block">Nama Pengirim</span>
                          <strong className="text-slate-800">{verifyModalInv.sender_name || '-'}</strong>
                        </div>
                        <div>
                          <span className="text-slate-500 block">Bank / Kanal Penerimaan</span>
                          <strong className="text-slate-800">{verifyModalInv.sender_bank || '-'}</strong>
                        </div>
                        {verifyModalInv.gateway_reference && (
                          <div className="col-span-2">
                            <span className="text-slate-500 block">Nomor Referensi / Mutasi</span>
                            <strong className="font-mono text-slate-800">{verifyModalInv.gateway_reference}</strong>
                          </div>
                        )}
                        {verifyModalInv.notes && (
                          <div className="col-span-2">
                            <span className="text-slate-500 block">Catatan &amp; Jejak Verifikasi</span>
                            <p className="text-slate-700 whitespace-pre-line mt-0.5">{verifyModalInv.notes}</p>
                          </div>
                        )}
                      </div>
                    </div>
                  ) : (
                    <>
                      {/* Keterangan Klaim Pengirim (jika pending_verification) atau Form Wajib (jika unpaid/rejected) */}
                      {isPendingVerif ? (
                        <div className="p-4 bg-indigo-50/70 rounded-2xl border border-indigo-200 space-y-2">
                          <p className="font-black text-indigo-950">Keterangan Konfirmasi Pembayaran Tenant</p>
                          <div className="grid grid-cols-2 gap-2 text-[11px]">
                            <div>
                              <span className="text-indigo-700 block">Nama Pengirim</span>
                              <strong className="text-slate-900">{verifyModalInv.sender_name || '-'}</strong>
                            </div>
                            <div>
                              <span className="text-indigo-700 block">Bank / E-Wallet Asal</span>
                              <strong className="text-slate-900">{verifyModalInv.sender_bank || '-'}</strong>
                            </div>
                          </div>
                          {verifyModalInv.notes && (
                            <p className="text-[11px] text-slate-600 pt-1">Catatan: {verifyModalInv.notes}</p>
                          )}
                        </div>
                      ) : (
                        <div className="p-3.5 bg-amber-50 border border-amber-200 rounded-2xl space-y-3">
                          <div className="flex items-start space-x-2 text-amber-900">
                            <AlertTriangle className="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                            <div>
                              <p className="font-bold">Tenant belum mengunggah konfirmasi transfer.</p>
                              <p className="text-[11px] text-amber-800">
                                Untuk menjaga integritas audit keuangan, wajib isi data pembayar / bukti mutasi sebelum melunaskan invoice ini.
                              </p>
                            </div>
                          </div>
                          <div className="grid grid-cols-2 gap-3">
                            <div>
                              <label className="block font-bold text-slate-700 mb-1">
                                Nama Pembayar / Pengirim <span className="text-rose-600">*</span>
                              </label>
                              <input
                                type="text"
                                value={manualSenderName}
                                onChange={(e) => setManualSenderName(e.target.value)}
                                placeholder="Contoh: CV Maju Jaya"
                                className="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl"
                              />
                            </div>
                            <div>
                              <label className="block font-bold text-slate-700 mb-1">
                                Bank / Kanal Penerimaan <span className="text-rose-600">*</span>
                              </label>
                              <input
                                type="text"
                                value={manualSenderBank}
                                onChange={(e) => setManualSenderBank(e.target.value)}
                                placeholder="BCA / QRIS / Tunai B2B"
                                className="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl"
                              />
                            </div>
                          </div>
                        </div>
                      )}

                      <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                          <label className="block font-bold text-slate-700 mb-1">Nomor Referensi / Mutasi (Opsional)</label>
                          <input
                            type="text"
                            value={paymentRef}
                            onChange={(e) => setPaymentRef(e.target.value)}
                            placeholder="Misal: TRF-BCA-20261202"
                            className="w-full px-3 py-2 border border-slate-200 rounded-xl font-mono"
                          />
                        </div>
                        <div>
                          <label className="block font-bold text-slate-700 mb-1">Unggah Bukti Mutasi Admin (Opsional)</label>
                          <label className="w-full px-3 py-2 border border-dashed border-slate-300 hover:border-teal-500 rounded-xl flex items-center space-x-2 cursor-pointer text-slate-600">
                            <Upload className="w-3.5 h-3.5 text-slate-400 shrink-0" />
                            <span className="truncate font-semibold">
                              {adminProofFile ? adminProofFile.name : 'Lampirkan screenshot mutasi'}
                            </span>
                            <input
                              type="file"
                              accept=".jpg,.jpeg,.png,.pdf"
                              onChange={(e) => setAdminProofFile(e.target.files?.[0] || null)}
                              className="hidden"
                            />
                          </label>
                        </div>
                      </div>

                      <div>
                        <label className="block font-bold text-slate-700 mb-1">Catatan Verifikasi Internal (Opsional)</label>
                        <input
                          type="text"
                          value={adminNotes}
                          onChange={(e) => setAdminNotes(e.target.value)}
                          placeholder="Misal: Mutasi rekening BCA cocok hingga 3 digit kode unik"
                          className="w-full px-3 py-2 border border-slate-200 rounded-xl"
                        />
                      </div>

                      <label className="flex items-start space-x-2.5 p-3 bg-teal-50/60 border border-teal-200 rounded-xl cursor-pointer">
                        <input
                          type="checkbox"
                          checked={mutationChecked}
                          onChange={(e) => setMutationChecked(e.target.checked)}
                          className="mt-0.5"
                        />
                        <span className="text-[11px] font-bold text-teal-950">
                          Saya menyatakan dana sebesar Rp {Math.round(verifyModalInv.total_payable).toLocaleString('id-ID')} benar-benar telah diterima di rekening mutasi bank/QRIS SalamPOS.
                        </span>
                      </label>

                      <div>
                        <label className="block font-bold text-slate-700 mb-1">Alasan Penolakan (isi hanya jika menolak)</label>
                        <input
                          type="text"
                          value={rejectReason}
                          onChange={(e) => setRejectReason(e.target.value)}
                          placeholder="Misal: Nominal transfer tidak sesuai / dana belum masuk"
                          className="w-full px-3 py-2 border border-slate-200 rounded-xl"
                        />
                      </div>

                      {verifyError && (
                        <div className="p-2.5 bg-rose-50 border border-rose-200 text-rose-800 rounded-xl text-[11px] font-bold">
                          {verifyError}
                        </div>
                      )}
                    </>
                  )}
                </div>

                {/* Right Column: Payment Proof Preview */}
                <div className="lg:col-span-5 flex flex-col bg-slate-50 rounded-2xl border border-slate-200 overflow-hidden min-h-[280px]">
                  <div className="px-4 py-2.5 border-b border-slate-200 bg-white flex items-center justify-between">
                    <span className="font-bold text-slate-800 flex items-center space-x-1.5">
                      <FileText className="w-4 h-4 text-[#0D9488]" />
                      <span>Preview Bukti Transfer</span>
                    </span>
                    {activePreviewUrl && (
                      <a
                        href={activePreviewUrl}
                        target="_blank"
                        rel="noreferrer"
                        className="text-[11px] font-bold text-teal-700 hover:underline inline-flex items-center space-x-1"
                      >
                        <span>Buka Tab Baru</span>
                        <ExternalLink className="w-3 h-3" />
                      </a>
                    )}
                  </div>
                  <div className="flex-1 p-4 flex items-center justify-center">
                    {loadingProof ? (
                      <p className="text-slate-400">Memuat lampiran bukti pembayaran...</p>
                    ) : activePreviewUrl ? (
                      activePreviewIsPdf ? (
                        <iframe
                          src={activePreviewUrl}
                          title="Bukti Transfer PDF"
                          className="w-full h-72 rounded-xl border border-slate-200 bg-white"
                        />
                      ) : (
                        <img
                          src={activePreviewUrl}
                          alt="Bukti Pembayaran Invoice"
                          className="max-h-80 w-auto object-contain rounded-xl border border-slate-200 shadow-xs bg-white"
                        />
                      )
                    ) : (
                      <div className="text-center space-y-2 text-slate-400 max-w-xs">
                        <FileText className="w-10 h-10 mx-auto text-slate-300" />
                        <p className="font-bold text-slate-500">Belum Ada Lampiran Bukti</p>
                        <p className="text-[11px]">
                          {isPaid
                            ? 'Invoice dilunaskan otomatis via gateway atau tanpa file gambar terlampir.'
                            : 'Tenant belum mengunggah file bukti transfer, atau Anda dapat melampirkan bukti mutasi bank di kolom kiri.'}
                        </p>
                      </div>
                    )}
                  </div>
                </div>
              </div>

              {/* Footer Actions */}
              <div className="p-4 border-t border-slate-100 bg-slate-50/60 flex justify-end space-x-2 shrink-0 text-xs">
                {isPaid ? (
                  <button
                    type="button"
                    onClick={() => setVerifyModalInv(null)}
                    className="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white rounded-xl font-bold cursor-pointer"
                  >
                    Tutup Arsip
                  </button>
                ) : (
                  <>
                    <button
                      type="button"
                      onClick={() => setVerifyModalInv(null)}
                      className="px-4 py-2 bg-white border border-slate-200 text-slate-600 rounded-xl font-bold cursor-pointer"
                    >
                      Batal
                    </button>
                    <button
                      type="button"
                      disabled={verifying}
                      onClick={() => handleVerifyInvoice('reject')}
                      className="px-4 py-2 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded-xl font-bold cursor-pointer disabled:opacity-50"
                    >
                      Tolak Pembayaran
                    </button>
                    <button
                      type="button"
                      disabled={verifying || !mutationChecked}
                      onClick={() => handleVerifyInvoice('approve')}
                      className="px-4 py-2 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl font-bold cursor-pointer disabled:opacity-40"
                    >
                      {verifying ? 'Memproses...' : 'Setujui & Aktifkan Paket'}
                    </button>
                  </>
                )}
              </div>
            </div>
          </div>
        );
      })()}

      {/* Modal Terbitkan Invoice */}
      {isCreateInvOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-3 sm:p-4 pb-[max(0.75rem,env(safe-area-inset-bottom,0px))]">
          <div className="bg-white rounded-2xl shadow-2xl w-full max-w-md max-h-[90dvh] flex flex-col overflow-hidden border border-slate-200">
            <div className="px-4 py-3 border-b border-slate-100 flex items-center justify-between shrink-0">
              <h3 className="font-bold text-sm text-slate-800">Terbitkan Invoice Tagihan Baru</h3>
              <button
                type="button"
                onClick={() => setIsCreateInvOpen(false)}
                aria-label="Tutup Modal Invoice"
                className="w-11 h-11 min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100 cursor-pointer"
              >
                <X className="w-4 h-4" />
              </button>
            </div>
            <form onSubmit={handleCreateInvoice} className="p-4 sm:p-5 space-y-3.5 text-xs overflow-y-auto flex-1 min-h-0">
              <div>
                <label className="block font-bold text-slate-700 mb-1">Tenant</label>
                <select
                  value={newInvTenantId}
                  onChange={(e) => setNewInvTenantId(e.target.value)}
                  className="w-full min-h-[44px] px-3 py-2 border border-slate-200 rounded-xl bg-white"
                >
                  {tenantsOpt.map((t) => (
                    <option key={t.id} value={t.id}>
                      {t.name}
                    </option>
                  ))}
                </select>
              </div>
              <div>
                <label className="block font-bold text-slate-700 mb-1">Paket Langganan</label>
                <select
                  value={newInvPlanId}
                  onChange={(e) => setNewInvPlanId(e.target.value)}
                  className="w-full min-h-[44px] px-3 py-2 border border-slate-200 rounded-xl bg-white"
                >
                  {plansOpt.map((p) => (
                    <option key={p.id} value={p.id}>
                      {p.name} (Rp {Math.round(p.price_monthly).toLocaleString('id-ID')}/bln)
                    </option>
                  ))}
                </select>
              </div>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="block font-bold text-slate-700 mb-1">Durasi</label>
                  <select
                    value={newInvMonths}
                    onChange={(e) => setNewInvMonths(Number(e.target.value))}
                    className="w-full min-h-[44px] px-3 py-2 border border-slate-200 rounded-xl bg-white"
                  >
                    <option value={1}>Bulanan (1 Bulan)</option>
                    <option value={12}>Tahunan (12 Bulan)</option>
                  </select>
                </div>
                <div>
                  <label className="block font-bold text-slate-700 mb-1">Metode</label>
                  <select
                    value={newInvMode}
                    onChange={(e) => setNewInvMode(e.target.value as any)}
                    className="w-full min-h-[44px] px-3 py-2 border border-slate-200 rounded-xl bg-white"
                  >
                    <option value="manual_transfer">Transfer Manual</option>
                    <option value="qris">QRIS Statis</option>
                    <option value="payment_gateway">Payment Gateway</option>
                  </select>
                </div>
              </div>
              <div>
                <label className="block font-bold text-slate-700 mb-1">Catatan (Opsional)</label>
                <input
                  type="text"
                  value={newInvNotes}
                  onChange={(e) => setNewInvNotes(e.target.value)}
                  className="w-full min-h-[44px] px-3 py-2 border border-slate-200 rounded-xl"
                />
              </div>
              <div className="flex justify-end space-x-2 pt-2">
                <button
                  type="button"
                  onClick={() => setIsCreateInvOpen(false)}
                  className="min-h-[44px] px-4 py-2 bg-slate-100 text-slate-700 rounded-xl font-bold cursor-pointer"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={creatingInv}
                  className="min-h-[44px] px-4 py-2 bg-[#0D9488] text-white rounded-xl font-bold cursor-pointer disabled:opacity-50"
                >
                  {creatingInv ? 'Menerbitkan...' : 'Terbitkan Invoice'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
