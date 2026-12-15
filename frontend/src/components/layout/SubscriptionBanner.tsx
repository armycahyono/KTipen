import React, { useEffect, useState } from 'react';
import { apiClient } from '../../services/api/apiClient';
import { usePlatformStore } from '../../stores/usePlatformStore';
import { AlertTriangle, Clock, ShieldAlert } from 'lucide-react';

interface EntitlementSummary {
  lifecycle_state: 'trial' | 'active' | 'grace_period' | 'suspended';
  days_remaining: number | null;
  grace_period_days: number;
  grace_until: string | null;
  plan?: {
    name: string;
    end_date: string | null;
  } | null;
}

interface SubscriptionBannerProps {
  onOpenSubscriptionTab: () => void;
}

export const SubscriptionBanner: React.FC<SubscriptionBannerProps> = ({ onOpenSubscriptionTab }) => {
  const { impersonatedTenant } = usePlatformStore();
  const [info, setInfo] = useState<EntitlementSummary | null>(null);

  useEffect(() => {
    apiClient
      .get('/saas/entitlements')
      .then((res: any) => {
        const data = res?.data?.lifecycle_state ? res.data : res?.data?.data;
        if (data) setInfo(data);
      })
      .catch(() => {});
  }, [impersonatedTenant?.id]);

  if (!info) return null;

  const isTrialWarning =
    info.lifecycle_state === 'trial' && info.days_remaining !== null && info.days_remaining <= 3;
  const isGrace = info.lifecycle_state === 'grace_period';
  const isSuspended = info.lifecycle_state === 'suspended';

  if (!isTrialWarning && !isGrace && !isSuspended) {
    return null;
  }

  return (
    <div
      className={`px-4 py-2 text-xs font-semibold flex flex-wrap items-center justify-between gap-2 border-b ${
        isSuspended
          ? 'bg-rose-600 text-white border-rose-700'
          : isGrace
          ? 'bg-amber-500 text-slate-950 border-amber-600'
          : 'bg-teal-900 text-teal-50 border-teal-950'
      }`}
    >
      <div className="flex items-center space-x-2">
        {isSuspended ? (
          <ShieldAlert className="w-4 h-4 shrink-0" />
        ) : isGrace ? (
          <AlertTriangle className="w-4 h-4 shrink-0" />
        ) : (
          <Clock className="w-4 h-4 shrink-0 text-teal-200" />
        )}
        <span>
          {isSuspended
            ? 'Masa langganan & masa tenggang toko Anda telah berakhir. Penambahan cabang/karyawan dikunci hingga perpanjangan dikonfirmasi.'
            : isGrace
            ? `Masa aktif paket (${info.plan?.name || 'Langganan'}) telah berakhir! Anda sedang berada dalam Masa Tenggang (${info.days_remaining ?? 0} hari tersisa).`
            : `Masa Uji Coba (${info.plan?.name || 'Trial'}) tersisa ${info.days_remaining ?? 0} hari. Segera pilih paket berbayar agar operasional tidak terhenti.`}
        </span>
      </div>
      <button
        type="button"
        onClick={onOpenSubscriptionTab}
        className={`px-3 py-1 rounded-lg font-bold text-[11px] cursor-pointer transition-all ${
          isSuspended
            ? 'bg-white text-rose-700 hover:bg-rose-50'
            : isGrace
            ? 'bg-slate-900 text-white hover:bg-slate-800'
            : 'bg-teal-300 text-teal-950 hover:bg-teal-200'
        }`}
      >
        Lihat Langganan &amp; Perpanjang
      </button>
    </div>
  );
};
