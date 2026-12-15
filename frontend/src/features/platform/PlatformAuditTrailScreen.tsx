import React, { useEffect, useState } from 'react';
import { apiClient } from '../../services/api/apiClient';
import { ShieldCheck, Search, RefreshCw } from 'lucide-react';

interface AuditLogItem {
  id: string;
  actor_name: string;
  action: string;
  module: string;
  description: string;
  ip_address: string;
  created_at: string;
}

export const PlatformAuditTrailScreen: React.FC = () => {
  const [auditLogs, setAuditLogs] = useState<AuditLogItem[]>([]);
  const [search, setSearch] = useState('');
  const [loading, setLoading] = useState(true);

  const loadLogs = async (query = search) => {
    setLoading(true);
    try {
      const res: any = await apiClient.get('/platform/console-audit', {
        params: query ? { search: query } : undefined,
      });
      const list = Array.isArray(res?.data) ? res.data : (res?.data?.data ?? []);
      setAuditLogs(list);
    } catch {
      // ignore
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadLogs('');
  }, []);

  return (
    <div className="space-y-6 animate-fade-in">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-black text-slate-800 tracking-tight flex items-center space-x-2">
            <ShieldCheck className="w-6 h-6 text-[#0D9488]" />
            <span>Audit Trail & Log Keamanan Platform</span>
          </h1>
          <p className="text-xs text-slate-500 mt-1">
            Catatan permanen (append-only logs) seluruh tindakan Super Admin, perubahan paket, dan aktivitas keamanan.
          </p>
        </div>

        <button
          type="button"
          onClick={() => loadLogs(search)}
          disabled={loading}
          className="min-h-[44px] px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 rounded-xl text-xs font-bold flex items-center justify-center space-x-1.5 cursor-pointer w-full sm:w-fit"
        >
          <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin' : ''}`} />
          <span>Segarkan Log</span>
        </button>
      </div>

      <div className="bg-white p-3.5 sm:p-4 rounded-2xl border border-slate-200 shadow-xs flex flex-col sm:flex-row sm:items-center gap-2.5 sm:gap-3">
        <div className="relative flex-1 sm:max-w-md">
          <Search className="w-4 h-4 text-slate-400 absolute left-3.5 top-3.5 pointer-events-none" />
          <input
            type="text"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            onKeyDown={(e) => e.key === 'Enter' && loadLogs(search)}
            placeholder="Cari aksi, pelaku, atau deskripsi..."
            className="w-full min-h-[44px] pl-10 pr-4 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-teal-500 focus:bg-white outline-none"
          />
        </div>
        <button
          type="button"
          onClick={() => loadLogs(search)}
          className="min-h-[44px] w-full sm:w-auto px-4 py-2 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-bold cursor-pointer"
        >
          Cari
        </button>
      </div>

      <div className="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        {/* Mobile Compact Audit List */}
        <div className="md:hidden divide-y divide-slate-100">
          {!loading && auditLogs.length === 0 ? (
            <div className="py-8 px-4 text-center text-xs text-slate-400">
              Belum ada catatan aktivitas yang sesuai.
            </div>
          ) : (
            auditLogs.map((log) => (
              <div key={log.id} className="p-3.5 space-y-1.5">
                <div className="flex items-start justify-between gap-2">
                  <span className="px-2 py-0.5 rounded font-mono font-bold text-[10px] bg-slate-100 text-slate-700 break-all">
                    {log.action}
                  </span>
                  <span className="font-mono text-[10px] text-slate-500 tabular-nums shrink-0">
                    {log.created_at ? new Date(log.created_at).toLocaleString('id-ID') : '-'}
                  </span>
                </div>
                <p className="text-xs text-slate-700 font-medium break-words">{log.description}</p>
                <div className="flex items-center justify-between gap-2 text-[11px] text-slate-500">
                  <span className="font-bold text-slate-800 truncate">{log.actor_name}</span>
                  <span className="font-mono text-slate-400 shrink-0">{log.ip_address}</span>
                </div>
              </div>
            ))
          )}
        </div>

        {/* Desktop Table */}
        <div className="hidden md:block overflow-x-auto">
          <table className="w-full text-left border-collapse">
            <thead>
              <tr className="bg-slate-50/80 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                <th className="py-3.5 px-4">Waktu</th>
                <th className="py-3.5 px-4">Pelaku (Actor)</th>
                <th className="py-3.5 px-4">Jenis Aksi</th>
                <th className="py-3.5 px-4">Deskripsi Aktivitas</th>
                <th className="py-3.5 px-4">Alamat IP</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100 text-xs">
              {!loading && auditLogs.length === 0 && (
                <tr>
                  <td colSpan={5} className="py-8 text-center text-slate-400">
                    Belum ada catatan aktivitas yang sesuai.
                  </td>
                </tr>
              )}
              {auditLogs.map((log) => (
                <tr key={log.id} className="hover:bg-slate-50/70 transition-colors">
                  <td className="py-3.5 px-4 font-mono text-[11px] text-slate-500 whitespace-nowrap tabular-nums">
                    {log.created_at ? new Date(log.created_at).toLocaleString('id-ID') : '-'}
                  </td>
                  <td className="py-3.5 px-4 font-bold text-slate-800 whitespace-nowrap">
                    {log.actor_name}
                  </td>
                  <td className="py-3.5 px-4 whitespace-nowrap">
                    <span className="px-2 py-0.5 rounded font-mono font-bold text-[10px] bg-slate-100 text-slate-700">
                      {log.action}
                    </span>
                  </td>
                  <td className="py-3.5 px-4 text-slate-700 font-medium">{log.description}</td>
                  <td className="py-3.5 px-4 font-mono text-slate-400 text-[11px] whitespace-nowrap">
                    {log.ip_address}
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
