import React, { useState, useEffect, useRef } from 'react';
import { usePosStore } from '../../stores/usePosStore';
import { useExperience } from '../../hooks/useExperience';
import { getEffectiveTaxConfig } from '../../services/api/storeSettingsService';
import { posService, type ApiPaymentMethod } from '../../services/api/posService';
import { isNetworkRequestError } from '../../services/api/apiClient';
import { syncService } from '../../services/api/syncService';
import { calculatePointsEarned } from '../../utils/crmSettings';
import { FormattedNumberInput } from '../../components/common/FormattedNumberInput';
import {
  Banknote,
  CreditCard,
  QrCode,
  X,
  CheckCircle2,
  AlertCircle,
  Loader2,
  ArrowRight,
  WifiOff,
} from 'lucide-react';
import { v4 as uuidv4 } from 'uuid';

type PaymentType = 'cash' | 'transfer' | 'qris' | 'tempo';

export const PaymentModal: React.FC = () => {
  const {
    isPaymentModalOpen,
    setIsPaymentModalOpen,
    setIsReceiptModalOpen,
    cart,
    clearCart,
    setLastSale,
    activeShift,
    activeBranchId,
    availableWarehouses,
    activeWarehouseId,
    setAvailableWarehouses,
    setActiveWarehouseId,
    getSubtotal,
    getTierDiscountAmount,
    getTotalDiscounts,
    getTaxAmount,
    getRoundingAmount,
    getGrandTotal,
    disableRounding,
    orderType,
    selectedTable,
    setSelectedTable,
    enableTableManagement,
    enableDineInTakeaway,
    customerId,
    customerName,
    customerPhone,
    customerTier,
    customerPoints,
    customerStoreCredit,
    recipientId,
    recipientName,
    recipientPhone,
    recipientNotes,
    recipientMode,
    orderNote,
    redeemedPoints,
    pointsDiscount,
    approvalRequestNumber,
  } = usePosStore();

  const { mode: experienceMode } = useExperience();
  const isSimpleMode = experienceMode === 'simple';

  const [paymentMode, setPaymentMode] = useState<'single' | 'split'>('single');
  const [selectedMethod, setSelectedMethod] = useState<PaymentType>('cash');
  const [tenderAmount, setTenderAmount] = useState<number>(0);
  const [paymentMethods, setPaymentMethods] = useState<ApiPaymentMethod[]>([
    { id: 1, code: 'CASH', name: 'Uang Tunai', type: 'cash', is_cash: true },
    { id: 2, code: 'TRANSFER', name: 'Transfer Bank', type: 'bank_transfer', is_cash: false },
    { id: 3, code: 'QRIS', name: 'QRIS Instan', type: 'qr', is_cash: false },
    { id: 4, code: 'TEMPO', name: 'Tempo / Kredit B2B', type: 'credit_tempo', is_cash: false },
  ]);

  // Split Payment States
  const [splitMethod1, setSplitMethod1] = useState<PaymentType>('cash');
  const [splitAmount1, setSplitAmount1] = useState<number>(0);
  const [splitMethod2, setSplitMethod2] = useState<PaymentType>('qris');
  const [splitAmount2, setSplitAmount2] = useState<number>(0);

  const [useStoreCredit, setUseStoreCredit] = useState(false);
  const [storeCreditAmount, setStoreCreditAmount] = useState<number>(0);

  const [isSubmitting, setIsSubmitting] = useState(false);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);
  const submitLockRef = useRef(false);
  const attemptUuidRef = useRef<string | null>(null);

  const grandTotal = getGrandTotal();
  const maxUsableStoreCredit = customerId && customerStoreCredit > 0 ? Math.min(customerStoreCredit, grandTotal) : 0;
  const appliedStoreCredit = useStoreCredit ? Math.min(maxUsableStoreCredit, Math.max(0, storeCreditAmount)) : 0;
  const remainingDue = Math.max(0, grandTotal - appliedStoreCredit);

  // Reset tender, UUID idempotensi & muat metode pembayaran aktif tenant saat modal dibuka
  useEffect(() => {
    if (isPaymentModalOpen) {
      setTenderAmount(0);
      setSelectedMethod('cash');
      setUseStoreCredit(false);
      setStoreCreditAmount(0);
      setPaymentMode('single');
      setErrorMessage(null);
      attemptUuidRef.current = null;

      let active = true;
      posService
        .getWarehouses(activeBranchId)
        .then((warehouses) => {
          if (!active || !Array.isArray(warehouses)) return;
          setAvailableWarehouses(warehouses);
        })
        .catch(() => {
          try {
            if (activeBranchId > 0) {
              const cached = localStorage.getItem(`salampos_branch_warehouses_${activeBranchId}`);
              if (cached) {
                const parsed = JSON.parse(cached);
                if (Array.isArray(parsed)) {
                  setAvailableWarehouses(parsed);
                }
              }
            }
          } catch {
            // Abaikan error cache lokal
          }
        });

      posService
        .getPaymentMethods()
        .then((methods) => {
          if (!active || !Array.isArray(methods) || methods.length === 0) return;
          setPaymentMethods(methods);
          const hasCash = methods.some((m) => m.code === 'CASH' || m.type === 'cash' || m.is_cash);
          if (!hasCash) {
            const firstNonTempo = methods.find((m) => m.type !== 'credit_tempo' && m.code !== 'TEMPO');
            if (firstNonTempo) {
              const fallbackType: PaymentType =
                firstNonTempo.code === 'QRIS' || firstNonTempo.type === 'qr'
                  ? 'qris'
                  : 'transfer';
              setSelectedMethod(fallbackType);
              setTenderAmount(grandTotal);
            }
          }
        })
        .catch(() => {
          // Gunakan daftar metode default jika gagal memuat saat offline
        });

      return () => {
        active = false;
      };
    } else {
      attemptUuidRef.current = null;
    }
  }, [isPaymentModalOpen]);

  if (!isPaymentModalOpen) return null;

  // Inisialisasi default split amounts saat beralih ke mode split
  const handleToggleSplit = (mode: 'single' | 'split') => {
    setPaymentMode(mode);
    if (mode === 'split') {
      const half = Math.floor(grandTotal / 2);
      setSplitAmount1(half);
      setSplitAmount2(grandTotal - half);
    }
  };

  const getMethodId = (type: PaymentType) => {
    const codeTarget =
      type === 'cash'
        ? 'CASH'
        : type === 'transfer'
        ? 'TRANSFER'
        : type === 'qris'
        ? 'QRIS'
        : 'TEMPO';
    const typeTarget =
      type === 'cash'
        ? 'cash'
        : type === 'transfer'
        ? 'bank_transfer'
        : type === 'qris'
        ? 'qr'
        : 'credit_tempo';

    const matched = paymentMethods.find(
      (m) => m.code?.toUpperCase() === codeTarget || m.type === typeTarget
    );
    if (matched) return matched.id;
    return type === 'cash' ? 1 : type === 'transfer' ? 2 : type === 'qris' ? 3 : 4;
  };

  const getMethodActive = (type: PaymentType) => {
    const codeTarget =
      type === 'cash'
        ? 'CASH'
        : type === 'transfer'
        ? 'TRANSFER'
        : type === 'qris'
        ? 'QRIS'
        : 'TEMPO';
    const typeTarget =
      type === 'cash'
        ? 'cash'
        : type === 'transfer'
        ? 'bank_transfer'
        : type === 'qris'
        ? 'qr'
        : 'credit_tempo';
    return paymentMethods.some(
      (m) => m.code?.toUpperCase() === codeTarget || m.type === typeTarget
    );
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

  // Kalkulasi Single vs Split
  const totalPaid = paymentMode === 'single' ? tenderAmount : splitAmount1 + splitAmount2;
  const changeAmount = totalPaid - grandTotal;
  const isExactOrMore = totalPaid >= grandTotal;

  const handleQuickCash = (amount: number) => {
    if (paymentMode === 'single') {
      setTenderAmount((prev) => prev + amount);
    } else {
      setSplitAmount1((prev) => prev + amount);
      setSplitAmount2(Math.max(0, grandTotal - (splitAmount1 + amount)));
    }
  };

  const handleExactCash = () => {
    if (paymentMode === 'single') {
      setTenderAmount(grandTotal);
    } else {
      setSplitAmount1(grandTotal - splitAmount2);
    }
  };

  const handleProcessPayment = async () => {
    if (isSubmitting || submitLockRef.current) return;

    if (recipientMode === 'required' && !recipientName.trim()) {
      setErrorMessage('Penerima barang wajib dipilih atau diisi sebelum menyelesaikan transaksi.');
      return;
    }

    const usesTempo =
      (paymentMode === 'single' && selectedMethod === 'tempo') ||
      (paymentMode === 'split' && (splitMethod1 === 'tempo' || splitMethod2 === 'tempo'));

    if (usesTempo && !customerId) {
      setErrorMessage('Pembayaran Tempo wajib memilih Pelanggan / Reseller terdaftar terlebih dahulu.');
      return;
    }

    if (paymentMode === 'single' && selectedMethod === 'cash' && tenderAmount < remainingDue) {
      setErrorMessage('Nominal uang tunai kurang dari sisa tagihan.');
      return;
    }

    if (paymentMode === 'split' && splitAmount1 + splitAmount2 < remainingDue) {
      setErrorMessage('Total kombinasi pembayaran split masih kurang dari sisa tagihan.');
      return;
    }

    if (availableWarehouses.length > 1 && !activeWarehouseId) {
      setErrorMessage('Pilih gudang pengambilan stok terlebih dahulu sebelum menyelesaikan transaksi.');
      return;
    }

    submitLockRef.current = true;
    setIsSubmitting(true);
    setErrorMessage(null);

    if (!attemptUuidRef.current) {
      attemptUuidRef.current = uuidv4();
    }
    const offlineSaleId = attemptUuidRef.current;
    const paymentsList =
      remainingDue <= 0
        ? []
        : paymentMode === 'single'
        ? [
            {
              payment_method_id: getMethodId(selectedMethod),
              tender_amount: selectedMethod === 'cash' ? tenderAmount : remainingDue,
              is_tempo: selectedMethod === 'tempo',
            },
          ]
        : [
            {
              payment_method_id: getMethodId(splitMethod1),
              tender_amount: splitAmount1,
              is_tempo: splitMethod1 === 'tempo',
            },
            {
              payment_method_id: getMethodId(splitMethod2),
              tender_amount: splitAmount2,
              is_tempo: splitMethod2 === 'tempo',
            },
          ];

    const tierDiscount = getTierDiscountAmount();
    const cartSubtotal = Math.max(1, getSubtotal());

    const effectiveOrderType = enableDineInTakeaway ? orderType || 'pos' : 'pos';
    const effectiveTable =
      enableDineInTakeaway && enableTableManagement && effectiveOrderType === 'dine_in'
        ? selectedTable
        : null;

    const payload = {
      offline_sale_id: offlineSaleId,
      offline_sale_uuid: offlineSaleId,
      ...(activeBranchId && activeBranchId > 0 ? { branch_id: activeBranchId } : {}),
      ...(activeWarehouseId && activeWarehouseId > 0 ? { warehouse_id: activeWarehouseId } : {}),
      cashier_shift_id: activeShift ? activeShift.id : undefined,
      customer_id: customerId || undefined,
      recipient_id: recipientMode !== 'off' ? recipientId || undefined : undefined,
      recipient_name: recipientMode !== 'off' ? recipientName || undefined : undefined,
      recipient_phone: recipientMode !== 'off' ? recipientPhone || undefined : undefined,
      recipient_notes: recipientMode !== 'off' ? recipientNotes || undefined : undefined,
      redeem_points: redeemedPoints > 0 ? redeemedPoints : undefined,
      redeem_store_credit: appliedStoreCredit > 0 ? appliedStoreCredit : undefined,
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
      payments: paymentsList,
      notes: [
        effectiveTable
          ? `Dine-In ${effectiveTable.table_number} (${effectiveTable.section}) - Tamu: ${customerName}`
          : paymentMode === 'single'
          ? `Transaksi POS - Metode: ${selectedMethod.toUpperCase()}`
          : `Transaksi POS - Split Payment (${splitMethod1.toUpperCase()} + ${splitMethod2.toUpperCase()})`,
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
      let receivableInfo: any = null;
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
          if (sale?.receivable) {
            receivableInfo = sale.receivable;
          }
        } catch (onlineErr: any) {
          // Hanya jika murni kesalahan koneksi jaringan (HTTP 4xx/5xx bukan kegagalan jaringan)
          if (isNetworkRequestError(onlineErr)) {
            console.warn('[PaymentModal] Jaringan offline/terputus, menyimpan transaksi ke antrean lokal:', onlineErr);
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
            const serverMsg = onlineErr?.message || 'Transaksi checkout ditolak oleh server.';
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
          : getTotalDiscounts() + pointsDiscount;
      const finalTax = serverSale?.tax_amount != null ? Number(serverSale.tax_amount) : getTaxAmount();
      const finalRounding =
        serverSale?.rounding_amount != null ? Number(serverSale.rounding_amount) : getRoundingAmount();

      const fallbackPaidAmount =
        paymentMode === 'single'
          ? selectedMethod === 'tempo'
            ? 0
            : selectedMethod === 'cash'
            ? tenderAmount
            : finalGrandTotal
          : (splitMethod1 === 'tempo' ? 0 : splitAmount1) +
            (splitMethod2 === 'tempo' ? 0 : splitAmount2);
      const actualPaidAmount =
        serverSale?.paid_amount != null && !usesTempo
          ? Number(serverSale.paid_amount)
          : fallbackPaidAmount;
      const actualChangeAmount =
        serverSale?.change_amount != null
          ? Number(serverSale.change_amount)
          : Math.max(0, actualPaidAmount - finalGrandTotal);
      const tempoDebtAmount = usesTempo ? Math.max(0, finalGrandTotal - actualPaidAmount) : 0;

      // Simpan data sale untuk cetak struk
      setLastSale({
        invoice_number: invoiceNumber,
        sale_date: saleDate,
        items: cart,
        subtotal: serverSale?.subtotal != null ? Number(serverSale.subtotal) : getSubtotal(),
        discount: finalDiscount,
        points_discount: pointsDiscount,
        points_redeemed: redeemedPoints,
        tax: finalTax,
        tax_enabled: getEffectiveTaxConfig().taxEnabled || finalTax > 0,
        tax_label: getEffectiveTaxConfig().taxLabel,
        rounding: finalRounding,
        rounding_label: getEffectiveTaxConfig().roundingLabel,
        grand_total: finalGrandTotal,
        paid_amount: actualPaidAmount,
        change_amount: actualChangeAmount,
        is_tempo: usesTempo,
        tempo_debt_amount: tempoDebtAmount,
        receivable: receivableInfo,
        recipient_name: recipientMode !== 'off' ? recipientName || undefined : undefined,
        recipient_phone: recipientMode !== 'off' ? recipientPhone || undefined : undefined,
        recipient_notes: recipientMode !== 'off' ? recipientNotes || undefined : undefined,
        order_note: orderNote || undefined,
        payment_method:
          paymentMode === 'single'
            ? selectedMethod.toUpperCase()
            : `SPLIT (${splitMethod1.toUpperCase()} Rp ${splitAmount1.toLocaleString('id-ID')} + ${splitMethod2.toUpperCase()} Rp ${splitAmount2.toLocaleString('id-ID')})`,
        cashier_name: resolvedCashierName,
        customer_name: customerName,
        customer_phone: customerPhone || undefined,
        order_type: effectiveOrderType,
        table_number: effectiveTable ? effectiveTable.table_number : undefined,
      });

      if (selectedTable) {
        setSelectedTable(null);
      }
      attemptUuidRef.current = null;
      clearCart();
      setIsPaymentModalOpen(false);
      setIsReceiptModalOpen(true);
    } catch (err: any) {
      setErrorMessage(err.message || 'Gagal memproses pembayaran transaksi.');
    } finally {
      submitLockRef.current = false;
      setIsSubmitting(false);
    }
  };

  return (
    <div className="fixed inset-0 z-50 flex items-end md:items-center justify-center bg-slate-900/60 backdrop-blur-xs p-0 md:p-4 animate-fade-in">
      <div className="bg-white rounded-t-3xl md:rounded-3xl shadow-2xl w-full max-w-lg overflow-hidden flex flex-col max-h-[92dvh] md:max-h-[90vh]">
        {/* Modal Header */}
        <div className="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50">
          <div>
            <h3 className="text-base font-extrabold text-slate-800">Pembayaran Kasir POS</h3>
            <p className="text-xs text-slate-500">
              {isSimpleMode
                ? 'Pilih metode pembayaran yang digunakan'
                : 'Pilih metode bayar tunggal atau kombinasi (Split)'}
            </p>
          </div>
          <button
            onClick={() => setIsPaymentModalOpen(false)}
            className="w-8 h-8 rounded-full hover:bg-slate-200 text-slate-400 hover:text-slate-600 flex items-center justify-center transition-colors cursor-pointer"
          >
            <X className="w-4 h-4" />
          </button>
        </div>

        {/* Modal Body */}
        <div className="p-6 overflow-y-auto space-y-5">
          {/* Total Tagihan Banner */}
          <div className="bg-teal-50 border border-teal-200 rounded-2xl p-4 flex items-center justify-between">
            <div>
              <p className="text-xs font-semibold text-teal-800 uppercase tracking-wider">
                Total Tagihan Belanja
              </p>
              <h2 className="text-2xl font-black text-teal-900 mt-0.5 tabular-nums">
                Rp {grandTotal.toLocaleString('id-ID')}
              </h2>
            </div>
            {!window.navigator.onLine && (
              <span className="flex items-center space-x-1 text-[11px] font-bold bg-amber-100 text-amber-800 px-2.5 py-1 rounded-full border border-amber-300">
                <WifiOff className="w-3.5 h-3.5" />
                <span>Mode Offline</span>
              </span>
            )}
          </div>

          {/* Pemilih Gudang Aktif Cabang (hanya tampil bila > 1 gudang aktif yang dapat diakses) */}
          {availableWarehouses.length > 1 && (
            <div className="bg-slate-50 border border-slate-200 rounded-2xl p-3.5">
              <label className="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                Gudang Pengambilan Stok
              </label>
              <select
                value={activeWarehouseId ?? ''}
                onChange={(e) => setActiveWarehouseId(e.target.value ? Number(e.target.value) : null)}
                className="w-full h-10 px-3 rounded-xl border border-slate-300 bg-white text-sm font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-teal-500/30 focus:border-teal-600"
              >
                <option value="">-- Pilih Gudang --</option>
                {availableWarehouses.map((wh) => (
                  <option key={wh.id} value={wh.id}>
                    {wh.name} ({wh.warehouse_code}){wh.is_default ? ' — Default' : ''}
                  </option>
                ))}
              </select>
            </div>
          )}

          {/* Mode Switcher: Single vs Split Payment */}
          {!isSimpleMode ? (
            <div className="flex bg-slate-100 p-1 rounded-2xl border border-slate-200">
              <button
                type="button"
                onClick={() => handleToggleSplit('single')}
                className={`flex-1 py-2 text-xs font-bold rounded-xl transition-all cursor-pointer ${
                  paymentMode === 'single'
                    ? 'bg-white text-teal-900 shadow-xs'
                    : 'text-slate-600 hover:text-slate-900'
                }`}
              >
                1 Metode Bayar
              </button>
              <button
                type="button"
                onClick={() => handleToggleSplit('split')}
                className={`flex-1 py-2 text-xs font-bold rounded-xl transition-all cursor-pointer flex items-center justify-center space-x-1.5 ${
                  paymentMode === 'split'
                    ? 'bg-teal-600 text-white shadow-xs'
                    : 'text-slate-600 hover:text-slate-900'
                }`}
              >
                <span>Split Payment (2 Metode)</span>
              </button>
            </div>
          ) : paymentMode === 'split' ? (
            <div className="flex items-center justify-between bg-slate-50 border border-slate-200 px-3.5 py-2 rounded-xl text-xs">
              <span className="font-bold text-slate-700">Pembayaran 2 Metode (Split)</span>
              <button
                type="button"
                onClick={() => handleToggleSplit('single')}
                className="font-bold text-[#0D9488] hover:underline cursor-pointer"
              >
                Kembali ke 1 Metode
              </button>
            </div>
          ) : null}

          {errorMessage && (
            <div className="p-3 bg-rose-50 border border-rose-200 rounded-xl flex items-center space-x-2 text-xs text-rose-700 animate-shake">
              <AlertCircle className="w-4 h-4 text-rose-500 shrink-0" />
              <span>{errorMessage}</span>
            </div>
          )}

          {maxUsableStoreCredit > 0 && (
            <div className="p-3.5 rounded-xl bg-teal-50/70 border border-teal-200 space-y-2">
              <div className="flex items-center justify-between">
                <label className="flex items-center gap-2 text-xs font-bold text-teal-900 cursor-pointer">
                  <input
                    type="checkbox"
                    checked={useStoreCredit}
                    onChange={(e) => {
                      const checked = e.target.checked;
                      setUseStoreCredit(checked);
                      setStoreCreditAmount(checked ? maxUsableStoreCredit : 0);
                    }}
                    className="rounded text-teal-600 focus:ring-teal-500"
                  />
                  <span>Gunakan Store Credit Pelanggan</span>
                </label>
                <span className="text-xs font-bold text-teal-700 tabular-nums">
                  Saldo: Rp {customerStoreCredit.toLocaleString('id-ID')}
                </span>
              </div>
              {useStoreCredit && (
                <div className="flex items-center justify-between gap-3 pt-1">
                  <input
                    type="number"
                    min="0"
                    max={maxUsableStoreCredit}
                    value={storeCreditAmount}
                    onChange={(e) =>
                      setStoreCreditAmount(Math.min(maxUsableStoreCredit, Math.max(0, Number(e.target.value) || 0)))
                    }
                    className="w-44 px-3 py-1.5 text-xs border border-teal-300 rounded-lg bg-white tabular-nums font-semibold"
                  />
                  <span className="text-xs text-teal-800 tabular-nums">
                    Sisa Tagihan: <strong>Rp {remainingDue.toLocaleString('id-ID')}</strong>
                  </span>
                </div>
              )}
            </div>
          )}

          {/* 1. SINGLE PAYMENT MODE */}
          {paymentMode === 'single' ? (
            <div className="space-y-4">
              <div>
                <div className="flex items-center justify-between mb-2">
                  <label className="text-xs font-bold text-slate-600 uppercase tracking-wider">
                    Pilih Metode Pembayaran:
                  </label>
                  {isSimpleMode && (
                    <button
                      type="button"
                      onClick={() => handleToggleSplit('split')}
                      className="text-[11px] font-bold text-slate-500 hover:text-[#0D9488] cursor-pointer"
                    >
                      + Kombinasi 2 Metode
                    </button>
                  )}
                </div>
                <div className="grid grid-cols-3 gap-2.5">
                  {getMethodActive('cash') && (
                    <button
                      type="button"
                      onClick={() => {
                        setSelectedMethod('cash');
                        setTenderAmount(0);
                      }}
                      className={`p-3 rounded-xl border min-h-[68px] flex flex-col items-center justify-center space-y-1.5 transition-all cursor-pointer ${
                        selectedMethod === 'cash'
                          ? 'border-teal-600 bg-teal-50 text-teal-800 font-bold shadow-xs'
                          : 'border-slate-200 hover:border-slate-300 text-slate-600'
                      }`}
                    >
                      <Banknote className="w-5 h-5 text-teal-600" />
                      <span className="text-xs">Uang Tunai</span>
                    </button>
                  )}

                  {getMethodActive('transfer') && (
                    <button
                      type="button"
                      onClick={() => {
                        setSelectedMethod('transfer');
                        setTenderAmount(grandTotal);
                      }}
                      className={`p-3 rounded-xl border min-h-[68px] flex flex-col items-center justify-center space-y-1.5 transition-all cursor-pointer ${
                        selectedMethod === 'transfer'
                          ? 'border-teal-600 bg-teal-50 text-teal-800 font-bold shadow-xs'
                          : 'border-slate-200 hover:border-slate-300 text-slate-600'
                      }`}
                    >
                      <CreditCard className="w-5 h-5 text-blue-600" />
                      <span className="text-xs">Transfer Bank</span>
                    </button>
                  )}

                  {getMethodActive('qris') && (
                    <button
                      type="button"
                      onClick={() => {
                        setSelectedMethod('qris');
                        setTenderAmount(grandTotal);
                      }}
                      className={`p-3 rounded-xl border min-h-[68px] flex flex-col items-center justify-center space-y-1.5 transition-all cursor-pointer ${
                        selectedMethod === 'qris'
                          ? 'border-teal-600 bg-teal-50 text-teal-800 font-bold shadow-xs'
                          : 'border-slate-200 hover:border-slate-300 text-slate-600'
                      }`}
                    >
                      <QrCode className="w-5 h-5 text-purple-600" />
                      <span className="text-xs">QRIS Instan</span>
                    </button>
                  )}
                </div>
              </div>

              {selectedMethod === 'cash' && (
                <div className="space-y-4">
                  <div>
                    <label className="text-xs font-semibold text-slate-700 block mb-1">
                      Nominal Uang Diterima (Rp)
                    </label>
                    <div className="relative">
                      <span className="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 font-semibold text-sm">
                        Rp
                      </span>
                      <FormattedNumberInput
                        value={tenderAmount}
                        onChange={(val) => setTenderAmount(val)}
                        min={0}
                        placeholder="0"
                        className="w-full pl-10 pr-4 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-lg font-bold text-slate-800 tabular-nums focus:outline-none focus:ring-2 focus:ring-teal-500 focus:bg-white"
                        autoFocus
                      />
                    </div>
                  </div>

                  {/* Quick Cash Buttons */}
                  <div className="grid grid-cols-5 gap-1.5">
                    <button
                      type="button"
                      onClick={handleExactCash}
                      className="py-3 px-1.5 bg-slate-100 hover:bg-slate-200 active:bg-slate-300 text-slate-800 rounded-xl text-[11px] font-black transition-colors cursor-pointer min-h-[44px] flex items-center justify-center border border-slate-200 whitespace-nowrap"
                    >
                      Uang Pas
                    </button>
                    <button
                      type="button"
                      onClick={() => handleQuickCash(10000)}
                      className="py-3 px-1.5 bg-slate-100 hover:bg-slate-200 active:bg-slate-300 text-slate-800 rounded-xl text-[11px] font-black transition-colors cursor-pointer min-h-[44px] flex items-center justify-center border border-slate-200 tabular-nums whitespace-nowrap"
                    >
                      +10.000
                    </button>
                    <button
                      type="button"
                      onClick={() => handleQuickCash(20000)}
                      className="py-3 px-1.5 bg-slate-100 hover:bg-slate-200 active:bg-slate-300 text-slate-800 rounded-xl text-[11px] font-black transition-colors cursor-pointer min-h-[44px] flex items-center justify-center border border-slate-200 tabular-nums whitespace-nowrap"
                    >
                      +20.000
                    </button>
                    <button
                      type="button"
                      onClick={() => handleQuickCash(50000)}
                      className="py-3 px-1.5 bg-slate-100 hover:bg-slate-200 active:bg-slate-300 text-slate-800 rounded-xl text-[11px] font-black transition-colors cursor-pointer min-h-[44px] flex items-center justify-center border border-slate-200 tabular-nums whitespace-nowrap"
                    >
                      +50.000
                    </button>
                    <button
                      type="button"
                      onClick={() => handleQuickCash(100000)}
                      className="py-3 px-1.5 bg-slate-100 hover:bg-slate-200 active:bg-slate-300 text-slate-800 rounded-xl text-[11px] font-black transition-colors cursor-pointer min-h-[44px] flex items-center justify-center border border-slate-200 tabular-nums whitespace-nowrap"
                    >
                      +100.000
                    </button>
                  </div>
                </div>
              )}
            </div>
          ) : (
            /* 2. SPLIT PAYMENT MODE */
            <div className="space-y-4">
              <div className="p-3 bg-amber-50 border border-amber-200 rounded-xl text-xs text-amber-900">
                <p className="font-bold">Mode Split Payment Aktif</p>
                <p className="mt-0.5 text-[11px] text-amber-800">
                  Kombinasikan dua metode bayar (misal: Tunai + QRIS atau Tunai + Transfer).
                </p>
              </div>

              {/* Bagian Pembayaran 1 */}
              <div className="p-4 bg-slate-50 border border-slate-200 rounded-2xl space-y-3">
                <div className="flex items-center justify-between">
                  <span className="text-xs font-black text-slate-700 uppercase tracking-wide">
                    1. Pembayaran Pertama
                  </span>
                  <select
                    value={splitMethod1}
                    onChange={(e) => setSplitMethod1(e.target.value as PaymentType)}
                    className="px-2.5 py-1 bg-white border border-slate-300 rounded-lg text-xs font-bold text-slate-800 focus:outline-none focus:ring-1 focus:ring-teal-500"
                  >
                    <option value="cash">Uang Tunai</option>
                    <option value="transfer">Transfer Bank BCA</option>
                    <option value="qris">QRIS Instan</option>
                  </select>
                </div>

                <div className="relative">
                  <span className="absolute inset-y-0 left-0 pl-3 flex items-center text-slate-400 font-bold text-xs">
                    Rp
                  </span>
                  <FormattedNumberInput
                    value={splitAmount1}
                    onChange={(val) => {
                      setSplitAmount1(val);
                      setSplitAmount2(Math.max(0, grandTotal - val));
                    }}
                    min={0}
                    placeholder="0"
                    className="w-full pl-9 pr-3 py-2 bg-white border border-slate-300 rounded-xl text-sm font-bold text-slate-900 focus:ring-2 focus:ring-teal-500 outline-none"
                  />
                </div>
              </div>

              {/* Bagian Pembayaran 2 */}
              <div className="p-4 bg-slate-50 border border-slate-200 rounded-2xl space-y-3">
                <div className="flex items-center justify-between">
                  <span className="text-xs font-black text-slate-700 uppercase tracking-wide">
                    2. Pembayaran Kedua
                  </span>
                  <select
                    value={splitMethod2}
                    onChange={(e) => setSplitMethod2(e.target.value as PaymentType)}
                    className="px-2.5 py-1 bg-white border border-slate-300 rounded-lg text-xs font-bold text-slate-800 focus:outline-none focus:ring-1 focus:ring-teal-500"
                  >
                    <option value="qris">QRIS Instan</option>
                    <option value="transfer">Transfer Bank BCA</option>
                    <option value="cash">Uang Tunai</option>
                    <option value="tempo">Tempo / Nota Piutang</option>
                  </select>
                </div>

                <div className="relative">
                  <span className="absolute inset-y-0 left-0 pl-3 flex items-center text-slate-400 font-bold text-xs">
                    Rp
                  </span>
                  <FormattedNumberInput
                    value={splitAmount2}
                    onChange={(val) => setSplitAmount2(val)}
                    min={0}
                    placeholder="0"
                    className="w-full pl-9 pr-3 py-2 bg-white border border-slate-300 rounded-xl text-sm font-bold text-slate-900 focus:ring-2 focus:ring-teal-500 outline-none"
                  />
                </div>
              </div>

              {/* Quick Split Buttons */}
              <div className="flex gap-2 text-xs">
                <button
                  type="button"
                  onClick={() => {
                    const half = Math.floor(grandTotal / 2);
                    setSplitAmount1(half);
                    setSplitAmount2(grandTotal - half);
                  }}
                  className="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-lg transition-colors cursor-pointer"
                >
                  Bagi Dua Rata (50:50)
                </button>
                <button
                  type="button"
                  onClick={() => {
                    setSplitAmount1(grandTotal - splitAmount2);
                  }}
                  className="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-lg transition-colors cursor-pointer"
                >
                  Genapkan Sisa
                </button>
              </div>
            </div>
          )}

          {/* Status Kembalian & Selisih Box */}
          <div
            className={`p-3.5 rounded-2xl border flex items-center justify-between ${
              isExactOrMore
                ? 'bg-teal-50/70 border-teal-200 text-teal-900'
                : 'bg-rose-50/70 border-rose-200 text-rose-900'
            }`}
          >
            <div className="flex items-center space-x-2">
              <CheckCircle2
                className={`w-4 h-4 ${isExactOrMore ? 'text-teal-600' : 'text-rose-500'}`}
              />
              <span className="text-xs font-bold">
                {isExactOrMore ? 'Kembalian Pelanggan' : 'Uang Kurang'}
              </span>
            </div>
            <span className="text-base font-black tabular-nums">
              Rp {Math.abs(changeAmount).toLocaleString('id-ID')}
            </span>
          </div>
        </div>

        {/* Modal Footer */}
        <div className="p-4 bg-slate-50 border-t border-slate-100 flex items-center justify-end space-x-3">
          <button
            type="button"
            onClick={() => setIsPaymentModalOpen(false)}
            className="min-h-[48px] px-4 py-2.5 border border-slate-300 text-slate-700 hover:bg-slate-100 rounded-xl text-xs font-semibold transition-colors cursor-pointer"
          >
            Batal
          </button>

          <button
            type="button"
            onClick={handleProcessPayment}
            disabled={isSubmitting || !isExactOrMore}
            className="min-h-[48px] px-5 py-2.5 bg-teal-600 hover:bg-teal-700 disabled:opacity-50 text-white rounded-xl text-xs font-bold shadow-md shadow-teal-600/20 flex items-center space-x-2 transition-all cursor-pointer"
          >
            {isSubmitting ? (
              <>
                <Loader2 className="w-4 h-4 animate-spin" />
                <span>Memproses...</span>
              </>
            ) : (
              <>
                <span>Selesaikan Transaksi & Cetak</span>
                <ArrowRight className="w-4 h-4" />
              </>
            )}
          </button>
        </div>
      </div>
    </div>
  );
};
