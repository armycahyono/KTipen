import { apiClient, isNetworkRequestError } from './apiClient';
import { offlineDb, type OfflineSaleQueueItem } from '../storage/offlineDb';
import { usePosStore } from '../../stores/usePosStore';

export const syncService = {
  /**
   * Mengirim batch transaksi penjualan offline yang tertunda ke server
   * Menggunakan endpoint kanonikal POST /pos/sync/batch (PosOfflineSyncController::syncBatch)
   */
  async flushOfflineSales(): Promise<{ syncedCount: number; errors: string[] }> {
    if (!window.navigator.onLine) {
      return { syncedCount: 0, errors: ['Perangkat sedang offline.'] };
    }

    const ctx = usePosStore.getState().persistenceContext;
    if (!ctx || !ctx.tenantId || !ctx.userId) {
      return { syncedCount: 0, errors: [] };
    }

    const pending = await offlineDb.offlineSalesQueue
      .where('status')
      .anyOf(['pending', 'failed'])
      .filter((item) => Number(item.tenant_id) === Number(ctx.tenantId) && Number(item.user_id) === Number(ctx.userId))
      .limit(50)
      .toArray();

    if (pending.length === 0) {
      return { syncedCount: 0, errors: [] };
    }

    // Tandai sedang syncing
    await offlineDb.offlineSalesQueue
      .where('offline_sale_id')
      .anyOf(pending.map((p) => p.offline_sale_id))
      .modify({ status: 'syncing' });

    try {
      const transactions: Array<Record<string, any>> = pending.map((p) => ({
        ...p.payload,
        offline_sale_uuid: p.payload.offline_sale_uuid || p.offline_sale_id,
      }));

      const firstBranchId =
        transactions.find((t: any) => Number(t.branch_id) > 0)?.branch_id ||
        usePosStore.getState().activeBranchId;

      const sortedIds = transactions
        .map((t: any) => String(t.offline_sale_uuid || ''))
        .sort()
        .join(',');
      let hash = 2166136261;
      for (let i = 0; i < sortedIds.length; i++) {
        hash ^= sortedIds.charCodeAt(i);
        hash = Math.imul(hash, 16777619);
      }

      const batchPayload = {
        batch_id: `batch_${(hash >>> 0).toString(36)}_${transactions.length}`,
        transactions,
      };

      const headers: Record<string, string> = {};
      if (firstBranchId && Number(firstBranchId) > 0) {
        headers['X-Branch-ID'] = String(firstBranchId);
      }

      const response: any = await apiClient.post('/pos/sync/batch', batchPayload, { headers });
      const data = response?.data || {};
      const syncedUuids: string[] = Array.isArray(data.synced_uuids) ? data.synced_uuids : [];
      const failedItems: Array<{ offline_sale_uuid: string; error_code?: string; message?: string }> =
        Array.isArray(data.errors) ? data.errors : [];

      for (const uuid of syncedUuids) {
        await offlineDb.offlineSalesQueue.delete(uuid);
      }

      const errors: string[] = [];
      for (const failed of failedItems) {
        const msg = failed.error_code
          ? `[${failed.error_code}] ${failed.message || 'Gagal sinkron'}`
          : failed.message || 'Gagal sinkron transaksi';
        errors.push(msg);
        await offlineDb.offlineSalesQueue.update(failed.offline_sale_uuid, {
          status: 'failed',
          error_message: msg,
        });
      }

      return { syncedCount: syncedUuids.length, errors };
    } catch (err: any) {
      const isFeatureDenied = err?.status === 403 && err?.error_code === 'FEATURE_NOT_AVAILABLE';
      const errMsg = isFeatureDenied
        ? 'Sinkronisasi offline memerlukan akses fitur Mode Kasir Offline & Sinkronisasi. Antrean transaksi lokal tetap tersimpan.'
        : !isNetworkRequestError(err) && err?.error_code
        ? `[${err.error_code}] ${err.message}`
        : err?.message || 'Koneksi sync gagal';

      await offlineDb.offlineSalesQueue
        .where('offline_sale_id')
        .anyOf(pending.map((p) => p.offline_sale_id))
        .modify({ status: 'failed', error_message: errMsg });

      return { syncedCount: 0, errors: [errMsg] };
    }
  },

  /**
   * Menyimpan transaksi offline baru ke IndexedDB
   */
  async queueOfflineSale(offlineSaleId: string, payload: Record<string, any>): Promise<void> {
    const state = usePosStore.getState();
    const ctx = state.persistenceContext;
    const normalizedPayload = {
      ...payload,
      offline_sale_uuid: payload.offline_sale_uuid || offlineSaleId,
    };

    const item: OfflineSaleQueueItem = {
      offline_sale_id: offlineSaleId,
      tenant_id: ctx?.tenantId ?? undefined,
      user_id: ctx?.userId ?? undefined,
      branch_id: Number(payload.branch_id || ctx?.branchId || state.activeBranchId || 0) || undefined,
      payload: normalizedPayload,
      status: 'pending',
      created_at: new Date().toISOString(),
    };
    await offlineDb.offlineSalesQueue.put(item);
  },

  /**
   * Mendapatkan jumlah antrean transaksi offline yang belum disinkron (terisolasi per tenant & user)
   */
  async getPendingCount(): Promise<number> {
    const ctx = usePosStore.getState().persistenceContext;
    if (!ctx || !ctx.tenantId || !ctx.userId) {
      return 0;
    }
    return await offlineDb.offlineSalesQueue
      .where('status')
      .anyOf(['pending', 'failed', 'syncing'])
      .filter((item) => Number(item.tenant_id) === Number(ctx.tenantId) && Number(item.user_id) === Number(ctx.userId))
      .count();
  },
};
