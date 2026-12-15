import React, { useEffect } from 'react';
import { Minus, Plus, ShoppingBag, ShoppingCart, Trash2, X } from 'lucide-react';
import type { PublicStorefrontBundle } from '../../../services/api/omnichannelService';
import type { StorefrontCartItem, StorefrontCheckoutFormState } from '../templates/types';
import { EmptyState } from './Feedback';
import { ProductImage } from './ProductComponents';
import { StorefrontCheckoutForm } from './StorefrontCheckoutForm';

export interface StorefrontCartDrawerProps {
  isOpen: boolean;
  onClose: () => void;
  bundle: PublicStorefrontBundle;
  cart: StorefrontCartItem[];
  cartCount: number;
  cartSubtotal: number;
  onUpdateCartQty: (variantId: number, delta: number) => void;
  onRemoveFromCart: (variantId: number) => void;
  checkoutForm: StorefrontCheckoutFormState;
  formatRupiah: (val: number) => string;
  variant?: 'classic' | 'minimal';
  title?: string;
}

export const StorefrontCartDrawer: React.FC<StorefrontCartDrawerProps> = ({
  isOpen,
  onClose,
  bundle,
  cart,
  cartCount,
  cartSubtotal,
  onUpdateCartQty,
  onRemoveFromCart,
  checkoutForm,
  formatRupiah,
  variant = 'classic',
  title = 'Keranjang & Checkout',
}) => {
  useEffect(() => {
    if (!isOpen) return;
    const handleEsc = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onClose();
    };
    window.addEventListener('keydown', handleEsc);
    return () => window.removeEventListener('keydown', handleEsc);
  }, [isOpen, onClose]);

  if (!isOpen) return null;

  const isMinimal = variant === 'minimal';

  return (
    <div
      className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-end sm:items-stretch sm:justify-end"
      onClick={onClose}
      role="dialog"
      aria-modal="true"
      aria-label={title}
    >
      <div
        className="bg-white w-full sm:max-w-md h-[92dvh] sm:h-full rounded-t-3xl sm:rounded-none flex flex-col shadow-2xl overflow-hidden"
        onClick={(e) => e.stopPropagation()}
      >
        {/* Drawer Header */}
        <div
          className={`px-5 py-4 flex items-center justify-between shrink-0 ${
            isMinimal ? 'border-b border-slate-200 bg-white text-slate-900' : ''
          }`}
          style={
            isMinimal
              ? undefined
              : {
                  backgroundColor: 'var(--sf-primary)',
                  color: 'var(--sf-on-primary)',
                }
          }
        >
          <div className="flex items-center gap-2.5">
            {isMinimal ? (
              <ShoppingBag className="w-5 h-5" style={{ color: 'var(--sf-primary)' }} />
            ) : (
              <ShoppingCart className="w-5 h-5" />
            )}
            <div>
              <h2 className="text-base font-black leading-tight">{title}</h2>
              <p
                className={`text-xs tabular-nums ${
                  isMinimal ? 'text-slate-500' : 'opacity-85'
                }`}
              >
                {cartCount} item dipilih
              </p>
            </div>
          </div>
          <button
            type="button"
            onClick={onClose}
            aria-label="Tutup keranjang"
            className={`min-h-[40px] min-w-[40px] flex items-center justify-center rounded-full transition-colors cursor-pointer ${
              isMinimal ? 'hover:bg-slate-100 text-slate-600' : 'hover:bg-white/20'
            }`}
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        {/* Drawer Body */}
        {cart.length === 0 ? (
          <div className="flex-1 flex flex-col items-center justify-center p-6 gap-4">
            {checkoutForm.cartNotices && checkoutForm.cartNotices.length > 0 && (
              <div className="w-full p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 space-y-1">
                {checkoutForm.cartNotices.map((notice, idx) => (
                  <div key={idx}>{notice}</div>
                ))}
              </div>
            )}
            <EmptyState
              icon={<ShoppingBag className="w-7 h-7" />}
              title="Keranjang Masih Kosong"
              description="Silakan pilih produk terlebih dahulu untuk melanjutkan pemesanan."
              actionLabel="Lihat Produk"
              onAction={onClose}
            />
          </div>
        ) : (
          <form onSubmit={checkoutForm.onSubmit} className="flex-1 flex flex-col overflow-hidden">
            <div className="flex-1 overflow-y-auto p-4 sm:p-5 space-y-5">
              {checkoutForm.cartNotices && checkoutForm.cartNotices.length > 0 && (
                <div className="p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 flex items-start justify-between gap-2">
                  <div className="space-y-1">
                    {checkoutForm.cartNotices.map((notice, idx) => (
                      <div key={idx}>{notice}</div>
                    ))}
                  </div>
                  {checkoutForm.onDismissCartNotices && (
                    <button
                      type="button"
                      onClick={checkoutForm.onDismissCartNotices}
                      aria-label="Tutup pemberitahuan keranjang"
                      className="text-amber-700 hover:text-amber-900 font-bold shrink-0 cursor-pointer"
                    >
                      <X className="w-3.5 h-3.5" />
                    </button>
                  )}
                </div>
              )}
              {/* Cart Items List */}
              <div className="space-y-2.5">
                {cart.map((item) => (
                  <div
                    key={item.product.product_variant_id}
                    className="p-3 bg-slate-50 rounded-2xl border border-slate-200 flex items-center gap-3"
                  >
                    <ProductImage
                      src={item.product.image_url}
                      alt={item.product.product_name}
                      sizeClass="w-12 h-12"
                      roundedClass="rounded-xl"
                    />
                    <div className="min-w-0 flex-1">
                      <div className="text-xs font-bold text-slate-900 truncate">
                        {item.product.product_name}
                      </div>
                      {item.product.variant_name && (
                        <div className="text-[10px] text-slate-500 truncate">
                          {item.product.variant_name}
                        </div>
                      )}
                      <div className="text-[11px] font-semibold text-slate-600 tabular-nums mt-0.5">
                        {formatRupiah(item.product.price)} &times; {item.quantity}
                      </div>
                    </div>
                    <div className="flex items-center gap-1 shrink-0">
                      <button
                        type="button"
                        onClick={() => onUpdateCartQty(item.product.product_variant_id, -1)}
                        aria-label={`Kurangi ${item.product.product_name}`}
                        className="w-8 h-8 rounded-lg bg-white border border-slate-200 flex items-center justify-center hover:bg-slate-100 cursor-pointer"
                      >
                        <Minus className="w-3.5 h-3.5" />
                      </button>
                      <span className="text-xs font-black w-6 text-center tabular-nums">
                        {item.quantity}
                      </span>
                      <button
                        type="button"
                        onClick={() => onUpdateCartQty(item.product.product_variant_id, 1)}
                        disabled={item.quantity >= item.product.stock_available}
                        aria-label={`Tambah ${item.product.product_name}`}
                        className="w-8 h-8 rounded-lg bg-white border border-slate-200 flex items-center justify-center hover:bg-slate-100 disabled:opacity-40 cursor-pointer"
                      >
                        <Plus className="w-3.5 h-3.5" />
                      </button>
                      <button
                        type="button"
                        onClick={() => onRemoveFromCart(item.product.product_variant_id)}
                        aria-label={`Hapus ${item.product.product_name}`}
                        className="w-8 h-8 rounded-lg flex items-center justify-center text-slate-400 hover:text-rose-600 hover:bg-rose-50 cursor-pointer"
                      >
                        <Trash2 className="w-3.5 h-3.5" />
                      </button>
                    </div>
                  </div>
                ))}
              </div>

              {/* Order Summary Strip */}
              <div className="p-3.5 rounded-2xl bg-slate-50 border border-slate-200 space-y-1.5">
                <div className="flex items-center justify-between text-xs text-slate-600">
                  <span>Subtotal Belanja</span>
                  <span className="font-bold tabular-nums">{formatRupiah(cartSubtotal)}</span>
                </div>
                <div className="flex items-center justify-between text-xs text-slate-600">
                  <span>Ongkos Kirim</span>
                  <span className="font-bold tabular-nums">
                    {checkoutForm.deliveryMethod === 'pickup'
                      ? 'Rp 0 (Ambil di Toko)'
                      : (bundle.settings.shipping_options && bundle.settings.shipping_options.length > 0)
                        ? formatRupiah(checkoutForm.estimatedShippingCost ?? 0)
                        : 'Konfirmasi Toko'}
                  </span>
                </div>
                <div className="pt-1.5 border-t border-slate-200 flex items-center justify-between">
                  <span className="text-xs font-bold text-slate-700">Total Pembayaran</span>
                  <span
                    className="text-base font-black tabular-nums"
                    style={{ color: 'var(--sf-primary)' }}
                  >
                    {formatRupiah(cartSubtotal + (checkoutForm.estimatedShippingCost ?? 0))}
                  </span>
                </div>
              </div>

              {/* Checkout Form */}
              <StorefrontCheckoutForm
                bundle={bundle}
                checkoutForm={checkoutForm}
                cartSubtotal={cartSubtotal}
                formatRupiah={formatRupiah}
                variant={variant}
              />
            </div>
          </form>
        )}
      </div>
    </div>
  );
};
