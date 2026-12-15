import { apiClient } from './apiClient';

export interface SupplierItem {
  id: number;
  code: string;
  name: string;
  company_name?: string;
  phone?: string;
  email?: string;
  address?: string;
  payment_terms_days: number;
  credit_limit: number;
  is_active: boolean;
}

export interface PurchaseOrderItemData {
  id?: number;
  product_variant_id: number;
  variant?: {
    id: number;
    sku: string;
    variant_name?: string;
    product?: {
      id: number;
      name: string;
    };
  };
  unit_id?: number | null;
  unit?: {
    id: number;
    symbol: string;
    name: string;
  };
  ordered_qty: number;
  received_qty?: number;
  unit_price: number;
  subtotal?: number;
  total?: number;
}

export interface PurchaseOrderRecord {
  id: number;
  po_number: string;
  po_date: string;
  expected_delivery_date?: string;
  supplier_id: number;
  supplier?: SupplierItem;
  subtotal: number;
  discount_amount: number;
  tax_amount: number;
  total_amount: number;
  status: 'draft' | 'pending' | 'approved' | 'partially_received' | 'fully_received' | 'cancelled';
  notes?: string;
  items: PurchaseOrderItemData[];
  created_at: string;
}

export interface GoodsReceiptRecord {
  id: number;
  receipt_number: string;
  receipt_date: string;
  delivery_order_number?: string;
  supplier_id: number;
  supplier?: SupplierItem;
  warehouse_id: number;
  warehouse?: {
    id: number;
    warehouse_name: string;
    warehouse_code: string;
  };
  purchase_order_id: number;
  purchase_order?: {
    id: number;
    po_number: string;
  };
  status: string;
  notes?: string;
  items: Array<{
    id: number;
    product_variant_id: number;
    variant?: {
      sku: string;
      variant_name?: string;
      product?: {
        name: string;
      };
    };
    received_qty: number;
    accepted_qty: number;
    rejected_qty: number;
    unit_cost: number;
    total_cost: number;
  }>;
  created_at: string;
}

export interface SupplierInvoiceRecord {
  id: number;
  invoice_number: string;
  supplier_invoice_number: string;
  invoice_date: string;
  due_date: string;
  supplier_id: number;
  supplier?: SupplierItem;
  purchase_order_id?: number;
  purchase_order?: {
    id: number;
    po_number: string;
  };
  subtotal: number;
  discount_amount: number;
  tax_amount: number;
  total_amount: number;
  paid_amount: number;
  outstanding_amount: number;
  status: 'draft' | 'unpaid' | 'partially_paid' | 'paid' | 'cancelled';
  notes?: string;
  payable?: {
    id: number;
    payable_number: string;
    remaining_amount: number;
    status: string;
  };
  items?: Array<{
    id: number;
    product_variant_id: number;
    variant?: {
      sku: string;
      variant_name?: string;
      product?: {
        name: string;
      };
    };
    quantity: number;
    unit_price: number;
    discount_amount: number;
    tax_amount: number;
    total: number;
  }>;
  created_at: string;
}

export interface QuickPurchaseFormOptions {
  branch_id: number;
  suppliers: Array<{
    id: number;
    code?: string | null;
    name: string;
    phone?: string | null;
    payment_terms_days?: number;
  }>;
  warehouses: Array<{
    id: number;
    warehouse_code: string;
    name: string;
    warehouse_type?: string;
    is_default: boolean;
  }>;
  requires_warehouse_selection: boolean;
  financial_accounts: Array<{
    id: number;
    account_code: string;
    account_name: string;
    account_type: 'cash' | 'bank' | 'ewallet' | string;
    bank_name?: string | null;
    current_balance: number;
  }>;
  payment_methods: Array<{
    code: 'cash' | 'bank' | 'ewallet' | 'credit' | 'partial';
    label: string;
  }>;
}

export interface QuickPurchasePayload {
  client_purchase_uuid: string;
  branch_id: number;
  warehouse_id?: number | null;
  supplier_id?: number | null;
  purchase_date: string;
  due_date?: string | null;
  discount_amount?: number;
  additional_cost?: number;
  payment_method: 'cash' | 'bank' | 'ewallet' | 'credit' | 'partial';
  financial_account_id?: number | null;
  paid_amount?: number | null;
  notes?: string;
  items: Array<{
    product_variant_id: number;
    quantity: number;
    unit_price: number;
    discount_amount?: number;
  }>;
}

