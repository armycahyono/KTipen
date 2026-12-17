import { apiClient } from './apiClient';

export interface CatalogUnit {
  id: number;
  tenant_id: number;
  symbol: string;
  name: string;
  category: string;
  is_active: boolean;
  products_count?: number;
  conversions_count?: number;
}

export interface CatalogCategory {
  id: number;
  tenant_id: number;
  parent_id: number | null;
  parent?: { id: number; name: string } | null;
  name: string;
  slug: string;
  description: string | null;
  sort_order: number;
  is_active: boolean;
  products_count?: number;
}

export interface CatalogBarcode {
  id: number;
  product_variant_id: number;
  unit_id: number | null;
  unit?: { id: number; symbol: string; name: string } | null;
  barcode: string;
  is_primary: boolean;
}

export interface CatalogVariant {
  id: number;
  product_id: number;
  base_unit_id: number | null;
  base_unit?: { id: number; symbol: string; name: string } | null;
  sku: string;
  variant_name: string;
  is_default: boolean;
  selling_price: string;
  cost_price: string;
  min_stock_qty: string;
  is_active: boolean;
  stock?: string | null;
  average_cost?: string | null;
  barcodes?: CatalogBarcode[];
}

export interface CatalogUnitConversion {
  id: number;
  product_id: number;
  product_variant_id: number | null;
  unit_id: number;
  unit?: { id: number; symbol: string; name: string } | null;
  conversion_factor: string;
  selling_price: string | null;
  is_active: boolean;
}

export interface CatalogProduct {
  id: number;
  tenant_id: number;
  category_id: number | null;
  category?: { id: number; name: string; slug: string } | null;
  base_unit_id: number | null;
  base_unit?: { id: number; symbol: string; name: string } | null;
  product_code: string;
  product_name: string;
  product_type: 'goods' | 'service';
  description: string | null;
  image_path: string | null;
  track_inventory: boolean;
  is_active: boolean;
  total_stock?: string | null;
  average_cost?: string | null;
  variants?: CatalogVariant[];
  unit_conversions?: CatalogUnitConversion[];
  created_at?: string;
  updated_at?: string;
}

export interface CatalogCapacityInfo {
  used: number;
  limit: number;
  unlimited: boolean;
  remaining: number | null;
}

export interface ProductListResponse {
  items: CatalogProduct[];
  pagination: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
  };
  capacity: CatalogCapacityInfo | null;
}

