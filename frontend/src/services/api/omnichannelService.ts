import { apiClient } from './apiClient';

export interface SalesOrderItemData {
  id: number;
  product_variant_id: number;
  product_name: string;
  variant_name?: string;
  sku?: string;
  quantity: number;
  unit_price: number;
  discount_amount: number;
  subtotal: number;
  variant?: {
    id: number;
    sku: string;
    product?: {
      name: string;
    };
  };
}

export interface OmnichannelOrder {
  id: number;
  order_number: string;
  online_store_id?: number;
  online_store?: any;
  onlineStore?: any;
  sales_channel_account_id?: number;
  sales_channel_account?: { id?: number; account_name?: string; channel?: { id?: number; name?: string; code?: string } };
  channel_name?: string;
  customer_id?: number;
  customer_name: string;
  customer_phone?: string;
  customer_email?: string;
  shipping_address?: string;
  shipping_city?: string;
  shipping_postal_code?: string;
  delivery_method?: 'pickup' | 'delivery' | null;
  shipping_rate_id?: number | null;
  shipping_service_name?: string | null;
  subtotal: number;
  discount_amount: number;
  shipping_cost: number;
  tax_amount: number;
  grand_total: number;
  payment_method: string;
  payment_status: 'unpaid' | 'pending_verification' | 'paid' | 'failed' | 'refunded';
  status: 'pending' | 'confirmed' | 'processing' | 'shipped' | 'delivered' | 'cancelled';
  notes?: string;
  items: SalesOrderItemData[];
  payment_proofs?: SalesOrderPaymentProofInfo[];
  created_at: string;
}

export interface SalesChannelItem {
  id: number;
  code: string;
  name: string;
  channel_type: string;
  is_active: boolean;
  is_default?: boolean;
  fee_percent?: number;
  fixed_fee?: number;
  tax_mode?: 'store_tax' | 'withheld_by_marketplace' | 'non_taxable';
}

export interface SalesChannelAccountItem {
  id: number;
  sales_channel_id: number;
  account_name: string;
  external_shop_id?: string | null;
  sync_inventory: boolean;
  sync_orders: boolean;
  sync_catalog: boolean;
  is_active: boolean;
  webhook_url?: string;
  has_token?: boolean;
  channel?: SalesChannelItem;
}

export interface ChannelSyncLogItem {
  id: number;
  sales_channel_account_id: number;
  sync_type: string;
  status: string;
  records_synced: number;
  records_failed: number;
  error_details?: string | null;
  started_at: string;
  finished_at?: string | null;
  account?: SalesChannelAccountItem;
}

export interface StoreBankAccount {
  bank_name: string;
  account_number: string;
  account_holder: string;
}

export interface StorePaymentInstructions {
  bank_transfer_enabled: boolean;
  bank_accounts: StoreBankAccount[];
  bank_transfer_note?: string | null;
  qris_enabled: boolean;
  qris_image_url?: string | null;
  qris_merchant_name?: string | null;
  qris_note?: string | null;
}

export interface SalesOrderPaymentProofInfo {
  id: number;
  payment_method?: string | null;
  sender_name: string;
  sender_bank?: string | null;
  transfer_amount?: number | null;
  original_filename?: string | null;
  verification_status: 'pending' | 'verified' | 'rejected' | string;
  verified_by_user_id?: number | null;
  verified_by_user?: { id: number; name: string } | null;
  verified_at?: string | null;
  rejection_reason?: string | null;
  notes?: string | null;
  created_at: string;
}

export interface OmnichannelOperationalSettings {
  default_branch_id: number;
  default_warehouse_id: number;
  cashier_handler_mode: 'all_cashiers' | 'designated';
  designated_user_ids: number[];
  reservation_ttl_minutes: number;
  auto_sync_stock: boolean;
  notify_cashier_on_order: boolean;
  pickup_in_store_enabled: boolean;
  delivery_enabled: boolean;
  min_order_amount: number;
  bank_transfer_enabled?: boolean;
  bank_accounts?: StoreBankAccount[];
  bank_transfer_note?: string | null;
  qris_enabled?: boolean;
  qris_image_url?: string | null;
  qris_merchant_name?: string | null;
  qris_note?: string | null;
}

