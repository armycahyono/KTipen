import { DefaultClassicTemplate } from './DefaultClassicTemplate';
import { ModernMinimalistTemplate } from './ModernMinimalistTemplate';
import { ModernCommerceTemplate } from './ModernCommerceTemplate';
import { GroceryMarketTemplate } from './GroceryMarketTemplate';
import {
  StoreTemplateCustomization,
  StoreTemplateDefinition,
} from './types';

export const FALLBACK_STORE_TEMPLATE_KEY = 'default';

/**
 * Developer-managed Storefront Template Registry.
 * Register new templates in this map without modifying engine or checkout logic.
 */
const REGISTRY: Record<string, StoreTemplateDefinition> = {
  default: {
    key: 'default',
    name: 'Default / Classic',
    description: 'Desain etalase klasik SalamPOS yang bersih, responsif, dan teruji untuk UMKM.',
    version: '1.0.0',
    supported_versions: ['1.0.0'],
    category: 'general',
    supported_features: [
      'catalog',
      'category_filter',
      'search',
      'cart',
      'pickup',
      'delivery',
      'whatsapp_confirm',
    ],
    default_configuration: {
      logo_url: null,
      banner_url: null,
      primary_color: '#0D9488',
      secondary_color: '#0F766E',
      font_preference: 'sans',
      product_card_style: 'rounded',
      header_style: 'sticky',
      footer_style: 'minimal',
      section_visibility: {
        store_info: true,
        categories: true,
        search: true,
        footer: true,
      },
    },
    customizable_fields: {
      logo_url: { type: 'image_url' },
      banner_url: { type: 'image_url' },
      primary_color: { type: 'hex_color' },
      secondary_color: { type: 'hex_color' },
      font_preference: { type: 'enum', allowed: ['sans', 'serif', 'mono'] },
      product_card_style: { type: 'enum', allowed: ['rounded', 'compact', 'bordered'] },
      header_style: { type: 'enum', allowed: ['sticky', 'static'] },
      footer_style: { type: 'enum', allowed: ['minimal', 'detailed'] },
      section_visibility: {
        type: 'boolean_map',
        allowed_keys: ['store_info', 'categories', 'search', 'footer'],
      },
    },
    component: DefaultClassicTemplate,
  },
  modern_minimalist: {
    key: 'modern_minimalist',
    name: 'Modern / Minimalist',
    description:
      'Tata letak etalase modern dengan fokus visual produk, ruang putih lega, dan navigasi ringkas.',
    version: '1.0.0',
    supported_versions: ['1.0.0'],
    category: 'modern',
    supported_features: [
      'catalog',
      'category_filter',
      'search',
      'cart',
      'pickup',
      'delivery',
      'whatsapp_confirm',
    ],
    default_configuration: {
      logo_url: null,
      banner_url: null,
      primary_color: '#0F172A',
      secondary_color: '#0D9488',
      font_preference: 'sans',
      product_card_style: 'bordered',
      header_style: 'sticky',
      footer_style: 'minimal',
      section_visibility: {
        hero_banner: true,
        store_info: true,
        categories: true,
        search: true,
        footer: true,
      } as any,
    },
    customizable_fields: {
      logo_url: { type: 'image_url' },
      banner_url: { type: 'image_url' },
      primary_color: { type: 'hex_color' },
      secondary_color: { type: 'hex_color' },
      font_preference: { type: 'enum', allowed: ['sans', 'serif', 'mono'] },
      product_card_style: { type: 'enum', allowed: ['bordered', 'rounded', 'compact'] },
      header_style: { type: 'enum', allowed: ['sticky', 'static'] },
      footer_style: { type: 'enum', allowed: ['minimal', 'detailed'] },
      section_visibility: {
        type: 'boolean_map',
        allowed_keys: ['hero_banner', 'store_info', 'categories', 'search', 'footer'],
      },
    },
    component: ModernMinimalistTemplate,
  },
  modern_commerce: {
    key: 'modern_commerce',
    name: 'Modern Commerce',
    description:
      'Etalase modern, visual, dan ekspresif dengan hero brand-first serta kartu produk dominan foto.',
    version: '1.0.0',
    supported_versions: ['1.0.0'],
    category: 'modern',
    supported_features: [
      'catalog',
      'category_filter',
      'search',
      'cart',
      'pickup',
      'delivery',
      'whatsapp_confirm',
    ],
    default_configuration: {
      logo_url: null,
      banner_url: null,
      primary_color: '#0D9488',
      secondary_color: '#115E59',
      font_preference: 'sans',
      product_card_style: 'rounded',
      header_style: 'sticky',
      footer_style: 'detailed',
      section_visibility: {
        hero_banner: true,
        store_info: true,
        categories: true,
        search: true,
        footer: true,
      } as any,
    },
    customizable_fields: {
      logo_url: { type: 'image_url' },
      banner_url: { type: 'image_url' },
      primary_color: { type: 'hex_color' },
      secondary_color: { type: 'hex_color' },
      font_preference: { type: 'enum', allowed: ['sans', 'serif', 'mono'] },
      product_card_style: { type: 'enum', allowed: ['rounded', 'compact', 'bordered'] },
      header_style: { type: 'enum', allowed: ['sticky', 'static'] },
      footer_style: { type: 'enum', allowed: ['minimal', 'detailed'] },
      section_visibility: {
        type: 'boolean_map',
        allowed_keys: ['hero_banner', 'store_info', 'categories', 'search', 'footer'],
      },
    },
    component: ModernCommerceTemplate,
  },
  grocery_market: {
    key: 'grocery_market',
    name: 'Grocery Market',
    description:
      'Tata letak belanja cepat dan padat untuk minimarket, toko sembako, dan kebutuhan harian dengan kontrol kuantitas langsung.',
    version: '1.0.0',
    supported_versions: ['1.0.0'],
    category: 'grocery',
    supported_features: [
      'catalog',
      'category_filter',
      'search',
      'cart',
      'pickup',
      'delivery',
      'whatsapp_confirm',
    ],
    default_configuration: {
      logo_url: null,
      banner_url: null,
      primary_color: '#0D9488',
      secondary_color: '#0F766E',
      font_preference: 'sans',
      product_card_style: 'compact',
      header_style: 'sticky',
      footer_style: 'minimal',
      section_visibility: {
        hero_banner: true,
        store_info: true,
        categories: true,
        search: true,
        footer: true,
      } as any,
    },
    customizable_fields: {
      logo_url: { type: 'image_url' },
      banner_url: { type: 'image_url' },
      primary_color: { type: 'hex_color' },
      secondary_color: { type: 'hex_color' },
      font_preference: { type: 'enum', allowed: ['sans', 'serif', 'mono'] },
      product_card_style: { type: 'enum', allowed: ['compact', 'rounded', 'bordered'] },
      header_style: { type: 'enum', allowed: ['sticky', 'static'] },
      footer_style: { type: 'enum', allowed: ['minimal', 'detailed'] },
      section_visibility: {
        type: 'boolean_map',
        allowed_keys: ['hero_banner', 'store_info', 'categories', 'search', 'footer'],
      },
    },
    component: GroceryMarketTemplate,
  },
};

