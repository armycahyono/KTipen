import React, { useEffect, useState } from 'react';
import { apiClient } from '../../services/api/apiClient';
import { Bell, CheckCheck, RefreshCw, UserCheck, X, CheckCircle2 } from 'lucide-react';

interface NotificationItem {
  id: number;
  source_type: string;
  type_label: string;
  tenant_id: number;
  tenant_name: string;
  business_code: string;
  title: string;
  message: string;
  priority: 'low' | 'normal' | 'high';
  status: 'open' | 'in_progress' | 'resolved';
  is_read: boolean;
  assigned_to_user_id: number | null;
  assigned_to_name: string;
  assigned_to_role: string | null;
  follow_up_note: string;
  created_at: string;
}

interface StaffOption {
  id: number;
  name: string;
  role: string;
}

export const PlatformNotificationsScreen: React.FC = () => {
  const [items, setItems] = useState<NotificationItem[]>([]);
  const [staffOptions, setStaffOptions] = useState<StaffOption[]>([]);
  const [unreadCount, setUnreadCount] = useState(0);
  const [filter, setFilter] = useState<'all' | 'unread' | 'open' | 'in_progress' | 'resolved'>('all');
  const [loading, setLoading] = useState(true);
  const [feedback, setFeedback] = useState<string | null>(null);

  // Modal Tindak Lanjut + Penanggung Jawab
  const [activeItem, setActiveItem] = useState<NotificationItem | null>(null);
  const [picId, setPicId] = useState<string>('');
  const [statusInput, setStatusInput] = useState<'open' | 'in_progress' | 'resolved'>('in_progress');
  const [noteInput, setNoteInput] = useState('');
  const [saving, setSaving] = useState(false);

  const loadInbox = async () => {
    setLoading(true);
    try {
      const res: any = await apiClient.get('/platform/notifications/inbox');
      const data = res?.data?.items ? res.data : res?.data?.data;
      if (data) {
        setItems(data.items ?? []);
        setStaffOptions(data.staff_options ?? []);
        setUnreadCount(data.unread_count ?? 0);
      }
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadInbox();
  }, []);

  const handleMarkAllRead = async () => {
    await apiClient.post('/platform/notifications/read-all', {});
    await loadInbox();
  };

  const openFollowUpModal = (item: NotificationItem) => {
    setActiveItem(item);
    setPicId(item.assigned_to_user_id ? String(item.assigned_to_user_id) : (staffOptions[0]?.id ? String(staffOptions[0].id) : ''));
    setStatusInput(item.status === 'open' ? 'in_progress' : item.status);
    setNoteInput(item.follow_up_note || '');
  };

  const handleSaveFollowUp = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!activeItem) return;
    setSaving(true);
    try {
      await apiClient.post(`/platform/notifications/${activeItem.id}/follow-up`, {
        status: statusInput,
        assigned_to_user_id: picId ? Number(picId) : null,
        follow_up_note: noteInput.trim() || undefined,
      });
      setActiveItem(null);
      setFeedback('Tindak lanjut & penanggung jawab berhasil disimpan.');
      await loadInbox();
      setTimeout(() => setFeedback(null), 4000);
    } finally {
      setSaving(false);
    }
  };

  const filtered = items.filter((it) => {
    if (filter === 'unread') return !it.is_read;
    if (filter === 'open') return it.status === 'open';
    if (filter === 'in_progress') return it.status === 'in_progress';
    if (filter === 'resolved') return it.status === 'resolved';
    return true;
  });

  return (
    <div className="space-y-6 animate-fade-in">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-black text-slate-800 tracking-tight flex items-center space-x-2">
            <Bell className="w-6 h-6 text-[#0D9488]" />
            <span>Pusat Notifikasi &amp; Tindak Lanjut</span>
          </h1>
          <p className="text-xs text-slate-500 mt-1">
            Seluruh permintaan bantuan, pengajuan langganan, dan peringatan platform lengkap dengan penanggung jawab (PIC) &amp; catatan penyelesaian.
          </p>
        </div>

        <div className="flex items-center space-x-2">
          {unreadCount > 0 && (
            <button
              type="button"
              onClick={handleMarkAllRead}
              className="min-h-[44px] px-3.5 py-2 bg-teal-50 hover:bg-teal-100 text-teal-800 border border-teal-200 rounded-xl text-xs font-bold flex items-center space-x-1.5 cursor-pointer"
            >
              <CheckCheck className="w-3.5 h-3.5" />
              <span>Tandai Semua Dibaca ({unreadCount})</span>
            </button>
          )}
          <button
            type="button"
            onClick={loadInbox}
            disabled={loading}
            className="min-h-[44px] px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 rounded-xl text-xs font-bold flex items-center space-x-1.5 cursor-pointer"
          >
            <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin' : ''}`} />
            <span>Segarkan</span>
          </button>
        </div>
      </div>

      {feedback && (
        <div className="p-3 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl text-xs font-bold flex items-center space-x-2">
          <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
          <span>{feedback}</span>
        </div>
      )}

      {/* Filter Pills */}
      <div className="flex flex-wrap gap-1.5">
        {[
          { id: 'all', label: `Semua (${items.length})` },
          { id: 'unread', label: `Belum Dibaca (${unreadCount})` },
          { id: 'open', label: 'Belum Ditindaklanjuti' },
          { id: 'in_progress', label: 'Sedang Diproses' },
          { id: 'resolved', label: 'Selesai' },
        ].map((f) => (
          <button
            key={f.id}
            type="button"
            onClick={() => setFilter(f.id as any)}
            className={`min-h-[40px] px-3 py-1.5 rounded-xl text-xs font-bold cursor-pointer ${
              filter === f.id
                ? 'bg-[#0D9488] text-white'
                : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50'
            }`}
          >
            {f.label}
          </button>
        ))}
      </div>

      {/* Notification List */}
      <div className="space-y-3">
        {!loading && filtered.length === 0 && (
          <div className="p-10 bg-white rounded-2xl border border-slate-200 text-center text-xs text-slate-400">
            Tidak ada notifikasi pada kategori ini.
          </div>
        )}

        {filtered.map((item) => (
          <div
            key={item.id}
            className={`p-5 rounded-2xl border transition-all flex flex-col lg:flex-row lg:items-center justify-between gap-4 ${
              !item.is_read
                ? 'bg-teal-50/40 border-teal-300 shadow-xs'
                : 'bg-white border-slate-200 shadow-xs'
            }`}
          >
            <div className="space-y-1.5 flex-1">
              <div className="flex flex-wrap items-center gap-2">
                {!item.is_read && <span className="w-2 h-2 rounded-full bg-[#0D9488]" />}
                <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700">
                  {item.type_label}
                </span>
                <span className="text-[11px] font-bold text-teal-800">
                  {item.tenant_name} ({item.business_code})
                </span>
                <span
                  className={`px-2 py-0.5 rounded-full text-[10px] font-bold ${
                    item.status === 'resolved'
                      ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                      : item.status === 'in_progress'
                      ? 'bg-amber-50 text-amber-800 border border-amber-200'
                      : 'bg-rose-50 text-rose-700 border border-rose-200'
                  }`}
                >
                  {item.status === 'resolved' ? 'Selesai' : item.status === 'in_progress' ? 'Diproses' : 'Baru'}
                </span>
              </div>

              <h3 className="font-extrabold text-sm text-slate-800">{item.title}</h3>
              <p className="text-xs text-slate-600">{item.message}</p>

              <div className="flex flex-wrap items-center gap-4 pt-1 text-[11px] text-slate-500">
                <span className="inline-flex items-center space-x-1 font-semibold text-slate-700">
                  <UserCheck className="w-3.5 h-3.5 text-teal-600" />
                  <span>Penanggung Jawab (PIC): {item.assigned_to_name}</span>
                </span>
                <span className="font-mono tabular-nums">
                  {item.created_at ? new Date(item.created_at).toLocaleString('id-ID') : '-'}
                </span>
              </div>

              {item.follow_up_note && (
                <div className="mt-2 p-2.5 bg-slate-50 rounded-xl border border-slate-200 text-[11px] text-slate-700">
                  <strong>Catatan Tindak Lanjut:</strong> {item.follow_up_note}
                </div>
              )}
            </div>

            <div className="shrink-0">
              <button
                type="button"
                onClick={() => openFollowUpModal(item)}
                className="w-full sm:w-auto min-h-[44px] px-4 py-2 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-bold cursor-pointer"
              >
                Tindak Lanjuti
              </button>
            </div>
          </div>
        ))}
      </div>

      {/* Modal Tindak Lanjut & PIC */}
      {activeItem && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-3 sm:p-4 pb-[max(0.75rem,env(safe-area-inset-bottom,0px))]">
          <div className="bg-white rounded-2xl shadow-2xl w-full max-w-md max-h-[90dvh] flex flex-col overflow-hidden border border-slate-200">
            <div className="px-4 py-3 border-b border-slate-100 flex items-center justify-between shrink-0">
              <h3 className="font-bold text-sm text-slate-800 truncate">Tindak Lanjut &amp; Penanggung Jawab</h3>
              <button
                type="button"
                onClick={() => setActiveItem(null)}
                aria-label="Tutup"
                className="w-11 h-11 min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100 cursor-pointer shrink-0"
              >
                <X className="w-4 h-4" />
              </button>
            </div>
            <form onSubmit={handleSaveFollowUp} className="p-4 sm:p-5 space-y-4 text-xs overflow-y-auto flex-1 min-h-0">
              <div className="p-3 bg-slate-50 rounded-xl border border-slate-200">
                <p className="font-bold text-slate-800">{activeItem.title}</p>
                <p className="text-slate-500 mt-0.5">{activeItem.tenant_name}</p>
              </div>

              <div>
                <label className="block font-bold text-slate-700 mb-1">Penanggung Jawab (PIC)</label>
                <select
                  value={picId}
                  onChange={(e) => setPicId(e.target.value)}
                  className="w-full min-h-[44px] px-3 py-2 border border-slate-200 rounded-xl font-semibold bg-white"
                >
                  <option value="">-- Belum Ditugaskan --</option>
                  {staffOptions.map((s) => (
                    <option key={s.id} value={s.id}>
                      {s.name} ({s.role})
                    </option>
                  ))}
                </select>
              </div>

              <div>
                <label className="block font-bold text-slate-700 mb-1">Status Penanganan</label>
                <select
                  value={statusInput}
                  onChange={(e) => setStatusInput(e.target.value as any)}
                  className="w-full min-h-[44px] px-3 py-2 border border-slate-200 rounded-xl font-semibold bg-white"
                >
                  <option value="open">Baru (Belum Ditindaklanjuti)</option>
                  <option value="in_progress">Sedang Diproses</option>
                  <option value="resolved">Selesai</option>
                </select>
              </div>

              <div>
                <label className="block font-bold text-slate-700 mb-1">Catatan Tindak Lanjut</label>
                <textarea
                  rows={3}
                  value={noteInput}
                  onChange={(e) => setNoteInput(e.target.value)}
                  placeholder="Tulis tindakan yang sudah dilakukan atau solusi yang diberikan..."
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl"
                />
              </div>

              <div className="flex justify-end space-x-2 pt-2">
                <button
                  type="button"
                  onClick={() => setActiveItem(null)}
                  className="min-h-[44px] px-4 py-2 bg-slate-100 text-slate-700 rounded-xl font-bold cursor-pointer"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={saving}
                  className="min-h-[44px] px-4 py-2 bg-[#0D9488] text-white rounded-xl font-bold cursor-pointer disabled:opacity-50"
                >
                  {saving ? 'Menyimpan...' : 'Simpan Tindak Lanjut'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
