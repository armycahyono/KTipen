import { BusinessTab } from '../App';
import { PlatformTabType } from '../stores/usePlatformStore';

export type UserRole =
  | 'cashier'
  | 'supervisor'
  | 'admin'
  | 'owner'
  | 'super_admin'
  | 'platform_finance'
  | 'platform_support';

export const BUSINESS_ROUTES: Record<BusinessTab, string> = {
  dashboard: '#/dashboard',
  pos: '#/pos',
  sales_history: '#/sales-history',
  catalog: '#/catalog',
  inventory: '#/inventory',
  procurement: '#/procurement',
  crm: '#/crm',
  organization: '#/organization',
  finance: '#/finance',
  reports: '#/reports',
  store_settings: '#/store-settings',
  audit_logs: '#/audit-logs',
  support_tickets: '#/support-tickets',
  devices: '#/devices',
  preferences: '#/preferences',
};

export const PLATFORM_ROUTES: Record<string, string> = {
  dashboard: '#/platform/dashboard',
  retention: '#/platform/retention',
  tenants: '#/platform/tenants',
  entitlements: '#/platform/entitlements',
  demo_env: '#/platform/demo-environment',
  users: '#/platform/users',
  tickets: '#/platform/tickets',
  plans: '#/platform/plans',
  features: '#/platform/features',
  core_features: '#/platform/core-features',
  plan_mapping: '#/platform/plan-mapping',
  functional_addons: '#/platform/functional-addons',
  capacity_addons: '#/platform/capacity-addons',
  subscriptions: '#/platform/subscriptions',
  billing: '#/platform/billing',
  finance: '#/platform/finance',
  announcements: '#/platform/announcements',
  notifications: '#/platform/notifications',
  team: '#/platform/team',
  health: '#/platform/health',
  backups: '#/platform/backups',
  notes: '#/platform/notes',
  landing_page: '#/platform/landing-page',
  store_templates: '#/platform/store-templates',
  audit: '#/platform/audit',
};

export const PLATFORM_ROLE_PERMISSIONS: Record<
  'super_admin' | 'platform_finance' | 'platform_support',
  PlatformTabType[]
> = {
  super_admin: [
    'dashboard',
    'retention',
    'tenants',
    'entitlements',
    'demo_env',
    'tickets',
    'users',
    'plans',
    'features',
    'core_features',
    'plan_mapping',
    'functional_addons',
    'capacity_addons',
    'subscriptions',
    'billing',
    'finance',
    'modules',
    'announcements',
    'notifications',
    'team',
    'health',
    'backups',
    'notes',
    'settings',
    'landing_page',
    'store_templates',
    'audit',
  ],
  platform_finance: ['dashboard', 'demo_env', 'plans', 'core_features', 'subscriptions', 'billing', 'finance', 'notifications', 'notes'],
  platform_support: [
    'dashboard',
    'retention',
    'tenants',
    'entitlements',
    'core_features',
    'subscriptions',
    'demo_env',
    'users',
    'tickets',
    'announcements',
    'notifications',
    'health',
    'notes',
  ],
};

export const ROLE_PERMISSIONS: Record<UserRole, BusinessTab[]> = {
  cashier: ['pos', 'sales_history', 'crm', 'support_tickets', 'preferences'],
  supervisor: ['dashboard', 'pos', 'sales_history', 'reports', 'inventory', 'crm', 'audit_logs', 'support_tickets', 'preferences'],
  admin: [
    'dashboard',
    'pos',
    'sales_history',
    'reports',
    'catalog',
    'inventory',
    'procurement',
    'crm',
    'organization',
    'finance',
    'store_settings',
    'audit_logs',
    'support_tickets',
    'devices',
    'preferences',
  ],
  owner: [
    'dashboard',
    'pos',
    'sales_history',
    'reports',
    'catalog',
    'inventory',
    'procurement',
    'finance',
    'crm',
    'organization',
    'store_settings',
    'audit_logs',
    'support_tickets',
    'devices',
    'preferences',
  ],
  super_admin: [
    'dashboard',
    'pos',
    'sales_history',
    'reports',
    'catalog',
    'inventory',
    'procurement',
    'finance',
    'crm',
    'organization',
    'store_settings',
    'audit_logs',
    'support_tickets',
    'devices',
    'preferences',
  ],
  platform_finance: [],
  platform_support: [],
};

export function normalizeUserRole(rawRole?: string, _email?: string): UserRole {
  const role = (rawRole || '').toLowerCase().trim();
  if (role === 'super_admin' || role === 'superadmin' || role === 'platform_admin') return 'super_admin';
  if (role === 'platform_finance') return 'platform_finance';
  if (role === 'platform_support') return 'platform_support';
  if (role === 'owner' || role === 'pemilik') return 'owner';
  if (role === 'admin' || role === 'admin_toko' || role === 'store_admin') return 'admin';
  if (role === 'supervisor' || role === 'spv') return 'supervisor';
  return 'cashier';
}

export function isPlatformRole(role: UserRole): boolean {
  return role === 'super_admin' || role === 'platform_finance' || role === 'platform_support';
}

export function canAccessPlatformTab(role: UserRole, tab: PlatformTabType): boolean {
  if (!isPlatformRole(role)) return false;
  const allowed = PLATFORM_ROLE_PERMISSIONS[role as 'super_admin' | 'platform_finance' | 'platform_support'];
  return allowed ? allowed.includes(tab) : false;
}

export function canAccessBusinessTab(role: UserRole, tab: BusinessTab): boolean {
  const allowed = ROLE_PERMISSIONS[role] || ROLE_PERMISSIONS.cashier;
  return allowed.includes(tab);
}

export function parseHashRoute(): {
  context: 'tenant' | 'platform';
  businessTab?: BusinessTab;
  platformTab?: PlatformTabType;
} {
  const hash = window.location.hash || '#/pos';

  if (hash.startsWith('#/platform')) {
    const cleanHash = hash.split('?')[0];
    const matchedEntry = Object.entries(PLATFORM_ROUTES).find(([, route]) => route === cleanHash);
    if (matchedEntry) {
      return {
        context: 'platform',
        platformTab: matchedEntry[0] as PlatformTabType,
      };
    }
    const parts = cleanHash.split('/');
    const rawSlug = parts[2] || 'dashboard';
    const pTab = rawSlug.replace(/-/g, '_') as PlatformTabType;
    return {
      context: 'platform',
      platformTab: pTab,
    };
  }

  if (hash === '#/audit_logs') {
    return {
      context: 'tenant',
      businessTab: 'audit_logs',
    };
  }

  const tabMatch = Object.entries(BUSINESS_ROUTES).find(([_, h]) => h === hash);
  if (tabMatch) {
    return {
      context: 'tenant',
      businessTab: tabMatch[0] as BusinessTab,
    };
  }

  return {
    context: 'tenant',
    businessTab: 'pos',
  };
}

export function setHashRoute(context: 'tenant' | 'platform', tab: string) {
  if (context === 'platform') {
    const targetHash = PLATFORM_ROUTES[tab] || `#/platform/${tab}`;
    if (window.location.hash !== targetHash) {
      window.location.hash = targetHash;
    }
  } else {
    const targetHash = BUSINESS_ROUTES[tab as BusinessTab] || `/#${tab}`;
    if (window.location.hash !== targetHash) {
      window.location.hash = targetHash;
    }
  }
}
