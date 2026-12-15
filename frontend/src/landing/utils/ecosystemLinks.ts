export interface LandingUrls {
  app: string;
  onboarding: string;
  console: string;
  landing: string;
}

export function getLandingUrls(): LandingUrls {
  const w = typeof window !== 'undefined' ? (window as any) : {};
  const injected = w.__SALAMPOS_LANDING_URLS__ || {};
  const app = injected.app || 'https://app.salampos.my.id';
  return {
    app,
    onboarding: injected.onboarding || `${app}/#/onboarding`,
    console: injected.console || 'https://console.salampos.my.id',
    landing: injected.landing || '/',
  };
}
