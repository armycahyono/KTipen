import React, { useState, useEffect } from 'react';
import {
  Award,
  Star,
  CreditCard,
  TrendingUp,
  Sparkles,
  RotateCcw,
  Check,
  ShieldCheck,
  AlertTriangle,
  UserCheck,
} from 'lucide-react';
import {
  type CrmSettings,
  type RecipientMode,
  DEFAULT_CRM_SETTINGS,
} from '../../utils/crmSettings';
import { FormattedNumberInput } from '../../components/common/FormattedNumberInput';

interface CustomerSettingsPanelProps {
  settings: CrmSettings;
  onSave: (next: CrmSettings) => Promise<void> | void;
}

export const CustomerSettingsPanel: React.FC<CustomerSettingsPanelProps> = ({
  settings,
  onSave,
}) => {
  const [draft, setDraft] = useState<CrmSettings>(settings);
  const [simAmount, setSimAmount] = useState<number>(100000);
  const [justSaved, setJustSaved] = useState<boolean>(false);
  const [isSaving, setIsSaving] = useState<boolean>(false);

  useEffect(() => {
    setDraft(settings);
  }, [settings]);

  const minSpendToRedeem =
    Math.max(0, draft.minRedeemPoints) * Math.max(1000, draft.earnPerAmount);
  const minRedeemRupiah =
    Math.max(0, draft.minRedeemPoints) * Math.max(1, draft.pointValue);
  const baseCashbackPercent =
    draft.earnPerAmount > 0 ? (draft.pointValue / draft.earnPerAmount) * 100 : 0;

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (isSaving) return;
    const sanitized: CrmSettings = {
      ...draft,
      earnPerAmount: Math.max(1000, Math.round(draft.earnPerAmount || 10000)),
      pointValue: Math.max(1, Math.round(draft.pointValue || 100)),
      minRedeemPoints: Math.max(0, Math.round(draft.minRedeemPoints || 0)),
      defaultCreditLimit: Math.max(0, Math.round(draft.defaultCreditLimit ?? 5000000)),
      minTempoTransaction: Math.max(0, Math.round(draft.minTempoTransaction ?? 0)),
      maxUnpaidInvoices: Math.max(0, Math.round(draft.maxUnpaidInvoices ?? 5)),
      overdueGraceDays: Math.max(0, Math.round(draft.overdueGraceDays ?? 0)),
      maxMemberTransactionsPerDay: Math.max(0, Math.round(draft.maxMemberTransactionsPerDay ?? 5)),
      tiers: draft.tiers.map((t) => ({
        ...t,
        discountPercent: Math.min(100, Math.max(0, Number(t.discountPercent) || 0)),
        pointMultiplier: Math.max(0.1, Number(t.pointMultiplier) || 1),
        minPoints: t.minPoints !== undefined ? Math.max(0, Math.round(t.minPoints)) : 0,
      })),
    };
    setDraft(sanitized);
    setIsSaving(true);
    try {
      await onSave(sanitized);
      setJustSaved(true);
      setTimeout(() => setJustSaved(false), 3500);
    } finally {
      setIsSaving(false);
    }
  };

  return (
    <form onSubmit={handleSubmit} noValidate className="space-y-6 animate-fade-in">
      {/* Layout 2 Kolom: Kiri Form Pengaturan, Kanan Live Simulator */}
      <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        {/* Kolom Kiri: Form Pengaturan */}
        <div className="lg:col-span-7 space-y-5">
          {/* 1. Aturan Poin Loyalitas */}
          <div className="bg-white p-5 sm:p-6 rounded-3xl border border-slate-200 shadow-xs space-y-4">
            <div>
              <h3 className="text-sm font-black text-slate-900 flex items-center gap-2">
                <Award className="w-5 h-5 text-[#0D9488]" />
                <span>1. Aturan Poin Loyalitas</span>
              </h3>
              <p className="text-xs text-slate-500 mt-1 leading-relaxed">
                Mengatur seberapa cepat pelanggan mengumpulkan poin dan berapa nilai potongan saat poin ditukar di kasir.
              </p>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
              <div className="p-3 bg-slate-50 rounded-2xl border border-slate-200/80">
                <label className="block text-xs font-bold text-slate-800 mb-1">
                  Belanja untuk 1 Poin
                </label>
                <div className="relative">
                  <span className="absolute left-3 top-1/2 -translate-y-1/2 text-xs font-bold text-slate-400">
                    Rp
                  </span>
                  <FormattedNumberInput
                    min={1000}
                    value={draft.earnPerAmount}
                    onChange={(val) =>
                      setDraft({ ...draft, earnPerAmount: val || 10000 })
                    }
                    className="w-full pl-9 pr-3 py-2 bg-white border border-slate-300 rounded-xl text-xs font-black focus:ring-2 focus:ring-[#0D9488] outline-none"
                  />
                </div>
                <p className="text-[10px] text-slate-500 mt-1.5 leading-snug">
                  Setiap kelipatan nominal ini, pelanggan mendapat 1 poin dasar.
                </p>
              </div>

              <div className="p-3 bg-slate-50 rounded-2xl border border-slate-200/80">
                <label className="block text-xs font-bold text-slate-800 mb-1">
                  Nilai Tukar 1 Poin
                </label>
                <div className="relative">
                  <span className="absolute left-3 top-1/2 -translate-y-1/2 text-xs font-bold text-slate-400">
                    Rp
                  </span>
                  <FormattedNumberInput
                    min={1}
                    value={draft.pointValue}
                    onChange={(val) =>
                      setDraft({ ...draft, pointValue: val || 100 })
                    }
                    className="w-full pl-9 pr-3 py-2 bg-white border border-slate-300 rounded-xl text-xs font-black focus:ring-2 focus:ring-[#0D9488] outline-none"
                  />
                </div>
                <p className="text-[10px] text-slate-500 mt-1.5 leading-snug">
                  Potongan belanja yang diterima saat 1 poin ditukarkan.
                </p>
              </div>

              <div className="p-3 bg-slate-50 rounded-2xl border border-slate-200/80">
                <label className="block text-xs font-bold text-slate-800 mb-1">
                  Syarat Min. Tukar
                </label>
                <div className="relative">
                  <FormattedNumberInput
                    min={0}
                    value={draft.minRedeemPoints}
                    onChange={(val) =>
                      setDraft({ ...draft, minRedeemPoints: val })
                    }
                    className="w-full px-3 pr-12 py-2 bg-white border border-slate-300 rounded-xl text-xs font-black focus:ring-2 focus:ring-[#0D9488] outline-none"
                  />
                  <span className="absolute right-3 top-1/2 -translate-y-1/2 text-[11px] font-bold text-slate-400">
                    Poin
                  </span>
                </div>
                <p className="text-[10px] text-slate-500 mt-1.5 leading-snug">
                  Batas minimal poin terkumpul sebelum bisa ditukar di kasir.
                </p>
              </div>
            </div>

            <label className="flex items-center justify-between p-3 bg-slate-50 rounded-2xl border border-slate-200/80 cursor-pointer">
              <div>
                <span className="text-xs font-bold text-slate-800 block">
                  Tampilkan saldo poin di struk belanja
                </span>
                <span className="text-[11px] text-slate-500">
                  Membantu pelanggan mengingat poin mereka agar kembali berbelanja.
                </span>
              </div>
              <input
                type="checkbox"
                checked={draft.showPointsOnReceipt}
                onChange={(e) =>
                  setDraft({ ...draft, showPointsOnReceipt: e.target.checked })
                }
                className="w-4 h-4 rounded border-slate-300 text-[#0D9488] focus:ring-[#0D9488]"
              />
            </label>
          </div>

          {/* 2. Keamanan Pendaftaran & Anti-Penyalahgunaan Kasir */}
          <div className="bg-white p-5 sm:p-6 rounded-3xl border border-slate-200 shadow-xs space-y-4">
            <div>
              <h3 className="text-sm font-black text-slate-900 flex items-center gap-2">
                <ShieldCheck className="w-5 h-5 text-emerald-600" />
                <span>2. Keamanan Pendaftaran &amp; Kontrol Kasir</span>
              </h3>
              <p className="text-xs text-slate-500 mt-1 leading-relaxed">
                Mencegah penyalahgunaan di meja kasir seperti akun fiktif atau praktik &ldquo;numpang poin&rdquo; (*point harvesting*).
              </p>
            </div>

            <div className="space-y-2.5">
              <label className="flex items-center justify-between p-3 bg-slate-50 rounded-2xl border border-slate-200/80 cursor-pointer">
                <div>
                  <span className="text-xs font-bold text-slate-800 block">
                    Wajib No. HP/WhatsApp unik saat mendaftarkan member baru
                  </span>
                  <span className="text-[11px] text-slate-500">
                    Menolak pendaftaran tanpa nomor HP dan mencegah 1 nomor didaftarkan ganda.
                  </span>
                </div>
                <input
                  type="checkbox"
                  checked={draft.requirePhoneForMember ?? true}
                  onChange={(e) =>
                    setDraft({ ...draft, requirePhoneForMember: e.target.checked })
                  }
                  className="w-4 h-4 rounded border-slate-300 text-[#0D9488] focus:ring-[#0D9488]"
                />
              </label>

              <div className="p-3 bg-slate-50 rounded-2xl border border-slate-200/80 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                  <span className="text-xs font-bold text-slate-800 block">
                    Batas Maksimal Transaksi Poin per Member / Hari
                  </span>
                  <span className="text-[11px] text-slate-500">
                    Mencegah kasir memasukkan poin pembeli umum ke akun pribadi/kenalan berulang kali (isi 0 = tanpa batas).
                  </span>
                </div>
                <div className="relative shrink-0 w-36">
                  <FormattedNumberInput
                    min={0}
                    value={draft.maxMemberTransactionsPerDay ?? 5}
                    onChange={(val) =>
                      setDraft({ ...draft, maxMemberTransactionsPerDay: val })
                    }
                    className="w-full px-3 pr-14 py-2 bg-white border border-slate-300 rounded-xl text-xs font-black focus:ring-2 focus:ring-[#0D9488] outline-none"
                  />
                  <span className="absolute right-3 top-1/2 -translate-y-1/2 text-[10px] font-bold text-slate-400">
                    x / hari
                  </span>
                </div>
              </div>
            </div>
          </div>

          {/* 3. Pengaturan Penerima Barang di Kasir */}
          <div className="bg-white p-5 sm:p-6 rounded-3xl border border-slate-200 shadow-xs space-y-4">
            <div>
              <h3 className="text-sm font-black text-slate-900 flex items-center gap-2">
                <UserCheck className="w-5 h-5 text-[#0D9488]" />
                <span>3. Pengaturan Penerima Barang</span>
              </h3>
              <p className="text-xs text-slate-500 mt-1 leading-relaxed">
                Atur bagaimana kasir memilih atau menginput penerima / pengambil barang saat transaksi berlangsung.
              </p>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
              {(
                [
                  {
                    value: 'off',
                    title: 'Nonaktif (OFF)',
                    desc: 'Kolom penerima disembunyikan. Transaksi berjalan biasa.',
                  },
                  {
                    value: 'optional',
                    title: 'ON — Opsional',
                    desc: 'Kasir dapat memilih penerima atau langsung selesaikan transaksi.',
                  },
                  {
                    value: 'required',
                    title: 'ON — Wajib Diisi',
                    desc: 'Kasir wajib memilih atau mengisi penerima sebelum bayar.',
                  },
                ] as Array<{ value: RecipientMode; title: string; desc: string }>
              ).map((opt) => {
                const current = draft.recipientMode ?? 'optional';
                const active = current === opt.value;
                return (
                  <button
                    key={opt.value}
                    type="button"
                    onClick={() => setDraft({ ...draft, recipientMode: opt.value })}
                    className={`p-3 rounded-2xl border text-left transition-all cursor-pointer ${
                      active
                        ? 'bg-teal-50 border-[#0D9488] text-teal-950 shadow-xs'
                        : 'bg-slate-50 border-slate-200 text-slate-700 hover:bg-white hover:border-slate-300'
                    }`}
                  >
                    <div className="flex items-center justify-between gap-1.5">
                      <span className="text-xs font-black">{opt.title}</span>
                      {active && <Check className="w-4 h-4 text-[#0D9488] shrink-0" />}
                    </div>
                    <p className="text-[11px] text-slate-500 mt-1 leading-snug">{opt.desc}</p>
                  </button>
                );
              })}
            </div>
          </div>

          {/* Save CTA */}
          <div className="flex flex-wrap items-center justify-end gap-3">
            {justSaved && (
              <span className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-emerald-50 border border-emerald-200 text-xs font-bold text-emerald-800 animate-fade-in">
                <Check className="w-4 h-4 text-emerald-600" />
                <span>Pengaturan berhasil disimpan</span>
              </span>
            )}
            <button
              type="submit"
              disabled={isSaving}
              className="px-6 py-3 bg-[#0D9488] hover:bg-[#0F766E] disabled:opacity-60 text-white rounded-2xl text-xs font-extrabold shadow-md shadow-teal-900/20 flex items-center gap-2 cursor-pointer transition-all"
            >
              <Check className="w-4 h-4" />
              <span>{isSaving ? 'Menyimpan...' : 'Simpan Pengaturan Pelanggan & Loyalitas'}</span>
            </button>
          </div>
        </div>

        {/* Kolom Kanan: Live Simulator Dampak ke Pendapatan */}
        <div className="lg:col-span-5 lg:sticky lg:top-4 space-y-4">
          <div className="bg-white p-5 sm:p-6 rounded-3xl border border-teal-200/80 shadow-sm space-y-4">
            <div className="flex items-center justify-between gap-2 pb-3 border-b border-slate-100">
              <div>
                <h3 className="text-sm font-black text-slate-900 flex items-center gap-2">
                  <TrendingUp className="w-4 h-4 text-[#0D9488]" />
                  <span>Simulasi Dampak ke Pendapatan</span>
                </h3>
                <p className="text-[11px] text-slate-500 mt-0.5">
                  Lihat langsung potongan &amp; beban promo sebelum menyimpan.
                </p>
              </div>
            </div>

            {/* Simulasi Nominal Belanja */}
            <div>
              <label className="block text-[11px] font-bold text-slate-600 mb-1.5">
                Contoh Nominal Belanja Pelanggan:
              </label>
              <div className="flex items-center gap-2 flex-wrap">
                {[50000, 100000, 500000].map((amt) => (
                  <button
                    key={amt}
                    type="button"
                    onClick={() => setSimAmount(amt)}
                    className={`px-3 py-1.5 rounded-xl text-xs font-bold border transition-all cursor-pointer tabular-nums ${
                      simAmount === amt
                        ? 'bg-[#0D9488] border-[#0D9488] text-white shadow-2xs'
                        : 'bg-slate-50 border-slate-200 text-slate-700 hover:bg-slate-100'
                    }`}
                  >
                    Rp {amt.toLocaleString('id-ID')}
                  </button>
                ))}
              </div>
            </div>

            {/* Ringkasan Poin Dasar */}
            <div className="p-3.5 bg-teal-50/70 border border-teal-200/70 rounded-2xl text-xs space-y-1.5">
              <div className="flex justify-between">
                <span className="text-teal-900 font-medium">Cashback Poin Dasar:</span>
                <span className="font-black text-[#0F766E] tabular-nums">
                  {baseCashbackPercent.toFixed(2)}% dari belanja
                </span>
              </div>
              <div className="flex justify-between">
                <span className="text-teal-900 font-medium">Belanja Min. untuk Tukar Poin:</span>
                <span className="font-black text-[#0F766E] tabular-nums">
                  Rp {minSpendToRedeem.toLocaleString('id-ID')}
                </span>
              </div>
              <p className="text-[11px] text-teal-800/90 pt-1 border-t border-teal-200/60">
                Pelanggan perlu mengumpulkan <strong className="tabular-nums">{draft.minRedeemPoints.toLocaleString('id-ID')} poin</strong> untuk mendapat potongan{' '}
                <strong className="tabular-nums">Rp {minRedeemRupiah.toLocaleString('id-ID')}</strong>.
              </p>
            </div>
          </div>
        </div>
      </div>
    </form>
  );
};
