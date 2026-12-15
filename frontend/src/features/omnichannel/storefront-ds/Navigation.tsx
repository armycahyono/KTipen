import React from 'react';
import { ChevronRight } from 'lucide-react';

export interface CategoryNavigationProps {
  categories: string[];
  selectedCategory: string;
  onSelectCategory: (category: string) => void;
  variant?: 'pill' | 'underline';
}

export const CategoryNavigation: React.FC<CategoryNavigationProps> = ({
  categories,
  selectedCategory,
  onSelectCategory,
  variant = 'pill',
}) => {
  if (!categories || categories.length === 0) return null;

  return (
    <nav
      aria-label="Kategori Produk"
      className="flex items-center gap-2 overflow-x-auto sf-no-scrollbar py-0.5 -mx-1 px-1"
    >
      {categories.map((cat) => {
        const isActive = selectedCategory === cat;
        if (variant === 'underline') {
          return (
            <button
              key={cat}
              type="button"
              onClick={() => onSelectCategory(cat)}
              className={`min-h-[38px] px-3 py-1.5 text-xs font-bold whitespace-nowrap border-b-2 transition-colors cursor-pointer shrink-0 ${
                isActive
                  ? 'text-slate-950'
                  : 'border-transparent text-slate-500 hover:text-slate-800'
              }`}
              style={isActive ? { borderColor: 'var(--sf-primary)', color: 'var(--sf-primary)' } : undefined}
            >
              {cat}
            </button>
          );
        }

        return (
          <button
            key={cat}
            type="button"
            onClick={() => onSelectCategory(cat)}
            className={`min-h-[38px] px-3.5 py-1.5 rounded-full text-xs font-bold whitespace-nowrap transition-all cursor-pointer shrink-0 ${
              isActive
                ? 'shadow-2xs'
                : 'bg-slate-100 text-slate-600 hover:bg-slate-200 hover:text-slate-900'
            }`}
            style={
              isActive
                ? {
                    backgroundColor: 'var(--sf-primary)',
                    color: 'var(--sf-on-primary)',
                  }
                : undefined
            }
          >
            {cat}
          </button>
        );
      })}
    </nav>
  );
};

export interface StorefrontBreadcrumbItem {
  label: string;
  onClick?: () => void;
}

export const StorefrontBreadcrumb: React.FC<{ items: StorefrontBreadcrumbItem[] }> = ({
  items,
}) => {
  if (!items || items.length === 0) return null;

  return (
    <nav aria-label="Breadcrumb" className="flex items-center flex-wrap gap-1 text-xs text-slate-500">
      {items.map((item, idx) => (
        <React.Fragment key={`${item.label}-${idx}`}>
          {idx > 0 && <ChevronRight className="w-3.5 h-3.5 text-slate-400 shrink-0" />}
          {item.onClick ? (
            <button
              type="button"
              onClick={item.onClick}
              className="hover:text-slate-900 font-medium cursor-pointer"
            >
              {item.label}
            </button>
          ) : (
            <span className="font-bold text-slate-800">{item.label}</span>
          )}
        </React.Fragment>
      ))}
    </nav>
  );
};
