import React, { useState } from 'react';
import { usePlatformStore } from '../../stores/usePlatformStore';
import { platformDemoService } from '../../services/api/platformDemoService';
import { getConsoleUrl, getEcosystemInfo } from '../../utils/ecosystem';
import { setHashRoute } from '../../utils/navigation';
import { ShieldAlert, LogOut, Sparkles, Loader2 } from 'lucide-react';

export const SupportModeBanner: React.FC = () => {
  const { impersonatedTenant, stopImpersonation, demoSession, exitDemoMode } = usePlatformStore();
  const [exitingDemo, setExitingDemo] = useState(false);

  if (demoSession) {
    const levelLabel =
      demoSession.accessLevel === 'full'
        ? 'FULL ACCESS'
        : demoSession.accessLevel === 'operational'
        ? 'OPERATIONAL'
        : 'VIEW ONLY';

    const handleExitDemo = async () => {
      setExitingDemo(true);
      try {
        await platformDemoService.exitDemoTenant(demoSession.tenant.id).catch(() => {});
      } finally {
        exitDemoMode();
        setExitingDemo(false);
        const eco = getEcosystemInfo();
        if (eco.is_multi_host) {
          window.location.href = getConsoleUrl();
        } else {
          setHashRoute('platform', 'demo_env');
        }
      }
    };

    return (
      <div className="bg-gradient-to-r from-[#115E59] via-[#0F766E] to-[#0D9488] text-white px-4 py-2.5 shadow-md sticky top-0 z-50 flex flex-wrap items-center justify-between text-xs font-semibold gap-2">
        <div className="flex items-center space-x-2 min-w-0">
          <span className="p-1 bg-white/15 rounded-md shrink-0">
            <Sparkles className="w-4 h-4 text-teal-200" />
          </span>
          <div className="min-w-0 flex flex-wrap items-center gap-1.5">
            <span className="uppercase tracking-wider font-extrabold bg-black/25 px-2 py-0.5 rounded text-[10px]">
              Platform Demo Mode
            </span>
            {demoSession.experienceMode && (
              <span className="uppercase tracking-wider font-extrabold bg-teal-950/40 border border-white/20 px-2 py-0.5 rounded text-[10px]">
                Mode: {demoSession.experienceMode}
              </span>
            )}
            {demoSession.subscriptionPlan && (
              <span className="font-bold bg-white/15 px-2 py-0.5 rounded text-[10px] hidden sm:inline-block">
                {demoSession.subscriptionPlan}
              </span>
            )}
            <span className="uppercase tracking-wider font-extrabold bg-white/20 px-2 py-0.5 rounded text-[10px]">
              {levelLabel}
            </span>
            <span className="truncate">
              Tenant Demo: <strong className="underline decoration-white/60">{demoSession.tenant.name}</strong> ({demoSession.tenant.business_code})
            </span>
          </div>
        </div>

        <button
          type="button"
          disabled={exitingDemo}
          onClick={handleExitDemo}
          className="min-h-[34px] px-3 py-1 bg-white hover:bg-teal-50 text-[#115E59] font-extrabold rounded-lg shadow-xs flex items-center space-x-1.5 transition-all text-xs active:scale-95 cursor-pointer shrink-0"
        >
          {exitingDemo ? <Loader2 className="w-3.5 h-3.5 animate-spin" /> : <LogOut className="w-3.5 h-3.5" />}
          <span>Kembali ke Console</span>
        </button>
      </div>
    );
  }

  if (!impersonatedTenant) return null;

  const handleExitSupport = () => {
    const eco = getEcosystemInfo();
    stopImpersonation();
    if (eco.is_multi_host) {
      window.location.href = getConsoleUrl();
    } else {
      setHashRoute('platform', 'tenants');
    }
  };

  return (
    <div className="bg-gradient-to-r from-amber-500 via-orange-600 to-amber-600 text-white px-4 py-2.5 shadow-md sticky top-0 z-50 flex flex-wrap items-center justify-between text-xs font-semibold gap-2">
      <div className="flex items-center space-x-2">
        <span className="p-1 bg-white/20 rounded-md">
          <ShieldAlert className="w-4 h-4 text-white animate-pulse" />
        </span>
        <div>
          <span className="uppercase tracking-wider font-extrabold bg-black/20 px-2 py-0.5 rounded text-[10px] mr-2">
            Mode Bantuan Aktif (Support Impersonation)
          </span>
          <span>
            Anda sedang menginspeksi toko: <strong className="underline decoration-white/60">{impersonatedTenant.name}</strong> ({impersonatedTenant.business_code})
          </span>
        </div>
      </div>

      <div className="flex items-center space-x-2">
        <span className="text-[11px] text-amber-100 hidden sm:inline">
          Seluruh aktivitas terekam ke Platform Audit Log
        </span>
        <button
          onClick={handleExitSupport}
          className="px-3 py-1 bg-white hover:bg-amber-50 text-orange-800 font-bold rounded-lg shadow-xs flex items-center space-x-1.5 transition-all text-xs active:scale-95"
        >
          <LogOut className="w-3.5 h-3.5" />
          <span>Keluar dari Toko Ini</span>
        </button>
      </div>
    </div>
  );
};
