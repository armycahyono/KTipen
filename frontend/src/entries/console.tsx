import React, { useState, useEffect, useCallback } from 'react';
import ReactDOM from 'react-dom/client';
import '../index.css';
import { ToastProvider } from '../components/ui';
import { LoginModal } from '../features/auth/LoginModal';
import { PlatformAdminLayout } from '../features/platform/PlatformAdminLayout';
import { PlatformDashboardScreen } from '../features/platform/PlatformDashboardScreen';
import { TenantDirectoryScreen } from '../features/platform/TenantDirectoryScreen';
import { SubscriptionPlansScreen } from '../features/platform/SubscriptionPlansScreen';
import { PlatformCatalogScreen } from '../features/platform/PlatformCatalogScreen';
import { PlatformSubscriptionsScreen } from '../features/platform/PlatformSubscriptionsScreen';
import { PlatformEntitlementInspectorScreen } from '../features/platform/PlatformEntitlementInspectorScreen';
import { PlatformBillingScreen } from '../features/platform/PlatformBillingScreen';
import { PlatformFinanceScreen } from '../features/platform/PlatformFinanceScreen';
import { PlatformAnnouncementsScreen } from '../features/platform/PlatformAnnouncementsScreen';
import { PlatformNotificationsScreen } from '../features/platform/PlatformNotificationsScreen';
import { PlatformAuditTrailScreen } from '../features/platform/PlatformAuditTrailScreen';
import { PlatformRetentionScreen } from '../features/platform/PlatformRetentionScreen';
import { PlatformTicketsScreen } from '../features/platform/PlatformTicketsScreen';
import { PlatformTeamScreen } from '../features/platform/PlatformTeamScreen';
import { PlatformUsersScreen } from '../features/platform/PlatformUsersScreen';
import { PlatformHealthScreen } from '../features/platform/PlatformHealthScreen';
import { PlatformNotesScreen } from '../features/platform/PlatformNotesScreen';
import { PlatformDemoEnvironmentScreen } from '../features/platform/PlatformDemoEnvironmentScreen';
import { PlatformBackupScreen } from '../features/platform/PlatformBackupScreen';
import { PlatformLandingPageScreen } from '../features/platform/PlatformLandingPageScreen';
import { PlatformStoreTemplatesScreen } from '../features/platform/PlatformStoreTemplatesScreen';
import { apiClient } from '../services/api/apiClient';
import { OfflineBanner } from '../components/feedback/OfflineBanner';
import { usePlatformStore, type PlatformTabType } from '../stores/usePlatformStore';
import {
  canAccessPlatformTab,
  isPlatformRole,
  normalizeUserRole,
  parseHashRoute,
  setHashRoute,
} from '../utils/navigation';
import { getTokenStorageKey, getUserStorageKey, getEcosystemInfo } from '../utils/ecosystem';

