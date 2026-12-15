import React from 'react';
import { LucideIcon } from 'lucide-react';

interface EmptyStateProps {
  icon?: LucideIcon;
  title: string;
  description?: string;
  actionLabel?: string;
  onAction?: () => void;
  className?: string;
  size?: 'sm' | 'md' | 'lg';
}

export const EmptyState: React.FC<EmptyStateProps> = ({
  icon: Icon,
  title,
  description,
  actionLabel,
  onAction,
  className = '',
  size = 'md',
}) => {
  const sizeClasses = {
    sm: 'p-4 sm:p-6',
    md: 'p-6 sm:p-8',
    lg: 'p-8 sm:p-12',
  };

  const iconSizeClasses = {
    sm: 'w-10 h-10',
    md: 'w-12 h-12',
    lg: 'w-16 h-16',
  };

  return (
    <div className={`bg-white rounded-3xl border border-slate-200 shadow-xs flex flex-col items-center justify-center max-w-md mx-auto my-6 ${sizeClasses[size]} ${className}`}>
      <div className={`${iconSizeClasses[size]} rounded-2xl bg-slate-100 flex items-center justify-center text-slate-400 mb-4 ring-8 ring-slate-50`}>
        {Icon ? <Icon className="w-6 h-6 sm:w-8 sm:h-8 stroke-1.5" /> : null}
      </div>
      <h3 className="text-base font-black text-slate-900 tracking-tight">{title}</h3>
      {description && (
        <p className="text-xs text-slate-500 mt-1 max-w-xs leading-relaxed">{description}</p>
      )}
      {actionLabel && onAction && (
        <button
          onClick={onAction}
          className="mt-4 px-4 py-2 bg-brand-600 hover:bg-brand-700 text-white rounded-xl text-xs font-bold flex items-center space-x-1.5 shadow-md shadow-brand-900/20 transition-all active:scale-95"
        >
          <span>{actionLabel}</span>
        </button>
      )}
    </div>
  );
};
