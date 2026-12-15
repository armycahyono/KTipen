import React from 'react';
import { Locale, TRANSLATIONS } from '../content/translations';
import { getLandingUrls } from '../utils/ecosystemLinks';

interface FooterProps {
  locale: Locale;
  onToggleLocale: (next: Locale) => void;
  onOpenLogin: () => void;
  onBackHome: () => void;
  content?: {
    tagline?: string;
    ecosystemHeading?: string;
    contactInfo?: string;
    copyright?: string;
    links?: Partial<Record<keyof typeof TRANSLATIONS['id']['footer']['links'], string>>;
  };
}

export const Footer: React.FC<FooterProps> = ({
  locale,
  onToggleLocale,
  onOpenLogin,
  onBackHome,
  content,
}) => {
  const base = TRANSLATIONS[locale].footer;
  const t = {
    ...base,
    ...(content || {}),
    links: { ...base.links, ...(content?.links || {}) },
  };
  const contactInfo = content?.contactInfo || 'salampos.my.id · app.salampos.my.id · console.salampos.my.id';
  const landingUrls = getLandingUrls();

  return (
    <footer className="border-t border-slate-200 bg-white py-12 text-slate-600">
      <div className="mx-auto max-w-6xl px-4 sm:px-6">
        <div className="flex flex-col gap-8 md:flex-row md:items-start md:justify-between">
          <div className="max-w-sm">
            <a
              href="#top"
              className="inline-block text-lg font-extrabold tracking-tight text-[#115E59] hover:text-[#0D9488] transition-colors"
            >
              SalamPOS
            </a>
            <p className="mt-2 text-xs leading-relaxed text-slate-500 sm:text-sm">{t.tagline}</p>
          </div>

          <div className="flex flex-col gap-6 sm:flex-row sm:items-start sm:gap-12">
            <div>
              <p className="text-xs font-bold uppercase tracking-wider text-slate-900">
                {t.ecosystemHeading}
              </p>
              <ul className="mt-3 space-y-2 text-xs font-medium">
                <li>
                  <button
                    type="button"
                    onClick={onBackHome}
                    className="hover:text-[#0D9488] cursor-pointer"
                  >
                    {t.links.landing}
                  </button>
                </li>
                <li>
                  <button
                    type="button"
                    onClick={onOpenLogin}
                    className="hover:text-[#0D9488] cursor-pointer"
                  >
                    {t.links.app}
                  </button>
                </li>
                <li>
                  <a
                    href={landingUrls.app}
                    className="hover:text-[#0D9488]"
                  >
                    {t.links.storefront}
                  </a>
                </li>
                <li>
                  <a
                    href={landingUrls.console}
                    className="hover:text-[#0D9488]"
                  >
                    {t.links.console}
                  </a>
                </li>
              </ul>
            </div>

            <div>
              <p className="text-xs font-bold uppercase tracking-wider text-slate-900">
                {locale === 'id' ? 'Bahasa' : 'Language'}
              </p>
              <div className="mt-3 inline-flex rounded-lg border border-slate-200 bg-[#F8FAFC] p-1">
                {(['id', 'en'] as const).map((lang) => (
                  <button
                    key={lang}
                    type="button"
                    onClick={() => onToggleLocale(lang)}
                    className={`rounded-md px-3 py-1 text-xs font-bold uppercase transition-colors cursor-pointer ${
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
          </div>
        </div>

        <div className="mt-10 flex flex-col items-start justify-between gap-3 border-t border-slate-200 pt-6 text-xs text-slate-500 sm:flex-row sm:items-center">
          <p>
            &copy; {new Date().getFullYear()} <strong>SalamPOS</strong>. {t.copyright}
          </p>
          <p className="font-mono text-[11px] text-slate-400">
            {contactInfo}
          </p>
        </div>
      </div>
    </footer>
  );
};
