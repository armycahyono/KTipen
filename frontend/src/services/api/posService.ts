import { apiClient } from './apiClient';

export interface ApiProduct {
  id: number;
  product_variant_id: number;
  product_name: string;
  variant_name: string;
  sku: string;
  barcode: string;
  price: number;
  unit_name: string;
  stock_available: number;
  category_name: string;
}

export interface ApiPaymentMethod {
  id: number;
  code: string;
  name: string;
  type: string;
  is_cash: boolean;
}

export interface PosWarehouseOption {
  id: number;
  warehouse_code: string;
  name: string;
  warehouse_type: string;
  is_default: boolean;
}

export interface CashierShiftData {
  id: number;
  shift_number: string;
  opened_at: string;
  closed_at?: string;
  opening_cash: number;
  expected_cash: number;
  actual_cash?: number;
  cash_difference: number;
  total_sales_amount: number;
  status: 'open' | 'closed';
  notes?: string;
}

export interface CheckoutPayload {
  offline_sale_id?: string;
  offline_sale_uuid?: string;
  branch_id?: number;
  warehouse_id?: number;
  cashier_shift_id?: number;
  customer_id?: number;
  recipient_id?: number;
  recipient_name?: string;
  recipient_phone?: string;
  recipient_notes?: string;
  redeem_points?: number;
  disable_rounding?: boolean;
  order_type?: string;
  table_id?: number;
  table_number?: string;
  items: {
    product_id?: number;
    product_variant_id: number;
    unit_id?: number;
    quantity: number;
    unit_price?: number;
    discount_amount?: number;
    notes?: string;
  }[];
  payments: {
    payment_method_id: number;
    tender_amount: number;
    reference_number?: string;
    is_tempo?: boolean;
  }[];
  notes?: string;
}

export const posService = {
  // Ambil Shift Aktif Kasir
  async getCurrentShift(): Promise<CashierShiftData | null> {
    try {
      const res: any = await apiClient.get('/shifts/active');
      return res.data;
    } catch {
      return null;
    }
  },

  // Buka Shift Kasir
  async openShift(cashRegisterId: number, openingCash: number, notes?: string): Promise<CashierShiftData> {
    const res: any = await apiClient.post('/shifts/open', {
      cash_register_id: cashRegisterId,
      opening_cash: openingCash,
      notes,
    });
    return res.data;
  },

  // Mutasi Kas Masuk / Keluar
  async recordCashMovement(shiftId: number, type: 'cash_in' | 'cash_out', amount: number, reason: string): Promise<any> {
    const res: any = await apiClient.post('/shifts/cash-movement', {
      cashier_shift_id: shiftId,
      type,
      amount,
      reason,
    });
    return res.data;
  },

  // Tutup Shift Kasir
  async closeShift(shiftId: number, actualCash: number, notes?: string): Promise<CashierShiftData> {
    const res: any = await apiClient.post(`/shifts/${shiftId}/close`, {
      actual_cash: actualCash,
      notes,
    });
    return res.data;
  },

  // Checkout Transaksi POS
  async checkout(payload: CheckoutPayload): Promise<any> {
    const res: any = await apiClient.post('/pos/checkout', payload);
    return res.data;
  },

  // Ambil Metode Pembayaran Aktif Tenant
  async getPaymentMethods(): Promise<ApiPaymentMethod[]> {
    const fallback: ApiPaymentMethod[] = [
      { id: 1, code: 'CASH', name: 'Tunai (Cash)', type: 'cash', is_cash: true },
      { id: 2, code: 'TRANSFER', name: 'Transfer Bank', type: 'bank_transfer', is_cash: false },
      { id: 3, code: 'QRIS', name: 'QRIS', type: 'qr', is_cash: false },
      { id: 4, code: 'TEMPO', name: 'Tempo / Kredit B2B', type: 'credit_tempo', is_cash: false },
    ];
    try {
      const res: any = await apiClient.get('/pos/payment-methods');
      const list = Array.isArray(res?.data?.data)
        ? res.data.data
        : Array.isArray(res?.data)
        ? res.data
        : [];
      if (list.length > 0) {
        return list.map((m: any) => ({
          id: Number(m.id),
          code: String(m.code || '').toUpperCase(),
          name: String(m.name || m.code || 'Metode Bayar'),
          type: String(m.type || 'cash'),
          is_cash: Boolean(m.is_cash),
        }));
      }
      return fallback;
    } catch {
      return fallback;
    }
  },

  // F&B Resto: Denah Meja & Status
  async getRestaurantTables(branchId?: number): Promise<{ tables: any[]; summary: any }> {
    const res: any = await apiClient.get('/pos/tables', {
      params: branchId ? { branch_id: branchId } : {},
    });
    return res.data?.data || res.data || { tables: [], summary: {} };
  },

  // Perbarui Status Meja
  async updateTableStatus(payload: {
    table_id: number;
    status: 'available' | 'occupied' | 'reserved' | 'billing';
    customer_name?: string;
    current_cart?: any[];
    notes?: string;
  }): Promise<any> {
    const res: any = await apiClient.post('/pos/tables/status', payload);
    return res.data;
  },

  // Pindah / Gabung Meja
  async moveTable(sourceTableId: number, targetTableId: number): Promise<any> {
    const res: any = await apiClient.post('/pos/tables/move', {
      source_table_id: sourceTableId,
      target_table_id: targetTableId,
    });
    return res.data;
  },

  // Retur Penjualan & Refund
  async lookupSaleForReturn(invoiceNumber: string): Promise<any> {
    const res: any = await apiClient.get('/pos/returns/lookup', {
      params: { invoice_number: invoiceNumber },
    });
    return res.data?.data || res.data;
  },

  async processReturn(payload: {
    sale_id: number;
    refund_method: string;
    reason: string;
    items: Array<{ sale_item_id: number; quantity: number; return_reason?: string }>;
  }): Promise<any> {
    const res: any = await apiClient.post('/pos/returns', payload);
    return res.data?.data || res.data;
  },

  async getSalesReturns(): Promise<any[]> {
    const res: any = await apiClient.get('/pos/returns');
    return res.data?.data?.data || res.data?.data || res.data || [];
  },

  // Multi-Level Approval Diskon
  async checkDiscountApproval(payload: {
    discount_type: 'percent' | 'amount';
    discount_value: number;
    subtotal: number;
  }): Promise<{ requires_approval: boolean; message?: string; rule_type?: string; threshold?: number }> {
    const res: any = await apiClient.post('/pos/approval/check-discount', payload);
    return res.data?.data || res.data;
  },

  async authorizeSupervisorPin(payload: {
    pin: string;
    discount_type: 'percent' | 'amount';
    discount_value: number;
    reason?: string;
  }): Promise<{ authorized: boolean; supervisor_name?: string; approval_request_number?: string }> {
    const res: any = await apiClient.post('/pos/approval/authorize', payload);
    return res.data?.data || res.data;
  },

  // WhatsApp Gateway
  async sendWhatsAppReceipt(invoiceNumber: string, phoneNumber: string): Promise<{ whatsapp_url: string; message: string }> {
    const res: any = await apiClient.post('/pos/whatsapp/receipt', {
      invoice_number: invoiceNumber,
      phone_number: phoneNumber,
    });
    return res.data?.data || res.data;
  },

  async getWarehouses(branchId?: number): Promise<PosWarehouseOption[]> {
    const res: any = await apiClient.get('/pos/warehouses', {
      params: branchId && branchId > 0 ? { branch_id: branchId } : {},
    });
    return res.data?.data || res.data || [];
  },
};
