import { apiClient } from './apiClient';

export interface StoreProfile {
  id: number;
  name: string;
  legal_name?: string | null;
  slug: string;
  business_code: string;
  tax_number?: string | null;
  email: string;
  phone: string;
  address?: string | null;
  logo?: string | null;
  slogan?: string;
  receipt_footer?: string;
}

export interface StoreBranch {
  id: number;
  branch_code: string;
  name: string;
  branch_type: 'store' | 'outlet' | 'office' | 'kiosk';
  phone?: string | null;
  email?: string | null;
  address?: string | null;
  is_main_branch: boolean;
  status: 'active' | 'inactive';
  manager_name?: string;
  manager_phone?: string;
}

export interface StoreEmployee {
  id: number;
  name: string;
  email: string;
  phone?: string | null;
  role: 'cashier' | 'supervisor' | 'admin' | 'owner';
  status: 'active' | 'inactive';
  branch_id?: number | null;
  warehouse_ids?: number[];
  last_login_at?: string | null;
  joined_at?: string | null;
}

export interface StoreShiftRule {
  name: string;
  start_time: string;
  end_time: string;
}

export interface StoreShiftSettings {
  require_open_shift: boolean;
  default_opening_cash: number;
  variance_tolerance: number;
  blind_close: boolean;
  require_variance_note: boolean;
  shifts: StoreShiftRule[];
}

export interface StoreTaxSettings {
  tax_enabled: boolean;
  tax_name: string;
  tax_rate: number;
  tax_inclusive: boolean;
  rounding_mode: 0 | 100 | 500 | 1000;
  rounding_label?: string;
  rounding_direction?: 'nearest' | 'ceil';
}

export interface StorePosSettings {
  enable_table_management: boolean;
  enable_dine_in_takeaway: boolean;
  enable_kitchen_orders: boolean;
  enable_multi_unit: boolean;
  recipient_mode: 'off' | 'optional' | 'required';
  allow_negative_stock?: boolean;
  enable_fnb_mode?: boolean;
}

export interface StorePaymentMethod {
  id: number;
  code: string;
  name: string;
  type: string;
  is_cash: boolean;
  is_active: boolean;
  sort_order: number;
}

export interface StoreSettingsBundle {
  profile: StoreProfile;
  branches: StoreBranch[];
  employees: StoreEmployee[];
  shift_settings: StoreShiftSettings;
  tax_settings: StoreTaxSettings;
  pos_settings?: StorePosSettings;
  payment_methods?: StorePaymentMethod[];
}

const CACHE_KEY = 'salampos_store_settings';

export function getCachedStoreSettings(): StoreSettingsBundle | null {
  try {
    const raw = typeof window !== 'undefined' ? localStorage.getItem(CACHE_KEY) : null;
    return raw ? JSON.parse(raw) : null;
  } catch {
    return null;
  }
}

export function getEffectiveStoreInfo() {
  const bundle = getCachedStoreSettings();
  let userFallback: any = {};
  try {
    if (typeof window !== 'undefined') {
      userFallback = JSON.parse(localStorage.getItem('salampos_user') || '{}');
    }
  } catch {
    userFallback = {};
  }

  const mainBranch =
    bundle?.branches?.find((b) => b.is_main_branch && b.status === 'active') ||
    bundle?.branches?.find((b) => b.status === 'active') ||
    bundle?.branches?.[0];

  return {
    storeName:
      bundle?.profile?.name ||
      userFallback.tenant_name ||
      userFallback.store_name ||
      userFallback.store ||
      'SalamPOS Store',
    branchName:
      mainBranch?.name ||
      userFallback.branch?.name ||
      userFallback.branch_name ||
      'Cabang Utama',
    storeAddress: mainBranch?.address || bundle?.profile?.address || '',
    storePhone: mainBranch?.phone || bundle?.profile?.phone || '',
    slogan: bundle?.profile?.slogan || '',
    receiptFooter:
      bundle?.profile?.receipt_footer ||
      'Terima kasih atas kunjungan Anda! Barang yang sudah dibeli tidak dapat ditukar.',
    logo: bundle?.profile?.logo || null,
    shiftSettings: bundle?.shift_settings || null,
    taxSettings: bundle?.tax_settings || null,
  };
}

