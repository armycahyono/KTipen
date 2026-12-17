import { create } from 'zustand';
import { CashierShiftData, type PosWarehouseOption } from '../services/api/posService';
import {
  loadCrmSettings,
  getTierConfig,
  getEffectiveRecipientMode,
  type RecipientMode,
} from '../utils/crmSettings';
import { getCachedStoreSettings, getEffectiveTaxConfig } from '../services/api/storeSettingsService';
import type { OfflineProduct, PosUnitConversion } from '../services/storage/offlineDb';
import {
  defaultCartSnapshot,
  loadPersistedCart,
  loadPersistedHeldOrders,
  resolveInitialPersistenceContext,
  savePersistedCart,
  savePersistedHeldOrders,
  type PosPersistenceContext,
} from './posPersistence';

export interface UnitOption {
  unit_id: number | null;
  unit_name: string;
  unit_symbol: string;
  factor: number;
  price: number;
}

export interface CartMutationResult {
  ok: boolean;
  reason?: string;
  isNegativeStock?: boolean;
}

export interface CartItem {
  product_id?: number;
  product_variant_id: number;
  product_name: string;
  variant_name?: string;
  sku: string;
  unit_price: number;
  base_price?: number;
  quantity: number;
  discount_amount: number;
  subtotal: number;
  unit_id: number | null;
  unit_name?: string;
  unit_symbol?: string;
  conversion_factor?: number;
  stock_available: number;
  available_units?: UnitOption[];
  note?: string;
}

export interface HeldOrder {
  id: string;
  createdAt: string;
  branchId?: number;
  warehouseId?: number | null;
  customerId?: number | null;
  customerName: string;
  recipientId?: number | null;
  recipientName?: string;
  recipientPhone?: string;
  recipientNotes?: string;
  orderNote?: string;
  items: CartItem[];
  totalAmount: number;
}

export interface CustomerRecipientOption {
  id: number;
  name: string;
  phone?: string | null;
  notes?: string | null;
}

export interface CachedCustomer {
  id: number | null;
  customer_code?: string;
  name: string;
  phone: string;
  type: string;
  points: number;
  store_credit_balance?: number;
  recipients?: CustomerRecipientOption[];
}

interface PosState {
  // Existing fields
  cart: CartItem[];
  activeShift: CashierShiftData | null;
  selectedCategory: string;
  customerId: number | null;
  customerName: string;
  customerPhone: string;
  customerTier: string;
  customerPoints: number;
  customerStoreCredit: number;
  recipientId: number | null;
  recipientName: string;
  recipientPhone: string;
  recipientNotes: string;
  orderNote: string;
  enableRecipients: boolean;
  recipientMode: RecipientMode;
  customerRecipients: any[];
  redeemedPoints: number;
  pointsDiscount: number;
  approvalRequestNumber: string | null;
  setApprovalRequestNumber: (reqNum: string | null) => void;
  disableRounding: boolean;
  setDisableRounding: (disable: boolean) => void;
  activeBranchId: number;
  activeBranchName: string;
  setActiveBranch: (id: number, name: string) => void;
  availableWarehouses: PosWarehouseOption[];
  activeWarehouseId: number | null;
  setAvailableWarehouses: (warehouses: PosWarehouseOption[]) => void;
  setActiveWarehouseId: (id: number | null) => void;
  orderType: 'pos' | 'dine_in' | 'takeaway' | 'delivery';
  selectedTable: { id: number; table_number: string; section: string; capacity: number } | null;
  lastSale: any | null;
  isReceiptModalOpen: boolean;
  isShiftModalOpen: boolean;
  isPaymentModalOpen: boolean;
  isTableModalOpen: boolean;
  posMode: 'standard' | 'quick';
  showProductPhotos: boolean;
  catalogViewMode: 'card' | 'list';
  enableTableManagement: boolean;
  enableDineInTakeaway: boolean;
  enableFnbMode: boolean;
  enableMultiUnit: boolean;
  allowNegativeStock: boolean;
  stockWarning: string | null;
  setStockWarning: (msg: string | null) => void;
  persistenceContext: PosPersistenceContext | null;
  syncPersistenceContext: (ctx: { tenantId: number; userId: number; branchId?: number }) => void;
  detachSessionState: () => void;
  reconcileCartWithCatalog: (products: OfflineProduct[]) => void;
  cachedCustomers: CachedCustomer[];
  heldOrders: HeldOrder[];
  isHeldOrdersModalOpen: boolean;

  // Actions
  addItem: (product: {
    product_id?: number;
    product_variant_id: number;
    product_name: string;
    variant_name?: string;
    sku: string;
    price: number;
    barcode?: string;
    category?: string;
    stock_available?: number;
    base_unit_id?: number | null;
    base_unit_name?: string;
    base_unit_symbol?: string;
    unit_symbol?: string;
    unit_conversions?: PosUnitConversion[];
    selected_unit_id?: number | null;
  }) => CartMutationResult;
  updateQuantity: (variantId: number, delta: number) => CartMutationResult;
  setItemQuantity: (variantId: number, quantity: number) => CartMutationResult;
  setItemNote: (variantId: number, note: string) => void;
  updateItemUnit: (variantId: number, unitName: string) => CartMutationResult;
  removeItem: (variantId: number) => void;
  clearCart: () => void;
  removeCustomer: () => void;
  setActiveShift: (shift: CashierShiftData | null) => void;
  setSelectedCategory: (cat: string) => void;
  setCustomerName: (name: string) => void;
  setCustomer: (customer: { id?: number; name: string; phone?: string; type?: string; points?: number; store_credit_balance?: number }) => void;
  setRecipient: (recipient: { id?: number | null; name: string; phone?: string; notes?: string } | null) => void;
  setCustomerRecipients: (recipients: any[]) => void;
  clearCustomerRecipients: () => void;
  setOrderNote: (note: string) => void;
  setEnableRecipients: (enabled: boolean) => void;
  setRecipientMode: (mode: RecipientMode) => void;
  redeemPoints: (points: number) => void;
  setOrderType: (type: 'pos' | 'dine_in' | 'takeaway' | 'delivery') => void;
  setSelectedTable: (table: { id: number; table_number: string; section: string; capacity: number } | null) => void;
  setLastSale: (sale: any | null) => void;
  setIsReceiptModalOpen: (open: boolean) => void;
  setIsShiftModalOpen: (open: boolean) => void;
  setIsPaymentModalOpen: (open: boolean) => void;
  setIsTableModalOpen: (open: boolean) => void;
  setPosMode: (mode: 'standard' | 'quick') => void;
  setShowProductPhotos: (show: boolean) => void;
  setCatalogViewMode: (mode: 'card' | 'list') => void;
  setEnableFnbMode: (enabled: boolean) => void;
  setEnableMultiUnit: (enabled: boolean) => void;
  syncStorePosSettings: (settings: {
    enable_table_management?: boolean;
    enable_dine_in_takeaway?: boolean;
    enable_kitchen_orders?: boolean;
    enable_fnb_mode?: boolean;
    enable_multi_unit: boolean;
    recipient_mode: RecipientMode;
    allow_negative_stock?: boolean;
  }) => void;
  setCachedCustomers: (customers: CachedCustomer[]) => void;
  addCachedCustomer: (customer: CachedCustomer) => void;
  setIsHeldOrdersModalOpen: (open: boolean) => void;
  holdCurrentOrder: () => boolean;
  recallOrder: (orderId: string) => void;
  removeHeldOrder: (orderId: string) => void;
  applyOrderDiscount: (discountAmount: number) => void;

