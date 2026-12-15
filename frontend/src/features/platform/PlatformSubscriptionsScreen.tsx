import React, { useCallback, useEffect, useState } from 'react';
import { apiClient } from '../../services/api/apiClient';
import { usePlatformStore } from '../../stores/usePlatformStore';
import { setHashRoute } from '../../utils/navigation';
import { CreditCard, KeyRound, RefreshCw, Search } from 'lucide-react';

interface TenantSubRow {
  tenant_id: number;
  tenant_name: string;
  tenant_status: string;
  plan_code: string | null;
  plan_name: string | null;
  subscription_status: string;
  start_date: string | null;
  end_date: string | null;
  grace_period_days: number;
  active_addons_count: number;
  last_invoice: {
    invoice_number: string;
    status: string;
    total_payable: number;
    paid_at: string | null;
  } | null;
}

export const PlatformSubscriptionsScreen: React.FC = () => {
  const { setActivePlatformTab } = usePlatformStore();
  const [rows, setRows] = useState<TenantSubRow[]>([]);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState('');

  const loadData = useCallback(async () => {
    setLoading(true);
    try {
      const res: any = await apiClient.get('/platform/commercial/subscriptions');
      setRows(Array.isArray(res?.data) ? res.data : (res?.data?.data ?? []));
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    loadData();
  }, [loadData]);

  const filtered = rows.filter((r) =>
    `${r.tenant_name} ${r.plan_code ?? ''} ${r.subscription_status}`.toLowerCase().includes(search.toLowerCase())
  );

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 sm:gap-4 bg-white p-4 sm:p-5 rounded-xl border border-slate-200 shadow-sm">
        <div className="flex items-start gap-3 min-w-0">
          <div className="p-2 sm:p-2.5 rounded-lg bg-teal-50 border border-teal-100 shrink-0">
            <CreditCard className="w-5 h-5 text-teal-600" />
          </div>
          <div className="min-w-0">
            <h1 className="text-lg sm:text-xl font-bold text-slate-900">Subscription Tenants</h1>
            <p className="text-xs sm:text-sm text-slate-500 mt-0.5">Pantau paket aktif, masa berlaku, grace period, add-on aktif, dan pembayaran terakhir tenant.</p>
          </div>
        </div>
        <button
          type="button"
          onClick={loadData}
          className="min-h-[44px] inline-flex items-center justify-center gap-2 px-3.5 py-2 text-xs sm:text-sm font-semibold rounded-lg border border-slate-200 text-slate-700 hover:bg-slate-50 shrink-0 cursor-pointer w-fit"
        >
          <RefreshCw className="w-4 h-4" /> Muat Ulang
        </button>
      </div>

      <div className="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div className="p-3 sm:p-4 border-b border-slate-200">
          <div className="relative max-w-sm">
            <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
            <input
              type="text"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder="Cari nama tenant atau paket..."
              className="w-full min-h-[44px] pl-9 pr-3 py-2 border border-slate-300 rounded-lg text-sm"
            />
          </div>
        </div>

        {/* Mobile Compact Subscription List (< 768px) */}
        <div className="md:hidden divide-y divide-slate-100">
          {loading ? (
            <div className="px-4 py-10 text-center text-xs text-slate-500">Memuat subscription tenant...</div>
          ) : filtered.length === 0 ? (
            <div className="px-4 py-10 text-center text-xs text-slate-400">Tidak ada subscription yang cocok.</div>
          ) : (
            filtered.map((r) => (
              <div key={r.tenant_id} className="p-3.5 space-y-2 text-xs">
                <div className="flex items-start justify-between gap-2">
                  <div className="min-w-0 flex-1">
                    <div className="text-[13px] font-bold text-slate-900 truncate">{r.tenant_name}</div>
                    <div className="text-[11px] text-slate-500">ID #{r.tenant_id} · Toko: {r.tenant_status}</div>
                  </div>
                  <span className={`px-2 py-0.5 rounded-full text-[10px] font-semibold uppercase shrink-0 ${
                    r.subscription_status === 'active' ? 'bg-emerald-100 text-emerald-800'
                      : r.subscription_status === 'trial' ? 'bg-sky-100 text-sky-800'
                      : 'bg-rose-100 text-rose-800'
                  }`}>
                    {r.subscription_status}
                  </span>
                </div>

                <div className="grid grid-cols-2 gap-2 bg-slate-50 rounded-xl p-2.5 border border-slate-100 tabular-nums">
                  <div className="min-w-0">
                    <div className="text-[10px] font-bold uppercase text-slate-400">Paket &amp; Add-on</div>
                    <div className="font-bold text-teal-700 truncate">{r.plan_code || 'Belum ada'}</div>
                    <div className="text-[11px] text-slate-600">{r.active_addons_count} add-on aktif</div>
                  </div>
                  <div className="text-right min-w-0">
                    <div className="text-[10px] font-bold uppercase text-slate-400">Periode</div>
                    <div className="text-[11px] text-slate-700">{r.start_date ? r.start_date.slice(0, 10) : '—'}</div>
                    <div className="text-[11px] text-slate-500">s/d {r.end_date ? r.end_date.slice(0, 10) : '—'}</div>
                  </div>
                </div>

                <div className="flex items-center justify-between gap-2 pt-0.5">
                  <div className="min-w-0 flex-1 text-[11px] tabular-nums">
                    {r.last_invoice ? (
                      <div className="truncate">
                        <span className="font-mono text-slate-800">{r.last_invoice.invoice_number}</span> ·{' '}
                        <strong>Rp {Math.round(r.last_invoice.total_payable).toLocaleString('id-ID')}</strong>
                      </div>
                    ) : (
                      <span className="text-slate-400">Belum ada invoice</span>
                    )}
                  </div>
                  <button
                    type="button"
                    onClick={() => {
                      sessionStorage.setItem('salampos_inspector_tenant_id', String(r.tenant_id));
                      setActivePlatformTab('entitlements');
                      setHashRoute('platform', 'entitlements');
                    }}
                    className="min-h-[44px] inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-lg bg-teal-50 text-teal-700 border border-teal-200 hover:bg-teal-100 shrink-0 cursor-pointer"
                  >
                    <KeyRound className="w-3.5 h-3.5" /> Entitlement
                  </button>
                </div>
              </div>
            ))
          )}
        </div>

        <div className="hidden md:block overflow-x-auto">
          <table className="w-full text-sm text-left">
            <thead className="bg-slate-50 text-slate-600 text-xs uppercase border-b border-slate-200">
              <tr>
                <th className="px-4 py-3">Tenant</th>
                <th className="px-4 py-3">Paket Aktif</th>
                <th className="px-4 py-3">Status</th>
                <th className="px-4 py-3">Periode & Grace</th>
                <th className="px-4 py-3 text-center">Add-on Aktif</th>
                <th className="px-4 py-3">Pembayaran Terakhir</th>
                <th className="px-4 py-3 text-right">Inspector</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {loading ? (
                <tr><td colSpan={7} className="px-4 py-10 text-center text-slate-500">Memuat subscription tenant...</td></tr>
              ) : filtered.map((r) => (
                <tr key={r.tenant_id} className="hover:bg-slate-50">
                  <td className="px-4 py-3">
                    <div className="font-semibold text-slate-900">{r.tenant_name}</div>
                    <div className="text-xs text-slate-500">ID #{r.tenant_id} · Status toko: {r.tenant_status}</div>
                  </td>
                  <td className="px-4 py-3">
                    {r.plan_code ? (
                      <>
                        <div className="font-bold text-teal-700 text-xs">{r.plan_code}</div>
                        <div className="text-xs text-slate-600">{r.plan_name}</div>
                      </>
                    ) : <span className="text-xs text-slate-400">Belum ada paket</span>}
                  </td>
                  <td className="px-4 py-3">
                    <span className={`px-2 py-0.5 rounded-full text-xs font-semibold uppercase ${
                      r.subscription_status === 'active' ? 'bg-emerald-100 text-emerald-800'
                        : r.subscription_status === 'trial' ? 'bg-sky-100 text-sky-800'
                        : 'bg-rose-100 text-rose-800'
                    }`}>
                      {r.subscription_status}
                    </span>
                  </td>
                  <td className="px-4 py-3 text-xs tabular-nums text-slate-600">
                    <div>Mulai: {r.start_date ? r.start_date.slice(0, 10) : '—'}</div>
                    <div>Akhir: {r.end_date ? r.end_date.slice(0, 10) : '—'} (Grace {r.grace_period_days} hr)</div>
                  </td>
                  <td className="px-4 py-3 text-center font-bold tabular-nums">{r.active_addons_count}</td>
                  <td className="px-4 py-3 text-xs tabular-nums">
                    {r.last_invoice ? (
                      <div>
                        <div className="font-mono text-slate-800">{r.last_invoice.invoice_number}</div>
                        <div className="text-slate-500">{r.last_invoice.status} · Rp {Math.round(r.last_invoice.total_payable).toLocaleString('id-ID')}</div>
                      </div>
                    ) : <span className="text-slate-400">—</span>}
                  </td>
                  <td className="px-4 py-3 text-right">
                    <button
                      type="button"
                      onClick={() => {
                        sessionStorage.setItem('salampos_inspector_tenant_id', String(r.tenant_id));
                        setActivePlatformTab('entitlements');
                        setHashRoute('platform', 'entitlements');
                      }}
                      className="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold rounded-lg bg-teal-50 text-teal-700 border border-teal-200 hover:bg-teal-100"
                    >
                      <KeyRound className="w-3.5 h-3.5" /> Entitlement
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  );
};
