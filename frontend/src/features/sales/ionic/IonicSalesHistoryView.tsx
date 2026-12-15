import React, { useCallback, useEffect, useMemo, useState } from 'react';
import {
  IonButton,
  IonButtons,
  IonContent,
  IonHeader,
  IonIcon,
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
import {
  addOutline,
  checkmarkCircleOutline,
  closeOutline,
  documentTextOutline,
  downloadOutline,
  filterOutline,
  printOutline,
  removeOutline,
  returnUpBackOutline,
  shareSocialOutline,
} from 'ionicons/icons';
import { apiClient } from '../../../services/api/apiClient';
import { posService } from '../../../services/api/posService';
import {
  getCachedStoreSettings,
  getEffectiveStoreInfo,
  getEffectiveTaxConfig,
  storeSettingsService,
  type StoreBranch,
} from '../../../services/api/storeSettingsService';
import { useExperience } from '../../../hooks/useExperience';
import { usePosStore } from '../../../stores/usePosStore';
import { getEffectiveRecipientMode } from '../../../utils/crmSettings';
import { getUserStorageKey } from '../../../utils/ecosystem';
import { normalizeUserRole } from '../../../utils/navigation';
import {
  extractCleanOrderNote,
  generateReceiptImageBlob,
  type ReceiptImagePayload,
} from '../../../utils/receiptImageGenerator';
import { openDownloadableInvoiceA4 } from '../../../utils/invoiceGenerator';
import { escapeHtml } from '../../../utils/htmlEscape';

const toLocalYmd = (d: Date): string => {
  const year = d.getFullYear();
  const month = String(d.getMonth() + 1).padStart(2, '0');
  const day = String(d.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
};

const resolvePaymentLabel = (sale: any): string => {
  const method =
    sale.payment_method ||
    sale.paymentAllocations?.[0]?.payment?.paymentMethod?.name ||
    sale.payment_allocations?.[0]?.payment?.payment_method?.name ||
    '';
  return String(method || '').trim() || 'Tunai';
};

/**
 * Daftar Transaksi & Retur Penjualan versi Ionic untuk HP & Tablet.
 * Mendukung default filter Hari Ini, pembatasan role kasir oleh backend,
 * serta aksi Detail: Cetak Ulang Struk, Cetak Faktur A4, Unduh Struk PNG, dan Retur Transaksi.
 */
export const IonicSalesHistoryView: React.FC = () => {
  const { activeBranchId } = usePosStore();
  const { mode: experienceMode } = useExperience();
  const isSimpleMode = experienceMode === 'simple';

  const { currentUserRole, currentUserName } = useMemo(() => {
    try {
      const raw = localStorage.getItem(getUserStorageKey());
      const parsed = raw ? JSON.parse(raw) : null;
      return {
        currentUserRole: normalizeUserRole(parsed?.role, parsed?.email),
        currentUserName: String(parsed?.name || 'Kasir'),
      };
    } catch {
      return { currentUserRole: 'cashier' as const, currentUserName: 'Kasir' };
    }
  }, []);

  const isSupervisorOrAbove = ['owner', 'admin', 'supervisor', 'super_admin'].includes(
    currentUserRole
  );
  const isOwnerOrSuperAdmin =
    currentUserRole === 'owner' || currentUserRole === 'super_admin';

  const [branches, setBranches] = useState<StoreBranch[]>(
    () => getCachedStoreSettings()?.branches || []
  );
  const [cashierOptions, setCashierOptions] = useState<Array<{ id: number; name: string }>>([]);

  const [subTab, setSubTab] = useState<'sales' | 'returns'>('sales');
  const [sales, setSales] = useState<any[]>([]);
  const [returnsList, setReturnsList] = useState<any[]>([]);
  const [searchQuery, setSearchQuery] = useState('');
  const [toastMsg, setToastMsg] = useState<string | null>(null);

  // Filter States (default: Hari Ini)
  const [isFilterModalOpen, setIsFilterModalOpen] = useState(false);
  const [datePreset, setDatePreset] = useState<'all' | 'today' | 'last7' | 'custom'>('today');
  const [startDate, setStartDate] = useState('');
  const [endDate, setEndDate] = useState('');
  const [branchFilter, setBranchFilter] = useState<string>(() =>
    isOwnerOrSuperAdmin ? 'all' : activeBranchId > 0 ? String(activeBranchId) : 'all'
  );
  const [cashierFilter, setCashierFilter] = useState<string>('all');
  const [statusFilter, setStatusFilter] = useState<string>('all');
  const [paymentFilter, setPaymentFilter] = useState<string>('all');

  const [isLoading, setIsLoading] = useState(true);
  const [selectedSale, setSelectedSale] = useState<any | null>(null);
  const [isDownloadingPng, setIsDownloadingPng] = useState(false);
  const [isSharingPng, setIsSharingPng] = useState(false);

  // Return Modal State
  const [isReturnModalOpen, setIsReturnModalOpen] = useState(false);
  const [isLoadingReturn, setIsLoadingReturn] = useState(false);
  const [returnLookupData, setReturnLookupData] = useState<any | null>(null);
  const [returnQuantities, setReturnQuantities] = useState<Record<number, number>>({});
  const [refundMethod, setRefundMethod] = useState<'cash' | 'bank_transfer' | 'store_credit'>('cash');
  const [generalReason, setGeneralReason] = useState('Barang cacat / komplain pelanggan');
  const [returnError, setReturnError] = useState<string | null>(null);
  const [isSubmittingReturn, setIsSubmittingReturn] = useState(false);

  const showToast = (msg: string) => {
    setToastMsg(msg);
    window.setTimeout(() => setToastMsg(null), 4000);
  };

  useEffect(() => {
    if (isSimpleMode && subTab === 'returns') {
      setSubTab('sales');
    }
  }, [isSimpleMode, subTab]);

  useEffect(() => {
    storeSettingsService
      .getAll()
      .then((res) => {
        if (Array.isArray(res?.branches)) {
          setBranches(res.branches);
        }
        if (isSupervisorOrAbove && Array.isArray(res?.employees)) {
          const opts = res.employees
            .filter((emp: any) => emp && emp.id && emp.name)
            .map((emp: any) => ({ id: Number(emp.id), name: String(emp.name) }));
          setCashierOptions(opts);
        }
      })
      .catch(() => {});
  }, [isSupervisorOrAbove]);

  const loadData = useCallback(async () => {
    try {
      const params: Record<string, any> = {};
      if (isSupervisorOrAbove) {
        if (branchFilter === 'all') {
          params.branch_id = 'all';
        } else if (branchFilter && Number(branchFilter) > 0) {
          params.branch_id = branchFilter;
        } else if (activeBranchId && activeBranchId > 0) {
          params.branch_id = String(activeBranchId);
        }
        if (cashierFilter !== 'all' && Number(cashierFilter) > 0) {
          params.cashier_id = cashierFilter;
        }
      } else if (activeBranchId && activeBranchId > 0) {
        params.branch_id = String(activeBranchId);
      }

      if (datePreset === 'today') {
        const today = toLocalYmd(new Date());
        params.start_date = today;
        params.end_date = today;
      } else if (datePreset === 'last7') {
        const end = new Date();
        const start = new Date();
        start.setDate(end.getDate() - 6);
        params.start_date = toLocalYmd(start);
        params.end_date = toLocalYmd(end);
      } else if (datePreset === 'custom') {
        if (startDate) params.start_date = startDate;
        if (endDate) params.end_date = endDate;
      }

      const [salesRes, returnsRes] = await Promise.all([
        apiClient.get('/pos/history', { params }).catch(() => null),
        !isSimpleMode ? posService.getSalesReturns().catch(() => []) : Promise.resolve([]),
      ]);
      const rows = Array.isArray((salesRes as any)?.data)
        ? (salesRes as any).data
        : Array.isArray(salesRes)
        ? (salesRes as any)
        : [];
      setSales(rows);
      setReturnsList(Array.isArray(returnsRes) ? returnsRes : []);
    } finally {
      setIsLoading(false);
    }
  }, [
    activeBranchId,
    branchFilter,
    cashierFilter,
    datePreset,
    endDate,
    isSimpleMode,
    isSupervisorOrAbove,
    startDate,
  ]);

  useEffect(() => {
    setIsLoading(true);
    void loadData();
  }, [loadData]);

  const handleRefresh = async (event: CustomEvent) => {
    await loadData();
    event.detail.complete();
  };

  const activeFilterCount = useMemo(() => {
    let count = 0;
    if (datePreset !== 'today') count++;
    if (
      isSupervisorOrAbove &&
      branchFilter !== (isOwnerOrSuperAdmin ? 'all' : String(activeBranchId || 'all'))
    ) {
      count++;
    }
    if (isSupervisorOrAbove && cashierFilter !== 'all') count++;
    if (statusFilter !== 'all') count++;
    if (paymentFilter !== 'all') count++;
    return count;
  }, [
    activeBranchId,
    branchFilter,
    cashierFilter,
    datePreset,
    isOwnerOrSuperAdmin,
    isSupervisorOrAbove,
    paymentFilter,
    statusFilter,
  ]);

  const resetFilters = () => {
    setDatePreset('today');
    setStartDate('');
    setEndDate('');
    setBranchFilter(
      isOwnerOrSuperAdmin ? 'all' : activeBranchId > 0 ? String(activeBranchId) : 'all'
    );
    setCashierFilter('all');
    setStatusFilter('all');
    setPaymentFilter('all');
  };

  const filteredSales = useMemo(() => {
    const q = searchQuery.toLowerCase().trim();
    return sales.filter((s) => {
      if (statusFilter !== 'all') {
        const payStat = String(s.payment_status || 'paid').toLowerCase();
        const orderStat = String(s.status || '').toLowerCase();
        if (statusFilter === 'void') {
          if (orderStat !== 'void' && orderStat !== 'cancelled' && payStat !== 'void') {
            return false;
          }
        } else if (statusFilter === 'unpaid') {
          if (payStat !== 'unpaid' && payStat !== 'partial' && payStat !== 'partially_paid') {
            return false;
          }
        } else if (payStat !== statusFilter) {
          return false;
        }
      }

      if (paymentFilter !== 'all') {
        const pm = resolvePaymentLabel(s).toLowerCase();
        if (paymentFilter === 'cash' && !pm.includes('tunai') && !pm.includes('cash')) return false;
        if (paymentFilter === 'qris' && !pm.includes('qris')) return false;
        if (paymentFilter === 'transfer' && !pm.includes('transfer') && !pm.includes('bank')) return false;
        if (paymentFilter === 'card' && !pm.includes('kartu') && !pm.includes('debit') && !pm.includes('kredit') && !pm.includes('edc')) return false;
        if (paymentFilter === 'credit' && !pm.includes('tempo') && !pm.includes('piutang') && !pm.includes('credit')) return false;
      }

      if (!q) return true;
      const cashierName = String(s.user?.name || s.cashier?.name || s.cashier_name || '').toLowerCase();
      return (
        String(s.invoice_number || '')
          .toLowerCase()
          .includes(q) ||
        String(s.customer?.name || s.customer_name || '')
          .toLowerCase()
          .includes(q) ||
        cashierName.includes(q)
      );
    });
  }, [paymentFilter, sales, searchQuery, statusFilter]);

  const filteredReturns = useMemo(() => {
    const q = searchQuery.toLowerCase().trim();
    if (!q) return returnsList;
    return returnsList.filter(
      (r) =>
        String(r.return_number || '')
          .toLowerCase()
          .includes(q) ||
        String(r.sale?.invoice_number || '')
          .toLowerCase()
          .includes(q)
    );
  }, [returnsList, searchQuery]);

  const buildReceiptPayload = (sale: any): ReceiptImagePayload => {
    const storeInfo = getEffectiveStoreInfo();
    const taxCfg = getEffectiveTaxConfig();
    const snap = sale.receipt_snapshot;
    const recipientActive = getEffectiveRecipientMode() !== 'off';
    const paymentStatus = String(sale.payment_status || 'paid').toLowerCase();
    const isTempo =
      Boolean(sale.receivable) ||
      paymentStatus === 'unpaid' ||
      paymentStatus === 'partially_paid' ||
      paymentStatus === 'partial';

    const items = Array.isArray(sale.items)
      ? sale.items.map((i: any) => ({
          product_name: i.product_name || i.variant?.product?.name || 'Produk',
          quantity: Number(i.quantity || 0),
          unit_price: Number(i.unit_price || 0),
          subtotal: Number(i.subtotal || 0),
        }))
      : [];

    const subtotal = Number(
      sale.subtotal ?? items.reduce((acc: number, it: any) => acc + it.subtotal, 0)
    );
    const grandTotal = Number(sale.grand_total || 0);
    const paidAmount = Number(sale.paid_amount ?? (isTempo ? 0 : grandTotal));
    const changeAmount = Number(sale.change_amount ?? Math.max(0, paidAmount - grandTotal));

    return {
      storeName: snap?.store_name || storeInfo.storeName,
      branchName: snap?.branch_name || storeInfo.branchName,
      slogan: snap ? snap.slogan ?? '' : storeInfo.slogan,
      storeAddress: snap ? snap.store_address ?? '' : storeInfo.storeAddress,
      storePhone: snap ? snap.store_phone ?? '' : storeInfo.storePhone,
      receiptFooter: snap?.receipt_footer || storeInfo.receiptFooter,
      isReprint: true,
      invoice_number: String(sale.invoice_number || `INV-${sale.id}`),
      sale_date: sale.sale_date || sale.created_at || new Date().toISOString(),
      cashier_name: sale.user?.name || sale.cashier?.name || sale.cashier_name || '-',
      customer_name: sale.customer?.name || sale.customer_name || 'Pelanggan Umum',
      recipient_name: recipientActive ? sale.recipient?.name || sale.recipient_name : undefined,
      recipient_phone: recipientActive ? sale.recipient?.phone || sale.recipient_phone : undefined,
      recipient_notes: recipientActive ? sale.recipient?.notes || sale.recipient_notes : undefined,
      order_note: extractCleanOrderNote(sale.notes || sale.order_note || ''),
      order_type: sale.order_type || 'dine_in',
      payment_method: resolvePaymentLabel(sale),
      items,
      subtotal,
      discount: Number(sale.discount_amount || 0),
      tax: Number(sale.tax_amount || 0),
      tax_enabled: taxCfg.taxEnabled || Number(sale.tax_amount || 0) > 0,
      tax_label: taxCfg.taxLabel,
      rounding: Number(sale.rounding_amount || 0),
      rounding_label: taxCfg.roundingLabel,
      grand_total: grandTotal,
      paid_amount: paidAmount,
      change_amount: changeAmount,
      is_tempo: isTempo,
      tempo_debt_amount: Math.max(0, grandTotal - paidAmount),
      receivable: sale.receivable || null,
    };
  };

  const handlePrintReceipt = (sale: any) => {
    const payload = buildReceiptPayload(sale);
    const recipientDisplay = [
      payload.recipient_name,
      payload.recipient_phone ? `(${payload.recipient_phone})` : '',
      payload.recipient_notes ? `- ${payload.recipient_notes}` : '',
    ]
      .filter(Boolean)
      .join(' ');
    const isTempo = Boolean(payload.is_tempo || payload.receivable);
    const remainingDebt = Number(
      payload.receivable?.remaining_amount ??
        payload.tempo_debt_amount ??
        Math.max(0, payload.grand_total - payload.paid_amount)
    );

    const printWindow = window.open('', '_blank', 'width=350,height=650');
    if (!printWindow) {
      showToast('Pop-up diblokir browser. Izinkan pop-up untuk mencetak struk.');
      return;
    }

    printWindow.document.write(`
      <html>
        <head>
          <title>Struk Cetak Ulang - ${escapeHtml(payload.invoice_number)}</title>
          <style>
            body { font-family: monospace; font-size: 11px; margin: 0; padding: 12px; width: 280px; color: #1e293b; }
            .center { text-align: center; }
            .divider { border-top: 1px dashed #cbd5e1; margin: 8px 0; }
            .row { display: flex; justify-content: space-between; gap: 8px; margin-bottom: 2px; }
            .bold { font-weight: bold; }
            .muted { color: #64748b; font-size: 10px; }
            .tempo-box { border: 1px solid #94a3b8; border-radius: 6px; padding: 6px; text-align: center; background: #fffbeb; margin-bottom: 8px; }
          </style>
        </head>
        <body>
          <div class="center bold" style="font-size: 14px;">${escapeHtml(payload.storeName.toUpperCase())}</div>
          <div class="center muted">${escapeHtml(payload.branchName)}</div>
          ${payload.slogan ? `<div class="center muted" style="font-style: italic;">${escapeHtml(payload.slogan)}</div>` : ''}
          ${payload.storeAddress ? `<div class="center muted" style="font-size: 9px;">${escapeHtml(payload.storeAddress)}</div>` : ''}
          ${payload.storePhone ? `<div class="center muted" style="font-size: 9px;">Telp/WA: ${escapeHtml(payload.storePhone)}</div>` : ''}
          <div class="center muted" style="font-weight: bold; margin-top: 2px;">CETAK ULANG NOTA (REPRINT)</div>
          <div class="divider"></div>
          <div class="row"><span>No. Faktur:</span><span class="bold">${escapeHtml(payload.invoice_number)}</span></div>
          <div class="row"><span>Waktu:</span><span>${escapeHtml(new Date(payload.sale_date).toLocaleString('id-ID'))}</span></div>
          <div class="row"><span>Kasir:</span><span>${escapeHtml(payload.cashier_name)}</span></div>
          <div class="row"><span>Metode:</span><span class="bold">${escapeHtml(payload.payment_method)}</span></div>
          ${payload.customer_name && payload.customer_name !== 'Pelanggan Umum' ? `<div class="row"><span>Pelanggan:</span><span class="bold">${escapeHtml(payload.customer_name)}</span></div>` : ''}
          ${recipientDisplay ? `<div class="row" style="color:#115e59;"><span>Penerima:</span><span class="bold" style="text-align:right;">${escapeHtml(recipientDisplay)}</span></div>` : ''}
          ${payload.order_note ? `<div class="row muted"><span>Catatan:</span><span style="text-align:right;">${escapeHtml(payload.order_note)}</span></div>` : ''}
          <div class="divider"></div>
          ${payload.items
            .map(
              (item: any) => `
            <div class="bold">${escapeHtml(item.product_name)}</div>
            <div class="row muted">
              <span>${escapeHtml(item.quantity)} x Rp ${item.unit_price.toLocaleString('id-ID')}</span>
              <span>Rp ${item.subtotal.toLocaleString('id-ID')}</span>
            </div>
          `
            )
            .join('')}
          <div class="divider"></div>
          <div class="row"><span>Subtotal:</span><span>Rp ${payload.subtotal.toLocaleString('id-ID')}</span></div>
          ${payload.discount && payload.discount > 0 ? `<div class="row" style="color:#dc2626;"><span>Diskon:</span><span>-Rp ${payload.discount.toLocaleString('id-ID')}</span></div>` : ''}
          ${payload.tax_enabled || Number(payload.tax || 0) > 0 ? `<div class="row"><span>${escapeHtml(payload.tax_label || 'PPN')}:</span><span>Rp ${(payload.tax || 0).toLocaleString('id-ID')}</span></div>` : ''}
          ${payload.rounding && payload.rounding !== 0 ? `<div class="row"><span>${escapeHtml(payload.rounding_label || 'Pembulatan')}:</span><span>Rp ${payload.rounding.toLocaleString('id-ID')}</span></div>` : ''}
          <div class="row bold" style="font-size: 13px; margin-top: 4px;"><span>TOTAL:</span><span>Rp ${payload.grand_total.toLocaleString('id-ID')}</span></div>
          <div class="row muted"><span>Dibayar:</span><span>Rp ${payload.paid_amount.toLocaleString('id-ID')}</span></div>
          ${payload.change_amount > 0 ? `<div class="row muted"><span>Kembalian:</span><span>Rp ${payload.change_amount.toLocaleString('id-ID')}</span></div>` : ''}
          ${isTempo && remainingDebt > 0 ? `<div class="tempo-box"><div class="bold">SISA PIUTANG: Rp ${remainingDebt.toLocaleString('id-ID')}</div></div>` : ''}
          <div class="divider"></div>
          <div class="center muted">${escapeHtml(payload.receiptFooter || 'Terima kasih telah berbelanja!')}</div>
          <div class="center" style="font-size: 9px; color: #94a3b8; margin-top: 4px;">Powered by SalamPOS</div>
        </body>
      </html>
    `);
    printWindow.document.close();
    printWindow.focus();
    printWindow.print();
    printWindow.close();
  };

  const handlePrintInvoiceA4 = (sale: any) => {
    const payload = buildReceiptPayload(sale);
    openDownloadableInvoiceA4({
      storeName: payload.storeName,
      branchName: payload.branchName,
      storeAddress: payload.storeAddress,
      storePhone: payload.storePhone,
      invoice_number: payload.invoice_number,
      sale_date: payload.sale_date,
      cashier_name: payload.cashier_name,
      customer_name: payload.customer_name,
      recipient_name: payload.recipient_name,
      recipient_phone: payload.recipient_phone,
      recipient_notes: payload.recipient_notes,
      order_note: payload.order_note,
      payment_method: payload.payment_method,
      payment_status: String(sale.payment_status || 'paid'),
      items: payload.items,
      subtotal: payload.subtotal,
      discount: payload.discount || 0,
      tax: payload.tax || 0,
      tax_enabled: payload.tax_enabled,
      tax_label: payload.tax_label,
      rounding: payload.rounding || 0,
      rounding_label: payload.rounding_label,
      grand_total: payload.grand_total,
      paid_amount: payload.paid_amount,
      change_amount: payload.change_amount,
      is_tempo: payload.is_tempo,
      receivable: payload.receivable,
    });
  };

  const handleDownloadPng = async (sale: any) => {
    if (isDownloadingPng) return;
    setIsDownloadingPng(true);
    try {
      const payload = buildReceiptPayload(sale);
      const blob = await generateReceiptImageBlob(payload);
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = `struk-${payload.invoice_number}.png`;
      a.click();
      URL.revokeObjectURL(url);
      showToast(`Struk ${payload.invoice_number}.png berhasil diunduh.`);
    } catch (err: any) {
      showToast(err?.message || 'Gagal mengunduh gambar struk.');
    } finally {
      setIsDownloadingPng(false);
    }
  };

  const handleSharePng = async (sale: any) => {
    if (isSharingPng) return;
    setIsSharingPng(true);
    try {
      const payload = buildReceiptPayload(sale);
      const blob = await generateReceiptImageBlob(payload);
      const file = new File([blob], `struk-${payload.invoice_number}.png`, { type: 'image/png' });

      if (
        typeof navigator !== 'undefined' &&
        typeof navigator.share === 'function' &&
        typeof navigator.canShare === 'function' &&
        navigator.canShare({ files: [file] })
      ) {
        await navigator.share({
          files: [file],
          title: `Struk ${payload.invoice_number}`,
        });
        return;
      }

      if (typeof ClipboardItem !== 'undefined' && navigator.clipboard?.write) {
        await navigator.clipboard.write([new ClipboardItem({ 'image/png': blob })]);
        showToast(`Gambar struk ${payload.invoice_number} (.PNG) disalin ke clipboard.`);
        return;
      }

      await handleDownloadPng(sale);
    } catch (err: any) {
      if (err?.name !== 'AbortError') {
        await handleDownloadPng(sale);
      }
    } finally {
      setIsSharingPng(false);
    }
  };

  const handleOpenReturnModal = async (sale: any) => {
    if (isLoadingReturn) return;
    setIsLoadingReturn(true);
    setReturnError(null);
    try {
      const data = await posService.lookupSaleForReturn(String(sale.invoice_number));
      if (data && Array.isArray(data.items)) {
        const initialQtys: Record<number, number> = {};
        data.items.forEach((item: any) => {
          initialQtys[item.sale_item_id] = 0;
        });
        setReturnLookupData(data);
        setReturnQuantities(initialQtys);
        setRefundMethod('cash');
        setGeneralReason('Barang cacat / komplain pelanggan');
        setIsReturnModalOpen(true);
      } else {
        showToast('Data item transaksi untuk retur tidak ditemukan.');
      }
    } catch (err: any) {
      showToast(err?.message || 'Gagal memuat data transaksi untuk retur.');
    } finally {
      setIsLoadingReturn(false);
    }
  };

  const totalRefundEstimate = useMemo(() => {
    if (!returnLookupData || !Array.isArray(returnLookupData.items)) return 0;
    return returnLookupData.items.reduce((sum: number, item: any) => {
      const qty = returnQuantities[item.sale_item_id] || 0;
      return sum + qty * Number(item.unit_price || 0);
    }, 0);
  }, [returnLookupData, returnQuantities]);

  const handleSubmitReturn = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!returnLookupData || isSubmittingReturn) return;

    const itemsToSubmit: Array<{ sale_item_id: number; quantity: number; return_reason?: string }> = [];
    returnLookupData.items.forEach((item: any) => {
      const qty = returnQuantities[item.sale_item_id] || 0;
      if (qty > 0) {
        itemsToSubmit.push({
          sale_item_id: item.sale_item_id,
          quantity: qty,
          return_reason: generalReason.trim() || 'Retur penjualan',
        });
      }
    });

    if (itemsToSubmit.length === 0) {
      setReturnError('Pilih minimal 1 barang dengan jumlah retur lebih dari 0.');
      return;
    }

    setIsSubmittingReturn(true);
    setReturnError(null);
    try {
      const res = await posService.processReturn({
        sale_id: returnLookupData.sale_id,
        refund_method: refundMethod,
        reason: generalReason.trim() || 'Retur penjualan',
        items: itemsToSubmit,
      });
      setIsReturnModalOpen(false);
      setSelectedSale(null);
      await loadData();
      showToast(`Retur ${res?.return_number || ''} berhasil diproses.`);
    } catch (err: any) {
      setReturnError(err?.message || 'Gagal memproses retur transaksi.');
    } finally {
      setIsSubmittingReturn(false);
    }
  };

  const datePresetLabel =
    datePreset === 'today'
      ? 'Hari Ini'
      : datePreset === 'last7'
      ? '7 Hari Terakhir'
      : datePreset === 'custom'
      ? `${startDate || '...'} s/d ${endDate || '...'}`
      : 'Semua Tanggal';

  return (
    <IonContent className="bg-[#f1f5f9] density-compact">
      <IonRefresher slot="fixed" onIonRefresh={handleRefresh}>
        <IonRefresherContent pullingText="Tarik untuk memperbarui" refreshingSpinner="crescent" />
      </IonRefresher>

      <div className="sticky top-0 z-10 sp-sticky-bar">
        <div className="flex items-center gap-1.5">
          <div className="flex-1 min-w-0">
            <IonSearchbar
              value={searchQuery}
              debounce={0}
              placeholder="Cari nomor nota atau pelanggan..."
              onIonInput={(e) => setSearchQuery(String(e.detail.value ?? ''))}
              className="p-0"
            />
          </div>

          <button
            type="button"
            onClick={() => setIsFilterModalOpen(true)}
            aria-label="Filter riwayat transaksi"
            title="Filter riwayat transaksi"
            className={`relative w-9 h-9 rounded-[var(--radius-control)] border flex items-center justify-center shrink-0 active:scale-95 transition-transform ${
              activeFilterCount > 0
                ? 'bg-[#0D9488] border-[#0D9488] text-white'
                : 'bg-white border-slate-200 text-slate-700'
            }`}
          >
            <IonIcon icon={filterOutline} className="text-[18px]" />
            {activeFilterCount > 0 && (
              <span className="absolute -top-1 -right-1 min-w-[16px] h-4 px-1 rounded-full bg-amber-500 text-white text-[10px] font-bold flex items-center justify-center tabular-nums">
                {activeFilterCount}
              </span>
            )}
          </button>
        </div>

        <div className="flex items-center gap-1.5 overflow-x-auto scrollbar-none pb-0.5">
          {[
            { id: 'sales' as const, label: 'Penjualan', count: filteredSales.length },
            ...(!isSimpleMode
              ? [{ id: 'returns' as const, label: 'Retur', count: filteredReturns.length }]
              : []),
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

        <div className="flex items-center justify-between gap-2 px-0.5 sp-secondary font-medium">
          <span>
            Periode: <span className="text-[#0F766E] font-semibold">{datePresetLabel}</span>
          </span>
          {!isSupervisorOrAbove && (
            <span className="truncate">
              Kasir: <span className="text-[#0F766E] font-semibold">{currentUserName}</span>
            </span>
          )}
        </div>

        {toastMsg && (
          <div className="text-xs font-semibold text-teal-800 bg-teal-50 border border-teal-200 px-3 py-1.5 rounded-xl flex items-center gap-1.5">
            <IonIcon icon={checkmarkCircleOutline} className="text-[#0F766E] shrink-0" />
            <span className="truncate">{toastMsg}</span>
          </div>
        )}
      </div>

      {isLoading && sales.length === 0 ? (
        <div className="h-56 flex flex-col items-center justify-center text-slate-500 gap-2">
          <IonSpinner name="crescent" color="primary" />
          <p className="text-xs font-semibold">Memuat riwayat transaksi...</p>
        </div>
      ) : subTab === 'sales' ? (
        filteredSales.length === 0 ? (
          <div className="py-12 px-4 text-center sp-body text-slate-400">
            Belum ada transaksi penjualan pada periode {datePresetLabel.toLowerCase()}.
          </div>
        ) : (
          <div className="sp-page-container pb-[calc(5.5rem+env(safe-area-inset-bottom,0px))] md:pb-6">
            <div className="sp-card p-0 overflow-hidden divide-y divide-slate-100 md:grid md:grid-cols-2 md:divide-y-0 md:gap-2 md:bg-transparent md:border-0 md:shadow-none">
              {filteredSales.map((sale) => {
                const cashierLabel =
                  sale.user?.name || sale.cashier?.name || sale.cashier_name || '-';
                const paymentLabel = resolvePaymentLabel(sale);
                return (
                  <button
                    key={sale.id || sale.invoice_number}
                    type="button"
                    onClick={() => setSelectedSale(sale)}
                    className="w-full px-3 py-2 md:salampos-card-elevated md:px-3 md:py-2.5 flex items-center justify-between gap-2.5 text-left active:bg-slate-50 transition-colors"
                  >
                    <div className="min-w-0 flex-1">
                      <div className="flex items-center gap-1.5">
                        <h3 className="sp-body font-mono font-bold text-slate-900 truncate">
                          {sale.invoice_number}
                        </h3>
                        {paymentLabel && (
                          <span className="px-1.5 py-0.5 rounded bg-slate-100 text-[10px] font-semibold text-slate-600 truncate max-w-[85px] shrink-0">
                            {paymentLabel}
                          </span>
                        )}
                      </div>
                      <p className="sp-secondary truncate mt-0.5">
                        {sale.customer?.name || sale.customer_name || 'Pelanggan Umum'} •{' '}
                        {cashierLabel}
                      </p>
                      <p className="text-[10px] text-slate-400 mt-0.5 tabular-nums">
                        {sale.sale_date || sale.created_at
                          ? new Date(sale.sale_date || sale.created_at).toLocaleString('id-ID')
                          : '-'}
                      </p>
                    </div>
                    <div className="text-right shrink-0">
                      <p className="text-[13px] font-extrabold text-[#0D9488] tabular-nums">
                        Rp {Number(sale.grand_total || 0).toLocaleString('id-ID')}
                      </p>
                      <span className="inline-block mt-0.5 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-teal-50 text-[#0F766E]">
                        {String(sale.payment_status || 'paid').toUpperCase()}
                      </span>
                    </div>
                  </button>
                );
              })}
            </div>
          </div>
        )
      ) : filteredReturns.length === 0 ? (
        <div className="py-12 px-4 text-center sp-body text-slate-400">
          Belum ada transaksi retur penjualan.
        </div>
      ) : (
        <div className="sp-page-container pb-[calc(5.5rem+env(safe-area-inset-bottom,0px))] md:pb-6">
          <div className="sp-card p-0 overflow-hidden divide-y divide-slate-100 md:grid md:grid-cols-2 md:divide-y-0 md:gap-2 md:bg-transparent md:border-0 md:shadow-none">
            {filteredReturns.map((ret) => (
              <div
                key={ret.id}
                className="px-3 py-2 md:salampos-card-elevated md:px-3 md:py-2.5 flex items-center justify-between gap-2.5"
              >
                <div className="min-w-0 flex-1">
                  <h3 className="sp-body font-mono font-bold text-rose-700">
                    {ret.return_number}
                  </h3>
                  <p className="sp-secondary mt-0.5 truncate">
                    Nota: {ret.sale?.invoice_number || '-'} • {ret.reason || 'Retur'}
                  </p>
                </div>
                <div className="text-right shrink-0">
                  <p className="text-[13px] font-extrabold text-rose-600 tabular-nums">
                    Rp {Number(ret.total_refund_amount || 0).toLocaleString('id-ID')}
                  </p>
                  <span className="inline-block mt-0.5 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-700">
                    {String(ret.status || 'completed').toUpperCase()}
                  </span>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* Filter Bottom Sheet */}
      <IonModal
        isOpen={isFilterModalOpen}
        onDidDismiss={() => setIsFilterModalOpen(false)}
        initialBreakpoint={0.78}
        breakpoints={[0, 0.78, 0.95]}
      >
        <IonHeader className="salampos-sheet-header">
          <div className="pt-2.5 pb-1 flex justify-center bg-white">
            <div className="w-10 h-1.5 rounded-full bg-slate-300" />
          </div>
          <IonToolbar className="salampos-sheet-toolbar">
            <IonTitle className="text-sm font-extrabold text-slate-900">Filter Riwayat</IonTitle>
            <IonButtons slot="end">
              <IonButton onClick={() => setIsFilterModalOpen(false)}>
                <IonIcon slot="icon-only" icon={closeOutline} />
              </IonButton>
            </IonButtons>
          </IonToolbar>
        </IonHeader>
        <IonContent>
          <div className="p-4 space-y-4 pb-8">
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1.5">Periode Tanggal</label>
              <div className="flex items-center gap-1.5 overflow-x-auto scrollbar-none pb-0.5">
                {[
                  { id: 'today' as const, label: 'Hari Ini' },
                  { id: 'last7' as const, label: '7 Hari' },
                  { id: 'all' as const, label: 'Semua' },
                  { id: 'custom' as const, label: 'Pilih' },
                ].map((opt) => {
                  const isActive = datePreset === opt.id;
                  return (
                    <button
                      key={opt.id}
                      type="button"
                      onClick={() => {
                        setDatePreset(opt.id);
                        if (opt.id === 'custom' && !startDate && !endDate) {
                          const today = toLocalYmd(new Date());
                          setStartDate(today);
                          setEndDate(today);
                        }
                      }}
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

              {datePreset === 'custom' && (
                <div className="grid grid-cols-2 gap-2 mt-2.5">
                  <div>
                    <label className="block text-[11px] font-semibold text-slate-500 mb-1">
                      Dari Tanggal
                    </label>
                    <input
                      type="date"
                      value={startDate}
                      onChange={(e) => setStartDate(e.target.value)}
                      className="w-full min-h-[42px] px-3 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-800"
                    />
                  </div>
                  <div>
                    <label className="block text-[11px] font-semibold text-slate-500 mb-1">
                      Sampai Tanggal
                    </label>
                    <input
                      type="date"
                      value={endDate}
                      onChange={(e) => setEndDate(e.target.value)}
                      className="w-full min-h-[42px] px-3 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-800"
                    />
                  </div>
                </div>
              )}
            </div>

            {isSupervisorOrAbove && branches.length > 0 && (
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1.5">Cabang</label>
                <select
                  value={branchFilter}
                  onChange={(e) => setBranchFilter(e.target.value)}
                  className="w-full min-h-[40px] px-3 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-800"
                >
                  <option value="all">Semua Cabang</option>
                  {branches.map((b) => (
                    <option key={b.id} value={String(b.id)}>
                      {b.name}
                    </option>
                  ))}
                </select>
              </div>
            )}

            {isSupervisorOrAbove && cashierOptions.length > 0 && (
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1.5">Kasir</label>
                <select
                  value={cashierFilter}
                  onChange={(e) => setCashierFilter(e.target.value)}
                  className="w-full min-h-[40px] px-3 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-800"
                >
                  <option value="all">Semua Kasir</option>
                  {cashierOptions.map((c) => (
                    <option key={c.id} value={String(c.id)}>
                      {c.name}
                    </option>
                  ))}
                </select>
              </div>
            )}

            <div className="grid grid-cols-2 gap-2.5">
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1.5">
                  Status Bayar
                </label>
                <select
                  value={statusFilter}
                  onChange={(e) => setStatusFilter(e.target.value)}
                  className="w-full min-h-[40px] px-3 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-800"
                >
                  <option value="all">Semua Status</option>
                  <option value="paid">Lunas</option>
                  <option value="unpaid">Belum Lunas / Tempo</option>
                  <option value="void">Dibatalkan (Void)</option>
                </select>
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1.5">
                  Metode Bayar
                </label>
                <select
                  value={paymentFilter}
                  onChange={(e) => setPaymentFilter(e.target.value)}
                  className="w-full min-h-[40px] px-3 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-800"
                >
                  <option value="all">Semua Metode</option>
                  <option value="cash">Tunai</option>
                  <option value="qris">QRIS</option>
                  <option value="transfer">Transfer Bank</option>
                  <option value="card">Kartu / EDC</option>
                  <option value="credit">Tempo / Piutang</option>
                </select>
              </div>
            </div>

            <div className="grid grid-cols-2 gap-2.5 pt-2">
              <button
                type="button"
                onClick={() => {
                  resetFilters();
                  setIsFilterModalOpen(false);
                }}
                className="min-h-[46px] rounded-xl border border-slate-200 bg-white text-xs font-extrabold text-slate-700 active:scale-95 transition-transform"
              >
                Reset (Hari Ini)
              </button>
              <button
                type="button"
                onClick={() => setIsFilterModalOpen(false)}
                className="min-h-[46px] rounded-xl bg-[#0D9488] text-white text-xs font-extrabold active:scale-95 transition-transform"
              >
                Terapkan
              </button>
            </div>
          </div>
        </IonContent>
      </IonModal>

      {/* Detail Transaksi Bottom Sheet */}
      <IonModal
        isOpen={Boolean(selectedSale)}
        onDidDismiss={() => setSelectedSale(null)}
        className="salampos-sheet-modal"
      >
        {selectedSale && (() => {
          const payload = buildReceiptPayload(selectedSale);
          const saleStatus = String(selectedSale.status || selectedSale.payment_status || '').toLowerCase();
          const isVoided = saleStatus === 'void' || saleStatus === 'cancelled';
          const recipientDisplay = [
            payload.recipient_name,
            payload.recipient_phone ? `(${payload.recipient_phone})` : '',
            payload.recipient_notes ? `- ${payload.recipient_notes}` : '',
          ]
            .filter(Boolean)
            .join(' ');
          const remainingDebt = Number(
            payload.receivable?.remaining_amount ??
              payload.tempo_debt_amount ??
              Math.max(0, payload.grand_total - payload.paid_amount)
          );

          return (
            <div className="flex flex-col h-full bg-white overflow-hidden">
              <IonHeader className="shrink-0 salampos-sheet-header">
                <div className="pt-2.5 pb-1 flex justify-center bg-white">
                  <div className="w-10 h-1.5 rounded-full bg-slate-300" />
                </div>
                <IonToolbar className="salampos-sheet-toolbar">
                  <IonTitle className="font-extrabold text-slate-900">
                    {payload.invoice_number}
                  </IonTitle>
                  <IonButtons slot="end">
                    <IonButton onClick={() => setSelectedSale(null)}>Tutup</IonButton>
                  </IonButtons>
                </IonToolbar>
              </IonHeader>

              <div className="flex-1 min-h-0 overflow-y-auto p-4 space-y-3 pb-[calc(2rem+env(safe-area-inset-bottom,0px))]">
                {/* Informasi Utama Struk */}
                <div className="bg-slate-50 rounded-2xl p-3 border border-slate-200 space-y-1.5 text-xs">
                  <div className="flex justify-between gap-2">
                    <span className="text-slate-500 shrink-0">Waktu</span>
                    <span className="font-semibold text-slate-800 text-right tabular-nums">
                      {new Date(payload.sale_date).toLocaleString('id-ID')}
                    </span>
                  </div>
                  <div className="flex justify-between gap-2">
                    <span className="text-slate-500 shrink-0">Pelanggan</span>
                    <span className="font-bold text-slate-900 text-right">
                      {payload.customer_name}
                    </span>
                  </div>
                  {recipientDisplay && (
                    <div className="flex justify-between gap-2">
                      <span className="text-slate-500 shrink-0">Penerima</span>
                      <span className="font-bold text-[#0F766E] text-right">
                        {recipientDisplay}
                      </span>
                    </div>
                  )}
                  <div className="flex justify-between gap-2">
                    <span className="text-slate-500 shrink-0">Kasir</span>
                    <span className="font-semibold text-slate-800 text-right">
                      {payload.cashier_name}
                    </span>
                  </div>
                  <div className="flex justify-between gap-2">
                    <span className="text-slate-500 shrink-0">Metode &amp; Status</span>
                    <span className="font-bold text-[#0D9488] uppercase text-right">
                      {payload.payment_method} • {selectedSale.payment_status || 'paid'}
                    </span>
                  </div>
                  {payload.order_note && (
                    <div className="flex justify-between gap-2 pt-1 border-t border-slate-200/70">
                      <span className="text-slate-500 shrink-0">Catatan</span>
                      <span className="font-semibold text-slate-800 text-right italic">
                        {payload.order_note}
                      </span>
                    </div>
                  )}
                </div>

                {/* Rincian Item */}
                {Array.isArray(selectedSale.items) && selectedSale.items.length > 0 && (
                  <IonList lines="full" className="border border-slate-200 rounded-2xl overflow-hidden">
                    {selectedSale.items.map((item: any, idx: number) => (
                      <IonItem key={item.id || idx}>
                        <IonLabel>
                          <h4 className="text-xs font-bold text-slate-900">
                            {item.product_name || item.variant?.product?.name || 'Produk'}
                          </h4>
                          {(item.note || item.notes) && (
                            <p className="text-[11px] italic text-[#0F766E]">
                              Catatan: {item.note || item.notes}
                            </p>
                          )}
                          <p className="text-[11px] text-slate-500 tabular-nums">
                            {Number(item.quantity)} x Rp{' '}
                            {Number(item.unit_price || 0).toLocaleString('id-ID')}
                          </p>
                        </IonLabel>
                        <span slot="end" className="text-xs font-extrabold text-slate-900 tabular-nums">
                          Rp {Number(item.subtotal || 0).toLocaleString('id-ID')}
                        </span>
                      </IonItem>
                    ))}
                  </IonList>
                )}

                {/* Ringkasan Keuangan Lengkap (Selaras dengan Struk) */}
                <div className="bg-teal-50/60 border border-teal-200 rounded-2xl p-3.5 space-y-1.5 text-xs">
                  <div className="flex justify-between text-slate-600">
                    <span>Subtotal</span>
                    <span className="font-semibold tabular-nums">
                      Rp {payload.subtotal.toLocaleString('id-ID')}
                    </span>
                  </div>
                  {(payload.discount ?? 0) > 0 && (
                    <div className="flex justify-between text-rose-600 font-semibold">
                      <span>Diskon</span>
                      <span className="tabular-nums">
                        -Rp {Number(payload.discount).toLocaleString('id-ID')}
                      </span>
                    </div>
                  )}
                  {(payload.tax_enabled || Number(payload.tax || 0) > 0) && (
                    <div className="flex justify-between text-slate-600">
                      <span>{payload.tax_label || 'PPN'}</span>
                      <span className="font-semibold tabular-nums">
                        Rp {Number(payload.tax || 0).toLocaleString('id-ID')}
                      </span>
                    </div>
                  )}
                  {Number(payload.rounding || 0) !== 0 && (
                    <div className="flex justify-between text-slate-600">
                      <span>{payload.rounding_label || 'Pembulatan'}</span>
                      <span className="font-semibold tabular-nums">
                        Rp {Number(payload.rounding).toLocaleString('id-ID')}
                      </span>
                    </div>
                  )}

                  <div className="pt-1.5 border-t border-teal-200/80 flex items-center justify-between">
                    <span className="text-xs font-extrabold text-slate-800">Total Pembayaran</span>
                    <span className="text-sm font-black text-[#0D9488] tabular-nums">
                      Rp {payload.grand_total.toLocaleString('id-ID')}
                    </span>
                  </div>

                  <div className="flex justify-between text-slate-600 pt-0.5">
                    <span>Dibayar</span>
                    <span className="font-semibold tabular-nums">
                      Rp {payload.paid_amount.toLocaleString('id-ID')}
                    </span>
                  </div>
                  {payload.change_amount > 0 && (
                    <div className="flex justify-between text-slate-600">
                      <span>Kembalian</span>
                      <span className="font-semibold tabular-nums">
                        Rp {payload.change_amount.toLocaleString('id-ID')}
                      </span>
                    </div>
                  )}
                  {payload.is_tempo && remainingDebt > 0 && (
                    <div className="flex justify-between text-amber-800 font-extrabold pt-1 border-t border-amber-200">
                      <span>Sisa Piutang</span>
                      <span className="tabular-nums">
                        Rp {remainingDebt.toLocaleString('id-ID')}
                      </span>
                    </div>
                  )}
                </div>

                {/* Aksi Detail Transaksi — Seragam dengan popup transaksi berhasil */}
                <div className="grid grid-cols-3 gap-1.5 pt-1">
                  <button
                    type="button"
                    onClick={() => handlePrintReceipt(selectedSale)}
                    className="min-h-[44px] px-2 rounded-xl bg-[#0D9488] text-white text-[11px] font-bold flex items-center justify-center gap-1 shadow-2xs active:scale-95 transition-transform"
                  >
                    <IonIcon icon={printOutline} className="text-[15px] shrink-0" />
                    <span>Cetak</span>
                  </button>

                  <button
                    type="button"
                    disabled={isDownloadingPng}
                    onClick={() => void handleDownloadPng(selectedSale)}
                    className="min-h-[44px] px-2 rounded-xl bg-sky-50 border border-sky-200 text-sky-800 text-[11px] font-bold flex items-center justify-center gap-1 active:scale-95 transition-transform disabled:opacity-60"
                  >
                    {isDownloadingPng ? (
                      <IonSpinner name="crescent" className="w-4 h-4" />
                    ) : (
                      <IonIcon icon={downloadOutline} className="text-[15px] text-sky-700 shrink-0" />
                    )}
                    <span>Unduh</span>
                  </button>

                  <button
                    type="button"
                    disabled={isSharingPng}
                    onClick={() => void handleSharePng(selectedSale)}
                    className="min-h-[44px] px-2 rounded-xl bg-teal-50 border border-teal-200 text-[#0F766E] text-[11px] font-bold flex items-center justify-center gap-1 active:scale-95 transition-transform disabled:opacity-60"
                  >
                    {isSharingPng ? (
                      <IonSpinner name="crescent" className="w-4 h-4" />
                    ) : (
                      <IonIcon icon={shareSocialOutline} className="text-[15px] text-[#0D9488] shrink-0" />
                    )}
                    <span>Bagikan</span>
                  </button>

                  <button
                    type="button"
                    onClick={() => handlePrintInvoiceA4(selectedSale)}
                    className="min-h-[44px] px-2 rounded-xl bg-indigo-50 border border-indigo-200 text-indigo-800 text-[11px] font-bold flex items-center justify-center gap-1 active:scale-95 transition-transform"
                  >
                    <IonIcon icon={documentTextOutline} className="text-[15px] text-indigo-600 shrink-0" />
                    <span>Faktur</span>
                  </button>

                  {!isSimpleMode && !isVoided && (
                    <button
                      type="button"
                      disabled={isLoadingReturn}
                      onClick={() => void handleOpenReturnModal(selectedSale)}
                      className="min-h-[44px] px-2 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-[11px] font-bold flex items-center justify-center gap-1 active:scale-95 transition-transform disabled:opacity-60"
                    >
                      {isLoadingReturn ? (
                        <IonSpinner name="crescent" className="w-4 h-4" />
                      ) : (
                        <IonIcon icon={returnUpBackOutline} className="text-[15px] shrink-0" />
                      )}
                      <span>Retur</span>
                    </button>
                  )}

                  <button
                    type="button"
                    onClick={() => setSelectedSale(null)}
                    className={`min-h-[44px] px-2 rounded-xl bg-slate-100 text-slate-700 text-[11px] font-bold flex items-center justify-center active:scale-95 transition-transform ${
                      isSimpleMode || isVoided ? 'col-span-2' : ''
                    }`}
                  >
                    Tutup
                  </button>
                </div>
              </div>
            </div>
          );
        })()}
      </IonModal>

      {/* Modal Retur Transaksi */}
      <IonModal
        isOpen={isReturnModalOpen}
        onDidDismiss={() => setIsReturnModalOpen(false)}
        initialBreakpoint={0.88}
        breakpoints={[0, 0.88, 1]}
      >
        <IonHeader className="salampos-sheet-header">
          <div className="pt-2.5 pb-1 flex justify-center bg-white">
            <div className="w-10 h-1.5 rounded-full bg-slate-300" />
          </div>
          <IonToolbar className="salampos-sheet-toolbar">
            <IonTitle className="text-sm font-extrabold text-slate-900">
              Retur {returnLookupData?.invoice_number || ''}
            </IonTitle>
            <IonButtons slot="end">
              <IonButton onClick={() => setIsReturnModalOpen(false)}>Tutup</IonButton>
            </IonButtons>
          </IonToolbar>
        </IonHeader>

        <IonContent>
          <form onSubmit={handleSubmitReturn} className="p-4 space-y-3.5 pb-8">
            {returnError && (
              <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs font-bold text-rose-700">
                {returnError}
              </div>
            )}

            <div className="space-y-2">
              <p className="text-xs font-bold text-slate-700">Pilih Barang & Jumlah Retur</p>
              {Array.isArray(returnLookupData?.items) &&
                returnLookupData.items.map((item: any) => {
                  const maxQty = Number(item.returnable_quantity ?? item.quantity ?? 0);
                  const currentQty = returnQuantities[item.sale_item_id] || 0;
                  return (
                    <div
                      key={item.sale_item_id}
                      className="p-3 rounded-xl border border-slate-200 bg-white flex items-center justify-between gap-2"
                    >
                      <div className="min-w-0 flex-1">
                        <p className="text-xs font-bold text-slate-900 truncate">
                          {item.product_name}
                        </p>
                        <p className="text-[11px] text-slate-500 tabular-nums">
                          Rp {Number(item.unit_price || 0).toLocaleString('id-ID')} • Maks: {maxQty}
                        </p>
                      </div>
                      <div className="flex items-center gap-1 bg-slate-50 border border-slate-200 rounded-xl shrink-0">
                        <button
                          type="button"
                          onClick={() =>
                            setReturnQuantities((prev) => ({
                              ...prev,
                              [item.sale_item_id]: Math.max(0, currentQty - 1),
                            }))
                          }
                          aria-label="Kurangi jumlah retur"
                          className="w-9 h-9 flex items-center justify-center text-slate-600"
                        >
                          <IonIcon icon={removeOutline} />
                        </button>
                        <span className="w-7 text-center text-xs font-extrabold text-slate-900 tabular-nums">
                          {currentQty}
                        </span>
                        <button
                          type="button"
                          onClick={() =>
                            setReturnQuantities((prev) => ({
                              ...prev,
                              [item.sale_item_id]: Math.min(maxQty, currentQty + 1),
                            }))
                          }
                          aria-label="Tambah jumlah retur"
                          className="w-9 h-9 flex items-center justify-center text-[#0D9488]"
                        >
                          <IonIcon icon={addOutline} />
                        </button>
                      </div>
                    </div>
                  );
                })}
            </div>

            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">
                Metode Pengembalian Dana
              </label>
              <select
                value={refundMethod}
                onChange={(e) => setRefundMethod(e.target.value as any)}
                className="w-full min-h-[40px] px-3 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-800"
              >
                <option value="cash">Tunai (Kas Kasir)</option>
                <option value="bank_transfer">Transfer Bank</option>
                <option value="store_credit">Store Credit / Saldo Pelanggan</option>
              </select>
            </div>

            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">
                Alasan Retur
              </label>
              <input
                type="text"
                value={generalReason}
                onChange={(e) => setGeneralReason(e.target.value)}
                placeholder="Alasan pengembalian barang..."
                className="w-full min-h-[40px] px-3 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-900"
              />
            </div>

            <div className="p-3.5 rounded-2xl bg-rose-50 border border-rose-200 flex items-center justify-between">
              <span className="text-xs font-bold text-rose-800">Estimasi Refund</span>
              <span className="text-base font-black text-rose-700 tabular-nums">
                Rp {totalRefundEstimate.toLocaleString('id-ID')}
              </span>
            </div>

            <button
              type="submit"
              disabled={isSubmittingReturn}
              className="w-full min-h-[48px] rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-sm font-extrabold flex items-center justify-center gap-2 shadow-sm disabled:opacity-60 active:scale-[0.98] transition-all"
            >
              {isSubmittingReturn ? (
                <>
                  <IonSpinner name="crescent" className="w-4 h-4 text-white" />
                  <span>Memproses Retur...</span>
                </>
              ) : (
                <span>Proses Retur Transaksi</span>
              )}
            </button>
          </form>
        </IonContent>
      </IonModal>
    </IonContent>
  );
};
