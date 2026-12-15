import React, { useCallback, useEffect, useMemo, useState } from 'react';
import {
  ArrowDown,
  ArrowUp,
  CheckCircle2,
  Clock,
  ExternalLink,
  Eye,
  Globe,
  History,
  Image as ImageIcon,
  Layers,
  Monitor,
  RefreshCw,
  RotateCcw,
  Save,
  Send,
  Smartphone,
  Tablet,
  Trash2,
  Upload,
  X,
} from 'lucide-react';
import { apiClient } from '../../services/api/apiClient';
import { useToast } from '../../components/ui';
import LandingApp from '../../landing/App';
import {
  LandingPayload,
  LandingSection,
  LandingSeoLocale,
  PricingContext,
} from '../../landing/content/landingCms';
import { LandingSectionEditor, MediaAsset } from './LandingSectionEditor';
import { getLandingUrls } from '../../landing/utils/ecosystemLinks';

interface VersionItem {
  id: number;
  version_number: number;
  status: 'draft' | 'published' | 'archived';
  label?: string | null;
  published_at?: string | null;
  created_at?: string | null;
  updated_at?: string | null;
}

interface AdminSummary {
  has_published: boolean;
  published_version_id: number | null;
  published_version_number: number | null;
  published_at: string | null;
  draft_version_id: number | null;
  draft_version_number: number | null;
  draft_status: string;
  draft_updated_at: string | null;
}

const SECTION_SHORT_NAMES: Record<string, string> = {
  navbar: 'Navbar',
  hero: 'Hero',
  pos_simulator: 'POS Simulator',
  capabilities: 'Capabilities',
  experience_modes: 'Experience Modes',
  pricing: 'Pricing',
  testimonials: 'Testimonials',
  faq: 'FAQ',
  cta: 'Closing CTA',
  footer: 'Footer',
};

function formatDateTime(iso?: string | null): string {
  if (!iso) return '—';
  try {
    return new Date(iso).toLocaleString('id-ID', {
      day: '2-digit',
      month: 'short',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    });
  } catch {
    return iso;
  }
}

