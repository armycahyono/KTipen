import React, { useState, useEffect } from 'react';
import { ShippingManagementPanel } from './ShippingManagementPanel';
import {
  Globe,
  ShoppingBag,
  RefreshCw,
  Search,
  CheckCircle2,
  Clock,
  AlertCircle,
  ExternalLink,
  Store,
  Boxes,
  Truck,
  ShieldCheck,
  Check,
  X,
  Smartphone,
  Sliders,
  DollarSign,
  ChevronRight,
  PackageCheck,
  Send,
  Eye,
  Settings,
  Users,
  Plus,
  Trash2,
  Link2,
  KeyRound,
  Calculator,
  LayoutTemplate,
  Printer,
  FileCheck2,
} from 'lucide-react';
import {
  omnichannelService,
  type OmnichannelOrder,
  type SalesChannelItem,
  type SalesChannelAccountItem,
  type ChannelSyncLogItem,
  type OmnichannelOperationalSettings,
  type OmnichannelEmployeeOption,
  type OnlineStoreProfile,
} from '../../services/api/omnichannelService';
import { inventoryService } from '../../services/api/inventoryService';
import { posService, type ApiPaymentMethod } from '../../services/api/posService';
import {
  getCachedStoreSettings,
  getEffectiveStoreInfo,
  storeSettingsService,
  type StoreBranch,
} from '../../services/api/storeSettingsService';
import {
  extractShippingMeta,
  openShippingLabelsPrintWindow,
} from '../../utils/shippingLabelGenerator';
import { usePosStore } from '../../stores/usePosStore';
import { FormattedNumberInput } from '../../components/common/FormattedNumberInput';
import { MarketplacePriceSimulatorModal } from './MarketplacePriceSimulatorModal';
import { StoreAppearancePanel } from './StoreAppearancePanel';
import { OnlineStorePaymentSettingsPanel } from './OnlineStorePaymentSettingsPanel';
import { PaymentProofVerificationModal } from './PaymentProofVerificationModal';
import { useExperience } from '../../hooks/useExperience';
import {
  getBaseDomain,
  getStorefrontDisplayHost,
  getStorefrontUrl,
  getUserStorageKey,
} from '../../utils/ecosystem';
import { normalizeUserRole } from '../../utils/navigation';

