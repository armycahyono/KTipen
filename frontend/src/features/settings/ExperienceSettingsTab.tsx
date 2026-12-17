import React, { useEffect, useState } from 'react';
import {
  Sparkles,
  CheckCircle2,
  ShieldCheck,
  Loader2,
  Layers,
  Briefcase,
  Building2,
  AlertCircle,
  Lock,
  Store,
  UtensilsCrossed,
  Shirt,
  Wrench,
} from 'lucide-react';
import { useExperience } from '../../hooks/useExperience';
import type { BusinessTypeCode, ExperienceModeCode } from '../../services/api/experienceService';

const MODE_META: Record<
  ExperienceModeCode,
  {
    name: string;
    tagline: string;
    description: string;
    highlights: string[];
    Icon: any;
  }
> = {
  simple: {
    name: 'Simple',
    tagline: 'Ringkas, praktis, dan cepat dipahami',
    description:
      'Cocok untuk warung, gerai minuman/makanan, toko kelontong, dan UMKM pemula yang fokus pada transaksi cepat, stok sederhana, dan laporan penjualan.',
    highlights: [
      'Menu ringkas dengan istilah sehari-hari',
      'Fokus Kasir, Barang, Stok, dan Laporan',
      'Dashboard sederhana: omset, transaksi & perkiraan keuntungan',
    ],
    Icon: Sparkles,
  },
  business: {
    name: 'Business',
    tagline: 'Seimbang untuk operasional UMKM berkembang',
    description:
      'Untuk toko retail dan UMKM dengan karyawan, pengelolaan stok terstruktur, pembelian supplier, pelanggan, dan laporan keuangan bisnis.',
    highlights: [
      'Menu terstruktur: Penjualan, Produk, Persediaan, Pembelian, Pelanggan & Keuangan',
      'Mendukung supplier, piutang, dan laporan bisnis lengkap',
      'Dashboard bisnis dengan laba kotor & stok menipis',
    ],
    Icon: Briefcase,
  },
  professional: {
    name: 'Professional',
    tagline: 'Kontrol penuh operasional & analitik bisnis',
    description:
      'Untuk retail besar, distributor, dan bisnis multi-cabang dengan kebutuhan pengadaan lengkap, akuntansi SAK EMKM, dan Executive BI.',
    highlights: [
      'Seluruh modul bisnis lengkap sesuai entitlement paket',
      'Executive BI dengan analisis margin & tren multi-cabang',
      'Pengadaan PO/GRN, akuntansi SAK EMKM, dan audit menyeluruh',
    ],
    Icon: Building2,
  },
};

