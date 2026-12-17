import React, { useState } from 'react';
import { apiClient } from '../../services/api/apiClient';
import { usePosStore } from '../../stores/usePosStore';
import { usePlatformStore } from '../../stores/usePlatformStore';
import { getTokenStorageKey, getUserStorageKey } from '../../utils/ecosystem';
import type { ExperienceModeCode } from '../../services/api/experienceService';
import {
  Store,
  User,
  Mail,
  Phone,
  Lock,
  MapPin,
  CheckCircle2,
  ArrowRight,
  ArrowLeft,
  Sparkles,
  Loader2,
  X,
  Zap,
  AlertCircle,
  Briefcase,
  Building2,
} from 'lucide-react';

interface NewTenantOnboardingModalProps {
  isOpen: boolean;
  onClose: () => void;
  onComplete: (tenantData: any) => void;
}

const EXPERIENCE_MODE_OPTIONS: Array<{
  code: ExperienceModeCode;
  name: string;
  badge?: string;
  target: string;
  description: string;
  Icon: React.ComponentType<{ className?: string }>;
}> = [
  {
    code: 'simple',
    name: 'Simple',
    badge: 'Direkomendasikan untuk Mulai',
    target: 'Usaha kecil, warung, gerai makanan/minuman & usaha rumahan',
    description:
      'Tampilan sederhana untuk menjalankan usaha sehari-hari. Fokus pada transaksi, produk, stok, dan laporan dasar.',
    Icon: Sparkles,
  },
  {
    code: 'business',
    name: 'Business',
    target: 'UMKM berkembang & toko dengan operasional lengkap',
    description:
      'Kelola penjualan, persediaan, pembelian, pelanggan, dan keuangan dalam satu aplikasi.',
    Icon: Briefcase,
  },
  {
    code: 'professional',
    name: 'Professional',
    target: 'Retail besar, distributor & usaha multi-cabang',
    description:
      'Pengelolaan bisnis tingkat lanjut dengan fitur operasional, analitik, dan dukungan multi-cabang.',
    Icon: Building2,
  },
];

const PLAN_LABELS: Record<'trial' | 'starter' | 'business', string> = {
  trial: 'Uji Coba Gratis 30 Hari (Free Trial)',
  starter: 'Paket Starter (Rp40.000/bulan)',
  business: 'Paket Business (Rp119.000/bulan)',
};