export interface OmnichannelEmployeeOption {
  id: number;
  name: string;
  email: string;
  role: string;
  branch_id?: number | null;
}

export interface OnlineStoreProfile {
  id: number;
  name: string;
  slug: string;
  domain?: string;
  tagline?: string;
  description?: string;
  primary_color: string;
  is_published: boolean;
}

export interface PublicStoreProduct {
  product_variant_id: number;
  product_id: number;
  product_name: string;
  image_url?: string | null;
  variant_name?: string | null;
  sku: string;
  price: number;
  stock_available: number;
  category: string;
  unit_symbol: string;
}

export interface PublicStorefrontTemplateMeta {
  key: string;
  version: string;
  requested_key?: string;
  requested_version?: string;
  is_fallback?: boolean;
  fallback_reason?: string | null;
  name?: string;
  category?: string;
  supported_features?: string[];
}

export interface PublicShippingOption {
  id: number;
  shipping_provider_id: number;
  provider_code: string;
  provider_name: string;
  service_type: string;
  origin_city?: string | null;
  destination_city?: string | null;
  rate_type: string;
  estimated_delivery_days?: string | null;
  shipping_cost: number;
  label: string;
}

export interface PublicStorefrontBundle {
  store: {
    id: number;
    name: string;
    slug: string;
    tagline?: string | null;
    description?: string | null;
    primary_color: string;
    logo_url?: string | null;
    phone?: string | null;
    address?: string | null;
  };
  template?: PublicStorefrontTemplateMeta;
  customization?: Record<string, any>;
  settings: {
    pickup_in_store_enabled: boolean;
    delivery_enabled: boolean;
    min_order_amount: number;
    reservation_ttl_minutes: number;
    warehouse_name?: string;
    warehouse_address?: string | null;
    payment_instructions?: StorePaymentInstructions;
    shipping_options?: PublicShippingOption[];
  };
  categories: string[];
  products: PublicStoreProduct[];
}

export interface CashierQueueResponse {
  is_handler: boolean;
  notify_cashier_on_order: boolean;
  default_warehouse_id: number;
  default_branch_id: number;
  pickup_warehouse?: {
    id: number;
    name: string;
    warehouse_code: string;
    address?: string | null;
  } | null;
  pending_count: number;
  orders: OmnichannelOrder[];
}

export interface OrderStatusCounts {
  all: number;
  pending: number;
  confirmed: number;
  processing: number;
  shipped: number;
  delivered: number;
  cancelled: number;
  [key: string]: number;
}

