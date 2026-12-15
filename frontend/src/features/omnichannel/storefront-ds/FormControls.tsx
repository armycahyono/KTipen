import React from 'react';
import { Search, X } from 'lucide-react';

export interface StorefrontButtonProps extends React.ButtonHTMLAttributes<HTMLButtonElement> {
  variant?: 'primary' | 'secondary' | 'ghost' | 'outline';
  size?: 'sm' | 'md' | 'lg';
  fullWidth?: boolean;
}

export const StorefrontButton: React.FC<StorefrontButtonProps> = ({
  variant = 'primary',
  size = 'md',
  fullWidth = false,
  className = '',
  style,
  children,
  type = 'button',
  ...rest
}) => {
  const sizeClass =
    size === 'lg'
      ? 'min-h-[48px] px-5 py-3 text-sm rounded-2xl'
      : size === 'sm'
        ? 'min-h-[36px] px-3 py-1.5 text-xs rounded-xl'
        : 'min-h-[44px] px-4 py-2.5 text-xs sm:text-sm rounded-xl';

  const variantClass =
    variant === 'primary'
      ? 'font-bold shadow-xs hover:opacity-95 active:scale-[0.98]'
      : variant === 'outline'
        ? 'font-bold border bg-white hover:bg-slate-50 active:scale-[0.98]'
        : variant === 'secondary'
          ? 'font-bold bg-slate-100 text-slate-800 hover:bg-slate-200 active:scale-[0.98]'
          : 'font-semibold text-slate-600 hover:bg-slate-100';

  const variantStyle: React.CSSProperties =
    variant === 'primary'
      ? {
          backgroundColor: 'var(--sf-primary)',
          color: 'var(--sf-on-primary)',
          ...style,
        }
      : variant === 'outline'
        ? {
            borderColor: 'var(--sf-primary)',
            color: 'var(--sf-primary)',
            ...style,
          }
        : style || {};

  return (
    <button
      type={type}
      className={`inline-flex items-center justify-center gap-2 transition-all disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer select-none ${sizeClass} ${variantClass} ${
        fullWidth ? 'w-full' : ''
      } ${className}`}
      style={variantStyle}
      {...rest}
    >
      {children}
    </button>
  );
};

export interface StorefrontInputProps extends React.InputHTMLAttributes<HTMLInputElement> {
  label?: string;
  error?: string | null;
}

export const StorefrontInput: React.FC<StorefrontInputProps> = ({
  label,
  error,
  className = '',
  ...rest
}) => {
  return (
    <div className="w-full">
      {label && (
        <label className="block text-xs font-bold text-slate-700 mb-1">{label}</label>
      )}
      <input
        className={`w-full min-h-[44px] px-3.5 py-2.5 bg-slate-50 border rounded-xl text-xs sm:text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:bg-white focus:ring-2 transition-all ${
          error
            ? 'border-rose-400 focus:border-rose-500 focus:ring-rose-500/20'
            : 'border-slate-200 focus:border-slate-400 focus:ring-slate-900/10'
        } ${className}`}
        {...rest}
      />
      {error && <p className="mt-1 text-[11px] font-semibold text-rose-600">{error}</p>}
    </div>
  );
};

export interface StorefrontSearchProps {
  value: string;
  onChange: (value: string) => void;
  placeholder?: string;
  className?: string;
}

export const StorefrontSearch: React.FC<StorefrontSearchProps> = ({
  value,
  onChange,
  placeholder = 'Cari produk...',
  className = '',
}) => {
  return (
    <div className={`relative w-full ${className}`}>
      <Search className="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" />
      <input
        type="text"
        value={value}
        onChange={(e) => onChange(e.target.value)}
        placeholder={placeholder}
        aria-label={placeholder}
        className="w-full min-h-[44px] pl-10 pr-10 py-2.5 text-xs sm:text-sm bg-slate-50 border border-slate-200 rounded-xl text-slate-900 placeholder:text-slate-400 focus:outline-none focus:bg-white focus:ring-2 focus:ring-slate-900/10 focus:border-slate-300 transition-all"
      />
      {value && (
        <button
          type="button"
          onClick={() => onChange('')}
          aria-label="Hapus pencarian"
          className="absolute right-2.5 top-1/2 -translate-y-1/2 p-1 rounded-full text-slate-400 hover:text-slate-700 hover:bg-slate-200/70 transition-colors cursor-pointer"
        >
          <X className="w-4 h-4" />
        </button>
      )}
    </div>
  );
};