  // Computed Helpers
  getSubtotal: () => number;
  getTierDiscountAmount: () => number;
  getTotalDiscounts: () => number;
  getTaxAmount: () => number;
  getRoundingAmount: () => number;
  getGrandTotal: () => number;
}

const resolveInitialActiveBranch = (): { id: number; name: string } => {
  if (typeof window === 'undefined') {
    return { id: 0, name: 'Cabang Utama' };
  }
  try {
    const saved = localStorage.getItem('salampos_active_branch');
    if (saved) {
      const parsed = JSON.parse(saved);
      if (parsed?.id && Number(parsed.id) > 0) {
        return { id: Number(parsed.id), name: String(parsed.name || 'Cabang Utama') };
      }
    }
    const userRaw = localStorage.getItem('salampos_user');
    if (userRaw) {
      const user = JSON.parse(userRaw);
      if (user?.branch?.id && Number(user.branch.id) > 0) {
        return { id: Number(user.branch.id), name: String(user.branch.name || 'Cabang Utama') };
      }
      if (user?.branch_id && Number(user.branch_id) > 0) {
        return { id: Number(user.branch_id), name: String(user.branch_name || 'Cabang Utama') };
      }
    }
    const settingsRaw = localStorage.getItem('salampos_store_settings');
    if (settingsRaw) {
      const bundle = JSON.parse(settingsRaw);
      const branches = Array.isArray(bundle?.branches) ? bundle.branches : [];
      const primary =
        branches.find((b: any) => b?.is_main_branch && b?.status === 'active') ||
        branches.find((b: any) => b?.status === 'active') ||
        branches[0];
      if (primary?.id && Number(primary.id) > 0) {
        return { id: Number(primary.id), name: String(primary.name || 'Cabang Utama') };
      }
    }
  } catch {
    // Abaikan kesalahan parsing localStorage
  }
  return { id: 0, name: 'Cabang Utama' };
};

const initialActiveBranch = resolveInitialActiveBranch();
const initialPersistenceContext = resolveInitialPersistenceContext(initialActiveBranch.id);
const initialCartSnapshot = loadPersistedCart(initialPersistenceContext);
const initialHeldOrders = loadPersistedHeldOrders(initialPersistenceContext);

const DEFAULT_PREFS_LOCAL = (() => {
  if (typeof window === 'undefined') return false;
  return localStorage.getItem('salampos_enable_fnb_mode') === 'true';
})();

function resolveOperationalFlags(settings?: {
  enable_table_management?: boolean;
  enable_dine_in_takeaway?: boolean;
  enable_fnb_mode?: boolean;
} | null) {
  if (!settings) {
    return {
      enableTableManagement: DEFAULT_PREFS_LOCAL,
      enableDineInTakeaway: DEFAULT_PREFS_LOCAL,
      enableFnbMode: DEFAULT_PREFS_LOCAL,
    };
  }

  const hasTableSetting = settings.enable_table_management !== undefined;
  const hasDineInSetting = settings.enable_dine_in_takeaway !== undefined;
  const legacyFnb = Boolean(settings.enable_fnb_mode ?? false);

  if (!hasTableSetting && !hasDineInSetting) {
    const fnb = settings.enable_fnb_mode !== undefined ? legacyFnb : DEFAULT_PREFS_LOCAL;
    return {
      enableTableManagement: fnb,
      enableDineInTakeaway: fnb,
      enableFnbMode: fnb,
    };
  }

  const enableTableManagement = hasTableSetting ? Boolean(settings.enable_table_management) : false;
  const enableDineInTakeaway = hasDineInSetting ? Boolean(settings.enable_dine_in_takeaway) : false;
  return {
    enableTableManagement,
    enableDineInTakeaway,
    enableFnbMode: enableTableManagement || enableDineInTakeaway,
  };
}

const initialOperationalFlags = resolveOperationalFlags(getCachedStoreSettings()?.pos_settings);