export const omnichannelService = {
  async getOrdersWithMeta(
    status?: string,
    search?: string,
    period: string = 'all',
    startDate?: string,
    endDate?: string
  ): Promise<{ orders: OmnichannelOrder[]; statusCounts: OrderStatusCounts }> {
    const params: any = {};
    if (status && status !== 'all') params.status = status;
    if (search) params.q = search;
    if (period && period !== 'all') params.period = period;
    if (period === 'custom') {
      if (startDate) params.start_date = startDate;
      if (endDate) params.end_date = endDate;
    }

    const res: any = await apiClient.get('/omnichannel/orders', { params });
    const payload = res?.data ?? {};
    const list = Array.isArray(payload) ? payload : Array.isArray(payload.data) ? payload.data : [];
    const counts: OrderStatusCounts = payload.status_counts ?? {
      all: list.length,
      pending: list.filter((o: any) => o.status === 'pending').length,
      confirmed: list.filter((o: any) => o.status === 'confirmed').length,
      processing: list.filter((o: any) => o.status === 'processing').length,
      shipped: list.filter((o: any) => o.status === 'shipped').length,
      delivered: list.filter((o: any) => o.status === 'delivered').length,
      cancelled: list.filter((o: any) => o.status === 'cancelled').length,
    };
    return { orders: list, statusCounts: counts };
  },

  async getOrders(status?: string, search?: string): Promise<OmnichannelOrder[]> {
    const { orders } = await this.getOrdersWithMeta(status, search);
    return orders;
  },

  async confirmOrder(
    orderId: number,
    warehouseId: number,
    branchId = 1,
    paymentMethodId?: number,
    cashierShiftId?: number,
    marketplaceFeeAmount?: number,
    taxWithheldAmount?: number,
    taxMode?: 'store_tax' | 'withheld_by_marketplace' | 'non_taxable'
  ): Promise<any> {
    const res: any = await apiClient.post(`/omnichannel/orders/${orderId}/confirm`, {
      warehouse_id: warehouseId,
      branch_id: branchId,
      ...(paymentMethodId ? { payment_method_id: paymentMethodId } : {}),
      ...(cashierShiftId ? { cashier_shift_id: cashierShiftId } : {}),
      ...(marketplaceFeeAmount !== undefined ? { marketplace_fee_amount: marketplaceFeeAmount } : {}),
      ...(taxWithheldAmount !== undefined ? { tax_withheld_amount: taxWithheldAmount } : {}),
      ...(taxMode ? { tax_mode: taxMode } : {}),
    });
    return res.data;
  },

  async updateOrderStatus(
    orderId: number,
    status: 'processing' | 'shipped' | 'delivered',
    courierName?: string,
    trackingNumber?: string
  ): Promise<any> {
    const res: any = await apiClient.post(`/omnichannel/orders/${orderId}/status`, {
      status,
      ...(courierName ? { courier_name: courierName } : {}),
      ...(trackingNumber ? { tracking_number: trackingNumber } : {}),
    });
    return res.data?.data || res.data;
  },

  async cancelOrder(orderId: number): Promise<any> {
    const res: any = await apiClient.post(`/omnichannel/orders/${orderId}/cancel`);
    return res.data;
  },

  async getChannels(): Promise<SalesChannelItem[]> {
    const res: any = await apiClient.get('/omnichannel/channels');
    const data = res.data?.data || res.data || [];
    return Array.isArray(data) ? data : data.data || [];
  },

  async toggleChannel(channelId: number): Promise<SalesChannelItem> {
    const res: any = await apiClient.post(`/omnichannel/channels/${channelId}/toggle`);
    return res.data?.data || res.data;
  },

  async createChannel(payload: {
    name: string;
    channel_type: 'marketplace' | 'social_commerce' | 'webstore';
    code?: string;
  }): Promise<SalesChannelItem> {
    const res: any = await apiClient.post('/omnichannel/channels', payload);
    return res.data?.data || res.data;
  },

  async deleteChannel(channelId: number): Promise<void> {
    await apiClient.delete(`/omnichannel/channels/${channelId}`);
  },

  async updateChannelRules(
    channelId: number,
    payload: {
      fee_percent: number;
      fixed_fee: number;
      tax_mode: 'store_tax' | 'withheld_by_marketplace' | 'non_taxable';
    }
  ): Promise<SalesChannelItem> {
    const res: any = await apiClient.post(`/omnichannel/channels/${channelId}/rules`, payload);
    return res.data?.data || res.data;
  },

  async getChannelSkuMappings(channelId: number): Promise<{
    mappings: Array<{
      external_sku: string;
      product_variant_id: number;
      product_name: string;
      internal_sku: string;
    }>;
    variants: Array<{
      product_variant_id: number;
      product_name: string;
      variant_name?: string | null;
      sku: string;
    }>;
  }> {
    const res: any = await apiClient.get(`/omnichannel/channels/${channelId}/sku-mappings`);
    return res.data?.data || res.data;
  },

  async saveChannelSkuMapping(
    channelId: number,
    payload: { external_sku: string; product_variant_id: number }
  ): Promise<any> {
    const res: any = await apiClient.post(`/omnichannel/channels/${channelId}/sku-mappings`, payload);
    return res.data?.data || res.data;
  },

  async deleteChannelSkuMapping(channelId: number, externalSku: string): Promise<void> {
    await apiClient.delete(`/omnichannel/channels/${channelId}/sku-mappings`, {
      params: { external_sku: externalSku },
    });
  },

  async getAccounts(): Promise<SalesChannelAccountItem[]> {
    const res: any = await apiClient.get('/omnichannel/accounts');
    const data = res.data?.data || res.data || [];
    return Array.isArray(data) ? data : [];
  },

  async saveAccount(payload: {
    id?: number;
    sales_channel_id: number;
    account_name: string;
    external_shop_id?: string;
    auth_token?: string;
    sync_inventory?: boolean;
    sync_orders?: boolean;
    sync_catalog?: boolean;
    is_active?: boolean;
  }): Promise<SalesChannelAccountItem> {
    const res: any = await apiClient.post('/omnichannel/accounts', payload);
    return res.data?.data || res.data;
  },

  async toggleAccount(accountId: number): Promise<SalesChannelAccountItem> {
    const res: any = await apiClient.post(`/omnichannel/accounts/${accountId}/toggle`);
    return res.data?.data || res.data;
  },

  async deleteAccount(accountId: number): Promise<void> {
    await apiClient.delete(`/omnichannel/accounts/${accountId}`);
  },

  async getSyncLogs(): Promise<ChannelSyncLogItem[]> {
    const res: any = await apiClient.get('/omnichannel/sync-logs');
    const data = res.data?.data || res.data || [];
    return Array.isArray(data) ? data : [];
  },

  async syncChannels(): Promise<any> {
    const res: any = await apiClient.post('/omnichannel/sync');
    return res.data?.data || res.data;
  },

  async getStore(): Promise<OnlineStoreProfile> {
    const res: any = await apiClient.get('/omnichannel/store');
    return res.data?.data || res.data;
  },

  async updateStore(payload: Partial<OnlineStoreProfile>): Promise<OnlineStoreProfile> {
    const res: any = await apiClient.post('/omnichannel/store', payload);
    return res.data?.data || res.data;
  },

  async getStoreTemplates(): Promise<any> {
    const res: any = await apiClient.get('/omnichannel/store/templates');
    return res.data?.data || res.data;
  },

  async selectStoreTemplate(templateKey: string): Promise<any> {
    const res: any = await apiClient.post('/omnichannel/store/templates/select', {
      template_key: templateKey,
    });
    return res.data?.data || res.data;
  },

  async updateStoreTemplateCustomization(customization: Record<string, any>): Promise<any> {
    const res: any = await apiClient.put('/omnichannel/store/templates/customization', {
      customization,
    });
    return res.data?.data || res.data;
  },

  async previewStoreTemplate(payload: {
    template_key?: string;
    customization?: Record<string, any>;
  }): Promise<PublicStorefrontBundle> {
    const res: any = await apiClient.post('/omnichannel/store/templates/preview', payload);
    return res.data?.data || res.data;
  },

  async getWebstoreCatalog(): Promise<{
    visibility_mode: 'all_except_excluded' | 'selected_only';
    excluded_variant_ids: number[];
    included_variant_ids: number[];
    products: Array<{
      product_variant_id: number;
      product_name: string;
      variant_name?: string | null;
      sku: string;
      category: string;
      price: number;
    }>;
  }> {
    const res: any = await apiClient.get('/omnichannel/webstore-catalog');
    return res.data?.data || res.data;
  },

  async saveWebstoreCatalog(payload: {
    visibility_mode: 'all_except_excluded' | 'selected_only';
    excluded_variant_ids: number[];
    included_variant_ids: number[];
  }): Promise<any> {
    const res: any = await apiClient.post('/omnichannel/webstore-catalog', payload);
    return res.data?.data || res.data;
  },

  async getSettings(): Promise<{
    settings: OmnichannelOperationalSettings;
    employees: OmnichannelEmployeeOption[];
  }> {
    const res: any = await apiClient.get('/omnichannel/settings');
    return res.data?.data || res.data;
  },

  async updateSettings(
    payload: OmnichannelOperationalSettings
  ): Promise<{ settings: OmnichannelOperationalSettings }> {
    const res: any = await apiClient.post('/omnichannel/settings', payload);
    return res.data?.data || res.data;
  },

  async getPublicStore(slug: string): Promise<PublicStorefrontBundle> {
    const res: any = await apiClient.get(`/omnichannel/public/store/${encodeURIComponent(slug)}`);
    return res.data?.data || res.data;
  },

  async checkoutPublicStore(
    slug: string,
    payload: {
      idempotency_key?: string;
      customer_name: string;
      customer_phone: string;
      delivery_method: 'pickup' | 'delivery';
      shipping_address?: string;
      shipping_city?: string;
      shipping_rate_id?: number | null;
      payment_method: 'transfer' | 'qris' | 'cod_pickup' | 'whatsapp';
      notes?: string;
      items: Array<{ product_variant_id: number; quantity: number }>;
    }
  ): Promise<any> {
    const res: any = await apiClient.post(
      `/omnichannel/public/store/${encodeURIComponent(slug)}/checkout`,
      payload
    );
    return res.data?.data || res.data;
  },

  async trackPublicOrder(slug: string, orderNumber: string, phone: string): Promise<any> {
    const res: any = await apiClient.get(
      `/omnichannel/public/store/${encodeURIComponent(slug)}/orders/${encodeURIComponent(orderNumber)}`,
      { params: { phone } }
    );
    return res.data?.data || res.data;
  },

  async trackPublicByWaybill(slug: string, trackingNumber: string): Promise<any> {
    const res: any = await apiClient.get(
      `/omnichannel/public/store/${encodeURIComponent(slug)}/track/${encodeURIComponent(trackingNumber)}`
    );
    return res.data?.data || res.data;
  },

  async uploadPublicPaymentProof(
    slug: string,
    orderNumber: string,
    payload: {
      customer_phone: string;
      sender_name: string;
      sender_bank?: string;
      transfer_amount?: number;
      notes?: string;
      proof: File;
    }
  ): Promise<{
    order_number: string;
    proof_uploaded: boolean;
    payment_status: string;
    sender_name: string;
    proof: SalesOrderPaymentProofInfo;
  }> {
    const formData = new FormData();
    formData.append('customer_phone', payload.customer_phone);
    formData.append('sender_name', payload.sender_name);
    if (payload.sender_bank) formData.append('sender_bank', payload.sender_bank);
    if (payload.transfer_amount !== undefined) formData.append('transfer_amount', String(payload.transfer_amount));
    if (payload.notes) formData.append('notes', payload.notes);
    formData.append('proof', payload.proof);

    const res: any = await apiClient.post(
      `/omnichannel/public/store/${encodeURIComponent(slug)}/orders/${encodeURIComponent(orderNumber)}/payment-proof`,
      formData,
      { headers: { 'Content-Type': 'multipart/form-data' } }
    );
    return res.data?.data || res.data;
  },

  async uploadQrisImage(file: File): Promise<{ qris_image_url: string; settings: OmnichannelOperationalSettings }> {
    const formData = new FormData();
    formData.append('qris_image', file);
    const res: any = await apiClient.post('/omnichannel/settings/qris-image', formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    return res.data?.data || res.data;
  },

  async getOrderPaymentProofs(orderId: number): Promise<{ order: OmnichannelOrder; proofs: SalesOrderPaymentProofInfo[] }> {
    const res: any = await apiClient.get(`/omnichannel/orders/${orderId}/payment-proofs`);
    return res.data?.data || res.data;
  },

  async approveOrderPaymentProof(
    orderId: number,
    proofId: number,
    payload?: { branch_id?: number; warehouse_id?: number; payment_method_id?: number; cashier_shift_id?: number }
  ): Promise<any> {
    const res: any = await apiClient.post(`/omnichannel/orders/${orderId}/payment-proofs/${proofId}/approve`, payload || {});
    return res.data?.data || res.data;
  },

  async rejectOrderPaymentProof(orderId: number, proofId: number, rejectionReason: string): Promise<any> {
    const res: any = await apiClient.post(`/omnichannel/orders/${orderId}/payment-proofs/${proofId}/reject`, {
      rejection_reason: rejectionReason,
    });
    return res.data?.data || res.data;
  },

  async fetchOrderPaymentProofBlob(orderId: number, proofId: number): Promise<Blob> {
    const res = await apiClient.get(`/omnichannel/orders/${orderId}/payment-proofs/${proofId}/file`, {
      responseType: 'blob',
    });
    return res.data;
  },

  async getCashierQueue(branchId?: number): Promise<CashierQueueResponse> {
    const res: any = await apiClient.get('/omnichannel/cashier-queue', {
      params: branchId ? { branch_id: branchId } : {},
    });
    return res.data?.data || res.data;
  },

  async simulateMarketplaceOrder(salesChannelId?: number): Promise<any> {
    const res: any = await apiClient.post('/omnichannel/simulate-marketplace-order', {
      ...(salesChannelId ? { sales_channel_id: salesChannelId } : {}),
    });
    return res.data?.data || res.data;
  },

  // --- Shipping CRUD (Kurir & Tarif Pengiriman) ---
  async getShippingProviders(params?: { is_active?: boolean; only_active?: boolean; q?: string }): Promise<any[]> {
    const res: any = await apiClient.get('/omnichannel/shipping/providers', { params });
    return res.data?.data || res.data || [];
  },

  async createShippingProvider(payload: {
    code: string;
    name: string;
    service_type?: 'standard' | 'express' | 'same_day' | 'instant';
    tracking_url_template?: string | null;
    is_active?: boolean;
  }): Promise<any> {
    const res: any = await apiClient.post('/omnichannel/shipping/providers', payload);
    return res.data?.data || res.data;
  },

  async updateShippingProvider(
    id: number,
    payload: Partial<{
      code: string;
      name: string;
      service_type: 'standard' | 'express' | 'same_day' | 'instant';
      tracking_url_template: string | null;
      is_active: boolean;
    }>
  ): Promise<any> {
    const res: any = await apiClient.put(`/omnichannel/shipping/providers/${id}`, payload);
    return res.data?.data || res.data;
  },

  async deleteShippingProvider(id: number): Promise<any> {
    const res: any = await apiClient.delete(`/omnichannel/shipping/providers/${id}`);
    return res.data?.data || res.data;
  },

  async getShippingRates(params?: { shipping_provider_id?: number; only_active?: boolean }): Promise<any[]> {
    const res: any = await apiClient.get('/omnichannel/shipping/rates', { params });
    return res.data?.data || res.data || [];
  },

  async createShippingRate(payload: {
    shipping_provider_id: number;
    origin_city?: string | null;
    destination_city?: string | null;
    rate_type: 'flat' | 'per_kg' | 'per_km';
    base_rate: number;
    per_kg_rate?: number;
    estimated_delivery_days?: string | null;
    is_active?: boolean;
  }): Promise<any> {
    const res: any = await apiClient.post('/omnichannel/shipping/rates', payload);
    return res.data?.data || res.data;
  },

  async updateShippingRate(
    id: number,
    payload: Partial<{
      shipping_provider_id: number;
      origin_city: string | null;
      destination_city: string | null;
      rate_type: 'flat' | 'per_kg' | 'per_km';
      base_rate: number;
      per_kg_rate: number;
      estimated_delivery_days: string | null;
      is_active: boolean;
    }>
  ): Promise<any> {
    const res: any = await apiClient.put(`/omnichannel/shipping/rates/${id}`, payload);
    return res.data?.data || res.data;
  },

  async deleteShippingRate(id: number): Promise<any> {
    const res: any = await apiClient.delete(`/omnichannel/shipping/rates/${id}`);
    return res.data?.data || res.data;
  },
};
