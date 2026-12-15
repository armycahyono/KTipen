import React, { useState, useEffect } from 'react';
import { usePosStore } from '../../stores/usePosStore';
import { posService } from '../../services/api/posService';
import { getEffectiveStoreInfo } from '../../services/api/storeSettingsService';
import { FormattedNumberInput } from '../../components/common/FormattedNumberInput';
import { X, Clock, ArrowDownRight, ArrowUpRight, CheckCircle, AlertTriangle, Loader2 } from 'lucide-react';

export const ShiftModal: React.FC = () => {
  const { activeShift, setActiveShift, isShiftModalOpen, setIsShiftModalOpen, activeBranchId } = usePosStore();

  const [activeTab, setActiveTab] = useState<'info' | 'movement' | 'close' | 'open'>('info');
  const [openingCash, setOpeningCash] = useState<number | ''>('');
  const [notes, setNotes] = useState('');

  // Movement Form State
  const [movementType, setMovementType] = useState<'cash_in' | 'cash_out'>('cash_out');
  const [movementAmount, setMovementAmount] = useState<number | ''>('');
  const [movementReason, setMovementReason] = useState('');

  // Close Shift State
  const [actualCash, setActualCash] = useState<number | ''>('');

  const [isLoading, setIsLoading] = useState(false);
  const [message, setMessage] = useState<{ type: 'success' | 'error'; text: string } | null>(null);

  useEffect(() => {
    if (activeShift) {
      setActiveTab('info');
      setActualCash('');
    } else {
      setActiveTab('open');
      const defaultCash = getEffectiveStoreInfo().shiftSettings?.default_opening_cash;
      setOpeningCash(defaultCash !== undefined ? defaultCash : '');
    }
    setMessage(null);
  }, [activeShift, isShiftModalOpen]);

  if (!isShiftModalOpen) return null;

  // 1. Handler Buka Shift
  const handleOpenShift = async () => {
    if (openingCash === '' || Number(openingCash) < 0) {
      setMessage({ type: 'error', text: 'Silakan masukkan jumlah modal kas awal di laci.' });
      return;
    }
    setIsLoading(true);
    setMessage(null);
    try {
      const shift = await posService.openShift(activeBranchId || 1, Number(openingCash), notes);
      setActiveShift(shift);
      setMessage({ type: 'success', text: `Shift #${shift.shift_number} berhasil dibuka!` });
      setActiveTab('info');
    } catch (err: any) {
      setMessage({ type: 'error', text: err.message || 'Gagal membuka shift.' });
    } finally {
      setIsLoading(false);
    }
  };

  // 2. Handler Mutasi Kas
  const handleRecordMovement = async () => {
    if (!activeShift) return;
    if (movementAmount === '' || Number(movementAmount) <= 0) {
      setMessage({ type: 'error', text: 'Masukkan nominal mutasi kas yang valid.' });
      return;
    }
    if (!movementReason.trim()) {
      setMessage({ type: 'error', text: 'Alasan mutasi kas wajib diisi.' });
      return;
    }
    setIsLoading(true);
    setMessage(null);
    try {
      await posService.recordCashMovement(activeShift.id, movementType, Number(movementAmount), movementReason);
      const updated = await posService.getCurrentShift();
      if (updated) setActiveShift(updated);
      setMessage({
        type: 'success',
        text: `Kas ${movementType === 'cash_in' ? 'masuk' : 'keluar'} Rp ${Number(movementAmount).toLocaleString(
          'id-ID'
        )} berhasil dicatat!`,
      });
      setMovementAmount('');
      setMovementReason('');
      setActiveTab('info');
    } catch (err: any) {
      setMessage({ type: 'error', text: err.message || 'Gagal mencatat mutasi kas.' });
    } finally {
      setIsLoading(false);
    }
  };

  // 3. Handler Tutup Shift
  const handleCloseShift = async () => {
    if (!activeShift) return;
    if (actualCash === '' || Number(actualCash) < 0) {
      setMessage({ type: 'error', text: 'Masukkan uang fisik aktual di laci hasil hitungan kasir.' });
      return;
    }

    const diff = Number(actualCash) - Number(activeShift.expected_cash || 0);
    if (diff !== 0) {
      const confirmMsg = `Terdeteksi selisih kas sebesar Rp ${Math.abs(diff).toLocaleString('id-ID')} (${diff > 0 ? 'LEBIH' : 'KURANG'}). Apakah Anda yakin ingin menutup shift dengan selisih ini?`;
      if (!window.confirm(confirmMsg)) {
        return;
      }
    }

    setIsLoading(true);
    setMessage(null);
    try {
      const closed = await posService.closeShift(activeShift.id, Number(actualCash), notes);
      setActiveShift(null);
      setMessage({
        type: 'success',
        text: `Shift #${closed.shift_number} resmi ditutup! Selisih kas: Rp ${closed.cash_difference.toLocaleString(
          'id-ID'
        )}`,
      });
      setTimeout(() => {
        setIsShiftModalOpen(false);
      }, 2500);
    } catch (err: any) {
      setMessage({ type: 'error', text: err.message || 'Gagal menutup shift kasir.' });
    } finally {
      setIsLoading(false);
    }
  };

  const expectedCash = activeShift ? Number(activeShift.expected_cash) : 0;
  const difference = (actualCash === '' ? 0 : Number(actualCash)) - expectedCash;

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4 animate-fade-in">
      <div className="bg-white rounded-2xl shadow-2xl w-full max-w-lg overflow-hidden flex flex-col">
        {/* Header */}
        <div className="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50">
          <div className="flex items-center space-x-2">
            <Clock className="w-5 h-5 text-teal-600" />
            <h3 className="text-base font-bold text-slate-800">Manajemen Shift Kasir</h3>
          </div>
          <button
            onClick={() => setIsShiftModalOpen(false)}
            className="w-8 h-8 rounded-full hover:bg-slate-200 text-slate-400 hover:text-slate-600 flex items-center justify-center transition-colors cursor-pointer"
          >
            <X className="w-4 h-4" />
          </button>
        </div>

        {/* Tab navigation if shift is active */}
        {activeShift && (
          <div className="flex border-b border-slate-200 bg-slate-50 px-6 pt-2">
            <button
              onClick={() => setActiveTab('info')}
              className={`pb-2.5 px-3 text-xs font-bold border-b-2 transition-all cursor-pointer ${
                activeTab === 'info'
                  ? 'border-teal-600 text-teal-700'
                  : 'border-transparent text-slate-500 hover:text-slate-800'
              }`}
            >
              Info Shift
            </button>
            <button
              onClick={() => setActiveTab('movement')}
              className={`pb-2.5 px-3 text-xs font-bold border-b-2 transition-all cursor-pointer ${
                activeTab === 'movement'
                  ? 'border-teal-600 text-teal-700'
                  : 'border-transparent text-slate-500 hover:text-slate-800'
              }`}
            >
              Mutasi Kas
            </button>
            <button
              onClick={() => setActiveTab('close')}
              className={`pb-2.5 px-3 text-xs font-bold border-b-2 transition-all cursor-pointer ${
                activeTab === 'close'
                  ? 'border-rose-600 text-rose-700'
                  : 'border-transparent text-slate-500 hover:text-slate-800'
              }`}
            >
              Tutup Shift
            </button>
          </div>
        )}

        {/* Modal Body */}
        <div className="p-6 space-y-4">
          {message && (
            <div
              className={`p-3 rounded-xl text-xs font-semibold flex items-center space-x-2 ${
                message.type === 'success'
                  ? 'bg-teal-50 text-teal-800 border border-teal-200'
                  : 'bg-rose-50 text-rose-800 border border-rose-200'
              }`}
            >
              {message.type === 'success' ? (
                <CheckCircle className="w-4 h-4 text-teal-600 shrink-0" />
              ) : (
                <AlertTriangle className="w-4 h-4 text-rose-600 shrink-0" />
              )}
              <span>{message.text}</span>
            </div>
          )}

          {/* TAB 1: BUKA SHIFT BARU (JIKA BELUM ADA SHIFT AKTIF) */}
          {activeTab === 'open' && (
            <div className="space-y-4">
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  Laci / Register Kasir
                </label>
                <input
                  type="text"
                  disabled
                  value="Laci Kasir Utama 01 (REG-01)"
                  className="w-full px-3.5 py-2.5 bg-slate-100 border border-slate-200 rounded-xl text-xs font-semibold text-slate-700"
                />
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  Modal Kas Awal di Laci (Opening Cash)
                </label>
                <div className="relative">
                  <span className="absolute inset-y-0 left-0 pl-3.5 flex items-center text-xs font-bold text-slate-400">
                    Rp
                  </span>
                  <FormattedNumberInput
                    value={openingCash === '' ? 0 : Number(openingCash)}
                    min={0}
                    onChange={(val) => setOpeningCash(val)}
                    placeholder="Masukkan jumlah modal kas..."
                    className="w-full pl-10 pr-4 py-2.5 bg-white border border-slate-300 rounded-xl text-sm font-bold text-slate-900 focus:outline-none focus:ring-2 focus:ring-[#0F766E]"
                  />
                </div>
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  Catatan Pembukaan (Opsional)
                </label>
                <textarea
                  rows={2}
                  value={notes}
                  onChange={(e) => setNotes(e.target.value)}
                  placeholder="Misal: Shift Pagi Kasir 01..."
                  className="w-full px-3.5 py-2 bg-white border border-slate-300 rounded-xl text-xs text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0F766E]"
                />
              </div>

              <button
                type="button"
                onClick={handleOpenShift}
                disabled={isLoading || openingCash === '' || Number(openingCash) < 0}
                className="w-full py-3 bg-[#0F766E] hover:bg-[#0D9488] text-white rounded-xl text-xs font-bold shadow-md shadow-teal-900/20 flex items-center justify-center space-x-2 transition-all cursor-pointer disabled:opacity-50"
              >
                {isLoading ? <Loader2 className="w-4 h-4 animate-spin" /> : null}
                <span>Buka Shift Sekarang</span>
              </button>
            </div>
          )}

          {/* TAB 2: INFO SHIFT AKTIF */}
          {activeTab === 'info' && activeShift && (
            <div className="space-y-3 text-xs">
              <div className="p-4 bg-slate-50 border border-slate-200 rounded-xl space-y-2">
                <div className="flex justify-between">
                  <span className="text-slate-500">Nomor Shift:</span>
                  <span className="font-bold text-slate-900">#{activeShift.shift_number}</span>
                </div>
                <div className="flex justify-between">
                  <span className="text-slate-500">Waktu Buka:</span>
                  <span className="font-medium text-slate-700">
                    {new Date(activeShift.opened_at).toLocaleTimeString('id-ID')}
                  </span>
                </div>
                <div className="flex justify-between">
                  <span className="text-slate-500">Modal Kas Awal:</span>
                  <span className="font-bold text-slate-900">
                    Rp {Number(activeShift.opening_cash).toLocaleString('id-ID')}
                  </span>
                </div>
                <div className="flex justify-between">
                  <span className="text-slate-500">Penjualan Kasir:</span>
                  <span className="font-bold text-teal-700">
                    Rp {Number(activeShift.total_sales_amount).toLocaleString('id-ID')}
                  </span>
                </div>
                <div className="pt-2 border-t border-slate-200 flex justify-between font-bold">
                  <span className="text-slate-700">Estimasi Kas di Laci:</span>
                  <span className="text-sm font-extrabold text-slate-900">
                    Rp {Number(activeShift.expected_cash).toLocaleString('id-ID')}
                  </span>
                </div>
              </div>

              <div className="grid grid-cols-2 gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setActiveTab('movement')}
                  className="py-2.5 px-3 bg-slate-100 hover:bg-slate-200 rounded-xl text-slate-800 font-bold text-xs flex items-center justify-center space-x-1 cursor-pointer"
                >
                  <ArrowDownRight className="w-3.5 h-3.5 text-teal-600" />
                  <span>Mutasi Kas</span>
                </button>
                <button
                  type="button"
                  onClick={() => setActiveTab('close')}
                  className="py-2.5 px-3 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded-xl font-bold text-xs flex items-center justify-center space-x-1 cursor-pointer"
                >
                  <Clock className="w-3.5 h-3.5 text-rose-600" />
                  <span>Tutup Shift</span>
                </button>
              </div>
            </div>
          )}

          {/* TAB 3: MUTASI KAS MASUK / KELUAR */}
          {activeTab === 'movement' && activeShift && (
            <div className="space-y-4">
              <div className="grid grid-cols-2 gap-2">
                <button
                  type="button"
                  onClick={() => setMovementType('cash_in')}
                  className={`py-2 px-3 rounded-xl text-xs font-bold border flex items-center justify-center space-x-1 cursor-pointer ${
                    movementType === 'cash_in'
                      ? 'bg-teal-600 text-white border-teal-600'
                      : 'bg-white text-slate-700 border-slate-200'
                  }`}
                >
                  <ArrowUpRight className="w-3.5 h-3.5" />
                  <span>Kas Masuk</span>
                </button>
                <button
                  type="button"
                  onClick={() => setMovementType('cash_out')}
                  className={`py-2 px-3 rounded-xl text-xs font-bold border flex items-center justify-center space-x-1 cursor-pointer ${
                    movementType === 'cash_out'
                      ? 'bg-rose-600 text-white border-rose-600'
                      : 'bg-white text-slate-700 border-slate-200'
                  }`}
                >
                  <ArrowDownRight className="w-3.5 h-3.5" />
                  <span>Kas Keluar</span>
                </button>
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  Nominal Mutasi
                </label>
                <div className="relative">
                  <span className="absolute inset-y-0 left-0 pl-3.5 flex items-center text-xs font-bold text-slate-400">
                    Rp
                  </span>
                  <FormattedNumberInput
                    value={movementAmount === '' ? 0 : Number(movementAmount)}
                    min={0}
                    onChange={(val) => setMovementAmount(val)}
                    placeholder="Contoh: 25.000"
                    className="w-full pl-10 pr-4 py-2.5 bg-white border border-slate-300 rounded-xl text-sm font-bold text-slate-900 focus:outline-none focus:ring-2 focus:ring-[#0F766E]"
                  />
                </div>
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Alasan Mutasi</label>
                <input
                  type="text"
                  value={movementReason}
                  onChange={(e) => setMovementReason(e.target.value)}
                  placeholder="Misal: Beli Kertas Struk / Tambah Modal..."
                  className="w-full px-3.5 py-2.5 bg-white border border-slate-300 rounded-xl text-xs text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0F766E]"
                />
              </div>

              <button
                type="button"
                onClick={handleRecordMovement}
                disabled={isLoading || movementAmount === '' || Number(movementAmount) <= 0 || !movementReason.trim()}
                className="w-full py-2.5 bg-[#0F766E] hover:bg-[#0D9488] text-white rounded-xl text-xs font-bold shadow-md shadow-teal-900/20 transition-colors cursor-pointer disabled:opacity-50"
              >
                {isLoading ? 'Menyimpan...' : 'Simpan Mutasi Kas'}
              </button>
            </div>
          )}

          {/* TAB 4: TUTUP SHIFT & REKONSILIASI KAS */}
          {activeTab === 'close' && activeShift && (
            <div className="space-y-4">
              <div className="p-3 bg-amber-50 border border-amber-200 rounded-xl text-amber-800 text-xs">
                <p className="font-bold">Perhatian Penutupan Shift:</p>
                <p className="mt-0.5">
                  Hitung seluruh uang fisik di laci kasir dan masukkan nominal sebenarnya di bawah.
                </p>
              </div>

              <div className="flex justify-between items-center text-xs">
                <span className="text-slate-600">Estimasi Uang Fisik Sistem:</span>
                <span className="font-bold text-slate-900">
                  Rp {expectedCash.toLocaleString('id-ID')}
                </span>
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  Uang Fisik Aktual di Laci (Dihitung Kasir)
                </label>
                <div className="relative">
                  <span className="absolute inset-y-0 left-0 pl-3.5 flex items-center text-xs font-bold text-slate-400">
                    Rp
                  </span>
                  <FormattedNumberInput
                    value={actualCash === '' ? 0 : Number(actualCash)}
                    min={0}
                    onChange={(val) => setActualCash(val)}
                    placeholder="Hitung uang di laci lalu masukkan di sini..."
                    className="w-full pl-10 pr-4 py-2.5 bg-white border border-slate-300 rounded-xl text-sm font-bold text-slate-900 focus:outline-none focus:ring-2 focus:ring-[#0F766E]"
                  />
                </div>
              </div>

              {/* Live Variance Calculation */}
              <div
                className={`p-3 rounded-xl border flex items-center justify-between text-xs font-bold ${
                  difference === 0
                    ? 'bg-teal-50 border-teal-300 text-teal-800'
                    : 'bg-rose-50 border-rose-300 text-rose-800'
                }`}
              >
                <span>Status Selisih Kas:</span>
                <span>
                  {actualCash === ''
                    ? 'Belum diisi'
                    : difference === 0
                    ? 'SEIMBANG (Rp 0)'
                    : `SELISIH: Rp ${difference.toLocaleString('id-ID')}`}
                </span>
              </div>

              <button
                type="button"
                onClick={handleCloseShift}
                disabled={isLoading || actualCash === ''}
                className="w-full py-3 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-bold shadow-md transition-all cursor-pointer flex items-center justify-center space-x-2 disabled:opacity-50"
              >
                {isLoading ? <Loader2 className="w-4 h-4 animate-spin" /> : null}
                <span>Konfirmasi & Tutup Shift Resmi</span>
              </button>
            </div>
          )}
        </div>
      </div>
    </div>
  );
};
