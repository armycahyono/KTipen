import type { CartItem, HeldOrder } from './usePosStore';
import { getUserStorageKey } from '../utils/ecosystem';

export interface PosPersistenceContext {
  tenantId: number;
  userId: number;
  branchId: number;
}

export interface PosPersistedCartSnapshot {
  cart: CartItem[];
  customerId: number | null;
  customerName: string;
  customerPhone: string;
  customerTier: string;
  customerPoints: number;
  recipientId: number | null;
  recipientName: string;
  recipientPhone: string;
  recipientNotes: string;
  orderNote: string;
  orderType: 'pos' | 'dine_in' | 'takeaway' | 'delivery';
  selectedTable: { id: number; table_number: string; section: string; capacity: number } | null;
  disableRounding: boolean;
  redeemedPoints: number;
  pointsDiscount: number;
  warehouseId: number | null;
}

export function getCartStorageKey(ctx: PosPersistenceContext): string {
  return `salampos_pos_cart_t${ctx.tenantId}_u${ctx.userId}_b${ctx.branchId}`;
}

export function getHeldOrdersStorageKey(ctx: PosPersistenceContext): string {
  return `salampos_pos_held_t${ctx.tenantId}_u${ctx.userId}`;
}

export function resolveTenantIdFromUser(user: any): number {
  if (!user || typeof user !== 'object') return 0;
  const direct = Number(user.tenant_id || user.tenant?.id || 0);
  if (direct > 0) return direct;
  if (Array.isArray(user.tenants) && user.tenants.length > 0) {
    const first = Number(user.tenants[0]?.id || 0);
    if (first > 0) return first;
  }
  return 0;
}

export function resolveInitialPersistenceContext(branchId: number): PosPersistenceContext | null {
  if (typeof window === 'undefined') return null;
  try {
    const rawUser = localStorage.getItem(getUserStorageKey());
    if (!rawUser) return null;
    const user = JSON.parse(rawUser);
    const userId = Number(user?.id || 0);
    const tenantId = resolveTenantIdFromUser(user);
    if (userId <= 0 || tenantId <= 0) return null;
    return {
      tenantId,
      userId,
      branchId: branchId > 0 ? branchId : 0,
    };
  } catch {
    return null;
  }
}

export function defaultCartSnapshot(): PosPersistedCartSnapshot {
  return {
    cart: [],
    customerId: null,
    customerName: 'Pelanggan Umum',
    customerPhone: '',
    customerTier: 'Reguler',
    customerPoints: 0,
    recipientId: null,
    recipientName: '',
    recipientPhone: '',
    recipientNotes: '',
    orderNote: '',
    orderType: 'pos',
    selectedTable: null,
    disableRounding: false,
    redeemedPoints: 0,
    pointsDiscount: 0,
    warehouseId: null,
  };
}

export function loadPersistedCart(ctx: PosPersistenceContext | null): PosPersistedCartSnapshot {
  const fallback = defaultCartSnapshot();
  if (!ctx || ctx.tenantId <= 0 || ctx.userId <= 0 || typeof window === 'undefined') {
    return fallback;
  }
  try {
    const raw = localStorage.getItem(getCartStorageKey(ctx));
    if (!raw) return fallback;
    const parsed = JSON.parse(raw);
    if (!parsed || typeof parsed !== 'object') return fallback;
    return {
      cart: Array.isArray(parsed.cart) ? parsed.cart : [],
      customerId: parsed.customerId ?? null,
      customerName: typeof parsed.customerName === 'string' && parsed.customerName ? parsed.customerName : 'Pelanggan Umum',
      customerPhone: typeof parsed.customerPhone === 'string' ? parsed.customerPhone : '',
      customerTier: typeof parsed.customerTier === 'string' && parsed.customerTier ? parsed.customerTier : 'Reguler',
      customerPoints: Number(parsed.customerPoints || 0),
      recipientId: parsed.recipientId ?? null,
      recipientName: typeof parsed.recipientName === 'string' ? parsed.recipientName : '',
      recipientPhone: typeof parsed.recipientPhone === 'string' ? parsed.recipientPhone : '',
      recipientNotes: typeof parsed.recipientNotes === 'string' ? parsed.recipientNotes : '',
      orderNote: typeof parsed.orderNote === 'string' ? parsed.orderNote : '',
      orderType: ['pos', 'dine_in', 'takeaway', 'delivery'].includes(parsed.orderType) ? parsed.orderType : 'pos',
      selectedTable: parsed.selectedTable ?? null,
      disableRounding: Boolean(parsed.disableRounding),
      redeemedPoints: Number(parsed.redeemedPoints || 0),
      pointsDiscount: Number(parsed.pointsDiscount || 0),
      warehouseId: parsed.warehouseId ? Number(parsed.warehouseId) : null,
    };
  } catch {
    return fallback;
  }
}

export function savePersistedCart(ctx: PosPersistenceContext | null, snapshot: PosPersistedCartSnapshot): void {
  if (!ctx || ctx.tenantId <= 0 || ctx.userId <= 0 || typeof window === 'undefined') return;
  try {
    localStorage.setItem(getCartStorageKey(ctx), JSON.stringify(snapshot));
  } catch {
    // Abaikan jika storage penuh / private mode
  }
}

export function loadPersistedHeldOrders(ctx: PosPersistenceContext | null): HeldOrder[] {
  if (!ctx || ctx.tenantId <= 0 || ctx.userId <= 0 || typeof window === 'undefined') {
    return [];
  }
  try {
    const raw = localStorage.getItem(getHeldOrdersStorageKey(ctx));
    if (!raw) return [];
    const parsed = JSON.parse(raw);
    return Array.isArray(parsed) ? parsed : [];
  } catch {
    return [];
  }
}

export function savePersistedHeldOrders(ctx: PosPersistenceContext | null, heldOrders: HeldOrder[]): void {
  if (!ctx || ctx.tenantId <= 0 || ctx.userId <= 0 || typeof window === 'undefined') return;
  try {
    localStorage.setItem(getHeldOrdersStorageKey(ctx), JSON.stringify(heldOrders));
  } catch {
    // Abaikan jika storage penuh / private mode
  }
}
