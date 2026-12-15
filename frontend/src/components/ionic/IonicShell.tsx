import React, { useEffect, useMemo, useRef, useState } from 'react';
import {
  IonApp,
  IonButton,
  IonButtons,
  IonContent,
  IonFooter,
  IonHeader,
  IonIcon,
  IonItem,
  IonLabel,
  IonList,
  IonListHeader,
  IonMenu,
  IonMenuButton,
  IonMenuToggle,
  IonModal,
  IonPage,
  IonSplitPane,
  IonSpinner,
  IonTitle,
  IonToolbar,
  setupIonicReact,
} from '@ionic/react';
import {
  appsOutline,
  cameraOutline,
  cartOutline,
  checkmarkCircleOutline,
  logInOutline,
  logOutOutline,
  notificationsOutline,
  personCircleOutline,
  refreshOutline,
  shieldCheckmarkOutline,
} from 'ionicons/icons';
import './ionic-isolated.css';

import type { BusinessTab } from '../../App';
import { useDeviceMode } from '../../hooks/useDeviceMode';
import { useExperience } from '../../hooks/useExperience';
import { useNotifications } from '../../hooks/useNotifications';
import { usePosStore } from '../../stores/usePosStore';
import { usePlatformStore } from '../../stores/usePlatformStore';
import { normalizeUserRole } from '../../utils/navigation';
import {
  getCachedStoreSettings,
  storeSettingsService,
  type StoreSettingsBundle,
} from '../../services/api/storeSettingsService';
import { uploadMyProfileAvatar } from '../../utils/userProfile';
import {
  buildMobileNavigationSlots,
  getUnifiedNavigationItems,
  groupUnifiedNavigation,
} from '../navigation/navigationConfig';

setupIonicReact({
  mode: 'md',
});

interface IonicShellProps {
  activeTab: BusinessTab;
  activeTabTitle: string;
  setActiveTab: (tab: BusinessTab) => void;
  tenantName: string;
  currentUser?: any;
  onLogout?: () => void;
  onOpenLoginModal?: () => void;
  children: React.ReactNode;
}

/**
 * Presentation Shell khusus Mobile (< 768px) dan Tablet (768px–1023px)
 * berbasis Ionic React. Menggunakan 100% routing, role, dan business logic
 * yang sama dengan Web Desktop tanpa memengaruhi tampilan Desktop >= 1024px.
 */