export const NewTenantOnboardingModal: React.FC<NewTenantOnboardingModalProps> = ({
  isOpen,
  onClose,
  onComplete,
}) => {
  const [step, setStep] = useState<1 | 2 | 3 | 4 | 5>(1);
  const [isSubmitting, setIsSubmitting] = useState(false);

  // Step 1: Owner
  const [ownerName, setOwnerName] = useState('');
  const [email, setEmail] = useState('');
  const [phone, setPhone] = useState('');
  const [password, setPassword] = useState('');

  // Step 2: Store Profile
  const [storeName, setStoreName] = useState('');
  const [businessType, setBusinessType] = useState('retail');
  const [city, setCity] = useState('Jakarta');

  // Step 3: Experience Mode (default: simple untuk tenant baru)
  const [selectedExperienceMode, setSelectedExperienceMode] = useState<ExperienceModeCode>('simple');

  // Step 4: Plan
  const [selectedPlan, setSelectedPlan] = useState<'trial' | 'starter' | 'business'>('trial');
  const [errorMsg, setErrorMsg] = useState<string | null>(null);
  const [registeredResult, setRegisteredResult] = useState<any | null>(null);

  const resetFormState = () => {
    setStep(1);
    setIsSubmitting(false);
    setOwnerName('');
    setEmail('');
    setPhone('');
    setPassword('');
    setStoreName('');
    setBusinessType('retail');
    setCity('Jakarta');
    setSelectedExperienceMode('simple');
    setSelectedPlan('trial');
    setErrorMsg(null);
    setRegisteredResult(null);
  };

  if (!isOpen) return null;

  const selectedModeMeta =
    EXPERIENCE_MODE_OPTIONS.find((m) => m.code === selectedExperienceMode) ||
    EXPERIENCE_MODE_OPTIONS[0];

  const handleNextStep1 = (e: React.FormEvent) => {
    e.preventDefault();
    if (!ownerName.trim() || !email.trim() || password.length < 8) return;
    setErrorMsg(null);
    setStep(2);
  };

  const handleNextStep2 = (e: React.FormEvent) => {
    e.preventDefault();
    if (!storeName.trim()) return;
    setErrorMsg(null);
    setStep(3);
  };

  const handleNextStep3 = () => {
    setErrorMsg(null);
    setStep(4);
  };

  const handleFinishOnboarding = async () => {
    setIsSubmitting(true);
    setErrorMsg(null);
    setRegisteredResult(null);
    setStep(5);

    try {
      const deviceId = localStorage.getItem('salampos_device_id') || 'pos_web_onboarding';
      const response: any = await apiClient.post('/auth/register-tenant', {
        owner_name: ownerName.trim(),
        email: email.trim(),
        phone: phone.trim() || undefined,
        password,
        store_name: storeName.trim(),
        business_type: businessType,
        city: city.trim() || undefined,
        experience_mode: selectedExperienceMode,
        plan_code: selectedPlan,
        device_identifier: deviceId,
      });

      const { token, user, role, roles, tenant, branch, experience_mode } = response.data;
      const resolvedRole = role || user?.role || 'owner';
      const userPayload = {
        ...user,
        role: resolvedRole,
        roles: Array.isArray(roles) ? roles : [resolvedRole],
        store: tenant?.name || storeName.trim(),
        tenant,
        branch,
      };

      // Bersihkan state tenant / impersonation sebelumnya agar tidak bocor ke tenant baru
      usePlatformStore.getState().stopImpersonation();
      usePlatformStore.getState().setAppContext('tenant');

      localStorage.setItem(getTokenStorageKey(), token);
      localStorage.setItem(getUserStorageKey(), JSON.stringify(userPayload));
      localStorage.removeItem('salampos_cached_customers');
      localStorage.removeItem('salampos_store_settings');
      localStorage.removeItem('salampos_crm_settings');
      usePosStore.getState().clearCart();
      usePosStore.getState().setCachedCustomers([]);

      // Pengaturan operasional awal tetap aman & mandiri (tidak otomatis menyala karena kategori usaha)
      usePosStore.getState().syncStorePosSettings({
        enable_table_management: false,
        enable_dine_in_takeaway: false,
        enable_kitchen_orders: false,
        enable_multi_unit: false,
        recipient_mode: 'optional',
        allow_negative_stock: false,
        enable_fnb_mode: false,
      });
      if (branch?.id) {
        usePosStore.getState().setActiveBranch(branch.id, branch.name);
      }

      setRegisteredResult({
        userPayload,
        tenant,
        branch,
        experienceMode: (experience_mode || selectedExperienceMode) as ExperienceModeCode,
      });
    } catch (err: any) {
      setErrorMsg(
        err?.response?.data?.detail ||
          err?.response?.data?.message ||
          err?.message ||
          'Gagal mendaftarkan toko. Periksa kembali data Anda.'
      );
    } finally {
      setIsSubmitting(false);
    }
  };

  const handleLaunchStore = () => {
    const payload = registeredResult?.userPayload;
    if (!payload) return;
    onComplete(payload);
    onClose();
    resetFormState();
  };

  const handleCancelClose = () => {
    if (isSubmitting) return;
    if (registeredResult?.userPayload) {
      handleLaunchStore();
      return;
    }
    resetFormState();
    onClose();
  };

  return (
    <div className="fixed inset-0 z-50 flex items-start sm:items-center justify-center bg-slate-900/75 backdrop-blur-xs p-3 sm:p-4 animate-fade-in overflow-y-auto">
      <div className="bg-white rounded-3xl shadow-2xl w-full max-w-2xl overflow-hidden border border-slate-100 flex flex-col my-2 sm:my-6">
        {/* Modal Header */}
        <div className="bg-[#115E59] text-white p-5 sm:p-6 relative">
          <button
            type="button"
            onClick={handleCancelClose}
            disabled={isSubmitting}
            aria-label="Tutup onboarding"
            className="absolute top-4 right-4 p-1.5 rounded-full hover:bg-white/20 text-white/80 hover:text-white transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
          >
            <X className="w-5 h-5" />
          </button>

          <div className="flex items-center space-x-3 mb-2">
            <div className="w-10 h-10 rounded-xl bg-teal-400 text-[#115E59] flex items-center justify-center font-black text-xl shadow-md shrink-0">
              S
            </div>
            <div>
              <h2 className="text-lg font-black tracking-tight">KTipen Cloud Onboarding</h2>
              <p className="text-xs text-teal-100">
                Pendaftaran Organisasi Baru &amp; Setup Toko Otomatis
              </p>
            </div>
          </div>

          {/* 5-Step Progress Indicator */}
          <div className="grid grid-cols-5 gap-1.5 sm:gap-2 mt-4 pt-4 border-t border-teal-700/60 text-center text-[10px] font-bold">
            {[
              { num: 1, label: '1. Akun' },
              { num: 2, label: '2. Usaha' },
              { num: 3, label: '3. Tampilan' },
              { num: 4, label: '4. Paket' },
              { num: 5, label: '5. Siap' },
            ].map((s) => (
              <div key={s.num} className={step >= s.num ? 'text-teal-200' : 'text-teal-400/40'}>
                <div
                  className={`h-1.5 rounded-full mb-1 transition-colors ${
                    step >= s.num ? 'bg-teal-300' : 'bg-teal-800'
                  }`}
                />
                <span className="truncate block">{s.label}</span>
              </div>
            ))}
          </div>
        </div>

        {/* Modal Body */}
        <div className="p-5 sm:p-6">
          {/* STEP 1: Owner Information */}
          {step === 1 && (
            <form onSubmit={handleNextStep1} className="space-y-4 text-xs">
              <div>
                <h3 className="font-extrabold text-sm text-slate-800">
                  Langkah 1: Informasi Pemilik Akun Toko
                </h3>
                <p className="text-slate-500 text-[11px] mt-0.5">
                  Akun ini akan menjadi Pemilik Utama (Owner) dengan kendali penuh atas toko Anda.
                </p>
              </div>

              <div>
                <label className="block font-bold text-slate-700 mb-1">Nama Lengkap Pemilik</label>
                <div className="relative">
                  <User className="w-4 h-4 text-slate-400 absolute left-3.5 top-3 pointer-events-none" />
                  <input
                    type="text"
                    required
                    value={ownerName}
                    onChange={(e) => setOwnerName(e.target.value)}
                    placeholder="Contoh: Budi Santoso"
                    className="w-full pl-10 pr-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-teal-500 focus:bg-white outline-none"
                    autoFocus
                  />
                </div>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="block font-bold text-slate-700 mb-1">Email Bisnis</label>
                  <div className="relative">
                    <Mail className="w-4 h-4 text-slate-400 absolute left-3.5 top-3 pointer-events-none" />
                    <input
                      type="email"
                      required
                      value={email}
                      onChange={(e) => setEmail(e.target.value)}
                      placeholder="owner@toko.id"
                      className="w-full pl-10 pr-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-teal-500 focus:bg-white outline-none"
                    />
                  </div>
                </div>

                <div>
                  <label className="block font-bold text-slate-700 mb-1">Nomor HP / Telepon</label>
                  <div className="relative">
                    <Phone className="w-4 h-4 text-slate-400 absolute left-3.5 top-3 pointer-events-none" />
                    <input
                      type="tel"
                      value={phone}
                      onChange={(e) => setPhone(e.target.value)}
                      placeholder="0812xxxxxxxx"
                      className="w-full pl-10 pr-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-teal-500 focus:bg-white outline-none"
                    />
                  </div>
                </div>
              </div>

              <div>
                <label className="block font-bold text-slate-700 mb-1">Kata Sandi Utama</label>
                <div className="relative">
                  <Lock className="w-4 h-4 text-slate-400 absolute left-3.5 top-3 pointer-events-none" />
                  <input
                    type="password"
                    required
                    minLength={8}
                    value={password}
                    onChange={(e) => setPassword(e.target.value)}
                    placeholder="Minimal 8 karakter"
                    className="w-full pl-10 pr-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-teal-500 focus:bg-white outline-none"
                  />
                </div>
              </div>

              <div className="pt-2 flex justify-end">
                <button
                  type="submit"
                  className="px-5 py-2.5 bg-[#0D9488] hover:bg-[#0F766E] text-white font-bold rounded-xl shadow-md shadow-teal-600/20 flex items-center space-x-2 transition-all cursor-pointer"
                >
                  <span>Lanjut: Profil Usaha</span>
                  <ArrowRight className="w-4 h-4" />
                </button>
              </div>
            </form>
          )}

          {/* STEP 2: Store Profile & Business Characteristics */}
          {step === 2 && (
            <form onSubmit={handleNextStep2} className="space-y-4 text-xs">
              <div>
                <h3 className="font-extrabold text-sm text-slate-800">
                  Langkah 2: Profil &amp; Kategori Usaha
                </h3>
                <p className="text-slate-500 text-[11px] mt-0.5">
                  Kategori usaha menggambarkan karakteristik bisnis Anda dan memberikan rekomendasi awal, tanpa mengunci fitur produk atau aturan kasir. Fitur operasional seperti meja, Dine-In/Takeaway, dan dapur dapat diaktifkan kapan saja di Pengaturan Toko.
                </p>
              </div>

              <div>
                <label className="block font-bold text-slate-700 mb-1">Nama Toko / Usaha</label>
                <div className="relative">
                  <Store className="w-4 h-4 text-slate-400 absolute left-3.5 top-3 pointer-events-none" />
                  <input
                    type="text"
                    required
                    value={storeName}
                    onChange={(e) => setStoreName(e.target.value)}
                    placeholder="Contoh: Toko Berkah Mandiri"
                    className="w-full pl-10 pr-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-teal-500 focus:bg-white outline-none"
                    autoFocus
                  />
                </div>
              </div>

              <div>
                <label className="block font-bold text-slate-700 mb-1.5">
                  Kategori Usaha:
                </label>
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                  {[
                    { id: 'retail', label: 'Toko Retail', desc: 'Kelontong, sembako, minimarket, elektronik, perlengkapan rumah, alat tulis' },
                    { id: 'fnb', label: 'Kuliner', desc: 'Kedai kopi, gerai minuman, restoran, bakery, katering, warung makan' },
                    { id: 'fashion', label: 'Fashion', desc: 'Pakaian, sepatu, tas, aksesori, butik, distro' },
                    { id: 'services', label: 'Jasa', desc: 'Laundry, salon, barbershop, bengkel, servis elektronik & layanan' },
                  ].map((cat) => (
                    <button
                      key={cat.id}
                      type="button"
                      onClick={() => setBusinessType(cat.id)}
                      className={`p-3 rounded-xl border text-left transition-all cursor-pointer ${
                        businessType === cat.id
                          ? 'border-[#0D9488] bg-teal-50/70 text-teal-900 shadow-xs'
                          : 'border-slate-200 hover:border-slate-300 bg-white text-slate-600'
                      }`}
                    >
                      <p className="font-bold text-xs">{cat.label}</p>
                      <p className="text-[10px] text-slate-500 mt-0.5 leading-snug">{cat.desc}</p>
                    </button>
                  ))}
                </div>
              </div>

              <div>
                <label className="block font-bold text-slate-700 mb-1">Kota / Lokasi Cabang Utama</label>
                <div className="relative">
                  <MapPin className="w-4 h-4 text-slate-400 absolute left-3.5 top-3 pointer-events-none" />
                  <input
                    type="text"
                    value={city}
                    onChange={(e) => setCity(e.target.value)}
                    placeholder="Kota outlet utama"
                    className="w-full pl-10 pr-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-teal-500 focus:bg-white outline-none"
                  />
                </div>
              </div>

              <div className="pt-2 flex justify-between items-center">
                <button
                  type="button"
                  onClick={() => setStep(1)}
                  className="px-4 py-2 text-slate-600 hover:text-slate-800 font-bold flex items-center space-x-1 cursor-pointer"
                >
                  <ArrowLeft className="w-4 h-4" />
                  <span>Kembali</span>
                </button>
                <button
                  type="submit"
                  className="px-5 py-2.5 bg-[#0D9488] hover:bg-[#0F766E] text-white font-bold rounded-xl shadow-md shadow-teal-600/20 flex items-center space-x-2 transition-all cursor-pointer"
                >
                  <span>Lanjut: Pilih Tampilan</span>
                  <ArrowRight className="w-4 h-4" />
                </button>
              </div>
            </form>
          )}

          {/* STEP 3: Choose Experience Mode */}
          {step === 3 && (
            <div className="space-y-4 text-xs">
              <div>
                <h3 className="font-extrabold text-sm text-slate-800">
                  Langkah 3: Pilih Pengalaman Aplikasi
                </h3>
                <p className="text-slate-500 text-[11px] mt-0.5">
                  Pilih tampilan SalamPOS yang paling nyaman untuk usaha Anda saat ini. Anda bisa mengubahnya kapan saja di Pengaturan Toko tanpa kehilangan data.
                </p>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                {EXPERIENCE_MODE_OPTIONS.map((option) => {
                  const Icon = option.Icon;
                  const isSelected = selectedExperienceMode === option.code;

                  return (
                    <button
                      key={option.code}
                      type="button"
                      onClick={() => setSelectedExperienceMode(option.code)}
                      className={`p-4 rounded-2xl border text-left flex flex-col justify-between transition-all cursor-pointer ${
                        isSelected
                          ? 'border-[#0D9488] bg-teal-50/70 ring-2 ring-[#CCFBF1] shadow-sm'
                          : 'border-slate-200 hover:border-teal-300 bg-white'
                      }`}
                    >
                      <div>
                        <div className="flex items-center justify-between gap-2 mb-3">
                          <div
                            className={`w-10 h-10 rounded-xl flex items-center justify-center shrink-0 ${
                              isSelected ? 'bg-[#0D9488] text-white' : 'bg-slate-100 text-slate-600'
                            }`}
                          >
                            <Icon className="w-5 h-5" />
                          </div>
                          {isSelected && (
                            <CheckCircle2 className="w-5 h-5 text-[#0D9488] shrink-0" />
                          )}
                        </div>

                        <div className="flex flex-wrap items-center gap-1.5">
                          <p className="font-black text-slate-900 text-sm">{option.name}</p>
                        </div>

                        {option.badge && (
                          <span className="inline-block mt-1 px-2 py-0.5 rounded-full bg-teal-100 text-[#0F766E] text-[10px] font-extrabold">
                            {option.badge}
                          </span>
                        )}

                        <p className="text-[11px] text-slate-600 mt-2 leading-relaxed">
                          {option.description}
                        </p>
                      </div>

                      <p className="text-[10px] text-slate-500 mt-3 pt-2.5 border-t border-slate-200/70 leading-snug">
                        Cocok untuk: <span className="font-semibold text-slate-700">{option.target}</span>
                      </p>
                    </button>
                  );
                })}
              </div>

              <div className="pt-2 flex justify-between items-center">
                <button
                  type="button"
                  onClick={() => setStep(2)}
                  className="px-4 py-2 text-slate-600 hover:text-slate-800 font-bold flex items-center space-x-1 cursor-pointer"
                >
                  <ArrowLeft className="w-4 h-4" />
                  <span>Kembali</span>
                </button>
                <button
                  type="button"
                  onClick={handleNextStep3}
                  className="px-5 py-2.5 bg-[#0D9488] hover:bg-[#0F766E] text-white font-bold rounded-xl shadow-md shadow-teal-600/20 flex items-center space-x-2 transition-all cursor-pointer"
                >
                  <span>Lanjut: Pilih Paket</span>
                  <ArrowRight className="w-4 h-4" />
                </button>
              </div>
            </div>
          )}

          {/* STEP 4: Plan Selection + Summary */}
          {step === 4 && (
            <div className="space-y-4 text-xs">
              <div>
                <h3 className="font-extrabold text-sm text-slate-800">
                  Langkah 4: Pilih Paket Berlangganan
                </h3>
                <p className="text-slate-500 text-[11px] mt-0.5">
                  Anda dapat mencoba gratis 30 hari penuh tanpa kartu kredit, atau memilih paket berbayar resmi (tagihan otomatis dibuat).
                </p>
              </div>

              <div className="space-y-2.5">
                {/* Option 1: Free Trial */}
                <div
                  onClick={() => setSelectedPlan('trial')}
                  className={`p-3.5 rounded-2xl border cursor-pointer transition-all flex items-center justify-between gap-2 ${
                    selectedPlan === 'trial'
                      ? 'border-[#0D9488] bg-teal-50/60 ring-2 ring-teal-500/20'
                      : 'border-slate-200 hover:border-slate-300'
                  }`}
                >
                  <div className="flex items-center space-x-3">
                    <div className="p-2 rounded-xl bg-teal-100 text-teal-800 shrink-0">
                      <Sparkles className="w-5 h-5" />
                    </div>
                    <div>
                      <p className="font-black text-slate-800 text-xs">Uji Coba Gratis 30 Hari (Free Trial)</p>
                      <p className="text-[11px] text-slate-500">
                        Akses penuh fitur Business selama 30 hari tanpa biaya dan tanpa kartu kredit.
                      </p>
                    </div>
                  </div>
                  <span className="font-black text-teal-800 text-sm shrink-0">Gratis</span>
                </div>

                {/* Option 2: Starter */}
                <div
                  onClick={() => setSelectedPlan('starter')}
                  className={`p-3.5 rounded-2xl border cursor-pointer transition-all flex items-center justify-between gap-2 ${
                    selectedPlan === 'starter'
                      ? 'border-[#0D9488] bg-teal-50/60 ring-2 ring-teal-500/20'
                      : 'border-slate-200 hover:border-slate-300'
                  }`}
                >
                  <div className="flex items-center space-x-3">
                    <div className="p-2 rounded-xl bg-slate-100 text-slate-700 shrink-0">
                      <Store className="w-5 h-5" />
                    </div>
                    <div>
                      <p className="font-black text-slate-800 text-xs">Paket Starter</p>
                      <p className="text-[11px] text-slate-500">
                        1 Cabang Toko, 2 Kasir, POS Kasir Cepat.
                      </p>
                    </div>
                  </div>
                  <span className="font-black text-slate-900 text-xs shrink-0 tabular-nums">Rp40.000/bulan</span>
                </div>

                {/* Option 3: Business */}
                <div
                  onClick={() => setSelectedPlan('business')}
                  className={`p-3.5 rounded-2xl border cursor-pointer transition-all flex items-center justify-between gap-2 ${
                    selectedPlan === 'business'
                      ? 'border-[#0D9488] bg-teal-50/60 ring-2 ring-teal-500/20'
                      : 'border-slate-200 hover:border-slate-300'
                  }`}
                >
                  <div className="flex items-center space-x-3">
                    <div className="p-2 rounded-xl bg-indigo-100 text-indigo-700 shrink-0">
                      <Zap className="w-5 h-5" />
                    </div>
                    <div>
                      <p className="font-black text-slate-800 text-xs">Paket Business</p>
                      <p className="text-[11px] text-slate-500">
                        Hingga 3 Cabang, Multi-gudang, Pelanggan &amp; Limit Tempo.
                      </p>
                    </div>
                  </div>
                  <span className="font-black text-indigo-900 text-xs shrink-0 tabular-nums">Rp119.000/bulan</span>
                </div>
              </div>

              {/* Ringkasan Pilihan Sebelum Membuat Toko */}
              <div className="bg-slate-50 border border-slate-200 rounded-2xl p-3.5 space-y-2">
                <p className="text-[11px] font-extrabold text-slate-700 uppercase tracking-wider">
                  Ringkasan Pengaturan Toko Anda
                </p>
                <div className="grid grid-cols-1 sm:grid-cols-3 gap-2 text-[11px]">
                  <div className="bg-white rounded-xl p-2.5 border border-slate-200/80">
                    <p className="text-slate-400 font-semibold">Nama Toko</p>
                    <p className="font-bold text-slate-800 truncate mt-0.5">{storeName || '-'}</p>
                  </div>
                  <div className="bg-white rounded-xl p-2.5 border border-slate-200/80 flex items-center justify-between gap-2">
                    <div className="min-w-0">
                      <p className="text-slate-400 font-semibold">Tampilan Aplikasi</p>
                      <p className="font-bold text-[#0F766E] truncate mt-0.5">{selectedModeMeta.name}</p>
                    </div>
                    <button
                      type="button"
                      onClick={() => setStep(3)}
                      className="text-[10px] font-extrabold text-[#0D9488] hover:underline shrink-0 cursor-pointer"
                    >
                      Ubah
                    </button>
                  </div>
                  <div className="bg-white rounded-xl p-2.5 border border-slate-200/80">
                    <p className="text-slate-400 font-semibold">Paket Langganan</p>
                    <p className="font-bold text-slate-800 truncate mt-0.5">{PLAN_LABELS[selectedPlan]}</p>
                  </div>
                </div>
              </div>

              <div className="pt-2 flex justify-between items-center">
                <button
                  type="button"
                  onClick={() => setStep(3)}
                  className="px-4 py-2 text-slate-600 hover:text-slate-800 font-bold flex items-center space-x-1 cursor-pointer"
                >
                  <ArrowLeft className="w-4 h-4" />
                  <span>Kembali</span>
                </button>
                <button
                  type="button"
                  onClick={handleFinishOnboarding}
                  className="px-6 py-2.5 bg-[#0D9488] hover:bg-[#0F766E] text-white font-bold rounded-xl shadow-md shadow-teal-600/20 flex items-center space-x-2 transition-all cursor-pointer"
                >
                  <span>Selesaikan &amp; Luncurkan Toko</span>
                  <CheckCircle2 className="w-4 h-4" />
                </button>
              </div>
            </div>
          )}

          {/* STEP 5: Initializing & Launching */}
          {step === 5 && (
            <div className="py-6 text-center space-y-4">
              {isSubmitting ? (
                <>
                  <div className="w-14 h-14 bg-teal-50 text-[#0D9488] rounded-full flex items-center justify-center mx-auto animate-pulse">
                    <Loader2 className="w-8 h-8 animate-spin" />
                  </div>
                  <div>
                    <h3 className="text-base font-black text-slate-800">
                      Menyiapkan Toko Anda...
                    </h3>
                    <p className="text-xs text-slate-500 mt-1 max-w-sm mx-auto">
                      Membuat akun pemilik, cabang utama, tampilan mode {selectedModeMeta.name}, metode pembayaran, dan kesiapan kasir Anda.
                    </p>
                  </div>
                </>
              ) : errorMsg ? (
                <>
                  <div className="w-14 h-14 bg-rose-100 text-rose-600 rounded-2xl flex items-center justify-center mx-auto">
                    <AlertCircle className="w-8 h-8" />
                  </div>
                  <div>
                    <h3 className="text-base font-black text-slate-900">Pendaftaran Toko Gagal</h3>
                    <p className="text-xs text-rose-700 bg-rose-50 border border-rose-200 rounded-xl p-3 mt-2 max-w-sm mx-auto">
                      {errorMsg}
                    </p>
                  </div>
                  <div className="flex flex-wrap justify-center gap-2 pt-2">
                    <button
                      type="button"
                      onClick={() => setStep(1)}
                      className="px-4 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs rounded-xl cursor-pointer"
                    >
                      Perbaiki Data Pemilik
                    </button>
                    <button
                      type="button"
                      onClick={() => setStep(3)}
                      className="px-4 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs rounded-xl cursor-pointer"
                    >
                      Ubah Tampilan
                    </button>
                    <button
                      type="button"
                      onClick={() => setStep(4)}
                      className="px-4 py-2.5 bg-[#0D9488] hover:bg-[#0F766E] text-white font-bold text-xs rounded-xl cursor-pointer"
                    >
                      Kembali ke Pilihan Paket
                    </button>
                  </div>
                </>
              ) : (
                <>
                  <div className="w-16 h-16 bg-emerald-100 text-emerald-600 rounded-3xl flex items-center justify-center mx-auto shadow-md">
                    <CheckCircle2 className="w-10 h-10" />
                  </div>
                  <div>
                    <h3 className="text-lg font-black text-slate-900">
                      Selamat Datang di KTipen!
                    </h3>
                    <p className="text-xs text-slate-600 mt-1">
                      Toko <strong>{registeredResult?.tenant?.name || storeName}</strong> telah berhasil dibuat dengan tampilan mode{' '}
                      <strong>{selectedModeMeta.name}</strong> dan siap digunakan.
                    </p>
                    {registeredResult?.tenant?.business_code && (
                      <div className="mt-3 inline-flex flex-wrap items-center justify-center gap-2 px-3 py-1.5 bg-teal-50 border border-teal-200 rounded-xl text-[11px] text-teal-900">
                        <span>Kode Bisnis: <strong>{registeredResult.tenant.business_code}</strong></span>
                        <span>•</span>
                        <span>{registeredResult.branch?.name || 'Cabang Utama'}</span>
                        <span>•</span>
                        <span>Mode {selectedModeMeta.name}</span>
                      </div>
                    )}
                  </div>

                  <button
                    type="button"
                    onClick={handleLaunchStore}
                    className="w-full mt-4 py-3 bg-[#0D9488] hover:bg-[#0F766E] text-white font-black text-xs rounded-xl shadow-lg shadow-teal-900/15 transition-all uppercase tracking-wider cursor-pointer"
                  >
                    Buka Dashboard Toko Saya Sekarang &rarr;
                  </button>
                </>
              )}
            </div>
          )}
        </div>
      </div>
    </div>
  );
};
