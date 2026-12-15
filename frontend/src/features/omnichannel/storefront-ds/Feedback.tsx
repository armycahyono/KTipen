import React from 'react';
import { AlertCircle, Loader2, PackageOpen } from 'lucide-react';
import { StorefrontButton } from './FormControls';

export interface StatusBadgeProps {
  tone?: 'brand' | 'success' | 'warning' | 'danger' | 'neutral';
  children: React.ReactNode;
  className?: string;
}

export const StatusBadge: React.FC<StatusBadgeProps> = ({
  tone = 'neutral',
  children,
  className = '',
}) => {
  const toneClass =
    tone === 'success'
      ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
      : tone === 'warning'
        ? 'bg-amber-50 text-amber-800 border-amber-200'
        : tone === 'danger'
          ? 'bg-rose-50 text-rose-700 border-rose-200'
          : tone === 'brand'
            ? 'border-transparent'
            : 'bg-slate-100 text-slate-700 border-slate-200';

  const brandStyle: React.CSSProperties | undefined =
    tone === 'brand'
      ? { backgroundColor: 'var(--sf-primary-soft)', color: 'var(--sf-primary)' }
      : undefined;

  return (
    <span
      className={`inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold border ${toneClass} ${className}`}
      style={brandStyle}
    >
      {children}
    </span>
  );
};

export interface EmptyStateProps {
  title?: string;
  description?: string;
  actionLabel?: string;
  onAction?: () => void;
  icon?: React.ReactNode;
}

export const EmptyState: React.FC<EmptyStateProps> = ({
  title = 'Produk tidak ditemukan',
  description = 'Coba ubah kata kunci pencarian atau pilih kategori lain.',
  actionLabel,
  onAction,
  icon,
}) => {
  return (
    <div className="bg-white rounded-3xl border border-slate-200 px-6 py-12 text-center space-y-3">
      <div className="w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mx-auto">
        {icon || <PackageOpen className="w-6 h-6" />}
      </div>
      <div className="space-y-1 max-w-sm mx-auto">
        <h3 className="text-sm font-bold text-slate-900">{title}</h3>
        <p className="text-xs text-slate-500 leading-relaxed">{description}</p>
      </div>
      {actionLabel && onAction && (
        <div className="pt-1">
          <StorefrontButton variant="secondary" size="sm" onClick={onAction}>
            {actionLabel}
          </StorefrontButton>
        </div>
      )}
    </div>
  );
};

export interface LoadingStateProps {
  message?: string;
}

export const LoadingState: React.FC<LoadingStateProps> = ({
  message = 'Memuat etalase toko...',
}) => {
  return (
    <div className="min-h-screen bg-slate-50 flex flex-col items-center justify-center p-6 text-slate-500 gap-3">
      <Loader2 className="w-8 h-8 animate-spin" style={{ color: 'var(--sf-primary, #0D9488)' }} />
      <p className="text-sm font-semibold text-slate-600">{message}</p>
    </div>
  );
};

export interface ErrorStateProps {
  title?: string;
  message: string;
  actionLabel?: string;
  onAction?: () => void;
}

export const ErrorState: React.FC<ErrorStateProps> = ({
  title = 'Etalase Tidak Tersedia',
  message,
  actionLabel,
  onAction,
}) => {
  return (
    <div className="min-h-screen bg-slate-50 flex items-center justify-center p-6">
      <div className="bg-white rounded-3xl border border-slate-200 p-8 max-w-md w-full text-center space-y-3 shadow-xs">
        <AlertCircle className="w-10 h-10 text-rose-500 mx-auto" />
        <h2 className="text-lg font-black text-slate-900">{title}</h2>
        <p className="text-xs sm:text-sm text-slate-500 leading-relaxed">{message}</p>
        {actionLabel && onAction && (
          <div className="pt-2">
            <StorefrontButton variant="primary" size="md" onClick={onAction}>
              {actionLabel}
            </StorefrontButton>
          </div>
        )}
      </div>
    </div>
  );
};
