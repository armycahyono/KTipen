import React, { useState } from 'react';
import { Package, Plus, Minus, Check } from 'lucide-react';
import type { PublicStoreProduct } from '../../../services/api/omnichannelService';
import type { StorefrontCardStyle } from '../templates/types';

export interface ProductImageProps {
  src?: string | null;
  alt: string;
  outOfStock?: boolean;
  className?: string;
  sizeClass?: string;
  roundedClass?: string;
}

export const ProductImage: React.FC<ProductImageProps> = ({
  src,
  alt,
  outOfStock = false,
  className = '',
  sizeClass = 'w-full',
  roundedClass = 'rounded-xl',
}) => {
  const [failed, setFailed] = useState(false);
  const validSrc = !failed && src ? src : null;

  return (
    <div
      className={`relative ${sizeClass} aspect-square bg-slate-100 ${roundedClass} overflow-hidden flex items-center justify-center shrink-0 ${className}`}
    >
      {validSrc ? (
        <img
          src={validSrc}
          alt={alt}
          loading="lazy"
          onError={() => setFailed(true)}
          className={`w-full h-full object-cover transition-transform duration-300 group-hover:scale-105 ${
            outOfStock ? 'opacity-50 grayscale' : ''
          }`}
        />
      ) : (
        <div className="flex flex-col items-center justify-center text-slate-300 select-none">
          <Package className="w-9 h-9 sm:w-10 sm:h-10" />
        </div>
      )}
      {outOfStock && (
        <div className="absolute inset-x-0 bottom-0 bg-slate-900/75 text-white text-[10px] font-bold uppercase tracking-wider text-center py-1">
          Stok Habis
        </div>
      )}
    </div>
  );
};

export interface ProductPriceProps {
  price: number;
  formatter?: (val: number) => string;
  className?: string;
}

export const ProductPrice: React.FC<ProductPriceProps> = ({
  price,
  formatter,
  className = '',
}) => {
  const numericPrice = Number(price || 0);
  const formatted =
    numericPrice <= 0
      ? 'Harga Belum Tersedia'
      : formatter
        ? formatter(numericPrice)
        : `Rp ${numericPrice.toLocaleString('id-ID')}`;

  return (
    <div
      className={`${
        numericPrice <= 0 ? 'text-xs font-bold text-slate-400' : 'text-sm sm:text-base font-black tabular-nums tracking-tight'
      } ${className}`}
      style={numericPrice <= 0 ? undefined : { color: 'var(--sf-primary)' }}
    >
      {formatted}
    </div>
  );
};

export interface ProductStockBadgeProps {
  stockAvailable: number;
  unitSymbol?: string;
  className?: string;
}

export const ProductStockBadge: React.FC<ProductStockBadgeProps> = ({
  stockAvailable,
  unitSymbol,
  className = '',
}) => {
  const qty = Number(stockAvailable || 0);
  const unitSuffix = unitSymbol ? ` ${unitSymbol}` : '';
  if (qty <= 0) {
    return (
      <span
        className={`inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200 tabular-nums ${className}`}
      >
        Stok Habis
      </span>
    );
  }
  if (qty <= 5) {
    return (
      <span
        className={`inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-200 tabular-nums ${className}`}
      >
        Sisa {qty}{unitSuffix}
      </span>
    );
  }
  return (
    <span className={`text-[10px] font-semibold text-slate-500 tabular-nums ${className}`}>
      Stok: {qty}{unitSuffix}
    </span>
  );
};

export interface ProductCardProps {
  product: PublicStoreProduct;
  cartQuantity?: number;
  onAddToCart: (product: PublicStoreProduct) => void;
  onUpdateCartQty?: (variantId: number, delta: number) => void;
  onViewDetail?: (product: PublicStoreProduct) => void;
  formatRupiah?: (val: number) => string;
  cardStyle?: StorefrontCardStyle;
  compactActionLabel?: boolean;
  variant?: 'classic' | 'modern' | 'grocery';
}

