import React, { useEffect, useState } from 'react';
import { apiClient } from '../../services/api/apiClient';
import { StickyNote, Plus, Pin, Trash2, Edit3, Search, X } from 'lucide-react';

interface NoteItem {
  id: number;
  title: string;
  content: string;
  tag: 'umum' | 'penting' | 'todo' | 'ide';
  is_pinned: boolean;
  created_at: string;
  updated_at: string;
}

export const PlatformNotesScreen: React.FC = () => {
  const [notes, setNotes] = useState<NoteItem[]>([]);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState('');
  const [isModalOpen, setIsModalOpen] = useState(false);
  const [editingNote, setEditingNote] = useState<NoteItem | null>(null);

  const [title, setTitle] = useState('');
  const [content, setContent] = useState('');
  const [tag, setTag] = useState<'umum' | 'penting' | 'todo' | 'ide'>('umum');
  const [isPinned, setIsPinned] = useState(false);
  const [saving, setSaving] = useState(false);

  const loadNotes = async () => {
    setLoading(true);
    try {
      const res: any = await apiClient.get('/platform/notes');
      const list = Array.isArray(res?.data) ? res.data : (res?.data?.data ?? []);
      setNotes(list);
    } catch {
      // ignore
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadNotes();
  }, []);

  const openCreateModal = () => {
    setEditingNote(null);
    setTitle('');
    setContent('');
    setTag('umum');
    setIsPinned(false);
    setIsModalOpen(true);
  };

  const openEditModal = (note: NoteItem) => {
    setEditingNote(note);
    setTitle(note.title);
    setContent(note.content);
    setTag(note.tag);
    setIsPinned(note.is_pinned);
    setIsModalOpen(true);
  };

  const handleSave = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!title.trim() || !content.trim()) return;
    setSaving(true);
    try {
      const payload = {
        title: title.trim(),
        content: content.trim(),
        tag,
        is_pinned: isPinned,
      };
      if (editingNote) {
        await apiClient.put(`/platform/notes/${editingNote.id}`, payload);
      } else {
        await apiClient.post('/platform/notes', payload);
      }
      setIsModalOpen(false);
      await loadNotes();
    } finally {
      setSaving(false);
    }
  };

  const handleTogglePin = async (note: NoteItem) => {
    await apiClient.put(`/platform/notes/${note.id}`, { is_pinned: !note.is_pinned });
    await loadNotes();
  };

  const handleDelete = async (id: number) => {
    await apiClient.delete(`/platform/notes/${id}`);
    await loadNotes();
  };

  const filteredNotes = notes.filter((n) => {
    const q = search.toLowerCase();
    return n.title.toLowerCase().includes(q) || n.content.toLowerCase().includes(q);
  });

  const tagStyle = (t: string) => {
    switch (t) {
      case 'penting':
        return { label: 'Penting', cls: 'bg-rose-50 text-rose-700 border-rose-200' };
      case 'todo':
        return { label: 'To-Do', cls: 'bg-amber-50 text-amber-800 border-amber-200' };
      case 'ide':
        return { label: 'Ide', cls: 'bg-indigo-50 text-indigo-700 border-indigo-200' };
      default:
        return { label: 'Umum', cls: 'bg-teal-50 text-teal-800 border-teal-200' };
    }
  };

  return (
    <div className="space-y-6 animate-fade-in">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-black text-slate-800 tracking-tight flex items-center space-x-2">
            <StickyNote className="w-6 h-6 text-[#0D9488]" />
            <span>Catatan Admin Platform</span>
          </h1>
          <p className="text-xs text-slate-500 mt-1">
            Tulis pengingat, daftar tugas, ide pengembangan, atau catatan operasional agar tidak lupa.
          </p>
        </div>

        <button
          type="button"
          onClick={openCreateModal}
          className="min-h-[44px] px-4 py-2.5 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-bold flex items-center space-x-2 shadow-xs cursor-pointer w-fit"
        >
          <Plus className="w-4 h-4" />
          <span>Tulis Catatan Baru</span>
        </button>
      </div>

      <div className="bg-white p-3.5 sm:p-4 rounded-2xl border border-slate-200 shadow-xs">
        <div className="relative max-w-md">
          <Search className="w-4 h-4 text-slate-400 absolute left-3.5 top-3.5 pointer-events-none" />
          <input
            type="text"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Cari judul atau isi catatan..."
            className="w-full min-h-[44px] pl-10 pr-4 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-teal-500 focus:bg-white outline-none"
          />
        </div>
      </div>

      {!loading && filteredNotes.length === 0 ? (
        <div className="p-10 bg-white rounded-2xl border border-slate-200 text-center text-xs text-slate-400">
          Belum ada catatan tersimpan. Klik "Tulis Catatan Baru" untuk mulai mencatat.
        </div>
      ) : (
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
          {filteredNotes.map((note) => {
            const badge = tagStyle(note.tag);
            return (
              <div
                key={note.id}
                className={`p-5 rounded-2xl border flex flex-col justify-between transition-all ${
                  note.is_pinned
                    ? 'bg-amber-50/40 border-amber-300 shadow-sm'
                    : 'bg-white border-slate-200 shadow-xs hover:border-teal-300'
                }`}
              >
                <div>
                  <div className="flex items-center justify-between gap-2 mb-2">
                    <span className={`px-2.5 py-0.5 rounded-full text-[10px] font-bold border ${badge.cls}`}>
                      {badge.label}
                    </span>
                    <div className="flex items-center space-x-1">
                      <button
                        type="button"
                        onClick={() => handleTogglePin(note)}
                        title={note.is_pinned ? 'Lepas Pin' : 'Sematkan (Pin)'}
                        className={`p-1.5 rounded-lg cursor-pointer ${
                          note.is_pinned ? 'text-amber-600 bg-amber-100' : 'text-slate-400 hover:bg-slate-100'
                        }`}
                      >
                        <Pin className="w-3.5 h-3.5" />
                      </button>
                      <button
                        type="button"
                        onClick={() => openEditModal(note)}
                        title="Ubah Catatan"
                        className="p-1.5 rounded-lg text-slate-400 hover:text-teal-700 hover:bg-slate-100 cursor-pointer"
                      >
                        <Edit3 className="w-3.5 h-3.5" />
                      </button>
                      <button
                        type="button"
                        onClick={() => handleDelete(note.id)}
                        title="Hapus Catatan"
                        className="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 cursor-pointer"
                      >
                        <Trash2 className="w-3.5 h-3.5" />
                      </button>
                    </div>
                  </div>

                  <h3 className="font-extrabold text-sm text-slate-800">{note.title}</h3>
                  <p className="text-xs text-slate-600 mt-2 whitespace-pre-line leading-relaxed">{note.content}</p>
                </div>

                <p className="text-[10px] text-slate-400 font-mono mt-4 pt-3 border-t border-slate-100 tabular-nums">
                  Diperbarui: {note.updated_at ? new Date(note.updated_at).toLocaleString('id-ID') : '-'}
                </p>
              </div>
            );
          })}
        </div>
      )}

      {isModalOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-3 sm:p-4 pb-[max(0.75rem,env(safe-area-inset-bottom,0px))]">
          <div className="bg-white rounded-2xl shadow-2xl w-full max-w-lg max-h-[90dvh] flex flex-col overflow-hidden border border-slate-200">
            <div className="px-4 py-3 border-b border-slate-100 flex items-center justify-between shrink-0">
              <h3 className="font-bold text-sm text-slate-800">
                {editingNote ? 'Ubah Catatan' : 'Tulis Catatan Baru'}
              </h3>
              <button
                type="button"
                onClick={() => setIsModalOpen(false)}
                aria-label="Tutup"
                className="w-11 h-11 min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-slate-400 hover:text-slate-600 hover:bg-slate-100 cursor-pointer"
              >
                <X className="w-4 h-4" />
              </button>
            </div>
            <form onSubmit={handleSave} className="p-4 sm:p-5 space-y-3.5 text-xs overflow-y-auto flex-1 min-h-0">
              <div>
                <label className="block font-bold text-slate-700 mb-1">Judul Catatan</label>
                <input
                  type="text"
                  required
                  value={title}
                  onChange={(e) => setTitle(e.target.value)}
                  placeholder="Contoh: Follow-up Toko Seneng hari Jumat"
                  className="w-full min-h-[44px] px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-teal-500 outline-none"
                />
              </div>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="block font-bold text-slate-700 mb-1">Kategori</label>
                  <select
                    value={tag}
                    onChange={(e) => setTag(e.target.value as any)}
                    className="w-full min-h-[44px] px-3 py-2 border border-slate-200 rounded-xl bg-white"
                  >
                    <option value="umum">Umum</option>
                    <option value="penting">Penting</option>
                    <option value="todo">To-Do</option>
                    <option value="ide">Ide</option>
                  </select>
                </div>
                <div className="flex items-end pb-1">
                  <label className="inline-flex items-center space-x-2 min-h-[44px] cursor-pointer font-bold text-slate-700">
                    <input
                      type="checkbox"
                      checked={isPinned}
                      onChange={(e) => setIsPinned(e.target.checked)}
                      className="rounded border-slate-300 text-teal-600 w-4 h-4"
                    />
                    <span>Sematkan di atas (Pin)</span>
                  </label>
                </div>
              </div>
              <div>
                <label className="block font-bold text-slate-700 mb-1">Isi Catatan</label>
                <textarea
                  rows={5}
                  required
                  value={content}
                  onChange={(e) => setContent(e.target.value)}
                  placeholder="Tulis detail catatan Anda di sini..."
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
                  disabled={saving}
                  className="min-h-[44px] px-4 py-2 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl font-bold cursor-pointer disabled:opacity-50"
                >
                  {saving ? 'Menyimpan...' : 'Simpan Catatan'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
