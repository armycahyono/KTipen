import React from 'react';

interface StorefrontHeadingProps {
  as?: 'h1' | 'h2' | 'h3' | 'h4';
  children: React.ReactNode;
  className?: string;
}

export const StorefrontHeading: React.FC<StorefrontHeadingProps> = ({
  as = 'h2',
  children,
  className = '',
}) => {
  const Tag = as;
  const sizeClass =
    as === 'h1'
      ? 'text-lg sm:text-xl font-black tracking-tight text-slate-900'
      : as === 'h2'
        ? 'text-base sm:text-lg font-extrabold tracking-tight text-slate-900'
        : as === 'h3'
          ? 'text-sm sm:text-base font-bold text-slate-900'
          : 'text-xs sm:text-sm font-bold text-slate-800';

  return <Tag className={`${sizeClass} ${className}`}>{children}</Tag>;
};

interface StorefrontTextProps {
  variant?: 'body' | 'secondary' | 'caption';
  children: React.ReactNode;
  className?: string;
}

export const StorefrontText: React.FC<StorefrontTextProps> = ({
  variant = 'body',
  children,
  className = '',
}) => {
  const variantClass =
    variant === 'caption'
      ? 'text-[11px] text-slate-500 leading-normal'
      : variant === 'secondary'
        ? 'text-xs sm:text-sm text-slate-600 leading-relaxed'
        : 'text-xs sm:text-sm text-slate-800 leading-relaxed';

  return <p className={`${variantClass} ${className}`}>{children}</p>;
};

interface StorefrontPriceProps {
  amount: number;
  formatter?: (val: number) => string;
  size?: 'sm' | 'md' | 'lg';
  className?: string;
}

export const StorefrontPrice: React.FC<StorefrontPriceProps> = ({
  amount,
  formatter,
  size = 'md',
  className = '',
}) => {
  const formatted = formatter
    ? formatter(amount)
    : `Rp ${Number(amount || 0).toLocaleString('id-ID')}`;

  const sizeClass =
    size === 'lg'
      ? 'text-base sm:text-lg font-black'
      : size === 'sm'
        ? 'text-xs font-bold'
        : 'text-sm sm:text-base font-black';

  return (
    <span
      className={`tabular-nums tracking-tight ${sizeClass} ${className}`}
      style={{ color: 'var(--sf-primary)' }}
    >
      {formatted}
    </span>
  );
};
