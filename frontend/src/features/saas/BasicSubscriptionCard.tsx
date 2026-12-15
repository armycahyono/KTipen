import React from 'react';
import { CheckCircle2, Clock, ShieldAlert } from 'lucide-react';
import type { TenantSubscriptionSummary } from '../../services/auth/authService';

interface BasicSubscriptionCardProps {
  subscription: TenantSubscriptionSummary | null;
  loading?: boolean;
}

const formatNumber = (n: number): string => new Intl.NumberFormat('id-ID').format(n);

export const BasicSubscriptionCard: React.FC<BasicSubscriptionCardProps> = ({
  subscription,
  loading = false,
}) => {
  if (loading) {
    return (
      <div className="rounded-xl border border-slate-200 bg-white p-5 text-sm text-slate-500">
        Memuat informasi paket langganan KTipen...
      </div>
    );
  }

  if (!subscription) {
    return null;
  }

  const badgeStyle = subscription.is_operational_allowed
    ? 'bg-teal-50 text-teal-700 border-teal-200'
    : 'bg-rose-50 text-rose-700 border-rose-200';

  const capacityRows: Array<{ key: string; label: string }> = [
    { key: 'branches', label: 'Cabang' },
    { key: 'warehouses', label: 'Gudang' },
    { key: 'users', label: 'Karyawan' },
    { key: 'products', label: 'Produk' },
  ];

  return (
    <div className="rounded-xl border border-slate-200 bg-white p-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <p className="text-xs font-medium text-slate-500">Paket Langganan Aktif</p>
          <h3 className="mt-0.5 text-lg font-bold text-slate-900">{subscription.plan.name}</h3>
        </div>
        <span className={`inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-semibold uppercase ${badgeStyle}`}>
          {subscription.status === 'trial' ? (
            <Clock className="h-3.5 w-3.5" />
          ) : subscription.is_operational_allowed ? (
            <CheckCircle2 className="h-3.5 w-3.5" />
          ) : (
            <ShieldAlert className="h-3.5 w-3.5" />
          )}
          <span>{subscription.is_free_permanent ? 'FREE PERMANEN' : subscription.status}</span>
        </span>
      </div>

      {subscription.trial_ends_at && subscription.status === 'trial' && (
        <p className="mt-2 text-xs text-slate-600">
          Masa uji coba berlaku hingga{' '}
          <span className="font-semibold text-slate-800">
            {new Date(subscription.trial_ends_at).toLocaleDateString('id-ID')}
          </span>
          .
        </p>
      )}

      <div className="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
        {capacityRows.map(({ key, label }) => {
          const cap = subscription.capacities?.[key];
          if (!cap) return null;
          return (
            <div key={key} className="rounded-lg border border-slate-100 bg-slate-50 p-3">
              <p className="text-xs text-slate-500">{label}</p>
              <p className="mt-1 text-base font-bold tabular-nums text-slate-900">
                {formatNumber(cap.used)}
                <span className="text-xs font-normal text-slate-500">
                  {' '}
                  / {cap.unlimited ? 'Tanpa Batas' : formatNumber(cap.limit)}
                </span>
              </p>
            </div>
          );
        })}
      </div>
    </div>
  );
};
