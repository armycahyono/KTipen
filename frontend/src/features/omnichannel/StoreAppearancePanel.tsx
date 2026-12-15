import React, { useCallback, useEffect, useMemo, useState } from 'react';
import {
  AlertTriangle,
  CheckCircle2,
  ExternalLink,
  Eye,
  LayoutTemplate,
  Monitor,
  Palette,
  RefreshCw,
  Save,
  Search,
  Smartphone,
  Star,
  Store,
  Tablet,
  X,
} from 'lucide-react';
import {
  omnichannelService,
  type PublicStorefrontBundle,
  type PublicStoreProduct,
} from '../../services/api/omnichannelService';
import { useToast } from '../../components/ui';
import { StoreTemplateRenderer } from './templates/StoreTemplateRenderer';
import type {
  StorefrontCartItem,
  StoreTemplateFieldRule,
} from './templates/types';
import { getStorefrontUrl } from '../../utils/ecosystem';

interface CatalogTemplate {
  template_key: string;
  name: string;
  description: string;
  marketing_description: string;
  version: string;
  catalog_category: string;
  badge_label: string | null;
  is_featured: boolean;
  thumbnail_url: string | null;
  supported_features: string[];
  default_configuration: Record<string, any>;
  customizable_fields: Record<string, StoreTemplateFieldRule>;
  is_active_for_store: boolean;
}

interface CurrentTemplateState {
  template_key: string;
  template_version: string;
  requested_key: string;
  is_fallback: boolean;
  fallback_reason: string | null;
  in_registry: boolean;
  is_catalog_available: boolean;
  name: string;
  description: string;
  customizable_fields: Record<string, StoreTemplateFieldRule>;
  default_configuration: Record<string, any>;
  customization: Record<string, any>;
}

const FIELD_LABELS: Record<string, string> = {
  logo_url: 'URL Logo Toko (Opsional)',
  banner_url: 'URL Banner Toko (Opsional)',
  primary_color: 'Warna Utama (Primary Color)',
  secondary_color: 'Warna Sekunder (Secondary Color)',
  font_preference: 'Gaya Huruf (Tipografi)',
  product_card_style: 'Gaya Kartu Produk',
  header_style: 'Gaya Header',
  footer_style: 'Gaya Footer',
  section_visibility: 'Visibilitas Bagian Halaman',
};

const VISIBILITY_LABELS: Record<string, string> = {
  store_info: 'Informasi Toko (Deskripsi, Alamat & Kontak)',
  categories: 'Filter Kategori Produk',
  search: 'Kolom Pencarian Produk',
  footer: 'Footer Toko Online',
};

