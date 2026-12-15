import React, { useCallback, useEffect, useMemo, useState } from 'react';
import {
  AlertTriangle,
  ArrowDown,
  ArrowUp,
  CheckCircle2,
  Clock,
  Edit3,
  Eye,
  LayoutTemplate,
  Monitor,
  RefreshCw,
  Search,
  Smartphone,
  Star,
  Store,
  Tablet,
  Trash2,
  Upload,
  X,
} from 'lucide-react';
import { apiClient } from '../../services/api/apiClient';
import { useToast } from '../../components/ui';
import {
  type PublicStorefrontBundle,
  type PublicStoreProduct,
} from '../../services/api/omnichannelService';
import { StoreTemplateRenderer } from '../omnichannel/templates/StoreTemplateRenderer';
import type { StorefrontCartItem } from '../omnichannel/templates/types';

interface CatalogTemplateItem {
  id: number;
  template_key: string;
  name: string;
  version: string;
  supported_features: string[];
  registry_description: string;
  in_registry: boolean;
  is_fallback_template: boolean;
  is_available: boolean;
  is_featured: boolean;
  sort_order: number;
  catalog_category: string;
  badge_label: string | null;
  marketing_description: string;
  thumbnail_url: string | null;
  preview_images: string[];
  active_tenants_count: number;
  updated_at: string | null;
}

interface CatalogSummary {
  total: number;
  available: number;
  featured: number;
  orphaned: number;
}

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

