import React, { useState, useEffect } from 'react';
import { apiClient } from '../../services/api/apiClient';
import { usePosStore } from '../../stores/usePosStore';
import { usePlatformStore } from '../../stores/usePlatformStore';
import { getTokenStorageKey, getUserStorageKey } from '../../utils/ecosystem';
import { isPlatformRole, normalizeUserRole } from '../../utils/navigation';
import {
  User,
  Lock,
  Store,
  ShieldCheck,
  ArrowRight,
  Loader2,
  AlertCircle,
  AlertTriangle,
  Eye,
  EyeOff,
  X,
  Wifi,
  WifiOff,
  CheckCircle2,
  Layers,
  Zap,
} from 'lucide-react';

interface LoginModalProps {
  isOpen: boolean;
  fullPage?: boolean;
  consoleOnly?: boolean;
  onSuccess: (user: any) => void;
  onClose?: () => void;
  onOpenForgotPassword?: () => void;
  onOpenOnboarding?: () => void;
}

const REMEMBERED_EMAIL_KEY = 'ktipen_remembered_email';
const DEVICE_ID_KEY = 'ktipen_device_id';

function resolveLandingPageUrl(): string {
  if (typeof window === 'undefined') return '/';
  const injected = (window as any).__KTIPEN_LANDING_URLS__?.landing;
  if (injected) return injected;
  const { protocol, hostname, port } = window.location;
  if (/^(app|console)\./i.test(hostname)) {
    const rootHost = hostname.replace(/^(app|console)\./i, '');
    return `${protocol}//${rootHost}${port ? `:${port}` : ''}/`;
  }
  return '/';
}

function getOrCreateDeviceId(): string {
  try {
    let deviceId = localStorage.getItem(DEVICE_ID_KEY);
    if (!deviceId) {
      const randomPart =
        typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function'
          ? crypto.randomUUID().slice(0, 12)
          : Math.random().toString(36).slice(2, 14);
      deviceId = `pos_web_${randomPart}`;
      localStorage.setItem(DEVICE_ID_KEY, deviceId);
    }
    return deviceId;
  } catch {
    return 'pos_web_default';
  }
}

