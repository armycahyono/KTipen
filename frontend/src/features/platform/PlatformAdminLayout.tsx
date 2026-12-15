import React, { useEffect, useRef, useState } from 'react';
import { usePlatformStore, type PlatformTabType } from '../../stores/usePlatformStore';
import { canAccessPlatformTab, normalizeUserRole, setHashRoute } from '../../utils/navigation';
import { apiClient } from '../../services/api/apiClient';
import { getAppUrl, getEcosystemInfo, getUserStorageKey } from '../../utils/ecosystem';
import {
  LayoutDashboard,
  Building2,
  Layers,
  Receipt,
  Megaphone,
  ShieldCheck,
  Store,
  LogOut,
  ChevronRight,
  TrendingUp,
  LifeBuoy,
  UserCog,
  Users,
  Server,
  StickyNote,
  Bell,
  Landmark,
  DatabaseBackup,
  Sparkles,
  Sliders,
  PackagePlus,
  Gauge,
  KeyRound,
  CreditCard,
  Globe,
  LayoutTemplate,
  Menu,
  X,
} from 'lucide-react';

interface PlatformAdminLayoutProps {
  children: React.ReactNode;
  onLogout?: () => void;
}

export const PlatformAdminLayout: React.FC<PlatformAdminLayoutProps> = ({ children, onLogout }) => {
  const { activePlatformTab, setActivePlatformTab, setAppContext, triggerTenantsReset } = usePlatformStore();
  const [isOpeningApp, setIsOpeningApp] = useState(false);
  const [isBellOpen, setIsBellOpen] = useState(false);
  const [isMobileNavOpen, setIsMobileNavOpen] = useState(false);
  const bellRef = useRef<HTMLDivElement>(null);
  const [unreadCount, setUnreadCount] = useState(0);
  const [recentNotifs, setRecentNotifs] = useState<Array<{ id: number; title: string; tenant_name: string; is_read: boolean }>>([]);
  const [isProfileOpen, setIsProfileOpen] = useState(false);
  const [profileLoading, setProfileLoading] = useState(false);
  const [profileSaving, setProfileSaving] = useState(false);
  const [profileFeedback, setProfileFeedback] = useState<{ text: string; type: 'success' | 'error' } | null>(null);
  const [profileName, setProfileName] = useState('');
  const [profileEmail, setProfileEmail] = useState('');
  const [profilePhone, setProfilePhone] = useState('');
  const [profileRole, setProfileRole] = useState('');
  const [profileLastLogin, setProfileLastLogin] = useState<string | null>(null);
  const [currentPassword, setCurrentPassword] = useState('');
  const [newPassword, setNewPassword] = useState('');
  const [newPasswordConfirmation, setNewPasswordConfirmation] = useState('');
  const [userVersion, setUserVersion] = useState(0);

  useEffect(() => {
    if (!isBellOpen) return;

    const handleClickOutside = (event: MouseEvent | TouchEvent) => {
      if (bellRef.current && !bellRef.current.contains(event.target as Node)) {
        setIsBellOpen(false);
      }
    };

    const handleKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        setIsBellOpen(false);
      }
    };

    document.addEventListener('mousedown', handleClickOutside);
    document.addEventListener('touchstart', handleClickOutside);
    document.addEventListener('keydown', handleKeyDown);

    return () => {
      document.removeEventListener('mousedown', handleClickOutside);
      document.removeEventListener('touchstart', handleClickOutside);
      document.removeEventListener('keydown', handleKeyDown);
    };
  }, [isBellOpen]);

  useEffect(() => {
    try {
      const rawUser = localStorage.getItem(getUserStorageKey());
      const parsedUser = rawUser ? JSON.parse(rawUser) : null;
      const role = normalizeUserRole(parsedUser?.role);
      if (!['super_admin', 'platform_finance', 'platform_support'].includes(role)) {
        return;
      }
    } catch {
      return;
    }

    apiClient
      .get('/platform/notifications/inbox')
      .then((res: any) => {
        const data = res?.data?.items ? res.data : res?.data?.data;
        if (data) {
          setUnreadCount(data.unread_count ?? 0);
          setRecentNotifs((data.items ?? []).slice(0, 5));
        }
      })
      .catch(() => {});
  }, [activePlatformTab]);

  const navGroups = [
    {
      title: 'Dashboard & Analitik',
      items: [
        { id: 'dashboard' as PlatformTabType, label: 'Dashboard Platform', icon: LayoutDashboard },
        { id: 'retention' as PlatformTabType, label: 'Retensi & Churn', icon: TrendingUp },
      ],
    },
    {
      title: 'Pelanggan & Tenant',
      items: [
        { id: 'tenants' as PlatformTabType, label: 'Organisasi & Tenant', icon: Building2 },
        { id: 'users' as PlatformTabType, label: 'Pengguna Toko', icon: Users },
        { id: 'entitlements' as PlatformTabType, label: 'Entitlement & Override', icon: KeyRound },
      ],
    },
    {
      title: 'Produk & Monetisasi',
      items: [
        { id: 'plans' as PlatformTabType, label: 'Paket Langganan', icon: Layers },
        { id: 'features' as PlatformTabType, label: 'Katalog Fitur', icon: Sliders },
        { id: 'core_features' as PlatformTabType, label: 'Fasilitas Dasar', icon: Sparkles },
        { id: 'plan_mapping' as PlatformTabType, label: 'Pemetaan Fitur Paket', icon: ShieldCheck },
        { id: 'functional_addons' as PlatformTabType, label: 'Add-on Fungsional', icon: PackagePlus },
        { id: 'capacity_addons' as PlatformTabType, label: 'Add-on Kapasitas', icon: Gauge },
      ],
    },
    {
      title: 'Langganan & Billing',
      items: [
        { id: 'subscriptions' as PlatformTabType, label: 'Langganan Tenant', icon: CreditCard },
        { id: 'billing' as PlatformTabType, label: 'Tagihan & Pembayaran', icon: Receipt },
        { id: 'finance' as PlatformTabType, label: 'Keuangan Platform', icon: Landmark },
      ],
    },
    {
      title: 'Customer Support',
      items: [
        { id: 'tickets' as PlatformTabType, label: 'Tiket Bantuan', icon: LifeBuoy },
        { id: 'notifications' as PlatformTabType, label: 'Notifikasi & Tindak Lanjut', icon: Bell },
        { id: 'announcements' as PlatformTabType, label: 'Pengumuman Sistem', icon: Megaphone },
        { id: 'notes' as PlatformTabType, label: 'Catatan', icon: StickyNote },
      ],
    },
    {
      title: 'Operasional & Keamanan',
      items: [
        { id: 'demo_env' as PlatformTabType, label: 'Demo Environment', icon: Sparkles },
        { id: 'team' as PlatformTabType, label: 'Tim Platform & RBAC', icon: UserCog },
        { id: 'health' as PlatformTabType, label: 'Kesehatan Sistem', icon: Server },
        { id: 'backups' as PlatformTabType, label: 'Backup & Keamanan', icon: DatabaseBackup },
        { id: 'audit' as PlatformTabType, label: 'Audit Trail Platform', icon: ShieldCheck },
      ],
    },
    {
      title: 'Website Management',
      items: [
        { id: 'landing_page' as PlatformTabType, label: 'Landing Page', icon: Globe },
        { id: 'store_templates' as PlatformTabType, label: 'Template Toko', icon: LayoutTemplate },
      ],
    },
  ];

  const currentUserMeta = (() => {
    void userVersion;
    try {
      const raw = localStorage.getItem(getUserStorageKey());
      const parsed = raw ? JSON.parse(raw) : null;
      const role = normalizeUserRole(parsed?.role, parsed?.email);
      const name = parsed?.name || (role === 'platform_finance' ? 'Platform Finance' : role === 'platform_support' ? 'Platform Support' : 'Super Administrator');
      const roleLabel = role === 'platform_finance' ? 'Finance' : role === 'platform_support' ? 'Support' : 'KTipen Host';
      const initials = name
        .split(/\s+/)
        .slice(0, 2)
        .map((w: string) => w.charAt(0).toUpperCase())
        .join('') || 'SA';
      return { role, name, roleLabel, initials };
    } catch {
      return { role: 'super_admin' as const, name: 'Super Administrator', roleLabel: 'KTipen Host', initials: 'SA' };
    }
  })();
  const currentPlatformRole = currentUserMeta.role;

  const visibleNavGroups = navGroups
    .map((g) => ({
      ...g,
      items: g.items.filter((item) => canAccessPlatformTab(currentPlatformRole, item.id)),
    }))
    .filter((g) => g.items.length > 0);

  const handleSelectTab = (tabId: PlatformTabType) => {
    if (tabId === 'tenants') {
      triggerTenantsReset();
    }
    setIsMobileNavOpen(false);
    setActivePlatformTab(tabId);
    setHashRoute('platform', tabId);
  };

  const handleSwitchToTenant = async () => {
    const eco = getEcosystemInfo();
    if (!eco.is_multi_host) {
      setAppContext('tenant');
      setHashRoute('tenant', 'dashboard');
      return;
    }

    if (isOpeningApp) return;
    setIsOpeningApp(true);
    try {
      const res: any = await apiClient.post('/auth/impersonate-ticket', {});
      const ticket = res.data?.ticket;
      if (ticket) {
        window.open(`${getAppUrl()}/#/?impersonate_ticket=${encodeURIComponent(ticket)}`, '_blank');
      } else {
        window.open(getAppUrl(), '_blank');
      }
    } catch {
      window.open(getAppUrl(), '_blank');
    } finally {
      setIsOpeningApp(false);
    }
  };

  return (
    <div className="h-screen flex flex-col bg-slate-100/80 font-sans antialiased text-slate-800 overflow-hidden">
      {/* Platform Floating Full-Width Header */}
      <div className="px-2 sm:px-3 pt-[max(0.5rem,env(safe-area-inset-top,0px))] shrink-0 z-40">
        <header className="bg-gradient-to-r from-[#115E59] via-[#0F766E] to-[#115E59] text-white rounded-2xl shadow-lg shadow-teal-950/15 border border-teal-400/20 select-none animate-fade-in transition-all duration-300">
          <div className="w-full px-2 sm:px-5">
            <div className="flex items-center justify-between gap-1.5 sm:gap-3 h-14 sm:h-16 min-w-0">
              {/* Logo & Brand Identity */}
              <div className="flex items-center gap-1.5 sm:gap-3 min-w-0 flex-1 group">
                <button
                  type="button"
                  onClick={() => setIsMobileNavOpen((v) => !v)}
                  aria-label="Menu Navigasi Platform"
                  className="lg:hidden w-11 h-11 min-w-[44px] min-h-[44px] flex items-center justify-center bg-white/10 hover:bg-white/20 text-white rounded-xl border border-white/15 cursor-pointer shrink-0 active:scale-95 transition-transform"
                >
                  {isMobileNavOpen ? <X className="w-5 h-5" /> : <Menu className="w-5 h-5" />}
                </button>
                <div className="hidden sm:flex w-9 h-9 rounded-xl bg-teal-300 text-[#115E59] items-center justify-center font-black text-lg shadow-md transition-transform duration-200 group-hover:scale-105 shrink-0">
                  S
                </div>
                <div className="flex items-center gap-2 min-w-0">
                  <span className="text-[15px] sm:text-lg font-black tracking-tight text-white truncate">
                    KTipen
                  </span>
                  <span className="hidden lg:inline-flex text-[10px] font-extrabold uppercase tracking-widest px-2.5 py-0.5 rounded-full bg-white/10 text-teal-100 border border-white/15 shrink-0">
                    Platform Console
                  </span>
                </div>
              </div>

              {/* Right Status Actions */}
              <div className="flex items-center gap-1 sm:gap-2.5 shrink-0">
                {/* Notification Bell Dropdown */}
                <div ref={bellRef} className="relative">
                  <button
                    type="button"
                    onClick={() => setIsBellOpen((v) => !v)}
                    title="Notifikasi Platform"
                    aria-label="Notifikasi Platform"
                    className="relative w-11 h-11 min-w-[44px] min-h-[44px] flex items-center justify-center bg-white/10 hover:bg-white/20 text-white rounded-xl border border-white/15 transition-all cursor-pointer active:scale-95"
                  >
                    <Bell className="w-4 h-4" />
                    {unreadCount > 0 && (
                      <span className="absolute top-1 right-1 min-w-[16px] h-4 px-1 rounded-full bg-rose-500 text-white text-[10px] font-black flex items-center justify-center leading-none">
                        {unreadCount > 99 ? '99+' : unreadCount}
                      </span>
                    )}
                  </button>

                  {isBellOpen && (
                    <div className="fixed inset-x-2.5 top-[calc(4.25rem+env(safe-area-inset-top,0px))] sm:inset-x-auto sm:top-auto sm:absolute sm:right-0 sm:mt-2 sm:w-80 bg-white text-slate-800 rounded-2xl shadow-2xl border border-slate-200 overflow-hidden z-50">
                      <div className="p-3 border-b border-slate-100 flex items-center justify-between bg-slate-50 gap-2">
                        <span className="text-xs font-black text-slate-800 truncate">Notifikasi Platform</span>
                        <span className="text-[10px] font-bold text-teal-700 shrink-0">{unreadCount} belum dibaca</span>
                      </div>
                      <div className="divide-y divide-slate-100 max-h-[55dvh] sm:max-h-64 overflow-y-auto">
                        {recentNotifs.length === 0 ? (
                          <p className="p-4 text-center text-xs text-slate-400">Tidak ada notifikasi baru.</p>
                        ) : (
                          recentNotifs.map((n) => (
                            <button
                              key={n.id}
                              type="button"
                              onClick={() => {
                                setIsBellOpen(false);
                                handleSelectTab('notifications');
                              }}
                              className={`w-full min-h-[44px] text-left p-3 hover:bg-slate-50 transition-colors cursor-pointer ${
                                !n.is_read ? 'bg-teal-50/40' : ''
                              }`}
                            >
                              <p className="text-xs font-bold text-slate-800 line-clamp-1">{n.title}</p>
                              <p className="text-[10px] text-slate-500 mt-0.5 truncate">{n.tenant_name}</p>
                            </button>
                          ))
                        )}
                      </div>
                      <button
                        type="button"
                        onClick={() => {
                          setIsBellOpen(false);
                          handleSelectTab('notifications');
                        }}
                        className="w-full min-h-[44px] py-2.5 bg-slate-50 hover:bg-teal-50 text-teal-800 text-xs font-bold border-t border-slate-100 cursor-pointer"
                      >
                        Lihat Semua &amp; Tindak Lanjuti →
                      </button>
                    </div>
                  )}
                </div>

                {/* Switch to Business Tenant App Button */}
                <button
                  type="button"
                  onClick={handleSwitchToTenant}
                  className="min-w-[44px] min-h-[44px] px-2.5 sm:px-3.5 bg-white/10 hover:bg-white/20 text-white rounded-xl text-xs font-bold transition-all duration-200 hover:-translate-y-0.5 active:scale-95 flex items-center justify-center gap-1.5 border border-white/15 cursor-pointer shrink-0"
                  title="Buka Antarmuka Toko Tenant (Business App)"
                  aria-label="Buka Aplikasi Toko"
                >
                  <Store className="w-4 h-4 text-teal-200 shrink-0" />
                  <span className="hidden md:inline">Buka Aplikasi Toko</span>
                </button>

                {/* Admin Avatar (Profil Saya) & Logout */}
                <div className="flex items-center gap-1 sm:gap-2 pl-1 sm:pl-2.5 border-l border-teal-500/30 shrink-0">
                  <button
                    type="button"
                    onClick={async () => {
                      setIsProfileOpen(true);
                      setProfileFeedback(null);
                      setCurrentPassword('');
                      setNewPassword('');
                      setNewPasswordConfirmation('');
                      setProfileLoading(true);
                      try {
                        const res: any = await apiClient.get('/auth/me');
                        const u = res?.data?.user ?? res?.data?.data?.user;
                        if (u) {
                          setProfileName(u.name || '');
                          setProfileEmail(u.email || '');
                          setProfilePhone(u.phone || '');
                          setProfileRole(u.role || currentUserMeta.role);
                          setProfileLastLogin(u.last_login_at || null);
                        }
                      } catch {
                        setProfileName(currentUserMeta.name);
                        setProfileRole(currentUserMeta.role);
                      } finally {
                        setProfileLoading(false);
                      }
                    }}
                    title="Lihat & Edit Profil Saya"
                    aria-label="Profil Akun Platform"
                    className="min-w-[44px] min-h-[44px] flex items-center justify-center gap-2 rounded-xl px-1 sm:px-1.5 hover:bg-white/10 transition-colors cursor-pointer text-left"
                  >
                    <div className="text-right hidden md:block">
                      <p className="text-xs font-bold text-white leading-none">{currentUserMeta.name}</p>
                      <p className="text-[10px] text-teal-200">{currentUserMeta.roleLabel}</p>
                    </div>
                    <div className="w-8 h-8 rounded-full bg-teal-300 text-[#115E59] flex items-center justify-center font-bold text-xs shadow-xs shrink-0">
                      {currentUserMeta.initials}
                    </div>
                  </button>
                  {onLogout && (
                    <button
                      type="button"
                      onClick={onLogout}
                      title="Keluar / Logout"
                      aria-label="Keluar"
                      className="w-11 h-11 min-w-[44px] min-h-[44px] flex items-center justify-center bg-white/10 hover:bg-rose-500/30 text-teal-100 hover:text-white rounded-xl border border-white/15 transition-all duration-200 hover:-translate-y-0.5 active:scale-95 cursor-pointer shrink-0"
                    >
                      <LogOut className="w-4 h-4" />
                    </button>
                  )}
                </div>
              </div>
            </div>
          </div>
        </header>
      </div>

      {/* Main Body (Floating Sidebar + Content) */}
      <div className="flex-1 flex w-full overflow-hidden min-h-0">
        {/* Platform Left Floating Sidebar (Desktop >= 1024px) */}
        <aside className="w-64 bg-gradient-to-b from-[#115E59] via-[#0F766E] to-[#115E59] text-white border border-teal-400/20 lg:my-2.5 lg:ml-3 lg:rounded-2xl shadow-lg shadow-teal-950/15 p-4 shrink-0 hidden lg:flex flex-col justify-between overflow-y-auto">
          <div className="space-y-6">
            {visibleNavGroups.map((group) => (
              <div key={group.title}>
                <p className="text-[11px] font-bold uppercase tracking-wider text-teal-200/80 px-3 mb-1.5">
                  {group.title}
                </p>
                <div className="space-y-0.5">
                  {group.items.map((item) => {
                    const Icon = item.icon;
                    const isActive = activePlatformTab === item.id;
                    return (
                      <button
                        key={item.id}
                        type="button"
                        onClick={() => handleSelectTab(item.id)}
                        className={`w-full flex items-center justify-between gap-2 text-left px-3 py-2 rounded-xl text-xs font-semibold transition-all ${
                          isActive
                            ? 'bg-white text-[#0F766E] font-bold shadow-sm'
                            : 'text-teal-50/90 hover:bg-white/10 hover:text-white'
                        }`}
                      >
                        <div className="flex items-center space-x-2.5 min-w-0">
                          <Icon
                            className={`w-4 h-4 shrink-0 ${
                              isActive ? 'text-[#0D9488]' : 'text-teal-200/80'
                            }`}
                          />
                          <span className="text-left leading-snug">{item.label}</span>
                        </div>
                        {isActive && <ChevronRight className="w-3.5 h-3.5 shrink-0 text-[#0D9488]" />}
                      </button>
                    );
                  })}
                </div>
              </div>
            ))}
          </div>

          {/* Sidebar Footer Info */}
          <div className="pt-4 border-t border-white/15 text-xs text-teal-100/75 text-center">
            KTipen Platform Console
          </div>
        </aside>

        {/* Mobile & Tablet Navigation Drawer (< 1024px) */}
        {isMobileNavOpen && (
          <div className="fixed inset-0 z-50 flex lg:hidden">
            <div
              className="fixed inset-0 bg-slate-900/50 backdrop-blur-xs"
              onClick={() => setIsMobileNavOpen(false)}
            />
            <aside className="relative z-10 w-72 max-w-[85vw] bg-gradient-to-b from-[#115E59] via-[#0F766E] to-[#115E59] text-white h-full shadow-2xl p-4 pt-[max(1rem,env(safe-area-inset-top,0px))] pb-[max(1rem,env(safe-area-inset-bottom,0px))] flex flex-col justify-between overflow-y-auto">
              <div className="space-y-5">
                <div className="flex items-center justify-between border-b border-white/15 pb-3">
                  <span className="text-sm font-black text-white">Menu Platform Console</span>
                  <button
                    type="button"
                    onClick={() => setIsMobileNavOpen(false)}
                    aria-label="Tutup Menu"
                    className="w-11 h-11 min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-teal-100 hover:bg-white/10 hover:text-white cursor-pointer"
                  >
                    <X className="w-5 h-5" />
                  </button>
                </div>
                {visibleNavGroups.map((group) => (
                  <div key={group.title}>
                    <p className="text-[11px] font-bold uppercase tracking-wider text-teal-200/80 px-3 mb-1.5">
                      {group.title}
                    </p>
                    <div className="space-y-0.5">
                      {group.items.map((item) => {
                        const Icon = item.icon;
                        const isActive = activePlatformTab === item.id;
                        return (
                          <button
                            key={item.id}
                            type="button"
                            onClick={() => handleSelectTab(item.id)}
                            className={`w-full min-h-[44px] flex items-center justify-between gap-2 text-left px-3 py-2.5 rounded-xl text-xs font-semibold transition-all ${
                              isActive
                                ? 'bg-white text-[#0F766E] font-bold shadow-sm'
                                : 'text-teal-50/90 hover:bg-white/10 hover:text-white'
                            }`}
                          >
                            <div className="flex items-center space-x-2.5 min-w-0">
                              <Icon className={`w-4 h-4 shrink-0 ${isActive ? 'text-[#0D9488]' : 'text-teal-200/80'}`} />
                              <span className="text-left leading-snug">{item.label}</span>
                            </div>
                            {isActive && <ChevronRight className="w-3.5 h-3.5 shrink-0 text-[#0D9488]" />}
                          </button>
                        );
                      })}
                    </div>
                  </div>
                ))}
              </div>
              <div className="pt-4 border-t border-white/15 text-xs text-teal-100/75 text-center">
                KTipen Platform Console
              </div>
            </aside>
          </div>
        )}

        {/* Content Area */}
        <main className="flex-1 min-w-0 overflow-y-auto p-3 sm:p-5 lg:p-6 pb-[max(1.25rem,env(safe-area-inset-bottom,0px))] lg:pb-6">
          {children}
        </main>
      </div>

      {/* Modal Profil Saya (Tim Platform) */}
      {isProfileOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-3 sm:p-4 pb-[max(0.75rem,env(safe-area-inset-bottom,0px))]">
          <div className="bg-white rounded-3xl shadow-2xl w-full max-w-md max-h-[90dvh] flex flex-col overflow-hidden border border-slate-200 animate-scale-in">
            <div className="bg-gradient-to-r from-[#115E59] to-[#0D9488] px-5 py-4 text-white flex items-center justify-between shrink-0">
              <div>
                <h3 className="text-base font-black">Profil Akun Platform</h3>
                <p className="text-xs text-teal-100 mt-0.5">
                  Peran: <span className="font-bold uppercase">{profileRole || currentUserMeta.role}</span>
                </p>
              </div>
              <button
                type="button"
                onClick={() => setIsProfileOpen(false)}
                aria-label="Tutup Profil"
                className="w-11 h-11 min-w-[44px] min-h-[44px] flex items-center justify-center rounded-full hover:bg-white/20 text-white cursor-pointer"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            {profileLoading ? (
              <div className="p-8 text-center text-xs text-slate-500">Memuat profil akun...</div>
            ) : (
              <form
                onSubmit={async (e) => {
                  e.preventDefault();
                  setProfileFeedback(null);
                  if (newPassword && newPassword !== newPasswordConfirmation) {
                    setProfileFeedback({ text: 'Konfirmasi kata sandi baru tidak cocok.', type: 'error' });
                    return;
                  }
                  setProfileSaving(true);
                  try {
                    const payload: Record<string, any> = {
                      name: profileName.trim(),
                      phone: profilePhone.trim() || null,
                    };
                    if (newPassword.trim()) {
                      payload.current_password = currentPassword;
                      payload.new_password = newPassword;
                      payload.new_password_confirmation = newPasswordConfirmation;
                    }
                    const res: any = await apiClient.put('/auth/me', payload);
                    const updatedUser = res?.data?.user ?? res?.data?.data?.user;
                    if (updatedUser) {
                      try {
                        const raw = localStorage.getItem(getUserStorageKey());
                        const prev = raw ? JSON.parse(raw) : {};
                        localStorage.setItem(getUserStorageKey(), JSON.stringify({ ...prev, ...updatedUser }));
                        setUserVersion((v) => v + 1);
                      } catch {
                        // ignore storage error
                      }
                    }
                    setCurrentPassword('');
                    setNewPassword('');
                    setNewPasswordConfirmation('');
                    setProfileFeedback({ text: 'Profil berhasil diperbarui.', type: 'success' });
                  } catch (err: any) {
                    const msg =
                      err?.response?.data?.message || err?.message || 'Gagal memperbarui profil akun.';
                    setProfileFeedback({ text: msg, type: 'error' });
                  } finally {
                    setProfileSaving(false);
                  }
                }}
                className="p-5 space-y-3.5 text-xs overflow-y-auto flex-1 min-h-0"
              >
                {profileFeedback && (
                  <div
                    className={`p-3 rounded-xl border font-semibold ${
                      profileFeedback.type === 'success'
                        ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
                        : 'bg-rose-50 border-rose-200 text-rose-700'
                    }`}
                  >
                    {profileFeedback.text}
                  </div>
                )}

                <div>
                  <label className="block font-bold text-slate-700 mb-1">Email Akun</label>
                  <input
                    type="email"
                    disabled
                    value={profileEmail}
                    className="w-full px-3.5 py-2 bg-slate-100 border border-slate-200 rounded-xl text-slate-500 font-mono"
                  />
                </div>

                <div>
                  <label className="block font-bold text-slate-700 mb-1">Nama Lengkap *</label>
                  <input
                    type="text"
                    required
                    value={profileName}
                    onChange={(e) => setProfileName(e.target.value)}
                    className="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-900 focus:outline-none focus:ring-2 focus:ring-[#0D9488]"
                  />
                </div>

                <div>
                  <label className="block font-bold text-slate-700 mb-1">Nomor HP / WhatsApp</label>
                  <input
                    type="text"
                    value={profilePhone}
                    onChange={(e) => setProfilePhone(e.target.value)}
                    placeholder="08xxxxxxxxxx"
                    className="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-slate-900 focus:outline-none focus:ring-2 focus:ring-[#0D9488]"
                  />
                </div>

                {profileLastLogin && (
                  <p className="text-[11px] text-slate-400">
                    Login terakhir: {new Date(profileLastLogin).toLocaleString('id-ID')}
                  </p>
                )}

                <div className="pt-2 border-t border-slate-100 space-y-2.5">
                  <p className="font-extrabold text-slate-700">Ubah Kata Sandi (Opsional)</p>
                  <input
                    type="password"
                    value={currentPassword}
                    onChange={(e) => setCurrentPassword(e.target.value)}
                    placeholder="Kata sandi saat ini"
                    className="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-slate-900"
                  />
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <input
                      type="password"
                      value={newPassword}
                      onChange={(e) => setNewPassword(e.target.value)}
                      placeholder="Sandi baru (min. 8)"
                      minLength={newPassword ? 8 : undefined}
                      className="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-slate-900"
                    />
                    <input
                      type="password"
                      value={newPasswordConfirmation}
                      onChange={(e) => setNewPasswordConfirmation(e.target.value)}
                      placeholder="Ulangi sandi baru"
                      className="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-slate-900"
                    />
                  </div>
                </div>

                <div className="flex justify-end gap-2 pt-2">
                  <button
                    type="button"
                    onClick={() => setIsProfileOpen(false)}
                    className="min-h-[44px] px-4 py-2 rounded-xl text-slate-600 hover:bg-slate-100 font-bold cursor-pointer"
                  >
                    Tutup
                  </button>
                  <button
                    type="submit"
                    disabled={profileSaving}
                    className="min-h-[44px] px-4 py-2 rounded-xl bg-[#0D9488] hover:bg-[#0F766E] text-white font-bold cursor-pointer disabled:opacity-50"
                  >
                    {profileSaving ? 'Menyimpan...' : 'Simpan Profil'}
                  </button>
                </div>
              </form>
            )}
          </div>
        </div>
      )}
    </div>
  );
};
