import React, { useEffect, useState } from 'react';
import {
  Check,
  Plus,
  Search,
  User,
  UserCheck,
  UtensilsCrossed,
  X,
} from 'lucide-react';
import { ktipenPosService, type PosTable } from '../../../services/api/ktipenPosService';

export interface SelectedCustomer {
  id: number | null;
  name: string;
  phone?: string | null;
}

export interface SelectedRecipient {
  id: number | null;
  name: string;
  phone?: string | null;
  notes?: string | null;
}

interface CustomerModalProps {
  isOpen: boolean;
  onClose: () => void;
  onSelect: (customer: SelectedCustomer, recipient?: SelectedRecipient | null) => void;
}

export const KtipenCustomerModal: React.FC<CustomerModalProps> = ({ isOpen, onClose, onSelect }) => {
  const [search, setSearch] = useState('');
  const [items, setItems] = useState<any[]>([]);
  const [loading, setLoading] = useState(false);
  const [showAdd, setShowAdd] = useState(false);
  const [newName, setNewName] = useState('');
  const [newPhone, setNewPhone] = useState('');
  const [newAddress, setNewAddress] = useState('');
  const [saving, setSaving] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  useEffect(() => {
    if (!isOpen) return;
    let active = true;
    setLoading(true);
    ktipenPosService
      .searchCustomers(search)
      .then((list) => {
        if (active) setItems(list);
      })
      .catch(() => {
        if (active) setItems([]);
      })
      .finally(() => {
        if (active) setLoading(false);
      });
    return () => {
      active = false;
    };
  }, [isOpen, search]);

  if (!isOpen) return null;

  const handleCreate = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!newName.trim()) return;
    setSaving(true);
    setErr(null);
    try {
      const created = await ktipenPosService.createCustomer({
        name: newName.trim(),
        phone: newPhone.trim() || undefined,
        address: newAddress.trim() || undefined,
      });
      onSelect({ id: created.id, name: created.name, phone: created.phone });
      setNewName('');
      setNewPhone('');
      setNewAddress('');
      setShowAdd(false);
      onClose();
    } catch (e: any) {
      setErr(e?.response?.data?.message || 'Gagal menambah pelanggan.');
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-end sm:items-center justify-center p-0 sm:p-4">
      <div className="bg-white w-full sm:max-w-md rounded-t-2xl sm:rounded-2xl overflow-hidden max-h-[85vh] flex flex-col shadow-2xl">
        <div className="px-4 py-3 border-b border-slate-200 flex items-center justify-between">
          <div className="flex items-center gap-2">
            <User className="w-5 h-5 text-teal-600" />
            <h2 className="text-[17px] font-bold text-slate-900">Pilih Pelanggan</h2>
          </div>
          <button type="button" onClick={onClose} className="h-9 w-9 inline-flex items-center justify-center text-slate-500">
            <X className="w-5 h-5" />
          </button>
        </div>

        <div className="p-4 space-y-3 overflow-y-auto">
          {!showAdd ? (
            <>
              <div className="flex gap-2">
                <div className="relative flex-1">
                  <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                  <input
                    type="text"
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                    placeholder="Cari nama atau nomor HP..."
                    className="w-full h-10 pl-9 pr-3 rounded-lg border border-slate-300 text-[13px]"
                    autoFocus
                  />
                </div>
                <button
                  type="button"
                  onClick={() => setShowAdd(true)}
                  className="h-10 px-3 rounded-lg bg-teal-600 text-white text-[12px] font-bold inline-flex items-center gap-1 shrink-0"
                >
                  <Plus className="w-4 h-4" /> Baru
                </button>
              </div>

              <button
                type="button"
                onClick={() => {
                  onSelect({ id: null, name: 'Pelanggan Umum', phone: null });
                  onClose();
                }}
                className="w-full p-2.5 rounded-xl border border-slate-200 hover:bg-slate-50 text-left text-[13px] font-semibold text-slate-700"
              >
                Pelanggan Umum (Walk-In)
              </button>

              <div className="divide-y divide-slate-100 border border-slate-200 rounded-xl max-h-64 overflow-y-auto">
                {loading ? (
                  <div className="p-4 text-center text-[12px] text-slate-400">Memuat pelanggan...</div>
                ) : items.length === 0 ? (
                  <div className="p-4 text-center text-[12px] text-slate-400">Pelanggan tidak ditemukan.</div>
                ) : (
                  items.map((c) => {
                    const custRecipients: any[] = Array.isArray(c.recipients) ? c.recipients : [];
                    return (
                      <div key={c.id} className="p-3 hover:bg-teal-50/30 space-y-2">
                        <button
                          type="button"
                          onClick={() => {
                            onSelect({ id: c.id, name: c.name, phone: c.phone }, null);
                            onClose();
                          }}
                          className="w-full text-left flex items-center justify-between gap-2"
                        >
                          <div className="min-w-0">
                            <div className="text-[13px] font-semibold text-slate-900 truncate">{c.name}</div>
                            <div className="text-[11px] text-slate-500 truncate">
                              {c.customer_code} {c.phone ? `• ${c.phone}` : ''}
                            </div>
                          </div>
                          <Check className="w-4 h-4 text-teal-600 shrink-0 opacity-60" />
                        </button>
                        {custRecipients.length > 0 && (
                          <div className="pl-2 border-l-2 border-teal-200 space-y-1">
                            <div className="text-[10px] font-bold uppercase tracking-wider text-slate-400">
                              Penerima Barang ({custRecipients.length})
                            </div>
                            <div className="flex flex-wrap gap-1.5">
                              {custRecipients.map((r) => (
                                <button
                                  key={r.id}
                                  type="button"
                                  onClick={() => {
                                    onSelect(
                                      { id: c.id, name: c.name, phone: c.phone },
                                      { id: r.id, name: r.name, phone: r.phone, notes: r.notes }
                                    );
                                    onClose();
                                  }}
                                  className="px-2 py-1 rounded-lg bg-teal-50 hover:bg-teal-100 border border-teal-200 text-teal-800 text-[11px] font-semibold inline-flex items-center gap-1"
                                >
                                  <UserCheck className="w-3 h-3 shrink-0" />
                                  <span>{r.name}</span>
                                  {r.phone && <span className="text-teal-600 font-normal">({r.phone})</span>}
                                </button>
                              ))}
                            </div>
                          </div>
                        )}
                      </div>
                    );
                  })
                )}
              </div>
            </>
          ) : (
            <form onSubmit={handleCreate} className="space-y-3">
              {err && <div className="text-[12px] text-rose-700 bg-rose-50 p-2 rounded-lg">{err}</div>}
              <div>
                <label className="block text-[12px] font-semibold text-slate-700 mb-1">Nama Pelanggan *</label>
                <input
                  type="text"
                  required
                  value={newName}
                  onChange={(e) => setNewName(e.target.value)}
                  placeholder="Nama lengkap"
                  className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[13px]"
                />
              </div>
              <div>
                <label className="block text-[12px] font-semibold text-slate-700 mb-1">No. HP / WhatsApp</label>
                <input
                  type="text"
                  value={newPhone}
                  onChange={(e) => setNewPhone(e.target.value)}
                  placeholder="08xxxxxxxxxx"
                  className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[13px]"
                />
              </div>
              <div>
                <label className="block text-[12px] font-semibold text-slate-700 mb-1">Alamat</label>
                <input
                  type="text"
                  value={newAddress}
                  onChange={(e) => setNewAddress(e.target.value)}
                  placeholder="Opsional"
                  className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[13px]"
                />
              </div>
              <div className="flex gap-2">
                <button
                  type="button"
                  onClick={() => setShowAdd(false)}
                  className="flex-1 h-10 rounded-lg border border-slate-300 text-[13px] font-semibold"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={saving}
                  className="flex-1 h-10 rounded-lg bg-teal-600 text-white text-[13px] font-bold"
                >
                  {saving ? 'Menyimpan...' : 'Simpan & Pilih'}
                </button>
              </div>
            </form>
          )}
        </div>
      </div>
    </div>
  );
};

