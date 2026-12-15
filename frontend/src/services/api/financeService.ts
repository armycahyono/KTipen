import { apiClient } from './apiClient';

export const financeService = {
  async getProfitAndLoss(startDate?: string, endDate?: string): Promise<any> {
    const res: any = await apiClient.get('/finance/reports/profit-and-loss', {
      params: { start_date: startDate, end_date: endDate },
    });
    return res.data;
  },

  async getTaxAndRoundingSummary(startDate?: string, endDate?: string): Promise<any> {
    const res: any = await apiClient.get('/finance/reports/tax-rounding-summary', {
      params: { start_date: startDate, end_date: endDate },
    });
    return res.data?.data || res.data;
  },

  async getBalanceSheet(asOfDate?: string): Promise<any> {
    const res: any = await apiClient.get('/finance/reports/balance-sheet', {
      params: { as_of_date: asOfDate },
    });
    return res.data;
  },

  async getCashTransactions(limit = 20): Promise<any[]> {
    const res: any = await apiClient.get('/finance/transactions', {
      params: { limit },
    });
    return res.data?.data || res.data || [];
  },

  async getJournals(limit = 20): Promise<any[]> {
    const res: any = await apiClient.get('/finance/journals', {
      params: { limit },
    });
    return res.data?.data || res.data || [];
  },

  async getReceivables(): Promise<any[]> {
    const res: any = await apiClient.get('/finance/receivables');
    return res.data?.data || res.data || [];
  },

  async getPayables(): Promise<any[]> {
    const res: any = await apiClient.get('/finance/payables');
    return res.data?.data || res.data || [];
  },

  async getFinancialAccounts(): Promise<any[]> {
    const res: any = await apiClient.get('/finance/accounts');
    const data = res.data?.data || res.data || [];
    return Array.isArray(data) ? data : data.data || [];
  },

  async getExpenses(): Promise<any[]> {
    const res: any = await apiClient.get('/finance/expenses');
    const data = res.data?.data || res.data || [];
    return Array.isArray(data) ? data : data.data || [];
  },

  async createExpense(payload: {
    financial_account_id: number;
    expense_date: string;
    payee_name?: string;
    notes?: string;
    items: Array<{
      expense_category_id: number;
      description: string;
      amount: number;
    }>;
  }): Promise<any> {
    const res: any = await apiClient.post('/finance/expenses', payload);
    return res.data?.data || res.data;
  },

  async getExpenseCategories(): Promise<any[]> {
    const res: any = await apiClient.get('/finance/expense-categories');
    const data = res.data?.data || res.data || [];
    return Array.isArray(data) ? data : data.data || [];
  },

  async getReconciliations(): Promise<any[]> {
    const res: any = await apiClient.get('/finance/reconciliations');
    const data = res.data?.data || res.data || [];
    return Array.isArray(data) ? data : data.data || [];
  },

  async createReconciliation(payload: {
    financial_account_id: number;
    statement_date: string;
    statement_balance: number;
    notes?: string;
  }): Promise<any> {
    const res: any = await apiClient.post('/finance/reconciliations', payload);
    return res.data?.data || res.data;
  },
};
