import { apiClient } from './apiClient';

export type ReportPreset =
  | 'today'
  | 'yesterday'
  | 'last_7_days'
  | 'last_30_days'
  | 'this_month'
  | 'last_month'
  | 'custom';

export interface ReportFilterParams {
  preset?: ReportPreset;
  date_from?: string;
  date_to?: string;
  branch_id?: number | string;
  warehouse_id?: number | string;
  cashier_id?: number | string;
  category_id?: number | string;
  expense_category_id?: number | string;
  supplier_id?: number | string;
  status?: string;
  stock_status?: 'all' | 'low' | 'out';
  sort_by?: 'quantity' | 'sales' | 'profit';
  search?: string;
  page?: number;
  per_page?: number;
}

export interface MetricComparison {
  current: number;
  previous: number;
  delta_amount: number;
  delta_percent: number | null;
  direction: 'up' | 'down' | 'flat';
  sentiment: 'positive' | 'negative' | 'neutral';
  margin_percent?: number;
  has_incomplete_cost_data?: boolean;
}

export interface ReportPeriodMeta {
  preset: string;
  start_date: string;
  end_date: string;
  prev_start_date: string;
  prev_end_date: string;
  timezone: string;
}

export interface PaginationMeta {
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
}

export interface DashboardReportData {
  period: ReportPeriodMeta;
  permissions?: {
    can_view_profit: boolean;
    can_view_inventory_cost: boolean;
    can_view_procurement_cost: boolean;
  };
  kpis: {
    sales: MetricComparison;
    transactions_count: MetricComparison;
    average_transaction: MetricComparison;
    gross_profit: MetricComparison | null;
    expenses: MetricComparison;
    purchases: MetricComparison | null;
    items_sold_qty: MetricComparison;
    low_stock_count: number;
    out_of_stock_count: number;
    inventory_value: number | null;
  };
  sales_trend: Array<{
    date: string;
    transactions_count: number;
    gross_sales: number;
    return_amount: number;
    net_sales: number;
  }>;
  top_products: Array<{
    product_id: number;
    product_name: string;
    sku: string;
    category_name: string;
    net_quantity: number;
    net_sales: number;
    gross_profit: number | null;
  }>;
  low_stock_items: Array<{
    id: number;
    warehouse_name: string;
    product_name: string;
    sku: string;
    on_hand_qty: number;
    min_stock_qty: number;
    stock_status: string;
  }>;
}

function cleanParams(params?: ReportFilterParams): Record<string, string | number> {
  const out: Record<string, string | number> = {};
  if (!params) return out;
  Object.entries(params).forEach(([k, v]) => {
    if (v !== undefined && v !== null && v !== '') {
      out[k] = v as string | number;
    }
  });
  return out;
}

export const ktipenReportingService = {
  async getDashboard(params?: ReportFilterParams): Promise<DashboardReportData> {
    const res: any = await apiClient.get('/reports/dashboard', { params: cleanParams(params) });
    return res.data;
  },

  async getSales(params?: ReportFilterParams): Promise<any> {
    const res: any = await apiClient.get('/reports/sales', { params: cleanParams(params) });
    return res.data;
  },

  async getProfit(params?: ReportFilterParams): Promise<any> {
    const res: any = await apiClient.get('/reports/profit', { params: cleanParams(params) });
    return res.data;
  },

  async getProducts(params?: ReportFilterParams): Promise<any> {
    const res: any = await apiClient.get('/reports/products', { params: cleanParams(params) });
    return res.data;
  },

  async getInventory(params?: ReportFilterParams): Promise<any> {
    const res: any = await apiClient.get('/reports/inventory', { params: cleanParams(params) });
    return res.data;
  },

  async getInventoryMovements(params?: ReportFilterParams): Promise<any> {
    const res: any = await apiClient.get('/reports/inventory/movements', { params: cleanParams(params) });
    return res.data;
  },

  async getProcurement(params?: ReportFilterParams): Promise<any> {
    const res: any = await apiClient.get('/reports/procurement', { params: cleanParams(params) });
    return res.data;
  },

  async getExpenses(params?: ReportFilterParams): Promise<any> {
    const res: any = await apiClient.get('/reports/expenses', { params: cleanParams(params) });
    return res.data;
  },

  async getShifts(params?: ReportFilterParams): Promise<any> {
    const res: any = await apiClient.get('/reports/shifts', { params: cleanParams(params) });
    return res.data;
  },

  async exportCsv(
    type: 'sales' | 'profit' | 'products' | 'inventory' | 'procurement' | 'expenses' | 'shifts',
    params?: ReportFilterParams
  ): Promise<void> {
    const res = await apiClient.get('/reports/export', {
      params: { ...cleanParams(params), type },
      responseType: 'blob',
    });
    const blob = new Blob([res.data], { type: 'text/csv;charset=utf-8;' });
    const url = window.URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `ktipen-report-${type}.csv`;
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.URL.revokeObjectURL(url);
  },
};
