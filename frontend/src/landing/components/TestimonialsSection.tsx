import React from 'react';
import { Quote } from 'lucide-react';
import { Locale } from '../content/translations';

export interface TestimonialItem {
  name: string;
  role: string;
  quote: string;
  enabled?: boolean;
  order?: number;
}

interface TestimonialsSectionProps {
  locale: Locale;
  content?: {
    eyebrow?: string;
    title?: string;
    items?: TestimonialItem[];
  };
}

export const TestimonialsSection: React.FC<TestimonialsSectionProps> = ({
  locale,
  content,
}) => {
  const items = (content?.items || [])
    .filter((it) => it.enabled !== false && it.quote?.trim())
    .sort((a, b) => (a.order ?? 0) - (b.order ?? 0));

  if (items.length === 0) return null;

  return (
    <section id="testimoni" className="scroll-mt-20 border-t border-slate-200 bg-white py-16 sm:py-20">
      <div className="mx-auto max-w-6xl px-4 sm:px-6">
        <div className="max-w-2xl">
          <p className="text-xs font-bold uppercase tracking-wider text-[#0D9488]">
            {content?.eyebrow || (locale === 'id' ? 'Dipercaya Pelaku Usaha' : 'Trusted by Store Owners')}
          </p>
          <h2 className="mt-2 text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl text-balance">
            {content?.title ||
              (locale === 'id'
                ? 'Cerita nyata dari pemilik toko yang beralih ke SalamPOS.'
                : 'Real stories from SMEs running daily operations on SalamPOS.')}
          </h2>
        </div>

        <div className="mt-10 grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-3">
          {items.map((item, idx) => (
            <div
              key={`${item.name}-${idx}`}
              className="flex flex-col justify-between rounded-2xl border border-slate-200 bg-[#F8FAFC] p-6"
            >
              <div>
                <Quote className="h-5 w-5 text-[#0D9488]" />
                <p className="mt-4 text-sm leading-relaxed text-slate-700">“{item.quote}”</p>
              </div>
              <div className="mt-6 border-t border-slate-200 pt-4">
                <p className="text-sm font-bold text-slate-900">{item.name}</p>
                <p className="text-xs text-slate-500">{item.role}</p>
              </div>
            </div>
          ))}
        </div>
      </div>
    </section>
  );
};