export const usePosStore = create<PosState>((set, get) => ({
  cart: initialCartSnapshot.cart,
  activeShift: null,
  selectedCategory: 'Semua',
  customerId: initialCartSnapshot.customerId,
  customerName: initialCartSnapshot.customerName,
  customerPhone: initialCartSnapshot.customerPhone,
  customerTier: initialCartSnapshot.customerTier,
  customerPoints: initialCartSnapshot.customerPoints,
  customerStoreCredit: 0,
  recipientId: initialCartSnapshot.recipientId,
  recipientName: initialCartSnapshot.recipientName,
  recipientPhone: initialCartSnapshot.recipientPhone,
  recipientNotes: initialCartSnapshot.recipientNotes,
  orderNote: initialCartSnapshot.orderNote,
  recipientMode: getEffectiveRecipientMode(),
  enableRecipients: getEffectiveRecipientMode() !== 'off',
  redeemedPoints: initialCartSnapshot.redeemedPoints,
  pointsDiscount: initialCartSnapshot.pointsDiscount,
  approvalRequestNumber: null,
  setApprovalRequestNumber: (reqNum) => set({ approvalRequestNumber: reqNum }),
  disableRounding: initialCartSnapshot.disableRounding,
  setDisableRounding: (disable) => set({ disableRounding: disable }),
  activeBranchId: initialActiveBranch.id,
  activeBranchName: initialActiveBranch.name,
  availableWarehouses: [],
  activeWarehouseId: initialCartSnapshot.warehouseId,
  setActiveBranch: (id, name) => {
    try {
      if (typeof window !== 'undefined') {
        if (id > 0) {
          localStorage.setItem('salampos_active_branch', JSON.stringify({ id, name }));
        } else {
          localStorage.removeItem('salampos_active_branch');
        }
      }
    } catch {
      // Abaikan error kuota localStorage
    }
    const prevCtx = get().persistenceContext;
    const nextBranchId = id > 0 ? id : 0;
    const nextCtx = prevCtx ? { ...prevCtx, branchId: nextBranchId } : null;
    const restored = nextCtx ? loadPersistedCart(nextCtx) : defaultCartSnapshot();
    set({
      activeBranchId: id,
      activeBranchName: name,
      availableWarehouses: [],
      activeWarehouseId: restored.warehouseId,
      persistenceContext: nextCtx,
      cart: restored.cart,
      customerId: restored.customerId,
      customerName: restored.customerName,
      customerPhone: restored.customerPhone,
      customerTier: restored.customerTier,
      customerPoints: restored.customerPoints,
      recipientId: restored.recipientId,
      recipientName: restored.recipientName,
      recipientPhone: restored.recipientPhone,
      recipientNotes: restored.recipientNotes,
      orderNote: restored.orderNote,
      orderType: restored.orderType,
      selectedTable: restored.selectedTable,
      disableRounding: restored.disableRounding,
      redeemedPoints: restored.redeemedPoints,
      pointsDiscount: restored.pointsDiscount,
      approvalRequestNumber: null,
      stockWarning: null,
    });
  },
  setAvailableWarehouses: (warehouses) => {
    const branchId = get().activeBranchId;
    const currentId = get().activeWarehouseId;
    let savedId: number | null = null;
    try {
      if (typeof window !== 'undefined' && branchId > 0) {
        localStorage.setItem(`salampos_branch_warehouses_${branchId}`, JSON.stringify(warehouses));
        const rawSaved = localStorage.getItem(`salampos_active_warehouse_${branchId}`);
        if (rawSaved) {
          savedId = Number(rawSaved);
        }
      }
    } catch {
      // Abaikan error kuota localStorage
    }

    let nextId: number | null = null;
    if (warehouses.length === 1) {
      nextId = warehouses[0].id;
    } else if (warehouses.length > 1) {
      const candidate = currentId || savedId;
      if (candidate && warehouses.some((w) => w.id === candidate)) {
        nextId = candidate;
      } else {
        // Jangan otomatis memakai gudang default bila ada > 1 pilihan dan kasir belum memilih
        nextId = null;
      }
    }

    set({ availableWarehouses: warehouses, activeWarehouseId: nextId });
  },
  setActiveWarehouseId: (id) => {
    const branchId = get().activeBranchId;
    try {
      if (typeof window !== 'undefined' && branchId > 0) {
        if (id && id > 0) {
          localStorage.setItem(`salampos_active_warehouse_${branchId}`, String(id));
        } else {
          localStorage.removeItem(`salampos_active_warehouse_${branchId}`);
        }
      }
    } catch {
      // Abaikan error kuota localStorage
    }
    set({ activeWarehouseId: id });
  },
  orderType: initialCartSnapshot.orderType,
  selectedTable: initialCartSnapshot.selectedTable,
  lastSale: null,
  isReceiptModalOpen: false,
  isShiftModalOpen: false,
  isPaymentModalOpen: false,
  isTableModalOpen: false,
  posMode: 'standard',
  showProductPhotos:
    typeof window !== 'undefined' && localStorage.getItem('salampos_show_product_photos') === 'true',
  catalogViewMode:
    typeof window !== 'undefined' && localStorage.getItem('salampos_catalog_view_mode') === 'list'
      ? 'list'
      : 'card',
  enableTableManagement: initialOperationalFlags.enableTableManagement,
  enableDineInTakeaway: initialOperationalFlags.enableDineInTakeaway,
  enableFnbMode: initialOperationalFlags.enableFnbMode,
  enableMultiUnit:
    typeof window !== 'undefined' && localStorage.getItem('salampos_enable_multi_unit') === 'true',
  allowNegativeStock: Boolean(getCachedStoreSettings()?.pos_settings?.allow_negative_stock ?? false),
  stockWarning: null,
  setStockWarning: (msg) => set({ stockWarning: msg }),
  persistenceContext: initialPersistenceContext,
  syncPersistenceContext: ({ tenantId, userId, branchId }) => {
    const cleanTenantId = Number(tenantId || 0);
    const cleanUserId = Number(userId || 0);
    const cleanBranchId = Number(branchId ?? get().activeBranchId ?? 0);
    if (cleanTenantId <= 0 || cleanUserId <= 0) {
      get().detachSessionState();
      return;
    }
    const prev = get().persistenceContext;
    if (
      prev &&
      prev.tenantId === cleanTenantId &&
      prev.userId === cleanUserId &&
      prev.branchId === cleanBranchId
    ) {
      return;
    }
    const nextCtx: PosPersistenceContext = {
      tenantId: cleanTenantId,
      userId: cleanUserId,
      branchId: cleanBranchId,
    };
    const restoredCart = loadPersistedCart(nextCtx);
    const restoredHeld = loadPersistedHeldOrders(nextCtx);
    set({
      persistenceContext: nextCtx,
      cart: restoredCart.cart,
      heldOrders: restoredHeld,
      customerId: restoredCart.customerId,
      customerName: restoredCart.customerName,
      customerPhone: restoredCart.customerPhone,
      customerTier: restoredCart.customerTier,
      customerPoints: restoredCart.customerPoints,
      recipientId: restoredCart.recipientId,
      recipientName: restoredCart.recipientName,
      recipientPhone: restoredCart.recipientPhone,
      recipientNotes: restoredCart.recipientNotes,
      orderNote: restoredCart.orderNote,
      orderType: restoredCart.orderType,
      selectedTable: restoredCart.selectedTable,
      disableRounding: restoredCart.disableRounding,
      redeemedPoints: restoredCart.redeemedPoints,
      pointsDiscount: restoredCart.pointsDiscount,
      approvalRequestNumber: null,
      stockWarning: null,
      isPaymentModalOpen: false,
      isReceiptModalOpen: false,
      isHeldOrdersModalOpen: false,
    });
  },
  detachSessionState: () => {
    const empty = defaultCartSnapshot();
    set({
      persistenceContext: null,
      cart: empty.cart,
      heldOrders: [],
      customerId: empty.customerId,
      customerName: empty.customerName,
      customerPhone: empty.customerPhone,
      customerTier: empty.customerTier,
      customerPoints: empty.customerPoints,
      recipientId: empty.recipientId,
      recipientName: empty.recipientName,
      recipientPhone: empty.recipientPhone,
      recipientNotes: empty.recipientNotes,
      orderNote: empty.orderNote,
      orderType: empty.orderType,
      selectedTable: empty.selectedTable,
      disableRounding: empty.disableRounding,
      redeemedPoints: empty.redeemedPoints,
      pointsDiscount: empty.pointsDiscount,
      approvalRequestNumber: null,
      stockWarning: null,
      lastSale: null,
      isPaymentModalOpen: false,
      isReceiptModalOpen: false,
      isShiftModalOpen: false,
      isTableModalOpen: false,
      isHeldOrdersModalOpen: false,
    });
  },
  reconcileCartWithCatalog: (products) => {
    const { cart } = get();
    if (!Array.isArray(cart) || cart.length === 0 || !Array.isArray(products) || products.length === 0) {
      return;
    }
    const productMap = new Map<number, OfflineProduct>();
    for (const p of products) {
      productMap.set(Number(p.product_variant_id), p);
    }
    let changed = false;
    const updatedCart = cart.map((item) => {
      const latest = productMap.get(Number(item.product_variant_id));
      if (!latest) return item;
      const baseUnitId = latest.base_unit_id ?? null;
      const baseUnitName = latest.base_unit_name || latest.base_unit_symbol || latest.unit_symbol || 'Pcs';
      const baseUnitSymbol = latest.base_unit_symbol || latest.unit_symbol || 'Pcs';
      const freshUnits: UnitOption[] = [
        {
          unit_id: baseUnitId,
          unit_name: baseUnitName,
          unit_symbol: baseUnitSymbol,
          factor: 1,
          price: Number(latest.price),
        },
        ...(Array.isArray(latest.unit_conversions)
          ? latest.unit_conversions
              .filter(
                (u) =>
                  u &&
                  u.is_available &&
                  Number(u.price) > 0 &&
                  Number(u.conversion_factor) > 0 &&
                  Number(u.unit_id) !== Number(baseUnitId)
              )
              .map((u) => ({
                unit_id: Number(u.unit_id),
                unit_name: u.unit_name,
                unit_symbol: u.unit_symbol,
                factor: Number(u.conversion_factor),
                price: Number(u.price),
              }))
          : []),
      ];
      const matchedUnit =
        freshUnits.find((u) => Number(u.unit_id) === Number(item.unit_id)) ||
        freshUnits.find((u) => u.unit_name === item.unit_name) ||
        freshUnits[0];
      const freshStock = Number(latest.stock_available ?? 0);
      const freshPrice = matchedUnit ? matchedUnit.price : item.unit_price;
      const freshFactor = matchedUnit ? matchedUnit.factor : (item.conversion_factor || 1);
      if (
        freshStock !== item.stock_available ||
        freshPrice !== item.unit_price ||
        freshFactor !== (item.conversion_factor || 1)
      ) {
        changed = true;
      }
      return {
        ...item,
        stock_available: freshStock,
        available_units: freshUnits,
        unit_id: matchedUnit?.unit_id ?? item.unit_id,
        unit_name: matchedUnit?.unit_name ?? item.unit_name,
        unit_symbol: matchedUnit?.unit_symbol ?? item.unit_symbol,
        conversion_factor: freshFactor,
        unit_price: freshPrice,
        subtotal: item.quantity * freshPrice,
      };
    });
    if (changed) {
      set({ cart: updatedCart });
    }
  },
  customerRecipients: [],
  cachedCustomers: (() => {
    try {
      const raw = typeof window !== 'undefined' ? localStorage.getItem('salampos_cached_customers') : null;
      return raw ? JSON.parse(raw) : [];
    } catch {
      return [];
    }
  })(),
  heldOrders: initialHeldOrders,
  isHeldOrdersModalOpen: false,

  setOrderType: (type) =>
    set((state) => ({
      orderType: type,
      selectedTable: type === 'dine_in' ? state.selectedTable : null,
    })),
  setSelectedTable: (table) => set({ selectedTable: table }),
  setIsTableModalOpen: (open) => set({ isTableModalOpen: open }),
  setPosMode: (mode) => set({ posMode: mode }),
  setShowProductPhotos: (show) => {
    try {
      localStorage.setItem('salampos_show_product_photos', String(show));
    } catch {
      // ignore storage quota errors
    }
    set({ showProductPhotos: show });
  },
  setCatalogViewMode: (mode) => {
    try {
      localStorage.setItem('salampos_catalog_view_mode', mode);
    } catch {
      // ignore storage quota errors
    }
    set({ catalogViewMode: mode });
  },
  setEnableFnbMode: (enabled) => {
    try {
      localStorage.setItem('salampos_enable_fnb_mode', String(enabled));
    } catch {
      // ignore storage quota errors
    }
    set((state) => ({
      enableFnbMode: enabled,
      orderType: enabled ? state.orderType : 'pos',
      selectedTable: enabled ? state.selectedTable : null,
    }));
  },
  setEnableMultiUnit: (enabled) => {
    try {
      localStorage.setItem('salampos_enable_multi_unit', String(enabled));
    } catch {
      // ignore storage quota errors
    }
    set({ enableMultiUnit: enabled });
  },
  syncStorePosSettings: (settings) => {
    const flags = resolveOperationalFlags(settings);

    set((state) => ({
      enableTableManagement: flags.enableTableManagement,
      enableDineInTakeaway: flags.enableDineInTakeaway,
      orderType: flags.enableDineInTakeaway ? state.orderType : 'pos',
      selectedTable:
        flags.enableTableManagement && flags.enableDineInTakeaway && state.orderType === 'dine_in'
          ? state.selectedTable
          : null,
    }));
    get().setEnableFnbMode(flags.enableFnbMode);
    get().setEnableMultiUnit(Boolean(settings.enable_multi_unit));
    get().setRecipientMode(settings.recipient_mode || 'optional');
    set({ allowNegativeStock: Boolean(settings.allow_negative_stock ?? false) });
  },
  setCachedCustomers: (customers) => {
    try {
      localStorage.setItem('salampos_cached_customers', JSON.stringify(customers));
    } catch {
      // ignore storage quota errors
    }
    set({ cachedCustomers: customers });
  },
  addCachedCustomer: (customer) => {
    set((state) => {
      const updated = [customer, ...state.cachedCustomers.filter((c) => c.id !== customer.id)];
      try {
        localStorage.setItem('salampos_cached_customers', JSON.stringify(updated));
      } catch {
        // ignore storage quota errors
      }
      return { cachedCustomers: updated };
    });
  },
  setIsHeldOrdersModalOpen: (open) => set({ isHeldOrdersModalOpen: open }),

  setCustomer: (cust) => {
    set({
      customerId: cust.id ?? null,
      customerName: cust.name,
      customerPhone: cust.phone && cust.phone !== '-' ? cust.phone : '',
      customerTier: cust.type || 'Reguler',
      customerPoints: cust.points || 0,
      customerStoreCredit: Number(cust.store_credit_balance || 0),
      recipientId: null,
      recipientName: '',
      recipientPhone: '',
      recipientNotes: '',
      customerRecipients: [],
      redeemedPoints: 0,
      pointsDiscount: 0,
    });
  },

  setRecipient: (recipient) => {
    if (!recipient || get().recipientMode === 'off') {
      set({ recipientId: null, recipientName: '', recipientPhone: '', recipientNotes: '' });
      return;
    }
    set({
      recipientId: recipient.id ?? null,
      recipientName: recipient.name,
      recipientPhone: recipient.phone && recipient.phone !== '-' ? recipient.phone : '',
      recipientNotes: recipient.notes || '',
    });
  },

  setCustomerRecipients: (recipients) => set({ customerRecipients: recipients }),
  clearCustomerRecipients: () => set({ customerRecipients: [] }),

  setOrderNote: (note) => set({ orderNote: note }),

  setRecipientMode: (mode) => {
    const enabled = mode !== 'off';
    try {
      localStorage.setItem('salampos_enable_recipients', String(enabled));
      const existing = loadCrmSettings();
      localStorage.setItem('salampos_crm_settings', JSON.stringify({ ...existing, recipientMode: mode }));
    } catch {
      // ignore storage quota errors
    }
    set((state) => ({
      recipientMode: mode,
      enableRecipients: enabled,
      recipientId: enabled ? state.recipientId : null,
      recipientName: enabled ? state.recipientName : '',
      recipientPhone: enabled ? state.recipientPhone : '',
      recipientNotes: enabled ? state.recipientNotes : '',
    }));
  },

  setEnableRecipients: (enabled) => {
    const currentMode = get().recipientMode;
    const nextMode: RecipientMode = enabled ? (currentMode === 'off' ? 'optional' : currentMode) : 'off';
    get().setRecipientMode(nextMode);
  },

  redeemPoints: (points) => {
    const { customerPoints, getSubtotal, getTotalDiscounts } = get();
    const settings = loadCrmSettings();
    const pointUnitValue = settings.pointValue > 0 ? settings.pointValue : 100;
    const minRedeem = settings.minRedeemPoints >= 0 ? settings.minRedeemPoints : 0;

    const availablePoints = Math.max(0, customerPoints);
    if (points > 0 && availablePoints < minRedeem) {
      return;
    }
    const validPoints = Math.min(availablePoints, Math.max(0, points));
    const pointValue = validPoints * pointUnitValue;
    const maxRedeemable = Math.max(0, getSubtotal() - getTotalDiscounts());
    const finalDiscount = Math.min(pointValue, maxRedeemable);

    set({
      redeemedPoints: validPoints,
      pointsDiscount: finalDiscount,
    });
  },

  holdCurrentOrder: () => {
    const {
      cart,
      customerId,
      customerName,
      recipientId,
      recipientName,
      recipientPhone,
      recipientNotes,
      recipientMode,
      orderNote,
      getGrandTotal,
      heldOrders,
    } = get();
    if (cart.length === 0) return false;

    const keepRecipient = recipientMode !== 'off';
    const newHeld: HeldOrder = {
      id: `HLD-${Date.now().toString().slice(-6)}`,
      createdAt: new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }),
      branchId: get().activeBranchId,
      warehouseId: get().activeWarehouseId,
      customerId,
      customerName: customerName || 'Pelanggan Umum',
      recipientId: keepRecipient ? recipientId : null,
      recipientName: keepRecipient && recipientName ? recipientName : undefined,
      recipientPhone: keepRecipient && recipientPhone ? recipientPhone : undefined,
      recipientNotes: keepRecipient && recipientNotes ? recipientNotes : undefined,
      orderNote: orderNote || undefined,
      items: [...cart],
      totalAmount: getGrandTotal(),
    };

    set({
      heldOrders: [newHeld, ...heldOrders],
      cart: [],
      customerId: null,
      customerName: 'Pelanggan Umum',
      customerPoints: 0,
      customerStoreCredit: 0,
      recipientId: null,
      recipientName: '',
      recipientPhone: '',
      recipientNotes: '',
      customerRecipients: [],
      orderNote: '',
      redeemedPoints: 0,
      pointsDiscount: 0,
      approvalRequestNumber: null,
    });
    return true;
  },

  recallOrder: (orderId) => {
    const { heldOrders, recipientMode, availableWarehouses } = get();
    const order = heldOrders.find((o) => o.id === orderId);
    if (order) {
      const keepRecipient = recipientMode !== 'off';
      const restoredWh =
        order.warehouseId && availableWarehouses.some((w) => w.id === order.warehouseId)
          ? order.warehouseId
          : get().activeWarehouseId;
      set({
        cart: [...order.items],
        activeWarehouseId: restoredWh,
        customerId: order.customerId ?? null,
        customerName: order.customerName,
        recipientId: keepRecipient ? order.recipientId ?? null : null,
        recipientName: keepRecipient ? order.recipientName || '' : '',
        recipientPhone: keepRecipient ? order.recipientPhone || '' : '',
        recipientNotes: keepRecipient ? order.recipientNotes || '' : '',
        customerRecipients: [],
        orderNote: order.orderNote || '',
        approvalRequestNumber: null,
        stockWarning: null,
        heldOrders: heldOrders.filter((o) => o.id !== orderId),
        isHeldOrdersModalOpen: false,
      });
    }
  },

  removeHeldOrder: (orderId) => {
    const { heldOrders } = get();
    set({ heldOrders: heldOrders.filter((o) => o.id !== orderId) });
  },

  applyOrderDiscount: (discountAmount) => {
    const { cart } = get();
    if (cart.length === 0) return;
    const subtotal = cart.reduce((acc, i) => acc + i.subtotal, 0);
    if (subtotal <= 0) return;

    // Distribute proportionally
    const updated = cart.map((item) => {
      const itemRatio = item.subtotal / subtotal;
      const itemDisc = Math.round(discountAmount * itemRatio);
      return {
        ...item,
        discount_amount: itemDisc,
      };
    });
    set({
      cart: updated,
      ...(discountAmount <= 0 ? { approvalRequestNumber: null } : {}),
    });
  },

  addItem: (product) => {
    const { cart, allowNegativeStock } = get();
    const existingIndex = cart.findIndex((i) => i.product_variant_id === product.product_variant_id);
    const stockAvailable = Number(product.stock_available ?? 0);
    const baseUnitId = product.base_unit_id ?? null;
    const baseUnitName = product.base_unit_name || product.base_unit_symbol || product.unit_symbol || 'Pcs';
    const baseUnitSymbol = product.base_unit_symbol || product.unit_symbol || 'Pcs';

    const serverUnits: UnitOption[] = [
      {
        unit_id: baseUnitId,
        unit_name: baseUnitName,
        unit_symbol: baseUnitSymbol,
        factor: 1,
        price: Number(product.price),
      },
      ...(Array.isArray(product.unit_conversions)
        ? product.unit_conversions
            .filter(
              (u) =>
                u &&
                u.is_available &&
                Number(u.price) > 0 &&
                Number(u.conversion_factor) > 0 &&
                Number(u.unit_id) !== Number(baseUnitId)
            )
            .map((u) => ({
              unit_id: Number(u.unit_id),
              unit_name: u.unit_name,
              unit_symbol: u.unit_symbol,
              factor: Number(u.conversion_factor),
              price: Number(u.price),
            }))
        : []),
    ];

    const preferredUnit =
      product.selected_unit_id != null
        ? serverUnits.find((u) => Number(u.unit_id) === Number(product.selected_unit_id)) || serverUnits[0]
        : serverUnits[0];

    if (existingIndex > -1) {
      const current = cart[existingIndex];
      const activeUnit =
        product.selected_unit_id != null && Number(current.unit_id) !== Number(product.selected_unit_id)
          ? preferredUnit
          : {
              unit_id: current.unit_id,
              unit_name: current.unit_name || baseUnitName,
              unit_symbol: current.unit_symbol || baseUnitSymbol,
              factor: current.conversion_factor || 1,
              price: current.unit_price,
            };
      const nextQty = current.quantity + 1;
      const factor = activeUnit.factor || 1;
      const requestedBaseQty = nextQty * factor;

      if (!allowNegativeStock && (stockAvailable <= 0 || requestedBaseQty > stockAvailable)) {
        const reason =
          stockAvailable <= 0
            ? `Stok "${product.product_name}" habis (0 ${baseUnitSymbol}).`
            : `Stok "${product.product_name}" tidak mencukupi (tersedia: ${stockAvailable} ${baseUnitSymbol}, dibutuhkan: ${requestedBaseQty} ${baseUnitSymbol}).`;
        set({ stockWarning: reason });
        return { ok: false, reason };
      }

      const updated = [...cart];
      updated[existingIndex] = {
        ...current,
        stock_available: stockAvailable,
        available_units: serverUnits,
        unit_id: activeUnit.unit_id,
        unit_name: activeUnit.unit_name,
        unit_symbol: activeUnit.unit_symbol,
        conversion_factor: factor,
        unit_price: activeUnit.price,
        quantity: nextQty,
        subtotal: nextQty * activeUnit.price,
      };
      const isNeg = requestedBaseQty > stockAvailable || stockAvailable <= 0;
      set({
        cart: updated,
        stockWarning: isNeg
          ? `Peringatan: "${product.product_name}" akan menggunakan stok minus (sisa: ${stockAvailable - requestedBaseQty} ${baseUnitSymbol}).`
          : null,
      });
      return { ok: true, isNegativeStock: isNeg };
    }

    const initialFactor = preferredUnit.factor || 1;
    if (!allowNegativeStock && (stockAvailable <= 0 || initialFactor > stockAvailable)) {
      const reason =
        stockAvailable <= 0
          ? `Stok "${product.product_name}" habis dan penjualan stok minus dinonaktifkan.`
          : `Stok "${product.product_name}" tidak mencukupi untuk satuan ${preferredUnit.unit_name} (tersedia: ${stockAvailable} ${baseUnitSymbol}, dibutuhkan: ${initialFactor} ${baseUnitSymbol}).`;
      set({ stockWarning: reason });
      return { ok: false, reason };
    }

    const newItem: CartItem = {
      product_id: product.product_id,
      product_variant_id: product.product_variant_id,
      product_name: product.product_name,
      variant_name: product.variant_name,
      sku: product.sku,
      unit_price: preferredUnit.price,
      base_price: Number(product.price),
      quantity: 1,
      discount_amount: 0,
      subtotal: preferredUnit.price,
      unit_id: preferredUnit.unit_id,
      unit_name: preferredUnit.unit_name,
      unit_symbol: preferredUnit.unit_symbol,
      conversion_factor: initialFactor,
      stock_available: stockAvailable,
      available_units: serverUnits,
    };
    const isNeg = stockAvailable < initialFactor;
    set({
      cart: [...cart, newItem],
      stockWarning: isNeg
        ? `Peringatan: "${product.product_name}" akan menggunakan stok minus (sisa: ${stockAvailable - initialFactor} ${baseUnitSymbol}).`
        : null,
    });
    return { ok: true, isNegativeStock: isNeg };
  },

  updateQuantity: (variantId, delta) => {
    const { cart, allowNegativeStock } = get();
    const target = cart.find((i) => i.product_variant_id === variantId);
    if (!target) return { ok: false };

    const newQty = target.quantity + delta;
    if (newQty <= 0) {
      set({ cart: cart.filter((i) => i.product_variant_id !== variantId), stockWarning: null });
      return { ok: true };
    }

    const factor = target.conversion_factor || 1;
    const requestedBaseQty = newQty * factor;
    const stockAvailable = Number(target.stock_available ?? 0);

    if (delta > 0 && !allowNegativeStock && requestedBaseQty > stockAvailable) {
      const reason = `Stok "${target.product_name}" tidak mencukupi (maksimal ${stockAvailable} satuan dasar).`;
      set({ stockWarning: reason });
      return { ok: false, reason };
    }

    const updated = cart.map((item) =>
      item.product_variant_id === variantId
        ? { ...item, quantity: newQty, subtotal: newQty * item.unit_price }
        : item
    );
    const isNeg = requestedBaseQty > stockAvailable || stockAvailable <= 0;
    set({
      cart: updated,
      stockWarning: isNeg && allowNegativeStock
        ? `Peringatan: "${target.product_name}" melebihi stok tersedia (${stockAvailable}).`
        : null,
    });
    return { ok: true, isNegativeStock: isNeg };
  },

  setItemQuantity: (variantId, quantity) => {
    const { cart, allowNegativeStock } = get();
    const target = cart.find((i) => i.product_variant_id === variantId);
    if (!target) return { ok: false };

    const safeQty = Math.max(1, Math.floor(quantity || 1));
    const factor = target.conversion_factor || 1;
    const requestedBaseQty = safeQty * factor;
    const stockAvailable = Number(target.stock_available ?? 0);

    if (!allowNegativeStock && requestedBaseQty > stockAvailable) {
      const reason = `Jumlah melebihi stok tersedia "${target.product_name}" (${stockAvailable} satuan dasar).`;
      set({ stockWarning: reason });
      return { ok: false, reason };
    }

    const updated = cart.map((item) =>
      item.product_variant_id === variantId
        ? { ...item, quantity: safeQty, subtotal: safeQty * item.unit_price }
        : item
    );
    const isNeg = requestedBaseQty > stockAvailable || stockAvailable <= 0;
    set({
      cart: updated,
      stockWarning: isNeg && allowNegativeStock
        ? `Peringatan: "${target.product_name}" melebihi stok tersedia (${stockAvailable}).`
        : null,
    });
    return { ok: true, isNegativeStock: isNeg };
  },

  setItemNote: (variantId, note) => {
    const { cart } = get();
    const updated = cart.map((item) =>
      item.product_variant_id === variantId
        ? { ...item, note: note.trim() ? note : undefined }
        : item
    );
    set({ cart: updated });
  },

  updateItemUnit: (variantId, unitName) => {
    const { cart, allowNegativeStock } = get();
    const target = cart.find((i) => i.product_variant_id === variantId);
    if (!target || !target.available_units) return { ok: false };

    const found = target.available_units.find((u) => u.unit_name === unitName);
    if (!found) return { ok: false };

    const requestedBaseQty = target.quantity * found.factor;
    const stockAvailable = Number(target.stock_available ?? 0);

    if (!allowNegativeStock && requestedBaseQty > stockAvailable) {
      const reason = `Stok "${target.product_name}" tidak cukup untuk satuan ${found.unit_name} (butuh ${requestedBaseQty}, tersedia ${stockAvailable}).`;
      set({ stockWarning: reason });
      return { ok: false, reason };
    }

    const updated = cart.map((item) =>
      item.product_variant_id === variantId
        ? {
            ...item,
            unit_id: found.unit_id,
            unit_name: found.unit_name,
            unit_symbol: found.unit_symbol,
            conversion_factor: found.factor,
            unit_price: found.price,
            subtotal: item.quantity * found.price,
          }
        : item
    );
    const isNeg = requestedBaseQty > stockAvailable || stockAvailable <= 0;
    set({
      cart: updated,
      stockWarning: isNeg && allowNegativeStock
        ? `Peringatan: "${target.product_name}" (${found.unit_name}) melebihi stok tersedia (${stockAvailable}).`
        : null,
    });
    return { ok: true, isNegativeStock: isNeg };
  },

  removeItem: (variantId) => {
    const { cart } = get();
    set({ cart: cart.filter((i) => i.product_variant_id !== variantId) });
  },

  clearCart: () =>
    set({
      cart: [],
      customerId: null,
      customerName: 'Pelanggan Umum',
      customerPhone: '',
      customerTier: 'Reguler',
      customerPoints: 0,
      customerStoreCredit: 0,
      recipientId: null,
      recipientName: '',
      recipientPhone: '',
      recipientNotes: '',
      customerRecipients: [],
      orderNote: '',
      redeemedPoints: 0,
      pointsDiscount: 0,
      approvalRequestNumber: null,
      stockWarning: null,
      disableRounding: false,
    }),

  removeCustomer: () =>
    set({
      customerId: null,
      customerName: 'Pelanggan Umum',
      customerPhone: '',
      customerTier: 'Reguler',
      customerPoints: 0,
      customerStoreCredit: 0,
      recipientId: null,
      recipientName: '',
      recipientPhone: '',
      recipientNotes: '',
      customerRecipients: [],
      redeemedPoints: 0,
      pointsDiscount: 0,
    }),
  setActiveShift: (shift) => set({ activeShift: shift }),
  setSelectedCategory: (cat) => set({ selectedCategory: cat }),
  setCustomerName: (name) => set({ customerName: name }),
  setLastSale: (sale) => set({ lastSale: sale }),
  setIsReceiptModalOpen: (open) => set({ isReceiptModalOpen: open }),
  setIsShiftModalOpen: (open) => set({ isShiftModalOpen: open }),
  setIsPaymentModalOpen: (open) => set({ isPaymentModalOpen: open }),

  getSubtotal: () => {
    return get().cart.reduce((acc, item) => acc + item.subtotal, 0);
  },

  getTierDiscountAmount: () => {
    const { customerName, customerTier, getSubtotal } = get();
    if (customerName === 'Pelanggan Umum') return 0;
    const subtotal = getSubtotal();
    if (subtotal <= 0) return 0;
    const tier = getTierConfig(customerTier);
    if (!tier.discountPercent || tier.discountPercent <= 0) return 0;
    return Math.round(subtotal * (tier.discountPercent / 100));
  },

  getTotalDiscounts: () => {
    const manualAndItemDiscounts = get().cart.reduce((acc, item) => acc + item.discount_amount, 0);
    return manualAndItemDiscounts + get().getTierDiscountAmount();
  },

  getTaxAmount: () => {
    const net = Math.max(0, get().getSubtotal() - get().getTotalDiscounts() - get().pointsDiscount);
    const { taxEnabled, taxRate, taxInclusive } = getEffectiveTaxConfig();
    if (!taxEnabled || taxRate <= 0 || net <= 0) return 0;
    if (taxInclusive) {
      return Math.round(net - net / (1 + taxRate / 100));
    }
    return Math.round(net * (taxRate / 100));
  },

  getRoundingAmount: () => {
    if (get().disableRounding) return 0;
    const net = Math.max(0, get().getSubtotal() - get().getTotalDiscounts() - get().pointsDiscount);
    const { taxInclusive, roundingMode, roundingDirection } = getEffectiveTaxConfig();
    const tax = get().getTaxAmount();
    const baseTotal = taxInclusive ? net : net + tax;
    if (!roundingMode || roundingMode <= 0 || baseTotal <= 0) return 0;
    const rounded =
      roundingDirection === 'ceil'
        ? Math.ceil(baseTotal / roundingMode) * roundingMode
        : Math.round(baseTotal / roundingMode) * roundingMode;
    return rounded - baseTotal;
  },

  getGrandTotal: () => {
    const net = Math.max(0, get().getSubtotal() - get().getTotalDiscounts() - get().pointsDiscount);
    const { taxInclusive } = getEffectiveTaxConfig();
    const tax = get().getTaxAmount();
    const rounding = get().getRoundingAmount();
    const baseTotal = taxInclusive ? net : net + tax;
    return Math.max(0, baseTotal + rounding);
  },
}));