export const PlatformLandingPageScreen: React.FC = () => {
  const toast = useToast();

  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [publishing, setPublishing] = useState(false);
  const [activeWorkspaceTab, setActiveWorkspaceTab] = useState<
    'sections' | 'seo' | 'media' | 'versions'
  >('sections');

  const [summary, setSummary] = useState<AdminSummary | null>(null);
  const [sections, setSections] = useState<LandingSection[]>([]);
  const [selectedSectionKey, setSelectedSectionKey] = useState<string>('hero');
  const [editorLocale, setEditorLocale] = useState<'id' | 'en'>('id');

  const [seo, setSeo] = useState<Record<'id' | 'en', LandingSeoLocale>>({
    id: {
      locale: 'id',
      page_title: '',
      meta_description: '',
      meta_keywords: '',
      og_title: '',
      og_description: '',
      og_image: null,
    },
    en: {
      locale: 'en',
      page_title: '',
      meta_description: '',
      meta_keywords: '',
      og_title: '',
      og_description: '',
      og_image: null,
    },
  });

  const [versions, setVersions] = useState<VersionItem[]>([]);
  const [mediaList, setMediaList] = useState<MediaAsset[]>([]);
  const [pricingContext, setPricingContext] = useState<PricingContext | undefined>(undefined);
  const [draftLabel, setDraftLabel] = useState('');
  const [hasUnsavedChanges, setHasUnsavedChanges] = useState(false);

  const [previewOpen, setPreviewOpen] = useState(false);
  const [previewDevice, setPreviewDevice] = useState<'desktop' | 'tablet' | 'mobile'>('desktop');
  const [openingExternalPreview, setOpeningExternalPreview] = useState(false);

  const applyServerState = useCallback((data: any) => {
    if (!data) return;
    setSummary(data.summary ?? null);
    const loadedSections: LandingSection[] = Array.isArray(data.draft?.sections)
      ? [...data.draft.sections].sort((a, b) => a.order - b.order)
      : [];
    setSections(loadedSections);
    setDraftLabel(data.draft?.label || '');
    if (data.seo) {
      setSeo(data.seo);
    }
    setVersions(Array.isArray(data.versions) ? data.versions : []);
    setMediaList(Array.isArray(data.media) ? data.media : []);
    setPricingContext(data.pricing_context);
    setHasUnsavedChanges(false);
  }, []);

  const loadState = useCallback(async () => {
    setLoading(true);
    try {
      const res: any = await apiClient.get('/platform/landing-page');
      const data = res?.data?.summary ? res.data : res?.data?.data;
      applyServerState(data);
    } catch (err: any) {
      toast.error(err?.message || 'Gagal memuat konfigurasi landing page.');
    } finally {
      setLoading(false);
    }
  }, [applyServerState, toast]);

  useEffect(() => {
    loadState();
  }, [loadState]);

  const selectedSection = useMemo(
    () => sections.find((s) => s.section_key === selectedSectionKey) ?? sections[0] ?? null,
    [sections, selectedSectionKey]
  );

  const handleToggleSection = (key: string) => {
    setSections((prev) =>
      prev.map((s) => (s.section_key === key ? { ...s, enabled: !s.enabled } : s))
    );
    setHasUnsavedChanges(true);
  };

  const handleMoveSection = (index: number, direction: -1 | 1) => {
    const targetIdx = index + direction;
    if (targetIdx < 0 || targetIdx >= sections.length) return;
    const next = [...sections];
    const [moved] = next.splice(index, 1);
    next.splice(targetIdx, 0, moved);
    const reordered = next.map((s, idx) => ({ ...s, order: idx + 1 }));
    setSections(reordered);
    setHasUnsavedChanges(true);
  };

  const handleUpdateSection = (updated: LandingSection) => {
    setSections((prev) =>
      prev.map((s) => (s.section_key === updated.section_key ? updated : s))
    );
    setHasUnsavedChanges(true);
  };

  const handleSaveDraft = async (): Promise<boolean> => {
    setSaving(true);
    try {
      const res: any = await apiClient.put('/platform/landing-page/draft', {
        label: draftLabel.trim() || null,
        sections,
        seo,
      });
      const data = res?.data?.summary ? res.data : res?.data?.data;
      applyServerState(data);
      toast.success('Draft landing page berhasil disimpan.');
      return true;
    } catch (err: any) {
      toast.error(err?.message || 'Gagal menyimpan draft.');
      return false;
    } finally {
      setSaving(false);
    }
  };

  const handlePublish = async () => {
    if (hasUnsavedChanges) {
      const savedOk = await handleSaveDraft();
      if (!savedOk) return;
    }
    setPublishing(true);
    try {
      const res: any = await apiClient.post('/platform/landing-page/publish', {
        version_id: summary?.draft_version_id,
        label: draftLabel.trim() || null,
      });
      const data = res?.data?.summary ? res.data : res?.data?.data;
      applyServerState(data);
      toast.success('Landing page berhasil dipublikasikan ke halaman publik.');
    } catch (err: any) {
      toast.error(err?.message || 'Gagal mempublikasikan landing page.');
    } finally {
      setPublishing(false);
    }
  };

  const handleRollback = async (version: VersionItem) => {
    if (
      !window.confirm(
        `Kembalikan landing page publik ke versi v${version.version_number}?`
      )
    ) {
      return;
    }
    try {
      const res: any = await apiClient.post(
        `/platform/landing-page/rollback/${version.id}`,
        {}
      );
      const data = res?.data?.summary ? res.data : res?.data?.data;
      applyServerState(data);
      toast.success(`Landing page dikembalikan ke versi v${version.version_number}.`);
    } catch (err: any) {
      toast.error(err?.message || 'Gagal melakukan rollback.');
    }
  };

  const handleUploadMedia = async (file: File): Promise<MediaAsset | null> => {
    const formData = new FormData();
    formData.append('image', file);
    try {
      const res: any = await apiClient.post('/platform/landing-page/media', formData, {
        headers: { 'Content-Type': 'multipart/form-data' },
      });
      const uploaded: MediaAsset = res?.data?.url ? res.data : res?.data?.data;
      if (uploaded) {
        setMediaList((prev) => [uploaded, ...prev]);
        toast.success(`Gambar "${uploaded.original_name}" berhasil diunggah.`);
        return uploaded;
      }
      return null;
    } catch (err: any) {
      toast.error(err?.message || 'Gagal mengunggah gambar (maks 3MB, JPG/PNG/WEBP).');
      return null;
    }
  };

  const handleDeleteMedia = async (media: MediaAsset) => {
    if (media.in_published_use) {
      toast.warning('Gambar sedang digunakan pada versi publikasi aktif.');
      return;
    }
    if (!window.confirm(`Hapus gambar "${media.original_name}"?`)) return;
    try {
      await apiClient.delete(`/platform/landing-page/media/${media.id}`);
      setMediaList((prev) => prev.filter((m) => m.id !== media.id));
      toast.success('Gambar berhasil dihapus.');
    } catch (err: any) {
      toast.error(err?.message || 'Gagal menghapus gambar.');
    }
  };

  const handleOpenExternalPreview = async () => {
    if (hasUnsavedChanges) {
      const ok = await handleSaveDraft();
      if (!ok) return;
    }
    setOpeningExternalPreview(true);
    try {
      const res: any = await apiClient.post('/platform/landing-page/preview-token', {});
      const token = res?.data?.token ?? res?.data?.data?.token;
      if (token) {
        const landingBase = getLandingUrls().landing.replace(/\/$/, '') || window.location.origin;
        window.open(`${landingBase}/?preview_token=${encodeURIComponent(token)}`, '_blank', 'noopener');
      }
    } catch (err: any) {
      toast.error(err?.message || 'Gagal membuat tautan preview.');
    } finally {
      setOpeningExternalPreview(false);
    }
  };

  const previewPayload: LandingPayload = useMemo(
    () => ({
      source: 'preview',
      version: {
        id: summary?.draft_version_id ?? null,
        version_number: summary?.draft_version_number ?? 1,
        status: 'draft',
        label: draftLabel || 'Draft Preview',
      },
      sections,
      seo,
      pricing_context: pricingContext,
    }),
    [summary, draftLabel, sections, seo, pricingContext]
  );

  if (loading) {
    return (
      <div className="flex min-h-[360px] items-center justify-center rounded-xl border border-slate-200 bg-white">
        <div className="flex items-center gap-2.5 text-sm font-medium text-slate-600">
          <RefreshCw className="h-4 w-4 animate-spin text-[#0D9488]" />
          <span>Memuat pengelola landing page...</span>
        </div>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      {/* Page Header & Actions */}
      <div className="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white p-5 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <div className="flex items-center gap-2">
            <Globe className="h-5 w-5 text-[#0D9488]" />
            <h1 className="text-xl font-extrabold tracking-tight text-slate-900">
              Website Management — Landing Page
            </h1>
            {hasUnsavedChanges && (
              <span className="rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-bold text-amber-800">
                Perubahan Belum Disimpan
              </span>
            )}
          </div>
          <p className="mt-1 text-xs text-slate-500">
            Kelola section, teks bilingual (ID/EN), media gambar, SEO, preview responsif, dan publikasi landing page SalamPOS.
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <button
            type="button"
            onClick={handleSaveDraft}
            disabled={saving}
            className="min-h-[44px] inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs font-bold text-slate-800 hover:bg-slate-50 disabled:opacity-50 cursor-pointer flex-1 sm:flex-none"
          >
            <Save className="h-3.5 w-3.5" />
            <span>{saving ? 'Menyimpan...' : 'Simpan Draft'}</span>
          </button>

          <button
            type="button"
            onClick={() => setPreviewOpen(true)}
            className="min-h-[44px] inline-flex items-center justify-center gap-1.5 rounded-xl border border-[#0D9488] bg-[#F0FDFA] px-3.5 py-2 text-xs font-bold text-[#0F766E] hover:bg-[#CCFBF1] cursor-pointer flex-1 sm:flex-none"
          >
            <Eye className="h-3.5 w-3.5" />
            <span>Preview Draft</span>
          </button>

          <button
            type="button"
            onClick={handlePublish}
            disabled={publishing}
            className="min-h-[44px] inline-flex items-center justify-center gap-1.5 rounded-xl bg-[#0D9488] px-4 py-2 text-xs font-bold text-white hover:bg-[#0F766E] disabled:opacity-50 cursor-pointer w-full sm:w-auto"
          >
            <Send className="h-3.5 w-3.5" />
            <span>{publishing ? 'Mempublikasikan...' : 'Publikasikan'}</span>
          </button>
        </div>
      </div>

      {/* A. Dashboard Ringkas */}
      <div className="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
        <div className="rounded-xl border border-slate-200 bg-white p-3.5 sm:p-4">
          <p className="text-[11px] font-bold uppercase tracking-wider text-slate-500">
            Status Publikasi
          </p>
          <div className="mt-2 flex items-center gap-2">
            <CheckCircle2 className="h-4 w-4 text-emerald-600" />
            <span className="text-sm font-bold text-slate-900">
              {summary?.has_published ? 'Aktif Dipublikasikan' : 'Menggunakan Default'}
            </span>
          </div>
        </div>

        <div className="rounded-xl border border-slate-200 bg-white p-4">
          <p className="text-[11px] font-bold uppercase tracking-wider text-slate-500">
            Versi Publik Aktif
          </p>
          <p className="mt-2 font-mono text-lg font-extrabold text-[#0D9488] tabular-nums">
            {summary?.published_version_number ? `v${summary.published_version_number}` : 'v1'}
          </p>
        </div>

        <div className="rounded-xl border border-slate-200 bg-white p-4">
          <p className="text-[11px] font-bold uppercase tracking-wider text-slate-500">
            Draft Terakhir
          </p>
          <p className="mt-2 font-mono text-sm font-bold text-slate-900 tabular-nums">
            v{summary?.draft_version_number ?? 1}{' '}
            <span className="ml-1 font-sans text-xs font-normal text-slate-500">
              ({summary?.draft_status || 'draft'})
            </span>
          </p>
        </div>

        <div className="rounded-xl border border-slate-200 bg-white p-4">
          <p className="text-[11px] font-bold uppercase tracking-wider text-slate-500">
            Publikasi Terakhir
          </p>
          <div className="mt-2 flex items-center gap-1.5 text-xs font-semibold text-slate-700">
            <Clock className="h-3.5 w-3.5 text-slate-400" />
            <span>{formatDateTime(summary?.published_at)}</span>
          </div>
        </div>
      </div>

      {/* Workspace Navigation Tabs */}
      <div className="flex flex-col sm:flex-row sm:flex-wrap sm:items-center justify-between gap-3 border-b border-slate-200">
        <div className="flex overflow-x-auto gap-1 pb-0.5">
          {[
            { id: 'sections' as const, label: 'Section & Konten', icon: Layers },
            { id: 'seo' as const, label: 'Pengaturan SEO', icon: Globe },
            { id: 'media' as const, label: 'Media Gambar', icon: ImageIcon },
            { id: 'versions' as const, label: 'Riwayat & Rollback', icon: History },
          ].map((tab) => {
            const Icon = tab.icon;
            const active = activeWorkspaceTab === tab.id;
            return (
              <button
                key={tab.id}
                type="button"
                onClick={() => setActiveWorkspaceTab(tab.id)}
                className={`min-h-[44px] inline-flex items-center gap-2 border-b-2 px-3.5 sm:px-4 py-2.5 text-xs font-bold transition-colors whitespace-nowrap shrink-0 cursor-pointer ${
                  active
                    ? 'border-[#0D9488] text-[#0D9488]'
                    : 'border-transparent text-slate-600 hover:text-slate-900'
                }`}
              >
                <Icon className="h-4 w-4 shrink-0" />
                <span>{tab.label}</span>
              </button>
            );
          })}
        </div>

        <div className="pb-2 w-full sm:w-auto">
          <input
            type="text"
            value={draftLabel}
            onChange={(e) => {
              setDraftLabel(e.target.value);
              setHasUnsavedChanges(true);
            }}
            placeholder="Label versi / catatan rilis..."
            className="w-full sm:w-60 min-h-[44px] rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-800 focus:border-[#0D9488] focus:outline-none"
          />
        </div>
      </div>

      {/* TAB 1: SECTION MANAGEMENT + CONTENT EDITOR */}
      {activeWorkspaceTab === 'sections' && (
        <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
          {/* B. Section List */}
          <div className="lg:col-span-4 space-y-2.5">
            <div className="rounded-xl border border-slate-200 bg-white p-4">
              <p className="text-xs font-bold uppercase tracking-wider text-slate-500">
                Daftar Section ({sections.length})
              </p>
              <p className="mt-0.5 text-[11px] text-slate-500">
                Aktifkan, atur urutan, atau pilih section untuk diedit.
              </p>

              <div className="mt-3 space-y-2">
                {sections.map((sec, idx) => {
                  const isSelected = sec.section_key === selectedSection?.section_key;
                  const isPinned = sec.section_key === 'navbar' || sec.section_key === 'footer';
                  return (
                    <div
                      key={sec.section_key}
                      className={`flex items-center justify-between gap-2 rounded-lg border p-2.5 transition-colors ${
                        isSelected
                          ? 'border-[#0D9488] bg-[#F0FDFA]/70'
                          : 'border-slate-200 bg-white hover:bg-slate-50'
                      }`}
                    >
                      <button
                        type="button"
                        onClick={() => setSelectedSectionKey(sec.section_key)}
                        className="flex flex-1 items-center gap-2.5 text-left min-w-0"
                      >
                        <span className="font-mono text-[11px] font-bold text-slate-400 tabular-nums w-5">
                          {idx + 1}.
                        </span>
                        <div className="min-w-0">
                          <p className="truncate text-xs font-bold text-slate-900">
                            {SECTION_SHORT_NAMES[sec.section_key] || sec.section_key}
                          </p>
                          <p className="text-[10px] text-slate-500">
                            {sec.enabled ? 'Aktif' : 'Nonaktif'}
                          </p>
                        </div>
                      </button>

                      <div className="flex items-center gap-1 shrink-0">
                        {!isPinned && (
                          <>
                            <button
                              type="button"
                              title="Naikkan urutan"
                              disabled={idx === 0}
                              onClick={() => handleMoveSection(idx, -1)}
                              className="rounded p-1 text-slate-500 hover:bg-slate-100 disabled:opacity-30"
                            >
                              <ArrowUp className="h-3.5 w-3.5" />
                            </button>
                            <button
                              type="button"
                              title="Turunkan urutan"
                              disabled={idx === sections.length - 1}
                              onClick={() => handleMoveSection(idx, 1)}
                              className="rounded p-1 text-slate-500 hover:bg-slate-100 disabled:opacity-30"
                            >
                              <ArrowDown className="h-3.5 w-3.5" />
                            </button>
                          </>
                        )}

                        <button
                          type="button"
                          onClick={() => handleToggleSection(sec.section_key)}
                          className={`ml-1 rounded-full px-2 py-0.5 text-[10px] font-bold transition-colors ${
                            sec.enabled
                              ? 'bg-emerald-100 text-emerald-800 hover:bg-emerald-200'
                              : 'bg-slate-200 text-slate-600 hover:bg-slate-300'
                          }`}
                        >
                          {sec.enabled ? 'ON' : 'OFF'}
                        </button>
                      </div>
                    </div>
                  );
                })}
              </div>
            </div>
          </div>

          {/* C. Structured Content Editor */}
          <div className="lg:col-span-8">
            {selectedSection && (
              <LandingSectionEditor
                section={selectedSection}
                locale={editorLocale}
                onLocaleChange={setEditorLocale}
                onChange={handleUpdateSection}
                officialPlans={pricingContext?.plans || []}
                mediaList={mediaList}
                onUploadMedia={handleUploadMedia}
              />
            )}
          </div>
        </div>
      )}

      {/* TAB 2: SEO SETTINGS */}
      {activeWorkspaceTab === 'seo' && (
        <div className="rounded-xl border border-slate-200 bg-white">
          <div className="flex flex-wrap items-center justify-between gap-4 border-b border-slate-200 px-5 py-4">
            <div>
              <h3 className="text-base font-bold text-slate-900">Pengaturan SEO &amp; Open Graph</h3>
              <p className="text-xs text-slate-500">
                Diterapkan langsung ke tag HTML &lt;title&gt;, meta description, keywords, dan Open Graph.
              </p>
            </div>
            <div className="inline-flex rounded-lg border border-slate-200 bg-slate-50 p-1">
              {(['id', 'en'] as const).map((l) => (
                <button
                  key={l}
                  type="button"
                  onClick={() => setEditorLocale(l)}
                  className={`rounded-md px-3 py-1.5 text-xs font-bold ${
                    editorLocale === l
                      ? 'bg-[#0D9488] text-white'
                      : 'text-slate-600 hover:text-slate-900'
                  }`}
                >
                  {l === 'id' ? 'Indonesia (ID)' : 'English (EN)'}
                </button>
              ))}
            </div>
          </div>

          <div className="p-5 space-y-4">
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">
                Page Title ({editorLocale.toUpperCase()})
              </label>
              <input
                type="text"
                value={seo[editorLocale]?.page_title || ''}
                onChange={(e) => {
                  setSeo((prev) => ({
                    ...prev,
                    [editorLocale]: { ...prev[editorLocale], page_title: e.target.value },
                  }));
                  setHasUnsavedChanges(true);
                }}
                className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
              />
            </div>

            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">
                Meta Description ({editorLocale.toUpperCase()})
              </label>
              <textarea
                rows={3}
                value={seo[editorLocale]?.meta_description || ''}
                onChange={(e) => {
                  setSeo((prev) => ({
                    ...prev,
                    [editorLocale]: { ...prev[editorLocale], meta_description: e.target.value },
                  }));
                  setHasUnsavedChanges(true);
                }}
                className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
              />
            </div>

            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">
                Meta Keywords ({editorLocale.toUpperCase()})
              </label>
              <input
                type="text"
                value={seo[editorLocale]?.meta_keywords || ''}
                onChange={(e) => {
                  setSeo((prev) => ({
                    ...prev,
                    [editorLocale]: { ...prev[editorLocale], meta_keywords: e.target.value },
                  }));
                  setHasUnsavedChanges(true);
                }}
                className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
              />
            </div>

            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">
                  Open Graph Title ({editorLocale.toUpperCase()})
                </label>
                <input
                  type="text"
                  value={seo[editorLocale]?.og_title || ''}
                  onChange={(e) => {
                    setSeo((prev) => ({
                      ...prev,
                      [editorLocale]: { ...prev[editorLocale], og_title: e.target.value },
                    }));
                    setHasUnsavedChanges(true);
                  }}
                  className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                />
              </div>

              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">
                  Open Graph Image
                </label>
                <div className="flex items-center gap-2">
                  <select
                    value={seo[editorLocale]?.og_image || ''}
                    onChange={(e) => {
                      setSeo((prev) => ({
                        ...prev,
                        [editorLocale]: {
                          ...prev[editorLocale],
                          og_image: e.target.value || null,
                        },
                      }));
                      setHasUnsavedChanges(true);
                    }}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                  >
                    <option value="">-- Tidak ada OG Image --</option>
                    {mediaList.map((m) => (
                      <option key={m.id} value={m.url}>
                        {m.original_name}
                      </option>
                    ))}
                  </select>
                </div>
              </div>
            </div>

            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">
                Open Graph Description ({editorLocale.toUpperCase()})
              </label>
              <textarea
                rows={2}
                value={seo[editorLocale]?.og_description || ''}
                onChange={(e) => {
                  setSeo((prev) => ({
                    ...prev,
                    [editorLocale]: { ...prev[editorLocale], og_description: e.target.value },
                  }));
                  setHasUnsavedChanges(true);
                }}
                className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
          </div>
        </div>
      )}

      {/* TAB 3: MEDIA MANAGER */}
      {activeWorkspaceTab === 'media' && (
        <div className="rounded-xl border border-slate-200 bg-white p-5 space-y-5">
          <div className="flex flex-wrap items-center justify-between gap-4">
            <div>
              <h3 className="text-base font-bold text-slate-900">Media Gambar Landing Page</h3>
              <p className="text-xs text-slate-500">
                Format yang didukung: JPG, PNG, WEBP (maksimal 3 MB). Gambar yang sedang dipakai versi publik aktif tidak dapat dihapus.
              </p>
            </div>
            <label className="inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-[#0D9488] px-4 py-2 text-xs font-bold text-white hover:bg-[#0F766E]">
              <Upload className="h-4 w-4" />
              <span>Unggah Gambar Baru</span>
              <input
                type="file"
                accept="image/jpeg,image/png,image/webp"
                className="hidden"
                onChange={(e) => {
                  const file = e.target.files?.[0];
                  e.target.value = '';
                  if (file) handleUploadMedia(file);
                }}
              />
            </label>
          </div>

          {mediaList.length === 0 ? (
            <div className="rounded-xl border border-dashed border-slate-300 py-12 text-center text-sm text-slate-500">
              Belum ada gambar diunggah. Unggah gambar untuk Hero, Pilar Keunggulan, atau Open Graph.
            </div>
          ) : (
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4">
              {mediaList.map((m) => (
                <div
                  key={m.id}
                  className="overflow-hidden rounded-xl border border-slate-200 bg-slate-50"
                >
                  <div className="aspect-[16/10] bg-slate-200">
                    <img
                      src={m.url}
                      alt={m.original_name}
                      className="h-full w-full object-cover"
                    />
                  </div>
                  <div className="p-3 space-y-2">
                    <p className="truncate text-xs font-bold text-slate-900" title={m.original_name}>
                      {m.original_name}
                    </p>
                    <div className="flex items-center justify-between text-[11px] text-slate-500">
                      <span>{Math.round(m.size_bytes / 1024)} KB</span>
                      {m.in_published_use ? (
                        <span className="rounded bg-emerald-100 px-1.5 py-0.5 text-[10px] font-bold text-emerald-800">
                          Dipakai Publik
                        </span>
                      ) : (
                        <button
                          type="button"
                          onClick={() => handleDeleteMedia(m)}
                          className="inline-flex items-center gap-1 font-semibold text-rose-600 hover:underline"
                        >
                          <Trash2 className="h-3 w-3" />
                          Hapus
                        </button>
                      )}
                    </div>
                  </div>
                </div>
              ))}
            </div>
          )}
        </div>
      )}

      {/* TAB 4: VERSION HISTORY & ROLLBACK */}
      {activeWorkspaceTab === 'versions' && (
        <div className="rounded-xl border border-slate-200 bg-white overflow-hidden">
          <div className="border-b border-slate-200 px-5 py-4">
            <h3 className="text-base font-bold text-slate-900">Riwayat Versi &amp; Rollback</h3>
            <p className="text-xs text-slate-500">
              Setiap publikasi tersimpan sebagai versi terpisah. Anda dapat memulihkan versi sebelumnya kapan saja.
            </p>
          </div>
          {/* Mobile Compact Version Cards */}
          <div className="md:hidden divide-y divide-slate-200">
            {versions.map((v) => (
              <div key={v.id} className="p-3.5 space-y-2 text-xs">
                <div className="flex items-center justify-between gap-2">
                  <span className="font-mono font-bold text-slate-900 tabular-nums">v{v.version_number}</span>
                  <span
                    className={`rounded-full px-2.5 py-0.5 text-[11px] font-bold ${
                      v.status === 'published'
                        ? 'bg-emerald-100 text-emerald-800'
                        : v.status === 'draft'
                          ? 'bg-amber-100 text-amber-800'
                          : 'bg-slate-100 text-slate-600'
                    }`}
                  >
                    {v.status}
                  </span>
                </div>
                <div className="text-slate-700 font-medium">{v.label || 'Tanpa label'}</div>
                <div className="flex items-center justify-between gap-2">
                  <span className="text-[11px] text-slate-500">{formatDateTime(v.published_at || v.updated_at)}</span>
                  {v.status !== 'published' && v.status !== 'draft' && (
                    <button
                      type="button"
                      onClick={() => handleRollback(v)}
                      className="min-h-[44px] inline-flex items-center gap-1 rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs font-bold text-slate-700 hover:border-[#0D9488] hover:text-[#0D9488] cursor-pointer"
                    >
                      <RotateCcw className="h-3.5 w-3.5" />
                      <span>Rollback</span>
                    </button>
                  )}
                </div>
              </div>
            ))}
          </div>

          <div className="hidden md:block overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead className="bg-slate-50 text-[11px] font-bold uppercase text-slate-500">
                <tr>
                  <th className="px-5 py-3">Versi</th>
                  <th className="px-5 py-3">Status</th>
                  <th className="px-5 py-3">Label</th>
                  <th className="px-5 py-3">Waktu Publikasi</th>
                  <th className="px-5 py-3 text-right">Aksi</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-200">
                {versions.map((v) => (
                  <tr key={v.id} className="hover:bg-slate-50/70">
                    <td className="px-5 py-3 font-mono font-bold text-slate-900 tabular-nums">
                      v{v.version_number}
                    </td>
                    <td className="px-5 py-3">
                      <span
                        className={`rounded-full px-2.5 py-0.5 text-[11px] font-bold ${
                          v.status === 'published'
                            ? 'bg-emerald-100 text-emerald-800'
                            : v.status === 'draft'
                              ? 'bg-amber-100 text-amber-800'
                              : 'bg-slate-100 text-slate-600'
                        }`}
                      >
                        {v.status}
                      </span>
                    </td>
                    <td className="px-5 py-3 text-slate-700">{v.label || '—'}</td>
                    <td className="px-5 py-3 text-slate-500">{formatDateTime(v.published_at || v.updated_at)}</td>
                    <td className="px-5 py-3 text-right">
                      {v.status !== 'published' && v.status !== 'draft' && (
                        <button
                          type="button"
                          onClick={() => handleRollback(v)}
                          className="inline-flex items-center gap-1 rounded-lg border border-slate-300 bg-white px-3 py-1 text-xs font-bold text-slate-700 hover:border-[#0D9488] hover:text-[#0D9488]"
                        >
                          <RotateCcw className="h-3 w-3" />
                          Rollback
                        </button>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* RESPONSIVE PREVIEW MODAL */}
      {previewOpen && (
        <div className="fixed inset-0 z-50 flex flex-col bg-slate-900/80 backdrop-blur-sm">
          <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-700 bg-slate-900 px-4 py-3 text-white">
            <div className="flex items-center gap-3">
              <span className="text-sm font-bold">Preview Draft Landing Page</span>
              <div className="inline-flex rounded-lg border border-slate-700 bg-slate-800 p-1">
                {[
                  { id: 'desktop' as const, label: 'Desktop', icon: Monitor },
                  { id: 'tablet' as const, label: 'Tablet', icon: Tablet },
                  { id: 'mobile' as const, label: 'Mobile', icon: Smartphone },
                ].map((dev) => {
                  const Icon = dev.icon;
                  return (
                    <button
                      key={dev.id}
                      type="button"
                      onClick={() => setPreviewDevice(dev.id)}
                      className={`min-h-[44px] inline-flex items-center gap-1.5 rounded-md px-2.5 py-1 text-xs font-semibold cursor-pointer ${
                        previewDevice === dev.id
                          ? 'bg-[#0D9488] text-white'
                          : 'text-slate-300 hover:text-white'
                      }`}
                    >
                      <Icon className="h-3.5 w-3.5" />
                      <span>{dev.label}</span>
                    </button>
                  );
                })}
              </div>
            </div>

            <div className="flex items-center gap-2">
              <button
                type="button"
                onClick={handleOpenExternalPreview}
                disabled={openingExternalPreview}
                className="min-h-[44px] inline-flex items-center gap-1.5 rounded-lg border border-slate-600 bg-slate-800 px-3 py-1.5 text-xs font-semibold text-slate-200 hover:bg-slate-700 cursor-pointer"
              >
                <ExternalLink className="h-3.5 w-3.5" />
                <span>Buka di Tab Baru</span>
              </button>
              <button
                type="button"
                onClick={() => setPreviewOpen(false)}
                aria-label="Tutup preview"
                className="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-lg bg-slate-800 text-slate-300 hover:bg-slate-700 hover:text-white cursor-pointer"
              >
                <X className="h-4 w-4" />
              </button>
            </div>
          </div>

          <div className="flex-1 overflow-auto p-4 sm:p-6 flex justify-center">
            <div
              className={`bg-white shadow-2xl overflow-auto transition-all duration-200 rounded-xl border border-slate-700 ${
                previewDevice === 'desktop'
                  ? 'w-full'
                  : previewDevice === 'tablet'
                    ? 'w-[768px] max-w-full'
                    : 'w-[390px] max-w-full'
              }`}
            >
              <LandingApp overridePayload={previewPayload} previewMode={true} />
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