export const ExperienceSettingsTab: React.FC<{
  onSuccess?: (message: string) => void;
}> = ({ onSuccess }) => {
  const {
    config,
    mode: currentMode,
    businessType: currentBusinessType,
    availableBusinessTypes,
    availableModes,
    canManageExperience,
    isLoading,
    isUpdating,
    refresh,
    updateMode,
    updateBusinessType,
  } = useExperience();

  const BUSINESS_TYPE_FALLBACK: Array<{
    code: BusinessTypeCode;
    name: string;
    tagline: string;
    Icon: any;
  }> = [
    {
      code: 'retail',
      name: 'Toko Retail, Kelontong & Grosir',
      tagline: 'Scan barcode cepat & harga grosir multi-satuan',
      Icon: Store,
    },
    {
      code: 'fnb',
      name: 'Kuliner, Kafe & Restoran',
      tagline: 'Manajemen meja, dine-in/takeaway & pesanan dapur',
      Icon: UtensilsCrossed,
    },
    {
      code: 'fashion',
      name: 'Fashion, Sepatu & Kosmetik',
      tagline: 'Varian ukuran & warna dengan stok per varian',
      Icon: Shirt,
    },
    {
      code: 'services',
      name: 'Usaha Jasa & Layanan',
      tagline: 'Transaksi layanan jasa tanpa potong stok wajib',
      Icon: Wrench,
    },
  ];

  const handleSelectBusinessType = async (code: BusinessTypeCode) => {
    if (!canManageExperience || isUpdating || currentBusinessType === code) return;
    setErrorMsg(null);
    try {
      await updateBusinessType(code);
      const label = BUSINESS_TYPE_FALLBACK.find((b) => b.code === code)?.name ?? code;
      onSuccess?.(`Jenis usaha berhasil diubah ke ${label}.`);
    } catch (err: any) {
      setErrorMsg(
        err?.response?.data?.detail ||
          err?.response?.data?.message ||
          'Gagal mengubah jenis usaha.'
      );
    }
  };

  const [pendingMode, setPendingMode] = useState<ExperienceModeCode | null>(null);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);

  useEffect(() => {
    if (!config) {
      refresh();
    }
  }, [config, refresh]);

  const modesList: ExperienceModeCode[] = ['simple', 'business', 'professional'];

  const handleConfirmChange = async () => {
    if (!pendingMode) return;
    setErrorMsg(null);
    try {
      await updateMode(pendingMode);
      const label = MODE_META[pendingMode].name;
      setPendingMode(null);
      onSuccess?.(`Mode pengalaman aplikasi berhasil diubah ke ${label}.`);
    } catch (err: any) {
      setErrorMsg(
        err?.response?.data?.detail ||
          err?.response?.data?.message ||
          'Gagal mengubah mode pengalaman aplikasi.'
      );
    }
  };

  if (isLoading && !config) {
    return (
      <div className="bg-white rounded-2xl border border-slate-200 p-10 flex items-center justify-center gap-2 text-slate-500 text-xs font-semibold">
        <Loader2 className="w-4 h-4 animate-spin text-[#0D9488]" />
        <span>Memuat konfigurasi tampilan aplikasi...</span>
      </div>
    );
  }

  return (
    <div className="space-y-5">
      {/* Header Info Card */}
      <div className="bg-white rounded-2xl border border-slate-200 p-5 shadow-2xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div className="flex items-start gap-3">
          <div className="w-10 h-10 rounded-xl bg-teal-50 border border-teal-200 flex items-center justify-center shrink-0">
            <Layers className="w-5 h-5 text-[#0D9488]" />
          </div>
          <div>
            <h2 className="text-sm sm:text-base font-black text-slate-900">
              Mode Pengalaman Aplikasi (Experience Mode)
            </h2>
            <p className="text-xs text-slate-500 mt-0.5 leading-relaxed">
              Sesuaikan tingkat kompleksitas menu dan dashboard SalamPOS dengan kebutuhan usaha Anda.
              Berlaku untuk seluruh pengguna di toko ini tanpa mengubah paket langganan atau menghapus data bisnis.
            </p>
          </div>
        </div>
        <div className="shrink-0">
          <span className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-teal-50 border border-teal-200 text-[#0F766E] text-xs font-extrabold">
            <CheckCircle2 className="w-3.5 h-3.5 text-[#0D9488]" />
            Aktif: {MODE_META[currentMode].name}
          </span>
        </div>
      </div>

      {!canManageExperience && (
        <div className="bg-amber-50 border border-amber-200 rounded-2xl p-4 flex items-start gap-2.5 text-xs text-amber-900">
          <ShieldCheck className="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
          <p>
            Hanya <strong>Pemilik Toko (Owner)</strong> atau <strong>Admin Toko</strong> yang berhak mengubah
            Mode Pengalaman Aplikasi untuk seluruh toko.
          </p>
        </div>
      )}

      {errorMsg && (
        <div className="bg-rose-50 border border-rose-200 rounded-2xl p-4 flex items-start gap-2.5 text-xs text-rose-800">
          <AlertCircle className="w-4 h-4 text-rose-600 shrink-0 mt-0.5" />
          <span>{errorMsg}</span>
        </div>
      )}

      {/* Jenis Usaha Selector */}
      <div className="bg-white rounded-2xl border border-slate-200 p-5 shadow-2xs space-y-3">
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
          <div>
            <h3 className="text-sm font-black text-slate-900">Jenis Usaha Toko</h3>
            <p className="text-xs text-slate-500 mt-0.5">
              Menyesuaikan fitur operasional di kasir dan katalog (seperti Meja/Dine-In, Multi-Satuan, Varian, dan Jasa).
            </p>
          </div>
          <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-teal-50 border border-teal-200 text-[#0F766E] text-xs font-extrabold self-start">
            {BUSINESS_TYPE_FALLBACK.find((b) => b.code === currentBusinessType)?.name || currentBusinessType}
          </span>
        </div>
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
          {BUSINESS_TYPE_FALLBACK.map((item) => {
            const fromApi = availableBusinessTypes.find((b) => b.code === item.code);
            const Icon = item.Icon;
            const isSelected = currentBusinessType === item.code;
            return (
              <button
                key={item.code}
                type="button"
                disabled={!canManageExperience || isUpdating}
                onClick={() => handleSelectBusinessType(item.code)}
                className={`p-3.5 rounded-2xl border text-left transition-all cursor-pointer disabled:opacity-60 ${
                  isSelected
                    ? 'border-[#0D9488] bg-teal-50/70 ring-2 ring-[#CCFBF1]'
                    : 'border-slate-200 bg-white hover:border-teal-300'
                }`}
              >
                <div className="flex items-center justify-between gap-2 mb-2">
                  <div
                    className={`w-8 h-8 rounded-lg flex items-center justify-center ${
                      isSelected ? 'bg-[#0D9488] text-white' : 'bg-slate-100 text-slate-600'
                    }`}
                  >
                    <Icon className="w-4 h-4" />
                  </div>
                  {isSelected && (
                    <span className="px-2 py-0.5 rounded-full bg-white border border-teal-200 text-[#0F766E] text-[10px] font-extrabold">
                      Aktif
                    </span>
                  )}
                </div>
                <div className="text-xs font-black text-slate-900">{fromApi?.name || item.name}</div>
                <div className="text-[11px] text-slate-500 mt-0.5 leading-snug">{fromApi?.tagline || item.tagline}</div>
              </button>
            );
          })}
        </div>
      </div>

      {/* 3 Mode Cards */}
      <div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
        {modesList.map((code) => {
          const fromApi = availableModes.find((m) => m.code === code);
          const fallback = MODE_META[code];
          const Icon = fallback.Icon;
          const isActive = currentMode === code;
          const isUnlocked = fromApi?.is_unlocked !== false;
          const requiredPlan = fromApi?.required_plan || (code === 'simple' ? 'FREE' : code === 'business' ? 'BUSINESS' : 'PRO');
          const highlights = fromApi?.highlights?.length ? fromApi.highlights : fallback.highlights;

          return (
            <div
              key={code}
              className={`rounded-2xl border p-5 flex flex-col justify-between transition-all bg-white ${
                isActive
                  ? 'border-[#0D9488] ring-2 ring-[#CCFBF1] shadow-sm'
                  : 'border-slate-200 hover:border-teal-300'
              }`}
            >
              <div>
                <div className="flex items-center justify-between gap-2 mb-3">
                  <div
                    className={`w-10 h-10 rounded-xl flex items-center justify-center ${
                      isActive ? 'bg-[#0D9488] text-white' : 'bg-slate-100 text-slate-600'
                    }`}
                  >
                    <Icon className="w-5 h-5" />
                  </div>
                  {isActive ? (
                    <span className="px-2.5 py-1 rounded-full bg-teal-50 text-[#0F766E] border border-teal-200 text-[11px] font-extrabold">
                      Mode Aktif
                    </span>
                  ) : !isUnlocked ? (
                    <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-50 text-amber-800 border border-amber-200 text-[11px] font-extrabold">
                      <Lock className="w-3 h-3" />
                      Paket {requiredPlan}
                    </span>
                  ) : (
                    <span className="px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[11px] font-bold">
                      Tersedia
                    </span>
                  )}
                </div>

                <h3 className="text-base font-black text-slate-900">
                  {fromApi?.name || fallback.name}
                </h3>
                <p className="text-xs font-bold text-[#0D9488] mt-0.5">
                  {fromApi?.tagline || fallback.tagline}
                </p>
                <p className="text-xs text-slate-600 mt-2 leading-relaxed">
                  {fromApi?.description || fallback.description}
                </p>

                <ul className="mt-4 space-y-2 border-t border-slate-100 pt-3">
                  {highlights.map((h, idx) => (
                    <li key={idx} className="flex items-start gap-2 text-xs text-slate-700">
                      <CheckCircle2 className="w-3.5 h-3.5 text-[#0D9488] shrink-0 mt-0.5" />
                      <span>{h}</span>
                    </li>
                  ))}
                </ul>
              </div>

              <div className="mt-5 pt-3 border-t border-slate-100">
                <button
                  type="button"
                  disabled={isActive || !canManageExperience || isUpdating || !isUnlocked}
                  onClick={() => setPendingMode(code)}
                  className={`w-full py-2.5 px-4 rounded-xl text-xs font-extrabold transition-colors cursor-pointer ${
                    isActive
                      ? 'bg-teal-50 text-[#0F766E] cursor-default'
                      : !isUnlocked || !canManageExperience
                      ? 'bg-slate-100 text-slate-400 cursor-not-allowed'
                      : 'bg-[#0D9488] hover:bg-[#0F766E] text-white shadow-xs'
                  }`}
                >
                  {isActive
                    ? 'Sedang Digunakan'
                    : !isUnlocked
                    ? `Perlu Upgrade ke Paket ${requiredPlan}`
                    : `Gunakan Mode ${fromApi?.name || fallback.name}`}
                </button>
              </div>
            </div>
          );
        })}
      </div>

      {/* Note about data safety */}
      <div className="bg-slate-50 border border-slate-200 rounded-2xl p-4 text-xs text-slate-600 flex items-start gap-2.5">
        <ShieldCheck className="w-4 h-4 text-[#0D9488] shrink-0 mt-0.5" />
        <p>
          <strong>Aman &amp; Tanpa Migrasi Data:</strong> Perpindahan mode tidak menghapus transaksi,
          stok, pelanggan, ataupun laporan keuangan. Fitur yang tampil tetap mengikuti paket langganan
          (entitlement) dan hak akses (role) masing-masing pengguna.
        </p>
      </div>

      {/* Confirmation Modal */}
      {pendingMode && (
        <div
          onClick={() => !isUpdating && setPendingMode(null)}
          className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4"
        >
          <div
            onClick={(e) => e.stopPropagation()}
            className="bg-white rounded-2xl border border-slate-200 shadow-xl max-w-md w-full p-6 space-y-4"
          >
            <div className="flex items-start gap-3">
              <div className="w-10 h-10 rounded-xl bg-teal-50 border border-teal-200 flex items-center justify-center shrink-0">
                <Layers className="w-5 h-5 text-[#0D9488]" />
              </div>
              <div>
                <h3 className="text-sm font-black text-slate-900">
                  Ubah Tampilan ke Mode {MODE_META[pendingMode].name}?
                </h3>
                <p className="text-xs text-slate-600 mt-1 leading-relaxed">
                  Anda akan mengubah tampilan aplikasi untuk seluruh pengguna di toko ini ke mode{' '}
                  <strong>{MODE_META[pendingMode].name}</strong>. Data produk, transaksi, stok, dan
                  laporan tidak akan dihapus.
                </p>
              </div>
            </div>

            <div className="flex justify-end gap-2 pt-2 border-t border-slate-100">
              <button
                type="button"
                disabled={isUpdating}
                onClick={() => setPendingMode(null)}
                className="px-4 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-50 cursor-pointer"
              >
                Batal
              </button>
              <button
                type="button"
                disabled={isUpdating}
                onClick={handleConfirmChange}
                className="px-4 py-2 rounded-xl bg-[#0D9488] hover:bg-[#0F766E] text-white text-xs font-extrabold flex items-center gap-1.5 cursor-pointer"
              >
                {isUpdating && <Loader2 className="w-3.5 h-3.5 animate-spin" />}
                <span>{isUpdating ? 'Menerapkan...' : 'Ya, Terapkan Mode'}</span>
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
