import React, { useState, useEffect, useMemo } from 'react';
import {
  usePosStore,
  type CachedCustomer,
  type CustomerRecipientOption,
} from '../../stores/usePosStore';
import { crmService } from '../../services/api/crmService';
import { normalizePhoneE164, matchesPhoneQuery } from '../../utils/phoneNumber';
import { resolveEffectiveTierName, loadCrmSettings } from '../../utils/crmSettings';
import { User, UserCheck, Search, Plus, Check, X, Star, Loader2, Phone, Hash } from 'lucide-react';

interface CustomerSelectModalProps {
  isOpen: boolean;
  onClose: () => void;
  onCustomerSelected?: (customer: {
    id: number | null;
    name: string;
    isGuest: boolean;
    isNewlyCreated?: boolean;
    recipientAlreadyChosen?: boolean;
  }) => void;
}

const FALLBACK_CUSTOMERS: CachedCustomer[] = [
  { id: 1, customer_code: 'CUST-GUEST', name: 'Pelanggan Umum', phone: '-', type: 'Reguler', points: 0 },
];

export const CustomerSelectModal: React.FC<CustomerSelectModalProps> = ({
  isOpen,
  onClose,
  onCustomerSelected,
}) => {
  const {
    customerId,
    customerName,
    recipientId,
    recipientMode,
    enableRecipients,
    setCustomer,
    setRecipient,
    setCustomerRecipients,
    cachedCustomers,
    setCachedCustomers,
    addCachedCustomer,
  } = usePosStore();
  const isRecipientFeatureActive = recipientMode !== 'off' && enableRecipients;
  const [search, setSearch] = useState('');
  const [newCustName, setNewCustName] = useState('');
  const [newCustPhone, setNewCustPhone] = useState('');
  const [showAddForm, setShowAddForm] = useState(false);
  const [isLoading, setIsLoading] = useState(false);
  const [isSaving, setIsSaving] = useState(false);
  const [addError, setAddError] = useState<string | null>(null);

  // Stale-while-revalidate: tampilkan cache instan, lalu sinkronkan di latar belakang
  useEffect(() => {
    if (!isOpen) return;

    let cancelled = false;
    const hasCache = cachedCustomers.length > 0;
    if (!hasCache) {
      setIsLoading(true);
    }

    const syncCustomers = async () => {
      try {
        const data = await crmService.getCustomers();
        if (cancelled) return;

        if (Array.isArray(data) && data.length > 0) {
          const mapped: CachedCustomer[] = data.map((c: any) => {
            const pts = Number(
              c.loyalty_account?.current_points || c.loyaltyAccount?.current_points || c.points || 0
            );
            const explicitTier =
              c.groups && c.groups.length > 0 ? c.groups[0].group_name : undefined;
            const recipientsList: CustomerRecipientOption[] = Array.isArray(c.recipients)
              ? c.recipients
                  .filter((r: any) => r && r.name)
                  .map((r: any) => ({
                    id: Number(r.id),
                    name: String(r.name),
                    phone: r.phone || null,
                    notes: r.notes || null,
                  }))
              : [];
            return {
              id: c.id ?? null,
              customer_code:
                c.customer_code || (c.id ? `CUST-${String(c.id).padStart(3, '0')}` : undefined),
              name: c.name,
              phone: c.phone || '-',
              type: resolveEffectiveTierName(explicitTier, pts, c.customer_type),
              points: pts,
              store_credit_balance: Number(c.store_credit_balance || 0),
              recipients: recipientsList,
            };
          });

          const generalIdx = mapped.findIndex(
            (m) => m.name === 'Pelanggan Umum' || m.customer_code === 'CUST-GUEST'
          );
          if (generalIdx > 0) {
            const [generalItem] = mapped.splice(generalIdx, 1);
            mapped.unshift(generalItem);
          } else if (generalIdx === -1) {
            mapped.unshift({
              id: null,
              customer_code: 'CUST-GUEST',
              name: 'Pelanggan Umum',
              phone: '-',
              type: 'Reguler',
              points: 0,
            });
          }

          setCachedCustomers(mapped);
        } else if (!hasCache) {
          setCachedCustomers(FALLBACK_CUSTOMERS);
        }
      } catch {
        if (!cancelled && !hasCache) {
          setCachedCustomers(FALLBACK_CUSTOMERS);
        }
      } finally {
        if (!cancelled) {
          setIsLoading(false);
        }
      }
    };

    syncCustomers();
    return () => {
      cancelled = true;
    };
  }, [isOpen]);

  // Pencarian instan client-side (<1ms) berdasarkan Nama, No. HP, ID, atau Kode Pelanggan
  const filtered = useMemo(() => {
    const q = search.trim().toLowerCase();
    const list = !q
      ? [...cachedCustomers]
      : cachedCustomers.filter((c) => {
          const nameMatch = (c.name || '').toLowerCase().includes(q);
          const idMatch = c.id != null && String(c.id).includes(q);
          const codeMatch = (c.customer_code || '').toLowerCase().includes(q);
          const phoneMatch = matchesPhoneQuery(c.phone, search);
          const recipientMatch =
            Array.isArray(c.recipients) &&
            c.recipients.some(
              (r) =>
                (r.name || '').toLowerCase().includes(q) ||
                matchesPhoneQuery(r.phone || undefined, search)
            );
          return nameMatch || idMatch || codeMatch || phoneMatch || recipientMatch;
        });

    list.sort((a, b) => {
      const aIsGuest = a.name === 'Pelanggan Umum' || a.customer_code === 'CUST-GUEST';
      const bIsGuest = b.name === 'Pelanggan Umum' || b.customer_code === 'CUST-GUEST';
      if (aIsGuest && !bIsGuest) return -1;
      if (!aIsGuest && bIsGuest) return 1;
      return 0;
    });

    return list;
  }, [cachedCustomers, search, isRecipientFeatureActive]);

  if (!isOpen) return null;

  const handleSelect = (cust: CachedCustomer) => {
    const isGuest = cust.name === 'Pelanggan Umum' || cust.customer_code === 'CUST-GUEST' || !cust.id;
    setCustomer({
      id: cust.id || undefined,
      name: cust.name,
      phone: cust.phone,
      type: cust.type,
      points: cust.points || 0,
    });
    onClose();
    onCustomerSelected?.({
      id: cust.id ?? null,
      name: cust.name,
      isGuest,
      isNewlyCreated: false,
      recipientAlreadyChosen: false,
    });
  };

  const handleSelectWithRecipient = (
    cust: CachedCustomer,
    recipient: CustomerRecipientOption
  ) => {
    setCustomer({
      id: cust.id || undefined,
      name: cust.name,
      phone: cust.phone,
      type: cust.type,
      points: cust.points || 0,
    });
    if (isRecipientFeatureActive) {
      setCustomerRecipients(cust.recipients || []);
      setRecipient({
        id: recipient.id,
        name: recipient.name,
        phone: recipient.phone || '',
        notes: recipient.notes || '',
      });
    }
    onClose();
    onCustomerSelected?.({
      id: cust.id ?? null,
      name: cust.name,
      isGuest: false,
      isNewlyCreated: false,
      recipientAlreadyChosen: true,
    });
  };

  const openQuickAddWithQuery = () => {
    const q = search.trim();
    if (q) {
      const looksLikePhone = /^[\d+\-\s]{4,}$/.test(q);
      if (looksLikePhone) {
        setNewCustPhone(q);
        setNewCustName('');
      } else {
        setNewCustName(q);
        setNewCustPhone('');
      }
    }
    setShowAddForm(true);
  };

  const handleAddNew = async (e: React.FormEvent) => {
    e.preventDefault();
    setAddError(null);
    if (!newCustName.trim()) return;
    const normalizedPhone = newCustPhone.trim() ? normalizePhoneE164(newCustPhone) : undefined;
    const crmSettings = loadCrmSettings();

    if (crmSettings.requirePhoneForMember && !normalizedPhone) {
      setAddError('Nomor HP / WhatsApp wajib diisi untuk mendaftarkan member baru.');
      return;
    }

    try {
      setIsSaving(true);
      const res = await crmService.createCustomer({
        customer_type: 'individual',
        name: newCustName.trim(),
        phone: normalizedPhone,
      });

      const newId = res.data?.id || res.id || null;
      const created: CachedCustomer = {
        id: newId,
        customer_code: res.data?.customer_code || (newId ? `CUST-${String(newId).padStart(3, '0')}` : undefined),
        name: newCustName.trim(),
        phone: normalizedPhone || '-',
        type: 'Reguler',
        points: 0,
      };
      addCachedCustomer(created);
      setCustomer({
        id: newId || undefined,
        name: created.name,
        phone: created.phone,
        type: created.type,
        points: 0,
      });
      setNewCustName('');
      setNewCustPhone('');
      setShowAddForm(false);
      onClose();
      onCustomerSelected?.({
        id: newId,
        name: created.name,
        isGuest: false,
        isNewlyCreated: true,
      });
    } catch (err: any) {
      if (err?.response) {
        const msg =
          err.response?.data?.message ||
          err.response?.data?.detail ||
          'Pendaftaran member ditolak oleh aturan sistem.';
        setAddError(msg);
        return;
      }

      const fallbackCreated: CachedCustomer = {
        id: null,
        name: newCustName.trim(),
        phone: newCustPhone.trim() || '-',
        type: 'Reguler',
        points: 0,
      };
      addCachedCustomer(fallbackCreated);
      setCustomer({
        name: fallbackCreated.name,
        phone: fallbackCreated.phone,
        type: fallbackCreated.type,
        points: 0,
      });
      setNewCustName('');
      setNewCustPhone('');
      setShowAddForm(false);
      onClose();
      onCustomerSelected?.({
        id: null,
        name: fallbackCreated.name,
        isGuest: false,
        isNewlyCreated: true,
      });
    } finally {
      setIsSaving(false);
    }
  };

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
      <div className="bg-white rounded-3xl shadow-2xl max-w-md w-full overflow-hidden border border-slate-100 flex flex-col max-h-[85vh]">
        <div className="p-5 border-b border-slate-100 flex items-center justify-between bg-slate-50">
          <div className="flex items-center space-x-2">
            <div className="w-8 h-8 rounded-xl bg-teal-500/10 text-[#0D9488] flex items-center justify-center font-bold">
              <User className="w-4 h-4" />
            </div>
            <div>
              <h3 className="text-base font-black text-slate-900 leading-tight">Pilih Pelanggan</h3>
              <p className="text-[11px] text-slate-500">Cari dengan Nama Pelanggan, Penerima, No. HP, atau ID</p>
            </div>
          </div>
          <button
            type="button"
            onClick={onClose}
            aria-label="Tutup modal pelanggan"
            className="p-1.5 text-slate-400 hover:text-slate-600 rounded-lg cursor-pointer"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        <div className="p-4 border-b border-slate-100">
          <form
            onSubmit={(e) => {
              e.preventDefault();
              if (filtered.length === 1) {
                handleSelect(filtered[0]);
              }
            }}
            className="relative"
          >
            <Search className="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400" />
            <input
              type="text"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder="Ketik nama pelanggan, penerima, no. telepon (08...), atau ID..."
              className="w-full min-h-[44px] pl-10 pr-8 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium focus:ring-2 focus:ring-[#0D9488] focus:bg-white outline-none transition-colors"
              autoFocus
            />
            {search && (
              <button
                type="button"
                onClick={() => setSearch('')}
                aria-label="Hapus pencarian"
                className="absolute right-2.5 top-1/2 -translate-y-1/2 p-1 text-slate-400 hover:text-slate-600"
              >
                <X className="w-3.5 h-3.5" />
              </button>
            )}
          </form>
        </div>

        <div className="p-4 overflow-y-auto space-y-2 flex-1">
          {isLoading && cachedCustomers.length === 0 ? (
            <div className="py-8 text-center text-slate-400">
              <Loader2 className="w-6 h-6 mx-auto animate-spin text-teal-600 mb-2" />
              <p className="text-xs">Memuat data pelanggan...</p>
            </div>
          ) : filtered.length === 0 ? (
            <div className="py-8 text-center space-y-3">
              <p className="text-xs text-slate-500">
                Pelanggan <span className="font-bold text-slate-700">&ldquo;{search}&rdquo;</span> tidak ditemukan.
              </p>
              {search.trim() && (
                <button
                  type="button"
                  onClick={openQuickAddWithQuery}
                  className="inline-flex items-center space-x-1.5 px-4 py-2.5 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-bold shadow-xs transition-colors cursor-pointer"
                >
                  <Plus className="w-4 h-4" />
                  <span>Tambah Pelanggan Baru: &ldquo;{search.trim()}&rdquo;</span>
                </button>
              )}
            </div>
          ) : (
            filtered.map((cust) => {
              const isSelected = customerName === cust.name;
              const isGuest =
                cust.name === 'Pelanggan Umum' || cust.customer_code === 'CUST-GUEST';
              const recipients =
                !isGuest && Array.isArray(cust.recipients) ? cust.recipients : [];

              return (
                <div
                  key={cust.id ?? cust.name}
                  className={`w-full rounded-2xl border overflow-hidden transition-all ${
                    isGuest
                      ? isSelected
                        ? 'border-amber-500 bg-amber-100/80 shadow-xs ring-1 ring-amber-400/50'
                        : 'border-amber-200 bg-amber-50/75 hover:bg-amber-100/70'
                      : isSelected
                      ? 'border-[#0D9488] bg-teal-50/70 shadow-xs'
                      : 'border-slate-200 bg-white hover:border-slate-300'
                  }`}
                >
                  <button
                    type="button"
                    onClick={() => handleSelect(cust)}
                    className={`w-full p-3 text-left flex items-center justify-between gap-2 transition-colors cursor-pointer ${
                      !isGuest && !isSelected ? 'hover:bg-slate-50' : ''
                    }`}
                  >
                    <div className="min-w-0 flex-1">
                      <div className="flex items-center gap-1.5 flex-wrap">
                        <h4
                          className={`text-xs font-black truncate ${
                            isGuest ? 'text-amber-950' : 'text-slate-900'
                          }`}
                        >
                          {cust.name}
                        </h4>
                        {(cust.customer_code || cust.id) && (
                          <span
                            className={`inline-flex items-center gap-0.5 text-[10px] font-mono font-semibold px-1.5 py-0.5 rounded ${
                              isGuest
                                ? 'bg-amber-200/70 text-amber-900'
                                : 'bg-slate-100 text-slate-600'
                            }`}
                          >
                            <Hash className="w-2.5 h-2.5" />
                            {cust.customer_code || cust.id}
                          </span>
                        )}
                      </div>
                      <div
                        className={`flex items-center flex-wrap gap-2 text-[11px] mt-1 ${
                          isGuest ? 'text-amber-800/80' : 'text-slate-500'
                        }`}
                      >
                        <span className="inline-flex items-center gap-1 tabular-nums">
                          <Phone className={`w-3 h-3 ${isGuest ? 'text-amber-600' : 'text-slate-400'}`} />
                          {cust.phone || '-'}
                        </span>
                        {cust.points > 0 && (
                          <span className="font-bold text-amber-700 bg-amber-50 px-2 py-0.5 rounded-md border border-amber-200 inline-flex items-center space-x-1">
                            <Star className="w-3 h-3 text-amber-500 fill-amber-500" />
                            <span>
                              {Number(cust.points).toLocaleString('id-ID')} Poin (Rp{' '}
                              {(cust.points * 100).toLocaleString('id-ID')})
                            </span>
                          </span>
                        )}
                        {recipients.length > 0 && (
                          <span className="inline-flex items-center gap-1 font-semibold text-teal-800 bg-teal-50 px-2 py-0.5 rounded-md border border-teal-200">
                            <UserCheck className="w-3 h-3 text-[#0D9488] shrink-0" />
                            <span>
                              Penerima: {recipients.slice(0, 2).map((r) => r.name).join(', ')}
                              {recipients.length > 2 ? ` +${recipients.length - 2}` : ''}
                            </span>
                          </span>
                        )}
                      </div>
                    </div>
                    <div className="flex items-center space-x-2 shrink-0">
                      <span
                        className={`text-[10px] font-bold px-2 py-0.5 rounded-md border ${(() => {
                          if (isGuest) return 'bg-amber-200/80 text-amber-950 border-amber-300';
                          const t = (cust.type || '').toLowerCase();
                          if (t.includes('reseller') || t.includes('grosir')) {
                            return 'bg-indigo-50 text-indigo-700 border-indigo-200';
                          }
                          if (t.includes('gold')) {
                            return 'bg-amber-50 text-amber-800 border-amber-300';
                          }
                          if (t.includes('silver')) {
                            return 'bg-sky-50 text-sky-700 border-sky-200';
                          }
                          return 'bg-teal-50 text-[#0F766E] border-teal-200';
                        })()}`}
                      >
                        {isGuest ? 'Default' : cust.type}
                      </span>
                      {isSelected && (
                        <Check className={`w-4 h-4 ${isGuest ? 'text-amber-700' : 'text-[#0D9488]'}`} />
                      )}
                    </div>
                  </button>

                  {recipients.length > 0 && (
                    <div className="px-3 py-2 bg-slate-50/90 border-t border-slate-100 space-y-1.5">
                      <p className="text-[10px] font-bold text-slate-500 uppercase tracking-wider flex items-center gap-1">
                        <UserCheck className="w-3 h-3 text-[#0D9488]" />
                        <span>Penerima Barang ({recipients.length}) — klik untuk langsung pilih:</span>
                      </p>
                      <div className="flex flex-wrap gap-1.5">
                        {recipients.map((rec) => {
                          const isRecActive =
                            customerId === cust.id && recipientId === rec.id;
                          return (
                            <button
                              key={rec.id}
                              type="button"
                              onClick={() => handleSelectWithRecipient(cust, rec)}
                              title={[
                                rec.name,
                                rec.phone ? `HP: ${rec.phone}` : '',
                                rec.notes || '',
                              ]
                                .filter(Boolean)
                                .join(' • ')}
                              className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl border text-[11px] font-bold transition-all cursor-pointer ${
                                isRecActive
                                  ? 'bg-[#0D9488] text-white border-[#0D9488] shadow-2xs'
                                  : 'bg-white hover:bg-teal-50 text-slate-700 hover:text-[#0F766E] border-slate-200 hover:border-[#0D9488]'
                              }`}
                            >
                              <UserCheck
                                className={`w-3 h-3 shrink-0 ${
                                  isRecActive ? 'text-white' : 'text-[#0D9488]'
                                }`}
                              />
                              <span className="truncate max-w-[160px]">{rec.name}</span>
                              {rec.phone && (
                                <span
                                  className={`text-[10px] font-normal tabular-nums ${
                                    isRecActive ? 'text-teal-100' : 'text-slate-400'
                                  }`}
                                >
                                  ({rec.phone})
                                </span>
                              )}
                            </button>
                          );
                        })}
                      </div>
                    </div>
                  )}
                </div>
              );
            })
          )}
        </div>

        <div className="p-4 border-t border-slate-100 bg-slate-50">
          {showAddForm ? (
            <form onSubmit={handleAddNew} className="space-y-2.5">
              {addError && (
                <div className="p-2.5 bg-rose-50 border border-rose-200 rounded-xl text-[11px] font-semibold text-rose-800">
                  {addError}
                </div>
              )}
              <input
                type="text"
                required
                value={newCustName}
                onChange={(e) => setNewCustName(e.target.value)}
                placeholder="Nama Pelanggan Baru..."
                className="w-full min-h-[42px] px-3 py-2 bg-white border border-slate-300 rounded-xl text-xs font-medium focus:ring-2 focus:ring-[#0D9488] outline-none"
                autoFocus
              />
              <input
                type="tel"
                value={newCustPhone}
                onChange={(e) => setNewCustPhone(e.target.value)}
                onBlur={() => {
                  if (newCustPhone.trim()) setNewCustPhone(normalizePhoneE164(newCustPhone));
                }}
                placeholder="Nomor HP / WhatsApp (contoh: +62 851... atau 0812...)"
                className="w-full min-h-[42px] px-3 py-2 bg-white border border-slate-300 rounded-xl text-xs font-medium focus:ring-2 focus:ring-[#0D9488] outline-none tabular-nums"
              />
              <div className="flex space-x-2">
                <button
                  type="button"
                  onClick={() => setShowAddForm(false)}
                  className="flex-1 min-h-[40px] py-1.5 border border-slate-200 bg-white text-slate-600 rounded-xl text-xs font-bold hover:bg-slate-100 cursor-pointer"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={isSaving}
                  className="flex-1 min-h-[40px] py-1.5 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-bold shadow-xs cursor-pointer"
                >
                  {isSaving ? 'Menyimpan...' : 'Simpan & Pilih'}
                </button>
              </div>
            </form>
          ) : (
            <button
              type="button"
              onClick={openQuickAddWithQuery}
              className="w-full min-h-[42px] py-2 border border-dashed border-slate-300 hover:border-teal-500 rounded-xl text-xs font-bold text-slate-600 hover:text-teal-800 flex items-center justify-center space-x-1.5 transition-colors cursor-pointer"
            >
              <Plus className="w-4 h-4" />
              <span>Tambah Pelanggan Baru Cepat</span>
            </button>
          )}
        </div>
      </div>
    </div>
  );
};
