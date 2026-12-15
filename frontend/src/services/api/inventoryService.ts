import { apiClient } from './apiClient';

export interface InventoryBalanceItem {
  id: number;
  warehouse_id: number;
  warehouse_name?: string;
  product_variant_id: number;
  product_name: string;
  variant_name?: string;
  sku: string;
  on_hand_qty: number;
  reserved_qty: number;
  available_qty: number;
  min_stock_qty: number;
}

export interface InventoryTransactionItem {
  id: number;
  transaction_number: string;
  movement_type: string;
  quantity: number;
  reference_type: string;
  reference_number?: string;
  created_at: string;
}

export interface StockCountItemRecord {
  id: number;
  product_variant_id: number;
  system_qty: number;
  counted_qty: number | null;
  variance_qty: number | null;
  unit_cost: number;
  variance_cost: number | null;
  notes?: string;
  variant?: {
    id: number;
    sku: string;
    variant_name?: string;
    product?: {
      id: number;
      name?: string;
      product_name?: string;
    };
  };
}

export interface StockCountRecord {
  id: number;
  count_number: string;
  warehouse_id: number;
  count_type: 'full' | 'partial' | 'cyclic';
  status: 'draft' | 'in_progress' | 'completed' | 'adjusted' | 'cancelled';
  scheduled_date?: string;
  snapshot_time?: string;
  notes?: string;
  items_count?: number;
  warehouse?: {
    id: number;
    name: string;
    code: string;
  };
  items?: StockCountItemRecord[];
  adjustment?: {
    id: number;
    adjustment_number: string;
    total_variance_qty: number;
    total_variance_cost: number;
    status: string;
    created_at: string;
  };
  created_at: string;
}

