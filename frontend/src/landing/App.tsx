import React, { useEffect, useMemo, useState } from 'react';
import { ArrowRight, Briefcase, Building2, Eye, Sparkles, Store } from 'lucide-react';
import { Navbar } from './components/Navbar';
import { PosSimulator } from './components/PosSimulator';
import { CapabilitiesSection } from './components/CapabilitiesSection';
import { ExperienceModesSection } from './components/ExperienceModesSection';
import { PricingSection } from './components/PricingSection';
import { FaqAndCtaSection } from './components/FaqAndCtaSection';
import { TestimonialsSection } from './components/TestimonialsSection';
import { LoginView } from './components/LoginView';
import { Footer } from './components/Footer';
import { Locale, TRANSLATIONS } from './content/translations';
import {
  applyDocumentSeo,
  findSection,
  getInitialLandingPayload,
  getResolvedExperienceModes,
  getResolvedPricingData,
  getSectionLocaleContent,
  LandingPayload,
  LandingSection,
} from './content/landingCms';
import { getLandingUrls } from './utils/ecosystemLinks';
import heroUmkmImg from './assets/images/hero_umkm_cashier_1796525858196.jpg';

interface LandingAppProps {
  overridePayload?: LandingPayload | null;
  previewMode?: boolean;
}

export default function App({ overridePayload, previewMode = false }: LandingAppProps) {
  const [locale, setLocale] = useState<Locale>('id');
  const [view, setView] = useState<'landing' | 'login'>(() =>
    typeof window !== 'undefined' && window.location.hash === '#/login' ? 'login' : 'landing'
  );
  const [selectedPlanCode, setSelectedPlanCode] = useState<string | null>(null);
  const [selectedMode, setSelectedMode] = useState<'simple' | 'business' | 'professional'>(
    'business'
  );
  const [heroImageFailed, setHeroImageFailed] = useState(false);

  const payload = useMemo(
    () => overridePayload ?? getInitialLandingPayload(),
    [overridePayload]
  );

  const isPreviewBannerVisible = previewMode || payload?.source === 'preview';

  useEffect(() => {
    document.documentElement.lang = locale;
    if (!overridePayload) {
      applyDocumentSeo(payload, locale);
    }
  }, [locale, payload, overridePayload]);

  useEffect(() => {
    if (!previewMode && typeof window !== 'undefined' && window.location.hash === '#/login') {
      window.location.replace(getLandingUrls().app);
    }
  }, [previewMode]);

  useEffect(() => {
    const syncFromHash = () => {
      if (window.location.hash === '#/login') {
        if (!previewMode) {
          window.location.replace(getLandingUrls().app);
          return;
        }
        setView('login');
      } else if (window.location.hash === '' || window.location.hash === '#top') {
        setView('landing');
      }
    };
    window.addEventListener('hashchange', syncFromHash);
    return () => window.removeEventListener('hashchange', syncFromHash);
  }, [previewMode]);

  const openLogin = (planCode: string | null = null) => {
    if (!previewMode) {
      const targetBase = getLandingUrls().app;
      const targetUrl = planCode
        ? `${targetBase}${targetBase.includes('?') ? '&' : '?'}plan=${encodeURIComponent(planCode)}`
        : targetBase;
      window.location.href = targetUrl;
      return;
    }
    if (planCode) {
      setSelectedPlanCode(planCode);
    }
    setView('login');
  };

  const backHome = () => {
    setView('landing');
    if (!previewMode) {
      if (window.location.hash === '#/login') {
        window.location.hash = '#top';
      }
      window.scrollTo({ top: 0, behavior: 'smooth' });
    }
  };

  const navSection = findSection(payload, 'navbar');
  const navContent = getSectionLocaleContent(payload, 'navbar', locale, TRANSLATIONS[locale].nav);

  const heroSection = findSection(payload, 'hero');
  const heroFallback = {
    ...TRANSLATIONS[locale].hero,
    heroImageAlt:
      locale === 'id'
        ? 'Pemilik usaha UMKM melayani pelanggan menggunakan tablet kasir SalamPOS dan printer struk thermal'
        : 'SME store owner serving a customer using SalamPOS tablet checkout and thermal printer',
    modesStripLabel:
      locale === 'id' ? '3 Mode Tampilan Sesuai Skala Usaha' : '3 Display Modes for Every Business Scale',
    modesStripLinkLabel: locale === 'id' ? 'Lihat rincian modul →' : 'View module breakdown →',
  };
  const tHero = getSectionLocaleContent(payload, 'hero', locale, heroFallback);
  const heroImageSrc = heroSection?.content?.media?.heroImageUrl || heroUmkmImg;

  const simContent = getSectionLocaleContent(payload, 'pos_simulator', locale, TRANSLATIONS[locale].sim);
  const capContent = getSectionLocaleContent(payload, 'capabilities', locale, TRANSLATIONS[locale].pillars);
  const modesContent = getSectionLocaleContent(payload, 'experience_modes', locale, TRANSLATIONS[locale].modes);
  const resolvedModes = useMemo(() => getResolvedExperienceModes(payload, locale), [payload, locale]);

  const pricingContent = getSectionLocaleContent(payload, 'pricing', locale, TRANSLATIONS[locale].pricing);
  const resolvedPricing = useMemo(() => getResolvedPricingData(payload, locale), [payload, locale]);

  const testimonialsSection = findSection(payload, 'testimonials');
  const testimonialsContent = testimonialsSection?.content?.[locale];

  const faqContent = getSectionLocaleContent(payload, 'faq', locale, TRANSLATIONS[locale].faq);
  const ctaContent = getSectionLocaleContent(payload, 'cta', locale, {
    closingTitle: TRANSLATIONS[locale].faq.closingTitle,
    closingSubtitle: TRANSLATIONS[locale].faq.closingSubtitle,
    closingCta: TRANSLATIONS[locale].faq.closingCta,
  });

  const footerSection = findSection(payload, 'footer');
  const footerContent = getSectionLocaleContent(payload, 'footer', locale, TRANSLATIONS[locale].footer);

  const orderedBodySections = useMemo(() => {
    const defaultOrder: LandingSection[] = [
      { section_key: 'hero', enabled: true, order: 2, content: {} },
      { section_key: 'pos_simulator', enabled: true, order: 3, content: {} },
      { section_key: 'capabilities', enabled: true, order: 4, content: {} },
      { section_key: 'experience_modes', enabled: true, order: 5, content: {} },
      { section_key: 'pricing', enabled: true, order: 6, content: {} },
      { section_key: 'testimonials', enabled: false, order: 7, content: {} },
      { section_key: 'faq', enabled: true, order: 8, content: {} },
      { section_key: 'cta', enabled: true, order: 9, content: {} },
    ];
    const source = payload?.sections?.length ? payload.sections : defaultOrder;
    return source
      .filter((s) => s.section_key !== 'navbar' && s.section_key !== 'footer' && s.enabled)
      .sort((a, b) => a.order - b.order);
  }, [payload]);

  const renderHeroSection = () => (
    <section key="hero" className="border-b border-slate-200 bg-white py-10 sm:py-16">
      <div className="mx-auto max-w-6xl px-4 sm:px-6">
        {/* Language & Context Utility Row */}
        <div className="mb-8 flex flex-wrap items-center justify-between gap-4 border-b border-slate-100 pb-4">
          <p className="text-xs font-semibold text-[#0F766E]">{tHero.eyebrow}</p>

          <div
            role="group"
            aria-label="Language switcher"
            className="inline-flex rounded-lg border border-slate-200 bg-[#F8FAFC] p-1"
          >
            {(
              [
                { code: 'id', label: 'Indonesia' },
                { code: 'en', label: 'English' },
              ] as const
            ).map((lang) => (
              <button
                key={lang.code}
                type="button"
                onClick={() => setLocale(lang.code)}
                className={`rounded-md px-3 py-1 text-xs font-bold transition-colors cursor-pointer whitespace-nowrap ${
                  locale === lang.code
                    ? 'bg-[#0D9488] text-white'
                    : 'text-slate-600 hover:text-slate-900'
                }`}
              >
                {lang.label}
              </button>
            ))}
          </div>
        </div>

        <div className="grid grid-cols-1 items-stretch gap-10 lg:grid-cols-12 lg:gap-12">
          <div className="flex flex-col justify-center lg:col-span-6">
            <h1 className="text-3xl font-extrabold leading-[1.14] tracking-tight text-slate-900 sm:text-5xl text-balance">
              {tHero.headline}
            </h1>
            <p className="mt-5 max-w-xl text-base leading-relaxed text-slate-600">
              {tHero.subheadline}
            </p>

            <div className="mt-8 flex flex-wrap items-center gap-3.5">
              <button
                type="button"
                onClick={() => openLogin(null)}
                className="inline-flex min-h-[48px] items-center justify-center gap-2 rounded-xl bg-[#0D9488] px-6 py-3 text-sm font-bold text-white transition-colors duration-150 hover:bg-[#0F766E] active:scale-[0.99] cursor-pointer whitespace-nowrap shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0D9488] focus-visible:ring-offset-2"
              >
                <span>{tHero.primaryCta}</span>
                <ArrowRight className="h-4 w-4" />
              </button>

              <a
                href="#simulasi"
                className="inline-flex min-h-[48px] items-center justify-center rounded-xl border border-slate-300 bg-white px-5 py-3 text-sm font-semibold text-slate-800 transition-colors hover:border-[#0D9488] hover:text-[#0D9488] whitespace-nowrap shrink-0"
              >
                {tHero.secondaryCta}
              </a>
            </div>

            <p className="mt-6 text-xs font-medium text-slate-500">{tHero.trustLine}</p>
          </div>

          <div className="lg:col-span-6">
            {heroImageFailed ? (
              <div className="flex aspect-[16/10] h-full w-full flex-col items-center justify-center rounded-2xl border border-slate-200 bg-gradient-to-br from-[#F0FDFA] via-white to-slate-100 p-8 text-center">
                <Store className="h-10 w-10 text-[#0D9488]" />
                <p className="mt-3 text-base font-extrabold text-slate-900">SalamPOS</p>
              </div>
            ) : (
              <div className="aspect-[16/10] h-full w-full overflow-hidden rounded-2xl border border-slate-200 bg-slate-100">
                <img
                  src={heroImageSrc}
                  alt={tHero.heroImageAlt}
                  referrerPolicy="no-referrer"
                  onError={() => setHeroImageFailed(true)}
                  className="h-full w-full object-cover"
                />
              </div>
            )}
          </div>
        </div>

        {/* 3 Mode Tampilan */}
        <div className="mt-10 border-t border-slate-200 pt-7">
          <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
            <p className="text-xs font-bold uppercase tracking-wider text-slate-500">
              {tHero.modesStripLabel}
            </p>
            <a
              href="#mode"
              className="text-xs font-semibold text-[#0D9488] hover:text-[#0F766E] whitespace-nowrap"
            >
              {tHero.modesStripLinkLabel}
            </a>
          </div>

          <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
            {resolvedModes.map((mode) => {
              const isSelected = selectedMode === mode.code;
              const Icon =
                mode.code === 'simple'
                  ? Sparkles
                  : mode.code === 'business'
                    ? Briefcase
                    : Building2;

              return (
                <button
                  key={mode.code}
                  type="button"
                  onClick={() => setSelectedMode(mode.code)}
                  className={`flex flex-col justify-between rounded-xl border p-4 text-left transition-colors duration-150 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0D9488] ${
                    isSelected
                      ? 'border-[#0D9488] bg-[#F0FDFA]/70'
                      : 'border-slate-200 bg-[#F8FAFC]/60 hover:border-slate-300 hover:bg-white'
                  }`}
                >
                  <div>
                    <div className="flex items-center justify-between gap-2">
                      <span className="inline-flex items-center gap-2 text-sm font-extrabold text-slate-900">
                        <Icon className="h-4 w-4 shrink-0 text-[#0D9488]" />
                        <span>{mode.title[locale]}</span>
                      </span>
                      {isSelected && (
                        <span className="text-[11px] font-bold text-[#0D9488]">
                          {locale === 'id' ? 'Dipilih' : 'Selected'}
                        </span>
                      )}
                    </div>
                    <p className="mt-1.5 text-xs font-medium text-slate-700">
                      {mode.audience[locale]}
                    </p>
                  </div>

                  <p className="mt-3 border-t border-slate-200/80 pt-2.5 text-[11px] leading-relaxed text-slate-500">
                    {mode.summary[locale]}
                  </p>
                </button>
              );
            })}
          </div>
        </div>
      </div>
    </section>
  );

  return (
    <div id="top" className="min-h-screen bg-[#F8FAFC] text-slate-900">
      {isPreviewBannerVisible && (
        <div className="bg-amber-500 px-4 py-2 text-center text-xs font-bold text-slate-950 flex items-center justify-center gap-2">
          <Eye className="h-4 w-4" />
          <span>
            MODE PREVIEW DRAFT (v{payload?.version?.version_number ?? 1}) — Perubahan belum dipublikasikan ke halaman publik.
          </span>
        </div>
      )}

      {(navSection?.enabled ?? true) && (
        <Navbar
          locale={locale}
          onOpenLogin={() => openLogin(null)}
          isLoginView={view === 'login'}
          onBackHome={backHome}
          content={navContent}
        />
      )}

      {view === 'login' ? (
        <LoginView
          locale={locale}
          selectedPlanCode={selectedPlanCode}
          onBackHome={backHome}
          onToggleLocale={setLocale}
        />
      ) : (
        <main>
          {orderedBodySections.map((section) => {
            switch (section.section_key) {
              case 'hero':
                return renderHeroSection();
              case 'pos_simulator':
                return <PosSimulator key="pos_simulator" locale={locale} content={simContent} />;
              case 'capabilities':
                return <CapabilitiesSection key="capabilities" locale={locale} content={capContent} />;
              case 'experience_modes':
                return (
                  <ExperienceModesSection
                    key="experience_modes"
                    locale={locale}
                    selectedCode={selectedMode}
                    onSelectCode={setSelectedMode}
                    content={modesContent}
                    modes={resolvedModes}
                  />
                );
              case 'pricing':
                return (
                  <PricingSection
                    key="pricing"
                    locale={locale}
                    onSelectPlan={(code) => openLogin(code)}
                    plans={resolvedPricing.plans}
                    addons={resolvedPricing.addons}
                    billingTiers={resolvedPricing.billingTiers}
                    content={pricingContent}
                  />
                );
              case 'testimonials':
                return (
                  <TestimonialsSection
                    key="testimonials"
                    locale={locale}
                    content={testimonialsContent}
                  />
                );
              case 'faq':
                return (
                  <FaqAndCtaSection
                    key="faq"
                    locale={locale}
                    onOpenLogin={() => openLogin(null)}
                    showFaq={true}
                    showCta={false}
                    faqContent={faqContent}
                    ctaContent={ctaContent}
                  />
                );
              case 'cta':
                return (
                  <FaqAndCtaSection
                    key="cta"
                    locale={locale}
                    onOpenLogin={() => openLogin(null)}
                    showFaq={false}
                    showCta={true}
                    faqContent={faqContent}
                    ctaContent={ctaContent}
                  />
                );
              default:
                return null;
            }
          })}
        </main>
      )}

      {(footerSection?.enabled ?? true) && (
        <Footer
          locale={locale}
          onToggleLocale={setLocale}
          onOpenLogin={() => openLogin(null)}
          onBackHome={backHome}
          content={footerContent}
        />
      )}
    </div>
  );
}
