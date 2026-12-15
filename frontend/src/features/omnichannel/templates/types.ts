import React from 'react';
import type {
  PublicStorefrontBundle,
  PublicStoreProduct,
} from '../../../services/api/omnichannelService';

export interface StorefrontCartItem {
  product: PublicStoreProduct;
  quantity: number;
}

export type StorefrontFontPreference = 'sans' | 'serif' | 'mono';
export type StorefrontCardStyle = 'rounded' | 'compact' | 'bordered';
export type StorefrontHeaderStyle = 'sticky' | 'static';
export type StorefrontFooterStyle = 'minimal' | 'detailed';

export interface StoreTemplateCustomization {
  logo_url: string | null;
  banner_url: string | null;
  primary_color: string;
  secondary_color: string;
  font_preference: StorefrontFontPreference;
  product_card_style: StorefrontCardStyle;
  header_style: StorefrontHeaderStyle;
  footer_style: StorefrontFooterStyle;
  section_visibility: {
    store_info: boolean;
    categories: boolean;
    search: boolean;
    footer: boolean;
  };
}

export interface StoreTemplateFieldRule {
  type: 'hex_color' | 'image_url' | 'enum' | 'boolean_map';
  allowed?: string[];
  allowed_keys?: string[];
}

export interface StoreTemplateMetadata {
  key: string;
  name: string;
  description: string;
  version: string;
  supported_versions: string[];
  category: string;
  supported_features: string[];
  default_configuration: StoreTemplateCustomization;
  customizable_fields: Record<string, StoreTemplateFieldRule>;
}

export interface StorefrontCheckoutFormState {
  customerName: string;
  setCustomerName: (v: string) => void;
  customerPhone: string;
  setCustomerPhone: (v: string) => void;
  deliveryMethod: 'pickup' | 'delivery';
  setDeliveryMethod: (v: 'pickup' | 'delivery') => void;
  shippingAddress: string;
  setShippingAddress: (v: string) => void;
  shippingCity: string;
  setShippingCity: (v: string) => void;
  shippingRateId?: number | null;
  setShippingRateId?: (id: number | null) => void;
  estimatedShippingCost?: number;
  paymentMethod: 'transfer' | 'qris' | 'cod_pickup' | 'whatsapp';
  setPaymentMethod: (v: 'transfer' | 'qris' | 'cod_pickup' | 'whatsapp') => void;
  notes: string;
  setNotes: (v: string) => void;
  isSubmitting: boolean;
  checkoutError: string | null;
  cartNotices?: string[];
  onDismissCartNotices?: () => void;
  onSubmit: (e: React.FormEvent) => void;
}

export interface StorefrontEngineProps {
  bundle: PublicStorefrontBundle;
  templateMeta: StoreTemplateMetadata;
  customization: StoreTemplateCustomization;
  selectedCategory: string;
  onSelectCategory: (cat: string) => void;
  categories: string[];
  searchQuery: string;
  onSearchChange: (q: string) => void;
  filteredProducts: PublicStoreProduct[];
  cart: StorefrontCartItem[];
  cartCount: number;
  cartSubtotal: number;
  isCartOpen: boolean;
  onOpenCart: () => void;
  onCloseCart: () => void;
  onAddToCart: (product: PublicStoreProduct) => void;
  onUpdateCartQty: (variantId: number, delta: number) => void;
  onRemoveFromCart: (variantId: number) => void;
  checkoutForm: StorefrontCheckoutFormState;
  orderSuccess: any | null;
  onOrderUpdated?: (updated: any) => void;
  onDismissOrderSuccess: () => void;
  whatsAppLink: string | null;
  formatRupiah: (val: number) => string;
}

export interface StoreTemplateDefinition extends StoreTemplateMetadata {
  component: React.ComponentType<StorefrontEngineProps>;
}
