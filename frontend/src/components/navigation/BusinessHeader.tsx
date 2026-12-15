import React, { useState, useEffect, useRef } from 'react';
import { usePosStore } from '../../stores/usePosStore';
import { usePlatformStore } from '../../stores/usePlatformStore';
import { useExperience } from '../../hooks/useExperience';
import { getConsoleUrl, getEcosystemInfo } from '../../utils/ecosystem';
import { setHashRoute } from '../../utils/navigation';
import { syncService } from '../../services/api/syncService';
import {
  storeSettingsService,
  getCachedStoreSettings,
  type StoreSettingsBundle,
} from '../../services/api/storeSettingsService';
import { normalizeUserRole, canAccessBusinessTab } from '../../utils/navigation';
import {
  Store,
  Clock,
  Wifi,
  WifiOff,
  Bell,
  Sun,
  Moon,
  User as UserIcon,
  LogOut,
  ChevronDown,
  ShieldAlert,
  AlertTriangle,
  RefreshCw,
  CheckCircle2,
  Sliders,
  HelpCircle,
  LayoutDashboard,
  History,
  Maximize2,
  Minimize2,
  Lock,
} from 'lucide-react';
import { useNotifications } from '../../hooks/useNotifications';

interface BusinessHeaderProps {
  activeTab?: string;
  activeTabTitle: string;
  tenantName?: string;
  onOpenCommandPalette?: () => void;
  onOpenLoginModal?: () => void;
  currentUser?: any;
  onLogout?: () => void;
  onSelectTab?: (tab: any) => void;
}

