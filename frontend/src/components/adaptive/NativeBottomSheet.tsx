import React, { useEffect } from 'react';
import { X } from 'lucide-react';

interface NativeBottomSheetProps {
  isOpen: boolean;
  onClose: () => void;
  title: string;
  subtitle?: string;
  headerIcon?: React.ReactNode;
  footer?: React.ReactNode;
  maxWidthClass?: string;
  children: React.ReactNode;
}

/**
 * Primitif modal adaptif: tampil sebagai slide-up Bottom Sheet bergaya APK native
 * pada perangkat Mobile (< 768px) dan sebagai dialog terpusat pada Tablet/Desktop.
 */
export const NativeBottomSheet: React.FC<NativeBottomSheetProps> = ({
  isOpen,
  onClose,
  title,
  subtitle,
  headerIcon,
  footer,
  maxWidthClass = 'md:max-w-lg',
  children,
}) => {
  useEffect(() => {
    if (!isOpen) return;
    const handleKeyDown = (e: KeyboardEvent) => {
      if (e.key === 'Escape') {
        onClose();
      }
    };
    window.addEventListener('keydown', handleKeyDown);
    return () => window.removeEventListener('keydown', handleKeyDown);
  }, [isOpen, onClose]);

  if (!isOpen) return null;

  return (
    <div
      className="fixed inset-0 z-50 flex items-end md:items-center justify-center md:p-4 bg-slate-900/50 backdrop-blur-[2px] animate-fade-in"
      onClick={onClose}
      role="dialog"
      aria-modal="true"
      aria-label={title}
    >
      <div
        className={`w-full ${maxWidthClass} max-h-[90dvh] md:max-h-[85vh] bg-white rounded-t-3xl md:rounded-2xl shadow-2xl border-t md:border border-slate-200 flex flex-col overflow-hidden pb-[env(safe-area-inset-bottom,0px)] md:pb-0`}
        onClick={(e) => e.stopPropagation()}
      >
        {/* Drag Handle (Mobile Only) */}
        <div className="pt-2.5 pb-1 flex justify-center shrink-0 md:hidden">
          <div className="w-10 h-1.5 rounded-full bg-slate-300" />
        </div>

        {/* Header */}
        <div className="px-4 sm:px-5 py-3 border-b border-slate-200 flex items-center justify-between gap-3 bg-white shrink-0">
          <div className="flex items-center gap-2.5 min-w-0">
            {headerIcon && (
              <div className="w-9 h-9 rounded-xl bg-teal-50 border border-teal-100 flex items-center justify-center shrink-0 text-[#0D9488]">
                {headerIcon}
              </div>
            )}
            <div className="min-w-0">
              <h3 className="text-sm sm:text-base font-extrabold text-slate-900 truncate">
                {title}
              </h3>
              {subtitle && (
                <p className="text-[11px] font-medium text-slate-500 truncate">{subtitle}</p>
              )}
            </div>
          </div>

          <button
            type="button"
            onClick={onClose}
            aria-label={`Tutup ${title}`}
            className="min-w-[44px] min-h-[44px] md:min-w-[36px] md:min-h-[36px] flex items-center justify-center text-slate-400 hover:text-slate-700 hover:bg-slate-100 rounded-xl active:scale-95 transition-all cursor-pointer shrink-0"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        {/* Body */}
        <div className="flex-1 overflow-y-auto px-4 sm:px-5 py-3.5">{children}</div>

        {/* Optional Sticky Footer */}
        {footer && (
          <div className="px-4 sm:px-5 py-3 border-t border-slate-200 bg-slate-50/80 shrink-0">
            {footer}
          </div>
        )}
      </div>
    </div>
  );
};
