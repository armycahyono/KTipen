import React, { useCallback, useEffect, useMemo, useState } from 'react';
import {
  IonButton,
  IonButtons,
  IonContent,
  IonHeader,
  IonIcon,
  IonModal,
  IonRefresher,
  IonRefresherContent,
  IonSearchbar,
  IonSpinner,
  IonTitle,
  IonToolbar,
} from '@ionic/react';
import {
  addOutline,
  calculatorOutline,
  checkmarkCircleOutline,
  closeCircleOutline,
  copyOutline,
  funnelOutline,
  globeOutline,
  openOutline,
  printOutline,
  refreshOutline,
  settingsOutline,
  storefrontOutline,
  syncOutline,
  trashOutline,
} from 'ionicons/icons';
import {
  omnichannelService,
  type ChannelSyncLogItem,
  type OmnichannelEmployeeOption,
  type OmnichannelOperationalSettings,
  type OmnichannelOrder,
  type OnlineStoreProfile,
  type SalesChannelAccountItem,
  type SalesChannelItem,
} from '../../../services/api/omnichannelService';
import { inventoryService } from '../../../services/api/inventoryService';
import { posService, type ApiPaymentMethod } from '../../../services/api/posService';
import {
  getCachedStoreSettings,
  getEffectiveStoreInfo,
  storeSettingsService,
  type StoreBranch,
} from '../../../services/api/storeSettingsService';
import {
  extractShippingMeta,
  openShippingLabelsPrintWindow,
} from '../../../utils/shippingLabelGenerator';
import { usePosStore } from '../../../stores/usePosStore';
import { FormattedNumberInput } from '../../../components/common/FormattedNumberInput';
import { MarketplacePriceSimulatorModal } from '../MarketplacePriceSimulatorModal';
import { StoreAppearancePanel } from '../StoreAppearancePanel';
import { ShippingManagementPanel } from '../ShippingManagementPanel';
import { OnlineStorePaymentSettingsPanel } from '../OnlineStorePaymentSettingsPanel';
import { PaymentProofVerificationModal } from '../PaymentProofVerificationModal';
import { useExperience } from '../../../hooks/useExperience';
import { getStorefrontUrl, getUserStorageKey } from '../../../utils/ecosystem';
import { normalizeUserRole } from '../../../utils/navigation';

type OmniTab =
  | 'orders'
  | 'channels'
  | 'store_settings'
  | 'store_appearance'
  | 'shipping'
  | 'omni_settings';

const ORDER_STATUS_META: Record<
  string,
  { label: string; badgeClass: string }
> = {
  pending: { label: 'Menunggu', badgeClass: 'bg-amber-50 text-amber-700 border-amber-200' },
  confirmed: { label: 'Dikonfirmasi', badgeClass: 'bg-sky-50 text-sky-700 border-sky-200' },
  processing: { label: 'Dipacking', badgeClass: 'bg-indigo-50 text-indigo-700 border-indigo-200' },
  shipped: { label: 'Dikirim', badgeClass: 'bg-purple-50 text-purple-700 border-purple-200' },
  delivered: { label: 'Selesai', badgeClass: 'bg-emerald-50 text-emerald-700 border-emerald-200' },
  cancelled: { label: 'Dibatalkan', badgeClass: 'bg-rose-50 text-rose-700 border-rose-200' },
};

const PAYMENT_STATUS_META: Record<
  string,
  { label: string; badgeClass: string }
> = {
  paid: { label: 'Lunas', badgeClass: 'bg-emerald-50 text-emerald-700' },
  pending_verification: { label: 'Cek Bukti', badgeClass: 'bg-amber-50 text-amber-700' },
  unpaid: { label: 'Belum Bayar', badgeClass: 'bg-slate-100 text-slate-600' },
  failed: { label: 'Gagal', badgeClass: 'bg-rose-50 text-rose-700' },
  refunded: { label: 'Refund', badgeClass: 'bg-purple-50 text-purple-700' },
};

const CHANNEL_LABELS: Record<string, string> = {
  MARKETPLACE_DER: 'Marketplace Der',
  BANK_TRANSFER: 'Transfer Bank',
  QRIS_INSTANT: 'QRIS',
  COD_KURIR: 'Bayar di Tempat',
};
const formatChannel = (raw?: string) =>
  (raw && CHANNEL_LABELS[raw]) || raw?.replace(/_/g, ' ') || '-';

const formatRupiah = (val: number) =>
  'Rp ' + Number(val || 0).toLocaleString('id-ID');

const formatShortDate = (iso?: string) => {
  if (!iso) return '-';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return iso;
  return d.toLocaleString('id-ID', {
    day: '2-digit',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
  });
};

