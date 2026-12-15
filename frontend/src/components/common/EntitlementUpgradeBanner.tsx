import React from 'react';
import { Sparkles, ArrowRight, ShieldAlert, Lock } from 'lucide-react';

interface EntitlementUpgradeBannerProps {
  featureName: string;
  requiredPlan?: 'Pro' | 'Enterprise';
  description?: string;
  onUpgradeClick?: () => void;
  inline?: boolean;
}

export const EntitlementUpgradeBanner: React.FC<EntitlementUpgradeBannerProps> = ({
  featureName,
  requiredPlan = 'Pro',
  description = 'Tingkatkan paket langganan toko Anda untuk membuka modul analisis lanjutan, multi-cabang, dan otomasi pembukuan tanpa batas.',
  onUpgradeClick,
  inline = false,
}) => {
  if (inline) {
    return (
      <div className="p-4 rounded-2xl bg-gradient-to-r from-amber-50 to-orange-50 border border-amber-200/80 flex items-center justify-between shadow-xs">
        <div className="flex items-center space-x-3">
          <div className="w-9 h-9 rounded-xl bg-amber-500/10 flex items-center justify-center text-amber-700 shrink-0">
            <Lock className="w-4 h-4" />
          </div>
          <div>
            <div className="flex items-center space-x-2">
              <span className="text-xs font-black text-amber-950 uppercase tracking-wider">Fitur Eksklusif</span>
              <span className="text-[10px] px-1.5 py-0.5 rounded font-black bg-amber-200 text-amber-900">
                Paket {requiredPlan}
              </span>
            </div>
            <p className="text-xs text-amber-900/80 font-medium mt-0.5">{featureName} — {description}</p>
          </div>
        </div>
        <button
          onClick={onUpgradeClick || (() => alert('Silakan hubungi administrator platform atau buka menu Langganan Saya untuk upgrade paket.'))}
          className="ml-4 px-3.5 py-1.5 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-bold text-xs flex items-center space-x-1.5 shadow-xs transition-colors shrink-0"
        >
          <Sparkles className="w-3.5 h-3.5" />
          <span>Upgrade Paket</span>
        </button>
      </div>
    );
  }

  return (
    <div className="p-8 rounded-3xl bg-gradient-to-br from-slate-900 to-slate-800 text-white shadow-xl relative overflow-hidden border border-slate-700 max-w-2xl mx-auto my-8 text-center">
      <div className="absolute top-0 right-0 -mr-16 -mt-16 w-64 h-64 bg-teal-500/10 rounded-full blur-3xl pointer-events-none" />
      <div className="relative z-10 flex flex-col items-center">
        <div className="w-14 h-14 rounded-2xl bg-teal-500/20 text-[#0D9488] flex items-center justify-center mb-4 ring-8 ring-teal-500/10">
          <Sparkles className="w-7 h-7 text-teal-400" />
        </div>
        <span className="text-xs font-black uppercase tracking-widest text-teal-400 mb-1">
          Eksklusif Paket {requiredPlan}
        </span>
        <h3 className="text-xl font-black text-white tracking-tight">
          Buka Fitur {featureName}
        </h3>
        <p className="text-slate-300 text-xs sm:text-sm mt-2 max-w-lg leading-relaxed">
          {description}
        </p>
        <div className="mt-6 flex items-center space-x-3">
          <button
            onClick={onUpgradeClick || (() => alert('Permintaan upgrade telah dicatat. Tim SalamPOS akan menghubungi Anda.'))}
            className="px-5 py-2.5 rounded-xl bg-gradient-to-r from-teal-500 to-[#0F766E] hover:from-teal-600 hover:to-[#0D9488] text-white font-extrabold text-xs shadow-lg shadow-teal-900/30 flex items-center space-x-2 transition-all"
          >
            <span>Tingkatkan ke {requiredPlan}</span>
            <ArrowRight className="w-4 h-4" />
          </button>
        </div>
      </div>
    </div>
  );
};