export interface QuickPurchaseResult {
  purchase_id: number;
  goods_receipt_id: number;
  receipt_number: string;
  purchase_date: string;
  supplier: { id: number; code?: string | null; name: string } | null;
  branch: { id: number; branch_code?: string | null; name: string };
  warehouse: { id: number; warehouse_code?: string | null; name: string };
  total_amount: number;
  paid_amount: number;
  remaining_amount: number;
  payment_status: 'paid' | 'partially_paid' | 'unpaid';
  inventory_transaction_reference: Array<{ transaction_id: number; transaction_number: string }>;
  idempotent_replay: boolean;
}

export const procurementService = {
  async getSuppliers(search?: string, includeInactive = false): Promise<SupplierItem[]> {
    const res: any = await apiClient.get('/procurement/suppliers', {
      params: { q: search, include_inactive: includeInactive ? 1 : undefined },
    });
    const data = res.data?.data || res.data || [];
    return Array.isArray(data) ? data : data.data || [];
  },

  async getSupplierDetail(id: number): Promise<{
    supplier: SupplierItem;
    summary: {
      total_orders: number;
      total_ordered_amount: number;
      total_invoices: number;
      outstanding_amount: number;
      can_hard_delete: boolean;
    };
    recent_orders: Array<{ id: number; po_number: string; po_date: string; total_amount: number; status: string }>;
    recent_invoices: Array<{
      id: number;
      invoice_number: string;
      supplier_invoice_number: string;
      invoice_date: string;
      due_date: string;
      total_amount: number;
      outstanding_amount: number;
      status: string;
    }>;
  }> {
    const res: any = await apiClient.get(`/procurement/suppliers/${id}`);
    return res.data?.data || res.data;
  },

  async createSupplier(payload: {
    name: string;
    company_name?: string;
    code?: string;
    phone?: string;
    email?: string;
    address?: string;
    payment_terms_days?: number;
    credit_limit?: number;
  }): Promise<SupplierItem> {
    const res: any = await apiClient.post('/procurement/suppliers', payload);
    return res.data?.data || res.data;
  },

  async updateSupplier(
    id: number,
    payload: {
      name: string;
      company_name?: string;
      code?: string;
      phone?: string;
      email?: string;
      address?: string;
      payment_terms_days?: number;
      credit_limit?: number;
    }
  ): Promise<SupplierItem> {
    const res: any = await apiClient.put(`/procurement/suppliers/${id}`, payload);
    return res.data?.data || res.data;
  },

  async toggleSupplierStatus(id: number): Promise<SupplierItem> {
    const res: any = await apiClient.post(`/procurement/suppliers/${id}/toggle-status`);
    return res.data?.data || res.data;
  },

  async deleteSupplier(id: number): Promise<void> {
    await apiClient.delete(`/procurement/suppliers/${id}`);
  },

  async getPurchaseOrders(): Promise<PurchaseOrderRecord[]> {
    const res: any = await apiClient.get('/procurement/orders');
    const data = res.data?.data || res.data || [];
    return Array.isArray(data) ? data : data.data || [];
  },

  async getPurchaseOrder(id: number): Promise<PurchaseOrderRecord> {
    const res: any = await apiClient.get(`/procurement/orders/${id}`);
    return res.data?.data || res.data;
  },

  async createPurchaseOrder(payload: {
    supplier_id: number;
    expected_delivery_date?: string;
    notes?: string;
    items: Array<{
      product_variant_id: number;
      unit_id?: number | null;
      ordered_qty: number;
      unit_price: number;
    }>;
  }): Promise<PurchaseOrderRecord> {
    const res: any = await apiClient.post('/procurement/orders', payload);
    return res.data?.data || res.data;
  },

  async getGoodsReceipts(): Promise<GoodsReceiptRecord[]> {
    const res: any = await apiClient.get('/procurement/receipts');
    const data = res.data?.data || res.data || [];
    return Array.isArray(data) ? data : data.data || [];
  },

  async receiveGoods(payload: {
    purchase_order_id: number;
    warehouse_id: number;
    delivery_order_number?: string;
    notes?: string;
    landed_cost?: number;
    items: Array<{
      purchase_order_item_id: number;
      received_qty: number;
      rejected_qty?: number;
      unit_cost?: number;
    }>;
  }): Promise<GoodsReceiptRecord> {
    const res: any = await apiClient.post('/procurement/receipts', payload);
    return res.data?.data || res.data;
  },

  async getSupplierInvoices(params?: { supplier_id?: number; status?: string; q?: string }): Promise<SupplierInvoiceRecord[]> {
    const res: any = await apiClient.get('/procurement/invoices', { params });
    const data = res.data?.data || res.data || [];
    return Array.isArray(data) ? data : data.data || [];
  },

  async getSupplierInvoice(id: number): Promise<SupplierInvoiceRecord> {
    const res: any = await apiClient.get(`/procurement/invoices/${id}`);
    return res.data?.data || res.data;
  },

  async createSupplierInvoice(payload: {
    supplier_id: number;
    supplier_invoice_number: string;
    invoice_date: string;
    due_date: string;
    purchase_order_id?: number;
    goods_receipt_ids?: number[];
    discount_amount?: number;
    tax_amount?: number;
    notes?: string;
    items: Array<{
      goods_receipt_item_id?: number;
      product_variant_id?: number;
      quantity: number;
      unit_price: number;
      discount_amount?: number;
      tax_rate?: number;
    }>;
  }): Promise<SupplierInvoiceRecord> {
    const res: any = await apiClient.post('/procurement/invoices', payload);
    return res.data?.data || res.data;
  },

  async recordLandedCost(goodsReceiptId: number, payload: {
    cost_type: string;
    cost_name: string;
    amount: number;
    allocation_method?: string;
  }): Promise<any> {
    const res: any = await apiClient.post(`/procurement/receipts/${goodsReceiptId}/landed-costs`, payload);
    return res.data?.data || res.data;
  },

  async getQuickPurchaseFormOptions(
    branchId?: number,
    options?: { allBranches?: boolean }
  ): Promise<QuickPurchaseFormOptions> {
    const params: Record<string, any> = {};
    if (branchId && branchId > 0) {
      params.branch_id = branchId;
    } else if (options?.allBranches) {
      params.all_branches = 1;
    }
    const res: any = await apiClient.get('/procurement/quick-purchases/form-options', {
      params,
    });
    return res.data?.data || res.data;
  },

  async createQuickPurchase(payload: QuickPurchasePayload): Promise<QuickPurchaseResult> {
    const res: any = await apiClient.post('/procurement/quick-purchases', payload);
    return res.data?.data || res.data;
  },

  async listQuickPurchases(params?: QuickPurchaseListParams): Promise<QuickPurchasePaginatedResponse> {
    const res: any = await apiClient.get('/procurement/quick-purchases', { params });
    return res.data?.data || res.data;
  },

  async getQuickPurchaseDetail(id: number): Promise<QuickPurchaseDetail> {
    const res: any = await apiClient.get(`/procurement/quick-purchases/${id}`);
    return res.data?.data || res.data;
  },

  // --- Purchase Return & Supplier Credit Notes ---
  async getPurchaseReturns(params?: { status?: string; supplier_id?: number }): Promise<any[]> {
    const res: any = await apiClient.get('/procurement/returns', { params });
    const data = res.data?.data || res.data;
    return Array.isArray(data) ? data : data?.data || [];
  },

  async createPurchaseReturn(payload: {
    supplier_id: number;
    purchase_order_id?: number | null;
    goods_receipt_id?: number | null;
    supplier_invoice_id?: number | null;
    warehouse_id?: number | null;
    return_date?: string;
    reason: string;
    notes?: string;
    items: Array<{
      product_id: number;
      product_variant_id?: number | null;
      goods_receipt_item_id?: number | null;
      unit_id?: number | null;
      quantity: number;
      unit_cost?: number;
      condition_notes?: string;
    }>;
  }): Promise<any> {
    const res: any = await apiClient.post('/procurement/returns', payload);
    return res.data?.data || res.data;
  },

  async approvePurchaseReturn(id: number): Promise<any> {
    const res: any = await apiClient.post(`/procurement/returns/${id}/approve`);
    return res.data?.data || res.data;
  },

  async completePurchaseReturn(id: number): Promise<any> {
    const res: any = await apiClient.post(`/procurement/returns/${id}/complete`);
    return res.data?.data || res.data;
  },

  async cancelPurchaseReturn(id: number, reason?: string): Promise<any> {
    const res: any = await apiClient.post(`/procurement/returns/${id}/cancel`, { reason });
    return res.data?.data || res.data;
  },

  async getSupplierCreditNotes(params?: { supplier_id?: number }): Promise<any[]> {
    const res: any = await apiClient.get('/procurement/credit-notes', { params });
    const data = res.data?.data || res.data;
    return Array.isArray(data) ? data : data?.data || [];
  },

  async redeemCreditNote(
    creditNoteId: number,
    payload: { payable_id: number; amount: number; idempotency_key?: string; notes?: string }
  ): Promise<any> {
    const res: any = await apiClient.post(`/procurement/credit-notes/${creditNoteId}/redeem`, payload);
    return res.data?.data || res.data;
  },

  async getCreditNoteRedemptions(creditNoteId: number): Promise<any[]> {
    const res: any = await apiClient.get(`/procurement/credit-notes/${creditNoteId}/redemptions`);
    const data = res.data?.data || res.data;
    return Array.isArray(data) ? data : [];
  },

  async getOpenPayables(params?: { supplier_id?: number }): Promise<any[]> {
    const res: any = await apiClient.get('/finance/payables', { params });
    const data = res.data?.data || res.data;
    const rows = Array.isArray(data) ? data : data?.data || [];
    return rows.filter((p: any) => Number(p.remaining_amount || 0) > 0 && !['paid', 'voided'].includes(String(p.status)));
  },
};

