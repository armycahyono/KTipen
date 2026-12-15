import React, { useEffect, useState } from 'react';
import { RefreshCw, Sparkles, X } from 'lucide-react';

/**
 * Notifikasi global ketika Service Worker mendeteksi versi aplikasi SalamPOS yang lebih baru.
 * Tidak memaksa reload saat transaksi berjalan; kasir dapat menekan "Muat Ulang" kapan siap.
 */
export const SwUpdateBanner: React.FC = () => {
  const [waitingReg, setWaitingReg] = useState<ServiceWorkerRegistration | null>(null);
  const [isVisible, setIsVisible] = useState(false);

  useEffect(() => {
    const handleUpdateAvailable = (e: Event) => {
      const reg = (e as CustomEvent)?.detail?.registration || null;
      setWaitingReg(reg);
      setIsVisible(true);
    };

    let refreshing = false;
    const handleControllerChange = () => {
      if (refreshing) return;
      refreshing = true;
      window.location.reload();
    };

    window.addEventListener('salampos:sw-update-available', handleUpdateAvailable);
    if ('serviceWorker' in navigator) {
      navigator.serviceWorker.addEventListener('controllerchange', handleControllerChange);
    }

    return () => {
      window.removeEventListener('salampos:sw-update-available', handleUpdateAvailable);
      if ('serviceWorker' in navigator) {
        navigator.serviceWorker.removeEventListener('controllerchange', handleControllerChange);
      }
    };
  }, []);

  if (!isVisible) return null;

  const handleReload = () => {
    if (waitingReg?.waiting) {
      waitingReg.waiting.postMessage({ type: 'SKIP_WAITING' });
    } else {
      window.location.reload();
    }
  };

  return (
    <div
      role="status"
      className="fixed top-14 left-3 right-3 sm:left-auto sm:right-4 sm:top-auto sm:bottom-4 sm:max-w-sm z-50 bg-[#115E59] text-white rounded-2xl shadow-xl border border-teal-400/40 px-3.5 py-2.5 flex items-center justify-between gap-2.5 animate-fade-in"
    >
      <div className="flex items-center gap-2.5 min-w-0">
        <div className="w-8 h-8 rounded-xl bg-white/15 flex items-center justify-center shrink-0">
          <Sparkles className="w-4 h-4 text-teal-200" />
        </div>
        <div className="min-w-0">
          <p className="text-xs font-extrabold leading-tight">Versi baru telah tersedia</p>
          <p className="text-[11px] text-teal-100 truncate">Muat ulang untuk memperbarui</p>
        </div>
      </div>

      <div className="flex items-center gap-1.5 shrink-0">
        <button
          type="button"
          onClick={handleReload}
          className="px-3 py-1.5 rounded-xl bg-white text-[#115E59] text-xs font-extrabold flex items-center gap-1 shadow-2xs active:scale-95 transition-transform cursor-pointer"
        >
          <RefreshCw className="w-3.5 h-3.5" />
          <span>Muat Ulang</span>
        </button>
        <button
          type="button"
          onClick={() => setIsVisible(false)}
          aria-label="Tutup notifikasi pembaruan"
          className="p-1.5 rounded-lg text-teal-100 hover:bg-white/10 cursor-pointer"
        >
          <X className="w-4 h-4" />
        </button>
      </div>
    </div>
  );
};
