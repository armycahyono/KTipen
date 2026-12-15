import React, { useEffect, useState } from 'react';
import { apiClient } from '../../services/api/apiClient';
import {
  Cpu,
  Database,
  RefreshCw,
  Server,
  CheckCircle2,
  AlertCircle,
  HardDrive,
  MemoryStick,
  Box,
} from 'lucide-react';

interface ServerResources {
  hostname: string;
  os: string;
  is_container: boolean;
  environment_label: string;
  cpu: {
    cores: number;
    usage_percent: number | null;
    load_1m: number | null;
    load_5m: number | null;
    load_15m: number | null;
  };
  memory: {
    total_bytes: number;
    used_bytes: number;
    free_bytes: number;
    usage_percent: number | null;
    source: string;
  };
  disk: {
    path: string;
    total_bytes: number;
    used_bytes: number;
    free_bytes: number;
    usage_percent: number | null;
  };
  php_memory_limit: string;
  php_memory_usage_bytes: number;
  collected_at: string;
}

interface HealthData {
  db_status: string;
  db_latency_ms: number;
  php_version: string;
  laravel_version: string;
  app_env: string;
  pending_jobs_count: number;
  failed_jobs_count: number;
  failed_jobs: Array<{
    id: number;
    uuid: string;
    queue: string;
    failed_at: string;
    excerpt: string;
  }>;
  server_resources?: ServerResources;
}

const formatBytesGb = (bytes: number): string => {
  if (!bytes || bytes <= 0) return '0 GB';
  const gb = bytes / (1024 * 1024 * 1024);
  if (gb >= 1) {
    return `${gb.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} GB`;
  }
  const mb = bytes / (1024 * 1024);
  return `${mb.toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 0 })} MB`;
};

const barColor = (pct: number | null): string => {
  if (pct === null) return 'bg-slate-300';
  if (pct >= 90) return 'bg-rose-500';
  if (pct >= 70) return 'bg-amber-500';
  return 'bg-[#0D9488]';
};

const textTone = (pct: number | null): string => {
  if (pct === null) return 'text-slate-700';
  if (pct >= 90) return 'text-rose-700';
  if (pct >= 70) return 'text-amber-700';
  return 'text-teal-800';
};