export const OmnichannelScreen: React.FC = () => {
  const { activeBranchId } = usePosStore();
  const { hasFeature } = useExperience();
  const canOrderQueue = hasFeature('omnichannel.order_queue');
  const canOnlineStore = hasFeature('omnichannel.online_store');
  const canMarketplace = hasFeature('omnichannel.marketplace_sync');

  const currentUserRole = React.useMemo(() => {
    try {
      const raw = window.localStorage.getItem(getUserStorageKey());
      if (!raw) return 'cashier';
      const parsed = JSON.parse(raw);
      return normalizeUserRole(parsed?.role, parsed?.email);
    } catch {
      return 'cashier';
    }
  }, []);
  const canManagePaymentSettings = ['owner', 'admin', 'super_admin', 'supervisor'].includes(currentUserRole);
  const canVerifyPaymentProofs = ['owner', 'admin', 'super_admin', 'supervisor', 'finance'].includes(currentUserRole);
  const [proofVerificationOrder, setProofVerificationOrder] = useState<OmnichannelOrder | null>(null);

  const [activeTab, setActiveTab] = useState<'orders' | 'channels' | 'store_settings' | 'store_appearance' | 'shipping' | 'omni_settings'>(() => {
    if (hasFeature('omnichannel.order_queue')) return 'orders';
    if (hasFeature('omnichannel.online_store')) return 'store_settings';
    if (hasFeature('omnichannel.marketplace_sync')) return 'channels';
    return 'omni_settings';
  });
  const [isLoading, setIsLoading] = useState(false);
  const [isSyncing, setIsSyncing] = useState(false);
  const [isSavingSettings, setIsSavingSettings] = useState(false);
  const [notification, setNotification] = useState<string | null>(null);

  // Data states
  const [orders, setOrders] = useState<OmnichannelOrder[]>([]);
  const [channels, setChannels] = useState<SalesChannelItem[]>([]);
  const [accounts, setAccounts] = useState<SalesChannelAccountItem[]>([]);
  const [syncLogs, setSyncLogs] = useState<ChannelSyncLogItem[]>([]);
  const [storeProfile, setStoreProfile] = useState<OnlineStoreProfile | null>(null);
  const [warehouses, setWarehouses] = useState<any[]>([]);
  const [branches, setBranches] = useState<StoreBranch[]>(() => getCachedStoreSettings()?.branches || []);
  const [employees, setEmployees] = useState<OmnichannelEmployeeOption[]>([]);
  const [paymentMethods, setPaymentMethods] = useState<ApiPaymentMethod[]>([]);
  const [shippingProviders, setShippingProviders] = useState<Array<{ id: number; code: string; name: string; is_active: boolean }>>([]);
  const [errorBanner, setErrorBanner] = useState<string | null>(null);
  const [pendingCancelOrderId, setPendingCancelOrderId] = useState<number | null>(null);

  // Operational Omnichannel Settings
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
  const [periodFilter, setPeriodFilter] = useState<'all' | 'today' | '2d' | '7d' | '30d' | 'custom'>('all');
  const [customStartDate, setCustomStartDate] = useState('');
  const [customEndDate, setCustomEndDate] = useState('');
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

  // Confirmation Modal
  const [selectedOrderForConfirm, setSelectedOrderForConfirm] = useState<OmnichannelOrder | null>(null);
  const [confirmWarehouseId, setConfirmWarehouseId] = useState<number>(1);
  const [confirmPaymentMethodId, setConfirmPaymentMethodId] = useState<number>(0);
  const [confirmFeeAmount, setConfirmFeeAmount] = useState<number>(0);
  const [confirmTaxWithheld, setConfirmTaxWithheld] = useState<number>(0);
  const [confirmTaxMode, setConfirmTaxMode] = useState<'store_tax' | 'withheld_by_marketplace' | 'non_taxable'>('store_tax');
  const [isConfirming, setIsConfirming] = useState(false);

  // Courier / Resi Modal & Bulk Shipping Label Print
  const [shippingModalOrder, setShippingModalOrder] = useState<OmnichannelOrder | null>(null);
  const [shippingCourierSelect, setShippingCourierSelect] = useState<string>('Kurir Toko');
  const [shippingCourier, setShippingCourier] = useState('Kurir Toko');
  const [shippingResi, setShippingResi] = useState('');
  const [shippingOriginalResi, setShippingOriginalResi] = useState('');
  const [isUpdatingShipping, setIsUpdatingShipping] = useState(false);
  const [selectedOrderIds, setSelectedOrderIds] = useState<number[]>([]);
  const [labelPrintLayout, setLabelPrintLayout] = useState<'thermal_100x150' | 'a4_grid'>('thermal_100x150');

  // Channel Fee & Tax Rules Modal
  const [ruleChannel, setRuleChannel] = useState<SalesChannelItem | null>(null);
  const [ruleFeePercent, setRuleFeePercent] = useState<number>(0);
  const [ruleFixedFee, setRuleFixedFee] = useState<number>(0);
  const [ruleTaxMode, setRuleTaxMode] = useState<'store_tax' | 'withheld_by_marketplace' | 'non_taxable'>('store_tax');
  const [isSavingRules, setIsSavingRules] = useState(false);
  const [isSimulatorOpen, setIsSimulatorOpen] = useState(false);

  // SKU Mapping Modal
  const [skuMapChannel, setSkuMapChannel] = useState<SalesChannelItem | null>(null);
  const [skuMappings, setSkuMappings] = useState<
    Array<{ external_sku: string; product_variant_id: number; product_name: string; internal_sku: string }>
  >([]);
  const [skuMapVariants, setSkuMapVariants] = useState<
    Array<{ product_variant_id: number; product_name: string; variant_name?: string | null; sku: string }>
  >([]);
  const [newExternalSku, setNewExternalSku] = useState('');
  const [newMapVariantId, setNewMapVariantId] = useState<number>(0);
  const [isSavingSkuMap, setIsSavingSkuMap] = useState(false);

  // Account Modal
  const [isAccountModalOpen, setIsAccountModalOpen] = useState(false);
  const [editingAccountId, setEditingAccountId] = useState<number | undefined>(undefined);
  const [accChannelId, setAccChannelId] = useState<number>(1);
  const [accName, setAccName] = useState('');
  const [accShopId, setAccShopId] = useState('');
  const [accToken, setAccToken] = useState('');
  const [accSyncInventory, setAccSyncInventory] = useState(true);
  const [accSyncOrders, setAccSyncOrders] = useState(true);
  const [isSavingAccount, setIsSavingAccount] = useState(false);

  // Custom Channel Modal
  const [isNewChannelModalOpen, setIsNewChannelModalOpen] = useState(false);
  const [newChannelName, setNewChannelName] = useState('');
  const [newChannelType, setNewChannelType] = useState<'marketplace' | 'social_commerce' | 'webstore'>('marketplace');
  const [newChannelCode, setNewChannelCode] = useState('');
  const [isSavingChannel, setIsSavingChannel] = useState(false);

  // In-App Delete Confirmation Modal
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

  // Webstore Product Visibility (Online vs Offline-only)
  const [webstoreMode, setWebstoreMode] = useState<'all_except_excluded' | 'selected_only'>('all_except_excluded');
  const [excludedVariantIds, setExcludedVariantIds] = useState<number[]>([]);
  const [includedVariantIds, setIncludedVariantIds] = useState<number[]>([]);
  const [webstoreProducts, setWebstoreProducts] = useState<
    Array<{ product_variant_id: number; product_name: string; variant_name?: string | null; sku: string; category: string; price: number }>
  >([]);
  const [webstoreSearch, setWebstoreSearch] = useState('');
  const [isSavingWebstoreCatalog, setIsSavingWebstoreCatalog] = useState(false);

  const loadData = async (queryOverride?: string) => {
    setIsLoading(true);
    try {
      const effectiveQuery = queryOverride !== undefined ? queryOverride : searchQuery;
      const [orderResult, channelData, accountData, logData, storeData, whData, settingsRes, pmList, wsCatalog, providerList] =
        await Promise.all([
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
                statusCounts: { all: 0, pending: 0, confirmed: 0, processing: 0, shipped: 0, delivered: 0, cancelled: 0 },
              }),
          canMarketplace ? omnichannelService.getChannels() : Promise.resolve([]),
          canMarketplace ? omnichannelService.getAccounts().catch(() => []) : Promise.resolve([]),
          canMarketplace ? omnichannelService.getSyncLogs().catch(() => []) : Promise.resolve([]),
          canOnlineStore ? omnichannelService.getStore() : Promise.resolve(null),
          inventoryService.getWarehouses(),
          omnichannelService.getSettings().catch(() => null),
          posService.getPaymentMethods(),
          canOnlineStore ? omnichannelService.getWebstoreCatalog().catch(() => null) : Promise.resolve(null),
          omnichannelService.getShippingProviders({ only_active: true }).catch(() => []),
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
        setConfirmWarehouseId(settingsRes.settings.default_warehouse_id || whData?.[0]?.id || 1);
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
  };

  useEffect(() => {
    const allowed: Array<'orders' | 'channels' | 'store_settings' | 'store_appearance' | 'shipping' | 'omni_settings'> = [];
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
      loadData();
    }, 250);
    return () => clearTimeout(timer);
  }, [statusFilter, periodFilter, customStartDate, customEndDate, searchQuery, canOrderQueue, canMarketplace, canOnlineStore]);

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

  const formatRupiah = (val: number) => {
    return 'Rp ' + Number(val || 0).toLocaleString('id-ID');
  };

  const handleSyncNow = async () => {
    setIsSyncing(true);
    try {
      const res = await omnichannelService.syncChannels();
      showNotification(res.message || 'Sinkronisasi multichannel berhasil!');
      loadData();
    } catch (err: any) {
      showError(`Gagal sinkronisasi: ${err.message}`);
    } finally {
      setIsSyncing(false);
    }
  };

  const handleToggleChannel = async (id: number) => {
    try {
      await omnichannelService.toggleChannel(id);
      showNotification('Status saluran berhasil diperbarui.');
      loadData();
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
      setNewChannelType('marketplace');
      showNotification('Saluran penjualan tambahan berhasil ditambahkan.');
      loadData();
    } catch (err: any) {
      showError(`Gagal menambah saluran: ${err.message}`);
    } finally {
      setIsSavingChannel(false);
    }
  };

  const handleDeleteChannel = (ch: SalesChannelItem) => {
    setDeleteTarget({ type: 'channel', id: ch.id, name: ch.name });
  };

  const confirmDeleteTarget = async () => {
    if (!deleteTarget) return;
    setIsDeleting(true);
    try {
      if (deleteTarget.type === 'channel') {
        await omnichannelService.deleteChannel(deleteTarget.id);
        setChannels((prev) => prev.filter((c) => c.id !== deleteTarget.id));
        showNotification(`Saluran "${deleteTarget.name}" berhasil dihapus.`);
      } else {
        await omnichannelService.deleteAccount(deleteTarget.id);
        setAccounts((prev) => prev.filter((a) => a.id !== deleteTarget.id));
        showNotification(`Akun "${deleteTarget.name}" berhasil dihapus.`);
      }
      setDeleteTarget(null);
      await loadData();
    } catch (err: any) {
      showError(`Gagal menghapus ${deleteTarget.type === 'channel' ? 'saluran' : 'akun'}: ${err.message}`);
    } finally {
      setIsDeleting(false);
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
      showNotification(`Pesanan ${selectedOrderForConfirm.order_number} berhasil dikonfirmasi, pembayaran dicatat, dan stok gudang dipotong.`);
      setSelectedOrderForConfirm(null);
      window.dispatchEvent(new CustomEvent('salampos:omnichannel-updated'));
      loadData();
    } catch (err: any) {
      showError(`Gagal konfirmasi pesanan: ${err.message}`);
    } finally {
      setIsConfirming(false);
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
      showNotification(`Aturan biaya & pajak ${ruleChannel.name} berhasil disimpan.`);
      loadData();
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
      const res = await omnichannelService.getChannelSkuMappings(skuMapChannel.id);
      setSkuMappings(res.mappings || []);
      showNotification(`Pemetaan SKU untuk ${skuMapChannel.name} berhasil disimpan.`);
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
    try {
      setIsSyncing(true);
      const order = await omnichannelService.simulateMarketplaceOrder(channelId);
      showNotification(`Simulasi order ${order.order_number} berhasil masuk ke antrean Pesanan Online & Kasir.`);
      window.dispatchEvent(new CustomEvent('salampos:omnichannel-updated'));
      setActiveTab('orders');
      loadData();
    } catch (err: any) {
      showError(`Gagal simulasi order: ${err.message}`);
    } finally {
      setIsSyncing(false);
    }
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
      window.dispatchEvent(new CustomEvent('salampos:omnichannel-updated'));
      loadData();
    } catch (err: any) {
      showError(`Gagal memperbarui status: ${err.message}`);
    }
  };

  const getSenderLabelInfo = () => {
    const info = getEffectiveStoreInfo();
    const wh = warehouses.find((w: any) => Number(w.id) === Number(omniSettings.default_warehouse_id));
    return {
      storeName: storeName || info.storeName || 'SalamPOS',
      storeSlug: storeSlug || storeProfile?.slug || '',
      branchName: wh?.name || info.branchName || 'Gudang Online',
      storeAddress: wh?.address || info.storeAddress || '',
      storePhone: info.storePhone || '',
    };
  };

  const masterCourierNames = React.useMemo(() => {
    const names = shippingProviders
      .filter((p) => p.is_active !== false && String(p.name || '').trim() !== '')
      .map((p) => String(p.name).trim());
    if (!names.some((n) => n.toLowerCase() === 'kurir toko')) {
      names.unshift('Kurir Toko');
    } else {
      names.sort((a, b) =>
        a.toLowerCase() === 'kurir toko' ? -1 : b.toLowerCase() === 'kurir toko' ? 1 : a.localeCompare(b)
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
          { [shippingModalOrder.id]: { courier: courierName, trackingNumber: finalTracking } }
        );
        if (!printed) {
          showError('Popup cetak resi diblokir browser. Izinkan popup untuk mencetak label.');
        }
      }
      showNotification(`Pesanan ${shippingModalOrder.order_number} dikirim melalui ${courierName}.`);
      setShippingModalOrder(null);
      window.dispatchEvent(new CustomEvent('salampos:omnichannel-updated'));
      loadData();
    } catch (err: any) {
      showError(`Gagal memproses pengiriman: ${err.message}`);
    } finally {
      setIsUpdatingShipping(false);
    }
  };

  const printableOrders = orders.filter((o) =>
    ['confirmed', 'processing', 'shipped'].includes(o.status)
  );

  const toggleOrderSelect = (orderId: number) => {
    setSelectedOrderIds((prev) =>
      prev.includes(orderId) ? prev.filter((id) => id !== orderId) : [...prev, orderId]
    );
  };

  const toggleSelectAllPrintable = () => {
    const printableIds = printableOrders.map((o) => o.id);
    if (printableIds.length === 0) return;
    const allSelected = printableIds.every((id) => selectedOrderIds.includes(id));
    setSelectedOrderIds(allSelected ? [] : printableIds);
  };

  const handlePrintSingleLabel = (order: OmnichannelOrder) => {
    const printed = openShippingLabelsPrintWindow([order], getSenderLabelInfo(), labelPrintLayout);
    if (!printed) {
      showError('Popup cetak resi diblokir browser. Izinkan popup untuk mencetak resi.');
    }
  };

  const handlePrintBulkLabels = () => {
    const chosen = orders.filter((o) => selectedOrderIds.includes(o.id));
    if (chosen.length === 0) return;
    const printed = openShippingLabelsPrintWindow(chosen, getSenderLabelInfo(), labelPrintLayout);
    if (!printed) {
      showError('Popup cetak resi massal diblokir browser. Izinkan popup untuk mencetak resi.');
    }
  };

  const handleSaveOmniSettings = async (e: React.FormEvent) => {
    e.preventDefault();
    setIsSavingSettings(true);
    try {
      const res = await omnichannelService.updateSettings(omniSettings);
      setOmniSettings(res.settings);
      showNotification('Pengaturan operasional Omnichannel & penugasan kasir berhasil disimpan.');
    } catch (err: any) {
      showError(`Gagal menyimpan pengaturan: ${err.message}`);
    } finally {
      setIsSavingSettings(false);
    }
  };

  const openAccountModal = (acc?: SalesChannelAccountItem, presetChannelId?: number) => {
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
      loadData();
    } catch (err: any) {
      showError(`Gagal menyimpan akun saluran: ${err.message}`);
    } finally {
      setIsSavingAccount(false);
    }
  };

  const handleToggleAccount = async (id: number) => {
    try {
      await omnichannelService.toggleAccount(id);
      showNotification('Status akun saluran berhasil diperbarui.');
      loadData();
    } catch (err: any) {
      showError(`Gagal mengubah status akun: ${err.message}`);
    }
  };

  const handleDeleteAccount = (acc: SalesChannelAccountItem) => {
    setDeleteTarget({ type: 'account', id: acc.id, name: acc.account_name });
  };

  const handleCancelOrder = (orderId: number) => {
    setPendingCancelOrderId(orderId);
  };

  const executeCancelOrder = async () => {
    if (!pendingCancelOrderId) return;
    const orderId = pendingCancelOrderId;
    setPendingCancelOrderId(null);
    try {
      await omnichannelService.cancelOrder(orderId);
      showNotification('Pesanan dibatalkan dan reservasi stok berhasil dilepaskan.');
      loadData();
    } catch (err: any) {
      showError(`Gagal membatalkan pesanan: ${err.message}`);
    }
  };

  const handleSaveStoreSettings = async () => {
    try {
      setIsLoading(true);
      await omnichannelService.updateStore({
        name: storeName,
        slug: storeSlug,
        tagline: storeTagline,
        description: storeDesc,
        primary_color: storeColor,
        is_published: isPublished,
      });
      showNotification('Pengaturan toko online berhasil disimpan.');
      loadData();
    } catch (err: any) {
      showError(`Gagal menyimpan pengaturan: ${err.message}`);
    } finally {
      setIsLoading(false);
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
      showNotification('Daftar produk tayang Webstore vs Khusus Offline berhasil disimpan.');
    } catch (err: any) {
      showError(`Gagal menyimpan daftar produk webstore: ${err.message}`);
    } finally {
      setIsSavingWebstoreCatalog(false);
    }
  };

  return (
    <div className="flex-1 flex flex-col h-full bg-slate-50 p-4 sm:p-6 lg:p-8 overflow-y-auto font-sans">
      <div className="max-w-7xl mx-auto w-full space-y-6">
        {/* Notification & Error Banners */}
        {notification && (
          <div className="p-3 bg-emerald-50 border border-emerald-200 rounded-xl text-xs font-semibold text-emerald-800 flex items-center justify-between gap-2 animate-fade-in">
            <div className="flex items-center space-x-2">
              <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
              <span>{notification}</span>
            </div>
            <button onClick={() => setNotification(null)} className="text-emerald-700 hover:text-emerald-900 font-bold">✕</button>
          </div>
        )}
        {errorBanner && (
          <div className="p-3 bg-rose-50 border border-rose-200 rounded-xl text-xs font-semibold text-rose-800 flex items-center justify-between gap-2 animate-fade-in">
            <div className="flex items-center space-x-2">
              <AlertCircle className="w-4 h-4 text-rose-600 shrink-0" />
              <span>{errorBanner}</span>
            </div>
            <button onClick={() => setErrorBanner(null)} className="text-rose-700 hover:text-rose-900 font-bold">✕</button>
          </div>
        )}
        {pendingCancelOrderId !== null && (
          <div className="p-3.5 bg-amber-50 border border-amber-300 rounded-xl text-xs font-semibold text-amber-900 flex flex-wrap items-center justify-between gap-3">
            <span>Yakin ingin membatalkan pesanan online #{pendingCancelOrderId}? Reservasi stok akan langsung dibebaskan.</span>
            <div className="flex items-center gap-2">
              <button
                onClick={() => setPendingCancelOrderId(null)}
                className="px-3 py-1.5 rounded-lg bg-white border border-amber-300 text-amber-900 hover:bg-amber-100 font-bold cursor-pointer"
              >
                Batal
              </button>
              <button
                onClick={executeCancelOrder}
                className="px-3 py-1.5 rounded-lg bg-rose-600 text-white hover:bg-rose-700 font-bold cursor-pointer"
              >
                Ya, Batalkan Pesanan
              </button>
            </div>
          </div>
        )}

        {/* Header */}
        <div className="flex flex-col lg:flex-row lg:items-center justify-between pb-4 border-b border-slate-200 gap-4">
          <div className="min-w-0">
            <h1 className="text-xl sm:text-2xl font-black text-slate-900 tracking-tight flex items-center gap-2">
              <Globe className="w-6 h-6 shrink-0 text-[#0D9488]" />
              <span>Omnichannel &amp; Toko Online</span>
            </h1>
            <p className="text-xs sm:text-sm text-slate-500 mt-1">
              {canMarketplace
                ? 'Kelola pesanan online, etalase Toko Online Mandiri, pemetaan SKU kanal, dan log sinkronisasi stok gudang.'
                : 'Kelola etalase Toko Online Mandiri, antrean pesanan online, dan alokasi stok fisik gudang.'}
            </p>
          </div>

          <div className="flex flex-wrap items-center gap-2 shrink-0">
            <button
              onClick={() => loadData()}
              disabled={isLoading}
              className="h-9 w-9 inline-flex items-center justify-center bg-white border border-slate-200 hover:border-teal-400 rounded-xl text-slate-600 transition-colors shadow-xs cursor-pointer"
              title="Segarkan Data"
            >
              <RefreshCw className={`w-4 h-4 ${isLoading ? 'animate-spin text-[#0D9488]' : ''}`} />
            </button>

            {canOnlineStore && (
              <a
                href={getStorefrontUrl(storeSlug)}
                target="_blank"
                rel="noreferrer"
                className="h-9 px-3.5 bg-white border border-slate-300 hover:bg-slate-50 text-slate-800 rounded-xl text-xs font-bold shadow-xs inline-flex items-center gap-1.5 whitespace-nowrap transition-all"
              >
                <ExternalLink className="w-4 h-4 text-slate-500 shrink-0" />
                <span>Kunjungi Storefront</span>
              </a>
            )}

            {canMarketplace && (
              <button
                onClick={handleSyncNow}
                disabled={isSyncing}
                className="h-9 px-4 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-bold shadow-md shadow-teal-900/20 inline-flex items-center gap-1.5 whitespace-nowrap transition-all cursor-pointer disabled:opacity-60"
              >
                <RefreshCw className={`w-4 h-4 shrink-0 ${isSyncing ? 'animate-spin' : ''}`} />
                <span>{isSyncing ? 'Menyinkronkan...' : 'Catat Sinkronisasi Lokal'}</span>
              </button>
            )}
          </div>
        </div>

        {/* Tab Switcher & Filter Bar */}
        <div className="space-y-3">
          <div className="inline-flex flex-wrap bg-white p-1 rounded-2xl border border-slate-200 shadow-2xs gap-1">
            {canOrderQueue && (
              <button
                type="button"
                onClick={() => setActiveTab('orders')}
                className={`px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center space-x-2 whitespace-nowrap cursor-pointer ${
                  activeTab === 'orders'
                    ? 'bg-[#0D9488] text-white shadow-xs'
                    : 'text-slate-600 hover:text-slate-900'
                }`}
              >
                <ShoppingBag className="w-4 h-4" />
                <span className="tabular-nums">Pesanan Online ({orders.length})</span>
              </button>
            )}

            {canMarketplace && (
              <button
                type="button"
                onClick={() => setActiveTab('channels')}
                className={`px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center space-x-2 whitespace-nowrap cursor-pointer ${
                  activeTab === 'channels'
                    ? 'bg-[#0D9488] text-white shadow-xs'
                    : 'text-slate-600 hover:text-slate-900'
                }`}
              >
                <Globe className="w-4 h-4" />
                <span className="tabular-nums">Kanal &amp; Pemetaan SKU ({channels.length})</span>
              </button>
            )}

            {canOnlineStore && (
              <button
                type="button"
                onClick={() => setActiveTab('store_settings')}
                className={`px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center space-x-2 whitespace-nowrap cursor-pointer ${
                  activeTab === 'store_settings'
                    ? 'bg-[#0D9488] text-white shadow-xs'
                    : 'text-slate-600 hover:text-slate-900'
                }`}
              >
                <Store className="w-4 h-4" />
                <span>Pengaturan Storefront</span>
              </button>
            )}

            {canOnlineStore && (
              <button
                type="button"
                onClick={() => setActiveTab('store_appearance')}
                className={`px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center space-x-2 whitespace-nowrap cursor-pointer ${
                  activeTab === 'store_appearance'
                    ? 'bg-[#0D9488] text-white shadow-xs'
                    : 'text-slate-600 hover:text-slate-900'
                }`}
              >
                <LayoutTemplate className="w-4 h-4" />
                <span>Tampilan Toko</span>
              </button>
            )}

            {canOnlineStore && (
              <button
                type="button"
                onClick={() => setActiveTab('shipping')}
                className={`px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center space-x-2 whitespace-nowrap cursor-pointer ${
                  activeTab === 'shipping'
                    ? 'bg-[#0D9488] text-white shadow-xs'
                    : 'text-slate-600 hover:text-slate-900'
                }`}
              >
                <Truck className="w-4 h-4" />
                <span>Kurir &amp; Tarif</span>
              </button>
            )}

            <button
              type="button"
              onClick={() => setActiveTab('omni_settings')}
              className={`px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center space-x-2 whitespace-nowrap cursor-pointer ${
                activeTab === 'omni_settings'
                  ? 'bg-[#0D9488] text-white shadow-xs'
                  : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              <Settings className="w-4 h-4" />
              <span>Pengaturan Omnichannel</span>
            </button>
          </div>

          {/* Search & Status Filter */}
          {activeTab === 'orders' && (
            <div className="flex flex-wrap items-center gap-2">
              <div className="flex flex-wrap bg-white p-1 rounded-xl border border-slate-200 text-xs gap-0.5">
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
                      className={`px-2.5 py-1 rounded-lg font-bold transition-all cursor-pointer inline-flex items-center gap-1.5 ${
                        isActive
                          ? 'bg-teal-50 text-[#0F766E] border border-teal-200'
                          : 'text-slate-600 hover:text-slate-900'
                      }`}
                    >
                      <span>{st.label}</span>
                      <span
                        className={`px-1.5 py-0.5 rounded-full text-[10px] font-black leading-none tabular-nums ${
                          st.id === 'pending' && count > 0
                            ? 'bg-amber-100 text-amber-800'
                            : isActive
                            ? 'bg-teal-100 text-[#115E59]'
                            : 'bg-slate-100 text-slate-600'
                        }`}
                      >
                        {count}
                      </span>
                    </button>
                  );
                })}
              </div>

              <select
                value={periodFilter}
                onChange={(e) => setPeriodFilter(e.target.value as any)}
                aria-label="Filter Periode Pesanan"
                className="px-3 py-2 text-xs font-bold bg-white border border-slate-200 rounded-xl text-slate-700 focus:outline-none focus:ring-2 focus:ring-teal-500/20 focus:border-teal-500 cursor-pointer"
              >
                <option value="all">Semua Waktu</option>
                <option value="today">Hari Ini</option>
                <option value="2d">Kemarin &amp; Hari Ini</option>
                <option value="7d">7 Hari Terakhir</option>
                <option value="30d">30 Hari Terakhir</option>
                <option value="custom">Rentang Tanggal</option>
              </select>

              {periodFilter === 'custom' && (
                <div className="flex items-center gap-1.5 text-xs">
                  <input
                    type="date"
                    value={customStartDate}
                    onChange={(e) => setCustomStartDate(e.target.value)}
                    aria-label="Tanggal Mulai"
                    className="px-2.5 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-700"
                  />
                  <span className="text-slate-400 font-bold">-</span>
                  <input
                    type="date"
                    value={customEndDate}
                    onChange={(e) => setCustomEndDate(e.target.value)}
                    aria-label="Tanggal Selesai"
                    className="px-2.5 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-700"
                  />
                </div>
              )}

              <div className="relative min-w-[230px]">
                <Search className="w-3.5 h-3.5 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
                <input
                  type="text"
                  placeholder="Cari no. order atau pembeli..."
                  value={searchQuery}
                  onChange={(e) => setSearchQuery(e.target.value)}
                  onKeyDown={(e) => e.key === 'Enter' && loadData()}
                  className="w-full pl-8 pr-8 py-2 text-xs bg-white border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-teal-500/20 focus:border-teal-500"
                />
                {searchQuery && (
                  <button
                    type="button"
                    onClick={() => setSearchQuery('')}
                    aria-label="Hapus pencarian"
                    className="absolute right-2.5 top-1/2 -translate-y-1/2 p-0.5 rounded-full text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer"
                  >
                    <X className="w-3.5 h-3.5" />
                  </button>
                )}
              </div>
            </div>
          )}
        </div>

        {/* Main Content Area */}
        <div className="space-y-6">
        {/* ========================================================================= */}
        {/* TAB 1: DAFTAR PESANAN ONLINE (ORDERS) */}
        {/* ========================================================================= */}
        {activeTab === 'orders' && (
          <div className="space-y-4">
            {orders.length === 0 ? (
              <div className="bg-white rounded-3xl border border-dashed border-slate-300 p-12 text-center">
                <ShoppingBag className="w-12 h-12 text-slate-300 mx-auto mb-3" />
                <h3 className="text-base font-bold text-slate-700">Belum Ada Pesanan Masuk Online</h3>
                <p className="text-xs text-slate-500 max-w-md mx-auto mt-1 mb-4">
                  Pesanan dari Toko Online, Shopee, Tokopedia, TikTok Shop, atau WhatsApp akan otomatis masuk ke sini
                  dengan mekanisme soft reservation stok 30 menit.
                </p>
                <button
                  onClick={handleSyncNow}
                  className="px-4 py-2 bg-[#0D9488] hover:bg-[#0F766E] text-white text-xs font-bold rounded-xl shadow-xs"
                >
                  Tarik Pesanan Terbaru
                </button>
              </div>
            ) : (
              <div className="space-y-3">
                {selectedOrderIds.length > 0 && (
                  <div className="bg-teal-50 border border-teal-200 rounded-2xl px-4 py-2.5 flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-2 text-xs font-bold text-[#115E59]">
                      <Printer className="w-4 h-4 text-[#0D9488]" />
                      <span className="tabular-nums">{selectedOrderIds.length} pesanan dipilih untuk cetak resi</span>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                      <select
                        value={labelPrintLayout}
                        onChange={(e) => setLabelPrintLayout(e.target.value as any)}
                        aria-label="Format Kertas Resi"
                        className="px-2.5 py-1.5 rounded-xl border border-teal-200 bg-white text-xs font-bold text-slate-700 cursor-pointer"
                      >
                        <option value="thermal_100x150">Thermal 100×150 mm</option>
                        <option value="a4_grid">A4 Grid (4 Label)</option>
                      </select>
                      <button
                        type="button"
                        onClick={handlePrintBulkLabels}
                        className="px-3.5 py-1.5 rounded-xl bg-[#0D9488] hover:bg-[#0F766E] text-white text-xs font-bold inline-flex items-center gap-1.5 shadow-xs cursor-pointer"
                      >
                        <Printer className="w-3.5 h-3.5" />
                        <span>Cetak Resi Massal ({selectedOrderIds.length})</span>
                      </button>
                      <button
                        type="button"
                        onClick={() => setSelectedOrderIds([])}
                        className="px-2.5 py-1.5 rounded-xl bg-white hover:bg-slate-100 border border-slate-200 text-xs font-bold text-slate-600 cursor-pointer"
                      >
                        Batal Pilih
                      </button>
                    </div>
                  </div>
                )}

                <div className="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-xs">
                  <div className="overflow-x-auto">
                    <table className="w-full text-left border-collapse text-xs">
                      <thead>
                        <tr className="bg-slate-50 text-[11px] font-bold text-slate-600 uppercase tracking-wider border-b border-slate-200">
                          <th className="py-3 px-3 w-9 text-center">
                            <input
                              type="checkbox"
                              aria-label="Pilih semua pesanan siap cetak resi"
                              disabled={printableOrders.length === 0}
                              checked={
                                printableOrders.length > 0 &&
                                printableOrders.every((o) => selectedOrderIds.includes(o.id))
                              }
                              onChange={toggleSelectAllPrintable}
                              className="rounded border-slate-300 text-[#0D9488] focus:ring-[#0D9488] cursor-pointer"
                            />
                          </th>
                          <th className="py-3 px-4 whitespace-nowrap">No. Order &amp; Tanggal</th>
                        <th className="py-3 px-4 whitespace-nowrap">Saluran</th>
                        <th className="py-3 px-4 whitespace-nowrap">Pelanggan &amp; Tujuan</th>
                        <th className="py-3 px-4 text-center whitespace-nowrap">Item</th>
                        <th className="py-3 px-4 text-right whitespace-nowrap">Total Tagihan</th>
                        <th className="py-3 px-4 text-center whitespace-nowrap">Pembayaran</th>
                        <th className="py-3 px-4 text-center whitespace-nowrap">Status Reservasi</th>
                        <th className="py-3 px-4 text-center whitespace-nowrap">Tindakan</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                      {orders.map((order) => {
                        const isPending = order.status === 'pending';
                        const isConfirmed = order.status === 'confirmed';
                        const isProcessing = order.status === 'processing';
                        const isShipped = order.status === 'shipped';
                        const isDelivered = order.status === 'delivered';
                        const isPrintable = isConfirmed || isProcessing || isShipped;
                        const isSelected = selectedOrderIds.includes(order.id);
                        const isActionable = isPending || isConfirmed || isProcessing;
                        const todayStart = new Date();
                        todayStart.setHours(0, 0, 0, 0);
                        const orderCreated = order.created_at ? new Date(order.created_at) : null;
                        let daysOverdue = 0;
                        if (isActionable && orderCreated && !Number.isNaN(orderCreated.getTime())) {
                          const orderDay = new Date(orderCreated);
                          orderDay.setHours(0, 0, 0, 0);
                          daysOverdue = Math.floor((todayStart.getTime() - orderDay.getTime()) / 86400000);
                        }

                        return (
                          <tr key={order.id} className={`hover:bg-slate-50/80 transition-colors ${isSelected ? 'bg-teal-50/40' : ''}`}>
                            <td className="py-3 px-3 text-center">
                              {isPrintable ? (
                                <input
                                  type="checkbox"
                                  aria-label={`Pilih ${order.order_number}`}
                                  checked={isSelected}
                                  onChange={() => toggleOrderSelect(order.id)}
                                  className="rounded border-slate-300 text-[#0D9488] focus:ring-[#0D9488] cursor-pointer"
                                />
                              ) : (
                                <span className="text-slate-300">-</span>
                              )}
                            </td>
                            <td className="py-3 px-4 whitespace-nowrap">
                              <div className="font-mono font-black text-slate-900 tracking-tight flex items-center gap-1.5">
                                <span>{order.order_number}</span>
                                {daysOverdue >= 1 && (
                                  <span className="px-1.5 py-0.5 rounded-md text-[10px] font-sans font-bold bg-amber-100 text-amber-800 border border-amber-200">
                                    {daysOverdue === 1 ? 'Kemarin' : `Tertunda ${daysOverdue} hr`}
                                  </span>
                                )}
                              </div>
                              <div className="text-[11px] text-slate-500 flex items-center space-x-1 mt-0.5">
                                <Clock className="w-3 h-3 text-slate-400 shrink-0" />
                                <span>{order.created_at?.slice(0, 16)}</span>
                              </div>
                            </td>

                            <td className="py-3 px-4 whitespace-nowrap">
                              <span className="inline-flex items-center space-x-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-teal-50 text-teal-800 border border-teal-200 whitespace-nowrap">
                                <Globe className="w-3 h-3 text-teal-600 shrink-0" />
                                <span>{order.onlineStore ? 'Web Storefront' : 'Marketplace'}</span>
                              </span>
                            </td>

                            <td className="py-3 px-4">
                              <div className="font-bold text-slate-900 whitespace-nowrap">{order.customer_name}</div>
                              <div className="text-[11px] text-slate-500 truncate max-w-[190px]">
                                {order.shipping_city ? `${order.shipping_city} (${order.shipping_address})` : 'Ambil di Toko (BOPIS)'}
                              </div>
                            </td>

                            <td className="py-3 px-4 text-center whitespace-nowrap">
                              <span className="px-2 py-0.5 bg-slate-100 rounded-md font-bold text-slate-700 tabular-nums whitespace-nowrap">
                                {order.items?.length || 0} produk
                              </span>
                            </td>

                            <td className="py-3 px-4 text-right font-black text-slate-900 tabular-nums whitespace-nowrap">
                              {formatRupiah(order.grand_total)}
                            </td>

                            <td className="py-3 px-4 text-center whitespace-nowrap">
                              {order.payment_status === 'paid' ? (
                                <span className="inline-flex items-center space-x-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 whitespace-nowrap">
                                  <Check className="w-3 h-3 shrink-0" />
                                  <span>Lunas</span>
                                </span>
                              ) : (
                                <span className="inline-flex items-center space-x-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200 whitespace-nowrap">
                                  <Clock className="w-3 h-3 shrink-0" />
                                  <span>Menunggu Bayar</span>
                                </span>
                              )}
                            </td>

                            <td className="py-3 px-4 text-center whitespace-nowrap">
                              {isPending ? (
                                <span className="inline-flex items-center space-x-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-teal-50 text-teal-800 border border-teal-200 whitespace-nowrap">
                                  <ShieldCheck className="w-3 h-3 shrink-0" />
                                  <span>Tersimpan (TTL 30m)</span>
                                </span>
                              ) : isConfirmed ? (
                                <span className="inline-flex items-center space-x-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-800 border border-emerald-200 whitespace-nowrap">
                                  <PackageCheck className="w-3 h-3 shrink-0" />
                                  <span>Stok Terpotong</span>
                                </span>
                              ) : isProcessing ? (
                                <span className="inline-flex items-center space-x-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-800 border border-indigo-200 whitespace-nowrap">
                                  <Boxes className="w-3 h-3 shrink-0" />
                                  <span>Sedang Dipacking</span>
                                </span>
                              ) : isShipped ? (
                                <span className="inline-flex items-center space-x-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-sky-50 text-sky-800 border border-sky-200 whitespace-nowrap">
                                  <Truck className="w-3 h-3 shrink-0" />
                                  <span>Dikirim Kurir</span>
                                </span>
                              ) : isDelivered ? (
                                <span className="inline-flex items-center space-x-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-900 border border-emerald-300 whitespace-nowrap">
                                  <CheckCircle2 className="w-3 h-3 shrink-0" />
                                  <span>Diterima Pembeli</span>
                                </span>
                              ) : (
                                <span className="inline-flex items-center space-x-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200 whitespace-nowrap">
                                  <X className="w-3 h-3 shrink-0" />
                                  <span>Dilepaskan</span>
                                </span>
                              )}
                            </td>

                            <td className="py-3 px-4 text-center whitespace-nowrap">
                              <div className="flex items-center justify-center space-x-1.5">
                              {((order.payment_proofs && order.payment_proofs.length > 0) || order.payment_status === 'pending_verification') && (
                                <button
                                  type="button"
                                  onClick={() => setProofVerificationOrder(order)}
                                  title="Lihat & Verifikasi Bukti Pembayaran"
                                  className={`inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold border cursor-pointer whitespace-nowrap ${
                                    order.payment_status === 'pending_verification'
                                      ? 'bg-sky-50 text-sky-800 border-sky-200 hover:bg-sky-100'
                                      : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100'
                                  }`}
                                >
                                  <FileCheck2 className="w-3.5 h-3.5" />
                                  <span>Bukti ({order.payment_proofs?.length || 1})</span>
                                </button>
                              )}
                              {isPending ? (
                                <div className="flex items-center justify-center space-x-1.5">
                                  <button
                                    onClick={() => {
                                      setSelectedOrderForConfirm(order);
                                      setConfirmFeeAmount(0);
                                      setConfirmTaxWithheld(0);
                                      setConfirmTaxMode('store_tax');
                                    }}
                                    className="px-2.5 py-1 rounded-lg text-[11px] font-bold text-white bg-[#0D9488] hover:bg-[#0F766E] transition-colors shadow-xs cursor-pointer whitespace-nowrap"
                                  >
                                    Konfirmasi
                                  </button>
                                  <button
                                    onClick={() => handleCancelOrder(order.id)}
                                    className="p-1 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer"
                                    title="Batalkan Pesanan"
                                  >
                                    <X className="w-4 h-4" />
                                  </button>
                                </div>
                              ) : isConfirmed ? (
                                <div className="flex items-center justify-center space-x-1.5">
                                  <button
                                    type="button"
                                    onClick={() => handleUpdateOrderStatus(order, 'processing')}
                                    className="px-2.5 py-1 rounded-lg text-[11px] font-bold text-indigo-800 bg-indigo-50 border border-indigo-200 hover:bg-indigo-100 cursor-pointer whitespace-nowrap"
                                  >
                                    Mulai Packing
                                  </button>
                                  <button
                                    type="button"
                                    onClick={() => openShippingModal(order)}
                                    className="px-2.5 py-1 rounded-lg text-[11px] font-bold text-sky-800 bg-sky-50 border border-sky-200 hover:bg-sky-100 cursor-pointer whitespace-nowrap"
                                  >
                                    Kirim
                                  </button>
                                  <button
                                    type="button"
                                    onClick={() => handlePrintSingleLabel(order)}
                                    title="Cetak Resi / Label Pengiriman"
                                    className="p-1.5 rounded-lg text-slate-600 bg-slate-100 hover:bg-slate-200 cursor-pointer"
                                  >
                                    <Printer className="w-3.5 h-3.5" />
                                  </button>
                                </div>
                              ) : isProcessing ? (
                                <div className="flex items-center justify-center space-x-1.5">
                                  <button
                                    type="button"
                                    onClick={() => openShippingModal(order)}
                                    className="px-2.5 py-1 rounded-lg text-[11px] font-bold text-white bg-[#0D9488] hover:bg-[#0F766E] cursor-pointer whitespace-nowrap"
                                  >
                                    Kirim Kurir / Resi
                                  </button>
                                  <button
                                    type="button"
                                    onClick={() => handlePrintSingleLabel(order)}
                                    title="Cetak Resi / Label Pengiriman"
                                    className="p-1.5 rounded-lg text-slate-600 bg-slate-100 hover:bg-slate-200 cursor-pointer"
                                  >
                                    <Printer className="w-3.5 h-3.5" />
                                  </button>
                                </div>
                              ) : isShipped ? (
                                <div className="flex items-center justify-center space-x-1.5">
                                  <button
                                    type="button"
                                    onClick={() => handleUpdateOrderStatus(order, 'delivered')}
                                    className="px-2.5 py-1 rounded-lg text-[11px] font-bold text-emerald-800 bg-emerald-50 border border-emerald-200 hover:bg-emerald-100 cursor-pointer whitespace-nowrap"
                                  >
                                    Tandai Selesai
                                  </button>
                                  <button
                                    type="button"
                                    onClick={() => handlePrintSingleLabel(order)}
                                    title="Cetak Ulang Resi"
                                    className="p-1.5 rounded-lg text-slate-600 bg-slate-100 hover:bg-slate-200 cursor-pointer"
                                  >
                                    <Printer className="w-3.5 h-3.5" />
                                  </button>
                                </div>
                              ) : (
                                <span className="text-[11px] text-slate-400 font-medium whitespace-nowrap">Selesai</span>
                              )}
                              </div>
                            </td>
                          </tr>
                        );
                      })}
                    </tbody>
                  </table>
                </div>
              </div>
              </div>
            )}
          </div>
        )}

        {/* ========================================================================= */}
        {/* TAB 2: SALURAN & MARKETPLACE */}
        {/* ========================================================================= */}
        {activeTab === 'channels' && (
          <div className="space-y-5">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white rounded-2xl border border-slate-200 p-4 shadow-2xs">
              <div>
                <h2 className="text-sm font-black text-slate-900">Daftar Saluran Penjualan Online</h2>
                <p className="text-xs text-slate-500 mt-0.5">
                  5 saluran bawaan bersifat permanen. Anda dapat menambahkan saluran marketplace atau sosial komersial tambahan sesuai kebutuhan toko.
                </p>
              </div>
              <div className="flex flex-wrap items-center gap-2 self-start sm:self-auto shrink-0">
                <button
                  type="button"
                  onClick={() => setIsSimulatorOpen(true)}
                  className="px-3.5 py-2 bg-white border border-teal-300 hover:bg-teal-50 text-teal-800 rounded-xl text-xs font-bold shadow-xs flex items-center space-x-1.5 cursor-pointer"
                >
                  <Calculator className="w-4 h-4 text-[#0D9488]" />
                  <span>Simulasi Harga Marketplace</span>
                </button>
                <button
                  type="button"
                  onClick={() => setIsNewChannelModalOpen(true)}
                  className="px-4 py-2 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-bold shadow-xs flex items-center space-x-1.5 cursor-pointer"
                >
                  <Plus className="w-4 h-4" />
                  <span>Tambah Saluran</span>
                </button>
              </div>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
              {channels.map((ch) => {
                const isWebstore = ch.channel_type === 'webstore';
                const isSocial = ch.channel_type === 'social_commerce';
                const channelAccounts = accounts.filter((a) => a.sales_channel_id === ch.id);
                const latestLog = syncLogs.find((l) =>
                  channelAccounts.some((a) => a.id === l.sales_channel_account_id)
                );

                return (
                  <div
                    key={ch.id}
                    className={`bg-white rounded-3xl border p-5 sm:p-6 shadow-xs flex flex-col justify-between transition-all ${
                      ch.is_active ? 'border-teal-500/50 ring-1 ring-teal-500/20' : 'border-slate-200 opacity-85'
                    }`}
                  >
                    <div className="space-y-4">
                      <div className="flex items-start justify-between">
                        <div className="flex items-center space-x-3">
                          <div className="w-11 h-11 rounded-2xl bg-teal-50 text-teal-800 flex items-center justify-center font-bold shrink-0">
                            {isWebstore ? (
                              <Store className="w-5 h-5" />
                            ) : isSocial ? (
                              <Smartphone className="w-5 h-5" />
                            ) : (
                              <Globe className="w-5 h-5" />
                            )}
                          </div>
                          <div>
                            <div className="text-[10px] font-bold uppercase tracking-wider text-teal-800 bg-teal-50 px-2 py-0.5 rounded-full inline-block">
                              {ch.channel_type}
                            </div>
                            <h3 className="text-base font-black text-slate-900 mt-0.5">{ch.name}</h3>
                          </div>
                        </div>

                        <label className="relative inline-flex items-center cursor-pointer shrink-0">
                          <input
                            type="checkbox"
                            checked={ch.is_active}
                            onChange={() => handleToggleChannel(ch.id)}
                            className="sr-only peer"
                          />
                          <div className="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-[#0D9488]"></div>
                        </label>
                      </div>

                      <p className="text-xs text-slate-500 leading-relaxed">
                        {isWebstore
                          ? 'Etalase storefront instan siap terima order via keranjang belanja atau WhatsApp.'
                          : isSocial
                          ? 'Katalog interaktif WhatsApp dan tautan checkout di media sosial.'
                          : 'Sinkronisasi stok dua arah, reservasi otomatis, dan tarik pesanan live API.'}
                      </p>

                      {/* Embedded Per-Card Settings & Controls */}
                      {isWebstore ? (
                        <div className="p-3.5 bg-slate-50 rounded-2xl border border-slate-200/80 space-y-2.5 text-xs">
                          <div className="flex items-center justify-between">
                            <span className="font-bold text-slate-700">Status Storefront</span>
                            <span
                              className={`px-2 py-0.5 rounded-full text-[10px] font-bold ${
                                isPublished
                                  ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                                  : 'bg-amber-50 text-amber-700 border border-amber-200'
                              }`}
                            >
                              {isPublished ? 'Publik' : 'Draft'}
                            </span>
                          </div>
                          <div className="text-[11px] font-mono text-slate-500 truncate">
                            {getStorefrontDisplayHost(storeSlug)}
                          </div>
                          <div className="flex flex-wrap gap-2 pt-1">
                            <a
                              href={getStorefrontUrl(storeSlug)}
                              target="_blank"
                              rel="noreferrer"
                              className="flex-1 h-8 px-2.5 bg-white border border-slate-200 hover:border-teal-400 text-slate-700 rounded-xl text-[11px] font-bold inline-flex items-center justify-center gap-1 whitespace-nowrap"
                            >
                              <ExternalLink className="w-3.5 h-3.5 text-[#0D9488] shrink-0" />
                              <span>Buka Etalase</span>
                            </a>
                            <button
                              type="button"
                              onClick={() => setActiveTab('store_settings')}
                              className="flex-1 h-8 px-2.5 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-[11px] font-bold inline-flex items-center justify-center gap-1 whitespace-nowrap cursor-pointer"
                            >
                              <Sliders className="w-3.5 h-3.5 shrink-0" />
                              <span>Atur Storefront</span>
                            </button>
                          </div>
                        </div>
                      ) : (
                        <div className="p-3.5 bg-slate-50 rounded-2xl border border-slate-200/80 space-y-2.5 text-xs">
                          <div className="flex items-center justify-between">
                            <span className="font-bold text-slate-700 flex items-center gap-1.5">
                              <KeyRound className="w-3.5 h-3.5 text-[#0D9488]" />
                              <span>Akun Terhubung ({channelAccounts.length})</span>
                            </span>
                            <button
                              type="button"
                              onClick={() => openAccountModal(undefined, ch.id)}
                              className="text-[11px] font-bold text-[#0D9488] hover:text-[#0F766E] flex items-center gap-0.5 cursor-pointer"
                            >
                              <Plus className="w-3.5 h-3.5" />
                              <span>Tambah</span>
                            </button>
                          </div>

                          {channelAccounts.length === 0 ? (
                            <p className="text-[11px] text-slate-400 italic">
                              Belum ada akun toko terhubung di saluran ini.
                            </p>
                          ) : (
                            <div className="space-y-1.5 max-h-32 overflow-y-auto pr-0.5">
                              {channelAccounts.map((acc) => (
                                <div
                                  key={acc.id}
                                  className="p-2 bg-white rounded-xl border border-slate-200 flex items-center justify-between gap-2"
                                >
                                  <div className="min-w-0">
                                    <div className="font-bold text-slate-800 truncate text-[11px]">
                                      {acc.account_name}
                                    </div>
                                    <div className="text-[10px] text-slate-400 font-mono truncate">
                                      {acc.external_shop_id || 'Tanpa Shop ID'} •{' '}
                                      {acc.sync_inventory ? 'Stok' : ''}
                                      {acc.sync_inventory && acc.sync_orders ? '/' : ''}
                                      {acc.sync_orders ? 'Order' : ''}
                                    </div>
                                  </div>
                                  <div className="flex items-center gap-1 shrink-0">
                                    <button
                                      type="button"
                                      onClick={() => handleToggleAccount(acc.id)}
                                      className={`px-1.5 py-0.5 rounded-md text-[10px] font-bold cursor-pointer ${
                                        acc.is_active
                                          ? 'bg-emerald-50 text-emerald-700'
                                          : 'bg-slate-100 text-slate-500'
                                      }`}
                                      title="Aktif/Nonaktifkan Akun"
                                    >
                                      {acc.is_active ? 'On' : 'Off'}
                                    </button>
                                    <button
                                      type="button"
                                      onClick={() => openAccountModal(acc)}
                                      className="px-1.5 py-0.5 rounded-md bg-slate-100 hover:bg-teal-50 text-slate-700 hover:text-teal-800 text-[10px] font-bold cursor-pointer"
                                    >
                                      Atur
                                    </button>
                                    <button
                                      type="button"
                                      onClick={() => handleDeleteAccount(acc)}
                                      className="p-1 rounded-md text-slate-400 hover:text-rose-600 cursor-pointer"
                                      title="Hapus Akun"
                                    >
                                      <Trash2 className="w-3 h-3" />
                                    </button>
                                  </div>
                                </div>
                              ))}
                            </div>
                          )}

                          <div className="pt-1 flex flex-col gap-1.5">
                            <div className="p-2 bg-white rounded-xl border border-slate-200 flex items-center justify-between text-[10px]">
                              <span className="text-slate-600 tabular-nums">
                                Biaya: <strong>{ch.fee_percent || 0}%</strong>
                                {ch.fixed_fee ? ` + ${formatRupiah(ch.fixed_fee)}` : ''} •{' '}
                                <strong>
                                  {ch.tax_mode === 'withheld_by_marketplace'
                                    ? 'Pajak Dipotong MP'
                                    : ch.tax_mode === 'non_taxable'
                                    ? 'Bebas Pajak'
                                    : 'Ikut Pajak Toko'}
                                </strong>
                              </span>
                              <button
                                type="button"
                                onClick={() => openChannelRulesModal(ch)}
                                className="text-[#0D9488] hover:text-[#0F766E] font-bold cursor-pointer shrink-0 ml-2"
                              >
                                Atur
                              </button>
                            </div>
                            <div className="flex gap-2">
                              <button
                                type="button"
                                onClick={() => openSkuMappingModal(ch)}
                                className="flex-1 h-8 px-2.5 bg-white border border-slate-200 hover:border-teal-400 text-slate-700 rounded-xl text-[11px] font-bold inline-flex items-center justify-center gap-1 whitespace-nowrap cursor-pointer"
                              >
                                <Link2 className="w-3.5 h-3.5 text-[#0D9488] shrink-0" />
                                <span>Mapping SKU</span>
                              </button>
                              <button
                                type="button"
                                disabled={!ch.is_active || isSyncing}
                                onClick={() => handleSimulateMarketplaceOrder(ch.id)}
                                className="flex-1 h-8 px-2.5 bg-white border border-teal-200 hover:bg-teal-50 text-teal-800 rounded-xl text-[11px] font-bold inline-flex items-center justify-center gap-1 whitespace-nowrap cursor-pointer disabled:opacity-40"
                              >
                                <ShoppingBag className="w-3.5 h-3.5 text-[#0D9488] shrink-0" />
                                <span>Simulasi Order</span>
                              </button>
                            </div>
                          </div>
                        </div>
                      )}
                    </div>

                    <div className="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-[11px]">
                      <span className="text-slate-400 truncate max-w-[140px] tabular-nums">
                        {latestLog
                          ? `Sync: ${latestLog.records_synced} SKU (${latestLog.started_at?.slice(11, 16)})`
                          : 'Belum ada sinkronisasi'}
                      </span>
                      <div className="flex items-center space-x-2 shrink-0">
                        {!ch.is_default && (
                          <button
                            type="button"
                            onClick={() => handleDeleteChannel(ch)}
                            className="p-1 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 cursor-pointer"
                            title="Hapus Saluran Tambahan"
                          >
                            <Trash2 className="w-3.5 h-3.5" />
                          </button>
                        )}
                        <span
                          className={`font-bold shrink-0 ${
                            ch.is_active ? 'text-emerald-600 flex items-center space-x-1' : 'text-slate-400'
                          }`}
                        >
                          {ch.is_active ? (
                            <>
                              <CheckCircle2 className="w-3.5 h-3.5" />
                              <span>Aktif</span>
                            </>
                          ) : (
                            <span>Nonaktif</span>
                          )}
                        </span>
                      </div>
                    </div>
                  </div>
                );
              })}
            </div>

            {/* Sync Logs */}
            <div className="bg-white rounded-3xl border border-slate-200 p-6 shadow-xs space-y-4">
              <div>
                <h3 className="text-sm font-black text-slate-900 flex items-center gap-2">
                  <RefreshCw className="w-4 h-4 text-[#0D9488]" />
                  <span>Riwayat Log Sinkronisasi</span>
                </h3>
                <p className="text-xs text-slate-500 mt-0.5">
                  Catatan sinkronisasi stok gudang dan penarikan pesanan terbaru per akun saluran.
                </p>
              </div>
              {syncLogs.length === 0 ? (
                <div className="p-5 bg-slate-50 rounded-2xl border border-dashed border-slate-300 text-center text-xs text-slate-500">
                  Belum ada riwayat sinkronisasi. Klik <strong>Sinkronkan Marketplace</strong> di kanan atas untuk mencatat sinkronisasi awal.
                </div>
              ) : (
                <div className="overflow-x-auto">
                  <table className="w-full text-left border-collapse text-xs">
                    <thead>
                      <tr className="bg-slate-50 text-[11px] font-bold text-slate-600 uppercase tracking-wider border-b border-slate-200">
                        <th className="py-2.5 px-3">Waktu</th>
                        <th className="py-2.5 px-3">Akun / Saluran</th>
                        <th className="py-2.5 px-3">Jenis</th>
                        <th className="py-2.5 px-3 text-right">SKU Tersinkron</th>
                        <th className="py-2.5 px-3 text-center">Status</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                      {syncLogs.map((log) => (
                        <tr key={log.id} className="hover:bg-slate-50/70">
                          <td className="py-2.5 px-3 tabular-nums text-slate-600">
                            {log.started_at?.slice(0, 19).replace('T', ' ')}
                          </td>
                          <td className="py-2.5 px-3 font-bold text-slate-800">
                            {log.account?.account_name || `Akun #${log.sales_channel_account_id}`}
                            {log.account?.channel?.name ? ` (${log.account.channel.name})` : ''}
                          </td>
                          <td className="py-2.5 px-3 text-slate-600 font-mono text-[11px]">{log.sync_type}</td>
                          <td className="py-2.5 px-3 text-right font-black text-slate-900 tabular-nums">
                            {log.records_synced} SKU
                          </td>
                          <td className="py-2.5 px-3 text-center">
                            <span
                              className={`px-2 py-0.5 rounded-full text-[10px] font-bold ${
                                log.status === 'success'
                                  ? 'bg-emerald-50 text-emerald-700'
                                  : 'bg-amber-50 text-amber-700'
                              }`}
                            >
                              {log.status === 'success' ? 'Berhasil' : log.status}
                            </span>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </div>

            {/* Petunjuk Penggunaan Halaman Omnichannel */}
            <div className="bg-white border border-slate-200 rounded-3xl p-6 shadow-xs space-y-3">
              <div className="flex items-center space-x-2.5">
                <ShieldCheck className="w-5 h-5 text-[#0D9488] shrink-0" />
                <h3 className="text-sm font-black text-slate-900">
                  Penjelasan &amp; Petunjuk Penggunaan Halaman Omnichannel
                </h3>
              </div>
              <div className="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs text-slate-600 leading-relaxed">
                <div className="space-y-1.5">
                  <p className="font-bold text-slate-800">1. Mengelola Saluran &amp; Akun Toko</p>
                  <p>
                    Aktifkan atau nonaktifkan saluran melalui toggle di kanan atas kartu. Untuk marketplace pihak ketiga, klik <strong>+ Tambah</strong> di dalam kartu untuk menyimpan <em>Shop ID</em> dan token API. Anda juga dapat menambah saluran kustom (mis. Lazada/Instagram) melalui tombol <strong>Tambah Saluran</strong>.
                  </p>
                </div>
                <div className="space-y-1.5">
                  <p className="font-bold text-slate-800">2. Alur Pesanan Online &amp; Gudang Pickup</p>
                  <p>
                    Pesanan dari <strong>Storefront</strong> maupun <strong>Marketplace</strong> otomatis mengunci reservasi stok di gudang online dan mengirim notifikasi ke kasir yang ditunjuk di tab <strong>Pengaturan Omnichannel</strong>. Setelah dikonfirmasi kasir, gudang menyiapkan barang (<em>Packing → Kirim Kurir/Resi → Selesai</em>) dengan alamat pickup kurir mengikuti alamat gudang penyedia.
                  </p>
                </div>
              </div>
            </div>
          </div>
        )}

        {/* ========================================================================= */}
        {/* TAB 3: PENGATURAN STOREFRONT MANDIRI */}
        {/* ========================================================================= */}
        {activeTab === 'store_settings' && (
          <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
          <div className="lg:col-span-5 bg-white rounded-3xl border border-slate-200 p-6 shadow-xs space-y-5">
            <div>
              <h3 className="text-base font-black text-slate-900 tracking-tight">
                Konfigurasi Toko Online Mandiri (Storefront)
              </h3>
              <p className="text-xs text-slate-500 mt-0.5">
                Atur identitas etalase web toko online yang dapat diakses langsung oleh pelanggan publik.
              </p>
            </div>

            <div className="space-y-4">
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Nama Toko Online</label>
                <input
                  type="text"
                  value={storeName}
                  onChange={(e) => setStoreName(e.target.value)}
                  className="w-full text-xs p-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-teal-500/20 font-medium"
                />
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  Subdomain Slug (*.{getBaseDomain()})
                </label>
                <div className="flex items-center">
                  <input
                    type="text"
                    value={storeSlug}
                    onChange={(e) => setStoreSlug(e.target.value.toLowerCase().replace(/[^a-z0-9-]/g, ''))}
                    className="w-full text-xs p-2.5 bg-slate-50 border border-slate-200 rounded-l-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-teal-500/20 font-mono font-bold text-teal-900"
                  />
                  <span className="bg-slate-100 border border-l-0 border-slate-200 px-3 py-2.5 text-xs text-slate-500 font-bold rounded-r-xl">
                    .{getBaseDomain()}
                  </span>
                </div>
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Tagline Slogan Toko</label>
                <input
                  type="text"
                  value={storeTagline}
                  onChange={(e) => setStoreTagline(e.target.value)}
                  placeholder="Contoh: Belanja Kebutuhan Pokok Murah & Cepat"
                  className="w-full text-xs p-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-teal-500/20 font-medium"
                />
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Deskripsi Toko</label>
                <textarea
                  rows={3}
                  value={storeDesc}
                  onChange={(e) => setStoreDesc(e.target.value)}
                  placeholder="Ceritakan tentang toko Anda, keunggulan produk, dan jam pengiriman..."
                  className="w-full text-xs p-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-teal-500/20 font-medium"
                />
              </div>

              <div className="grid grid-cols-2 gap-4">
                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">Warna Identitas (Primary Color)</label>
                  <div className="flex items-center space-x-2">
                    <input
                      type="color"
                      value={storeColor}
                      onChange={(e) => setStoreColor(e.target.value)}
                      className="w-10 h-10 rounded-xl border border-slate-200 cursor-pointer p-0.5"
                    />
                    <span className="font-mono text-xs font-bold text-slate-700">{storeColor}</span>
                  </div>
                </div>

                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">Status Publikasi</label>
                  <select
                    value={isPublished ? 'published' : 'draft'}
                    onChange={(e) => setIsPublished(e.target.value === 'published')}
                    className="w-full text-xs p-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-teal-500/20 font-medium"
                  >
                    <option value="published">Publik (Dapat Diakses Pelanggan)</option>
                    <option value="draft">Draft (Hanya Admin)</option>
                  </select>
                </div>
              </div>
            </div>

            {canOnlineStore && (
              <OnlineStorePaymentSettingsPanel
                settings={omniSettings}
                onChange={setOmniSettings}
                canEdit={canManagePaymentSettings}
                onNotify={showNotification}
                onError={showError}
              />
            )}

            <div className="pt-4 border-t border-slate-100 flex justify-end">
              <button
                onClick={handleSaveStoreSettings}
                disabled={isLoading}
                className="px-5 py-2.5 rounded-xl text-xs font-bold text-white bg-[#0D9488] hover:bg-[#0F766E] disabled:opacity-50 transition-colors shadow-xs flex items-center space-x-1.5 cursor-pointer"
              >
                <CheckCircle2 className="w-4 h-4" />
                <span>Simpan Pengaturan Storefront</span>
              </button>
            </div>
          </div>

          {/* Kontrol Produk Tayang Webstore vs Khusus Offline */}
          <div className="lg:col-span-7 bg-white rounded-3xl border border-slate-200 p-6 shadow-xs space-y-4">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
              <div>
                <h3 className="text-base font-black text-slate-900 tracking-tight">
                  Produk Tayang di Webstore vs Khusus Offline
                </h3>
                <p className="text-xs text-slate-500 mt-0.5">
                  Tentukan barang gudang mana saja yang boleh tampil &amp; dibeli di Webstore. Barang khusus offline tetap normal di Kasir (POS).
                </p>
              </div>
              <button
                type="button"
                onClick={handleSaveWebstoreCatalog}
                disabled={isSavingWebstoreCatalog}
                className="px-4 py-2 rounded-xl text-xs font-bold text-white bg-[#0D9488] hover:bg-[#0F766E] disabled:opacity-50 shadow-xs cursor-pointer shrink-0 self-start sm:self-auto"
              >
                {isSavingWebstoreCatalog ? 'Menyimpan...' : 'Simpan Visibilitas Produk'}
              </button>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
              <label
                className={`p-3 rounded-xl border cursor-pointer ${
                  webstoreMode === 'all_except_excluded'
                    ? 'bg-teal-50 border-[#0D9488] text-teal-900'
                    : 'bg-slate-50 border-slate-200 text-slate-700'
                }`}
              >
                <div className="flex items-center gap-2 font-bold">
                  <input
                    type="radio"
                    checked={webstoreMode === 'all_except_excluded'}
                    onChange={() => setWebstoreMode('all_except_excluded')}
                  />
                  <span>Semua Produk Kecuali yang Dikecualikan</span>
                </div>
                <p className="text-[11px] text-slate-500 mt-1 pl-5">
                  Cocok jika hampir semua barang dijual online, hanya beberapa barang khusus offline.
                </p>
              </label>

              <label
                className={`p-3 rounded-xl border cursor-pointer ${
                  webstoreMode === 'selected_only'
                    ? 'bg-teal-50 border-[#0D9488] text-teal-900'
                    : 'bg-slate-50 border-slate-200 text-slate-700'
                }`}
              >
                <div className="flex items-center gap-2 font-bold">
                  <input
                    type="radio"
                    checked={webstoreMode === 'selected_only'}
                    onChange={() => setWebstoreMode('selected_only')}
                  />
                  <span>Hanya Produk Terpilih</span>
                </div>
                <p className="text-[11px] text-slate-500 mt-1 pl-5">
                  Cocok jika hanya barang tertentu yang ingin ditampilkan di Webstore.
                </p>
              </label>
            </div>

            <div className="relative">
              <Search className="w-3.5 h-3.5 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
              <input
                type="text"
                value={webstoreSearch}
                onChange={(e) => setWebstoreSearch(e.target.value)}
                placeholder="Cari produk atau SKU..."
                className="w-full pl-8 pr-8 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl"
              />
              {webstoreSearch && (
                <button
                  type="button"
                  onClick={() => setWebstoreSearch('')}
                  className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 cursor-pointer"
                >
                  <X className="w-3.5 h-3.5" />
                </button>
              )}
            </div>

            <div className="max-h-72 overflow-y-auto divide-y divide-slate-100 border border-slate-200 rounded-2xl">
              {webstoreProducts
                .filter((p) => {
                  const q = webstoreSearch.toLowerCase().trim();
                  return (
                    !q ||
                    p.product_name.toLowerCase().includes(q) ||
                    p.sku.toLowerCase().includes(q)
                  );
                })
                .map((p) => {
                  const isVisible =
                    webstoreMode === 'selected_only'
                      ? includedVariantIds.includes(p.product_variant_id)
                      : !excludedVariantIds.includes(p.product_variant_id);

                  const toggleProduct = () => {
                    if (webstoreMode === 'selected_only') {
                      setIncludedVariantIds((prev) =>
                        isVisible
                          ? prev.filter((id) => id !== p.product_variant_id)
                          : [...prev, p.product_variant_id]
                      );
                    } else {
                      setExcludedVariantIds((prev) =>
                        isVisible
                          ? [...prev, p.product_variant_id]
                          : prev.filter((id) => id !== p.product_variant_id)
                      );
                    }
                  };

                  return (
                    <div
                      key={p.product_variant_id}
                      className="p-3 flex items-center justify-between gap-3 text-xs hover:bg-slate-50"
                    >
                      <div className="min-w-0">
                        <div className="font-bold text-slate-900 truncate">{p.product_name}</div>
                        <div className="text-[11px] text-slate-500 font-mono">
                          {p.sku} • {formatRupiah(p.price)}
                        </div>
                      </div>
                      <button
                        type="button"
                        onClick={toggleProduct}
                        className={`px-3 py-1 rounded-full text-[11px] font-bold cursor-pointer shrink-0 ${
                          isVisible
                            ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                            : 'bg-slate-100 text-slate-600 border border-slate-200'
                        }`}
                      >
                        {isVisible ? 'Tampil Online' : 'Khusus Offline'}
                      </button>
                    </div>
                  );
                })}
            </div>
          </div>
          </div>
        )}
        {/* ========================================================================= */}
        {/* TAB 4: PENGATURAN OPERASIONAL OMNICHANNEL */}
        {/* ========================================================================= */}
        {activeTab === 'store_appearance' && canOnlineStore && <StoreAppearancePanel />}

        {activeTab === 'shipping' && canOnlineStore && <ShippingManagementPanel />}

        {activeTab === 'omni_settings' && (
          <form
            onSubmit={handleSaveOmniSettings}
            className="w-full bg-white rounded-3xl border border-slate-200 p-6 shadow-xs space-y-6"
          >
            <div>
              <h3 className="text-base font-black text-slate-900 tracking-tight flex items-center gap-2">
                <Settings className="w-5 h-5 text-[#0D9488]" />
                <span>Pengaturan Operasional Omnichannel &amp; Kasir Online</span>
              </h3>
              <p className="text-xs text-slate-500 mt-0.5">
                Tentukan cabang &amp; gudang sumber stok online, kasir yang bertugas menangani pesanan masuk, serta aturan reservasi stok.
              </p>
            </div>

            {/* Cabang & Gudang */}
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  Cabang Pembukuan Penjualan Online
                </label>
                <select
                  value={omniSettings.default_branch_id}
                  onChange={(e) =>
                    setOmniSettings({ ...omniSettings, default_branch_id: Number(e.target.value) })
                  }
                  className="w-full text-xs p-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-teal-500/20 font-medium"
                >
                  {branches.length > 0 ? (
                    branches.map((b) => (
                      <option key={b.id} value={b.id}>
                        {b.name} {b.is_main_branch ? '(Utama)' : ''}
                      </option>
                    ))
                  ) : (
                    <option value={1}>Cabang Utama</option>
                  )}
                </select>
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  Gudang Sumber Stok Storefront &amp; Marketplace
                </label>
                <select
                  value={omniSettings.default_warehouse_id}
                  onChange={(e) =>
                    setOmniSettings({ ...omniSettings, default_warehouse_id: Number(e.target.value) })
                  }
                  className="w-full text-xs p-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-teal-500/20 font-medium"
                >
                  {warehouses.length > 0 ? (
                    warehouses.map((wh) => (
                      <option key={wh.id} value={wh.id}>
                        {wh.name || wh.warehouse_name} ({wh.warehouse_code})
                      </option>
                    ))
                  ) : (
                    <option value={1}>Gudang Utama</option>
                  )}
                </select>
              </div>
            </div>

            {/* Penugasan Kasir Penangan Order Online */}
            <div className="p-4 bg-slate-50 rounded-2xl border border-slate-200 space-y-3">
              <div className="flex items-center gap-2">
                <Users className="w-4 h-4 text-[#0D9488]" />
                <span className="text-xs font-black text-slate-900">
                  Penugasan Kasir Penangan Pesanan Online
                </span>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <label
                  className={`p-3 rounded-xl border cursor-pointer transition-all ${
                    omniSettings.cashier_handler_mode === 'all_cashiers'
                      ? 'bg-teal-50 border-[#0D9488] text-teal-900'
                      : 'bg-white border-slate-200 text-slate-700'
                  }`}
                >
                  <div className="flex items-center gap-2">
                    <input
                      type="radio"
                      name="cashier_handler_mode"
                      checked={omniSettings.cashier_handler_mode === 'all_cashiers'}
                      onChange={() =>
                        setOmniSettings({ ...omniSettings, cashier_handler_mode: 'all_cashiers' })
                      }
                    />
                    <span className="text-xs font-bold">Semua Kasir Aktif</span>
                  </div>
                  <p className="text-[11px] text-slate-500 mt-1 pl-5">
                    Semua kasir yang sedang bertugas menerima notifikasi dan bisa memproses order online.
                  </p>
                </label>

                <label
                  className={`p-3 rounded-xl border cursor-pointer transition-all ${
                    omniSettings.cashier_handler_mode === 'designated'
                      ? 'bg-teal-50 border-[#0D9488] text-teal-900'
                      : 'bg-white border-slate-200 text-slate-700'
                  }`}
                >
                  <div className="flex items-center gap-2">
                    <input
                      type="radio"
                      name="cashier_handler_mode"
                      checked={omniSettings.cashier_handler_mode === 'designated'}
                      onChange={() =>
                        setOmniSettings({ ...omniSettings, cashier_handler_mode: 'designated' })
                      }
                    />
                    <span className="text-xs font-bold">Kasir Khusus yang Ditunjuk</span>
                  </div>
                  <p className="text-[11px] text-slate-500 mt-1 pl-5">
                    Hanya kasir terpilih (kasir merangkap online / kasir khusus online) yang menangani antrean order.
                  </p>
                </label>
              </div>

              {omniSettings.cashier_handler_mode === 'designated' && (
                <div className="pt-2 space-y-2">
                  <span className="text-[11px] font-bold text-slate-600 block">
                    Pilih Karyawan / Kasir Penangan Order Online:
                  </span>
                  {employees.length === 0 ? (
                    <p className="text-xs text-slate-500">
                      Belum ada daftar karyawan aktif. Tambahkan akun kasir di menu Pengaturan Toko.
                    </p>
                  ) : (
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-48 overflow-y-auto pr-1">
                      {employees.map((emp) => {
                        const checked = omniSettings.designated_user_ids.includes(emp.id);
                        return (
                          <label
                            key={emp.id}
                            className={`flex items-center justify-between p-2.5 rounded-xl border text-xs cursor-pointer ${
                              checked
                                ? 'bg-white border-[#0D9488] text-slate-900'
                                : 'bg-white/70 border-slate-200 text-slate-600'
                            }`}
                          >
                            <div className="flex items-center gap-2 min-w-0">
                              <input
                                type="checkbox"
                                checked={checked}
                                onChange={(e) => {
                                  const nextIds = e.target.checked
                                    ? [...omniSettings.designated_user_ids, emp.id]
                                    : omniSettings.designated_user_ids.filter((id) => id !== emp.id);
                                  setOmniSettings({
                                    ...omniSettings,
                                    designated_user_ids: nextIds,
                                  });
                                }}
                              />
                              <span className="font-bold truncate">{emp.name}</span>
                            </div>
                            <span className="px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 text-[10px] font-bold uppercase shrink-0">
                              {emp.role}
                            </span>
                          </label>
                        );
                      })}
                    </div>
                  )}
                </div>
              )}
            </div>

            {/* Aturan Reservasi & Layanan */}
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  Masa Berlaku Reservasi Stok (Menit)
                </label>
                <FormattedNumberInput
                  min={5}
                  max={1440}
                  value={omniSettings.reservation_ttl_minutes}
                  onChange={(val) =>
                    setOmniSettings({
                      ...omniSettings,
                      reservation_ttl_minutes: Math.max(5, val || 30),
                    })
                  }
                  className="w-full text-xs p-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-teal-500/20 font-bold tabular-nums"
                />
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  Minimal Belanja Online (Rp)
                </label>
                <FormattedNumberInput
                  min={0}
                  value={omniSettings.min_order_amount}
                  onChange={(val) => setOmniSettings({ ...omniSettings, min_order_amount: val })}
                  className="w-full text-xs p-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-teal-500/20 font-bold tabular-nums"
                />
              </div>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
              <label className="flex items-center justify-between p-3 bg-slate-50 rounded-xl border border-slate-200 cursor-pointer">
                <span className="font-bold text-slate-700">Aktifkan Ambil di Toko (BOPIS)</span>
                <input
                  type="checkbox"
                  checked={omniSettings.pickup_in_store_enabled}
                  onChange={(e) =>
                    setOmniSettings({ ...omniSettings, pickup_in_store_enabled: e.target.checked })
                  }
                />
              </label>

              <label className="flex items-center justify-between p-3 bg-slate-50 rounded-xl border border-slate-200 cursor-pointer">
                <span className="font-bold text-slate-700">Aktifkan Pengiriman Kurir</span>
                <input
                  type="checkbox"
                  checked={omniSettings.delivery_enabled}
                  onChange={(e) =>
                    setOmniSettings({ ...omniSettings, delivery_enabled: e.target.checked })
                  }
                />
              </label>

              <label className="flex items-center justify-between p-3 bg-slate-50 rounded-xl border border-slate-200 cursor-pointer">
                <span className="font-bold text-slate-700">Auto-Sync Stok ke Saluran Aktif</span>
                <input
                  type="checkbox"
                  checked={omniSettings.auto_sync_stock}
                  onChange={(e) =>
                    setOmniSettings({ ...omniSettings, auto_sync_stock: e.target.checked })
                  }
                />
              </label>

              <label className="flex items-center justify-between p-3 bg-slate-50 rounded-xl border border-slate-200 cursor-pointer">
                <span className="font-bold text-slate-700">Notifikasi Kasir Saat Order Baru</span>
                <input
                  type="checkbox"
                  checked={omniSettings.notify_cashier_on_order}
                  onChange={(e) =>
                    setOmniSettings({ ...omniSettings, notify_cashier_on_order: e.target.checked })
                  }
                />
              </label>
            </div>

            {canOnlineStore && (
              <OnlineStorePaymentSettingsPanel
                settings={omniSettings}
                onChange={setOmniSettings}
                canEdit={canManagePaymentSettings}
                onNotify={showNotification}
                onError={showError}
              />
            )}

            <div className="pt-4 border-t border-slate-100 flex justify-end">
              <button
                type="submit"
                disabled={isSavingSettings}
                className="px-5 py-2.5 rounded-xl text-xs font-bold text-white bg-[#0D9488] hover:bg-[#0F766E] disabled:opacity-50 transition-colors shadow-xs flex items-center space-x-1.5 cursor-pointer"
              >
                <CheckCircle2 className="w-4 h-4" />
                <span>{isSavingSettings ? 'Menyimpan...' : 'Simpan Pengaturan Omnichannel'}</span>
              </button>
            </div>
          </form>
        )}
        </div>
      </div>

      {/* MODAL: VERIFIKASI BUKTI PEMBAYARAN MANUAL */}
      {proofVerificationOrder && (
        <PaymentProofVerificationModal
          order={proofVerificationOrder}
          paymentMethods={paymentMethods}
          canVerify={canVerifyPaymentProofs}
          onClose={() => setProofVerificationOrder(null)}
          onActionCompleted={(msg) => {
            showNotification(msg);
            loadData();
          }}
          onError={showError}
        />
      )}

      {/* ========================================================================= */}
      {/* MODAL: KONFIRMASI PESANAN ONLINE (DEDUCT STOCK & ISSUE SALE) */}
      {/* ========================================================================= */}
      {selectedOrderForConfirm && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl shadow-2xl max-w-lg w-full flex flex-col overflow-hidden border border-slate-100 animate-scale-in">
            <div className="bg-gradient-to-r from-teal-800 to-[#0D9488] p-5 text-white flex items-center justify-between shrink-0">
              <div className="flex items-center space-x-3">
                <div className="p-2 bg-white/10 rounded-xl">
                  <PackageCheck className="w-5 h-5 text-teal-200" />
                </div>
                <div>
                  <h3 className="text-base font-black tracking-tight">Konfirmasi Pesanan Online</h3>
                  <p className="text-xs text-teal-100 mt-0.5">{selectedOrderForConfirm.order_number}</p>
                </div>
              </div>
              <button
                onClick={() => setSelectedOrderForConfirm(null)}
                className="p-1.5 rounded-full hover:bg-white/20 transition-colors text-white"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <div className="p-6 space-y-4">
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  Pilih Gudang Pemenuhan Stok <span className="text-rose-500">*</span>
                </label>
                <select
                  value={confirmWarehouseId}
                  onChange={(e) => setConfirmWarehouseId(Number(e.target.value))}
                  className="w-full text-xs p-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-teal-500/20 font-medium"
                >
                  {warehouses.map((wh) => (
                    <option key={wh.id} value={wh.id}>
                      {wh.name || wh.warehouse_name} ({wh.warehouse_code})
                    </option>
                  ))}
                </select>
                <span className="text-[11px] text-slate-500 mt-1 block">
                  Stok barang akan otomatis dipotong dari saldo gudang ini.
                </span>
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  Metode Pembayaran Diterima <span className="text-rose-500">*</span>
                </label>
                <select
                  value={confirmPaymentMethodId}
                  onChange={(e) => setConfirmPaymentMethodId(Number(e.target.value))}
                  className="w-full text-xs p-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-teal-500/20 font-medium"
                >
                  {paymentMethods.map((pm) => (
                    <option key={pm.id} value={pm.id}>
                      {pm.name}
                    </option>
                  ))}
                </select>
                <span className="text-[11px] text-slate-500 mt-1 block">
                  Dicatat ke alokasi pembayaran faktur penjualan cabang aktif.
                </span>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">
                    Biaya Admin / Komisi MP (Rp)
                  </label>
                  <FormattedNumberInput
                    min={0}
                    value={confirmFeeAmount}
                    onChange={(val) => setConfirmFeeAmount(val)}
                    className="w-full text-xs p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold tabular-nums"
                  />
                </div>
                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">
                    Mode Pajak Transaksi
                  </label>
                  <select
                    value={confirmTaxMode}
                    onChange={(e) => setConfirmTaxMode(e.target.value as any)}
                    className="w-full text-xs p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-medium"
                  >
                    <option value="store_tax">Dihitung &amp; Disetor Toko</option>
                    <option value="withheld_by_marketplace">Sudah Dipotong Marketplace</option>
                    <option value="non_taxable">Barang Tidak Kena Pajak (Bebas Pajak)</option>
                  </select>
                </div>
              </div>

              {confirmTaxMode === 'withheld_by_marketplace' && (
                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">
                    Nominal Pajak Dipotong Marketplace (Rp)
                  </label>
                  <FormattedNumberInput
                    min={0}
                    value={confirmTaxWithheld}
                    onChange={(val) => setConfirmTaxWithheld(val)}
                    className="w-full text-xs p-2.5 bg-amber-50 border border-amber-200 rounded-xl font-bold tabular-nums"
                  />
                </div>
              )}

              {/* Rincian Pesanan */}
              <div className="bg-slate-50 p-4 rounded-2xl border border-slate-200 space-y-2 text-xs">
                <div className="flex justify-between">
                  <span className="text-slate-500">Nama Pembeli:</span>
                  <span className="font-bold text-slate-800">{selectedOrderForConfirm.customer_name}</span>
                </div>
                <div className="flex justify-between">
                  <span className="text-slate-500">Alamat Pengiriman:</span>
                  <span className="font-semibold text-slate-700 text-right max-w-[240px]">
                    {selectedOrderForConfirm.shipping_address || 'Ambil di Toko (BOPIS)'}
                  </span>
                </div>
                <div className="flex justify-between pt-2 border-t border-slate-200">
                  <span className="font-bold text-slate-800">Total Tagihan Bruto:</span>
                  <span className="font-black text-slate-900 tabular-nums">
                    {formatRupiah(selectedOrderForConfirm.grand_total)}
                  </span>
                </div>
                {(confirmFeeAmount > 0 || (confirmTaxMode === 'withheld_by_marketplace' && confirmTaxWithheld > 0)) && (
                  <div className="flex justify-between text-teal-900">
                    <span className="font-bold">Dana Bersih Diterima (Net Payout):</span>
                    <span className="font-black tabular-nums">
                      {formatRupiah(
                        Math.max(
                          0,
                          Number(selectedOrderForConfirm.grand_total || 0) -
                            confirmFeeAmount -
                            (confirmTaxMode === 'withheld_by_marketplace' ? confirmTaxWithheld : 0)
                        )
                      )}
                    </span>
                  </div>
                )}
              </div>
            </div>

            <div className="bg-slate-50 p-4 px-6 border-t border-slate-200 flex items-center justify-end space-x-3 shrink-0">
              <button
                onClick={() => setSelectedOrderForConfirm(null)}
                className="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-200 transition-colors"
              >
                Batal
              </button>
              <button
                onClick={handleConfirmOrder}
                disabled={isConfirming}
                className="px-5 py-2.5 rounded-xl text-xs font-bold text-white bg-[#0D9488] hover:bg-[#0F766E] disabled:opacity-50 transition-colors shadow-xs flex items-center space-x-1.5 cursor-pointer"
              >
                <CheckCircle2 className="w-4 h-4" />
                <span>{isConfirming ? 'Memproses...' : 'Konfirmasi & Potong Stok'}</span>
              </button>
            </div>
          </div>
        </div>
      )}

      <MarketplacePriceSimulatorModal
        isOpen={isSimulatorOpen}
        onClose={() => setIsSimulatorOpen(false)}
        channels={channels}
      />

      {/* ========================================================================= */}
      {/* MODAL: PEMETAAN SKU MARKETPLACE -> PRODUK GUDANG */}
      {/* ========================================================================= */}
      {skuMapChannel && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl shadow-2xl max-w-lg w-full max-h-[88vh] flex flex-col overflow-hidden border border-slate-100 animate-scale-in">
            <div className="bg-gradient-to-r from-teal-800 to-[#0D9488] p-5 text-white flex items-center justify-between shrink-0">
              <div>
                <h3 className="text-base font-black tracking-tight">Pemetaan SKU Marketplace</h3>
                <p className="text-xs text-teal-100 mt-0.5">{skuMapChannel.name} → Produk Gudang SalamPOS</p>
              </div>
              <button
                type="button"
                onClick={() => setSkuMapChannel(null)}
                className="p-1.5 rounded-full hover:bg-white/20 text-white cursor-pointer"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <div className="flex-1 overflow-y-auto p-6 space-y-4 text-xs">
              <div className="p-3 bg-teal-50 border border-teal-200 rounded-xl text-[11px] text-teal-900 leading-relaxed">
                Jika <strong>Seller SKU</strong> di marketplace sudah sama persis dengan kode SKU di SalamPOS, sistem otomatis mengenali produknya. Gunakan form ini bila kode SKU di marketplace berbeda.
              </div>

              <form onSubmit={handleSaveSkuMapping} className="space-y-3 bg-slate-50 p-4 rounded-2xl border border-slate-200">
                <div>
                  <label className="block font-bold text-slate-700 mb-1">Kode SKU di Marketplace *</label>
                  <input
                    type="text"
                    required
                    value={newExternalSku}
                    onChange={(e) => setNewExternalSku(e.target.value.toUpperCase())}
                    placeholder="Contoh: SHP-BERAS-5KG"
                    className="w-full p-2.5 bg-white border border-slate-200 rounded-xl font-mono font-bold"
                  />
                </div>
                <div>
                  <label className="block font-bold text-slate-700 mb-1">Produk di Gudang SalamPOS *</label>
                  <select
                    value={newMapVariantId}
                    onChange={(e) => setNewMapVariantId(Number(e.target.value))}
                    className="w-full p-2.5 bg-white border border-slate-200 rounded-xl font-medium"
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
                  disabled={isSavingSkuMap || !newMapVariantId}
                  className="w-full py-2 rounded-xl bg-[#0D9488] hover:bg-[#0F766E] text-white font-bold cursor-pointer disabled:opacity-50"
                >
                  {isSavingSkuMap ? 'Menyimpan...' : '+ Simpan Pemetaan SKU'}
                </button>
              </form>

              <div className="space-y-2">
                <span className="font-bold text-slate-700 block">
                  Daftar Pemetaan Aktif ({skuMappings.length})
                </span>
                {skuMappings.length === 0 ? (
                  <p className="text-slate-400 italic">Belum ada pemetaan SKU khusus untuk saluran ini.</p>
                ) : (
                  <div className="divide-y divide-slate-100 border border-slate-200 rounded-2xl overflow-hidden">
                    {skuMappings.map((m) => (
                      <div key={m.external_sku} className="p-3 bg-white flex items-center justify-between gap-2">
                        <div className="min-w-0">
                          <div className="font-mono font-black text-teal-800">{m.external_sku}</div>
                          <div className="text-[11px] text-slate-600 truncate">
                            → {m.product_name} ({m.internal_sku})
                          </div>
                        </div>
                        <button
                          type="button"
                          onClick={() => handleDeleteSkuMapping(m.external_sku)}
                          className="p-1.5 text-slate-400 hover:text-rose-600 cursor-pointer"
                          title="Hapus Pemetaan"
                        >
                          <Trash2 className="w-3.5 h-3.5" />
                        </button>
                      </div>
                    ))}
                  </div>
                )}
              </div>
            </div>
          </div>
        </div>
      )}

      {/* ========================================================================= */}
      {/* MODAL: ATUR BIAYA TAMBAHAN & PAJAK SALURAN */}
      {/* ========================================================================= */}
      {ruleChannel && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
          <form
            onSubmit={handleSaveChannelRules}
            className="bg-white rounded-3xl shadow-2xl max-w-md w-full flex flex-col overflow-hidden border border-slate-100 animate-scale-in"
          >
            <div className="bg-gradient-to-r from-teal-800 to-[#0D9488] p-5 text-white flex items-center justify-between">
              <div>
                <h3 className="text-base font-black tracking-tight">Atur Biaya &amp; Pajak Saluran</h3>
                <p className="text-xs text-teal-100 mt-0.5">{ruleChannel.name}</p>
              </div>
              <button
                type="button"
                onClick={() => setRuleChannel(null)}
                className="p-1.5 rounded-full hover:bg-white/20 text-white cursor-pointer"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <div className="p-6 space-y-4 text-xs">
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block font-bold text-slate-700 mb-1">Biaya Admin (%)</label>
                  <input
                    type="number"
                    step="0.1"
                    min={0}
                    max={100}
                    value={ruleFeePercent}
                    onChange={(e) => setRuleFeePercent(Number(e.target.value) || 0)}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold tabular-nums"
                  />
                </div>
                <div>
                  <label className="block font-bold text-slate-700 mb-1">Biaya Tetap (Rp)</label>
                  <FormattedNumberInput
                    min={0}
                    value={ruleFixedFee}
                    onChange={(val) => setRuleFixedFee(val)}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold tabular-nums"
                  />
                </div>
              </div>

              <div>
                <label className="block font-bold text-slate-700 mb-1">Status Pajak Barang di Saluran Ini</label>
                <select
                  value={ruleTaxMode}
                  onChange={(e) => setRuleTaxMode(e.target.value as any)}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-medium"
                >
                  <option value="store_tax">Dihitung &amp; Disetor Toko (Ikut PPN Toko)</option>
                  <option value="withheld_by_marketplace">Sudah Dipotong / Dipungut Marketplace</option>
                  <option value="non_taxable">Barang Tidak Kena Pajak (Bebas Pajak)</option>
                </select>
                <p className="text-[11px] text-slate-500 mt-1 leading-relaxed">
                  Pilih <strong>Sudah Dipotong Marketplace</strong> jika marketplace langsung memotong pajak dari pencairan penjual agar tidak terhitung ganda.
                </p>
              </div>
            </div>

            <div className="bg-slate-50 p-4 px-6 border-t border-slate-200 flex items-center justify-end space-x-3">
              <button
                type="button"
                onClick={() => setRuleChannel(null)}
                className="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-200 cursor-pointer"
              >
                Batal
              </button>
              <button
                type="submit"
                disabled={isSavingRules}
                className="px-5 py-2.5 rounded-xl text-xs font-bold text-white bg-[#0D9488] hover:bg-[#0F766E] disabled:opacity-50 cursor-pointer"
              >
                {isSavingRules ? 'Menyimpan...' : 'Simpan Aturan'}
              </button>
            </div>
          </form>
        </div>
      )}

      {/* ========================================================================= */}
      {/* MODAL: KONFIRMASI HAPUS SALURAN / AKUN */}
      {/* ========================================================================= */}
      {deleteTarget && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl shadow-2xl max-w-sm w-full p-6 border border-slate-100 space-y-4 animate-scale-in">
            <div className="flex items-start space-x-3">
              <div className="p-2.5 rounded-2xl bg-rose-50 text-rose-600 shrink-0">
                <Trash2 className="w-5 h-5" />
              </div>
              <div>
                <h3 className="text-base font-black text-slate-900">
                  Hapus {deleteTarget.type === 'channel' ? 'Saluran Tambahan' : 'Akun Saluran'}?
                </h3>
                <p className="text-xs text-slate-500 mt-1 leading-relaxed">
                  Anda yakin ingin menghapus <strong>{deleteTarget.name}</strong>? Tindakan ini tidak dapat dibatalkan.
                </p>
              </div>
            </div>
            <div className="flex items-center justify-end space-x-2 pt-2">
              <button
                type="button"
                disabled={isDeleting}
                onClick={() => setDeleteTarget(null)}
                className="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100 cursor-pointer"
              >
                Batal
              </button>
              <button
                type="button"
                disabled={isDeleting}
                onClick={confirmDeleteTarget}
                className="px-4 py-2 rounded-xl text-xs font-bold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 cursor-pointer"
              >
                {isDeleting ? 'Menghapus...' : 'Ya, Hapus'}
              </button>
            </div>
          </div>
        </div>
      )}

      {/* ========================================================================= */}
      {/* MODAL: TAMBAH SALURAN TAMBAHAN (KUSTOM) */}
      {/* ========================================================================= */}
      {isNewChannelModalOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
          <form
            onSubmit={handleCreateChannel}
            className="bg-white rounded-3xl shadow-2xl max-w-md w-full flex flex-col overflow-hidden border border-slate-100 animate-scale-in"
          >
            <div className="bg-gradient-to-r from-teal-800 to-[#0D9488] p-5 text-white flex items-center justify-between">
              <div className="flex items-center space-x-3">
                <div className="p-2 bg-white/10 rounded-xl">
                  <Globe className="w-5 h-5 text-teal-200" />
                </div>
                <div>
                  <h3 className="text-base font-black tracking-tight">Tambah Saluran Penjualan</h3>
                  <p className="text-xs text-teal-100 mt-0.5">Tambahkan marketplace atau kanal sosial baru</p>
                </div>
              </div>
              <button
                type="button"
                onClick={() => setIsNewChannelModalOpen(false)}
                className="p-1.5 rounded-full hover:bg-white/20 transition-colors text-white cursor-pointer"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <div className="p-6 space-y-4 text-xs">
              <div>
                <label className="block font-bold text-slate-700 mb-1">Nama Saluran *</label>
                <input
                  type="text"
                  required
                  value={newChannelName}
                  onChange={(e) => setNewChannelName(e.target.value)}
                  placeholder="Contoh: Lazada Indonesia / Instagram DM"
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-medium"
                />
              </div>

              <div>
                <label className="block font-bold text-slate-700 mb-1">Tipe Saluran</label>
                <select
                  value={newChannelType}
                  onChange={(e) => setNewChannelType(e.target.value as any)}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-medium"
                >
                  <option value="marketplace">Marketplace</option>
                  <option value="social_commerce">Social Commerce</option>
                  <option value="webstore">Webstore / Website Lain</option>
                </select>
              </div>

              <div>
                <label className="block font-bold text-slate-700 mb-1">
                  Kode Saluran / Webhook (Opsional)
                </label>
                <input
                  type="text"
                  value={newChannelCode}
                  onChange={(e) => setNewChannelCode(e.target.value.toLowerCase().replace(/[^a-z0-9_-]/g, ''))}
                  placeholder="Otomatis dari nama jika dikosongkan"
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-mono"
                />
              </div>
            </div>

            <div className="bg-slate-50 p-4 px-6 border-t border-slate-200 flex items-center justify-end space-x-3">
              <button
                type="button"
                onClick={() => setIsNewChannelModalOpen(false)}
                className="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-200 transition-colors cursor-pointer"
              >
                Batal
              </button>
              <button
                type="submit"
                disabled={isSavingChannel}
                className="px-5 py-2.5 rounded-xl text-xs font-bold text-white bg-[#0D9488] hover:bg-[#0F766E] disabled:opacity-50 transition-colors shadow-xs cursor-pointer"
              >
                {isSavingChannel ? 'Menyimpan...' : 'Simpan Saluran'}
              </button>
            </div>
          </form>
        </div>
      )}

      {/* ========================================================================= */}
      {/* MODAL: TAMBAH / EDIT AKUN SALURAN MARKETPLACE */}
      {/* ========================================================================= */}
      {isAccountModalOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
          <form
            onSubmit={handleSaveAccount}
            className="bg-white rounded-3xl shadow-2xl max-w-md w-full flex flex-col overflow-hidden border border-slate-100 animate-scale-in"
          >
            <div className="bg-gradient-to-r from-teal-800 to-[#0D9488] p-5 text-white flex items-center justify-between">
              <div className="flex items-center space-x-3">
                <div className="p-2 bg-white/10 rounded-xl">
                  <Link2 className="w-5 h-5 text-teal-200" />
                </div>
                <div>
                  <h3 className="text-base font-black tracking-tight">
                    {editingAccountId ? 'Edit Akun Saluran' : 'Tambah Akun Saluran'}
                  </h3>
                  <p className="text-xs text-teal-100 mt-0.5">Kredensial toko marketplace &amp; sinkronisasi</p>
                </div>
              </div>
              <button
                type="button"
                onClick={() => setIsAccountModalOpen(false)}
                className="p-1.5 rounded-full hover:bg-white/20 transition-colors text-white cursor-pointer"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <div className="p-6 space-y-4 text-xs">
              <div>
                <label className="block font-bold text-slate-700 mb-1">Saluran Penjualan</label>
                <select
                  value={accChannelId}
                  onChange={(e) => setAccChannelId(Number(e.target.value))}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-medium"
                >
                  {channels.map((ch) => (
                    <option key={ch.id} value={ch.id}>
                      {ch.name}
                    </option>
                  ))}
                </select>
              </div>

              <div>
                <label className="block font-bold text-slate-700 mb-1">Nama Akun / Toko *</label>
                <input
                  type="text"
                  required
                  value={accName}
                  onChange={(e) => setAccName(e.target.value)}
                  placeholder="Contoh: Toko Resmi Shopee Jakarta"
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-medium"
                />
              </div>

              <div>
                <label className="block font-bold text-slate-700 mb-1">External Shop ID</label>
                <input
                  type="text"
                  value={accShopId}
                  onChange={(e) => setAccShopId(e.target.value)}
                  placeholder="Contoh: SHP-109283"
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-mono"
                />
              </div>

              <div>
                <label className="block font-bold text-slate-700 mb-1">
                  API / OAuth Token {editingAccountId ? '(Kosongkan jika tidak diubah)' : ''}
                </label>
                <input
                  type="password"
                  value={accToken}
                  onChange={(e) => setAccToken(e.target.value)}
                  placeholder="Masukkan token API jika sudah tersedia..."
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-mono"
                />
              </div>

              <div className="grid grid-cols-2 gap-2 pt-1">
                <label className="flex items-center gap-2 p-2.5 bg-slate-50 rounded-xl border border-slate-200 cursor-pointer">
                  <input
                    type="checkbox"
                    checked={accSyncInventory}
                    onChange={(e) => setAccSyncInventory(e.target.checked)}
                  />
                  <span className="font-bold text-slate-700">Sync Stok</span>
                </label>
                <label className="flex items-center gap-2 p-2.5 bg-slate-50 rounded-xl border border-slate-200 cursor-pointer">
                  <input
                    type="checkbox"
                    checked={accSyncOrders}
                    onChange={(e) => setAccSyncOrders(e.target.checked)}
                  />
                  <span className="font-bold text-slate-700">Tarik Order</span>
                </label>
              </div>
            </div>

            <div className="bg-slate-50 p-4 px-6 border-t border-slate-200 flex items-center justify-end space-x-3">
              <button
                type="button"
                onClick={() => setIsAccountModalOpen(false)}
                className="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-200 transition-colors cursor-pointer"
              >
                Batal
              </button>
              <button
                type="submit"
                disabled={isSavingAccount}
                className="px-5 py-2.5 rounded-xl text-xs font-bold text-white bg-[#0D9488] hover:bg-[#0F766E] disabled:opacity-50 transition-colors shadow-xs cursor-pointer"
              >
                {isSavingAccount ? 'Menyimpan...' : 'Simpan Akun'}
              </button>
            </div>
          </form>
        </div>
      )}
      {/* Modal Popup Kirim Kurir & Cetak Resi */}
      {shippingModalOrder && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4">
          <div className="bg-white rounded-2xl shadow-2xl w-full max-w-md overflow-hidden border border-slate-200">
            <div className="bg-[#115E59] text-white px-5 py-4 flex items-center justify-between">
              <div className="flex items-center space-x-2">
                <Truck className="w-5 h-5 text-teal-200" />
                <div>
                  <h3 className="text-sm font-black">Kirim Kurir &amp; Cetak Resi</h3>
                  <p className="text-[11px] text-teal-100 font-mono">{shippingModalOrder.order_number}</p>
                </div>
              </div>
              <button
                type="button"
                onClick={() => setShippingModalOrder(null)}
                className="p-1 text-teal-100 hover:text-white cursor-pointer"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <div className="p-5 space-y-4 text-xs">
              <div className="p-3 rounded-xl bg-slate-50 border border-slate-200 space-y-1">
                <div className="font-bold text-slate-900">{shippingModalOrder.customer_name}</div>
                {shippingModalOrder.customer_phone && (
                  <div className="text-slate-600 tabular-nums">{shippingModalOrder.customer_phone}</div>
                )}
                <div className="text-slate-500">
                  {shippingModalOrder.shipping_address
                    ? `${shippingModalOrder.shipping_address}${shippingModalOrder.shipping_city ? `, ${shippingModalOrder.shipping_city}` : ''}`
                    : 'Ambil di Toko (BOPIS)'}
                </div>
              </div>

              <div>
                <label className="block font-bold text-slate-700 mb-1.5">Nama Kurir / Ekspedisi</label>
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
                  className="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white font-semibold focus:outline-none focus:ring-2 focus:ring-[#0D9488]/20 focus:border-[#0D9488]"
                >
                  {masterCourierNames.map((preset) => (
                    <option key={preset} value={preset}>
                      {preset}
                    </option>
                  ))}
                  <option value="__custom__">Lainnya (Tulis Sendiri)</option>
                </select>
                {shippingCourierSelect === '__custom__' && (
                  <input
                    type="text"
                    value={shippingCourier}
                    onChange={(e) => setShippingCourier(e.target.value)}
                    placeholder="Contoh: JNE Reguler / Travel Lokal"
                    className="mt-2 w-full px-3 py-2 border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#0D9488]/20 focus:border-[#0D9488]"
                  />
                )}
              </div>

              <div>
                <label className="block font-bold text-slate-700 mb-1">
                  Nomor Resi {shippingCourier.trim() === 'Kurir Toko' && !shippingOriginalResi ? '(Otomatis)' : '/ Plat Kurir (Opsional)'}
                </label>
                <input
                  type="text"
                  value={shippingResi}
                  onChange={(e) => setShippingResi(e.target.value)}
                  placeholder={
                    shippingCourier.trim() === 'Kurir Toko' && !shippingOriginalResi
                      ? 'Otomatis oleh sistem (KT-XXXXXXXX)'
                      : 'Contoh: JNE1234567890 atau B 1234 XYZ'
                  }
                  className="w-full px-3 py-2 border border-slate-300 rounded-xl font-mono focus:outline-none focus:ring-2 focus:ring-[#0D9488]/20 focus:border-[#0D9488]"
                />
                {shippingCourier.trim() === 'Kurir Toko' && !shippingResi.trim() && (
                  <p className="text-[11px] text-[#0F766E] font-semibold mt-1">
                    Kosongkan untuk membuat nomor resi otomatis unik (`KT-XXXXXXXX`).
                  </p>
                )}
              </div>

              <div>
                <label className="block font-bold text-slate-700 mb-1">Format Cetak Resi</label>
                <select
                  value={labelPrintLayout}
                  onChange={(e) => setLabelPrintLayout(e.target.value as any)}
                  className="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white font-semibold text-slate-700"
                >
                  <option value="thermal_100x150">Thermal 100×150 mm (Label Paket)</option>
                  <option value="a4_grid">Kertas A4 (Grid 4 Label/Halaman)</option>
                </select>
              </div>
            </div>

            <div className="bg-slate-50 px-5 py-3.5 border-t border-slate-200 flex flex-wrap items-center justify-end gap-2">
              <button
                type="button"
                onClick={() => setShippingModalOrder(null)}
                className="px-3.5 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-200 cursor-pointer"
              >
                Batal
              </button>
              <button
                type="button"
                disabled={isUpdatingShipping}
                onClick={() => handleSubmitShipping(false)}
                className="px-3.5 py-2 rounded-xl text-xs font-bold text-[#0F766E] bg-teal-50 border border-teal-200 hover:bg-teal-100 disabled:opacity-50 cursor-pointer"
              >
                {isUpdatingShipping ? 'Menyimpan...' : 'Simpan & Kirim'}
              </button>
              <button
                type="button"
                disabled={isUpdatingShipping}
                onClick={() => handleSubmitShipping(true)}
                className="px-4 py-2 rounded-xl text-xs font-bold text-white bg-[#0D9488] hover:bg-[#0F766E] disabled:opacity-50 inline-flex items-center gap-1.5 shadow-xs cursor-pointer"
              >
                <Printer className="w-3.5 h-3.5" />
                <span>Simpan, Kirim &amp; Cetak Resi</span>
              </button>
            </div>
          </div>
        </div>
      )}

    </div>
  );
};
