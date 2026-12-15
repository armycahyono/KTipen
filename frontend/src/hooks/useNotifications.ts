import { useCallback, useEffect, useMemo, useState } from 'react';
import { apiClient } from '../services/api/apiClient';
import { syncService } from '../services/api/syncService';

export type NotificationCategory = 'persediaan' | 'transaksi' | 'sistem';

export interface AppNotificationItem {
  id: string;
  category: NotificationCategory;
  severity?: 'info' | 'warning' | 'danger';
  title: string;
  message: string;
  time: string;
  unread: boolean;
  action_tab?: string | null;
}

/**
 * Hook notifikasi terpadu untuk Web Desktop, Tablet, dan Mobile.
 * Menggabungkan feed backend (/saas/notifications) dengan status lokal perangkat
 * (antrean transaksi offline & pembaruan Service Worker PWA).
 */
export function useNotifications(enabled = true) {
  const [serverItems, setServerItems] = useState<AppNotificationItem[]>([]);
  const [offlinePendingCount, setOfflinePendingCount] = useState(0);
  const [hasSwUpdate, setHasSwUpdate] = useState(false);
  const [isLoading, setIsLoading] = useState(false);

  const fetchNotifications = useCallback(async () => {
    if (!enabled) return;
    setIsLoading(true);
    try {
      const pendingOffline = await syncService.getPendingCount().catch(() => 0);
      setOfflinePendingCount(pendingOffline);

      if (typeof navigator !== 'undefined' && !navigator.onLine) {
        return;
      }

      const res: any = await apiClient.get('/saas/notifications');
      const payload = res?.data?.data || res?.data || {};
      if (Array.isArray(payload.notifications)) {
        setServerItems(payload.notifications);
      }
    } catch {
      // Pertahankan state terakhir jika offline atau gangguan sementara
    } finally {
      setIsLoading(false);
    }
  }, [enabled]);

  useEffect(() => {
    if (!enabled) return;

    void fetchNotifications();

    const onSwUpdate = () => setHasSwUpdate(true);
    window.addEventListener('salampos:sw-update-available', onSwUpdate);
    if ('serviceWorker' in navigator) {
      navigator.serviceWorker
        .getRegistration()
        .then((reg) => {
          if (reg?.waiting) setHasSwUpdate(true);
        })
        .catch(() => {});
    }

    const onFocus = () => {
      if (document.visibilityState === 'visible') {
        void fetchNotifications();
      }
    };
    window.addEventListener('focus', onFocus);
    document.addEventListener('visibilitychange', onFocus);

    const interval = window.setInterval(() => {
      if (document.visibilityState === 'visible') {
        void fetchNotifications();
      }
    }, 60000);

    return () => {
      window.removeEventListener('salampos:sw-update-available', onSwUpdate);
      window.removeEventListener('focus', onFocus);
      document.removeEventListener('visibilitychange', onFocus);
      window.clearInterval(interval);
    };
  }, [enabled, fetchNotifications]);

  const notifications = useMemo<AppNotificationItem[]>(() => {
    const localItems: AppNotificationItem[] = [];

    if (hasSwUpdate) {
      localItems.push({
        id: 'system:sw_update',
        category: 'sistem',
        severity: 'info',
        title: 'Versi baru telah tersedia',
        message: 'Muat ulang untuk memperbarui aplikasi ke versi terbaru.',
        time: 'Sekarang',
        unread: true,
        action_tab: '__sw_reload__',
      });
    }

    if (offlinePendingCount > 0) {
      localItems.push({
        id: `local:offline_queue:${offlinePendingCount}`,
        category: 'transaksi',
        severity: 'warning',
        title: `${offlinePendingCount} Transaksi Offline Menunggu Sinkron`,
        message: 'Buka Kasir saat internet stabil untuk menyinkronkan ke server.',
        time: 'Lokal perangkat',
        unread: true,
        action_tab: 'pos',
      });
    }

    const filteredServer =
      localItems.length > 0
        ? serverItems.filter((item) => item.id !== 'system:ready')
        : serverItems;

    return [...localItems, ...filteredServer];
  }, [hasSwUpdate, offlinePendingCount, serverItems]);

  const unreadCount = useMemo(
    () => notifications.filter((n) => n.unread).length,
    [notifications]
  );

  const markItemAsRead = useCallback(async (id: string) => {
    setServerItems((prev) =>
      prev.map((n) => (n.id === id ? { ...n, unread: false } : n))
    );
    if (id.startsWith('system:') || id.startsWith('local:')) {
      return;
    }
    try {
      await apiClient.post('/saas/notifications/read', { notification_key: id });
    } catch {
      // ignore offline
    }
  }, []);

  const markAllAsRead = useCallback(async () => {
    const keys = serverItems.filter((n) => n.unread).map((n) => n.id);
    setServerItems((prev) => prev.map((n) => ({ ...n, unread: false })));
    if (keys.length === 0) return;
    try {
      await apiClient.post('/saas/notifications/read-all', { notification_keys: keys });
    } catch {
      // ignore offline
    }
  }, [serverItems]);

  return {
    notifications,
    unreadCount,
    isLoading,
    hasSwUpdate,
    refresh: fetchNotifications,
    markItemAsRead,
    markAllAsRead,
  };
}