export const PlatformStoreTemplatesScreen: React.FC = () => {
  const toast = useToast();

  const [loading, setLoading] = useState(true);
  const [syncing, setSyncing] = useState(false);
  const [items, setItems] = useState<CatalogTemplateItem[]>([]);
  const [categories, setCategories] = useState<string[]>([]);
  const [summary, setSummary] = useState<CatalogSummary>({
    total: 0,
    available: 0,
    featured: 0,
    orphaned: 0,
  });

  // Filters & sorting
  const [search, setSearch] = useState('');
  const [categoryFilter, setCategoryFilter] = useState('all');
  const [statusFilter, setStatusFilter] = useState('all');
  const [sortBy, setSortBy] = useState<'sort_order' | 'name' | 'updated_at'>('sort_order');

  // Edit modal
  const [editingItem, setEditingItem] = useState<CatalogTemplateItem | null>(null);
  const [editCategory, setEditCategory] = useState('');
  const [editBadge, setEditBadge] = useState('');
  const [editDescription, setEditDescription] = useState('');
  const [editSortOrder, setEditSortOrder] = useState(10);
  const [savingEdit, setSavingEdit] = useState(false);

  // Preview modal (uses StoreTemplateRenderer from Phase 2A with isolated demo data)
  const [previewBundle, setPreviewBundle] = useState<PublicStorefrontBundle | null>(null);
  const [previewTitle, setPreviewTitle] = useState('');
  const [previewDevice, setPreviewDevice] = useState<'desktop' | 'tablet' | 'mobile'>('desktop');
  const [previewCategory, setPreviewCategory] = useState('Semua');
  const [previewSearch, setPreviewSearch] = useState('');
  const [previewCart, setPreviewCart] = useState<StorefrontCartItem[]>([]);
  const [previewCartOpen, setPreviewCartOpen] = useState(false);

  const applyResponse = useCallback((res: any) => {
    const data = res?.data?.items ? res.data : res?.data?.data;
    if (!data) return;
    setItems(Array.isArray(data.items) ? data.items : []);
    setCategories(Array.isArray(data.categories) ? data.categories : []);
    if (data.summary) setSummary(data.summary);
  }, []);

  const loadCatalog = useCallback(async () => {
    setLoading(true);
    try {
      const res: any = await apiClient.get('/platform/store-templates', {
        params: {
          search: search.trim() || undefined,
          category: categoryFilter !== 'all' ? categoryFilter : undefined,
          status: statusFilter !== 'all' ? statusFilter : undefined,
          sort_by: sortBy,
          sort_dir: sortBy === 'updated_at' ? 'desc' : 'asc',
        },
      });
      applyResponse(res);
    } catch (err: any) {
      toast.error(err?.message || 'Gagal memuat katalog store template.');
    } finally {
      setLoading(false);
    }
  }, [search, categoryFilter, statusFilter, sortBy, applyResponse, toast]);

  useEffect(() => {
    loadCatalog();
  }, [loadCatalog]);

  const handleSyncRegistry = async () => {
    setSyncing(true);
    try {
      const res: any = await apiClient.post('/platform/store-templates/sync', {});
      applyResponse(res);
      toast.success('Sinkronisasi Developer Template Registry selesai.');
    } catch (err: any) {
      toast.error(err?.message || 'Gagal menyinkronkan registry.');
    } finally {
      setSyncing(false);
    }
  };

  const handleToggleAvailability = async (item: CatalogTemplateItem) => {
    const next = !item.is_available;
    const msg = next
      ? `Aktifkan template "${item.name}" agar tersedia untuk dipilih tenant?`
      : `Nonaktifkan template "${item.name}" dari katalog pemilihan tenant baru? (Toko yang sudah memakainya tetap dapat berjalan normal.)`;

    if (!window.confirm(msg)) return;

    try {
      const res: any = await apiClient.post(
        `/platform/store-templates/${encodeURIComponent(item.template_key)}/availability`,
        { is_available: next }
      );
      applyResponse(res);
      toast.success(
        next
          ? `Template "${item.name}" diaktifkan di katalog.`
          : `Template "${item.name}" dinonaktifkan dari katalog.`
      );
    } catch (err: any) {
      toast.error(err?.message || 'Gagal mengubah status ketersediaan.');
    }
  };

  const handleToggleFeatured = async (item: CatalogTemplateItem) => {
    const next = !item.is_featured;
    try {
      const res: any = await apiClient.post(
        `/platform/store-templates/${encodeURIComponent(item.template_key)}/featured`,
        { is_featured: next }
      );
      applyResponse(res);
      toast.success(
        next
          ? `Template "${item.name}" ditandai sebagai Unggulan.`
          : `Status unggulan "${item.name}" dihapus.`
      );
    } catch (err: any) {
      toast.error(err?.message || 'Gagal mengubah status unggulan.');
    }
  };

  const handleMoveOrder = async (index: number, direction: -1 | 1) => {
    const target = index + direction;
    if (target < 0 || target >= items.length) return;
    const next = [...items];
    const [moved] = next.splice(index, 1);
    next.splice(target, 0, moved);
    setItems(next);

    try {
      const res: any = await apiClient.post('/platform/store-templates/reorder', {
        ordered_keys: next.map((i) => i.template_key),
      });
      applyResponse(res);
      toast.success('Urutan katalog diperbarui.');
    } catch (err: any) {
      toast.error(err?.message || 'Gagal memperbarui urutan.');
      loadCatalog();
    }
  };

  const openEditModal = (item: CatalogTemplateItem) => {
    setEditingItem(item);
    setEditCategory(item.catalog_category || 'general');
    setEditBadge(item.badge_label || '');
    setEditDescription(item.marketing_description || '');
    setEditSortOrder(item.sort_order || 10);
  };

  const handleSaveEdit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!editingItem) return;
    setSavingEdit(true);
    try {
      const res: any = await apiClient.put(
        `/platform/store-templates/${encodeURIComponent(editingItem.template_key)}`,
        {
          catalog_category: editCategory.trim() || 'general',
          badge_label: editBadge.trim() || null,
          marketing_description: editDescription.trim(),
          sort_order: editSortOrder,
        }
      );
      applyResponse(res);
      setEditingItem(null);
      toast.success('Informasi katalog template berhasil disimpan.');
    } catch (err: any) {
      toast.error(err?.message || 'Gagal menyimpan informasi katalog.');
    } finally {
      setSavingEdit(false);
    }
  };

  const handleUploadImage = async (
    templateKey: string,
    file: File,
    type: 'thumbnail' | 'preview'
  ) => {
    const formData = new FormData();
    formData.append('type', type);
    formData.append('image', file);
    try {
      const res: any = await apiClient.post(
        `/platform/store-templates/${encodeURIComponent(templateKey)}/media`,
        formData,
        { headers: { 'Content-Type': 'multipart/form-data' } }
      );
      applyResponse(res);
      const updated = (res?.data?.items || res?.data?.data?.items || []).find(
        (x: CatalogTemplateItem) => x.template_key === templateKey
      );
      if (updated && editingItem?.template_key === templateKey) {
        setEditingItem(updated);
      }
      toast.success(
        type === 'thumbnail' ? 'Thumbnail berhasil diunggah.' : 'Gambar preview berhasil ditambahkan.'
      );
    } catch (err: any) {
      toast.error(err?.message || 'Gagal mengunggah gambar (maks 3MB, JPG/PNG/WEBP).');
    }
  };

  const handleRemovePreviewImage = async (templateKey: string, imageUrl: string) => {
    try {
      const res: any = await apiClient.delete(
        `/platform/store-templates/${encodeURIComponent(templateKey)}/preview-image`,
        { data: { image_url: imageUrl } }
      );
      applyResponse(res);
      const updated = (res?.data?.items || res?.data?.data?.items || []).find(
        (x: CatalogTemplateItem) => x.template_key === templateKey
      );
      if (updated && editingItem?.template_key === templateKey) {
        setEditingItem(updated);
      }
      toast.success('Gambar preview dihapus.');
    } catch (err: any) {
      toast.error(err?.message || 'Gagal menghapus gambar preview.');
    }
  };

  const handleOpenPreview = async (item: CatalogTemplateItem) => {
    if (!item.in_registry) {
      toast.warning('Template ini tidak terdaftar di Developer Template Registry.');
      return;
    }
    try {
      const res: any = await apiClient.get(
        `/platform/store-templates/${encodeURIComponent(item.template_key)}/preview`
      );
      const data: PublicStorefrontBundle = res?.data?.store ? res.data : res?.data?.data;
      setPreviewBundle(data);
      setPreviewTitle(`${item.name} (${item.template_key} v${item.version})`);
      setPreviewCategory('Semua');
      setPreviewSearch('');
      setPreviewCart([]);
      setPreviewCartOpen(false);
    } catch (err: any) {
      toast.error(err?.message || 'Gagal memuat preview template.');
    }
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

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white p-5 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <div className="flex items-center gap-2">
            <LayoutTemplate className="h-5 w-5 text-[#0D9488]" />
            <h1 className="text-xl font-extrabold tracking-tight text-slate-900">
              Website Management — Store Templates
            </h1>
          </div>
          <p className="mt-1 text-xs text-slate-500">
            Kelola katalog template storefront yang tersedia bagi tenant. Definisi teknis &amp; komponen tetap bersumber dari Developer Template Registry.
          </p>
        </div>

        <button
          type="button"
          onClick={handleSyncRegistry}
          disabled={syncing}
          className="min-h-[44px] w-full sm:w-auto inline-flex items-center justify-center gap-2 rounded-xl bg-[#0D9488] px-4 py-2 text-xs font-bold text-white hover:bg-[#0F766E] disabled:opacity-50 cursor-pointer"
        >
          <RefreshCw className={`h-3.5 w-3.5 ${syncing ? 'animate-spin' : ''}`} />
          <span>{syncing ? 'Menyinkronkan...' : 'Sinkronkan Registry'}</span>
        </button>
      </div>

      {/* Summary Cards */}
      <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div className="rounded-xl border border-slate-200 bg-white p-4">
          <p className="text-[11px] font-bold uppercase tracking-wider text-slate-500">
            Total Katalog
          </p>
          <p className="mt-1 font-mono text-2xl font-extrabold text-slate-900 tabular-nums">
            {summary.total}
          </p>
        </div>
        <div className="rounded-xl border border-slate-200 bg-white p-4">
          <p className="text-[11px] font-bold uppercase tracking-wider text-slate-500">
            Tersedia untuk Tenant
          </p>
          <p className="mt-1 font-mono text-2xl font-extrabold text-[#0D9488] tabular-nums">
            {summary.available}
          </p>
        </div>
        <div className="rounded-xl border border-slate-200 bg-white p-4">
          <p className="text-[11px] font-bold uppercase tracking-wider text-slate-500">
            Template Unggulan
          </p>
          <p className="mt-1 font-mono text-2xl font-extrabold text-amber-600 tabular-nums">
            {summary.featured}
          </p>
        </div>
        <div className="rounded-xl border border-slate-200 bg-white p-4">
          <p className="text-[11px] font-bold uppercase tracking-wider text-slate-500">
            Tidak di Registry
          </p>
          <p className="mt-1 font-mono text-2xl font-extrabold text-rose-600 tabular-nums">
            {summary.orphaned}
          </p>
        </div>
      </div>

      {/* Filters & Search Bar */}
      <div className="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-3.5 sm:p-4 sm:flex-row sm:items-center sm:justify-between">
        <div className="relative flex-1 sm:max-w-md">
          <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
          <input
            type="text"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Cari nama, key, atau deskripsi..."
            className="w-full min-h-[44px] rounded-xl border border-slate-300 bg-white pl-9 pr-3 py-2 text-xs text-slate-900 focus:border-[#0D9488] focus:outline-none"
          />
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <select
            value={categoryFilter}
            onChange={(e) => setCategoryFilter(e.target.value)}
            className="min-h-[44px] flex-1 sm:flex-none rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700"
          >
            <option value="all">Semua Kategori</option>
            {categories.map((c) => (
              <option key={c} value={c}>
                Kategori: {c}
              </option>
            ))}
          </select>

          <select
            value={statusFilter}
            onChange={(e) => setStatusFilter(e.target.value)}
            className="min-h-[44px] flex-1 sm:flex-none rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700"
          >
            <option value="all">Semua Status</option>
            <option value="available">Tersedia</option>
            <option value="unavailable">Nonaktif</option>
            <option value="featured">Unggulan</option>
            <option value="orphaned">Tidak di Registry</option>
          </select>

          <select
            value={sortBy}
            onChange={(e) => setSortBy(e.target.value as any)}
            className="min-h-[44px] flex-1 sm:flex-none rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700"
          >
            <option value="sort_order">Urutan Katalog</option>
            <option value="name">Nama (A–Z)</option>
            <option value="updated_at">Terakhir Diperbarui</option>
          </select>
        </div>
      </div>

      {/* Catalog Grid / List */}
      {loading ? (
        <div className="flex min-h-[260px] items-center justify-center rounded-xl border border-slate-200 bg-white">
          <div className="flex items-center gap-2 text-sm text-slate-500">
            <RefreshCw className="h-4 w-4 animate-spin text-[#0D9488]" />
            <span>Memuat katalog template...</span>
          </div>
        </div>
      ) : items.length === 0 ? (
        <div className="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center">
          <LayoutTemplate className="mx-auto h-10 w-10 text-slate-300" />
          <p className="mt-3 text-sm font-bold text-slate-800">
            Tidak ada template yang cocok dengan filter
          </p>
          <p className="mt-1 text-xs text-slate-500">
            Ubah kata kunci pencarian atau klik Sinkronkan Registry.
          </p>
        </div>
      ) : (
        <div className="grid grid-cols-1 gap-5 md:grid-cols-2 xl:grid-cols-3">
          {items.map((item, idx) => (
            <div
              key={item.template_key}
              className="flex flex-col justify-between overflow-hidden rounded-xl border border-slate-200 bg-white shadow-2xs"
            >
              <div>
                {/* Thumbnail Preview */}
                <div className="relative aspect-[16/9] bg-slate-100 border-b border-slate-200 flex items-center justify-center overflow-hidden">
                  {item.thumbnail_url ? (
                    <img
                      src={item.thumbnail_url}
                      alt={item.name}
                      className="h-full w-full object-cover"
                    />
                  ) : (
                    <div className="flex flex-col items-center text-slate-400">
                      <Store className="h-9 w-9 text-[#0D9488]/60" />
                      <span className="mt-1.5 text-[11px] font-semibold">
                        {item.name}
                      </span>
                    </div>
                  )}

                  <div className="absolute left-3 top-3 flex flex-wrap gap-1.5">
                    <span
                      className={`rounded-full px-2.5 py-0.5 text-[10px] font-bold ${
                        item.is_available && item.in_registry
                          ? 'bg-emerald-100 text-emerald-800'
                          : 'bg-slate-200 text-slate-700'
                      }`}
                    >
                      {item.is_available && item.in_registry ? 'Tersedia' : 'Nonaktif'}
                    </span>
                    {item.is_featured && (
                      <span className="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2.5 py-0.5 text-[10px] font-bold text-amber-800">
                        <Star className="h-3 w-3 fill-amber-500 text-amber-600" />
                        Unggulan
                      </span>
                    )}
                    {item.badge_label && (
                      <span className="rounded-full bg-[#CCFBF1] px-2.5 py-0.5 text-[10px] font-bold text-[#115E59]">
                        {item.badge_label}
                      </span>
                    )}
                  </div>

                  <span className="absolute right-3 top-3 rounded-md bg-slate-900/75 px-2 py-0.5 font-mono text-[10px] font-bold text-white tabular-nums">
                    #{idx + 1} · Order {item.sort_order}
                  </span>
                </div>

                {/* Body */}
                <div className="p-4 space-y-3">
                  {!item.in_registry && (
                    <div className="flex items-start gap-2 rounded-lg border border-rose-200 bg-rose-50 p-2.5 text-[11px] text-rose-800">
                      <AlertTriangle className="h-4 w-4 shrink-0 text-rose-600" />
                      <span>
                        Template tidak ditemukan di Developer Registry. Storefront tenant pengguna akan otomatis memakai fallback Default.
                      </span>
                    </div>
                  )}

                  <div className="flex items-start justify-between gap-2">
                    <div>
                      <h3 className="text-base font-extrabold text-slate-900">{item.name}</h3>
                      <p className="font-mono text-[11px] text-slate-500">
                        key: <strong>{item.template_key}</strong> · v{item.version} · {item.catalog_category}
                      </p>
                    </div>
                  </div>

                  <p className="text-xs leading-relaxed text-slate-600 line-clamp-3">
                    {item.marketing_description || 'Belum ada deskripsi pemasaran.'}
                  </p>

                  <div className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-2.5 text-[11px] text-slate-500">
                    <span>
                      Digunakan <strong className="text-slate-800 tabular-nums">{item.active_tenants_count}</strong> toko
                    </span>
                    <span className="inline-flex items-center gap-1">
                      <Clock className="h-3 w-3" />
                      {formatDateTime(item.updated_at)}
                    </span>
                  </div>
                </div>
              </div>

              {/* Action Bar */}
              <div className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 bg-slate-50 px-3.5 sm:px-4 py-3">
                <div className="flex items-center gap-1.5">
                  <button
                    type="button"
                    title="Naikkan urutan"
                    disabled={idx === 0 || sortBy !== 'sort_order'}
                    onClick={() => handleMoveOrder(idx, -1)}
                    className="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 disabled:opacity-30 cursor-pointer"
                  >
                    <ArrowUp className="h-3.5 w-3.5" />
                  </button>
                  <button
                    type="button"
                    title="Turunkan urutan"
                    disabled={idx === items.length - 1 || sortBy !== 'sort_order'}
                    onClick={() => handleMoveOrder(idx, 1)}
                    className="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 disabled:opacity-30 cursor-pointer"
                  >
                    <ArrowDown className="h-3.5 w-3.5" />
                  </button>
                  <button
                    type="button"
                    onClick={() => handleToggleFeatured(item)}
                    title={item.is_featured ? 'Hapus unggulan' : 'Jadikan unggulan'}
                    className={`min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl border text-[11px] font-bold transition-colors cursor-pointer ${
                      item.is_featured
                        ? 'border-amber-300 bg-amber-50 text-amber-800'
                        : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-100'
                    }`}
                  >
                    <Star className="h-3.5 w-3.5" />
                  </button>
                </div>

                <div className="flex flex-wrap items-center gap-1.5">
                  <button
                    type="button"
                    onClick={() => handleOpenPreview(item)}
                    disabled={!item.in_registry}
                    className="min-h-[44px] inline-flex items-center gap-1 rounded-xl border border-[#0D9488] bg-[#F0FDFA] px-3 py-1.5 text-[11px] font-bold text-[#0F766E] hover:bg-[#CCFBF1] disabled:opacity-40 cursor-pointer"
                  >
                    <Eye className="h-3.5 w-3.5" />
                    <span>Preview</span>
                  </button>

                  <button
                    type="button"
                    onClick={() => openEditModal(item)}
                    className="min-h-[44px] inline-flex items-center gap-1 rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-[11px] font-bold text-slate-700 hover:bg-slate-100 cursor-pointer"
                  >
                    <Edit3 className="h-3.5 w-3.5" />
                    <span>Edit Info</span>
                  </button>

                  <button
                    type="button"
                    onClick={() => handleToggleAvailability(item)}
                    className={`min-h-[44px] inline-flex items-center gap-1 rounded-xl px-3 py-1.5 text-[11px] font-bold cursor-pointer ${
                      item.is_available
                        ? 'bg-rose-50 text-rose-700 border border-rose-200 hover:bg-rose-100'
                        : 'bg-[#0D9488] text-white hover:bg-[#0F766E]'
                    }`}
                  >
                    <CheckCircle2 className="h-3.5 w-3.5" />
                    <span>{item.is_available ? 'Nonaktifkan' : 'Aktifkan'}</span>
                  </button>
                </div>
              </div>
            </div>
          ))}
        </div>
      )}

      {/* EDIT CATALOG METADATA MODAL */}
      {editingItem && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-3 sm:p-4 backdrop-blur-xs">
          <div className="max-h-[90dvh] w-full max-w-xl overflow-y-auto rounded-2xl border border-slate-200 bg-white shadow-2xl">
            <div className="flex items-center justify-between border-b border-slate-200 px-4 sm:px-5 py-4">
              <div className="min-w-0">
                <h2 className="text-base font-extrabold text-slate-900 truncate">
                  Edit Info Katalog — {editingItem.name}
                </h2>
                <p className="font-mono text-[11px] text-slate-500 truncate">
                  key: {editingItem.template_key} · versi registry: v{editingItem.version}
                </p>
              </div>
              <button
                type="button"
                onClick={() => setEditingItem(null)}
                aria-label="Tutup modal"
                className="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-slate-500 hover:bg-slate-100 cursor-pointer shrink-0"
              >
                <X className="h-4 w-4" />
              </button>
            </div>

            <form onSubmit={handleSaveEdit} className="p-5 space-y-4">
              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1">
                    Kategori Katalog
                  </label>
                  <input
                    type="text"
                    value={editCategory}
                    onChange={(e) => setEditCategory(e.target.value)}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1">
                    Badge / Label (Opsional)
                  </label>
                  <input
                    type="text"
                    value={editBadge}
                    onChange={(e) => setEditBadge(e.target.value)}
                    placeholder="Contoh: Populer, Baru"
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                  />
                </div>
              </div>

              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">
                  Deskripsi Pemasaran
                </label>
                <textarea
                  rows={3}
                  value={editDescription}
                  onChange={(e) => setEditDescription(e.target.value)}
                  className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                />
              </div>

              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">
                  Urutan Tampil
                </label>
                <input
                  type="number"
                  min={1}
                  max={10000}
                  value={editSortOrder}
                  onChange={(e) => setEditSortOrder(parseInt(e.target.value, 10) || 10)}
                  className="w-32 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                />
              </div>

              {/* Thumbnail Upload */}
              <div className="rounded-xl border border-slate-200 bg-slate-50 p-3.5 space-y-2.5">
                <div className="flex items-center justify-between">
                  <span className="text-xs font-bold text-slate-800">Thumbnail Katalog</span>
                  <label className="inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-[#0D9488] px-3 py-1.5 text-xs font-semibold text-white hover:bg-[#0F766E]">
                    <Upload className="h-3.5 w-3.5" />
                    <span>Unggah Thumbnail</span>
                    <input
                      type="file"
                      accept="image/jpeg,image/png,image/webp"
                      className="hidden"
                      onChange={(e) => {
                        const f = e.target.files?.[0];
                        e.target.value = '';
                        if (f) handleUploadImage(editingItem.template_key, f, 'thumbnail');
                      }}
                    />
                  </label>
                </div>
                {editingItem.thumbnail_url && (
                  <img
                    src={editingItem.thumbnail_url}
                    alt="Thumbnail"
                    className="h-24 w-44 rounded-lg border border-slate-200 object-cover"
                  />
                )}
              </div>

              {/* Preview Images Upload */}
              <div className="rounded-xl border border-slate-200 bg-slate-50 p-3.5 space-y-2.5">
                <div className="flex items-center justify-between">
                  <span className="text-xs font-bold text-slate-800">Gambar Preview Tambahan</span>
                  <label className="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100">
                    <Upload className="h-3.5 w-3.5" />
                    <span>Tambah Preview</span>
                    <input
                      type="file"
                      accept="image/jpeg,image/png,image/webp"
                      className="hidden"
                      onChange={(e) => {
                        const f = e.target.files?.[0];
                        e.target.value = '';
                        if (f) handleUploadImage(editingItem.template_key, f, 'preview');
                      }}
                    />
                  </label>
                </div>

                {editingItem.preview_images.length > 0 && (
                  <div className="grid grid-cols-3 gap-2">
                    {editingItem.preview_images.map((url) => (
                      <div key={url} className="relative group rounded-lg overflow-hidden border border-slate-200">
                        <img src={url} alt="Preview" className="h-20 w-full object-cover" />
                        <button
                          type="button"
                          onClick={() => handleRemovePreviewImage(editingItem.template_key, url)}
                          className="absolute right-1 top-1 rounded bg-rose-600 p-1 text-white opacity-90 hover:opacity-100"
                        >
                          <Trash2 className="h-3 w-3" />
                        </button>
                      </div>
                    ))}
                  </div>
                )}
              </div>

              <div className="flex items-center justify-end gap-2 border-t border-slate-200 pt-4">
                <button
                  type="button"
                  onClick={() => setEditingItem(null)}
                  className="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={savingEdit}
                  className="rounded-lg bg-[#0D9488] px-4 py-2 text-xs font-bold text-white hover:bg-[#0F766E] disabled:opacity-50"
                >
                  {savingEdit ? 'Menyimpan...' : 'Simpan Perubahan'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* TEMPLATE PREVIEW MODAL (uses StoreTemplateRenderer with static demo data) */}
      {previewBundle && (
        <div className="fixed inset-0 z-50 flex flex-col bg-slate-900/80 backdrop-blur-xs">
          <div className="flex flex-wrap items-center justify-between gap-2.5 border-b border-slate-700 bg-slate-900 px-3.5 sm:px-4 py-3 text-white">
            <div className="flex flex-wrap items-center gap-2 sm:gap-3 min-w-0">
              <span className="text-sm font-bold">Preview Template: {previewTitle}</span>
              <span className="rounded bg-amber-500/20 px-2 py-0.5 text-[11px] font-semibold text-amber-300">
                Data Demo Terisolasi (Read-Only)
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

            <button
              type="button"
              onClick={() => setPreviewBundle(null)}
              aria-label="Tutup preview"
              className="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-lg bg-slate-800 text-slate-300 hover:bg-slate-700 hover:text-white cursor-pointer shrink-0"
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
                    toast.info('Mode Preview: Checkout dinonaktifkan pada pratinjau katalog.');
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
