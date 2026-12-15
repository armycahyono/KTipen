import { apiClient } from './apiClient';

export interface WeeklyBranchTrendBranch {
  id: number;
  name: string;
  color: string;
}

export interface WeeklyBranchTrendDay {
  date: string;
  day: string;
  label: string;
  total_sales: number;
  total_orders: number;
  by_branch: {
    branch_id: number;
    branch_name: string;
    color: string;
    net_sales: number;
    orders: number;
  }[];
}

export interface ExecutiveDashboardData {
  date: string;
  start_date?: string;
  end_date?: string;
  period?: string;
  timezone?: string;
  branch_id?: number;
  low_stock_count?: number;
  kpis: {
    total_orders: number;
    total_units_sold?: number;
    gross_sales: number;
    discounts: number;
    net_sales: number;
    cogs: number;
    gross_profit: number;
    recorded_expenses?: number;
    recorded_expenses_count?: number;
    average_order_value: number;
    margin_percent: number;
  };
  weekly_branch_trends?: {
    branches: WeeklyBranchTrendBranch[];
    days: WeeklyBranchTrendDay[];
    peak_day?: {
      day: string;
      label: string;
      total_sales: number;
    } | null;
  };
  top_products: {
    variant_id: number;
    product_name: string;
    variant_name?: string;
    quantity_sold: number;
    net_sales: number;
    profit: number;
  }[];
  low_stock_alerts: {
    warehouse_id: number;
    branch_id?: number;
    warehouse_name?: string;
    product_name: string;
    available_qty: number;
    min_stock_qty?: number;
    reorder_point: number;
  }[];
  finance_summary: {
    unpaid_receivables: number;
    unpaid_payables: number;
  };
}

export const dashboardService = {
  async getExecutiveDashboard(
    date?: string,
    branchId?: number,
    period?: string
  ): Promise<ExecutiveDashboardData> {
    const params: any = {};
    if (date) params.date = date;
    if (branchId) params.branch_id = branchId;
    if (period) params.period = period;
    const res: any = await apiClient.get('/reporting/dashboard', { params });
    return res.data;
  },

  /**
   * Mengunduh Laporan Bisnis CSV/Excel Streaming langsung ke file lokal
   */
  async exportReport(type: string, startDate?: string, endDate?: string, branchId?: number): Promise<void> {
    const params: any = { type };
    if (startDate) params.start_date = startDate;
    if (endDate) params.end_date = endDate;
    if (branchId) params.branch_id = branchId;

    const rawBlob: any = await apiClient.get('/reporting/export/stream', {
      params,
      responseType: 'blob',
    });

    const blob = rawBlob instanceof Blob ? rawBlob : new Blob([rawBlob], { type: 'text/csv;charset=utf-8;' });
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `SalamPOS_${type}_${new Date().toISOString().slice(0, 10)}.csv`;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    window.URL.revokeObjectURL(url);
  },

  /**
   * Riwayat Ekspor Laporan
   */
  async getExportHistory(): Promise<any[]> {
    const res: any = await apiClient.get('/reporting/export/history');
    const data = res.data?.data || res.data || [];
    return Array.isArray(data) ? data : data.data || [];
  },

  /**
   * Preview Teks Ringkasan Eksekutif Harian (WhatsApp / Email)
   */
  async getDailySummaryPreview(date?: string, branchId?: number): Promise<any> {
    const params: any = {};
    if (date) params.date = date;
    if (branchId) params.branch_id = branchId;
    const res: any = await apiClient.get('/reporting/daily-summary/preview', { params });
    return res.data?.data || res.data;
  },

  /**
   * Kirim Ringkasan Eksekutif Harian ke WhatsApp & Email
   */
  async sendDailySummary(payload: {
    date?: string;
    branch_id?: number;
    channel?: 'all' | 'whatsapp' | 'email';
    target?: string;
  }): Promise<any> {
    const res: any = await apiClient.post('/reporting/daily-summary/send', payload);
    return res.data?.data || res.data;
  },
};
