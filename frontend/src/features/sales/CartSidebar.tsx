import React, { useState, useEffect, useRef } from 'react';
import { usePosStore } from '../../stores/usePosStore';
import { useExperience } from '../../hooks/useExperience';
import { posService, type PosWarehouseOption } from '../../services/api/posService';
import { isNetworkRequestError } from '../../services/api/apiClient';
import { getEffectiveTaxConfig } from '../../services/api/storeSettingsService';
import { syncService } from '../../services/api/syncService';
import { calculatePointsEarned } from '../../utils/crmSettings';
import { FormattedNumberInput } from '../../components/common/FormattedNumberInput';
import { v4 as uuidv4 } from 'uuid';
import {
  Trash2,
  Plus,
  Minus,
  ShoppingCart,
  User,
  UserCheck,
  CreditCard,
  Percent,
  PauseCircle,
  UtensilsCrossed,
  AlertTriangle,
  Banknote,
  MessageSquare,
  Loader2,
  AlertCircle,
  SlidersHorizontal,
  ChevronDown,
  ChevronUp,
} from 'lucide-react';

interface CartSidebarProps {
  onOpenCustomerModal?: () => void;
  onOpenRecipientModal?: () => void;
  onOpenDiscountModal?: () => void;
}

export const CartSidebar: React.FC<CartSidebarProps> = ({
  onOpenCustomerModal,
  onOpenRecipientModal,
  onOpenDiscountModal,
}) => {
  const {
    cart,
    activeShift,
    activeBranchId,
    availableWarehouses,
    activeWarehouseId,
    setAvailableWarehouses,
    setActiveWarehouseId,
    updateQuantity,
    setItemQuantity,
    setItemNote,
    updateItemUnit,
    removeItem,
    clearCart,
    removeCustomer,
    customerId,
    customerName,
    customerPhone,
    customerTier,
    customerPoints,
    recipientId,
    recipientName,
    recipientPhone,
    recipientNotes,
    orderNote,
    setOrderNote,
    enableRecipients,
    recipientMode,
    redeemedPoints,
    pointsDiscount,
    approvalRequestNumber,
    redeemPoints,
    getSubtotal,
    getTierDiscountAmount,
    getTotalDiscounts,
    getTaxAmount,
    getRoundingAmount,
    disableRounding,
    setDisableRounding,
    getGrandTotal,
    setIsPaymentModalOpen,
    setIsReceiptModalOpen,
    setLastSale,
    holdCurrentOrder,
    heldOrders,
    setIsHeldOrdersModalOpen,
    orderType,
    setOrderType,
    selectedTable,
    setSelectedTable,
    setIsTableModalOpen,
    enableTableManagement,
    enableDineInTakeaway,
    enableMultiUnit,
    allowNegativeStock,
    stockWarning,
    setStockWarning,
  } = usePosStore();

  const { mode: experienceMode, hasFeature } = useExperience();
  const isSimpleMode = experienceMode === 'simple';
  const canMultiUnit = hasFeature('catalog.multi_unit');

  const [showClearConfirm, setShowClearConfirm] = useState(false);
  const [showSimpleOptions, setShowSimpleOptions] = useState(false);
  const [editingQtyId, setEditingQtyId] = useState<number | null>(null);
  const [qtyDraft, setQtyDraft] = useState('');
  const [editingNoteId, setEditingNoteId] = useState<number | null>(null);
  const [noteDraft, setNoteDraft] = useState('');
  const [showOrderNoteInput, setShowOrderNoteInput] = useState(false);
  const [orderNoteDraft, setOrderNoteDraft] = useState('');
  const [isQuickPaying, setIsQuickPaying] = useState(false);
  const [quickPayError, setQuickPayError] = useState<string | null>(null);
  const [showQuickWarehousePicker, setShowQuickWarehousePicker] = useState(false);
  const quickPayLockRef = useRef(false);
  const attemptUuidRef = useRef<string | null>(null);

  const subtotal = getSubtotal();
  const discounts = getTotalDiscounts();
  const tax = getTaxAmount();
  const rounding = getRoundingAmount();
  const grandTotal = getGrandTotal();
  const totalItems = cart.reduce((a, b) => a + b.quantity, 0);

  useEffect(() => {
    attemptUuidRef.current = null;
  }, [cart, discounts, pointsDiscount, grandTotal, customerId, recipientId, recipientName, orderNote, disableRounding]);

  useEffect(() => {
    let active = true;
    const loadBranchWarehouses = async () => {
      try {
        const warehouses = await posService.getWarehouses(activeBranchId);
        if (active && Array.isArray(warehouses)) {
          setAvailableWarehouses(warehouses);
        }
      } catch {
        try {
          if (activeBranchId > 0) {
            const cached = localStorage.getItem(`salampos_branch_warehouses_${activeBranchId}`);
            if (cached) {
              const parsed = JSON.parse(cached);
              if (active && Array.isArray(parsed)) {
                setAvailableWarehouses(parsed);
              }
            }
          }
        } catch {
          // Abaikan error cache lokal
        }
      }
    };
    loadBranchWarehouses();
    return () => {
      active = false;
    };
  }, [activeBranchId, setAvailableWarehouses]);

  const handleHoldOrder = () => {
    if (cart.length === 0) return;
    holdCurrentOrder();
  };

  const handleToggleRedeem = () => {
    if (redeemedPoints > 0) {
      redeemPoints(0);
    } else {
      const maxPoints = Math.min(customerPoints, Math.floor(subtotal / 100));
      redeemPoints(maxPoints);
    }
  };

  const handleConfirmClear = () => {
    clearCart();
    setShowOrderNoteInput(false);
    setOrderNoteDraft('');
    setQuickPayError(null);
    setShowClearConfirm(false);
  };

  const startEditingQty = (variantId: number, currentQty: number) => {
    setEditingQtyId(variantId);
    setQtyDraft(String(currentQty));
  };

  const commitEditingQty = (variantId: number) => {
    const parsed = parseInt(qtyDraft, 10);
    if (!Number.isNaN(parsed) && parsed >= 1) {
      setItemQuantity(variantId, parsed);
    }
    setEditingQtyId(null);
  };

  const startEditingNote = (variantId: number, currentNote?: string) => {
    if (editingNoteId === variantId) {
      setEditingNoteId(null);
      return;
    }
    setEditingNoteId(variantId);
    setNoteDraft(currentNote || '');
  };

  const commitEditingNote = (variantId: number) => {
    setItemNote(variantId, noteDraft);
    setEditingNoteId(null);
  };

  const getCurrentCashierName = () => {
    try {
      const raw = typeof window !== 'undefined' ? localStorage.getItem('salampos_user') : null;
      const parsed = raw ? JSON.parse(raw) : null;
      return parsed?.name || 'Kasir';
    } catch {
      return 'Kasir';
    }
  };

  const handleExactCashCheckout = async (overrideWarehouseId?: number) => {
    if (cart.length === 0 || isQuickPaying || quickPayLockRef.current) return;
    if (recipientMode === 'required' && !recipientName.trim()) {
      setQuickPayError('Penerima barang wajib dipilih atau diisi sebelum menyelesaikan transaksi.');
      onOpenRecipientModal?.();
      return;
    }

    let warehousesList: PosWarehouseOption[] = availableWarehouses;
    if (warehousesList.length === 0 && window.navigator.onLine) {
      try {
        const fetched = await posService.getWarehouses(activeBranchId);
        if (Array.isArray(fetched)) {
          warehousesList = fetched;
          setAvailableWarehouses(fetched);
        }
      } catch {
        // Biarkan ditangani validasi di bawah
      }
    }

    let effectiveWarehouseId: number | null = null;
    if (typeof overrideWarehouseId === 'number' && overrideWarehouseId > 0) {
      effectiveWarehouseId = overrideWarehouseId;
    } else if (warehousesList.length === 1) {
      effectiveWarehouseId = warehousesList[0].id;
    } else if (warehousesList.length > 1) {
      const stillValid =
        activeWarehouseId && warehousesList.some((w) => w.id === activeWarehouseId);
      if (!stillValid) {
        setShowQuickWarehousePicker(true);
        return;
      }
      effectiveWarehouseId = activeWarehouseId;
    } else {
      setQuickPayError('Tidak ada gudang aktif yang dapat diakses pada cabang ini.');
      return;
    }

    quickPayLockRef.current = true;
    setIsQuickPaying(true);
    setQuickPayError(null);

    if (!attemptUuidRef.current) {
      attemptUuidRef.current = uuidv4();
    }
    const offlineSaleId = attemptUuidRef.current;
    const tierDiscount = getTierDiscountAmount();
    const cartSubtotal = Math.max(1, subtotal);

    const effectiveOrderType = enableDineInTakeaway ? orderType || 'pos' : 'pos';
    const effectiveTable =
      enableDineInTakeaway && enableTableManagement && effectiveOrderType === 'dine_in'
        ? selectedTable
        : null;

    const payload = {
      offline_sale_id: offlineSaleId,
      offline_sale_uuid: offlineSaleId,
      ...(activeBranchId && activeBranchId > 0 ? { branch_id: activeBranchId } : {}),
      ...(effectiveWarehouseId && effectiveWarehouseId > 0 ? { warehouse_id: effectiveWarehouseId } : {}),
      cashier_shift_id: activeShift ? activeShift.id : undefined,
      customer_id: customerId || undefined,
      recipient_id: recipientMode !== 'off' ? recipientId || undefined : undefined,
      recipient_name: recipientMode !== 'off' ? recipientName || undefined : undefined,
      recipient_phone: recipientMode !== 'off' ? recipientPhone || undefined : undefined,
      recipient_notes: recipientMode !== 'off' ? recipientNotes || undefined : undefined,
      redeem_points: redeemedPoints > 0 ? redeemedPoints : undefined,
      ...(approvalRequestNumber ? { approval_request_number: approvalRequestNumber } : {}),
      order_type: effectiveOrderType,
      disable_rounding: disableRounding,
      table_id: effectiveTable ? effectiveTable.id : undefined,
      table_number: effectiveTable ? effectiveTable.table_number : undefined,
      items: cart.map((item) => ({
        ...(item.product_id ? { product_id: item.product_id } : {}),
        product_variant_id: item.product_variant_id,
        ...(item.unit_id ? { unit_id: item.unit_id } : {}),
        quantity: item.quantity,
        discount_amount:
          item.discount_amount +
          (tierDiscount > 0 ? Math.round((tierDiscount * item.subtotal) / cartSubtotal) : 0),
        notes: item.note?.trim() ? item.note.trim() : undefined,
      })),
      payments: [
        {
          payment_method_id: 1, // Tunai (Cash)
          tender_amount: grandTotal,
        },
      ],
      notes: [
        effectiveTable
          ? `Dine-In ${effectiveTable.table_number} (${effectiveTable.section}) - Tamu: ${customerName}`
          : 'Transaksi POS - Tunai Pas',
        recipientName && recipientMode !== 'off'
          ? `Penerima: ${recipientName}${recipientPhone ? ` (${recipientPhone})` : ''}${recipientNotes ? ` - ${recipientNotes}` : ''}`
          : '',
        orderNote ? `Catatan: ${orderNote}` : '',
      ]
        .filter(Boolean)
        .join(' | '),
    };

    try {
      let invoiceNumber = `INV-${Date.now().toString().slice(-6)}`;
      let saleDate = new Date().toISOString();
      let resolvedCashierName = getCurrentCashierName();
      let serverSale: any = null;

      if (window.navigator.onLine) {
        try {
          const sale = await posService.checkout(payload);
          serverSale = sale;
          invoiceNumber = sale.invoice_number;
          saleDate = sale.sale_date || saleDate;
          if (sale?.cashier_name) {
            resolvedCashierName = sale.cashier_name;
          }
        } catch (onlineErr: any) {
          if (isNetworkRequestError(onlineErr)) {
            await syncService.queueOfflineSale(offlineSaleId, payload);
            invoiceNumber = `OFF-${offlineSaleId.slice(0, 8).toUpperCase()}`;
          } else {
            if (
              onlineErr?.error_code === 'ERR_FORBIDDEN_WAREHOUSE_ACCESS' ||
              onlineErr?.error_code === 'ERR_WAREHOUSE_NOT_FOUND' ||
              onlineErr?.status === 403
            ) {
              setActiveWarehouseId(null);
              posService
                .getWarehouses(activeBranchId)
                .then((whs) => Array.isArray(whs) && setAvailableWarehouses(whs))
                .catch(() => {});
            }
            const serverMsg = onlineErr?.message || 'Transaksi Tunai Pas ditolak oleh server.';
            throw new Error(serverMsg);
          }
        }
      } else {
        await syncService.queueOfflineSale(offlineSaleId, payload);
        invoiceNumber = `OFF-${offlineSaleId.slice(0, 8).toUpperCase()}`;
      }

      const finalGrandTotal =
        serverSale?.grand_total != null ? Number(serverSale.grand_total) : grandTotal;
      const finalDiscount =
        serverSale?.discount_amount != null
          ? Number(serverSale.discount_amount)
          : discounts + pointsDiscount;
      const finalTax = serverSale?.tax_amount != null ? Number(serverSale.tax_amount) : getTaxAmount();
      const finalRounding =
        serverSale?.rounding_amount != null ? Number(serverSale.rounding_amount) : getRoundingAmount();

      setLastSale({
        invoice_number: invoiceNumber,
        sale_date: saleDate,
        items: cart,
        subtotal: serverSale?.subtotal != null ? Number(serverSale.subtotal) : getSubtotal(),
        discount: finalDiscount,
        points_discount: pointsDiscount,
        tax: finalTax,
        tax_enabled: getEffectiveTaxConfig().taxEnabled || finalTax > 0,
        tax_label: getEffectiveTaxConfig().taxLabel,
        rounding: finalRounding,
        rounding_label: getEffectiveTaxConfig().roundingLabel,
        grand_total: finalGrandTotal,
        paid_amount: serverSale?.paid_amount != null ? Number(serverSale.paid_amount) : finalGrandTotal,
        change_amount: serverSale?.change_amount != null ? Number(serverSale.change_amount) : 0,
        payment_method: 'CASH',
        cashier_name: resolvedCashierName,
        customer_name: customerName,
        customer_phone: customerPhone || undefined,
        recipient_name: recipientMode !== 'off' ? recipientName || undefined : undefined,
        recipient_phone: recipientMode !== 'off' ? recipientPhone || undefined : undefined,
        recipient_notes: recipientMode !== 'off' ? recipientNotes || undefined : undefined,
        order_note: orderNote || undefined,
        order_type: effectiveOrderType,
        table_number: effectiveTable?.table_number,
        points_earned: customerId ? calculatePointsEarned(finalGrandTotal, customerTier) : 0,
        points_redeemed: redeemedPoints,
        is_offline: invoiceNumber.startsWith('OFF-'),
      });

      if (selectedTable) {
        setSelectedTable(null);
      }

      attemptUuidRef.current = null;
      clearCart();
      setIsReceiptModalOpen(true);
    } catch (err: any) {
      setQuickPayError(err.message || 'Gagal memproses pembayaran Tunai Pas.');
    } finally {
      quickPayLockRef.current = false;
      setIsQuickPaying(false);
    }
  };

  const hasExtraActive =
    customerName !== 'Pelanggan Umum' ||
    discounts > 0 ||
    pointsDiscount > 0 ||
    Boolean(orderNote) ||
    Boolean(recipientName) ||
    heldOrders.length > 0;

  return (
    <aside className="hidden md:flex md:flex-col w-full md:w-[300px] lg:w-[340px] xl:w-96 bg-white border border-slate-200/90 md:my-2 md:mr-2.5 lg:my-2.5 lg:mr-3 md:h-[calc(100%-16px)] lg:h-[calc(100%-20px)] md:rounded-2xl shadow-sm overflow-hidden shrink-0">
      {/* Sidebar Header */}
      {isSimpleMode ? (
        <div className="p-3.5 border-b border-slate-200 bg-slate-50/60 space-y-2.5">
          <div className="flex items-center justify-between gap-2">
            <div className="flex items-center gap-2 min-w-0">
              <div className="w-8 h-8 rounded-xl bg-teal-50 border border-teal-200 text-[#0D9488] flex items-center justify-center shrink-0">
                <ShoppingCart className="w-4 h-4" />
              </div>
              <div className="min-w-0">
                <h3 className="text-sm font-extrabold text-slate-900 leading-tight truncate">
                  Keranjang Belanja
                </h3>
                <p className="text-[11px] font-semibold text-slate-500 tabular-nums">
                  {totalItems} barang
                </p>
              </div>
            </div>

            <div className="flex items-center gap-1.5 shrink-0">
              <button
                type="button"
                onClick={() => setShowSimpleOptions((prev) => !prev)}
                className={`min-h-[38px] px-2.5 py-1.5 rounded-xl border text-xs font-bold flex items-center gap-1.5 transition-all cursor-pointer shadow-2xs relative ${
                  showSimpleOptions || hasExtraActive
                    ? 'bg-teal-50 border-teal-300 text-[#0F766E]'
                    : 'bg-white border-slate-200 hover:border-[#0D9488] text-slate-700'
                }`}
                title="Pelanggan (F3), Diskon (F4), Catatan & Tahan Nota (F9)"
              >
                <SlidersHorizontal className="w-3.5 h-3.5 shrink-0" />
                <span>Opsi</span>
                {showSimpleOptions ? (
                  <ChevronUp className="w-3.5 h-3.5 shrink-0" />
                ) : (
                  <ChevronDown className="w-3.5 h-3.5 shrink-0" />
                )}
                {!showSimpleOptions && hasExtraActive && (
                  <span className="w-2 h-2 rounded-full bg-[#0D9488] shrink-0" />
                )}
              </button>

              {(cart.length > 0 ||
                customerName !== 'Pelanggan Umum' ||
                Boolean(recipientName) ||
                Boolean(orderNote)) && (
                <button
                  type="button"
                  onClick={() => {
                    setQuickPayError(null);
                    if (cart.length > 0) {
                      setShowClearConfirm(true);
                    } else {
                      clearCart();
                      setShowOrderNoteInput(false);
                      setOrderNoteDraft('');
                    }
                  }}
                  className="min-h-[38px] min-w-[38px] flex items-center justify-center text-rose-500 hover:text-rose-700 hover:bg-rose-50 rounded-xl transition-colors cursor-pointer border border-transparent hover:border-rose-200"
                  title={
                    cart.length > 0
                      ? 'Kosongkan Keranjang'
                      : 'Reset Pelanggan & Catatan'
                  }
                  aria-label="Kosongkan Keranjang Belanja"
                >
                  <Trash2 className="w-4 h-4" />
                </button>
              )}
            </div>
          </div>

          {/* Ringkasan status tambahan hanya muncul bila ada yang aktif atau panel opsi dibuka */}
          {!showSimpleOptions && hasExtraActive && (
            <div className="flex flex-wrap items-center gap-1.5 text-[11px]">
              {customerName !== 'Pelanggan Umum' && (
                <button
                  type="button"
                  onClick={onOpenCustomerModal}
                  className="px-2 py-0.5 rounded-lg bg-white border border-slate-200 text-slate-700 font-bold truncate max-w-[160px] cursor-pointer hover:border-[#0D9488]"
                >
                  Pelanggan: {customerName}
                </button>
              )}
              {(discounts > 0 || pointsDiscount > 0) && (
                <button
                  type="button"
                  onClick={onOpenDiscountModal}
                  className="px-2 py-0.5 rounded-lg bg-lime-100 border border-lime-300 text-lime-900 font-bold tabular-nums cursor-pointer"
                >
                  Diskon: -Rp {(discounts + pointsDiscount).toLocaleString('id-ID')}
                </button>
              )}
              {heldOrders.length > 0 && (
                <button
                  type="button"
                  onClick={() => setIsHeldOrdersModalOpen(true)}
                  className="px-2 py-0.5 rounded-lg bg-amber-50 border border-amber-300 text-amber-900 font-bold tabular-nums cursor-pointer"
                >
                  {heldOrders.length} Nota Ditahan
                </button>
              )}
            </div>
          )}

          {showSimpleOptions && (
            <div className="pt-2 border-t border-slate-200/70 space-y-2 animate-fade-in">
              <div className="grid grid-cols-2 gap-1.5">
                <div className="flex items-center min-h-[38px] bg-white border border-slate-200 hover:border-[#0D9488] rounded-xl overflow-hidden">
                  <button
                    type="button"
                    onClick={onOpenCustomerModal}
                    className="flex items-center space-x-1.5 px-2.5 py-1.5 text-xs font-bold cursor-pointer min-w-0 flex-1 text-slate-700"
                    title="Pilih Pelanggan (F3)"
                  >
                    <User className="w-3.5 h-3.5 text-[#0D9488] shrink-0" />
                    <span className="truncate">{customerName}</span>
                  </button>
                  {customerName !== 'Pelanggan Umum' && (
                    <button
                      type="button"
                      onClick={removeCustomer}
                      className="p-1.5 text-slate-400 hover:text-rose-600 cursor-pointer"
                      title="Hapus Pelanggan"
                    >
                      <Trash2 className="w-3.5 h-3.5" />
                    </button>
                  )}
                </div>

                <button
                  type="button"
                  onClick={onOpenDiscountModal}
                  className={`min-h-[38px] px-2.5 py-1.5 rounded-xl border text-xs font-bold flex items-center space-x-1.5 cursor-pointer ${
                    discounts > 0 || pointsDiscount > 0
                      ? 'bg-lime-100 border-lime-300 text-lime-900'
                      : 'bg-white border-slate-200 hover:border-[#0D9488] text-slate-700'
                  }`}
                  title="Diskon Transaksi (F4)"
                >
                  <Percent className="w-3.5 h-3.5 shrink-0" />
                  <span className="truncate tabular-nums">
                    {discounts > 0 || pointsDiscount > 0
                      ? `-Rp ${(discounts + pointsDiscount).toLocaleString('id-ID')}`
                      : 'Diskon [F4]'}
                  </span>
                </button>

                <button
                  type="button"
                  onClick={() => {
                    setOrderNoteDraft(orderNote || '');
                    setShowOrderNoteInput((prev) => !prev);
                  }}
                  className={`min-h-[38px] px-2.5 py-1.5 rounded-xl border text-xs font-bold flex items-center space-x-1.5 cursor-pointer ${
                    orderNote
                      ? 'bg-teal-50 border-teal-300 text-[#0F766E]'
                      : 'bg-white border-slate-200 hover:border-[#0D9488] text-slate-700'
                  }`}
                  title="Tambah Catatan Transaksi"
                >
                  <MessageSquare className="w-3.5 h-3.5 shrink-0" />
                  <span className="truncate">{orderNote ? 'Ubah Catatan' : 'Catatan'}</span>
                </button>

                <button
                  type="button"
                  onClick={() => setIsHeldOrdersModalOpen(true)}
                  className={`min-h-[38px] px-2.5 py-1.5 rounded-xl border text-xs font-bold flex items-center justify-between cursor-pointer ${
                    heldOrders.length > 0
                      ? 'bg-amber-50 border-amber-300 text-amber-900'
                      : 'bg-white border-slate-200 hover:border-[#0D9488] text-slate-700'
                  }`}
                  title="Tahan Nota / Daftar Ditahan (F9)"
                >
                  <span className="flex items-center space-x-1.5 truncate">
                    <PauseCircle className="w-3.5 h-3.5 text-amber-700 shrink-0" />
                    <span className="truncate">Tahan [F9]</span>
                  </span>
                  {heldOrders.length > 0 && (
                    <span className="min-w-[18px] h-[18px] px-1 rounded-full bg-[#0D9488] text-white text-[10px] flex items-center justify-center font-bold tabular-nums">
                      {heldOrders.length}
                    </span>
                  )}
                </button>
              </div>

              {recipientMode !== 'off' && enableRecipients && (
                <button
                  type="button"
                  onClick={onOpenRecipientModal}
                  className={`w-full min-h-[36px] flex items-center space-x-1.5 px-3 py-1.5 rounded-xl border text-xs font-bold transition-all cursor-pointer ${
                    recipientName
                      ? 'bg-teal-50 border-teal-300 text-[#0F766E]'
                      : 'bg-white border-slate-200 text-slate-700'
                  }`}
                >
                  <UserCheck className="w-3.5 h-3.5 shrink-0 text-[#0D9488]" />
                  <span className="truncate">
                    {recipientName || (recipientMode === 'required' ? 'Pilih Penerima *' : 'Pilih Penerima')}
                  </span>
                </button>
              )}

              {customerPoints > 0 && (
                <button
                  type="button"
                  onClick={handleToggleRedeem}
                  className={`w-full min-h-[34px] px-2.5 py-1 rounded-xl text-xs font-bold border flex items-center justify-center space-x-1 cursor-pointer ${
                    redeemedPoints > 0
                      ? 'bg-amber-100 border-amber-300 text-amber-900'
                      : 'bg-white border-amber-200 text-amber-700 hover:bg-amber-50'
                  }`}
                >
                  <span>⭐ {redeemedPoints > 0 ? 'Batal Tukar Poin' : `Tukar Poin (${customerPoints})`}</span>
                </button>
              )}
            </div>
          )}

          {showOrderNoteInput ? (
            <div className="flex items-center gap-1.5 pt-2 border-t border-slate-200/60">
              <input
                type="text"
                value={orderNoteDraft}
                onChange={(e) => setOrderNoteDraft(e.target.value)}
                onKeyDown={(e) => {
                  if (e.key === 'Enter') {
                    e.preventDefault();
                    setOrderNote(orderNoteDraft.trim());
                    setShowOrderNoteInput(false);
                  } else if (e.key === 'Escape') {
                    setShowOrderNoteInput(false);
                  }
                }}
                autoFocus
                placeholder="Catatan nota..."
                className="flex-1 px-2.5 py-1.5 text-xs bg-white border border-teal-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#0D9488]"
              />
              <button
                type="button"
                onClick={() => {
                  setOrderNote(orderNoteDraft.trim());
                  setShowOrderNoteInput(false);
                }}
                className="px-3 py-1.5 bg-[#0D9488] hover:bg-[#0F766E] text-white text-xs font-bold rounded-xl cursor-pointer"
              >
                Simpan
              </button>
            </div>
          ) : (
            orderNote && (
              <div
                onClick={() => {
                  setOrderNoteDraft(orderNote);
                  setShowOrderNoteInput(true);
                }}
                className="px-2.5 py-1.5 bg-teal-50/80 border border-teal-200 rounded-xl text-[11px] text-[#0F766E] flex items-center justify-between gap-2 cursor-pointer"
                title="Klik untuk ubah catatan nota"
              >
                <span className="truncate font-medium">Catatan: {orderNote}</span>
              </div>
            )
          )}
        </div>
      ) : (
      /* Business & Professional Header: Row 1 = Pelanggan & Penerima, Row 2 = Jumlah Item, Diskon, Catatan (ikon), Tahan (terpadu) */
      <div className="p-3.5 border-b border-slate-200 bg-slate-50/60 space-y-2.5">
        {/* Baris 1: Pelanggan & Penerima (jika diaktifkan) */}
        <div className="flex items-center justify-between gap-2">
          <div className="flex items-center min-h-[38px] flex-1 min-w-0 bg-white border border-slate-200 hover:border-[#0D9488] rounded-xl shadow-2xs overflow-hidden transition-all">
            <button
              type="button"
              onClick={onOpenCustomerModal}
              className="flex items-center space-x-1.5 px-3 py-1.5 text-xs font-bold transition-all cursor-pointer min-w-0 flex-1"
              title="Pilih Pelanggan / Pembeli (Shortcut: F3)"
            >
              <User
                className={`w-3.5 h-3.5 shrink-0 ${
                  customerName !== 'Pelanggan Umum' ? 'text-lime-700' : 'text-[#0D9488]'
                }`}
              />
              <span className="truncate">{customerName}</span>
              {customerPoints > 0 && (
                <span className="text-[10px] font-bold text-amber-800 bg-amber-100 px-1.5 py-0.2 rounded-full border border-amber-300 shrink-0">
                  ⭐ {customerPoints}
                </span>
              )}
            </button>
            {customerName !== 'Pelanggan Umum' && (
              <button
                type="button"
                onClick={removeCustomer}
                className="p-1.5 text-slate-400 hover:text-rose-600 transition-colors"
                title="Hapus Pelanggan"
              >
                <Trash2 className="w-3.5 h-3.5" />
              </button>
            )}
          </div>

          {recipientMode !== 'off' && enableRecipients && (
            <button
              type="button"
              onClick={onOpenRecipientModal}
              className={`min-h-[38px] flex-1 flex items-center space-x-1.5 px-3 py-1.5 rounded-xl border text-xs font-bold transition-all cursor-pointer shadow-2xs min-w-0 ${
                recipientName
                  ? 'bg-teal-50 hover:bg-teal-100 border-teal-300 text-[#0F766E]'
                  : recipientMode === 'required'
                  ? 'bg-amber-50 hover:bg-amber-100 border-amber-300 text-amber-900'
                  : 'bg-white border-slate-200 hover:border-[#0D9488] text-slate-600'
              }`}
              title={
                recipientMode === 'required'
                  ? 'Pilih Penerima Barang (Wajib sebelum bayar)'
                  : 'Pilih Penerima Barang (Jasa Titip / Reseller)'
              }
            >
              <UserCheck
                className={`w-3.5 h-3.5 shrink-0 ${
                  recipientName
                    ? 'text-[#0D9488]'
                    : recipientMode === 'required'
                    ? 'text-amber-600'
                    : 'text-slate-400'
                }`}
              />
              <span className="truncate">
                {recipientName || (recipientMode === 'required' ? 'Penerima *' : 'Penerima')}
              </span>
            </button>
          )}
        </div>

        {/* Baris 2: Jumlah Item (+ Tukar Poin) di kiri; Diskon, Catatan (ikon saja), Tahan (terpadu + badge), Kosongkan di kanan */}
        <div className="flex items-center justify-between pt-2 border-t border-slate-200/60 gap-1.5">
          <div className="flex items-center space-x-1.5 min-w-0">
            <span className="text-xs text-slate-600 font-bold tabular-nums shrink-0">
              {totalItems} item
            </span>

            {customerPoints > 0 && (
              <button
                type="button"
                onClick={handleToggleRedeem}
                className={`min-h-[34px] px-2 py-1 rounded-lg text-[10px] font-bold border flex items-center space-x-1 transition-all cursor-pointer truncate ${
                  redeemedPoints > 0
                    ? 'bg-amber-100 border-amber-300 text-amber-900 shadow-2xs'
                    : 'bg-white border-amber-200 text-amber-700 hover:bg-amber-50'
                }`}
                title="Tukar poin pelanggan menjadi diskon"
              >
                <span className="truncate">
                  ⭐ {redeemedPoints > 0 ? 'Batal Poin' : `Tukar (${customerPoints})`}
                </span>
              </button>
            )}
          </div>

          <div className="flex items-center space-x-1.5 shrink-0">
            {/* Diskon (dipindah ke bawah di sebelah kiri Catatan & Tahan) */}
            <button
              type="button"
              onClick={onOpenDiscountModal}
              className={`min-h-[36px] px-2.5 py-1 rounded-xl border text-xs font-bold flex items-center space-x-1 transition-all cursor-pointer shrink-0 shadow-2xs ${
                discounts > 0 || pointsDiscount > 0
                  ? 'bg-lime-100 hover:bg-lime-200 border-lime-300 text-lime-900'
                  : 'bg-white border-slate-200 hover:border-[#0D9488] text-slate-700 hover:text-[#0F766E]'
              }`}
              title={
                discounts > 0 || pointsDiscount > 0
                  ? `Diskon aktif: -Rp ${(discounts + pointsDiscount).toLocaleString('id-ID')} (Shortcut: F4)`
                  : 'Tambah Diskon (Shortcut: F4)'
              }
            >
              <Percent className="w-3.5 h-3.5 shrink-0" />
              <span>
                {discounts > 0 || pointsDiscount > 0
                  ? `-Rp ${(discounts + pointsDiscount).toLocaleString('id-ID')}`
                  : 'Diskon'}
              </span>
            </button>

            {/* Catatan (Hanya Ikon, diletakkan di sebelah kiri Tahan) */}
            <button
              type="button"
              onClick={() => {
                setOrderNoteDraft(orderNote || '');
                setShowOrderNoteInput((prev) => !prev);
              }}
              className={`min-h-[36px] min-w-[36px] flex items-center justify-center rounded-xl border transition-all relative cursor-pointer shadow-2xs ${
                orderNote
                  ? 'bg-teal-50 border-teal-300 text-[#0F766E]'
                  : 'bg-white border-slate-200 hover:border-[#0D9488] text-slate-600 hover:text-[#0F766E]'
              }`}
              title={orderNote ? `Catatan Nota: ${orderNote}` : 'Tambah Catatan Transaksi'}
              aria-label="Catatan Transaksi"
            >
              <MessageSquare className="w-4 h-4" />
              {orderNote && (
                <span className="absolute top-1 right-1 w-2 h-2 rounded-full bg-[#0D9488]" />
              )}
            </button>

            {/* Tombol Tahan Terpadu (Daftar Transaksi Ditahan + Tahan Nota, dengan badge jumlah di dalamnya) */}
            <button
              type="button"
              onClick={() => setIsHeldOrdersModalOpen(true)}
              className={`min-h-[36px] px-2.5 py-1 rounded-xl border text-xs font-bold flex items-center space-x-1.5 transition-all cursor-pointer shadow-2xs ${
                heldOrders.length > 0
                  ? 'bg-amber-50 hover:bg-amber-100 text-amber-900 border-amber-300'
                  : 'bg-white hover:bg-slate-50 text-slate-700 border-slate-200 hover:border-teal-400'
              }`}
              title="Tahan Nota & Daftar Transaksi Ditahan [F9]"
            >
              <PauseCircle className="w-3.5 h-3.5 text-amber-700 shrink-0" />
              <span>Tahan</span>
              {heldOrders.length > 0 && (
                <span className="min-w-[18px] h-[18px] px-1 rounded-full bg-[#0D9488] text-white text-[10px] flex items-center justify-center font-bold tabular-nums">
                  {heldOrders.length}
                </span>
              )}
            </button>

            {/* Tombol Kosongkan Keranjang / Reset Pelanggan & Penerima */}
            {(cart.length > 0 ||
              customerName !== 'Pelanggan Umum' ||
              Boolean(recipientName) ||
              Boolean(orderNote)) && (
              <button
                type="button"
                onClick={() => {
                  setQuickPayError(null);
                  if (cart.length > 0) {
                    setShowClearConfirm(true);
                  } else {
                    clearCart();
                    setShowOrderNoteInput(false);
                    setOrderNoteDraft('');
                  }
                }}
                className="min-h-[36px] min-w-[36px] flex items-center justify-center text-rose-500 hover:text-rose-700 hover:bg-rose-50 rounded-xl transition-colors cursor-pointer border border-transparent hover:border-rose-200"
                title={
                  cart.length > 0
                    ? 'Kosongkan Nota / Keranjang'
                    : 'Reset Pelanggan ke Umum & Hapus Penerima'
                }
                aria-label={
                  cart.length > 0
                    ? 'Kosongkan Keranjang Belanja'
                    : 'Reset Pelanggan ke Umum dan Hapus Penerima'
                }
              >
                <Trash2 className="w-4 h-4" />
              </button>
            )}
          </div>
        </div>

        {/* Input / Preview Catatan Nota (muncul saat ikon Catatan diklik atau sudah ada catatan) */}
        {showOrderNoteInput ? (
          <div className="flex items-center gap-1.5 pt-2 border-t border-slate-200/60">
            <input
              type="text"
              value={orderNoteDraft}
              onChange={(e) => setOrderNoteDraft(e.target.value)}
              onKeyDown={(e) => {
                if (e.key === 'Enter') {
                  e.preventDefault();
                  setOrderNote(orderNoteDraft.trim());
                  setShowOrderNoteInput(false);
                } else if (e.key === 'Escape') {
                  setShowOrderNoteInput(false);
                }
              }}
              autoFocus
              placeholder="Catatan nota / tujuan titipan..."
              className="flex-1 px-2.5 py-1.5 text-xs bg-white border border-teal-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#0D9488]"
            />
            <button
              type="button"
              onClick={() => {
                setOrderNote(orderNoteDraft.trim());
                setShowOrderNoteInput(false);
              }}
              className="px-3 py-1.5 bg-[#0D9488] hover:bg-[#0F766E] text-white text-xs font-bold rounded-xl cursor-pointer"
            >
              Simpan
            </button>
          </div>
        ) : (
          orderNote && (
            <div
              onClick={() => {
                setOrderNoteDraft(orderNote);
                setShowOrderNoteInput(true);
              }}
              className="px-2.5 py-1.5 bg-teal-50/80 border border-teal-200 rounded-xl text-[11px] text-[#0F766E] flex items-center justify-between gap-2 cursor-pointer hover:bg-teal-100/70 transition-colors"
              title="Klik untuk ubah catatan nota"
            >
              <span className="truncate font-medium">Catatan: {orderNote}</span>
            </div>
          )
        )}

        {/* Order Type & Table Selector (mengikuti pengaturan operasional mandiri secara terpisah) */}
        {enableDineInTakeaway && (
          <div className="flex flex-wrap items-center justify-between gap-1.5 pt-2 border-t border-slate-200/60">
            <div className="flex items-center space-x-1">
              <button
                type="button"
                onClick={() => {
                  setOrderType('pos');
                  setSelectedTable(null);
                }}
                className={`min-h-[34px] px-2.5 py-1 rounded-lg text-[11px] font-bold transition-all cursor-pointer ${
                  orderType === 'pos'
                    ? 'bg-[#0F766E] text-white shadow-2xs'
                    : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-100'
                }`}
                title="Transaksi Kasir Biasa (POS)"
              >
                POS
              </button>

              <button
                type="button"
                onClick={() => setOrderType('dine_in')}
                className={`min-h-[34px] px-2.5 py-1 rounded-lg text-[11px] font-bold transition-all cursor-pointer ${
                  orderType === 'dine_in'
                    ? 'bg-[#0F766E] text-white shadow-2xs'
                    : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-100'
                }`}
                title="Makan di Tempat (Dine-In)"
              >
                Dine-In
              </button>

              <button
                type="button"
                onClick={() => {
                  setOrderType('takeaway');
                  setSelectedTable(null);
                }}
                className={`min-h-[34px] px-2.5 py-1 rounded-lg text-[11px] font-bold transition-all cursor-pointer ${
                  orderType === 'takeaway'
                    ? 'bg-amber-600 text-white shadow-2xs'
                    : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-100'
                }`}
                title="Pesanan Dibawa Pulang"
              >
                Takeaway
              </button>

              {enableTableManagement && orderType === 'dine_in' && (
                <button
                  type="button"
                  onClick={() => setIsTableModalOpen(true)}
                  className={`min-h-[34px] px-2.5 py-1 rounded-lg text-[11px] font-extrabold flex items-center space-x-1 transition-all cursor-pointer ${
                    selectedTable
                      ? 'bg-[#0F766E] text-white shadow-2xs'
                      : 'bg-white border border-slate-200 text-slate-700 hover:border-teal-400'
                  }`}
                  title="Pilih Meja (Dine-In)"
                >
                  <UtensilsCrossed className="w-3.5 h-3.5" />
                  <span>{selectedTable ? selectedTable.table_number : 'Pilih Meja'}</span>
                </button>
              )}
            </div>

            <span className="text-[10px] uppercase font-mono font-bold text-slate-500">
              {orderType === 'dine_in' ? 'Dine-In' : orderType === 'takeaway' ? 'Takeaway' : 'POS'}
            </span>
          </div>
        )}
      </div>
      )}

      {/* Cart Items List */}
      <div className="flex-1 overflow-y-auto p-3.5 sm:p-4 space-y-3">
        {cart.map((item) => (
          <div
            key={item.product_variant_id}
            className="p-2.5 rounded-xl border border-slate-200 bg-slate-50 hover:bg-white hover:border-slate-300 transition-all space-y-1.5 shadow-sm"
          >
            <div className="flex items-start justify-between gap-2">
              <div className="flex-1 min-w-0">
                <h5 className="text-xs font-bold text-slate-800 line-clamp-2 leading-snug">
                  {item.product_name}
                </h5>
                <div className="flex items-center space-x-1.5 text-[11px] text-slate-600 mt-0.5">
                  <span className="font-semibold text-slate-700 tabular-nums">
                    Rp {item.unit_price.toLocaleString('id-ID')}
                  </span>
                  {item.unit_name && <span className="text-slate-400">/ {item.unit_name}</span>}
                </div>
                {item.discount_amount > 0 && (
                  <p className="text-[10px] font-bold text-[#0D9488] mt-0.5 tabular-nums">
                    Hemat: Rp {item.discount_amount.toLocaleString('id-ID')}
                  </p>
                )}
                {(() => {
                  const reqBase = item.quantity * (item.conversion_factor || 1);
                  const avail = Number(item.stock_available ?? 0);
                  if (allowNegativeStock && (avail <= 0 || reqBase > avail)) {
                    return (
                      <p className="text-[10px] font-semibold text-amber-700 mt-0.5 tabular-nums">
                        Stok minus: sisa {(avail - reqBase).toLocaleString('id-ID')}
                      </p>
                    );
                  }
                  if (!allowNegativeStock && reqBase >= avail) {
                    return (
                      <p className="text-[10px] font-semibold text-slate-500 mt-0.5 tabular-nums">
                        Maks. stok tersedia ({avail.toLocaleString('id-ID')})
                      </p>
                    );
                  }
                  return null;
                })()}
              </div>

              <div className="text-right shrink-0">
                <p className="text-xs font-black text-slate-900 tabular-nums">
                  Rp {item.subtotal.toLocaleString('id-ID')}
                </p>
                {(!isSimpleMode || Boolean(item.note)) && (
                  <button
                    type="button"
                    onClick={() => startEditingNote(item.product_variant_id, item.note)}
                    className={`mt-1 inline-flex items-center justify-center p-1 rounded-lg transition-colors cursor-pointer ${
                      item.note
                        ? 'bg-teal-50 text-[#0F766E] border border-teal-200'
                        : 'text-slate-400 hover:text-slate-600 hover:bg-slate-100'
                    }`}
                    title={item.note ? `Ubah catatan: ${item.note}` : 'Tambah catatan item'}
                    aria-label="Catatan item"
                  >
                    <MessageSquare className="w-3.5 h-3.5" />
                  </button>
                )}
              </div>
            </div>

            {item.note && editingNoteId !== item.product_variant_id && (
              <p className="text-[11px] text-teal-800 bg-teal-50/70 border border-teal-100 rounded-lg px-2.5 py-1">
                Catatan: {item.note}
              </p>
            )}

            {editingNoteId === item.product_variant_id && (
              <div className="flex items-center gap-1.5">
                <input
                  type="text"
                  value={noteDraft}
                  onChange={(e) => setNoteDraft(e.target.value)}
                  onKeyDown={(e) => {
                    if (e.key === 'Enter') {
                      e.preventDefault();
                      commitEditingNote(item.product_variant_id);
                    } else if (e.key === 'Escape') {
                      setEditingNoteId(null);
                    }
                  }}
                  autoFocus
                  placeholder="Contoh: tanpa es, bungkus terpisah..."
                  className="flex-1 px-2.5 py-1.5 text-xs bg-white border border-teal-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0D9488]"
                />
                <button
                  type="button"
                  onClick={() => commitEditingNote(item.product_variant_id)}
                  className="px-2.5 py-1.5 bg-[#0D9488] text-white text-[11px] font-bold rounded-lg hover:bg-[#0F766E] cursor-pointer"
                >
                  Simpan
                </button>
              </div>
            )}

            {/* Multi-Satuan Selector Pills & Quantity Controls */}
            <div className="pt-2 border-t border-slate-200/50 flex items-center justify-between gap-2">
              <div className="flex items-center space-x-1 flex-wrap gap-y-1">
                {canMultiUnit &&
                ((!isSimpleMode && enableMultiUnit && item.available_units && item.available_units.length > 0) ||
                  (isSimpleMode && enableMultiUnit && item.available_units && item.available_units.length > 1)) ? (
                  item.available_units.map((u) => {
                    const isUnitActive = (item.unit_name || 'Pcs') === u.unit_name;
                    return (
                      <button
                        key={u.unit_name}
                        type="button"
                        onClick={() => updateItemUnit(item.product_variant_id, u.unit_name)}
                        className={`px-2 py-1 rounded-md text-[11px] font-bold border transition-all cursor-pointer ${
                          isUnitActive
                            ? 'bg-[#0F766E] text-white border-[#0F766E] shadow-2xs'
                            : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100'
                        }`}
                        title={`Pilih satuan ${u.unit_name}`}
                      >
                        {u.unit_name}
                      </button>
                    );
                  })
                ) : (
                  <span className="text-[11px] font-semibold px-2 py-0.5 rounded-md bg-slate-200/70 text-slate-600">
                    {item.unit_name || 'Pcs'}
                  </span>
                )}
              </div>

              {/* Quantity Stepper (compact 32px) & Remove */}
              <div className="flex items-center gap-1 shrink-0">
                <div className="inline-flex items-center bg-white border border-slate-200 rounded-lg divide-x divide-slate-100 overflow-hidden h-8">
                  <button
                    type="button"
                    onClick={() => updateQuantity(item.product_variant_id, -1)}
                    aria-label={`Kurangi jumlah ${item.product_name}`}
                    className="w-8 h-8 flex items-center justify-center text-slate-500 hover:text-rose-600 hover:bg-rose-50 active:bg-rose-100 transition-colors cursor-pointer"
                  >
                    <Minus className="w-3.5 h-3.5" />
                  </button>

                  {editingQtyId === item.product_variant_id ? (
                    <FormattedNumberInput
                      min={1}
                      value={Number(qtyDraft) || 0}
                      onChange={(val) => setQtyDraft(val > 0 ? String(val) : '')}
                      onBlur={() => commitEditingQty(item.product_variant_id)}
                      onKeyDown={(e) => {
                        if (e.key === 'Enter') {
                          e.preventDefault();
                          commitEditingQty(item.product_variant_id);
                        } else if (e.key === 'Escape') {
                          setEditingQtyId(null);
                        }
                      }}
                      autoFocus
                      aria-label={`Ubah jumlah ${item.product_name}`}
                      className="w-12 h-8 text-center text-[11px] font-bold text-slate-900 tabular-nums bg-teal-50/50 focus:outline-none focus:ring-1 focus:ring-inset focus:ring-[#0D9488]"
                    />
                  ) : (
                    <button
                      type="button"
                      onClick={() => startEditingQty(item.product_variant_id, item.quantity)}
                      title="Klik untuk ketik jumlah langsung"
                      aria-label={`Jumlah ${item.quantity}, klik untuk ubah langsung`}
                      className="min-w-[26px] h-8 px-1 text-center text-[11px] font-bold text-slate-900 tabular-nums hover:bg-teal-50/70 hover:text-[#0F766E] transition-colors cursor-text"
                    >
                      {item.quantity}
                    </button>
                  )}

                  <button
                    type="button"
                    onClick={() => updateQuantity(item.product_variant_id, 1)}
                    disabled={
                      !allowNegativeStock &&
                      (item.quantity + 1) * (item.conversion_factor || 1) > Number(item.stock_available ?? 0)
                    }
                    aria-label={`Tambah jumlah ${item.product_name}`}
                    className="w-8 h-8 flex items-center justify-center text-slate-500 hover:text-[#0F766E] hover:bg-teal-50 active:bg-teal-100 disabled:opacity-40 disabled:cursor-not-allowed transition-colors cursor-pointer"
                  >
                    <Plus className="w-3.5 h-3.5" />
                  </button>
                </div>

                <button
                  type="button"
                  onClick={() => removeItem(item.product_variant_id)}
                  aria-label={`Hapus ${item.product_name} dari keranjang`}
                  className="w-8 h-8 flex items-center justify-center text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-colors cursor-pointer"
                  title="Hapus item"
                >
                  <Trash2 className="w-3.5 h-3.5" />
                </button>
              </div>
            </div>
          </div>
        ))}

        {cart.length === 0 && (
          <div className="h-64 flex flex-col items-center justify-center text-slate-500 space-y-2">
            <ShoppingCart className="w-12 h-12 stroke-1 text-slate-400 mb-1" />
            <p className="text-xs font-bold text-slate-600">Keranjang kasir masih kosong.</p>
            <p className="text-[11px] text-slate-500">Pindai barcode atau pilih produk di sebelah kiri.</p>
          </div>
        )}
      </div>

      {/* Financial Summary & Checkout CTA */}
      <div className="p-4 border-t border-slate-200 bg-slate-50 space-y-3">
        {stockWarning && (
          <div
            role="alert"
            className="p-2.5 bg-amber-50 border border-amber-200 rounded-xl flex items-start justify-between space-x-2 text-[11px] text-amber-800"
          >
            <div className="flex items-start space-x-2">
              <AlertTriangle className="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
              <span>{stockWarning}</span>
            </div>
            <button
              type="button"
              onClick={() => setStockWarning(null)}
              className="text-amber-700 hover:text-amber-900 font-bold shrink-0 cursor-pointer"
              aria-label="Tutup peringatan stok"
            >
              ×
            </button>
          </div>
        )}
        {quickPayError && (
          <div
            role="alert"
            className="p-2.5 bg-rose-50 border border-rose-200 rounded-xl flex items-start space-x-2 text-[11px] text-rose-700"
          >
            <AlertCircle className="w-4 h-4 text-rose-500 shrink-0 mt-0.5" />
            <span>{quickPayError}</span>
          </div>
        )}

        {cart.length > 0 && (
          <div className="space-y-1.5 text-xs">
            <div className="flex justify-between text-slate-600">
              <span>Subtotal ({totalItems} item)</span>
              <span className="tabular-nums font-semibold">Rp {subtotal.toLocaleString('id-ID')}</span>
            </div>

            {discounts > 0 && (
              <div className="flex justify-between text-[#0D9488] font-bold">
                <span>Diskon</span>
                <span className="tabular-nums">-Rp {discounts.toLocaleString('id-ID')}</span>
              </div>
            )}

            {pointsDiscount > 0 && (
              <div className="flex justify-between text-amber-700 font-bold">
                <span>Tukar Poin Member ({redeemedPoints} pt)</span>
                <span className="tabular-nums">-Rp {pointsDiscount.toLocaleString('id-ID')}</span>
              </div>
            )}

            {(() => {
              const taxCfg = getEffectiveTaxConfig();
              if (!taxCfg.taxEnabled) return null;
              return (
                <div className="flex justify-between text-slate-600">
                  <span>
                    {taxCfg.taxLabel}
                    {taxCfg.taxInclusive ? ' (Termasuk Harga)' : ''}
                  </span>
                  <span className="tabular-nums font-semibold">Rp {tax.toLocaleString('id-ID')}</span>
                </div>
              );
            })()}

            {(getEffectiveTaxConfig().roundingMode > 0 || rounding !== 0) && (
              <div className="flex justify-between items-center text-slate-600">
                <div className="flex items-center gap-1.5">
                  <span>{getEffectiveTaxConfig().roundingLabel}</span>
                  <button
                    type="button"
                    onClick={() => setDisableRounding(!disableRounding)}
                    className={`px-2 py-0.5 rounded-full text-[10px] font-bold border transition-colors cursor-pointer ${
                      disableRounding
                        ? 'bg-slate-100 text-slate-500 border-slate-300 hover:bg-slate-200'
                        : 'bg-teal-50 text-[#0F766E] border-teal-200 hover:bg-teal-100'
                    }`}
                    title="Klik untuk aktif/nonaktifkan pembulatan pada transaksi ini"
                  >
                    {disableRounding ? 'Nonaktif' : 'Aktif'}
                  </button>
                </div>
                <span className="tabular-nums font-semibold">
                  {rounding >= 0 ? '' : '-'}Rp {Math.abs(rounding).toLocaleString('id-ID')}
                </span>
              </div>
            )}
          </div>
        )}

        <div className="pt-1 border-t border-slate-200 flex justify-between items-baseline">
          <span className="text-sm font-bold text-slate-900">Total Pembayaran</span>
          <span className="text-xl font-black text-[#0F766E] tabular-nums">
            Rp {grandTotal.toLocaleString('id-ID')}
          </span>
        </div>

        {/* Action Buttons: Tunai Pas (1-Klik) & Bayar [F8] */}
        <div className="grid grid-cols-12 gap-2">
          <button
            type="button"
            onClick={() => handleExactCashCheckout()}
            disabled={cart.length === 0 || isQuickPaying}
            title="Selesaikan langsung dengan uang tunai pas"
            className={`col-span-5 min-h-[48px] px-3 rounded-xl font-bold text-xs flex items-center justify-center space-x-1.5 transition-all ${
              cart.length > 0 && !isQuickPaying
                ? 'bg-white border-2 border-[#0D9488] text-[#0F766E] hover:bg-teal-50 cursor-pointer active:scale-98'
                : 'bg-slate-100 border border-slate-200 text-slate-400 cursor-not-allowed'
            }`}
          >
            {isQuickPaying ? (
              <Loader2 className="w-4 h-4 animate-spin" />
            ) : (
              <Banknote className="w-4 h-4 shrink-0" />
            )}
            <span>Tunai Pas</span>
          </button>

          <button
            type="button"
            onClick={() => {
              if (recipientMode === 'required' && !recipientName.trim()) {
                setQuickPayError('Penerima barang wajib dipilih atau diisi sebelum menyelesaikan transaksi.');
                onOpenRecipientModal?.();
                return;
              }
              setQuickPayError(null);
              setIsPaymentModalOpen(true);
            }}
            disabled={cart.length === 0 || isQuickPaying}
            title="Proses Pembayaran (Shortcut: F8)"
            className={`col-span-7 min-h-[48px] px-4 rounded-xl font-bold text-sm shadow-md flex items-center justify-center space-x-2 transition-all ${
              cart.length > 0 && !isQuickPaying
                ? 'bg-[#0D9488] hover:bg-[#0F766E] active:bg-[#115E59] text-white cursor-pointer active:scale-98 shadow-teal-900/20'
                : 'bg-slate-200 text-slate-400 cursor-not-allowed shadow-none'
            }`}
          >
            <CreditCard className="w-4 h-4 shrink-0" />
            <span className="truncate">Bayar</span>
          </button>
        </div>
      </div>

      {/* Lightweight Warehouse Picker for Quick Cash (Multi-Warehouse Branch) */}
      {showQuickWarehousePicker && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs animate-fade-in">
          <div className="bg-white rounded-2xl shadow-2xl max-w-sm w-full p-5 border border-slate-200">
            <h3 className="text-base font-bold text-slate-900 mb-1">Pilih Gudang Pengambilan Stok</h3>
            <p className="text-xs text-slate-600 mb-4">
              Cabang ini memiliki beberapa gudang aktif. Pilih gudang sebelum melanjutkan Tunai Pas.
            </p>
            <div className="space-y-2 max-h-60 overflow-y-auto mb-4">
              {availableWarehouses.map((wh) => (
                <button
                  key={wh.id}
                  type="button"
                  onClick={() => {
                    setActiveWarehouseId(wh.id);
                    setShowQuickWarehousePicker(false);
                    void handleExactCashCheckout(wh.id);
                  }}
                  className="w-full text-left px-3.5 py-2.5 rounded-xl border border-slate-200 hover:border-[#0D9488] hover:bg-teal-50/70 transition-all cursor-pointer flex items-center justify-between"
                >
                  <div>
                    <p className="text-sm font-bold text-slate-800">{wh.name}</p>
                    <p className="text-[11px] text-slate-500">{wh.warehouse_code}</p>
                  </div>
                  {wh.is_default && (
                    <span className="text-[10px] font-bold px-2 py-0.5 rounded-full bg-teal-100 text-teal-800">
                      Default
                    </span>
                  )}
                </button>
              ))}
            </div>
            <div className="flex justify-end">
              <button
                type="button"
                onClick={() => setShowQuickWarehousePicker(false)}
                className="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 hover:bg-slate-50 transition-colors cursor-pointer"
              >
                Batal
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Confirmation Dialog for Clear Cart */}
      {showClearConfirm && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs animate-fade-in">
          <div className="bg-white rounded-2xl shadow-2xl max-w-sm w-full p-6 border border-slate-200">
            <div className="flex items-center space-x-2.5 text-rose-600 mb-2">
              <AlertTriangle className="w-5 h-5 shrink-0" />
              <h3 className="text-base font-bold text-slate-900">Kosongkan Keranjang?</h3>
            </div>
            <p className="text-xs text-slate-600 mb-6 leading-relaxed">
              Seluruh {totalItems} item dalam keranjang belanja ini akan dihapus
              {customerName !== 'Pelanggan Umum' || recipientName
                ? ' serta data pelanggan dan penerima direset ke Umum'
                : ''}
              . Anda yakin ingin melanjutkan?
            </p>
            <div className="flex justify-end space-x-2">
              <button
                type="button"
                onClick={() => setShowClearConfirm(false)}
                className="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 hover:bg-slate-50 transition-colors"
              >
                Batal
              </button>
              <button
                type="button"
                onClick={handleConfirmClear}
                className="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-xs transition-colors"
              >
                Ya, Kosongkan
              </button>
            </div>
          </div>
        </div>
      )}
    </aside>
  );
};
