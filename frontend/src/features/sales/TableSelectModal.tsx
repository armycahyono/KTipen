import React, { useState, useEffect } from 'react';
import { usePosStore } from '../../stores/usePosStore';
import { posService } from '../../services/api/posService';
import {
  UtensilsCrossed,
  X,
  Users,
  CheckCircle2,
  Clock,
  ArrowRightLeft,
  RefreshCw,
  Search,
  Check,
  Building,
} from 'lucide-react';

export const TableSelectModal: React.FC = () => {
  const {
    isTableModalOpen,
    setIsTableModalOpen,
    selectedTable,
    setSelectedTable,
    setOrderType,
  } = usePosStore();

  const [tables, setTables] = useState<any[]>([]);
  const [summary, setSummary] = useState<any>({ total: 0, available: 0, occupied: 0, reserved: 0 });
  const [selectedSection, setSelectedSection] = useState<string>('Semua');
  const [sections, setSections] = useState<string[]>(['Semua']);
  const [search, setSearch] = useState('');
  const [isLoading, setIsLoading] = useState(false);
  const [moveModalData, setMoveModalData] = useState<{ sourceTable: any | null; targetTableId: number | null }>({
    sourceTable: null,
    targetTableId: null,
  });

  const loadTables = async () => {
    setIsLoading(true);
    try {
      const res = await posService.getRestaurantTables();
      if (res && res.tables) {
        setTables(res.tables);
        setSummary(res.summary);
        const uniqueSecs = ['Semua', ...Array.from(new Set(res.tables.map((t: any) => t.section || 'Area Utama')))];
        setSections(uniqueSecs);
      }
    } catch {
      // Fallback sample tables jika offline
      const sample = [
        { id: 1, table_number: 'Meja 01', section: 'Lantai 1 - Indoor', capacity: 4, status: 'available' },
        { id: 2, table_number: 'Meja 02', section: 'Lantai 1 - Indoor', capacity: 4, status: 'available' },
        { id: 3, table_number: 'Meja 03', section: 'Lantai 1 - Indoor', capacity: 2, status: 'occupied', customer_name: 'Bpk. Hendra' },
        { id: 4, table_number: 'Meja 04', section: 'Lantai 1 - Indoor', capacity: 6, status: 'available' },
        { id: 5, table_number: 'Meja 05', section: 'Lantai 2 - AC Lounge', capacity: 4, status: 'available' },
        { id: 6, table_number: 'Meja 06', section: 'Lantai 2 - AC Lounge', capacity: 4, status: 'reserved', customer_name: 'Ibu Ratna Dewi' },
        { id: 7, table_number: 'VIP 01', section: 'Lantai 2 - AC Lounge', capacity: 10, status: 'available' },
        { id: 8, table_number: 'Teras 01', section: 'Outdoor & Smoking', capacity: 2, status: 'available' },
      ];
      setTables(sample);
      setSummary({ total: 8, available: 6, occupied: 1, reserved: 1 });
      setSections(['Semua', 'Lantai 1 - Indoor', 'Lantai 2 - AC Lounge', 'Outdoor & Smoking']);
    } finally {
      setIsLoading(false);
    }
  };

  useEffect(() => {
    if (isTableModalOpen) {
      loadTables();
    }
  }, [isTableModalOpen]);

  if (!isTableModalOpen) return null;

  const handleSelectTable = (table: any) => {
    setSelectedTable({
      id: table.id,
      table_number: table.table_number,
      section: table.section,
      capacity: table.capacity,
    });
    setOrderType('dine_in');
    setIsTableModalOpen(false);
  };

  const handleReleaseTable = async (tableId: number, e: React.MouseEvent) => {
    e.stopPropagation();
    if (!confirm('Apakah Anda yakin ingin membebaskan meja ini menjadi Kosong (Available)?')) return;
    try {
      await posService.updateTableStatus({
        table_id: tableId,
        status: 'available',
      });
      await loadTables();
      if (selectedTable?.id === tableId) {
        setSelectedTable(null);
      }
    } catch (err: any) {
      alert(err.message || 'Gagal mengubah status meja');
    }
  };

  const handleMoveSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!moveModalData.sourceTable || !moveModalData.targetTableId) return;

    try {
      await posService.moveTable(moveModalData.sourceTable.id, moveModalData.targetTableId);
      setMoveModalData({ sourceTable: null, targetTableId: null });
      await loadTables();
    } catch (err: any) {
      alert(err.message || 'Gagal memindahkan meja');
    }
  };

  const filteredTables = tables.filter((t) => {
    const matchesSection = selectedSection === 'Semua' || t.section === selectedSection;
    const matchesSearch =
      t.table_number.toLowerCase().includes(search.toLowerCase()) ||
      (t.customer_name && t.customer_name.toLowerCase().includes(search.toLowerCase()));
    return matchesSection && matchesSearch;
  });

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-3 sm:p-4 animate-fade-in">
      <div className="bg-white rounded-3xl shadow-2xl w-full max-w-4xl overflow-hidden flex flex-col max-h-[92vh]">
        {/* Header */}
        <div className="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50">
          <div className="flex items-center space-x-2.5">
            <div className="w-9 h-9 rounded-xl bg-teal-500/10 text-[#0D9488] flex items-center justify-center font-bold">
              <UtensilsCrossed className="w-5 h-5" />
            </div>
            <div>
              <h3 className="text-base font-extrabold text-slate-900 flex items-center space-x-2">
                <span>Denah Meja Restoran (Dine-In Layout)</span>
                {selectedTable && (
                  <span className="px-2 py-0.5 bg-teal-100 text-teal-800 text-[10px] font-bold rounded-md">
                    Terpilih: {selectedTable.table_number}
                  </span>
                )}
              </h3>
              <p className="text-xs text-slate-500">
                Pilih meja makan di tempat, pantau status keterisian, atau lakukan perpindahan tamu.
              </p>
            </div>
          </div>

          <div className="flex items-center space-x-2">
            <button
              onClick={loadTables}
              className="p-2 text-slate-400 hover:text-teal-600 rounded-xl hover:bg-white border border-transparent hover:border-slate-200 transition-all cursor-pointer"
              title="Perbarui Denah"
            >
              <RefreshCw className={`w-4 h-4 ${isLoading ? 'animate-spin text-[#0D9488]' : ''}`} />
            </button>
            <button
              onClick={() => setIsTableModalOpen(false)}
              className="p-2 text-slate-400 hover:text-slate-600 rounded-xl hover:bg-white cursor-pointer"
            >
              <X className="w-5 h-5" />
            </button>
          </div>
        </div>

        {/* Status Indicators Bar */}
        <div className="px-6 py-3 bg-white border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
          <div className="flex flex-wrap items-center gap-2 text-xs font-bold">
            <span className="flex items-center space-x-1.5 px-3 py-1 rounded-xl bg-emerald-50 text-emerald-800 border border-emerald-200">
              <span className="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>
              <span>Kosong: {summary.available}</span>
            </span>
            <span className="flex items-center space-x-1.5 px-3 py-1 rounded-xl bg-amber-50 text-amber-800 border border-amber-200">
              <span className="w-2.5 h-2.5 rounded-full bg-amber-500"></span>
              <span>Terisi: {summary.occupied}</span>
            </span>
            <span className="flex items-center space-x-1.5 px-3 py-1 rounded-xl bg-blue-50 text-blue-800 border border-blue-200">
              <span className="w-2.5 h-2.5 rounded-full bg-blue-500"></span>
              <span>Reservasi: {summary.reserved}</span>
            </span>
            <span className="text-slate-400 font-mono text-[11px] ml-1">Total: {summary.total} Meja</span>
          </div>

          {/* Search */}
          <div className="relative w-48 sm:w-64">
            <Search className="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
            <input
              type="text"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder="Cari meja atau nama tamu..."
              className="w-full pl-8 pr-3 py-1.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium focus:ring-2 focus:ring-[#0D9488] focus:bg-white outline-none"
            />
          </div>
        </div>

        {/* Section Tabs */}
        <div className="px-6 pt-3 pb-1 flex items-center space-x-2 overflow-x-auto no-scrollbar">
          {sections.map((sec) => (
            <button
              key={sec}
              onClick={() => setSelectedSection(sec)}
              className={`px-3 py-1.5 rounded-xl text-xs font-bold whitespace-nowrap transition-all cursor-pointer ${
                selectedSection === sec
                  ? 'bg-[#0D9488] text-white shadow-xs font-extrabold'
                  : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
              }`}
            >
              {sec}
            </button>
          ))}
        </div>

        {/* Tables Floor Grid */}
        <div className="p-6 overflow-y-auto flex-1">
          <div className="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-4">
            {filteredTables.map((table) => {
              const isAvailable = table.status === 'available';
              const isOccupied = table.status === 'occupied';
              const isReserved = table.status === 'reserved';
              const isCurrentSelected = selectedTable?.id === table.id;

              return (
                <div
                  key={table.id}
                  onClick={() => handleSelectTable(table)}
                  className={`relative rounded-2xl p-4 border-2 transition-all cursor-pointer flex flex-col justify-between h-40 ${
                    isCurrentSelected
                      ? 'border-[#0D9488] bg-teal-50/60 shadow-md ring-2 ring-teal-600/20'
                      : isAvailable
                      ? 'border-emerald-200 bg-white hover:border-emerald-400 hover:shadow-md'
                      : isOccupied
                      ? 'border-amber-200 bg-amber-50/40 hover:border-amber-400'
                      : 'border-blue-200 bg-blue-50/40 hover:border-blue-400'
                  }`}
                >
                  {/* Top Bar: Table Number & Status Pill */}
                  <div className="flex items-start justify-between">
                    <div>
                      <h4 className="text-base font-extrabold text-slate-900">{table.table_number}</h4>
                      <span className="text-[10px] text-slate-400 flex items-center space-x-1 mt-0.5">
                        <Users className="w-3 h-3 text-slate-400" />
                        <span>Kapasitas {table.capacity} Pax</span>
                      </span>
                    </div>

                    <span
                      className={`px-2 py-0.5 rounded-md text-[9px] font-black uppercase tracking-wider ${
                        isAvailable
                          ? 'bg-emerald-100 text-emerald-800'
                          : isOccupied
                          ? 'bg-amber-100 text-amber-900'
                          : 'bg-blue-100 text-blue-900'
                      }`}
                    >
                      {table.status}
                    </span>
                  </div>

                  {/* Middle Info: Guest / Cart */}
                  <div className="my-2">
                    {table.customer_name ? (
                      <div className="text-xs font-bold text-slate-800 truncate">
                        👤 {table.customer_name}
                      </div>
                    ) : (
                      <div className="text-[11px] text-slate-400 italic">Meja kosong siap digunakan</div>
                    )}
                    <div className="text-[10px] text-slate-400 truncate mt-0.5">{table.section}</div>
                  </div>

                  {/* Bottom Action Buttons */}
                  <div className="pt-2 border-t border-slate-100/80 flex items-center justify-between text-xs">
                    <span className="text-[10px] font-bold text-teal-700">
                      {isCurrentSelected ? '✓ Meja Aktif' : 'Klik utk Pilih'}
                    </span>

                    {/* Quick Move or Free Action */}
                    <div className="flex items-center space-x-1" onClick={(e) => e.stopPropagation()}>
                      {isOccupied && (
                        <>
                          <button
                            onClick={() =>
                              setMoveModalData({ sourceTable: table, targetTableId: null })
                            }
                            className="p-1 text-slate-400 hover:text-amber-700 rounded-md hover:bg-white"
                            title="Pindah Tamu ke Meja Lain"
                          >
                            <ArrowRightLeft className="w-3.5 h-3.5" />
                          </button>
                          <button
                            onClick={(e) => handleReleaseTable(table.id, e)}
                            className="p-1 text-slate-400 hover:text-rose-600 rounded-md hover:bg-white"
                            title="Bebaskan Meja"
                          >
                            <X className="w-3.5 h-3.5" />
                          </button>
                        </>
                      )}
                    </div>
                  </div>
                </div>
              );
            })}
          </div>

          {filteredTables.length === 0 && (
            <div className="h-48 flex flex-col items-center justify-center text-slate-400">
              <UtensilsCrossed className="w-10 h-10 mb-2 stroke-1" />
              <p className="text-xs">Tidak ada meja pada area ini.</p>
            </div>
          )}
        </div>

        {/* Footer */}
        <div className="p-4 bg-slate-50 border-t border-slate-100 flex items-center justify-between">
          <div className="flex items-center space-x-2">
            <button
              onClick={() => {
                setSelectedTable(null);
                setOrderType('takeaway');
                setIsTableModalOpen(false);
              }}
              className="px-3 py-2 bg-white border border-slate-200 hover:border-slate-300 text-slate-700 rounded-xl text-xs font-bold transition-all cursor-pointer"
            >
              Ubah ke Takeaway (Bawa Pulang)
            </button>
            <button
              onClick={() => {
                setSelectedTable(null);
                setOrderType('pos');
                setIsTableModalOpen(false);
              }}
              className="px-3 py-2 bg-white border border-slate-200 hover:border-slate-300 text-slate-700 rounded-xl text-xs font-bold transition-all cursor-pointer"
            >
              Mode Retail Biasa (POS)
            </button>
          </div>

          <button
            onClick={() => setIsTableModalOpen(false)}
            className="px-4 py-2 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-bold transition-all cursor-pointer"
          >
            Tutup
          </button>
        </div>
      </div>

      {/* Sub-modal: Pindah Meja (Move Table) */}
      {moveModalData.sourceTable && (
        <div className="fixed inset-0 z-60 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4 animate-fade-in">
          <div className="bg-white rounded-3xl shadow-2xl w-full max-w-sm p-6 border border-slate-100">
            <div className="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
              <h4 className="text-sm font-black text-slate-900 flex items-center space-x-2">
                <ArrowRightLeft className="w-4 h-4 text-amber-600" />
                <span>Pindah Meja (Move Table)</span>
              </h4>
              <button
                onClick={() => setMoveModalData({ sourceTable: null, targetTableId: null })}
                className="text-slate-400 hover:text-slate-600 cursor-pointer"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            <form onSubmit={handleMoveSubmit} className="space-y-4">
              <div>
                <label className="block text-xs font-bold text-slate-500 mb-1">Meja Asal</label>
                <div className="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-extrabold text-slate-800">
                  {moveModalData.sourceTable.table_number} ({moveModalData.sourceTable.section})
                  {moveModalData.sourceTable.customer_name && ` • ${moveModalData.sourceTable.customer_name}`}
                </div>
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Pilih Meja Tujuan (Kosong)</label>
                <select
                  required
                  value={moveModalData.targetTableId || ''}
                  onChange={(e) =>
                    setMoveModalData({ ...moveModalData, targetTableId: Number(e.target.value) })
                  }
                  className="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs font-bold text-slate-900 focus:ring-2 focus:ring-[#0D9488] focus:outline-none bg-white cursor-pointer"
                >
                  <option value="">-- Pilih Meja Tujuan --</option>
                  {tables
                    .filter(
                      (t) => t.id !== moveModalData.sourceTable.id && t.status === 'available'
                    )
                    .map((t) => (
                      <option key={t.id} value={t.id}>
                        {t.table_number} - {t.section} (Kapasitas {t.capacity} Pax)
                      </option>
                    ))}
                </select>
              </div>

              <div className="flex items-center justify-end space-x-2 pt-3 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => setMoveModalData({ sourceTable: null, targetTableId: null })}
                  className="px-3.5 py-2 border border-slate-200 text-slate-600 rounded-xl text-xs font-bold hover:bg-slate-50 cursor-pointer"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={!moveModalData.targetTableId}
                  className="px-4 py-2 bg-[#0D9488] hover:bg-[#0F766E] disabled:bg-slate-300 text-white rounded-xl text-xs font-bold shadow-md shadow-teal-900/20 cursor-pointer"
                >
                  Konfirmasi Pindah
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
