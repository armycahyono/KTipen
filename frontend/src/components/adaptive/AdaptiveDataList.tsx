import React from 'react';
import { useDeviceMode } from '../../hooks/useDeviceMode';

export interface AdaptiveColumn<T> {
  key: string;
  header: string;
  align?: 'left' | 'center' | 'right';
  hideOnTablet?: boolean;
  headerClassName?: string;
  cellClassName?: string;
  render: (item: T, index: number) => React.ReactNode;
}

interface AdaptiveDataListProps<T> {
  items: T[];
  columns: AdaptiveColumn<T>[];
  keyExtractor: (item: T, index: number) => string | number;
  renderMobileCard: (item: T, index: number) => React.ReactNode;
  onRowClick?: (item: T) => void;
  isLoading?: boolean;
  loadingSkeleton?: React.ReactNode;
  emptyState?: React.ReactNode;
  tableClassName?: string;
  mobileListClassName?: string;
}

/**
 * Komponen daftar adaptif standar SalamPOS:
 * - Mobile (< 768px): merender daftar kartu ringkas yang nyaman disentuh.
 * - Tablet (768px–1023px): merender tabel adaptif (kolom hideOnTablet otomatis disembunyikan).
 * - Desktop (>= 1024px): merender tabel data penuh.
 */
export function AdaptiveDataList<T>({
  items,
  columns,
  keyExtractor,
  renderMobileCard,
  onRowClick,
  isLoading = false,
  loadingSkeleton,
  emptyState,
  tableClassName = '',
  mobileListClassName = 'space-y-2.5',
}: AdaptiveDataListProps<T>) {
  const { isMobile, isTablet } = useDeviceMode();

  if (isLoading && loadingSkeleton) {
    return <>{loadingSkeleton}</>;
  }

  if (!isLoading && items.length === 0 && emptyState) {
    return <>{emptyState}</>;
  }

  if (isMobile) {
    return (
      <div className={mobileListClassName}>
        {items.map((item, idx) => (
          <div
            key={keyExtractor(item, idx)}
            onClick={onRowClick ? () => onRowClick(item) : undefined}
            className={onRowClick ? 'cursor-pointer active:scale-[0.99] transition-transform' : ''}
          >
            {renderMobileCard(item, idx)}
          </div>
        ))}
      </div>
    );
  }

  const visibleColumns = isTablet
    ? columns.filter((col) => !col.hideOnTablet)
    : columns;

  return (
    <div className="w-full overflow-x-auto bg-white border border-slate-200 rounded-2xl shadow-2xs">
      <table className={`w-full text-left border-collapse ${tableClassName}`}>
        <thead>
          <tr className="border-b border-slate-200 bg-slate-50/80 text-[11px] font-bold uppercase tracking-wider text-slate-500">
            {visibleColumns.map((col) => (
              <th
                key={col.key}
                className={`px-4 py-3 whitespace-nowrap ${
                  col.align === 'right'
                    ? 'text-right'
                    : col.align === 'center'
                    ? 'text-center'
                    : 'text-left'
                } ${col.headerClassName || ''}`}
              >
                {col.header}
              </th>
            ))}
          </tr>
        </thead>
        <tbody className="divide-y divide-slate-100 text-xs sm:text-sm">
          {items.map((item, idx) => (
            <tr
              key={keyExtractor(item, idx)}
              onClick={onRowClick ? () => onRowClick(item) : undefined}
              className={`transition-colors ${
                onRowClick ? 'cursor-pointer hover:bg-teal-50/40' : 'hover:bg-slate-50/70'
              }`}
            >
              {visibleColumns.map((col) => (
                <td
                  key={col.key}
                  className={`px-4 py-3 ${
                    col.align === 'right'
                      ? 'text-right'
                      : col.align === 'center'
                      ? 'text-center'
                      : 'text-left'
                  } ${col.cellClassName || ''}`}
                >
                  {col.render(item, idx)}
                </td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