export const ProductCard: React.FC<ProductCardProps> = ({
  product,
  cartQuantity = 0,
  onAddToCart,
  onUpdateCartQty,
  onViewDetail,
  formatRupiah,
  cardStyle = 'rounded',
  compactActionLabel = false,
  variant = 'classic',
}) => {
  const outOfStock = Number(product.stock_available || 0) <= 0;
  const invalidPrice = Number(product.price || 0) <= 0;
  const maxReached = !outOfStock && cartQuantity >= Number(product.stock_available || 0);
  const isInCart = cartQuantity > 0;
  const isModern = variant === 'modern';
  const isGrocery = variant === 'grocery';

  const containerStyleClass = isGrocery
    ? cardStyle === 'bordered'
      ? 'rounded-xl border border-slate-300 bg-white p-2.5'
      : 'rounded-xl border border-slate-200 bg-white p-2.5 shadow-2xs hover:border-slate-300 hover:shadow-xs'
    : isModern
      ? cardStyle === 'compact'
        ? 'rounded-2xl border border-slate-200 bg-white p-2.5 sm:p-3 shadow-xs hover:shadow-lg hover:-translate-y-0.5'
        : cardStyle === 'bordered'
          ? 'rounded-2xl border-2 border-slate-200 bg-white p-3 sm:p-3.5 hover:border-slate-300'
          : 'rounded-3xl border border-slate-200/80 bg-white p-3 sm:p-4 shadow-sm hover:shadow-xl hover:-translate-y-0.5'
      : cardStyle === 'compact'
        ? 'rounded-xl border border-slate-200 bg-white p-3'
        : cardStyle === 'bordered'
          ? 'rounded-lg border border-slate-300 bg-white p-3.5'
          : 'rounded-2xl border border-slate-200 bg-white p-3.5 shadow-xs hover:shadow-md';

  const imgRadiusClass = isGrocery
    ? 'rounded-lg'
    : isModern
      ? 'rounded-2xl'
      : cardStyle === 'bordered'
        ? 'rounded-md'
        : cardStyle === 'compact'
          ? 'rounded-lg'
          : 'rounded-xl';

  return (
    <article
      className={`group flex flex-col justify-between transition-all ${containerStyleClass}`}
    >
      <div>
        {onViewDetail ? (
          <button
            type="button"
            onClick={() => onViewDetail(product)}
            className="w-full text-left cursor-pointer focus-visible:outline-none"
            aria-label={`Lihat detail ${product.product_name}`}
          >
            <ProductImage
              src={product.image_url}
              alt={product.product_name}
              outOfStock={outOfStock}
              roundedClass={imgRadiusClass}
              className={isGrocery ? 'mb-2' : 'mb-3'}
            />
          </button>
        ) : (
          <ProductImage
            src={product.image_url}
            alt={product.product_name}
            outOfStock={outOfStock}
            roundedClass={imgRadiusClass}
            className={isGrocery ? 'mb-2' : 'mb-3'}
          />
        )}

        {/* Category + In-Cart badge row */}
        <div className="flex items-center justify-between gap-1.5 mb-1 min-h-[18px]">
          <span className="text-[10px] font-bold uppercase tracking-wider text-slate-400 truncate">
            {product.category || 'Produk'}
          </span>
          {isInCart && (
            <span
              className="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded-full text-[10px] font-bold tabular-nums shrink-0"
              style={{
                backgroundColor: 'var(--sf-primary-soft)',
                color: 'var(--sf-primary)',
              }}
            >
              <Check className="w-2.5 h-2.5" />
              <span>{isGrocery ? `${cartQuantity}` : `Di Keranjang (${cartQuantity})`}</span>
            </span>
          )}
        </div>

        {/* Product Name (2 lines fixed height) */}
        <h3 className="text-xs sm:text-sm font-bold text-slate-900 leading-snug line-clamp-2 min-h-[2.35rem]">
          {onViewDetail ? (
            <button
              type="button"
              onClick={() => onViewDetail(product)}
              className="text-left hover:underline cursor-pointer"
            >
              {product.product_name}
            </button>
          ) : (
            product.product_name
          )}
        </h3>

        {/* Optional Variant Name */}
        {product.variant_name && (
          <p className="text-[11px] text-slate-500 truncate mt-0.5">{product.variant_name}</p>
        )}
      </div>

      {/* Price, Stock & Touch-Friendly Action */}
      <div className={`${isGrocery ? 'mt-2 pt-2 space-y-2' : 'mt-3 pt-2.5 space-y-2.5'} border-t border-slate-100`}>
        <div className="flex items-center justify-between gap-1.5">
          <ProductPrice price={product.price} formatter={formatRupiah} />
          <ProductStockBadge
            stockAvailable={product.stock_available}
            unitSymbol={product.unit_symbol}
          />
        </div>

        {isInCart && onUpdateCartQty ? (
          <div className="flex items-center justify-between bg-slate-100 rounded-xl p-1 min-h-[44px]">
            <button
              type="button"
              onClick={() => onUpdateCartQty(product.product_variant_id, -1)}
              aria-label={`Kurangi ${product.product_name}`}
              className="w-9 h-9 rounded-lg bg-white text-slate-700 flex items-center justify-center shadow-2xs hover:bg-slate-50 active:scale-95 cursor-pointer"
            >
              <Minus className="w-4 h-4" />
            </button>
            <span className="text-xs font-black text-slate-900 tabular-nums px-2">
              {cartQuantity}
            </span>
            <button
              type="button"
              onClick={() => onUpdateCartQty(product.product_variant_id, 1)}
              disabled={maxReached}
              aria-label={`Tambah ${product.product_name}`}
              className="w-9 h-9 rounded-lg flex items-center justify-center shadow-2xs active:scale-95 disabled:opacity-40 cursor-pointer"
              style={{
                backgroundColor: 'var(--sf-primary)',
                color: 'var(--sf-on-primary)',
              }}
            >
              <Plus className="w-4 h-4" />
            </button>
          </div>
        ) : (
          <button
            type="button"
            disabled={outOfStock || invalidPrice || maxReached}
            onClick={() => onAddToCart(product)}
            className={`w-full min-h-[44px] px-3 py-2 ${
              isModern ? 'rounded-full' : 'rounded-xl'
            } text-xs font-bold flex items-center justify-center gap-1.5 transition-all active:scale-[0.98] disabled:opacity-45 disabled:cursor-not-allowed cursor-pointer`}
            style={
              outOfStock || invalidPrice || maxReached
                ? { backgroundColor: '#E2E8F0', color: '#475569' }
                : {
                    backgroundColor: 'var(--sf-primary)',
                    color: 'var(--sf-on-primary)',
                  }
            }
          >
            <Plus className="w-4 h-4 shrink-0" />
            <span>
              {outOfStock
                ? 'Stok Habis'
                : invalidPrice
                  ? 'Harga Belum Tersedia'
                  : maxReached
                    ? 'Maksimal Stok'
                    : compactActionLabel
                      ? 'Tambah'
                      : 'Tambah ke Keranjang'}
            </span>
          </button>
        )}
      </div>
    </article>
  );
};
