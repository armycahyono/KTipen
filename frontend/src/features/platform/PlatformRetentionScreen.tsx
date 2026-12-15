import React, { useEffect, useState } from 'react';
import { apiClient } from '../../services/api/apiClient';
import { Activity, AlertTriangle, CheckCircle2, RefreshCw, TrendingUp } from 'lucide-react';

interface RetentionTenant {
  id: number;
  name: string;
  business_code: string | null;
  status: string;
  last_sale_at: string | null;
  last_activity_at: string | null;
  last_activity_label: string | null;
  sales_30d: number;
  gmv_30d: number;
  risk_status: 'healthy' | 'at_risk';
}

export const PlatformRetentionScreen: React.FC = () => {
  const [summary, setSummary] = useState({
    total_tenants: 0,
    healthy_tenants: 0,
    at_risk_tenants: 0,
    trial_tenants: 0,
    paid_tenants: 0,
    retention_rate: 100,
  });
  const [tenants, setTenants] = useState<RetentionTenant[]>([]);
  const [loading, setLoading] = useState(true);

  const loadRetention = async () => {
    setLoading(true);
    try {
      const res: any = await apiClient.get('/platform/retention');
      const payload = res?.data?.summary ? res.data : res?.data?.data;
      if (payload) {
        setSummary(payload.summary);
        setTenants(payload.tenants ?? []);
      }
    } catch {
      // ignore
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadRetention();
  }, []);

  return (
    <div className="space-y-4 sm:space-y-6 animate-fade-in">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div className="min-w-0">
          <h1 className="text-lg sm:text-xl lg:text-2xl font-black text-slate-800 tracking-tight flex items-center space-x-2">
            <TrendingUp className="w-5 h-5 sm:w-6 sm:h-6 text-[#0D9488] shrink-0" />
            <span>Analitik Retensi &amp; Deteksi Churn Tenant</span>
          </h1>
          <p className="text-xs text-slate-500 mt-0.5 sm:mt-1">
            Mendeteksi toko yang tidak bertransaksi dalam 14 hari terakhir agar tim CS dapat melakukan tindak lanjut proaktif.
          </p>
        </div>

        <button
          type="button"
          onClick={loadRetention}
          disabled={loading}
          className="min-h-[44px] px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 rounded-xl text-xs font-bold flex items-center space-x-1.5 cursor-pointer w-fit shrink-0"
        >
          <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin' : ''}`} />
          <span>Segarkan</span>
        </button>
      </div>

      {/* KPI Summary */}
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-4">
        <div className="bg-white p-3.5 sm:p-5 rounded-2xl border border-slate-200 shadow-xs min-w-0">
          <p className="text-[11px] sm:text-xs font-bold uppercase text-slate-400 leading-tight">Retensi Aktif</p>
          <h2 className="text-lg sm:text-2xl font-black text-teal-700 mt-1.5 sm:mt-2 tabular-nums">{summary.retention_rate}%</h2>
          <p className="text-[11px] sm:text-xs text-slate-500 mt-1 tabular-nums">
            {summary.healthy_tenants} dari {summary.total_tenants} tenant aktif
          </p>
        </div>
        <div className="bg-white p-3.5 sm:p-5 rounded-2xl border border-slate-200 shadow-xs min-w-0">
          <p className="text-[11px] sm:text-xs font-bold uppercase text-slate-400 leading-tight">Tenant Sehat (14H)</p>
          <h2 className="text-lg sm:text-2xl font-black text-emerald-700 mt-1.5 sm:mt-2 tabular-nums">{summary.healthy_tenants} Toko</h2>
          <p className="text-[11px] sm:text-xs text-slate-500 mt-1">Transaksi POS 14 hari terakhir</p>
        </div>
        <div className="bg-white p-3.5 sm:p-5 rounded-2xl border border-slate-200 shadow-xs min-w-0">
          <p className="text-[11px] sm:text-xs font-bold uppercase text-slate-400 leading-tight">Berisiko (At-Risk)</p>
          <h2 className="text-lg sm:text-2xl font-black text-rose-700 mt-1.5 sm:mt-2 tabular-nums">{summary.at_risk_tenants} Toko</h2>
          <p className="text-[11px] sm:text-xs text-slate-500 mt-1">Tidak ada transaksi &gt; 14 hari</p>
        </div>
        <div className="bg-white p-3.5 sm:p-5 rounded-2xl border border-slate-200 shadow-xs min-w-0">
          <p className="text-[11px] sm:text-xs font-bold uppercase text-slate-400 leading-tight">Status Langganan</p>
          <h2 className="text-lg sm:text-2xl font-black text-slate-800 mt-1.5 sm:mt-2 tabular-nums truncate">
            {summary.paid_tenants} Berbayar
          </h2>
          <p className="text-[11px] sm:text-xs text-slate-500 mt-1 tabular-nums">{summary.trial_tenants} uji coba</p>
        </div>
      </div>

      {/* Retention List (Mobile) & Table (Tablet/Desktop) */}
      <div className="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div className="md:hidden divide-y divide-slate-100">
          {tenants.map((t) => (
            <div key={t.id} className="px-4 py-3 space-y-1.5">
              <div className="flex items-start justify-between gap-2">
                <div className="min-w-0 flex-1">
                  <p className="text-xs font-bold text-slate-800 truncate">{t.name}</p>
                  <p className="text-[11px] font-mono text-teal-700">{t.business_code || '-'}</p>
                </div>
                {t.risk_status === 'healthy' ? (
                  <span className="inline-flex items-center space-x-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 shrink-0">
                    <CheckCircle2 className="w-3 h-3" />
                    <span>Aktif Sehat</span>
                  </span>
                ) : (
                  <span className="inline-flex items-center space-x-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200 shrink-0">
                    <AlertTriangle className="w-3 h-3" />
                    <span>Perlu Follow-Up</span>
                  </span>
                )}
              </div>
              <div className="flex items-center justify-between gap-2 text-[11px] tabular-nums">
                <span className="text-slate-600 font-semibold">
                  {t.sales_30d.toLocaleString('id-ID')} Tx ·{' '}
                  <strong className="text-slate-900">Rp {Math.round(t.gmv_30d).toLocaleString('id-ID')}</strong>
                </span>
                <span className="text-[10px] text-teal-700 font-semibold truncate">
                  {t.last_activity_label || 'Belum ada aktivitas'}
                </span>
              </div>
            </div>
          ))}
          {!loading && tenants.length === 0 && (
            <div className="py-8 text-center text-xs text-slate-400">
              <Activity className="w-5 h-5 mx-auto mb-1 opacity-40" />
              Belum ada data tenant.
            </div>
          )}
        </div>

        <div className="hidden md:block overflow-x-auto">
          <table className="w-full text-left border-collapse text-xs">
            <thead>
              <tr className="bg-slate-50/80 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                <th className="py-3.5 px-4">Organisasi Tenant</th>
                <th className="py-3.5 px-4 text-right">Transaksi (30 Hari)</th>
                <th className="py-3.5 px-4 text-right">GMV (30 Hari)</th>
                <th className="py-3.5 px-4">Transaksi Terakhir</th>
                <th className="py-3.5 px-4">Aktivitas Terakhir</th>
                <th className="py-3.5 px-4 text-center">Kesehatan Retensi</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {tenants.map((t) => (
                <tr key={t.id} className="hover:bg-slate-50/70">
                  <td className="py-3.5 px-4">
                    <p className="font-bold text-slate-800">{t.name}</p>
                    <p className="text-[11px] font-mono text-teal-700">{t.business_code || '-'}</p>
                  </td>
                  <td className="py-3.5 px-4 text-right font-bold text-slate-800 tabular-nums">
                    {t.sales_30d.toLocaleString('id-ID')} Tx
                  </td>
                  <td className="py-3.5 px-4 text-right font-black text-slate-900 tabular-nums">
                    Rp {Math.round(t.gmv_30d).toLocaleString('id-ID')}
                  </td>
                  <td className="py-3.5 px-4 text-slate-500 tabular-nums">
                    {t.last_sale_at ? new Date(t.last_sale_at).toLocaleString('id-ID') : 'Belum pernah transaksi'}
                  </td>
                  <td className="py-3.5 px-4 tabular-nums">
                    <p className="font-semibold text-slate-700">
                      {t.last_activity_at ? new Date(t.last_activity_at).toLocaleString('id-ID') : '-'}
                    </p>
                    <p className="text-[10px] text-teal-700 font-semibold">
                      {t.last_activity_label || 'Belum ada aktivitas'}
                    </p>
                  </td>
                  <td className="py-3.5 px-4 text-center">
                    {t.risk_status === 'healthy' ? (
                      <span className="inline-flex items-center space-x-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                        <CheckCircle2 className="w-3 h-3" />
                        <span>Aktif Sehat</span>
                      </span>
                    ) : (
                      <span className="inline-flex items-center space-x-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                        <AlertTriangle className="w-3 h-3" />
                        <span>Perlu Follow-Up</span>
                      </span>
                    )}
                  </td>
                </tr>
              ))}
              {!loading && tenants.length === 0 && (
                <tr>
                  <td colSpan={6} className="py-8 text-center text-slate-400">
                    <Activity className="w-5 h-5 mx-auto mb-1 opacity-40" />
                    Belum ada data tenant.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  );
};