export const PlatformHealthScreen: React.FC = () => {
  const [health, setHealth] = useState<HealthData | null>(null);
  const [loading, setLoading] = useState(true);

  const loadHealth = async () => {
    setLoading(true);
    try {
      const res: any = await apiClient.get('/platform/health');
      const payload = res?.data?.db_status ? res.data : res?.data?.data;
      if (payload) setHealth(payload);
    } catch {
      // ignore
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadHealth();
  }, []);

  return (
    <div className="space-y-6 animate-fade-in">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-black text-slate-800 tracking-tight flex items-center space-x-2">
            <Server className="w-6 h-6 text-[#0D9488]" />
            <span>Kesehatan Sistem, Database & Antrean</span>
          </h1>
          <p className="text-xs text-slate-500 mt-1">
            Pemantauan latensi database MySQL, antrean background job, dan lingkungan runtime server SalamPOS.
          </p>
        </div>

        <button
          type="button"
          onClick={loadHealth}
          disabled={loading}
          className="min-h-[44px] px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 rounded-xl text-xs font-bold flex items-center justify-center space-x-1.5 cursor-pointer w-full sm:w-fit"
        >
          <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin' : ''}`} />
          <span>Cek Ulang</span>
        </button>
      </div>

      <div className="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
        <div className="bg-white p-3.5 sm:p-5 rounded-2xl border border-slate-200 shadow-xs">
          <div className="flex items-center justify-between gap-1">
            <span className="text-[11px] sm:text-xs font-bold uppercase text-slate-400">Database MySQL</span>
            <Database className="w-4 h-4 text-teal-600 shrink-0" />
          </div>
          <h2 className="text-lg sm:text-2xl font-black text-emerald-700 mt-1.5 sm:mt-2 flex items-center space-x-1.5">
            <CheckCircle2 className="w-4 h-4 sm:w-5 sm:h-5 shrink-0" />
            <span>{health?.db_status === 'healthy' ? 'Sehat' : 'Memeriksa...'}</span>
          </h2>
          <p className="text-[11px] sm:text-xs text-slate-500 mt-1 tabular-nums">
            Latensi query: {health?.db_latency_ms ?? 0} ms
          </p>
        </div>

        <div className="bg-white p-3.5 sm:p-5 rounded-2xl border border-slate-200 shadow-xs">
          <div className="flex items-center justify-between gap-1">
            <span className="text-[11px] sm:text-xs font-bold uppercase text-slate-400">Runtime Backend</span>
            <Cpu className="w-4 h-4 text-indigo-600 shrink-0" />
          </div>
          <h2 className="text-lg sm:text-2xl font-black text-slate-800 mt-1.5 sm:mt-2 truncate">PHP {health?.php_version ?? '-'}</h2>
          <p className="text-[11px] sm:text-xs text-slate-500 mt-1 truncate">
            Laravel v{health?.laravel_version ?? '-'} ({health?.app_env ?? 'local'})
          </p>
        </div>

        <div className="bg-white p-3.5 sm:p-5 rounded-2xl border border-slate-200 shadow-xs">
          <span className="text-[11px] sm:text-xs font-bold uppercase text-slate-400">Antrean Aktif (Jobs)</span>
          <h2 className="text-lg sm:text-2xl font-black text-slate-800 mt-1.5 sm:mt-2 tabular-nums">
            {(health?.pending_jobs_count ?? 0).toLocaleString('id-ID')} Job
          </h2>
          <p className="text-[11px] sm:text-xs text-slate-500 mt-1">Menunggu eksekusi worker</p>
        </div>

        <div className="bg-white p-3.5 sm:p-5 rounded-2xl border border-slate-200 shadow-xs">
          <span className="text-[11px] sm:text-xs font-bold uppercase text-slate-400">Antrean Gagal (Failed)</span>
          <h2
            className={`text-lg sm:text-2xl font-black mt-1.5 sm:mt-2 tabular-nums ${
              (health?.failed_jobs_count ?? 0) > 0 ? 'text-rose-700' : 'text-emerald-700'
            }`}
          >
            {(health?.failed_jobs_count ?? 0).toLocaleString('id-ID')} Error
          </h2>
          <p className="text-[11px] sm:text-xs text-slate-500 mt-1">Dari tabel failed_jobs</p>
        </div>
      </div>

      {/* Infrastruktur Container / Server (CPU, Memory, Bootdisk) */}
      {health?.server_resources && (() => {
        const sr = health.server_resources;
        const cpuPct = sr.cpu.usage_percent;
        const memPct = sr.memory.usage_percent;
        const diskPct = sr.disk.usage_percent;
        const memLabel: Record<string, string> = {
          cgroup_v2: 'Container cgroup v2',
          cgroup_v1: 'Container cgroup v1',
          proc_meminfo: 'Host Linux (/proc/meminfo)',
          wmic_os: 'Host Windows RAM',
          unavailable: 'Tidak tersedia',
        };

        return (
          <div className="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 space-y-4">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 pb-3">
              <div>
                <h3 className="text-sm font-black text-slate-800 flex items-center space-x-2">
                  <Box className="w-4 h-4 text-[#0D9488]" />
                  <span>Resource Server &amp; Container Aplikasi</span>
                </h3>
                <p className="text-xs text-slate-500 mt-0.5">
                  Host: <strong className="font-mono text-slate-700">{sr.hostname}</strong> · OS: {sr.os} · PHP Memory Limit: <strong className="font-mono">{sr.php_memory_limit}</strong>
                </p>
              </div>
              <span
                className={`px-3 py-1 rounded-full text-[11px] font-bold border w-fit ${
                  sr.is_container
                    ? 'bg-teal-50 text-teal-800 border-teal-200'
                    : 'bg-slate-100 text-slate-700 border-slate-200'
                }`}
              >
                {sr.environment_label}
              </span>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
              {/* CPU */}
              <div className="p-4 bg-slate-50 rounded-2xl border border-slate-200 space-y-2.5">
                <div className="flex items-center justify-between">
                  <span className="text-xs font-bold text-slate-700 flex items-center space-x-1.5">
                    <Cpu className="w-4 h-4 text-[#0D9488]" />
                    <span>CPU Utilization</span>
                  </span>
                  <span className="text-[11px] font-bold text-slate-500 tabular-nums">
                    {sr.cpu.cores.toLocaleString('id-ID')} vCPU / Core
                  </span>
                </div>
                <div className="flex items-baseline justify-between">
                  <span className={`text-2xl font-black tabular-nums ${textTone(cpuPct)}`}>
                    {cpuPct !== null ? `${cpuPct.toLocaleString('id-ID')}%` : '-'}
                  </span>
                  {sr.cpu.load_1m !== null && (
                    <span className="text-[11px] font-mono text-slate-500 tabular-nums">
                      Load: {sr.cpu.load_1m} / {sr.cpu.load_5m} / {sr.cpu.load_15m}
                    </span>
                  )}
                </div>
                <div className="w-full h-2.5 bg-slate-200 rounded-full overflow-hidden">
                  <div
                    className={`h-full rounded-full transition-all ${barColor(cpuPct)}`}
                    style={{ width: `${Math.min(100, Math.max(2, cpuPct ?? 0))}%` }}
                  />
                </div>
              </div>

              {/* Memory */}
              <div className="p-4 bg-slate-50 rounded-2xl border border-slate-200 space-y-2.5">
                <div className="flex items-center justify-between">
                  <span className="text-xs font-bold text-slate-700 flex items-center space-x-1.5">
                    <MemoryStick className="w-4 h-4 text-[#0D9488]" />
                    <span>Memory (RAM)</span>
                  </span>
                  <span className="text-[10px] font-semibold text-slate-500">
                    {memLabel[sr.memory.source] || sr.memory.source}
                  </span>
                </div>
                <div className="flex items-baseline justify-between gap-2">
                  <span className={`text-2xl font-black tabular-nums ${textTone(memPct)}`}>
                    {memPct !== null ? `${memPct.toLocaleString('id-ID')}%` : '-'}
                  </span>
                  <span className="text-[11px] font-bold text-slate-600 tabular-nums text-right">
                    {formatBytesGb(sr.memory.used_bytes)} / {formatBytesGb(sr.memory.total_bytes)}
                  </span>
                </div>
                <div className="w-full h-2.5 bg-slate-200 rounded-full overflow-hidden">
                  <div
                    className={`h-full rounded-full transition-all ${barColor(memPct)}`}
                    style={{ width: `${Math.min(100, Math.max(2, memPct ?? 0))}%` }}
                  />
                </div>
                <p className="text-[11px] text-slate-500 tabular-nums">
                  Tersedia: <strong>{formatBytesGb(sr.memory.free_bytes)}</strong> · Proses PHP:{' '}
                  <strong>{formatBytesGb(sr.php_memory_usage_bytes)}</strong>
                </p>
              </div>

              {/* Bootdisk / Storage */}
              <div className="p-4 bg-slate-50 rounded-2xl border border-slate-200 space-y-2.5">
                <div className="flex items-center justify-between">
                  <span className="text-xs font-bold text-slate-700 flex items-center space-x-1.5">
                    <HardDrive className="w-4 h-4 text-[#0D9488]" />
                    <span>Boot Disk &amp; Storage</span>
                  </span>
                  <span className="text-[10px] font-mono text-slate-400 truncate max-w-[140px]" title={sr.disk.path}>
                    {sr.disk.path}
                  </span>
                </div>
                <div className="flex items-baseline justify-between gap-2">
                  <span className={`text-2xl font-black tabular-nums ${textTone(diskPct)}`}>
                    {diskPct !== null ? `${diskPct.toLocaleString('id-ID')}%` : '-'}
                  </span>
                  <span className="text-[11px] font-bold text-slate-600 tabular-nums text-right">
                    {formatBytesGb(sr.disk.used_bytes)} / {formatBytesGb(sr.disk.total_bytes)}
                  </span>
                </div>
                <div className="w-full h-2.5 bg-slate-200 rounded-full overflow-hidden">
                  <div
                    className={`h-full rounded-full transition-all ${barColor(diskPct)}`}
                    style={{ width: `${Math.min(100, Math.max(2, diskPct ?? 0))}%` }}
                  />
                </div>
                <p className="text-[11px] text-slate-500 tabular-nums">
                  Sisa Ruang Kosong: <strong>{formatBytesGb(sr.disk.free_bytes)}</strong>
                </p>
              </div>
            </div>
          </div>
        );
      })()}

      <div className="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div className="p-4 border-b border-slate-100 flex items-center justify-between">
          <h3 className="text-sm font-bold text-slate-800">Daftar Job Gagal Terbaru</h3>
        </div>
        {(health?.failed_jobs ?? []).length === 0 ? (
          <div className="p-8 text-center text-xs text-slate-400 flex flex-col items-center">
            <CheckCircle2 className="w-6 h-6 text-emerald-500 mb-1.5" />
            <span>Tidak ada antrean job yang gagal. Seluruh background process berjalan normal.</span>
          </div>
        ) : (
          <div className="divide-y divide-slate-100 text-xs">
            {health?.failed_jobs.map((job) => (
              <div key={job.id} className="p-4 flex items-start space-x-3">
                <AlertCircle className="w-4 h-4 text-rose-600 mt-0.5 shrink-0" />
                <div className="min-w-0">
                  <p className="font-mono font-bold text-slate-800 break-all">
                    [{job.queue}] {job.uuid}
                  </p>
                  <p className="text-rose-700 mt-0.5 break-words">{job.excerpt}</p>
                  <p className="text-[10px] text-slate-400 mt-1">{job.failed_at}</p>
                </div>
              </div>
            ))}
          </div>
        )}
      </div>
    </div>
  );
};