export const IonicOmnichannelView: React.FC = () => {
  const { activeBranchId } = usePosStore();
  const { hasFeature } = useExperience();
  const canOrderQueue = hasFeature('omnichannel.order_queue');
  const canOnlineStore = hasFeature('omnichannel.online_store');
  const canMarketplace = hasFeature('omnichannel.marketplace_sync');

  const currentUserRole = useMemo(() => {
    try {
      const raw = window.localStorage.getItem(getUserStorageKey());
      if (!raw) return 'cashier';
      const parsed = JSON.parse(raw);
      return normalizeUserRole(parsed?.role, parsed?.email);
    } catch {
      return 'cashier';
    }
  }, []);

  const canManagePaymentSettings = [
    'owner',
    'admin',
    'super_admin',
    'supervisor',
  ].includes(currentUserRole);
  const canVerifyPaymentProofs = [
    'owner',
    'admin',
    'super_admin',
    'supervisor',
    'finance',
  ].includes(currentUserRole);

  const [activeTab, setActiveTab] = useState<OmniTab>(() => {
    if (hasFeature('omnichannel.order_queue')) return 'orders';
    if (hasFeature('omnichannel.online_store')) return 'store_settings';
    if (hasFeature('omnichannel.marketplace_sync')) return 'channels';
    return 'omni_settings';
  });

  const [isLoading, setIsLoading] = useState(true);
  const [isSyncing, setIsSyncing] = useState(false);
  const [isSavingSettings, setIsSavingSettings] = useState(false);
  const [notification, setNotification] = useState<string | null>(null);
  const [errorBanner, setErrorBanner] = useState<string | null>(null);

  // Data states
  const [orders, setOrders] = useState<OmnichannelOrder[]>([]);
  const [channels, setChannels] = useState<SalesChannelItem[]>([]);
  const [accounts, setAccounts] = useState<SalesChannelAccountItem[]>([]);
  const [syncLogs, setSyncLogs] = useState<ChannelSyncLogItem[]>([]);
  const [storeProfile, setStoreProfile] = useState<OnlineStoreProfile | null>(null);
  const [warehouses, setWarehouses] = useState<any[]>([]);
  const [branches, setBranches] = useState<StoreBranch[]>(
    () => getCachedStoreSettings()?.branches || []
  );
  const [employees, setEmployees] = useState<OmnichannelEmployeeOption[]>([]);
  const [paymentMethods, setPaymentMethods] = useState<ApiPaymentMethod[]>([]);
  const [shippingProviders, setShippingProviders] = useState<
    Array<{ id: number; code: string; name: string; is_active: boolean }>
  >([]);

  // Operational Settings
  const [omniSettings, setOmniSettings] = useState<OmnichannelOperationalSettings>({
    default_branch_id: 1,
    default_warehouse_id: 1,
    cashier_handler_mode: 'all_cashiers',
    designated_user_ids: [],
    reservation_ttl_minutes: 30,
    auto_sync_stock: true,
    notify_cashier_on_order: true,
    pickup_in_store_enabled: true,
    delivery_enabled: true,
    min_order_amount: 0,
  });

  // Search & Filter
  const [statusFilter, setStatusFilter] = useState<string>('all');
  const [periodFilter, setPeriodFilter] = useState<
    'all' | 'today' | '2d' | '7d' | '30d' | 'custom'
  >('all');
  const [customStartDate, setCustomStartDate] = useState('');
  const [customEndDate, setCustomEndDate] = useState('');
  const [isFilterSheetOpen, setIsFilterSheetOpen] = useState(false);
  const [statusCounts, setStatusCounts] = useState<Record<string, number>>({
    all: 0,
    pending: 0,
    confirmed: 0,
    processing: 0,
    shipped: 0,
    delivered: 0,
    cancelled: 0,
  });
  const [searchQuery, setSearchQuery] = useState('');

  // Order Detail / Proof / Confirm / Shipping / Cancel Sheets
  const [detailOrder, setDetailOrder] = useState<OmnichannelOrder | null>(null);
  const [proofVerificationOrder, setProofVerificationOrder] =
    useState<OmnichannelOrder | null>(null);
  const [pendingCancelOrderId, setPendingCancelOrderId] = useState<number | null>(null);

  const [selectedOrderForConfirm, setSelectedOrderForConfirm] =
    useState<OmnichannelOrder | null>(null);
  const [confirmWarehouseId, setConfirmWarehouseId] = useState<number>(1);
  const [confirmPaymentMethodId, setConfirmPaymentMethodId] = useState<number>(0);
  const [confirmFeeAmount, setConfirmFeeAmount] = useState<number>(0);
  const [confirmTaxWithheld, setConfirmTaxWithheld] = useState<number>(0);
  const [confirmTaxMode, setConfirmTaxMode] = useState<
    'store_tax' | 'withheld_by_marketplace' | 'non_taxable'
  >('store_tax');
  const [isConfirming, setIsConfirming] = useState(false);

  const [shippingModalOrder, setShippingModalOrder] =
    useState<OmnichannelOrder | null>(null);
  const [shippingCourierSelect, setShippingCourierSelect] = useState<string>('Kurir Toko');
  const [shippingCourier, setShippingCourier] = useState('Kurir Toko');
  const [shippingResi, setShippingResi] = useState('');
  const [shippingOriginalResi, setShippingOriginalResi] = useState('');
  const [isUpdatingShipping, setIsUpdatingShipping] = useState(false);
  const [selectedOrderIds, setSelectedOrderIds] = useState<number[]>([]);
  const [labelPrintLayout, setLabelPrintLayout] = useState<
    'thermal_100x150' | 'a4_grid'
  >('thermal_100x150');

  // Channel Fee & Tax Rules Sheet
  const [ruleChannel, setRuleChannel] = useState<SalesChannelItem | null>(null);
  const [ruleFeePercent, setRuleFeePercent] = useState<number>(0);
  const [ruleFixedFee, setRuleFixedFee] = useState<number>(0);
  const [ruleTaxMode, setRuleTaxMode] = useState<
    'store_tax' | 'withheld_by_marketplace' | 'non_taxable'
  >('store_tax');
  const [isSavingRules, setIsSavingRules] = useState(false);
  const [isSimulatorOpen, setIsSimulatorOpen] = useState(false);

  // SKU Mapping Sheet
  const [skuMapChannel, setSkuMapChannel] = useState<SalesChannelItem | null>(null);
  const [skuMappings, setSkuMappings] = useState<
    Array<{
      external_sku: string;
      product_variant_id: number;
      product_name: string;
      internal_sku: string;
    }>
  >([]);
  const [skuMapVariants, setSkuMapVariants] = useState<
    Array<{
      product_variant_id: number;
      product_name: string;
      variant_name?: string | null;
      sku: string;
    }>
  >([]);
  const [newExternalSku, setNewExternalSku] = useState('');
  const [newMapVariantId, setNewMapVariantId] = useState<number>(0);
  const [isSavingSkuMap, setIsSavingSkuMap] = useState(false);

  // Account Sheet
  const [isAccountModalOpen, setIsAccountModalOpen] = useState(false);
  const [editingAccountId, setEditingAccountId] = useState<number | undefined>(
    undefined
  );
  const [accChannelId, setAccChannelId] = useState<number>(1);
  const [accName, setAccName] = useState('');
  const [accShopId, setAccShopId] = useState('');
  const [accToken, setAccToken] = useState('');
  const [accSyncInventory, setAccSyncInventory] = useState(true);
  const [accSyncOrders, setAccSyncOrders] = useState(true);
  const [isSavingAccount, setIsSavingAccount] = useState(false);

  // Custom Channel Sheet
  const [isNewChannelModalOpen, setIsNewChannelModalOpen] = useState(false);
  const [newChannelName, setNewChannelName] = useState('');
  const [newChannelType, setNewChannelType] = useState<
    'marketplace' | 'social_commerce' | 'webstore'
  >('marketplace');
  const [newChannelCode, setNewChannelCode] = useState('');
  const [isSavingChannel, setIsSavingChannel] = useState(false);

  // Delete Confirmation Sheet
  const [deleteTarget, setDeleteTarget] = useState<{
    type: 'channel' | 'account';
    id: number;
    name: string;
  } | null>(null);
  const [isDeleting, setIsDeleting] = useState(false);

  // Store Edit Form
  const [storeName, setStoreName] = useState('');
  const [storeSlug, setStoreSlug] = useState('');
  const [storeTagline, setStoreTagline] = useState('');
  const [storeDesc, setStoreDesc] = useState('');
  const [storeColor, setStoreColor] = useState('#0D9488');
  const [isPublished, setIsPublished] = useState(true);

  // Webstore Product Visibility
  const [webstoreMode, setWebstoreMode] = useState<
    'all_except_excluded' | 'selected_only'
  >('all_except_excluded');
  const [excludedVariantIds, setExcludedVariantIds] = useState<number[]>([]);
  const [includedVariantIds, setIncludedVariantIds] = useState<number[]>([]);
  const [webstoreProducts, setWebstoreProducts] = useState<
    Array<{
      product_variant_id: number;
      product_name: string;
      variant_name?: string | null;
      sku: string;
      category: string;
      price: number;
    }>
  >([]);
  const [webstoreSearch, setWebstoreSearch] = useState('');
  const [isSavingWebstoreCatalog, setIsSavingWebstoreCatalog] = useState(false);

  const showNotification = (msg: string) => {
    setErrorBanner(null);
    setNotification(msg);
    setTimeout(() => setNotification(null), 4000);
  };

  const showError = (msg: string) => {
    setNotification(null);
    setErrorBanner(msg);
    setTimeout(() => setErrorBanner(null), 6000);
  };

  const loadData = useCallback(
    async (queryOverride?: string) => {
      setIsLoading(true);
      try {
        const effectiveQuery =
          queryOverride !== undefined ? queryOverride : searchQuery;
        const [
          orderResult,
          channelData,
          accountData,
          logData,
          storeData,
          whData,
          settingsRes,
          pmList,
          wsCatalog,
          providerList,
        ] = await Promise.all([
          canOrderQueue
            ? omnichannelService.getOrdersWithMeta(
                statusFilter,
                effectiveQuery,
                periodFilter,
                customStartDate,
                customEndDate
              )
            : Promise.resolve({
                orders: [],
                statusCounts: {
                  all: 0,
                  pending: 0,
                  confirmed: 0,
                  processing: 0,
                  shipped: 0,
                  delivered: 0,
                  cancelled: 0,
                },
              }),
          canMarketplace ? omnichannelService.getChannels() : Promise.resolve([]),
          canMarketplace
            ? omnichannelService.getAccounts().catch(() => [])
            : Promise.resolve([]),
          canMarketplace
            ? omnichannelService.getSyncLogs().catch(() => [])
            : Promise.resolve([]),
          canOnlineStore ? omnichannelService.getStore() : Promise.resolve(null),
          inventoryService.getWarehouses(),
          omnichannelService.getSettings().catch(() => null),
          posService.getPaymentMethods(),
          canOnlineStore
            ? omnichannelService.getWebstoreCatalog().catch(() => null)
            : Promise.resolve(null),
          omnichannelService
            .getShippingProviders({ only_active: true })
            .catch(() => []),
        ]);

        setOrders(orderResult.orders);
        setStatusCounts(orderResult.statusCounts);
        setChannels(channelData);
        setAccounts(accountData);
        setSyncLogs(logData);
        setPaymentMethods(pmList);
        if (Array.isArray(providerList)) {
          setShippingProviders(providerList);
        }
        if (pmList.length > 0) {
          setConfirmPaymentMethodId((prev) =>
            pmList.some((m: ApiPaymentMethod) => m.id === prev) ? prev : pmList[0].id
          );
        }
        if (wsCatalog) {
          setWebstoreMode(wsCatalog.visibility_mode);
          setExcludedVariantIds(wsCatalog.excluded_variant_ids || []);
          setIncludedVariantIds(wsCatalog.included_variant_ids || []);
          setWebstoreProducts(wsCatalog.products || []);
        }
        if (storeData) {
          setStoreProfile(storeData);
          setStoreName(storeData.name);
          setStoreSlug(storeData.slug);
          setStoreTagline(storeData.tagline || '');
          setStoreDesc(storeData.description || '');
          setStoreColor(storeData.primary_color || '#0D9488');
          setIsPublished(storeData.is_published);
        }
        if (whData && whData.length > 0) {
          setWarehouses(whData);
        }
        if (settingsRes) {
          setOmniSettings(settingsRes.settings);
          setEmployees(settingsRes.employees || []);
          setConfirmWarehouseId(
            settingsRes.settings.default_warehouse_id || whData?.[0]?.id || 1
          );
        } else if (whData && whData.length > 0) {
          setConfirmWarehouseId(whData[0].id);
        }
        if (branches.length === 0) {
          storeSettingsService
            .getAll()
            .then((b) => {
              if (b?.branches) setBranches(b.branches);
            })
            .catch(() => {});
        }
      } catch (err: any) {
        console.warn('Gagal memuat data omnichannel:', err);
      } finally {
        setIsLoading(false);
      }
    },
    [
      canOrderQueue,
      canMarketplace,
      canOnlineStore,
      statusFilter,
      periodFilter,
      customStartDate,
      customEndDate,
      searchQuery,
      branches.length,
    ]
  );

  useEffect(() => {
    const allowed: OmniTab[] = [];
    if (canOrderQueue) allowed.push('orders');
    if (canMarketplace) allowed.push('channels');
    if (canOnlineStore) {
      allowed.push('store_settings');
      allowed.push('store_appearance');
      allowed.push('shipping');
    }
    allowed.push('omni_settings');

    if (!allowed.includes(activeTab)) {
      setActiveTab(allowed[0]);
    }
  }, [activeTab, canOrderQueue, canMarketplace, canOnlineStore]);

  useEffect(() => {
    const timer = setTimeout(() => {
      void loadData();
    }, 220);
    return () => clearTimeout(timer);
  }, [loadData]);

  const handleRefresh = async (e: CustomEvent) => {
    await loadData();
    e.detail.complete();
  };

  const handleSyncNow = async () => {
    setIsSyncing(true);
    try {
      const res = await omnichannelService.syncChannels();
      showNotification(res.message || 'Sinkronisasi multichannel berhasil!');
      void loadData();
    } catch (err: any) {
      showError(`Gagal sinkronisasi: ${err.message}`);
    } finally {
      setIsSyncing(false);
    }
  };

  const handleConfirmOrder = async () => {
    if (!selectedOrderForConfirm) return;
    setIsConfirming(true);
    try {
      await omnichannelService.confirmOrder(
        selectedOrderForConfirm.id,
        confirmWarehouseId,
        activeBranchId || omniSettings.default_branch_id || 1,
        confirmPaymentMethodId,
        undefined,
        confirmFeeAmount,
        confirmTaxWithheld,
        confirmTaxMode
      );
      showNotification(
        `Pesanan ${selectedOrderForConfirm.order_number} berhasil dikonfirmasi & stok gudang dipotong.`
      );
      setSelectedOrderForConfirm(null);
      setDetailOrder(null);
      window.dispatchEvent(new CustomEvent('salampos:omnichannel-updated'));
      void loadData();
    } catch (err: any) {
      showError(`Gagal konfirmasi pesanan: ${err.message}`);
    } finally {
      setIsConfirming(false);
    }
  };

  const getSenderLabelInfo = () => {
    const info = getEffectiveStoreInfo();
    const wh = warehouses.find(
      (w: any) => Number(w.id) === Number(omniSettings.default_warehouse_id)
    );
    return {
      storeName: storeName || info.storeName || 'SalamPOS',
      storeSlug: storeSlug || storeProfile?.slug || '',
      branchName: wh?.name || info.branchName || 'Gudang Online',
      storeAddress: wh?.address || info.storeAddress || '',
      storePhone: info.storePhone || '',
    };
  };

  const masterCourierNames = useMemo(() => {
    const names = shippingProviders
      .filter((p) => p.is_active !== false && String(p.name || '').trim() !== '')
      .map((p) => String(p.name).trim());
    if (!names.some((n) => n.toLowerCase() === 'kurir toko')) {
      names.unshift('Kurir Toko');
    } else {
      names.sort((a, b) =>
        a.toLowerCase() === 'kurir toko'
          ? -1
          : b.toLowerCase() === 'kurir toko'
          ? 1
          : a.localeCompare(b)
      );
    }
    return Array.from(new Set(names));
  }, [shippingProviders]);

  const openShippingModal = (order: OmnichannelOrder) => {
    const meta = extractShippingMeta(order.notes);
    const initialCourier = meta.courier || 'Kurir Toko';
    const isPreset = masterCourierNames.includes(initialCourier);
    setShippingModalOrder(order);
    setShippingCourierSelect(isPreset ? initialCourier : '__custom__');
    setShippingCourier(initialCourier);
    setShippingResi(meta.trackingNumber || '');
    setShippingOriginalResi(meta.trackingNumber || '');
  };

  const handleUpdateOrderStatus = async (
    order: OmnichannelOrder,
    nextStatus: 'processing' | 'shipped' | 'delivered'
  ) => {
    if (nextStatus === 'shipped') {
      openShippingModal(order);
      return;
    }
    try {
      await omnichannelService.updateOrderStatus(order.id, nextStatus);
      showNotification(`Status pesanan ${order.order_number} diperbarui.`);
      setDetailOrder(null);
      window.dispatchEvent(new CustomEvent('salampos:omnichannel-updated'));
      void loadData();
    } catch (err: any) {
      showError(`Gagal memperbarui status: ${err.message}`);
    }
  };

  const handleSubmitShipping = async (andPrint: boolean) => {
    if (!shippingModalOrder) return;
    const courierName = shippingCourier.trim() || 'Kurir Toko';
    const trackingNumber = shippingResi.trim() || undefined;
    setIsUpdatingShipping(true);
    try {
      const updated = await omnichannelService.updateOrderStatus(
        shippingModalOrder.id,
        'shipped',
        courierName,
        trackingNumber
      );
      const finalTracking =
        updated?.tracking_number ||
        extractShippingMeta(updated?.notes).trackingNumber ||
        trackingNumber;
      if (andPrint) {
        const printed = openShippingLabelsPrintWindow(
          [shippingModalOrder],
          getSenderLabelInfo(),
          labelPrintLayout,
          {
            [shippingModalOrder.id]: {
              courier: courierName,
              trackingNumber: finalTracking,
            },
          }
        );
        if (!printed) {
          showError(
            'Popup cetak resi diblokir browser. Izinkan popup untuk mencetak label.'
          );
        }
      }
      showNotification(
        `Pesanan ${shippingModalOrder.order_number} dikirim melalui ${courierName}.`
      );
      setShippingModalOrder(null);
      setDetailOrder(null);
      window.dispatchEvent(new CustomEvent('salampos:omnichannel-updated'));
      void loadData();
    } catch (err: any) {
      showError(`Gagal memproses pengiriman: ${err.message}`);
    } finally {
      setIsUpdatingShipping(false);
    }
  };

  const executeCancelOrder = async () => {
    if (!pendingCancelOrderId) return;
    const orderId = pendingCancelOrderId;
    setPendingCancelOrderId(null);
    try {
      await omnichannelService.cancelOrder(orderId);
      showNotification(
        'Pesanan dibatalkan dan reservasi stok berhasil dilepaskan.'
      );
      setDetailOrder(null);
      void loadData();
    } catch (err: any) {
      showError(`Gagal membatalkan pesanan: ${err.message}`);
    }
  };

  const printableOrders = useMemo(
    () =>
      orders.filter((o) =>
        ['confirmed', 'processing', 'shipped'].includes(o.status)
      ),
    [orders]
  );

  const toggleOrderSelect = (orderId: number) => {
    setSelectedOrderIds((prev) =>
      prev.includes(orderId)
        ? prev.filter((id) => id !== orderId)
        : [...prev, orderId]
    );
  };

  const handlePrintSingleLabel = (order: OmnichannelOrder) => {
    const printed = openShippingLabelsPrintWindow(
      [order],
      getSenderLabelInfo(),
      labelPrintLayout
    );
    if (!printed) {
      showError(
        'Popup cetak resi diblokir browser. Izinkan popup untuk mencetak resi.'
      );
    }
  };

  const handlePrintBulkLabels = () => {
    const chosen = orders.filter((o) => selectedOrderIds.includes(o.id));
    if (chosen.length === 0) return;
    const printed = openShippingLabelsPrintWindow(
      chosen,
      getSenderLabelInfo(),
      labelPrintLayout
    );
    if (!printed) {
      showError(
        'Popup cetak resi massal diblokir browser. Izinkan popup untuk mencetak resi.'
      );
    }
  };

  const handleToggleChannel = async (id: number) => {
    try {
      await omnichannelService.toggleChannel(id);
      showNotification('Status saluran penjualan diperbarui.');
      void loadData();
    } catch (err: any) {
      showError(`Gagal mengubah status saluran: ${err.message}`);
    }
  };

  const handleCreateChannel = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!newChannelName.trim()) {
      showError('Nama saluran wajib diisi.');
      return;
    }
    setIsSavingChannel(true);
    try {
      await omnichannelService.createChannel({
        name: newChannelName.trim(),
        channel_type: newChannelType,
        code: newChannelCode.trim() || undefined,
      });
      setIsNewChannelModalOpen(false);
      setNewChannelName('');
      setNewChannelCode('');
      showNotification('Saluran penjualan baru berhasil ditambahkan.');
      void loadData();
    } catch (err: any) {
      showError(`Gagal menambah saluran: ${err.message}`);
    } finally {
      setIsSavingChannel(false);
    }
  };

  const openChannelRulesModal = (ch: SalesChannelItem) => {
    setRuleChannel(ch);
    setRuleFeePercent(Number(ch.fee_percent || 0));
    setRuleFixedFee(Number(ch.fixed_fee || 0));
    setRuleTaxMode(
      ch.tax_mode === 'withheld_by_marketplace' || ch.tax_mode === 'non_taxable'
        ? ch.tax_mode
        : 'store_tax'
    );
  };

  const handleSaveChannelRules = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!ruleChannel) return;
    setIsSavingRules(true);
    try {
      await omnichannelService.updateChannelRules(ruleChannel.id, {
        fee_percent: ruleFeePercent,
        fixed_fee: ruleFixedFee,
        tax_mode: ruleTaxMode,
      });
      setRuleChannel(null);
      showNotification(
        `Aturan biaya & pajak ${ruleChannel.name} berhasil disimpan.`
      );
      void loadData();
    } catch (err: any) {
      showError(`Gagal menyimpan aturan saluran: ${err.message}`);
    } finally {
      setIsSavingRules(false);
    }
  };

  const openSkuMappingModal = async (ch: SalesChannelItem) => {
    setSkuMapChannel(ch);
    setNewExternalSku('');
    try {
      const res = await omnichannelService.getChannelSkuMappings(ch.id);
      setSkuMappings(res.mappings || []);
      setSkuMapVariants(res.variants || []);
      setNewMapVariantId(res.variants?.[0]?.product_variant_id || 0);
    } catch (err: any) {
      showError(`Gagal memuat pemetaan SKU: ${err.message}`);
    }
  };

  const handleSaveSkuMapping = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!skuMapChannel || !newExternalSku.trim() || !newMapVariantId) return;
    setIsSavingSkuMap(true);
    try {
      await omnichannelService.saveChannelSkuMapping(skuMapChannel.id, {
        external_sku: newExternalSku.trim(),
        product_variant_id: newMapVariantId,
      });
      setNewExternalSku('');
      const res = await omnichannelService.getChannelSkuMappings(
        skuMapChannel.id
      );
      setSkuMappings(res.mappings || []);
      showNotification(
        `Pemetaan SKU untuk ${skuMapChannel.name} berhasil disimpan.`
      );
    } catch (err: any) {
      showError(`Gagal menyimpan pemetaan SKU: ${err.message}`);
    } finally {
      setIsSavingSkuMap(false);
    }
  };

  const handleDeleteSkuMapping = async (extSku: string) => {
    if (!skuMapChannel) return;
    try {
      await omnichannelService.deleteChannelSkuMapping(skuMapChannel.id, extSku);
      setSkuMappings((prev) => prev.filter((m) => m.external_sku !== extSku));
      showNotification(`Pemetaan SKU ${extSku} dihapus.`);
    } catch (err: any) {
      showError(`Gagal menghapus pemetaan SKU: ${err.message}`);
    }
  };

  const handleSimulateMarketplaceOrder = async (channelId?: number) => {
    setIsSyncing(true);
    try {
      const order = await omnichannelService.simulateMarketplaceOrder(channelId);
      showNotification(
        `Simulasi order ${order.order_number} berhasil masuk ke antrean Pesanan Online.`
      );
      window.dispatchEvent(new CustomEvent('salampos:omnichannel-updated'));
      setActiveTab('orders');
      void loadData();
    } catch (err: any) {
      showError(`Gagal simulasi order: ${err.message}`);
    } finally {
      setIsSyncing(false);
    }
  };

  const openAccountModal = (
    acc?: SalesChannelAccountItem,
    presetChannelId?: number
  ) => {
    if (acc) {
      setEditingAccountId(acc.id);
      setAccChannelId(acc.sales_channel_id);
      setAccName(acc.account_name);
      setAccShopId(acc.external_shop_id || '');
      setAccToken('');
      setAccSyncInventory(acc.sync_inventory);
      setAccSyncOrders(acc.sync_orders);
    } else {
      setEditingAccountId(undefined);
      setAccChannelId(presetChannelId || channels[0]?.id || 1);
      setAccName('');
      setAccShopId('');
      setAccToken('');
      setAccSyncInventory(true);
      setAccSyncOrders(true);
    }
    setIsAccountModalOpen(true);
  };

  const handleSaveAccount = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!accName.trim()) {
      showError('Nama akun / toko wajib diisi.');
      return;
    }
    setIsSavingAccount(true);
    try {
      await omnichannelService.saveAccount({
        id: editingAccountId,
        sales_channel_id: accChannelId,
        account_name: accName.trim(),
        external_shop_id: accShopId.trim() || undefined,
        auth_token: accToken.trim() || undefined,
        sync_inventory: accSyncInventory,
        sync_orders: accSyncOrders,
        is_active: true,
      });
      setIsAccountModalOpen(false);
      showNotification('Akun saluran marketplace berhasil disimpan.');
      void loadData();
    } catch (err: any) {
      showError(`Gagal menyimpan akun saluran: ${err.message}`);
    } finally {
      setIsSavingAccount(false);
    }
  };

  const handleToggleAccount = async (id: number) => {
    try {
      await omnichannelService.toggleAccount(id);
      showNotification('Status akun saluran diperbarui.');
      void loadData();
    } catch (err: any) {
      showError(`Gagal mengubah status akun: ${err.message}`);
    }
  };

  const confirmDeleteTarget = async () => {
    if (!deleteTarget) return;
    setIsDeleting(true);
    try {
      if (deleteTarget.type === 'channel') {
        await omnichannelService.deleteChannel(deleteTarget.id);
        showNotification(`Saluran "${deleteTarget.name}" dihapus.`);
      } else {
        await omnichannelService.deleteAccount(deleteTarget.id);
        showNotification(`Akun "${deleteTarget.name}" dihapus.`);
      }
      setDeleteTarget(null);
      void loadData();
    } catch (err: any) {
      showError(`Gagal menghapus: ${err.message}`);
    } finally {
      setIsDeleting(false);
    }
  };

  const handleSaveStoreSettings = async () => {
    setIsSavingSettings(true);
    try {
      await omnichannelService.updateStore({
        name: storeName,
        slug: storeSlug,
        tagline: storeTagline,
        description: storeDesc,
        primary_color: storeColor,
        is_published: isPublished,
      });
      showNotification('Pengaturan toko online berhasil disimpan.');
      void loadData();
    } catch (err: any) {
      showError(`Gagal menyimpan pengaturan: ${err.message}`);
    } finally {
      setIsSavingSettings(false);
    }
  };

  const handleSaveWebstoreCatalog = async () => {
    setIsSavingWebstoreCatalog(true);
    try {
      await omnichannelService.saveWebstoreCatalog({
        visibility_mode: webstoreMode,
        excluded_variant_ids: excludedVariantIds,
        included_variant_ids: includedVariantIds,
      });
      showNotification('Daftar produk tayang Webstore berhasil disimpan.');
    } catch (err: any) {
      showError(`Gagal menyimpan daftar produk webstore: ${err.message}`);
    } finally {
      setIsSavingWebstoreCatalog(false);
    }
  };

  const handleSaveOmniSettings = async (e: React.FormEvent) => {
    e.preventDefault();
    setIsSavingSettings(true);
    try {
      const res = await omnichannelService.updateSettings(omniSettings);
      setOmniSettings(res.settings);
      showNotification('Pengaturan operasional Omnichannel berhasil disimpan.');
    } catch (err: any) {
      showError(`Gagal menyimpan pengaturan: ${err.message}`);
    } finally {
      setIsSavingSettings(false);
    }
  };

  const filteredWebstoreProducts = useMemo(() => {
    const q = webstoreSearch.trim().toLowerCase();
    if (!q) return webstoreProducts.slice(0, 60);
    return webstoreProducts
      .filter(
        (p) =>
          p.product_name.toLowerCase().includes(q) ||
          (p.sku || '').toLowerCase().includes(q) ||
          (p.category || '').toLowerCase().includes(q)
      )
      .slice(0, 60);
  }, [webstoreProducts, webstoreSearch]);

  const tabItems: Array<{ id: OmniTab; label: string; count?: number }> =
    useMemo(() => {
      const list: Array<{ id: OmniTab; label: string; count?: number }> = [];
      if (canOrderQueue)
        list.push({ id: 'orders', label: 'Pesanan', count: orders.length });
      if (canMarketplace)
        list.push({
          id: 'channels',
          label: 'Kanal & SKU',
          count: channels.length,
        });
      if (canOnlineStore) {
        list.push({ id: 'store_settings', label: 'Storefront' });
        list.push({ id: 'store_appearance', label: 'Tampilan' });
        list.push({ id: 'shipping', label: 'Kurir & Tarif' });
      }
      list.push({ id: 'omni_settings', label: 'Pengaturan' });
      return list;
    }, [
      canOrderQueue,
      canMarketplace,
      canOnlineStore,
      orders.length,
      channels.length,
    ]);

  const storefrontUrl = getStorefrontUrl(storeSlug || storeProfile?.slug || '');

  return (
    <IonContent className="bg-[#f1f5f9] density-standard">
      <IonRefresher slot="fixed" onIonRefresh={handleRefresh}>
        <IonRefresherContent pullingText="Tarik untuk menyegarkan..." />
      </IonRefresher>

      {/* TOP STICKY SURFACE: Gabungkan Underline Sub-Tabs + Pencarian + Filter Status secara ringkas */}
      <div className="sticky top-0 z-20 bg-white/95 backdrop-blur-md border-b border-slate-200/80">
        {/* Baris 1: Underline Sub-Tabs + Aksi Cepat Ringkas */}
        <div className="px-3.5 flex items-center justify-between gap-2 border-b border-slate-100">
          <div className="flex items-center gap-4 overflow-x-auto scrollbar-none">
            {tabItems.map((tab) => {
              const isActive = activeTab === tab.id;
              return (
                <button
                  key={tab.id}
                  type="button"
                  onClick={() => setActiveTab(tab.id)}
                  className={`relative h-11 text-[13px] whitespace-nowrap shrink-0 inline-flex items-center gap-1.5 transition-colors cursor-pointer ${
                    isActive
                      ? 'font-bold text-[#0F766E]'
                      : 'font-medium text-slate-500 hover:text-slate-800'
                  }`}
                >
                  <span>{tab.label}</span>
                  {typeof tab.count === 'number' && (
                    <span
                      className={`text-[11px] font-mono tabular-nums ${
                        isActive ? 'text-[#0F766E]' : 'text-slate-400'
                      }`}
                    >
                      {tab.count}
                    </span>
                  )}
                  {isActive && (
                    <span className="absolute bottom-0 inset-x-0 h-[2.5px] rounded-t-full bg-[#0D9488]" />
                  )}
                </button>
              );
            })}
          </div>

          <div className="flex items-center gap-1 shrink-0">
            {canOnlineStore && (
              <a
                href={storefrontUrl}
                target="_blank"
                rel="noreferrer"
                aria-label="Buka Storefront"
                title="Buka Storefront"
                className="w-9 h-9 rounded-xl text-slate-600 hover:bg-slate-100 inline-flex items-center justify-center active:scale-95 transition"
              >
                <IonIcon icon={storefrontOutline} className="text-[18px]" />
              </a>
            )}
            {canMarketplace && (
              <button
                type="button"
                onClick={handleSyncNow}
                disabled={isSyncing}
                aria-label="Sinkronisasi Stok"
                title="Sinkronisasi Stok"
                className="h-8 px-2.5 rounded-lg bg-teal-50 text-[#0F766E] hover:bg-teal-100 text-[12px] font-semibold inline-flex items-center gap-1 active:scale-95 transition disabled:opacity-60 cursor-pointer"
              >
                <IonIcon
                  icon={syncOutline}
                  className={`text-[15px] ${isSyncing ? 'animate-spin' : ''}`}
                />
                <span>{isSyncing ? 'Sinkron...' : 'Sinkron'}</span>
              </button>
            )}
          </div>
        </div>

        {/* Baris 2 & 3: Pencarian + Filter + Status Pill (hanya saat tab Pesanan aktif) */}
        {activeTab === 'orders' && canOrderQueue && (
          <div className="px-3.5 pt-2 pb-2 space-y-2">
            <div className="flex items-center gap-2">
              <div className="flex-1 min-w-0">
                <IonSearchbar
                  value={searchQuery}
                  onIonInput={(e) => setSearchQuery(e.detail.value || '')}
                  placeholder="Cari no. order atau pembeli..."
                  debounce={250}
                  className="!p-0 [--background:#f1f5f9] [--border-radius:10px] [--box-shadow:none] h-10"
                />
              </div>
              <button
                type="button"
                onClick={() => setIsFilterSheetOpen(true)}
                className={`h-10 px-3 rounded-xl border text-xs font-semibold inline-flex items-center gap-1.5 shrink-0 transition cursor-pointer ${
                  periodFilter !== 'all'
                    ? 'bg-teal-50 border-[#0D9488] text-[#0F766E]'
                    : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-50'
                }`}
              >
                <IonIcon icon={funnelOutline} className="text-sm" />
                <span>Filter</span>
              </button>
            </div>

            <div className="flex items-center gap-1.5 overflow-x-auto scrollbar-none pb-0.5">
              {[
                { id: 'all', label: 'Semua' },
                { id: 'pending', label: 'Menunggu' },
                { id: 'confirmed', label: 'Dikonfirmasi' },
                { id: 'processing', label: 'Dipacking' },
                { id: 'shipped', label: 'Dikirim' },
                { id: 'delivered', label: 'Selesai' },
                { id: 'cancelled', label: 'Dibatalkan' },
              ].map((st) => {
                const count = statusCounts[st.id] ?? 0;
                const isActive = statusFilter === st.id;
                return (
                  <button
                    key={st.id}
                    type="button"
                    onClick={() => setStatusFilter(st.id)}
                    className={`min-h-[32px] px-3 rounded-full text-xs font-bold whitespace-nowrap shrink-0 inline-flex items-center gap-1.5 transition-colors cursor-pointer ${
                      isActive
                        ? 'bg-teal-50 text-[#0F766E] border border-teal-300'
                        : 'bg-white text-slate-600 border border-slate-200'
                    }`}
                  >
                    <span>{st.label}</span>
                    <span
                      className={`px-1.5 py-0.5 rounded-full text-[10px] font-black leading-none tabular-nums ${
                        st.id === 'pending' && count > 0
                          ? 'bg-amber-100 text-amber-800'
                          : isActive
                          ? 'bg-teal-100 text-[#115E59]'
                          : 'bg-slate-100 text-slate-500'
                      }`}
                    >
                      {count}
                    </span>
                  </button>
                );
              })}
            </div>
          </div>
        )}
      </div>

      <div className="sp-page-container px-3.5 pt-3 pb-[calc(7.5rem+env(safe-area-inset-bottom,0px))] md:pb-8">
        {/* Feedback Banners */}
        {notification && (
          <div className="px-3.5 py-2.5 rounded-xl bg-emerald-50 border border-emerald-200/80 text-xs font-medium text-emerald-900 flex items-center justify-between gap-2">
            <div className="flex items-center gap-2 min-w-0">
              <IonIcon
                icon={checkmarkCircleOutline}
                className="text-base text-emerald-600 shrink-0"
              />
              <span className="leading-snug">{notification}</span>
            </div>
            <button
              type="button"
              onClick={() => setNotification(null)}
              className="text-emerald-700 font-bold px-1.5 py-0.5"
            >
              ×
            </button>
          </div>
        )}

        {errorBanner && (
          <div className="px-3.5 py-2.5 rounded-xl bg-rose-50 border border-rose-200/80 text-xs font-medium text-rose-900 flex items-center justify-between gap-2">
            <div className="flex items-center gap-2 min-w-0">
              <IonIcon
                icon={closeCircleOutline}
                className="text-base text-rose-600 shrink-0"
              />
              <span className="leading-snug">{errorBanner}</span>
            </div>
            <button
              type="button"
              onClick={() => setErrorBanner(null)}
              className="text-rose-700 font-bold px-1.5 py-0.5"
            >
              ×
            </button>
          </div>
        )}

        {/* ================= TAB 1: PESANAN ONLINE ================= */}
        {activeTab === 'orders' && canOrderQueue && (
          <div className="space-y-3">

            {/* Order List Cards */}
            {isLoading && orders.length === 0 ? (
              <div className="salampos-card-elevated p-10 flex flex-col items-center justify-center gap-2 text-slate-500">
                <IonSpinner name="crescent" color="primary" />
                <p className="text-xs font-semibold">Memuat pesanan online...</p>
              </div>
            ) : orders.length === 0 ? (
              <div className="salampos-card-elevated p-8 text-center space-y-1.5">
                <IonIcon
                  icon={storefrontOutline}
                  className="text-3xl text-slate-300"
                />
                <p className="text-sm font-extrabold text-slate-700">
                  Belum Ada Pesanan Online
                </p>
                <p className="text-xs text-slate-500">
                  Pesanan dari Storefront atau saluran marketplace akan muncul di
                  sini.
                </p>
              </div>
            ) : (
              <div className="space-y-2.5">
                {orders.map((order) => {
                  const statusMeta =
                    ORDER_STATUS_META[order.status] || ORDER_STATUS_META.pending;
                  const payMeta =
                    PAYMENT_STATUS_META[order.payment_status] ||
                    PAYMENT_STATUS_META.unpaid;
                  const shippingMeta = extractShippingMeta(order.notes);
                  const isPrintable = ['confirmed', 'processing', 'shipped'].includes(
                    order.status
                  );
                  const isSelected = selectedOrderIds.includes(order.id);
                  const firstItem = order.items?.[0];
                  const extraCount = Math.max(0, (order.items?.length || 0) - 1);

                  return (
                    <div
                      key={order.id}
                      className="salampos-card-elevated p-3.5 space-y-2.5"
                    >
                      {/* Top row */}
                      <div
                        onClick={() => setDetailOrder(order)}
                        className="cursor-pointer space-y-2"
                      >
                        <div className="flex items-start justify-between gap-2">
                          <div className="flex items-center gap-2 min-w-0">
                            {isPrintable && (
                              <input
                                type="checkbox"
                                checked={isSelected}
                                onClick={(e) => e.stopPropagation()}
                                onChange={() => toggleOrderSelect(order.id)}
                                aria-label={`Pilih ${order.order_number}`}
                                className="w-4 h-4 rounded border-slate-300 text-[#0D9488] shrink-0"
                              />
                            )}
                            <div className="min-w-0">
                              <p className="text-xs font-extrabold text-slate-900 tabular-nums truncate">
                                {order.order_number}
                              </p>
                              <p className="text-[11px] text-slate-400 tabular-nums">
                                {formatShortDate(order.created_at)}
                              </p>
                            </div>
                          </div>

                          <div className="flex items-center gap-1 shrink-0">
                            <span
                              className={`px-2 py-0.5 rounded-full text-[10px] font-bold border ${statusMeta.badgeClass}`}
                            >
                              {statusMeta.label}
                            </span>
                            <span
                              className={`px-2 py-0.5 rounded-full text-[10px] font-bold ${payMeta.badgeClass}`}
                            >
                              {payMeta.label}
                            </span>
                          </div>
                        </div>

                        {/* Customer & Shipping summary */}
                        <div className="flex items-center justify-between gap-2 text-xs">
                          <div className="min-w-0">
                            <p className="font-bold text-slate-800 truncate">
                              {order.customer_name || 'Pelanggan Online'}
                            </p>
                            <p className="text-[11px] text-slate-500 truncate">
                              {order.delivery_method === 'pickup'
                                ? 'Ambil di Toko'
                                : shippingMeta.courier ||
                                  order.shipping_service_name ||
                                  order.shipping_city ||
                                  'Pengiriman'}
                              {shippingMeta.trackingNumber
                                ? ` • Resi: ${shippingMeta.trackingNumber}`
                                : ''}
                            </p>
                          </div>
                          <div className="text-right shrink-0">
                            <p className="text-sm font-black text-[#0D9488] tabular-nums">
                              {formatRupiah(order.grand_total)}
                            </p>
                            <p className="text-[10px] font-semibold text-slate-400">
                              {formatChannel(order.payment_method)}
                            </p>
                          </div>
                        </div>

                        {/* Item summary */}
                        {firstItem && (
                          <div className="px-2.5 py-1.5 rounded-xl bg-slate-50 border border-slate-100 text-[11px] text-slate-600 flex items-center justify-between gap-2">
                            <span className="truncate font-semibold">
                              {(firstItem.product_name && firstItem.product_name !== 'Produk'
                                ? firstItem.product_name
                                : (firstItem.variant?.product as any)?.product_name ||
                                  firstItem.variant?.product?.name ||
                                  firstItem.product_name ||
                                  'Produk')}{' '}
                              × {Number(firstItem.quantity || 0).toLocaleString('id-ID')}
                            </span>
                            {extraCount > 0 && (
                              <span className="text-[10px] font-bold text-[#0D9488] shrink-0">
                                +{extraCount} item lagi
                              </span>
                            )}
                          </div>
                        )}
                      </div>

                      {/* Action Buttons Row */}
                      <div className="flex flex-wrap items-center gap-1.5 pt-1 border-t border-slate-100">
                        {order.status === 'pending' && (
                          <>
                            <button
                              type="button"
                              onClick={() => {
                                setSelectedOrderForConfirm(order);
                                setConfirmFeeAmount(0);
                                setConfirmTaxWithheld(0);
                                setConfirmTaxMode('store_tax');
                              }}
                              className="flex-1 min-h-[36px] px-3 rounded-xl bg-[#0D9488] text-white text-xs font-bold"
                            >
                              Konfirmasi
                            </button>
                            {canVerifyPaymentProofs &&
                              (order.payment_status === 'pending_verification' ||
                                (order.payment_proofs?.length || 0) > 0) && (
                                <button
                                  type="button"
                                  onClick={() => setProofVerificationOrder(order)}
                                  className="min-h-[36px] px-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-xs font-bold"
                                >
                                  Cek Bukti
                                </button>
                              )}
                            <button
                              type="button"
                              onClick={() => setPendingCancelOrderId(order.id)}
                              className="min-h-[36px] px-3 rounded-xl bg-rose-50 text-rose-700 text-xs font-bold"
                            >
                              Batal
                            </button>
                          </>
                        )}

                        {order.status === 'confirmed' && (
                          <>
                            <button
                              type="button"
                              onClick={() =>
                                handleUpdateOrderStatus(order, 'processing')
                              }
                              className="flex-1 min-h-[36px] px-3 rounded-xl bg-indigo-600 text-white text-xs font-bold"
                            >
                              Proses Packing
                            </button>
                            <button
                              type="button"
                              onClick={() => openShippingModal(order)}
                              className="min-h-[36px] px-3 rounded-xl bg-purple-50 text-purple-700 border border-purple-200 text-xs font-bold"
                            >
                              Kirim
                            </button>
                            <button
                              type="button"
                              onClick={() => handlePrintSingleLabel(order)}
                              className="min-h-[36px] px-3 rounded-xl bg-slate-100 text-slate-700 text-xs font-bold"
                            >
                              Resi
                            </button>
                          </>
                        )}

                        {order.status === 'processing' && (
                          <>
                            <button
                              type="button"
                              onClick={() => openShippingModal(order)}
                              className="flex-1 min-h-[36px] px-3 rounded-xl bg-purple-600 text-white text-xs font-bold"
                            >
                              Kirim &amp; Input Resi
                            </button>
                            <button
                              type="button"
                              onClick={() => handlePrintSingleLabel(order)}
                              className="min-h-[36px] px-3 rounded-xl bg-slate-100 text-slate-700 text-xs font-bold"
                            >
                              Resi
                            </button>
                          </>
                        )}

                        {order.status === 'shipped' && (
                          <>
                            <button
                              type="button"
                              onClick={() =>
                                handleUpdateOrderStatus(order, 'delivered')
                              }
                              className="flex-1 min-h-[36px] px-3 rounded-xl bg-emerald-600 text-white text-xs font-bold"
                            >
                              Tandai Selesai
                            </button>
                            <button
                              type="button"
                              onClick={() => handlePrintSingleLabel(order)}
                              className="min-h-[36px] px-3 rounded-xl bg-slate-100 text-slate-700 text-xs font-bold"
                            >
                              Resi
                            </button>
                          </>
                        )}

                        <button
                          type="button"
                          onClick={() => setDetailOrder(order)}
                          className="min-h-[36px] px-3 rounded-xl bg-slate-50 border border-slate-200 text-slate-700 text-xs font-bold"
                        >
                          Detail
                        </button>
                      </div>
                    </div>
                  );
                })}
              </div>
            )}
          </div>
        )}

        {/* ================= TAB 2: KANAL & PEMETAAN SKU ================= */}
        {activeTab === 'channels' && canMarketplace && (
          <div className="space-y-3">
            {/* Quick Action Buttons */}
            <div className="grid grid-cols-2 gap-2">
              <button
                type="button"
                onClick={() => setIsNewChannelModalOpen(true)}
                className="min-h-[40px] px-3 rounded-xl bg-[#0D9488] text-white text-xs font-bold inline-flex items-center justify-center gap-1.5"
              >
                <IonIcon icon={addOutline} />
                <span>Tambah Kanal</span>
              </button>
              <button
                type="button"
                onClick={() => openAccountModal()}
                className="min-h-[40px] px-3 rounded-xl bg-white border border-slate-200 text-slate-800 text-xs font-bold inline-flex items-center justify-center gap-1.5"
              >
                <IonIcon icon={addOutline} />
                <span>Akun Toko</span>
              </button>
              <button
                type="button"
                onClick={() => setIsSimulatorOpen(true)}
                className="min-h-[40px] px-3 rounded-xl bg-white border border-slate-200 text-slate-800 text-xs font-bold inline-flex items-center justify-center gap-1.5"
              >
                <IonIcon icon={calculatorOutline} className="text-[#0D9488]" />
                <span>Simulator Harga</span>
              </button>
              <button
                type="button"
                onClick={() => handleSimulateMarketplaceOrder()}
                disabled={isSyncing}
                className="min-h-[40px] px-3 rounded-xl bg-teal-50 border border-teal-200 text-[#0F766E] text-xs font-bold inline-flex items-center justify-center gap-1.5 disabled:opacity-60"
              >
                <IonIcon icon={globeOutline} />
                <span>Simulasi Order</span>
              </button>
            </div>

            {/* Daftar Saluran */}
            <div className="space-y-2">
              <p className="text-xs font-extrabold text-slate-700 px-1">
                Saluran Penjualan ({channels.length})
              </p>
              {channels.map((ch) => (
                <div
                  key={ch.id}
                  className="salampos-card-elevated p-3.5 space-y-2.5"
                >
                  <div className="flex items-start justify-between gap-2">
                    <div className="min-w-0">
                      <p className="text-sm font-extrabold text-slate-900 truncate">
                        {ch.name}
                      </p>
                      <p className="text-[11px] text-slate-500 uppercase font-semibold">
                        {ch.channel_type} • {ch.code}
                      </p>
                    </div>
                    <button
                      type="button"
                      onClick={() => handleToggleChannel(ch.id)}
                      className={`px-2.5 py-1 rounded-full text-[11px] font-bold ${
                        ch.is_active
                          ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                          : 'bg-slate-100 text-slate-500'
                      }`}
                    >
                      {ch.is_active ? 'Aktif' : 'Nonaktif'}
                    </button>
                  </div>

                  <div className="flex flex-wrap items-center gap-1.5 text-[11px] text-slate-600 tabular-nums">
                    <span className="px-2 py-0.5 rounded-lg bg-slate-50 border border-slate-200">
                      Komisi: {Number(ch.fee_percent || 0)}%
                    </span>
                    <span className="px-2 py-0.5 rounded-lg bg-slate-50 border border-slate-200">
                      Biaya Tetap: {formatRupiah(Number(ch.fixed_fee || 0))}
                    </span>
                  </div>

                  <div className="flex items-center gap-1.5 pt-1 border-t border-slate-100">
                    <button
                      type="button"
                      onClick={() => openChannelRulesModal(ch)}
                      className="flex-1 min-h-[36px] px-2.5 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-700"
                    >
                      Atur Biaya
                    </button>
                    <button
                      type="button"
                      onClick={() => openSkuMappingModal(ch)}
                      className="flex-1 min-h-[36px] px-2.5 rounded-xl bg-teal-50 border border-teal-200 text-xs font-bold text-[#0F766E]"
                    >
                      Pemetaan SKU
                    </button>
                    {!ch.is_default && (
                      <button
                        type="button"
                        onClick={() =>
                          setDeleteTarget({
                            type: 'channel',
                            id: ch.id,
                            name: ch.name,
                          })
                        }
                        aria-label={`Hapus ${ch.name}`}
                        className="min-h-[36px] px-2.5 rounded-xl bg-rose-50 text-rose-600"
                      >
                        <IonIcon icon={trashOutline} />
                      </button>
                    )}
                  </div>
                </div>
              ))}
            </div>

            {/* Daftar Akun Toko Terhubung */}
            <div className="space-y-2 pt-1">
              <p className="text-xs font-extrabold text-slate-700 px-1">
                Akun Toko Marketplace ({accounts.length})
              </p>
              {accounts.length === 0 ? (
                <div className="salampos-card-elevated p-4 text-center text-xs text-slate-500">
                  Belum ada akun toko marketplace terhubung.
                </div>
              ) : (
                accounts.map((acc) => (
                  <div
                    key={acc.id}
                    className="salampos-card-elevated p-3.5 space-y-2"
                  >
                    <div className="flex items-start justify-between gap-2">
                      <div className="min-w-0">
                        <p className="text-xs font-extrabold text-slate-900 truncate">
                          {acc.account_name}
                        </p>
                        <p className="text-[11px] text-slate-500">
                          {acc.channel?.name || 'Marketplace'}
                          {acc.external_shop_id
                            ? ` • ID: ${acc.external_shop_id}`
                            : ''}
                        </p>
                      </div>
                      <button
                        type="button"
                        onClick={() => handleToggleAccount(acc.id)}
                        className={`px-2.5 py-0.5 rounded-full text-[10px] font-bold ${
                          acc.is_active
                            ? 'bg-emerald-50 text-emerald-700'
                            : 'bg-slate-100 text-slate-500'
                        }`}
                      >
                        {acc.is_active ? 'Aktif' : 'Nonaktif'}
                      </button>
                    </div>
                    <div className="flex items-center gap-1.5 pt-1 border-t border-slate-100">
                      <button
                        type="button"
                        onClick={() => openAccountModal(acc)}
                        className="flex-1 min-h-[34px] rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-700"
                      >
                        Edit Akun
                      </button>
                      <button
                        type="button"
                        onClick={() =>
                          setDeleteTarget({
                            type: 'account',
                            id: acc.id,
                            name: acc.account_name,
                          })
                        }
                        className="min-h-[34px] px-3 rounded-xl bg-rose-50 text-rose-600 text-xs font-bold"
                      >
                        Hapus
                      </button>
                    </div>
                  </div>
                ))
              )}
            </div>

            {/* Riwayat Sinkronisasi */}
            {syncLogs.length > 0 && (
              <div className="space-y-2 pt-1">
                <p className="text-xs font-extrabold text-slate-700 px-1">
                  Log Sinkronisasi Terbaru
                </p>
                {syncLogs.slice(0, 6).map((log) => (
                  <div
                    key={log.id}
                    className="salampos-card-elevated p-3 flex items-center justify-between gap-2 text-xs"
                  >
                    <div className="min-w-0">
                      <p className="font-bold text-slate-800 truncate">
                        {log.account?.account_name || 'Sinkronisasi'} (
                        {log.sync_type})
                      </p>
                      <p className="text-[11px] text-slate-400 tabular-nums">
                        {formatShortDate(log.started_at)}
                      </p>
                    </div>
                    <span className="px-2 py-0.5 rounded-full bg-teal-50 text-[#0F766E] text-[10px] font-bold shrink-0 tabular-nums">
                      {log.records_synced} item
                    </span>
                  </div>
                ))}
              </div>
            )}
          </div>
        )}

        {/* ================= TAB 3: PENGATURAN STOREFRONT ================= */}
        {activeTab === 'store_settings' && canOnlineStore && (
          <div className="space-y-3">
            {/* Link Storefront */}
            <div className="salampos-card-elevated p-3.5 space-y-2">
              <p className="text-xs font-extrabold text-slate-800">
                Tautan Toko Online
              </p>
              <div className="p-2.5 rounded-xl bg-slate-50 border border-slate-200 text-[11px] font-mono text-slate-700 break-all">
                {storefrontUrl}
              </div>
              <div className="grid grid-cols-2 gap-2">
                <button
                  type="button"
                  onClick={() => {
                    navigator.clipboard?.writeText(storefrontUrl);
                    showNotification('Tautan storefront disalin.');
                  }}
                  className="min-h-[38px] rounded-xl bg-slate-100 text-slate-800 text-xs font-bold inline-flex items-center justify-center gap-1.5"
                >
                  <IonIcon icon={copyOutline} />
                  <span>Salin Link</span>
                </button>
                <a
                  href={storefrontUrl}
                  target="_blank"
                  rel="noreferrer"
                  className="min-h-[38px] rounded-xl bg-[#0D9488] text-white text-xs font-bold inline-flex items-center justify-center gap-1.5"
                >
                  <IonIcon icon={openOutline} />
                  <span>Buka Toko</span>
                </a>
              </div>
            </div>

            {/* Profil Toko Online */}
            <div className="salampos-card-elevated p-4 space-y-3">
              <p className="text-xs font-extrabold text-slate-900">
                Identitas Storefront
              </p>
              <div>
                <label className="block text-[11px] font-bold text-slate-600 mb-1">
                  Nama Toko Online
                </label>
                <input
                  type="text"
                  value={storeName}
                  onChange={(e) => setStoreName(e.target.value)}
                  className="w-full min-h-[38px] px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs font-semibold"
                />
              </div>
              <div>
                <label className="block text-[11px] font-bold text-slate-600 mb-1">
                  Slug URL
                </label>
                <input
                  type="text"
                  value={storeSlug}
                  onChange={(e) => setStoreSlug(e.target.value)}
                  className="w-full min-h-[38px] px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs font-mono"
                />
              </div>
              <div>
                <label className="block text-[11px] font-bold text-slate-600 mb-1">
                  Tagline
                </label>
                <input
                  type="text"
                  value={storeTagline}
                  onChange={(e) => setStoreTagline(e.target.value)}
                  className="w-full min-h-[38px] px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs"
                />
              </div>
              <div>
                <label className="block text-[11px] font-bold text-slate-600 mb-1">
                  Deskripsi Singkat
                </label>
                <textarea
                  rows={2}
                  value={storeDesc}
                  onChange={(e) => setStoreDesc(e.target.value)}
                  className="w-full p-2.5 rounded-xl border border-slate-200 bg-slate-50 text-xs"
                />
              </div>
              <div className="flex items-center justify-between gap-3 pt-1">
                <div className="flex items-center gap-2">
                  <input
                    type="color"
                    value={storeColor}
                    onChange={(e) => setStoreColor(e.target.value)}
                    className="w-9 h-9 rounded-lg border border-slate-200 cursor-pointer"
                  />
                  <span className="text-xs font-bold text-slate-700">
                    Warna Tema
                  </span>
                </div>
                <label className="flex items-center gap-2 text-xs font-bold text-slate-700">
                  <input
                    type="checkbox"
                    checked={isPublished}
                    onChange={(e) => setIsPublished(e.target.checked)}
                    className="w-4 h-4 rounded text-[#0D9488]"
                  />
                  <span>Toko Tayang</span>
                </label>
              </div>
              <button
                type="button"
                onClick={handleSaveStoreSettings}
                disabled={isSavingSettings}
                className="w-full min-h-[42px] rounded-xl bg-[#0D9488] text-white text-xs font-bold disabled:opacity-60"
              >
                {isSavingSettings ? 'Menyimpan...' : 'Simpan Profil Toko'}
              </button>
            </div>

            {/* Pengaturan Pembayaran Online */}
            <OnlineStorePaymentSettingsPanel
              settings={omniSettings}
              onChange={setOmniSettings}
              canEdit={canManagePaymentSettings}
              onNotify={showNotification}
              onError={showError}
            />

            {/* Visibilitas Produk Webstore */}
            <div className="salampos-card-elevated p-4 space-y-3">
              <p className="text-xs font-extrabold text-slate-900">
                Produk Tayang di Webstore
              </p>
              <select
                value={webstoreMode}
                onChange={(e) => setWebstoreMode(e.target.value as any)}
                className="w-full min-h-[38px] px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs font-semibold"
              >
                <option value="all_except_excluded">
                  Semua Produk (kecuali yang dikecualikan)
                </option>
                <option value="selected_only">Hanya Produk Terpilih</option>
              </select>

              <IonSearchbar
                value={webstoreSearch}
                onIonInput={(e) => setWebstoreSearch(e.detail.value || '')}
                placeholder="Cari produk atau SKU..."
              />

              <div className="max-h-60 overflow-y-auto space-y-1.5">
                {filteredWebstoreProducts.map((p) => {
                  const isExcluded = excludedVariantIds.includes(
                    p.product_variant_id
                  );
                  const isIncluded = includedVariantIds.includes(
                    p.product_variant_id
                  );
                  const checked =
                    webstoreMode === 'all_except_excluded'
                      ? !isExcluded
                      : isIncluded;
                  return (
                    <label
                      key={p.product_variant_id}
                      className="flex items-center justify-between gap-2 p-2.5 rounded-xl bg-slate-50 border border-slate-100 text-xs cursor-pointer"
                    >
                      <div className="flex items-center gap-2 min-w-0">
                        <input
                          type="checkbox"
                          checked={checked}
                          onChange={() => {
                            if (webstoreMode === 'all_except_excluded') {
                              setExcludedVariantIds((prev) =>
                                prev.includes(p.product_variant_id)
                                  ? prev.filter((id) => id !== p.product_variant_id)
                                  : [...prev, p.product_variant_id]
                              );
                            } else {
                              setIncludedVariantIds((prev) =>
                                prev.includes(p.product_variant_id)
                                  ? prev.filter((id) => id !== p.product_variant_id)
                                  : [...prev, p.product_variant_id]
                              );
                            }
                          }}
                          className="w-4 h-4 rounded text-[#0D9488] shrink-0"
                        />
                        <div className="min-w-0">
                          <p className="font-bold text-slate-800 truncate">
                            {p.product_name}
                          </p>
                          <p className="text-[10px] text-slate-400">
                            {p.sku} • {p.category}
                          </p>
                        </div>
                      </div>
                      <span className="text-xs font-extrabold text-[#0D9488] tabular-nums shrink-0">
                        {formatRupiah(p.price)}
                      </span>
                    </label>
                  );
                })}
              </div>

              <button
                type="button"
                onClick={handleSaveWebstoreCatalog}
                disabled={isSavingWebstoreCatalog}
                className="w-full min-h-[40px] rounded-xl bg-slate-900 text-white text-xs font-bold disabled:opacity-60"
              >
                {isSavingWebstoreCatalog
                  ? 'Menyimpan...'
                  : 'Simpan Visibilitas Produk'}
              </button>
            </div>
          </div>
        )}

        {/* ================= TAB 4: TAMPILAN TOKO ================= */}
        {activeTab === 'store_appearance' && canOnlineStore && (
          <div className="salampos-card-elevated p-3">
            <StoreAppearancePanel />
          </div>
        )}

        {/* ================= TAB 5: KURIR & TARIF ================= */}
        {activeTab === 'shipping' && canOnlineStore && (
          <div className="salampos-card-elevated p-3">
            <ShippingManagementPanel />
          </div>
        )}

        {/* ================= TAB 6: PENGATURAN OMNICHANNEL ================= */}
        {activeTab === 'omni_settings' && (
          <form onSubmit={handleSaveOmniSettings} className="space-y-3">
            <div className="salampos-card-elevated p-4 space-y-3">
              <div className="flex items-center gap-2">
                <IonIcon
                  icon={settingsOutline}
                  className="text-base text-[#0D9488]"
                />
                <p className="text-xs font-extrabold text-slate-900">
                  Operasional &amp; Gudang Online
                </p>
              </div>

              <div>
                <label className="block text-[11px] font-bold text-slate-600 mb-1">
                  Cabang Default
                </label>
                <select
                  value={omniSettings.default_branch_id}
                  onChange={(e) =>
                    setOmniSettings((p) => ({
                      ...p,
                      default_branch_id: Number(e.target.value),
                    }))
                  }
                  className="w-full min-h-[38px] px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs font-semibold"
                >
                  {branches.map((b) => (
                    <option key={b.id} value={b.id}>
                      {b.name}
                    </option>
                  ))}
                </select>
              </div>

              <div>
                <label className="block text-[11px] font-bold text-slate-600 mb-1">
                  Gudang Pemenuhan Stok Default
                </label>
                <select
                  value={omniSettings.default_warehouse_id}
                  onChange={(e) =>
                    setOmniSettings((p) => ({
                      ...p,
                      default_warehouse_id: Number(e.target.value),
                    }))
                  }
                  className="w-full min-h-[38px] px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs font-semibold"
                >
                  {warehouses.map((w: any) => (
                    <option key={w.id} value={w.id}>
                      {w.name}
                    </option>
                  ))}
                </select>
              </div>

              <div className="grid grid-cols-2 gap-2.5">
                <div>
                  <label className="block text-[11px] font-bold text-slate-600 mb-1">
                    Batas Reservasi (Menit)
                  </label>
                  <input
                    type="number"
                    min={5}
                    value={omniSettings.reservation_ttl_minutes}
                    onChange={(e) =>
                      setOmniSettings((p) => ({
                        ...p,
                        reservation_ttl_minutes: Number(e.target.value) || 30,
                      }))
                    }
                    className="w-full min-h-[38px] px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs font-bold tabular-nums"
                  />
                </div>
                <div>
                  <label className="block text-[11px] font-bold text-slate-600 mb-1">
                    Min. Order Online
                  </label>
                  <FormattedNumberInput
                    value={omniSettings.min_order_amount}
                    onChange={(val) =>
                      setOmniSettings((p) => ({ ...p, min_order_amount: val }))
                    }
                    className="w-full min-h-[38px] px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs font-bold tabular-nums"
                  />
                </div>
              </div>

              <div>
                <label className="block text-[11px] font-bold text-slate-600 mb-1">
                  Penanganan Kasir
                </label>
                <select
                  value={omniSettings.cashier_handler_mode}
                  onChange={(e) =>
                    setOmniSettings((p) => ({
                      ...p,
                      cashier_handler_mode: e.target.value as any,
                    }))
                  }
                  className="w-full min-h-[38px] px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs font-semibold"
                >
                  <option value="all_cashiers">Semua Kasir Aktif</option>
                  <option value="designated">Kasir Ditunjuk</option>
                </select>
              </div>

              {omniSettings.cashier_handler_mode === 'designated' &&
                employees.length > 0 && (
                  <div className="space-y-1.5 pt-1">
                    <p className="text-[11px] font-bold text-slate-600">
                      Pilih Kasir Penanggung Jawab:
                    </p>
                    {employees.map((emp) => {
                      const checked = omniSettings.designated_user_ids.includes(
                        emp.id
                      );
                      return (
                        <label
                          key={emp.id}
                          className="flex items-center gap-2 p-2 rounded-xl bg-slate-50 text-xs font-semibold"
                        >
                          <input
                            type="checkbox"
                            checked={checked}
                            onChange={() =>
                              setOmniSettings((p) => ({
                                ...p,
                                designated_user_ids: checked
                                  ? p.designated_user_ids.filter(
                                      (id) => id !== emp.id
                                    )
                                  : [...p.designated_user_ids, emp.id],
                              }))
                            }
                            className="w-4 h-4 rounded text-[#0D9488]"
                          />
                          <span>{emp.name}</span>
                        </label>
                      );
                    })}
                  </div>
                )}

              <div className="space-y-2 pt-1 border-t border-slate-100">
                {[
                  {
                    key: 'auto_sync_stock' as const,
                    label: 'Sinkronisasi stok otomatis saat transaksi',
                  },
                  {
                    key: 'notify_cashier_on_order' as const,
                    label: 'Notifikasi kasir saat ada pesanan online baru',
                  },
                  {
                    key: 'pickup_in_store_enabled' as const,
                    label: 'Aktifkan ambil pesanan di toko (Pickup)',
                  },
                  {
                    key: 'delivery_enabled' as const,
                    label: 'Aktifkan layanan pengiriman / kurir',
                  },
                ].map((opt) => (
                  <label
                    key={opt.key}
                    className="flex items-center justify-between gap-2 text-xs font-semibold text-slate-700"
                  >
                    <span>{opt.label}</span>
                    <input
                      type="checkbox"
                      checked={Boolean(omniSettings[opt.key])}
                      onChange={(e) =>
                        setOmniSettings((p) => ({
                          ...p,
                          [opt.key]: e.target.checked,
                        }))
                      }
                      className="w-4 h-4 rounded text-[#0D9488]"
                    />
                  </label>
                ))}
              </div>

              <button
                type="submit"
                disabled={isSavingSettings}
                className="w-full min-h-[44px] rounded-xl bg-[#0D9488] text-white text-xs font-bold disabled:opacity-60"
              >
                {isSavingSettings
                  ? 'Menyimpan...'
                  : 'Simpan Pengaturan Omnichannel'}
              </button>
            </div>
          </form>
        )}
      </div>

      {/* ================= SHEET: FILTER PERIODE PESANAN ================= */}
      <IonModal
        isOpen={isFilterSheetOpen}
        onDidDismiss={() => setIsFilterSheetOpen(false)}
        className="salampos-sheet-modal"
      >
        <div className="flex flex-col h-full bg-white overflow-hidden">
          <IonHeader className="shrink-0 salampos-sheet-header">
            <div className="pt-2.5 pb-1 flex justify-center bg-white">
              <div className="w-10 h-1.5 rounded-full bg-slate-300" />
            </div>
            <IonToolbar className="salampos-sheet-toolbar">
              <IonTitle className="text-sm font-extrabold text-slate-900">
                Filter Periode Pesanan
              </IonTitle>
              <IonButtons slot="end">
                <IonButton onClick={() => setIsFilterSheetOpen(false)}>
                  Tutup
                </IonButton>
              </IonButtons>
            </IonToolbar>
          </IonHeader>
          <div className="flex-1 overflow-y-auto p-4 space-y-3 pb-8">
            <div className="grid grid-cols-2 gap-2">
              {[
                { id: 'all', label: 'Semua Waktu' },
                { id: 'today', label: 'Hari Ini' },
                { id: '2d', label: 'Kemarin & Hari Ini' },
                { id: '7d', label: '7 Hari Terakhir' },
                { id: '30d', label: '30 Hari Terakhir' },
                { id: 'custom', label: 'Rentang Tanggal' },
              ].map((opt) => (
                <button
                  key={opt.id}
                  type="button"
                  onClick={() => setPeriodFilter(opt.id as any)}
                  className={`min-h-[40px] px-3 rounded-xl text-xs font-bold border ${
                    periodFilter === opt.id
                      ? 'bg-teal-50 border-[#0D9488] text-[#0F766E]'
                      : 'bg-slate-50 border-slate-200 text-slate-700'
                  }`}
                >
                  {opt.label}
                </button>
              ))}
            </div>
            {periodFilter === 'custom' && (
              <div className="grid grid-cols-2 gap-2 pt-1">
                <div>
                  <label className="block text-[11px] font-bold text-slate-600 mb-1">
                    Dari Tanggal
                  </label>
                  <input
                    type="date"
                    value={customStartDate}
                    onChange={(e) => setCustomStartDate(e.target.value)}
                    className="w-full min-h-[38px] px-2.5 rounded-xl border border-slate-200 text-xs"
                  />
                </div>
                <div>
                  <label className="block text-[11px] font-bold text-slate-600 mb-1">
                    Sampai Tanggal
                  </label>
                  <input
                    type="date"
                    value={customEndDate}
                    onChange={(e) => setCustomEndDate(e.target.value)}
                    className="w-full min-h-[38px] px-2.5 rounded-xl border border-slate-200 text-xs"
                  />
                </div>
              </div>
            )}
            <button
              type="button"
              onClick={() => setIsFilterSheetOpen(false)}
              className="w-full min-h-[44px] rounded-xl bg-[#0D9488] text-white text-xs font-bold mt-2"
            >
              Terapkan Filter
            </button>
          </div>
        </div>
      </IonModal>

      {/* ================= SHEET: DETAIL PESANAN ================= */}
      <IonModal
        isOpen={Boolean(detailOrder)}
        onDidDismiss={() => setDetailOrder(null)}
        className="salampos-sheet-modal"
      >
        <div className="flex flex-col h-full bg-[#f1f5f9] overflow-hidden">
          <IonHeader className="shrink-0 salampos-sheet-header">
            <div className="pt-2.5 pb-1 flex justify-center bg-white">
              <div className="w-10 h-1.5 rounded-full bg-slate-300" />
            </div>
            <IonToolbar className="salampos-sheet-toolbar">
              <IonTitle className="text-sm font-extrabold text-slate-900">
                {detailOrder?.order_number || 'Detail Pesanan'}
              </IonTitle>
              <IonButtons slot="end">
                <IonButton onClick={() => setDetailOrder(null)}>Tutup</IonButton>
              </IonButtons>
            </IonToolbar>
          </IonHeader>
          {detailOrder && (
            <div className="flex-1 overflow-y-auto p-4 space-y-3 pb-10">
              <div className="salampos-card-elevated p-3.5 space-y-2 text-xs">
                <div className="flex justify-between gap-2">
                  <span className="text-slate-500">Waktu Order</span>
                  <span className="font-bold text-slate-800 tabular-nums">
                    {formatShortDate(detailOrder.created_at)}
                  </span>
                </div>
                <div className="flex justify-between gap-2">
                  <span className="text-slate-500">Pelanggan</span>
                  <span className="font-bold text-slate-900 text-right">
                    {detailOrder.customer_name}
                    {detailOrder.customer_phone
                      ? ` (${detailOrder.customer_phone})`
                      : ''}
                  </span>
                </div>
                {detailOrder.shipping_address && (
                  <div className="flex justify-between gap-3">
                    <span className="text-slate-500 shrink-0">Alamat</span>
                    <span className="font-semibold text-slate-700 text-right">
                      {detailOrder.shipping_address}
                      {detailOrder.shipping_city
                        ? `, ${detailOrder.shipping_city}`
                        : ''}
                    </span>
                  </div>
                )}
                <div className="flex justify-between gap-2">
                  <span className="text-slate-500">Pembayaran</span>
                  <span className="font-bold text-slate-800 uppercase">
                    {detailOrder.payment_method} ({detailOrder.payment_status})
                  </span>
                </div>
              </div>

              <div className="salampos-card-elevated p-3.5 space-y-2">
                <p className="text-xs font-extrabold text-slate-900">
                  Item Pesanan ({detailOrder.items?.length || 0})
                </p>
                <div className="divide-y divide-slate-100">
                  {(detailOrder.items || []).map((it, idx) => (
                    <div
                      key={it.id || idx}
                      className="py-2 flex items-start justify-between gap-2 text-xs"
                    >
                      <div className="min-w-0">
                        <p className="font-bold text-slate-800">
                          {it.product_name && it.product_name !== 'Produk'
                            ? it.product_name
                            : (it.variant?.product as any)?.product_name ||
                              it.variant?.product?.name ||
                              it.product_name ||
                              'Produk'}
                        </p>
                        <p className="text-[11px] text-slate-400 tabular-nums">
                          {Number(it.quantity || 0).toLocaleString('id-ID')} × {formatRupiah(it.unit_price)}
                        </p>
                      </div>
                      <p className="font-extrabold text-slate-900 tabular-nums shrink-0">
                        {formatRupiah(it.subtotal)}
                      </p>
                    </div>
                  ))}
                </div>
              </div>

              <div className="salampos-card-elevated p-3.5 space-y-1.5 text-xs">
                <div className="flex justify-between text-slate-600">
                  <span>Subtotal</span>
                  <span className="tabular-nums font-semibold">
                    {formatRupiah(detailOrder.subtotal)}
                  </span>
                </div>
                {Number(detailOrder.discount_amount || 0) > 0 && (
                  <div className="flex justify-between text-rose-600">
                    <span>Diskon</span>
                    <span className="tabular-nums font-semibold">
                      -{formatRupiah(detailOrder.discount_amount)}
                    </span>
                  </div>
                )}
                <div className="flex justify-between text-slate-600">
                  <span>Ongkos Kirim</span>
                  <span className="tabular-nums font-semibold">
                    {formatRupiah(detailOrder.shipping_cost)}
                  </span>
                </div>
                {Number(detailOrder.tax_amount || 0) > 0 && (
                  <div className="flex justify-between text-slate-600">
                    <span>Pajak / PPN</span>
                    <span className="tabular-nums font-semibold">
                      {formatRupiah(detailOrder.tax_amount)}
                    </span>
                  </div>
                )}
                <div className="flex justify-between items-center pt-2 border-t border-slate-100">
                  <span className="text-xs font-extrabold text-slate-900">
                    Total Tagihan
                  </span>
                  <span className="text-sm font-black text-[#0D9488] tabular-nums">
                    {formatRupiah(detailOrder.grand_total)}
                  </span>
                </div>
              </div>
            </div>
          )}
        </div>
      </IonModal>

      {/* ================= SHEET: KONFIRMASI PESANAN ================= */}
      <IonModal
        isOpen={Boolean(selectedOrderForConfirm)}
        onDidDismiss={() => setSelectedOrderForConfirm(null)}
        className="salampos-sheet-modal"
      >
        <div className="flex flex-col h-full bg-white overflow-hidden">
          <IonHeader className="shrink-0 salampos-sheet-header">
            <div className="pt-2.5 pb-1 flex justify-center bg-white">
              <div className="w-10 h-1.5 rounded-full bg-slate-300" />
            </div>
            <IonToolbar className="salampos-sheet-toolbar">
              <IonTitle className="text-sm font-extrabold text-slate-900">
                Konfirmasi Pesanan
              </IonTitle>
              <IonButtons slot="end">
                <IonButton onClick={() => setSelectedOrderForConfirm(null)}>
                  Tutup
                </IonButton>
              </IonButtons>
            </IonToolbar>
          </IonHeader>
          {selectedOrderForConfirm && (
            <div className="flex-1 overflow-y-auto p-4 space-y-3 pb-10">
              <div className="p-3 rounded-xl bg-teal-50 border border-teal-200 text-xs">
                <p className="font-extrabold text-[#115E59]">
                  {selectedOrderForConfirm.order_number}
                </p>
                <p className="text-slate-600 mt-0.5 tabular-nums">
                  {selectedOrderForConfirm.customer_name} •{' '}
                  {formatRupiah(selectedOrderForConfirm.grand_total)}
                </p>
              </div>
              <div>
                <label className="block text-[11px] font-bold text-slate-600 mb-1">
                  Gudang Pemenuhan Stok
                </label>
                <select
                  value={confirmWarehouseId}
                  onChange={(e) =>
                    setConfirmWarehouseId(Number(e.target.value))
                  }
                  className="w-full min-h-[38px] px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs font-semibold"
                >
                  {warehouses.map((w: any) => (
                    <option key={w.id} value={w.id}>
                      {w.name}
                    </option>
                  ))}
                </select>
              </div>
              <div>
                <label className="block text-[11px] font-bold text-slate-600 mb-1">
                  Metode Pembayaran
                </label>
                <select
                  value={confirmPaymentMethodId}
                  onChange={(e) =>
                    setConfirmPaymentMethodId(Number(e.target.value))
                  }
                  className="w-full min-h-[38px] px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs font-semibold"
                >
                  {paymentMethods.map((pm) => (
                    <option key={pm.id} value={pm.id}>
                      {pm.name}
                    </option>
                  ))}
                </select>
              </div>
              <div className="grid grid-cols-2 gap-2">
                <div>
                  <label className="block text-[11px] font-bold text-slate-600 mb-1">
                    Biaya Saluran
                  </label>
                  <FormattedNumberInput
                    value={confirmFeeAmount}
                    onChange={setConfirmFeeAmount}
                    className="w-full min-h-[38px] px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs font-bold tabular-nums"
                  />
                </div>
                <div>
                  <label className="block text-[11px] font-bold text-slate-600 mb-1">
                    Pajak Dipotong
                  </label>
                  <FormattedNumberInput
                    value={confirmTaxWithheld}
                    onChange={setConfirmTaxWithheld}
                    className="w-full min-h-[38px] px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs font-bold tabular-nums"
                  />
                </div>
              </div>
              <div>
                <label className="block text-[11px] font-bold text-slate-600 mb-1">
                  Mode Pajak
                </label>
                <select
                  value={confirmTaxMode}
                  onChange={(e) => setConfirmTaxMode(e.target.value as any)}
                  className="w-full min-h-[38px] px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs font-semibold"
                >
                  <option value="store_tax">Pajak Ditanggung Toko</option>
                  <option value="withheld_by_marketplace">
                    Dipotong Marketplace
                  </option>
                  <option value="non_taxable">Non Pajak</option>
                </select>
              </div>
              <button
                type="button"
                onClick={handleConfirmOrder}
                disabled={isConfirming}
                className="w-full min-h-[44px] rounded-xl bg-[#0D9488] text-white text-xs font-bold mt-2 disabled:opacity-60"
              >
                {isConfirming ? 'Memproses...' : 'Konfirmasi & Potong Stok'}
              </button>
            </div>
          )}
        </div>
      </IonModal>

      {/* ================= SHEET: KIRIM & INPUT RESI ================= */}
      <IonModal
        isOpen={Boolean(shippingModalOrder)}
        onDidDismiss={() => setShippingModalOrder(null)}
        className="salampos-sheet-modal"
      >
        <div className="flex flex-col h-full bg-white overflow-hidden">
          <IonHeader className="shrink-0 salampos-sheet-header">
            <div className="pt-2.5 pb-1 flex justify-center bg-white">
              <div className="w-10 h-1.5 rounded-full bg-slate-300" />
            </div>
            <IonToolbar className="salampos-sheet-toolbar">
              <IonTitle className="text-sm font-extrabold text-slate-900">
                Pengiriman &amp; No. Resi
              </IonTitle>
              <IonButtons slot="end">
                <IonButton onClick={() => setShippingModalOrder(null)}>
                  Tutup
                </IonButton>
              </IonButtons>
            </IonToolbar>
          </IonHeader>
          {shippingModalOrder && (
            <div className="flex-1 overflow-y-auto p-4 space-y-3 pb-10">
              <div className="p-3 rounded-xl bg-purple-50 border border-purple-200 text-xs">
                <p className="font-extrabold text-purple-900">
                  {shippingModalOrder.order_number}
                </p>
                <p className="text-purple-700">
                  {shippingModalOrder.customer_name}
                </p>
              </div>
              <div>
                <label className="block text-[11px] font-bold text-slate-600 mb-1">
                  Nama Kurir / Ekspedisi
                </label>
                <select
                  value={shippingCourierSelect}
                  onChange={(e) => {
                    const val = e.target.value;
                    setShippingCourierSelect(val);
                    if (val === '__custom__') {
                      if (masterCourierNames.includes(shippingCourier)) {
                        setShippingCourier('');
                      }
                    } else {
                      setShippingCourier(val);
                      if (val !== 'Kurir Toko' && !shippingOriginalResi && /^KT-/i.test(shippingResi)) {
                        setShippingResi('');
                      }
                    }
                  }}
                  className="w-full min-h-[38px] px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs font-semibold"
                >
                  {masterCourierNames.map((c) => (
                    <option key={c} value={c}>
                      {c}
                    </option>
                  ))}
                  <option value="__custom__">Lainnya (Tulis Sendiri)</option>
                </select>
                {shippingCourierSelect === '__custom__' && (
                  <input
                    type="text"
                    value={shippingCourier}
                    onChange={(e) => setShippingCourier(e.target.value)}
                    placeholder="Tulis nama kurir / ekspedisi..."
                    className="mt-2 w-full min-h-[38px] px-3 rounded-xl border border-slate-200 bg-white text-xs font-semibold"
                  />
                )}
              </div>
              <div>
                <label className="block text-[11px] font-bold text-slate-600 mb-1">
                  Nomor Resi {shippingCourier.trim() === 'Kurir Toko' && !shippingOriginalResi ? '(Otomatis)' : '(Opsional)'}
                </label>
                <input
                  type="text"
                  value={shippingResi}
                  onChange={(e) => setShippingResi(e.target.value)}
                  placeholder={
                    shippingCourier.trim() === 'Kurir Toko' && !shippingOriginalResi
                      ? 'Otomatis oleh sistem (KT-XXXXXXXX)'
                      : 'Contoh: JNE123456789'
                  }
                  className="w-full min-h-[38px] px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs font-mono"
                />
                {shippingCourier.trim() === 'Kurir Toko' && !shippingResi.trim() && (
                  <p className="text-[11px] text-[#0F766E] font-semibold mt-1">
                    Kosongkan untuk membuat nomor resi otomatis unik (`KT-XXXXXXXX`).
                  </p>
                )}
              </div>
              <div>
                <label className="block text-[11px] font-bold text-slate-600 mb-1">
                  Ukuran Label Cetak
                </label>
                <select
                  value={labelPrintLayout}
                  onChange={(e) => setLabelPrintLayout(e.target.value as any)}
                  className="w-full min-h-[38px] px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs font-semibold"
                >
                  <option value="thermal_100x150">Thermal 100 × 150 mm</option>
                  <option value="a4_grid">A4 Grid</option>
                </select>
              </div>
              <div className="grid grid-cols-2 gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => handleSubmitShipping(false)}
                  disabled={isUpdatingShipping}
                  className="min-h-[42px] rounded-xl bg-slate-100 text-slate-800 text-xs font-bold"
                >
                  Kirim Saja
                </button>
                <button
                  type="button"
                  onClick={() => handleSubmitShipping(true)}
                  disabled={isUpdatingShipping}
                  className="min-h-[42px] rounded-xl bg-[#0D9488] text-white text-xs font-bold"
                >
                  Kirim &amp; Cetak Resi
                </button>
              </div>
            </div>
          )}
        </div>
      </IonModal>

      {/* ================= SHEET: KONFIRMASI BATAL PESANAN ================= */}
      <IonModal
        isOpen={pendingCancelOrderId !== null}
        onDidDismiss={() => setPendingCancelOrderId(null)}
        className="salampos-sheet-modal"
      >
        <div className="flex flex-col h-full bg-white overflow-hidden">
          <IonHeader className="shrink-0 salampos-sheet-header">
            <div className="pt-2.5 pb-1 flex justify-center bg-white">
              <div className="w-10 h-1.5 rounded-full bg-slate-300" />
            </div>
            <IonToolbar className="salampos-sheet-toolbar">
              <IonTitle className="text-sm font-extrabold text-slate-900">
                Batalkan Pesanan
              </IonTitle>
              <IonButtons slot="end">
                <IonButton onClick={() => setPendingCancelOrderId(null)}>
                  Tutup
                </IonButton>
              </IonButtons>
            </IonToolbar>
          </IonHeader>
          <div className="p-4 space-y-4">
            <p className="text-xs text-slate-600 leading-relaxed">
              Yakin ingin membatalkan pesanan online{' '}
              <span className="font-bold text-slate-900">
                #{pendingCancelOrderId}
              </span>
              ? Reservasi stok gudang akan langsung dilepaskan.
            </p>
            <div className="grid grid-cols-2 gap-2">
              <button
                type="button"
                onClick={() => setPendingCancelOrderId(null)}
                className="min-h-[42px] rounded-xl bg-slate-100 text-slate-700 text-xs font-bold"
              >
                Kembali
              </button>
              <button
                type="button"
                onClick={executeCancelOrder}
                className="min-h-[42px] rounded-xl bg-rose-600 text-white text-xs font-bold"
              >
                Ya, Batalkan
              </button>
            </div>
          </div>
        </div>
      </IonModal>

      {/* ================= SHEET: TAMBAH KANAL CUSTOM ================= */}
      <IonModal
        isOpen={isNewChannelModalOpen}
        onDidDismiss={() => setIsNewChannelModalOpen(false)}
        className="salampos-sheet-modal"
      >
        <div className="flex flex-col h-full bg-white overflow-hidden">
          <IonHeader className="shrink-0 salampos-sheet-header">
            <div className="pt-2.5 pb-1 flex justify-center bg-white">
              <div className="w-10 h-1.5 rounded-full bg-slate-300" />
            </div>
            <IonToolbar className="salampos-sheet-toolbar">
              <IonTitle className="text-sm font-extrabold text-slate-900">
                Tambah Kanal Penjualan
              </IonTitle>
              <IonButtons slot="end">
                <IonButton onClick={() => setIsNewChannelModalOpen(false)}>
                  Tutup
                </IonButton>
              </IonButtons>
            </IonToolbar>
          </IonHeader>
          <form
            onSubmit={handleCreateChannel}
            className="flex-1 overflow-y-auto p-4 space-y-3 pb-10"
          >
            <div>
              <label className="block text-[11px] font-bold text-slate-600 mb-1">
                Nama Saluran
              </label>
              <input
                type="text"
                value={newChannelName}
                onChange={(e) => setNewChannelName(e.target.value)}
                placeholder="Misal: TikTok Shop"
                className="w-full min-h-[38px] px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs"
                required
              />
            </div>
            <div>
              <label className="block text-[11px] font-bold text-slate-600 mb-1">
                Tipe Saluran
              </label>
              <select
                value={newChannelType}
                onChange={(e) => setNewChannelType(e.target.value as any)}
                className="w-full min-h-[38px] px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs font-semibold"
              >
                <option value="marketplace">Marketplace</option>
                <option value="social_commerce">Social Commerce</option>
                <option value="webstore">Webstore</option>
              </select>
            </div>
            <div>
              <label className="block text-[11px] font-bold text-slate-600 mb-1">
                Kode Unik (Opsional)
              </label>
              <input
                type="text"
                value={newChannelCode}
                onChange={(e) => setNewChannelCode(e.target.value)}
                placeholder="tiktok_shop"
                className="w-full min-h-[38px] px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs font-mono"
              />
            </div>
            <button
              type="submit"
              disabled={isSavingChannel}
              className="w-full min-h-[44px] rounded-xl bg-[#0D9488] text-white text-xs font-bold mt-2"
            >
              {isSavingChannel ? 'Menyimpan...' : 'Simpan Saluran'}
            </button>
          </form>
        </div>
      </IonModal>

      {/* ================= SHEET: AKUN SALURAN ================= */}
      <IonModal
        isOpen={isAccountModalOpen}
        onDidDismiss={() => setIsAccountModalOpen(false)}
        className="salampos-sheet-modal"
      >
        <div className="flex flex-col h-full bg-white overflow-hidden">
          <IonHeader className="shrink-0 salampos-sheet-header">
            <div className="pt-2.5 pb-1 flex justify-center bg-white">
              <div className="w-10 h-1.5 rounded-full bg-slate-300" />
            </div>
            <IonToolbar className="salampos-sheet-toolbar">
              <IonTitle className="text-sm font-extrabold text-slate-900">
                {editingAccountId ? 'Edit Akun Toko' : 'Tambah Akun Toko'}
              </IonTitle>
              <IonButtons slot="end">
                <IonButton onClick={() => setIsAccountModalOpen(false)}>
                  Tutup
                </IonButton>
              </IonButtons>
            </IonToolbar>
          </IonHeader>
          <form
            onSubmit={handleSaveAccount}
            className="flex-1 overflow-y-auto p-4 space-y-3 pb-10"
          >
            <div>
              <label className="block text-[11px] font-bold text-slate-600 mb-1">
                Saluran
              </label>
              <select
                value={accChannelId}
                onChange={(e) => setAccChannelId(Number(e.target.value))}
                className="w-full min-h-[38px] px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs font-semibold"
              >
                {channels.map((c) => (
                  <option key={c.id} value={c.id}>
                    {c.name}
                  </option>
                ))}
              </select>
            </div>
            <div>
              <label className="block text-[11px] font-bold text-slate-600 mb-1">
                Nama Akun / Toko
              </label>
              <input
                type="text"
                value={accName}
                onChange={(e) => setAccName(e.target.value)}
                className="w-full min-h-[38px] px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs"
                required
              />
            </div>
            <div>
              <label className="block text-[11px] font-bold text-slate-600 mb-1">
                ID Toko Eksternal (Opsional)
              </label>
              <input
                type="text"
                value={accShopId}
                onChange={(e) => setAccShopId(e.target.value)}
                className="w-full min-h-[38px] px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs font-mono"
              />
            </div>
            <div>
              <label className="block text-[11px] font-bold text-slate-600 mb-1">
                API / Auth Token (Opsional)
              </label>
              <input
                type="password"
                value={accToken}
                onChange={(e) => setAccToken(e.target.value)}
                placeholder="Kosongkan jika tidak mengubah token"
                className="w-full min-h-[38px] px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs"
              />
            </div>
            <label className="flex items-center gap-2 text-xs font-semibold text-slate-700">
              <input
                type="checkbox"
                checked={accSyncInventory}
                onChange={(e) => setAccSyncInventory(e.target.checked)}
                className="w-4 h-4 rounded text-[#0D9488]"
              />
              <span>Sinkronkan Stok</span>
            </label>
            <label className="flex items-center gap-2 text-xs font-semibold text-slate-700">
              <input
                type="checkbox"
                checked={accSyncOrders}
                onChange={(e) => setAccSyncOrders(e.target.checked)}
                className="w-4 h-4 rounded text-[#0D9488]"
              />
              <span>Sinkronkan Pesanan</span>
            </label>
            <button
              type="submit"
              disabled={isSavingAccount}
              className="w-full min-h-[44px] rounded-xl bg-[#0D9488] text-white text-xs font-bold mt-2"
            >
              {isSavingAccount ? 'Menyimpan...' : 'Simpan Akun'}
            </button>
          </form>
        </div>
      </IonModal>

      {/* ================= SHEET: ATUR BIAYA & PAJAK SALURAN ================= */}
      <IonModal
        isOpen={Boolean(ruleChannel)}
        onDidDismiss={() => setRuleChannel(null)}
        className="salampos-sheet-modal"
      >
        <div className="flex flex-col h-full bg-white overflow-hidden">
          <IonHeader className="shrink-0 salampos-sheet-header">
            <div className="pt-2.5 pb-1 flex justify-center bg-white">
              <div className="w-10 h-1.5 rounded-full bg-slate-300" />
            </div>
            <IonToolbar className="salampos-sheet-toolbar">
              <IonTitle className="text-sm font-extrabold text-slate-900">
                Biaya &amp; Pajak {ruleChannel?.name}
              </IonTitle>
              <IonButtons slot="end">
                <IonButton onClick={() => setRuleChannel(null)}>Tutup</IonButton>
              </IonButtons>
            </IonToolbar>
          </IonHeader>
          <form
            onSubmit={handleSaveChannelRules}
            className="flex-1 overflow-y-auto p-4 space-y-3 pb-10"
          >
            <div>
              <label className="block text-[11px] font-bold text-slate-600 mb-1">
                Persentase Komisi (%)
              </label>
              <input
                type="number"
                step="0.01"
                min={0}
                value={ruleFeePercent}
                onChange={(e) => setRuleFeePercent(Number(e.target.value) || 0)}
                className="w-full min-h-[38px] px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs font-bold tabular-nums"
              />
            </div>
            <div>
              <label className="block text-[11px] font-bold text-slate-600 mb-1">
                Biaya Admin Tetap (Rp)
              </label>
              <FormattedNumberInput
                value={ruleFixedFee}
                onChange={setRuleFixedFee}
                className="w-full min-h-[38px] px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs font-bold tabular-nums"
              />
            </div>
            <div>
              <label className="block text-[11px] font-bold text-slate-600 mb-1">
                Kebijakan Pajak
              </label>
              <select
                value={ruleTaxMode}
                onChange={(e) => setRuleTaxMode(e.target.value as any)}
                className="w-full min-h-[38px] px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs font-semibold"
              >
                <option value="store_tax">Pajak Ditanggung Toko</option>
                <option value="withheld_by_marketplace">
                  Dipotong Marketplace
                </option>
                <option value="non_taxable">Non Pajak</option>
              </select>
            </div>
            <button
              type="submit"
              disabled={isSavingRules}
              className="w-full min-h-[44px] rounded-xl bg-[#0D9488] text-white text-xs font-bold mt-2"
            >
              {isSavingRules ? 'Menyimpan...' : 'Simpan Aturan'}
            </button>
          </form>
        </div>
      </IonModal>

      {/* ================= SHEET: PEMETAAN SKU ================= */}
      <IonModal
        isOpen={Boolean(skuMapChannel)}
        onDidDismiss={() => setSkuMapChannel(null)}
        className="salampos-sheet-modal"
      >
        <div className="flex flex-col h-full bg-[#f1f5f9] overflow-hidden">
          <IonHeader className="shrink-0 salampos-sheet-header">
            <div className="pt-2.5 pb-1 flex justify-center bg-white">
              <div className="w-10 h-1.5 rounded-full bg-slate-300" />
            </div>
            <IonToolbar className="salampos-sheet-toolbar">
              <IonTitle className="text-sm font-extrabold text-slate-900">
                Pemetaan SKU {skuMapChannel?.name}
              </IonTitle>
              <IonButtons slot="end">
                <IonButton onClick={() => setSkuMapChannel(null)}>
                  Tutup
                </IonButton>
              </IonButtons>
            </IonToolbar>
          </IonHeader>
          <div className="flex-1 overflow-y-auto p-4 space-y-3 pb-10">
            <form
              onSubmit={handleSaveSkuMapping}
              className="salampos-card-elevated p-3.5 space-y-2.5"
            >
              <div>
                <label className="block text-[11px] font-bold text-slate-600 mb-1">
                  SKU Eksternal Marketplace
                </label>
                <input
                  type="text"
                  value={newExternalSku}
                  onChange={(e) => setNewExternalSku(e.target.value)}
                  placeholder="Contoh: MP-BRS-5KG"
                  className="w-full min-h-[38px] px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs font-mono"
                  required
                />
              </div>
              <div>
                <label className="block text-[11px] font-bold text-slate-600 mb-1">
                  Produk Internal SalamPOS
                </label>
                <select
                  value={newMapVariantId}
                  onChange={(e) => setNewMapVariantId(Number(e.target.value))}
                  className="w-full min-h-[38px] px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs font-semibold"
                >
                  {skuMapVariants.map((v) => (
                    <option key={v.product_variant_id} value={v.product_variant_id}>
                      {v.product_name} ({v.sku})
                    </option>
                  ))}
                </select>
              </div>
              <button
                type="submit"
                disabled={isSavingSkuMap}
                className="w-full min-h-[40px] rounded-xl bg-[#0D9488] text-white text-xs font-bold"
              >
                {isSavingSkuMap ? 'Menyimpan...' : 'Simpan Pemetaan SKU'}
              </button>
            </form>

            <div className="space-y-2">
              {skuMappings.length === 0 ? (
                <div className="salampos-card-elevated p-4 text-center text-xs text-slate-500">
                  Belum ada pemetaan SKU untuk saluran ini.
                </div>
              ) : (
                skuMappings.map((m) => (
                  <div
                    key={m.external_sku}
                    className="salampos-card-elevated p-3 flex items-center justify-between gap-2 text-xs"
                  >
                    <div className="min-w-0">
                      <p className="font-mono font-bold text-[#0D9488] truncate">
                        {m.external_sku}
                      </p>
                      <p className="font-semibold text-slate-800 truncate">
                        {m.product_name} ({m.internal_sku})
                      </p>
                    </div>
                    <button
                      type="button"
                      onClick={() => handleDeleteSkuMapping(m.external_sku)}
                      className="p-2 rounded-xl bg-rose-50 text-rose-600 shrink-0"
                    >
                      <IonIcon icon={trashOutline} />
                    </button>
                  </div>
                ))
              )}
            </div>
          </div>
        </div>
      </IonModal>

      {/* ================= SHEET: KONFIRMASI HAPUS ================= */}
      <IonModal
        isOpen={Boolean(deleteTarget)}
        onDidDismiss={() => setDeleteTarget(null)}
        className="salampos-sheet-modal"
      >
        <div className="flex flex-col h-full bg-white overflow-hidden">
          <IonHeader className="shrink-0 salampos-sheet-header">
            <div className="pt-2.5 pb-1 flex justify-center bg-white">
              <div className="w-10 h-1.5 rounded-full bg-slate-300" />
            </div>
            <IonToolbar className="salampos-sheet-toolbar">
              <IonTitle className="text-sm font-extrabold text-slate-900">
                Konfirmasi Hapus
              </IonTitle>
              <IonButtons slot="end">
                <IonButton onClick={() => setDeleteTarget(null)}>Tutup</IonButton>
              </IonButtons>
            </IonToolbar>
          </IonHeader>
          {deleteTarget && (
            <div className="p-4 space-y-4">
              <p className="text-xs text-slate-600">
                Yakin ingin menghapus{' '}
                <span className="font-bold text-slate-900">
                  {deleteTarget.name}
                </span>
                ?
              </p>
              <div className="grid grid-cols-2 gap-2">
                <button
                  type="button"
                  onClick={() => setDeleteTarget(null)}
                  className="min-h-[42px] rounded-xl bg-slate-100 text-slate-700 text-xs font-bold"
                >
                  Batal
                </button>
                <button
                  type="button"
                  onClick={confirmDeleteTarget}
                  disabled={isDeleting}
                  className="min-h-[42px] rounded-xl bg-rose-600 text-white text-xs font-bold"
                >
                  {isDeleting ? 'Menghapus...' : 'Ya, Hapus'}
                </button>
              </div>
            </div>
          )}
        </div>
      </IonModal>

      <MarketplacePriceSimulatorModal
        isOpen={isSimulatorOpen}
        onClose={() => setIsSimulatorOpen(false)}
        channels={channels}
      />

      {proofVerificationOrder && (
        <PaymentProofVerificationModal
          order={proofVerificationOrder}
          paymentMethods={paymentMethods}
          canVerify={canVerifyPaymentProofs}
          onClose={() => setProofVerificationOrder(null)}
          onActionCompleted={(msg) => {
            showNotification(msg);
            void loadData();
          }}
          onError={showError}
        />
      )}
      {/* FLOATING BULK PRINT BAR: Melayang rapi tepat di atas navigasi bawah saat ada resi dipilih */}
      {selectedOrderIds.length > 0 && (
        <div className="fixed bottom-[calc(5.25rem+env(safe-area-inset-bottom,0px))] inset-x-3.5 z-30 bg-slate-900 text-white rounded-2xl px-3.5 py-2.5 shadow-lg flex items-center justify-between gap-2">
          <span className="text-xs font-medium tabular-nums">
            {selectedOrderIds.length} resi dipilih
          </span>
          <div className="flex items-center gap-2">
            <button
              type="button"
              onClick={() => setSelectedOrderIds([])}
              className="h-8 px-2.5 rounded-lg text-xs font-medium text-slate-300 hover:text-white cursor-pointer"
            >
              Batal
            </button>
            <button
              type="button"
              onClick={handlePrintBulkLabels}
              className="h-8 px-3 rounded-lg bg-[#0D9488] text-white text-xs font-semibold inline-flex items-center gap-1.5 cursor-pointer"
            >
              <IonIcon icon={printOutline} />
              <span>Cetak Resi</span>
            </button>
          </div>
        </div>
      )}
    </IonContent>
  );
};
