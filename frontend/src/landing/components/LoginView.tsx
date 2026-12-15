import React, { useEffect, useState } from 'react';
import {
  AlertCircle,
  AlertTriangle,
  ArrowLeft,
  CheckCircle2,
  ExternalLink,
  Eye,
  EyeOff,
  Lock,
  Mail,
  Wifi,
  WifiOff,
} from 'lucide-react';
import { Locale, PLAN_SCHEMAS, TRANSLATIONS } from '../content/translations';
import { getLandingUrls } from '../utils/ecosystemLinks';

interface LoginViewProps {
  locale: Locale;
  selectedPlanCode: string | null;
  onBackHome: () => void;
  onToggleLocale: (next: Locale) => void;
}

const REMEMBERED_EMAIL_KEY = 'salampos_remembered_email';

export const LoginView: React.FC<LoginViewProps> = ({
  locale,
  selectedPlanCode,
  onBackHome,
  onToggleLocale,
}) => {
  const t = TRANSLATIONS[locale].login;
  const landingUrls = getLandingUrls();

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
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);
  const [validatedUserEmail, setValidatedUserEmail] = useState<string | null>(null);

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

  const selectedPlan = selectedPlanCode
    ? PLAN_SCHEMAS.find((p) => p.code === selectedPlanCode.toLowerCase()) ?? {
        code: selectedPlanCode as any,
        name: { id: selectedPlanCode.toUpperCase(), en: selectedPlanCode.toUpperCase() },
      }
    : null;

  const handleCapsLockCheck = (e: React.KeyboardEvent<HTMLInputElement>) => {
    if (typeof e.getModifierState === 'function') {
      setCapsLockOn(e.getModifierState('CapsLock'));
    }
  };

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    setErrorMsg(null);

    const trimmedEmail = email.trim();
    const emailValid = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(trimmedEmail);
    if (!emailValid || password.trim().length < 6) {
      setErrorMsg(t.validationError);
      return;
    }

    try {
      if (rememberEmail) {
        localStorage.setItem(REMEMBERED_EMAIL_KEY, trimmedEmail);
      } else {
        localStorage.removeItem(REMEMBERED_EMAIL_KEY);
      }
    } catch {
      // Ignore storage failures
    }

    setIsSubmitting(true);
    setTimeout(() => {
      setIsSubmitting(false);
      setValidatedUserEmail(trimmedEmail);
    }, 350);
  };

  return (
    <main className="min-h-[calc(100vh-140px)] bg-[#F8FAFC] py-10 sm:py-16">
      <div className="mx-auto max-w-4xl px-4 sm:px-6">
        <div className="mb-6 flex items-center justify-between gap-4">
          <button
            type="button"
            onClick={onBackHome}
            className="inline-flex min-h-[40px] items-center gap-2 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 transition-colors hover:border-[#0D9488] hover:text-[#0D9488] cursor-pointer whitespace-nowrap"
          >
            <ArrowLeft className="h-4 w-4" />
            <span>{t.backToLanding}</span>
          </button>

          <div className="inline-flex rounded-lg border border-slate-200 bg-white p-1">
            {(['id', 'en'] as const).map((lang) => (
              <button
                key={lang}
                type="button"
                onClick={() => onToggleLocale(lang)}
                className={`rounded-md px-2.5 py-1 text-xs font-bold uppercase transition-colors cursor-pointer ${
                  locale === lang
                    ? 'bg-[#0D9488] text-white'
                    : 'text-slate-600 hover:text-slate-900'
                }`}
              >
                {lang}
              </button>
            ))}
          </div>
        </div>

        <div className="grid grid-cols-1 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm lg:grid-cols-12">
          {/* Left Context Column */}
          <div className="flex flex-col justify-between bg-[#115E59] p-7 text-white sm:p-8 lg:col-span-5">
            <div>
              <p className="text-xs font-bold uppercase tracking-wider text-[#5EEAD4]">
                {t.eyebrow}
              </p>
              <h1 className="mt-2 text-2xl font-extrabold tracking-tight text-balance">
                {t.title}
              </h1>
              <p className="mt-3 text-sm leading-relaxed text-[#CCFBF1]/90">{t.subtitle}</p>

              {selectedPlan && (
                <div className="mt-6 rounded-xl border border-[#0D9488] bg-[#042F2E]/60 p-4 text-xs">
                  <p className="text-[#5EEAD4]">{t.selectedPlanNotice}</p>
                  <p className="mt-1 text-sm font-bold text-white">{selectedPlan.name[locale]}</p>
                </div>
              )}
            </div>

            <div className="mt-8 border-t border-white/15 pt-5">
              <div className="flex items-center gap-2 text-xs text-[#CCFBF1]">
                {isOnline ? (
                  <Wifi className="h-4 w-4 shrink-0 text-[#5EEAD4]" />
                ) : (
                  <WifiOff className="h-4 w-4 shrink-0 text-amber-300" />
                )}
                <span>{isOnline ? t.networkOnline : t.networkOffline}</span>
              </div>

              <div className="mt-4 space-y-2 text-xs">
                <p className="font-semibold text-[#CCFBF1]">{t.directEcosystemTitle}</p>
                <a
                  href={landingUrls.app}
                  className="flex items-center justify-between rounded-lg border border-white/15 bg-white/5 px-3 py-2 text-white transition-colors hover:bg-white/10"
                >
                  <span className="truncate">{t.directAppLink}</span>
                  <ExternalLink className="h-3.5 w-3.5 shrink-0 text-[#5EEAD4]" />
                </a>
                <a
                  href={landingUrls.console}
                  className="flex items-center justify-between rounded-lg border border-white/15 bg-white/5 px-3 py-2 text-white transition-colors hover:bg-white/10"
                >
                  <span className="truncate">{t.directConsoleLink}</span>
                  <ExternalLink className="h-3.5 w-3.5 shrink-0 text-[#5EEAD4]" />
                </a>
              </div>
            </div>
          </div>

          {/* Right Form Column */}
          <div className="p-7 sm:p-8 lg:col-span-7">
            {validatedUserEmail ? (
              <div className="flex h-full flex-col justify-center">
                <div className="rounded-xl border border-[#99F6E4] bg-[#F0FDFA] p-6">
                  <div className="flex items-center gap-2.5 text-[#115E59]">
                    <CheckCircle2 className="h-5 w-5 shrink-0 text-[#0D9488]" />
                    <h2 className="text-base font-extrabold">{t.demoSuccessTitle}</h2>
                  </div>
                  <p className="mt-2 text-xs font-mono font-semibold text-[#0F766E]">
                    {validatedUserEmail}
                  </p>
                  <p className="mt-3 text-sm leading-relaxed text-slate-700">
                    {t.demoSuccessBody}
                  </p>

                  <div className="mt-6 flex flex-wrap gap-3">
                    <a
                      href={landingUrls.app}
                      className="inline-flex min-h-[44px] items-center justify-center gap-2 rounded-xl bg-[#0D9488] px-5 py-2.5 text-sm font-bold text-white transition-colors hover:bg-[#0F766E]"
                    >
                      <span>{t.openProdAppBtn}</span>
                      <ExternalLink className="h-4 w-4" />
                    </a>
                    <button
                      type="button"
                      onClick={() => {
                        setValidatedUserEmail(null);
                        setPassword('');
                      }}
                      className="inline-flex min-h-[44px] items-center justify-center rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                    >
                      {t.resetFormBtn}
                    </button>
                  </div>
                </div>
              </div>
            ) : (
              <form onSubmit={handleSubmit} className="space-y-5" noValidate>
                {errorMsg && (
                  <div
                    role="alert"
                    className="flex items-start gap-2.5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs font-medium text-red-800"
                  >
                    <AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-red-600" />
                    <span>{errorMsg}</span>
                  </div>
                )}

                <div>
                  <label htmlFor="salampos-email" className="mb-1.5 block text-xs font-bold text-slate-700">
                    {t.emailLabel}
                  </label>
                  <div className="relative">
                    <Mail className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                    <input
                      id="salampos-email"
                      type="email"
                      autoComplete="email"
                      value={email}
                      onChange={(e) => setEmail(e.target.value)}
                      placeholder={t.emailPlaceholder}
                      className="w-full rounded-xl border border-slate-300 bg-white py-3 pl-10 pr-3.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-[#0D9488] focus:outline-none focus:ring-2 focus:ring-[#0D9488]/20"
                      required
                    />
                  </div>
                </div>

                <div>
                  <label htmlFor="salampos-password" className="mb-1.5 block text-xs font-bold text-slate-700">
                    {t.passwordLabel}
                  </label>
                  <div className="relative">
                    <Lock className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                    <input
                      id="salampos-password"
                      type={showPassword ? 'text' : 'password'}
                      autoComplete="current-password"
                      value={password}
                      onChange={(e) => setPassword(e.target.value)}
                      onKeyUp={handleCapsLockCheck}
                      onKeyDown={handleCapsLockCheck}
                      placeholder={t.passwordPlaceholder}
                      className="w-full rounded-xl border border-slate-300 bg-white py-3 pl-10 pr-11 text-sm text-slate-900 placeholder:text-slate-400 focus:border-[#0D9488] focus:outline-none focus:ring-2 focus:ring-[#0D9488]/20"
                      required
                    />
                    <button
                      type="button"
                      aria-label={showPassword ? 'Hide password' : 'Show password'}
                      onClick={() => setShowPassword((v) => !v)}
                      className="absolute right-2.5 top-1/2 inline-flex h-8 w-8 -translate-y-1/2 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700 cursor-pointer"
                    >
                      {showPassword ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
                    </button>
                  </div>

                  {capsLockOn && (
                    <p className="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-amber-700">
                      <AlertTriangle className="h-3.5 w-3.5 shrink-0" />
                      <span>{t.capsLockWarning}</span>
                    </p>
                  )}
                </div>

                <label className="flex items-center gap-2.5 text-xs font-medium text-slate-700 cursor-pointer select-none">
                  <input
                    type="checkbox"
                    checked={rememberEmail}
                    onChange={(e) => setRememberEmail(e.target.checked)}
                    className="h-4 w-4 rounded border-slate-300 text-[#0D9488] focus:ring-[#0D9488]"
                  />
                  <span>{t.rememberMe}</span>
                </label>

                <button
                  type="submit"
                  disabled={isSubmitting}
                  className="inline-flex min-h-[48px] w-full items-center justify-center rounded-xl bg-[#0D9488] px-5 py-3 text-sm font-bold text-white transition-colors hover:bg-[#0F766E] disabled:opacity-60 cursor-pointer"
                >
                  {isSubmitting ? t.submittingBtn : t.submitBtn}
                </button>
              </form>
            )}
          </div>
        </div>
      </div>
    </main>
  );
};
