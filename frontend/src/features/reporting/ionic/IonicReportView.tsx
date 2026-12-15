import React, { useCallback, useEffect, useState } from 'react';
import {
  IonButton,
  IonCard,
  IonCardContent,
  IonContent,
  IonItem,
  IonLabel,
  IonList,
  IonRefresher,
  IonRefresherContent,
  IonSegment,
  IonSegmentButton,
  IonSpinner,
} from '@ionic/react';
import { apiClient } from '../../../services/api/apiClient';
import { usePosStore } from '../../../stores/usePosStore';
import { useExperience } from '../../../hooks/useExperience';

type QuickReportGroup = 'sales' | 'inventory' | 'finance';

const GROUP_DEFAULT_REPORT: Record<QuickReportGroup, string> = {
  sales: 'sales_summary',
  inventory: 'inventory_valuation',
  finance: 'finance_pnl',
};

/**
 * Ringkasan Pusat Laporan versi Ionic untuk HP & Tablet.
 * Menggunakan endpoint /reporting/center yang sama dengan Desktop.
 */
export const IonicReportView: React.FC = () => {
  const { activeBranchId } = usePosStore();
  const { hasFeature } = useExperience();
  const canFinanceReport = hasFeature('accounting.profit_loss');
  const [group, setGroup] = useState<QuickReportGroup>('sales');
  const [payload, setPayload] = useState<any | null>(null);
  const [isLoading, setIsLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const loadReport = useCallback(async () => {
    setError(null);
    try {
      const today = new Date().toISOString().slice(0, 10);
      const params: Record<string, any> = {
        group,
        report: GROUP_DEFAULT_REPORT[group],
        start_date: today,
        end_date: today,
      };
      if (activeBranchId && activeBranchId > 0) {
        params.branch_id = activeBranchId;
      }
      const res: any = await apiClient.get('/reporting/center', { params });
      setPayload(res?.data ?? res);
    } catch (e: any) {
      setError(e?.message || 'Gagal memuat laporan.');
    } finally {
      setIsLoading(false);
    }
  }, [group, activeBranchId]);

  useEffect(() => {
    setIsLoading(true);
    void loadReport();
  }, [loadReport]);

  const handleRefresh = async (event: CustomEvent) => {
    await loadReport();
    event.detail.complete();
  };

  const formatKpi = (value: number, format: string) => {
    if (format === 'currency') return `Rp ${Number(value || 0).toLocaleString('id-ID')}`;
    if (format === 'percent') return `${Number(value || 0).toFixed(1)}%`;
    return Number(value || 0).toLocaleString('id-ID');
  };

  const kpis: any[] = Array.isArray(payload?.kpis) ? payload.kpis : [];
  const columns: any[] = Array.isArray(payload?.columns) ? payload.columns : [];
  const rows: any[] = Array.isArray(payload?.rows) ? payload.rows : [];

  return (
    <IonContent className="bg-[#f1f5f9] density-standard">
      <IonRefresher slot="fixed" onIonRefresh={handleRefresh}>
        <IonRefresherContent pullingText="Tarik untuk memperbarui" refreshingSpinner="crescent" />
      </IonRefresher>

      <div className="sp-page-container pb-[calc(5.5rem+env(safe-area-inset-bottom,0px))] md:pb-6">
        <div className="flex items-center gap-1.5 overflow-x-auto scrollbar-none pb-0.5">
          {[
            { id: 'sales' as const, label: 'Penjualan' },
            { id: 'inventory' as const, label: 'Stok' },
            ...(canFinanceReport ? [{ id: 'finance' as const, label: 'Keuangan' }] : []),
          ].map((tab) => {
            const isActive = group === tab.id;
            return (
              <button
                key={tab.id}
                type="button"
                onClick={() => setGroup(tab.id)}
                className={`min-h-[32px] px-3 rounded-full text-xs font-bold whitespace-nowrap shrink-0 inline-flex items-center gap-1.5 transition-colors cursor-pointer ${
                  isActive
                    ? 'bg-teal-50 text-[#0F766E] border border-teal-300'
                    : 'bg-white text-slate-600 border border-slate-200'
                }`}
              >
                <span>{tab.label}</span>
              </button>
            );
          })}
        </div>

        {isLoading && !payload ? (
          <div className="h-44 flex flex-col items-center justify-center text-slate-500 gap-2">
            <IonSpinner name="crescent" color="primary" />
            <p className="sp-body font-medium">Menyiapkan laporan...</p>
          </div>
        ) : error ? (
          <div className="sp-card border-rose-200 text-center space-y-2 py-4">
            <p className="sp-body font-semibold text-rose-700">{error}</p>
            <IonButton size="small" color="primary" onClick={() => void loadReport()}>
              Muat Ulang
            </IonButton>
          </div>
        ) : (
          <>
            {payload?.title && (
              <div className="px-0.5">
                <h3 className="sp-section-title">{payload.title}</h3>
                {payload.subtitle && (
                  <p className="sp-secondary mt-0.5">{payload.subtitle}</p>
                )}
              </div>
            )}

            {kpis.length > 0 && (
              <div className="grid grid-cols-2 md:grid-cols-4 gap-2.5">
                {kpis.map((kpi, idx) => (
                  <div key={idx} className="sp-card">
                    <p className="sp-secondary font-semibold uppercase truncate">
                      {kpi.label}
                    </p>
                    <p className="sp-metric text-[#0D9488] mt-1 truncate">
                      {formatKpi(kpi.value, kpi.format)}
                    </p>
                  </div>
                ))}
              </div>
            )}

            <div className="sp-card p-0 overflow-hidden">
              {rows.length === 0 ? (
                <div className="text-center py-8 sp-body text-slate-400">
                  Belum ada data baris laporan pada periode ini.
                </div>
              ) : (
                <div className="divide-y divide-slate-100">
                  {rows.slice(0, 30).map((row, rIdx) => {
                    const primaryCol = columns[0];
                    const valueCol = columns[columns.length - 1];
                    const secondaryCol = columns.length > 2 ? columns[1] : null;
                    return (
                      <div key={rIdx} className="px-3.5 py-2.5 flex items-center justify-between gap-2.5">
                        <div className="min-w-0 flex-1">
                          <h4 className="sp-body font-semibold text-slate-900 truncate">
                            {primaryCol ? String(row[primaryCol.key] ?? '-') : '-'}
                          </h4>
                          {secondaryCol && (
                            <p className="sp-secondary truncate mt-0.5">
                              {secondaryCol.label}: {String(row[secondaryCol.key] ?? '-')}
                            </p>
                          )}
                        </div>
                        {valueCol && valueCol !== primaryCol && (
                          <span className="sp-body font-bold text-[#0F766E] tabular-nums shrink-0">
                            {valueCol.format
                              ? formatKpi(Number(row[valueCol.key] || 0), valueCol.format)
                              : String(row[valueCol.key] ?? '-')}
                          </span>
                        )}
                      </div>
                    );
                  })}
                </div>
              )}
            </div>
          </>
        )}
      </div>
    </IonContent>
  );
};
