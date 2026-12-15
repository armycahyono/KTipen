import React, { useEffect, useState } from 'react';
import { usePosStore } from '../../stores/usePosStore';
import { usePlatformStore } from '../../stores/usePlatformStore';
import { syncService } from '../../services/api/syncService';
import {
  ShoppingBag,
  BarChart3,
  Package,
  Boxes,
  Landmark,
  Users,
  Wifi,
  WifiOff,
  Store,
  Clock,
  User as UserIcon,
  RefreshCw,
  LogOut,
  ChevronDown,
  ShieldAlert,
} from 'lucide-react';

export type AppTab = 'pos' | 'dashboard' | 'catalog' | 'inventory' | 'finance' | 'crm';

interface PosNavbarProps {
  activeTab: AppTab;
  setActiveTab: (tab: AppTab) => void;
  onOpenLoginModal?: () => void;
  currentUser?: any;
  onLogout?: () => void;
}

export const PosNavbar: React.FC<PosNavbarProps> = ({
  activeTab,
  setActiveTab,
  onOpenLoginModal,
  currentUser,
  onLogout,
}) => {
  const { activeShift, setIsShiftModalOpen } = usePosStore();
  const { setAppContext, impersonatedTenant } = usePlatformStore();
  const [isOnline, setIsOnline] = useState(navigator.onLine);
  const [pendingSync, setPendingSync] = useState(0);
  const [isSyncing, setIsSyncing] = useState(false);
  const [isMoreMenuOpen, setIsMoreMenuOpen] = useState(false);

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

  const displayName = currentUser?.name || 'Budi Santoso';
  const displayRole = currentUser?.email?.includes('owner') ? 'Owner / Admin' : 'Kasir Utama';

  return (
    <header className="bg-white border-b border-slate-200 sticky top-0 z-30 shadow-xs">
      <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div className="flex items-center justify-between h-16">
          {/* Logo & Brand */}
          <div className="flex items-center space-x-4 xl:space-x-6">
            <div className="flex items-center space-x-2">
              <div className="w-10 h-10 rounded-xl bg-gradient-to-br from-emerald-500 to-teal-700 flex items-center justify-center text-white shadow-md font-black text-xl">
                S
              </div>
              <div className="hidden sm:block">
                <span className="text-base font-bold text-slate-900 tracking-tight flex items-center gap-1.5">
                  SalamPOS
                </span>
                <p className="text-[11px] text-slate-500 flex items-center gap-1">
                  <Store className="w-3 h-3 text-slate-400" /> Cabang Utama Jakarta
                </p>
              </div>
            </div>

            {/* Navigation Tabs (Multi-Module) */}
            <nav className="flex items-center space-x-1 bg-slate-100 p-1 rounded-xl">
              <button
                onClick={() => setActiveTab('pos')}
                className={`flex items-center space-x-1.5 px-3 py-1.5 rounded-lg text-xs font-bold transition-all ${
                  activeTab === 'pos'
                    ? 'bg-white text-emerald-700 shadow-xs'
                    : 'text-slate-600 hover:text-slate-900'
                }`}
              >
                <ShoppingBag className="w-3.5 h-3.5" />
                <span>Kasir (POS)</span>
              </button>

              <button
                onClick={() => setActiveTab('dashboard')}
                className={`flex items-center space-x-1.5 px-3 py-1.5 rounded-lg text-xs font-bold transition-all ${
                  activeTab === 'dashboard'
                    ? 'bg-white text-emerald-700 shadow-xs'
                    : 'text-slate-600 hover:text-slate-900'
                }`}
              >
                <BarChart3 className="w-3.5 h-3.5" />
                <span>Executive BI</span>
              </button>

              <button
                onClick={() => setActiveTab('catalog')}
                className={`flex items-center space-x-1.5 px-3 py-1.5 rounded-lg text-xs font-bold transition-all ${
                  activeTab === 'catalog'
                    ? 'bg-white text-emerald-700 shadow-xs'
                    : 'text-slate-600 hover:text-slate-900'
                }`}
              >
                <Package className="w-3.5 h-3.5" />
                <span className="hidden md:inline">Produk</span>
              </button>

              <button
                onClick={() => setActiveTab('inventory')}
                className={`flex items-center space-x-1.5 px-3 py-1.5 rounded-lg text-xs font-bold transition-all ${
                  activeTab === 'inventory'
                    ? 'bg-white text-emerald-700 shadow-xs'
                    : 'text-slate-600 hover:text-slate-900'
                }`}
              >
                <Boxes className="w-3.5 h-3.5" />
                <span className="hidden md:inline">Stok Gudang</span>
              </button>

              <button
                onClick={() => setActiveTab('finance')}
                className={`flex items-center space-x-1.5 px-3 py-1.5 rounded-lg text-xs font-bold transition-all ${
                  activeTab === 'finance'
                    ? 'bg-white text-emerald-700 shadow-xs'
                    : 'text-slate-600 hover:text-slate-900'
                }`}
              >
                <Landmark className="w-3.5 h-3.5" />
                <span className="hidden lg:inline">Keuangan SAK EMKM</span>
              </button>

              <button
                onClick={() => setActiveTab('crm')}
                className={`flex items-center space-x-1.5 px-3 py-1.5 rounded-lg text-xs font-bold transition-all ${
                  activeTab === 'crm'
                    ? 'bg-white text-emerald-700 shadow-xs'
                    : 'text-slate-600 hover:text-slate-900'
                }`}
              >
                <Users className="w-3.5 h-3.5" />
                <span className="hidden lg:inline">Pelanggan</span>
              </button>
            </nav>
          </div>

          {/* Right Status Actions */}
          <div className="flex items-center space-x-2 sm:space-x-3">
            {/* Shift Pill Button */}
            <button
              onClick={() => setIsShiftModalOpen(true)}
              className={`flex items-center space-x-1.5 px-3 py-1.5 rounded-full text-xs font-semibold border transition-all ${
                activeShift && activeShift.status === 'open'
                  ? 'bg-emerald-50 border-emerald-300 text-emerald-800 hover:bg-emerald-100'
                  : 'bg-amber-50 border-amber-300 text-amber-800 hover:bg-amber-100'
              }`}
            >
              <Clock className="w-3.5 h-3.5" />
              <span>
                {activeShift && activeShift.status === 'open'
                  ? `#${activeShift.shift_number}`
                  : 'Buka Shift'}
              </span>
            </button>

            {/* Network / Offline Sync Status */}
            <div
              onClick={handleManualSync}
              title={pendingSync > 0 ? 'Klik untuk sinkronkan sekarang' : 'Status Jaringan'}
              className={`flex items-center space-x-1 px-2.5 py-1.5 rounded-full text-xs font-medium cursor-pointer transition-all ${
                isOnline
                  ? 'bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-emerald-100'
                  : 'bg-rose-50 text-rose-700 border border-rose-200'
              }`}
            >
              {isOnline ? (
                <Wifi className="w-3.5 h-3.5 text-emerald-600" />
              ) : (
                <WifiOff className="w-3.5 h-3.5 text-rose-600" />
              )}
              {pendingSync > 0 && (
                <span className="ml-1 px-1.5 py-0.2 rounded-full bg-amber-500 text-white font-bold text-[10px] flex items-center space-x-0.5">
                  <RefreshCw className={`w-2.5 h-2.5 ${isSyncing ? 'animate-spin' : ''}`} />
                  <span>{pendingSync}</span>
                </span>
              )}
            </div>

            {/* Switch to Platform Console (Super Admin) */}
            <button
              onClick={() => setAppContext('platform')}
              className="px-2.5 py-1.5 bg-slate-800 hover:bg-slate-900 text-teal-300 border border-slate-700 rounded-xl text-xs font-bold transition-all flex items-center space-x-1"
              title="Buka Platform Management Console"
            >
              <ShieldAlert className="w-3.5 h-3.5 text-teal-400" />
              <span className="hidden sm:inline">Platform Console</span>
            </button>

            {/* Cashier User Info & Quick Switch */}
            <div className="flex items-center space-x-2 pl-2 border-l border-slate-200">
              <div
                onClick={onOpenLoginModal}
                className="flex items-center space-x-2 cursor-pointer group"
                title="Klik untuk ganti user kasir / owner"
              >
                <div className="w-8 h-8 rounded-full bg-emerald-100 group-hover:bg-emerald-200 flex items-center justify-center text-emerald-800 transition-colors overflow-hidden">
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
                <div className="text-left hidden xl:block">
                  <p className="text-xs font-bold text-slate-800 group-hover:text-emerald-700 transition-colors leading-none">
                    {displayName}
                  </p>
                  <p className="text-[10px] text-slate-500">{displayRole}</p>
                </div>
              </div>

              {onLogout && (
                <button
                  type="button"
                  onClick={onLogout}
                  title="Keluar / Logout"
                  className="p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-colors"
                >
                  <LogOut className="w-3.5 h-3.5" />
                </button>
              )}
            </div>
          </div>
        </div>
      </div>
    </header>
  );
};