export const IonicShell: React.FC<IonicShellProps> = ({
  activeTab,
  activeTabTitle,
  setActiveTab,
  tenantName,
  currentUser,
  onLogout,
  onOpenLoginModal,
  children,
}) => {
  const { isMobile, isTablet } = useDeviceMode();
  const { config: experienceConfig } = useExperience();
  const { activeShift, setIsShiftModalOpen } = usePosStore();
  const { setAppContext } = usePlatformStore();

  const [isMoreModalOpen, setIsMoreModalOpen] = useState(false);
  const [isAccountModalOpen, setIsAccountModalOpen] = useState(false);
  const [isNotifModalOpen, setIsNotifModalOpen] = useState(false);
  const [notifCategory, setNotifCategory] = useState<'semua' | 'persediaan' | 'transaksi' | 'sistem'>('semua');
  const [isUploadingAvatar, setIsUploadingAvatar] = useState(false);
  const [avatarFeedback, setAvatarFeedback] = useState<string | null>(null);
  const [avatarImgFailed, setAvatarImgFailed] = useState(false);
  const [storeLogoFailed, setStoreLogoFailed] = useState(false);
  const [storeBundle, setStoreBundle] = useState<StoreSettingsBundle | null>(() =>
    getCachedStoreSettings()
  );
  const menuRef = useRef<HTMLIonMenuElement | null>(null);

  useEffect(() => {
    setAvatarImgFailed(false);
  }, [currentUser?.avatar_url]);

  useEffect(() => {
    let active = true;
    if (currentUser && !getCachedStoreSettings()) {
      storeSettingsService
        .getAll()
        .then((bundle) => {
          if (active && bundle) {
            setStoreBundle(bundle);
            setStoreLogoFailed(false);
          }
        })
        .catch(() => {});
    }

    const onUpdated = (e: Event) => {
      const custom = e as CustomEvent<StoreSettingsBundle>;
      if (custom.detail) {
        setStoreBundle(custom.detail);
        setStoreLogoFailed(false);
      }
    };
    window.addEventListener('salampos:store-settings-updated', onUpdated);
    return () => {
      active = false;
      window.removeEventListener('salampos:store-settings-updated', onUpdated);
    };
  }, [currentUser]);

  const effectiveTenantLogo = !storeLogoFailed ? storeBundle?.profile?.logo || null : null;
  const tenantInitials = useMemo(() => {
    const words = String(tenantName || 'SP')
      .trim()
      .split(/\s+/)
      .filter(Boolean);
    if (words.length >= 2) {
      return `${words[0][0]}${words[1][0]}`.toUpperCase();
    }
    return String(tenantName || 'SP').slice(0, 2).toUpperCase();
  }, [tenantName]);

  const {
    notifications,
    unreadCount,
    refresh: refreshNotifications,
    markItemAsRead,
    markAllAsRead,
  } = useNotifications(Boolean(currentUser));

  useEffect(() => {
    if (activeTab === 'pos') {
      menuRef.current?.close().catch(() => {});
    }
  }, [activeTab]);

  const userRole = normalizeUserRole(currentUser?.role, currentUser?.email);

  const { visibleGroups, primarySlots, drawerItems } = useMemo(() => {
    const items = getUnifiedNavigationItems(experienceConfig, userRole);
    const groups = groupUnifiedNavigation(items);
    const mobileNav = buildMobileNavigationSlots(items, experienceConfig, userRole, 3);
    return {
      visibleGroups: groups,
      primarySlots: mobileNav.primarySlots,
      drawerItems: mobileNav.drawerItems,
    };
  }, [experienceConfig, userRole]);

  const leftSlot1 = primarySlots[0];
  const leftSlot2 = primarySlots[1];
  const rightSlot1 = primarySlots[2];

  const primaryTabIds: BusinessTab[] = [
    ...(leftSlot1 ? [leftSlot1.id] : []),
    ...(leftSlot2 ? [leftSlot2.id] : []),
    'pos',
    ...(rightSlot1 ? [rightSlot1.id] : []),
  ];
  const isMoreActive = !primaryTabIds.includes(activeTab);

  const isShiftOpen = Boolean(activeShift && activeShift.status === 'open');
  const shiftLabel = 'Shift';

  const handleHardReloadApp = async () => {
    try {
      if ('serviceWorker' in navigator) {
        const reg = await navigator.serviceWorker.getRegistration();
        if (reg) {
          await reg.update();
          if (reg.waiting) {
            reg.waiting.postMessage({ type: 'SKIP_WAITING' });
            return;
          }
        }
      }
    } catch {
      // fallback reload langsung
    }
    window.location.reload();
  };

  const handleAvatarFileChange = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;
    setIsUploadingAvatar(true);
    setAvatarFeedback(null);
    try {
      await uploadMyProfileAvatar(file);
      setAvatarFeedback('Foto profil berhasil diperbarui.');
    } catch (err: any) {
      setAvatarFeedback(
        err?.response?.data?.message || err?.message || 'Gagal mengunggah foto profil.'
      );
    } finally {
      setIsUploadingAvatar(false);
      e.target.value = '';
    }
  };

  const handleTabSelect = (tab: BusinessTab) => {
    setIsMoreModalOpen(false);
    setActiveTab(tab);
  };

  return (
    <div className="salampos-ionic-root">
      <IonApp>
        <IonSplitPane
          contentId="salampos-ionic-main"
          className="salampos-split-pane"
          when={isTablet && activeTab !== 'pos' ? 'md' : false}
        >
          {/* Tablet & Slide-Over Navigation Menu */}
          <IonMenu
            ref={menuRef}
            contentId="salampos-ionic-main"
            menuId="salampos-ionic-menu"
            type="overlay"
            className="salampos-sidebar-menu"
          >
            <IonHeader className="salampos-sidebar-header">
              <IonToolbar className="salampos-sidebar-toolbar">
                <div className="px-3 py-1 flex items-center gap-2.5 min-w-0">
                  <div className="w-7 h-7 rounded-lg bg-white/15 border border-white/25 overflow-hidden flex items-center justify-center shrink-0">
                    {effectiveTenantLogo ? (
                      <img
                        src={effectiveTenantLogo}
                        alt={tenantName}
                        onError={() => setStoreLogoFailed(true)}
                        className="w-full h-full object-cover"
                      />
                    ) : (
                      <span className="text-[11px] font-semibold text-white tracking-wide">
                        {tenantInitials}
                      </span>
                    )}
                  </div>
                  <span className="text-[13px] font-semibold text-white truncate">
                    {tenantName}
                  </span>
                </div>
              </IonToolbar>
            </IonHeader>
            <IonContent className="salampos-sidebar-content">
              <div className="py-2.5 pl-2 pr-0 space-y-2.5">
                {visibleGroups.map((group) => (
                  <div key={group.title}>
                    <p className="text-[10px] font-semibold uppercase tracking-wider text-teal-200/75 px-2.5 pr-3 mb-1">
                      {group.title}
                    </p>
                    <div className="space-y-0.5">
                      {group.items.map((item) => {
                        const Icon = item.IconComponent;
                        const isActive = activeTab === item.id;
                        return (
                          <IonMenuToggle key={item.id} autoHide={false}>
                            <button
                              type="button"
                              onClick={() => handleTabSelect(item.id)}
                              className={`w-full flex items-center gap-2.5 text-[12.5px] pl-3 pr-3 py-2 min-h-[38px] rounded-l-xl rounded-r-none transition-colors text-left cursor-pointer ${
                                isActive
                                  ? 'bg-[#F8FAFC] text-[#0F766E] font-semibold shadow-xs'
                                  : 'text-teal-50/90 hover:bg-white/10 hover:text-white font-medium'
                              }`}
                            >
                              <Icon
                                className={`w-4 h-4 shrink-0 ${
                                  isActive ? 'text-[#0D9488]' : 'text-teal-200/90'
                                }`}
                              />
                              <span className="truncate">{item.label}</span>
                            </button>
                          </IonMenuToggle>
                        );
                      })}
                    </div>
                  </div>
                ))}
              </div>
            </IonContent>
            <IonFooter className="salampos-sidebar-footer">
              <IonToolbar className="salampos-sidebar-footer-toolbar">
                <div className="px-2.5 py-2 flex items-center justify-between gap-2">
                  {currentUser ? (
                    <button
                      type="button"
                      onClick={() => onLogout?.()}
                      className="w-full min-h-[38px] px-3 rounded-xl bg-white/10 hover:bg-rose-500/20 border border-white/15 text-white text-[12px] font-medium flex items-center justify-center gap-2 transition-colors cursor-pointer"
                    >
                      <IonIcon icon={logOutOutline} className="text-[16px]" />
                      <span>Keluar</span>
                    </button>
                  ) : (
                    <button
                      type="button"
                      onClick={() => onOpenLoginModal?.()}
                      className="w-full min-h-[38px] px-3 rounded-xl bg-white text-[#0F766E] text-[12px] font-semibold flex items-center justify-center gap-2 transition-colors cursor-pointer"
                    >
                      <IonIcon icon={logInOutline} className="text-[16px]" />
                      <span>Masuk Akun</span>
                    </button>
                  )}
                </div>
              </IonToolbar>
            </IonFooter>
          </IonMenu>

          {/* Main Active View Page */}
          <IonPage id="salampos-ionic-main">
            <IonHeader className="salampos-glass-header">
              <IonToolbar className="salampos-toolbar">
                <IonButtons slot="start">
                  <IonMenuButton menu="salampos-ionic-menu" autoHide={false} />
                </IonButtons>
                <IonTitle className="text-[15px] font-semibold text-white">
                  {activeTab === 'pos' ? tenantName : activeTabTitle}
                </IonTitle>
                <IonButtons slot="end">
                  {activeTab !== 'pos' && !isMobile && (
                    <IonButton
                      onClick={() => handleTabSelect('pos')}
                      aria-label="Buka Kasir"
                      className="text-xs font-bold"
                    >
                      <IonIcon slot="start" icon={cartOutline} />
                      Kasir
                    </IonButton>
                  )}
                  <button
                    type="button"
                    onClick={() => setIsShiftModalOpen(true)}
                    aria-label={isShiftOpen ? 'Shift Aktif' : 'Buka Shift'}
                    className={`mr-1 px-2.5 py-1 rounded-full border text-[11px] font-extrabold flex items-center gap-1.5 active:scale-95 transition-transform ${
                      isShiftOpen
                        ? 'bg-emerald-400/20 border-emerald-200/70 text-white'
                        : 'bg-amber-400/20 border-amber-200/70 text-amber-100'
                    }`}
                  >
                    <span
                      className={`w-2 h-2 rounded-full shrink-0 ${
                        isShiftOpen ? 'bg-emerald-300 animate-pulse' : 'bg-amber-300'
                      }`}
                    />
                    <span>{shiftLabel}</span>
                  </button>
                  <button
                    type="button"
                    onClick={() => {
                      void refreshNotifications();
                      setIsNotifModalOpen(true);
                    }}
                    aria-label="Notifikasi"
                    title="Notifikasi"
                    className="relative w-10 h-10 rounded-full flex items-center justify-center text-white active:scale-95 transition-transform"
                  >
                    <IonIcon icon={notificationsOutline} className="text-xl" />
                    {unreadCount > 0 && (
                      <span className="absolute top-1.5 right-1.5 min-w-[14px] h-[14px] px-0.5 rounded-full bg-amber-400 text-slate-950 text-[9px] font-black flex items-center justify-center leading-none ring-1 ring-[#115E59] tabular-nums">
                        {unreadCount > 9 ? '9+' : unreadCount}
                      </span>
                    )}
                  </button>
                  <button
                    type="button"
                    onClick={() => void handleHardReloadApp()}
                    aria-label="Muat ulang aplikasi"
                    title="Muat ulang aplikasi"
                    className="w-10 h-10 rounded-full flex items-center justify-center text-white active:scale-95 transition-transform"
                  >
                    <IonIcon icon={refreshOutline} className="text-xl" />
                  </button>
                  <button
                    type="button"
                    onClick={() =>
                      currentUser ? setIsAccountModalOpen(true) : onOpenLoginModal?.()
                    }
                    aria-label={currentUser ? 'Menu Akun' : 'Masuk Akun'}
                    className="w-10 h-10 rounded-full flex items-center justify-center active:scale-95 transition-transform"
                  >
                    {currentUser?.avatar_url && !avatarImgFailed ? (
                      <img
                        src={currentUser.avatar_url}
                        alt={currentUser?.name || 'Profil'}
                        onError={() => setAvatarImgFailed(true)}
                        className="w-8 h-8 rounded-full object-cover border-2 border-white/85 shadow-2xs"
                      />
                    ) : (
                      <IonIcon
                        icon={currentUser ? personCircleOutline : logInOutline}
                        className="text-2xl text-white"
                      />
                    )}
                  </button>
                </IonButtons>
              </IonToolbar>
            </IonHeader>

            {/* Konten Modul SalamPOS */}
            <div className="salampos-ionic-main-slot">
              {['finance', 'store_settings', 'audit_logs', 'support_tickets', 'devices', 'preferences'].includes(
                activeTab
              ) ? (
                <div className="salampos-ionic-fallback-wrap density-comfortable">{children}</div>
              ) : (
                children
              )}
            </div>

            {/* Mobile Floating Glass Capsule: Beranda, Produk, [KASIR FAB], Riwayat, Lainnya */}
            {isMobile && activeTab !== 'pos' && (
              <nav
                aria-label="Navigasi Utama Mobile"
                className="fixed bottom-3 left-3 right-3 z-40 pointer-events-none pb-[env(safe-area-inset-bottom,0px)]"
              >
                <div className="pointer-events-auto salampos-capsule-nav max-w-md mx-auto">
                  <div className="grid grid-cols-5 h-[58px] items-center px-1.5">
                    {/* Slot 1: Beranda */}
                    {leftSlot1 ? (
                      <button
                        type="button"
                        onClick={() => handleTabSelect(leftSlot1.id)}
                        className={`flex flex-col items-center justify-center h-[46px] rounded-2xl active:scale-95 transition-all ${
                          activeTab === leftSlot1.id
                            ? 'bg-teal-50/90 text-[#0D9488]'
                            : 'text-slate-500 hover:text-slate-800'
                        }`}
                      >
                        <leftSlot1.IconComponent className="w-[18px] h-[18px] mb-0.5" />
                        <span className="text-[10px] font-medium truncate max-w-[58px] leading-none">
                          {leftSlot1.short_label}
                        </span>
                      </button>
                    ) : (
                      <div />
                    )}

                    {/* Slot 2: Produk */}
                    {leftSlot2 ? (
                      <button
                        type="button"
                        onClick={() => handleTabSelect(leftSlot2.id)}
                        className={`flex flex-col items-center justify-center h-[46px] rounded-2xl active:scale-95 transition-all ${
                          activeTab === leftSlot2.id
                            ? 'bg-teal-50/90 text-[#0D9488]'
                            : 'text-slate-500 hover:text-slate-800'
                        }`}
                      >
                        <leftSlot2.IconComponent className="w-[18px] h-[18px] mb-0.5" />
                        <span className="text-[10px] font-medium truncate max-w-[58px] leading-none">
                          {leftSlot2.short_label}
                        </span>
                      </button>
                    ) : (
                      <div />
                    )}

                    {/* Slot 3: Kasir Menonjol Keluar Baris (Raised Center FAB ala siap.test/mobile) */}
                    <div className="flex flex-col items-center justify-center -mt-7">
                      <button
                        type="button"
                        onClick={() => handleTabSelect('pos')}
                        aria-label="Buka Kasir POS"
                        className="w-[52px] h-[52px] rounded-full border-[3.5px] border-white bg-gradient-to-br from-[#0D9488] to-[#115E59] text-white flex items-center justify-center shadow-lg shadow-teal-900/30 ring-2 ring-teal-500/20 active:scale-90 transition-transform"
                      >
                        <IonIcon icon={cartOutline} className="text-xl" />
                      </button>
                      <span className="text-[10px] font-semibold tracking-tight text-[#0F766E] mt-0.5 leading-none">
                        Kasir
                      </span>
                    </div>

                    {/* Slot 4: Riwayat */}
                    {rightSlot1 ? (
                      <button
                        type="button"
                        onClick={() => handleTabSelect(rightSlot1.id)}
                        className={`flex flex-col items-center justify-center h-[46px] rounded-2xl active:scale-95 transition-all ${
                          activeTab === rightSlot1.id
                            ? 'bg-teal-50/90 text-[#0D9488]'
                            : 'text-slate-500 hover:text-slate-800'
                        }`}
                      >
                        <rightSlot1.IconComponent className="w-[18px] h-[18px] mb-0.5" />
                        <span className="text-[10px] font-medium truncate max-w-[58px] leading-none">
                          {rightSlot1.short_label}
                        </span>
                      </button>
                    ) : (
                      <div />
                    )}

                    {/* Slot 5: Lainnya */}
                    <button
                      type="button"
                      onClick={() => setIsMoreModalOpen(true)}
                      className={`flex flex-col items-center justify-center h-[46px] rounded-2xl active:scale-95 transition-all ${
                        isMoreActive || isMoreModalOpen
                          ? 'bg-teal-50/90 text-[#0D9488]'
                          : 'text-slate-500 hover:text-slate-800'
                      }`}
                    >
                      <IonIcon icon={appsOutline} className="text-[18px] mb-0.5" />
                      <span className="text-[10px] font-medium leading-none">Lainnya</span>
                    </button>
                  </div>
                </div>
              </nav>
            )}
          </IonPage>
        </IonSplitPane>

        {/* Native Ionic Sheet Modal untuk Menu "Lainnya" di Mobile */}
        <IonModal
          isOpen={isMoreModalOpen}
          onDidDismiss={() => setIsMoreModalOpen(false)}
          initialBreakpoint={0.68}
          breakpoints={[0, 0.68, 0.92]}
        >
          <IonHeader className="salampos-sheet-header">
            <div className="pt-2.5 pb-1 flex justify-center bg-white">
              <div className="w-10 h-1.5 rounded-full bg-slate-300" />
            </div>
            <IonToolbar className="salampos-sheet-toolbar">
              <IonTitle className="text-sm font-extrabold text-slate-900">Modul & Pengaturan</IonTitle>
              <IonButtons slot="end">
                <IonButton onClick={() => setIsMoreModalOpen(false)}>Tutup</IonButton>
              </IonButtons>
            </IonToolbar>
          </IonHeader>
          <IonContent>
            <div className="grid grid-cols-2 gap-3 p-4 bg-[#f1f5f9] min-h-full">
              {drawerItems.map((item) => {
                const Icon = item.IconComponent;
                const isItemActive = activeTab === item.id;
                return (
                  <button
                    key={item.id}
                    type="button"
                    onClick={() => handleTabSelect(item.id)}
                    className={`min-h-[76px] p-3.5 rounded-[20px] flex flex-col items-center justify-center gap-2 transition-all active:scale-95 ${
                      isItemActive
                        ? 'bg-teal-50 border-2 border-[#0D9488] text-[#0F766E] font-bold shadow-xs'
                        : 'salampos-card-elevated text-slate-700 font-semibold'
                    }`}
                  >
                    <div
                      className={`w-10 h-10 rounded-2xl flex items-center justify-center ${
                        isItemActive ? 'bg-[#0D9488] text-white' : 'bg-teal-50 text-[#0D9488]'
                      }`}
                    >
                      <Icon className="w-5 h-5" />
                    </div>
                    <span className="text-xs text-center leading-tight">{item.label}</span>
                  </button>
                );
              })}
            </div>
          </IonContent>
        </IonModal>

        {/* Native Ionic Action Sheet / Modal Akun */}
        <IonModal
          isOpen={isAccountModalOpen}
          onDidDismiss={() => setIsAccountModalOpen(false)}
          initialBreakpoint={0.42}
          breakpoints={[0, 0.42, 0.65]}
        >
          <IonHeader className="salampos-sheet-header">
            <div className="pt-2.5 pb-1 flex justify-center bg-white">
              <div className="w-10 h-1.5 rounded-full bg-slate-300" />
            </div>
            <IonToolbar className="salampos-sheet-toolbar">
              <IonTitle className="text-sm font-extrabold text-slate-900">Akun Pengguna</IonTitle>
              <IonButtons slot="end">
                <IonButton onClick={() => setIsAccountModalOpen(false)}>Tutup</IonButton>
              </IonButtons>
            </IonToolbar>
          </IonHeader>
          <IonContent>
            <div className="px-4 pt-3 pb-2 flex items-center gap-3.5 border-b border-slate-100">
              <div className="w-14 h-14 rounded-full bg-teal-50 border-2 border-teal-200 overflow-hidden flex items-center justify-center shrink-0">
                {currentUser?.avatar_url ? (
                  <img
                    src={currentUser.avatar_url}
                    alt={currentUser?.name || 'Profil'}
                    className="w-full h-full object-cover"
                  />
                ) : (
                  <IonIcon icon={personCircleOutline} className="text-4xl text-[#0D9488]" />
                )}
              </div>
              <div className="flex-1 min-w-0">
                <h2 className="font-extrabold text-sm text-slate-900 truncate">
                  {currentUser?.name || 'Pengguna SalamPOS'}
                </h2>
                <p className="text-xs text-slate-500 truncate">
                  {currentUser?.email || tenantName}
                </p>
                <label className="mt-1.5 min-h-[32px] px-2.5 py-1 rounded-xl bg-teal-50 border border-teal-200 text-[11px] font-bold text-[#0F766E] inline-flex items-center gap-1.5 cursor-pointer">
                  {isUploadingAvatar ? (
                    <>
                      <IonSpinner name="crescent" className="w-3.5 h-3.5" />
                      <span>Mengunggah...</span>
                    </>
                  ) : (
                    <>
                      <IonIcon icon={cameraOutline} className="text-sm" />
                      <span>{currentUser?.avatar_url ? 'Ganti Foto' : 'Tambah Foto'}</span>
                    </>
                  )}
                  <input
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    className="hidden"
                    disabled={isUploadingAvatar}
                    onChange={handleAvatarFileChange}
                  />
                </label>
              </div>
            </div>
            {avatarFeedback && (
              <p className="px-4 pt-2 text-xs font-semibold text-[#0F766E]">{avatarFeedback}</p>
            )}
            <IonList lines="inset" className="py-1">
              {userRole === 'super_admin' && (
                <IonItem
                  button
                  onClick={() => {
                    setIsAccountModalOpen(false);
                    setAppContext('platform');
                  }}
                >
                  <IonIcon slot="start" icon={shieldCheckmarkOutline} color="primary" />
                  <IonLabel>Buka Platform Console</IonLabel>
                </IonItem>
              )}
              {onLogout && (
                <IonItem
                  button
                  onClick={() => {
                    setIsAccountModalOpen(false);
                    onLogout();
                  }}
                >
                  <IonIcon slot="start" icon={logOutOutline} color="danger" />
                  <IonLabel color="danger">Keluar Akun (Logout)</IonLabel>
                </IonItem>
              )}
            </IonList>
          </IonContent>
        </IonModal>

        {/* Modal Notifikasi Sistem */}
        <IonModal
          isOpen={isNotifModalOpen}
          onDidDismiss={() => setIsNotifModalOpen(false)}
          className="salampos-cart-sheet-modal"
        >
          <div className="flex flex-col h-full bg-[#f1f5f9] overflow-hidden">
            <IonHeader className="shrink-0 salampos-sheet-header">
              <div className="pt-2.5 pb-1 flex justify-center bg-white">
                <div className="w-10 h-1.5 rounded-full bg-slate-300" />
              </div>
              <IonToolbar className="salampos-sheet-toolbar">
                <IonTitle className="text-sm font-extrabold text-slate-900">
                  Notifikasi {unreadCount > 0 ? `(${unreadCount})` : ''}
                </IonTitle>
                <IonButtons slot="end">
                  {unreadCount > 0 && (
                    <IonButton onClick={() => void markAllAsRead()}>Tandai Dibaca</IonButton>
                  )}
                  <IonButton onClick={() => setIsNotifModalOpen(false)}>Tutup</IonButton>
                </IonButtons>
              </IonToolbar>
              <div className="px-3 pb-2 flex items-center gap-1.5 overflow-x-auto bg-white">
                {[
                  { id: 'semua', label: 'Semua' },
                  { id: 'persediaan', label: 'Stok' },
                  { id: 'transaksi', label: 'Transaksi' },
                  { id: 'sistem', label: 'Sistem' },
                ].map((cat) => (
                  <button
                    key={cat.id}
                    type="button"
                    onClick={() => setNotifCategory(cat.id as any)}
                    className={`px-3 py-1 rounded-full text-xs font-bold shrink-0 transition-colors ${
                      notifCategory === cat.id
                        ? 'bg-[#0D9488] text-white'
                        : 'bg-slate-100 text-slate-600'
                    }`}
                  >
                    {cat.label}
                  </button>
                ))}
              </div>
            </IonHeader>
            <div className="flex-1 min-h-0 overflow-y-auto p-3.5 space-y-2.5 pb-[calc(2rem+env(safe-area-inset-bottom,0px))]">
              {notifications
                .filter((n) => notifCategory === 'semua' || n.category === notifCategory)
                .map((n) => (
                  <button
                    key={n.id}
                    type="button"
                    onClick={() => {
                      void markItemAsRead(n.id);
                      if (n.action_tab === '__sw_reload__') {
                        setIsNotifModalOpen(false);
                        void handleHardReloadApp();
                        return;
                      }
                      if (n.action_tab) {
                        setIsNotifModalOpen(false);
                        handleTabSelect(n.action_tab as BusinessTab);
                      }
                    }}
                    className={`w-full text-left salampos-card-elevated p-3.5 flex items-start gap-3 active:scale-[0.99] transition-transform ${
                      n.unread ? 'ring-1 ring-[#0D9488]/40 bg-teal-50/40' : ''
                    }`}
                  >
                    <div
                      className={`w-9 h-9 rounded-xl flex items-center justify-center shrink-0 ${
                        n.severity === 'danger'
                          ? 'bg-rose-50 text-rose-600'
                          : n.severity === 'warning'
                          ? 'bg-amber-50 text-amber-600'
                          : 'bg-teal-50 text-[#0D9488]'
                      }`}
                    >
                      <IonIcon
                        icon={n.action_tab === '__sw_reload__' ? refreshOutline : checkmarkCircleOutline}
                        className="text-lg"
                      />
                    </div>
                    <div className="min-w-0 flex-1">
                      <div className="flex items-start justify-between gap-2">
                        <p className="text-xs font-extrabold text-slate-900 leading-snug">
                          {n.title}
                        </p>
                        {n.unread && (
                          <span className="w-2 h-2 rounded-full bg-[#0D9488] shrink-0 mt-1" />
                        )}
                      </div>
                      <p className="text-[11px] text-slate-600 mt-0.5 leading-relaxed">
                        {n.message}
                      </p>
                      <span className="text-[10px] text-slate-400 mt-1 block font-semibold">
                        {n.time}
                      </span>
                    </div>
                  </button>
                ))}
              {notifications.filter((n) => notifCategory === 'semua' || n.category === notifCategory)
                .length === 0 && (
                <div className="py-12 text-center text-xs font-semibold text-slate-400">
                  Belum ada notifikasi pada kategori ini.
                </div>
              )}
            </div>
          </div>
        </IonModal>
      </IonApp>
    </div>
  );
};
