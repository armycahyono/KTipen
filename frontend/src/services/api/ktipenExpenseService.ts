import { apiClient } from './apiClient';

export interface ExpenseCategoryItem {
  id: number;
  code: string;
  name: string;
  description: string | null;
  is_active: boolean;
  expenses_count?: number;
}

export interface ExpenseRow {
  id: number;
  expense_number: string;
  expense_date: string;
  branch_id: number;
  expense_category_id: number;
  amount: string;
  payment_method_id: number | null;
  recipient: string | null;
  description: string;
  notes: string | null;
  status: 'recorded' | 'cancelled';
  cancel_reason: string | null;
  branch?: { id: number; code: string; name: string };
  category?: { id: number; code: string; name: string; is_active: boolean };
  payment_method?: { id: number; code: string; name: string; type: string };
  creator?: { id: number; name: string };
}

export const ktipenExpenseService = {
  async listCategories(params?: { status?: 'all' | 'active' | 'inactive' }): Promise<ExpenseCategoryItem[]> {
    const res: any = await apiClient.get('/expenses/categories', { params });
    return Array.isArray(res.data) ? res.data : [];
  },

  async createCategory(payload: { name: string; code?: string; description?: string }): Promise<ExpenseCategoryItem> {
    const res: any = await apiClient.post('/expenses/categories', payload);
    return res.data;
  },

  async updateCategory(id: number, payload: Record<string, any>): Promise<ExpenseCategoryItem> {
    const res: any = await apiClient.put(`/expenses/categories/${id}`, payload);
    return res.data;
  },

  async updateCategoryStatus(id: number, isActive: boolean): Promise<ExpenseCategoryItem> {
    const res: any = await apiClient.patch(`/expenses/categories/${id}/status`, { is_active: isActive });
    return res.data;
  },

  async listExpenses(params?: {
    search?: string;
    branch_id?: number | string;
    expense_category_id?: number | string;
    status?: string;
    date_from?: string;
    date_to?: string;
    page?: number;
    per_page?: number;
  }): Promise<{ items: ExpenseRow[]; pagination: any }> {
    const res: any = await apiClient.get('/expenses', { params });
    return res.data;
  },

  async createExpense(payload: {
    branch_id: number;
    expense_category_id: number;
    expense_date?: string;
    amount: number;
    payment_method_id?: number | null;
    recipient?: string;
    description: string;
    notes?: string;
  }): Promise<ExpenseRow> {
    const res: any = await apiClient.post('/expenses', payload);
    return res.data;
  },

  async updateExpense(id: number, payload: Record<string, any>): Promise<ExpenseRow> {
    const res: any = await apiClient.put(`/expenses/${id}`, payload);
    return res.data;
  },

  async cancelExpense(id: number, reason: string): Promise<ExpenseRow> {
    const res: any = await apiClient.patch(`/expenses/${id}/cancel`, { reason });
    return res.data;
  },
};
