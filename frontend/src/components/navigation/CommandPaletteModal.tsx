import React, { useState, useEffect, useMemo, useRef } from 'react';
import {
  Search,
  Boxes,
  Plus,
  Clock,
  ArrowRight,
  X,
} from 'lucide-react';
import { usePosStore } from '../../stores/usePosStore';
import { normalizeUserRole } from '../../utils/navigation';
import { BusinessTab } from '../../App';
import { useExperience } from '../../hooks/useExperience';
import { getUnifiedNavigationItems } from './navigationConfig';

interface CommandPaletteAction {
  id: string;
  label: string;
  icon: any;
  tab: BusinessTab;
  desc: string;
  handler?: () => void;
}

interface CommandPaletteModalProps {
  isOpen: boolean;
  onClose: () => void;
  onSelectTab: (tab: BusinessTab) => void;
  currentUser?: any;
}

export const CommandPaletteModal: React.FC<CommandPaletteModalProps> = ({
  isOpen,
  onClose,
  onSelectTab,
  currentUser,
}) => {
  const [query, setQuery] = useState('');
  const [selectedIndex, setSelectedIndex] = useState(0);
  const { setIsShiftModalOpen } = usePosStore();
  const inputRef = useRef<HTMLInputElement>(null);
  const listRef = useRef<HTMLDivElement>(null);

  const userRole = normalizeUserRole(currentUser?.role, currentUser?.email);
  const { config: experienceConfig } = useExperience();

  const unifiedNavItems = useMemo(
    () => getUnifiedNavigationItems(experienceConfig, userRole),
    [experienceConfig, userRole]
  );

  const visibleTabSet = useMemo(
    () => new Set<BusinessTab>(unifiedNavItems.map((i) => i.id)),
    [unifiedNavItems]
  );

  const allowedModules: CommandPaletteAction[] = useMemo(
    () =>
      unifiedNavItems.map((item) => ({
        id: item.id,
        label: item.label,
        icon: item.IconComponent,
        tab: item.id,
        desc: item.description || item.group_label,
      })),
    [unifiedNavItems]
  );

  const quickActions: CommandPaletteAction[] = [
    {
      id: 'open_shift',
      label: 'Buka / Kelola Shift Kasir',
      icon: Clock,
      tab: 'pos',
      desc: 'Modal uang kas awal, mutasi kas, dan rekap penutupan shift',
      handler: () => {
        onSelectTab('pos');
        setIsShiftModalOpen(true);
      },
    },
    {
      id: 'quick_product',
      label: 'Kelola Katalog Produk',
      icon: Plus,
      tab: 'catalog',
      desc: 'Lihat daftar SKU, update harga, dan stok barang',
    },
    {
      id: 'quick_stock',
      label: 'Cek Saldo Stok Gudang',
      icon: Boxes,
      tab: 'inventory',
      desc: 'Pantau saldo fisik barang dan kartu mutasi',
    },
  ];

  const allowedQuickActions = useMemo(
    () => quickActions.filter((a) => visibleTabSet.has(a.tab)),
    [visibleTabSet]
  );

  // Group and filter by query
  const filteredModules = useMemo(
    () =>
      allowedModules.filter(
        (m) =>
          m.label.toLowerCase().includes(query.toLowerCase()) ||
          m.desc.toLowerCase().includes(query.toLowerCase())
      ),
    [allowedModules, query]
  );

  const filteredQuickActions = useMemo(
    () =>
      allowedQuickActions.filter(
        (a) =>
          a.label.toLowerCase().includes(query.toLowerCase()) ||
          a.desc.toLowerCase().includes(query.toLowerCase())
      ),
    [allowedQuickActions, query]
  );

  // Flattened items for sequential keyboard index
  const flattenedActions = useMemo(
    () => [...filteredQuickActions, ...filteredModules],
    [filteredQuickActions, filteredModules]
  );

  useEffect(() => {
    setSelectedIndex(0);
  }, [query]);

  // Keyboard navigation
  useEffect(() => {
    const handleKeyDown = (e: KeyboardEvent) => {
      if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
        e.preventDefault();
        if (isOpen) onClose();
      }
      if (!isOpen) return;

      if (e.key === 'Escape') {
        e.preventDefault();
        onClose();
      } else if (e.key === 'ArrowDown') {
        e.preventDefault();
        setSelectedIndex((prev) => (prev + 1 < flattenedActions.length ? prev + 1 : 0));
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        setSelectedIndex((prev) => (prev - 1 >= 0 ? prev - 1 : flattenedActions.length - 1));
      } else if (e.key === 'Enter') {
        e.preventDefault();
        if (flattenedActions[selectedIndex]) {
          executeAction(flattenedActions[selectedIndex]);
        }
      }
    };

    window.addEventListener('keydown', handleKeyDown);
    return () => window.removeEventListener('keydown', handleKeyDown);
  }, [isOpen, onClose, flattenedActions, selectedIndex]);

  // Focus input when opened
  useEffect(() => {
    if (isOpen) {
      setQuery('');
      setSelectedIndex(0);
      setTimeout(() => inputRef.current?.focus(), 50);
    }
  }, [isOpen]);

  if (!isOpen) return null;

  const executeAction = (action: CommandPaletteAction) => {
    if (action.handler) {
      action.handler();
    } else {
      onSelectTab(action.tab);
    }
    onClose();
  };

  return (
    <div
      onClick={onClose}
      className="fixed inset-0 z-50 flex items-start justify-center pt-16 sm:pt-20 px-3 bg-slate-900/60 backdrop-blur-xs animate-fade-in"
    >
      <div
        onClick={(e) => e.stopPropagation()}
        className="bg-white rounded-2xl shadow-2xl w-full max-w-xl overflow-hidden border border-slate-200 flex flex-col max-h-[80vh]"
      >
        {/* Search Input Bar */}
        <div className="p-3.5 border-b border-slate-100 flex items-center space-x-3 bg-slate-50">
          <Search className="w-5 h-5 text-slate-400 shrink-0" />
          <input
            ref={inputRef}
            type="text"
            value={query}
            onChange={(e) => setQuery(e.target.value)}
            placeholder="Cari menu atau tindakan cepat (Tekan Panah / Enter / Esc)..."
            className="w-full bg-transparent text-sm font-semibold text-slate-800 placeholder-slate-400 outline-none"
          />
          <button
            type="button"
            onClick={onClose}
            className="p-1 hover:bg-slate-200 rounded-lg text-slate-400 hover:text-slate-600 transition-colors"
            aria-label="Tutup"
          >
            <X className="w-4 h-4" />
          </button>
        </div>

        {/* Results List */}
        <div ref={listRef} className="overflow-y-auto p-3 space-y-4 flex-1">
          {filteredQuickActions.length > 0 && (
            <div>
              <p className="text-[11px] font-bold uppercase tracking-wider text-slate-400 px-2 mb-1.5">
                Tindakan Cepat
              </p>
              <div className="space-y-1">
                {filteredQuickActions.map((act) => {
                  const globalIdx = flattenedActions.indexOf(act);
                  const isSelected = globalIdx === selectedIndex;
                  const Icon = act.icon;
                  return (
                    <button
                      key={act.id}
                      type="button"
                      onClick={() => executeAction(act)}
                      onMouseEnter={() => setSelectedIndex(globalIdx)}
                      className={`w-full p-2.5 rounded-xl flex items-center justify-between text-left transition-colors ${
                        isSelected
                          ? 'bg-teal-50 text-[#0F766E]'
                          : 'text-slate-700 hover:bg-slate-50'
                      }`}
                    >
                      <div className="flex items-center space-x-3 min-w-0">
                        <div
                          className={`p-2 rounded-lg transition-colors shrink-0 ${
                            isSelected
                              ? 'bg-teal-100 text-[#0D9488]'
                              : 'bg-slate-100 text-slate-600'
                          }`}
                        >
                          <Icon className="w-4 h-4" />
                        </div>
                        <div className="min-w-0">
                          <p className="text-xs font-bold text-slate-800 truncate">{act.label}</p>
                          <p className="text-[11px] text-slate-500 truncate">{act.desc}</p>
                        </div>
                      </div>
                      <ArrowRight
                        className={`w-3.5 h-3.5 shrink-0 transition-transform ${
                          isSelected ? 'text-[#0D9488] translate-x-0.5' : 'text-slate-300'
                        }`}
                      />
                    </button>
                  );
                })}
              </div>
            </div>
          )}

          {filteredModules.length > 0 && (
            <div>
              <p className="text-[11px] font-bold uppercase tracking-wider text-slate-400 px-2 mb-1.5">
                Modul & Halaman
              </p>
              <div className="space-y-1">
                {filteredModules.map((mod) => {
                  const globalIdx = flattenedActions.indexOf(mod);
                  const isSelected = globalIdx === selectedIndex;
                  const Icon = mod.icon;
                  return (
                    <button
                      key={mod.id}
                      type="button"
                      onClick={() => executeAction(mod)}
                      onMouseEnter={() => setSelectedIndex(globalIdx)}
                      className={`w-full p-2.5 rounded-xl flex items-center justify-between text-left transition-colors ${
                        isSelected
                          ? 'bg-teal-50 text-[#0F766E]'
                          : 'text-slate-700 hover:bg-slate-50'
                      }`}
                    >
                      <div className="flex items-center space-x-3 min-w-0">
                        <div
                          className={`p-2 rounded-lg transition-colors shrink-0 ${
                            isSelected
                              ? 'bg-teal-100 text-[#0D9488]'
                              : 'bg-slate-100 text-slate-600'
                          }`}
                        >
                          <Icon className="w-4 h-4" />
                        </div>
                        <div className="min-w-0">
                          <p className="text-xs font-bold text-slate-800 truncate">{mod.label}</p>
                          <p className="text-[11px] text-slate-500 truncate">{mod.desc}</p>
                        </div>
                      </div>
                      <ArrowRight
                        className={`w-3.5 h-3.5 shrink-0 transition-transform ${
                          isSelected ? 'text-[#0D9488] translate-x-0.5' : 'text-slate-300'
                        }`}
                      />
                    </button>
                  );
                })}
              </div>
            </div>
          )}

          {flattenedActions.length === 0 && (
            <div className="py-12 text-center text-slate-400 text-xs">
              Tidak ada menu atau tindakan yang cocok dengan "{query}".
            </div>
          )}
        </div>

        {/* Footer shortcuts helper */}
        <div className="px-4 py-2.5 bg-slate-50 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
          <div className="flex items-center space-x-2">
            <span>
              <kbd className="px-1.5 py-0.5 bg-white border border-slate-200 rounded font-mono font-bold text-[10px]">
                ↑↓
              </kbd>{' '}
              Navigasi
            </span>
            <span>
              <kbd className="px-1.5 py-0.5 bg-white border border-slate-200 rounded font-mono font-bold text-[10px]">
                Enter
              </kbd>{' '}
              Pilih
            </span>
          </div>
          <span>
            <kbd className="px-1.5 py-0.5 bg-white border border-slate-200 rounded font-mono font-bold text-[10px]">
              Esc
            </kbd>{' '}
            Tutup
          </span>
        </div>
      </div>
    </div>
  );
};
