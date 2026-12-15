import React, { useEffect, useState } from 'react';
import {
  ArrowDownRight,
  ArrowUpRight,
  Clock,
  X,
} from 'lucide-react';
import { ktipenPosService } from '../../../services/api/ktipenPosService';

interface KtipenShiftModalProps {
  isOpen: boolean;
  onClose: () => void;
  branchId: number;
  activeShift: any;
  shiftSummary: any;
  onShiftUpdated: () => Promise<void>;
  onNotify: (type: 'success' | 'error', text: string) => void;
}

const fmtIdr = (n: number | string | null | undefined): string => {
  const v = Number(n ?? 0);
  if (!Number.isFinite(v)) return '0';
  return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Math.round(v));
};

const parseIdrInput = (raw: string): string => {
  const digits = raw.replace(/[^\d]/g, '');
  if (!digits) return '';
  return new Intl.NumberFormat('id-ID').format(Number(digits));
};

const toNum = (formatted: string): number => {
  const digits = formatted.replace(/[^\d]/g, '');
  return digits ? Number(digits) : 0;
};

export const KtipenShiftModal: React.FC<KtipenShiftModalProps> = ({
  isOpen,
  onClose,
  branchId,
  activeShift,
  shiftSummary,
  onShiftUpdated,
  onNotify,
}) => {
  const [tab, setTab] = useState<'info' | 'movement' | 'close'>('info');
  const [openingCash, setOpeningCash] = useState('');
  const [actualCash, setActualCash] = useState('');
  const [shiftNotes, setShiftNotes] = useState('');
  const [movementType, setMovementType] = useState<'cash_in' | 'cash_out'>('cash_out');
  const [movementAmount, setMovementAmount] = useState('');
  const [movementReason, setMovementReason] = useState('');
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    if (isOpen) {
      setTab('info');
      setActualCash('');
      setMovementAmount('');
      setMovementReason('');
    }
  }, [isOpen, activeShift?.id]);

  if (!isOpen) return null;

  const handleOpenShift = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!branchId) return;
    setSaving(true);
    try {
      await ktipenPosService.openShift({
        branch_id: branchId,
        opening_cash: toNum(openingCash),
        notes: shiftNotes.trim() || undefined,
      });
      setOpeningCash('');
      setShiftNotes('');
      onClose();
      onNotify('success', 'Shift kasir berhasil dibuka.');
      await onShiftUpdated();
    } catch (err: any) {
      onNotify('error', err?.response?.data?.detail || err?.response?.data?.message || 'Gagal membuka shift kasir.');
    } finally {
      setSaving(false);
    }
  };

  const handleRecordMovement = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!activeShift?.id) return;
    const amt = toNum(movementAmount);
    if (amt <= 0) {
      onNotify('error', 'Masukkan nominal mutasi kas yang valid.');
      return;
    }
    if (!movementReason.trim()) {
      onNotify('error', 'Alasan mutasi kas wajib diisi.');
      return;
    }
    setSaving(true);
    try {
      await ktipenPosService.recordCashMovement(activeShift.id, {
        type: movementType,
        amount: amt,
        reason: movementReason.trim(),
      });
      setMovementAmount('');
      setMovementReason('');
      setTab('info');
      onNotify(
        'success',
        `Mutasi kas ${movementType === 'cash_in' ? 'masuk' : 'keluar'} Rp ${fmtIdr(amt)} berhasil dicatat.`
      );
      await onShiftUpdated();
    } catch (err: any) {
      onNotify('error', err?.response?.data?.detail || err?.response?.data?.message || 'Gagal mencatat mutasi kas.');
    } finally {
      setSaving(false);
    }
  };

  const handleCloseShift = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!activeShift?.id) return;
    const actual = toNum(actualCash);
    const expected = Number(shiftSummary?.expected_cash ?? activeShift.expected_cash ?? 0);
    const diff = actual - expected;

    if (Math.round(diff) !== 0) {
      const ok = window.confirm(
        `Terdeteksi selisih kas sebesar Rp ${fmtIdr(Math.abs(diff))} (${
          diff > 0 ? 'LEBIH' : 'KURANG'
        }). Lanjutkan tutup shift?`
      );
      if (!ok) return;
    }

    setSaving(true);
    try {
      await ktipenPosService.closeShift(activeShift.id, {
        actual_cash: actual,
        notes: shiftNotes.trim() || undefined,
      });
      setActualCash('');
      setShiftNotes('');
      onClose();
      onNotify('success', 'Shift kasir berhasil ditutup.');
      await onShiftUpdated();
    } catch (err: any) {
      onNotify('error', err?.response?.data?.detail || err?.response?.data?.message || 'Gagal menutup shift kasir.');
    } finally {
      setSaving(false);
    }
  };

  const movements: any[] = Array.isArray(shiftSummary?.movements) ? shiftSummary.movements : [];

  return (
    <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-end sm:items-center justify-center p-0 sm:p-4">
      <div className="bg-white w-full sm:max-w-md rounded-t-2xl sm:rounded-2xl overflow-hidden max-h-[90vh] flex flex-col shadow-2xl">
        <div className="px-4 py-3 border-b border-slate-200 flex items-center justify-between">
          <div className="flex items-center gap-2">
            <Clock className="w-5 h-5 text-teal-600" />
            <h2 className="text-[17px] font-bold text-slate-900">
              {activeShift ? `Shift ${activeShift.shift_number}` : 'Buka Shift Kasir'}
            </h2>
          </div>
          <button type="button" onClick={onClose} className="h-9 w-9 inline-flex items-center justify-center text-slate-500">
            <X className="w-5 h-5" />
          </button>
        </div>

        {!activeShift ? (
          <form onSubmit={handleOpenShift} className="p-4 space-y-3">
            <div>
              <label className="block text-[13px] font-medium text-slate-700 mb-1">Modal Kas Awal (Rp) *</label>
              <input
                type="text"
                inputMode="numeric"
                required
                value={openingCash}
                onChange={(e) => setOpeningCash(parseIdrInput(e.target.value))}
                placeholder="0"
                className="w-full h-11 px-3 rounded-lg border border-slate-300 text-[15px] tabular-nums"
              />
            </div>
            <div>
              <label className="block text-[13px] font-medium text-slate-700 mb-1">Catatan</label>
              <input
                type="text"
                value={shiftNotes}
                onChange={(e) => setShiftNotes(e.target.value)}
                placeholder="Shift pagi / sore"
                className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px]"
              />
            </div>
            <button type="submit" disabled={saving} className="w-full h-11 rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-[14px] font-bold">
              {saving ? 'Membuka...' : 'Buka Shift Sekarang'}
            </button>
          </form>
        ) : (
          <>
            <div className="px-4 pt-3 flex gap-1.5 border-b border-slate-200 bg-slate-50">
              {[
                { id: 'info', label: 'Ringkasan' },
                { id: 'movement', label: 'Mutasi Kas' },
                { id: 'close', label: 'Tutup Shift' },
              ].map((t) => (
                <button
                  key={t.id}
                  type="button"
                  onClick={() => setTab(t.id as any)}
                  className={`px-3 py-2 text-[12px] font-bold rounded-t-lg border-b-2 transition ${
                    tab === t.id
                      ? 'border-teal-600 text-teal-700 bg-white'
                      : 'border-transparent text-slate-500 hover:text-slate-800'
                  }`}
                >
                  {t.label}
                </button>
              ))}
            </div>

            {tab === 'info' && (
              <div className="p-4 space-y-3 overflow-y-auto">
                <div className="p-3 rounded-xl bg-slate-50 border border-slate-200 space-y-1.5 text-[13px] tabular-nums">
                  <div className="flex justify-between"><span>Transaksi</span><strong>{shiftSummary?.transaction_count ?? 0}</strong></div>
                  <div className="flex justify-between"><span>Modal Awal</span><span>Rp {fmtIdr(shiftSummary?.opening_cash ?? activeShift.opening_cash)}</span></div>
                  <div className="flex justify-between"><span>Penjualan Tunai</span><span>Rp {fmtIdr(shiftSummary?.cash_sales ?? 0)}</span></div>
                  <div className="flex justify-between"><span>Penjualan Non-Tunai</span><span>Rp {fmtIdr(shiftSummary?.non_cash_sales ?? 0)}</span></div>
                  <div className="flex justify-between text-emerald-700"><span>Kas Masuk</span><span>+ Rp {fmtIdr(shiftSummary?.cash_in ?? 0)}</span></div>
                  <div className="flex justify-between text-rose-700"><span>Kas Keluar</span><span>- Rp {fmtIdr(shiftSummary?.cash_out ?? 0)}</span></div>
                  {Number(shiftSummary?.cash_refunds ?? 0) > 0 && (
                    <div className="flex justify-between text-rose-700"><span>Retur Tunai</span><span>- Rp {fmtIdr(shiftSummary?.cash_refunds ?? 0)}</span></div>
                  )}
                  <div className="flex justify-between pt-1.5 border-t border-slate-200 font-bold text-teal-700 text-[14px]">
                    <span>Kas Seharusnya di Laci</span>
                    <span>Rp {fmtIdr(shiftSummary?.expected_cash ?? activeShift.expected_cash)}</span>
                  </div>
                </div>

                {movements.length > 0 && (
                  <div className="space-y-1.5">
                    <div className="text-[12px] font-bold text-slate-700">Riwayat Mutasi Kas</div>
                    <div className="divide-y divide-slate-100 border border-slate-200 rounded-xl max-h-40 overflow-y-auto">
                      {movements.map((m) => (
                        <div key={m.id} className="px-3 py-2 flex items-center justify-between text-[12px]">
                          <div className="flex items-center gap-2 min-w-0">
                            {m.type === 'cash_in' ? (
                              <ArrowDownRight className="w-4 h-4 text-emerald-600 shrink-0" />
                            ) : (
                              <ArrowUpRight className="w-4 h-4 text-rose-600 shrink-0" />
                            )}
                            <span className="truncate text-slate-700">{m.reason}</span>
                          </div>
                          <span className={`font-bold tabular-nums shrink-0 ${m.type === 'cash_in' ? 'text-emerald-700' : 'text-rose-700'}`}>
                            {m.type === 'cash_in' ? '+' : '-'}Rp {fmtIdr(m.amount)}
                          </span>
                        </div>
                      ))}
                    </div>
                  </div>
                )}
              </div>
            )}

            {tab === 'movement' && (
              <form onSubmit={handleRecordMovement} className="p-4 space-y-3">
                <div className="grid grid-cols-2 gap-2">
                  <button
                    type="button"
                    onClick={() => setMovementType('cash_in')}
                    className={`h-10 rounded-xl border text-[13px] font-bold inline-flex items-center justify-center gap-1.5 ${
                      movementType === 'cash_in'
                        ? 'bg-emerald-50 border-emerald-500 text-emerald-800'
                        : 'bg-white border-slate-200 text-slate-600'
                    }`}
                  >
                    <ArrowDownRight className="w-4 h-4" /> Kas Masuk
                  </button>
                  <button
                    type="button"
                    onClick={() => setMovementType('cash_out')}
                    className={`h-10 rounded-xl border text-[13px] font-bold inline-flex items-center justify-center gap-1.5 ${
                      movementType === 'cash_out'
                        ? 'bg-rose-50 border-rose-500 text-rose-800'
                        : 'bg-white border-slate-200 text-slate-600'
                    }`}
                  >
                    <ArrowUpRight className="w-4 h-4" /> Kas Keluar
                  </button>
                </div>
                <div>
                  <label className="block text-[13px] font-medium text-slate-700 mb-1">Nominal (Rp) *</label>
                  <input
                    type="text"
                    inputMode="numeric"
                    required
                    value={movementAmount}
                    onChange={(e) => setMovementAmount(parseIdrInput(e.target.value))}
                    placeholder="50.000"
                    className="w-full h-11 px-3 rounded-lg border border-slate-300 text-[15px] tabular-nums"
                  />
                </div>
                <div>
                  <label className="block text-[13px] font-medium text-slate-700 mb-1">Alasan / Keperluan *</label>
                  <input
                    type="text"
                    required
                    value={movementReason}
                    onChange={(e) => setMovementReason(e.target.value)}
                    placeholder="Contoh: Beli plastik kemasan / tambah uang receh"
                    className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px]"
                  />
                </div>
                <button type="submit" disabled={saving} className="w-full h-11 rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-[14px] font-bold">
                  {saving ? 'Menyimpan...' : 'Simpan Mutasi Kas'}
                </button>
              </form>
            )}

            {tab === 'close' && (
              <form onSubmit={handleCloseShift} className="p-4 space-y-3 overflow-y-auto">
                <div className="p-3 rounded-xl bg-slate-50 border border-slate-200 flex justify-between text-[13px] font-bold text-teal-800 tabular-nums">
                  <span>Kas Seharusnya</span>
                  <span>Rp {fmtIdr(shiftSummary?.expected_cash ?? activeShift.expected_cash)}</span>
                </div>
                <div>
                  <label className="block text-[13px] font-medium text-slate-700 mb-1">Uang Fisik di Laci (Rp) *</label>
                  <input
                    type="text"
                    inputMode="numeric"
                    required
                    value={actualCash}
                    onChange={(e) => setActualCash(parseIdrInput(e.target.value))}
                    placeholder="Hitung fisik kas"
                    className="w-full h-11 px-3 rounded-lg border border-slate-300 text-[15px] tabular-nums"
                  />
                </div>
                <div>
                  <label className="block text-[13px] font-medium text-slate-700 mb-1">Catatan Penutupan</label>
                  <input
                    type="text"
                    value={shiftNotes}
                    onChange={(e) => setShiftNotes(e.target.value)}
                    placeholder="Opsional"
                    className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[14px]"
                  />
                </div>
                <button type="submit" disabled={saving} className="w-full h-11 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-[14px] font-bold">
                  {saving ? 'Menutup...' : 'Tutup Shift & Rekonsiliasi'}
                </button>
              </form>
            )}
          </>
        )}
      </div>
    </div>
  );
};
