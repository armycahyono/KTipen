import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
  Banknote,
  Barcode,
  Camera,
  CreditCard,
  LayoutGrid,
  List,
  MessageSquare,
  Minus,
  Package,
  PauseCircle,
  Percent,
  Plus,
  RefreshCw,
  Search,
  ShoppingCart,
  Trash2,
  User,
  UserCheck,
  UtensilsCrossed,
  X,
} from 'lucide-react';
import {
  ktipenPosService,
  type PosContextResponse,
  type PosProductItem,
  type PosTable,
  type ReceiptData,
} from '../../services/api/ktipenPosService';
import { usePosStore } from '../../stores/usePosStore';
import { useExperience } from '../../hooks/useExperience';
import { KtipenReceiptModal } from './components/KtipenReceiptModal';
import { KtipenShiftModal } from './components/KtipenShiftModal';
import { KtipenCameraScannerModal } from './components/KtipenCameraScannerModal';
import {
  KtipenCustomerModal,
  KtipenRecipientModal,
  KtipenTableModal,
  type SelectedCustomer,
  type SelectedRecipient,
} from './components/KtipenCustomerRecipientModals';

interface PosCashierScreenProps {
  headerSlot?: React.ReactNode;
}

interface CartLine {
  key: string;
  product_id: number;
  product_variant_id: number;
  product_name: string;
  variant_name: string;
  sku: string;
  unit_id: number | null;
  unit_symbol: string;
  conversion_factor: number;
  unit_price: number;
  quantity: number;
  discount_amount: number;
  notes: string;
  stock_available: number | null;
  available_units: Array<{
    unit_id: number | null;
    unit_symbol: string;
    conversion_factor: number;
    selling_price: number;
  }>;
}

const fmtIdr = (n: number | string | null | undefined): string => {
  const v = Number(n ?? 0);
  if (!Number.isFinite(v)) return '0';
  return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Math.round(v));
};

const parseIdrInput = (raw: string): string => {
  const digits = raw.replace(/[^\d]/g, '');
  if (!digits) return '';
  return new Intl.NumberFormat('id-ID').format(Number(digits));
};

const toNum = (formatted: string): number => {
  const digits = formatted.replace(/[^\d]/g, '');
  return digits ? Number(digits) : 0;
};

const extractErr = (err: any, fallback: string): string => {
  const data = err?.response?.data;
  if (data?.errors && typeof data.errors === 'object') {
    const first = Object.values(data.errors).flat()[0];
    if (typeof first === 'string' && first.trim()) return first;
  }
  return data?.detail || data?.message || err?.message || fallback;
};

