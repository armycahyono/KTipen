import { apiClient } from './apiClient';

export interface InventorySummary {
  total_tracked_items: number;
  total_units_on_hand: string;
  total_inventory_value: string | null;
  low_stock_count: number;
  out_of_stock_count: number;
  can_view_cost: boolean;
}

export interface InventoryBalanceRow {
  id: number;
  warehouse_id: number;
  warehouse_code: string;
  warehouse_name: string;
  product_id: number;
  product_code: string;
  product_name: string;
  category_id: number | null;
  category_name: string | null;
  product_variant_id: number;
  sku: string;
  variant_name: string;
  base_unit_id: number | null;
  unit_symbol: string | null;
  unit_name: string | null;
  on_hand_qty: string;
  reserved_qty: string;
  available_qty: string;
  min_stock_qty: string;
  average_cost: string | null;
  inventory_value: string | null;
  stock_status: 'normal' | 'low_stock' | 'out_of_stock';
  updated_at: string;
}

export interface InventoryLedgerRow {
  id: number;
  transaction_number: string;
  transaction_type: string;
  reference_type: string | null;
  reference_id: number | null;
  reversed_transaction_id: number | null;
  transaction_date: string;
  notes: string | null;
  warehouse_id: number;
  warehouse_code: string;
  warehouse_name: string;
  product_id: number;
  product_code: string;
  product_name: string;
  product_variant_id: number;
  sku: string;
  variant_name: string;
  quantity_in: string;
  quantity_out: string;
  quantity_delta: string;
  balance_after: string;
  unit_cost: string | null;
  total_cost: string | null;
  created_by_name: string | null;
}

export interface StockTransferRow {
  id: number;
  transfer_number: string;
  source_warehouse_id: number;
  destination_warehouse_id: number;
  source_warehouse?: { id: number; code: string; name: string };
  destination_warehouse?: { id: number; code: string; name: string };
  status: 'draft' | 'posted' | 'cancelled';
  transfer_date: string;
  notes: string | null;
  items?: Array<{
    id: number;
    product_variant_id: number;
    requested_qty: string;
    unit_cost: string;
    variant?: { sku: string; variant_name: string; product?: { product_name: string } };
  }>;
}

export interface StockAdjustmentRow {
  id: number;
  adjustment_number: string;
  warehouse_id: number;
  warehouse?: { id: number; code: string; name: string };
  adjustment_date: string;
  reason: string;
  status: 'draft' | 'posted' | 'cancelled';
  notes: string | null;
  items?: Array<{
    id: number;
    direction: 'in' | 'out';
    quantity: string;
    unit_cost: string;
    product?: { product_name: string };
    variant?: { sku: string; variant_name: string };
  }>;
}

export interface StockOpnameRow {
  id: number;
  opname_number: string;
  warehouse_id: number;
  warehouse?: { id: number; code: string; name: string };
  opname_date: string;
  status: 'draft' | 'posted' | 'cancelled';
  notes: string | null;
  items?: Array<{
    id: number;
    system_qty: string;
    counted_qty: string;
    difference_qty: string;
    product?: { product_name: string };
    variant?: { sku: string; variant_name: string };
  }>;
}

