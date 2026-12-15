import React, { useEffect, useState } from 'react';
import { apiClient } from '../../services/api/apiClient';
import { Megaphone, Plus, AlertTriangle, Info, AlertOctagon, X } from 'lucide-react';

interface AnnouncementItem {
  id: number;
  title: string;
  message: string;
  level: 'info' | 'warning' | 'urgent';
  is_active: boolean;
  created_at: string;
}

export const PlatformAnnouncementsScreen: React.FC = () => {
  const [announcements, setAnnouncements] = useState<AnnouncementItem[]>([]);
  const [loading, setLoading] = useState(true);
  const [isModalOpen, setIsModalOpen] = useState(false);
  const [title, setTitle] = useState('');
  const [message, setMessage] = useState('');
  const [level, setLevel] = useState<'info' | 'warning' | 'urgent'>('info');
  const [submitting, setSubmitting] = useState(false);

  const loadAnnouncements = async () => {
    setLoading(true);
    try {
      const res: any = await apiClient.get('/platform/announcements');
      const list = Array.isArray(res?.data) ? res.data : (res?.data?.data ?? []);
      setAnnouncements(list);
    } catch {
      // ignore
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadAnnouncements();
  }, []);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!title.trim() || !message.trim()) return;
    setSubmitting(true);
    try {
      await apiClient.post('/platform/announcements', { title, message, level });
      setTitle('');
      setMessage('');
      setLevel('info');
      setIsModalOpen(false);
      await loadAnnouncements();
    } finally {
      setSubmitting(false);
    }
  };

  const handleToggle = async (id: number) => {
    try {
      await apiClient.post(`/platform/announcements/${id}/toggle`, {});
      await loadAnnouncements();
    } catch {
      // ignore
    }
  };

  return (
    <div className="space-y-6 animate-fade-in">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-black text-slate-800 tracking-tight flex items-center space-x-2">
            <Megaphone className="w-6 h-6 text-[#0D9488]" />
            <span>Pengumuman Sistem Global (Broadcast)</span>
          </h1>
          <p className="text-xs text-slate-500 mt-1">
            Mempublikasikan notifikasi banner global yang tersimpan di database untuk seluruh tenant aktif.
          </p>
        </div>

        <button
          type="button"
          onClick={() => setIsModalOpen(true)}
          className="min-h-[44px] px-4 py-2.5 bg-teal-600 hover:bg-teal-700 text-white rounded-xl text-xs font-bold shadow-md shadow-teal-600/20 flex items-center space-x-2 transition-all w-fit cursor-pointer"
        >
          <Plus className="w-4 h-4" />
          <span>Buat Pengumuman Baru</span>
        </button>
      </div>

      <div className="space-y-3">
        {!loading && announcements.length === 0 && (
          <div className="p-8 bg-white rounded-2xl border border-slate-200 text-center text-xs text-slate-400">
            Belum ada pengumuman sistem global. Klik "Buat Pengumuman Baru" untuk menyiarkan notifikasi.
          </div>
        )}

        {announcements.map((ann) => (
          <div
            key={ann.id}
            className={`p-5 rounded-2xl border transition-all flex flex-col sm:flex-row sm:items-center justify-between gap-4 ${
              ann.is_active
                ? ann.level === 'urgent'
                  ? 'bg-rose-50/70 border-rose-300'
                  : ann.level === 'warning'
                  ? 'bg-amber-50/70 border-amber-300'
                  : 'bg-white border-slate-200 shadow-xs'
                : 'bg-slate-50 border-slate-200 opacity-60'
            }`}
          >
            <div className="flex items-start space-x-3.5">
              <div
                className={`p-2 rounded-xl mt-0.5 ${
                  ann.level === 'urgent'
                    ? 'bg-rose-100 text-rose-700'
                    : ann.level === 'warning'
                    ? 'bg-amber-100 text-amber-700'
                    : 'bg-teal-50 text-teal-700'
                }`}
              >
                {ann.level === 'urgent' ? (
                  <AlertOctagon className="w-5 h-5" />
                ) : ann.level === 'warning' ? (
                  <AlertTriangle className="w-5 h-5" />
                ) : (
                  <Info className="w-5 h-5" />
                )}
              </div>

              <div>
                <div className="flex items-center space-x-2">
                  <h3 className="font-extrabold text-sm text-slate-800">{ann.title}</h3>
                  <span
                    className={`px-2 py-0.5 rounded text-[10px] font-bold uppercase ${
                      ann.level === 'urgent'
                        ? 'bg-rose-200 text-rose-800'
                        : ann.level === 'warning'
                        ? 'bg-amber-200 text-amber-900'
                        : 'bg-teal-100 text-teal-800'
                    }`}
                  >
                    {ann.level === 'urgent' ? 'Darurat' : ann.level === 'warning' ? 'Peringatan' : 'Informasi'}
                  </span>
                </div>
                <p className="text-xs text-slate-600 mt-1 max-w-2xl">{ann.message}</p>
                <span className="text-[10px] text-slate-400 mt-2 block font-mono">
                  Dipublikasikan: {ann.created_at ? new Date(ann.created_at).toLocaleString('id-ID') : '-'}
                </span>
              </div>
            </div>

            <div className="flex items-center space-x-3 self-end sm:self-center">
              <span className={`text-[11px] font-bold ${ann.is_active ? 'text-emerald-700' : 'text-slate-400'}`}>
                {ann.is_active ? 'Sedang Tayang' : 'Non-Aktif'}
              </span>
              <button
                type="button"
                onClick={() => handleToggle(ann.id)}
                className={`min-h-[44px] px-3 py-1.5 rounded-xl text-xs font-bold transition-all border cursor-pointer ${
                  ann.is_active
                    ? 'bg-slate-100 hover:bg-slate-200 text-slate-700 border-slate-300'
                    : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border-emerald-300'
                }`}
              >
                {ann.is_active ? 'Hentikan Tayang' : 'Aktifkan Kembali'}
              </button>
            </div>
          </div>
        ))}
      </div>

      {isModalOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-3 sm:p-4 pb-[max(0.75rem,env(safe-area-inset-bottom,0px))]">
          <div className="bg-white rounded-2xl shadow-2xl w-full max-w-md max-h-[90dvh] flex flex-col overflow-hidden border border-slate-200">
            <div className="px-4 py-3 border-b border-slate-100 flex items-center justify-between shrink-0">
              <h3 className="font-bold text-sm text-slate-800">Buat Pengumuman Global Baru</h3>
              <button
                type="button"
                onClick={() => setIsModalOpen(false)}
                aria-label="Tutup"
                className="w-11 h-11 min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-slate-400 hover:text-slate-600 hover:bg-slate-100 cursor-pointer"
              >
                <X className="w-4 h-4" />
              </button>
            </div>
            <form onSubmit={handleSubmit} className="p-4 sm:p-5 space-y-4 text-xs overflow-y-auto flex-1 min-h-0">
              <div>
                <label className="block font-bold text-slate-700 mb-1">Judul Pengumuman</label>
                <input
                  type="text"
                  required
                  value={title}
                  onChange={(e) => setTitle(e.target.value)}
                  placeholder="Contoh: Pemeliharaan Server Terjadwal"
                  className="w-full min-h-[44px] px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-teal-500 outline-none"
                />
              </div>
              <div>
                <label className="block font-bold text-slate-700 mb-1">Tingkat Prioritas</label>
                <select
                  value={level}
                  onChange={(e) => setLevel(e.target.value as 'info' | 'warning' | 'urgent')}
                  className="w-full min-h-[44px] px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-teal-500 outline-none bg-white"
                >
                  <option value="info">Informasi</option>
                  <option value="warning">Peringatan</option>
                  <option value="urgent">Darurat</option>
                </select>
              </div>
              <div>
                <label className="block font-bold text-slate-700 mb-1">Isi Pesan</label>
                <textarea
                  rows={4}
                  required
                  value={message}
                  onChange={(e) => setMessage(e.target.value)}
                  placeholder="Tulis informasi yang akan tampil ke seluruh tenant..."
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-teal-500 outline-none"
                />
              </div>
              <div className="flex justify-end space-x-2 pt-2">
                <button
                  type="button"
                  onClick={() => setIsModalOpen(false)}
                  className="min-h-[44px] px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl font-bold cursor-pointer"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={submitting}
                  className="min-h-[44px] px-4 py-2 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl font-bold cursor-pointer disabled:opacity-50"
                >
                  {submitting ? 'Menyimpan...' : 'Publikasikan'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
