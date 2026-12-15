import React from 'react';
import { Image as ImageIcon, Lock, Plus, Trash2, Upload } from 'lucide-react';
import {
  LandingSection,
  OfficialPlan,
} from '../../landing/content/landingCms';

export interface MediaAsset {
  id: number;
  url: string;
  original_name: string;
  mime_type: string;
  size_bytes: number;
  in_published_use: boolean;
  created_at?: string;
}

interface LandingSectionEditorProps {
  section: LandingSection;
  locale: 'id' | 'en';
  onLocaleChange: (loc: 'id' | 'en') => void;
  onChange: (updated: LandingSection) => void;
  officialPlans: OfficialPlan[];
  mediaList: MediaAsset[];
  onUploadMedia: (file: File) => Promise<MediaAsset | null>;
}

const SECTION_LABELS: Record<string, { title: string; badge: string; desc: string }> = {
  navbar: {
    title: 'Navbar (Navigasi Atas)',
    badge: 'Editable',
    desc: 'Label tautan navigasi dan tombol CTA utama di header.',
  },
  hero: {
    title: 'Hero Section',
    badge: 'Editable + Media',
    desc: 'Judul utama, subjudul, tombol aksi, trust line, dan gambar hero.',
  },
  pos_simulator: {
    title: 'POS Simulator',
    badge: 'Hybrid (Teks Editable)',
    desc: 'Judul dan subjudul bagian simulator. Logika kasir interaktif tetap dikendalikan sistem.',
  },
  capabilities: {
    title: 'Capabilities (Keunggulan Operasional)',
    badge: 'Editable + Media',
    desc: 'Judul bagian dan 3 pilar keunggulan operasional beserta gambarnya.',
  },
  experience_modes: {
    title: 'Experience Modes (3 Mode Usaha)',
    badge: 'Editable',
    desc: 'Penjelasan Mode Simple, Business, dan Professional beserta modul & alur harian.',
  },
  pricing: {
    title: 'Pricing & Add-On',
    badge: 'Terintegrasi Billing',
    desc: 'Harga & kuota berasal dari Subscription Plans. CMS hanya mengatur teks pemasaran & urutan tampil.',
  },
  testimonials: {
    title: 'Testimonials',
    badge: 'Opsional',
    desc: 'Kutipan pelanggan UMKM. Aktifkan section ini jika ingin menampilkannya di landing page.',
  },
  faq: {
    title: 'FAQ (Pertanyaan Umum)',
    badge: 'Editable',
    desc: 'Daftar pertanyaan yang sering diajukan beserta jawaban dan status aktifnya.',
  },
  cta: {
    title: 'Closing CTA',
    badge: 'Editable',
    desc: 'Blok ajakan konversi penutup sebelum footer.',
  },
  footer: {
    title: 'Footer',
    badge: 'Editable',
    desc: 'Deskripsi brand, info kontak, label tautan ekosistem, dan teks copyright.',
  },
};

