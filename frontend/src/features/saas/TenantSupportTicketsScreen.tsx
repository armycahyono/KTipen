import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { apiClient } from '../../services/api/apiClient';
import {
  LifeBuoy,
  Plus,
  RefreshCw,
  Clock,
  CheckCircle2,
  AlertCircle,
  MessageSquareText,
  X,
  Send,
} from 'lucide-react';

interface TenantTicket {
  id: number;
  ticket_code: string;
  subject: string;
  description: string;
  priority: 'low' | 'normal' | 'high';
  status: 'open' | 'in_progress' | 'resolved';
  assigned_to_name: string;
  creator_name: string;
  follow_up_note: string;
  created_at: string;
}

const PRIORITY_BADGE: Record<TenantTicket['priority'], { label: string; cls: string }> = {
  low: { label: 'Rendah', cls: 'bg-slate-100 text-slate-700 border-slate-200' },
  normal: { label: 'Normal', cls: 'bg-sky-50 text-sky-700 border-sky-200' },
  high: { label: 'Tinggi / Mendesak', cls: 'bg-rose-50 text-rose-700 border-rose-200' },
};

const STATUS_BADGE: Record<TenantTicket['status'], { label: string; cls: string }> = {
  open: { label: 'Menunggu Respon', cls: 'bg-amber-50 text-amber-800 border-amber-200' },
  in_progress: { label: 'Sedang Diproses', cls: 'bg-indigo-50 text-indigo-800 border-indigo-200' },
  resolved: { label: 'Selesai', cls: 'bg-emerald-50 text-emerald-800 border-emerald-200' },
};

