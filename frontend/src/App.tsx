import React, { useState, useEffect, useCallback, useMemo, Suspense, lazy } from 'react';
import { storeSettingsService } from './services/api/storeSettingsService';
import { PaymentModal } from './features/sales/PaymentModal';
import { ReceiptModal } from './features/sales/ReceiptModal';
import { ShiftModal } from './features/sales/ShiftModal';
import { LoginModal } from './features/auth/LoginModal';
import { ForgotPasswordModal } from './features/auth/ForgotPasswordModal';
import { NewTenantOnboardingModal } from './features/auth/NewTenantOnboardingModal';

const PosCashierScreen = lazy(() =>
  import('./features/sales/PosCashierScreen').then((m) => ({ default: m.PosCashierScreen }))
);
const SalesHistoryScreen = lazy(() =>
  import('./features/sales/SalesHistoryScreen').then((m) => ({ default: m.SalesHistoryScreen }))
);
const ReportingScreen = lazy(() =>
  import('./features/reporting/ReportingScreen').then((m) => ({ default: m.ReportingScreen }))
);
const CatalogManagementScreen = lazy(() =>
  import('./features/catalog/CatalogManagementScreen').then((m) => ({ default: m.CatalogManagementScreen }))
);
const InventoryScreen = lazy(() =>
  import('./features/inventory/InventoryScreen').then((m) => ({ default: m.InventoryScreen }))
);
const ExpenseScreen = lazy(() =>
  import('./features/expense/ExpenseScreen').then((m) => ({ default: m.ExpenseScreen }))
);
const CustomerCrmScreen = lazy(() =>
  import('./features/crm/CustomerCrmScreen').then((m) => ({ default: m.CustomerCrmScreen }))
);
const OrganizationManagementPanel = lazy(() =>
  import('./features/settings/OrganizationManagementPanel').then((m) => ({
    default: m.OrganizationManagementPanel,
  }))
);
const ProcurementScreen = lazy(() =>
  import('./features/procurement/ProcurementScreen').then((m) => ({ default: m.ProcurementScreen }))
);
const DeviceSettingsScreen = lazy(() =>
  import('./features/settings/DeviceSettingsScreen').then((m) => ({ default: m.DeviceSettingsScreen }))
);
const MyPreferencesScreen = lazy(() =>
  import('./features/settings/MyPreferencesScreen').then((m) => ({ default: m.MyPreferencesScreen }))
);
const StoreSettingsScreen = lazy(() =>
  import('./features/settings/StoreSettingsScreen').then((m) => ({ default: m.StoreSettingsScreen }))
);
const TenantAuditScreen = lazy(() =>
  import('./features/settings/TenantAuditScreen').then((m) => ({ default: m.TenantAuditScreen }))
);
const TenantSupportTicketsScreen = lazy(() =>
  import('./features/saas/TenantSupportTicketsScreen').then((m) => ({ default: m.TenantSupportTicketsScreen }))
);

// Navigation & Layout Components
import { BusinessSidebar } from './components/navigation/BusinessSidebar';
import { BusinessHeader } from './components/navigation/BusinessHeader';
import { MobileBottomNavigation } from './components/navigation/MobileBottomNavigation';
import { initCapacitorBridge, setNativeStatusBarTheme } from './utils/capacitorBridge';
import { CommandPaletteModal } from './components/navigation/CommandPaletteModal';
import { SupportModeBanner } from './components/layout/SupportModeBanner';
import { SubscriptionBanner } from './components/layout/SubscriptionBanner';
import { OfflineBanner } from './components/feedback/OfflineBanner';
import { SwUpdateBanner } from './components/common/SwUpdateBanner';

