import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
  IonButton,
  IonButtons,
  IonContent,
  IonHeader,
  IonIcon,
  IonItem,
  IonLabel,
  IonList,
  IonModal,
  IonRefresher,
  IonRefresherContent,
  IonSearchbar,
  IonSegment,
  IonSegmentButton,
  IonSpinner,
  IonTitle,
  IonToolbar,
} from '@ionic/react';
import {
  addOutline,
  cameraOutline,
  checkmarkCircleOutline,
  closeOutline,
  createOutline,
  filterOutline,
  gridOutline,
  imageOutline,
  listOutline,
  powerOutline,
  trashOutline,
} from 'ionicons/icons';
import { apiClient } from '../../../services/api/apiClient';
import { catalogService } from '../../../services/api/catalogService';
import { storeSettingsService, type StoreBranch } from '../../../services/api/storeSettingsService';
import type { OfflineProduct } from '../../../services/storage/offlineDb';
import { IonicCameraScannerModal } from '../../sales/ionic/IonicCameraScannerModal';

const formatRibuan = (digits: string): string => {
  const clean = digits.replace(/\D/g, '');
  if (!clean) return '';
  return Number(clean).toLocaleString('id-ID');
};

const parseRibuan = (formatted: string): number => {
  const clean = formatted.replace(/\D/g, '');
  return clean ? Number(clean) : 0;
};

const getInitials = (name: string): string =>
  name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((w) => w[0]?.toUpperCase() || '')
    .join('') || 'SP';

/**
 * Manajemen Produk versi Ionic untuk HP & Tablet.
 * Menggunakan catalogService & endpoint /catalog/products yang sama dengan Desktop.
 */
