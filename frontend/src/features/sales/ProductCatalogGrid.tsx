import React, { useState, useEffect, useMemo, useRef } from 'react';
import { usePosStore } from '../../stores/usePosStore';
import { useExperience } from '../../hooks/useExperience';
import {
  Search,
  Barcode,
  Plus,
  Check,
  RefreshCw,
  AlertCircle,
  Package,
  LayoutGrid,
  List,
  X,
} from 'lucide-react';
import { catalogService } from '../../services/api/catalogService';
import type { OfflineProduct } from '../../services/storage/offlineDb';

export const ProductCatalogGrid: React.FC = () => {
  const {
    addItem,
    selectedCategory,
    setSelectedCategory,
    showProductPhotos,
    catalogViewMode,
    setCatalogViewMode,
    lastSale,
    activeBranchId,
    activeWarehouseId,
    customerId,
    allowNegativeStock,
    stockWarning,
    setStockWarning,
    reconcileCartWithCatalog,
  } = usePosStore();
  const { mode: experienceMode } = useExperience();
  const isSimpleMode = experienceMode === 'simple';
  const lastProcessedInvoiceRef = useRef<string | null>(null);
  const [products, setProducts] = useState<OfflineProduct[]>([]);
  const [searchQuery, setSearchQuery] = useState('');
  const [scanNotification, setScanNotification] = useState<string | null>(null);
  const [isLoading, setIsLoading] = useState(false);
  const [isSyncing, setIsSyncing] = useState(false);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);

  const loadProducts = async (forceRefresh = false) => {
    setErrorMessage(null);
    let hasCached = false;

    if (!forceRefresh) {
      const cached = await catalogService.getCachedPosProducts();
      if (cached.length > 0) {
        setProducts(cached);
        hasCached = true;
      }
    }

    if (!hasCached) {
      setIsLoading(true);
    } else {
      setIsSyncing(true);
    }

    try {
      const items = await catalogService.syncPosProducts(
        activeBranchId && activeBranchId > 0 ? activeBranchId : undefined,
        activeWarehouseId,
        customerId
      );
      if (items && items.length > 0) {
        setProducts(items);
        reconcileCartWithCatalog(items);
      } else if (!hasCached) {
        setProducts([]);
      }
    } catch (e: any) {
      console.warn('[ProductCatalogGrid] Gagal menyinkronkan produk:', e);
      if (!hasCached) {
        setErrorMessage(e.message || 'Gagal memuat data produk dari server atau cache lokal.');
      }
    } finally {
      setIsLoading(false);
      setIsSyncing(false);
    }
  };

  useEffect(() => {
    loadProducts(true);
  }, [activeBranchId, activeWarehouseId, customerId]);

  useEffect(() => {
    if (!lastSale?.invoice_number) return;
    if (lastProcessedInvoiceRef.current === lastSale.invoice_number) return;
    lastProcessedInvoiceRef.current = lastSale.invoice_number;

    const soldItems: any[] = Array.isArray(lastSale.items) ? lastSale.items : [];
    if (soldItems.length > 0) {
      const deductedByVariant = new Map<number, number>();
      for (const item of soldItems) {
        const variantId = Number(item.product_variant_id);
        const qty = Number(item.quantity || 0) * Number(item.conversion_factor || 1);
        if (variantId > 0 && qty > 0) {
          deductedByVariant.set(variantId, (deductedByVariant.get(variantId) || 0) + qty);
        }
      }
      if (deductedByVariant.size > 0) {
        setProducts((prev) =>
          prev.map((p) => {
            const deducted = deductedByVariant.get(Number(p.product_variant_id)) || 0;
            if (deducted <= 0) return p;
            return {
              ...p,
              stock_available: Math.max(0, Number(p.stock_available ?? 0) - deducted),
            };
          })
        );
      }
    }

    if (typeof window !== 'undefined' && window.navigator.onLine) {
      loadProducts(true);
    }
  }, [lastSale]);

  const categories = useMemo(
    () => ['Semua', ...Array.from(new Set(products.map((i) => i.category || 'Umum')))],
    [products]
  );

  const filteredProducts = useMemo(() => {
    const query = searchQuery.toLowerCase().trim();
    return products.filter((product) => {
      const matchesCategory = selectedCategory === 'Semua' || product.category === selectedCategory;
      if (!query) return matchesCategory;
      const matchesSearch =
        product.product_name.toLowerCase().includes(query) ||
        product.sku.toLowerCase().includes(query) ||
        product.barcode.includes(query);
      return matchesCategory && matchesSearch;
    });
  }, [products, selectedCategory, searchQuery]);

  const handleBarcodeSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!searchQuery) return;

    const query = searchQuery.trim();
    const startTime = performance.now();

    // Fast IndexedDB barcode lookup
    const found = await catalogService.lookupLocalBarcode(
      query,
      activeBranchId && activeBranchId > 0 ? activeBranchId : undefined,
      activeWarehouseId,
      customerId
    );
    const duration = (performance.now() - startTime).toFixed(1);

    if (found) {
      const result = addItem({
        product_id: found.product_id,
        product_variant_id: found.product_variant_id,
        product_name: found.product_name,
        variant_name: found.variant_name,
        sku: found.sku,
        barcode: found.barcode,
        price: Number(found.price),
        stock_available: Number(found.stock_available),
        category: found.category,
        base_unit_id: found.base_unit_id,
        base_unit_name: found.base_unit_name,
        base_unit_symbol: found.base_unit_symbol,
        unit_symbol: found.unit_symbol,
        unit_conversions: found.unit_conversions,
        selected_unit_id: found.selected_unit_id,
      });
      if (result.ok) {
        setScanNotification(`[${duration}ms] "${found.product_name}" ditambahkan ke keranjang.`);
      } else {
        setScanNotification(`[${duration}ms] ${result.reason || 'Stok tidak mencukupi.'}`);
      }
    } else {
      setScanNotification(`[${duration}ms] Barcode "${query}" tidak ditemukan.`);
    }

    setSearchQuery('');
    setTimeout(() => setScanNotification(null), 3000);
  };

  const handleAddProduct = (product: OfflineProduct) => {
    addItem({
      product_id: product.product_id,
      product_variant_id: product.product_variant_id,
      product_name: product.product_name,
      variant_name: product.variant_name,
      sku: product.sku,
      barcode: product.barcode,
      price: Number(product.price),
      stock_available: Number(product.stock_available),
      category: product.category,
      base_unit_id: product.base_unit_id,
      base_unit_name: product.base_unit_name,
      base_unit_symbol: product.base_unit_symbol,
      unit_symbol: product.unit_symbol,
      unit_conversions: product.unit_conversions,
    });
  };

  const renderProductThumb = (product: OfflineProduct, sizeClass: string, frameless = false) => {
    if (product.image_url) {
      return (
        <img
          src={product.image_url}
          alt={product.product_name}
          loading="lazy"
          className={`${sizeClass} object-cover shrink-0 ${frameless ? '' : 'rounded-lg'}`}
        />
      );
    }

    const initials = product.product_name
      .split(' ')
      .slice(0, 2)
      .map((w) => w[0])
      .join('')
      .toUpperCase();

    return (
      <div
        className={`${sizeClass} ${
          frameless
            ? 'bg-teal-50/70 text-[#0F766E]'
            : 'rounded-lg bg-teal-50 border border-teal-100 text-[#0F766E]'
        } flex items-center justify-center font-extrabold text-xs shrink-0`}
      >
        {initials || <Package className="w-4 h-4" />}
      </div>
    );
  };

  return (
    <div className="flex-1 flex flex-col h-full bg-slate-50 p-4 sm:p-6 overflow-hidden">
      {/* Search & Scanner Input + View Mode Switcher */}
      <div className="mb-4">
        <div className="flex items-center gap-2.5">
          <form onSubmit={handleBarcodeSubmit} className="relative flex items-center flex-1 min-w-0">
            <div className="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
              <Barcode className="w-5 h-5 text-[#0D9488]" />
            </div>
            <input
              id="pos-search-input"
              type="text"
              value={searchQuery}
              onChange={(e) => setSearchQuery(e.target.value)}
              placeholder={
                isSimpleMode
                  ? 'Cari barang / scan barcode...'
                  : 'Cari produk, SKU, atau scan [F2]...'
              }
              className={`w-full h-[44px] sm:h-[46px] pl-10 sm:pl-11 ${
                searchQuery ? 'pr-28 sm:pr-36' : 'pr-20 sm:pr-28'
              } bg-white border border-slate-300 rounded-xl text-xs sm:text-sm focus:outline-none focus:ring-2 focus:ring-[#0D9488] focus:border-[#0D9488] shadow-2xs font-medium`}
              autoFocus
            />
            <div className="absolute right-2 flex items-center space-x-1">
              {searchQuery && (
                <button
                  type="button"
                  onClick={() => {
                    setSearchQuery('');
                    document.getElementById('pos-search-input')?.focus();
                  }}
                  title="Hapus Pencarian"
                  aria-label="Hapus pencarian"
                  className="p-2 text-slate-400 hover:text-rose-600 rounded-lg transition-colors cursor-pointer"
                >
                  <X className="w-4 h-4" />
                </button>
              )}
              <button
                type="button"
                onClick={() => loadProducts(true)}
                title="Perbarui Katalog dari Server/Cache"
                className="p-2 text-slate-400 hover:text-[#0D9488] rounded-lg transition-colors cursor-pointer"
                aria-label="Segarkan katalog produk"
              >
                <RefreshCw className={`w-4 h-4 ${isLoading || isSyncing ? 'animate-spin text-[#0D9488]' : ''}`} />
              </button>
              <button
                type="submit"
                aria-label="Cari produk"
                className="px-2.5 sm:px-3 py-1.5 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-lg text-xs font-bold shadow-2xs flex items-center space-x-1 transition-colors cursor-pointer"
              >
                <Search className="w-3.5 h-3.5" />
                <span className="hidden sm:inline">Cari</span>
              </button>
            </div>
          </form>

          {/* Compact Card / List Icon Toggle */}
          <div
            className="h-[46px] inline-flex items-center bg-white border border-slate-300 rounded-xl p-1 gap-1 shrink-0 shadow-2xs"
            role="group"
            aria-label="Mode tampilan katalog"
          >
            <button
              type="button"
              onClick={() => setCatalogViewMode('card')}
              title="Mode Standar (Kartu)"
              aria-label="Mode Standar (Kartu)"
              className={`h-9 w-9 rounded-lg inline-flex items-center justify-center transition-all cursor-pointer ${
                catalogViewMode === 'card'
                  ? 'bg-[#0D9488] text-white shadow-2xs'
                  : 'text-slate-500 hover:text-slate-900 hover:bg-slate-100'
              }`}
            >
              <LayoutGrid className="w-4 h-4" />
            </button>
            <button
              type="button"
              onClick={() => setCatalogViewMode('list')}
              title="Mode Cepat (Daftar)"
              aria-label="Mode Cepat (Daftar)"
              className={`h-9 w-9 rounded-lg inline-flex items-center justify-center transition-all cursor-pointer ${
                catalogViewMode === 'list'
                  ? 'bg-[#0D9488] text-white shadow-2xs'
                  : 'text-slate-500 hover:text-slate-900 hover:bg-slate-100'
              }`}
            >
              <List className="w-4 h-4" />
            </button>
          </div>
        </div>

        {scanNotification && (
          <div className="mt-2 text-xs font-semibold text-teal-800 bg-teal-50 border border-teal-200 px-3 py-1.5 rounded-lg flex items-center space-x-1.5 animate-fade-in">
            <Check className="w-3.5 h-3.5 text-[#0F766E]" />
            <span>{scanNotification}</span>
          </div>
        )}
        {stockWarning && (
          <div
            role="alert"
            className="mt-2 text-xs font-semibold text-amber-900 bg-amber-50 border border-amber-200 px-3 py-1.5 rounded-lg flex items-center justify-between gap-2 animate-fade-in"
          >
            <div className="flex items-center space-x-1.5">
              <AlertCircle className="w-3.5 h-3.5 text-amber-600 shrink-0" />
              <span>{stockWarning}</span>
            </div>
            <button
              type="button"
              onClick={() => setStockWarning(null)}
              className="text-amber-700 hover:text-amber-900 cursor-pointer"
              aria-label="Tutup peringatan stok"
            >
              <X className="w-3.5 h-3.5" />
            </button>
          </div>
        )}
      </div>

      {/* Category Pills Filter */}
      {categories.length > 1 && (
        <div className="flex items-center gap-2 overflow-x-auto scrollbar-none mb-4">
          {categories.map((cat) => (
            <button
              key={cat}
              type="button"
              onClick={() => setSelectedCategory(cat)}
              className={`h-9 px-4 rounded-xl text-xs font-bold whitespace-nowrap inline-flex items-center transition-all cursor-pointer shrink-0 ${
                selectedCategory === cat
                  ? 'bg-[#0F766E] text-white shadow-2xs border border-[#0F766E]'
                  : 'bg-white text-slate-700 hover:bg-slate-100 border border-slate-200'
              }`}
            >
              {cat}
            </button>
          ))}
        </div>
      )}

      {/* Products Grid */}
      <div className="flex-1 overflow-y-auto pr-1">
        {isLoading ? (
          <div className="h-64 flex flex-col items-center justify-center text-slate-500 space-y-2">
            <div className="w-8 h-8 border-3 border-[#0F766E] border-t-transparent rounded-full animate-spin"></div>
            <p className="text-xs font-semibold">Memuat katalog produk...</p>
          </div>
        ) : errorMessage ? (
          <div className="h-64 flex flex-col items-center justify-center text-rose-700 p-6 bg-rose-50/50 border border-rose-200 rounded-2xl text-center space-y-3">
            <AlertCircle className="w-8 h-8 text-rose-500" />
            <p className="text-xs font-bold">{errorMessage}</p>
            <button
              type="button"
              onClick={() => loadProducts(true)}
              className="px-4 py-2 bg-[#0F766E] text-white text-xs font-bold rounded-xl shadow-xs hover:bg-[#0D9488] transition-colors cursor-pointer"
            >
              Coba Muat Ulang
            </button>
          </div>
        ) : filteredProducts.length > 0 ? (
          catalogViewMode === 'list' ? (
            <div className="bg-white border border-slate-200 rounded-2xl divide-y divide-slate-100 overflow-hidden">
              {filteredProducts.map((product) => {
                const stock = Number(product.stock_available);
                const isLowStock = stock <= 10 && stock > 0;
                const isOutOfStock = stock <= 0;

                return (
                  <button
                    key={product.product_variant_id}
                    type="button"
                    onClick={() => handleAddProduct(product)}
                    aria-label={`Pilih ${product.product_name}, harga Rp ${Number(product.price).toLocaleString('id-ID')}, stok ${stock}`}
                    className={`w-full min-h-[56px] px-4 py-2.5 flex items-center justify-between gap-3 transition-colors cursor-pointer group text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[#0F766E] ${
                      isOutOfStock && !allowNegativeStock
                        ? 'opacity-60 bg-slate-50/70 hover:bg-rose-50/30'
                        : 'hover:bg-teal-50/40'
                    }`}
                  >
                    <div className="flex items-center gap-3 min-w-0 flex-1">
                      {showProductPhotos && renderProductThumb(product, 'w-10 h-10')}
                      <div className="min-w-0 flex-1">
                        <div className="flex items-center gap-2">
                          <h4 className="text-sm font-bold text-slate-800 truncate group-hover:text-[#0F766E] transition-colors">
                            {product.product_name}
                          </h4>
                          {product.variant_name && (
                            <span className="text-[11px] text-slate-500 truncate hidden sm:inline">
                              • {product.variant_name}
                            </span>
                          )}
                        </div>
                        <div className="flex items-center gap-2 mt-0.5 text-[11px] text-slate-500">
                          {!isSimpleMode && (
                            <>
                              <span className="font-mono">{product.sku}</span>
                              <span>•</span>
                            </>
                          )}
                          <span className="truncate">{product.category || 'Umum'}</span>
                        </div>
                      </div>
                    </div>

                    <div className="flex items-center gap-3 shrink-0">
                      <span
                        className={`text-[11px] font-bold px-2 py-0.5 rounded-md tabular-nums ${
                          isOutOfStock
                            ? 'bg-rose-100 text-rose-800 border border-rose-200'
                            : isLowStock
                            ? 'bg-amber-50 text-amber-800 border border-amber-200'
                            : 'bg-teal-50 text-[#0F766E]'
                        }`}
                      >
                        {isOutOfStock ? 'Habis' : `Stok: ${Number(stock).toLocaleString('id-ID')}`}
                      </span>

                      <div className="text-right min-w-[95px]">
                        <span className="text-[13px] font-bold text-[#0F766E] tabular-nums whitespace-nowrap">
                          Rp {Number(product.price).toLocaleString('id-ID')}
                        </span>
                        <span className="text-[11px] font-medium text-slate-400 ml-1">
                          /{product.unit_symbol || 'Pcs'}
                        </span>
                      </div>

                      <div className="w-8 h-8 rounded-lg bg-teal-50 group-hover:bg-[#0D9488] text-[#0D9488] group-hover:text-white flex items-center justify-center transition-colors shrink-0">
                        <Plus className="w-4 h-4" />
                      </div>
                    </div>
                  </button>
                );
              })}
            </div>
          ) : (
            <div className="grid grid-cols-2 sm:grid-cols-[repeat(auto-fill,minmax(160px,1fr))] lg:grid-cols-[repeat(auto-fill,minmax(175px,1fr))] gap-2.5 sm:gap-3.5">
              {filteredProducts.map((product) => {
                const stock = Number(product.stock_available);
                const isLowStock = stock <= 10 && stock > 0;
                const isOutOfStock = stock <= 0;

                return (
                  <button
                    key={product.product_variant_id}
                    type="button"
                    onClick={() => handleAddProduct(product)}
                    aria-label={`Pilih ${product.product_name}, harga Rp ${Number(product.price).toLocaleString('id-ID')}, stok ${stock}`}
                    className={`bg-white border border-slate-200 rounded-2xl overflow-hidden flex flex-col justify-between transition-all cursor-pointer group text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0F766E] ${
                      isOutOfStock && !allowNegativeStock
                        ? 'opacity-60 hover:border-rose-300'
                        : 'hover:border-[#0F766E] hover:shadow-md'
                    }`}
                  >
                    {showProductPhotos ? (
                      <div className="relative w-full h-24 sm:h-28 overflow-hidden shrink-0">
                        {renderProductThumb(product, 'w-full h-full', true)}
                        {product.image_url && (
                          <div className="absolute inset-x-0 top-0 h-12 bg-gradient-to-b from-black/35 via-black/10 to-transparent pointer-events-none" />
                        )}
                        <div className="absolute top-2 left-2 right-2 flex justify-between items-start gap-1 pointer-events-none">
                          <span className="text-[10px] font-bold uppercase tracking-wider px-1.5 py-0.5 rounded-md bg-white/90 backdrop-blur-xs text-slate-800 shadow-xs truncate max-w-[60%]">
                            {product.category || 'Umum'}
                          </span>
                          <span
                            className={`text-[10px] font-bold px-1.5 py-0.5 rounded-md tabular-nums shrink-0 shadow-xs backdrop-blur-xs ${
                              isOutOfStock
                                ? 'bg-rose-50/95 text-rose-800 border border-rose-200'
                                : isLowStock
                                ? 'bg-amber-50/95 text-amber-800 border border-amber-200'
                                : 'bg-white/90 text-[#0F766E]'
                            }`}
                          >
                            {isOutOfStock ? 'Habis' : `Stok: ${Number(stock).toLocaleString('id-ID')}`}
                          </span>
                        </div>
                      </div>
                    ) : (
                      <div className="px-2.5 sm:px-3.5 pt-2.5 sm:pt-3 pb-1.5 flex justify-between items-start gap-1 w-full">
                        <span className="text-[10px] font-bold uppercase tracking-wider px-1.5 py-0.5 rounded-md bg-slate-100 text-slate-700 truncate max-w-[65%]">
                          {product.category || 'Umum'}
                        </span>
                        <span
                          className={`text-[10px] font-bold px-1.5 py-0.5 rounded-md tabular-nums shrink-0 ${
                            isOutOfStock
                              ? 'bg-rose-100 text-rose-800 border border-rose-200'
                              : isLowStock
                              ? 'bg-amber-50 text-amber-800 border border-amber-200'
                              : 'bg-teal-50 text-[#0F766E]'
                          }`}
                        >
                          {isOutOfStock ? 'Habis' : `Stok: ${Number(stock).toLocaleString('id-ID')}`}
                        </span>
                      </div>
                    )}

                    <div className={`px-2.5 sm:px-3.5 pb-2.5 sm:pb-3.5 flex-1 flex flex-col justify-between w-full ${showProductPhotos ? 'pt-2.5' : ''}`}>
                      <div>
                        <h4 className="text-xs font-bold text-slate-800 line-clamp-2 group-hover:text-[#0F766E] transition-colors leading-snug">
                          {product.product_name}
                        </h4>

                        {product.variant_name && (
                          <p className="text-[11px] text-slate-600 mt-0.5 line-clamp-1">{product.variant_name}</p>
                        )}
                        {!isSimpleMode && (
                          <p className="text-[10px] text-slate-400 font-mono mt-1">{product.sku}</p>
                        )}
                      </div>

                      <div className="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between gap-1.5">
                        <div className="flex items-baseline gap-1 min-w-0 flex-wrap">
                          <span className="text-[13px] font-bold text-[#0F766E] tabular-nums whitespace-nowrap">
                            Rp {Number(product.price).toLocaleString('id-ID')}
                          </span>
                          <span className="text-[11px] font-medium text-slate-500 truncate">
                            / {product.unit_symbol || 'Pcs'}
                          </span>
                        </div>
                        <div className="w-7 h-7 rounded-lg bg-teal-50 group-hover:bg-[#0F766E] text-[#0F766E] group-hover:text-white flex items-center justify-center transition-colors shrink-0">
                          <Plus className="w-3.5 h-3.5" />
                        </div>
                      </div>
                    </div>
                  </button>
                );
              })}
            </div>
          )
        ) : (
          <div className="h-64 flex flex-col items-center justify-center text-slate-500 space-y-2 p-6">
            <Package className="w-12 h-12 stroke-1 text-slate-400 mb-1" />
            <p className="text-sm font-bold text-slate-700">
              {searchQuery ? `Tidak ada produk yang cocok dengan "${searchQuery}".` : 'Belum ada produk aktif di katalog.'}
            </p>
            <p className="text-xs text-slate-500 text-center max-w-sm">
              Pastikan produk telah didaftarkan pada modul Master Produk atau periksa filter kategori Anda.
            </p>
          </div>
        )}
      </div>
    </div>
  );
};
