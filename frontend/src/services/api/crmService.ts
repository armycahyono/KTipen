import { apiClient } from './apiClient';
import type { CrmSettings } from '../../utils/crmSettings';

export const crmService = {
  async getSettings(): Promise<CrmSettings> {
    const res: any = await apiClient.get('/crm/settings');
    return res.data?.data || res.data;
  },

  async updateSettings(payload: CrmSettings): Promise<CrmSettings> {
    const res: any = await apiClient.put('/crm/settings', payload);
    return res.data?.data || res.data;
  },
  async getCustomers(
    search?: string,
    verificationStatus?: 'approved' | 'pending' | 'rejected',
    trashed?: 'only'
  ): Promise<any[]> {
    const res: any = await apiClient.get('/customers', {
      params: {
        q: search,
        ...(verificationStatus ? { verification_status: verificationStatus } : {}),
        ...(trashed ? { trashed } : {}),
      },
    });
    const data = res.data?.data || res.data || [];
    return Array.isArray(data) ? data : (data.data || []);
  },

  async getResellerRegistrationLink(): Promise<{
    tenant_id: number;
    store_name: string;
    slug: string;
    business_code: string;
    phone?: string | null;
    email?: string | null;
    address?: string | null;
    slogan?: string | null;
    logo_url?: string | null;
    default_credit_limit?: number;
    default_payment_terms?: number;
    path: string;
    url?: string;
  }> {
    const res: any = await apiClient.get('/crm/reseller-registration-link');
    return res.data?.data || res.data;
  },

  async getPublicResellerStoreInfo(slug: string): Promise<{
    name: string;
    slug: string;
    business_code: string;
    logo?: string | null;
    address?: string | null;
    phone?: string | null;
  }> {
    const res: any = await apiClient.get(`/crm/public/reseller-register/${encodeURIComponent(slug)}`);
    return res.data?.data || res.data;
  },

  async submitPublicResellerRegistration(slug: string, formData: FormData): Promise<any> {
    const res: any = await apiClient.post(
      `/crm/public/reseller-register/${encodeURIComponent(slug)}`,
      formData,
      {
        headers: { 'Content-Type': 'multipart/form-data' },
      }
    );
    return res.data?.data || res.data;
  },

  async approveReseller(
    id: number,
    payload: { credit_limit?: number; payment_term_days?: number }
  ): Promise<any> {
    const res: any = await apiClient.post(`/crm/customers/${id}/approve-reseller`, payload);
    return res.data?.data || res.data;
  },

  async rejectReseller(id: number, reason: string): Promise<any> {
    const res: any = await apiClient.post(`/crm/customers/${id}/reject-reseller`, { reason });
    return res.data?.data || res.data;
  },

  async getKycPhotoBlobUrl(
    id: number,
    type: 'id_card' | 'selfie' | 'store'
  ): Promise<string | null> {
    try {
      const res: any = await apiClient.get(`/crm/customers/${id}/kyc-photo/${type}`, {
        responseType: 'blob',
      });
      return URL.createObjectURL(res.data);
    } catch {
      return null;
    }
  },

  async searchCustomers(query: string): Promise<any[]> {
    const res: any = await apiClient.get('/customers/search', {
      params: { q: query },
    });
    return res.data?.data || res.data || [];
  },

  async getCustomerLoyalty(customerId: number): Promise<any> {
    const res: any = await apiClient.get(`/crm/customers/${customerId}/loyalty`);
    return res.data?.data || res.data;
  },

  async getRecipients(customerId?: number | null): Promise<any[]> {
    if (!customerId) return [];
    const res: any = await apiClient.get(`/customers/${customerId}/recipients`);
    const data = res.data?.data || res.data || [];
    return Array.isArray(data) ? data : [];
  },

  async createRecipient(payload: {
    customer_id?: number | null;
    name: string;
    phone?: string;
    notes?: string;
  }): Promise<any> {
    if (!payload.customer_id) {
      throw new Error('customer_id wajib diisi untuk menambahkan penerima barang.');
    }
    const res: any = await apiClient.post(`/customers/${payload.customer_id}/recipients`, payload);
    return res.data?.data || res.data;
  },

  async deleteRecipient(id: number, customerId?: number | null): Promise<void> {
    if (!customerId) {
      throw new Error('customer_id wajib diisi untuk menghapus penerima barang.');
    }
    await apiClient.delete(`/customers/${customerId}/recipients/${id}`);
  },

  async createCustomer(payload: {
    customer_code?: string;
    customer_type: 'individual' | 'business';
    name: string;
    phone?: string;
    email?: string;
    notes?: string;
    tier?: string;
    credit_limit?: number;
    payment_term_days?: number;
  }): Promise<any> {
    const res: any = await apiClient.post('/customers', payload);
    return res.data?.data || res.data;
  },

  async updateCustomer(
    id: number,
    payload: {
      customer_type?: 'individual' | 'business';
      name: string;
      phone?: string;
      email?: string;
      notes?: string;
      tier?: string;
      is_active?: boolean;
      credit_limit?: number;
      payment_term_days?: number;
    }
  ): Promise<any> {
    const res: any = await apiClient.put(`/customers/${id}`, payload);
    return res.data?.data || res.data;
  },

  async deleteCustomer(id: number, mode: 'soft' | 'hard' | 'auto' = 'auto'): Promise<{
    deletion_type: 'soft' | 'hard';
    customer_id: number;
    customer_name: string;
  }> {
    const res: any = await apiClient.delete(`/customers/${id}`, {
      params: { mode },
    });
    return res.data?.data || res.data;
  },

  async restoreCustomer(id: number): Promise<any> {
    const res: any = await apiClient.post(`/crm/customers/${id}/restore`);
    return res.data?.data || res.data;
  },

  async mergeCustomers(payload: {
    source_customer_id: number;
    target_customer_id: number;
    reason: string;
  }): Promise<any> {
    const res: any = await apiClient.post('/crm/customers/merge', payload);
    return res.data?.data || res.data;
  },

  async getMergeHistory(customerId?: number): Promise<any[]> {
    const url = customerId ? `/crm/customers/${customerId}/merge-history` : '/crm/customers/merge-history';
    const res: any = await apiClient.get(url);
    const data = res.data?.data || res.data || [];
    return Array.isArray(data) ? data : (data.data || []);
  },
};

export const procurementService = {
  async getOrders(): Promise<any[]> {
    const res: any = await apiClient.get('/procurement/orders');
    return res.data?.data || res.data || [];
  },

  async getSuppliers(): Promise<any[]> {
    const res: any = await apiClient.get('/procurement/suppliers');
    return res.data?.data || res.data || [];
  },
};
