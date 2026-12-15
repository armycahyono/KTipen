import {
  ADDON_RATES,
  BILLING_TIERS,
  EXPERIENCE_MODES,
  ExperienceModeItem,
  Locale,
  PLAN_SCHEMAS,
  TRANSLATIONS,
} from './translations';

export type LandingSectionKey =
  | 'navbar'
  | 'hero'
  | 'pos_simulator'
  | 'capabilities'
  | 'experience_modes'
  | 'pricing'
  | 'testimonials'
  | 'faq'
  | 'cta'
  | 'footer';

export interface LandingSection {
  section_key: LandingSectionKey;
  enabled: boolean;
  order: number;
  content: Record<string, any>;
}

export interface LandingSeoLocale {
  locale: Locale;
  page_title: string;
  meta_description: string;
  meta_keywords?: string | null;
  og_title?: string | null;
  og_description?: string | null;
  og_image?: string | null;
}

export interface OfficialPlan {
  id: number;
  code: string;
  name: string;
  description: string;
  price_monthly: number;
  price_yearly: number;
  sort_order: number;
  limits: {
    max_branches: number;
    max_cashiers: number;
    max_products: number;
    trial_days: number;
  };
  features: string[];
}

export interface PricingContext {
  plans: OfficialPlan[];
  addons: {
    branchMonthly: number;
    cashierMonthly: number;
    product500Monthly: number;
  };
  billing_tiers: Array<{
    months: number;
    discountPct: number;
    label: Record<Locale, string>;
  }>;
}

export interface LandingPayload {
  source?: 'defaults' | 'database' | 'preview';
  version?: {
    id: number | null;
    version_number: number;
    status: string;
    label?: string | null;
    published_at?: string | null;
  };
  sections: LandingSection[];
  seo: Record<Locale, LandingSeoLocale>;
  pricing_context?: PricingContext;
}

export function getInitialLandingPayload(): LandingPayload | null {
  if (typeof window === 'undefined') return null;
  const w = window as any;
  if (w.__SALAMPOS_LANDING__ && Array.isArray(w.__SALAMPOS_LANDING__.sections)) {
    return w.__SALAMPOS_LANDING__ as LandingPayload;
  }
  return null;
}

export function findSection(
  payload: LandingPayload | null,
  key: LandingSectionKey
): LandingSection | undefined {
  return payload?.sections?.find((s) => s.section_key === key);
}

export function getSectionLocaleContent<T extends Record<string, any>>(
  payload: LandingPayload | null,
  key: LandingSectionKey,
  locale: Locale,
  fallback: T
): T {
  const sec = findSection(payload, key);
  const locData = sec?.content?.[locale];
  if (!locData || typeof locData !== 'object') {
    return fallback;
  }
  return { ...fallback, ...locData };
}

export function getResolvedExperienceModes(
  payload: LandingPayload | null,
  locale: Locale
): ExperienceModeItem[] {
  const sec = findSection(payload, 'experience_modes');
  const cmsModes = sec?.content?.[locale]?.modes;
  if (!Array.isArray(cmsModes) || cmsModes.length === 0) {
    return EXPERIENCE_MODES;
  }

  return EXPERIENCE_MODES.map((base) => {
    const match = cmsModes.find((m: any) => m?.code === base.code);
    if (!match) return base;
    return {
      code: base.code,
      title: { ...base.title, [locale]: match.title || base.title[locale] },
      audience: { ...base.audience, [locale]: match.audience || base.audience[locale] },
      summary: { ...base.summary, [locale]: match.summary || base.summary[locale] },
      activeModules: {
        ...base.activeModules,
        [locale]: Array.isArray(match.activeModules) && match.activeModules.length > 0
          ? match.activeModules
          : base.activeModules[locale],
      },
      sampleDailyFlow: {
        ...base.sampleDailyFlow,
        [locale]: Array.isArray(match.sampleDailyFlow) && match.sampleDailyFlow.length > 0
          ? match.sampleDailyFlow
          : base.sampleDailyFlow[locale],
      },
    };
  });
}

export interface ResolvedPricingPlan {
  code: string;
  name: string;
  tagline: string;
  monthlyPrice: number;
  yearlyPrice: number;
  highlight: boolean;
  limits: {
    branches: string;
    cashiers: string;
    products: string;
  };
  modules: string[];
  ctaLabel: string;
}

