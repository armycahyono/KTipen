import React, { useCallback, useEffect, useState } from 'react';
import {
  IonButton,
  IonCard,
  IonCardContent,
  IonCardHeader,
  IonCardTitle,
  IonContent,
  IonIcon,
  IonItem,
  IonLabel,
  IonList,
  IonRefresher,
  IonRefresherContent,
  IonSegment,
  IonSegmentButton,
  IonSpinner,
} from '@ionic/react';
import {
  alertCircleOutline,
  cartOutline,
  trendingUpOutline,
} from 'ionicons/icons';
import {
  dashboardService,
  type ExecutiveDashboardData,
} from '../../../services/api/dashboardService';
import { usePosStore } from '../../../stores/usePosStore';
import { useExperience } from '../../../hooks/useExperience';

interface IonicDashboardViewProps {
  onOpenPos: () => void;
  onNavigateToReport?: () => void;
}

/**
 * Beranda (Executive Dashboard) versi Ionic untuk HP & Tablet.
 * Menggunakan dashboardService yang sama dengan Desktop.
 */
export const IonicDashboardView: React.FC<IonicDashboardViewProps> = ({
  onOpenPos,
  onNavigateToReport,
}) => {
  const { activeBranchId, activeShift } = usePosStore();
  const { mode: experienceMode } = useExperience();
  const isSimpleMode = experienceMode === 'simple';
  const isShiftOpen = Boolean(activeShift && activeShift.status === 'open');

  const [period, setPeriod] = useState<'today' | '7d' | '30d'>('today');
  const [data, setData] = useState<ExecutiveDashboardData | null>(null);
  const [isLoading, setIsLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const loadData = useCallback(async () => {
    setError(null);
    try {
      const res = await dashboardService.getExecutiveDashboard(
        period,
        activeBranchId && activeBranchId > 0 ? activeBranchId : undefined
      );
      setData(res);
    } catch (e: any) {
      setError(e?.message || 'Gagal memuat ringkasan beranda.');
    } finally {
      setIsLoading(false);
    }
  }, [period, activeBranchId]);

  useEffect(() => {
    setIsLoading(true);
    void loadData();
  }, [loadData]);

  const handleRefresh = async (event: CustomEvent) => {
    await loadData();
    event.detail.complete();
  };

  const kpis = data?.kpis;

  return (
    <IonContent className="bg-[#f1f5f9]">
      <IonRefresher slot="fixed" onIonRefresh={handleRefresh}>
        <IonRefresherContent pullingText="Tarik untuk memperbarui" refreshingSpinner="crescent" />
      </IonRefresher>

      <div className="density-standard sp-page-container pb-[calc(5.5rem+env(safe-area-inset-bottom,0px))] md:pb-6">
        {/* Ringkasan Identitas & Akses Cepat */}
        <div className="flex flex-col md:flex-row md:items-center justify-between gap-2.5">
          <div className="flex items-center justify-between gap-2">
            <div>
              <h2 className="sp-page-title text-slate-900">Ringkasan Usaha</h2>
              <div className="flex items-center gap-1.5 mt-0.5">
                <span
                  className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold ${
                    isShiftOpen
                      ? 'bg-emerald-50 text-emerald-700 border border-emerald-200/80'
                      : 'bg-amber-50 text-amber-700 border border-amber-200/80'
                  }`}
                >
                  <span
                    className={`w-1.5 h-1.5 rounded-full ${
                      isShiftOpen ? 'bg-emerald-500' : 'bg-amber-500'
                    }`}
                  />
                  {isShiftOpen ? 'Shift Kasir Aktif' : 'Shift Belum Dibuka'}
                </span>
              </div>
            </div>

            {onNavigateToReport && (
              <button
                type="button"
                onClick={onNavigateToReport}
                className="md:hidden sp-btn-sm px-3 bg-white border border-slate-200 text-[#0F766E] font-semibold active:scale-95 transition-transform shrink-0"
              >
                Laporan
              </button>
            )}
          </div>

          <div className="flex flex-col sm:flex-row sm:items-center gap-2">
            <div className="flex items-center gap-1.5 overflow-x-auto scrollbar-none pb-0.5">
              {[
                { id: 'today' as const, label: 'Hari Ini' },
                { id: '7d' as const, label: '7 Hari' },
                { id: '30d' as const, label: '30 Hari' },
              ].map((opt) => {
                const isActive = period === opt.id;
                return (
                  <button
                    key={opt.id}
                    type="button"
                    onClick={() => setPeriod(opt.id)}
                    className={`min-h-[32px] px-3 rounded-full text-xs font-bold whitespace-nowrap shrink-0 inline-flex items-center gap-1.5 transition-colors cursor-pointer ${
                      isActive
                        ? 'bg-teal-50 text-[#0F766E] border border-teal-300'
                        : 'bg-white text-slate-600 border border-slate-200'
                    }`}
                  >
                    <span>{opt.label}</span>
                  </button>
                );
              })}
            </div>

            <button
              type="button"
              onClick={onOpenPos}
              className="sp-btn-md px-4 bg-gradient-to-r from-[#0D9488] to-[#0F766E] text-white font-semibold flex items-center justify-center gap-2 shadow-sm shadow-teal-900/15 active:scale-[0.98] transition-transform shrink-0"
            >
              <IonIcon icon={cartOutline} className="text-[18px]" />
              <span>Buka Kasir (POS)</span>
            </button>
          </div>
        </div>

        {isLoading && !data ? (
          <div className="h-44 flex flex-col items-center justify-center text-slate-500 gap-2">
            <IonSpinner name="crescent" color="primary" />
            <p className="sp-body font-medium">Memuat ringkasan usaha...</p>
          </div>
        ) : error ? (
          <div className="sp-card border-rose-200 text-center space-y-2 py-4">
            <p className="sp-body font-semibold text-rose-700">{error}</p>
            <IonButton size="small" color="primary" onClick={() => void loadData()}>
              Coba Lagi
            </IonButton>
          </div>
        ) : (
          <>
            {/* KPI Summary Cards — Compact, High Information Density */}
            <div className={`grid gap-2.5 ${isSimpleMode ? 'grid-cols-2' : 'grid-cols-2 md:grid-cols-4'}`}>
              <div className="sp-card">
                <p className="sp-secondary font-semibold uppercase tracking-wide">Omzet Bersih</p>
                <p className="sp-metric text-[#0D9488] mt-1 truncate">
                  Rp {Number(kpis?.net_sales || 0).toLocaleString('id-ID')}
                </p>
                <p className="sp-secondary mt-0.5 tabular-nums truncate">
                  Bruto: Rp {Number(kpis?.gross_sales || 0).toLocaleString('id-ID')}
                </p>
              </div>

              <div className="sp-card">
                <p className="sp-secondary font-semibold uppercase tracking-wide">Transaksi</p>
                <p className="sp-metric text-slate-900 mt-1">
                  {Number(kpis?.total_orders || 0).toLocaleString('id-ID')}
                </p>
                <p className="sp-secondary mt-0.5 tabular-nums truncate">
                  Rata²: Rp {Number(kpis?.average_order_value || 0).toLocaleString('id-ID')}
                </p>
              </div>

              {!isSimpleMode && (
                <>
                  <div className="sp-card">
                    <p className="sp-secondary font-semibold uppercase tracking-wide">Laba Kotor</p>
                    <p className="sp-metric text-emerald-700 mt-1 truncate">
                      Rp {Number(kpis?.gross_profit || 0).toLocaleString('id-ID')}
                    </p>
                    <p className="sp-secondary mt-0.5 tabular-nums">
                      Margin: {Number(kpis?.margin_percent || 0).toFixed(1)}%
                    </p>
                  </div>

                  <div className="sp-card">
                    <p className="sp-secondary font-semibold uppercase tracking-wide">Stok Menipis</p>
                    <p className="sp-metric text-amber-600 mt-1">
                      {Number(data?.low_stock_count ?? data?.low_stock_alerts?.length ?? 0).toLocaleString('id-ID')}
                    </p>
                    <p className="sp-secondary mt-0.5">Item perlu restock</p>
                  </div>
                </>
              )}
            </div>

            {/* Top Products & Low Stock Alerts — 2-col on Tablet */}
            <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
              <div className="sp-card p-0 overflow-hidden">
                <div className="px-3.5 py-2.5 border-b border-slate-100 flex items-center justify-between">
                  <h3 className="sp-section-title flex items-center gap-1.5">
                    <IonIcon icon={trendingUpOutline} className="text-[#0D9488] text-[17px]" />
                    <span>Produk Terlaris</span>
                  </h3>
                  {onNavigateToReport && (
                    <button
                      type="button"
                      onClick={onNavigateToReport}
                      className="text-[12px] font-semibold text-[#0D9488]"
                    >
                      Lihat Laporan
                    </button>
                  )}
                </div>
                {!data?.top_products?.length ? (
                  <p className="px-3.5 py-4 sp-body text-slate-400">
                    Belum ada penjualan pada periode ini.
                  </p>
                ) : (
                  <div className="divide-y divide-slate-100">
                    {data.top_products.slice(0, 5).map((item, idx) => (
                      <div
                        key={item.variant_id}
                        className="px-3.5 py-2 flex items-center justify-between gap-2.5"
                      >
                        <div className="flex items-center gap-2 min-w-0 flex-1">
                          <span className="w-5 h-5 rounded-md bg-teal-50 text-[#0F766E] text-[11px] font-bold flex items-center justify-center shrink-0 tabular-nums">
                            {idx + 1}
                          </span>
                          <div className="min-w-0 flex-1">
                            <p className="sp-body font-semibold text-slate-900 truncate">
                              {item.product_name}
                            </p>
                            <p className="sp-secondary tabular-nums">
                              Terjual {Number(item.quantity_sold).toLocaleString('id-ID')} unit
                            </p>
                          </div>
                        </div>
                        <span className="sp-body font-bold text-[#0F766E] tabular-nums shrink-0">
                          Rp {Number(item.net_sales).toLocaleString('id-ID')}
                        </span>
                      </div>
                    ))}
                  </div>
                )}
              </div>

              <div className="sp-card p-0 overflow-hidden">
                <div className="px-3.5 py-2.5 border-b border-slate-100 flex items-center justify-between">
                  <h3 className="sp-section-title flex items-center gap-1.5">
                    <IonIcon icon={alertCircleOutline} className="text-amber-600 text-[17px]" />
                    <span>Peringatan Stok Menipis</span>
                  </h3>
                  <span className="sp-secondary font-semibold tabular-nums">
                    {data?.low_stock_alerts?.length || 0} item
                  </span>
                </div>
                {!data?.low_stock_alerts?.length ? (
                  <p className="px-3.5 py-4 sp-body text-slate-400">
                    Seluruh stok berada di atas batas aman.
                  </p>
                ) : (
                  <div className="divide-y divide-slate-100">
                    {data.low_stock_alerts.slice(0, 5).map((alert: any, idx: number) => (
                      <div
                        key={`${alert.warehouse_id}-${alert.sku || idx}`}
                        className="px-3.5 py-2 flex items-center justify-between gap-2.5"
                      >
                        <div className="min-w-0 flex-1">
                          <p className="sp-body font-semibold text-slate-900 truncate">
                            {alert.product_name}
                          </p>
                          <p className="sp-secondary truncate">
                            {alert.warehouse_name || 'Gudang'} • {alert.sku || '-'}
                          </p>
                        </div>
                        <span className="px-2 py-0.5 rounded-full bg-rose-50 border border-rose-200 text-rose-700 text-[11px] font-bold tabular-nums shrink-0">
                          Sisa {Number(alert.available_qty ?? 0).toLocaleString('id-ID')}
                        </span>
                      </div>
                    ))}
                  </div>
                )}
              </div>
            </div>
          </>
        )}
      </div>
    </IonContent>
  );
};
