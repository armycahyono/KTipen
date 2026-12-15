import React, { useState, useEffect, useMemo } from 'react';
import {
  ShoppingBag,
  Menu,
  ShieldAlert,
  LogOut,
  X,
} from 'lucide-react';
import { usePlatformStore } from '../../stores/usePlatformStore';
import { normalizeUserRole } from '../../utils/navigation';
import { BusinessTab } from '../../App';
import { useExperience } from '../../hooks/useExperience';
import {
  buildMobileNavigationSlots,
  getUnifiedNavigationItems,
} from './navigationConfig';

interface MobileBottomNavigationProps {
  activeTab: BusinessTab;
  setActiveTab: (tab: BusinessTab) => void;
  onLogout?: () => void;
  currentUser?: any;
}

export const MobileBottomNavigation: React.FC<MobileBottomNavigationProps> = ({
  activeTab,
  setActiveTab,
  onLogout,
  currentUser,
}) => {
  const { setAppContext } = usePlatformStore();
  const [isMoreDrawerOpen, setIsMoreDrawerOpen] = useState(false);

  const userRole = normalizeUserRole(currentUser?.role, currentUser?.email);
  const { config: experienceConfig } = useExperience();

  // Close drawer on Escape
  useEffect(() => {
    const handleKeyDown = (e: KeyboardEvent) => {
      if (e.key === 'Escape' && isMoreDrawerOpen) {
        setIsMoreDrawerOpen(false);
      }
    };
    window.addEventListener('keydown', handleKeyDown);
    return () => window.removeEventListener('keydown', handleKeyDown);
  }, [isMoreDrawerOpen]);

  // Sumber navigasi terpadu (sama dengan BusinessSidebar & EML backend)
  const { primarySlots, drawerItems: visibleDrawerItems } = useMemo(() => {
    const items = getUnifiedNavigationItems(experienceConfig, userRole);
    return buildMobileNavigationSlots(items, experienceConfig, userRole);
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

  return (
    <>
      {/* 5-Item Mobile Floating Glass Capsule Navigation Bar (< 768px) */}
      <nav
        aria-label="Navigasi Utama Mobile"
        className="fixed bottom-3 left-3 right-3 z-40 md:hidden select-none pb-[env(safe-area-inset-bottom,0px)] pointer-events-none"
      >
        <div className="pointer-events-auto glass-bottom-nav rounded-[24px] max-w-md mx-auto">
          <div className="grid grid-cols-5 h-[62px] items-center px-1.5">
            {/* Slot 1 */}
            {leftSlot1 ? (
              <button
                type="button"
                onClick={() => setActiveTab(leftSlot1.id)}
                className={`flex flex-col items-center justify-center h-full min-h-[48px] py-1 rounded-2xl active:scale-95 transition-all ${
                  activeTab === leftSlot1.id ? 'text-[#0D9488]' : 'text-slate-500 hover:text-slate-800'
                }`}
              >
                <leftSlot1.IconComponent className="w-[20px] h-[20px] mb-0.5" />
                <span className="text-[10px] font-bold truncate max-w-[60px] leading-none">
                  {leftSlot1.short_label}
                </span>
              </button>
            ) : (
              <div />
            )}

            {/* Slot 2 */}
            {leftSlot2 ? (
              <button
                type="button"
                onClick={() => setActiveTab(leftSlot2.id)}
                className={`flex flex-col items-center justify-center h-full min-h-[48px] py-1 rounded-2xl active:scale-95 transition-all ${
                  activeTab === leftSlot2.id ? 'text-[#0D9488]' : 'text-slate-500 hover:text-slate-800'
                }`}
              >
                <leftSlot2.IconComponent className="w-[20px] h-[20px] mb-0.5" />
                <span className="text-[10px] font-bold truncate max-w-[60px] leading-none">
                  {leftSlot2.short_label}
                </span>
              </button>
            ) : (
              <div />
            )}

            {/* Slot 3: Tombol Kasir Bulat Terangkat (Raised Center FAB) */}
            <div className="flex flex-col items-center justify-center -mt-6">
              <button
                type="button"
                onClick={() => setActiveTab('pos')}
                aria-label="Buka Kasir POS"
                className={`w-[52px] h-[52px] rounded-full border-[3.5px] border-white flex items-center justify-center shadow-lg transition-transform active:scale-90 ${
                  activeTab === 'pos'
                    ? 'bg-gradient-to-br from-teal-500 to-[#115E59] text-white ring-4 ring-teal-100/80'
                    : 'bg-gradient-to-br from-[#0D9488] to-[#115E59] text-white shadow-teal-900/30'
                }`}
              >
                <ShoppingBag className="w-5 h-5" />
              </button>
              <span className="text-[10px] font-extrabold tracking-tight text-[#0F766E] mt-0.5 leading-none">
                Kasir
              </span>
            </div>

            {/* Slot 4 */}
            {rightSlot1 ? (
              <button
                type="button"
                onClick={() => setActiveTab(rightSlot1.id)}
                className={`flex flex-col items-center justify-center h-full min-h-[48px] py-1 rounded-2xl active:scale-95 transition-all ${
                  activeTab === rightSlot1.id ? 'text-[#0D9488]' : 'text-slate-500 hover:text-slate-800'
                }`}
              >
                <rightSlot1.IconComponent className="w-[20px] h-[20px] mb-0.5" />
                <span className="text-[10px] font-bold truncate max-w-[60px] leading-none">
                  {rightSlot1.short_label}
                </span>
              </button>
            ) : (
              <div />
            )}

            {/* Slot 5: Lainnya */}
            <button
              type="button"
              onClick={() => setIsMoreDrawerOpen(true)}
              className={`flex flex-col items-center justify-center h-full min-h-[48px] py-1 rounded-2xl active:scale-95 transition-all relative ${
                isMoreActive || isMoreDrawerOpen ? 'text-[#0D9488]' : 'text-slate-500 hover:text-slate-800'
              }`}
            >
              <div className="relative">
                <Menu className="w-[20px] h-[20px] mb-0.5" />
                {isMoreActive && (
                  <span className="absolute -top-0.5 -right-0.5 w-2 h-2 rounded-full bg-[#0D9488] ring-2 ring-white" />
                )}
              </div>
              <span className="text-[10px] font-bold leading-none">Lainnya</span>
            </button>
          </div>
        </div>
      </nav>

      {/* Drawer "Lainnya" Mobile (Bottom Sheet dengan Drag Handle) */}
      {isMoreDrawerOpen && (
        <div
          onClick={() => setIsMoreDrawerOpen(false)}
          className="fixed inset-0 z-50 flex items-end justify-center bg-slate-900/55 backdrop-blur-[2px] md:hidden animate-fade-in"
        >
          <div
            onClick={(e) => e.stopPropagation()}
            className="bg-white rounded-t-3xl shadow-2xl w-full max-h-[85dvh] overflow-y-auto px-5 pt-2.5 pb-[calc(1.5rem+env(safe-area-inset-bottom,0px))] border-t border-slate-200"
          >
            {/* Drag Handle */}
            <div className="flex justify-center mb-3">
              <div className="w-10 h-1.5 rounded-full bg-slate-300" />
            </div>

            <div className="flex justify-between items-center border-b border-slate-100 pb-3 mb-4">
              <h3 className="font-extrabold text-[15px] text-slate-900">Modul Tambahan & Pengaturan</h3>
              <button
                type="button"
                onClick={() => setIsMoreDrawerOpen(false)}
                className="min-w-[44px] min-h-[44px] flex items-center justify-center text-slate-400 hover:text-slate-700 rounded-xl hover:bg-slate-100 active:scale-95 transition-all"
                aria-label="Tutup drawer"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <div className="grid grid-cols-2 gap-3 text-xs mb-4">
              {visibleDrawerItems.map((item) => {
                const Icon = item.IconComponent;
                const isItemActive = activeTab === item.id;
                return (
                  <button
                    key={item.id}
                    type="button"
                    onClick={() => {
                      setActiveTab(item.id);
                      setIsMoreDrawerOpen(false);
                    }}
                    className={`min-h-[68px] p-3 border rounded-[20px] flex flex-col items-center justify-center space-y-1.5 active:scale-95 transition-all cursor-pointer ${
                      isItemActive
                        ? 'bg-teal-50 border-teal-300 text-[#0F766E] shadow-2xs font-bold'
                        : 'bg-slate-50/80 hover:bg-teal-50/50 border-slate-200 text-slate-700'
                    }`}
                  >
                    <Icon className={`w-6 h-6 ${isItemActive ? 'text-[#0D9488]' : 'text-slate-600'}`} />
                    <span className="font-bold text-center text-[12px]">{item.label}</span>
                  </button>
                );
              })}
            </div>

            <div className="space-y-2.5 pt-3 border-t border-slate-100 text-xs">
              {userRole === 'super_admin' && (
                <button
                  type="button"
                  onClick={() => {
                    setAppContext('platform');
                    setIsMoreDrawerOpen(false);
                  }}
                  className="w-full min-h-[48px] py-3 px-4 bg-slate-900 text-teal-300 font-bold rounded-2xl flex items-center justify-center space-x-2 active:scale-95 transition-transform"
                >
                  <ShieldAlert className="w-4 h-4 text-teal-400" />
                  <span>Buka Platform Console</span>
                </button>
              )}

              {onLogout && (
                <button
                  type="button"
                  onClick={() => {
                    setIsMoreDrawerOpen(false);
                    onLogout();
                  }}
                  className="w-full min-h-[48px] py-3 px-4 bg-rose-50 hover:bg-rose-100 text-rose-700 font-bold rounded-2xl flex items-center justify-center space-x-2 active:scale-95 transition-all"
                >
                  <LogOut className="w-4 h-4" />
                  <span>Keluar Akun (Logout)</span>
                </button>
              )}
            </div>
          </div>
        </div>
      )}
    </>
  );
};