export const ktipenCatalogService = {
  // Products
  async listProducts(params?: {
    search?: string;
    category_id?: number | string;
    status?: 'all' | 'active' | 'inactive';
    product_type?: '' | 'goods' | 'service';
    sort_by?: string;
    sort_dir?: 'asc' | 'desc';
    page?: number;
    per_page?: number;
  }): Promise<ProductListResponse> {
    const res: any = await apiClient.get('/products', { params });
    return res.data;
  },

  async getProduct(id: number): Promise<CatalogProduct> {
    const res: any = await apiClient.get(`/products/${id}`);
    return res.data;
  },

  async searchProducts(q: string, limit = 20): Promise<any[]> {
    const res: any = await apiClient.get('/products/search', { params: { q, limit } });
    return Array.isArray(res.data) ? res.data : [];
  },

  async lookupBarcode(barcode: string): Promise<any> {
    const res: any = await apiClient.get(`/products/barcode/${encodeURIComponent(barcode)}`);
    return res.data;
  },

  async createProduct(payload: FormData | Record<string, any>): Promise<CatalogProduct> {
    const isFormData = payload instanceof FormData;
    const res: any = await apiClient.post('/products', payload, {
      headers: isFormData ? { 'Content-Type': 'multipart/form-data' } : undefined,
    });
    return res.data;
  },

  async updateProduct(id: number, payload: FormData | Record<string, any>): Promise<CatalogProduct> {
    if (payload instanceof FormData) {
      payload.append('_method', 'PUT');
      const res: any = await apiClient.post(`/products/${id}`, payload, {
        headers: { 'Content-Type': 'multipart/form-data' },
      });
      return res.data;
    }
    const res: any = await apiClient.put(`/products/${id}`, payload);
    return res.data;
  },

  async updateProductStatus(id: number, isActive: boolean): Promise<CatalogProduct> {
    const res: any = await apiClient.patch(`/products/${id}/status`, { is_active: isActive });
    return res.data;
  },

  async deleteProduct(id: number): Promise<void> {
    await apiClient.delete(`/products/${id}`);
  },

  // Variants
  async createVariant(productId: number, payload: Record<string, any>): Promise<CatalogVariant> {
    const res: any = await apiClient.post(`/products/${productId}/variants`, payload);
    return res.data;
  },

  async updateVariant(productId: number, variantId: number, payload: Record<string, any>): Promise<CatalogVariant> {
    const res: any = await apiClient.put(`/products/${productId}/variants/${variantId}`, payload);
    return res.data;
  },

  async deleteVariant(productId: number, variantId: number): Promise<void> {
    await apiClient.delete(`/products/${productId}/variants/${variantId}`);
  },

  // Barcodes
  async createBarcode(productId: number, payload: {
    product_variant_id?: number;
    unit_id?: number | null;
    barcode: string;
    is_primary?: boolean;
  }): Promise<CatalogBarcode> {
    const res: any = await apiClient.post(`/products/${productId}/barcodes`, payload);
    return res.data;
  },

  async deleteBarcode(productId: number, barcodeId: number): Promise<void> {
    await apiClient.delete(`/products/${productId}/barcodes/${barcodeId}`);
  },

  // Unit Conversions
  async listUnitConversions(productId: number): Promise<CatalogUnitConversion[]> {
    const res: any = await apiClient.get(`/products/${productId}/unit-conversions`);
    return Array.isArray(res.data) ? res.data : [];
  },

  async createUnitConversion(productId: number, payload: {
    unit_id: number;
    conversion_factor: number;
    selling_price?: number | null;
    allow_update?: boolean;
  }): Promise<CatalogUnitConversion> {
    const res: any = await apiClient.post(`/products/${productId}/unit-conversions`, payload);
    return res.data;
  },

  async deleteUnitConversion(productId: number, conversionId: number): Promise<void> {
    await apiClient.delete(`/products/${productId}/unit-conversions/${conversionId}`);
  },

  // Categories
  async listCategories(params?: { search?: string; status?: 'all' | 'active' | 'inactive' }): Promise<CatalogCategory[]> {
    const res: any = await apiClient.get('/categories', { params });
    return Array.isArray(res.data) ? res.data : [];
  },

  async createCategory(payload: {
    name: string;
    slug?: string;
    parent_id?: number | null;
    description?: string;
    sort_order?: number;
    is_active?: boolean;
  }): Promise<CatalogCategory> {
    const res: any = await apiClient.post('/categories', payload);
    return res.data;
  },

  async updateCategory(id: number, payload: Record<string, any>): Promise<CatalogCategory> {
    const res: any = await apiClient.put(`/categories/${id}`, payload);
    return res.data;
  },

  async updateCategoryStatus(id: number, isActive: boolean): Promise<CatalogCategory> {
    const res: any = await apiClient.patch(`/categories/${id}/status`, { is_active: isActive });
    return res.data;
  },

  async deleteCategory(id: number): Promise<void> {
    await apiClient.delete(`/categories/${id}`);
  },

  // Units
  async listUnits(params?: { search?: string; status?: 'all' | 'active' | 'inactive' }): Promise<CatalogUnit[]> {
    const res: any = await apiClient.get('/units', { params });
    return Array.isArray(res.data) ? res.data : [];
  },

  async createUnit(payload: { symbol: string; name: string; category?: string; is_active?: boolean }): Promise<CatalogUnit> {
    const res: any = await apiClient.post('/units', payload);
    return res.data;
  },

  async updateUnit(id: number, payload: Record<string, any>): Promise<CatalogUnit> {
    const res: any = await apiClient.put(`/units/${id}`, payload);
    return res.data;
  },

  async deleteUnit(id: number): Promise<void> {
    await apiClient.delete(`/units/${id}`);
  },
};
