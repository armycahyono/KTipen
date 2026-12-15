import React, { useState, useEffect } from 'react';
import { WifiOff, CheckCircle2, RefreshCw, X } from 'lucide-react';

export const OfflineBanner: React.FC = () => {
  const [isOnline, setIsOnline] = useState(typeof navigator !== 'undefined' ? navigator.onLine : true);
  const [showRestoredNotice, setShowRestoredNotice] = useState(false);
  const [isDismissed, setIsDismissed] = useState(false);

  useEffect(() => {
    const handleOnline = () => {
      setIsOnline(true);
      setShowRestoredNotice(true);
      setTimeout(() => setShowRestoredNotice(false), 4000);
    };

    const handleOffline = () => {
      setIsOnline(false);
      setIsDismissed(false);
    };

    window.addEventListener('online', handleOnline);
    window.addEventListener('offline', handleOffline);

    return () => {
      window.removeEventListener('online', handleOnline);
      window.removeEventListener('offline', handleOffline);
    };
  }, []);

  // Notice when connection is restored
  if (showRestoredNotice) {
    return (
      <div className="bg-emerald-600 text-white px-4 py-2 text-xs font-bold flex items-center justify-between shadow-md animate-slide-down select-none z-50">
        <div className="flex items-center space-x-2 mx-auto">
          <CheckCircle2 className="w-4 h-4 text-emerald-200" />
          <span>Koneksi Internet Terhubung Kembali.</span>
        </div>
      </div>
    );
  }

  // Active Offline Banner (Dokumen Induk 24.4)
  if (!isOnline && !isDismissed) {
    return (
      <div className="bg-gradient-to-r from-amber-600 to-orange-600 text-white px-4 py-2 text-xs font-medium flex items-center justify-between shadow-md select-none z-50">
        <div className="flex items-center space-x-2.5 mx-auto">
          <div className="px-1.5 py-0.5 rounded-md bg-black/20 text-[10px] font-black uppercase tracking-wider flex items-center space-x-1">
            <WifiOff className="w-3 h-3" />
            <span>Jaringan Terputus</span>
          </div>
          <span className="font-bold">
            Koneksi internet terputus — sambungkan ke internet untuk memproses transaksi KTipen.
          </span>
        </div>
        <button
          onClick={() => setIsDismissed(true)}
          className="p-1 hover:bg-white/20 rounded-lg text-white/80 hover:text-white transition-colors"
          title="Tutup Pesan"
        >
          <X className="w-4 h-4" />
        </button>
      </div>
    );
  }

  return null;
};