export const StoreAppearancePanel: React.FC = () => {
  const toast = useToast();

  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [selectingKey, setSelectingKey] = useState<string | null>(null);

  const [storeSlug, setStoreSlug] = useState('');
  const [current, setCurrent] = useState<CurrentTemplateState | null>(null);
  const [catalog, setCatalog] = useState<CatalogTemplate[]>([]);
  const [draftCustom, setDraftCustom] = useState<Record<string, any>>({});
  const [hasUnsaved, setHasUnsaved] = useState(false);

  // Filters
  const [search, setSearch] = useState('');
  const [categoryFilter, setCategoryFilter] = useState('all');

  // Preview state
  const [previewBundle, setPreviewBundle] = useState<PublicStorefrontBundle | null>(null);
  const [previewLabel, setPreviewLabel] = useState('');
  const [previewDevice, setPreviewDevice] = useState<'desktop' | 'tablet' | 'mobile'>('desktop');
  const [previewCategory, setPreviewCategory] = useState('Semua');
  const [previewSearch, setPreviewSearch] = useState('');
  const [previewCart, setPreviewCart] = useState<StorefrontCartItem[]>([]);
  const [previewCartOpen, setPreviewCartOpen] = useState(false);

  const applyData = useCallback((data: any) => {
    if (!data) return;
    setStoreSlug(data.store?.slug || '');
    setCurrent(data.current || null);
    setCatalog(Array.isArray(data.catalog) ? data.catalog : []);
    setDraftCustom(data.current?.customization ? { ...data.current.customization } : {});
    setHasUnsaved(false);
  }, []);

  const loadTemplates = useCallback(async () => {
    setLoading(true);
    try {
      const data = await omnichannelService.getStoreTemplates();
      applyData(data);
    } catch (err: any) {
      toast.error(err?.message || 'Gagal memuat pengaturan tampilan toko.');
    } finally {
      setLoading(false);
    }
  }, [applyData, toast]);

  useEffect(() => {
    loadTemplates();
  }, [loadTemplates]);

  const categories = useMemo(() => {
    const set = new Set<string>();
    catalog.forEach((c) => {
      if (c.catalog_category) set.add(c.catalog_category);
    });
    return Array.from(set);
  }, [catalog]);

  const filteredCatalog = useMemo(() => {
    const q = search.toLowerCase().trim();
    return catalog.filter((item) => {
      const matchCat = categoryFilter === 'all' || item.catalog_category === categoryFilter;
      const matchQ =
        !q ||
        item.name.toLowerCase().includes(q) ||
        item.template_key.toLowerCase().includes(q) ||
        item.marketing_description.toLowerCase().includes(q);
      return matchCat && matchQ;
    });
  }, [catalog, search, categoryFilter]);

  const handleSelectTemplate = async (tpl: CatalogTemplate) => {
    if (tpl.is_active_for_store) return;
    if (
      !window.confirm(
        `Terapkan template "${tpl.name}" ke toko online Anda? Pengaturan personalisasi akan direset ke default template ini.`
      )
    ) {
      return;
    }

    setSelectingKey(tpl.template_key);
    try {
      const data = await omnichannelService.selectStoreTemplate(tpl.template_key);
      applyData(data);
      toast.success(`Template "${tpl.name}" berhasil diterapkan ke toko online.`);
    } catch (err: any) {
      toast.error(err?.message || 'Gagal menerapkan template.');
    } finally {
      setSelectingKey(null);
    }
  };

  const handleSaveCustomization = async () => {
    setSaving(true);
    try {
      const data = await omnichannelService.updateStoreTemplateCustomization(draftCustom);
      applyData(data);
      toast.success('Personalisasi tampilan toko berhasil disimpan.');
    } catch (err: any) {
      toast.error(err?.message || 'Gagal menyimpan personalisasi.');
    } finally {
      setSaving(false);
    }
  };

  const handleOpenPreview = async (templateKey?: string, useDraftCustomization = false) => {
    try {
      const bundle = await omnichannelService.previewStoreTemplate({
        template_key: templateKey,
        customization: useDraftCustomization ? draftCustom : undefined,
      });
      setPreviewBundle(bundle);
      setPreviewLabel(
        useDraftCustomization
          ? 'Preview Perubahan Personalisasi'
          : `Preview Template: ${bundle.template?.name || templateKey || 'Default'}`
      );
      setPreviewCategory('Semua');
      setPreviewSearch('');
      setPreviewCart([]);
      setPreviewCartOpen(false);
    } catch (err: any) {
      toast.error(err?.message || 'Gagal memuat preview tampilan toko.');
    }
  };

  const updateField = (key: string, val: any) => {
    setDraftCustom((prev) => ({ ...prev, [key]: val }));
    setHasUnsaved(true);
  };

  const filteredPreviewProducts = useMemo(() => {
    if (!previewBundle) return [];
    const q = previewSearch.toLowerCase().trim();
    return previewBundle.products.filter((p) => {
      const matchCat = previewCategory === 'Semua' || p.category === previewCategory;
      const matchQ =
        !q || p.product_name.toLowerCase().includes(q) || p.sku.toLowerCase().includes(q);
      return matchCat && matchQ;
    });
  }, [previewBundle, previewCategory, previewSearch]);

  const previewAddToCart = (product: PublicStoreProduct) => {
    if (product.stock_available <= 0) return;
    setPreviewCart((prev) => {
      const ex = prev.find((i) => i.product.product_variant_id === product.product_variant_id);
      if (ex) {
        return prev.map((i) =>
          i.product.product_variant_id === product.product_variant_id
            ? { ...i, quantity: Math.min(product.stock_available, i.quantity + 1) }
            : i
        );
      }
      return [...prev, { product, quantity: 1 }];
    });
  };

  if (loading) {
    return (
      <div className="flex min-h-[260px] items-center justify-center rounded-2xl border border-slate-200 bg-white">
        <div className="flex items-center gap-2 text-sm text-slate-600">
          <RefreshCw className="h-4 w-4 animate-spin text-[#0D9488]" />
          <span>Memuat katalog &amp; personalisasi tampilan toko...</span>
        </div>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      {/* 1. Active Template Banner */}
      {current && (
        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs space-y-4">
          <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div className="space-y-1">
              <div className="flex flex-wrap items-center gap-2">
                <span className="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-bold text-emerald-800">
                  <CheckCircle2 className="h-3.5 w-3.5" />
                  Template Aktif
                </span>
                <h2 className="text-lg font-extrabold text-slate-900">{current.name}</h2>
                <span className="font-mono text-xs text-slate-500">
                  ({current.template_key} · v{current.template_version})
                </span>
              </div>
              <p className="text-xs text-slate-600">{current.description}</p>
            </div>

            <div className="flex flex-wrap items-center gap-2">
              <button
                type="button"
                onClick={() => handleOpenPreview(current.template_key, true)}
                className="inline-flex items-center gap-1.5 rounded-xl border border-[#0D9488] bg-[#F0FDFA] px-3.5 py-2 text-xs font-bold text-[#0F766E] hover:bg-[#CCFBF1] cursor-pointer"
              >
                <Eye className="h-4 w-4" />
                <span>Preview Tampilan</span>
              </button>
              {storeSlug && (
                <a
                  href={getStorefrontUrl(storeSlug)}
                  target="_blank"
                  rel="noreferrer"
                  className="inline-flex items-center gap-1.5 rounded-xl bg-[#0D9488] px-3.5 py-2 text-xs font-bold text-white hover:bg-[#0F766E]"
                >
                  <ExternalLink className="h-4 w-4" />
                  <span>Buka Storefront</span>
                </a>
              )}
            </div>
          </div>

          {!current.is_catalog_available && current.in_registry && (
            <div className="flex items-start gap-2.5 rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
              <AlertTriangle className="h-4 w-4 shrink-0 text-amber-600 mt-0.5" />
              <span>
                Template ini saat ini dinonaktifkan dari katalog pemilihan baru oleh admin platform, namun toko online Anda tetap berjalan normal dan personalisasi masih dapat disimpan.
              </span>
            </div>
          )}

          {!current.in_registry && (
            <div className="flex items-start gap-2.5 rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs text-rose-900">
              <AlertTriangle className="h-4 w-4 shrink-0 text-rose-600 mt-0.5" />
              <span>
                Template yang sebelumnya dipilih tidak lagi tersedia di sistem dan storefront otomatis memakai fallback <strong>{current.name}</strong>. Silakan pilih template tersedia di bawah ini.
              </span>
            </div>
          )}
        </div>
      )}

      {/* 2. Dynamic Personalization Form (from Developer Registry customizable_fields) */}
      {current && current.in_registry && (
        <div className="rounded-2xl border border-slate-200 bg-white shadow-2xs overflow-hidden">
          <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
            <div className="flex items-center gap-2.5">
              <Palette className="h-5 w-5 text-[#0D9488]" />
              <div>
                <h3 className="text-base font-extrabold text-slate-900">
                  Personalisasi Template Aktif
                </h3>
                <p className="text-xs text-slate-500">
                  Opsi tampilan yang didukung oleh template {current.name}.
                </p>
              </div>
              {hasUnsaved && (
                <span className="rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-bold text-amber-800">
                  Perubahan belum disimpan
                </span>
              )}
            </div>

            <div className="flex flex-wrap items-center gap-2">
              <button
                type="button"
                onClick={() => handleOpenPreview(current.template_key, true)}
                className="inline-flex items-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50 cursor-pointer"
              >
                <Eye className="h-3.5 w-3.5" />
                <span>Preview Perubahan</span>
              </button>
              <button
                type="button"
                onClick={handleSaveCustomization}
                disabled={saving || !hasUnsaved}
                className="inline-flex items-center gap-1.5 rounded-xl bg-[#0D9488] px-4 py-2 text-xs font-bold text-white hover:bg-[#0F766E] disabled:opacity-50 cursor-pointer"
              >
                <Save className="h-3.5 w-3.5" />
                <span>{saving ? 'Menyimpan...' : 'Simpan Konfigurasi'}</span>
              </button>
            </div>
          </div>

          <div className="grid grid-cols-1 gap-5 p-5 md:grid-cols-2">
            {Object.entries(current.customizable_fields || {}).map(([fieldKey, rule]) => {
              const label = FIELD_LABELS[fieldKey] || fieldKey;
              const value = draftCustom[fieldKey];

              if (rule.type === 'hex_color') {
                return (
                  <div key={fieldKey} className="space-y-1.5">
                    <label className="block text-xs font-bold text-slate-700">{label}</label>
                    <div className="flex items-center gap-2.5">
                      <input
                        type="color"
                        value={typeof value === 'string' && value.startsWith('#') ? value : '#0D9488'}
                        onChange={(e) => updateField(fieldKey, e.target.value.toUpperCase())}
                        className="h-10 w-12 cursor-pointer rounded-lg border border-slate-300 bg-white p-1"
                      />
                      <input
                        type="text"
                        value={value || ''}
                        onChange={(e) => updateField(fieldKey, e.target.value)}
                        placeholder="#0D9488"
                        className="flex-1 rounded-xl border border-slate-300 px-3 py-2 font-mono text-xs text-slate-900"
                      />
                    </div>
                  </div>
                );
              }

              if (rule.type === 'enum' && Array.isArray(rule.allowed)) {
                return (
                  <div key={fieldKey} className="space-y-1.5">
                    <label className="block text-xs font-bold text-slate-700">{label}</label>
                    <select
                      value={value || rule.allowed[0]}
                      onChange={(e) => updateField(fieldKey, e.target.value)}
                      className="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-800"
                    >
                      {rule.allowed.map((opt) => (
                        <option key={opt} value={opt}>
                          {opt.toUpperCase()}
                        </option>
                      ))}
                    </select>
                  </div>
                );
              }

              if (rule.type === 'image_url') {
                return (
                  <div key={fieldKey} className="space-y-1.5">
                    <label className="block text-xs font-bold text-slate-700">{label}</label>
                    <input
                      type="text"
                      value={value || ''}
                      onChange={(e) => updateField(fieldKey, e.target.value || null)}
                      placeholder="https://... atau /storage/..."
                      className="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs text-slate-900"
                    />
                  </div>
                );
              }

              if (rule.type === 'boolean_map' && Array.isArray(rule.allowed_keys)) {
                const mapVal = (value && typeof value === 'object' ? value : {}) as Record<string, boolean>;
                return (
                  <div key={fieldKey} className="md:col-span-2 space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4">
                    <p className="text-xs font-bold text-slate-800">{label}</p>
                    <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                      {rule.allowed_keys.map((subKey) => (
                        <label
                          key={subKey}
                          className="flex items-center justify-between gap-3 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-medium text-slate-700 cursor-pointer"
                        >
                          <span>{VISIBILITY_LABELS[subKey] || subKey}</span>
                          <input
                            type="checkbox"
                            checked={mapVal[subKey] !== false}
                            onChange={(e) =>
                              updateField(fieldKey, {
                                ...mapVal,
                                [subKey]: e.target.checked,
                              })
                            }
                            className="h-4 w-4 rounded border-slate-300 text-[#0D9488]"
                          />
                        </label>
                      ))}
                    </div>
                  </div>
                );
              }

              return null;
            })}
          </div>
        </div>
      )}

      {/* 3. Available Template Catalog */}
      <div className="space-y-4">
        <div className="flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white p-4 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <h3 className="text-base font-extrabold text-slate-900">
              Katalog Template Tersedia
            </h3>
            <p className="text-xs text-slate-500">
              Pilih desain tampilan toko online yang telah disediakan SalamPOS.
            </p>
          </div>

          <div className="flex flex-wrap items-center gap-2">
            <div className="relative">
              <Search className="absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400" />
              <input
                type="text"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                placeholder="Cari template..."
                className="w-48 rounded-xl border border-slate-300 pl-8 pr-3 py-1.5 text-xs"
              />
            </div>

            {categories.length > 0 && (
              <select
                value={categoryFilter}
                onChange={(e) => setCategoryFilter(e.target.value)}
                className="rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700"
              >
                <option value="all">Semua Kategori</option>
                {categories.map((c) => (
                  <option key={c} value={c}>
                    {c}
                  </option>
                ))}
              </select>
            )}
          </div>
        </div>

        {filteredCatalog.length === 0 ? (
          <div className="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center">
            <LayoutTemplate className="mx-auto h-9 w-9 text-slate-300" />
            <p className="mt-2 text-sm font-bold text-slate-700">
              Belum ada template tersedia yang sesuai pencarian
            </p>
            <p className="mt-1 text-xs text-slate-500">
              Storefront Anda tetap menggunakan template yang sedang terpasang.
            </p>
          </div>
        ) : (
          <div className="grid grid-cols-1 gap-5 md:grid-cols-2 xl:grid-cols-3">
            {filteredCatalog.map((tpl) => (
              <div
                key={tpl.template_key}
                className={`flex flex-col justify-between overflow-hidden rounded-2xl border bg-white shadow-2xs ${
                  tpl.is_active_for_store ? 'border-[#0D9488] ring-2 ring-[#0D9488]/15' : 'border-slate-200'
                }`}
              >
                <div>
                  <div className="relative aspect-[16/9] bg-slate-100 border-b border-slate-200 flex items-center justify-center overflow-hidden">
                    {tpl.thumbnail_url ? (
                      <img
                        src={tpl.thumbnail_url}
                        alt={tpl.name}
                        className="h-full w-full object-cover"
                      />
                    ) : (
                      <div className="flex flex-col items-center text-slate-400">
                        <Store className="h-9 w-9 text-[#0D9488]/60" />
                        <span className="mt-1 text-[11px] font-semibold">{tpl.name}</span>
                      </div>
                    )}

                    <div className="absolute left-3 top-3 flex flex-wrap gap-1.5">
                      {tpl.is_active_for_store && (
                        <span className="rounded-full bg-[#0D9488] px-2.5 py-0.5 text-[10px] font-bold text-white">
                          Sedang Digunakan
                        </span>
                      )}
                      {tpl.is_featured && (
                        <span className="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2.5 py-0.5 text-[10px] font-bold text-amber-800">
                          <Star className="h-3 w-3 fill-amber-500 text-amber-600" />
                          Unggulan
                        </span>
                      )}
                      {tpl.badge_label && (
                        <span className="rounded-full bg-[#CCFBF1] px-2.5 py-0.5 text-[10px] font-bold text-[#115E59]">
                          {tpl.badge_label}
                        </span>
                      )}
                    </div>
                  </div>

                  <div className="p-4 space-y-2">
                    <div className="flex items-center justify-between gap-2">
                      <h4 className="text-base font-extrabold text-slate-900">{tpl.name}</h4>
                      <span className="font-mono text-[11px] text-slate-500">v{tpl.version}</span>
                    </div>
                    <p className="text-[11px] font-semibold uppercase tracking-wider text-[#0D9488]">
                      {tpl.catalog_category}
                    </p>
                    <p className="text-xs leading-relaxed text-slate-600">
                      {tpl.marketing_description}
                    </p>
                  </div>
                </div>

                <div className="flex items-center gap-2 border-t border-slate-100 bg-slate-50 px-4 py-3">
                  <button
                    type="button"
                    onClick={() => handleOpenPreview(tpl.template_key, false)}
                    className="inline-flex flex-1 items-center justify-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-bold text-slate-700 hover:bg-slate-100 cursor-pointer"
                  >
                    <Eye className="h-3.5 w-3.5" />
                    <span>Preview</span>
                  </button>

                  <button
                    type="button"
                    disabled={tpl.is_active_for_store || selectingKey === tpl.template_key}
                    onClick={() => handleSelectTemplate(tpl)}
                    className={`inline-flex flex-1 items-center justify-center gap-1.5 rounded-xl px-3 py-2 text-xs font-bold transition-colors cursor-pointer ${
                      tpl.is_active_for_store
                        ? 'bg-emerald-100 text-emerald-800 cursor-default'
                        : 'bg-[#0D9488] text-white hover:bg-[#0F766E] disabled:opacity-50'
                    }`}
                  >
                    {tpl.is_active_for_store
                      ? 'Aktif'
                      : selectingKey === tpl.template_key
                        ? 'Menerapkan...'
                        : 'Gunakan Template'}
                  </button>
                </div>
              </div>
            ))}
          </div>
        )}
      </div>

      {/* PREVIEW MODAL (uses StoreTemplateRenderer Phase 2A) */}
      {previewBundle && (
        <div className="fixed inset-0 z-50 flex flex-col bg-slate-900/80 backdrop-blur-xs">
          <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-700 bg-slate-900 px-4 py-3 text-white">
            <div className="flex items-center gap-3">
              <span className="text-sm font-bold">{previewLabel}</span>
              <span className="rounded bg-amber-500/20 px-2 py-0.5 text-[11px] font-semibold text-amber-300">
                Mode Preview (Tidak Mengubah Toko / Transaksi)
              </span>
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
                      className={`inline-flex items-center gap-1.5 rounded-md px-2.5 py-1 text-xs font-semibold ${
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

            <button
              type="button"
              onClick={() => setPreviewBundle(null)}
              className="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-slate-800 text-slate-300 hover:bg-slate-700 hover:text-white"
            >
              <X className="h-4 w-4" />
            </button>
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
              <StoreTemplateRenderer
                bundle={previewBundle}
                selectedCategory={previewCategory}
                onSelectCategory={setPreviewCategory}
                categories={['Semua', ...previewBundle.categories]}
                searchQuery={previewSearch}
                onSearchChange={setPreviewSearch}
                filteredProducts={filteredPreviewProducts}
                cart={previewCart}
                cartCount={previewCart.reduce((s, i) => s + i.quantity, 0)}
                cartSubtotal={previewCart.reduce((s, i) => s + i.quantity * i.product.price, 0)}
                isCartOpen={previewCartOpen}
                onOpenCart={() => setPreviewCartOpen(true)}
                onCloseCart={() => setPreviewCartOpen(false)}
                onAddToCart={previewAddToCart}
                onUpdateCartQty={(vid, delta) =>
                  setPreviewCart((prev) =>
                    prev
                      .map((it) =>
                        it.product.product_variant_id === vid
                          ? { ...it, quantity: it.quantity + delta }
                          : it
                      )
                      .filter((it) => it.quantity > 0)
                  )
                }
                onRemoveFromCart={(vid) =>
                  setPreviewCart((prev) =>
                    prev.filter((it) => it.product.product_variant_id !== vid)
                  )
                }
                checkoutForm={{
                  customerName: '',
                  setCustomerName: () => {},
                  customerPhone: '',
                  setCustomerPhone: () => {},
                  deliveryMethod: 'pickup',
                  setDeliveryMethod: () => {},
                  shippingAddress: '',
                  setShippingAddress: () => {},
                  shippingCity: '',
                  setShippingCity: () => {},
                  paymentMethod: 'transfer',
                  setPaymentMethod: () => {},
                  notes: '',
                  setNotes: () => {},
                  isSubmitting: false,
                  checkoutError: null,
                  onSubmit: (e) => {
                    e.preventDefault();
                    toast.info('Mode Preview: Checkout & reservasi stok dinonaktifkan.');
                  },
                }}
                orderSuccess={null}
                onDismissOrderSuccess={() => {}}
                whatsAppLink={null}
                formatRupiah={(v) => 'Rp ' + Number(v || 0).toLocaleString('id-ID')}
              />
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
