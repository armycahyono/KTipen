import React from 'react';
import { ShoppingBag, ChevronRight } from 'lucide-react';

export interface MobileStickyCartBarProps {
  cartCount: number;
  cartSubtotal: number;
  isCartOpen: boolean;
  onOpenCart: () => void;
  formatRupiah: (val: number) => string;
  buttonLabel?: string;
}

export const MobileStickyCartBar: React.FC<MobileStickyCartBarProps> = ({
  cartCount,
  cartSubtotal,
  isCartOpen,
  onOpenCart,
  formatRupiah,
  buttonLabel = 'Lihat Keranjang',
}) => {
  if (cartCount <= 0 || isCartOpen) return null;

  return (
    <div
      className="sm:hidden fixed bottom-0 inset-x-0 z-30 px-3 pt-2 pb-[calc(0.75rem+env(safe-area-inset-bottom))] bg-white/95 backdrop-blur-xs border-t border-slate-200 shadow-[0_-4px_16px_rgba(15,23,42,0.08)]"
      role="region"
      aria-label="Ringkasan keranjang"
    >
      <button
        type="button"
        onClick={onOpenCart}
        className="w-full min-h-[48px] px-4 py-2.5 rounded-2xl flex items-center justify-between gap-3 shadow-sm active:scale-[0.99] transition-transform cursor-pointer"
        style={{
          backgroundColor: 'var(--sf-primary)',
          color: 'var(--sf-on-primary)',
        }}
      >
        <div className="flex items-center gap-2.5 min-w-0">
          <div className="w-8 h-8 rounded-xl bg-white/20 flex items-center justify-center shrink-0">
            <ShoppingBag className="w-4 h-4" />
          </div>
          <div className="text-left min-w-0">
            <div className="text-[11px] font-bold opacity-90 tabular-nums leading-tight">
              {cartCount} item di keranjang
            </div>
            <div className="text-sm font-black tabular-nums leading-tight truncate">
              {formatRupiah(cartSubtotal)}
            </div>
          </div>
        </div>

        <span className="inline-flex items-center gap-1 text-xs font-extrabold shrink-0">
          <span>{buttonLabel}</span>
          <ChevronRight className="w-4 h-4" />
        </span>
      </button>
    </div>
  );
};