export function registerStoreTemplate(definition: StoreTemplateDefinition): void {
  REGISTRY[definition.key] = definition;
}

export function getRegisteredStoreTemplates(): StoreTemplateDefinition[] {
  return Object.values(REGISTRY);
}

export function resolveStoreTemplate(
  key?: string | null,
  version?: string | null
): {
  template: StoreTemplateDefinition;
  isFallback: boolean;
  resolvedVersion: string;
} {
  const normalizedKey = (key || '').trim();
  const candidate = normalizedKey ? REGISTRY[normalizedKey] : undefined;

  if (!candidate) {
    const fallback = REGISTRY[FALLBACK_STORE_TEMPLATE_KEY];
    return {
      template: fallback,
      isFallback: normalizedKey !== '' && normalizedKey !== FALLBACK_STORE_TEMPLATE_KEY,
      resolvedVersion: fallback.version,
    };
  }

  const normalizedVer = (version || '').trim();
  if (normalizedVer && !candidate.supported_versions.includes(normalizedVer)) {
    return {
      template: candidate,
      isFallback: true,
      resolvedVersion: candidate.version,
    };
  }

  return {
    template: candidate,
    isFallback: false,
    resolvedVersion: normalizedVer || candidate.version,
  };
}

function sanitizeHexColor(val: unknown): string | null {
  if (typeof val !== 'string') return null;
  const trimmed = val.trim();
  return /^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/.test(trimmed) ? trimmed.toUpperCase() : null;
}

function sanitizeSafeUrl(val: unknown): string | null {
  if (typeof val !== 'string') return null;
  const trimmed = val.trim();
  if (!trimmed) return null;
  if (trimmed.startsWith('/') && !trimmed.startsWith('//')) {
    return trimmed;
  }
  if (/^https?:\/\//i.test(trimmed)) {
    return trimmed;
  }
  return null;
}

export function resolveTemplateCustomization(
  template: StoreTemplateDefinition,
  rawCustomization?: Record<string, any> | null,
  storeIdentity?: { primary_color?: string | null; logo_url?: string | null }
): StoreTemplateCustomization {
  const defaults = template.default_configuration;
  const input: Record<string, any> = {
    ...(storeIdentity?.primary_color ? { primary_color: storeIdentity.primary_color } : {}),
    ...(storeIdentity?.logo_url ? { logo_url: storeIdentity.logo_url } : {}),
    ...(rawCustomization || {}),
  };

  const result: StoreTemplateCustomization = {
    ...defaults,
    section_visibility: { ...defaults.section_visibility },
  };

  for (const [field, rule] of Object.entries(template.customizable_fields)) {
    if (!(field in input)) continue;
    const rawVal = input[field];

    if (rule.type === 'hex_color') {
      const safe = sanitizeHexColor(rawVal);
      if (safe) (result as any)[field] = safe;
    } else if (rule.type === 'image_url') {
      (result as any)[field] = sanitizeSafeUrl(rawVal);
    } else if (rule.type === 'enum' && rule.allowed) {
      if (typeof rawVal === 'string' && rule.allowed.includes(rawVal)) {
        (result as any)[field] = rawVal;
      }
    } else if (rule.type === 'boolean_map' && rule.allowed_keys && rawVal && typeof rawVal === 'object') {
      for (const k of rule.allowed_keys) {
        if (k in rawVal) {
          (result.section_visibility as any)[k] = Boolean(rawVal[k]);
        }
      }
    }
  }

  return result;
}
