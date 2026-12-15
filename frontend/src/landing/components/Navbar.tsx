import React, { useState } from 'react';
import { Menu, X } from 'lucide-react';
import { Locale, TRANSLATIONS } from '../content/translations';

interface NavbarProps {
  locale: Locale;
  onOpenLogin: () => void;
  isLoginView?: boolean;
  onBackHome?: () => void;
  content?: Partial<Record<keyof typeof TRANSLATIONS['id']['nav'], string>>;
}

export const Navbar: React.FC<NavbarProps> = ({
  locale,
  onOpenLogin,
  isLoginView = false,
  onBackHome,
  content,
}) => {
  const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
  const t = { ...TRANSLATIONS[locale].nav, ...(content || {}) };

  const navItems = [
    { href: '#simulasi', label: t.simulasi },
    { href: '#fitur', label: t.fitur },
    { href: '#mode', label: t.mode },
    { href: '#paket', label: t.paket },
    { href: '#faq', label: t.faq },
  ];

  const handleNavClick = (href: string) => {
    setMobileMenuOpen(false);
    if (isLoginView && onBackHome) {
      onBackHome();
      setTimeout(() => {
        const el = document.querySelector(href);
        el?.scrollIntoView({ behavior: 'smooth' });
      }, 60);
    }
  };

  return (
    <header className="sticky top-0 z-40 border-b border-slate-200/90 bg-white/95 backdrop-blur-sm">
      <div className="mx-auto flex max-w-6xl items-center justify-between gap-8 px-4 py-3.5 sm:px-6">
        {/* Zone 1: Single-line Brand Wordmark */}
        <a
          href="#top"
          onClick={(e) => {
            if (isLoginView && onBackHome) {
              e.preventDefault();
              onBackHome();
            }
          }}
          className="text-xl font-extrabold tracking-tight text-[#115E59] whitespace-nowrap shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0D9488] rounded-md px-1"
        >
          SalamPOS
        </a>

        {/* Zone 2: 5 concise single-line text nav links */}
        <nav className="hidden md:flex items-center gap-7 text-sm font-medium text-slate-600">
          {navItems.map((item) => (
            <a
              key={item.href}
              href={item.href}
              onClick={() => handleNavClick(item.href)}
              className="whitespace-nowrap shrink-0 py-1 transition-colors hover:text-[#0D9488] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0D9488] rounded"
            >
              {item.label}
            </a>
          ))}
        </nav>

        {/* Zone 3: 1 primary CTA action */}
        <div className="flex items-center gap-3 shrink-0">
          <button
            type="button"
            onClick={() => {
              setMobileMenuOpen(false);
              onOpenLogin();
            }}
            className="hidden sm:inline-flex items-center justify-center rounded-lg bg-[#0D9488] px-4 py-2 text-sm font-semibold text-white transition-colors duration-150 hover:bg-[#0F766E] active:scale-[0.99] whitespace-nowrap shrink-0 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0D9488] focus-visible:ring-offset-2"
          >
            {t.cta}
          </button>

          <button
            type="button"
            aria-label={mobileMenuOpen ? 'Close navigation menu' : 'Open navigation menu'}
            aria-expanded={mobileMenuOpen}
            onClick={() => setMobileMenuOpen((prev) => !prev)}
            className="inline-flex h-10 w-10 items-center justify-center rounded-lg border border-slate-200 text-slate-700 md:hidden hover:bg-slate-50 cursor-pointer"
          >
            {mobileMenuOpen ? <X className="h-5 w-5" /> : <Menu className="h-5 w-5" />}
          </button>
        </div>
      </div>

      {mobileMenuOpen && (
        <div className="border-t border-slate-200 bg-white px-4 py-4 md:hidden">
          <nav className="flex flex-col gap-2">
            {navItems.map((item) => (
              <a
                key={item.href}
                href={item.href}
                onClick={() => handleNavClick(item.href)}
                className="rounded-lg px-3 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50 hover:text-[#0D9488]"
              >
                {item.label}
              </a>
            ))}
            <button
              type="button"
              onClick={() => {
                setMobileMenuOpen(false);
                onOpenLogin();
              }}
              className="mt-2 w-full rounded-lg bg-[#0D9488] px-4 py-3 text-sm font-semibold text-white hover:bg-[#0F766E] cursor-pointer"
            >
              {t.cta}
            </button>
          </nav>
        </div>
      )}
    </header>
  );
};
