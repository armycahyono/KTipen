import Dexie, { type Table } from 'dexie';

export interface PosUnitConversion {
  unit_id: number;
  unit_name: string;
  unit_symbol: string;
  conversion_factor: number;
  price: number;
  is_available: boolean;
}

export interface OfflineProduct {
  id?: number;
  tenant_id?: number;
  branch_id?: number;
  product_variant_id: number;
  product_id?: number;
  product_name: string;
  image_url?: string | null;
  variant_name?: string;
  sku: string;
  barcode: string;
  price: number;
  cost_price?: number | null;
  stock_available: number;
  category: string;
  base_unit_id?: number | null;
  base_unit_name?: string;
  base_unit_symbol?: string;
  unit_symbol?: string;
  unit_conversions?: PosUnitConversion[];
  unit_barcodes?: Array<{ barcode: string; unit_id: number }>;
  selected_unit_id?: number | null;
  updated_at?: string;
}

export interface OfflineSaleQueueItem {
  offline_sale_id: string; // UUID v4
  tenant_id?: number;
  user_id?: number;
  branch_id?: number;
  payload: Record<string, any>;
  status: 'pending' | 'syncing' | 'failed' | 'synced';
  created_at: string;
  error_message?: string;
}

export interface CachedShift {
  id: number;
  shift_number: string;
  user_id: number;
  status: 'open' | 'closed';
  data: Record<string, any>;
  saved_at: string;
}

export class SalamPosOfflineDatabase extends Dexie {
  products!: Table<OfflineProduct, number>;
  offlineSalesQueue!: Table<OfflineSaleQueueItem, string>;
  cachedShift!: Table<CachedShift, number>;

  constructor() {
    super('SalamPosOfflineDb');

    this.version(1).stores({
      products: '++id, &product_variant_id, sku, barcode, category',
      offlineSalesQueue: 'offline_sale_id, status, created_at',
      cachedShift: 'id, shift_number, status',
    });

    this.version(2).stores({
      products: '++id, &product_variant_id, sku, barcode, category',
      offlineSalesQueue: 'offline_sale_id, status, created_at, tenant_id, user_id, [tenant_id+user_id+status]',
      cachedShift: 'id, shift_number, status',
    });

    this.version(3).stores({
      products: '++id, product_variant_id, tenant_id, branch_id, [tenant_id+branch_id], sku, barcode, category',
      offlineSalesQueue: 'offline_sale_id, status, created_at, tenant_id, user_id, [tenant_id+user_id+status]',
      cachedShift: 'id, shift_number, status',
    });
  }
}

export const offlineDb = new SalamPosOfflineDatabase();
