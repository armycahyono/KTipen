import { apiClient } from './apiClient';

export interface PosBranch {
  id: number;
  code: string;
  name: string;
  address: string | null;
  phone: string | null;
  is_default: boolean;
}

export interface PosWarehouse {
  id: number;
  code: string;
  name: string;
  is_default: boolean;
  branch_ids?: number[];
  default_branch_ids?: number[];
}

export interface PosPaymentMethod {
  id: number;
  code: string;
  name: string;
  type: string;
  is_cash: boolean;
  is_active: boolean;
}

export interface PosShift {
  id: number;
  branch_id: number;
  user_id: number;
  shift_number: string;
  opened_at: string;
  closed_at: string | null;
  opening_cash: string;
  expected_cash: string;
  actual_cash: string | null;
  cash_difference: string | null;
  total_sales_amount: string;
  status: 'open' | 'closed';
  notes: string | null;
  branch?: { id: number; code: string; name: string };
  user?: { id: number; name: string };
}

export interface PosProductItem {
  product_id: number;
  product_code: string;
  product_name: string;
  product_type: 'goods' | 'service';
  image_url?: string | null;
  track_inventory: boolean;
  category_id: number | null;
  category_name: string | null;
  product_variant_id: number;
  sku: string;
  variant_name: string;
  barcode: string | null;
  selling_price: string;
  base_unit_id: number | null;
  base_unit_symbol: string;
  base_unit_name: string;
  stock_available: string | null;
  unit_conversions: Array<{
    unit_id: number;
    unit_symbol: string;
    unit_name: string;
    conversion_factor: string;
    selling_price: string;
  }>;
}

export interface PosTable {
  id: number;
  branch_id: number;
  table_number: string;
  section: string;
  capacity: number;
  status: 'available' | 'occupied' | 'reserved';
  current_sale_id?: number | null;
}

export interface PosSettings {
  enable_table_management: boolean;
  enable_dine_in_takeaway: boolean;
  enable_kitchen_orders: boolean;
  enable_multi_unit: boolean;
  recipient_mode: 'off' | 'optional' | 'required';
  allow_negative_stock: boolean;
  enable_fnb_mode?: boolean;
}

export interface PosContextResponse {
  store: {
    id: number;
    name: string;
    code: string | null;
    slogan?: string | null;
    address?: string | null;
    phone?: string | null;
    receipt_footer?: string | null;
  };
  pos_settings?: PosSettings;
  branches: PosBranch[];
  warehouses: PosWarehouse[];
  active_shift: PosShift | null;
  payment_methods: PosPaymentMethod[];
  tables?: PosTable[];
  permissions: {
    can_discount: boolean;
    can_view_cost: boolean;
    can_void: boolean;
    can_return: boolean;
  };
}

export interface ReceiptData {
  store_name: string;
  slogan?: string | null;
  store_address?: string | null;
  store_phone?: string | null;
  branch_name: string | null;
  branch_address: string | null;
  branch_phone: string | null;
  invoice_number: string;
  sale_date: string;
  cashier_name: string;
  customer_name: string;
  customer_phone?: string | null;
  recipient_name?: string | null;
  recipient_phone?: string | null;
  recipient_notes?: string | null;
  order_type?: string | null;
  table_number?: string | null;
  order_note?: string | null;
  items: Array<{
    product_name: string;
    variant_name: string | null;
    sku: string;
    quantity: string;
    unit_symbol: string;
    unit_price: string;
    discount_amount: string;
    total: string;
    notes?: string | null;
  }>;
  subtotal: string;
  discount_amount: string;
  grand_total: string;
  payment_method: string;
  split_details?: Array<{
    payment_method_id: number;
    method_name: string;
    is_cash: boolean;
    amount: string;
    tender_amount: string;
  }>;
  tender_amount: string;
  change_amount: string;
  footer_note: string;
}

