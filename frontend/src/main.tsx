import React from 'react';
import ReactDOM from 'react-dom/client';
import App from './App';
import { RootErrorBoundary } from './components/common/RootErrorBoundary';
import './index.css';

// Apply saved theme & font scale
try {
  const savedTheme = localStorage.getItem('ktipen_theme') || localStorage.getItem('salampos_theme');
  if (savedTheme === 'dark') {
    document.documentElement.classList.add('dark');
  }

  const savedScale = localStorage.getItem('ktipen_font_scale') || localStorage.getItem('salampos_font_scale');
  if (savedScale === 'sm') {
    document.documentElement.style.fontSize = '14px';
  } else if (savedScale === 'lg') {
    document.documentElement.style.fontSize = '18px';
  }
} catch {
  // ignore
}

// Register Service Worker for Offline PWA Support + Update Detection
if ('serviceWorker' in navigator && window.location.protocol.startsWith('http')) {
  window.addEventListener('load', () => {
    navigator.serviceWorker
      .register('./sw.js')
      .then((reg) => {
        const notifyUpdate = () => {
          window.dispatchEvent(
            new CustomEvent('salampos:sw-update-available', { detail: { registration: reg } })
          );
        };

        if (reg.waiting && navigator.serviceWorker.controller) {
          notifyUpdate();
        }

        reg.addEventListener('updatefound', () => {
          const newWorker = reg.installing;
          if (!newWorker) return;
          newWorker.addEventListener('statechange', () => {
            if (newWorker.state === 'installed' && navigator.serviceWorker.controller) {
              notifyUpdate();
            }
          });
        });

        // Cek pembaruan saat PWA dibuka kembali dari background
        document.addEventListener('visibilitychange', () => {
          if (document.visibilityState === 'visible') {
            reg.update().catch(() => {});
          }
        });
      })
      .catch((err) => console.warn('KTipen ServiceWorker registration failed:', err));
  });
}

ReactDOM.createRoot(document.getElementById('root')!).render(
  <React.StrictMode>
    <RootErrorBoundary>
      <App />
    </RootErrorBoundary>
  </React.StrictMode>
);