export interface QuickPurchaseListParams {
  branch_id?: number;
  warehouse_id?: number;
  supplier_id?: number;
  payment_status?: 'paid' | 'partially_paid' | 'unpaid' | '';
  date_from?: string;
  date_to?: string;
  search?: string;
  per_page?: number;
  page?: number;
}

export interface QuickPurchaseListItem {
  id: number;
  receipt_number: string;
  purchase_date: string;
  branch: { id: number; name: string };
  warehouse: { id: number; warehouse_code: string; name: string };
  supplier: { id: number; name: string } | null;
  item_count: number;
  total_amount: number;
  paid_amount: number;
  remaining_amount: number;
  payment_status: 'paid' | 'partially_paid' | 'unpaid';
  notes: string | null;
}

export interface QuickPurchasePaginatedResponse {
  current_page: number;
  data: QuickPurchaseListItem[];
  per_page: number;
  total: number;
  last_page: number;
}

export interface QuickPurchaseDetail {
  id: number;
  receipt_number: string;
  purchase_date: string;
  branch: { id: number; branch_code?: string; name: string };
  warehouse: { id: number; warehouse_code: string; name: string };
  supplier: { id: number; code?: string; name: string } | null;
  notes: string | null;
  items: Array<{
    id: number;
    product_variant_id: number;
    sku: string;
    product_name: string;
    quantity: number;
    unit_price: number;
    total_cost: number;
  }>;
  total_amount: number;
  paid_amount: number;
  remaining_amount: number;
  payment_status: 'paid' | 'partially_paid' | 'unpaid';
  payments: Array<{
    id: number;
    transaction_number: string;
    transaction_date: string;
    amount: number;
    source_type: 'quick_purchase' | 'payable_payment';
    account_name: string | null;
    account_type: string | null;
    notes: string | null;
  }>;
  payable: {
    id: number;
    payable_number: string;
    due_date: string | null;
    original_amount: number;
    paid_amount: number;
    remaining_amount: number;
    status: string;
  } | null;
  journals: Array<{
    id: number;
    entry_number: string;
    entry_date: string;
    source_type: string;
    description: string | null;
    status: string;
  }>;
}