export const ktipenPosService = {
  async getContext(): Promise<PosContextResponse> {
    const res: any = await apiClient.get('/pos/context');
    return res.data;
  },

  async listProducts(params: {
    warehouse_id: number;
    search?: string;
    category_id?: number | string;
    limit?: number;
  }): Promise<PosProductItem[]> {
    const res: any = await apiClient.get('/pos/products', { params });
    return Array.isArray(res.data) ? res.data : [];
  },

  async lookupBarcode(barcode: string, warehouseId: number): Promise<any> {
    const res: any = await apiClient.get(`/pos/products/barcode/${encodeURIComponent(barcode)}`, {
      params: { warehouse_id: warehouseId },
    });
    return res.data;
  },

  async checkout(payload: {
    branch_id: number;
    warehouse_id: number;
    cashier_shift_id?: number;
    customer_id?: number | null;
    recipient_id?: number | null;
    recipient_name?: string | null;
    recipient_phone?: string | null;
    recipient_notes?: string | null;
    order_type?: 'pos' | 'dine_in' | 'takeaway';
    table_id?: number | null;
    table_number?: string | null;
    payment_method_id?: number;
    tender_amount?: number;
    payment_reference?: string;
    payments?: Array<{
      payment_method_id: number;
      tender_amount: number;
      payment_reference?: string;
    }>;
    discount_amount?: number;
    discount_percent?: number;
    idempotency_key: string;
    held_transaction_id?: number | null;
    notes?: string;
    items: Array<{
      product_id: number;
      product_variant_id: number;
      unit_id?: number | null;
      quantity: number;
      discount_amount?: number;
      notes?: string;
    }>;
  }): Promise<any> {
    const res: any = await apiClient.post('/pos/checkout', payload, {
      headers: { 'Idempotency-Key': payload.idempotency_key },
    });
    return res.data;
  },

  // Shifts
  async getActiveShift(branchId?: number): Promise<{ shift: PosShift; summary: any } | null> {
    const res: any = await apiClient.get('/shifts/active', {
      params: branchId ? { branch_id: branchId } : undefined,
    });
    return res.data || null;
  },

  async openShift(payload: { branch_id: number; opening_cash: number; notes?: string }): Promise<PosShift> {
    const res: any = await apiClient.post('/shifts/open', payload);
    return res.data;
  },

  async closeShift(shiftId: number, payload: { actual_cash: number; notes?: string }): Promise<any> {
    const res: any = await apiClient.post(`/shifts/${shiftId}/close`, payload);
    return res.data;
  },

  async getShiftSummary(shiftId: number): Promise<any> {
    const res: any = await apiClient.get(`/shifts/${shiftId}/summary`);
    return res.data;
  },

  async recordCashMovement(
    shiftId: number,
    payload: { type: 'cash_in' | 'cash_out'; amount: number; reason: string }
  ): Promise<any> {
    const res: any = await apiClient.post(`/shifts/${shiftId}/cash-movements`, payload);
    return res.data;
  },

  // Customers & Recipients
  async searchCustomers(q = ''): Promise<any[]> {
    const res: any = await apiClient.get('/customers/search', { params: { q, limit: 25 } });
    return Array.isArray(res.data) ? res.data : [];
  },

  async createCustomer(payload: { name: string; phone?: string; address?: string }): Promise<any> {
    const res: any = await apiClient.post('/customers', payload);
    return res.data;
  },

  async listRecipients(customerId: number): Promise<any[]> {
    const res: any = await apiClient.get(`/customers/${customerId}/recipients`);
    return Array.isArray(res.data) ? res.data : [];
  },

  async createRecipient(
    customerId: number,
    payload: { name: string; phone?: string; address?: string; notes?: string; is_default?: boolean }
  ): Promise<any> {
    const res: any = await apiClient.post(`/customers/${customerId}/recipients`, payload);
    return res.data;
  },

  // F&B Tables
  async listTables(branchId?: number): Promise<PosTable[]> {
    const res: any = await apiClient.get('/pos/tables', {
      params: branchId ? { branch_id: branchId } : undefined,
    });
    return Array.isArray(res.data) ? res.data : [];
  },

  async createTable(payload: {
    branch_id: number;
    table_number: string;
    section?: string;
    capacity?: number;
  }): Promise<PosTable> {
    const res: any = await apiClient.post('/pos/tables', payload);
    return res.data;
  },

  async updateTable(
    id: number,
    payload: { table_number?: string; section?: string; capacity?: number; status?: string }
  ): Promise<PosTable> {
    const res: any = await apiClient.put(`/pos/tables/${id}`, payload);
    return res.data;
  },

  async deleteTable(id: number): Promise<void> {
    await apiClient.delete(`/pos/tables/${id}`);
  },

  // Held Transactions
  async listHeld(branchId?: number): Promise<any[]> {
    const res: any = await apiClient.get('/held-transactions', {
      params: branchId ? { branch_id: branchId } : undefined,
    });
    return Array.isArray(res.data) ? res.data : [];
  },

  async createHeld(payload: {
    branch_id: number;
    warehouse_id?: number;
    customer_id?: number | null;
    label?: string;
    notes?: string;
    cart_payload: any;
  }): Promise<any> {
    const res: any = await apiClient.post('/held-transactions', payload);
    return res.data;
  },

  async deleteHeld(id: number): Promise<void> {
    await apiClient.delete(`/held-transactions/${id}`);
  },

  // Sales History, Receipt, Void & Return
  async listSales(params?: {
    search?: string;
    branch_id?: number | string;
    status?: string;
    date_from?: string;
    date_to?: string;
    page?: number;
    per_page?: number;
  }): Promise<{ items: any[]; pagination: any }> {
    const res: any = await apiClient.get('/sales', { params });
    return res.data;
  },

  async getSale(id: number): Promise<any> {
    const res: any = await apiClient.get(`/sales/${id}`);
    return res.data;
  },

  async getReceipt(id: number): Promise<ReceiptData> {
    const res: any = await apiClient.get(`/sales/${id}/receipt`);
    return res.data;
  },

  async voidSale(id: number, reason: string): Promise<any> {
    const res: any = await apiClient.post(`/sales/${id}/void`, { reason });
    return res.data;
  },

  async processReturn(
    id: number,
    payload: {
      reason: string;
      refund_method_id?: number | null;
      notes?: string;
      items: Array<{ sale_item_id: number; quantity: number; restock: boolean }>;
    }
  ): Promise<any> {
    const res: any = await apiClient.post(`/sales/${id}/returns`, payload);
    return res.data;
  },
};
