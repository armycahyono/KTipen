import { apiClient } from '../api/apiClient';

export const PLATFORM_TOKEN_KEY = 'ktipen_console_token';
export const PLATFORM_USER_KEY = 'ktipen_console_user';
export const OPERATIONAL_TOKEN_KEY = 'ktipen_token';
export const OPERATIONAL_USER_KEY = 'ktipen_user';
export const ACTIVE_TENANT_KEY = 'ktipen_active_tenant_id';
export const ACTIVE_BRANCH_KEY = 'ktipen_active_branch_id';

export interface OperationalTenantSummary {
  id: number;
  tenant_code: string;
  name: string;
  slug: string;
  status: string;
  currency: string;
  timezone: string;
  role: string;
}

export interface OperationalBranchSummary {
  id: number;
  code: string;
  name: string;
  address?: string | null;
  is_default: boolean;
}

export interface SubscriptionCapacityMetric {
  used: number;
  limit: number;
  unlimited: boolean;
  remaining: number | null;
}

export interface TenantSubscriptionSummary {
  tenant_id: number;
  plan: {
    id?: number | null;
    code: string;
    name: string;
    price_monthly?: number | null;
    price_yearly?: number | null;
    limits: Record<string, number | boolean | null>;
  };
  billing_cycle: string;
  status: 'active' | 'trial' | 'grace_period' | 'expired' | 'suspended' | 'cancelled';
  is_free_permanent: boolean;
  is_operational_allowed: boolean;
  starts_at?: string | null;
  ends_at?: string | null;
  trial_ends_at?: string | null;
  grace_days: number;
  capacities: Record<string, SubscriptionCapacityMetric>;
}

/**
 * Platform Console Authentication (Terpisah penuh dari token operasional tenant)
 */
export const platformAuthService = {
  async login(email: string, password: string, deviceName = 'ktipen-platform-console') {
    const res: any = await apiClient.post('/platform/auth/login', {
      email,
      password,
      device_name: deviceName,
    });
    const data = res?.data ?? res;
    if (data?.token) {
      localStorage.setItem(PLATFORM_TOKEN_KEY, data.token);
      localStorage.setItem(PLATFORM_USER_KEY, JSON.stringify(data.user));
    }
    return data;
  },

  async me() {
    const token = localStorage.getItem(PLATFORM_TOKEN_KEY);
    const res: any = await apiClient.get('/platform/auth/me', {
      headers: token ? { Authorization: `Bearer ${token}` } : undefined,
    });
    return res?.data ?? res;
  },

  async logout() {
    const token = localStorage.getItem(PLATFORM_TOKEN_KEY);
    try {
      if (token) {
        await apiClient.post('/platform/auth/logout', {}, {
          headers: { Authorization: `Bearer ${token}` },
        });
      }
    } finally {
      localStorage.removeItem(PLATFORM_TOKEN_KEY);
      localStorage.removeItem(PLATFORM_USER_KEY);
    }
  },
};

/**
 * Operational Tenant Authentication & Onboarding
 */
export const operationalAuthService = {
  async login(payload: {
    email: string;
    password: string;
    tenant_id?: number;
    branch_id?: number;
    device_name?: string;
  }) {
    const res: any = await apiClient.post('/auth/login', payload);
    const data = res?.data ?? res;
    if (data?.token) {
      localStorage.setItem(OPERATIONAL_TOKEN_KEY, data.token);
      localStorage.setItem(OPERATIONAL_USER_KEY, JSON.stringify(data.user));
      if (data.active_tenant?.id) {
        localStorage.setItem(ACTIVE_TENANT_KEY, String(data.active_tenant.id));
      }
      if (data.active_branch?.id) {
        localStorage.setItem(ACTIVE_BRANCH_KEY, String(data.active_branch.id));
      }
    }
    return data;
  },

  async registerTenant(payload: {
    owner_name: string;
    store_name: string;
    email: string;
    phone?: string;
    password: string;
    plan_code?: 'FREE' | 'PRO' | 'BUSINESS';
    start_trial?: boolean;
    idempotency_key?: string;
  }) {
    const res: any = await apiClient.post('/auth/register-tenant', payload);
    const data = res?.data ?? res;
    if (data?.token) {
      localStorage.setItem(OPERATIONAL_TOKEN_KEY, data.token);
      localStorage.setItem(OPERATIONAL_USER_KEY, JSON.stringify(data.user));
      if (data.tenant?.id) {
        localStorage.setItem(ACTIVE_TENANT_KEY, String(data.tenant.id));
      }
      if (data.branch?.id) {
        localStorage.setItem(ACTIVE_BRANCH_KEY, String(data.branch.id));
      }
    }
    return data;
  },

  async me() {
    const res: any = await apiClient.get('/auth/me');
    return res?.data ?? res;
  },

  async switchContext(tenantId: number, branchId?: number) {
    const res: any = await apiClient.post('/auth/switch-context', {
      tenant_id: tenantId,
      branch_id: branchId,
    });
    const data = res?.data ?? res;
    localStorage.setItem(ACTIVE_TENANT_KEY, String(tenantId));
    if (data?.active_branch?.id) {
      localStorage.setItem(ACTIVE_BRANCH_KEY, String(data.active_branch.id));
    } else if (branchId) {
      localStorage.setItem(ACTIVE_BRANCH_KEY, String(branchId));
    } else {
      localStorage.removeItem(ACTIVE_BRANCH_KEY);
    }
    return data;
  },

  async getCurrentSubscription(): Promise<TenantSubscriptionSummary | null> {
    const res: any = await apiClient.get('/saas/subscription/current');
    return res?.data ?? null;
  },

  async logout() {
    try {
      await apiClient.post('/auth/logout');
    } finally {
      localStorage.removeItem(OPERATIONAL_TOKEN_KEY);
      localStorage.removeItem(OPERATIONAL_USER_KEY);
      localStorage.removeItem(ACTIVE_TENANT_KEY);
      localStorage.removeItem(ACTIVE_BRANCH_KEY);
    }
  },
};