export const PosCashierScreen: React.FC<PosCashierScreenProps> = ({ headerSlot }) => {
  const searchInputRef = useRef<HTMLInputElement | null>(null);
  const [toast, setToast] = useState<{ type: 'success' | 'error'; text: string } | null>(null);
  const storeActiveBranchId = usePosStore((s) => s.activeBranchId);
  const storeShiftModalOpen = usePosStore((s) => s.isShiftModalOpen);
  const setStoreShiftModalOpen = usePosStore((s) => s.setIsShiftModalOpen);
  const setStoreActiveShift = usePosStore((s) => s.setActiveShift);

  // Context
  const [ctx, setCtx] = useState<PosContextResponse | null>(null);
  const [branchId, setBranchId] = useState<number>(0);
  const [warehouseId, setWarehouseId] = useState<number>(0);
  const [activeShift, setActiveShift] = useState<any>(null);
  const [shiftSummary, setShiftSummary] = useState<any>(null);
  const [tables, setTables] = useState<PosTable[]>([]);

  // Products & Catalog View
  const [products, setProducts] = useState<PosProductItem[]>([]);
  const [search, setSearch] = useState('');
  const [selectedCategory, setSelectedCategory] = useState<string>('');
  const [loadingProducts, setLoadingProducts] = useState(false);
  const [catalogViewMode, setCatalogViewMode] = useState<'card' | 'list'>('card');
  const [cameraScannerOpen, setCameraScannerOpen] = useState(false);

  // Cart & Order Metadata
  const [cart, setCart] = useState<CartLine[]>([]);
  const [editingQtyKey, setEditingQtyKey] = useState<string | null>(null);
  const [qtyDraft, setQtyDraft] = useState('');
  const [editingNoteKey, setEditingNoteKey] = useState<string | null>(null);
  const [orderNote, setOrderNote] = useState('');
  const [showOrderNote, setShowOrderNote] = useState(false);
  const [clearConfirmOpen, setClearConfirmOpen] = useState(false);
  const [activeHeldId, setActiveHeldId] = useState<number | null>(null);
  const [mobileCartOpen, setMobileCartOpen] = useState(false);

  // Customer, Recipient & F&B Table
  const [customer, setCustomer] = useState<SelectedCustomer>({ id: null, name: 'Pelanggan Umum', phone: null });
  const [customerRecipients, setCustomerRecipients] = useState<any[]>([]);
  const [recipient, setRecipient] = useState<SelectedRecipient | null>(null);
  const [orderType, setOrderType] = useState<'pos' | 'dine_in' | 'takeaway'>('pos');
  const [selectedTable, setSelectedTable] = useState<PosTable | null>(null);

  // Discount Modal State
  const [discountModalOpen, setDiscountModalOpen] = useState(false);
  const [discountType, setDiscountType] = useState<'nominal' | 'percent'>('nominal');
  const [discountDraft, setDiscountDraft] = useState('');
  const [appliedDiscount, setAppliedDiscount] = useState<{ type: 'nominal' | 'percent'; value: number }>({
    type: 'nominal',
    value: 0,
  });

  // Modals
  const [shiftModalOpen, setShiftModalOpen] = useState(false);
  const [customerModalOpen, setCustomerModalOpen] = useState(false);
  const [recipientModalOpen, setRecipientModalOpen] = useState(false);
  const [tableModalOpen, setTableModalOpen] = useState(false);
  const [heldModalOpen, setHeldModalOpen] = useState(false);
  const [heldList, setHeldList] = useState<any[]>([]);
  const [holdLabel, setHoldLabel] = useState('');

  // Payment Modal State (Single & Split)
  const [paymentModalOpen, setPaymentModalOpen] = useState(false);
  const [paymentMode, setPaymentMode] = useState<'single' | 'split'>('single');
  const [paymentMethodId, setPaymentMethodId] = useState<number>(0);
  const [tenderInput, setTenderInput] = useState('');
  const [paymentRef, setPaymentRef] = useState('');
  const [splitMethod1Id, setSplitMethod1Id] = useState<number>(0);
  const [splitAmount1, setSplitAmount1] = useState('');
  const [splitMethod2Id, setSplitMethod2Id] = useState<number>(0);
  const [splitAmount2, setSplitAmount2] = useState('');
  const [checkoutIdempKey, setCheckoutIdempKey] = useState('');
  const [processingCheckout, setProcessingCheckout] = useState(false);

  const [receiptModalData, setReceiptModalData] = useState<ReceiptData | null>(null);

  const notify = useCallback((type: 'success' | 'error', text: string) => {
    setToast({ type, text });
    window.setTimeout(() => setToast((p) => (p?.text === text ? null : p)), 4000);
  }, []);

  const resolveCorrelatedWarehouse = useCallback(
    (targetBranchId: number, warehouses: PosContextResponse['warehouses']): number => {
      if (!warehouses || warehouses.length === 0) return 0;
      const byDefaultLink = warehouses.find((w) => w.default_branch_ids?.includes(targetBranchId));
      if (byDefaultLink) return byDefaultLink.id;
      const byLink = warehouses.find((w) => w.branch_ids?.includes(targetBranchId));
      if (byLink) return byLink.id;
      const globalDef = warehouses.find((w) => w.is_default);
      return globalDef ? globalDef.id : warehouses[0].id;
    },
    []
  );

  const loadContext = useCallback(async () => {
    try {
      const data = await ktipenPosService.getContext();
      setCtx(data);
      const preferredBranch =
        data.branches?.find((b) => b.id === storeActiveBranchId)?.id || data.branches?.[0]?.id || 0;
      const correlatedWh = resolveCorrelatedWarehouse(preferredBranch, data.warehouses || []);
      setBranchId(preferredBranch);
      setWarehouseId(correlatedWh);
      const methods = data.payment_methods || [];
      setPaymentMethodId((prev) => prev || (methods[0]?.id || 0));
      setSplitMethod1Id((prev) => prev || (methods[0]?.id || 0));
      setSplitMethod2Id((prev) => prev || (methods[1]?.id || methods[0]?.id || 0));
      setTables(Array.isArray(data.tables) ? data.tables : []);
      setActiveShift(data.active_shift || null);
      setStoreActiveShift((data.active_shift as any) || null);
      if (data.active_shift?.id) {
        const sum = await ktipenPosService.getShiftSummary(data.active_shift.id).catch(() => null);
        setShiftSummary(sum);
      } else {
        setShiftSummary(null);
      }
    } catch (err) {
      notify('error', extractErr(err, 'Gagal memuat konteks kasir POS.'));
    }
  }, [notify, storeActiveBranchId, resolveCorrelatedWarehouse, setStoreActiveShift]);

  // Sync branch & correlated warehouse when user switches branch in BusinessHeader
  useEffect(() => {
    if (!ctx || !storeActiveBranchId) return;
    const validBranch = ctx.branches?.find((b) => b.id === storeActiveBranchId);
    if (validBranch) {
      setBranchId(validBranch.id);
      setWarehouseId(resolveCorrelatedWarehouse(validBranch.id, ctx.warehouses || []));
      setSelectedTable(null);
    }
  }, [storeActiveBranchId, ctx, resolveCorrelatedWarehouse]);

  // Open Shift modal when triggered from BusinessHeader
  useEffect(() => {
    if (storeShiftModalOpen) {
      setShiftModalOpen(true);
      setStoreShiftModalOpen(false);
    }
  }, [storeShiftModalOpen, setStoreShiftModalOpen]);

  const loadProducts = useCallback(async () => {
    if (!warehouseId) return;
    setLoadingProducts(true);
    try {
      const items = await ktipenPosService.listProducts({
        warehouse_id: warehouseId,
        search: search.trim() || undefined,
      });
      setProducts(items);
    } catch (err) {
      notify('error', extractErr(err, 'Gagal memuat produk POS.'));
    } finally {
      setLoadingProducts(false);
    }
  }, [warehouseId, search, notify]);

  useEffect(() => {
    loadContext();
  }, [loadContext]);

  useEffect(() => {
    loadProducts();
  }, [loadProducts]);

  const { operationalSettings } = useExperience();
  const posSettings = ctx?.pos_settings;
  const canTableManagement = Boolean(
    posSettings?.enable_table_management ?? operationalSettings?.enable_table_management ?? false
  );
  const canDineInTakeaway = Boolean(
    posSettings?.enable_dine_in_takeaway ?? operationalSettings?.enable_dine_in_takeaway ?? false
  );
  const recipientMode = posSettings?.recipient_mode || operationalSettings?.recipient_mode || 'optional';
  const allowNegativeStock = Boolean(
    posSettings?.allow_negative_stock ?? operationalSettings?.allow_negative_stock ?? false
  );

  const categories = useMemo(() => {
    const map = new Map<string, string>();
    products.forEach((p) => {
      if (p.category_id && p.category_name) {
        map.set(String(p.category_id), p.category_name);
      }
    });
    return Array.from(map.entries()).map(([id, name]) => ({ id, name }));
  }, [products]);

  const visibleProducts = useMemo(() => {
    if (!selectedCategory) return products;
    return products.filter((p) => String(p.category_id || '') === selectedCategory);
  }, [products, selectedCategory]);

  const addToCart = useCallback(
    (prod: PosProductItem, unitId?: number | null) => {
      const chosenUnit =
        unitId && prod.unit_conversions.length > 0
          ? prod.unit_conversions.find((u) => u.unit_id === unitId)
          : null;

      const resolvedUnitId = chosenUnit ? chosenUnit.unit_id : prod.base_unit_id;
      const resolvedSymbol = chosenUnit ? chosenUnit.unit_symbol : prod.base_unit_symbol || 'PCS';
      const resolvedFactor = chosenUnit ? Number(chosenUnit.conversion_factor || 1) : 1;
      const resolvedPrice = Number(chosenUnit ? chosenUnit.selling_price : prod.selling_price);
      const stockNum = prod.stock_available === null ? null : Number(prod.stock_available);
      const key = `${prod.product_variant_id}:${resolvedUnitId ?? 0}`;

      const availableUnits = [
        {
          unit_id: prod.base_unit_id,
          unit_symbol: prod.base_unit_symbol || 'PCS',
          conversion_factor: 1,
          selling_price: Number(prod.selling_price),
        },
        ...(prod.unit_conversions || []).map((u) => ({
          unit_id: u.unit_id,
          unit_symbol: u.unit_symbol,
          conversion_factor: Number(u.conversion_factor || 1),
          selling_price: Number(u.selling_price),
        })),
      ];

      setCart((prev) => {
        const existing = prev.find((c) => c.key === key);
        const nextQty = (existing?.quantity || 0) + 1;
        const usedBaseOther = prev
          .filter((c) => c.product_variant_id === prod.product_variant_id && c.key !== key)
          .reduce((sum, c) => sum + c.quantity * c.conversion_factor, 0);
        if (stockNum !== null && !allowNegativeStock && usedBaseOther + nextQty * resolvedFactor > stockNum) {
          notify('error', `Stok ${prod.product_name} tersisa ${stockNum} ${prod.base_unit_symbol}.`);
          return prev;
        }
        if (existing) {
          return prev.map((c) => (c.key === key ? { ...c, quantity: nextQty } : c));
        }
        return [
          ...prev,
          {
            key,
            product_id: prod.product_id,
            product_variant_id: prod.product_variant_id,
            product_name: prod.product_name,
            variant_name: prod.variant_name,
            sku: prod.sku,
            unit_id: resolvedUnitId,
            unit_symbol: resolvedSymbol,
            conversion_factor: resolvedFactor,
            unit_price: resolvedPrice,
            quantity: 1,
            discount_amount: 0,
            notes: '',
            stock_available: stockNum,
            available_units: availableUnits,
          },
        ];
      });
    },
    [allowNegativeStock, notify]
  );

  const handleBarcodeCode = useCallback(
    async (code: string) => {
      if (!code.trim() || !warehouseId) return false;
      try {
        const found = await ktipenPosService.lookupBarcode(code.trim(), warehouseId);
        if (found) {
          addToCart(
            {
              product_id: found.product_id,
              product_code: found.product_code || '',
              product_name: found.product_name,
              product_type: found.product_type || 'goods',
              track_inventory: Boolean(found.track_inventory),
              category_id: null,
              category_name: null,
              product_variant_id: found.product_variant_id,
              sku: found.sku,
              variant_name: found.variant_name,
              barcode: found.barcode,
              selling_price: found.selling_price,
              base_unit_id: found.base_unit_id,
              base_unit_symbol: found.base_unit_symbol || 'PCS',
              base_unit_name: found.base_unit_name || 'Pieces',
              stock_available: found.stock_available,
              unit_conversions: found.unit_conversions || [],
            },
            found.unit_id
          );
          notify('success', `${found.product_name} ditambahkan ke keranjang.`);
          return true;
        }
      } catch {
        // keep search filter active if not an exact barcode
      }
      return false;
    },
    [warehouseId, addToCart, notify]
  );

  const handleBarcodeEnter = async (e: React.KeyboardEvent<HTMLInputElement>) => {
    if (e.key !== 'Enter' || !search.trim() || !warehouseId) return;
    e.preventDefault();
    const ok = await handleBarcodeCode(search.trim());
    if (ok) {
      setSearch('');
    }
  };

  const subtotal = useMemo(
    () => cart.reduce((acc, item) => acc + item.unit_price * item.quantity - item.discount_amount, 0),
    [cart]
  );

  const discountVal = useMemo(() => {
    if (appliedDiscount.value <= 0) return 0;
    if (appliedDiscount.type === 'percent') {
      return Math.min(subtotal, Math.round((subtotal * Math.min(100, appliedDiscount.value)) / 100));
    }
    return Math.min(subtotal, appliedDiscount.value);
  }, [appliedDiscount, subtotal]);

  const grandTotal = Math.max(0, subtotal - discountVal);
  const totalQty = useMemo(() => cart.reduce((acc, i) => acc + i.quantity, 0), [cart]);

  const selectedPm = useMemo(
    () => ctx?.payment_methods.find((pm) => pm.id === paymentMethodId) || null,
    [ctx, paymentMethodId]
  );

  const validateBeforePayment = useCallback((): boolean => {
    if (cart.length === 0) {
      notify('error', 'Keranjang belanja masih kosong.');
      return false;
    }
    if (!activeShift) {
      notify('error', 'Buka shift kasir terlebih dahulu sebelum memproses pembayaran.');
      setShiftModalOpen(true);
      return false;
    }
    if (recipientMode === 'required' && !recipient?.name?.trim()) {
      notify('error', 'Penerima barang wajib diisi sebelum menyelesaikan transaksi.');
      setRecipientModalOpen(true);
      return false;
    }
    return true;
  }, [cart.length, activeShift, recipientMode, recipient, notify]);

  const openPaymentModal = useCallback(() => {
    if (!validateBeforePayment()) return;
    setCheckoutIdempKey(`POS-${Date.now()}-${Math.random().toString(36).slice(2, 8).toUpperCase()}`);
    setPaymentMode('single');
    setTenderInput(fmtIdr(grandTotal));
    const half = Math.floor(grandTotal / 2);
    setSplitAmount1(fmtIdr(half));
    setSplitAmount2(fmtIdr(grandTotal - half));
    setPaymentRef('');
    setPaymentModalOpen(true);
  }, [validateBeforePayment, grandTotal]);

  const openHeldModal = useCallback(async () => {
    setHeldModalOpen(true);
    try {
      const items = await ktipenPosService.listHeld(branchId || undefined);
      setHeldList(items);
    } catch (err) {
      notify('error', extractErr(err, 'Gagal memuat transaksi tertahan.'));
    }
  }, [branchId, notify]);

  // Global Keyboard Shortcuts (F2, F3, F4, F8, F9, Esc)
  useEffect(() => {
    const onKeyDown = (e: KeyboardEvent) => {
      if (e.key === 'F2') {
        e.preventDefault();
        searchInputRef.current?.focus();
      } else if (e.key === 'F3') {
        e.preventDefault();
        setCustomerModalOpen(true);
      } else if (e.key === 'F4' && ctx?.permissions.can_discount) {
        e.preventDefault();
        setDiscountType(appliedDiscount.type);
        setDiscountDraft(appliedDiscount.value > 0 ? (appliedDiscount.type === 'nominal' ? fmtIdr(appliedDiscount.value) : String(appliedDiscount.value)) : '');
        setDiscountModalOpen(true);
      } else if (e.key === 'F8') {
        e.preventDefault();
        openPaymentModal();
      } else if (e.key === 'F9') {
        e.preventDefault();
        openHeldModal();
      } else if (e.key === 'Escape') {
        setPaymentModalOpen(false);
        setShiftModalOpen(false);
        setHeldModalOpen(false);
        setCustomerModalOpen(false);
        setRecipientModalOpen(false);
        setTableModalOpen(false);
        setDiscountModalOpen(false);
        setClearConfirmOpen(false);
        setReceiptModalData(null);
        setMobileCartOpen(false);
      }
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [ctx?.permissions.can_discount, appliedDiscount, openPaymentModal, openHeldModal]);

  const executeCheckoutPayload = async (paymentsList: Array<{ payment_method_id: number; tender_amount: number; payment_reference?: string }>, idempKey: string) => {
    if (!branchId || !warehouseId || cart.length === 0) return;
    setProcessingCheckout(true);
    try {
      const sale = await ktipenPosService.checkout({
        branch_id: branchId,
        warehouse_id: warehouseId,
        cashier_shift_id: activeShift?.id,
        customer_id: customer.id,
        recipient_id: recipientMode !== 'off' ? recipient?.id : null,
        recipient_name: recipientMode !== 'off' ? recipient?.name : null,
        recipient_phone: recipientMode !== 'off' ? recipient?.phone : null,
        recipient_notes: recipientMode !== 'off' ? recipient?.notes : null,
        order_type: canDineInTakeaway ? orderType : 'pos',
        table_id:
          canDineInTakeaway && canTableManagement && orderType === 'dine_in' && selectedTable
            ? selectedTable.id
            : null,
        table_number:
          canDineInTakeaway && canTableManagement && orderType === 'dine_in' && selectedTable
            ? selectedTable.table_number
            : null,
        payments: paymentsList,
        discount_amount: appliedDiscount.type === 'nominal' && discountVal > 0 ? discountVal : undefined,
        discount_percent: appliedDiscount.type === 'percent' && appliedDiscount.value > 0 ? appliedDiscount.value : undefined,
        idempotency_key: idempKey,
        held_transaction_id: activeHeldId,
        notes: orderNote.trim() || undefined,
        items: cart.map((c) => ({
          product_id: c.product_id,
          product_variant_id: c.product_variant_id,
          unit_id: c.unit_id,
          quantity: c.quantity,
          discount_amount: c.discount_amount > 0 ? c.discount_amount : undefined,
          notes: c.notes.trim() || undefined,
        })),
      });

      setPaymentModalOpen(false);
      setMobileCartOpen(false);
      setCart([]);
      setAppliedDiscount({ type: 'nominal', value: 0 });
      setOrderNote('');
      setShowOrderNote(false);
      setActiveHeldId(null);
      setSelectedTable(null);

      const receipt = sale.receipt_snapshot || (await ktipenPosService.getReceipt(sale.id));
      setReceiptModalData(receipt);
      notify('success', `Transaksi ${sale.invoice_number} berhasil!`);
      await Promise.all([loadProducts(), loadContext()]);
    } catch (err) {
      notify('error', extractErr(err, 'Gagal memproses checkout transaksi.'));
    } finally {
      setProcessingCheckout(false);
    }
  };

  const handleExactCashCheckout = async () => {
    if (!validateBeforePayment()) return;
    const cashPm = ctx?.payment_methods.find((pm) => pm.is_cash) || ctx?.payment_methods[0];
    if (!cashPm) {
      notify('error', 'Metode pembayaran tunai tidak tersedia.');
      return;
    }
    const idemp = `POS-CASH-${Date.now()}-${Math.random().toString(36).slice(2, 7).toUpperCase()}`;
    await executeCheckoutPayload([{ payment_method_id: cashPm.id, tender_amount: grandTotal }], idemp);
  };

  const handleCheckoutSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (paymentMode === 'single') {
      const tenderNum = selectedPm?.is_cash ? toNum(tenderInput) : grandTotal;
      await executeCheckoutPayload(
        [
          {
            payment_method_id: paymentMethodId,
            tender_amount: tenderNum,
            payment_reference: paymentRef.trim() || undefined,
          },
        ],
        checkoutIdempKey || `POS-${Date.now()}`
      );
    } else {
      const amt1 = toNum(splitAmount1);
      const amt2 = toNum(splitAmount2);
      if (amt1 <= 0 || amt2 <= 0) {
        notify('error', 'Nominal kedua metode split payment harus lebih dari 0.');
        return;
      }
      if (amt1 + amt2 < grandTotal) {
        notify('error', 'Total split payment masih kurang dari grand total.');
        return;
      }
      await executeCheckoutPayload(
        [
          { payment_method_id: splitMethod1Id, tender_amount: amt1 },
          { payment_method_id: splitMethod2Id, tender_amount: amt2 },
        ],
        checkoutIdempKey || `POS-SPLIT-${Date.now()}`
      );
    }
  };

  const handleSelectCustomer = async (selected: SelectedCustomer, preselectedRecipient?: SelectedRecipient | null) => {
    setCustomer(selected);
    setRecipient(preselectedRecipient ?? null);
    setCustomerRecipients([]);

    if (!selected.id || recipientMode === 'off') return;
    try {
      const list = await ktipenPosService.listRecipients(selected.id);
      setCustomerRecipients(list);
      if (preselectedRecipient) return;
      if (list.length === 1) {
        setRecipient({
          id: list[0].id,
          name: list[0].name,
          phone: list[0].phone,
          notes: list[0].notes,
        });
      } else if (list.length > 1) {
        setRecipientModalOpen(true);
      }
    } catch {
      // ignore if recipients fail to load
    }
  };

  const handleHoldCart = async () => {
    if (!branchId || cart.length === 0) return;
    try {
      await ktipenPosService.createHeld({
        branch_id: branchId,
        warehouse_id: warehouseId || undefined,
        customer_id: customer.id,
        label: holdLabel.trim() || `Nota ${new Date().toLocaleTimeString('id-ID')}`,
        cart_payload: {
          items: cart,
          appliedDiscount,
          customer,
          recipient,
          orderNote,
          orderType,
          selectedTable,
        },
      });
      setCart([]);
      setAppliedDiscount({ type: 'nominal', value: 0 });
      setOrderNote('');
      setHoldLabel('');
      notify('success', 'Keranjang berhasil ditahan.');
      const items = await ktipenPosService.listHeld(branchId);
      setHeldList(items);
    } catch (err) {
      notify('error', extractErr(err, 'Gagal menahan transaksi.'));
    }
  };

  const recallHeld = (held: any) => {
    const payload = held.cart_payload || {};
    if (Array.isArray(payload.items)) {
      setCart(payload.items);
      if (payload.appliedDiscount) setAppliedDiscount(payload.appliedDiscount);
      if (payload.customer) setCustomer(payload.customer);
      if (payload.recipient) setRecipient(payload.recipient);
      if (payload.orderNote) setOrderNote(payload.orderNote);
      if (payload.orderType && canDineInTakeaway) {
        setOrderType(payload.orderType);
      } else {
        setOrderType('pos');
      }
      if (
        payload.selectedTable &&
        canDineInTakeaway &&
        canTableManagement &&
        (payload.orderType ?? 'pos') === 'dine_in'
      ) {
        setSelectedTable(payload.selectedTable);
      } else {
        setSelectedTable(null);
      }
      setActiveHeldId(held.id);
      setHeldModalOpen(false);
      notify('success', `Nota tertahan "${held.label || held.hold_code}" dibuka kembali.`);
    }
  };

  const commitQtyEdit = (key: string) => {
    const parsed = parseInt(qtyDraft, 10);
    if (!Number.isNaN(parsed) && parsed >= 1) {
      setCart((prev) => {
        const target = prev.find((c) => c.key === key);
        if (!target) return prev;
        const usedBaseOther = prev
          .filter((c) => c.product_variant_id === target.product_variant_id && c.key !== key)
          .reduce((sum, c) => sum + c.quantity * c.conversion_factor, 0);
        if (
          target.stock_available !== null &&
          !allowNegativeStock &&
          usedBaseOther + parsed * target.conversion_factor > target.stock_available
        ) {
          notify('error', `Stok ${target.product_name} tersisa ${target.stock_available} satuan dasar.`);
          return prev;
        }
        return prev.map((c) => (c.key === key ? { ...c, quantity: parsed } : c));
      });
    }
    setEditingQtyKey(null);
  };

  const renderCartPanel = () => (
    <div className="flex flex-col h-full bg-white">
      {/* Cart Header: Judul kiri, jumlah isi keranjang kanan */}
      <div className="px-4 py-3 border-b border-slate-200 flex items-center justify-between shrink-0">
        <div className="flex items-center gap-2">
          <ShoppingCart className="w-4 h-4 text-teal-700" />
          <span className="text-[15px] font-bold text-slate-900">Keranjang Belanja</span>
        </div>
        <span className="px-2.5 py-0.5 rounded-full bg-teal-50 text-teal-800 text-[12px] font-bold tabular-nums">
          {totalQty} item
        </span>
      </div>

      {/* Sub-bar di bawah Header Keranjang: Pelanggan, Penerima, Tahan */}
      <div className="px-3 py-2 border-b border-slate-100 bg-slate-50/70 space-y-1.5 shrink-0">
        <div className="flex items-center gap-1.5">
          <button
            type="button"
            onClick={() => setCustomerModalOpen(true)}
            className="flex-1 min-w-0 h-9 px-2.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-left flex items-center gap-1.5 text-[12px] font-semibold text-slate-800"
            title="Pilih Pelanggan (F3)"
          >
            <User className="w-3.5 h-3.5 text-teal-600 shrink-0" />
            <span className="truncate">{customer.name}</span>
          </button>
          {customer.id && (
            <button
              type="button"
              onClick={() => {
                setCustomer({ id: null, name: 'Pelanggan Umum', phone: null });
                setRecipient(null);
                setCustomerRecipients([]);
              }}
              className="h-9 w-8 rounded-lg border border-slate-200 bg-white text-slate-400 hover:text-rose-600 inline-flex items-center justify-center shrink-0"
              title="Reset Pelanggan"
            >
              <X className="w-3.5 h-3.5" />
            </button>
          )}
          {recipientMode !== 'off' && (
            <button
              type="button"
              onClick={() => setRecipientModalOpen(true)}
              className={`h-9 px-2.5 rounded-lg border text-[12px] font-semibold inline-flex items-center gap-1 shrink-0 ${
                recipient?.name
                  ? 'bg-teal-50 border-teal-300 text-teal-800'
                  : recipientMode === 'required'
                  ? 'bg-amber-50 border-amber-300 text-amber-800'
                  : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-50'
              }`}
              title="Penerima Barang"
            >
              <UserCheck className="w-3.5 h-3.5 shrink-0" />
              <span className="max-w-[85px] truncate">{recipient?.name || 'Penerima'}</span>
            </button>
          )}
          <button
            type="button"
            onClick={openHeldModal}
            title="Tahan / Panggil Nota (F9)"
            className="h-9 px-2.5 rounded-lg border border-slate-200 bg-white text-[12px] font-semibold text-slate-700 inline-flex items-center gap-1 hover:bg-slate-50 shrink-0"
          >
            <PauseCircle className="w-3.5 h-3.5 text-teal-700" />
            <span>Tahan</span>
          </button>
          {cart.length > 0 && (
            <button
              type="button"
              onClick={() => setClearConfirmOpen(true)}
              className="h-9 w-8 rounded-lg border border-slate-200 bg-white text-rose-600 hover:bg-rose-50 inline-flex items-center justify-center shrink-0"
              title="Kosongkan Keranjang"
            >
              <Trash2 className="w-4 h-4" />
            </button>
          )}
        </div>

        {canDineInTakeaway && (
          <div className="flex flex-wrap items-center gap-1.5">
            <div className="grid grid-cols-3 bg-white border border-slate-200 rounded-lg p-0.5 text-[11px] font-bold">
              <button
                type="button"
                onClick={() => {
                  setOrderType('pos');
                  setSelectedTable(null);
                }}
                className={`px-2 py-1 rounded ${
                  orderType === 'pos' ? 'bg-teal-600 text-white' : 'text-slate-600'
                }`}
              >
                POS
              </button>
              <button
                type="button"
                onClick={() => setOrderType('dine_in')}
                className={`px-2 py-1 rounded ${
                  orderType === 'dine_in' ? 'bg-teal-600 text-white' : 'text-slate-600'
                }`}
              >
                Dine-In
              </button>
              <button
                type="button"
                onClick={() => {
                  setOrderType('takeaway');
                  setSelectedTable(null);
                }}
                className={`px-2 py-1 rounded ${
                  orderType === 'takeaway' ? 'bg-teal-600 text-white' : 'text-slate-600'
                }`}
              >
                Takeaway
              </button>
            </div>
            {canTableManagement && orderType === 'dine_in' && (
              <button
                type="button"
                onClick={() => setTableModalOpen(true)}
                className={`flex-1 h-8 px-2.5 rounded-lg border text-[12px] font-semibold inline-flex items-center gap-1.5 truncate ${
                  selectedTable
                    ? 'bg-teal-50 border-teal-400 text-teal-800'
                    : 'bg-white border-slate-200 text-slate-700'
                }`}
              >
                <UtensilsCrossed className="w-3.5 h-3.5 shrink-0" />
                <span className="truncate">
                  {selectedTable ? `Meja ${selectedTable.table_number}` : 'Pilih Meja'}
                </span>
              </button>
            )}
          </div>
        )}
      </div>

      {/* Cart Items */}
      <div className="flex-1 overflow-y-auto divide-y divide-slate-100">
        {cart.length === 0 ? (
          <div className="p-8 text-center text-[13px] text-slate-400">
            Pilih produk atau scan barcode (F2) untuk memulai transaksi.
          </div>
        ) : (
          cart.map((item) => (
            <div key={item.key} className="px-3 py-2 space-y-1.5">
              <div className="flex items-center justify-between gap-2 min-h-[44px]">
                <div className="min-w-0 flex-1">
                  <div className="text-[13px] font-medium text-slate-900 truncate">{item.product_name}</div>
                  <div className="text-[12px] text-slate-500 flex items-center gap-1.5 tabular-nums">
                    <span>Rp {fmtIdr(item.unit_price)}</span>
                    <span>/ {item.unit_symbol}</span>
                    {item.available_units.length > 1 && (
                      <select
                        value={item.unit_id ?? ''}
                        onChange={(e) => {
                          const newUnitId = Number(e.target.value);
                          const chosen = item.available_units.find((u) => u.unit_id === newUnitId);
                          if (!chosen) return;
                          const newKey = `${item.product_variant_id}:${chosen.unit_id ?? 0}`;
                          setCart((prev) => {
                            const usedBaseOther = prev
                              .filter((c) => c.product_variant_id === item.product_variant_id && c.key !== item.key)
                              .reduce((sum, c) => sum + c.quantity * c.conversion_factor, 0);
                            if (
                              item.stock_available !== null &&
                              !allowNegativeStock &&
                              usedBaseOther + item.quantity * chosen.conversion_factor > item.stock_available
                            ) {
                              notify(
                                'error',
                                `Stok ${item.product_name} tidak cukup untuk ${item.quantity} ${chosen.unit_symbol}.`
                              );
                              return prev;
                            }
                            const duplicate = prev.find((c) => c.key === newKey && c.key !== item.key);
                            if (duplicate) {
                              return prev
                                .filter((c) => c.key !== item.key)
                                .map((c) =>
                                  c.key === newKey ? { ...c, quantity: c.quantity + item.quantity } : c
                                );
                            }
                            return prev.map((c) =>
                              c.key === item.key
                                ? {
                                    ...c,
                                    key: newKey,
                                    unit_id: chosen.unit_id,
                                    unit_symbol: chosen.unit_symbol,
                                    conversion_factor: chosen.conversion_factor,
                                    unit_price: chosen.selling_price,
                                  }
                                : c
                            );
                          });
                        }}
                        className="text-[11px] border border-slate-200 rounded px-1 py-0.5 bg-slate-50"
                      >
                        {item.available_units.map((u) => (
                          <option key={String(u.unit_id)} value={u.unit_id ?? ''}>
                            {u.unit_symbol}
                          </option>
                        ))}
                      </select>
                    )}
                    <button
                      type="button"
                      onClick={() => setEditingNoteKey(editingNoteKey === item.key ? null : item.key)}
                      title="Catatan item"
                      className={`p-1 rounded hover:bg-slate-100 ${
                        item.notes ? 'text-teal-700' : 'text-slate-400'
                      }`}
                    >
                      <MessageSquare className="w-3.5 h-3.5" />
                    </button>
                  </div>
                </div>

                <div className="flex items-center gap-1 shrink-0">
                  <button
                    type="button"
                    onClick={() =>
                      setCart((prev) =>
                        prev
                          .map((c) => (c.key === item.key ? { ...c, quantity: c.quantity - 1 } : c))
                          .filter((c) => c.quantity > 0)
                      )
                    }
                    className="h-8 w-8 rounded-lg border border-slate-200 inline-flex items-center justify-center hover:bg-slate-100"
                  >
                    <Minus className="w-3.5 h-3.5" />
                  </button>

                  {editingQtyKey === item.key ? (
                    <input
                      type="number"
                      min={1}
                      value={qtyDraft}
                      onChange={(e) => setQtyDraft(e.target.value)}
                      onBlur={() => commitQtyEdit(item.key)}
                      onKeyDown={(e) => {
                        if (e.key === 'Enter') commitQtyEdit(item.key);
                        if (e.key === 'Escape') setEditingQtyKey(null);
                      }}
                      className="w-11 h-8 text-center text-[13px] font-bold border border-teal-500 rounded-lg tabular-nums"
                      autoFocus
                    />
                  ) : (
                    <button
                      type="button"
                      onClick={() => {
                        setEditingQtyKey(item.key);
                        setQtyDraft(String(item.quantity));
                      }}
                      title="Klik untuk ketik jumlah"
                      className="w-8 h-8 text-center text-[13px] font-semibold tabular-nums hover:bg-slate-100 rounded-lg"
                    >
                      {item.quantity}
                    </button>
                  )}

                  <button
                    type="button"
                    onClick={() =>
                      setCart((prev) => {
                        const usedBaseTotal = prev
                          .filter((c) => c.product_variant_id === item.product_variant_id)
                          .reduce((sum, c) => sum + c.quantity * c.conversion_factor, 0);
                        if (
                          item.stock_available !== null &&
                          !allowNegativeStock &&
                          usedBaseTotal + item.conversion_factor > item.stock_available
                        ) {
                          notify('error', `Stok ${item.product_name} tersisa ${item.stock_available} satuan dasar.`);
                          return prev;
                        }
                        return prev.map((c) => (c.key === item.key ? { ...c, quantity: c.quantity + 1 } : c));
                      })
                    }
                    className="h-8 w-8 rounded-lg border border-slate-200 inline-flex items-center justify-center hover:bg-slate-100"
                  >
                    <Plus className="w-3.5 h-3.5" />
                  </button>
                </div>

                <div className="w-20 text-right text-[13px] font-semibold text-slate-900 tabular-nums shrink-0">
                  {fmtIdr(item.unit_price * item.quantity)}
                </div>
              </div>

              {(editingNoteKey === item.key || item.notes) && (
                <div className="pl-1">
                  {editingNoteKey === item.key ? (
                    <input
                      type="text"
                      value={item.notes}
                      onChange={(e) =>
                        setCart((prev) =>
                          prev.map((c) => (c.key === item.key ? { ...c, notes: e.target.value } : c))
                        )
                      }
                      onBlur={() => setEditingNoteKey(null)}
                      onKeyDown={(e) => {
                        if (e.key === 'Enter' || e.key === 'Escape') setEditingNoteKey(null);
                      }}
                      placeholder="Catatan item (mis. tanpa es / ukuran)"
                      maxLength={255}
                      className="w-full h-8 px-2.5 rounded-lg border border-teal-400 text-[12px]"
                      autoFocus
                    />
                  ) : (
                    <div
                      onClick={() => setEditingNoteKey(item.key)}
                      className="text-[11px] text-teal-700 italic cursor-pointer truncate"
                    >
                      Catatan: {item.notes}
                    </div>
                  )}
                </div>
              )}
            </div>
          ))
        )}
      </div>

      {/* Totals & Pay Actions */}
      <div className="p-3 border-t border-slate-200 bg-slate-50/80 space-y-2">
        <div className="flex items-center justify-between gap-2">
          {ctx?.permissions.can_discount ? (
            <button
              type="button"
              onClick={() => {
                setDiscountType(appliedDiscount.type);
                setDiscountDraft(
                  appliedDiscount.value > 0
                    ? appliedDiscount.type === 'nominal'
                      ? fmtIdr(appliedDiscount.value)
                      : String(appliedDiscount.value)
                    : ''
                );
                setDiscountModalOpen(true);
              }}
              className="text-[12px] font-semibold text-teal-700 hover:underline inline-flex items-center gap-1"
            >
              <Percent className="w-3.5 h-3.5" />
              <span>
                {discountVal > 0
                  ? `Diskon: -Rp ${fmtIdr(discountVal)} (F4)`
                  : 'Diskon Transaksi (F4)'}
              </span>
            </button>
          ) : (
            <span />
          )}

          <button
            type="button"
            onClick={() => setShowOrderNote((v) => !v)}
            className="text-[12px] font-medium text-slate-600 hover:text-teal-700 inline-flex items-center gap-1"
          >
            <MessageSquare className="w-3.5 h-3.5" />
            <span>{orderNote ? 'Edit Catatan Nota' : '+ Catatan Nota'}</span>
          </button>
        </div>

        {showOrderNote && (
          <input
            type="text"
            value={orderNote}
            onChange={(e) => setOrderNote(e.target.value)}
            placeholder="Catatan transaksi / pengiriman..."
            maxLength={500}
            className="w-full h-9 px-3 rounded-lg border border-slate-300 bg-white text-[13px]"
          />
        )}

        <div className="flex justify-between text-[13px] text-slate-600 tabular-nums">
          <span>Subtotal</span>
          <span>Rp {fmtIdr(subtotal)}</span>
        </div>
        {discountVal > 0 && (
          <div className="flex justify-between text-[13px] text-rose-600 tabular-nums">
            <span>
              Diskon {appliedDiscount.type === 'percent' ? `(${appliedDiscount.value}%)` : ''}
            </span>
            <span>- Rp {fmtIdr(discountVal)}</span>
          </div>
        )}
        <div className="flex justify-between text-[18px] font-bold text-slate-900 tabular-nums pt-1 border-t border-slate-200">
          <span>Total</span>
          <span className="text-teal-700">Rp {fmtIdr(grandTotal)}</span>
        </div>

        <div className="grid grid-cols-[1fr_1.3fr] gap-2">
          <button
            type="button"
            onClick={handleExactCashCheckout}
            disabled={cart.length === 0 || processingCheckout}
            className="h-12 rounded-xl border border-teal-600 bg-teal-50 hover:bg-teal-100 disabled:opacity-40 text-teal-800 text-[13px] font-bold inline-flex items-center justify-center gap-1.5 transition"
            title="Bayar cepat uang pas tunai"
          >
            <Banknote className="w-4 h-4" />
            <span>Tunai Pas</span>
          </button>
          <button
            type="button"
            onClick={openPaymentModal}
            disabled={cart.length === 0 || processingCheckout}
            className="h-12 rounded-xl bg-teal-600 hover:bg-teal-700 disabled:opacity-40 text-white text-[15px] font-bold inline-flex items-center justify-center gap-2 transition"
          >
            <CreditCard className="w-5 h-5" />
            <span>Bayar (F8)</span>
          </button>
        </div>
      </div>
    </div>
  );

  return (
    <div className="h-full bg-slate-50 max-w-full overflow-hidden relative">
      {toast && (
        <div
          className={`fixed top-16 right-4 z-40 max-w-sm px-3.5 py-2.5 rounded-lg text-[13px] font-medium flex items-center justify-between gap-2 border shadow-md ${
            toast.type === 'success'
              ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
              : 'bg-rose-50 text-rose-800 border-rose-200'
          }`}
        >
          <span>{toast.text}</span>
          <button type="button" onClick={() => setToast(null)}>
            <X className="w-4 h-4" />
          </button>
        </div>
      )}

      {/* Main Responsive Split: Header hanya sampai Keranjang Belanja; Keranjang Belanja full vertical */}
      <div className="grid grid-cols-1 lg:grid-cols-[1fr_400px] h-full overflow-hidden">
        {/* Left Column: Header + Product Search & Catalog */}
        <div className="flex flex-col min-w-0 h-full overflow-hidden">
          {headerSlot}
          <div className="flex-1 p-3 sm:p-4 pb-20 lg:pb-4 flex flex-col min-w-0 overflow-y-auto">
            <div className="flex items-center gap-2 mb-2.5">
              <div className="relative flex-1">
                <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                <input
                  ref={searchInputRef}
                  type="text"
                  value={search}
                  onChange={(e) => setSearch(e.target.value)}
                  onKeyDown={handleBarcodeEnter}
                  placeholder="Cari nama produk, SKU, atau scan barcode (F2)..."
                  className="w-full h-11 pl-9 pr-28 rounded-xl border border-slate-300 bg-white text-[14px] focus:outline-none focus:border-teal-600"
                />
                <div className="absolute right-2 top-1/2 -translate-y-1/2 flex items-center gap-0.5">
                  {search && (
                    <button
                      type="button"
                      onClick={() => {
                        setSearch('');
                        searchInputRef.current?.focus();
                      }}
                      title="Hapus pencarian"
                      className="p-1.5 text-slate-400 hover:text-rose-600 rounded-lg"
                    >
                      <X className="w-4 h-4" />
                    </button>
                  )}
                  <button
                    type="button"
                    onClick={() => setCameraScannerOpen(true)}
                    title="Scan Barcode via Kamera"
                    className="p-1.5 text-teal-700 hover:bg-teal-50 rounded-lg"
                  >
                    <Camera className="w-4 h-4" />
                  </button>
                  <button
                    type="button"
                    onClick={loadProducts}
                    title="Segarkan katalog produk"
                    className="p-1.5 text-slate-400 hover:text-teal-700 rounded-lg"
                  >
                    <RefreshCw className={`w-4 h-4 ${loadingProducts ? 'animate-spin text-teal-600' : ''}`} />
                  </button>
                  <Barcode className="w-4 h-4 text-slate-400 mx-1 hidden sm:block" />
                </div>
              </div>

              {/* 1 Tombol Toggle Tampilan Gambar (Kartu) / Daftar */}
              <button
                type="button"
                onClick={() => setCatalogViewMode((v) => (v === 'card' ? 'list' : 'card'))}
                title={catalogViewMode === 'card' ? 'Ubah ke Tampilan Daftar' : 'Ubah ke Tampilan Gambar'}
                className="h-11 px-3 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-[13px] font-semibold text-slate-700 inline-flex items-center gap-1.5 shrink-0"
              >
                {catalogViewMode === 'card' ? (
                  <>
                    <List className="w-4 h-4 text-teal-600" />
                    <span className="hidden sm:inline">Daftar</span>
                  </>
                ) : (
                  <>
                    <LayoutGrid className="w-4 h-4 text-teal-600" />
                    <span className="hidden sm:inline">Gambar</span>
                  </>
                )}
              </button>
            </div>

          {categories.length > 0 && (
            <div className="flex gap-1.5 overflow-x-auto pb-2 mb-2 shrink-0">
              <button
                type="button"
                onClick={() => setSelectedCategory('')}
                className={`shrink-0 h-9 px-3 rounded-lg text-[12px] font-medium border ${
                  !selectedCategory ? 'bg-teal-600 text-white border-teal-600' : 'bg-white text-slate-700 border-slate-200'
                }`}
              >
                Semua
              </button>
              {categories.map((c) => (
                <button
                  key={c.id}
                  type="button"
                  onClick={() => setSelectedCategory(c.id)}
                  className={`shrink-0 h-9 px-3 rounded-lg text-[12px] font-medium border ${
                    selectedCategory === c.id ? 'bg-teal-600 text-white border-teal-600' : 'bg-white text-slate-700 border-slate-200'
                  }`}
                >
                  {c.name}
                </button>
              ))}
            </div>
          )}

          {loadingProducts && products.length === 0 ? (
            <div className="p-8 text-center text-[14px] text-slate-500">Memuat produk...</div>
          ) : visibleProducts.length === 0 ? (
            <div className="p-8 text-center text-[14px] text-slate-500 bg-white rounded-xl border border-slate-200">
              Tidak ada produk aktif yang cocok.
            </div>
          ) : catalogViewMode === 'list' ? (
            <div className="bg-white border border-slate-200 rounded-xl divide-y divide-slate-100 overflow-hidden">
              {visibleProducts.map((prod) => {
                const outOfStock = prod.stock_available !== null && Number(prod.stock_available) <= 0;
                const blocked = outOfStock && !allowNegativeStock;
                return (
                  <button
                    key={prod.product_variant_id}
                    type="button"
                    disabled={blocked}
                    onClick={() => addToCart(prod)}
                    className={`w-full min-h-[54px] px-3.5 py-2 flex items-center justify-between gap-3 text-left transition ${
                      blocked ? 'opacity-50 cursor-not-allowed bg-slate-50' : 'hover:bg-teal-50/40'
                    }`}
                  >
                    <div className="min-w-0 flex-1">
                      <div className="text-[13px] font-semibold text-slate-900 truncate">
                        {prod.product_name}
                        {prod.variant_name && prod.variant_name !== 'Default' ? ` • ${prod.variant_name}` : ''}
                      </div>
                      <div className="text-[11px] text-slate-500 truncate">
                        {prod.sku} {prod.category_name ? `• ${prod.category_name}` : ''}
                      </div>
                    </div>
                    <div className="flex items-center gap-3 shrink-0">
                      <span
                        className={`text-[11px] px-2 py-0.5 rounded font-medium tabular-nums ${
                          prod.stock_available === null
                            ? 'bg-sky-50 text-sky-700'
                            : outOfStock
                            ? 'bg-rose-50 text-rose-700'
                            : 'bg-slate-100 text-slate-600'
                        }`}
                      >
                        {prod.stock_available === null ? 'Jasa' : `${Number(prod.stock_available)} ${prod.base_unit_symbol}`}
                      </span>
                      <span className="text-[14px] font-bold text-teal-700 tabular-nums w-24 text-right">
                        Rp {fmtIdr(prod.selling_price)}
                      </span>
                    </div>
                  </button>
                );
              })}
            </div>
          ) : (
            <div className="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-4 gap-2.5">
              {visibleProducts.map((prod) => {
                const outOfStock = prod.stock_available !== null && Number(prod.stock_available) <= 0;
                const blocked = outOfStock && !allowNegativeStock;
                return (
                  <button
                    key={prod.product_variant_id}
                    type="button"
                    disabled={blocked}
                    onClick={() => addToCart(prod)}
                    className={`text-left rounded-xl border bg-white overflow-hidden transition flex flex-col justify-between ${
                      blocked
                        ? 'opacity-50 border-slate-200 cursor-not-allowed'
                        : 'border-slate-200 hover:border-teal-500 active:scale-[0.99]'
                    }`}
                  >
                    <div className="w-full h-28 bg-slate-100 overflow-hidden">
                      {prod.image_url ? (
                        <img
                          src={prod.image_url}
                          alt={prod.product_name}
                          onError={(e) => {
                            e.currentTarget.style.display = 'none';
                          }}
                          className="w-full h-full object-cover"
                        />
                      ) : (
                        <div className="w-full h-full flex items-center justify-center text-slate-300">
                          <Package className="w-7 h-7" />
                        </div>
                      )}
                    </div>
                    <div className="p-2.5 flex-1 flex flex-col justify-between w-full">
                      <div>
                        <div className="text-[13px] font-semibold text-slate-900 line-clamp-2 leading-snug">
                          {prod.product_name}
                        </div>
                        <div className="text-[11px] text-slate-500 truncate mt-0.5">
                          {prod.sku}
                          {prod.variant_name && prod.variant_name !== 'Default' ? ` • ${prod.variant_name}` : ''}
                        </div>
                      </div>
                      <div className="mt-2 flex items-end justify-between gap-1">
                        <span className="text-[14px] font-bold text-teal-700 tabular-nums">
                          Rp {fmtIdr(prod.selling_price)}
                        </span>
                        <span
                          className={`text-[11px] px-1.5 py-0.5 rounded font-medium tabular-nums ${
                            prod.stock_available === null
                              ? 'bg-sky-50 text-sky-700'
                              : outOfStock
                              ? 'bg-rose-50 text-rose-700'
                              : 'bg-slate-100 text-slate-600'
                          }`}
                        >
                          {prod.stock_available === null ? 'Jasa' : `${Number(prod.stock_available)} ${prod.base_unit_symbol}`}
                        </span>
                      </div>
                    </div>
                  </button>
                );
              })}
            </div>
          )}
          </div>
        </div>

        {/* Right: Full-Vertical Desktop Cart Sidebar */}
        <div className="hidden lg:block border-l border-slate-200 h-full overflow-hidden">
          {renderCartPanel()}
        </div>
      </div>

      {/* Mobile/Tablet Sticky Bottom Checkout Bar */}
      <div className="lg:hidden fixed bottom-0 inset-x-0 z-30 bg-white border-t border-slate-200 px-3 py-2.5 flex items-center justify-between gap-2 shadow-lg">
        <button
          type="button"
          onClick={() => setMobileCartOpen(true)}
          className="flex-1 h-11 px-3 rounded-xl bg-slate-100 text-left flex items-center justify-between"
        >
          <span className="inline-flex items-center gap-1.5 text-[13px] font-semibold text-slate-800">
            <ShoppingCart className="w-4 h-4 text-teal-700" />
            <span className="tabular-nums">{totalQty} item</span>
          </span>
          <span className="text-[15px] font-bold text-teal-700 tabular-nums">Rp {fmtIdr(grandTotal)}</span>
        </button>
        <button
          type="button"
          onClick={openPaymentModal}
          disabled={cart.length === 0}
          className="h-11 px-4 rounded-xl bg-teal-600 disabled:opacity-40 text-white text-[14px] font-bold shrink-0"
        >
          Bayar
        </button>
      </div>

      {/* Mobile Cart Drawer */}
      {mobileCartOpen && (
        <div className="lg:hidden fixed inset-0 z-50 bg-slate-900/50 flex items-end">
          <div className="bg-white w-full rounded-t-2xl h-[85vh] flex flex-col overflow-hidden">
            <div className="px-4 py-2 border-b border-slate-200 flex justify-end">
              <button type="button" onClick={() => setMobileCartOpen(false)} className="h-9 w-9 inline-flex items-center justify-center rounded-lg text-slate-500">
                <X className="w-5 h-5" />
              </button>
            </div>
            <div className="flex-1 overflow-hidden">{renderCartPanel()}</div>
          </div>
        </div>
      )}

      {/* CONFIRM CLEAR CART */}
      {clearConfirmOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl max-w-sm w-full p-5 space-y-4 shadow-2xl">
            <h3 className="text-[16px] font-bold text-slate-900">Kosongkan Keranjang?</h3>
            <p className="text-[13px] text-slate-600">
              Seluruh item di keranjang saat ini akan dihapus. Tindakan ini tidak dapat dibatalkan.
            </p>
            <div className="flex gap-2">
              <button
                type="button"
                onClick={() => setClearConfirmOpen(false)}
                className="flex-1 h-10 rounded-xl border border-slate-300 text-[13px] font-semibold"
              >
                Batal
              </button>
              <button
                type="button"
                onClick={() => {
                  setCart([]);
                  setAppliedDiscount({ type: 'nominal', value: 0 });
                  setOrderNote('');
                  setActiveHeldId(null);
                  setClearConfirmOpen(false);
                }}
                className="flex-1 h-10 rounded-xl bg-rose-600 text-white text-[13px] font-bold"
              >
                Ya, Kosongkan
              </button>
            </div>
          </div>
        </div>
      )}

      {/* MODAL: DISCOUNT (Nominal Rp & Persen %) */}
      {discountModalOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-end sm:items-center justify-center p-0 sm:p-4">
          <div className="bg-white w-full sm:max-w-sm rounded-t-2xl sm:rounded-2xl overflow-hidden shadow-2xl">
            <div className="px-4 py-3 border-b border-slate-200 flex items-center justify-between">
              <h2 className="text-[16px] font-bold text-slate-900">Diskon Transaksi</h2>
              <button type="button" onClick={() => setDiscountModalOpen(false)} className="h-8 w-8 inline-flex items-center justify-center text-slate-500">
                <X className="w-5 h-5" />
              </button>
            </div>
            <form
              onSubmit={(e) => {
                e.preventDefault();
                const val = discountType === 'nominal' ? toNum(discountDraft) : Math.min(100, Math.max(0, Number(discountDraft) || 0));
                setAppliedDiscount({ type: discountType, value: val });
                setDiscountModalOpen(false);
              }}
              className="p-4 space-y-3"
            >
              <div className="grid grid-cols-2 gap-2">
                <button
                  type="button"
                  onClick={() => {
                    setDiscountType('nominal');
                    setDiscountDraft('');
                  }}
                  className={`h-10 rounded-xl border text-[13px] font-bold ${
                    discountType === 'nominal' ? 'bg-teal-50 border-teal-600 text-teal-800' : 'border-slate-200 text-slate-600'
                  }`}
                >
                  Nominal (Rp)
                </button>
                <button
                  type="button"
                  onClick={() => {
                    setDiscountType('percent');
                    setDiscountDraft('');
                  }}
                  className={`h-10 rounded-xl border text-[13px] font-bold ${
                    discountType === 'percent' ? 'bg-teal-50 border-teal-600 text-teal-800' : 'border-slate-200 text-slate-600'
                  }`}
                >
                  Persentase (%)
                </button>
              </div>
              <input
                type={discountType === 'nominal' ? 'text' : 'number'}
                inputMode="numeric"
                min={0}
                max={discountType === 'percent' ? 100 : undefined}
                value={discountDraft}
                onChange={(e) =>
                  setDiscountDraft(discountType === 'nominal' ? parseIdrInput(e.target.value) : e.target.value)
                }
                placeholder={discountType === 'nominal' ? 'Contoh: 10.000' : 'Contoh: 10 (%)'}
                className="w-full h-11 px-3 rounded-xl border border-slate-300 text-[16px] font-semibold tabular-nums"
                autoFocus
              />
              <div className="flex gap-2">
                <button
                  type="button"
                  onClick={() => {
                    setAppliedDiscount({ type: 'nominal', value: 0 });
                    setDiscountModalOpen(false);
                  }}
                  className="h-10 px-3 rounded-xl border border-slate-300 text-[13px] font-semibold text-slate-600"
                >
                  Hapus Diskon
                </button>
                <button type="submit" className="flex-1 h-10 rounded-xl bg-teal-600 text-white text-[13px] font-bold">
                  Terapkan
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* MODAL: PAYMENT (Single + Quick Cash + Split Payment) */}
      {paymentModalOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-end sm:items-center justify-center p-0 sm:p-4">
          <div className="bg-white w-full sm:max-w-md rounded-t-2xl sm:rounded-2xl overflow-hidden max-h-[92vh] flex flex-col shadow-2xl">
            <div className="px-4 py-3 border-b border-slate-200 flex items-center justify-between">
              <h2 className="text-[18px] font-bold text-slate-900">Pembayaran</h2>
              <button type="button" onClick={() => setPaymentModalOpen(false)} className="h-9 w-9 inline-flex items-center justify-center text-slate-500">
                <X className="w-5 h-5" />
              </button>
            </div>
            <form onSubmit={handleCheckoutSubmit} className="p-4 space-y-3 overflow-y-auto">
              <div className="p-3 rounded-xl bg-teal-50 border border-teal-200 text-center">
                <div className="text-[12px] text-teal-800">Total Tagihan</div>
                <div className="text-[24px] font-bold text-teal-800 tabular-nums">Rp {fmtIdr(grandTotal)}</div>
              </div>

              {(ctx?.payment_methods?.length || 0) > 1 && (
                <div className="grid grid-cols-2 gap-1.5 bg-slate-100 p-1 rounded-xl text-[12px] font-bold">
                  <button
                    type="button"
                    onClick={() => setPaymentMode('single')}
                    className={`h-9 rounded-lg ${paymentMode === 'single' ? 'bg-white text-teal-700 shadow-xs' : 'text-slate-600'}`}
                  >
                    1 Metode Bayar
                  </button>
                  <button
                    type="button"
                    onClick={() => setPaymentMode('split')}
                    className={`h-9 rounded-lg ${paymentMode === 'split' ? 'bg-white text-teal-700 shadow-xs' : 'text-slate-600'}`}
                  >
                    Split Payment (2 Metode)
                  </button>
                </div>
              )}

              {paymentMode === 'single' ? (
                <>
                  <div>
                    <label className="block text-[13px] font-medium text-slate-700 mb-1.5">Metode Pembayaran</label>
                    <div className="grid grid-cols-3 gap-2">
                      {(ctx?.payment_methods || []).map((pm) => (
                        <button
                          key={pm.id}
                          type="button"
                          onClick={() => {
                            setPaymentMethodId(pm.id);
                            setTenderInput(fmtIdr(grandTotal));
                          }}
                          className={`h-11 px-2 rounded-lg text-[13px] font-semibold border transition ${
                            paymentMethodId === pm.id
                              ? 'bg-teal-600 text-white border-teal-600'
                              : 'bg-white text-slate-700 border-slate-300'
                          }`}
                        >
                          {pm.name}
                        </button>
                      ))}
                    </div>
                  </div>

                  {selectedPm?.is_cash ? (
                    <>
                      <div>
                        <label className="block text-[13px] font-medium text-slate-700 mb-1">Uang Diterima (Rp)</label>
                        <input
                          type="text"
                          inputMode="numeric"
                          required
                          value={tenderInput}
                          onChange={(e) => setTenderInput(parseIdrInput(e.target.value))}
                          className="w-full h-11 px-3 rounded-lg border border-slate-300 text-[16px] font-semibold tabular-nums"
                        />
                        <div className="flex flex-wrap gap-1.5 mt-2">
                          <button
                            type="button"
                            onClick={() => setTenderInput(fmtIdr(grandTotal))}
                            className="px-2.5 py-1 rounded-lg bg-teal-50 border border-teal-200 text-teal-800 text-[11px] font-bold"
                          >
                            Uang Pas
                          </button>
                          {[10000, 20000, 50000, 100000].map((amt) => (
                            <button
                              key={amt}
                              type="button"
                              onClick={() => setTenderInput(fmtIdr(toNum(tenderInput) + amt))}
                              className="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold tabular-nums"
                            >
                              +{fmtIdr(amt)}
                            </button>
                          ))}
                        </div>
                      </div>
                      <div className="flex justify-between text-[15px] font-bold tabular-nums px-1">
                        <span className="text-slate-600">Kembalian</span>
                        <span className="text-emerald-700">
                          Rp {fmtIdr(Math.max(0, toNum(tenderInput) - grandTotal))}
                        </span>
                      </div>
                    </>
                  ) : (
                    <div>
                      <label className="block text-[13px] font-medium text-slate-700 mb-1">No. Referensi (Opsional)</label>
                      <input
                        type="text"
                        value={paymentRef}
                        onChange={(e) => setPaymentRef(e.target.value)}
                        placeholder="Nomor referensi transfer / QRIS"
                        className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px]"
                      />
                    </div>
                  )}
                </>
              ) : (
                <div className="space-y-3">
                  <div className="p-3 rounded-xl border border-slate-200 space-y-2">
                    <div className="text-[12px] font-bold text-slate-700">Pembayaran 1</div>
                    <select
                      value={splitMethod1Id}
                      onChange={(e) => setSplitMethod1Id(Number(e.target.value))}
                      className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[13px]"
                    >
                      {(ctx?.payment_methods || []).map((pm) => (
                        <option key={pm.id} value={pm.id}>
                          {pm.name}
                        </option>
                      ))}
                    </select>
                    <input
                      type="text"
                      inputMode="numeric"
                      value={splitAmount1}
                      onChange={(e) => {
                        const v = toNum(e.target.value);
                        setSplitAmount1(parseIdrInput(e.target.value));
                        setSplitAmount2(fmtIdr(Math.max(0, grandTotal - v)));
                      }}
                      placeholder="Nominal 1"
                      className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px] font-semibold tabular-nums"
                    />
                  </div>
                  <div className="p-3 rounded-xl border border-slate-200 space-y-2">
                    <div className="text-[12px] font-bold text-slate-700">Pembayaran 2</div>
                    <select
                      value={splitMethod2Id}
                      onChange={(e) => setSplitMethod2Id(Number(e.target.value))}
                      className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[13px]"
                    >
                      {(ctx?.payment_methods || []).map((pm) => (
                        <option key={pm.id} value={pm.id}>
                          {pm.name}
                        </option>
                      ))}
                    </select>
                    <input
                      type="text"
                      inputMode="numeric"
                      value={splitAmount2}
                      onChange={(e) => setSplitAmount2(parseIdrInput(e.target.value))}
                      placeholder="Nominal 2"
                      className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px] font-semibold tabular-nums"
                    />
                  </div>
                  <div className="flex justify-between text-[14px] font-bold tabular-nums px-1">
                    <span className="text-slate-600">Kembalian</span>
                    <span className="text-emerald-700">
                      Rp {fmtIdr(Math.max(0, toNum(splitAmount1) + toNum(splitAmount2) - grandTotal))}
                    </span>
                  </div>
                </div>
              )}

              <button
                type="submit"
                disabled={
                  processingCheckout ||
                  (paymentMode === 'single' && selectedPm?.is_cash && toNum(tenderInput) < grandTotal) ||
                  (paymentMode === 'split' && toNum(splitAmount1) + toNum(splitAmount2) < grandTotal)
                }
                className="w-full h-12 rounded-xl bg-teal-600 hover:bg-teal-700 disabled:opacity-40 text-white text-[15px] font-bold"
              >
                {processingCheckout ? 'Memproses...' : 'Konfirmasi Pembayaran'}
              </button>
            </form>
          </div>
        </div>
      )}

      {/* MODAL: HELD TRANSACTIONS */}
      {heldModalOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-end sm:items-center justify-center p-0 sm:p-4">
          <div className="bg-white w-full sm:max-w-md rounded-t-2xl sm:rounded-xl overflow-hidden max-h-[85vh] flex flex-col">
            <div className="px-4 py-3 border-b border-slate-200 flex items-center justify-between">
              <h2 className="text-[18px] font-bold text-slate-900">Transaksi Tertahan</h2>
              <button type="button" onClick={() => setHeldModalOpen(false)} className="h-9 w-9 inline-flex items-center justify-center text-slate-500">
                <X className="w-5 h-5" />
              </button>
            </div>
            <div className="p-4 space-y-3 overflow-y-auto">
              {cart.length > 0 && (
                <div className="flex gap-2">
                  <input
                    type="text"
                    value={holdLabel}
                    onChange={(e) => setHoldLabel(e.target.value)}
                    placeholder="Label nota (mis. Meja 2 / Ibu Siti)"
                    className="flex-1 h-10 px-3 rounded-lg border border-slate-300 text-[14px]"
                  />
                  <button
                    type="button"
                    onClick={handleHoldCart}
                    className="h-10 px-3.5 rounded-lg bg-teal-600 text-white text-[13px] font-semibold shrink-0"
                  >
                    Tahan
                  </button>
                </div>
              )}

              <div className="divide-y divide-slate-100 border border-slate-200 rounded-xl overflow-hidden">
                {heldList.length === 0 ? (
                  <div className="p-6 text-center text-[13px] text-slate-400">Tidak ada transaksi tertahan.</div>
                ) : (
                  heldList.map((h) => (
                    <div key={h.id} className="p-3 flex items-center justify-between gap-2">
                      <div className="min-w-0">
                        <div className="text-[14px] font-semibold text-slate-900 truncate">{h.label || h.hold_code}</div>
                        <div className="text-[12px] text-slate-500">
                          {h.hold_code} • {h.cart_payload?.items?.length || 0} item
                        </div>
                      </div>
                      <div className="flex gap-1.5 shrink-0">
                        <button
                          type="button"
                          onClick={() => recallHeld(h)}
                          className="h-9 px-3 rounded-lg bg-teal-600 text-white text-[12px] font-semibold"
                        >
                          Buka
                        </button>
                        <button
                          type="button"
                          onClick={async () => {
                            await ktipenPosService.deleteHeld(h.id);
                            setHeldList((prev) => prev.filter((x) => x.id !== h.id));
                          }}
                          className="h-9 w-9 rounded-lg border border-slate-200 text-rose-600 inline-flex items-center justify-center"
                        >
                          <Trash2 className="w-4 h-4" />
                        </button>
                      </div>
                    </div>
                  ))
                )}
              </div>
            </div>
          </div>
        </div>
      )}

      {/* AUXILIARY MODALS */}
      <KtipenShiftModal
        isOpen={shiftModalOpen}
        onClose={() => setShiftModalOpen(false)}
        branchId={branchId}
        activeShift={activeShift}
        shiftSummary={shiftSummary}
        onShiftUpdated={loadContext}
        onNotify={notify}
      />

      <KtipenCustomerModal
        isOpen={customerModalOpen}
        onClose={() => setCustomerModalOpen(false)}
        onSelect={handleSelectCustomer}
      />

      <KtipenRecipientModal
        isOpen={recipientModalOpen}
        onClose={() => setRecipientModalOpen(false)}
        customerId={customer.id}
        customerName={customer.name}
        recipients={customerRecipients}
        onRecipientsChanged={setCustomerRecipients}
        onSelect={(rec) => setRecipient(rec)}
      />

      <KtipenTableModal
        isOpen={tableModalOpen}
        onClose={() => setTableModalOpen(false)}
        branchId={branchId}
        tables={tables}
        selectedTableId={selectedTable?.id ?? null}
        onTablesUpdated={setTables}
        onSelect={(tbl) => setSelectedTable(tbl)}
      />

      <KtipenReceiptModal
        receipt={receiptModalData}
        onClose={() => setReceiptModalData(null)}
      />

      <KtipenCameraScannerModal
        isOpen={cameraScannerOpen}
        onClose={() => setCameraScannerOpen(false)}
        onBarcodeDetected={async (code) => {
          const ok = await handleBarcodeCode(code);
          if (!ok) {
            notify('error', `Barcode "${code}" tidak ditemukan.`);
          }
        }}
      />
    </div>
  );
};
