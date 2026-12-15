import React from 'react';
import ReactDOM from 'react-dom/client';
import '../index.css';
import { ToastProvider } from '../components/ui';
import { PublicStorefrontPage } from '../features/omnichannel/PublicStorefrontPage';
import { PublicResellerRegisterPage } from '../features/crm/PublicResellerRegisterPage';
import { getEcosystemInfo } from '../utils/ecosystem';

const StorefrontApp: React.FC = () => {
  const eco = getEcosystemInfo();

  let slug = eco.store_slug || '';
  let subpage: 'store' | 'reseller_register' = eco.storefront_subpage || 'store';

  if (typeof window !== 'undefined') {
    const path = window.location.pathname;
    const hash = window.location.hash;

    const resellerPathMatch = path.match(/\/daftar-reseller\/([^/?#]+)/);
    const resellerHashMatch = hash.match(/daftar-reseller\/([^/?#]+)/);
    const storePathMatch = path.match(/\/toko\/([^/?#]+)/);
    const storeHashMatch = hash.match(/toko\/([^/?#]+)/);

    if (resellerPathMatch?.[1] || resellerHashMatch?.[1]) {
      slug = decodeURIComponent((resellerPathMatch?.[1] || resellerHashMatch?.[1]) as string);
      subpage = 'reseller_register';
    } else if (path.startsWith('/daftar-reseller') && slug) {
      subpage = 'reseller_register';
    } else if (storePathMatch?.[1] || storeHashMatch?.[1]) {
      slug = decodeURIComponent((storePathMatch?.[1] || storeHashMatch?.[1]) as string);
      subpage = 'store';
    }
  }

  return (
    <ToastProvider>
      {subpage === 'reseller_register' ? (
        <PublicResellerRegisterPage slug={slug} />
      ) : (
        <PublicStorefrontPage storeSlug={slug} />
      )}
    </ToastProvider>
  );
};

ReactDOM.createRoot(document.getElementById('root')!).render(
  <React.StrictMode>
    <StorefrontApp />
  </React.StrictMode>
);
