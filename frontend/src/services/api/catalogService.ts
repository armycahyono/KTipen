import { apiClient } from './apiClient';
import { offlineDb, type OfflineProduct } from '../storage/offlineDb';
import { usePosStore } from '../../stores/usePosStore';

const resolveActiveProductScope = (branchId?: number): { tenantId: number; branchId: number } => {
  const ctx = usePosStore.getState().persistenceContext;
  const activeBranch = branchId && branchId > 0 ? branchId : usePosStore.getState().activeBranchId || 0;
  return {
    tenantId: Number(ctx?.tenantId || 0),
    branchId: Number(activeBranch || 0),
  };
};

export const catalogService = {
  /**
   * Baca cepat produk POS dari cache lokal IndexedDB (Dexie) (<5ms), terisolasi per tenant & cabang.
   */
  async getCachedPosProducts(branchId?: number): Promise<OfflineProduct[]> {
    try {
      const scope = resolveActiveProductScope(branchId);
      if (scope.tenantId <= 0) {
        return [];
      }
      const rows = await offlineDb.products.where('tenant_id').equals(scope.tenantId).toArray();
      if (scope.branchId > 0) {
        return rows.filter((r) => Number(r.branch_id || 0) === scope.branchId);
      }
      return rows;
    } catch {
      return [];
    }
  },

  /**
   * Sinkronkan produk katalog POS terbaru dari server dan simpan ke Dexie sesuai tenant & cabang aktif.
   */
  async syncPosProducts(
    branchId?: number,
    warehouseId?: number | null,
    customerId?: number | null
  ): Promise<OfflineProduct[]> {
    if (!window.navigator.onLine) {
      return this.getCachedPosProducts(branchId);
    }

    const params: Record<string, any> = { mode: 'pos' };
    if (branchId && branchId > 0) {
      params.branch_id = branchId;
    }
    if (warehouseId && warehouseId > 0) {
      params.warehouse_id = warehouseId;
    }
    if (customerId && customerId > 0) {
      params.customer_id = customerId;
    }

    const response: any = await apiClient.get('/catalog/products', { params });

    const items: OfflineProduct[] = Array.isArray(response.data) ? response.data : [];
    // Sinkronkan cache Dexie hanya untuk harga tamu (non-customer-specific) agar harga pelanggan tidak mencemari cache offline
    if (!customerId) {
      const scope = resolveActiveProductScope(branchId);
      if (scope.tenantId > 0) {
        const scopedItems = items.map((item) => ({
          ...item,
          tenant_id: scope.tenantId,
          branch_id: scope.branchId,
        }));
        offlineDb
          .transaction('rw', offlineDb.products, async () => {
            await offlineDb.products
              .where('tenant_id')
              .equals(scope.tenantId)
              .filter((r) => scope.branchId <= 0 || Number(r.branch_id || 0) === scope.branchId)
              .delete();
            if (scopedItems.length > 0) {
              await offlineDb.products.bulkPut(scopedItems);
            }
          })
          .catch((err) => console.warn('[CatalogService] Gagal menulis cache Dexie:', err));
      }
    }

    return items;
  },

  async getManagementProducts(branchId?: number): Promise<OfflineProduct[]> {
    const params: Record<string, any> = { mode: 'pos', include_inactive: 1 };
    if (branchId && branchId > 0) {
      params.branch_id = branchId;
    }
    const response: any = await apiClient.get('/catalog/products', { params });
    return Array.isArray(response.data) ? response.data : [];
  },

  async clearCache(): Promise<void> {
    try {
      await offlineDb.products.clear();
    } catch {
      // ignore IndexedDB errors
    }
  },

  /**
   * Mengambil produk katalog POS secara offline-first.
   * Mengupdate cache Dexie lokal saat online, dan fallback ke cache saat offline.
   */
  async getPosProducts(branchId?: number): Promise<OfflineProduct[]> {
    try {
      if (window.navigator.onLine) {
        return await this.syncPosProducts(branchId);
      }
    } catch (err: any) {
      // Jangan fallback ke cache Dexie bila server menolak (400/401/403); hanya saat offline / network error
      if (err?.response) {
        throw err;
      }
      console.warn('[CatalogService] Network fetch failed, falling back to local Dexie cache:', err);
    }

    return this.getCachedPosProducts();
  },

  async getFormOptions(): Promise<{
    categories: Array<{ id: number; name: string; slug: string }>;
    units: Array<{ id: number; unit_symbol: string; unit_name: string }>;
    branches: Array<{ id: number; branch_code: string; name: string; is_main_branch: boolean }>;
    warehouses: Array<{ id: number; branch_id: number | null; warehouse_code: string; name: string; is_default: boolean }>;
  }> {
    const res: any = await apiClient.get('/catalog/form-options');
    return res?.data || { categories: [], units: [], branches: [], warehouses: [] };
  },

  async saveBranchPrice(payload: {
    branch_id: number;
    product_variant_id: number;
    branch_price: number | null;
  }): Promise<any> {
    const res: any = await apiClient.post('/catalog/branch-prices', payload);
    return res.data?.data || res.data;
  },

  /**
   * Barcode scanner lookup instan (<5ms) dari Dexie lokal
   */
  async lookupLocalBarcode(
    code: string,
    branchId?: number,
    warehouseId?: number | null,
    customerId?: number | null
  ): Promise<OfflineProduct | null> {
    const trimmed = code.trim();
    if (!trimmed) return null;

    if (!customerId) {
      // 1. Cari exact barcode utama di Dexie
      let found = await offlineDb.products.where('barcode').equals(trimmed).first();
      if (found) {
        return { ...found, selected_unit_id: found.base_unit_id ?? null };
      }

      // 2. Fallback ke SKU di Dexie
      found = await offlineDb.products.where('sku').equalsIgnoreCase(trimmed).first();
      if (found) {
        return { ...found, selected_unit_id: found.base_unit_id ?? null };
      }

      // 3. Fallback ke barcode satuan non-dasar (unit_barcodes) di Dexie
      const allCached = await offlineDb.products.toArray();
      for (const prod of allCached) {
        if (Array.isArray(prod.unit_barcodes)) {
          const matched = prod.unit_barcodes.find((ub) => ub.barcode === trimmed);
          if (matched) {
            return { ...prod, selected_unit_id: Number(matched.unit_id) };
          }
        }
      }
    }

    // 4. Fallback online lookup jika belum ada di Dexie atau saat customerId aktif
    if (window.navigator.onLine) {
      try {
        const params: Record<string, any> = {};
        if (branchId && branchId > 0) params.branch_id = branchId;
        if (warehouseId && warehouseId > 0) params.warehouse_id = warehouseId;
        if (customerId && customerId > 0) params.customer_id = customerId;
        const res: any = await apiClient.get(`/catalog/barcode/${encodeURIComponent(trimmed)}`, {
          params,
        });
        if (res.data) {
          const baseUnitId = res.data.base_unit_id ?? res.data.unit_id ?? null;
          const matchedUnitId = res.data.matched_unit_id ?? res.data.unit_id ?? baseUnitId;
          const itemToCache: OfflineProduct = {
            product_id: res.data.product_id,
            product_variant_id: res.data.product_variant_id,
            product_name: res.data.product_name,
            variant_name: res.data.variant_name,
            sku: res.data.sku,
            barcode: res.data.primary_barcode || res.data.barcode,
            price: Number(res.data.base_unit_price ?? res.data.selling_price ?? 0),
            stock_available: Number(res.data.stock_available ?? 0),
            category: 'Katalog',
            base_unit_id: baseUnitId,
            base_unit_name: res.data.base_unit_name || res.data.unit_name || 'Pcs',
            base_unit_symbol: res.data.base_unit_symbol || res.data.unit_symbol || 'PCS',
            unit_symbol: res.data.base_unit_symbol || res.data.unit_symbol || 'PCS',
            unit_conversions: Array.isArray(res.data.unit_conversions) ? res.data.unit_conversions : [],
            unit_barcodes: res.data.barcode && matchedUnitId
              ? [{ barcode: String(res.data.barcode), unit_id: Number(matchedUnitId) }]
              : [],
          };
          if (!customerId) {
            await offlineDb.products.put(itemToCache);
          }
          return { ...itemToCache, selected_unit_id: matchedUnitId ? Number(matchedUnitId) : null };
        }
      } catch {
        return null;
      }
    }

    return null;
  },

  // --- Customer Price Lists CRUD ---
  async getPriceLists(params?: { q?: string; is_active?: boolean; type?: string }) {
    const res: any = await apiClient.get('/catalog/price-lists', { params });
    return res.data;
  },

  async getPriceList(id: number) {
    const res: any = await apiClient.get(`/catalog/price-lists/${id}`);
    return res.data;
  },

  async createPriceList(payload: {
    name: string;
    code: string;
    description?: string;
    is_active?: boolean;
  }) {
    const res: any = await apiClient.post('/catalog/price-lists', payload);
    return res.data;
  },

  async updatePriceList(
    id: number,
    payload: Partial<{
      name: string;
      code: string;
      description: string;
      is_active: boolean;
    }>
  ) {
    const res: any = await apiClient.put(`/catalog/price-lists/${id}`, payload);
    return res.data;
  },

  async deletePriceList(id: number) {
    const res: any = await apiClient.delete(`/catalog/price-lists/${id}`);
    return res.data;
  },

  async upsertPriceListItem(
    priceListId: number,
    payload: {
      product_variant_id: number;
      unit_id?: number | null;
      min_quantity?: number;
      max_quantity?: number | null;
      unit_price: number;
      valid_from?: string | null;
      valid_until?: string | null;
    }
  ) {
    const res: any = await apiClient.post(`/catalog/price-lists/${priceListId}/items`, payload);
    return res.data;
  },

  async deletePriceListItem(priceListId: number, itemId: number) {
    const res: any = await apiClient.delete(`/catalog/price-lists/${priceListId}/items/${itemId}`);
    return res.data;
  },

  async assignPriceList(
    priceListId: number,
    payload: { customer_id?: number | null; customer_group_id?: number | null; branch_id?: number | null }
  ) {
    const res: any = await apiClient.post(`/catalog/price-lists/${priceListId}/assignments`, payload);
    return res.data;
  },

  async unassignPriceList(priceListId: number, assignmentId: number) {
    const res: any = await apiClient.delete(`/catalog/price-lists/${priceListId}/assignments/${assignmentId}`);
    return res.data;
  },
};
