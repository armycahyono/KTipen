import React from 'react';
import { AlertTriangle, RefreshCw, XCircle } from 'lucide-react';

interface ErrorStateProps {
  title?: string;
  description?: string;
  error?: string;
  onRetry?: () => void;
  onDismiss?: () => void;
  className?: string;
  showRetry?: boolean;
  showDismiss?: boolean;
}

export const ErrorState: React.FC<ErrorStateProps> = ({
  title = 'Terjadi Kesalahan',
  description = 'Terjadi kesalahan saat memuat data. Silakan coba lagi.',
  error,
  onRetry,
  onDismiss,
  className = '',
  showRetry = true,
  showDismiss = true,
}) => {
  return (
    <div className={`bg-white rounded-3xl border border-slate-200 shadow-xs flex flex-col items-center justify-center max-w-md mx-auto my-6 p-6 ${className}`}>
      <div className="w-16 h-16 rounded-2xl bg-red-100 flex items-center justify-center text-red-500 mb-4 ring-8 ring-red-50">
        <AlertTriangle className="w-8 h-8 stroke-1.5" />
      </div>
      <h3 className="text-base font-black text-slate-900 tracking-tight text-center">{title}</h3>
      <p className="text-xs text-slate-500 mt-1 max-w-xs leading-relaxed text-center">{description}</p>

      {error && (
        <div className="mt-4 w-full">
          <details className="text-left">
            <summary className="text-xs font-bold text-red-600 cursor-pointer hover:text-red-700">
              Detail Error
            </summary>
            <pre className="mt-2 p-3 bg-red-50 rounded-xl text-xs text-red-700 overflow-x-auto">
              {error}
            </pre>
          </details>
        </div>
      )}

      <div className="mt-6 flex gap-2">
        {showRetry && onRetry && (
          <button
            onClick={onRetry}
            className="px-4 py-2 bg-brand-600 hover:bg-brand-700 text-white rounded-xl text-xs font-bold flex items-center space-x-1.5 shadow-md shadow-brand-900/20 transition-all active:scale-95"
          >
            <RefreshCw className="w-4 h-4" />
            <span>Coba Lagi</span>
          </button>
        )}

        {showDismiss && onDismiss && (
          <button
            onClick={onDismiss}
            className="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold flex items-center space-x-1.5 transition-all active:scale-95"
          >
            <XCircle className="w-4 h-4" />
            <span>Tutup</span>
          </button>
        )}
      </div>
    </div>
  );
};
