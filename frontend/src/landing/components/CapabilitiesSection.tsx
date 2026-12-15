import React, { useState } from 'react';
import { Store } from 'lucide-react';
import { Locale, TRANSLATIONS } from '../content/translations';
import heroUmkmImg from '../assets/images/hero_umkm_cashier_1796525858196.jpg';
import warehouseStockImg from '../assets/images/umkm_warehouse_stock_1796525859812.jpg';
import storefrontOwnerImg from '../assets/images/umkm_storefront_owner_1796525859197.jpg';

interface CapabilitiesSectionProps {
  locale: Locale;
  content?: {
    eyebrow?: string;
    title?: string;
    subtitle?: string;
    items?: readonly {
      readonly number: string;
      readonly title: string;
      readonly summary: string;
      readonly details: string;
      readonly metric: string;
      readonly imageAlt: string;
      readonly imageUrl?: string | null;
    }[];
  };
}

const PILLAR_IMAGES = [
  heroUmkmImg,
  warehouseStockImg,
  storefrontOwnerImg,
];

const ResilientImage: React.FC<{
  src: string;
  alt: string;
  fallbackTitle: string;
  aspectClass?: string;
}> = ({ src, alt, fallbackTitle, aspectClass = 'aspect-[4/3]' }) => {
  const [failed, setFailed] = useState(false);

  if (failed) {
    return (
      <div
        className={`${aspectClass} flex w-full flex-col items-center justify-center rounded-xl border border-slate-200 bg-gradient-to-br from-[#F0FDFA] via-white to-slate-100 p-6 text-center`}
      >
        <Store className="h-8 w-8 text-[#0D9488]" />
        <p className="mt-3 text-sm font-bold text-slate-800">{fallbackTitle}</p>
      </div>
    );
  }

  return (
    <div className={`${aspectClass} w-full overflow-hidden rounded-xl border border-slate-200 bg-slate-100`}>
      <img
        src={src}
        alt={alt}
        referrerPolicy="no-referrer"
        onError={() => setFailed(true)}
        className="h-full w-full object-cover transition-transform duration-300 group-hover:scale-[1.02]"
      />
    </div>
  );
};

export const CapabilitiesSection: React.FC<CapabilitiesSectionProps> = ({ locale, content }) => {
  const base = TRANSLATIONS[locale].pillars;
  const t = {
    eyebrow: content?.eyebrow || base.eyebrow,
    title: content?.title || base.title,
    subtitle: content?.subtitle || base.subtitle,
    items: content?.items && content.items.length > 0 ? content.items : base.items,
  };

  return (
    <section id="fitur" className="scroll-mt-20 border-t border-slate-200 bg-white py-16 sm:py-20">
      <div className="mx-auto max-w-6xl px-4 sm:px-6">
        <div className="max-w-2xl">
          <p className="text-xs font-bold uppercase tracking-wider text-[#0D9488]">{t.eyebrow}</p>
          <h2 className="mt-2 text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl text-balance">
            {t.title}
          </h2>
          <p className="mt-3 text-sm leading-relaxed text-slate-600 sm:text-base">{t.subtitle}</p>
        </div>

        <div className="mt-12 space-y-14">
          {t.items.map((item, idx) => {
            const reversed = idx % 2 === 1;
            return (
              <div
                key={item.number}
                className="group grid grid-cols-1 items-stretch gap-8 lg:grid-cols-12 lg:gap-12"
              >
                <div className={`lg:col-span-6 ${reversed ? 'lg:order-2' : ''}`}>
                  <ResilientImage
                    src={(item as any).imageUrl || PILLAR_IMAGES[idx % PILLAR_IMAGES.length]}
                    alt={item.imageAlt}
                    fallbackTitle={item.title}
                    aspectClass="aspect-[4/3] lg:h-full"
                  />
                </div>

                <div
                  className={`flex flex-col justify-center lg:col-span-6 ${
                    reversed ? 'lg:order-1' : ''
                  }`}
                >
                  <span className="font-mono text-sm font-bold text-[#0D9488] tabular-nums">
                    {item.number}
                  </span>
                  <h3 className="mt-2 text-xl font-extrabold tracking-tight text-slate-900 sm:text-2xl">
                    {item.title}
                  </h3>
                  <p className="mt-3 text-sm leading-relaxed text-slate-700 sm:text-base">
                    {item.summary}
                  </p>
                  <p className="mt-3 text-sm leading-relaxed text-slate-600">{item.details}</p>

                  <div className="mt-6 border-t border-slate-200 pt-4 text-xs font-semibold text-slate-500">
                    {item.metric}
                  </div>
                </div>
              </div>
            );
          })}
        </div>
      </div>
    </section>
  );
};
