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

const PRESETS: Array<{
  id: string;
  label: string;
  desc: string;
  apply: () => CrmSettings;
}> = [
  {
    id: 'conservative',
    label: 'Hemat Margin (~1%)',
    desc: 'Cocok untuk toko kelontong / minimarket margin tipis',
    apply: () => ({
      ...DEFAULT_CRM_SETTINGS,
      earnPerAmount: 10000,
      pointValue: 100,
      minRedeemPoints: 20,
      tiers: [
        { name: 'Reguler', discountPercent: 0, pointMultiplier: 1, minPoints: 0 },
        { name: 'Silver', discountPercent: 1, pointMultiplier: 1, minPoints: 200 },
        { name: 'Gold', discountPercent: 2, pointMultiplier: 1.5, minPoints: 800 },
        { name: 'Reseller', discountPercent: 5, pointMultiplier: 1, minPoints: 0 },
      ],
    }),
  },
  {
    id: 'balanced',
    label: 'Seimbang (~2–5%)',
    desc: 'Cocok untuk retail umum, kafe & F&B',
    apply: () => ({ ...DEFAULT_CRM_SETTINGS }),
  },
  {
    id: 'aggressive',
    label: 'Agresif (Tarik Member)',
    desc: 'Cocok untuk promo pembukaan atau membangun loyalitas cepat',
    apply: () => ({
      ...DEFAULT_CRM_SETTINGS,
      earnPerAmount: 10000,
      pointValue: 200,
      minRedeemPoints: 10,
      tiers: [
        { name: 'Reguler', discountPercent: 0, pointMultiplier: 1, minPoints: 0 },
        { name: 'Silver', discountPercent: 3, pointMultiplier: 1.5, minPoints: 75 },
        { name: 'Gold', discountPercent: 7, pointMultiplier: 2, minPoints: 300 },
        { name: 'Reseller', discountPercent: 10, pointMultiplier: 1, minPoints: 0 },
      ],
    }),
  },
];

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
      {/* Preset Strategi Cepat */}
      <div className="bg-white p-5 rounded-3xl border border-slate-200 shadow-xs space-y-3">
        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
          <div>
            <h2 className="text-sm font-black text-slate-900 flex items-center gap-2">
              <Sparkles className="w-4 h-4 text-[#0D9488]" />
              <span>Template Strategi Cepat</span>
            </h2>
            <p className="text-xs text-slate-500 mt-0.5">
              Pilih preset sesuai jenis usaha Anda, lalu sesuaikan angka di bawah bila perlu.
            </p>
          </div>
          <button
            type="button"
            onClick={() => setDraft({ ...DEFAULT_CRM_SETTINGS })}
            className="self-start sm:self-auto px-3 py-1.5 rounded-xl border border-slate-200 hover:bg-slate-50 text-xs font-bold text-slate-600 flex items-center gap-1.5 cursor-pointer transition-colors"
          >
            <RotateCcw className="w-3.5 h-3.5" />
            <span>Reset Default</span>
          </button>
        </div>

        <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
          {PRESETS.map((p) => (
            <button
              key={p.id}
              type="button"
              onClick={() => setDraft(p.apply())}
              className="p-3.5 rounded-2xl border border-slate-200 hover:border-[#0D9488] hover:bg-teal-50/40 text-left transition-all cursor-pointer group"
            >
              <p className="text-xs font-black text-slate-900 group-hover:text-[#0F766E]">
                {p.label}
              </p>
              <p className="text-[11px] text-slate-500 mt-1 leading-relaxed">{p.desc}</p>
            </button>
          ))}
        </div>
      </div>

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

          {/* 2. Jenis / Tingkatan Member */}
          <div className="bg-white p-5 sm:p-6 rounded-3xl border border-slate-200 shadow-xs space-y-4">
            <div>
              <h3 className="text-sm font-black text-slate-900 flex items-center gap-2">
                <Star className="w-5 h-5 text-amber-500" />
                <span>2. Jenis &amp; Tingkatan Member</span>
              </h3>
              <p className="text-xs text-slate-500 mt-1 leading-relaxed">
                <strong>Diskon (%)</strong> langsung memotong harga saat pelanggan dipilih di kasir.{' '}
                <strong>Pengali Poin (x)</strong> mempercepat perolehan poin.{' '}
                <strong>Min. Poin</strong> menaikkan level pelanggan Individu otomatis ke Silver/Gold.
              </p>
            </div>

            <div className="overflow-x-auto">
              <table className="w-full text-left text-xs border-collapse">
                <thead>
                  <tr className="border-b border-slate-200 text-[11px] font-extrabold text-slate-500 uppercase">
                    <th className="py-2 pr-2">Tier</th>
                    <th className="py-2 px-2 text-center">Diskon Kasir (%)</th>
                    <th className="py-2 px-2 text-center">Pengali Poin (x)</th>
                    <th className="py-2 pl-2 text-right">Naik Otomatis (Min. Poin)</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {draft.tiers.map((tierItem, idx) => (
                    <tr key={tierItem.name}>
                      <td className="py-2.5 pr-2 font-black text-slate-900">
                        {tierItem.name}
                      </td>
                      <td className="py-2.5 px-2 text-center">
                        <div className="inline-flex items-center gap-1">
                          <input
                            type="number"
                            min={0}
                            max={100}
                            value={tierItem.discountPercent}
                            onChange={(e) => {
                              const updated = [...draft.tiers];
                              updated[idx] = {
                                ...tierItem,
                                discountPercent: Number(e.target.value) || 0,
                              };
                              setDraft({ ...draft, tiers: updated });
                            }}
                            className="w-16 px-2 py-1.5 bg-slate-50 border border-slate-300 rounded-xl text-xs font-bold text-center tabular-nums focus:bg-white focus:ring-2 focus:ring-[#0D9488] outline-none"
                          />
                          <span className="text-slate-500 font-semibold">%</span>
                        </div>
                      </td>
                      <td className="py-2.5 px-2 text-center">
                        <div className="inline-flex items-center gap-1">
                          <input
                            type="number"
                            min={0.5}
                            step={0.5}
                            value={tierItem.pointMultiplier}
                            onChange={(e) => {
                              const updated = [...draft.tiers];
                              updated[idx] = {
                                ...tierItem,
                                pointMultiplier: Number(e.target.value) || 1,
                              };
                              setDraft({ ...draft, tiers: updated });
                            }}
                            className="w-16 px-2 py-1.5 bg-slate-50 border border-slate-300 rounded-xl text-xs font-bold text-center tabular-nums focus:bg-white focus:ring-2 focus:ring-[#0D9488] outline-none"
                          />
                          <span className="text-slate-500 font-semibold">x</span>
                        </div>
                      </td>
                      <td className="py-2.5 pl-2 text-right">
                        {tierItem.name === 'Silver' || tierItem.name === 'Gold' ? (
                          <div className="inline-flex items-center gap-1">
                            <FormattedNumberInput
                              min={0}
                              value={tierItem.minPoints ?? 0}
                              onChange={(val) => {
                                const updated = [...draft.tiers];
                                updated[idx] = {
                                  ...tierItem,
                                  minPoints: val,
                                };
                                setDraft({ ...draft, tiers: updated });
                              }}
                              className="w-20 px-2 py-1.5 bg-slate-50 border border-slate-300 rounded-xl text-xs font-bold text-center focus:bg-white focus:ring-2 focus:ring-[#0D9488] outline-none"
                            />
                            <span className="text-[11px] text-slate-500">pt</span>
                          </div>
                        ) : (
                          <span className="text-[11px] font-semibold text-slate-400">
                            {tierItem.name === 'Reseller' ? 'Ditetapkan Manual' : 'Awal (0 pt)'}
                          </span>
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </div>

          {/* 3. Aturan Kredit / Tempo Reseller */}
          <div className="bg-white p-5 sm:p-6 rounded-3xl border border-slate-200 shadow-xs space-y-4">
            <div>
              <h3 className="text-sm font-black text-slate-900 flex items-center gap-2">
                <CreditCard className="w-5 h-5 text-indigo-600" />
                <span>3. Aturan Kredit &amp; Tempo Reseller</span>
              </h3>
              <p className="text-xs text-slate-500 mt-1 leading-relaxed">
                Mengendalikan batas plafon, minimal transaksi tempo, jumlah nota gantung, dan toleransi jatuh tempo agar arus kas toko tetap aman saat menjual secara kredit ke Reseller.
              </p>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div className="p-3 bg-slate-50 rounded-2xl border border-slate-200/80">
                <label className="block text-xs font-bold text-slate-800 mb-1">
                  Plafon Kredit Default Reseller Baru
                </label>
                <div className="relative">
                  <span className="absolute left-3 top-1/2 -translate-y-1/2 text-xs font-bold text-slate-400">
                    Rp
                  </span>
                  <FormattedNumberInput
                    min={0}
                    value={draft.defaultCreditLimit ?? 5000000}
                    onChange={(val) => setDraft({ ...draft, defaultCreditLimit: val })}
                    className="w-full pl-9 pr-3 py-2 bg-white border border-slate-300 rounded-xl text-xs font-black focus:ring-2 focus:ring-[#0D9488] outline-none"
                  />
                </div>
                <p className="text-[10px] text-slate-500 mt-1.5 leading-snug">
                  Terisi otomatis saat mendaftarkan Reseller baru (bisa diubah per reseller).
                </p>
              </div>

              <div className="p-3 bg-slate-50 rounded-2xl border border-slate-200/80">
                <label className="block text-xs font-bold text-slate-800 mb-1">
                  Jatuh Tempo Default
                </label>
                <select
                  value={draft.defaultPaymentTerms}
                  onChange={(e) =>
                    setDraft({ ...draft, defaultPaymentTerms: Number(e.target.value) })
                  }
                  className="w-full px-3.5 py-2 bg-white border border-slate-300 rounded-xl text-xs font-bold text-slate-900 outline-none focus:ring-2 focus:ring-[#0D9488]"
                >
                  <option value={7}>7 Hari (Mingguan)</option>
                  <option value={14}>14 Hari (2 Minggu)</option>
                  <option value={30}>30 Hari (Bulanan)</option>
                  <option value={45}>45 Hari</option>
                  <option value={60}>60 Hari</option>
                </select>
                <p className="text-[10px] text-slate-500 mt-1.5 leading-snug">
                  Batas waktu pelunasan sejak tanggal nota diterbitkan di kasir.
                </p>
              </div>

              <div className="p-3 bg-slate-50 rounded-2xl border border-slate-200/80">
                <label className="block text-xs font-bold text-slate-800 mb-1">
                  Minimal Belanja Tempo
                </label>
                <div className="relative">
                  <span className="absolute left-3 top-1/2 -translate-y-1/2 text-xs font-bold text-slate-400">
                    Rp
                  </span>
                  <FormattedNumberInput
                    min={0}
                    value={draft.minTempoTransaction ?? 0}
                    onChange={(val) => setDraft({ ...draft, minTempoTransaction: val })}
                    className="w-full pl-9 pr-3 py-2 bg-white border border-slate-300 rounded-xl text-xs font-black focus:ring-2 focus:ring-[#0D9488] outline-none"
                  />
                </div>
                <p className="text-[10px] text-slate-500 mt-1.5 leading-snug">
                  Belanja di bawah nominal ini wajib tunai/QRIS (isi 0 jika tanpa batas minimal).
                </p>
              </div>

              <div className="p-3 bg-slate-50 rounded-2xl border border-slate-200/80">
                <label className="block text-xs font-bold text-slate-800 mb-1">
                  Maks. Nota Belum Lunas &amp; Grace Period
                </label>
                <div className="grid grid-cols-2 gap-2">
                  <div className="relative">
                    <FormattedNumberInput
                      min={0}
                      value={draft.maxUnpaidInvoices ?? 5}
                      onChange={(val) => setDraft({ ...draft, maxUnpaidInvoices: val })}
                      className="w-full px-2.5 pr-9 py-2 bg-white border border-slate-300 rounded-xl text-xs font-black focus:ring-2 focus:ring-[#0D9488] outline-none"
                    />
                    <span className="absolute right-2.5 top-1/2 -translate-y-1/2 text-[10px] font-bold text-slate-400">
                      Nota
                    </span>
                  </div>
                  <div className="relative">
                    <FormattedNumberInput
                      min={0}
                      value={draft.overdueGraceDays ?? 0}
                      onChange={(val) => setDraft({ ...draft, overdueGraceDays: val })}
                      className="w-full px-2.5 pr-9 py-2 bg-white border border-slate-300 rounded-xl text-xs font-black focus:ring-2 focus:ring-[#0D9488] outline-none"
                    />
                    <span className="absolute right-2.5 top-1/2 -translate-y-1/2 text-[10px] font-bold text-slate-400">
                      Hari
                    </span>
                  </div>
                </div>
                <p className="text-[10px] text-slate-500 mt-1.5 leading-snug">
                  Kiri: batas nota gantung (0 = bebas). Kanan: toleransi hari lewat jatuh tempo.
                </p>
              </div>
            </div>

            <div className="space-y-2.5">
              <label className="flex items-center justify-between p-3 bg-slate-50 rounded-2xl border border-slate-200/80 cursor-pointer">
                <div>
                  <span className="text-xs font-bold text-slate-800 block">
                    Blokir transaksi tempo jika melebihi plafon / menunggak
                  </span>
                  <span className="text-[11px] text-slate-500">
                    Kasir otomatis ditolak saat reseller punya faktur lewat jatuh tempo atau melebihi plafon.
                  </span>
                </div>
                <input
                  type="checkbox"
                  checked={draft.blockOverdueCredit}
                  onChange={(e) =>
                    setDraft({ ...draft, blockOverdueCredit: e.target.checked })
                  }
                  className="w-4 h-4 rounded border-slate-300 text-[#0D9488] focus:ring-[#0D9488]"
                />
              </label>

              <label className="flex items-center justify-between p-3 bg-slate-50 rounded-2xl border border-slate-200/80 cursor-pointer">
                <div>
                  <span className="text-xs font-bold text-slate-800 block">
                    Batasi fitur Tempo khusus untuk pelanggan Reseller
                  </span>
                  <span className="text-[11px] text-slate-500">
                    Pelanggan Individu (Reguler/Silver/Gold) tidak dapat memilih pembayaran Tempo di kasir.
                  </span>
                </div>
                <input
                  type="checkbox"
                  checked={draft.resellerOnlyTempo ?? true}
                  onChange={(e) =>
                    setDraft({ ...draft, resellerOnlyTempo: e.target.checked })
                  }
                  className="w-4 h-4 rounded border-slate-300 text-[#0D9488] focus:ring-[#0D9488]"
                />
              </label>
            </div>

            {/* Panduan Penggunaan Kredit & Tempo */}
            <div className="p-4 bg-indigo-50/70 border border-indigo-200/80 rounded-2xl space-y-2">
              <h4 className="text-xs font-black text-indigo-950 flex items-center gap-1.5">
                <ShieldCheck className="w-4 h-4 text-indigo-600" />
                <span>Panduan Alur Penggunaan Kredit &amp; Tempo Reseller</span>
              </h4>
              <ol className="text-[11px] text-indigo-900/90 space-y-1.5 list-decimal list-inside leading-relaxed">
                <li>
                  <strong>Atur Plafon per Reseller:</strong> Buka tab <em>Daftar Pelanggan</em>, pilih atau tambah pelanggan bertipe <strong>Reseller</strong>, lalu isi Plafon Kredit &amp; Jatuh Tempo (default mengikuti pengaturan di atas).
                </li>
                <li>
                  <strong>Transaksi Tempo di Kasir:</strong> Kasir memilih pelanggan Reseller, lalu pada modal pembayaran memilih metode <strong>Tempo / Nota Piutang</strong>. Sistem otomatis mengecek sisa plafon, minimal belanja tempo, jumlah nota belum lunas, dan status tunggakan.
                </li>
                <li>
                  <strong>Pemotongan &amp; Pemulihan Plafon:</strong> Nilai transaksi tempo otomatis tercatat sebagai tagihan di menu <strong>Keuangan &rarr; Piutang Usaha</strong> dan mengurangi sisa plafon reseller. Saat reseller mencicil/melunasi tagihan, sisa plafon otomatis pulih kembali.
                </li>
              </ol>
            </div>
          </div>

          {/* 4. Keamanan Pendaftaran & Anti-Penyalahgunaan Kasir */}
          <div className="bg-white p-5 sm:p-6 rounded-3xl border border-slate-200 shadow-xs space-y-4">
            <div>
              <h3 className="text-sm font-black text-slate-900 flex items-center gap-2">
                <ShieldCheck className="w-5 h-5 text-emerald-600" />
                <span>4. Keamanan Pendaftaran &amp; Kontrol Kasir</span>
              </h3>
              <p className="text-xs text-slate-500 mt-1 leading-relaxed">
                Mencegah penyalahgunaan di meja kasir seperti akun fiktif, kasir menaikkan tier/plafon sepihak, atau praktik &ldquo;numpang poin&rdquo; (*point harvesting*).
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

              <label className="flex items-center justify-between p-3 bg-slate-50 rounded-2xl border border-slate-200/80 cursor-pointer">
                <div>
                  <span className="text-xs font-bold text-slate-800 block">
                    Batasi pendaftaran Reseller &amp; Plafon Kredit khusus Admin / Owner
                  </span>
                  <span className="text-[11px] text-slate-500">
                    Kasir hanya boleh mendaftarkan Pelanggan Individu (Reguler), tidak bisa membuat Reseller atau plafon kredit.
                  </span>
                </div>
                <input
                  type="checkbox"
                  checked={draft.restrictResellerAndCreditToAdmin ?? true}
                  onChange={(e) =>
                    setDraft({ ...draft, restrictResellerAndCreditToAdmin: e.target.checked })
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

          {/* 5. Pengaturan Penerima Barang di Kasir */}
          <div className="bg-white p-5 sm:p-6 rounded-3xl border border-slate-200 shadow-xs space-y-4">
            <div>
              <h3 className="text-sm font-black text-slate-900 flex items-center gap-2">
                <UserCheck className="w-5 h-5 text-[#0D9488]" />
                <span>5. Pengaturan Penerima Barang (Jastip / Reseller)</span>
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

            {/* Tabel Simulasi per Tier */}
            <div className="space-y-2.5">
              <p className="text-[11px] font-bold uppercase tracking-wider text-slate-400">
                Simulasi Transaksi Rp {simAmount.toLocaleString('id-ID')} per Tier:
              </p>

              {draft.tiers.map((t) => {
                const discountRp = Math.round(simAmount * (t.discountPercent / 100));
                const netPaid = Math.max(0, simAmount - discountRp);
                const earnUnit = draft.earnPerAmount > 0 ? draft.earnPerAmount : 10000;
                const earnedPts = Math.floor(
                  Math.floor(netPaid / earnUnit) * (t.pointMultiplier || 1)
                );
                const ptsValueRp = earnedPts * (draft.pointValue || 100);
                const totalPromoCostRp = discountRp + ptsValueRp;
                const effectivePromoPct = simAmount > 0 ? (totalPromoCostRp / simAmount) * 100 : 0;

                const isHealthy = effectivePromoPct <= 5;
                const isModerate = effectivePromoPct > 5 && effectivePromoPct <= 10;

                return (
                  <div
                    key={t.name}
                    className="p-3 rounded-2xl border border-slate-200 bg-slate-50/70 space-y-1.5"
                  >
                    <div className="flex items-center justify-between">
                      <span className="text-xs font-black text-slate-900">{t.name}</span>
                      <span
                        className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold tabular-nums ${
                          isHealthy
                            ? 'bg-emerald-100 text-emerald-800'
                            : isModerate
                            ? 'bg-amber-100 text-amber-800'
                            : 'bg-rose-100 text-rose-800'
                        }`}
                      >
                        {isHealthy ? (
                          <ShieldCheck className="w-3 h-3" />
                        ) : (
                          <AlertTriangle className="w-3 h-3" />
                        )}
                        <span>Beban Promo {effectivePromoPct.toFixed(1)}%</span>
                      </span>
                    </div>

                    <div className="grid grid-cols-3 gap-2 text-[11px] pt-1">
                      <div>
                        <span className="text-slate-500 block">Diskon Langsung</span>
                        <span className="font-bold text-slate-800 tabular-nums">
                          Rp {discountRp.toLocaleString('id-ID')}
                        </span>
                      </div>
                      <div>
                        <span className="text-slate-500 block">Dapat Poin</span>
                        <span className="font-bold text-[#0F766E] tabular-nums">
                          {earnedPts.toLocaleString('id-ID')} pt (Rp {ptsValueRp.toLocaleString('id-ID')})
                        </span>
                      </div>
                      <div className="text-right">
                        <span className="text-slate-500 block">Uang Masuk</span>
                        <span className="font-black text-slate-900 tabular-nums">
                          Rp {netPaid.toLocaleString('id-ID')}
                        </span>
                      </div>
                    </div>
                  </div>
                );
              })}
            </div>
          </div>
        </div>
      </div>
    </form>
  );
};