export function getEffectiveTaxConfig() {
  const bundle = getCachedStoreSettings();
  const ts = bundle?.tax_settings;
  const taxEnabled = ts ? Boolean(ts.tax_enabled) : true;
  const taxName = ts?.tax_name || 'PPN';
  const taxRate = ts ? Number(ts.tax_rate ?? 0) : 11;
  const taxInclusive = ts ? Boolean(ts.tax_inclusive) : false;
  const roundingMode = ts ? Number(ts.rounding_mode ?? 0) : 0;
  const roundingLabel = ts?.rounding_label || 'Pembulatan Kasir';
  const roundingDirection = ts?.rounding_direction || 'nearest';

  return {
    taxEnabled,
    taxName,
    taxRate: taxEnabled ? taxRate : 0,
    taxInclusive,
    roundingMode,
    roundingLabel,
    roundingDirection,
    taxLabel: taxEnabled ? `${taxName} ${taxRate}%` : `${taxName} (0%)`,
  };
}

export function setCachedStoreSettings(data: StoreSettingsBundle): void {
  try {
    if (typeof window !== 'undefined') {
      localStorage.setItem(CACHE_KEY, JSON.stringify(data));
      window.dispatchEvent(new CustomEvent('salampos:store-settings-updated', { detail: data }));
    }
  } catch {
    // ignore storage quota errors
  }
}

export const storeSettingsService = {
  async getAll(): Promise<StoreSettingsBundle> {
    const res: any = await apiClient.get('/saas/store-settings');
    const data = res.data?.data || res.data;
    if (data?.profile) {
      setCachedStoreSettings(data);
    }
    return data;
  },

  async updateProfile(formData: FormData): Promise<StoreSettingsBundle> {
    const res: any = await apiClient.post('/saas/store-settings/profile', formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    const data = res.data?.data || res.data;
    if (data?.profile) {
      setCachedStoreSettings(data);
    }
    return data;
  },

  async createBranch(payload: Partial<StoreBranch>): Promise<any> {
    const res: any = await apiClient.post('/saas/store-settings/branches', payload);
    return res.data?.data || res.data;
  },

  async updateBranch(id: number, payload: Partial<StoreBranch>): Promise<any> {
    const res: any = await apiClient.put(`/saas/store-settings/branches/${id}`, payload);
    return res.data?.data || res.data;
  },

  async createEmployee(payload: {
    name: string;
    email: string;
    phone?: string;
    role: string;
    password: string;
    password_confirmation?: string;
    branch_id?: number | null;
    warehouse_ids?: number[];
  }): Promise<any> {
    const res: any = await apiClient.post('/saas/store-settings/employees', payload);
    return res.data?.data || res.data;
  },

  async updateEmployee(
    id: number,
    payload: {
      name: string;
      email?: string;
      phone?: string;
      role: string;
      status: 'active' | 'inactive';
      password?: string;
      password_confirmation?: string;
      branch_id?: number | null;
      warehouse_ids?: number[];
    }
  ): Promise<any> {
    const res: any = await apiClient.put(`/saas/store-settings/employees/${id}`, payload);
    return res.data?.data || res.data;
  },

  async updateEmployeeWarehouses(id: number, warehouseIds: number[]): Promise<any> {
    const res: any = await apiClient.put(`/saas/store-settings/employees/${id}/warehouses`, {
      warehouse_ids: warehouseIds,
    });
    return res.data?.data || res.data;
  },

  async resetEmployeePassword(
    id: number,
    payload: {
      password: string;
      password_confirmation: string;
    }
  ): Promise<{ id: number; name: string; revoked_tokens_count: number }> {
    const res: any = await apiClient.post(`/saas/store-settings/employees/${id}/reset-password`, payload);
    return res.data?.data || res.data;
  },

  async updateShiftSettings(payload: StoreShiftSettings): Promise<StoreShiftSettings> {
    const res: any = await apiClient.put('/saas/store-settings/shift', payload);
    return res.data?.data || res.data;
  },

  async updateTaxSettings(payload: StoreTaxSettings): Promise<StoreTaxSettings> {
    const res: any = await apiClient.put('/saas/store-settings/tax', payload);
    return res.data?.data || res.data;
  },

  async updatePosSettings(payload: StorePosSettings): Promise<StorePosSettings> {
    const res: any = await apiClient.put('/saas/store-settings/pos', payload);
    return res.data?.data || res.data;
  },

  async updatePaymentMethodStatus(id: number, isActive: boolean): Promise<StorePaymentMethod> {
    const res: any = await apiClient.put(`/saas/store-settings/payment-methods/${id}`, {
      is_active: isActive,
    });
    return res.data?.data || res.data;
  },
};
