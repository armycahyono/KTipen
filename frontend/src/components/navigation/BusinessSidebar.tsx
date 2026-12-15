import React, { useEffect, useMemo, useState } from 'react';
import { ChevronLeft, ChevronRight, Star } from 'lucide-react';
import { normalizeUserRole } from '../../utils/navigation';
import { BusinessTab } from '../../App';
import { useExperience } from '../../hooks/useExperience';
import { useDeviceMode } from '../../hooks/useDeviceMode';
import {
  getUnifiedNavigationItems,
  groupUnifiedNavigation,
} from './navigationConfig';

interface BusinessSidebarProps {
  activeTab: string;
  setActiveTab: (tab: BusinessTab) => void;
  tenantName?: string;
  currentUser?: any;
}

export const BusinessSidebar: React.FC<BusinessSidebarProps> = ({
  activeTab,
  setActiveTab,
  tenantName = 'KTipen Store',
  currentUser,
}) => {
  const [isCollapsed, setIsCollapsed] = useState(() => {
    return localStorage.getItem('ktipen_sidebar_collapsed') === 'true';
  });
  const [tabletExpanded, setTabletExpanded] = useState(false);
  const { isTablet } = useDeviceMode();
  const effectiveCollapsed = isTablet ? !tabletExpanded : isCollapsed;

  const userRole = normalizeUserRole(currentUser?.role, currentUser?.email);
  const { config: experienceConfig, userPreferences, updatePreferences } = useExperience();

  useEffect(() => {
    if (typeof userPreferences?.sidebar_collapsed === 'boolean') {
      setIsCollapsed(userPreferences.sidebar_collapsed);
      localStorage.setItem('ktipen_sidebar_collapsed', String(userPreferences.sidebar_collapsed));
    }
  }, [userPreferences?.sidebar_collapsed]);

  const toggleSidebar = () => {
    if (isTablet) {
      setTabletExpanded((prev) => !prev);
      return;
    }
    setIsCollapsed((prev) => {
      const next = !prev;
      localStorage.setItem('ktipen_sidebar_collapsed', String(next));
      updatePreferences({ sidebar_collapsed: next }).catch(() => {});
      return next;
    });
  };

  const { visibleGroups, favoriteItems } = useMemo(() => {
    const items = getUnifiedNavigationItems(experienceConfig, userRole);
    const favIds = userPreferences?.effective_favorite_menus ?? [];
    const byId = new Map(items.map((item) => [item.id, item]));
    const favs = favIds
      .map((id) => byId.get(id as BusinessTab))
      .filter((item): item is NonNullable<typeof item> => Boolean(item));
    return {
      visibleGroups: groupUnifiedNavigation(items),
      favoriteItems: favs,
    };
  }, [experienceConfig, userRole, userPreferences?.effective_favorite_menus]);

  return (
    <aside
      className={`bg-[#115E59] text-white md:my-2.5 md:ml-3 md:rounded-l-2xl md:rounded-r-none shadow-sm shrink-0 hidden md:flex flex-col justify-between transition-[width] duration-300 ease-out select-none ${
        effectiveCollapsed ? 'w-16' : 'w-[220px]'
      }`}
    >
      <div className="flex-1 overflow-y-auto overflow-x-hidden">
        {/* Menu Items */}
        <div className="py-2 pl-2 pr-0 space-y-2">
          {favoriteItems.length > 0 && (
            <div>
              {!effectiveCollapsed && (
                <p className="text-[10px] font-bold uppercase tracking-wider text-amber-200/90 px-2.5 pr-3 mb-1 flex items-center gap-1">
                  <Star className="w-3 h-3 fill-amber-300 text-amber-300" />
                  <span>Favorit</span>
                </p>
              )}
              <div className="space-y-0.5">
                {favoriteItems.map((item) => {
                  const Icon = item.IconComponent;
                  const isActive = activeTab === item.id;
                  return (
                    <div key={`fav-${item.id}`} className="relative group">
                      <button
                        onClick={() => setActiveTab(item.id as BusinessTab)}
                        className={`relative w-full flex items-center text-[12.5px] rounded-l-xl rounded-r-none transition-[background-color,color] duration-200 ease-out cursor-pointer ${
                          effectiveCollapsed ? 'justify-center py-2 px-2' : 'pl-3 pr-3 py-1.5 space-x-2.5'
                        } ${
                          isActive
                            ? 'bg-[#F8FAFC] text-[#0F766E] font-bold'
                            : 'text-teal-50/90 hover:bg-white/10 hover:text-white font-semibold'
                        }`}
                      >
                        <Icon
                          className={`w-4 h-4 shrink-0 transition-colors duration-200 ${
                            isActive ? 'text-[#0D9488]' : 'text-amber-300/90 group-hover:text-amber-200'
                          }`}
                        />
                        {!effectiveCollapsed && <span className="truncate">{item.label}</span>}
                      </button>
                    </div>
                  );
                })}
              </div>
            </div>
          )}
          {visibleGroups.map((group) => (
            <div key={group.title}>
              {!effectiveCollapsed && (
                <p className="text-[10px] font-bold uppercase tracking-wider text-teal-200/75 px-2.5 pr-3 mb-1">
                  {group.title}
                </p>
              )}
              <div className="space-y-0.5">
                {group.items.map((item) => {
                  const Icon = item.IconComponent;
                  const isActive = activeTab === item.id;
                  return (
                    <div key={item.id} className="relative group">
                      <button
                        onClick={() => setActiveTab(item.id as BusinessTab)}
                        className={`relative w-full flex items-center text-[12.5px] rounded-l-xl rounded-r-none transition-[background-color,color] duration-200 ease-out cursor-pointer ${
                          effectiveCollapsed ? 'justify-center py-2 px-2' : 'pl-3 pr-3 py-1.5 space-x-2.5'
                        } ${
                          isActive
                            ? 'bg-[#F8FAFC] text-[#0F766E] font-bold'
                            : 'text-teal-50/90 hover:bg-white/10 hover:text-white font-semibold'
                        }`}
                      >
                        {/* Left Accent Indicator */}
                        <span
                          aria-hidden="true"
                          className={`absolute left-1 top-1/2 -translate-y-1/2 w-1 rounded-full bg-[#0D9488] transition-all duration-200 ease-out ${
                            isActive ? 'h-4 opacity-100' : 'h-0 opacity-0'
                          }`}
                        />

                        {/* Inverted-Radius Concave Cutouts (Always mounted for smooth opacity fade) */}
                        <span
                          aria-hidden="true"
                          className={`pointer-events-none absolute right-0 -top-3 w-3 h-3 transition-opacity duration-200 ease-out ${
                            isActive ? 'opacity-100' : 'opacity-0'
                          }`}
                          style={{
                            background: 'radial-gradient(circle at 0 0, transparent 12px, #F8FAFC 12.5px)',
                          }}
                        />
                        <span
                          aria-hidden="true"
                          className={`pointer-events-none absolute right-0 -bottom-3 w-3 h-3 transition-opacity duration-200 ease-out ${
                            isActive ? 'opacity-100' : 'opacity-0'
                          }`}
                          style={{
                            background: 'radial-gradient(circle at 0 100%, transparent 12px, #F8FAFC 12.5px)',
                          }}
                        />

                        <Icon
                          className={`w-4 h-4 shrink-0 transition-colors duration-200 ${
                            isActive ? 'text-[#0D9488]' : 'text-teal-200/80 group-hover:text-white'
                          }`}
                        />
                        {!effectiveCollapsed && <span className="truncate">{item.label}</span>}
                      </button>

                      {/* Tooltip for Collapsed State */}
                      {effectiveCollapsed && (
                        <div className="absolute left-full ml-2 top-1/2 -translate-y-1/2 px-2.5 py-1 bg-slate-900 text-white text-[11px] font-bold rounded-lg shadow-lg whitespace-nowrap opacity-0 pointer-events-none group-hover:opacity-100 transition-opacity z-50">
                          {item.label}
                        </div>
                      )}
                    </div>
                  );
                })}
              </div>
            </div>
          ))}
        </div>
      </div>

      {/* Collapse Toggle Footer Button */}
      <div className="p-2.5 border-t border-teal-800/70">
        <button
          onClick={toggleSidebar}
          className="w-full p-2.5 rounded-xl hover:bg-white/10 text-teal-100/90 hover:text-white flex items-center justify-center space-x-2 transition-colors text-xs font-semibold cursor-pointer"
          title={effectiveCollapsed ? 'Perluas Sidebar' : 'Ciutkan Sidebar'}
        >
          {effectiveCollapsed ? (
            <ChevronRight className="w-4 h-4" />
          ) : (
            <>
              <ChevronLeft className="w-4 h-4" />
              <span>Ciutkan Sidebar</span>
            </>
          )}
        </button>
      </div>
    </aside>
  );
};
