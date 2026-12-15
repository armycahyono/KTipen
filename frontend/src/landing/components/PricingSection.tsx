import React, { useEffect, useMemo, useState } from 'react';
import { Check, ChevronDown, ChevronUp, Minus, Plus, Sparkles } from 'lucide-react';
import {
  ADDON_RATES,
  BILLING_TIERS,
  formatIdr,
  Locale,
  PLAN_SCHEMAS,
  TRANSLATIONS,
} from '../content/translations';
import { PricingContext, ResolvedPricingPlan } from '../content/landingCms';

interface PricingSectionProps {
  locale: Locale;
  onSelectPlan: (planCode: string) => void;
  plans?: ResolvedPricingPlan[];
  addons?: PricingContext['addons'];
  billingTiers?: PricingContext['billing_tiers'];
  content?: Partial<Record<keyof typeof TRANSLATIONS['id']['pricing'], string>>;
}

export const PricingSection: React.FC<PricingSectionProps> = ({
  locale,
  onSelectPlan,
  plans,
  addons,
  billingTiers,
  content,
}) => {
  const t = { ...TRANSLATIONS[locale].pricing, ...(content || {}) };

  const resolvedPlans: ResolvedPricingPlan[] = useMemo(() => {
    if (plans && plans.length > 0) return plans;
    return PLAN_SCHEMAS.map((p) => ({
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
    }));
  }, [plans, locale]);

  const resolvedTiers = useMemo(() => {
    const src = billingTiers && billingTiers.length > 0 ? billingTiers : BILLING_TIERS;
    const filtered = src.filter((tier) => tier.months === 1 || tier.months === 12);
    return filtered.length > 0 ? filtered : BILLING_TIERS;
  }, [billingTiers]);
  const resolvedAddons = addons ?? ADDON_RATES;

  const FEATURE_PREVIEW_LIMIT = 6;

  const trialPlan = useMemo(
    () => resolvedPlans.find((p) => p.monthlyPrice === 0 || p.code.toLowerCase() === 'trial') ?? null,
    [resolvedPlans]
  );

  const paidPlans = useMemo(
    () => resolvedPlans.filter((p) => p.code !== trialPlan?.code && p.monthlyPrice > 0),
    [resolvedPlans, trialPlan]
  );

  const [expandedPlans, setExpandedPlans] = useState<Record<string, boolean>>({});
  const togglePlanFeatures = (code: string) => {
    setExpandedPlans((prev) => ({ ...prev, [code]: !prev[code] }));
  };

  const [selectedMonths, setSelectedMonths] = useState<number>(12);
  const [calcPlanCode, setCalcPlanCode] = useState<string>(paidPlans[0]?.code ?? 'starter');
  const [extraBranches, setExtraBranches] = useState(0);
  const [extraCashiers, setExtraCashiers] = useState(0);
  const [extraProductBlocks, setExtraProductBlocks] = useState(0);

  useEffect(() => {
    if (paidPlans.length > 0 && !paidPlans.some((p) => p.code === calcPlanCode)) {
      setCalcPlanCode(paidPlans[0].code);
    }
  }, [paidPlans, calcPlanCode]);

  const activeTier = resolvedTiers.find((tier) => tier.months === selectedMonths) ?? resolvedTiers[0];

  const computePlanPricing = (monthlyPrice: number, yearlyPrice?: number) => {
    if (monthlyPrice === 0) {
      return { displayPrice: 0, effectiveMonthly: 0, totalBilled: 0, isYearly: activeTier.months === 12 };
    }
    if (activeTier.months === 12) {
      const totalBilled = yearlyPrice && yearlyPrice > 0 ? Math.round(yearlyPrice) : Math.round(monthlyPrice * 12);
      return {
        displayPrice: totalBilled,
        effectiveMonthly: Math.round(totalBilled / 12),
        totalBilled,
        isYearly: true,
      };
    }
    const monthly = Math.round(monthlyPrice);
    return {
      displayPrice: monthly,
      effectiveMonthly: monthly,
      totalBilled: monthly,
      isYearly: false,
    };
  };

  const addonMonthlyTotal =
    extraBranches * resolvedAddons.branchMonthly +
    extraCashiers * resolvedAddons.cashierMonthly +
    extraProductBlocks * resolvedAddons.product500Monthly;

  const calculatorBasePlan =
    paidPlans.find((p) => p.code === calcPlanCode) ?? paidPlans[0] ?? resolvedPlans[0];

  const calculatorMonthlyTotal = useMemo(() => {
    const baseEffective = computePlanPricing(
      calculatorBasePlan?.monthlyPrice ?? 0,
      calculatorBasePlan?.yearlyPrice
    ).effectiveMonthly;
    return baseEffective + addonMonthlyTotal;
  }, [calculatorBasePlan, addonMonthlyTotal, activeTier]);

  return (
    <section id="paket" className="scroll-mt-20 border-t border-slate-200 bg-white py-16 sm:py-20">
      <div className="mx-auto max-w-6xl px-4 sm:px-6">
        <div className="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
          <div className="max-w-2xl">
            <p className="text-xs font-bold uppercase tracking-wider text-[#0D9488]">{t.eyebrow}</p>
            <h2 className="mt-2 text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl text-balance">
              {t.title}
            </h2>
            <p className="mt-3 text-sm leading-relaxed text-slate-600 sm:text-base">{t.subtitle}</p>
          </div>

          {/* Billing Cycle Selector */}
          <div className="inline-flex flex-wrap items-center gap-1 rounded-xl border border-slate-200 bg-[#F8FAFC] p-1 self-start">
            {resolvedTiers.map((tier) => {
              const active = tier.months === selectedMonths;
              return (
                <button
                  key={tier.months}
                  type="button"
                  onClick={() => setSelectedMonths(tier.months)}
                  className={`inline-flex min-h-[38px] items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold transition-colors cursor-pointer whitespace-nowrap shrink-0 ${
                    active
                      ? 'bg-[#0D9488] text-white'
                      : 'text-slate-600 hover:bg-white hover:text-slate-900'
                  }`}
                >
                  <span>{tier.label[locale]}</span>
                </button>
              );
            })}
          </div>
        </div>

        {/* Free Trial Banner (Opsi A) */}
        {trialPlan && (
          <div className="mt-8 flex flex-col justify-between gap-4 rounded-2xl border border-[#0D9488]/30 bg-[#F0FDFA]/70 p-5 sm:flex-row sm:items-center sm:p-6">
            <div className="space-y-1.5">
              <div className="inline-flex items-center gap-1.5 rounded-full bg-[#CCFBF1] px-2.5 py-0.5 text-[11px] font-bold uppercase tracking-wider text-[#115E59]">
                <Sparkles className="h-3 w-3" />
                <span>{locale === 'id' ? 'Gratis 30 Hari · Tanpa Kartu Kredit' : '30-Day Free Trial · No Credit Card'}</span>
              </div>
              <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                <h3 className="text-lg font-extrabold text-slate-900">{trialPlan.name}</h3>
                <span className="text-xs font-semibold text-slate-600">
                  {trialPlan.limits.branches} · {trialPlan.limits.cashiers} · {trialPlan.limits.products}
                </span>
              </div>
              <p className="text-xs leading-relaxed text-slate-600 sm:text-sm">{trialPlan.tagline}</p>
            </div>
            <button
              type="button"
              onClick={() => onSelectPlan(trialPlan.code)}
              className="inline-flex min-h-[44px] shrink-0 items-center justify-center rounded-xl bg-[#0D9488] px-5 py-2.5 text-sm font-bold text-white transition-colors hover:bg-[#0F766E] cursor-pointer whitespace-nowrap"
            >
              {trialPlan.ctaLabel}
            </button>
          </div>
        )}

        {/* Official Paid Plans */}
        <div
          className={`mt-8 grid grid-cols-1 gap-6 ${
            paidPlans.length >= 4
              ? 'md:grid-cols-2 lg:grid-cols-4'
              : paidPlans.length === 3
                ? 'lg:grid-cols-3'
                : 'md:grid-cols-2'
          }`}
        >
          {paidPlans.map((plan) => {
            const { displayPrice, totalBilled, isYearly } = computePlanPricing(plan.monthlyPrice, plan.yearlyPrice);
            const isHighlighted = Boolean(plan.highlight);
            const isExpanded = Boolean(expandedPlans[plan.code]);
            const hasMoreFeatures = plan.modules.length > FEATURE_PREVIEW_LIMIT;
            const visibleModules = isExpanded
              ? plan.modules
              : plan.modules.slice(0, FEATURE_PREVIEW_LIMIT);

            return (
              <div
                key={plan.code}
                className={`flex flex-col justify-between rounded-2xl border p-6 ${
                  isHighlighted
                    ? 'border-[#0D9488] bg-[#F0FDFA]/50'
                    : 'border-slate-200 bg-white'
                }`}
              >
                <div>
                  <div className="flex items-center justify-between gap-2">
                    <h3 className="text-lg font-extrabold text-slate-900">{plan.name}</h3>
                    {isHighlighted && (
                      <span className="text-xs font-bold text-[#0D9488]">{t.popularTag}</span>
                    )}
                  </div>

                  <p className="mt-2 min-h-[42px] text-xs leading-relaxed text-slate-600 sm:text-sm">
                    {plan.tagline}
                  </p>

                  <div className="mt-5 border-y border-slate-200 py-5">
                    <div className="flex items-baseline gap-1.5">
                      <span className="text-2xl font-extrabold tracking-tight text-slate-900 tabular-nums sm:text-3xl">
                        {formatIdr(displayPrice)}
                      </span>
                      <span className="text-xs font-medium text-slate-500">
                        {isYearly ? (locale === 'id' ? '/ tahun' : '/ year') : t.perMonth}
                      </span>
                    </div>

                    <p className="mt-1.5 text-xs text-slate-600 tabular-nums">
                      {isYearly
                        ? locale === 'id'
                          ? `Untuk pemakaian 12 bulan (setara 10 bulan)`
                          : `12 months usage (billed yearly)`
                        : `${t.billedTotal}: ${formatIdr(totalBilled)}`}
                    </p>
                  </div>

                  {/* Quotas Summary */}
                  <div className="mt-4 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs font-semibold text-slate-700">
                    <span>{plan.limits.branches}</span>
                    <span aria-hidden="true" className="text-slate-300">
                      ·
                    </span>
                    <span>{plan.limits.cashiers}</span>
                    <span aria-hidden="true" className="text-slate-300">
                      ·
                    </span>
                    <span>{plan.limits.products}</span>
                  </div>

                  {/* Modules List (Compact Preview + Expandable) */}
                  <ul className="mt-5 space-y-2.5">
                    {visibleModules.map((feat) => (
                      <li key={feat} className="flex items-start gap-2.5 text-xs text-slate-700 sm:text-sm">
                        <Check className="mt-0.5 h-4 w-4 shrink-0 text-[#0D9488]" />
                        <span>{feat}</span>
                      </li>
                    ))}
                  </ul>

                  {hasMoreFeatures && (
                    <button
                      type="button"
                      onClick={() => togglePlanFeatures(plan.code)}
                      className="mt-3 inline-flex items-center gap-1 text-xs font-bold text-[#0D9488] hover:text-[#0F766E] cursor-pointer"
                    >
                      {isExpanded ? (
                        <>
                          <span>{locale === 'id' ? 'Sembunyikan fitur' : 'Show less'}</span>
                          <ChevronUp className="h-3.5 w-3.5" />
                        </>
                      ) : (
                        <>
                          <span>
                            {locale === 'id'
                              ? `Lihat semua fitur (${plan.modules.length})`
                              : `Show all features (${plan.modules.length})`}
                          </span>
                          <ChevronDown className="h-3.5 w-3.5" />
                        </>
                      )}
                    </button>
                  )}
                </div>

                <button
                  type="button"
                  onClick={() => onSelectPlan(plan.code)}
                  className={`mt-7 inline-flex min-h-[46px] w-full items-center justify-center rounded-xl px-4 py-3 text-sm font-bold transition-colors cursor-pointer whitespace-nowrap ${
                    isHighlighted
                      ? 'bg-[#0D9488] text-white hover:bg-[#0F766E]'
                      : 'border border-slate-300 bg-white text-slate-900 hover:border-[#0D9488] hover:text-[#0D9488]'
                  }`}
                >
                  {plan.ctaLabel}
                </button>
              </div>
            );
          })}
        </div>

        {/* Flexible Add-On Calculator */}
        <div className="mt-10 rounded-2xl border border-slate-200 bg-[#F8FAFC] p-6 sm:p-8">
          <div className="grid grid-cols-1 items-center gap-8 lg:grid-cols-12">
            <div className="lg:col-span-7">
              <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                  <h3 className="text-lg font-extrabold text-slate-900">{t.addonTitle}</h3>
                  <p className="mt-1 text-xs text-slate-600 sm:text-sm">{t.addonSubtitle}</p>
                </div>

                <div className="inline-flex flex-wrap rounded-lg border border-slate-200 bg-white p-1">
                  {paidPlans.map((p) => (
                    <button
                      key={p.code}
                      type="button"
                      onClick={() => setCalcPlanCode(p.code)}
                      className={`rounded-md px-3 py-1.5 text-xs font-bold transition-colors cursor-pointer whitespace-nowrap ${
                        calcPlanCode === p.code
                          ? 'bg-[#0D9488] text-white'
                          : 'text-slate-600 hover:text-slate-900'
                      }`}
                    >
                      {p.name}
                    </button>
                  ))}
                </div>
              </div>

              <div className="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-3">
                {[
                  {
                    label: t.addonBranch,
                    rate: resolvedAddons.branchMonthly,
                    val: extraBranches,
                    setter: setExtraBranches,
                  },
                  {
                    label: t.addonCashier,
                    rate: resolvedAddons.cashierMonthly,
                    val: extraCashiers,
                    setter: setExtraCashiers,
                  },
                  {
                    label: t.addonProduct,
                    rate: resolvedAddons.product500Monthly,
                    val: extraProductBlocks,
                    setter: setExtraProductBlocks,
                  },
                ].map((addon) => (
                  <div
                    key={addon.label}
                    className="flex flex-col justify-between rounded-xl border border-slate-200 bg-white p-3.5"
                  >
                    <div>
                      <p className="text-xs font-bold text-slate-900">{addon.label}</p>
                      <p className="mt-0.5 text-xs text-slate-500 tabular-nums">
                        +{formatIdr(addon.rate)}
                        {t.perMonth}
                      </p>
                    </div>
                    <div className="mt-3 flex items-center justify-between">
                      <button
                        type="button"
                        aria-label={`Decrease ${addon.label}`}
                        onClick={() => addon.setter((v) => Math.max(0, v - 1))}
                        className="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 text-slate-700 hover:bg-slate-50 cursor-pointer"
                      >
                        <Minus className="h-3.5 w-3.5" />
                      </button>
                      <span className="font-mono text-sm font-bold text-slate-900 tabular-nums">
                        {addon.val}
                      </span>
                      <button
                        type="button"
                        aria-label={`Increase ${addon.label}`}
                        onClick={() => addon.setter((v) => Math.min(20, v + 1))}
                        className="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 text-slate-700 hover:bg-slate-50 cursor-pointer"
                      >
                        <Plus className="h-3.5 w-3.5" />
                      </button>
                    </div>
                  </div>
                ))}
              </div>
            </div>

            <div className="flex flex-col justify-between rounded-xl border border-slate-200 bg-white p-6 lg:col-span-5">
              <div>
                <p className="text-xs font-semibold text-slate-500">{t.estimatedMonthly}</p>
                <p className="mt-2 text-3xl font-extrabold text-[#0D9488] tabular-nums">
                  {formatIdr(calculatorMonthlyTotal)}
                  <span className="ml-1 text-xs font-medium text-slate-500">{t.perMonth}</span>
                </p>
                <p className="mt-1.5 text-xs text-slate-600">
                  {t.basedOnPlan} <strong>{calculatorBasePlan?.name}</strong> ({activeTier.label[locale]})
                </p>
              </div>

              <button
                type="button"
                onClick={() => onSelectPlan(calcPlanCode)}
                className="mt-5 inline-flex min-h-[44px] w-full items-center justify-center rounded-xl bg-[#0D9488] px-4 py-2.5 text-sm font-bold text-white transition-colors hover:bg-[#0F766E] cursor-pointer whitespace-nowrap"
              >
                {t.proceedToLogin}
              </button>
            </div>
          </div>
        </div>
      </div>
    </section>
  );
};