// Platform Super Admin Console Components (Lazy-loaded so Tenant/POS bundles stay lean)
const PlatformAdminLayout = lazy(() =>
  import('./features/platform/PlatformAdminLayout').then((m) => ({ default: m.PlatformAdminLayout }))
);
const PlatformDashboardScreen = lazy(() =>
  import('./features/platform/PlatformDashboardScreen').then((m) => ({ default: m.PlatformDashboardScreen }))
);
const TenantDirectoryScreen = lazy(() =>
  import('./features/platform/TenantDirectoryScreen').then((m) => ({ default: m.TenantDirectoryScreen }))
);
const PlatformCatalogScreen = lazy(() =>
  import('./features/platform/PlatformCatalogScreen').then((m) => ({ default: m.PlatformCatalogScreen }))
);
const PlatformSubscriptionsScreen = lazy(() =>
  import('./features/platform/PlatformSubscriptionsScreen').then((m) => ({ default: m.PlatformSubscriptionsScreen }))
);
const PlatformEntitlementInspectorScreen = lazy(() =>
  import('./features/platform/PlatformEntitlementInspectorScreen').then((m) => ({
    default: m.PlatformEntitlementInspectorScreen,
  }))
);
const PlatformBillingScreen = lazy(() =>
  import('./features/platform/PlatformBillingScreen').then((m) => ({ default: m.PlatformBillingScreen }))
);
const PlatformFinanceScreen = lazy(() =>
  import('./features/platform/PlatformFinanceScreen').then((m) => ({ default: m.PlatformFinanceScreen }))
);
const PlatformAnnouncementsScreen = lazy(() =>
  import('./features/platform/PlatformAnnouncementsScreen').then((m) => ({ default: m.PlatformAnnouncementsScreen }))
);
const PlatformNotificationsScreen = lazy(() =>
  import('./features/platform/PlatformNotificationsScreen').then((m) => ({ default: m.PlatformNotificationsScreen }))
);
const PlatformAuditTrailScreen = lazy(() =>
  import('./features/platform/PlatformAuditTrailScreen').then((m) => ({ default: m.PlatformAuditTrailScreen }))
);
const PlatformLandingPageScreen = lazy(() =>
  import('./features/platform/PlatformLandingPageScreen').then((m) => ({ default: m.PlatformLandingPageScreen }))
);
const PlatformStoreTemplatesScreen = lazy(() =>
  import('./features/platform/PlatformStoreTemplatesScreen').then((m) => ({
    default: m.PlatformStoreTemplatesScreen,
  }))
);
const PlatformRetentionScreen = lazy(() =>
  import('./features/platform/PlatformRetentionScreen').then((m) => ({ default: m.PlatformRetentionScreen }))
);
const PlatformTicketsScreen = lazy(() =>
  import('./features/platform/PlatformTicketsScreen').then((m) => ({ default: m.PlatformTicketsScreen }))
);
const PlatformTeamScreen = lazy(() =>
  import('./features/platform/PlatformTeamScreen').then((m) => ({ default: m.PlatformTeamScreen }))
);
const PlatformUsersScreen = lazy(() =>
  import('./features/platform/PlatformUsersScreen').then((m) => ({ default: m.PlatformUsersScreen }))
);
const PlatformBackupScreen = lazy(() =>
  import('./features/platform/PlatformBackupScreen').then((m) => ({ default: m.PlatformBackupScreen }))
);
const PlatformHealthScreen = lazy(() =>
  import('./features/platform/PlatformHealthScreen').then((m) => ({ default: m.PlatformHealthScreen }))
);
const PlatformNotesScreen = lazy(() =>
  import('./features/platform/PlatformNotesScreen').then((m) => ({ default: m.PlatformNotesScreen }))
);
const PlatformDemoEnvironmentScreen = lazy(() =>
  import('./features/platform/PlatformDemoEnvironmentScreen').then((m) => ({
    default: m.PlatformDemoEnvironmentScreen,
  }))
);

import { usePosStore } from './stores/usePosStore';
import { resolveTenantIdFromUser } from './stores/posPersistence';
import { usePlatformStore, type PlatformTabType } from './stores/usePlatformStore';
import { useExperienceStore } from './stores/useExperienceStore';
import {
  getEntitledBusinessTabIds,
  getUnifiedNavigationItems,
  resolveUnifiedTabTitle,
} from './components/navigation/navigationConfig';
import { posService } from './services/api/posService';
import { apiClient } from './services/api/apiClient';
import { ToastProvider } from './components/ui';
import {
  getEcosystemInfo,
  getTokenStorageKey,
  getUserStorageKey,
} from './utils/ecosystem';
import {
  parseHashRoute,
  setHashRoute,
  canAccessBusinessTab,
  canAccessPlatformTab,
  isPlatformRole,
  normalizeUserRole,
} from './utils/navigation';