// Persistensi selektif per (tenantId, userId, branchId) untuk cart & per (tenantId, userId) untuk heldOrders.
// Tidak pernah menulis state otorisasi sementara (approvalRequestNumber) maupun modal/UI state.
usePosStore.subscribe((state, prevState) => {
  const ctx = state.persistenceContext;
  if (!ctx || ctx.tenantId <= 0 || ctx.userId <= 0) return;

  const contextChanged =
    prevState.persistenceContext?.tenantId !== ctx.tenantId ||
    prevState.persistenceContext?.userId !== ctx.userId ||
    prevState.persistenceContext?.branchId !== ctx.branchId;

  if (contextChanged) return;

  const cartFieldsChanged =
    state.cart !== prevState.cart ||
    state.customerId !== prevState.customerId ||
    state.customerName !== prevState.customerName ||
    state.customerPhone !== prevState.customerPhone ||
    state.customerTier !== prevState.customerTier ||
    state.customerPoints !== prevState.customerPoints ||
    state.recipientId !== prevState.recipientId ||
    state.recipientName !== prevState.recipientName ||
    state.recipientPhone !== prevState.recipientPhone ||
    state.recipientNotes !== prevState.recipientNotes ||
    state.orderNote !== prevState.orderNote ||
    state.orderType !== prevState.orderType ||
    state.selectedTable !== prevState.selectedTable ||
    state.disableRounding !== prevState.disableRounding ||
    state.redeemedPoints !== prevState.redeemedPoints ||
    state.pointsDiscount !== prevState.pointsDiscount ||
    state.activeWarehouseId !== prevState.activeWarehouseId;

  if (cartFieldsChanged) {
    savePersistedCart(ctx, {
      cart: state.cart,
      customerId: state.customerId,
      customerName: state.customerName,
      customerPhone: state.customerPhone,
      customerTier: state.customerTier,
      customerPoints: state.customerPoints,
      recipientId: state.recipientId,
      recipientName: state.recipientName,
      recipientPhone: state.recipientPhone,
      recipientNotes: state.recipientNotes,
      orderNote: state.orderNote,
      orderType: state.orderType,
      selectedTable: state.selectedTable,
      disableRounding: state.disableRounding,
      redeemedPoints: state.redeemedPoints,
      pointsDiscount: state.pointsDiscount,
      warehouseId: state.activeWarehouseId,
    });
  }

  if (state.heldOrders !== prevState.heldOrders) {
    savePersistedHeldOrders(ctx, state.heldOrders);
  }
});