interface RecipientModalProps {
  isOpen: boolean;
  onClose: () => void;
  customerId: number | null;
  customerName: string;
  recipients: any[];
  onRecipientsChanged: (list: any[]) => void;
  onSelect: (recipient: SelectedRecipient | null) => void;
}

export const KtipenRecipientModal: React.FC<RecipientModalProps> = ({
  isOpen,
  onClose,
  customerId,
  customerName,
  recipients,
  onRecipientsChanged,
  onSelect,
}) => {
  const [name, setName] = useState('');
  const [phone, setPhone] = useState('');
  const [notes, setNotes] = useState('');
  const [saving, setSaving] = useState(false);

  if (!isOpen) return null;

  const handleSaveManualOrDb = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!name.trim()) return;
    setSaving(true);
    try {
      if (customerId) {
        const created = await ktipenPosService.createRecipient(customerId, {
          name: name.trim(),
          phone: phone.trim() || undefined,
          notes: notes.trim() || undefined,
        });
        onRecipientsChanged([created, ...recipients]);
        onSelect({ id: created.id, name: created.name, phone: created.phone, notes: created.notes });
      } else {
        onSelect({ id: null, name: name.trim(), phone: phone.trim() || null, notes: notes.trim() || null });
      }
      setName('');
      setPhone('');
      setNotes('');
      onClose();
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-end sm:items-center justify-center p-0 sm:p-4">
      <div className="bg-white w-full sm:max-w-md rounded-t-2xl sm:rounded-2xl overflow-hidden max-h-[85vh] flex flex-col shadow-2xl">
        <div className="px-4 py-3 border-b border-slate-200 flex items-center justify-between">
          <div className="flex items-center gap-2">
            <UserCheck className="w-5 h-5 text-teal-600" />
            <div>
              <h2 className="text-[16px] font-bold text-slate-900">Penerima Barang</h2>
              <p className="text-[11px] text-slate-500">Pelanggan: {customerName}</p>
            </div>
          </div>
          <button type="button" onClick={onClose} className="h-9 w-9 inline-flex items-center justify-center text-slate-500">
            <X className="w-5 h-5" />
          </button>
        </div>

        <div className="p-4 space-y-3 overflow-y-auto">
          {recipients.length > 0 && (
            <div className="space-y-1.5">
              <div className="text-[12px] font-bold text-slate-700">Daftar Penerima Tersimpan</div>
              <div className="divide-y divide-slate-100 border border-slate-200 rounded-xl max-h-44 overflow-y-auto">
                {recipients.map((r) => (
                  <button
                    key={r.id}
                    type="button"
                    onClick={() => {
                      onSelect({ id: r.id, name: r.name, phone: r.phone, notes: r.notes });
                      onClose();
                    }}
                    className="w-full p-2.5 text-left hover:bg-teal-50/50 flex items-center justify-between gap-2"
                  >
                    <div className="min-w-0">
                      <div className="text-[13px] font-semibold text-slate-900 truncate">{r.name}</div>
                      <div className="text-[11px] text-slate-500 truncate">
                        {[r.phone, r.notes].filter(Boolean).join(' • ') || 'Tanpa detail tambahan'}
                      </div>
                    </div>
                    <Check className="w-4 h-4 text-teal-600 shrink-0" />
                  </button>
                ))}
              </div>
            </div>
          )}

          <form onSubmit={handleSaveManualOrDb} className="space-y-2.5 pt-2 border-t border-slate-100">
            <div className="text-[12px] font-bold text-slate-700">
              {customerId ? 'Tambah Penerima Baru ke Pelanggan' : 'Isi Penerima Barang'}
            </div>
            <input
              type="text"
              required
              value={name}
              onChange={(e) => setName(e.target.value)}
              placeholder="Nama penerima barang *"
              className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[13px]"
            />
            <input
              type="text"
              value={phone}
              onChange={(e) => setPhone(e.target.value)}
              placeholder="No. HP penerima (opsional)"
              className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[13px]"
            />
            <input
              type="text"
              value={notes}
              onChange={(e) => setNotes(e.target.value)}
              placeholder="Catatan / alamat pengiriman (opsional)"
              className="w-full h-10 px-3 rounded-lg border border-slate-300 text-[13px]"
            />
            <div className="flex gap-2">
              <button
                type="button"
                onClick={() => {
                  onSelect(null);
                  onClose();
                }}
                className="h-10 px-3 rounded-lg border border-slate-300 text-[12px] font-semibold text-slate-600"
              >
                Kosongkan
              </button>
              <button
                type="submit"
                disabled={saving}
                className="flex-1 h-10 rounded-lg bg-teal-600 hover:bg-teal-700 text-white text-[13px] font-bold"
              >
                {saving ? 'Menyimpan...' : 'Gunakan Penerima'}
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>
  );
};

