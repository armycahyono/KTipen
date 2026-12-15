import React, { useState, useEffect } from 'react';
import {
  X,
  Send,
  MessageSquare,
  Mail,
  CheckCircle2,
  Calendar,
  Building2,
  Copy,
  Check,
  AlertCircle,
  Smartphone,
} from 'lucide-react';
import { dashboardService } from '../../services/api/dashboardService';

interface DailySummaryModalProps {
  isOpen: boolean;
  onClose: () => void;
  defaultDate?: string;
}

export const DailySummaryModal: React.FC<DailySummaryModalProps> = ({
  isOpen,
  onClose,
  defaultDate,
}) => {
  const [date, setDate] = useState<string>(defaultDate || new Date().toISOString().slice(0, 10));
  const [channel, setChannel] = useState<'all' | 'whatsapp' | 'email'>('all');
  const [customTarget, setCustomTarget] = useState<string>('');
  const [summaryData, setSummaryData] = useState<any | null>(null);
  const [isLoadingPreview, setIsLoadingPreview] = useState(false);
  const [isSending, setIsSending] = useState(false);
  const [isCopied, setIsCopied] = useState(false);
  const [statusMessage, setStatusMessage] = useState<string | null>(null);

  useEffect(() => {
    if (isOpen) {
      loadPreview();
    }
  }, [isOpen, date]);

  const loadPreview = async () => {
    setIsLoadingPreview(true);
    try {
      const data = await dashboardService.getDailySummaryPreview(date);
      setSummaryData(data);
    } catch (err: any) {
      console.warn('Gagal memuat preview rekap:', err);
    } finally {
      setIsLoadingPreview(false);
    }
  };

  const handleCopyText = () => {
    if (summaryData?.whatsapp_message) {
      navigator.clipboard.writeText(summaryData.whatsapp_message);
      setIsCopied(true);
      setTimeout(() => setIsCopied(false), 2000);
    }
  };

  const handleSend = async () => {
    setIsSending(true);
    setStatusMessage(null);
    try {
      const res = await dashboardService.sendDailySummary({
        date,
        channel,
        target: customTarget.trim() || undefined,
      });

      setStatusMessage(res.message || 'Ringkasan eksekutif harian berhasil dikirimkan!');
      setTimeout(() => {
        onClose();
        setStatusMessage(null);
      }, 2500);
    } catch (err: any) {
      alert(err.message || 'Gagal mengirimkan ringkasan harian');
    } finally {
      setIsSending(false);
    }
  };

  if (!isOpen) return null;

  return (
    <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
      <div className="bg-white rounded-3xl shadow-2xl max-w-2xl w-full max-h-[92vh] flex flex-col overflow-hidden border border-slate-100 animate-scale-in">
        {/* Header */}
        <div className="bg-gradient-to-r from-emerald-800 to-teal-700 p-5 text-white flex items-center justify-between shrink-0">
          <div className="flex items-center space-x-3">
            <div className="p-2.5 bg-white/10 rounded-2xl">
              <Send className="w-5 h-5 text-emerald-200" />
            </div>
            <div>
              <h3 className="text-base font-black tracking-tight flex items-center space-x-2">
                <span>Kirim Ringkasan Eksekutif Harian</span>
                <span className="text-[10px] bg-white/20 text-white px-2 py-0.5 rounded-full font-bold">
                  Otomasi Tutup Toko
                </span>
              </h3>
              <p className="text-xs text-emerald-100 mt-0.5">
                Kirim rekap omzet, laba kotor, dan kas riil harian ke nomor WhatsApp atau Email Owner.
              </p>
            </div>
          </div>
          <button
            onClick={onClose}
            className="p-1.5 rounded-full hover:bg-white/20 transition-colors text-white"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        {/* Body */}
        <div className="p-6 overflow-y-auto space-y-4 flex-1">
          {statusMessage && (
            <div className="p-3 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl text-xs font-bold flex items-center space-x-2">
              <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
              <span>{statusMessage}</span>
            </div>
          )}

          {/* Configuration Grid */}
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1 flex items-center space-x-1">
                <Calendar className="w-3.5 h-3.5 text-slate-400" />
                <span>Tanggal Rekap</span>
              </label>
              <input
                type="date"
                value={date}
                onChange={(e) => setDate(e.target.value)}
                className="w-full text-xs p-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 font-bold"
              />
            </div>

            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">Kanal Pengiriman</label>
              <div className="grid grid-cols-3 gap-1.5 bg-slate-100 p-1 rounded-xl">
                <button
                  type="button"
                  onClick={() => setChannel('all')}
                  className={`py-1.5 text-xs font-bold rounded-lg transition-all ${
                    channel === 'all'
                      ? 'bg-white text-emerald-900 shadow-xs'
                      : 'text-slate-600 hover:text-slate-900'
                  }`}
                >
                  Semua
                </button>
                <button
                  type="button"
                  onClick={() => setChannel('whatsapp')}
                  className={`py-1.5 text-xs font-bold rounded-lg transition-all flex items-center justify-center space-x-1 ${
                    channel === 'whatsapp'
                      ? 'bg-emerald-600 text-white shadow-xs'
                      : 'text-slate-600 hover:text-slate-900'
                  }`}
                >
                  <MessageSquare className="w-3 h-3" />
                  <span>WhatsApp</span>
                </button>
                <button
                  type="button"
                  onClick={() => setChannel('email')}
                  className={`py-1.5 text-xs font-bold rounded-lg transition-all flex items-center justify-center space-x-1 ${
                    channel === 'email'
                      ? 'bg-blue-600 text-white shadow-xs'
                      : 'text-slate-600 hover:text-slate-900'
                  }`}
                >
                  <Mail className="w-3 h-3" />
                  <span>Email</span>
                </button>
              </div>
            </div>
          </div>

          <div>
            <label className="block text-xs font-bold text-slate-700 mb-1">
              Nomor WhatsApp / Email Tujuan (Opsional)
            </label>
            <input
              type="text"
              value={customTarget}
              onChange={(e) => setCustomTarget(e.target.value)}
              placeholder="Kosongkan untuk mengirim ke kontak resmi Owner di profil toko"
              className="w-full text-xs p-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500"
            />
            <p className="text-[10px] text-slate-400 mt-1">
              Nomor WA dapat berupa format internasional (misal: 08123456789 atau +628123456789).
            </p>
          </div>

          {/* WhatsApp Text Preview Card */}
          <div className="pt-1">
            <div className="flex items-center justify-between mb-1.5">
              <span className="text-xs font-bold text-slate-700 flex items-center space-x-1.5">
                <Smartphone className="w-3.5 h-3.5 text-emerald-600" />
                <span>Pratinjau Pesan Ringkasan:</span>
              </span>
              <button
                type="button"
                onClick={handleCopyText}
                className="text-[11px] font-bold text-emerald-700 hover:text-emerald-900 flex items-center space-x-1"
              >
                {isCopied ? <Check className="w-3 h-3 text-emerald-600" /> : <Copy className="w-3 h-3" />}
                <span>{isCopied ? 'Tersalin!' : 'Salin Teks'}</span>
              </button>
            </div>

            <div className="bg-slate-900 text-emerald-300 font-mono text-xs p-4 rounded-2xl overflow-x-auto whitespace-pre-wrap max-h-56 border border-slate-800 leading-relaxed shadow-inner">
              {isLoadingPreview
                ? 'Sedang menyusun dan menghitung data rekapitulasi harian...'
                : summaryData?.whatsapp_message || 'Data rekap tidak tersedia.'}
            </div>
          </div>

          {/* Scheduled Note */}
          <div className="p-3 bg-teal-50 border border-teal-200 rounded-xl text-[11px] text-teal-800 flex items-center space-x-2">
            <CheckCircle2 className="w-4 h-4 text-teal-600 shrink-0" />
            <span>
              <strong>Otomasi Terjadwal:</strong> Laporan ini juga otomatis dieksekusi setiap malam pukul <strong>23:55 WIB</strong> via scheduler latar belakang SalamPOS.
            </span>
          </div>
        </div>

        {/* Footer */}
        <div className="bg-slate-50 p-4 px-6 border-t border-slate-200 flex items-center justify-end space-x-3 shrink-0">
          <button
            onClick={onClose}
            className="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-200 transition-colors"
          >
            Tutup
          </button>
          <button
            onClick={handleSend}
            disabled={isSending || isLoadingPreview}
            className="px-5 py-2.5 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 transition-colors shadow-sm flex items-center space-x-1.5"
          >
            <Send className="w-4 h-4" />
            <span>{isSending ? 'Mengirim...' : 'Kirim Sekarang'}</span>
          </button>
        </div>
      </div>
    </div>
  );
};