export const inventoryService = {
  async getBalances(warehouseId?: number): Promise<any[]> {
    const res: any = await apiClient.get('/inventory/balances', {
      params: warehouseId ? { warehouse_id: warehouseId } : {},
    });
    return res.data?.data || res.data || [];
  },

  async getTransactions(limit = 20): Promise<any[]> {
    const res: any = await apiClient.get('/inventory/transactions', {
      params: { limit },
    });
    return res.data?.data || res.data || [];
  },

  async adjustStock(payload: {
    warehouse_id?: number;
    branch_id?: number;
    product_variant_id: number;
    direction?: 'in' | 'out';
    quantity?: number;
    adjusted_qty?: number;
    adjustment_type?: 'increase' | 'decrease' | 'set';
    unit_cost?: number | null;
    notes?: string;
    reason?: string;
    transaction_type?: 'adjustment' | 'direct_restock';
  }): Promise<any> {
    const res: any = await apiClient.post('/inventory/adjust', payload);
    return res.data;
  },

  async getWarehouses(): Promise<any[]> {
    const res: any = await apiClient.get('/inventory/warehouses');
    return res.data?.data || res.data || [];
  },

  async createWarehouse(payload: {
    warehouse_code: string;
    name: string;
    branch_id?: number | null;
    warehouse_type?: 'storage' | 'sales' | 'transit' | 'damaged' | 'other';
    address?: string;
    is_default?: boolean;
    status?: 'active' | 'inactive';
  }): Promise<any> {
    const res: any = await apiClient.post('/inventory/warehouses', payload);
    return res.data?.data || res.data;
  },

  async updateWarehouse(
    id: number,
    payload: {
      warehouse_code: string;
      name: string;
      branch_id?: number | null;
      warehouse_type: 'storage' | 'sales' | 'transit' | 'damaged' | 'other';
      address?: string;
      is_default: boolean;
      status: 'active' | 'inactive';
    }
  ): Promise<any> {
    const res: any = await apiClient.put(`/inventory/warehouses/${id}`, payload);
    return res.data?.data || res.data;
  },

  async deleteWarehouse(id: number): Promise<void> {
    await apiClient.delete(`/inventory/warehouses/${id}`);
  },

  async getBranchWarehouses(params?: { branch_id?: number; warehouse_id?: number }): Promise<{
    mappings: any[];
    unmapped_warehouses: any[];
  }> {
    const res: any = await apiClient.get('/inventory/branch-warehouses', { params: params || {} });
    return res.data?.data || res.data || { mappings: [], unmapped_warehouses: [] };
  },

  async attachBranchWarehouse(payload: {
    branch_id: number;
    warehouse_id: number;
    is_default?: boolean;
    status?: 'active' | 'inactive';
  }): Promise<any> {
    const res: any = await apiClient.post('/inventory/branch-warehouses', payload);
    return res.data?.data || res.data;
  },

  async updateBranchWarehouse(
    id: number,
    payload: { is_default?: boolean; status?: 'active' | 'inactive' }
  ): Promise<any> {
    const res: any = await apiClient.put(`/inventory/branch-warehouses/${id}`, payload);
    return res.data?.data || res.data;
  },

  async detachBranchWarehouse(id: number): Promise<any> {
    const res: any = await apiClient.delete(`/inventory/branch-warehouses/${id}`);
    return res.data;
  },

  async getTransfers(): Promise<any[]> {
    const res: any = await apiClient.get('/inventory/transfers');
    return res.data?.data || res.data || [];
  },

  async createTransfer(payload: {
    source_warehouse_id: number;
    destination_warehouse_id: number;
    items: Array<{ product_variant_id: number; quantity: number }>;
    notes?: string;
  }): Promise<any> {
    const res: any = await apiClient.post('/inventory/transfers', payload);
    return res.data;
  },

  async getTransferDetail(id: number): Promise<any> {
    const res: any = await apiClient.get(`/inventory/transfers/${id}`);
    return res.data?.data || res.data;
  },

  async approveTransfer(id: number): Promise<any> {
    const res: any = await apiClient.post(`/inventory/transfers/${id}/approve`);
    return res.data?.data || res.data;
  },

  async shipTransfer(id: number): Promise<any> {
    const res: any = await apiClient.post(`/inventory/transfers/${id}/ship`);
    return res.data?.data || res.data;
  },

  async receiveTransfer(
    id: number,
    payload?: {
      items?: Array<{ item_id?: number; product_variant_id?: number; quantity: number }>;
      notes?: string;
    }
  ): Promise<any> {
    const res: any = await apiClient.post(`/inventory/transfers/${id}/receive`, payload || {});
    return res.data?.data || res.data;
  },

  async cancelTransfer(id: number, reason?: string): Promise<any> {
    const res: any = await apiClient.post(`/inventory/transfers/${id}/cancel`, { reason });
    return res.data?.data || res.data;
  },

  async getLowStockAlerts(warehouseId?: number): Promise<any[]> {
    const res: any = await apiClient.get('/inventory/alerts/low-stock', {
      params: warehouseId ? { warehouse_id: warehouseId } : {},
    });
    return res.data?.data || res.data || [];
  },

  async setReorderPoint(payload: {
    warehouse_id: number;
    product_variant_id: number;
    min_stock_qty: number;
    reorder_point_qty: number;
    max_stock_qty?: number;
  }): Promise<any> {
    const res: any = await apiClient.post('/inventory/balances/set-reorder-point', payload);
    return res.data;
  },

  async getStockCounts(params?: { warehouse_id?: number; status?: string }): Promise<StockCountRecord[]> {
    const res: any = await apiClient.get('/inventory/stock-counts', { params });
    const data = res.data?.data || res.data || [];
    return Array.isArray(data) ? data : (data.data || []);
  },

  async getStockCountDetail(id: number): Promise<StockCountRecord> {
    const res: any = await apiClient.get(`/inventory/stock-counts/${id}`);
    return res.data?.data || res.data;
  },

  async createStockCount(payload: {
    warehouse_id: number;
    count_type?: 'full' | 'partial' | 'cyclic';
    scheduled_date?: string;
    notes?: string;
    is_blind_count?: boolean;
    variant_ids?: number[];
  }): Promise<StockCountRecord> {
    const res: any = await apiClient.post('/inventory/stock-counts', payload);
    return res.data?.data || res.data;
  },

  async updateStockCountItems(
    id: number,
    items: Array<{ item_id: number; counted_qty: number; notes?: string }>
  ): Promise<StockCountRecord> {
    const res: any = await apiClient.put(`/inventory/stock-counts/${id}/items`, { items });
    return res.data?.data || res.data;
  },

  async adjustStockCount(id: number): Promise<{
    stock_count: StockCountRecord;
    adjustment: any;
    adjusted_items_count: number;
  }> {
    const res: any = await apiClient.post(`/inventory/stock-counts/${id}/adjust`);
    return res.data?.data || res.data;
  },
};
