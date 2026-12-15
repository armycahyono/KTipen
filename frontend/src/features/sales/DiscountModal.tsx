import React, { useState } from 'react';
import { usePosStore } from '../../stores/usePosStore';
import { useExperience } from '../../hooks/useExperience';
import { posService } from '../../services/api/posService';
import { FormattedNumberInput } from '../../components/common/FormattedNumberInput';
import { Percent, DollarSign, X, Check, ShieldAlert, KeyRound, CheckCircle2 } from 'lucide-react';

interface DiscountModalProps {
  isOpen: boolean;
  onClose: () => void;
}

export const DiscountModal: React.FC<DiscountModalProps> = ({ isOpen, onClose }) => {
  const { getSubtotal, applyOrderDiscount, setApprovalRequestNumber } = usePosStore();
  const { hasFeature } = useExperience();
  const canDiscountApproval = hasFeature('pos.discount_approval');
  const subtotal = getSubtotal();

  const [mode, setMode] = useState<'nominal' | 'percent'>('nominal');
  const [value, setValue] = useState<string>('');
  const [isPinRequired, setIsPinRequired] = useState(false);
  const [pin, setPin] = useState('');
  const [approvalMessage, setApprovalMessage] = useState('');
  const [errorMessage, setErrorMessage] = useState<string | null>(null);
  const [isLoading, setIsLoading] = useState(false);

  if (!isOpen) return null;

  const handleResetAndClose = () => {
    setIsPinRequired(false);
    setPin('');
    setErrorMessage(null);
    onClose();
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    const num = parseFloat(value) || 0;
    if (num <= 0) {
      setApprovalRequestNumber(null);
      applyOrderDiscount(0);
      handleResetAndClose();
      return;
    }

    let calculatedDiscount = num;
    if (mode === 'percent') {
      calculatedDiscount = Math.round((subtotal * Math.min(100, num)) / 100);
    }

    // Cek apakah melebihi ambang batas wewenang kasir (> 15% atau > Rp 50.000) hanya jika fitur pos.discount_approval aktif
    const requiresApproval =
      canDiscountApproval &&
      ((mode === 'percent' && num > 15) || (mode === 'nominal' && num > 50000));

    if (requiresApproval && !isPinRequired) {
      setIsPinRequired(true);
      setApprovalMessage(
        mode === 'percent'
          ? `Diskon ${num}% melebihi batas kewenangan kasir (Maks: 15%). Diperlukan otorisasi PIN Supervisor.`
          : `Diskon Rp ${num.toLocaleString('id-ID')} melebihi batas kewenangan kasir (Maks: Rp 50.000). Diperlukan otorisasi PIN Supervisor.`
      );
      return;
    }

    // Jika membutuhkan PIN supervisor, verifikasi PIN (hanya bila pos.discount_approval aktif)
    if (canDiscountApproval && isPinRequired) {
      setIsLoading(true);
      setErrorMessage(null);
      try {
        const auth = await posService.authorizeSupervisorPin({
          pin,
          discount_type: mode === 'nominal' ? 'amount' : 'percent',
          discount_value: num,
          reason: 'Diskon disetujui via PIN Supervisor di POS',
        });

        if (auth && auth.authorized) {
          setApprovalRequestNumber(auth.approval_request_number || null);
          applyOrderDiscount(calculatedDiscount);
          handleResetAndClose();
        } else {
          setErrorMessage('PIN Supervisor salah. Silakan coba lagi.');
        }
      } catch (err: any) {
        setErrorMessage(err.response?.data?.message || err.message || 'Otorisasi PIN gagal.');
      } finally {
        setIsLoading(false);
      }
      return;
    }

    setApprovalRequestNumber(null);
    applyOrderDiscount(calculatedDiscount);
    handleResetAndClose();
  };

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4 animate-fade-in">
      <div className="bg-white rounded-3xl shadow-2xl max-w-sm w-full overflow-hidden border border-slate-100">
        {/* Header */}
        <div className="p-5 border-b border-slate-100 flex items-center justify-between bg-slate-50">
          <div className="flex items-center space-x-2">
            <div className={`w-8 h-8 rounded-xl flex items-center justify-center font-bold ${
              isPinRequired ? 'bg-rose-500/10 text-rose-600' : 'bg-amber-500/10 text-amber-600'
            }`}>
              {isPinRequired ? <ShieldAlert className="w-4 h-4" /> : <Percent className="w-4 h-4" />}
            </div>
            <h3 className="text-base font-black text-slate-900">
              {isPinRequired ? 'Otorisasi Supervisor' : 'Diskon Transaksi (F4)'}
            </h3>
          </div>
          <button onClick={handleResetAndClose} className="p-1 text-slate-400 hover:text-slate-600 cursor-pointer">
            <X className="w-5 h-5" />
          </button>
        </div>

        <form onSubmit={handleSubmit} className="p-5 space-y-4">
          <div className="text-xs text-slate-500 flex justify-between font-medium">
            <span>Subtotal Belanja:</span>
            <span className="font-bold text-slate-900 tabular-nums">Rp {subtotal.toLocaleString('id-ID')}</span>
          </div>

          {!isPinRequired ? (
            <>
              <div className="grid grid-cols-2 gap-2">
                <button
                  type="button"
                  onClick={() => setMode('nominal')}
                  className={`py-2 px-3 text-xs font-bold rounded-xl border flex items-center justify-center space-x-1.5 transition-all cursor-pointer ${
                    mode === 'nominal'
                      ? 'bg-teal-50 border-[#0D9488] text-teal-900 shadow-xs'
                      : 'border-slate-200 text-slate-600 hover:bg-slate-50'
                  }`}
                >
                  <DollarSign className="w-3.5 h-3.5" />
                  <span>Rupiah (Rp)</span>
                </button>
                <button
                  type="button"
                  onClick={() => setMode('percent')}
                  className={`py-2 px-3 text-xs font-bold rounded-xl border flex items-center justify-center space-x-1.5 transition-all cursor-pointer ${
                    mode === 'percent'
                      ? 'bg-teal-50 border-[#0D9488] text-teal-900 shadow-xs'
                      : 'border-slate-200 text-slate-600 hover:bg-slate-50'
                  }`}
                >
                  <Percent className="w-3.5 h-3.5" />
                  <span>Persen (%)</span>
                </button>
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  {mode === 'nominal' ? 'Jumlah Potongan (Rp)' : 'Persentase Diskon (%)'}
                </label>
                {mode === 'nominal' ? (
                  <FormattedNumberInput
                    value={Number(value) || 0}
                    onChange={(val) => setValue(val > 0 ? String(val) : '')}
                    min={0}
                    placeholder="Contoh: 15.000"
                    className="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-sm font-bold focus:ring-2 focus:ring-[#0D9488] outline-none tabular-nums"
                    autoFocus
                  />
                ) : (
                  <input
                    type="number"
                    value={value}
                    onChange={(e) => setValue(e.target.value)}
                    placeholder="Contoh: 10"
                    className="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-sm font-bold focus:ring-2 focus:ring-[#0D9488] outline-none tabular-nums"
                    autoFocus
                  />
                )}
                <p className="text-[10px] text-slate-400 mt-1">Diskon &gt; 15% atau &gt; Rp 50.000 wajib otorisasi supervisor.</p>
              </div>
            </>
          ) : (
            /* PIN Supervisor Form */
            <div className="space-y-3">
              <div className="p-3 bg-rose-50 border border-rose-200 rounded-2xl text-[11px] text-rose-800 font-medium">
                <span className="font-bold block mb-0.5">⚠️ Butuh Persetujuan Khusus:</span>
                {approvalMessage}
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1 flex items-center space-x-1">
                  <KeyRound className="w-3.5 h-3.5 text-[#0F766E]" />
                  <span>Masukkan PIN / Password Supervisor:</span>
                </label>
                <input
                  type="password"
                  required
                  value={pin}
                  onChange={(e) => setPin(e.target.value)}
                  placeholder="PIN atau password supervisor"
                  className="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-center text-sm font-bold focus:ring-2 focus:ring-rose-500 outline-none"
                  autoFocus
                />
              </div>

              {errorMessage && (
                <div className="text-[11px] text-rose-600 font-bold text-center">
                  {errorMessage}
                </div>
              )}
            </div>
          )}

          <div className="flex space-x-2 pt-2">
            <button
              type="button"
              onClick={isPinRequired ? () => setIsPinRequired(false) : handleResetAndClose}
              className="w-1/2 py-2.5 border border-slate-200 hover:bg-slate-50 text-slate-700 rounded-xl text-xs font-bold transition-colors cursor-pointer"
            >
              {isPinRequired ? 'Ubah Diskon' : 'Batal'}
            </button>
            <button
              type="submit"
              disabled={isLoading}
              className={`w-1/2 py-2.5 rounded-xl text-xs font-bold text-white shadow-md flex items-center justify-center space-x-1 transition-all cursor-pointer ${
                isPinRequired
                  ? 'bg-rose-600 hover:bg-rose-700 shadow-rose-900/20'
                  : 'bg-[#0F766E] hover:bg-[#0D9488] shadow-teal-900/20'
              }`}
            >
              <Check className="w-3.5 h-3.5" />
              <span>{isLoading ? 'Memverifikasi...' : isPinRequired ? 'Setujui Diskon' : 'Terapkan Diskon'}</span>
            </button>
          </div>
        </form>
      </div>
    </div>
  );
};
