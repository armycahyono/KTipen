import React, { useState } from 'react';
import { ChevronDown } from 'lucide-react';
import { Locale, TRANSLATIONS } from '../content/translations';

interface FaqItem {
  q: string;
  a: string;
  enabled?: boolean;
  order?: number;
}

interface FaqAndCtaSectionProps {
  locale: Locale;
  onOpenLogin: () => void;
  showFaq?: boolean;
  showCta?: boolean;
  faqContent?: {
    eyebrow?: string;
    title?: string;
    items?: readonly FaqItem[];
  };
  ctaContent?: {
    closingTitle?: string;
    closingSubtitle?: string;
    closingCta?: string;
  };
}

export const FaqAndCtaSection: React.FC<FaqAndCtaSectionProps> = ({
  locale,
  onOpenLogin,
  showFaq = true,
  showCta = true,
  faqContent,
  ctaContent,
}) => {
  const [openIdx, setOpenIdx] = useState<number | null>(0);
  const base = TRANSLATIONS[locale].faq;
  const faqItems: FaqItem[] = (
    faqContent?.items && faqContent.items.length > 0 ? faqContent.items : base.items
  )
    .filter((item: FaqItem) => item.enabled !== false && item.q?.trim())
    .sort((a: FaqItem, b: FaqItem) => (a.order ?? 0) - (b.order ?? 0));

  const t = {
    eyebrow: faqContent?.eyebrow || base.eyebrow,
    title: faqContent?.title || base.title,
    items: faqItems,
    closingTitle: ctaContent?.closingTitle || base.closingTitle,
    closingSubtitle: ctaContent?.closingSubtitle || base.closingSubtitle,
    closingCta: ctaContent?.closingCta || base.closingCta,
  };

  if (!showFaq && !showCta) return null;

  return (
    <section id="faq" className="scroll-mt-20 border-t border-slate-200 bg-[#F8FAFC] py-16 sm:py-20">
      <div className="mx-auto max-w-4xl px-4 sm:px-6">
        {showFaq && (
          <>
            <div className="max-w-2xl">
              <p className="text-xs font-bold uppercase tracking-wider text-[#0D9488]">{t.eyebrow}</p>
              <h2 className="mt-2 text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl text-balance">
                {t.title}
              </h2>
            </div>

            <div className="mt-8 divide-y divide-slate-200 rounded-2xl border border-slate-200 bg-white">
              {t.items.map((item, idx) => {
                const isOpen = openIdx === idx;
                return (
                  <div key={`${item.q}-${idx}`}>
                    <button
                      type="button"
                      aria-expanded={isOpen}
                      onClick={() => setOpenIdx(isOpen ? null : idx)}
                      className="flex w-full items-center justify-between gap-4 px-5 py-4 text-left transition-colors hover:bg-slate-50/70 sm:px-6 sm:py-5 cursor-pointer"
                    >
                      <span className="text-sm font-bold text-slate-900 sm:text-base">{item.q}</span>
                      <ChevronDown
                        className={`h-4 w-4 shrink-0 text-slate-500 transition-transform duration-200 ${
                          isOpen ? 'rotate-180 text-[#0D9488]' : ''
                        }`}
                      />
                    </button>
                    {isOpen && (
                      <div className="px-5 pb-5 text-sm leading-relaxed text-slate-600 sm:px-6">
                        {item.a}
                      </div>
                    )}
                  </div>
                );
              })}
            </div>
          </>
        )}

        {/* Closing Conversion Block -> Login Page */}
        {showCta && (
          <div className={`${showFaq ? 'mt-12' : ''} rounded-2xl bg-[#115E59] p-7 text-white sm:p-10`}>
            <div className="flex flex-col gap-6 sm:flex-row sm:items-center sm:justify-between">
              <div className="max-w-xl">
                <h3 className="text-xl font-extrabold tracking-tight sm:text-2xl text-balance">
                  {t.closingTitle}
                </h3>
                <p className="mt-2 text-sm leading-relaxed text-[#CCFBF1]/90">
                  {t.closingSubtitle}
                </p>
              </div>
              <button
                type="button"
                onClick={onOpenLogin}
                className="inline-flex min-h-[48px] items-center justify-center rounded-xl bg-white px-6 py-3 text-sm font-bold text-[#115E59] transition-colors hover:bg-[#CCFBF1] cursor-pointer whitespace-nowrap shrink-0"
              >
                {t.closingCta}
              </button>
            </div>
          </div>
        )}
      </div>
    </section>
  );
};