export function getResolvedPricingData(
  payload: LandingPayload | null,
  locale: Locale
): {
  plans: ResolvedPricingPlan[];
  addons: PricingContext['addons'];
  billingTiers: PricingContext['billing_tiers'];
} {
  const ctx = payload?.pricing_context;
  const pricingSec = findSection(payload, 'pricing');
  const marketingMap: Record<string, any> = pricingSec?.content?.plan_marketing || {};

  const addons = ctx?.addons ?? ADDON_RATES;
  const billingTiers = ctx?.billing_tiers?.length ? ctx.billing_tiers : BILLING_TIERS;

  if (ctx?.plans && ctx.plans.length > 0) {
    const mapped = ctx.plans
      .map((plan, idx) => {
        const upperCode = plan.code.toUpperCase();
        const mk = marketingMap[upperCode] || {};
        // Default visibility: all active plans visible unless explicitly hidden in CMS
        const visible = typeof mk.visible === 'boolean' ? mk.visible : true;
        if (!visible) return null;

        const fallbackSchema = PLAN_SCHEMAS.find((s) => s.code.toUpperCase() === upperCode);
        const tagline =
          (locale === 'id' ? mk.tagline_id : mk.tagline_en) ||
          plan.description ||
          fallbackSchema?.tagline[locale] ||
          '';

        const ctaLabel =
          (locale === 'id' ? mk.cta_id : mk.cta_en) ||
          fallbackSchema?.ctaLabel[locale] ||
          (locale === 'id' ? `Pilih ${plan.name}` : `Choose ${plan.name}`);

        const branchesLabel =
          locale === 'id'
            ? `${plan.limits.max_branches} Cabang`
            : `${plan.limits.max_branches} Branch${plan.limits.max_branches > 1 ? 'es' : ''}`;
        const cashiersLabel =
          locale === 'id'
            ? `${plan.limits.max_cashiers} Kasir`
            : `${plan.limits.max_cashiers} Cashier${plan.limits.max_cashiers > 1 ? 's' : ''}`;
        const productsLabel =
          plan.limits.max_products >= 999999
            ? locale === 'id'
              ? 'Produk Tanpa Batas'
              : 'Unlimited Products'
            : locale === 'id'
              ? `${plan.limits.max_products.toLocaleString('id-ID')} Produk`
              : `${plan.limits.max_products.toLocaleString('en-US')} Products`;

        return {
          _order: typeof mk.order === 'number' ? mk.order : idx + 1,
          code: plan.code.toLowerCase(),
          name: plan.name,
          tagline,
          monthlyPrice: Number(plan.price_monthly) || 0,
          yearlyPrice: Number(plan.price_yearly) || 0,
          highlight: typeof mk.highlight === 'boolean' ? mk.highlight : upperCode === 'PRO',
          limits: {
            branches: branchesLabel,
            cashiers: cashiersLabel,
            products: productsLabel,
          },
          modules:
            plan.features && plan.features.length > 0
              ? plan.features
              : fallbackSchema?.modules[locale] ?? [],
          ctaLabel,
        };
      })
      .filter((x): x is ResolvedPricingPlan & { _order: number } => x !== null)
      .sort((a, b) => a._order - b._order)
      .map(({ _order, ...rest }) => rest);

    if (mapped.length > 0) {
      return { plans: mapped, addons, billingTiers };
    }
  }

  // Fallback to static PLAN_SCHEMAS if DB pricing_context is unavailable
  return {
    plans: PLAN_SCHEMAS.map((p) => ({
      code: p.code,
      name: p.name[locale],
      tagline: p.tagline[locale],
      monthlyPrice: p.monthlyPrice,
      yearlyPrice: p.monthlyPrice * 10,
      highlight: Boolean(p.highlight),
      limits: {
        branches: p.limits.branches[locale],
        cashiers: p.limits.cashiers[locale],
        products: p.limits.products[locale],
      },
      modules: p.modules[locale],
      ctaLabel: p.ctaLabel[locale],
    })),
    addons,
    billingTiers,
  };
}

export function applyDocumentSeo(payload: LandingPayload | null, locale: Locale): void {
  if (typeof document === 'undefined') return;
  const seo = payload?.seo?.[locale];
  const fallbackTitle =
    locale === 'id'
      ? 'SalamPOS — Kasir & Akuntansi SAK EMKM untuk UMKM'
      : 'SalamPOS — Offline-First POS & SAK EMKM Accounting for SMEs';

  const title = seo?.page_title || fallbackTitle;
  document.title = title;

  const setMeta = (selector: string, content: string | null | undefined) => {
    if (!content) return;
    const el = document.querySelector(selector);
    if (el) el.setAttribute('content', content);
  };

  setMeta('meta[name="description"]', seo?.meta_description);
  setMeta('meta[name="keywords"]', seo?.meta_keywords);
  setMeta('meta[property="og:title"]', seo?.og_title || title);
  setMeta('meta[property="og:description"]', seo?.og_description || seo?.meta_description);
  if (seo?.og_image) {
    setMeta('meta[property="og:image"]', seo.og_image);
  }
}

export function getDefaultTranslation(locale: Locale) {
  return TRANSLATIONS[locale];
}