const ConsoleApp: React.FC = () => {
  const { activePlatformTab, setActivePlatformTab, setAppContext } = usePlatformStore();
  const [currentUser, setCurrentUser] = useState<any>(null);
  const [isAuthChecked, setIsAuthChecked] = useState(false);

  const tokenKey = getTokenStorageKey();
  const userKey = getUserStorageKey();

  useEffect(() => {
    setAppContext('platform');
    const token = localStorage.getItem(tokenKey);
    const storedUser = localStorage.getItem(userKey);

    if (token && storedUser) {
      try {
        const parsed = JSON.parse(storedUser);
        const role = normalizeUserRole(parsed?.role, parsed?.email);
        if (isPlatformRole(role)) {
          setCurrentUser(parsed);
        } else {
          localStorage.removeItem(tokenKey);
          localStorage.removeItem(userKey);
          setCurrentUser(null);
        }
      } catch {
        localStorage.removeItem(tokenKey);
        localStorage.removeItem(userKey);
        setCurrentUser(null);
      }
    } else {
      setCurrentUser(null);
    }
    setIsAuthChecked(true);
  }, [setAppContext, tokenKey, userKey]);

  useEffect(() => {
    if (!isAuthChecked) return;

    const syncHash = () => {
      const parsed = parseHashRoute();
      if (parsed.context === 'platform' && parsed.platformTab) {
        let targetTab: PlatformTabType = parsed.platformTab;
        try {
          const rawUser = localStorage.getItem(userKey);
          if (rawUser) {
            const u = JSON.parse(rawUser);
            const role = normalizeUserRole(u?.role, u?.email);
            if (!canAccessPlatformTab(role, targetTab)) {
              targetTab = 'dashboard';
              setHashRoute('platform', 'dashboard');
            }
          }
        } catch {
          // ignore
        }
        setActivePlatformTab(targetTab);
      } else {
        setActivePlatformTab('dashboard');
        setHashRoute('platform', 'dashboard');
      }
    };

    syncHash();
    window.addEventListener('hashchange', syncHash);
    return () => window.removeEventListener('hashchange', syncHash);
  }, [isAuthChecked, setActivePlatformTab]);

  const handleLoginSuccess = useCallback(
    (user: any) => {
      const role = normalizeUserRole(user?.role, user?.email);
      if (!isPlatformRole(role)) {
        localStorage.removeItem(tokenKey);
        localStorage.removeItem(userKey);
        setCurrentUser(null);
        return;
      }
      setCurrentUser(user);
      setAppContext('platform');
      const parsed = parseHashRoute();
      const requestedTab: PlatformTabType =
        parsed.context === 'platform' && parsed.platformTab ? parsed.platformTab : 'dashboard';
      const targetTab: PlatformTabType = canAccessPlatformTab(role, requestedTab) ? requestedTab : 'dashboard';
      setActivePlatformTab(targetTab);
      setHashRoute('platform', targetTab);
    },
    [setActivePlatformTab, setAppContext, tokenKey, userKey]
  );

  const handleLogout = useCallback(async () => {
    try {
      await apiClient.post('/auth/logout');
    } catch {
      // ignore logout network errors
    }
    localStorage.removeItem(tokenKey);
    localStorage.removeItem(userKey);
    setCurrentUser(null);
    const eco = getEcosystemInfo();
    if (!eco.is_multi_host && window.location.pathname.startsWith('/platform')) {
      setHashRoute('platform', 'dashboard');
    }
  }, [tokenKey, userKey]);

  if (!isAuthChecked) {
    return null;
  }

  if (!currentUser) {
    return (
      <ToastProvider>
        <LoginModal
          isOpen={true}
          fullPage={true}
          consoleOnly={true}
          onSuccess={handleLoginSuccess}
        />
      </ToastProvider>
    );
  }

  return (
    <ToastProvider>
      <PlatformAdminLayout onLogout={handleLogout}>
        <OfflineBanner />
        {activePlatformTab === 'dashboard' && <PlatformDashboardScreen />}
        {activePlatformTab === 'retention' && <PlatformRetentionScreen />}
        {activePlatformTab === 'tenants' && <TenantDirectoryScreen />}
        {activePlatformTab === 'entitlements' && <PlatformEntitlementInspectorScreen />}
        {activePlatformTab === 'demo_env' && <PlatformDemoEnvironmentScreen />}
        {activePlatformTab === 'users' && <PlatformUsersScreen />}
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
        {activePlatformTab === 'health' && <PlatformHealthScreen />}
        {activePlatformTab === 'backups' && <PlatformBackupScreen />}
        {activePlatformTab === 'audit' && <PlatformAuditTrailScreen />}
        {activePlatformTab === 'notes' && <PlatformNotesScreen />}
        {activePlatformTab === 'landing_page' && <PlatformLandingPageScreen />}
        {activePlatformTab === 'store_templates' && <PlatformStoreTemplatesScreen />}
      </PlatformAdminLayout>
    </ToastProvider>
  );
};

ReactDOM.createRoot(document.getElementById('root')!).render(
  <React.StrictMode>
    <ConsoleApp />
  </React.StrictMode>
);
