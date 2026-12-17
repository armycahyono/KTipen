import { apiClient } from './apiClient';

export interface SupplierItem {
  id: number;
  code: string;
  name: string;
  contact_person: string | null;
  phone: string | null;
  email: string | null;
  address: string | null;
  notes: string | null;
  is_active: boolean;
  purchases_count?: number;
}

export interface PurchaseItemRow {
  id: number;
  product_id: number | null;
  product_variant_id: number;
  product_name_snapshot: string;
  sku_snapshot: string;
  variant_name_snapshot: string | null;
  unit_id: number | null;
  unit_symbol_snapshot: string | null;
  conversion_factor_snapshot: string;
  ordered_qty: string;
  base_quantity: string;
  received_qty: string;
  unit_cost: string | null;
  discount_amount: string;
  subtotal: string | null;
}

export interface PurchaseOrderRow {
  id: number;
  po_number: string;
  po_date: string;
  branch_id: number;
  warehouse_id: number;
  supplier_id: number;
  subtotal: string | null;
  discount_amount: string;
  total_amount: string | null;
  paid_amount: string | null;
  payment_status: 'unpaid' | 'partially_paid' | 'paid';
  status: 'draft' | 'received' | 'cancelled';
  notes: string | null;
  supplier?: { id: number; code: string; name: string; phone?: string | null };
  branch?: { id: number; code: string; name: string };
  warehouse?: { id: number; code: string; name: string };
  items?: PurchaseItemRow[];
  payments?: any[];
  returns?: any[];
  items_count?: number;
}

export const ktipenProcurementService = {
  async listSuppliers(params?: { search?: string; status?: 'all' | 'active' | 'inactive'; page?: number; per_page?: number }): Promise<{ items: SupplierItem[]; pagination: any }> {
    const res: any = await apiClient.get('/suppliers', { params });
    return res.data;
  },

  async createSupplier(payload: {
    code?: string;
    name: string;
    contact_person?: string;
    phone?: string;
    email?: string;
    address?: string;
    notes?: string;
  }): Promise<SupplierItem> {
    const res: any = await apiClient.post('/suppliers', payload);
    return res.data;
  },

  async updateSupplier(id: number, payload: Record<string, any>): Promise<SupplierItem> {
    const res: any = await apiClient.put(`/suppliers/${id}`, payload);
    return res.data;
  },

  async updateSupplierStatus(id: number, isActive: boolean): Promise<SupplierItem> {
    const res: any = await apiClient.patch(`/suppliers/${id}/status`, { is_active: isActive });
    return res.data;
  },

  async listPurchases(params?: {
    search?: string;
    status?: string;
    supplier_id?: number | string;
    page?: number;
    per_page?: number;
  }): Promise<{ items: PurchaseOrderRow[]; pagination: any; can_view_cost: boolean }> {
    const res: any = await apiClient.get('/purchases', { params });
    return res.data;
  },

  async getPurchase(id: number): Promise<PurchaseOrderRow> {
    const res: any = await apiClient.get(`/purchases/${id}`);
    return res.data;
  },

  async createPurchase(payload: {
    branch_id: number;
    warehouse_id: number;
    supplier_id: number;
    po_date?: string;
    discount_amount?: number;
    notes?: string;
    auto_receive?: boolean;
    items: Array<{
      product_id?: number;
      product_variant_id: number;
      unit_id?: number | null;
      quantity: number;
      unit_cost: number;
      discount_amount?: number;
    }>;
  }): Promise<PurchaseOrderRow> {
    const res: any = await apiClient.post('/purchases', payload);
    return res.data;
  },

  async receivePurchase(id: number): Promise<PurchaseOrderRow> {
    const res: any = await apiClient.patch(`/purchases/${id}/receive`);
    return res.data;
  },

  async cancelPurchase(id: number): Promise<PurchaseOrderRow> {
    const res: any = await apiClient.patch(`/purchases/${id}/cancel`);
    return res.data;
  },

  async recordPayment(id: number, payload: {
    payment_method_id: number;
    amount: number;
    payment_date?: string;
    reference_number?: string;
    notes?: string;
  }): Promise<any> {
    const res: any = await apiClient.post(`/purchases/${id}/payments`, payload);
    return res.data;
  },

  async createReturn(id: number, payload: {
    reason: string;
    items: Array<{ purchase_order_item_id: number; quantity: number }>;
  }): Promise<any> {
    const res: any = await apiClient.post(`/purchases/${id}/returns`, payload);
    return res.data;
  },
};
