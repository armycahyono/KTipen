import type React from 'react';
import type { StoreTemplateCustomization } from '../templates/types';

export const STOREFRONT_DEFAULTS = {
  primaryColor: '#0D9488',
  primaryHover: '#0F766E',
  primaryDeep: '#115E59',
  primarySoft: '#CCFBF1',
  background: '#F8FAFC',
  surface: '#FFFFFF',
  border: '#E2E8F0',
  textPrimary: '#0F172A',
  textSecondary: '#475569',
} as const;

function parseHexColor(hex?: string | null): { r: number; g: number; b: number } | null {
  if (!hex || typeof hex !== 'string') return null;
  const clean = hex.trim().replace('#', '');
  if (!/^[0-9a-fA-F]{6}$/.test(clean)) return null;
  return {
    r: parseInt(clean.slice(0, 2), 16),
    g: parseInt(clean.slice(2, 4), 16),
    b: parseInt(clean.slice(4, 6), 16),
  };
}

/**
 * Compute readable foreground color (#FFFFFF or #0F172A) for any tenant primary hex color.
 */
export function getContrastTextColor(hex?: string | null): string {
  const rgb = parseHexColor(hex);
  if (!rgb) return '#FFFFFF';
  // Relative luminance per WCAG 2.x
  const luminance = (0.299 * rgb.r + 0.587 * rgb.g + 0.114 * rgb.b) / 255;
  return luminance > 0.68 ? '#0F172A' : '#FFFFFF';
}

export function getSoftTintColor(hex?: string | null, alpha = 0.12): string {
  const rgb = parseHexColor(hex);
  if (!rgb) return STOREFRONT_DEFAULTS.primarySoft;
  return `rgba(${rgb.r}, ${rgb.g}, ${rgb.b}, ${alpha})`;
}

export function getStorefrontFontClass(pref?: StoreTemplateCustomization['font_preference']): string {
  if (pref === 'serif') return 'font-serif';
  if (pref === 'mono') return 'font-mono';
  return 'font-sans';
}

export function getStorefrontThemeStyle(
  customization?: Partial<StoreTemplateCustomization>,
  store?: { primary_color?: string | null; secondary_color?: string | null }
): React.CSSProperties {
  const primary =
    customization?.primary_color || store?.primary_color || STOREFRONT_DEFAULTS.primaryColor;
  const secondary =
    customization?.secondary_color || store?.secondary_color || STOREFRONT_DEFAULTS.primaryHover;

  return {
    ['--sf-primary' as any]: primary,
    ['--sf-primary-hover' as any]: secondary,
    ['--sf-secondary' as any]: secondary,
    ['--sf-primary-soft' as any]: getSoftTintColor(primary, 0.12),
    ['--sf-on-primary' as any]: getContrastTextColor(primary),
  };
}
