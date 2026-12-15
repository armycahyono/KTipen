export type EcosystemType = 'landing' | 'console' | 'app' | 'storefront';

export interface EcosystemInfo {
  ecosystem: EcosystemType;
  base_domain: string;
  is_multi_host: boolean;
  store_slug?: string | null;
  storefront_subpage?: 'store' | 'reseller_register' | null;
  urls: {
    is_multi_host: boolean;
    base_domain: string;
    scheme: string;
    port_suffix: string;
    base_path: string;
    landing: string;
    console: string;
    app: string;
    storefront_template: string;
  };
}

export function getEcosystemInfo(): EcosystemInfo {
  if (typeof window !== 'undefined' && (window as any).__KTIPEN_ECOSYSTEM__) {
    return (window as any).__KTIPEN_ECOSYSTEM__ as EcosystemInfo;
  }

  const origin = typeof window !== 'undefined' ? window.location.origin : 'http://localhost';
  const host = typeof window !== 'undefined' ? window.location.hostname.toLowerCase() : 'localhost';
  const scheme = typeof window !== 'undefined' ? window.location.protocol.replace(':', '') : 'http';
  const port = typeof window !== 'undefined' && window.location.port ? `:${window.location.port}` : '';

  const baseDomain = host.endsWith('.ktipen.test') || host === 'ktipen.test'
    ? 'ktipen.test'
    : 'ktipen.test';
  const isMultiHost =
    host === 'ktipen.test' ||
    host.endsWith('.ktipen.test');

  return {
    ecosystem: 'app',
    base_domain: baseDomain,
    is_multi_host: isMultiHost,
    store_slug: null,
    storefront_subpage: null,
    urls: {
      is_multi_host: isMultiHost,
      base_domain: baseDomain,
      scheme,
      port_suffix: port,
      base_path: '',
      landing: isMultiHost ? `${scheme}://${baseDomain}${port}` : `${origin}/landing`,
      console: isMultiHost ? `${scheme}://console.${baseDomain}${port}` : `${origin}/platform`,
      app: isMultiHost ? `${scheme}://app.${baseDomain}${port}` : origin,
      storefront_template: isMultiHost
        ? `${scheme}://{slug}.${baseDomain}${port}`
        : `${origin}/#/toko/{slug}`,
    },
  };
}

export function getTokenStorageKey(): string {
  if (typeof window !== 'undefined' && (window as any).__KTIPEN_TOKEN_KEY__) {
    return String((window as any).__KTIPEN_TOKEN_KEY__);
  }
  return 'ktipen_token';
}

export function getUserStorageKey(): string {
  if (typeof window !== 'undefined' && (window as any).__KTIPEN_USER_KEY__) {
    return String((window as any).__KTIPEN_USER_KEY__);
  }
  return 'ktipen_user';
}

export function getConsoleUrl(): string {
  return getEcosystemInfo().urls.console;
}

export function getAppUrl(): string {
  return getEcosystemInfo().urls.app;
}

export function getBaseDomain(): string {
  return getEcosystemInfo().base_domain || 'ktipen.test';
}

export function getStorefrontUrl(slug?: string | null): string {
  const cleanSlug = (slug || 'toko').trim().toLowerCase() || 'toko';
  const info = getEcosystemInfo();
  if (info.is_multi_host) {
    return info.urls.storefront_template.replace('{slug}', encodeURIComponent(cleanSlug));
  }
  const origin = typeof window !== 'undefined' ? window.location.origin : '';
  return `${origin}/toko/${encodeURIComponent(cleanSlug)}`;
}

export function getStorefrontDisplayHost(slug?: string | null): string {
  const cleanSlug = (slug || 'toko').trim().toLowerCase() || 'toko';
  const info = getEcosystemInfo();
  if (info.is_multi_host) {
    return `${cleanSlug}.${getBaseDomain()}`;
  }
  return `/toko/${cleanSlug}`;
}

export function getResellerRegisterUrl(slug?: string | null): string {
  const cleanSlug = (slug || 'toko').trim().toLowerCase() || 'toko';
  const info = getEcosystemInfo();
  if (info.is_multi_host) {
    return `${getStorefrontUrl(cleanSlug)}/daftar-reseller`;
  }
  const origin = typeof window !== 'undefined' ? window.location.origin : '';
  return `${origin}/daftar-reseller/${encodeURIComponent(cleanSlug)}`;
}