interface TableModalProps {
  isOpen: boolean;
  onClose: () => void;
  branchId: number;
  tables: PosTable[];
  selectedTableId: number | null;
  onTablesUpdated: (tables: PosTable[]) => void;
  onSelect: (table: PosTable | null) => void;
}

export const KtipenTableModal: React.FC<TableModalProps> = ({
  isOpen,
  onClose,
  branchId,
  tables,
  selectedTableId,
  onTablesUpdated,
  onSelect,
}) => {
  const [tableNumber, setTableNumber] = useState('');
  const [section, setSection] = useState('Utama');
  const [capacity, setCapacity] = useState('4');
  const [saving, setSaving] = useState(false);

  if (!isOpen) return null;

  const branchTables = tables.filter((t) => t.branch_id === branchId);

  const handleAddTable = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!branchId || !tableNumber.trim()) return;
    setSaving(true);
    try {
      const created = await ktipenPosService.createTable({
        branch_id: branchId,
        table_number: tableNumber.trim(),
        section: section.trim() || 'Utama',
        capacity: Number(capacity) || 4,
      });
      onTablesUpdated([...tables, created]);
      setTableNumber('');
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="fixed inset-0 z-50 bg-slate-900/50 flex items-end sm:items-center justify-center p-0 sm:p-4">
      <div className="bg-white w-full sm:max-w-lg rounded-t-2xl sm:rounded-2xl overflow-hidden max-h-[85vh] flex flex-col shadow-2xl">
        <div className="px-4 py-3 border-b border-slate-200 flex items-center justify-between">
          <div className="flex items-center gap-2">
            <UtensilsCrossed className="w-5 h-5 text-teal-600" />
            <h2 className="text-[16px] font-bold text-slate-900">Pilih Meja F&B (Dine-In)</h2>
          </div>
          <button type="button" onClick={onClose} className="h-9 w-9 inline-flex items-center justify-center text-slate-500">
            <X className="w-5 h-5" />
          </button>
        </div>

        <div className="p-4 space-y-3 overflow-y-auto">
          {branchTables.length === 0 ? (
            <div className="p-4 text-center text-[13px] text-slate-500 bg-slate-50 rounded-xl border border-slate-200">
              Belum ada meja pada cabang ini. Tambahkan meja di bawah.
            </div>
          ) : (
            <div className="grid grid-cols-3 sm:grid-cols-4 gap-2">
              {branchTables.map((t) => {
                const isSelected = selectedTableId === t.id;
                return (
                  <button
                    key={t.id}
                    type="button"
                    onClick={() => {
                      onSelect(t);
                      onClose();
                    }}
                    className={`p-3 rounded-xl border text-left transition ${
                      isSelected
                        ? 'bg-teal-50 border-teal-600 text-teal-900'
                        : 'bg-white border-slate-200 hover:border-teal-400'
                    }`}
                  >
                    <div className="text-[14px] font-bold">Meja {t.table_number}</div>
                    <div className="text-[11px] text-slate-500">{t.section} • {t.capacity} kursi</div>
                  </button>
                );
              })}
            </div>
          )}

          <form onSubmit={handleAddTable} className="pt-3 border-t border-slate-200 flex flex-wrap gap-2">
            <input
              type="text"
              required
              value={tableNumber}
              onChange={(e) => setTableNumber(e.target.value)}
              placeholder="No. Meja (mis. 01)"
              className="flex-1 min-w-[110px] h-9 px-3 rounded-lg border border-slate-300 text-[13px]"
            />
            <input
              type="text"
              value={section}
              onChange={(e) => setSection(e.target.value)}
              placeholder="Area (Indoor/Outdoor)"
              className="w-32 h-9 px-3 rounded-lg border border-slate-300 text-[13px]"
            />
            <input
              type="number"
              min={1}
              value={capacity}
              onChange={(e) => setCapacity(e.target.value)}
              className="w-16 h-9 px-2 rounded-lg border border-slate-300 text-[13px]"
            />
            <button
              type="submit"
              disabled={saving}
              className="h-9 px-3 rounded-lg bg-teal-600 text-white text-[12px] font-bold"
            >
              {saving ? '...' : '+ Tambah'}
            </button>
          </form>
        </div>
      </div>
    </div>
  );
};
