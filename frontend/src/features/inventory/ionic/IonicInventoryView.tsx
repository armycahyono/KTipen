import React, { useCallback, useEffect, useMemo, useState } from 'react';
import {
  IonButton,
  IonButtons,
  IonContent,
  IonHeader,
  IonItem,
  IonLabel,
  IonList,
  IonModal,
  IonRefresher,
  IonRefresherContent,
  IonSearchbar,
  IonSegment,
  IonSegmentButton,
  IonSpinner,
  IonTitle,
  IonToolbar,
} from '@ionic/react';
import { inventoryService } from '../../../services/api/inventoryService';

/**
 * Stok & Inventori versi Ionic untuk HP & Tablet.
 * Menggunakan inventoryService yang sama dengan Desktop.
 */
export const IonicInventoryView: React.FC = () => {
  const [subTab, setSubTab] = useState<'balances' | 'mutations'>('balances');
  const [balances, setBalances] = useState<any[]>([]);
  const [mutations, setMutations] = useState<any[]>([]);
  const [searchQuery, setSearchQuery] = useState('');
  const [isLoading, setIsLoading] = useState(true);
  const [selectedBalance, setSelectedBalance] = useState<any | null>(null);

  const loadData = useCallback(async () => {
    try {
      const [balRes, txRes] = await Promise.all([
        inventoryService.getBalances().catch(() => []),
        inventoryService.getTransactions(50).catch(() => []),
      ]);
      setBalances(Array.isArray(balRes) ? balRes : []);
      setMutations(Array.isArray(txRes) ? txRes : []);
    } finally {
      setIsLoading(false);
    }
  }, []);

  useEffect(() => {
    setIsLoading(true);
    void loadData();
  }, [loadData]);

  const handleRefresh = async (event: CustomEvent) => {
    await loadData();
    event.detail.complete();
  };

  const getBalanceName = (b: any) =>
    b.product_name || b.variant?.product?.name || b.variant?.product?.product_name || 'Produk';
  const getBalanceSku = (b: any) => b.sku || b.variant?.sku || '-';
  const getBalanceWarehouse = (b: any) => b.warehouse_name || b.warehouse?.name || 'Gudang';
  const getBalanceUnit = (b: any) =>
    b.unit || b.variant?.base_unit?.symbol || b.variant?.unit_symbol || 'pcs';

  const filteredBalances = useMemo(() => {
    const q = searchQuery.toLowerCase().trim();
    if (!q) return balances;
    return balances.filter(
      (b) =>
        String(getBalanceName(b)).toLowerCase().includes(q) ||
        String(getBalanceSku(b)).toLowerCase().includes(q) ||
        String(getBalanceWarehouse(b)).toLowerCase().includes(q)
    );
  }, [balances, searchQuery]);

  const filteredMutations = useMemo(() => {
    const q = searchQuery.toLowerCase().trim();
    if (!q) return mutations;
    return mutations.filter(
      (m) =>
        String(m.product_name || m.variant?.product?.name || '')
          .toLowerCase()
          .includes(q) ||
        String(m.reference_number || m.transaction_type || '')
          .toLowerCase()
          .includes(q)
    );
  }, [mutations, searchQuery]);

  return (
    <IonContent className="bg-[#f1f5f9] density-compact">
      <IonRefresher slot="fixed" onIonRefresh={handleRefresh}>
        <IonRefresherContent pullingText="Tarik untuk memperbarui" refreshingSpinner="crescent" />
      </IonRefresher>

      <div className="sticky top-0 z-10 sp-sticky-bar">
        <IonSearchbar
          value={searchQuery}
          debounce={0}
          placeholder="Cari produk, SKU, atau gudang..."
          onIonInput={(e) => setSearchQuery(String(e.detail.value ?? ''))}
          className="p-0"
        />

        <div className="flex items-center gap-1.5 overflow-x-auto scrollbar-none pb-0.5">
          {[
            { id: 'balances' as const, label: 'Saldo Stok', count: balances.length },
            { id: 'mutations' as const, label: 'Mutasi', count: mutations.length },
          ].map((tab) => {
            const isActive = subTab === tab.id;
            return (
              <button
                key={tab.id}
                type="button"
                onClick={() => setSubTab(tab.id)}
                className={`min-h-[32px] px-3 rounded-full text-xs font-bold whitespace-nowrap shrink-0 inline-flex items-center gap-1.5 transition-colors cursor-pointer ${
                  isActive
                    ? 'bg-teal-50 text-[#0F766E] border border-teal-300'
                    : 'bg-white text-slate-600 border border-slate-200'
                }`}
              >
                <span>{tab.label}</span>
                <span
                  className={`px-1.5 py-0.5 rounded-full text-[10px] font-black leading-none tabular-nums ${
                    isActive ? 'bg-teal-100 text-[#115E59]' : 'bg-slate-100 text-slate-500'
                  }`}
                >
                  {tab.count}
                </span>
              </button>
            );
          })}
        </div>
      </div>

      {isLoading && balances.length === 0 ? (
        <div className="h-48 flex flex-col items-center justify-center text-slate-500 gap-2">
          <IonSpinner name="crescent" color="primary" />
          <p className="sp-body font-medium">Memuat data stok...</p>
        </div>
      ) : subTab === 'balances' ? (
        filteredBalances.length === 0 ? (
          <div className="py-12 px-4 text-center sp-body text-slate-400">
            Belum ada saldo stok.
          </div>
        ) : (
          <div className="sp-page-container pb-[calc(6.75rem+env(safe-area-inset-bottom,0px))] md:pb-6">
            <div className="sp-card p-0 overflow-hidden divide-y divide-slate-100 md:grid md:grid-cols-2 md:divide-y-0 md:gap-2 md:bg-transparent md:border-0 md:shadow-none">
              {filteredBalances.map((b) => {
                const available = Number(b.available_qty || 0);
                const needsReorder = available <= Number(b.reorder_point_qty || 10);
                return (
                  <button
                    key={b.id}
                    type="button"
                    onClick={() => setSelectedBalance(b)}
                    className="w-full px-3 py-2 md:salampos-card-elevated md:px-3 md:py-2.5 flex items-center justify-between gap-2.5 text-left active:bg-slate-50 transition-colors"
                  >
                    <div className="min-w-0 flex-1">
                      <h3 className="sp-body font-semibold text-slate-900 truncate">
                        {getBalanceName(b)}
                      </h3>
                      <p className="sp-secondary truncate mt-0.5">
                        {getBalanceWarehouse(b)} • <span className="font-mono">{getBalanceSku(b)}</span>
                      </p>
                    </div>
                    <div className="text-right shrink-0 flex items-center gap-2">
                      <div>
                        <p className="sp-body font-bold text-[#0D9488] tabular-nums">
                          {available.toLocaleString('id-ID')} {getBalanceUnit(b)}
                        </p>
                        <p className="sp-secondary tabular-nums">
                          Min {Number(b.min_stock_qty ?? 0).toLocaleString('id-ID')}
                        </p>
                      </div>
                      <span
                        className={`px-2 py-0.5 rounded-full text-[10px] font-bold ${
                          needsReorder
                            ? 'bg-rose-50 text-rose-700 border border-rose-200/70'
                            : 'bg-emerald-50 text-emerald-700'
                        }`}
                      >
                        {needsReorder ? 'Reorder' : 'Aman'}
                      </span>
                    </div>
                  </button>
                );
              })}
            </div>
          </div>
        )
      ) : filteredMutations.length === 0 ? (
        <div className="py-12 px-4 text-center sp-body text-slate-400">
          Belum ada mutasi stok.
        </div>
      ) : (
        <div className="sp-page-container pb-[calc(5.5rem+env(safe-area-inset-bottom,0px))] md:pb-6">
          <div className="sp-card p-0 overflow-hidden divide-y divide-slate-100 md:grid md:grid-cols-2 md:divide-y-0 md:gap-2 md:bg-transparent md:border-0 md:shadow-none">
            {filteredMutations.map((m, idx) => {
              const qty = Number(m.quantity_change ?? m.quantity ?? 0);
              const isOut = qty < 0 || String(m.transaction_type || '').includes('out');
              return (
                <div
                  key={m.id || idx}
                  className="px-3 py-2 md:salampos-card-elevated md:px-3 md:py-2.5 flex items-center justify-between gap-2.5"
                >
                  <div className="min-w-0 flex-1">
                    <h3 className="sp-body font-semibold text-slate-900 truncate">
                      {m.product_name || m.variant?.product?.name || 'Mutasi Stok'}
                    </h3>
                    <p className="sp-secondary truncate mt-0.5">
                      {m.transaction_type || '-'} • {m.reference_number || '-'}
                    </p>
                  </div>
                  <span
                    className={`sp-body font-bold tabular-nums shrink-0 ${
                      isOut ? 'text-rose-600' : 'text-emerald-700'
                    }`}
                  >
                    {qty > 0 ? `+${qty.toLocaleString('id-ID')}` : qty.toLocaleString('id-ID')}
                  </span>
                </div>
              );
            })}
          </div>
        </div>
      )}

      {/* Detail Saldo Stok Sheet */}
      <IonModal
        isOpen={Boolean(selectedBalance)}
        onDidDismiss={() => setSelectedBalance(null)}
        initialBreakpoint={0.5}
        breakpoints={[0, 0.5, 0.75]}
      >
        <IonHeader className="salampos-sheet-header">
          <div className="pt-2.5 pb-1 flex justify-center bg-white">
            <div className="w-10 h-1.5 rounded-full bg-slate-300" />
          </div>
          <IonToolbar className="salampos-sheet-toolbar">
            <IonTitle className="text-sm font-extrabold text-slate-900">Rincian Stok Gudang</IonTitle>
            <IonButtons slot="end">
              <IonButton onClick={() => setSelectedBalance(null)}>Tutup</IonButton>
            </IonButtons>
          </IonToolbar>
        </IonHeader>
        <IonContent>
          {selectedBalance && (
            <IonList lines="inset" className="py-2">
              <IonItem>
                <IonLabel>
                  <p className="text-[11px] text-slate-400">Produk</p>
                  <h3 className="text-sm font-extrabold text-slate-900">
                    {getBalanceName(selectedBalance)}
                  </h3>
                </IonLabel>
              </IonItem>
              <IonItem>
                <IonLabel>
                  <p className="text-[11px] text-slate-400">Gudang</p>
                  <p className="text-xs font-bold text-slate-800">
                    {getBalanceWarehouse(selectedBalance)} ({selectedBalance.warehouse_code || selectedBalance.warehouse?.code || '-'})
                  </p>
                </IonLabel>
              </IonItem>
              <IonItem>
                <IonLabel>
                  <p className="text-[11px] text-slate-400">Fisik / Tercadangkan / Siap Jual</p>
                  <p className="text-xs font-extrabold text-[#0D9488] tabular-nums">
                    {Number(selectedBalance.on_hand_qty || 0).toLocaleString('id-ID')} /{' '}
                    {Number(selectedBalance.reserved_qty || 0).toLocaleString('id-ID')} /{' '}
                    {Number(selectedBalance.available_qty || 0).toLocaleString('id-ID')}{' '}
                    {getBalanceUnit(selectedBalance)}
                  </p>
                </IonLabel>
              </IonItem>
              <IonItem>
                <IonLabel>
                  <p className="text-[11px] text-slate-400">Min Stock / Reorder Point</p>
                  <p className="text-xs font-bold text-slate-800 tabular-nums">
                    Min {selectedBalance.min_stock_qty} • ROP {selectedBalance.reorder_point_qty}
                  </p>
                </IonLabel>
              </IonItem>
            </IonList>
          )}
        </IonContent>
      </IonModal>
    </IonContent>
  );
};