export const LoginModal: React.FC<LoginModalProps> = ({
  isOpen,
  fullPage = false,
  consoleOnly = false,
  onSuccess,
  onClose,
  onOpenForgotPassword,
  onOpenOnboarding,
}) => {
  const { setAppContext } = usePlatformStore();
  const isDev = import.meta.env.DEV;

  const [email, setEmail] = useState(() => {
    try {
      return localStorage.getItem(REMEMBERED_EMAIL_KEY) || '';
    } catch {
      return '';
    }
  });
  const [rememberEmail, setRememberEmail] = useState(() => {
    try {
      return Boolean(localStorage.getItem(REMEMBERED_EMAIL_KEY));
    } catch {
      return false;
    }
  });
  const [password, setPassword] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  const [capsLockOn, setCapsLockOn] = useState(false);
  const [isOnline, setIsOnline] = useState(() =>
    typeof navigator !== 'undefined' ? navigator.onLine : true
  );
  const [isLoading, setIsLoading] = useState(false);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);

  useEffect(() => {
    const handleOnline = () => setIsOnline(true);
    const handleOffline = () => setIsOnline(false);

    window.addEventListener('online', handleOnline);
    window.addEventListener('offline', handleOffline);
    return () => {
      window.removeEventListener('online', handleOnline);
      window.removeEventListener('offline', handleOffline);
    };
  }, []);

  if (!isOpen) return null;

  const handlePasswordKeyState = (e: React.KeyboardEvent<HTMLInputElement>) => {
    if (typeof e.getModifierState === 'function') {
      setCapsLockOn(e.getModifierState('CapsLock'));
    }
  };

  const handleLogin = async (
    loginEmail?: string,
    loginPassword?: string,
    forceContext?: 'platform' | 'tenant'
  ) => {
    const targetEmail = (loginEmail || email).trim();
    const targetPassword = loginPassword || password;

    if (!targetEmail || !targetPassword) {
      setErrorMessage('Silakan isi email dan kata sandi Anda.');
      return;
    }

    if (!isOnline) {
      setErrorMessage(
        'Perangkat sedang offline. Sambungkan ke internet untuk verifikasi akun ke server.'
      );
      return;
    }

    setIsLoading(true);
    setErrorMessage(null);

    try {
      const deviceIdentifier = getOrCreateDeviceId();
      const loginEndpoint = consoleOnly ? '/platform/auth/login' : '/auth/login';
      const response: any = await apiClient.post(loginEndpoint, {
        email: targetEmail,
        password: targetPassword,
        device_name: deviceIdentifier,
      });

      const payloadData = response?.data ?? response;
      const { token, user, role, roles, tenant, active_tenant, branch, active_branch } = payloadData;
      const resolvedTenant = active_tenant ?? tenant;
      const resolvedBranch = active_branch ?? branch;
      const resolvedRole =
        role || resolvedTenant?.role || user?.role || (Array.isArray(roles) ? roles[0] : undefined) || 'cashier';
      const userPayload = {
        ...user,
        role: resolvedRole,
        roles: Array.isArray(roles) ? roles : [resolvedRole],
        store: resolvedTenant?.name || user?.store,
        tenant: resolvedTenant,
        branch: resolvedBranch,
      };

      const normalizedRole = normalizeUserRole(resolvedRole, user?.email);
      if (consoleOnly && !isPlatformRole(normalizedRole)) {
        setErrorMessage(
          'Halaman ini khusus untuk Tim Platform Console. Silakan masuk melalui Aplikasi Toko.'
        );
        return;
      }

      // Simpan atau hapus email yang diingat (hanya untuk input manual)
      if (!loginEmail) {
        try {
          if (rememberEmail) {
            localStorage.setItem(REMEMBERED_EMAIL_KEY, targetEmail);
          } else {
            localStorage.removeItem(REMEMBERED_EMAIL_KEY);
          }
        } catch {
          // ignore storage quota errors
        }
      }

      localStorage.setItem(getTokenStorageKey(), token);
      localStorage.setItem(getUserStorageKey(), JSON.stringify(userPayload));
      if (!consoleOnly) {
        localStorage.removeItem('salampos_cached_customers');
        localStorage.removeItem('salampos_store_settings');
        localStorage.removeItem('salampos_crm_settings');
        usePosStore.getState().clearCart();
        usePosStore.getState().setCachedCustomers([]);
        if (branch?.id) {
          usePosStore.getState().setActiveBranch(branch.id, branch.name);
        } else {
          usePosStore.getState().setActiveBranch(0, 'Cabang Utama');
        }
      }

      if (consoleOnly) {
        setAppContext('platform');
      } else if (forceContext) {
        setAppContext(forceContext);
      } else if (isPlatformRole(normalizedRole)) {
        setAppContext('platform');
      } else {
        setAppContext('tenant');
      }

      onSuccess(userPayload);
    } catch (err: any) {
      const msg = err?.message || 'Login gagal. Periksa kembali email dan kata sandi Anda.';
      if (msg.toLowerCase().includes('too many') || msg.includes('429')) {
        setErrorMessage(
          'Terlalu banyak percobaan masuk. Silakan tunggu sekitar 1 menit sebelum mencoba lagi.'
        );
      } else {
        setErrorMessage(msg);
      }
    } finally {
      setIsLoading(false);
    }
  };

  const formCard = (
    <div
      className={
        fullPage
          ? 'w-full max-w-md mx-auto'
          : 'bg-white rounded-3xl shadow-2xl w-full max-w-md overflow-hidden border border-slate-200 flex flex-col relative'
      }
    >
      {!fullPage && onClose && (
        <button
          type="button"
          onClick={onClose}
          aria-label="Tutup dialog login"
          className="absolute right-4 top-4 z-10 p-2 text-white/80 hover:text-white bg-black/20 hover:bg-black/40 rounded-full transition-colors"
        >
          <X className="w-5 h-5" />
        </button>
      )}

      {/* Header (Modal Mode atau Mobile/Tablet di Full-Page Mode) */}
      <div
        className={
          fullPage
            ? 'lg:hidden mb-6 text-center'
            : 'bg-gradient-to-br from-[#0D9488] to-[#115E59] p-6 text-white text-center relative'
        }
      >
        <a
          href={resolveLandingPageUrl()}
          title="Kembali ke Landing Page KTipen"
          className="inline-block group focus:outline-none"
        >
          <div
            className={
              fullPage
                ? 'w-14 h-14 bg-[#0D9488] rounded-2xl flex items-center justify-center mx-auto mb-3 shadow-lg shadow-teal-900/15 group-hover:bg-[#0F766E] transition-colors'
                : 'w-14 h-14 bg-white/20 backdrop-blur-md rounded-2xl flex items-center justify-center mx-auto mb-3 shadow-inner group-hover:bg-white/30 transition-colors'
            }
          >
            <Store className="w-7 h-7 text-white" />
          </div>
          <h2
            id="login-modal-title"
            className={
              fullPage
                ? 'text-2xl font-extrabold tracking-tight text-slate-900 group-hover:text-[#0D9488] transition-colors'
                : 'text-xl font-black tracking-tight text-white'
            }
          >
            KTipen
          </h2>
        </a>
        <p
          className={
            fullPage ? 'text-xs text-slate-500 mt-1 font-medium' : 'text-xs text-teal-100 mt-0.5 font-medium'
          }
        >
          Sistem Kasir &amp; Manajemen Usaha Modern
        </p>
      </div>

      {/* Form Container */}
      <div
        className={
          fullPage
            ? 'bg-white rounded-3xl shadow-xl shadow-slate-200/70 border border-slate-200 p-6 sm:p-8 space-y-5'
            : 'p-6 space-y-4'
        }
      >
        {fullPage && (
          <div className="flex items-start justify-between gap-3">
            <div>
              <h1 className="text-xl font-extrabold text-slate-900 tracking-tight">
                {consoleOnly ? 'Masuk Platform Console' : 'Masuk ke Akun Anda'}
              </h1>
              <p className="text-xs text-slate-500 mt-1">
                {consoleOnly
                  ? 'Portal khusus Super Administrator pengelola SaaS KTipen.'
                  : 'Masukkan kredensial kasir, admin toko, atau pemilik usaha.'}
              </p>
            </div>
            <span
              className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold shrink-0 border ${
                isOnline
                  ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                  : 'bg-amber-50 text-amber-700 border-amber-200'
              }`}
              title={isOnline ? 'Terhubung ke server' : 'Koneksi internet terputus'}
            >
              {isOnline ? <Wifi className="w-3 h-3" /> : <WifiOff className="w-3 h-3" />}
              <span>{isOnline ? 'Online' : 'Offline'}</span>
            </span>
          </div>
        )}

        {errorMessage && (
          <div
            role="alert"
            className="p-3.5 bg-rose-50 border border-rose-200 rounded-xl flex items-start space-x-2.5 text-xs text-rose-700"
          >
            <AlertCircle className="w-4 h-4 text-rose-500 shrink-0 mt-0.5" />
            <span className="leading-relaxed">{errorMessage}</span>
          </div>
        )}

        {/* Quick Demo Access Buttons (Hanya di Development Environment & bukan mode Console) */}
        {isDev && !consoleOnly && (
          <div>
            <label className="text-[11px] font-bold text-slate-500 uppercase tracking-wider block mb-2">
              Akses Cepat Pengujian Demo:
            </label>
            <div className="grid grid-cols-3 gap-2">
              <button
                type="button"
                onClick={() => handleLogin('kasir@ktipen.id', 'password123', 'tenant')}
                disabled={isLoading}
                className="p-2.5 min-h-[48px] border border-teal-200 hover:border-teal-500 bg-teal-50/60 hover:bg-teal-100/60 rounded-xl text-left transition-all disabled:opacity-50"
              >
                <div className="flex items-center space-x-1 text-teal-900 font-bold text-xs">
                  <User className="w-3.5 h-3.5 text-teal-600 shrink-0" />
                  <span>Kasir</span>
                </div>
                <p className="text-[10px] text-slate-500 mt-0.5 truncate">Budi Santoso</p>
              </button>

              <button
                type="button"
                onClick={() => handleLogin('admin@ktipen.id', 'password123', 'tenant')}
                disabled={isLoading}
                className="p-2.5 min-h-[48px] border border-emerald-200 hover:border-emerald-500 bg-emerald-50/60 hover:bg-emerald-100/60 rounded-xl text-left transition-all disabled:opacity-50"
              >
                <div className="flex items-center space-x-1 text-emerald-900 font-bold text-xs">
                  <ShieldCheck className="w-3.5 h-3.5 text-emerald-600 shrink-0" />
                  <span>Admin Toko</span>
                </div>
                <p className="text-[10px] text-slate-500 mt-0.5 truncate">Siti Aminah</p>
              </button>

              <button
                type="button"
                onClick={() => handleLogin('owner@ktipen.id', 'password123', 'tenant')}
                disabled={isLoading}
                className="p-2.5 min-h-[48px] border border-indigo-200 hover:border-indigo-500 bg-indigo-50/60 hover:bg-indigo-100/60 rounded-xl text-left transition-all disabled:opacity-50"
              >
                <div className="flex items-center space-x-1 text-indigo-900 font-bold text-xs">
                  <Store className="w-3.5 h-3.5 text-indigo-600 shrink-0" />
                  <span>Owner</span>
                </div>
                <p className="text-[10px] text-slate-500 mt-0.5 truncate">Ahmad Fauzi</p>
              </button>
            </div>

            <div className="relative flex pt-4 pb-1 items-center">
              <div className="flex-grow border-t border-slate-200" />
              <span className="flex-shrink mx-3 text-slate-400 text-[11px] font-semibold">
                atau masuk dengan akun Anda
              </span>
              <div className="flex-grow border-t border-slate-200" />
            </div>
          </div>
        )}

        {/* Credentials Form */}
        <form
          onSubmit={(e) => {
            e.preventDefault();
            handleLogin();
          }}
          className="space-y-4"
        >
          <div>
            <label htmlFor="login-email" className="block text-xs font-bold text-slate-700 mb-1.5">
              Email Pengguna
            </label>
            <div className="relative">
              <div className="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                <User className="w-4 h-4" />
              </div>
              <input
                id="login-email"
                name="email"
                type="email"
                value={email}
                onChange={(e) => setEmail(e.target.value)}
                required
                autoComplete="email"
                placeholder="nama@ktipen.id"
                className="w-full min-h-[48px] pl-10 pr-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm text-slate-900 placeholder:text-slate-400 focus:ring-2 focus:ring-[#0D9488] focus:border-[#0D9488] focus:bg-white outline-none transition-colors"
              />
            </div>
          </div>

          <div>
            <div className="flex justify-between items-center mb-1.5">
              <label htmlFor="login-password" className="text-xs font-bold text-slate-700">
                Kata Sandi
              </label>
              {isDev && onOpenForgotPassword && (
                <button
                  type="button"
                  onClick={onOpenForgotPassword}
                  className="text-xs font-bold text-[#0D9488] hover:text-[#0F766E] py-1"
                >
                  Lupa Kata Sandi?
                </button>
              )}
            </div>
            <div className="relative">
              <div className="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                <Lock className="w-4 h-4" />
              </div>
              <input
                id="login-password"
                name="password"
                type={showPassword ? 'text' : 'password'}
                value={password}
                onChange={(e) => setPassword(e.target.value)}
                onKeyDown={handlePasswordKeyState}
                onKeyUp={handlePasswordKeyState}
                required
                autoComplete="current-password"
                placeholder="••••••••"
                className="w-full min-h-[48px] pl-10 pr-12 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm text-slate-900 placeholder:text-slate-400 focus:ring-2 focus:ring-[#0D9488] focus:border-[#0D9488] focus:bg-white outline-none transition-colors"
              />
              <button
                type="button"
                onClick={() => setShowPassword(!showPassword)}
                aria-label={showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'}
                className="absolute right-1 top-1 bottom-1 w-10 flex items-center justify-center text-slate-400 hover:text-slate-600 rounded-lg"
              >
                {showPassword ? <EyeOff className="w-4 h-4" /> : <Eye className="w-4 h-4" />}
              </button>
            </div>
            {capsLockOn && (
              <div className="mt-1.5 flex items-center gap-1.5 text-[11px] font-medium text-amber-700">
                <AlertTriangle className="w-3.5 h-3.5 shrink-0 text-amber-500" />
                <span>Caps Lock sedang aktif.</span>
              </div>
            )}
          </div>

          <div className="flex items-center justify-between">
            <label className="inline-flex items-center gap-2 cursor-pointer select-none py-1">
              <input
                type="checkbox"
                checked={rememberEmail}
                onChange={(e) => setRememberEmail(e.target.checked)}
                className="w-4 h-4 rounded border-slate-300 text-[#0D9488] focus:ring-[#0D9488]"
              />
              <span className="text-xs font-medium text-slate-600">
                Ingat email di perangkat ini
              </span>
            </label>
          </div>

          <button
            type="submit"
            disabled={isLoading || !isOnline}
            className="w-full min-h-[48px] py-3 px-4 bg-[#0D9488] hover:bg-[#0F766E] active:bg-[#115E59] active:scale-[0.99] text-white font-bold text-sm rounded-xl shadow-md shadow-teal-900/15 flex items-center justify-center space-x-2 transition-all disabled:opacity-50 disabled:cursor-not-allowed"
          >
            {isLoading ? (
              <>
                <Loader2 className="w-4 h-4 animate-spin" />
                <span>Memverifikasi Akses...</span>
              </>
            ) : (
              <>
                <span>Masuk ke Sistem</span>
                <ArrowRight className="w-4 h-4" />
              </>
            )}
          </button>
        </form>

        {/* Onboarding / Bantuan Akses */}
        {onOpenOnboarding ? (
          <div className="pt-3 border-t border-slate-100 text-center space-y-1.5">
            <p className="text-xs text-slate-600">
              Belum memiliki toko?{' '}
              <button
                type="button"
                onClick={onOpenOnboarding}
                className="font-bold text-[#0D9488] hover:text-[#0F766E] underline decoration-teal-300 py-1 cursor-pointer"
              >
                Daftar Toko &amp; Uji Coba Gratis 14 Hari
              </button>
            </p>
            <p className="text-[11px] text-slate-400">
              Kasir atau admin yang lupa kata sandi? Hubungi Owner Toko Anda.
            </p>
          </div>
        ) : (
          <div className="pt-3 border-t border-slate-100 text-center">
            <p className="text-[11px] text-slate-500">
              Kendala akses atau lupa kata sandi? Hubungi Owner atau Admin Toko Anda.
            </p>
          </div>
        )}
      </div>

      {!fullPage && (
        <div className="px-6 py-2.5 bg-slate-50 border-t border-slate-100 text-center text-xs text-slate-500">
          KTipen • Sistem Kasir &amp; Manajemen Usaha Modern
        </div>
      )}
    </div>
  );

  if (!fullPage) {
    return (
      <div
        role="dialog"
        aria-modal="true"
        aria-labelledby="login-modal-title"
        className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/75 backdrop-blur-sm p-4 animate-fade-in"
      >
        {formCard}
      </div>
    );
  }

  return (
    <div
      role="main"
      aria-labelledby="login-modal-title"
      className="min-h-screen w-full grid grid-cols-1 lg:grid-cols-12 bg-[#F8FAFC] font-sans antialiased"
    >
      {/* Left Brand Panel (Desktop) */}
      <aside className="hidden lg:flex lg:col-span-5 xl:col-span-5 bg-gradient-to-br from-[#115E59] via-[#0F766E] to-[#0D9488] text-white p-10 xl:p-14 flex-col justify-between relative overflow-hidden">
        {/* Decorative subtle shapes */}
        <div className="absolute -top-24 -right-24 w-72 h-72 rounded-full bg-white/5 blur-2xl pointer-events-none" />
        <div className="absolute -bottom-32 -left-24 w-80 h-80 rounded-full bg-teal-300/10 blur-3xl pointer-events-none" />

        <div className="relative z-10">
          <a
            href={resolveLandingPageUrl()}
            title="Kembali ke Landing Page KTipen"
            className="inline-flex items-center gap-3 group focus:outline-none"
          >
            <div className="w-12 h-12 rounded-2xl bg-white/15 backdrop-blur-md flex items-center justify-center shadow-inner border border-white/15 group-hover:bg-white/25 transition-colors">
              <Store className="w-6 h-6 text-white" />
            </div>
            <div>
              <span className="text-2xl font-extrabold tracking-tight block leading-none group-hover:text-teal-100 transition-colors">
                KTipen
              </span>
              <span className="text-xs font-medium text-teal-100/90">
                Retail &amp; F&amp;B Cloud Platform
              </span>
            </div>
          </a>

          <div className="mt-14 space-y-4">
            <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white/10 border border-white/15 text-[11px] font-semibold text-teal-50">
              <Zap className="w-3.5 h-3.5 text-teal-200" />
              <span>KTipen • Multi-Tenant SaaS</span>
            </span>
            <h2 className="text-3xl xl:text-4xl font-extrabold tracking-tight leading-tight">
              Kasir cepat, stok presisi, pembukuan otomatis.
            </h2>
            <p className="text-sm text-teal-100/90 leading-relaxed max-w-md">
              Kelola transaksi kasir harian, multi-gudang FIFO, hingga laporan keuangan standar
              SAK EMKM dalam satu platform terpadu.
            </p>
          </div>

          <ul className="mt-10 space-y-4">
            <li className="flex items-start gap-3">
              <CheckCircle2 className="w-5 h-5 text-teal-200 shrink-0 mt-0.5" />
              <div>
                <p className="text-sm font-bold">Ketahanan Offline PWA</p>
                <p className="text-xs text-teal-100/80">
                  Transaksi tetap berjalan lancar saat koneksi terputus dan tersinkron otomatis.
                </p>
              </div>
            </li>
            <li className="flex items-start gap-3">
              <Layers className="w-5 h-5 text-teal-200 shrink-0 mt-0.5" />
              <div>
                <p className="text-sm font-bold">Kontrol Cabang &amp; Shift Kasir</p>
                <p className="text-xs text-teal-100/80">
                  Rekonsiliasi kas awal, mutasi laci, dan hak akses berbasis peran per cabang.
                </p>
              </div>
            </li>
          </ul>
        </div>

        <div className="relative z-10 pt-8 border-t border-white/15 flex items-center justify-between text-xs text-teal-100/80">
          <span>&copy; {new Date().getFullYear()} KTipen</span>
          <span className="font-medium">Cloud POS Platform</span>
        </div>
      </aside>

      {/* Right Login Panel */}
      <section className="lg:col-span-7 xl:col-span-7 flex flex-col justify-center items-center p-4 sm:p-8 lg:p-12">
        {formCard}
        <p className="mt-6 text-[11px] text-slate-400 text-center">
          KTipen • Sistem Kasir &amp; Manajemen Usaha Modern
        </p>
      </section>
    </div>
  );
};
