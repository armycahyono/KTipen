import React, { useEffect, useState } from 'react';
import { apiClient } from '../../services/api/apiClient';
import { UserCog, Plus, RefreshCw, X, CheckCircle2, AlertCircle, Pencil, Trash2, ShieldAlert } from 'lucide-react';

interface StaffItem {
  id: number;
  name: string;
  email: string;
  phone?: string | null;
  role: 'super_admin' | 'platform_finance' | 'platform_support';
  status: 'active' | 'inactive' | string;
  created_at: string;
}

export const PlatformTeamScreen: React.FC = () => {
  const [staff, setStaff] = useState<StaffItem[]>([]);
  const [loading, setLoading] = useState(true);
  const [isModalOpen, setIsModalOpen] = useState(false);
  const [editingStaff, setEditingStaff] = useState<StaffItem | null>(null);
  const [deletingStaff, setDeletingStaff] = useState<StaffItem | null>(null);
  const [feedback, setFeedback] = useState<{ text: string; type: 'success' | 'error' } | null>(null);

  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [phone, setPhone] = useState('');
  const [password, setPassword] = useState('');
  const [role, setRole] = useState<'super_admin' | 'platform_finance' | 'platform_support'>('platform_support');
  const [status, setStatus] = useState<'active' | 'inactive'>('active');
  const [saving, setSaving] = useState(false);

  const showFeedback = (text: string, type: 'success' | 'error' = 'success') => {
    setFeedback({ text, type });
    setTimeout(() => setFeedback(null), 4000);
  };

  const loadTeam = async () => {
    setLoading(true);
    try {
      const res: any = await apiClient.get('/platform/team');
      const list = Array.isArray(res?.data) ? res.data : (res?.data?.data ?? []);
      setStaff(list);
    } catch {
      // ignore
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadTeam();
  }, []);

  const openCreateModal = () => {
    setEditingStaff(null);
    setName('');
    setEmail('');
    setPhone('');
    setPassword('');
    setRole('platform_support');
    setStatus('active');
    setIsModalOpen(true);
  };

  const openEditModal = (member: StaffItem) => {
    setEditingStaff(member);
    setName(member.name);
    setEmail(member.email);
    setPhone(member.phone || '');
    setPassword('');
    setRole(member.role);
    setStatus(member.status === 'inactive' ? 'inactive' : 'active');
    setIsModalOpen(true);
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    try {
      if (editingStaff) {
        const payload: any = { name, email, phone: phone.trim() || null, role, status };
        if (password.trim()) {
          payload.password = password;
        }
        await apiClient.put(`/platform/team/${editingStaff.id}`, payload);
        showFeedback('Data & peran operator platform berhasil diperbarui.');
      } else {
        await apiClient.post('/platform/team', { name, email, phone: phone.trim() || null, password, role });
        showFeedback('Anggota tim platform berhasil ditambahkan.');
      }
      setIsModalOpen(false);
      await loadTeam();
    } catch (err: any) {
      const msg =
        err?.response?.data?.message ||
        (editingStaff
          ? 'Gagal memperbarui operator platform.'
          : 'Gagal menambahkan staf (pastikan email unik & sandi minimal 8 karakter).');
      showFeedback(msg, 'error');
    } finally {
      setSaving(false);
    }
  };

  const handleConfirmDelete = async () => {
    if (!deletingStaff) return;
    setSaving(true);
    try {
      await apiClient.delete(`/platform/team/${deletingStaff.id}`);
      setDeletingStaff(null);
      showFeedback('Operator platform berhasil dihapus.');
      await loadTeam();
    } catch (err: any) {
      const msg = err?.response?.data?.message || 'Gagal menghapus operator platform.';
      setDeletingStaff(null);
      showFeedback(msg, 'error');
    } finally {
      setSaving(false);
    }
  };

  const roleLabel = (r: string) => {
    switch (r) {
      case 'super_admin':
        return 'Super Admin (Akses Penuh)';
      case 'platform_finance':
        return 'Tim Finance (Billing & MRR)';
      case 'platform_support':
        return 'Tim Support (Helpdesk & Bantuan)';
      default:
        return r;
    }
  };

  return (
    <div className="space-y-6 animate-fade-in">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-black text-slate-800 tracking-tight flex items-center space-x-2">
            <UserCog className="w-6 h-6 text-[#0D9488]" />
            <span>Tim Platform &amp; Hak Akses (RBAC)</span>
          </h1>
          <p className="text-xs text-slate-500 mt-1">
            Kelola akun operator internal SalamPOS (Super Admin, Tim Finance, dan Tim Customer Support).
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <button
            type="button"
            onClick={loadTeam}
            disabled={loading}
            className="min-h-[44px] px-3.5 bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 rounded-xl text-xs font-bold inline-flex items-center justify-center gap-1.5 cursor-pointer flex-1 sm:flex-none"
          >
            <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin' : ''}`} />
            <span>Muat Ulang</span>
          </button>
          <button
            type="button"
            onClick={openCreateModal}
            className="min-h-[44px] px-4 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-bold inline-flex items-center justify-center gap-1.5 cursor-pointer flex-1 sm:flex-none"
          >
            <Plus className="w-4 h-4" />
            <span>Tambah Operator</span>
          </button>
        </div>
      </div>

      {feedback && (
        <div
          className={`p-3 rounded-xl text-xs font-bold flex items-center space-x-2 border ${
            feedback.type === 'error'
              ? 'bg-rose-50 border-rose-200 text-rose-800'
              : 'bg-emerald-50 border-emerald-200 text-emerald-800'
          }`}
        >
          {feedback.type === 'error' ? (
            <AlertCircle className="w-4 h-4 text-rose-600 shrink-0" />
          ) : (
            <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
          )}
          <span>{feedback.text}</span>
        </div>
      )}

      <div className="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        {/* Mobile Compact Operator Cards */}
        <div className="md:hidden divide-y divide-slate-100">
          {staff.length === 0 && !loading ? (
            <div className="py-10 px-4 text-center text-xs text-slate-400">
              Belum ada operator internal platform terdaftar.
            </div>
          ) : (
            staff.map((s) => (
              <div key={s.id} className="p-3.5 space-y-2.5">
                <div className="flex items-start justify-between gap-2">
                  <div className="min-w-0">
                    <div className="font-bold text-sm text-slate-800 truncate">{s.name}</div>
                    <div className="text-[11px] text-slate-600 font-mono break-all mt-0.5">{s.email}</div>
                  </div>
                  {s.status === 'active' ? (
                    <span className="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 shrink-0">
                      Aktif
                    </span>
                  ) : (
                    <span className="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200 shrink-0">
                      Nonaktif
                    </span>
                  )}
                </div>
                <div className="flex items-center justify-between gap-2 pt-1">
                  <span className="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-teal-50 text-teal-800 border border-teal-200">
                    {roleLabel(s.role)}
                  </span>
                  <button
                    type="button"
                    onClick={() => openEditModal(s)}
                    className="min-h-[44px] px-3.5 rounded-xl border border-slate-200 bg-white hover:border-teal-400 hover:text-[#0F766E] text-slate-700 text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer transition-colors"
                  >
                    <Pencil className="w-3.5 h-3.5" />
                    <span>Edit</span>
                  </button>
                </div>
              </div>
            ))
          )}
        </div>

        {/* Desktop Table */}
        <div className="hidden md:block overflow-x-auto">
          <table className="w-full text-left border-collapse text-xs">
            <thead>
              <tr className="bg-slate-50/80 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                <th className="py-3.5 px-4 whitespace-nowrap">Nama Operator</th>
                <th className="py-3.5 px-4 whitespace-nowrap">Email Login</th>
                <th className="py-3.5 px-4 whitespace-nowrap">Peran RBAC</th>
                <th className="py-3.5 px-4 text-center whitespace-nowrap">Status</th>
                <th className="py-3.5 px-4 text-right whitespace-nowrap">Aksi</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {staff.length === 0 && !loading ? (
                <tr>
                  <td colSpan={5} className="py-10 px-4 text-center text-xs text-slate-400">
                    Belum ada operator internal platform terdaftar.
                  </td>
                </tr>
              ) : (
                staff.map((s) => (
                  <tr key={s.id} className="hover:bg-slate-50/70">
                    <td className="py-3.5 px-4 font-bold text-slate-800 whitespace-nowrap">{s.name}</td>
                    <td className="py-3.5 px-4 text-slate-600 font-mono whitespace-nowrap">{s.email}</td>
                    <td className="py-3.5 px-4 whitespace-nowrap">
                      <span className="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-teal-50 text-teal-800 border border-teal-200 whitespace-nowrap">
                        {roleLabel(s.role)}
                      </span>
                    </td>
                    <td className="py-3.5 px-4 text-center whitespace-nowrap">
                      {s.status === 'active' ? (
                        <span className="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                          Aktif
                        </span>
                      ) : (
                        <span className="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200">
                          Nonaktif
                        </span>
                      )}
                    </td>
                    <td className="py-3.5 px-4 text-right whitespace-nowrap">
                      <button
                        type="button"
                        onClick={() => openEditModal(s)}
                        className="h-8 px-3 rounded-lg border border-slate-200 bg-white hover:border-teal-400 hover:text-[#0F766E] text-slate-700 text-[11px] font-bold inline-flex items-center gap-1.5 cursor-pointer transition-colors"
                        title="Edit Data, Peran, atau Hapus Operator"
                      >
                        <Pencil className="w-3.5 h-3.5" />
                        <span>Edit</span>
                      </button>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      </div>

      {/* Modal Tambah / Edit Operator */}
      {isModalOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-3 sm:p-4">
          <div className="bg-white rounded-2xl shadow-2xl w-full max-w-md max-h-[90dvh] flex flex-col overflow-hidden border border-slate-200">
            <div className="p-4 border-b border-slate-100 flex items-center justify-between shrink-0">
              <h3 className="font-bold text-sm text-slate-800">
                {editingStaff ? 'Edit Operator & Peran RBAC' : 'Tambah Operator Internal Platform'}
              </h3>
              <button
                type="button"
                onClick={() => setIsModalOpen(false)}
                aria-label="Tutup modal"
                className="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-slate-400 hover:text-slate-600 hover:bg-slate-100 cursor-pointer"
              >
                <X className="w-4 h-4" />
              </button>
            </div>
            <form onSubmit={handleSubmit} className="p-4 sm:p-5 space-y-3.5 text-xs overflow-y-auto flex-1">
              <div>
                <label className="block font-bold text-slate-700 mb-1">Nama Lengkap</label>
                <input
                  type="text"
                  required
                  value={name}
                  onChange={(e) => setName(e.target.value)}
                  className="w-full min-h-[44px] px-3 py-2 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-teal-500/20 focus:border-teal-500"
                />
              </div>
              <div>
                <label className="block font-bold text-slate-700 mb-1">Email</label>
                <input
                  type="email"
                  required
                  value={email}
                  onChange={(e) => setEmail(e.target.value)}
                  className="w-full min-h-[44px] px-3 py-2 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-teal-500/20 focus:border-teal-500"
                />
              </div>
              <div>
                <label className="block font-bold text-slate-700 mb-1">Nomor HP / WhatsApp (Opsional)</label>
                <input
                  type="text"
                  value={phone}
                  onChange={(e) => setPhone(e.target.value)}
                  placeholder="08xxxxxxxxxx"
                  className="w-full min-h-[44px] px-3 py-2 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-teal-500/20 focus:border-teal-500"
                />
              </div>
              <div>
                <label className="block font-bold text-slate-700 mb-1">
                  {editingStaff ? 'Kata Sandi Baru (Opsional)' : 'Kata Sandi Minimal 8 Karakter'}
                </label>
                <input
                  type="password"
                  required={!editingStaff}
                  minLength={editingStaff ? undefined : 8}
                  placeholder={editingStaff ? 'Kosongkan jika tidak ingin mengganti sandi' : ''}
                  value={password}
                  onChange={(e) => setPassword(e.target.value)}
                  className="w-full min-h-[44px] px-3 py-2 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-teal-500/20 focus:border-teal-500"
                />
              </div>
              <div className={editingStaff ? 'grid grid-cols-1 sm:grid-cols-2 gap-3' : ''}>
                <div>
                  <label className="block font-bold text-slate-700 mb-1">Peran RBAC</label>
                  <select
                    value={role}
                    onChange={(e) => setRole(e.target.value as any)}
                    className="w-full min-h-[44px] px-3 py-2 border border-slate-200 rounded-xl bg-white focus:outline-none focus:ring-2 focus:ring-teal-500/20 focus:border-teal-500"
                  >
                    <option value="platform_support">Tim Support (Helpdesk &amp; Bantuan)</option>
                    <option value="platform_finance">Tim Finance (Billing &amp; MRR)</option>
                    <option value="super_admin">Super Admin (Akses Penuh)</option>
                  </select>
                </div>
                {editingStaff && (
                  <div>
                    <label className="block font-bold text-slate-700 mb-1">Status Akun</label>
                    <select
                      value={status}
                      onChange={(e) => setStatus(e.target.value as 'active' | 'inactive')}
                      className="w-full min-h-[44px] px-3 py-2 border border-slate-200 rounded-xl bg-white focus:outline-none focus:ring-2 focus:ring-teal-500/20 focus:border-teal-500"
                    >
                      <option value="active">Aktif</option>
                      <option value="inactive">Nonaktif</option>
                    </select>
                  </div>
                )}
              </div>
              <div className="flex flex-wrap items-center justify-between gap-2 pt-3 border-t border-slate-100">
                {editingStaff ? (
                  <button
                    type="button"
                    onClick={() => {
                      const target = editingStaff;
                      setIsModalOpen(false);
                      setDeletingStaff(target);
                    }}
                    className="min-h-[44px] px-3.5 py-2 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded-xl font-bold inline-flex items-center gap-1.5 cursor-pointer transition-colors"
                  >
                    <Trash2 className="w-3.5 h-3.5" />
                    <span>Hapus</span>
                  </button>
                ) : (
                  <span />
                )}
                <div className="flex items-center space-x-2">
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
                    {saving ? 'Menyimpan...' : editingStaff ? 'Simpan Perubahan' : 'Simpan Operator'}
                  </button>
                </div>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Modal Konfirmasi Hapus Operator */}
      {deletingStaff && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-3 sm:p-4">
          <div className="bg-white rounded-2xl shadow-2xl w-full max-w-sm max-h-[90dvh] overflow-y-auto border border-slate-200">
            <div className="p-5 space-y-3">
              <div className="flex items-center gap-2.5 text-rose-700">
                <div className="p-2 bg-rose-50 rounded-xl border border-rose-200">
                  <ShieldAlert className="w-5 h-5" />
                </div>
                <h3 className="font-black text-sm text-slate-900">Hapus Operator Platform?</h3>
              </div>
              <p className="text-xs text-slate-600 leading-relaxed">
                Akun <strong className="text-slate-900">{deletingStaff.name}</strong> (
                <span className="font-mono break-all">{deletingStaff.email}</span>) akan dihapus permanen dan tidak bisa
                mengakses Platform Console lagi.
              </p>
              <div className="flex justify-end gap-2 pt-2">
                <button
                  type="button"
                  disabled={saving}
                  onClick={() => setDeletingStaff(null)}
                  className="min-h-[44px] px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold cursor-pointer"
                >
                  Batal
                </button>
                <button
                  type="button"
                  disabled={saving}
                  onClick={handleConfirmDelete}
                  className="min-h-[44px] px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-bold cursor-pointer disabled:opacity-50"
                >
                  {saving ? 'Menghapus...' : 'Ya, Hapus'}
                </button>
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