export const LandingSectionEditor: React.FC<LandingSectionEditorProps> = ({
  section,
  locale,
  onLocaleChange,
  onChange,
  officialPlans,
  mediaList,
  onUploadMedia,
}) => {
  const meta = SECTION_LABELS[section.section_key] ?? {
    title: section.section_key,
    badge: 'Section',
    desc: '',
  };

  const locContent = section.content?.[locale] || {};

  const updateLocaleField = (field: string, value: any) => {
    onChange({
      ...section,
      content: {
        ...section.content,
        [locale]: {
          ...locContent,
          [field]: value,
        },
      },
    });
  };

  const handleImageInput = async (
    e: React.ChangeEvent<HTMLInputElement>,
    onUrl: (url: string) => void
  ) => {
    const file = e.target.files?.[0];
    e.target.value = '';
    if (!file) return;
    const uploaded = await onUploadMedia(file);
    if (uploaded?.url) {
      onUrl(uploaded.url);
    }
  };

  const inputClass =
    'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-[#0D9488] focus:outline-none focus:ring-2 focus:ring-[#0D9488]/20';
  const labelClass = 'block text-xs font-semibold text-slate-700 mb-1';

  return (
    <div className="rounded-xl border border-slate-200 bg-white">
      {/* Header + Locale Switcher */}
      <div className="flex flex-wrap items-center justify-between gap-4 border-b border-slate-200 px-5 py-4">
        <div>
          <div className="flex items-center gap-2">
            <h3 className="text-base font-bold text-slate-900">{meta.title}</h3>
            <span className="rounded-full bg-[#CCFBF1] px-2.5 py-0.5 text-[11px] font-semibold text-[#115E59]">
              {meta.badge}
            </span>
          </div>
          <p className="mt-0.5 text-xs text-slate-500">{meta.desc}</p>
        </div>

        <div className="inline-flex rounded-lg border border-slate-200 bg-slate-50 p-1">
          {(
            [
              { code: 'id', label: 'Indonesia (ID)' },
              { code: 'en', label: 'English (EN)' },
            ] as const
          ).map((l) => (
            <button
              key={l.code}
              type="button"
              onClick={() => onLocaleChange(l.code)}
              className={`rounded-md px-3 py-1.5 text-xs font-bold transition-colors ${
                locale === l.code
                  ? 'bg-[#0D9488] text-white'
                  : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              {l.label}
            </button>
          ))}
        </div>
      </div>

      {/* Form Body */}
      <div className="p-5 space-y-5">
        {section.section_key === 'navbar' && (
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            {[
              ['simulasi', 'Tautan Simulasi'],
              ['fitur', 'Tautan Fitur'],
              ['mode', 'Tautan Mode Usaha'],
              ['paket', 'Tautan Paket Harga'],
              ['faq', 'Tautan FAQ'],
              ['cta', 'Tombol CTA Utama'],
            ].map(([key, label]) => (
              <div key={key}>
                <label className={labelClass}>{label}</label>
                <input
                  type="text"
                  value={locContent[key] || ''}
                  onChange={(e) => updateLocaleField(key, e.target.value)}
                  className={inputClass}
                />
              </div>
            ))}
          </div>
        )}

        {section.section_key === 'hero' && (
          <div className="space-y-4">
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div className="sm:col-span-2">
                <label className={labelClass}>Eyebrow</label>
                <input
                  type="text"
                  value={locContent.eyebrow || ''}
                  onChange={(e) => updateLocaleField('eyebrow', e.target.value)}
                  className={inputClass}
                />
              </div>
              <div className="sm:col-span-2">
                <label className={labelClass}>Headline</label>
                <input
                  type="text"
                  value={locContent.headline || ''}
                  onChange={(e) => updateLocaleField('headline', e.target.value)}
                  className={inputClass}
                />
              </div>
              <div className="sm:col-span-2">
                <label className={labelClass}>Subheadline</label>
                <textarea
                  rows={3}
                  value={locContent.subheadline || ''}
                  onChange={(e) => updateLocaleField('subheadline', e.target.value)}
                  className={inputClass}
                />
              </div>
              <div>
                <label className={labelClass}>Primary CTA</label>
                <input
                  type="text"
                  value={locContent.primaryCta || ''}
                  onChange={(e) => updateLocaleField('primaryCta', e.target.value)}
                  className={inputClass}
                />
              </div>
              <div>
                <label className={labelClass}>Secondary CTA</label>
                <input
                  type="text"
                  value={locContent.secondaryCta || ''}
                  onChange={(e) => updateLocaleField('secondaryCta', e.target.value)}
                  className={inputClass}
                />
              </div>
              <div className="sm:col-span-2">
                <label className={labelClass}>Trust Line</label>
                <input
                  type="text"
                  value={locContent.trustLine || ''}
                  onChange={(e) => updateLocaleField('trustLine', e.target.value)}
                  className={inputClass}
                />
              </div>
              <div>
                <label className={labelClass}>Label Strip Mode</label>
                <input
                  type="text"
                  value={locContent.modesStripLabel || ''}
                  onChange={(e) => updateLocaleField('modesStripLabel', e.target.value)}
                  className={inputClass}
                />
              </div>
              <div>
                <label className={labelClass}>Tautan Strip Mode</label>
                <input
                  type="text"
                  value={locContent.modesStripLinkLabel || ''}
                  onChange={(e) => updateLocaleField('modesStripLinkLabel', e.target.value)}
                  className={inputClass}
                />
              </div>
            </div>

            {/* Hero Image (Shared across locales) */}
            <div className="rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-3">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                  <p className="text-xs font-bold text-slate-800">Hero Image</p>
                  <p className="text-[11px] text-slate-500">
                    Unggah gambar baru (JPG/PNG/WEBP, maks 3MB) atau pilih dari galeri media. Kosongkan untuk gambar bawaan.
                  </p>
                </div>
                <label className="inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-[#0D9488] px-3 py-1.5 text-xs font-semibold text-white hover:bg-[#0F766E]">
                  <Upload className="h-3.5 w-3.5" />
                  <span>Unggah Gambar</span>
                  <input
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    className="hidden"
                    onChange={(e) =>
                      handleImageInput(e, (url) =>
                        onChange({
                          ...section,
                          content: {
                            ...section.content,
                            media: { ...(section.content?.media || {}), heroImageUrl: url },
                          },
                        })
                      )
                    }
                  />
                </label>
              </div>

              <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div>
                  <label className={labelClass}>Pilih / URL Gambar Hero</label>
                  <select
                    value={section.content?.media?.heroImageUrl || ''}
                    onChange={(e) =>
                      onChange({
                        ...section,
                        content: {
                          ...section.content,
                          media: {
                            ...(section.content?.media || {}),
                            heroImageUrl: e.target.value || null,
                          },
                        },
                      })
                    }
                    className={inputClass}
                  >
                    <option value="">-- Gunakan Gambar Bawaan --</option>
                    {mediaList.map((m) => (
                      <option key={m.id} value={m.url}>
                        {m.original_name} ({Math.round(m.size_bytes / 1024)} KB)
                      </option>
                    ))}
                  </select>
                </div>
                <div>
                  <label className={labelClass}>Alt Text Gambar ({locale.toUpperCase()})</label>
                  <input
                    type="text"
                    value={locContent.heroImageAlt || ''}
                    onChange={(e) => updateLocaleField('heroImageAlt', e.target.value)}
                    className={inputClass}
                  />
                </div>
              </div>

              {section.content?.media?.heroImageUrl && (
                <div className="flex items-center gap-3 pt-1">
                  <img
                    src={section.content.media.heroImageUrl}
                    alt="Hero preview"
                    className="h-16 w-28 rounded-lg border border-slate-200 object-cover"
                  />
                  <button
                    type="button"
                    onClick={() =>
                      onChange({
                        ...section,
                        content: {
                          ...section.content,
                          media: { ...(section.content?.media || {}), heroImageUrl: null },
                        },
                      })
                    }
                    className="text-xs font-semibold text-rose-600 hover:underline"
                  >
                    Kembalikan ke Gambar Bawaan
                  </button>
                </div>
              )}
            </div>
          </div>
        )}

        {section.section_key === 'pos_simulator' && (
          <div className="space-y-4">
            <div className="rounded-lg border border-teal-200 bg-teal-50/70 px-3.5 py-2.5 text-xs text-teal-900">
              Komponen interaktif POS Simulator (produk contoh, kalkulasi diskon, mode offline IndexedDB, dan jurnal SAK EMKM) tetap dikendalikan sistem agar simulasi selalu akurat.
            </div>
            <div>
              <label className={labelClass}>Judul Bagian</label>
              <input
                type="text"
                value={locContent.sectionTitle || ''}
                onChange={(e) => updateLocaleField('sectionTitle', e.target.value)}
                className={inputClass}
              />
            </div>
            <div>
              <label className={labelClass}>Subjudul Bagian</label>
              <textarea
                rows={2}
                value={locContent.sectionSubtitle || ''}
                onChange={(e) => updateLocaleField('sectionSubtitle', e.target.value)}
                className={inputClass}
              />
            </div>
            <div>
              <label className={labelClass}>Teks Petunjuk Shortcut</label>
              <input
                type="text"
                value={locContent.shortcutsHint || ''}
                onChange={(e) => updateLocaleField('shortcutsHint', e.target.value)}
                className={inputClass}
              />
            </div>
          </div>
        )}

        {section.section_key === 'capabilities' && (
          <div className="space-y-5">
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <label className={labelClass}>Eyebrow</label>
                <input
                  type="text"
                  value={locContent.eyebrow || ''}
                  onChange={(e) => updateLocaleField('eyebrow', e.target.value)}
                  className={inputClass}
                />
              </div>
              <div>
                <label className={labelClass}>Judul Bagian</label>
                <input
                  type="text"
                  value={locContent.title || ''}
                  onChange={(e) => updateLocaleField('title', e.target.value)}
                  className={inputClass}
                />
              </div>
              <div className="sm:col-span-2">
                <label className={labelClass}>Subjudul</label>
                <textarea
                  rows={2}
                  value={locContent.subtitle || ''}
                  onChange={(e) => updateLocaleField('subtitle', e.target.value)}
                  className={inputClass}
                />
              </div>
            </div>

            <div className="space-y-4">
              <p className="text-xs font-bold uppercase tracking-wider text-slate-500">
                Daftar Pilar Keunggulan
              </p>
              {(locContent.items || []).map((item: any, idx: number) => {
                const updateItem = (field: string, val: any) => {
                  const next = [...(locContent.items || [])];
                  next[idx] = { ...next[idx], [field]: val };
                  updateLocaleField('items', next);
                };
                return (
                  <div
                    key={idx}
                    className="rounded-xl border border-slate-200 bg-slate-50/70 p-4 space-y-3"
                  >
                    <div className="flex items-center justify-between">
                      <span className="text-xs font-bold text-[#0D9488]">
                        Pilar {item.number || `0${idx + 1}.`}
                      </span>
                    </div>
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                      <div>
                        <label className={labelClass}>Judul Pilar</label>
                        <input
                          type="text"
                          value={item.title || ''}
                          onChange={(e) => updateItem('title', e.target.value)}
                          className={inputClass}
                        />
                      </div>
                      <div>
                        <label className={labelClass}>Badge Metrik</label>
                        <input
                          type="text"
                          value={item.metric || ''}
                          onChange={(e) => updateItem('metric', e.target.value)}
                          className={inputClass}
                        />
                      </div>
                      <div className="sm:col-span-2">
                        <label className={labelClass}>Ringkasan</label>
                        <textarea
                          rows={2}
                          value={item.summary || ''}
                          onChange={(e) => updateItem('summary', e.target.value)}
                          className={inputClass}
                        />
                      </div>
                      <div className="sm:col-span-2">
                        <label className={labelClass}>Detail Teknis</label>
                        <textarea
                          rows={2}
                          value={item.details || ''}
                          onChange={(e) => updateItem('details', e.target.value)}
                          className={inputClass}
                        />
                      </div>
                      <div>
                        <label className={labelClass}>Gambar Pilar</label>
                        <div className="flex items-center gap-2">
                          <select
                            value={item.imageUrl || ''}
                            onChange={(e) => updateItem('imageUrl', e.target.value || null)}
                            className={inputClass}
                          >
                            <option value="">-- Gambar Bawaan --</option>
                            {mediaList.map((m) => (
                              <option key={m.id} value={m.url}>
                                {m.original_name}
                              </option>
                            ))}
                          </select>
                          <label className="inline-flex shrink-0 cursor-pointer items-center gap-1 rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                            <ImageIcon className="h-3.5 w-3.5" />
                            <span>Upload</span>
                            <input
                              type="file"
                              accept="image/jpeg,image/png,image/webp"
                              className="hidden"
                              onChange={(e) =>
                                handleImageInput(e, (url) => updateItem('imageUrl', url))
                              }
                            />
                          </label>
                        </div>
                      </div>
                      <div>
                        <label className={labelClass}>Alt Text Gambar</label>
                        <input
                          type="text"
                          value={item.imageAlt || ''}
                          onChange={(e) => updateItem('imageAlt', e.target.value)}
                          className={inputClass}
                        />
                      </div>
                    </div>
                  </div>
                );
              })}
            </div>
          </div>
        )}

        {section.section_key === 'experience_modes' && (
          <div className="space-y-5">
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <label className={labelClass}>Eyebrow</label>
                <input
                  type="text"
                  value={locContent.eyebrow || ''}
                  onChange={(e) => updateLocaleField('eyebrow', e.target.value)}
                  className={inputClass}
                />
              </div>
              <div>
                <label className={labelClass}>Judul Bagian</label>
                <input
                  type="text"
                  value={locContent.title || ''}
                  onChange={(e) => updateLocaleField('title', e.target.value)}
                  className={inputClass}
                />
              </div>
              <div className="sm:col-span-2">
                <label className={labelClass}>Subjudul</label>
                <textarea
                  rows={2}
                  value={locContent.subtitle || ''}
                  onChange={(e) => updateLocaleField('subtitle', e.target.value)}
                  className={inputClass}
                />
              </div>
              <div>
                <label className={labelClass}>Heading Daftar Modul</label>
                <input
                  type="text"
                  value={locContent.modulesHeading || ''}
                  onChange={(e) => updateLocaleField('modulesHeading', e.target.value)}
                  className={inputClass}
                />
              </div>
              <div>
                <label className={labelClass}>Heading Alur Harian</label>
                <input
                  type="text"
                  value={locContent.flowHeading || ''}
                  onChange={(e) => updateLocaleField('flowHeading', e.target.value)}
                  className={inputClass}
                />
              </div>
            </div>

            <div className="space-y-4">
              {(locContent.modes || []).map((mode: any, idx: number) => {
                const updateMode = (field: string, val: any) => {
                  const next = [...(locContent.modes || [])];
                  next[idx] = { ...next[idx], [field]: val };
                  updateLocaleField('modes', next);
                };
                return (
                  <div
                    key={mode.code || idx}
                    className="rounded-xl border border-slate-200 bg-slate-50/70 p-4 space-y-3"
                  >
                    <p className="text-xs font-bold uppercase text-[#0D9488]">
                      Mode: {mode.code}
                    </p>
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                      <div>
                        <label className={labelClass}>Nama Mode</label>
                        <input
                          type="text"
                          value={mode.title || ''}
                          onChange={(e) => updateMode('title', e.target.value)}
                          className={inputClass}
                        />
                      </div>
                      <div>
                        <label className={labelClass}>Target Pengguna</label>
                        <input
                          type="text"
                          value={mode.audience || ''}
                          onChange={(e) => updateMode('audience', e.target.value)}
                          className={inputClass}
                        />
                      </div>
                      <div className="sm:col-span-2">
                        <label className={labelClass}>Ringkasan</label>
                        <textarea
                          rows={2}
                          value={mode.summary || ''}
                          onChange={(e) => updateMode('summary', e.target.value)}
                          className={inputClass}
                        />
                      </div>
                      <div>
                        <label className={labelClass}>Modul Aktif (1 per baris)</label>
                        <textarea
                          rows={4}
                          value={(mode.activeModules || []).join('\n')}
                          onChange={(e) =>
                            updateMode(
                              'activeModules',
                              e.target.value.split('\n').filter((s) => s.trim() !== '')
                            )
                          }
                          className={inputClass}
                        />
                      </div>
                      <div>
                        <label className={labelClass}>Alur Kerja Harian (1 per baris)</label>
                        <textarea
                          rows={4}
                          value={(mode.sampleDailyFlow || []).join('\n')}
                          onChange={(e) =>
                            updateMode(
                              'sampleDailyFlow',
                              e.target.value.split('\n').filter((s) => s.trim() !== '')
                            )
                          }
                          className={inputClass}
                        />
                      </div>
                    </div>
                  </div>
                );
              })}
            </div>
          </div>
        )}

        {section.section_key === 'pricing' && (
          <div className="space-y-5">
            <div className="flex items-start gap-2.5 rounded-lg border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-900">
              <Lock className="mt-0.5 h-4 w-4 shrink-0 text-amber-600" />
              <div>
                <strong>Sumber Data Harga Terkunci ke Billing Resmi:</strong> Harga paket, kuota cabang/kasir/produk, dan tarif add-on diambil otomatis dari <em>Subscription Plans &amp; Entitlement</em>. Di sini Anda hanya mengatur teks pemasaran, visibilitas, highlight, dan urutan kartu.
              </div>
            </div>

            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <label className={labelClass}>Eyebrow</label>
                <input
                  type="text"
                  value={locContent.eyebrow || ''}
                  onChange={(e) => updateLocaleField('eyebrow', e.target.value)}
                  className={inputClass}
                />
              </div>
              <div>
                <label className={labelClass}>Badge Paket Populer</label>
                <input
                  type="text"
                  value={locContent.popularTag || ''}
                  onChange={(e) => updateLocaleField('popularTag', e.target.value)}
                  className={inputClass}
                />
              </div>
              <div className="sm:col-span-2">
                <label className={labelClass}>Judul Bagian Pricing</label>
                <input
                  type="text"
                  value={locContent.title || ''}
                  onChange={(e) => updateLocaleField('title', e.target.value)}
                  className={inputClass}
                />
              </div>
              <div className="sm:col-span-2">
                <label className={labelClass}>Subjudul</label>
                <textarea
                  rows={2}
                  value={locContent.subtitle || ''}
                  onChange={(e) => updateLocaleField('subtitle', e.target.value)}
                  className={inputClass}
                />
              </div>
              <div>
                <label className={labelClass}>Judul Kalkulator Add-On</label>
                <input
                  type="text"
                  value={locContent.addonTitle || ''}
                  onChange={(e) => updateLocaleField('addonTitle', e.target.value)}
                  className={inputClass}
                />
              </div>
              <div>
                <label className={labelClass}>Tombol Lanjut Kalkulator</label>
                <input
                  type="text"
                  value={locContent.proceedToLogin || ''}
                  onChange={(e) => updateLocaleField('proceedToLogin', e.target.value)}
                  className={inputClass}
                />
              </div>
              <div className="sm:col-span-2">
                <label className={labelClass}>Subjudul Kalkulator Add-On</label>
                <input
                  type="text"
                  value={locContent.addonSubtitle || ''}
                  onChange={(e) => updateLocaleField('addonSubtitle', e.target.value)}
                  className={inputClass}
                />
              </div>
            </div>

            {/* Official Plans Marketing Overrides */}
            <div className="space-y-3">
              <p className="text-xs font-bold uppercase tracking-wider text-slate-500">
                Konfigurasi Tampilan Paket Resmi ({officialPlans.length} Paket Aktif di Database)
              </p>
              {officialPlans.map((plan) => {
                const code = plan.code.toUpperCase();
                const pm = section.content?.plan_marketing?.[code] || {};
                const updatePlanMarketing = (field: string, value: any) => {
                  onChange({
                    ...section,
                    content: {
                      ...section.content,
                      plan_marketing: {
                        ...(section.content?.plan_marketing || {}),
                        [code]: {
                          ...pm,
                          [field]: value,
                        },
                      },
                    },
                  });
                };

                return (
                  <div
                    key={code}
                    className="rounded-xl border border-slate-200 bg-slate-50/70 p-4 space-y-3"
                  >
                    <div className="flex flex-wrap items-center justify-between gap-2">
                      <div>
                        <span className="text-sm font-bold text-slate-900">{plan.name}</span>
                        <span className="ml-2 font-mono text-xs text-slate-500">
                          ({code} · Rp {Math.round(plan.price_monthly).toLocaleString('id-ID')}/bln)
                        </span>
                      </div>
                      <div className="flex flex-wrap items-center gap-4 text-xs">
                        <label className="inline-flex items-center gap-1.5 font-semibold text-slate-700 cursor-pointer">
                          <input
                            type="checkbox"
                            checked={pm.visible ?? ['TRIAL', 'STARTER', 'PRO'].includes(code)}
                            onChange={(e) => updatePlanMarketing('visible', e.target.checked)}
                            className="rounded border-slate-300 text-[#0D9488]"
                          />
                          Tampilkan
                        </label>
                        <label className="inline-flex items-center gap-1.5 font-semibold text-slate-700 cursor-pointer">
                          <input
                            type="checkbox"
                            checked={Boolean(pm.highlight)}
                            onChange={(e) => updatePlanMarketing('highlight', e.target.checked)}
                            className="rounded border-slate-300 text-[#0D9488]"
                          />
                          Highlight
                        </label>
                        <div className="inline-flex items-center gap-1.5">
                          <span className="text-slate-500">Urutan:</span>
                          <input
                            type="number"
                            min={1}
                            max={20}
                            value={pm.order ?? 1}
                            onChange={(e) =>
                              updatePlanMarketing('order', parseInt(e.target.value, 10) || 1)
                            }
                            className="w-16 rounded border border-slate-300 bg-white px-2 py-1 text-xs"
                          />
                        </div>
                      </div>
                    </div>

                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                      <div>
                        <label className={labelClass}>
                          Tagline Pemasaran ({locale === 'id' ? 'ID' : 'EN'})
                        </label>
                        <input
                          type="text"
                          value={(locale === 'id' ? pm.tagline_id : pm.tagline_en) || ''}
                          onChange={(e) =>
                            updatePlanMarketing(
                              locale === 'id' ? 'tagline_id' : 'tagline_en',
                              e.target.value
                            )
                          }
                          placeholder={plan.description || 'Tagline pemasaran paket'}
                          className={inputClass}
                        />
                      </div>
                      <div>
                        <label className={labelClass}>
                          Label Tombol CTA ({locale === 'id' ? 'ID' : 'EN'})
                        </label>
                        <input
                          type="text"
                          value={(locale === 'id' ? pm.cta_id : pm.cta_en) || ''}
                          onChange={(e) =>
                            updatePlanMarketing(
                              locale === 'id' ? 'cta_id' : 'cta_en',
                              e.target.value
                            )
                          }
                          placeholder={`Pilih ${plan.name}`}
                          className={inputClass}
                        />
                      </div>
                    </div>
                  </div>
                );
              })}
            </div>
          </div>
        )}

        {section.section_key === 'testimonials' && (
          <div className="space-y-4">
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <label className={labelClass}>Eyebrow</label>
                <input
                  type="text"
                  value={locContent.eyebrow || ''}
                  onChange={(e) => updateLocaleField('eyebrow', e.target.value)}
                  className={inputClass}
                />
              </div>
              <div>
                <label className={labelClass}>Judul Bagian</label>
                <input
                  type="text"
                  value={locContent.title || ''}
                  onChange={(e) => updateLocaleField('title', e.target.value)}
                  className={inputClass}
                />
              </div>
            </div>

            <div className="flex items-center justify-between pt-2">
              <p className="text-xs font-bold uppercase tracking-wider text-slate-500">
                Daftar Testimoni
              </p>
              <button
                type="button"
                onClick={() => {
                  const items = [...(locContent.items || [])];
                  items.push({
                    name: '',
                    role: '',
                    quote: '',
                    enabled: true,
                    order: items.length + 1,
                  });
                  updateLocaleField('items', items);
                }}
                className="inline-flex items-center gap-1 rounded-lg bg-[#0D9488] px-3 py-1.5 text-xs font-semibold text-white hover:bg-[#0F766E]"
              >
                <Plus className="h-3.5 w-3.5" />
                Tambah Testimoni
              </button>
            </div>

            {(locContent.items || []).map((item: any, idx: number) => {
              const updateItem = (field: string, val: any) => {
                const next = [...(locContent.items || [])];
                next[idx] = { ...next[idx], [field]: val };
                updateLocaleField('items', next);
              };
              const removeItem = () => {
                const next = (locContent.items || []).filter((_: any, i: number) => i !== idx);
                updateLocaleField('items', next);
              };
              return (
                <div
                  key={idx}
                  className="rounded-xl border border-slate-200 bg-slate-50/70 p-4 space-y-3"
                >
                  <div className="flex items-center justify-between">
                    <label className="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-700">
                      <input
                        type="checkbox"
                        checked={item.enabled !== false}
                        onChange={(e) => updateItem('enabled', e.target.checked)}
                        className="rounded border-slate-300 text-[#0D9488]"
                      />
                      Aktif
                    </label>
                    <button
                      type="button"
                      onClick={removeItem}
                      className="inline-flex items-center gap-1 text-xs font-semibold text-rose-600 hover:underline"
                    >
                      <Trash2 className="h-3.5 w-3.5" />
                      Hapus
                    </button>
                  </div>
                  <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                      <label className={labelClass}>Nama</label>
                      <input
                        type="text"
                        value={item.name || ''}
                        onChange={(e) => updateItem('name', e.target.value)}
                        className={inputClass}
                      />
                    </div>
                    <div>
                      <label className={labelClass}>Peran / Nama Toko</label>
                      <input
                        type="text"
                        value={item.role || ''}
                        onChange={(e) => updateItem('role', e.target.value)}
                        className={inputClass}
                      />
                    </div>
                    <div className="sm:col-span-2">
                      <label className={labelClass}>Kutipan</label>
                      <textarea
                        rows={2}
                        value={item.quote || ''}
                        onChange={(e) => updateItem('quote', e.target.value)}
                        className={inputClass}
                      />
                    </div>
                  </div>
                </div>
              );
            })}
          </div>
        )}

        {section.section_key === 'faq' && (
          <div className="space-y-4">
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <label className={labelClass}>Eyebrow</label>
                <input
                  type="text"
                  value={locContent.eyebrow || ''}
                  onChange={(e) => updateLocaleField('eyebrow', e.target.value)}
                  className={inputClass}
                />
              </div>
              <div>
                <label className={labelClass}>Judul Bagian FAQ</label>
                <input
                  type="text"
                  value={locContent.title || ''}
                  onChange={(e) => updateLocaleField('title', e.target.value)}
                  className={inputClass}
                />
              </div>
            </div>

            <div className="flex items-center justify-between pt-2">
              <p className="text-xs font-bold uppercase tracking-wider text-slate-500">
                Daftar Pertanyaan (FAQ)
              </p>
              <button
                type="button"
                onClick={() => {
                  const items = [...(locContent.items || [])];
                  items.push({
                    q: '',
                    a: '',
                    enabled: true,
                    order: items.length + 1,
                  });
                  updateLocaleField('items', items);
                }}
                className="inline-flex items-center gap-1 rounded-lg bg-[#0D9488] px-3 py-1.5 text-xs font-semibold text-white hover:bg-[#0F766E]"
              >
                <Plus className="h-3.5 w-3.5" />
                Tambah FAQ
              </button>
            </div>

            {(locContent.items || []).map((item: any, idx: number) => {
              const updateFaq = (field: string, val: any) => {
                const next = [...(locContent.items || [])];
                next[idx] = { ...next[idx], [field]: val };
                updateLocaleField('items', next);
              };
              const removeFaq = () => {
                const next = (locContent.items || []).filter((_: any, i: number) => i !== idx);
                updateLocaleField('items', next);
              };
              return (
                <div
                  key={idx}
                  className="rounded-xl border border-slate-200 bg-slate-50/70 p-4 space-y-3"
                >
                  <div className="flex items-center justify-between gap-3">
                    <div className="flex items-center gap-4">
                      <label className="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-700 cursor-pointer">
                        <input
                          type="checkbox"
                          checked={item.enabled !== false}
                          onChange={(e) => updateFaq('enabled', e.target.checked)}
                          className="rounded border-slate-300 text-[#0D9488]"
                        />
                        Aktif
                      </label>
                      <div className="inline-flex items-center gap-1.5 text-xs">
                        <span className="text-slate-500">Urutan:</span>
                        <input
                          type="number"
                          min={1}
                          max={50}
                          value={item.order ?? idx + 1}
                          onChange={(e) =>
                            updateFaq('order', parseInt(e.target.value, 10) || idx + 1)
                          }
                          className="w-16 rounded border border-slate-300 bg-white px-2 py-1 text-xs"
                        />
                      </div>
                    </div>
                    <button
                      type="button"
                      onClick={removeFaq}
                      className="inline-flex items-center gap-1 text-xs font-semibold text-rose-600 hover:underline"
                    >
                      <Trash2 className="h-3.5 w-3.5" />
                      Hapus
                    </button>
                  </div>

                  <div>
                    <label className={labelClass}>Pertanyaan</label>
                    <input
                      type="text"
                      value={item.q || ''}
                      onChange={(e) => updateFaq('q', e.target.value)}
                      className={inputClass}
                    />
                  </div>
                  <div>
                    <label className={labelClass}>Jawaban</label>
                    <textarea
                      rows={3}
                      value={item.a || ''}
                      onChange={(e) => updateFaq('a', e.target.value)}
                      className={inputClass}
                    />
                  </div>
                </div>
              );
            })}
          </div>
        )}

        {section.section_key === 'cta' && (
          <div className="space-y-4">
            <div>
              <label className={labelClass}>Judul CTA Penutup</label>
              <input
                type="text"
                value={locContent.closingTitle || ''}
                onChange={(e) => updateLocaleField('closingTitle', e.target.value)}
                className={inputClass}
              />
            </div>
            <div>
              <label className={labelClass}>Subjudul CTA Penutup</label>
              <textarea
                rows={2}
                value={locContent.closingSubtitle || ''}
                onChange={(e) => updateLocaleField('closingSubtitle', e.target.value)}
                className={inputClass}
              />
            </div>
            <div>
              <label className={labelClass}>Teks Tombol CTA</label>
              <input
                type="text"
                value={locContent.closingCta || ''}
                onChange={(e) => updateLocaleField('closingCta', e.target.value)}
                className={inputClass}
              />
            </div>
          </div>
        )}

        {section.section_key === 'footer' && (
          <div className="space-y-4">
            <div>
              <label className={labelClass}>Deskripsi Singkat Brand</label>
              <textarea
                rows={2}
                value={locContent.tagline || ''}
                onChange={(e) => updateLocaleField('tagline', e.target.value)}
                className={inputClass}
              />
            </div>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <label className={labelClass}>Heading Tautan Ekosistem</label>
                <input
                  type="text"
                  value={locContent.ecosystemHeading || ''}
                  onChange={(e) => updateLocaleField('ecosystemHeading', e.target.value)}
                  className={inputClass}
                />
              </div>
              <div>
                <label className={labelClass}>Informasi Kontak / Domain</label>
                <input
                  type="text"
                  value={locContent.contactInfo || ''}
                  onChange={(e) => updateLocaleField('contactInfo', e.target.value)}
                  className={inputClass}
                />
              </div>
              {[
                ['landing', 'Label Link Beranda'],
                ['app', 'Label Link Aplikasi Kasir'],
                ['storefront', 'Label Link Toko Online'],
                ['console', 'Label Link Platform Console'],
              ].map(([key, label]) => (
                <div key={key}>
                  <label className={labelClass}>{label}</label>
                  <input
                    type="text"
                    value={locContent.links?.[key] || ''}
                    onChange={(e) =>
                      updateLocaleField('links', {
                        ...(locContent.links || {}),
                        [key]: e.target.value,
                      })
                    }
                    className={inputClass}
                  />
                </div>
              ))}
              <div className="sm:col-span-2">
                <label className={labelClass}>Teks Copyright</label>
                <input
                  type="text"
                  value={locContent.copyright || ''}
                  onChange={(e) => updateLocaleField('copyright', e.target.value)}
                  className={inputClass}
                />
              </div>
            </div>
          </div>
        )}
      </div>
    </div>
  );
};