export const BusinessHeader: React.FC<BusinessHeaderProps> = ({
  activeTab,
  activeTabTitle,
  tenantName,
  onOpenLoginModal,
  currentUser,
  onLogout,
  onSelectTab,
}) => {
  const {
    cart,
    activeShift,
    setIsShiftModalOpen,
    activeBranchId,
    activeBranchName,
    setActiveBranch,
  } = usePosStore();
  const { setAppContext } = usePlatformStore();
  const { navigation: experienceNavigation, hasFeature } = useExperience();
  const isNavTabAllowed = (tabId: string, fallbackFeature?: string): boolean => {
    if (experienceNavigation.length > 0) {
      return experienceNavigation.some((n) => n.id === tabId && n.visible);
    }
    return fallbackFeature ? hasFeature(fallbackFeature) : true;
  };
  const [isOnline, setIsOnline] = useState(navigator.onLine);
  const [pendingSync, setPendingSync] = useState(0);
  const [isSyncing, setIsSyncing] = useState(false);
  const [now, setNow] = useState(() => new Date());
  const [isClockOpen, setIsClockOpen] = useState(false);
  const [isFullscreen, setIsFullscreen] = useState(() => Boolean(document.fullscreenElement));
  const isPosScreen = activeTab === 'pos';

  // Store Profile & Branch Switcher State
  const [storeBundle, setStoreBundle] = useState<StoreSettingsBundle | null>(() =>
    getCachedStoreSettings()
  );
  const [isBranchMenuOpen, setIsBranchMenuOpen] = useState(false);
  const [branchSwitchWarning, setBranchSwitchWarning] = useState<string | null>(null);

  useEffect(() => {
    let active = true;
    storeSettingsService
      .getAll()
      .then((bundle) => {
        if (!active || !bundle) return;
        setStoreBundle(bundle);
        const currentMatched = bundle.branches?.find((b) => b.id === activeBranchId);
        const targetBranch =
          currentMatched ||
          bundle.branches?.find((b) => b.is_main_branch) ||
          bundle.branches?.[0];
        if (targetBranch) setActiveBranch(targetBranch.id, targetBranch.name);
      })
      .catch(() => {});

    const onUpdated = (e: Event) => {
      const custom = e as CustomEvent<StoreSettingsBundle>;
      if (custom.detail) {
        setStoreBundle(custom.detail);
        const currentMatched = custom.detail.branches?.find((b) => b.id === activeBranchId);
        const targetBranch =
          currentMatched ||
          custom.detail.branches?.find((b) => b.is_main_branch) ||
          custom.detail.branches?.[0];
        if (targetBranch) setActiveBranch(targetBranch.id, targetBranch.name);
      }
    };
    window.addEventListener('ktipen:store-settings-updated', onUpdated);
    return () => {
      active = false;
      window.removeEventListener('ktipen:store-settings-updated', onUpdated);
    };
  }, []);

  // Notifications State (terhubung ke backend + status lokal perangkat)
  const [isNotifOpen, setIsNotifOpen] = useState(false);
  const [notifCategory, setNotifCategory] = useState<'semua' | 'persediaan' | 'transaksi' | 'sistem'>('semua');
  const {
    notifications,
    unreadCount,
    markAllAsRead,
    markItemAsRead,
  } = useNotifications(Boolean(currentUser));

  // Profile Menu & Header Popover Refs
  const [isProfileMenuOpen, setIsProfileMenuOpen] = useState(false);
  const profileMenuRef = useRef<HTMLDivElement>(null);
  const branchMenuRef = useRef<HTMLDivElement>(null);
  const clockMenuRef = useRef<HTMLDivElement>(null);
  const notifMenuRef = useRef<HTMLDivElement>(null);

  // Logout confirmation modal state
  const [showLogoutConfirm, setShowLogoutConfirm] = useState(false);

  // Theme Dark/Light
  const [isDarkMode, setIsDarkMode] = useState(false);

  const userRole = normalizeUserRole(currentUser?.role, currentUser?.email);
  const isSuperAdmin = userRole === 'super_admin';

  useEffect(() => {
    const handleOnline = () => {
      setIsOnline(true);
      handleManualSync();
    };
    const handleOffline = () => setIsOnline(false);
    window.addEventListener('online', handleOnline);
    window.addEventListener('offline', handleOffline);

    const updatePending = async () => {
      try {
        const count = await syncService.getPendingCount();
        setPendingSync(count);
      } catch {
        // fallback
      }
    };

    updatePending();
    const interval = setInterval(updatePending, 3000);

    return () => {
      window.removeEventListener('online', handleOnline);
      window.removeEventListener('offline', handleOffline);
      clearInterval(interval);
    };
  }, []);

  // Close dropdowns on outside click or Escape
  useEffect(() => {
    const handleClickOutside = (e: MouseEvent) => {
      if (profileMenuRef.current && !profileMenuRef.current.contains(e.target as Node)) {
        setIsProfileMenuOpen(false);
      }
    };
    const handleKeyDown = (e: KeyboardEvent) => {
      if (e.key === 'Escape') {
        setIsProfileMenuOpen(false);
        setIsBranchMenuOpen(false);
        setIsNotifOpen(false);
      }
    };
    document.addEventListener('mousedown', handleClickOutside);
    window.addEventListener('keydown', handleKeyDown);
    return () => {
      document.removeEventListener('mousedown', handleClickOutside);
      window.removeEventListener('keydown', handleKeyDown);
    };
  }, []);

  const handleManualSync = async () => {
    if (!navigator.onLine || isSyncing) return;
    setIsSyncing(true);
    try {
      await syncService.flushOfflineSales();
      const count = await syncService.getPendingCount();
      setPendingSync(count);
    } finally {
      setIsSyncing(false);
    }
  };

  const toggleDarkMode = () => {
    setIsDarkMode((prev) => {
      const next = !prev;
      if (next) {
        document.documentElement.classList.add('dark');
      } else {
        document.documentElement.classList.remove('dark');
      }
      return next;
    });
  };

  useEffect(() => {
    if (!isPosScreen) return;
    setNow(new Date());
    const timer = setInterval(() => setNow(new Date()), 1000);
    return () => clearInterval(timer);
  }, [isPosScreen]);

  useEffect(() => {
    const handleFullscreenChange = () => {
      setIsFullscreen(Boolean(document.fullscreenElement));
    };
    document.addEventListener('fullscreenchange', handleFullscreenChange);
    return () => document.removeEventListener('fullscreenchange', handleFullscreenChange);
  }, []);

  useEffect(() => {
    const handleClickOutside = (event: MouseEvent) => {
      const target = event.target as Node;
      if (branchMenuRef.current && !branchMenuRef.current.contains(target)) {
        setIsBranchMenuOpen(false);
      }
      if (clockMenuRef.current && !clockMenuRef.current.contains(target)) {
        setIsClockOpen(false);
      }
      if (notifMenuRef.current && !notifMenuRef.current.contains(target)) {
        setIsNotifOpen(false);
      }
      if (profileMenuRef.current && !profileMenuRef.current.contains(target)) {
        setIsProfileMenuOpen(false);
      }
    };

    const handleEsc = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        setIsBranchMenuOpen(false);
        setIsClockOpen(false);
        setIsNotifOpen(false);
        setIsProfileMenuOpen(false);
      }
    };

    document.addEventListener('mousedown', handleClickOutside);
    document.addEventListener('keydown', handleEsc);
    return () => {
      document.removeEventListener('mousedown', handleClickOutside);
      document.removeEventListener('keydown', handleEsc);
    };
  }, []);

  const toggleFullscreen = async () => {
    try {
      if (!document.fullscreenElement) {
        await document.documentElement.requestFullscreen();
      } else {
        await document.exitFullscreen();
      }
    } catch {
      // ignore browser fullscreen permission rejections
    }
  };

  const formattedDate = now.toLocaleDateString('id-ID', {
    weekday: 'short',
    day: '2-digit',
    month: 'short',
    year: 'numeric',
  });
  const formattedTime = now.toLocaleTimeString('id-ID', {
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
    hour12: false,
  });

  const displayName = currentUser?.name || 'Kasir KTipen';
  const displayRoleTitle =
    userRole === 'super_admin'
      ? 'Super Admin'
      : userRole === 'owner'
      ? 'Owner Toko'
      : userRole === 'admin'
      ? 'Admin Toko'
      : userRole === 'supervisor'
      ? 'Supervisor'
      : 'Kasir';

  const effectiveStoreName = storeBundle?.profile?.name || tenantName || 'KTipen';
  const effectiveLogo = storeBundle?.profile?.logo;
  const availableBranches =
    storeBundle?.branches && storeBundle.branches.length > 0
      ? storeBundle.branches
          .filter((b) => b.status === 'active')
          .map((b) => ({ id: b.id, name: b.name }))
      : [{ id: 1, name: 'Cabang Utama' }];
  const hasOpenShiftOnPos = isPosScreen && activeShift?.status === 'open';
  const hasCartItemsOnPos = isPosScreen && cart.length > 0;
  const isBranchSwitchLocked = hasOpenShiftOnPos || hasCartItemsOnPos;

  const brandAndBranchBlock = (
    <div className="flex items-center gap-1.5 sm:gap-3 min-w-0 w-full sm:w-auto">
      <div className="flex items-center space-x-2.5 shrink-0 group">
        <div className="w-8 h-8 sm:w-9 sm:h-9 rounded-xl bg-teal-300 text-[#115E59] flex items-center justify-center font-black text-base sm:text-lg shadow-md overflow-hidden transition-transform duration-200 group-hover:scale-105">
          {effectiveLogo ? (
            <img src={effectiveLogo} alt={effectiveStoreName} className="w-full h-full object-cover" />
          ) : (
            effectiveStoreName.charAt(0).toUpperCase()
          )}
        </div>
        <div className="hidden sm:block leading-tight">
          <span className="text-sm font-black tracking-tight text-white block truncate max-w-[100px] lg:max-w-[140px]">
            {effectiveStoreName}
          </span>
          {storeBundle?.profile?.slogan ? (
            <span className="text-[10px] font-medium text-teal-100/80 block truncate max-w-[100px] lg:max-w-[140px]">
              {storeBundle.profile.slogan}
            </span>
          ) : (
            <span className="text-[10px] font-medium text-teal-100/80 block">KTipen</span>
          )}
        </div>
      </div>

      {/* Smart Branch Switcher Dropdown */}
      <div className="relative min-w-0 flex-1 sm:flex-initial" ref={branchMenuRef}>
        {/* Mobile Native AppBar Title + Branch Trigger (< 640px) */}
        <button
          type="button"
          onClick={() => {
            setBranchSwitchWarning(null);
            setIsBranchMenuOpen(!isBranchMenuOpen);
          }}
          title={
            isBranchSwitchLocked
              ? 'Tutup shift aktif dan kosongkan keranjang sebelum pindah cabang'
              : 'Pilih Outlet / Cabang'
          }
          className="sm:hidden w-full min-w-0 text-left py-1 px-1 rounded-xl active:bg-white/10 transition-colors flex flex-col justify-center cursor-pointer"
        >
          <span className="text-[14px] font-extrabold text-white leading-tight truncate block">
            {isPosScreen ? activeBranchName : activeTabTitle}
          </span>
          <span className="text-[10.5px] font-medium text-teal-100/85 leading-tight flex items-center gap-1 truncate mt-0.5">
            <span className="truncate">
              {isPosScreen ? effectiveStoreName : activeBranchName}
            </span>
            {isBranchSwitchLocked && <Lock className="w-2.5 h-2.5 text-amber-300 shrink-0" />}
            <ChevronDown
              className={`w-3 h-3 text-teal-200 shrink-0 transition-transform duration-200 ${
                isBranchMenuOpen ? 'rotate-180' : ''
              }`}
            />
          </span>
        </button>

        {/* Tablet & Desktop Branch Pill (>= 640px) */}
        <button
          type="button"
          onClick={() => {
            setBranchSwitchWarning(null);
            setIsBranchMenuOpen(!isBranchMenuOpen);
          }}
          title={
            isBranchSwitchLocked
              ? 'Tutup shift aktif dan kosongkan keranjang sebelum pindah cabang'
              : 'Pilih Outlet / Cabang'
          }
          className="hidden sm:flex w-auto min-w-0 max-w-[130px] lg:max-w-[205px] h-9 px-2.5 py-1.5 bg-white/10 hover:bg-white/20 border border-white/15 rounded-xl text-xs font-bold text-white items-center gap-1.5 transition-all duration-200 hover:-translate-y-0.5 active:scale-95 overflow-hidden cursor-pointer"
        >
          <Store className="w-3.5 h-3.5 text-teal-200 shrink-0" />
          <span className="truncate min-w-0">{activeBranchName}</span>
          {isBranchSwitchLocked && (
            <Lock className="w-3 h-3 text-amber-300 shrink-0" />
          )}
          <ChevronDown className={`w-3 h-3 text-teal-200 shrink-0 transition-transform duration-200 ${isBranchMenuOpen ? 'rotate-180' : ''}`} />
        </button>

        {isBranchMenuOpen && (
          <div className="absolute left-0 origin-top-left mt-2 w-64 bg-white text-slate-800 rounded-2xl shadow-xl border border-slate-100 p-2 z-50 text-xs animate-fade-in">
            <p className="text-[10px] font-bold uppercase tracking-wider text-slate-400 px-2 py-1">
              Pilih Outlet / Cabang
            </p>
            {isBranchSwitchLocked && (
              <div className="mx-1 mb-2 p-2.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 space-y-1.5">
                <div className="flex items-start space-x-1.5">
                  <AlertTriangle className="w-3.5 h-3.5 text-amber-600 shrink-0 mt-0.5" />
                  <p className="text-[11px] leading-snug font-medium">
                    {branchSwitchWarning ||
                      'Tutup shift aktif dan kosongkan keranjang terlebih dahulu sebelum berpindah cabang.'}
                  </p>
                </div>
                {hasOpenShiftOnPos && (
                  <button
                    type="button"
                    onClick={() => {
                      setIsBranchMenuOpen(false);
                      setIsShiftModalOpen(true);
                    }}
                    className="w-full py-1 px-2 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-bold text-[11px] transition-colors cursor-pointer"
                  >
                    Tutup Shift Sekarang
                  </button>
                )}
              </div>
            )}
            {availableBranches.map((branch) => {
              const isSelected = activeBranchId === branch.id;
              return (
                <button
                  key={branch.id}
                  type="button"
                  onClick={() => {
                    if (isSelected) {
                      setIsBranchMenuOpen(false);
                      return;
                    }
                    if (isBranchSwitchLocked) {
                      setBranchSwitchWarning(
                        'Tutup shift aktif dan kosongkan keranjang terlebih dahulu sebelum berpindah cabang.'
                      );
                      return;
                    }
                    setActiveBranch(branch.id, branch.name);
                    setBranchSwitchWarning(null);
                    setIsBranchMenuOpen(false);
                  }}
                  className={`w-full text-left px-3 py-2 rounded-xl font-semibold flex items-center justify-between transition-colors ${
                    isSelected
                      ? 'bg-teal-50 text-[#0F766E]'
                      : isBranchSwitchLocked
                      ? 'text-slate-400 bg-slate-50/60 cursor-not-allowed'
                      : 'text-slate-700 hover:bg-slate-50 cursor-pointer'
                  }`}
                >
                  <span className="truncate">{branch.name}</span>
                  {isSelected ? (
                    <CheckCircle2 className="w-3.5 h-3.5 text-teal-600 shrink-0" />
                  ) : isBranchSwitchLocked ? (
                    <Lock className="w-3 h-3 text-slate-400 shrink-0" />
                  ) : null}
                </button>
              );
            })}
          </div>
        )}
      </div>
    </div>
  );

  const dashboardButton = onSelectTab &&
    canAccessBusinessTab(userRole, 'dashboard') &&
    isNavTabAllowed('dashboard', 'reporting.sales_summary') && (
    <button
      type="button"
      onClick={() => onSelectTab('dashboard')}
      className="w-9 h-9 bg-white/10 hover:bg-white/20 border border-white/15 rounded-xl text-white hidden md:flex items-center justify-center transition-all duration-200 hover:-translate-y-0.5 active:scale-95 cursor-pointer shrink-0"
      title="Buka Dashboard"
      aria-label="Buka Dashboard"
    >
      <LayoutDashboard className="w-4 h-4 text-teal-200" />
    </button>
  );

  const historyButton = onSelectTab &&
    canAccessBusinessTab(userRole, 'sales_history') &&
    isNavTabAllowed('sales_history', 'pos.sales_history') && (
    <button
      type="button"
      onClick={() => onSelectTab('sales_history')}
      className="w-9 h-9 bg-white/10 hover:bg-white/20 border border-white/15 rounded-xl text-white hidden md:flex items-center justify-center transition-all duration-200 hover:-translate-y-0.5 active:scale-95 cursor-pointer shrink-0"
      title="Buka Riwayat Transaksi"
      aria-label="Buka Riwayat Transaksi"
    >
      <History className="w-4 h-4 text-teal-200" />
    </button>
  );

  const hoursAngle = ((now.getHours() % 12) + now.getMinutes() / 60) * 30;
  const minutesAngle = (now.getMinutes() + now.getSeconds() / 60) * 6;
  const secondsAngle = now.getSeconds() * 6;
  const clockTicks = [0, 30, 60, 90, 120, 150, 180, 210, 240, 270, 300, 330];

  const clockWidget = (
    <div className="relative hidden lg:block shrink-0" ref={clockMenuRef}>
      <button
        type="button"
        onClick={() => setIsClockOpen((prev) => !prev)}
        className="w-10 h-10 flex items-center justify-center bg-white/95 hover:bg-white border border-teal-200 rounded-full shadow-sm transition-all duration-200 hover:-translate-y-0.5 active:scale-95 cursor-pointer"
        title={`${formattedDate} • ${formattedTime}`}
        aria-label={`Jam saat ini ${formattedTime}, ${formattedDate}`}
      >
        <svg viewBox="0 0 36 36" className="w-8 h-8" aria-hidden="true">
          <circle cx="18" cy="18" r="16.2" fill="#FFFFFF" stroke="#CBD5E1" strokeWidth="1.2" />
          {clockTicks.map((deg, idx) => {
            const isCardinal = idx % 3 === 0;
            return (
              <line
                key={deg}
                x1="18"
                y1={isCardinal ? '3.0' : '3.4'}
                x2="18"
                y2={isCardinal ? '6.0' : '5.2'}
                stroke={isCardinal ? '#0F172A' : '#94A3B8'}
                strokeWidth={isCardinal ? '1.5' : '1.0'}
                strokeLinecap="round"
                transform={`rotate(${deg} 18 18)`}
              />
            );
          })}
          <line
            x1="18"
            y1="18"
            x2="18"
            y2="10.2"
            stroke="#0F172A"
            strokeWidth="2.2"
            strokeLinecap="round"
            transform={`rotate(${hoursAngle} 18 18)`}
          />
          <line
            x1="18"
            y1="18"
            x2="18"
            y2="6.8"
            stroke="#334155"
            strokeWidth="1.6"
            strokeLinecap="round"
            transform={`rotate(${minutesAngle} 18 18)`}
          />
          <line
            x1="18"
            y1="20.5"
            x2="18"
            y2="5.8"
            stroke="#0D9488"
            strokeWidth="1.0"
            strokeLinecap="round"
            transform={`rotate(${secondsAngle} 18 18)`}
          />
          <circle cx="18" cy="18" r="1.6" fill="#0D9488" />
        </svg>
      </button>

      {isClockOpen && (
        <div className="absolute left-1/2 -translate-x-1/2 mt-2 w-48 bg-white text-slate-800 rounded-2xl shadow-xl border border-slate-200 p-3 z-50 text-center animate-fade-in">
          <p className="text-base font-black text-[#0F766E] tabular-nums">
            {now.toLocaleTimeString('id-ID', {
              hour: '2-digit',
              minute: '2-digit',
              second: '2-digit',
            })}
          </p>
          <p className="text-[11px] font-semibold text-slate-500 mt-0.5">{formattedDate}</p>
        </div>
      )}
    </div>
  );

  const fullscreenButton = (
    <button
      type="button"
      onClick={toggleFullscreen}
      title={isFullscreen ? 'Keluar Mode Layar Penuh' : 'Mode Layar Penuh (Fullscreen)'}
      aria-label={isFullscreen ? 'Keluar Mode Layar Penuh' : 'Mode Layar Penuh'}
      className={`hidden lg:flex items-center justify-center p-2 rounded-xl border transition-all duration-200 hover:-translate-y-0.5 active:scale-95 cursor-pointer shrink-0 ${
        isFullscreen
          ? 'bg-teal-300 text-[#115E59] border-teal-200 shadow-sm'
          : 'bg-white/10 hover:bg-white/20 border-white/15 text-white'
      }`}
    >
      {isFullscreen ? <Minimize2 className="w-4 h-4" /> : <Maximize2 className="w-4 h-4" />}
    </button>
  );

  const shiftButton = (
    <button
      type="button"
      onClick={() => setIsShiftModalOpen(true)}
      className={`h-9 min-w-[36px] flex items-center justify-center gap-1 sm:gap-1.5 px-2 sm:px-2.5 py-1.5 rounded-full text-xs font-semibold border transition-all duration-200 hover:-translate-y-0.5 active:scale-95 cursor-pointer shrink-0 ${
        activeShift && activeShift.status === 'open'
          ? 'bg-emerald-400/20 border-emerald-300/40 text-emerald-50 hover:bg-emerald-400/30'
          : 'bg-amber-400/20 border-amber-300/40 text-amber-100 hover:bg-amber-400/30'
      }`}
      title="Informasi Shift Kasir"
    >
      <Clock className="w-3.5 h-3.5 text-teal-200" />
      <span className="hidden sm:inline">
        {activeShift && activeShift.status === 'open' ? `#${activeShift.shift_number}` : 'Buka Shift'}
      </span>
    </button>
  );

  const signalBadge = (!isOnline || pendingSync > 0) && (
    <div
      onClick={handleManualSync}
      title={pendingSync > 0 ? 'Klik untuk sinkronkan sekarang' : 'Status Jaringan Offline'}
      className={`flex items-center space-x-1 px-2 py-1.5 rounded-full text-xs font-medium cursor-pointer transition-all duration-200 border shrink-0 ${
        isOnline
          ? 'bg-white/10 text-teal-50 border-white/15 hover:bg-white/20'
          : 'bg-rose-500/30 text-rose-100 border-rose-300/40'
      }`}
    >
      {isOnline ? (
        <Wifi className="w-3.5 h-3.5 text-emerald-300" />
      ) : (
        <WifiOff className="w-3.5 h-3.5 text-rose-200" />
      )}
      {pendingSync > 0 && (
        <span className="px-1.5 py-0.2 rounded-full bg-amber-500 text-white font-bold text-[10px] flex items-center space-x-0.5">
          <RefreshCw className={`w-2.5 h-2.5 ${isSyncing ? 'animate-spin' : ''}`} />
          <span>{pendingSync}</span>
        </span>
      )}
    </div>
  );

  const notifBellBlock = (
    <div className="relative shrink-0" ref={notifMenuRef}>
      <button
        type="button"
        onClick={() => setIsNotifOpen(!isNotifOpen)}
        className="w-9 h-9 flex items-center justify-center bg-white/10 hover:bg-white/20 border border-white/15 rounded-xl text-white relative transition-all duration-200 hover:-translate-y-0.5 active:scale-95 cursor-pointer"
        title="Peringatan & Notifikasi Operasional"
      >
        <Bell className="w-4 h-4" />
        {unreadCount > 0 && (
          <span className="absolute -top-1 -right-1 min-w-[16px] h-4 px-1 rounded-full bg-rose-500 text-white font-bold text-[9px] flex items-center justify-center ring-2 ring-[#115E59]">
            {unreadCount}
          </span>
        )}
      </button>

      {isNotifOpen && (
        <div className="absolute right-0 origin-top-right mt-2 w-72 sm:w-80 bg-white text-slate-800 rounded-2xl shadow-xl border border-slate-200 p-4 z-50 text-xs animate-fade-in space-y-3">
          <div className="flex items-center justify-between pb-2 border-b border-slate-100">
            <div className="flex items-center space-x-1.5">
              <Bell className="w-4 h-4 text-[#0D9488]" />
              <h4 className="font-bold text-slate-900">Notifikasi Sistem</h4>
              {unreadCount > 0 && (
                <span className="px-1.5 py-0.5 rounded-full text-[9px] font-bold bg-teal-50 text-teal-800 border border-teal-200">
                  {unreadCount} Baru
                </span>
              )}
            </div>
            {unreadCount > 0 && (
              <button
                type="button"
                onClick={markAllAsRead}
                className="text-[11px] font-semibold text-teal-700 hover:text-[#0D9488]"
              >
                Tandai Dibaca
              </button>
            )}
          </div>

          <div className="flex space-x-1.5 overflow-x-auto pb-1">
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
                className={`px-2 py-0.5 rounded-lg text-[11px] font-semibold transition-all ${
                  notifCategory === cat.id
                    ? 'bg-slate-900 text-white'
                    : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
                }`}
              >
                {cat.label}
              </button>
            ))}
          </div>

          <div className="max-h-60 overflow-y-auto space-y-2 pr-0.5">
            {notifications
              .filter((n) => notifCategory === 'semua' || n.category === notifCategory)
              .map((n) => (
                <div
                  key={n.id}
                  onClick={() => {
                    void markItemAsRead(n.id);
                    if (n.action_tab === '__sw_reload__') {
                      window.location.reload();
                      return;
                    }
                    if (n.action_tab && onSelectTab) {
                      setIsNotifOpen(false);
                      onSelectTab(n.action_tab as any);
                    }
                  }}
                  className={`p-2.5 rounded-xl border transition-all cursor-pointer ${
                    n.unread
                      ? 'bg-teal-50/50 border-teal-200 shadow-2xs'
                      : 'bg-slate-50 border-slate-100 opacity-80 hover:opacity-100'
                  }`}
                >
                  <div className="flex items-start justify-between gap-1.5">
                    <h5 className="font-bold text-slate-900 text-xs">{n.title}</h5>
                    {n.unread && <span className="w-2 h-2 rounded-full bg-[#0D9488] shrink-0 mt-1" />}
                  </div>
                  <p className="text-[11px] text-slate-600 mt-1 leading-relaxed">{n.message}</p>
                  <span className="text-[10px] text-slate-400 mt-1 block font-medium">{n.time}</span>
                </div>
              ))}
          </div>
        </div>
      )}
    </div>
  );

  const darkModeButton = (
    <button
      type="button"
      onClick={toggleDarkMode}
      className="hidden sm:flex p-2 bg-white/10 hover:bg-white/20 border border-white/15 rounded-xl text-teal-100 hover:text-white transition-all duration-200 hover:-translate-y-0.5 active:scale-95 cursor-pointer shrink-0"
      title="Ganti Tema Tampilan"
    >
      {isDarkMode ? <Sun className="w-4 h-4 text-amber-300" /> : <Moon className="w-4 h-4" />}
    </button>
  );

  const handleOpenPlatformConsole = () => {
    const eco = getEcosystemInfo();
    if (eco.is_multi_host) {
      window.open(getConsoleUrl(), '_blank');
      return;
    }
    setAppContext('platform');
    setHashRoute('platform', 'dashboard');
  };

  const platformConsoleButton = isSuperAdmin && (
    <button
      type="button"
      onClick={handleOpenPlatformConsole}
      className="hidden sm:flex p-2 bg-teal-950/50 hover:bg-teal-950/80 text-teal-200 border border-teal-400/25 rounded-xl transition-all duration-200 hover:-translate-y-0.5 active:scale-95 items-center justify-center cursor-pointer shrink-0"
      title="Buka Platform Management Console"
      aria-label="Buka Platform Management Console"
    >
      <ShieldAlert className="w-4 h-4 text-teal-300" />
    </button>
  );

  const profileMenuBlock = (
    <div
      className="relative shrink-0 pl-1 sm:pl-2 border-l border-teal-500/30"
      ref={profileMenuRef}
    >
      <button
        type="button"
        onClick={() => setIsProfileMenuOpen(!isProfileMenuOpen)}
        className="flex items-center gap-1.5 sm:gap-2 p-0.5 sm:p-1 hover:bg-white/15 rounded-xl transition-all duration-200 cursor-pointer group"
        aria-label="Menu Akun Pengguna"
      >
        <div className="w-8 h-8 rounded-full bg-teal-300 text-[#115E59] flex items-center justify-center font-bold text-xs transition-transform duration-200 group-hover:scale-105 shrink-0 overflow-hidden ring-2 ring-white/30">
          {currentUser?.avatar_url ? (
            <img
              src={currentUser.avatar_url}
              alt={displayName}
              className="w-full h-full object-cover"
            />
          ) : (
            <UserIcon className="w-4 h-4" />
          )}
        </div>
        <div className="text-left hidden 2xl:block">
          <p className="text-xs font-bold text-white leading-none">{displayName}</p>
          <p className="text-[10px] text-teal-200">{displayRoleTitle}</p>
        </div>
        <ChevronDown className={`w-3 h-3 text-teal-200 hidden sm:block transition-transform duration-200 ${isProfileMenuOpen ? 'rotate-180' : ''}`} />
      </button>

      {isProfileMenuOpen && (
        <div className="absolute right-0 origin-top-right mt-2 w-56 bg-white rounded-2xl shadow-xl border border-slate-200 p-2 z-50 text-xs animate-fade-in space-y-1">
          <div className="px-3 py-2 border-b border-slate-100 flex items-center gap-2.5">
            <div className="w-10 h-10 rounded-full bg-teal-100 text-[#0F766E] flex items-center justify-center overflow-hidden shrink-0">
              {currentUser?.avatar_url ? (
                <img
                  src={currentUser.avatar_url}
                  alt={displayName}
                  className="w-full h-full object-cover"
                />
              ) : (
                <UserIcon className="w-5 h-5" />
              )}
            </div>
            <div className="min-w-0">
              <p className="font-bold text-slate-800 text-sm truncate">{displayName}</p>
              <p className="text-[11px] text-slate-500 truncate mt-0.5">
                {currentUser?.email || 'kasir@ktipen.id'}
              </p>
              <span className="inline-block mt-1 px-2 py-0.5 rounded-full bg-teal-50 text-[#0F766E] font-semibold text-[10px]">
                {displayRoleTitle}
              </span>
            </div>
          </div>

          {onSelectTab && (
            <button
              type="button"
              onClick={() => {
                onSelectTab('preferences');
                setIsProfileMenuOpen(false);
              }}
              className="w-full text-left px-3 py-2 rounded-xl text-slate-700 hover:bg-slate-50 hover:text-slate-900 font-medium flex items-center space-x-2 transition-colors"
            >
              <Sliders className="w-4 h-4 text-slate-400" />
              <span>Preferensi Saya</span>
            </button>
          )}

          {isSuperAdmin && (
            <button
              type="button"
              onClick={() => {
                setIsProfileMenuOpen(false);
                handleOpenPlatformConsole();
              }}
              className="w-full text-left px-3 py-2 rounded-xl text-teal-700 hover:bg-teal-50 font-semibold flex items-center space-x-2 transition-colors"
            >
              <ShieldAlert className="w-4 h-4 text-[#0D9488]" />
              <span>Platform Console</span>
            </button>
          )}

          {onOpenLoginModal && (
            <button
              type="button"
              onClick={() => {
                setIsProfileMenuOpen(false);
                onOpenLoginModal();
              }}
              className="w-full text-left px-3 py-2 rounded-xl text-slate-700 hover:bg-slate-50 font-medium flex items-center space-x-2 transition-colors"
            >
              <UserIcon className="w-4 h-4 text-slate-400" />
              <span>Ganti Akun Kasir</span>
            </button>
          )}

          <div className="border-t border-slate-100 pt-1 mt-1">
            <button
              type="button"
              onClick={() => {
                setIsProfileMenuOpen(false);
                setShowLogoutConfirm(true);
              }}
              className="w-full text-left px-3 py-2 rounded-xl text-rose-600 hover:bg-rose-50 font-semibold flex items-center space-x-2 transition-colors"
            >
              <LogOut className="w-4 h-4 text-rose-500" />
              <span>Keluar (Logout)</span>
            </button>
          </div>
        </div>
      )}
    </div>
  );

  return (
    <div className="px-0 sm:px-3 pt-0 sm:pt-2.5 shrink-0 z-30">
      <header className="bg-gradient-to-r from-[#115E59] via-[#0F766E] to-[#115E59] text-white rounded-none sm:rounded-2xl shadow-md sm:shadow-lg shadow-teal-950/15 border-b sm:border border-teal-400/20 select-none animate-fade-in transition-all duration-300 pt-[env(safe-area-inset-top,0px)] sm:pt-0">
        <div className="w-full px-3 sm:px-5">
          {isPosScreen ? (
            <div className="flex items-center justify-between h-14 sm:h-16 gap-2">
              {/* Kiri (POS): Logo, Nama Toko & Cabang */}
              <div className="flex-1 min-w-0">{brandAndBranchBlock}</div>

              {/* Kanan (POS): Mobile menampilkan kontrol esensial (Order, Shift, Profil); Tablet/Desktop penuh */}
              <div className="flex items-center gap-1.5 sm:gap-2 shrink-0">
                {dashboardButton}
                {historyButton}
                {shiftButton}
                {fullscreenButton}
                {signalBadge}
                <div className="hidden sm:block">{notifBellBlock}</div>
                {clockWidget}
                {darkModeButton}
                {platformConsoleButton}
                {profileMenuBlock}
              </div>
            </div>
          ) : (
            <div className="flex items-center justify-between h-14 sm:h-16 gap-2">
              {/* Left (Non-POS): Mobile AppBar Title/Branch | Tablet/Desktop Brand + Branch + Breadcrumb */}
              <div className="flex items-center gap-2 sm:gap-3 flex-1 min-w-0">
                {brandAndBranchBlock}
                <div className="hidden lg:flex items-center space-x-2 text-xs text-teal-200/70 truncate">
                  <span>/</span>
                  <span className="font-bold text-white truncate">{activeTabTitle}</span>
                </div>
              </div>

              {/* Right (Non-POS) */}
              <div className="flex items-center gap-1.5 sm:gap-2 shrink-0">
                {shiftButton}
                {signalBadge}
                <div className="hidden sm:block">{notifBellBlock}</div>
                {darkModeButton}
                {platformConsoleButton}
                {profileMenuBlock}
              </div>
            </div>
          )}
        </div>
      </header>

      {showLogoutConfirm && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs animate-fade-in">
          <div className="bg-white rounded-2xl shadow-2xl max-w-sm w-full p-6 border border-slate-200">
            <h3 className="text-base font-bold text-slate-900 mb-2">Konfirmasi Keluar</h3>
            <p className="text-xs text-slate-600 mb-6 leading-relaxed">
              Apakah Anda yakin ingin keluar dari sesi kasir KTipen? Pastikan seluruh transaksi aktif telah selesai atau ditahan.
            </p>
            <div className="flex justify-end space-x-2">
              <button
                type="button"
                onClick={() => setShowLogoutConfirm(false)}
                className="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 hover:bg-slate-50"
              >
                Batal
              </button>
              <button
                type="button"
                onClick={() => {
                  setShowLogoutConfirm(false);
                  if (onLogout) onLogout();
                }}
                className="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-xs"
              >
                Ya, Keluar
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