export const TenantSupportTicketsScreen: React.FC = () => {
  const [tickets, setTickets] = useState<TenantTicket[]>([]);
  const [loading, setLoading] = useState<boolean>(true);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);
  const [toast, setToast] = useState<{ type: 'success' | 'error'; text: string } | null>(null);

  const [showCreateModal, setShowCreateModal] = useState<boolean>(false);
  const [subject, setSubject] = useState<string>('');
  const [priority, setPriority] = useState<'low' | 'normal' | 'high'>('normal');
  const [description, setDescription] = useState<string>('');
  const [submitting, setSubmitting] = useState<boolean>(false);

  const showToast = (type: 'success' | 'error', text: string) => {
    setToast({ type, text });
    window.setTimeout(() => setToast(null), 4000);
  };

  const fetchTickets = useCallback(async () => {
    setLoading(true);
    setErrorMsg(null);
    try {
      const res: any = await apiClient.get('/saas/support-tickets');
      const list = Array.isArray(res?.data) ? res.data : Array.isArray(res?.data?.data) ? res.data.data : [];
      setTickets(list);
    } catch (err: any) {
      setErrorMsg(err?.response?.data?.message || 'Gagal memuat daftar tiket bantuan.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    fetchTickets();
  }, [fetchTickets]);

  const counts = useMemo(() => {
    return {
      open: tickets.filter((t) => t.status === 'open').length,
      in_progress: tickets.filter((t) => t.status === 'in_progress').length,
      resolved: tickets.filter((t) => t.status === 'resolved').length,
    };
  }, [tickets]);

  const handleSubmitTicket = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!subject.trim() || !description.trim()) {
      showToast('error', 'Judul dan detail kendala wajib diisi.');
      return;
    }

    setSubmitting(true);
    try {
      const res: any = await apiClient.post('/saas/support-tickets', {
        subject: subject.trim(),
        priority,
        description: description.trim(),
      });
      const code = res?.data?.ticket_code || '';
      setShowCreateModal(false);
      setSubject('');
      setPriority('normal');
      setDescription('');
      showToast('success', `Tiket bantuan ${code} berhasil dikirim ke Tim Support KTipen.`);
      await fetchTickets();
    } catch (err: any) {
      showToast('error', err?.response?.data?.message || 'Gagal mengirim tiket bantuan.');
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div className="flex-1 bg-slate-50 p-4 sm:p-6 lg:p-8 overflow-y-auto font-['Plus_Jakarta_Sans']">
      <div className="max-w-6xl mx-auto space-y-6">
        {toast && (
          <div
            className={`fixed bottom-5 right-5 z-50 flex items-center gap-2.5 px-4 py-3 rounded-xl shadow-lg border text-sm font-medium ${
              toast.type === 'success'
                ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
                : 'bg-rose-50 border-rose-200 text-rose-800'
            }`}
          >
            {toast.type === 'success' ? (
              <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
            ) : (
              <AlertCircle className="w-4 h-4 text-rose-600 shrink-0" />
            )}
            <span>{toast.text}</span>
          </div>
        )}

        {/* Header */}
        <div className="bg-white p-5 rounded-3xl border border-slate-200 shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
          <div className="flex items-start gap-3.5">
            <div className="w-11 h-11 rounded-2xl bg-teal-600 text-white flex items-center justify-center shrink-0 shadow-xs">
              <LifeBuoy className="w-5 h-5" />
            </div>
            <div>
              <h2 className="text-xl font-black text-slate-900 tracking-tight">Bantuan & Tiket Support</h2>
              <p className="text-xs sm:text-sm text-slate-500 mt-0.5">
                Laporkan kendala teknis, printer, pembayaran, atau ajukan pertanyaan ke tim support SalamPOS.
              </p>
            </div>
          </div>

          <div className="flex items-center gap-2.5">
            <button
              type="button"
              onClick={fetchTickets}
              disabled={loading}
              className="p-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 transition-colors"
              title="Muat ulang"
            >
              <RefreshCw className={`w-4 h-4 ${loading ? 'animate-spin text-teal-600' : ''}`} />
            </button>
            <button
              type="button"
              onClick={() => setShowCreateModal(true)}
              className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-xs font-bold shadow-xs transition-colors"
            >
              <Plus className="w-4 h-4" />
              Buat Tiket Baru
            </button>
          </div>
        </div>

        {/* Status Summary Cards */}
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <div className="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs flex items-center justify-between">
            <div>
              <p className="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Menunggu Respon</p>
              <p className="text-2xl font-black text-amber-600 mt-1 tabular-nums">
                {counts.open.toLocaleString('id-ID')}
              </p>
            </div>
            <span className="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center">
              <Clock className="w-5 h-5" />
            </span>
          </div>

          <div className="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs flex items-center justify-between">
            <div>
              <p className="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Sedang Diproses</p>
              <p className="text-2xl font-black text-indigo-600 mt-1 tabular-nums">
                {counts.in_progress.toLocaleString('id-ID')}
              </p>
            </div>
            <span className="w-10 h-10 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center">
              <MessageSquareText className="w-5 h-5" />
            </span>
          </div>

          <div className="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs flex items-center justify-between">
            <div>
              <p className="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Selesai Ditangani</p>
              <p className="text-2xl font-black text-emerald-600 mt-1 tabular-nums">
                {counts.resolved.toLocaleString('id-ID')}
              </p>
            </div>
            <span className="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
              <CheckCircle2 className="w-5 h-5" />
            </span>
          </div>
        </div>

        {errorMsg && (
          <div className="bg-rose-50 border border-rose-200 text-rose-700 px-4 py-3 rounded-xl text-xs font-medium">
            {errorMsg}
          </div>
        )}

        {/* Ticket List */}
        <div className="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
          <div className="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
            <h3 className="text-sm font-black text-slate-900">Riwayat Tiket Bantuan Toko</h3>
            <span className="text-xs text-slate-500 font-semibold tabular-nums">
              {tickets.length.toLocaleString('id-ID')} tiket
            </span>
          </div>

          {loading ? (
            <div className="p-10 text-center text-xs text-slate-400">Memuat tiket bantuan...</div>
          ) : tickets.length === 0 ? (
            <div className="p-12 text-center space-y-3">
              <div className="w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mx-auto">
                <LifeBuoy className="w-6 h-6" />
              </div>
              <p className="text-sm font-bold text-slate-700">Belum ada tiket bantuan</p>
              <p className="text-xs text-slate-500 max-w-md mx-auto">
                Jika Anda mengalami kendala operasional atau butuh bantuan teknis, klik tombol{' '}
                <strong>Buat Tiket Baru</strong> di kanan atas.
              </p>
            </div>
          ) : (
            <div className="divide-y divide-slate-100">
              {tickets.map((t) => {
                const pBadge = PRIORITY_BADGE[t.priority] || PRIORITY_BADGE.normal;
                const sBadge = STATUS_BADGE[t.status] || STATUS_BADGE.open;
                return (
                  <div key={t.id} className="p-5 hover:bg-slate-50/60 transition-colors space-y-2.5">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                      <div className="flex flex-wrap items-center gap-2">
                        <span className="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 font-mono text-[11px] font-bold">
                          {t.ticket_code}
                        </span>
                        <span className={`px-2.5 py-0.5 rounded-full text-[11px] font-bold border ${sBadge.cls}`}>
                          {sBadge.label}
                        </span>
                        <span className={`px-2.5 py-0.5 rounded-full text-[11px] font-semibold border ${pBadge.cls}`}>
                          Prioritas: {pBadge.label}
                        </span>
                      </div>
                      <span className="text-[11px] text-slate-400 tabular-nums">
                        {t.created_at ? new Date(t.created_at).toLocaleString('id-ID') : '-'}
                      </span>
                    </div>

                    <div>
                      <h4 className="text-sm font-bold text-slate-900">{t.subject}</h4>
                      <p className="text-xs text-slate-600 mt-1 whitespace-pre-line">{t.description}</p>
                    </div>

                    <div className="flex flex-wrap items-center justify-between gap-2 pt-1 text-[11px] text-slate-500">
                      <span>Dibuat oleh: {t.creator_name}</span>
                      <span>PIC Support: {t.assigned_to_name}</span>
                    </div>

                    {t.follow_up_note && (
                      <div className="p-3 rounded-xl bg-teal-50/70 border border-teal-200 text-xs text-teal-900">
                        <span className="font-bold block text-[11px] text-teal-700 mb-0.5">
                          Catatan Penanganan Tim Support:
                        </span>
                        {t.follow_up_note}
                      </div>
                    )}
                  </div>
                );
              })}
            </div>
          )}
        </div>
      </div>

      {/* Modal Buat Tiket Baru */}
      {showCreateModal && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl border border-slate-200 shadow-xl w-full max-w-lg overflow-hidden">
            <div className="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
              <h3 className="text-base font-bold text-slate-900 flex items-center gap-2">
                <LifeBuoy className="w-4 h-4 text-teal-600" />
                Buat Tiket Bantuan Baru
              </h3>
              <button
                type="button"
                onClick={() => setShowCreateModal(false)}
                className="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            <form onSubmit={handleSubmitTicket} className="p-5 space-y-4 text-xs">
              <div>
                <label className="block font-bold text-slate-700 mb-1">Judul Kendala / Pertanyaan</label>
                <input
                  type="text"
                  value={subject}
                  onChange={(e) => setSubject(e.target.value)}
                  maxLength={150}
                  placeholder="Contoh: Printer kasir tidak mencetak struk otomatis"
                  className="w-full px-3 py-2 rounded-xl border border-slate-300 focus:outline-none focus:ring-2 focus:ring-teal-500"
                  required
                />
              </div>

              <div>
                <label className="block font-bold text-slate-700 mb-1">Tingkat Prioritas</label>
                <select
                  value={priority}
                  onChange={(e) => setPriority(e.target.value as 'low' | 'normal' | 'high')}
                  className="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white focus:outline-none focus:ring-2 focus:ring-teal-500"
                >
                  <option value="low">Rendah (Pertanyaan umum / saran fitur)</option>
                  <option value="normal">Normal (Kendala operasional ringan)</option>
                  <option value="high">Tinggi / Mendesak (Mengganggu transaksi kasir)</option>
                </select>
              </div>

              <div>
                <label className="block font-bold text-slate-700 mb-1">Detail Kendala</label>
                <textarea
                  rows={4}
                  value={description}
                  onChange={(e) => setDescription(e.target.value)}
                  maxLength={1000}
                  placeholder="Jelaskan kronologi, nama cabang, atau pesan error yang muncul..."
                  className="w-full px-3 py-2 rounded-xl border border-slate-300 focus:outline-none focus:ring-2 focus:ring-teal-500"
                  required
                />
              </div>

              <div className="flex justify-end gap-2 pt-2 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => setShowCreateModal(false)}
                  className="px-4 py-2 rounded-xl border border-slate-200 text-slate-700 font-semibold"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={submitting}
                  className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-teal-600 hover:bg-teal-700 text-white font-bold"
                >
                  <Send className="w-3.5 h-3.5" />
                  {submitting ? 'Mengirim...' : 'Kirim Tiket'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