export type BusinessTab =
  | 'dashboard'
  | 'pos'
  | 'sales_history'
  | 'catalog'
  | 'inventory'
  | 'procurement'
  | 'crm'
  | 'organization'
  | 'finance'
  | 'reports'
  | 'store_settings'
  | 'audit_logs'
  | 'support_tickets'
  | 'devices'
  | 'preferences';

export const App: React.FC = () => {
  const { appContext, activePlatformTab, impersonatedTenant, demoSession, setAppContext, setActivePlatformTab } =
    usePlatformStore();
  const [activeTab, setActiveTabState] = useState<BusinessTab>('pos');

  // Command Palette State (Ctrl + K)
  const [isCommandPaletteOpen, setIsCommandPaletteOpen] = useState(false);

  // Auth Modals State
  const [isLoginModalOpen, setIsLoginModalOpen] = useState(false);
  const [isForgotPasswordOpen, setIsForgotPasswordOpen] = useState(false);
  const [isOnboardingOpen, setIsOnboardingOpen] = useState(false);

  const [currentUser, setCurrentUser] = useState<any>(null);
  const [isAuthChecked, setIsAuthChecked] = useState(false);
  const { setActiveShift } = usePosStore();

  useEffect(() => {
    setNativeStatusBarTheme(Boolean(currentUser));
  }, [currentUser]);

  useEffect(() => {
    const onUserUpdated = (e: Event) => {
      const detail = (e as CustomEvent)?.detail;
      if (detail) {
        setCurrentUser((prev: any) => (prev ? { ...prev, ...detail } : detail));
      }
    };
    window.addEventListener('salampos:user-updated', onUserUpdated);
    return () => window.removeEventListener('salampos:user-updated', onUserUpdated);
  }, []);

  useEffect(() => {
    return initCapacitorBridge({
      onDeepLinkRoute: (target) => {
        if (target.startsWith('#/')) {
          window.location.hash = target;
        }
      },
    });
  }, []);

  const tabTitles: Record<string, string> = {
    dashboard: 'Beranda',
    pos: 'Kasir (POS)',
    sales_history: 'Transaksi',
    catalog: 'Produk',
    inventory: 'Persediaan',
    procurement: 'Pembelian',
    crm: 'Pelanggan',
    organization: 'Karyawan & Organisasi',
    finance: 'Pengeluaran',
    reports: 'Laporan',
    store_settings: 'Pengaturan',
    audit_logs: 'Log Aktivitas',
    support_tickets: 'Bantuan',
    devices: 'Perangkat Kasir',
    preferences: 'Preferensi',
  };

  const userRole = normalizeUserRole(currentUser?.role, currentUser?.email);
  const experienceConfig = useExperienceStore((s) => s.config);
  const fetchExperienceConfig = useExperienceStore((s) => s.fetchConfiguration);
  const hasAppliedDefaultTabRef = React.useRef(false);

  useEffect(() => {
    if (hasAppliedDefaultTabRef.current || !experienceConfig) return;
    const rawHash = typeof window !== 'undefined' ? window.location.hash : '';
    const hasExplicitDeepLink = rawHash && rawHash !== '#' && rawHash !== '#/';
    const preferredStart = experienceConfig.user_preferences?.effective_default_tab as BusinessTab | null | undefined;
    hasAppliedDefaultTabRef.current = true;
    if (!hasExplicitDeepLink && preferredStart && canAccessBusinessTab(userRole, preferredStart)) {
      setActiveTabState(preferredStart);
    }
  }, [experienceConfig, userRole]);

  const unifiedNavItems = useMemo(
    () => getUnifiedNavigationItems(experienceConfig, userRole),
    [experienceConfig, userRole]
  );

  const visibleBusinessTabIds = useMemo(
    () => new Set<BusinessTab>(unifiedNavItems.map((i) => i.id)),
    [unifiedNavItems]
  );

  // Mode pengalaman (Simple/Business/Professional) hanya menyederhanakan menu sidebar,
  // TIDAK boleh memblokir akses ke fitur yang berhak digunakan tenant (AUD3-HIGH-03).
  const entitledBusinessTabIds = useMemo(
    () => getEntitledBusinessTabIds(experienceConfig, userRole),
    [experienceConfig, userRole]
  );

  const activeTabTitle = useMemo(
    () => resolveUnifiedTabTitle(activeTab, unifiedNavItems, tabTitles),
    [activeTab, unifiedNavItems]
  );

  // Safe navigation with RBAC + Entitlement check (tanpa memblokir fitur hidden_by_mode)
  const navigateToBusinessTab = useCallback(
    (tab: BusinessTab) => {
      const roleAllowed = canAccessBusinessTab(userRole, tab);
      const entitlementAllowed = !experienceConfig || entitledBusinessTabIds.has(tab);

      if (!roleAllowed || !entitlementAllowed) {
        const fallbackTab: BusinessTab = visibleBusinessTabIds.has('pos')
          ? 'pos'
          : unifiedNavItems[0]?.id || 'pos';
        setActiveTabState(fallbackTab);
        setHashRoute('tenant', fallbackTab);
        return;
      }
      setActiveTabState(tab);
      setHashRoute('tenant', tab);
    },
    [userRole, experienceConfig, entitledBusinessTabIds, visibleBusinessTabIds, unifiedNavItems]
  );

  const navigateToPlatformTab = useCallback(
    (tab: PlatformTabType) => {
      if (!isPlatformRole(userRole)) {
        navigateToBusinessTab('pos');
        return;
      }
      const safeTab = canAccessPlatformTab(userRole, tab) ? tab : 'dashboard';
      setActivePlatformTab(safeTab);
      setHashRoute('platform', safeTab);
    },
    [userRole, navigateToBusinessTab, setActivePlatformTab]
  );

  const loadActiveShift = async () => {
    try {
      const shift = await posService.getCurrentShift();
      if (shift) {
        setActiveShift(shift);
      }
    } catch (err) {
      console.warn('Gagal memuat shift kasir aktif:', err);
    }
  };

  // 1. Initial auth, impersonation ticket & routing setup
  useEffect(() => {
    let active = true;
    const tokenKey = getTokenStorageKey();
    const userKey = getUserStorageKey();

    const extractTicket = (): string | null => {
      if (typeof window === 'undefined') return null;
      const searchParams = new URLSearchParams(window.location.search);
      const fromSearch = searchParams.get('impersonate_ticket');
      if (fromSearch) return fromSearch;
      const hashQueryIdx = window.location.hash.indexOf('?');
      if (hashQueryIdx !== -1) {
        const hashParams = new URLSearchParams(window.location.hash.slice(hashQueryIdx + 1));
        return hashParams.get('impersonate_ticket');
      }
      return null;
    };

    const init = async () => {
      if (typeof window !== 'undefined' && window.location.hash.startsWith('#/onboarding')) {
        setIsOnboardingOpen(true);
      }

      const ticket = extractTicket();
      if (ticket) {
        try {
          const res: any = await apiClient.post('/auth/exchange-impersonate-ticket', { ticket });
          if (!active) return;
          const payload = res.data;
          if (payload?.token && payload?.user) {
            localStorage.setItem(tokenKey, payload.token);
            localStorage.setItem(userKey, JSON.stringify(payload.user));
            setCurrentUser(payload.user);
            setIsLoginModalOpen(false);
            if (payload.impersonated_tenant) {
              usePlatformStore.getState().startImpersonation(payload.impersonated_tenant);
            } else {
              setAppContext('tenant');
            }
            window.history.replaceState(null, '', `${window.location.pathname}#/dashboard`);
            setActiveTabState('dashboard');
            setIsAuthChecked(true);
            return;
          }
        } catch {
          // Abaikan tiket kedaluwarsa dan lanjutkan pengecekan sesi normal
        }
      }

      const token = localStorage.getItem(tokenKey);
      const storedUser = localStorage.getItem(userKey);

      if (!token) {
        setCurrentUser(null);
        setIsLoginModalOpen(true);
      } else {
        if (storedUser) {
          try {
            const user = JSON.parse(storedUser);
            setCurrentUser(user);
          } catch {
            localStorage.removeItem(tokenKey);
            localStorage.removeItem(userKey);
            setCurrentUser(null);
            setIsLoginModalOpen(true);
          }
        }
        loadActiveShift();
      }
      if (active) {
        setIsAuthChecked(true);
      }
    };

    init();
    return () => {
      active = false;
    };
  }, [setActiveShift, setAppContext]);

  // 2. Hashchange listener for Browser History (Back / Forward / Direct URL)
  useEffect(() => {
    if (!isAuthChecked) return;

    const handleHashSync = () => {
      const parsed = parseHashRoute();
      if (parsed.context === 'platform') {
        const role = normalizeUserRole(currentUser?.role, currentUser?.email);
        if (isPlatformRole(role)) {
          setAppContext('platform');
          const requestedTab = parsed.platformTab || 'dashboard';
          const safeTab = canAccessPlatformTab(role, requestedTab) ? requestedTab : 'dashboard';
          setActivePlatformTab(safeTab);
          if (safeTab !== requestedTab) {
            setHashRoute('platform', safeTab);
          }
        } else if (currentUser) {
          // Deny non-platform user from platform routes
          setAppContext('tenant');
          navigateToBusinessTab('pos');
        }
      } else {
        setAppContext('tenant');
        const targetTab = parsed.businessTab || 'pos';
        if (!currentUser) {
          setActiveTabState(targetTab);
          return;
        }
        const role = normalizeUserRole(currentUser?.role, currentUser?.email);
        if (canAccessBusinessTab(role, targetTab)) {
          setActiveTabState(targetTab);
        } else {
          navigateToBusinessTab('pos');
        }
      }
    };

    // Initial check on load after auth state is resolved
    handleHashSync();

    window.addEventListener('hashchange', handleHashSync);
    return () => window.removeEventListener('hashchange', handleHashSync);
  }, [isAuthChecked, currentUser, setAppContext, setActivePlatformTab, navigateToBusinessTab]);

  // Sinkronkan aturan operasional kasir, konfigurasi EML, & partisi persistensi POS saat tenant/user aktif
  useEffect(() => {
    if (!isAuthChecked || !currentUser || appContext !== 'tenant') return;
    const effectiveTenantId =
      Number(demoSession?.tenant?.id || impersonatedTenant?.id || resolveTenantIdFromUser(currentUser) || 0);
    const effectiveUserId = Number(currentUser?.id || 0);
    if (effectiveTenantId > 0 && effectiveUserId > 0) {
      usePosStore.getState().syncPersistenceContext({
        tenantId: effectiveTenantId,
        userId: effectiveUserId,
      });
    }
    fetchExperienceConfig();
    storeSettingsService
      .getAll()
      .then((bundle) => {
        if (bundle?.pos_settings) {
          usePosStore.getState().syncStorePosSettings(bundle.pos_settings);
        }
      })
      .catch(() => {
        // Fallback menggunakan cache lokal bila offline
      });
  }, [isAuthChecked, currentUser, appContext, impersonatedTenant?.id, demoSession?.tenant?.id, fetchExperienceConfig]);

  // Alihkan hanya jika tab aktif memang tidak diizinkan oleh RBAC/entitlement (bukan karena mode Simple)
  useEffect(() => {
    if (!experienceConfig || appContext !== 'tenant') return;
    if (!entitledBusinessTabIds.has(activeTab)) {
      const fallbackTab: BusinessTab = visibleBusinessTabIds.has('dashboard')
        ? 'dashboard'
        : visibleBusinessTabIds.has('pos')
        ? 'pos'
        : unifiedNavItems[0]?.id || 'pos';
      setActiveTabState(fallbackTab);
      setHashRoute('tenant', fallbackTab);
    }
  }, [experienceConfig, appContext, activeTab, entitledBusinessTabIds, visibleBusinessTabIds, unifiedNavItems]);

  // Global Ctrl + K for Command Palette
  useEffect(() => {
    const handleKeyDown = (e: KeyboardEvent) => {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        setIsCommandPaletteOpen((prev) => !prev);
      }
    };
    window.addEventListener('keydown', handleKeyDown);
    return () => window.removeEventListener('keydown', handleKeyDown);
  }, []);

  const handleLoginSuccess = (user: any) => {
    localStorage.removeItem('salampos_cached_customers');
    localStorage.removeItem('salampos_store_settings');
    localStorage.removeItem('salampos_crm_settings');
    localStorage.removeItem('salampos_active_branch');
    Object.keys(localStorage).forEach((key) => {
      if (key.startsWith('salampos_branch_warehouses_') || key.startsWith('salampos_active_warehouse_')) {
        localStorage.removeItem(key);
      }
    });
    usePosStore.getState().detachSessionState();
    usePosStore.getState().setCachedCustomers([]);
    const nextTenantId = resolveTenantIdFromUser(user);
    const nextUserId = Number(user?.id || 0);
    if (nextTenantId > 0 && nextUserId > 0) {
      usePosStore.getState().syncPersistenceContext({
        tenantId: nextTenantId,
        userId: nextUserId,
      });
    }
    setCurrentUser(user);
    setIsLoginModalOpen(false);
    const role = normalizeUserRole(user?.role, user?.email);
    const eco = getEcosystemInfo();
    if (isPlatformRole(role) && !eco.is_multi_host) {
      setAppContext('platform');
      setActivePlatformTab('dashboard');
      setHashRoute('platform', 'dashboard');
    } else {
      setAppContext('tenant');
      navigateToBusinessTab('pos');
      loadActiveShift();
    }
  };

  const handleLogout = () => {
    localStorage.removeItem(getTokenStorageKey());
    localStorage.removeItem(getUserStorageKey());
    localStorage.removeItem('salampos_cached_customers');
    localStorage.removeItem('salampos_store_settings');
    localStorage.removeItem('salampos_crm_settings');
    localStorage.removeItem('salampos_active_branch');
    Object.keys(localStorage).forEach((key) => {
      if (key.startsWith('salampos_branch_warehouses_') || key.startsWith('salampos_active_warehouse_')) {
        localStorage.removeItem(key);
      }
    });
    usePosStore.getState().detachSessionState();
    usePosStore.getState().setCachedCustomers([]);
    usePosStore.getState().setActiveBranch(0, 'Cabang Utama');
    useExperienceStore.getState().reset();
    usePlatformStore.getState().exitDemoMode();
    hasAppliedDefaultTabRef.current = false;
    setCurrentUser(null);
    setActiveShift(null);
    setAppContext('tenant');
    navigateToBusinessTab('pos');
    setIsLoginModalOpen(true);
  };

  useEffect(() => {
    const onAuthExpired = () => {
      handleLogout();
    };
    window.addEventListener('ktipen:auth-expired', onAuthExpired);
    return () => window.removeEventListener('ktipen:auth-expired', onAuthExpired);
  }, []);

  const handleOnboardingComplete = (userPayload: any) => {
    if (userPayload && userPayload.email) {
      setCurrentUser(userPayload);
      setIsLoginModalOpen(false);
    }
    setIsOnboardingOpen(false);
    setAppContext('tenant');
    fetchExperienceConfig();
    const nextRole = normalizeUserRole(userPayload?.role, userPayload?.email);
    const targetTab: BusinessTab = canAccessBusinessTab(nextRole, 'dashboard') ? 'dashboard' : 'pos';
    setActiveTabState(targetTab);
    setHashRoute('tenant', targetTab);
  };

  // 0. FULL-PAGE AUTH GATE (Jika belum login / belum memiliki token)
  if (!isAuthChecked) {
    return null;
  }

  if (!currentUser) {
    return (
      <ToastProvider>
        <LoginModal
          isOpen={true}
          fullPage={true}
          onSuccess={handleLoginSuccess}
          onOpenForgotPassword={() => setIsForgotPasswordOpen(true)}
          onOpenOnboarding={() => setIsOnboardingOpen(true)}
        />
        <ForgotPasswordModal
          isOpen={isForgotPasswordOpen}
          onClose={() => setIsForgotPasswordOpen(false)}
          onSuccess={() => {
            setIsForgotPasswordOpen(false);
          }}
        />
        <NewTenantOnboardingModal
          isOpen={isOnboardingOpen}
          onClose={() => setIsOnboardingOpen(false)}
          onComplete={handleOnboardingComplete}
        />
      </ToastProvider>
    );
  }

  // 1. JIKA BERADA DI DALAM LINGKUNGAN PLATFORM MANAGEMENT (SUPER ADMIN ONLY)
  if (appContext === 'platform') {
    return (
      <ToastProvider>
        <Suspense
          fallback={
            <div className="min-h-screen flex items-center justify-center bg-slate-50 text-xs font-bold text-slate-500">
              Memuat Platform Console...
            </div>
          }
        >
          <PlatformAdminLayout onLogout={handleLogout}>
          <OfflineBanner />
          <SwUpdateBanner />
          {activePlatformTab === 'dashboard' && <PlatformDashboardScreen />}
          {activePlatformTab === 'retention' && <PlatformRetentionScreen />}
          {activePlatformTab === 'tenants' && <TenantDirectoryScreen />}
          {activePlatformTab === 'entitlements' && <PlatformEntitlementInspectorScreen />}
          {activePlatformTab === 'demo_env' && <PlatformDemoEnvironmentScreen />}
          {activePlatformTab === 'tickets' && <PlatformTicketsScreen />}
          {activePlatformTab === 'plans' && <PlatformCatalogScreen section="plans" />}
          {activePlatformTab === 'features' && <PlatformCatalogScreen section="features" />}
          {activePlatformTab === 'core_features' && <PlatformCatalogScreen section="core_features" />}
          {activePlatformTab === 'plan_mapping' && <PlatformCatalogScreen section="plan_mapping" />}
          {activePlatformTab === 'functional_addons' && <PlatformCatalogScreen section="functional_addons" />}
          {activePlatformTab === 'capacity_addons' && <PlatformCatalogScreen section="capacity_addons" />}
          {activePlatformTab === 'subscriptions' && <PlatformSubscriptionsScreen />}
          {activePlatformTab === 'billing' && <PlatformBillingScreen />}
          {activePlatformTab === 'finance' && <PlatformFinanceScreen />}
          {activePlatformTab === 'announcements' && <PlatformAnnouncementsScreen />}
          {activePlatformTab === 'notifications' && <PlatformNotificationsScreen />}
          {activePlatformTab === 'team' && <PlatformTeamScreen />}
          {activePlatformTab === 'users' && <PlatformUsersScreen />}
          {activePlatformTab === 'health' && <PlatformHealthScreen />}
          {activePlatformTab === 'backups' && <PlatformBackupScreen />}
          {activePlatformTab === 'audit' && <PlatformAuditTrailScreen />}
          {activePlatformTab === 'notes' && <PlatformNotesScreen />}
          {activePlatformTab === 'landing_page' && <PlatformLandingPageScreen />}
          {activePlatformTab === 'store_templates' && <PlatformStoreTemplatesScreen />}

          {/* Global Modals */}
          <LoginModal
            isOpen={isLoginModalOpen}
            onSuccess={handleLoginSuccess}
            onClose={() => setIsLoginModalOpen(false)}
            onOpenForgotPassword={() => setIsForgotPasswordOpen(true)}
            onOpenOnboarding={() => setIsOnboardingOpen(true)}
          />
          <ForgotPasswordModal
            isOpen={isForgotPasswordOpen}
            onClose={() => setIsForgotPasswordOpen(false)}
            onSuccess={() => {
              setIsLoginModalOpen(true);
            }}
          />
          <NewTenantOnboardingModal
            isOpen={isOnboardingOpen}
            onClose={() => setIsOnboardingOpen(false)}
            onComplete={handleOnboardingComplete}
          />
        </PlatformAdminLayout>
        </Suspense>
      </ToastProvider>
    );
  }

  const effectiveTenantName = demoSession
    ? demoSession.tenant.name
    : impersonatedTenant
    ? impersonatedTenant.name
    : currentUser?.store || 'KTipen Store';

  const businessHeaderEl = (
    <BusinessHeader
      activeTab={activeTab}
      activeTabTitle={activeTabTitle}
      tenantName={effectiveTenantName}
      onOpenCommandPalette={() => setIsCommandPaletteOpen(true)}
      onOpenLoginModal={() => setIsLoginModalOpen(true)}
      currentUser={currentUser}
      onLogout={handleLogout}
      onSelectTab={navigateToBusinessTab}
    />
  );

  const businessScreenContent = (
    <>
      {activeTab === 'dashboard' && (
        <ReportingScreen
          mode="dashboard"
          onOpenReports={() => navigateToBusinessTab('reports')}
        />
      )}
      {activeTab === 'pos' && <PosCashierScreen headerSlot={businessHeaderEl} />}
      {activeTab === 'sales_history' && <SalesHistoryScreen />}
      {activeTab === 'catalog' && <CatalogManagementScreen />}
      {activeTab === 'inventory' && <InventoryScreen />}
      {activeTab === 'procurement' && <ProcurementScreen />}
      {activeTab === 'crm' && <CustomerCrmScreen />}
      {activeTab === 'organization' && (
        <div className="p-3 sm:p-6 max-w-6xl mx-auto w-full">
          <OrganizationManagementPanel />
        </div>
      )}
      {activeTab === 'finance' && <ExpenseScreen />}
      {activeTab === 'reports' && <ReportingScreen mode="reports" />}
      {activeTab === 'store_settings' && <StoreSettingsScreen />}
      {activeTab === 'audit_logs' && <TenantAuditScreen />}
      {activeTab === 'support_tickets' && <TenantSupportTicketsScreen />}
      {activeTab === 'devices' && <DeviceSettingsScreen />}
      {activeTab === 'preferences' && <MyPreferencesScreen currentUser={currentUser} />}
    </>
  );

  // 2. JIKA BERADA DI DALAM LINGKUNGAN BUSINESS MANAGEMENT (TENANT APP / POS TOKO)
  return (
    <ToastProvider>
      <div className="h-screen flex flex-col bg-slate-100/80 font-sans antialiased text-slate-900 overflow-hidden">
        {/* Offline Mode Indicator & PWA Update Prompt */}
        <OfflineBanner />
        <SwUpdateBanner />

        {/* Support Mode Top Banner (Muncul jika Super Admin sedang masuk toko) */}
        <SupportModeBanner />
        <SubscriptionBanner onOpenSubscriptionTab={() => navigateToBusinessTab('store_settings')} />

        {/* Unified Responsive Shell (Desktop, Tablet & Mobile) — on POS, header lives inside left column */}
        {activeTab !== 'pos' && businessHeaderEl}

        <div className="flex-1 flex overflow-hidden min-h-0">
          {activeTab !== 'pos' && (
            <BusinessSidebar
              activeTab={activeTab}
              setActiveTab={navigateToBusinessTab}
              tenantName={effectiveTenantName}
              currentUser={currentUser}
            />
          )}

          <div className="flex-1 flex flex-col min-w-0 overflow-hidden">
            <main className={`flex-1 overflow-y-auto overflow-x-hidden flex flex-col ${activeTab === 'pos' ? 'pb-0' : 'pb-24 md:pb-0'}`}>
              <Suspense
                fallback={
                  <div className="flex-1 flex items-center justify-center bg-slate-50 text-xs font-bold text-slate-500">
                    Memuat halaman...
                  </div>
                }
              >
                {businessScreenContent}
              </Suspense>
            </main>
          </div>
        </div>

        {activeTab !== 'pos' && (
          <MobileBottomNavigation
            activeTab={activeTab}
            setActiveTab={navigateToBusinessTab}
            onLogout={handleLogout}
            currentUser={currentUser}
          />
        )}

        {/* Global Command Palette (Ctrl + K) */}
        <CommandPaletteModal
          isOpen={isCommandPaletteOpen}
          onClose={() => setIsCommandPaletteOpen(false)}
          onSelectTab={navigateToBusinessTab}
          currentUser={currentUser}
        />

        {/* Modals & Overlays */}
        <PaymentModal />
        <ReceiptModal />
        <ShiftModal />
        <LoginModal
          isOpen={isLoginModalOpen}
          onSuccess={handleLoginSuccess}
          onClose={() => setIsLoginModalOpen(false)}
          onOpenForgotPassword={() => setIsForgotPasswordOpen(true)}
          onOpenOnboarding={() => setIsOnboardingOpen(true)}
        />
        <ForgotPasswordModal
          isOpen={isForgotPasswordOpen}
          onClose={() => setIsForgotPasswordOpen(false)}
          onSuccess={() => {
            setIsLoginModalOpen(true);
          }}
        />
        <NewTenantOnboardingModal
          isOpen={isOnboardingOpen}
          onClose={() => setIsOnboardingOpen(false)}
          onComplete={handleOnboardingComplete}
        />
      </div>
    </ToastProvider>
  );
};

export default App;
