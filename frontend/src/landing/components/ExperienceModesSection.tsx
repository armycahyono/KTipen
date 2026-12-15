import React from 'react';
import { Briefcase, Building2, Check, Sparkles } from 'lucide-react';
import { EXPERIENCE_MODES, ExperienceModeItem, Locale, TRANSLATIONS } from '../content/translations';

interface ExperienceModesSectionProps {
  locale: Locale;
  selectedCode: 'simple' | 'business' | 'professional';
  onSelectCode: (code: 'simple' | 'business' | 'professional') => void;
  content?: Partial<Record<keyof typeof TRANSLATIONS['id']['modes'], string>>;
  modes?: ExperienceModeItem[];
}

const MODE_ICONS = {
  simple: Sparkles,
  business: Briefcase,
  professional: Building2,
} as const;

export const ExperienceModesSection: React.FC<ExperienceModesSectionProps> = ({
  locale,
  selectedCode,
  onSelectCode,
  content,
  modes,
}) => {
  const t = { ...TRANSLATIONS[locale].modes, ...(content || {}) };
  const resolvedModes = modes && modes.length > 0 ? modes : EXPERIENCE_MODES;
  const activeMode = resolvedModes.find((m) => m.code === selectedCode) ?? resolvedModes[0];

  return (
    <section id="mode" className="scroll-mt-20 border-t border-slate-200 bg-[#F8FAFC] py-16 sm:py-20">
      <div className="mx-auto max-w-6xl px-4 sm:px-6">
        <div className="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
          <div className="max-w-2xl">
            <p className="text-xs font-bold uppercase tracking-wider text-[#0D9488]">{t.eyebrow}</p>
            <h2 className="mt-2 text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl text-balance">
              {t.title}
            </h2>
            <p className="mt-3 text-sm leading-relaxed text-slate-600 sm:text-base">{t.subtitle}</p>
          </div>

          {/* Interactive Mode Switcher */}
          <div className="inline-flex flex-wrap max-w-full rounded-xl border border-slate-200 bg-white p-1 self-start">
            {resolvedModes.map((mode) => {
              const Icon = MODE_ICONS[mode.code];
              const isSelected = mode.code === selectedCode;
              return (
                <button
                  key={mode.code}
                  type="button"
                  onClick={() => onSelectCode(mode.code)}
                  className={`inline-flex min-h-[40px] items-center gap-2 rounded-lg px-3.5 py-2 text-xs font-bold transition-colors cursor-pointer whitespace-nowrap shrink-0 ${
                    isSelected
                      ? 'bg-[#0D9488] text-white'
                      : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900'
                  }`}
                >
                  <Icon className="h-3.5 w-3.5" />
                  <span>{mode.title[locale]}</span>
                </button>
              );
            })}
          </div>
        </div>

        {/* Mode Detail Card */}
        <div className="mt-8 rounded-2xl border border-slate-200 bg-white p-6 sm:p-8">
          <div className="grid grid-cols-1 gap-8 lg:grid-cols-12">
            <div className="lg:col-span-5">
              <p className="text-xs font-semibold text-[#0D9488]">{activeMode.audience[locale]}</p>
              <h3 className="mt-2 text-2xl font-extrabold text-slate-900">
                {activeMode.title[locale]}
              </h3>
              <p className="mt-3 text-sm leading-relaxed text-slate-600 sm:text-base">
                {activeMode.summary[locale]}
              </p>

              <div className="mt-6 border-t border-slate-200 pt-5">
                <p className="text-xs font-bold uppercase tracking-wider text-slate-500">
                  {t.flowHeading}
                </p>
                <ol className="mt-3 space-y-2.5">
                  {activeMode.sampleDailyFlow[locale].map((step, i) => (
                    <li key={step} className="flex items-start gap-2.5 text-sm text-slate-700">
                      <span className="font-mono text-xs font-bold text-[#0D9488] tabular-nums mt-0.5">
                        0{i + 1}.
                      </span>
                      <span>{step}</span>
                    </li>
                  ))}
                </ol>
              </div>
            </div>

            <div className="border-t border-slate-200 pt-6 lg:col-span-7 lg:border-l lg:border-t-0 lg:pl-8 lg:pt-0">
              <p className="text-xs font-bold uppercase tracking-wider text-slate-500">
                {t.modulesHeading}
              </p>
              <div className="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                {activeMode.activeModules[locale].map((mod) => (
                  <div
                    key={mod}
                    className="flex items-start gap-2.5 rounded-xl border border-slate-200 bg-[#F8FAFC] p-3.5 text-sm font-medium text-slate-800"
                  >
                    <Check className="mt-0.5 h-4 w-4 shrink-0 text-[#0D9488]" />
                    <span>{mod}</span>
                  </div>
                ))}
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>
  );
};
