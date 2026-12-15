import React, { useEffect, useState } from 'react';
import { apiClient } from '../../services/api/apiClient';
import { LifeBuoy, Plus, RefreshCw, UserCheck, X } from 'lucide-react';

interface TicketItem {
  id: number;
  ticket_code: string;
  tenant_id: number;
  tenant_name: string;
  business_code: string;
  subject: string;
  description: string;
  priority: 'low' | 'normal' | 'high';
  status: 'open' | 'in_progress' | 'resolved';
  assigned_to_user_id: number | null;
  assigned_to_name: string;
  follow_up_note: string;
  created_at: string;
}

interface TenantOption {
  id: number;
  name: string;
}

interface StaffOption {
  id: number;
  name: string;
  role: string;
}

export const PlatformTicketsScreen: React.FC = () => {
  const [tickets, setTickets] = useState<TicketItem[]>([]);
  const [tenants, setTenants] = useState<TenantOption[]>([]);
  const [staffOptions, setStaffOptions] = useState<StaffOption[]>([]);
  const [loading, setLoading] = useState(true);
  const [isModalOpen, setIsModalOpen] = useState(false);

  const [tenantId, setTenantId] = useState('');
  const [subject, setSubject] = useState('');
  const [description, setDescription] = useState('');
  const [priority, setPriority] = useState<'low' | 'normal' | 'high'>('normal');
  const [assignedPicId, setAssignedPicId] = useState('');
  const [saving, setSaving] = useState(false);

  // Modal Tindak Lanjut Tiket
  const [activeTicket, setActiveTicket] = useState<TicketItem | null>(null);
  const [editStatus, setEditStatus] = useState<'open' | 'in_progress' | 'resolved'>('in_progress');
  const [editPicId, setEditPicId] = useState('');
  const [editNote, setEditNote] = useState('');
  const [updating, setUpdating] = useState(false);

  const loadData = async () => {
    setLoading(true);
    try {
      const [tRes, tenRes, teamRes]: any = await Promise.all([
        apiClient.get('/platform/tickets'),
        apiClient.get('/platform/tenants'),
        apiClient.get('/platform/team'),
      ]);
      const tList = Array.isArray(tRes?.data) ? tRes.data : (tRes?.data?.data ?? []);
      const tenList = Array.isArray(tenRes?.data) ? tenRes.data : (tenRes?.data?.data ?? []);
      const teamList = Array.isArray(teamRes?.data) ? teamRes.data : (teamRes?.data?.data ?? []);
      setTickets(tList);
      setTenants(tenList);
      setStaffOptions(teamList);
      if (!tenantId && tenList.length > 0) setTenantId(String(tenList[0].id));
      if (!assignedPicId && teamList.length > 0) setAssignedPicId(String(teamList[0].id));
    } catch {
      // ignore
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadData();
  }, []);

  const handleCreate = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!tenantId || !subject.trim() || !description.trim()) return;
    setSaving(true);
    try {
      await apiClient.post('/platform/tickets', {
        tenant_id: Number(tenantId),
        subject: subject.trim(),
        description: description.trim(),
        priority,
        assigned_to_user_id: assignedPicId ? Number(assignedPicId) : null,
      });
      setSubject('');
      setDescription('');
      setPriority('normal');
      setIsModalOpen(false);
      await loadData();
    } finally {
      setSaving(false);
    }
  };

  const openFollowUp = (t: TicketItem) => {
    setActiveTicket(t);
    setEditStatus(t.status === 'open' ? 'in_progress' : t.status);
    setEditPicId(t.assigned_to_user_id ? String(t.assigned_to_user_id) : (staffOptions[0]?.id ? String(staffOptions[0].id) : ''));
    setEditNote(t.follow_up_note || '');
  };

  const handleSaveFollowUp = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!activeTicket) return;
    setUpdating(true);
    try {
      await apiClient.post(`/platform/tickets/${activeTicket.id}/status`, {
        status: editStatus,
        assigned_to_user_id: editPicId ? Number(editPicId) : null,
        follow_up_note: editNote.trim() || undefined,
      });
      setActiveTicket(null);
      await loadData();
    } finally {
      setUpdating(false);
    }
  };

  return (
    <div className="space-y-6 animate-fade-in">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-black text-slate-800 tracking-tight flex items-center space-x-2">
            <LifeBuoy className="w-6 h-6 text-[#0D9488]" />
            <span>Tiket Bantuan &amp; Onboarding Tenant</span>
          </h1>
          <p className="text-xs text-slate-500 mt-1">
            Alur penanganan kendala tenant: Tiket Masuk → Tugaskan Penanggung Jawab (PIC) → Catatan Tindak Lanjut → Selesai.
          </p>
        </div>

        <div className="flex items-center space-x-2">
          <button
            type="button"
            onClick={loadData}
            disabled={loading}
            className="min-h-[44px] px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 rounded-xl text-xs font-bold flex items-center space-x-1.5 cursor-pointer"
          >
            <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin' : ''}`} />
            <span>Muat Ulang</span>
          </button>
          <button
            type="button"
            onClick={() => setIsModalOpen(true)}
            className="min-h-[44px] px-4 py-2 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-bold flex items-center space-x-1.5 cursor-pointer"
          >
            <Plus className="w-4 h-4" />
            <span>Buat Tiket Baru</span>
          </button>
        </div>
      </div>

      <div className="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        {/* Mobile Compact Ticket List (< 768px) */}
        <div className="md:hidden divide-y divide-slate-100">
          {!loading && tickets.length === 0 && (
            <div className="py-8 px-4 text-center text-xs text-slate-400">
              Belum ada tiket bantuan tercatat.
            </div>
          )}
          {tickets.map((t) => (
            <div key={t.id} className="p-3.5 space-y-2 text-xs">
              <div className="flex items-start justify-between gap-2">
                <div className="min-w-0 flex-1">
                  <span className="font-mono font-bold text-teal-800">{t.ticket_code}</span>
                  <p className="font-bold text-slate-800 truncate">{t.tenant_name}</p>
                </div>
                <span
                  className={`px-2 py-0.5 rounded-full text-[10px] font-bold shrink-0 ${
                    t.status === 'resolved'
                      ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                      : t.status === 'in_progress'
                      ? 'bg-teal-50 text-teal-700 border border-teal-200'
                      : 'bg-amber-50 text-amber-800 border border-amber-200'
                  }`}
                >
                  {t.status === 'resolved' ? 'Selesai' : t.status === 'in_progress' ? 'Diproses' : 'Baru'}
                </span>
              </div>
              <div>
                <p className="font-bold text-slate-800">{t.subject}</p>
                <p className="text-[11px] text-slate-500 mt-0.5 line-clamp-2">{t.description}</p>
                {t.follow_up_note && (
                  <p className="text-[11px] text-teal-800 bg-teal-50 px-2.5 py-1.5 rounded-lg mt-1.5">
                    <strong>Catatan:</strong> {t.follow_up_note}
                  </p>
                )}
              </div>
              <div className="flex items-center justify-between gap-2 pt-0.5">
                <span className="inline-flex items-center space-x-1 text-[11px] font-semibold text-slate-600 truncate">
                  <UserCheck className="w-3.5 h-3.5 text-teal-600 shrink-0" />
                  <span className="truncate">{t.assigned_to_name}</span>
                </span>
                <button
                  type="button"
                  onClick={() => openFollowUp(t)}
                  className="min-h-[44px] px-3.5 py-2 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-bold cursor-pointer shrink-0"
                >
                  Tindak Lanjuti
                </button>
              </div>
            </div>
          ))}
        </div>

        <div className="hidden md:block overflow-x-auto">
          <table className="w-full text-left border-collapse text-xs">
            <thead>
              <tr className="bg-slate-50/80 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                <th className="py-3.5 px-4">Kode</th>
                <th className="py-3.5 px-4">Tenant</th>
                <th className="py-3.5 px-4">Subjek &amp; Tindak Lanjut</th>
                <th className="py-3.5 px-4">Penanggung Jawab</th>
                <th className="py-3.5 px-4 text-center">Status</th>
                <th className="py-3.5 px-4 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {!loading && tickets.length === 0 && (
                <tr>
                  <td colSpan={6} className="py-8 text-center text-slate-400">
                    Belum ada tiket bantuan tercatat.
                  </td>
                </tr>
              )}
              {tickets.map((t) => (
                <tr key={t.id} className="hover:bg-slate-50/70">
                  <td className="py-3.5 px-4 font-mono font-bold text-teal-800 whitespace-nowrap">{t.ticket_code}</td>
                  <td className="py-3.5 px-4">
                    <p className="font-bold text-slate-800">{t.tenant_name}</p>
                    <p className="text-[10px] font-mono text-slate-400">{t.business_code}</p>
                  </td>
                  <td className="py-3.5 px-4 max-w-md">
                    <p className="font-bold text-slate-800">{t.subject}</p>
                    <p className="text-slate-500 mt-0.5 line-clamp-2">{t.description}</p>
                    {t.follow_up_note && (
                      <p className="text-[11px] text-teal-800 bg-teal-50 px-2 py-1 rounded-lg mt-1.5">
                        <strong>Catatan:</strong> {t.follow_up_note}
                      </p>
                    )}
                  </td>
                  <td className="py-3.5 px-4 whitespace-nowrap">
                    <span className="inline-flex items-center space-x-1 font-semibold text-slate-700">
                      <UserCheck className="w-3.5 h-3.5 text-teal-600" />
                      <span>{t.assigned_to_name}</span>
                    </span>
                  </td>
                  <td className="py-3.5 px-4 text-center whitespace-nowrap">
                    <span
                      className={`px-2.5 py-0.5 rounded-full text-[10px] font-bold ${
                        t.status === 'resolved'
                          ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                          : t.status === 'in_progress'
                          ? 'bg-teal-50 text-teal-700 border border-teal-200'
                          : 'bg-amber-50 text-amber-800 border border-amber-200'
                      }`}
                    >
                      {t.status === 'resolved' ? 'Selesai' : t.status === 'in_progress' ? 'Diproses' : 'Baru'}
                    </span>
                  </td>
                  <td className="py-3.5 px-4 text-right whitespace-nowrap">
                    <button
                      type="button"
                      onClick={() => openFollowUp(t)}
                      className="px-3 py-1.5 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-[11px] font-bold cursor-pointer"
                    >
                      Tindak Lanjuti
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      {/* Modal Buat Tiket */}
      {isModalOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-3 sm:p-4 pb-[max(0.75rem,env(safe-area-inset-bottom,0px))]">
          <div className="bg-white rounded-2xl shadow-2xl w-full max-w-md max-h-[90dvh] flex flex-col overflow-hidden border border-slate-200">
            <div className="px-4 py-3 border-b border-slate-100 flex items-center justify-between shrink-0">
              <h3 className="font-bold text-sm text-slate-800">Catat Tiket Bantuan Tenant</h3>
              <button
                type="button"
                onClick={() => setIsModalOpen(false)}
                aria-label="Tutup"
                className="w-11 h-11 min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100 cursor-pointer"
              >
                <X className="w-4 h-4" />
              </button>
            </div>
            <form onSubmit={handleCreate} className="p-4 sm:p-5 space-y-3.5 text-xs overflow-y-auto flex-1 min-h-0">
              <div>
                <label className="block font-bold text-slate-700 mb-1">Organisasi Tenant</label>
                <select
                  value={tenantId}
                  onChange={(e) => setTenantId(e.target.value)}
                  className="w-full min-h-[44px] px-3 py-2 border border-slate-200 rounded-xl bg-white"
                >
                  {tenants.map((ten) => (
                    <option key={ten.id} value={ten.id}>
                      {ten.name}
                    </option>
                  ))}
                </select>
              </div>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="block font-bold text-slate-700 mb-1">Prioritas</label>
                  <select
                    value={priority}
                    onChange={(e) => setPriority(e.target.value as any)}
                    className="w-full min-h-[44px] px-3 py-2 border border-slate-200 rounded-xl bg-white"
                  >
                    <option value="low">Rendah</option>
                    <option value="normal">Normal</option>
                    <option value="high">Tinggi / Mendesak</option>
                  </select>
                </div>
                <div>
                  <label className="block font-bold text-slate-700 mb-1">Penanggung Jawab</label>
                  <select
                    value={assignedPicId}
                    onChange={(e) => setAssignedPicId(e.target.value)}
                    className="w-full min-h-[44px] px-3 py-2 border border-slate-200 rounded-xl bg-white"
                  >
                    <option value="">-- Belum Ditugaskan --</option>
                    {staffOptions.map((s) => (
                      <option key={s.id} value={s.id}>
                        {s.name}
                      </option>
                    ))}
                  </select>
                </div>
              </div>
              <div>
                <label className="block font-bold text-slate-700 mb-1">Subjek Kendala</label>
                <input
                  type="text"
                  required
                  value={subject}
                  onChange={(e) => setSubject(e.target.value)}
                  placeholder="Contoh: Kendala Printer Thermal 58mm"
                  className="w-full min-h-[44px] px-3 py-2 border border-slate-200 rounded-xl"
                />
              </div>
              <div>
                <label className="block font-bold text-slate-700 mb-1">Deskripsi</label>
                <textarea
                  rows={3}
                  required
                  value={description}
                  onChange={(e) => setDescription(e.target.value)}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl"
                />
              </div>
              <div className="flex justify-end space-x-2 pt-2">
                <button
                  type="button"
                  onClick={() => setIsModalOpen(false)}
                  className="min-h-[44px] px-4 py-2 bg-slate-100 text-slate-700 rounded-xl font-bold cursor-pointer"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={saving}
                  className="min-h-[44px] px-4 py-2 bg-[#0D9488] text-white rounded-xl font-bold cursor-pointer disabled:opacity-50"
                >
                  {saving ? 'Menyimpan...' : 'Simpan Tiket'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Modal Tindak Lanjut Tiket */}
      {activeTicket && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-3 sm:p-4 pb-[max(0.75rem,env(safe-area-inset-bottom,0px))]">
          <div className="bg-white rounded-2xl shadow-2xl w-full max-w-md max-h-[90dvh] flex flex-col overflow-hidden border border-slate-200">
            <div className="px-4 py-3 border-b border-slate-100 flex items-center justify-between shrink-0">
              <h3 className="font-bold text-sm text-slate-800 truncate">Tindak Lanjut {activeTicket.ticket_code}</h3>
              <button
                type="button"
                onClick={() => setActiveTicket(null)}
                aria-label="Tutup"
                className="w-11 h-11 min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100 cursor-pointer shrink-0"
              >
                <X className="w-4 h-4" />
              </button>
            </div>
            <form onSubmit={handleSaveFollowUp} className="p-4 sm:p-5 space-y-3.5 text-xs overflow-y-auto flex-1 min-h-0">
              <div>
                <label className="block font-bold text-slate-700 mb-1">Penanggung Jawab (PIC)</label>
                <select
                  value={editPicId}
                  onChange={(e) => setEditPicId(e.target.value)}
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
                <label className="block font-bold text-slate-700 mb-1">Status Tiket</label>
                <select
                  value={editStatus}
                  onChange={(e) => setEditStatus(e.target.value as any)}
                  className="w-full min-h-[44px] px-3 py-2 border border-slate-200 rounded-xl font-semibold bg-white"
                >
                  <option value="open">Baru</option>
                  <option value="in_progress">Diproses</option>
                  <option value="resolved">Selesai</option>
                </select>
              </div>
              <div>
                <label className="block font-bold text-slate-700 mb-1">Catatan Tindak Lanjut / Solusi</label>
                <textarea
                  rows={3}
                  value={editNote}
                  onChange={(e) => setEditNote(e.target.value)}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl"
                />
              </div>
              <div className="flex justify-end space-x-2 pt-2">
                <button
                  type="button"
                  onClick={() => setActiveTicket(null)}
                  className="min-h-[44px] px-4 py-2 bg-slate-100 text-slate-700 rounded-xl font-bold cursor-pointer"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={updating}
                  className="min-h-[44px] px-4 py-2 bg-[#0D9488] text-white rounded-xl font-bold cursor-pointer disabled:opacity-50"
                >
                  {updating ? 'Menyimpan...' : 'Simpan'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
