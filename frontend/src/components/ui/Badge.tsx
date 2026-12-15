import React from 'react';

type BadgeVariant = 'success' | 'warning' | 'error' | 'info' | 'brand' | 'neutral';

interface BadgeProps {
  children: React.ReactNode;
  variant?: BadgeVariant;
  className?: string;
  dot?: boolean;
  size?: 'sm' | 'md';
}

const variantClasses: Record<BadgeVariant, string> = {
  success: 'badge-success',
  warning: 'badge-warning',
  error: 'badge-error',
  info: 'badge-info',
  brand: 'badge-brand',
  neutral: 'badge-neutral',
};

export const Badge: React.FC<BadgeProps> = ({
  children,
  variant = 'neutral',
  className = '',
  dot = false,
  size = 'md',
}) => {
  const sizeClass = size === 'sm' ? 'text-xs' : '';

  return (
    <span className={`${variantClasses[variant]} ${sizeClass} ${className}`}>
      {dot && (
        <span className="inline-block w-1.5 h-1.5 rounded-full bg-current mr-1.5" />
      )}
      {children}
    </span>
  );
};

interface StatusBadgeProps {
  status: 'active' | 'inactive' | 'pending' | 'completed' | 'cancelled' | 'draft';
  className?: string;
}

export const StatusBadge: React.FC<StatusBadgeProps> = ({ status, className = '' }) => {
  const statusConfig = {
    active: { variant: 'success' as const, label: 'Aktif' },
    inactive: { variant: 'neutral' as const, label: 'Tidak Aktif' },
    pending: { variant: 'warning' as const, label: 'Menunggu' },
    completed: { variant: 'success' as const, label: 'Selesai' },
    cancelled: { variant: 'error' as const, label: 'Dibatalkan' },
    draft: { variant: 'neutral' as const, label: 'Draft' },
  };

  const config = statusConfig[status];

  return (
    <Badge variant={config.variant} className={className}>
      {config.label}
    </Badge>
  );
};