export const ktipenInventoryService = {
  async getSummary(warehouseId?: number): Promise<InventorySummary> {
    const res: any = await apiClient.get('/inventory/summary', {
      params: warehouseId ? { warehouse_id: warehouseId } : undefined,
    });
    return res.data;
  },

  async listBalances(params?: {
    warehouse_id?: number | string;
    category_id?: number | string;
    search?: string;
    stock_status?: 'all' | 'normal' | 'low_stock' | 'out_of_stock';
    page?: number;
    per_page?: number;
  }): Promise<{ items: InventoryBalanceRow[]; pagination: any; can_view_cost: boolean }> {
    const res: any = await apiClient.get('/inventory/balances', { params });
    return res.data;
  },

  async listLedger(params?: {
    warehouse_id?: number | string;
    product_variant_id?: number | string;
    transaction_type?: string;
    page?: number;
    per_page?: number;
  }): Promise<{ items: InventoryLedgerRow[]; pagination: any; can_view_cost: boolean }> {
    const res: any = await apiClient.get('/inventory/ledger', { params });
    return res.data;
  },

  async reverseLedger(id: number, reason?: string): Promise<any> {
    const res: any = await apiClient.post(`/inventory/ledger/${id}/reverse`, { reason });
    return res.data;
  },

  async createOpeningStock(payload: {
    warehouse_id: number;
    product_id?: number;
    product_variant_id?: number;
    unit_id?: number;
    quantity: number;
    unit_cost: number;
    notes?: string;
  }): Promise<any> {
    const res: any = await apiClient.post('/inventory/opening-stock', payload);
    return res.data;
  },

  async createStockIn(payload: {
    warehouse_id: number;
    product_id?: number;
    product_variant_id?: number;
    unit_id?: number;
    quantity: number;
    unit_cost: number;
    notes?: string;
  }): Promise<any> {
    const res: any = await apiClient.post('/inventory/stock-in', payload);
    return res.data;
  },

  async createStockOut(payload: {
    warehouse_id: number;
    product_id?: number;
    product_variant_id?: number;
    unit_id?: number;
    quantity: number;
    notes?: string;
  }): Promise<any> {
    const res: any = await apiClient.post('/inventory/stock-out', payload);
    return res.data;
  },

  async listTransfers(params?: { status?: string; page?: number }): Promise<{ items: StockTransferRow[]; pagination: any }> {
    const res: any = await apiClient.get('/inventory/transfers', { params });
    return res.data;
  },

  async createTransfer(payload: {
    source_warehouse_id: number;
    destination_warehouse_id: number;
    notes?: string;
    items: Array<{ product_variant_id: number; unit_id?: number; quantity: number }>;
  }): Promise<StockTransferRow> {
    const res: any = await apiClient.post('/inventory/transfers', payload);
    return res.data;
  },

  async postTransfer(id: number): Promise<StockTransferRow> {
    const res: any = await apiClient.patch(`/inventory/transfers/${id}/post`);
    return res.data;
  },

  async cancelTransfer(id: number): Promise<StockTransferRow> {
    const res: any = await apiClient.patch(`/inventory/transfers/${id}/cancel`);
    return res.data;
  },

  async listAdjustments(params?: { status?: string; page?: number }): Promise<{ items: StockAdjustmentRow[]; pagination: any }> {
    const res: any = await apiClient.get('/inventory/adjustments', { params });
    return res.data;
  },

  async createAdjustment(payload: {
    warehouse_id: number;
    reason: string;
    notes?: string;
    items: Array<{
      product_variant_id: number;
      direction: 'in' | 'out';
      quantity: number;
      unit_cost?: number;
    }>;
  }): Promise<StockAdjustmentRow> {
    const res: any = await apiClient.post('/inventory/adjustments', payload);
    return res.data;
  },

  async postAdjustment(id: number): Promise<StockAdjustmentRow> {
    const res: any = await apiClient.patch(`/inventory/adjustments/${id}/post`);
    return res.data;
  },

  async listOpnames(params?: { status?: string; page?: number }): Promise<{ items: StockOpnameRow[]; pagination: any }> {
    const res: any = await apiClient.get('/inventory/stock-opname', { params });
    return res.data;
  },

  async createOpname(payload: {
    warehouse_id: number;
    notes?: string;
    items: Array<{ product_variant_id: number; counted_qty: number }>;
  }): Promise<StockOpnameRow> {
    const res: any = await apiClient.post('/inventory/stock-opname', payload);
    return res.data;
  },

  async postOpname(id: number): Promise<StockOpnameRow> {
    const res: any = await apiClient.patch(`/inventory/stock-opname/${id}/post`);
    return res.data;
  },

  async updateMinimumStock(productId: number, payload: {
    product_variant_id?: number;
    warehouse_id?: number;
    min_stock_qty: number;
  }): Promise<any> {
    const res: any = await apiClient.put(`/inventory/minimum-stock/${productId}`, payload);
    return res.data;
  },
};
