import { useEffect, useMemo, useRef, useState } from 'react';
import { usePosStore } from '../../../stores/usePosStore';
import { catalogService } from '../../../services/api/catalogService';
import type { OfflineProduct } from '../../../services/storage/offlineDb';

/**
 * Hook katalog & barcode POS yang berbagi 100% logika dengan
 * catalogService dan usePosStore tanpa menduplikasi aturan harga/stok.
 */
export function usePosCatalog() {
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
      const cached = await catalogService.getCachedPosProducts(
        activeBranchId && activeBranchId > 0 ? activeBranchId : undefined
      );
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
      if (!hasCached) {
        setErrorMessage(e?.message || 'Gagal memuat data produk dari server atau cache lokal.');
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
      const matchesCategory =
        selectedCategory === 'Semua' || product.category === selectedCategory;
      if (!query) return matchesCategory;
      const matchesSearch =
        product.product_name.toLowerCase().includes(query) ||
        product.sku.toLowerCase().includes(query) ||
        product.barcode.includes(query);
      return matchesCategory && matchesSearch;
    });
  }, [products, selectedCategory, searchQuery]);

  const handleBarcodeLookup = async (rawQuery?: string) => {
    const query = (rawQuery ?? searchQuery).trim();
    if (!query) return;

    const startTime = performance.now();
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
    return addItem({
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

  return {
    products,
    categories,
    filteredProducts,
    selectedCategory,
    setSelectedCategory,
    searchQuery,
    setSearchQuery,
    scanNotification,
    stockWarning,
    setStockWarning,
    allowNegativeStock,
    showProductPhotos,
    catalogViewMode,
    setCatalogViewMode,
    isLoading,
    isSyncing,
    errorMessage,
    loadProducts,
    handleBarcodeLookup,
    handleAddProduct,
  };
}