export const IonicCatalogView: React.FC = () => {
  const [products, setProducts] = useState<OfflineProduct[]>([]);
  const [branches, setBranches] = useState<StoreBranch[]>([]);
  const [categoriesOpt, setCategoriesOpt] = useState<Array<{ id: number; name: string }>>([]);
  const [unitsOpt, setUnitsOpt] = useState<Array<{ id: number; unit_symbol: string; unit_name: string }>>([]);

  const [selectedBranchId, setSelectedBranchId] = useState<number>(0);
  const [selectedCategory, setSelectedCategory] = useState<string>('Semua');
  const [statusFilter, setStatusFilter] = useState<'all' | 'active' | 'low_stock'>('all');
  const [searchQuery, setSearchQuery] = useState('');
  const [viewMode, setViewMode] = useState<'card' | 'list'>('card');

  const [isLoading, setIsLoading] = useState(true);
  const [isFilterModalOpen, setIsFilterModalOpen] = useState(false);
  const [selectedProduct, setSelectedProduct] = useState<OfflineProduct | null>(null);
  const [toastMsg, setToastMsg] = useState<string | null>(null);

  // Quick Upload Foto Produk (dari kartu, daftar, atau modal detail)
  const quickImageInputRef = useRef<HTMLInputElement | null>(null);
  const [quickUploadTargetId, setQuickUploadTargetId] = useState<number | null>(null);
  const [uploadingProductId, setUploadingProductId] = useState<number | null>(null);

  // Camera Scanner ('search' | 'form_barcode' | null)
  const [cameraTarget, setCameraTarget] = useState<'search' | 'form_barcode' | null>(null);

  // Modal Detail Actions: Toggle Status & Hapus
  const [isTogglingStatus, setIsTogglingStatus] = useState(false);
  const [confirmDeleteOpen, setConfirmDeleteOpen] = useState(false);
  const [isDeletingProduct, setIsDeletingProduct] = useState(false);
  const [detailError, setDetailError] = useState<string | null>(null);

  // Modal Formulir Produk (Tambah / Edit Terpadu)
  const [isProductFormOpen, setIsProductFormOpen] = useState(false);
  const [editingProduct, setEditingProduct] = useState<OfflineProduct | null>(null);
  const [isSavingProduct, setIsSavingProduct] = useState(false);
  const [formError, setFormError] = useState<string | null>(null);
  const [newName, setNewName] = useState('');
  const [newPriceText, setNewPriceText] = useState('');
  const [newCostText, setNewCostText] = useState('');
  const [newStockText, setNewStockText] = useState('');
  const [newSku, setNewSku] = useState('');
  const [newBarcode, setNewBarcode] = useState('');
  const [newCategoryId, setNewCategoryId] = useState('');
  const [newUnitId, setNewUnitId] = useState('');
  const [newImageFile, setNewImageFile] = useState<File | null>(null);
  const [newImagePreview, setNewImagePreview] = useState<string | null>(null);

  const showToast = (msg: string) => {
    setToastMsg(msg);
    window.setTimeout(() => setToastMsg(null), 3500);
  };

  const loadCatalog = useCallback(async () => {
    try {
      const items = await catalogService.getManagementProducts(
        selectedBranchId > 0 ? selectedBranchId : undefined
      );
      setProducts(items);
      setSelectedProduct((prev) =>
        prev ? items.find((p) => p.product_variant_id === prev.product_variant_id) ?? prev : null
      );
      return items;
    } catch {
      return [];
    } finally {
      setIsLoading(false);
    }
  }, [selectedBranchId]);

  useEffect(() => {
    storeSettingsService
      .getAll()
      .then((bundle) => {
        if (Array.isArray(bundle?.branches)) {
          setBranches(bundle.branches);
        }
      })
      .catch(() => {});

    catalogService
      .getFormOptions()
      .then((opts) => {
        if (Array.isArray(opts.categories)) setCategoriesOpt(opts.categories);
        if (Array.isArray(opts.units)) {
          setUnitsOpt(opts.units);
          if (opts.units.length > 0) {
            setNewUnitId(String(opts.units[0].id));
          }
        }
      })
      .catch(() => {});
  }, []);

  useEffect(() => {
    setIsLoading(true);
    void loadCatalog();
  }, [loadCatalog]);

  const handleRefresh = async (event: CustomEvent) => {
    await loadCatalog();
    event.detail.complete();
  };

  const openCreateModal = () => {
    setEditingProduct(null);
    setFormError(null);
    setNewName('');
    setNewPriceText('');
    setNewCostText('');
    setNewStockText('');
    setNewSku('');
    setNewBarcode('');
    setNewCategoryId('');
    setNewUnitId(unitsOpt.length > 0 ? String(unitsOpt[0].id) : '');
    setNewImageFile(null);
    setNewImagePreview(null);
    setIsProductFormOpen(true);
  };

  const openEditModal = (item: OfflineProduct) => {
    setEditingProduct(item);
    setFormError(null);
    setNewName(item.product_name || '');
    setNewPriceText(formatRibuan(String(Math.round(Number(item.price || 0)))));
    setNewCostText(
      Number((item as any).cost_price || 0) > 0
        ? formatRibuan(String(Math.round(Number((item as any).cost_price))))
        : ''
    );
    setNewStockText(
      Number(item.stock_available || 0) > 0
        ? formatRibuan(String(Math.round(Number(item.stock_available))))
        : '0'
    );
    setNewSku(item.sku || '');
    setNewBarcode(item.barcode || '');
    const matchedCat = categoriesOpt.find((c) => c.name === item.category);
    setNewCategoryId(matchedCat ? String(matchedCat.id) : '');
    const matchedUnit = unitsOpt.find((u) => u.unit_symbol === item.unit_symbol);
    setNewUnitId(matchedUnit ? String(matchedUnit.id) : '');
    setNewImageFile(null);
    setNewImagePreview(item.image_url || null);
    setIsProductFormOpen(true);
  };

  const triggerQuickImageUpload = (productId?: number) => {
    if (!productId) return;
    setQuickUploadTargetId(productId);
    if (quickImageInputRef.current) {
      quickImageInputRef.current.value = '';
      quickImageInputRef.current.click();
    }
  };

  const handleQuickImageFileChange = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    const targetId = quickUploadTargetId;
    if (!file || !targetId) return;

    setUploadingProductId(targetId);
    try {
      const formData = new FormData();
      formData.append('image', file);
      await apiClient.post(`/catalog/products/${targetId}/image`, formData, {
        headers: { 'Content-Type': 'multipart/form-data' },
      });
      await loadCatalog();
      showToast('Foto produk berhasil diperbarui.');
    } catch (err: any) {
      showToast(
        err?.response?.data?.detail ||
          err?.response?.data?.message ||
          err.message ||
          'Gagal mengunggah foto produk.'
      );
    } finally {
      setUploadingProductId(null);
      setQuickUploadTargetId(null);
    }
  };

  const handleSaveProductForm = async (e: React.FormEvent) => {
    e.preventDefault();
    if (isSavingProduct) return;

    const sellingPrice = parseRibuan(newPriceText);
    if (!newName.trim()) {
      setFormError('Nama produk wajib diisi.');
      return;
    }
    if (sellingPrice <= 0) {
      setFormError('Harga jual harus lebih dari 0.');
      return;
    }

    setIsSavingProduct(true);
    setFormError(null);
    try {
      const savedName = newName.trim();
      if (editingProduct) {
        await apiClient.put(`/catalog/products/${editingProduct.product_id}`, {
          product_name: savedName,
          selling_price: sellingPrice,
          sku: newSku.trim() || null,
          barcode: newBarcode.trim() || null,
          ...(newCategoryId ? { product_category_id: Number(newCategoryId) } : {}),
          ...(newUnitId ? { base_unit_id: Number(newUnitId) } : {}),
        });
        if (newImageFile && editingProduct.product_id) {
          const imgForm = new FormData();
          imgForm.append('image', newImageFile);
          await apiClient.post(`/catalog/products/${editingProduct.product_id}/image`, imgForm, {
            headers: { 'Content-Type': 'multipart/form-data' },
          });
        }
        setIsProductFormOpen(false);
        setEditingProduct(null);
        await loadCatalog();
        showToast(`Produk "${savedName}" berhasil diperbarui.`);
      } else {
        const formData = new FormData();
        formData.append('product_name', savedName);
        formData.append('product_type', 'goods');
        formData.append('selling_price', String(sellingPrice));
        if (newCategoryId) formData.append('product_category_id', newCategoryId);
        if (newUnitId) formData.append('base_unit_id', newUnitId);
        const costPrice = parseRibuan(newCostText);
        if (costPrice > 0) formData.append('cost_price', String(costPrice));
        const initialStock = parseRibuan(newStockText);
        if (initialStock > 0) formData.append('initial_stock', String(initialStock));
        if (newSku.trim()) formData.append('sku', newSku.trim());
        if (newBarcode.trim()) formData.append('barcode', newBarcode.trim());
        if (selectedBranchId > 0) formData.append('branch_id', String(selectedBranchId));
        if (newImageFile) formData.append('image', newImageFile);

        await apiClient.post('/catalog/products', formData, {
          headers: { 'Content-Type': 'multipart/form-data' },
        });

        setIsProductFormOpen(false);
        await loadCatalog();
        showToast(`Produk "${savedName}" berhasil ditambahkan.`);
      }
    } catch (err: any) {
      setFormError(
        err?.response?.data?.detail ||
          err?.response?.data?.message ||
          err.message ||
          (editingProduct ? 'Gagal memperbarui produk.' : 'Gagal menyimpan produk baru.')
      );
    } finally {
      setIsSavingProduct(false);
    }
  };

  const handleToggleProductStatus = async (item: OfflineProduct) => {
    if (!item.product_id || isTogglingStatus) return;
    setIsTogglingStatus(true);
    setDetailError(null);
    try {
      const res: any = await apiClient.patch(`/catalog/products/${item.product_id}/status`);
      const nextActive = res?.data?.data?.is_active ?? res?.data?.is_active;
      await loadCatalog();
      showToast(
        nextActive === false
          ? `Produk "${item.product_name}" dinonaktifkan.`
          : `Produk "${item.product_name}" diaktifkan.`
      );
    } catch (err: any) {
      setDetailError(
        err?.response?.data?.detail ||
          err?.response?.data?.message ||
          err.message ||
          'Gagal mengubah status produk.'
      );
    } finally {
      setIsTogglingStatus(false);
    }
  };

  const handleDeleteProduct = async (item: OfflineProduct) => {
    if (!item.product_id || isDeletingProduct) return;
    setIsDeletingProduct(true);
    setDetailError(null);
    try {
      await apiClient.delete(`/catalog/products/${item.product_id}`);
      setConfirmDeleteOpen(false);
      setSelectedProduct(null);
      await loadCatalog();
      showToast(`Produk "${item.product_name}" berhasil dihapus.`);
    } catch (err: any) {
      setConfirmDeleteOpen(false);
      setDetailError(
        err?.response?.data?.detail ||
          err?.response?.data?.message ||
          err.message ||
          'Produk tidak dapat dihapus karena sudah dipakai di transaksi historis. Gunakan Nonaktifkan.'
      );
    } finally {
      setIsDeletingProduct(false);
    }
  };

  const categories = useMemo(
    () => ['Semua', ...Array.from(new Set(products.map((p) => p.category || 'Umum')))],
    [products]
  );

  const filtered = useMemo(() => {
    const q = searchQuery.toLowerCase().trim();
    return products.filter((item) => {
      if (selectedCategory !== 'Semua' && item.category !== selectedCategory) return false;
      const isActive = (item as any).is_active !== false && (item as any).is_active !== 0;
      if (statusFilter === 'active' && !isActive) return false;
      if (statusFilter === 'low_stock' && Number(item.stock_available) > 10) return false;
      if (!q) return true;
      return (
        item.product_name.toLowerCase().includes(q) ||
        item.sku.toLowerCase().includes(q) ||
        item.barcode.toLowerCase().includes(q)
      );
    });
  }, [products, selectedCategory, statusFilter, searchQuery]);

  return (
    <IonContent className="bg-[#f1f5f9] density-compact">
      <IonRefresher slot="fixed" onIonRefresh={handleRefresh}>
        <IonRefresherContent pullingText="Tarik untuk memperbarui" refreshingSpinner="crescent" />
      </IonRefresher>

      {/* Hidden file input untuk upload foto cepat di kartu / daftar / modal detail */}
      <input
        ref={quickImageInputRef}
        type="file"
        accept="image/jpeg,image/png,image/webp"
        onChange={handleQuickImageFileChange}
        className="hidden"
      />

      {/* Sticky Search, Camera, View Toggle, Filter & Add Header */}
      <div className="sticky top-0 z-10 sp-sticky-bar">
        <div className="flex items-center gap-1.5">
          <div className="flex-1 min-w-0">
            <IonSearchbar
              value={searchQuery}
              debounce={0}
              placeholder="Cari produk..."
              onIonInput={(e) => setSearchQuery(String(e.detail.value ?? ''))}
              className="p-0"
            />
          </div>

          <button
            type="button"
            onClick={() => setCameraTarget('search')}
            aria-label="Scan barcode pencarian"
            title="Scan barcode dengan kamera"
            className="w-10 h-10 rounded-[var(--radius-control)] bg-teal-50 border border-teal-200/80 text-[#0F766E] flex items-center justify-center shrink-0 active:scale-95 transition-transform"
          >
            <IonIcon icon={cameraOutline} className="text-[18px]" />
          </button>

          <button
            type="button"
            onClick={() => setViewMode(viewMode === 'card' ? 'list' : 'card')}
            aria-label={
              viewMode === 'card' ? 'Ubah ke tampilan daftar' : 'Ubah ke tampilan kartu'
            }
            title={
              viewMode === 'card' ? 'Ubah ke tampilan daftar' : 'Ubah ke tampilan kartu'
            }
            className="w-10 h-10 rounded-[var(--radius-control)] bg-teal-50 border border-teal-200/80 text-[#0F766E] flex items-center justify-center shrink-0 active:scale-95 transition-transform"
          >
            <IonIcon
              icon={viewMode === 'card' ? listOutline : gridOutline}
              className="text-[18px]"
            />
          </button>

          <button
            type="button"
            onClick={() => setIsFilterModalOpen(true)}
            aria-label="Filter produk"
            title="Filter produk"
            className={`w-10 h-10 rounded-[var(--radius-control)] border flex items-center justify-center shrink-0 active:scale-95 transition-transform ${
              selectedBranchId > 0 || statusFilter !== 'all'
                ? 'bg-[#0D9488] border-[#0D9488] text-white'
                : 'bg-white border-slate-200 text-slate-700'
            }`}
          >
            <IonIcon icon={filterOutline} className="text-[18px]" />
          </button>

          <button
            type="button"
            onClick={openCreateModal}
            aria-label="Tambah produk"
            title="Tambah produk baru"
            className="w-11 h-10 rounded-[var(--radius-control)] bg-[#0D9488] text-white flex items-center justify-center shrink-0 shadow-xs active:scale-95 transition-transform"
          >
            <IonIcon icon={addOutline} className="text-[20px]" />
          </button>
        </div>

        {categories.length > 1 && (
          <div className="flex items-center gap-1.5 overflow-x-auto scrollbar-none pb-0.5">
            {categories.map((cat) => {
              const isActive = selectedCategory === cat;
              return (
                <button
                  key={cat}
                  type="button"
                  onClick={() => setSelectedCategory(cat)}
                  className={`min-h-[32px] px-3 rounded-full text-xs font-bold capitalize whitespace-nowrap shrink-0 inline-flex items-center transition-colors cursor-pointer ${
                    isActive
                      ? 'bg-teal-50 text-[#0F766E] border border-teal-300'
                      : 'bg-white text-slate-600 border border-slate-200'
                  }`}
                >
                  <span>{cat}</span>
                </button>
              );
            })}
          </div>
        )}

        {toastMsg && (
          <div className="text-xs font-semibold text-teal-800 bg-teal-50 border border-teal-200 px-3 py-1.5 rounded-xl flex items-center gap-1.5">
            <IonIcon icon={checkmarkCircleOutline} className="text-[#0F766E] shrink-0" />
            <span className="truncate">{toastMsg}</span>
          </div>
        )}
      </div>

      {/* Product List / Card View */}
      {isLoading && products.length === 0 ? (
        <div className="h-56 flex flex-col items-center justify-center text-slate-500 gap-2">
          <IonSpinner name="crescent" color="primary" />
          <p className="text-xs font-semibold">Memuat daftar produk...</p>
        </div>
      ) : filtered.length === 0 ? (
        <div className="py-12 px-4 text-center text-slate-400 space-y-3">
          <p className="text-xs font-bold text-slate-600">Tidak ada produk yang sesuai filter.</p>
          <IonButton
            size="small"
            color="primary"
            onClick={openCreateModal}
          >
            <IonIcon slot="start" icon={addOutline} />
            Tambah Produk
          </IonButton>
        </div>
      ) : viewMode === 'list' ? (
        <div className="sp-page-container gap-2 pb-[calc(5.5rem+env(safe-area-inset-bottom,0px))] md:pb-6">
          {filtered.map((item) => {
            const stock = Number(item.stock_available || 0);
            const isLow = stock <= 10;
            const isInactive = (item as any).is_active === false || (item as any).is_active === 0;
            const isUploading = uploadingProductId === item.product_id;

            return (
              <div
                key={item.product_variant_id}
                onClick={() => setSelectedProduct(item)}
                role="button"
                tabIndex={0}
                onKeyDown={(e) => {
                  if (e.key === 'Enter' || e.key === ' ') setSelectedProduct(item);
                }}
                className="w-full salampos-card-elevated px-3 py-2 flex items-center justify-between gap-2.5 text-left active:scale-[0.98] transition-transform cursor-pointer"
              >
                <div className="flex items-center gap-2.5 min-w-0 flex-1">
                  {/* Thumbnail + Quick Upload */}
                  <button
                    type="button"
                    onClick={(e) => {
                      e.stopPropagation();
                      triggerQuickImageUpload(item.product_id);
                    }}
                    disabled={isUploading}
                    aria-label={`Unggah foto ${item.product_name}`}
                    className={`relative w-10 h-10 rounded-[var(--radius-control)] overflow-hidden flex items-center justify-center shrink-0 ${
                      item.image_url ? '' : 'bg-teal-50/80 border border-teal-100'
                    }`}
                  >
                    {isUploading ? (
                      <IonSpinner name="crescent" className="w-4 h-4 text-[#0D9488]" />
                    ) : item.image_url ? (
                      <img
                        src={item.image_url}
                        alt={item.product_name}
                        className="w-full h-full object-cover"
                        loading="lazy"
                      />
                    ) : (
                      <span className="text-[11px] font-bold text-[#0F766E]">
                        {getInitials(item.product_name)}
                      </span>
                    )}
                    <span className="absolute bottom-0.5 right-0.5 w-3.5 h-3.5 rounded-full bg-white/90 text-[#0F766E] flex items-center justify-center shadow-2xs">
                      <IonIcon icon={cameraOutline} className="text-[9px]" />
                    </span>
                  </button>

                  <div className="min-w-0 flex-1">
                    <div className="flex items-center gap-1.5">
                      <h3 className="sp-body font-semibold text-slate-900 truncate">
                        {item.product_name}
                      </h3>
                      {isInactive && (
                        <span className="px-1.5 py-0.5 rounded bg-slate-200 text-slate-600 text-[10px] font-semibold shrink-0">
                          Nonaktif
                        </span>
                      )}
                    </div>
                    <p className="sp-secondary truncate mt-0.5">
                      {item.category || 'Umum'} • <span className="font-mono">{item.sku}</span>
                    </p>
                  </div>
                </div>

                <div className="text-right shrink-0">
                  <p className="sp-body font-bold text-[#0D9488] tabular-nums">
                    Rp {Number(item.price).toLocaleString('id-ID')}
                  </p>
                  <span
                    className={`inline-block mt-0.5 px-1.5 py-0.5 rounded-full text-[10px] font-semibold tabular-nums ${
                      isLow ? 'bg-rose-50 text-rose-700' : 'bg-emerald-50 text-emerald-800'
                    }`}
                  >
                    Stok: {stock.toLocaleString('id-ID')} {item.unit_symbol || 'Pcs'}
                  </span>
                </div>
              </div>
            );
          })}
        </div>
      ) : (
        /* Mode Kartu Produk (2 Kolom HP / 3 Kolom Tablet) */
        <div className="p-3 grid grid-cols-2 md:grid-cols-3 gap-2 pb-[calc(5.5rem+env(safe-area-inset-bottom,0px))] md:pb-6">
          {filtered.map((item) => {
            const stock = Number(item.stock_available || 0);
            const isLow = stock <= 10;
            const isInactive = (item as any).is_active === false || (item as any).is_active === 0;
            const isUploading = uploadingProductId === item.product_id;

            return (
              <div
                key={item.product_variant_id}
                onClick={() => setSelectedProduct(item)}
                role="button"
                tabIndex={0}
                onKeyDown={(e) => {
                  if (e.key === 'Enter' || e.key === ' ') setSelectedProduct(item);
                }}
                className="salampos-card-elevated overflow-hidden flex flex-col justify-between text-left active:scale-[0.98] transition-transform cursor-pointer"
              >
                {/* Foto Produk Tanpa Frame + Overlay Kategori & Stok + Tombol Tambah/Ganti Foto */}
                <div
                  className={`relative h-28 md:h-32 w-full overflow-hidden flex items-center justify-center shrink-0 ${
                    item.image_url ? '' : 'bg-teal-50/75'
                  }`}
                >
                  {item.image_url ? (
                    <img
                      src={item.image_url}
                      alt={item.product_name}
                      className="w-full h-full object-cover"
                      loading="lazy"
                    />
                  ) : (
                    <span className="text-base font-extrabold text-[#0F766E] tracking-wide">
                      {getInitials(item.product_name)}
                    </span>
                  )}
                  {item.image_url && (
                    <div className="absolute inset-x-0 top-0 h-12 bg-gradient-to-b from-black/35 via-black/10 to-transparent pointer-events-none" />
                  )}

                  <div className="absolute top-1.5 left-1.5 right-1.5 flex items-start justify-between gap-1 pointer-events-none">
                    <span className="text-[9px] font-bold uppercase px-1.5 py-0.5 rounded bg-white/90 backdrop-blur-xs text-slate-800 shadow-xs truncate max-w-[55%]">
                      {item.category || 'Umum'}
                    </span>
                    <span
                      className={`text-[9.5px] font-bold px-1.5 py-0.5 rounded tabular-nums shrink-0 shadow-xs backdrop-blur-xs ${
                        isLow ? 'bg-rose-50/95 text-rose-700 border border-rose-200' : 'bg-white/90 text-[#0F766E]'
                      }`}
                    >
                      Stok: {stock.toLocaleString('id-ID')}
                    </span>
                  </div>

                  <button
                    type="button"
                    onClick={(e) => {
                      e.stopPropagation();
                      triggerQuickImageUpload(item.product_id);
                    }}
                    disabled={isUploading}
                    aria-label={`Unggah foto ${item.product_name}`}
                    className="absolute bottom-1.5 right-1.5 px-2 py-1 rounded-lg bg-white/90 backdrop-blur-xs border border-slate-200/80 text-[10px] font-bold text-[#0F766E] flex items-center gap-1 shadow-xs active:scale-95"
                  >
                    {isUploading ? (
                      <IonSpinner name="crescent" className="w-3 h-3" />
                    ) : (
                      <>
                        <IonIcon icon={cameraOutline} className="text-xs" />
                        <span>{item.image_url ? 'Ganti' : 'Foto'}</span>
                      </>
                    )}
                  </button>

                  {isInactive && (
                    <span className="absolute bottom-1.5 left-1.5 px-1.5 py-0.5 rounded bg-slate-800/80 text-white text-[9px] font-bold">
                      Nonaktif
                    </span>
                  )}
                </div>

                <div className="p-2.5 flex-1 flex flex-col justify-between">
                  <div>
                    <h3 className="text-xs font-bold text-slate-900 line-clamp-2 leading-snug">
                      {item.product_name}
                    </h3>
                    <p className="text-[10px] font-mono text-slate-400 mt-0.5 truncate">
                      {item.sku}
                    </p>
                  </div>

                  <div className="mt-2 pt-2 border-t border-slate-100 flex items-center justify-between">
                    <div>
                      <span className="text-[13px] font-extrabold text-[#0F766E] tabular-nums">
                        Rp {Number(item.price).toLocaleString('id-ID')}
                      </span>
                      <span className="text-[10px] text-slate-500 ml-0.5">
                        /{item.unit_symbol || 'Pcs'}
                      </span>
                    </div>
                  </div>
                </div>
              </div>
            );
          })}
        </div>
      )}

      {/* Filter Bottom Sheet */}
      <IonModal
        isOpen={isFilterModalOpen}
        onDidDismiss={() => setIsFilterModalOpen(false)}
        initialBreakpoint={0.5}
        breakpoints={[0, 0.5, 0.75]}
      >
        <IonHeader className="salampos-sheet-header">
          <div className="pt-2.5 pb-1 flex justify-center bg-white">
            <div className="w-10 h-1.5 rounded-full bg-slate-300" />
          </div>
          <IonToolbar className="salampos-sheet-toolbar">
            <IonTitle className="text-sm font-extrabold text-slate-900">Filter Produk</IonTitle>
            <IonButtons slot="end">
              <IonButton onClick={() => setIsFilterModalOpen(false)}>
                <IonIcon slot="icon-only" icon={closeOutline} />
              </IonButton>
            </IonButtons>
          </IonToolbar>
        </IonHeader>
        <IonContent>
          <div className="p-4 space-y-4">
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1.5">Status Produk</label>
              <div className="flex items-center gap-1.5 overflow-x-auto scrollbar-none pb-0.5">
                {[
                  { id: 'all' as const, label: 'Semua' },
                  { id: 'active' as const, label: 'Aktif' },
                  { id: 'low_stock' as const, label: 'Stok Menipis' },
                ].map((opt) => {
                  const isActive = statusFilter === opt.id;
                  return (
                    <button
                      key={opt.id}
                      type="button"
                      onClick={() => setStatusFilter(opt.id)}
                      className={`min-h-[32px] px-3 rounded-full text-xs font-bold whitespace-nowrap shrink-0 inline-flex items-center transition-colors cursor-pointer ${
                        isActive
                          ? 'bg-teal-50 text-[#0F766E] border border-teal-300'
                          : 'bg-white text-slate-600 border border-slate-200'
                      }`}
                    >
                      <span>{opt.label}</span>
                    </button>
                  );
                })}
              </div>
            </div>

            {branches.length > 0 && (
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1.5">Cabang</label>
                <select
                  value={selectedBranchId}
                  onChange={(e) => setSelectedBranchId(Number(e.target.value))}
                  className="w-full min-h-[40px] px-3 rounded-xl border border-slate-200 bg-white text-xs font-semibold"
                >
                  <option value={0}>Semua Cabang</option>
                  {branches.map((b) => (
                    <option key={b.id} value={b.id}>
                      {b.name}
                    </option>
                  ))}
                </select>
              </div>
            )}

            <IonButton
              expand="block"
              color="primary"
              onClick={() => setIsFilterModalOpen(false)}
              className="min-h-[48px] font-bold"
            >
              Terapkan Filter
            </IonButton>
          </div>
        </IonContent>
      </IonModal>

      {/* Product Detail Sheet (dengan Upload / Ganti Foto, Edit, Aktif/Nonaktif, Hapus) */}
      <IonModal
        isOpen={Boolean(selectedProduct)}
        onDidDismiss={() => {
          setSelectedProduct(null);
          setConfirmDeleteOpen(false);
          setDetailError(null);
        }}
        initialBreakpoint={0.72}
        breakpoints={[0, 0.72, 0.92]}
      >
        <IonHeader className="salampos-sheet-header">
          <div className="pt-2.5 pb-1 flex justify-center bg-white">
            <div className="w-10 h-1.5 rounded-full bg-slate-300" />
          </div>
          <IonToolbar className="salampos-sheet-toolbar">
            <IonTitle className="text-sm font-extrabold text-slate-900">Detail Produk</IonTitle>
            <IonButtons slot="end">
              <IonButton
                onClick={() => {
                  setSelectedProduct(null);
                  setConfirmDeleteOpen(false);
                  setDetailError(null);
                }}
              >
                Tutup
              </IonButton>
            </IonButtons>
          </IonToolbar>
        </IonHeader>
        <IonContent>
          {selectedProduct && (() => {
            const isProductActive =
              (selectedProduct as any).is_active !== false &&
              (selectedProduct as any).is_active !== 0;

            return (
              <div className="pb-6">
                {/* Foto Produk + Tombol Tambah/Ganti Foto */}
                <div className="px-4 pt-3 pb-2 flex items-center gap-3.5">
                  <div className="w-20 h-20 rounded-2xl bg-teal-50 border border-teal-100 overflow-hidden flex items-center justify-center shrink-0">
                    {selectedProduct.image_url ? (
                      <img
                        src={selectedProduct.image_url}
                        alt={selectedProduct.product_name}
                        className="w-full h-full object-cover"
                      />
                    ) : (
                      <span className="text-lg font-extrabold text-[#0F766E]">
                        {getInitials(selectedProduct.product_name)}
                      </span>
                    )}
                  </div>
                  <div className="flex-1 min-w-0 space-y-2">
                    <div className="flex items-start gap-1.5">
                      <h3 className="text-sm font-extrabold text-slate-900 leading-snug line-clamp-2 flex-1">
                        {selectedProduct.product_name}
                      </h3>
                      <span
                        className={`px-2 py-0.5 rounded-full text-[10px] font-bold shrink-0 ${
                          isProductActive
                            ? 'bg-emerald-50 text-emerald-700'
                            : 'bg-slate-200 text-slate-600'
                        }`}
                      >
                        {isProductActive ? 'Aktif' : 'Nonaktif'}
                      </span>
                    </div>
                    <button
                      type="button"
                      onClick={() => triggerQuickImageUpload(selectedProduct.product_id)}
                      disabled={uploadingProductId === selectedProduct.product_id}
                      className="min-h-[38px] px-3 py-1.5 rounded-xl bg-teal-50 border border-teal-200 text-xs font-bold text-[#0F766E] inline-flex items-center gap-1.5 active:scale-95 transition-transform"
                    >
                      {uploadingProductId === selectedProduct.product_id ? (
                        <>
                          <IonSpinner name="crescent" className="w-3.5 h-3.5" />
                          <span>Mengunggah...</span>
                        </>
                      ) : (
                        <>
                          <IonIcon icon={cameraOutline} className="text-sm" />
                          <span>{selectedProduct.image_url ? 'Ganti Foto Produk' : 'Tambah Foto Produk'}</span>
                        </>
                      )}
                    </button>
                  </div>
                </div>

                {detailError && (
                  <div className="mx-4 mt-2 p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs font-bold text-rose-700">
                    {detailError}
                  </div>
                )}

                <IonList lines="inset" className="py-1">
                  <IonItem>
                    <IonLabel>
                      <p className="text-[11px] text-slate-400">SKU & Barcode</p>
                      <p className="text-xs font-mono font-bold text-slate-700">
                        {selectedProduct.sku} • {selectedProduct.barcode || '-'}
                      </p>
                    </IonLabel>
                  </IonItem>
                  <IonItem>
                    <IonLabel>
                      <p className="text-[11px] text-slate-400">Harga Jual</p>
                      <p className="text-sm font-black text-[#0D9488] tabular-nums">
                        Rp {Number(selectedProduct.price).toLocaleString('id-ID')} /{' '}
                        {selectedProduct.unit_symbol || 'Pcs'}
                      </p>
                    </IonLabel>
                  </IonItem>
                  <IonItem>
                    <IonLabel>
                      <p className="text-[11px] text-slate-400">Stok Tersedia</p>
                      <p className="text-sm font-bold text-slate-900 tabular-nums">
                        {Number(selectedProduct.stock_available || 0).toLocaleString('id-ID')}{' '}
                        {selectedProduct.unit_symbol || 'Pcs'}
                      </p>
                    </IonLabel>
                  </IonItem>
                </IonList>

                {/* Aksi Manajemen: Edit, Aktif/Nonaktif, Hapus */}
                <div className="px-4 pt-3 space-y-2.5">
                  <div className="grid grid-cols-3 gap-2">
                    <button
                      type="button"
                      onClick={() => openEditModal(selectedProduct)}
                      className="min-h-[44px] px-2 rounded-xl bg-teal-50 border border-teal-200 text-xs font-extrabold text-[#0F766E] flex items-center justify-center gap-1.5 active:scale-95 transition-transform"
                    >
                      <IonIcon icon={createOutline} className="text-base" />
                      <span>Edit</span>
                    </button>

                    <button
                      type="button"
                      onClick={() => void handleToggleProductStatus(selectedProduct)}
                      disabled={isTogglingStatus}
                      className={`min-h-[44px] px-2 rounded-xl border text-xs font-extrabold flex items-center justify-center gap-1.5 active:scale-95 transition-transform ${
                        isProductActive
                          ? 'bg-amber-50 border-amber-200 text-amber-800'
                          : 'bg-emerald-50 border-emerald-200 text-emerald-700'
                      }`}
                    >
                      {isTogglingStatus ? (
                        <IonSpinner name="crescent" className="w-4 h-4" />
                      ) : (
                        <>
                          <IonIcon icon={powerOutline} className="text-base" />
                          <span>{isProductActive ? 'Nonaktif' : 'Aktifkan'}</span>
                        </>
                      )}
                    </button>

                    <button
                      type="button"
                      onClick={() => {
                        setDetailError(null);
                        setConfirmDeleteOpen((prev) => !prev);
                      }}
                      className="min-h-[44px] px-2 rounded-xl bg-rose-50 border border-rose-200 text-xs font-extrabold text-rose-700 flex items-center justify-center gap-1.5 active:scale-95 transition-transform"
                    >
                      <IonIcon icon={trashOutline} className="text-base" />
                      <span>Hapus</span>
                    </button>
                  </div>

                  {confirmDeleteOpen && (
                    <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 space-y-2">
                      <p className="text-xs font-bold text-rose-800">
                        Hapus produk "{selectedProduct.product_name}"? Produk yang sudah memiliki riwayat transaksi otomatis ditolak dan disarankan untuk dinonaktifkan.
                      </p>
                      <div className="flex items-center justify-end gap-2">
                        <button
                          type="button"
                          onClick={() => setConfirmDeleteOpen(false)}
                          className="min-h-[36px] px-3 rounded-lg bg-white border border-slate-200 text-xs font-bold text-slate-700"
                        >
                          Batal
                        </button>
                        <button
                          type="button"
                          disabled={isDeletingProduct}
                          onClick={() => void handleDeleteProduct(selectedProduct)}
                          className="min-h-[36px] px-3 rounded-lg bg-rose-600 text-white text-xs font-extrabold flex items-center gap-1.5"
                        >
                          {isDeletingProduct ? 'Menghapus...' : 'Ya, Hapus'}
                        </button>
                      </div>
                    </div>
                  )}
                </div>
              </div>
            );
          })()}
        </IonContent>
      </IonModal>

      {/* Modal Formulir Produk Terpadu (Tambah & Edit Produk) */}
      <IonModal
        isOpen={isProductFormOpen}
        onDidDismiss={() => {
          setIsProductFormOpen(false);
          setEditingProduct(null);
        }}
        initialBreakpoint={0.92}
        breakpoints={[0, 0.92, 1]}
      >
        <IonHeader className="salampos-sheet-header">
          <div className="pt-2.5 pb-1 flex justify-center bg-white">
            <div className="w-10 h-1.5 rounded-full bg-slate-300" />
          </div>
          <IonToolbar className="salampos-sheet-toolbar">
            <IonTitle className="text-sm font-extrabold text-slate-900">
              {editingProduct ? 'Edit Produk' : 'Tambah Produk'}
            </IonTitle>
            <IonButtons slot="end">
              <IonButton
                onClick={() => {
                  setIsProductFormOpen(false);
                  setEditingProduct(null);
                }}
              >
                Tutup
              </IonButton>
            </IonButtons>
          </IonToolbar>
        </IonHeader>

        <IonContent>
          <form onSubmit={handleSaveProductForm} className="p-4 space-y-3.5 pb-8">
            {formError && (
              <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs font-bold text-rose-700">
                {formError}
              </div>
            )}

            {/* Foto Produk */}
            <div className="flex items-center gap-3 p-3 rounded-2xl bg-slate-50 border border-slate-200">
              <div className="w-16 h-16 rounded-xl bg-white border border-slate-200 overflow-hidden flex items-center justify-center shrink-0">
                {newImagePreview ? (
                  <img src={newImagePreview} alt="Preview" className="w-full h-full object-cover" />
                ) : (
                  <IonIcon icon={imageOutline} className="text-2xl text-slate-400" />
                )}
              </div>
              <div className="flex-1 min-w-0 space-y-1.5">
                <p className="text-xs font-bold text-slate-800">Foto Produk (Opsional)</p>
                <div className="flex items-center gap-2 flex-wrap">
                  <label className="min-h-[36px] px-3 py-1.5 rounded-xl bg-teal-50 border border-teal-200 text-xs font-bold text-[#0F766E] inline-flex items-center gap-1.5 cursor-pointer">
                    <IonIcon icon={cameraOutline} />
                    <span>{newImagePreview ? 'Ganti Foto' : 'Pilih / Ambil Foto'}</span>
                    <input
                      type="file"
                      accept="image/jpeg,image/png,image/webp"
                      className="hidden"
                      onChange={(e) => {
                        const file = e.target.files?.[0] || null;
                        setNewImageFile(file);
                        setNewImagePreview(
                          file ? URL.createObjectURL(file) : editingProduct?.image_url || null
                        );
                      }}
                    />
                  </label>
                  {newImageFile && (
                    <button
                      type="button"
                      onClick={() => {
                        setNewImageFile(null);
                        setNewImagePreview(editingProduct?.image_url || null);
                      }}
                      className="text-xs font-bold text-rose-600"
                    >
                      Batal Ganti
                    </button>
                  )}
                </div>
              </div>
            </div>

            {/* Nama Produk */}
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">
                Nama Produk <span className="text-rose-500">*</span>
              </label>
              <input
                type="text"
                required
                value={newName}
                onChange={(e) => setNewName(e.target.value)}
                placeholder="Contoh: Kopi Arabika 250gr"
                className="w-full min-h-[40px] px-3 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-900 focus:outline-none focus:border-[#0D9488]"
              />
            </div>

            {/* Barcode + Kamera Pemindai */}
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">
                Barcode Produk
              </label>
              <div className="flex items-center gap-2">
                <input
                  type="text"
                  value={newBarcode}
                  onChange={(e) => setNewBarcode(e.target.value)}
                  placeholder="Scan atau ketik barcode..."
                  className="flex-1 min-w-0 min-h-[40px] px-3 rounded-xl border border-slate-200 bg-white text-xs font-mono font-semibold text-slate-900 focus:outline-none focus:border-[#0D9488]"
                />
                <button
                  type="button"
                  onClick={() => setCameraTarget('form_barcode')}
                  aria-label="Scan barcode produk dengan kamera"
                  title="Scan barcode dengan kamera"
                  className="w-10 h-10 rounded-xl bg-teal-50 border border-teal-200 text-[#0F766E] flex items-center justify-center shrink-0 active:scale-95 transition-transform"
                >
                  <IonIcon icon={cameraOutline} className="text-lg" />
                </button>
              </div>
            </div>

            {/* Harga Jual & Harga Modal */}
            <div className="grid grid-cols-2 gap-2.5">
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  Harga Jual (Rp) <span className="text-rose-500">*</span>
                </label>
                <input
                  type="text"
                  inputMode="numeric"
                  required
                  value={newPriceText}
                  onChange={(e) => setNewPriceText(formatRibuan(e.target.value))}
                  placeholder="0"
                  className="w-full min-h-[40px] px-3 rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-900 tabular-nums focus:outline-none focus:border-[#0D9488]"
                />
              </div>
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  {editingProduct ? 'Harga Modal (HPP)' : 'Harga Modal (Rp)'}
                </label>
                <input
                  type="text"
                  inputMode="numeric"
                  disabled={Boolean(editingProduct)}
                  value={newCostText}
                  onChange={(e) => setNewCostText(formatRibuan(e.target.value))}
                  placeholder="0"
                  className={`w-full min-h-[40px] px-3 rounded-xl border border-slate-200 text-xs font-bold tabular-nums focus:outline-none ${
                    editingProduct
                      ? 'bg-slate-100 text-slate-500 cursor-not-allowed'
                      : 'bg-white text-slate-900 focus:border-[#0D9488]'
                  }`}
                />
              </div>
            </div>

            {/* Kategori & Satuan */}
            <div className="grid grid-cols-2 gap-2.5">
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Kategori</label>
                <select
                  value={newCategoryId}
                  onChange={(e) => setNewCategoryId(e.target.value)}
                  className="w-full min-h-[40px] px-3 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-800"
                >
                  <option value="">Umum</option>
                  {categoriesOpt.map((cat) => (
                    <option key={cat.id} value={String(cat.id)}>
                      {cat.name}
                    </option>
                  ))}
                </select>
              </div>
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Satuan Dasar</label>
                <select
                  value={newUnitId}
                  onChange={(e) => setNewUnitId(e.target.value)}
                  className="w-full min-h-[40px] px-3 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-800"
                >
                  {unitsOpt.length === 0 && <option value="">Pcs</option>}
                  {unitsOpt.map((u) => (
                    <option key={u.id} value={String(u.id)}>
                      {u.unit_name} ({u.unit_symbol})
                    </option>
                  ))}
                </select>
              </div>
            </div>

            {/* SKU & Stok */}
            <div className="grid grid-cols-2 gap-2.5">
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">SKU (Opsional)</label>
                <input
                  type="text"
                  value={newSku}
                  onChange={(e) => setNewSku(e.target.value)}
                  placeholder="Otomatis jika kosong"
                  className="w-full min-h-[40px] px-3 rounded-xl border border-slate-200 bg-white text-xs font-mono font-semibold text-slate-900 focus:outline-none focus:border-[#0D9488]"
                />
              </div>
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  {editingProduct ? 'Stok Saat Ini' : 'Stok Awal'}
                </label>
                <input
                  type="text"
                  inputMode="numeric"
                  disabled={Boolean(editingProduct)}
                  value={newStockText}
                  onChange={(e) => setNewStockText(formatRibuan(e.target.value))}
                  placeholder="0"
                  className={`w-full min-h-[40px] px-3 rounded-xl border border-slate-200 text-xs font-bold tabular-nums focus:outline-none ${
                    editingProduct
                      ? 'bg-slate-100 text-slate-500 cursor-not-allowed'
                      : 'bg-white text-slate-900 focus:border-[#0D9488]'
                  }`}
                />
              </div>
            </div>

            <button
              type="submit"
              disabled={isSavingProduct}
              className="w-full min-h-[48px] rounded-xl bg-[#0D9488] hover:bg-[#0F766E] text-white text-sm font-extrabold flex items-center justify-center gap-2 shadow-sm disabled:opacity-60 active:scale-[0.98] transition-all"
            >
              {isSavingProduct ? (
                <>
                  <IonSpinner name="crescent" className="w-4 h-4 text-white" />
                  <span>{editingProduct ? 'Menyimpan Perubahan...' : 'Menyimpan Produk...'}</span>
                </>
              ) : (
                <span>{editingProduct ? 'Simpan Perubahan' : 'Simpan Produk'}</span>
              )}
            </button>
          </form>
        </IonContent>
      </IonModal>

      {/* Camera Barcode Scanner (untuk pencarian produk & field barcode formulir) */}
      <IonicCameraScannerModal
        isOpen={cameraTarget !== null}
        onDismiss={() => setCameraTarget(null)}
        onBarcodeDetected={(code) => {
          if (cameraTarget === 'form_barcode') {
            setNewBarcode(code);
          } else {
            setSearchQuery(code);
          }
          setCameraTarget(null);
        }}
      />
    </IonContent>
  );
};
