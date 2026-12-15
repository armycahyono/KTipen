import { Capacitor } from '@capacitor/core';
import { App as CapApp } from '@capacitor/app';
import { Network } from '@capacitor/network';
import { SplashScreen } from '@capacitor/splash-screen';
import { StatusBar, Style } from '@capacitor/status-bar';
import { syncService } from '../services/api/syncService';

interface CapacitorBridgeOptions {
  onDeepLinkRoute?: (hashOrPath: string) => void;
  onBackAtRoot?: () => void;
}

export function setNativeStatusBarTheme(isDarkHeader: boolean): void {
  if (!Capacitor.isNativePlatform()) return;
  StatusBar.setStyle({ style: isDarkHeader ? Style.Dark : Style.Light }).catch(() => {});
  if (isDarkHeader) {
    StatusBar.setBackgroundColor({ color: '#115E59' }).catch(() => {});
  }
}

/**
 * Menginisialisasi integrasi native Capacitor Android (StatusBar, SplashScreen,
 * Hardware Back Button, Deep Link, dan Network Offline-to-Online Sync).
 * Aman dipanggil di browser web (otomatis no-op jika bukan native platform).
 */
export function initCapacitorBridge(options: CapacitorBridgeOptions = {}): () => void {
  if (!Capacitor.isNativePlatform()) {
    return () => {};
  }

  // Konfigurasi StatusBar & SplashScreen resmi SalamPOS (#115E59)
  StatusBar.setOverlaysWebView({ overlay: false }).catch(() => {});
  StatusBar.setBackgroundColor({ color: '#115E59' }).catch(() => {});
  StatusBar.setStyle({ style: Style.Light }).catch(() => {});
  SplashScreen.hide().catch(() => {});

  // Handler tombol Back fisik Android
  const backHandlePromise = CapApp.addListener('backButton', ({ canGoBack }) => {
    const openModal = document.querySelector('ion-modal.show-modal') as HTMLIonModalElement | null;
    if (openModal) {
      openModal.dismiss().catch(() => {});
      return;
    }

    const openMenu = document.querySelector('ion-menu.show-menu') as HTMLIonMenuElement | null;
    if (openMenu) {
      openMenu.close().catch(() => {});
      return;
    }

    if (canGoBack && window.history.length > 1) {
      window.history.back();
      return;
    }

    if (options.onBackAtRoot) {
      options.onBackAtRoot();
      return;
    }

    CapApp.minimizeApp().catch(() => {});
  });

  // Handler Deep Link (App Links / custom scheme)
  const urlHandlePromise = CapApp.addListener('appUrlOpen', ({ url }) => {
    try {
      const parsed = new URL(url);
      if (parsed.hash && options.onDeepLinkRoute) {
        options.onDeepLinkRoute(parsed.hash);
      } else if (parsed.pathname && options.onDeepLinkRoute) {
        options.onDeepLinkRoute(parsed.pathname);
      }
    } catch {
      // ignore malformed deep link
    }
  });

  // Sinkronisasi otomatis antrean offline saat perangkat Android kembali online
  const netHandlePromise = Network.addListener('networkStatusChange', (status) => {
    if (status.connected) {
      syncService.flushOfflineSales().catch(() => {});
    }
  });

  return () => {
    backHandlePromise.then((h) => h.remove()).catch(() => {});
    urlHandlePromise.then((h) => h.remove()).catch(() => {});
    netHandlePromise.then((h) => h.remove()).catch(() => {});
  };
}
