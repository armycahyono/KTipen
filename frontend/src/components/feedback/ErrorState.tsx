import React from 'react';
import { AlertTriangle, RefreshCw, ChevronLeft } from 'lucide-react';

interface ErrorStateProps {
  title?: string;
  message?: string;
  onRetry?: () => void;
  onBack?: () => void;
  className?: string;
}

export const ErrorState: React.FC<ErrorStateProps> = ({
  title = 'Gagal Memuat Data',
  message = 'Terjadi kendala saat menyinkronkan data dengan server. Silakan periksa koneksi jaringan Anda atau coba beberapa saat lagi.',
  onRetry,
  onBack,
  className = '',
}) => {
  return (
    <div className={`p-8 sm:p-12 text-center bg-white rounded-3xl border border-rose-200 shadow-xs flex flex-col items-center justify-center max-w-md mx-auto my-6 ${className}`}>
      <div className="w-16 h-16 rounded-3xl bg-rose-50 flex items-center justify-center text-rose-600 mb-4 ring-8 ring-rose-50/50">
        <AlertTriangle className="w-8 h-8 stroke-1.5" />
      </div>
      <h3 className="text-base font-black text-slate-900 tracking-tight">{title}</h3>
      <p className="text-xs text-slate-500 mt-1 max-w-xs leading-relaxed">{message}</p>
      <div className="mt-5 flex items-center space-x-2">
        {onBack && (
          <button
            onClick={onBack}
            className="px-4 py-2 border border-slate-200 hover:bg-slate-50 text-slate-700 rounded-xl text-xs font-bold flex items-center space-x-1.5 transition-colors"
          >
            <ChevronLeft className="w-4 h-4" />
            <span>Kembali</span>
          </button>
        )}
        {onRetry && (
          <button
            onClick={onRetry}
            className="px-4 py-2 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-bold flex items-center space-x-1.5 shadow-md shadow-teal-900/20 transition-all active:scale-95"
          >
            <RefreshCw className="w-4 h-4" />
            <span>Coba Lagi</span>
          </button>
        )}
      </div>
    </div>
  );
};
