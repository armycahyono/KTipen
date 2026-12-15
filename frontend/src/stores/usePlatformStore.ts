import { create } from 'zustand';

export type AppContextType = 'platform' | 'tenant';

export type PlatformTabType =
  | 'dashboard'
  | 'retention'
  | 'tenants'
  | 'demo_env'
  | 'tickets'
  | 'users'
  | 'plans'
  | 'features'
  | 'core_features'
  | 'plan_mapping'
  | 'functional_addons'
  | 'capacity_addons'
  | 'subscriptions'
  | 'billing'
  | 'finance'
  | 'entitlements'
  | 'modules'
  | 'announcements'
  | 'notifications'
  | 'team'
  | 'health'
  | 'backups'
  | 'notes'
  | 'settings'
  | 'landing_page'
  | 'store_templates'
  | 'audit';

export interface TenantItem {
  id: number;
  slug: string;
  name: string;
  business_code: string;
  business_type?: string;
  owner_name: string;
  owner_email: string;
  owner_phone?: string;
  status: 'active' | 'suspended' | 'trial' | 'past_due' | 'inactive';
  current_plan: string;
  branches_count: number;
  active_cashiers_count: number;
  created_at: string;
  subscription_expires_at?: string;
  mrr_amount?: number;
}

export interface DemoSessionContext {
  token: string;
  accessLevel: 'view' | 'operational' | 'full';
  experienceMode?: string | null;
  subscriptionPlan?: string | null;
  tenant: {
    id: number;
    name: string;
    slug: string;
    business_code: string;
    is_platform_demo: boolean;
  };
}

const DEMO_SESSION_STORAGE_KEY = 'salampos_demo_session';

export function readStoredDemoSession(): DemoSessionContext | null {
  try {
    if (typeof window === 'undefined') return null;
    const raw = sessionStorage.getItem(DEMO_SESSION_STORAGE_KEY);
    if (!raw) return null;
    const parsed = JSON.parse(raw);
    if (parsed?.token && parsed?.tenant?.id) {
      return parsed as DemoSessionContext;
    }
    return null;
  } catch {
    return null;
  }
}

function persistDemoSession(session: DemoSessionContext | null): void {
  try {
    if (typeof window === 'undefined') return;
    if (session) {
      sessionStorage.setItem(DEMO_SESSION_STORAGE_KEY, JSON.stringify(session));
    } else {
      sessionStorage.removeItem(DEMO_SESSION_STORAGE_KEY);
    }
    // Bersihkan cache settings tenant sebelumnya agar tidak terbawa antar pergantian tenant demo
    localStorage.removeItem('salampos_store_settings');
  } catch {
    // ignore storage errors
  }
}

interface PlatformState {
  appContext: AppContextType;
  activePlatformTab: PlatformTabType;
  tenantsResetTick: number;
  impersonatedTenant: TenantItem | null;
  demoSession: DemoSessionContext | null;
  platformAnnouncements: Array<{
    id: number;
    title: string;
    message: string;
    level: 'info' | 'warning' | 'urgent';
    is_active: boolean;
    created_at: string;
  }>;

  // Actions
  setAppContext: (ctx: AppContextType) => void;
  setActivePlatformTab: (tab: PlatformTabType) => void;
  triggerTenantsReset: () => void;
  startImpersonation: (tenant: TenantItem) => void;
  stopImpersonation: () => void;
  enterDemoMode: (session: DemoSessionContext) => void;
  exitDemoMode: () => void;
  addAnnouncement: (announcement: {
    title: string;
    message: string;
    level: 'info' | 'warning' | 'urgent';
  }) => void;
  toggleAnnouncement: (id: number) => void;
}

export const usePlatformStore = create<PlatformState>((set) => ({
  appContext: 'platform', // default untuk Super Admin atau switchable
  activePlatformTab: 'dashboard',
  tenantsResetTick: 0,
  impersonatedTenant: null,
  demoSession: readStoredDemoSession(),
  platformAnnouncements: [
    {
      id: 1,
      title: 'Pemeliharaan Server Terjadwal',
      message: 'Akan dilakukan peningkatan infrastruktur database pada hari Minggu pukul 23:00 - 24:00 WIB.',
      level: 'info',
      is_active: true,
      created_at: '2026-11-24',
    },
  ],

  setAppContext: (ctx) => set({ appContext: ctx }),
  setActivePlatformTab: (tab) => set({ activePlatformTab: tab }),
  triggerTenantsReset: () => set((state) => ({ tenantsResetTick: state.tenantsResetTick + 1 })),

  startImpersonation: (tenant) =>
    set({
      impersonatedTenant: tenant,
      appContext: 'tenant', // Langsung alihkan layar ke Business App toko yang dibantu
    }),

  stopImpersonation: () =>
    set({
      impersonatedTenant: null,
      appContext: 'platform', // Kembali ke Platform Console
    }),

  enterDemoMode: (session) => {
    persistDemoSession(session);
    set({
      demoSession: session,
      impersonatedTenant: null,
      appContext: 'tenant',
    });
  },

  exitDemoMode: () => {
    persistDemoSession(null);
    set({
      demoSession: null,
      impersonatedTenant: null,
      appContext: 'platform',
      activePlatformTab: 'demo_env',
    });
  },

  addAnnouncement: (item) =>
    set((state) => ({
      platformAnnouncements: [
        {
          id: Date.now(),
          ...item,
          is_active: true,
          created_at: new Date().toISOString().split('T')[0],
        },
        ...state.platformAnnouncements,
      ],
    })),

  toggleAnnouncement: (id) =>
    set((state) => ({
      platformAnnouncements: state.platformAnnouncements.map((a) =>
        a.id === id ? { ...a, is_active: !a.is_active } : a
      ),
    })),
}));
