import React, { useState, useEffect, useMemo } from 'react';
import { usePosStore } from '../../stores/usePosStore';
import { crmService } from '../../services/api/crmService';
import {
  UserCheck,
  Search,
  Plus,
  Check,
  X,
  Loader2,
  Phone,
  Trash2,
  User,
  Truck,
  AlertCircle,
} from 'lucide-react';

interface RecipientRecord {
  id: number;
  customer_id: number | null;
  name: string;
  phone?: string | null;
  notes?: string | null;
}

interface RecipientSelectModalProps {
  isOpen: boolean;
  onClose: () => void;
}

export const RecipientSelectModal: React.FC<RecipientSelectModalProps> = ({ isOpen, onClose }) => {
  const {
    customerId,
    customerName,
    customerPhone,
    recipientId,
    recipientName,
    recipientPhone,
    recipientNotes,
    recipientMode,
    enableRecipients,
    setRecipient,
    setCustomerRecipients,
    clearCustomerRecipients,
  } = usePosStore();

  const isGuestCustomer = !customerId || customerName === 'Pelanggan Umum';

  const [recipients, setRecipients] = useState<RecipientRecord[]>([]);
  const [search, setSearch] = useState('');
  const [activeForm, setActiveForm] = useState<'none' | 'permanent' | 'other'>('none');
  const [newName, setNewName] = useState('');
  const [newPhone, setNewPhone] = useState('');
  const [newNotes, setNewNotes] = useState('');
  const [isLoading, setIsLoading] = useState(false);
  const [isSaving, setIsSaving] = useState(false);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);

  useEffect(() => {
    if (!isOpen || recipientMode === 'off' || !enableRecipients) return;
    setSearch('');
    setActiveForm('none');
    setNewName('');
    setNewPhone('');
    setNewNotes('');
    setErrorMsg(null);

    if (isGuestCustomer) {
      setRecipients([]);
      clearCustomerRecipients();
      setIsLoading(false);
      return;
    }

    let cancelled = false;
    setIsLoading(true);

    crmService
      .getRecipients(customerId)
      .then((data) => {
        if (!cancelled) {
          const list = Array.isArray(data) ? data : [];
          setRecipients(list);
          setCustomerRecipients(list);
        }
      })
      .catch(() => {
        if (!cancelled) {
          setRecipients([]);
          clearCustomerRecipients();
        }
      })
      .finally(() => {
        if (!cancelled) {
          setIsLoading(false);
        }
      });

    return () => {
      cancelled = true;
    };
  }, [isOpen, customerId, isGuestCustomer, setCustomerRecipients, clearCustomerRecipients]);

  const filtered = useMemo(() => {
    const q = search.trim().toLowerCase();
    if (!q) return recipients;
    return recipients.filter(
      (r) =>
        r.name.toLowerCase().includes(q) ||
        (r.phone && r.phone.toLowerCase().includes(q)) ||
        (r.notes && r.notes.toLowerCase().includes(q))
    );
  }, [recipients, search]);

  if (!isOpen || recipientMode === 'off' || !enableRecipients) return null;

  const openForm = (mode: 'permanent' | 'other') => {
    setErrorMsg(null);
    setNewName('');
    setNewPhone('');
    setNewNotes('');
    setActiveForm((prev) => (prev === mode ? 'none' : mode));
  };

  const handleSelectSameAsBuyer = () => {
    setRecipient({
      id: null,
      name: customerName,
      phone: customerPhone,
      notes: '',
    });
    onClose();
  };

  const handleSelectRecipient = (r: RecipientRecord) => {
    setRecipient({
      id: r.id,
      name: r.name,
      phone: r.phone || '',
      notes: r.notes || '',
    });
    onClose();
  };

  const handleClearRecipient = () => {
    setRecipient(null);
    onClose();
  };

  const handleSavePermanentRecipient = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!newName.trim() || isSaving || isGuestCustomer) return;

    setIsSaving(true);
    setErrorMsg(null);
    try {
      const created = await crmService.createRecipient({
        customer_id: customerId,
        name: newName.trim(),
        phone: newPhone.trim() || undefined,
        notes: newNotes.trim() || undefined,
      });

      const nextList = [created, ...recipients];
      setRecipients(nextList);
      setCustomerRecipients(nextList);
      setRecipient({
        id: created.id,
        name: created.name,
        phone: created.phone || '',
        notes: created.notes || '',
      });
      setActiveForm('none');
      onClose();
    } catch (err: any) {
      setErrorMsg(err?.response?.data?.message || err.message || 'Gagal menyimpan penerima baru.');
    } finally {
      setIsSaving(false);
    }
  };

  const handleSaveOtherRecipient = (e: React.FormEvent) => {
    e.preventDefault();
    if (!newName.trim()) return;

    setRecipient({
      id: null,
      name: newName.trim(),
      phone: newPhone.trim() || '',
      notes: newNotes.trim() || '',
    });
    setActiveForm('none');
    onClose();
  };

  const handleDeleteRecipient = async (e: React.MouseEvent, id: number) => {
    e.stopPropagation();
    try {
      await crmService.deleteRecipient(id);
      const nextList = recipients.filter((r) => r.id !== id);
      setRecipients(nextList);
      setCustomerRecipients(nextList);
      if (recipientId === id) {
        setRecipient(null);
      }
    } catch {
      // ignore error silently
    }
  };

  const isCustomOtherActive = Boolean(recipientName && !recipientId && recipientName !== customerName);

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4 animate-fade-in">
      <div className="bg-white rounded-3xl shadow-2xl max-w-md w-full overflow-hidden border border-slate-100 flex flex-col max-h-[88vh]">
        {/* Header */}
        <div className="p-5 border-b border-slate-100 flex items-center justify-between bg-slate-50/70">
          <div className="flex items-center space-x-2.5">
            <div className="w-9 h-9 rounded-xl bg-teal-500/10 text-[#0D9488] flex items-center justify-center">
              <UserCheck className="w-5 h-5" />
            </div>
            <div>
              <h3 className="text-base font-black text-slate-900">Pilih Penerima Barang</h3>
              <p className="text-[11px] text-slate-500 font-medium">
                Pelanggan: <span className="font-bold text-slate-700">{customerName}</span>
              </p>
            </div>
          </div>
          <button
            type="button"
            onClick={onClose}
            className="p-1.5 text-slate-400 hover:text-slate-600 rounded-lg hover:bg-slate-200/50 cursor-pointer"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        {/* Notice saat mode wajib aktif */}
        {recipientMode === 'required' && !recipientName && (
          <div className="px-4 py-2.5 bg-amber-50 border-b border-amber-200 flex items-center gap-2 text-[11px] font-bold text-amber-900">
            <AlertCircle className="w-4 h-4 text-amber-600 shrink-0" />
            <span>Penerima wajib dipilih atau diisi sebelum menyelesaikan transaksi.</span>
          </div>
        )}

        {/* Quick Actions + Search */}
        <div className="p-4 border-b border-slate-100 space-y-2.5">
          <div className="flex items-center gap-2">
            <button
              type="button"
              onClick={handleSelectSameAsBuyer}
              className={`flex-1 py-2 px-3 rounded-xl border text-xs font-bold flex items-center justify-center space-x-1.5 transition-all cursor-pointer ${
                recipientName === customerName && !recipientId
                  ? 'bg-teal-50 border-[#0D9488] text-[#0F766E]'
                  : 'bg-slate-50 border-slate-200 text-slate-700 hover:border-[#0D9488]'
              }`}
            >
              <User className="w-3.5 h-3.5 text-[#0D9488]" />
              <span className="truncate">Sama dengan Pembeli</span>
            </button>

            {recipientName && recipientMode !== 'required' && (
              <button
                type="button"
                onClick={handleClearRecipient}
                className="py-2 px-3 rounded-xl border border-slate-200 text-xs font-semibold text-slate-500 hover:text-rose-600 hover:border-rose-200 hover:bg-rose-50 transition-all cursor-pointer"
              >
                Reset
              </button>
            )}
          </div>

          <div className="relative">
            <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
            <input
              type="text"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder="Cari nama, no. HP, atau keterangan penerima..."
              className="w-full pl-9 pr-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#0D9488] focus:bg-white"
            />
          </div>

          <div className="grid grid-cols-2 gap-2">
            <button
              type="button"
              disabled={isGuestCustomer}
              onClick={() => openForm('permanent')}
              title={
                isGuestCustomer
                  ? 'Pilih pelanggan terdaftar terlebih dahulu untuk menyimpan penerima tetap'
                  : 'Tambah penerima tetap yang terhubung ke pelanggan ini'
              }
              className={`min-h-[38px] px-3 py-2 rounded-xl text-xs font-bold flex items-center justify-center space-x-1.5 border transition-all ${
                isGuestCustomer
                  ? 'bg-slate-100 border-slate-200 text-slate-400 cursor-not-allowed'
                  : activeForm === 'permanent'
                  ? 'bg-[#0F766E] border-[#0F766E] text-white cursor-pointer'
                  : 'bg-[#0D9488] hover:bg-[#0F766E] border-[#0D9488] text-white cursor-pointer'
              }`}
            >
              <Plus className="w-3.5 h-3.5 shrink-0" />
              <span className="truncate">Tambah Penerima Baru</span>
            </button>

            <button
              type="button"
              onClick={() => openForm('other')}
              title="Input penerima insidental seperti kurir atau jasa ekspedisi tanpa menyimpan ke daftar pelanggan"
              className={`min-h-[38px] px-3 py-2 rounded-xl text-xs font-bold flex items-center justify-center space-x-1.5 border transition-all cursor-pointer ${
                activeForm === 'other'
                  ? 'bg-indigo-600 border-indigo-600 text-white'
                  : 'bg-indigo-50 hover:bg-indigo-100 border-indigo-200 text-indigo-800'
              }`}
            >
              <Truck className="w-3.5 h-3.5 shrink-0" />
              <span className="truncate">+ Penerima Lain</span>
            </button>
          </div>
        </div>

        {/* Form Tambah Penerima Tetap (terhubung ke customer_id) */}
        {activeForm === 'permanent' && !isGuestCustomer && (
          <form onSubmit={handleSavePermanentRecipient} className="p-4 bg-teal-50/70 border-b border-teal-100 space-y-2.5">
            <div>
              <h4 className="text-xs font-extrabold text-[#0F766E]">
                + Tambah Penerima Baru ({customerName})
              </h4>
              <p className="text-[10px] text-teal-800/80">
                Penerima akan tersimpan permanen dan otomatis terhubung ke pelanggan ini.
              </p>
            </div>
            {errorMsg && <p className="text-[11px] text-rose-600 font-semibold">{errorMsg}</p>}
            <input
              type="text"
              required
              value={newName}
              onChange={(e) => setNewName(e.target.value)}
              placeholder="Nama penerima (wajib)"
              autoFocus
              className="w-full px-3 py-2 text-xs bg-white border border-teal-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#0D9488]"
            />
            <div className="grid grid-cols-2 gap-2">
              <input
                type="text"
                value={newPhone}
                onChange={(e) => setNewPhone(e.target.value)}
                placeholder="No. HP (opsional)"
                className="w-full px-3 py-2 text-xs bg-white border border-teal-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#0D9488]"
              />
              <input
                type="text"
                value={newNotes}
                onChange={(e) => setNewNotes(e.target.value)}
                placeholder="Keterangan (opsional)"
                className="w-full px-3 py-2 text-xs bg-white border border-teal-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#0D9488]"
              />
            </div>
            <div className="flex justify-end space-x-2">
              <button
                type="button"
                onClick={() => setActiveForm('none')}
                className="px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-200/60 rounded-lg cursor-pointer"
              >
                Batal
              </button>
              <button
                type="submit"
                disabled={isSaving || !newName.trim()}
                className="px-3.5 py-1.5 bg-[#0D9488] hover:bg-[#0F766E] text-white text-xs font-bold rounded-lg flex items-center space-x-1 disabled:opacity-50 cursor-pointer"
              >
                {isSaving && <Loader2 className="w-3.5 h-3.5 animate-spin" />}
                <span>Simpan &amp; Pilih</span>
              </button>
            </div>
          </form>
        )}

        {/* Form Penerima Lain (Ekspedisi / Sekali Pakai) */}
        {activeForm === 'other' && (
          <form onSubmit={handleSaveOtherRecipient} className="p-4 bg-indigo-50/70 border-b border-indigo-100 space-y-2.5">
            <div>
              <h4 className="text-xs font-extrabold text-indigo-900">
                + Penerima Lain (Ekspedisi / Insidental)
              </h4>
              <p className="text-[10px] text-indigo-800/80">
                Hanya dicatat pada transaksi ini tanpa menambah pelanggan baru atau daftar tetap.
              </p>
            </div>
            <input
              type="text"
              required
              value={newName}
              onChange={(e) => setNewName(e.target.value)}
              placeholder="Nama penerima / kurir / ekspedisi (wajib)"
              autoFocus
              className="w-full px-3 py-2 text-xs bg-white border border-indigo-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500"
            />
            <div className="grid grid-cols-2 gap-2">
              <input
                type="text"
                value={newPhone}
                onChange={(e) => setNewPhone(e.target.value)}
                placeholder="No. HP (opsional)"
                className="w-full px-3 py-2 text-xs bg-white border border-indigo-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500"
              />
              <input
                type="text"
                value={newNotes}
                onChange={(e) => setNewNotes(e.target.value)}
                placeholder="Keterangan / Resi / Plat"
                className="w-full px-3 py-2 text-xs bg-white border border-indigo-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500"
              />
            </div>
            <div className="flex justify-end space-x-2">
              <button
                type="button"
                onClick={() => setActiveForm('none')}
                className="px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-200/60 rounded-lg cursor-pointer"
              >
                Batal
              </button>
              <button
                type="submit"
                disabled={!newName.trim()}
                className="px-3.5 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold rounded-lg flex items-center space-x-1 disabled:opacity-50 cursor-pointer"
              >
                <Check className="w-3.5 h-3.5" />
                <span>Pakai untuk Transaksi Ini</span>
              </button>
            </div>
          </form>
        )}

        {/* List Penerima */}
        <div className="p-4 overflow-y-auto space-y-2 flex-1">
          {isCustomOtherActive && (
            <div className="p-3 rounded-2xl border border-indigo-300 bg-indigo-50/70 flex items-center justify-between gap-2">
              <div className="min-w-0">
                <div className="flex items-center space-x-1.5">
                  <Truck className="w-3.5 h-3.5 text-indigo-600 shrink-0" />
                  <p className="text-xs font-extrabold text-indigo-950 truncate">
                    {recipientName} <span className="font-semibold text-indigo-700">(Penerima Lain)</span>
                  </p>
                </div>
                {(recipientPhone || recipientNotes) && (
                  <p className="text-[11px] text-indigo-800 truncate mt-0.5">
                    {[recipientPhone, recipientNotes].filter(Boolean).join(' • ')}
                  </p>
                )}
              </div>
              <Check className="w-4 h-4 text-indigo-600 shrink-0" />
            </div>
          )}

          {isLoading ? (
            <div className="py-10 flex flex-col items-center justify-center text-slate-400">
              <Loader2 className="w-6 h-6 animate-spin text-[#0D9488] mb-2" />
              <p className="text-xs font-medium">Memuat daftar penerima {customerName}...</p>
            </div>
          ) : isGuestCustomer ? (
            <div className="py-8 text-center text-slate-400 space-y-1.5">
              <Truck className="w-9 h-9 mx-auto stroke-1 text-slate-300" />
              <p className="text-xs font-bold text-slate-600">Pelanggan Umum tidak memiliki daftar penerima tetap.</p>
              <p className="text-[11px] text-slate-400">
                Pilih &ldquo;Sama dengan Pembeli&rdquo; atau klik &ldquo;+ Penerima Lain&rdquo; untuk pengambil barang / ekspedisi.
              </p>
            </div>
          ) : filtered.length === 0 ? (
            <div className="py-8 text-center text-slate-400 space-y-1.5">
              <UserCheck className="w-9 h-9 mx-auto stroke-1 text-slate-300" />
              <p className="text-xs font-bold text-slate-600">
                {customerName} belum memiliki daftar penerima.
              </p>
              <p className="text-[11px] text-slate-400">
                Klik &ldquo;+ Tambah Penerima Baru&rdquo; untuk simpan permanen, atau &ldquo;+ Penerima Lain&rdquo; untuk ekspedisi.
              </p>
            </div>
          ) : (
            filtered.map((r) => {
              const isSelected = recipientId === r.id;
              return (
                <div
                  key={r.id}
                  onClick={() => handleSelectRecipient(r)}
                  className={`p-3 rounded-2xl border flex items-center justify-between gap-3 cursor-pointer transition-all ${
                    isSelected
                      ? 'bg-teal-50 border-[#0D9488] shadow-2xs'
                      : 'bg-white border-slate-200 hover:border-teal-300 hover:bg-slate-50/70'
                  }`}
                >
                  <div className="min-w-0 flex-1">
                    <div className="flex items-center space-x-2">
                      <p className="text-xs font-extrabold text-slate-900 truncate">{r.name}</p>
                      {isSelected && <Check className="w-3.5 h-3.5 text-[#0D9488] shrink-0" />}
                    </div>
                    {r.phone && (
                      <p className="text-[11px] text-slate-500 flex items-center space-x-1 mt-0.5 tabular-nums">
                        <Phone className="w-3 h-3" />
                        <span>{r.phone}</span>
                      </p>
                    )}
                    {r.notes && <p className="text-[11px] text-slate-500 truncate mt-0.5">{r.notes}</p>}
                  </div>
                  <button
                    type="button"
                    onClick={(e) => handleDeleteRecipient(e, r.id)}
                    className="p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-colors cursor-pointer"
                    title="Hapus penerima"
                  >
                    <Trash2 className="w-3.5 h-3.5" />
                  </button>
                </div>
              );
            })
          )}
        </div>
      </div>
    </div>
  );
};
