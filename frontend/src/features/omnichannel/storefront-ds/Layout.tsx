import React, { useState } from 'react';
import { ShoppingBag, ShoppingCart } from 'lucide-react';

interface StorefrontContainerProps {
  children: React.ReactNode;
  className?: string;
}

export const StorefrontContainer: React.FC<StorefrontContainerProps> = ({
  children,
  className = '',
}) => {
  return (
    <div className={`mx-auto w-full max-w-6xl px-4 sm:px-6 ${className}`}>
      {children}
    </div>
  );
};

interface StorefrontSectionProps {
  children: React.ReactNode;
  className?: string;
}

export const StorefrontSection: React.FC<StorefrontSectionProps> = ({
  children,
  className = '',
}) => {
  return <section className={`w-full ${className}`}>{children}</section>;
};

export interface StorefrontHeaderProps {
  storeName: string;
  tagline?: string | null;
  logoUrl?: string | null;
  sticky?: boolean;
  variant?: 'classic' | 'minimal';
  cartCount: number;
  onOpenCart: () => void;
  cartLabel?: string;
  searchSlot?: React.ReactNode;
  accountSlot?: React.ReactNode;
}

export const StorefrontHeader: React.FC<StorefrontHeaderProps> = ({
  storeName,
  tagline,
  logoUrl,
  sticky = true,
  variant = 'classic',
  cartCount,
  onOpenCart,
  cartLabel = 'Keranjang',
  searchSlot,
  accountSlot,
}) => {
  const [logoFailed, setLogoFailed] = useState(false);
  const resolvedLogo = !logoFailed ? logoUrl : null;
  const isMinimal = variant === 'minimal';

  return (
    <header
      className={`${sticky ? 'sticky top-0' : 'relative'} z-30 border-b border-slate-200 ${
        isMinimal ? 'bg-white/95 backdrop-blur-xs' : 'bg-white shadow-2xs'
      }`}
    >
      <StorefrontContainer className={`${isMinimal ? 'py-3.5 sm:px-8' : 'py-3.5'} flex items-center justify-between gap-3 sm:gap-4`}>
        <div className="flex items-center gap-3 min-w-0">
          {resolvedLogo ? (
            <img
              src={resolvedLogo}
              alt={storeName}
              onError={() => setLogoFailed(true)}
              className={`${
                isMinimal ? 'h-9 w-9 rounded-full border border-slate-200' : 'h-11 w-11 rounded-2xl shadow-xs'
              } object-cover shrink-0`}
            />
          ) : (
            <div
              className={`flex items-center justify-center font-black shrink-0 ${
                isMinimal ? 'h-9 w-9 rounded-full text-sm' : 'h-11 w-11 rounded-2xl text-lg shadow-xs'
              }`}
              style={{
                backgroundColor: 'var(--sf-primary)',
                color: 'var(--sf-on-primary)',
              }}
            >
              {storeName.charAt(0).toUpperCase()}
            </div>
          )}

          <div className="min-w-0">
            <h1 className="text-base sm:text-lg font-black text-slate-900 tracking-tight truncate">
              {storeName}
            </h1>
            {tagline && (
              <p className="text-[11px] sm:text-xs text-slate-500 truncate">{tagline}</p>
            )}
          </div>
        </div>

        {searchSlot && (
          <div className="hidden md:block flex-1 max-w-md mx-2">{searchSlot}</div>
        )}

        <div className="flex items-center gap-2 shrink-0">
          {accountSlot}
          <button
            type="button"
            onClick={onOpenCart}
          aria-label={`${cartLabel} (${cartCount} item)`}
          className={
            isMinimal
              ? 'min-h-[40px] inline-flex items-center gap-2 rounded-full border px-4 py-2 text-xs font-bold transition-transform active:scale-95 cursor-pointer shrink-0'
              : 'min-h-[44px] px-3.5 sm:px-4 py-2 rounded-xl text-xs font-bold flex items-center gap-2 shadow-sm transition-transform active:scale-95 cursor-pointer shrink-0'
          }
          style={
            isMinimal
              ? {
                  borderColor: 'var(--sf-primary)',
                  color: 'var(--sf-primary)',
                }
              : {
                  backgroundColor: 'var(--sf-primary)',
                  color: 'var(--sf-on-primary)',
                }
          }
        >
          {isMinimal ? (
            <ShoppingBag className="w-4 h-4 shrink-0" />
          ) : (
            <ShoppingCart className="w-4 h-4 shrink-0" />
          )}
          <span>{isMinimal ? `${cartLabel} (${cartCount})` : cartLabel}</span>
          {!isMinimal && (
            <span className="px-2 py-0.5 rounded-full bg-white/20 text-current font-black tabular-nums">
              {cartCount}
            </span>
          )}
        </button>
        </div>
      </StorefrontContainer>
    </header>
  );
};

export interface StorefrontFooterProps {
  storeName: string;
  tagline?: string | null;
  address?: string | null;
  phone?: string | null;
  footerStyle?: 'minimal' | 'detailed';
}

export const StorefrontFooter: React.FC<StorefrontFooterProps> = ({
  storeName,
  tagline,
  address,
  phone,
  footerStyle = 'minimal',
}) => {
  return (
    <footer className="border-t border-slate-200 bg-white mt-auto">
      <StorefrontContainer className="py-5 text-xs text-slate-500 space-y-1.5">
        {footerStyle === 'detailed' && (address || phone || tagline) && (
          <div className="pb-2 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-1 text-[11px] text-slate-600">
            <span className="font-bold text-slate-800">{storeName}</span>
            <div className="flex flex-wrap items-center gap-3">
              {address && <span>{address}</span>}
              {phone && <span className="tabular-nums">Telp/WA: {phone}</span>}
            </div>
          </div>
        )}
        <div className="flex flex-col sm:flex-row items-center justify-between gap-2 text-center sm:text-left">
          <span>
            &copy; {new Date().getFullYear()} {storeName}
          </span>
          <span className="text-[11px] text-slate-400">Didukung oleh SalamPOS</span>
        </div>
      </StorefrontContainer>
    </footer>
  );
};
