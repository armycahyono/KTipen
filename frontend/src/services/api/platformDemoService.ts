import { apiClient } from './apiClient';

export type DemoAccessLevel = 'view' | 'operational' | 'full';

export interface PlatformDemoTenant {
  id: number;
  name: string;
  slug: string;
  business_code: string;
  status: string;
  is_platform_demo: boolean;
  experience_mode?: 'simple' | 'business' | 'professional' | string | null;
  subscription_plan?: string | null;
  access_level: DemoAccessLevel;
  expires_at: string | null;
}

export interface EnterDemoResult {
  token: string;
  token_type: string;
  mode: 'platform_demo';
  access_level: DemoAccessLevel;
  tenant: {
    id: number;
    name: string;
    slug: string;
    business_code: string;
    is_platform_demo: boolean;
  };
}

export interface DemoAccessGrant {
  id: number;
  user_id: number;
  user_name: string;
  user_email: string;
  user_role: string;
  tenant_id: number;
  access_level: DemoAccessLevel;
  granted_by: number | null;
  granted_by_name: string | null;
  expires_at: string | null;
  is_expired: boolean;
  created_at: string;
  updated_at: string;
}

export interface PlatformTeamMember {
  id: number;
  name: string;
  email: string;
  role: string;
  status: string;
}

export const platformDemoService = {
  async getAccessibleDemoTenants(): Promise<PlatformDemoTenant[]> {
    const res: any = await apiClient.get('/platform/demo-tenants');
    return res?.data?.tenants || [];
  },

  async enterDemoTenant(tenantId: number): Promise<EnterDemoResult> {
    const res: any = await apiClient.post(`/platform/demo-tenants/${tenantId}/enter`);
    return res?.data;
  },

  async exitDemoTenant(tenantId?: number): Promise<{ mode: string; exited_tenant_id: number | null }> {
    const res: any = await apiClient.post(
      '/platform/demo-tenants/exit',
      tenantId ? { tenant_id: tenantId } : {}
    );
    return res?.data;
  },

  async getDemoGrants(tenantId: number): Promise<DemoAccessGrant[]> {
    const res: any = await apiClient.get(`/platform/demo-access/tenants/${tenantId}`);
    return res?.data?.grants || [];
  },

  async grantDemoAccess(payload: {
    user_id: number;
    tenant_id: number;
    access_level: DemoAccessLevel;
    expires_at?: string | null;
  }): Promise<any> {
    const res: any = await apiClient.post('/platform/demo-access', payload);
    return res?.data;
  },

  async revokeDemoAccess(tenantId: number, userId: number): Promise<void> {
    await apiClient.delete(`/platform/demo-access/tenants/${tenantId}/users/${userId}`);
  },

  async getPlatformTeam(): Promise<PlatformTeamMember[]> {
    const res: any = await apiClient.get('/platform/team');
    return res?.data?.members || res?.data || [];
  },
};
