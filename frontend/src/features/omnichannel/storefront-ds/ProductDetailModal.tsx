import React, { useEffect, useState } from 'react';
import { Minus, Plus, X } from 'lucide-react';
import type { PublicStoreProduct } from '../../../services/api/omnichannelService';
import { ProductImage, ProductPrice, ProductStockBadge } from './ProductComponents';
import { StorefrontButton } from './FormControls';
import { StatusBadge } from './Feedback';

export interface ProductDetailModalProps {
  product: PublicStoreProduct | null;
  cartQuantity?: number;
  onClose: () => void;
  onAddQtyToCart: (product: PublicStoreProduct, qty: number) => void;
  formatRupiah: (val: number) => string;
}

export const ProductDetailModal: React.FC<ProductDetailModalProps> = ({
  product,
  cartQuantity = 0,
  onClose,
  onAddQtyToCart,
  formatRupiah,
}) => {
  const [qty, setQty] = useState(1);

  useEffect(() => {
    setQty(1);
  }, [product?.product_variant_id]);

  useEffect(() => {
    if (!product) return;
    const onKeyDown = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onClose();
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [product, onClose]);

  if (!product) return null;

  const available = Number(product.stock_available || 0);
  const remainingAddable = Math.max(0, available - cartQuantity);
  const outOfStock = available <= 0;
  const invalidPrice = Number(product.price || 0) <= 0;

  return (
    <div
      className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4"
      onClick={onClose}
      role="dialog"
      aria-modal="true"
      aria-label={product.product_name}
    >
      <div
        className="bg-white w-full sm:max-w-lg rounded-t-3xl sm:rounded-3xl shadow-2xl overflow-hidden max-h-[90dvh] flex flex-col"
        onClick={(e) => e.stopPropagation()}
      >
        <div className="flex items-center justify-between px-5 py-3.5 border-b border-slate-100 shrink-0">
          <StatusBadge tone="brand">{product.category || 'Produk'}</StatusBadge>
          <button
            type="button"
            onClick={onClose}
            aria-label="Tutup detail produk"
            className="min-h-[36px] min-w-[36px] rounded-full flex items-center justify-center text-slate-400 hover:text-slate-700 hover:bg-slate-100 cursor-pointer"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        <div className="overflow-y-auto p-5 space-y-4">
          <ProductImage
            src={product.image_url}
            alt={product.product_name}
            outOfStock={outOfStock}
            className="max-h-72 mx-auto"
          />

          <div className="space-y-1.5">
            <h2 className="text-base sm:text-lg font-black text-slate-900 leading-snug">
              {product.product_name}
            </h2>
            <div className="flex flex-wrap items-center gap-2 text-xs text-slate-500">
              {product.variant_name && (
                <span className="px-2 py-0.5 rounded-md bg-slate-100 font-semibold text-slate-700">
                  Varian: {product.variant_name}
                </span>
              )}
              {product.sku && <span className="font-mono text-slate-400">SKU: {product.sku}</span>}
            </div>
          </div>

          <div className="p-3.5 rounded-2xl bg-slate-50 border border-slate-200 flex items-center justify-between gap-3">
            <div>
              <div className="text-[11px] font-semibold text-slate-500">Harga Satuan</div>
              <ProductPrice price={product.price} formatter={formatRupiah} className="text-lg" />
            </div>
            <ProductStockBadge
              stockAvailable={product.stock_available}
              unitSymbol={product.unit_symbol}
            />
          </div>

          {cartQuantity > 0 && (
            <div className="text-xs font-semibold text-slate-600 tabular-nums">
              Sudah ada <strong>{cartQuantity}</strong> di keranjang Anda.
            </div>
          )}
        </div>

        <div className="p-4 sm:px-5 border-t border-slate-200 bg-slate-50 flex items-center gap-3 shrink-0 pb-[calc(1rem+env(safe-area-inset-bottom))] sm:pb-4">
          <div className="flex items-center bg-white border border-slate-200 rounded-xl p-1 shrink-0">
            <button
              type="button"
              disabled={qty <= 1 || remainingAddable <= 0}
              onClick={() => setQty((q) => Math.max(1, q - 1))}
              aria-label="Kurangi jumlah"
              className="w-9 h-9 rounded-lg flex items-center justify-center text-slate-700 hover:bg-slate-100 disabled:opacity-40 cursor-pointer"
            >
              <Minus className="w-4 h-4" />
            </button>
            <span className="w-8 text-center text-xs font-black tabular-nums">
              {remainingAddable <= 0 ? 0 : qty}
            </span>
            <button
              type="button"
              disabled={qty >= remainingAddable}
              onClick={() => setQty((q) => Math.min(remainingAddable, q + 1))}
              aria-label="Tambah jumlah"
              className="w-9 h-9 rounded-lg flex items-center justify-center text-slate-700 hover:bg-slate-100 disabled:opacity-40 cursor-pointer"
            >
              <Plus className="w-4 h-4" />
            </button>
          </div>

          <StorefrontButton
            variant="primary"
            size="md"
            fullWidth
            disabled={outOfStock || invalidPrice || remainingAddable <= 0}
            onClick={() => {
              if (invalidPrice || remainingAddable <= 0) return;
              onAddQtyToCart(product, qty);
              onClose();
            }}
          >
            {outOfStock
              ? 'Stok Habis'
              : invalidPrice
                ? 'Harga Belum Tersedia'
                : remainingAddable <= 0
                  ? 'Stok Maksimal di Keranjang'
                  : `Tambah (${formatRupiah(product.price * qty)})`}
          </StorefrontButton>
        </div>
      </div>
    </div>
  );
};
