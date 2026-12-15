import React, { useState, useEffect } from 'react';
import { crmService } from '../../services/api/crmService';
import { normalizePhoneE164, matchesPhoneQuery } from '../../utils/phoneNumber';
import {
  type CrmSettings,
  loadCrmSettings,
  resolveEffectiveTierName,
} from '../../utils/crmSettings';
import { usePosStore } from '../../stores/usePosStore';
import { CustomerSettingsPanel } from './CustomerSettingsPanel';
import { ResellerApplicationsPanel } from './ResellerApplicationsPanel';
import { ResellerShareModal } from './ResellerShareModal';
import { DataImportExportModal } from '../../components/common/DataImportExportModal';
import { FormattedNumberInput } from '../../components/common/FormattedNumberInput';
import { useExperience } from '../../hooks/useExperience';
import {
  Users,
  UserPlus,
  Phone,
  Mail,
  Building,
  RefreshCw,
  CheckCircle2,
  Search,
  Award,
  CreditCard,
  Building2,
  Calendar,
  X,
  Check,
  Star,
  GitMerge,
  AlertTriangle,
  Pencil,
  Loader2,
  Settings,
  Share2,
  UserCheck,
  Trash2,
  RotateCcw,
  ShieldAlert,
  FileSpreadsheet,
} from 'lucide-react';

export const CustomerCrmScreen: React.FC = () => {
  // KTipen Customer Management: ringkas tanpa kompleksitas CRM reseller/loyalty/credit/merge/recipient
  const canReseller = false;
  const canLoyalty = false;
  const canCreditLimit = false;
  const canMerge = false;
  const canRecipients = true;

  const [customers, setCustomers] = useState<any[]>([]);
  const [search, setSearch] = useState('');
  const [typeFilter, setTypeFilter] = useState<'all' | 'individual' | 'business' | 'trashed'>('all');
  const [isLoading, setIsLoading] = useState(false);
  const [isSaving, setIsSaving] = useState(false);
  const [isAddModalOpen, setIsAddModalOpen] = useState(false);
  const [isCustomerImportOpen, setIsCustomerImportOpen] = useState(false);
  const [editingCustomer, setEditingCustomer] = useState<any | null>(null);
  const [deletingCustomer, setDeletingCustomer] = useState<any | null>(null);
  const [isDeleting, setIsDeleting] = useState(false);
  const [deleteError, setDeleteError] = useState<string | null>(null);
  const [restoringId, setRestoringId] = useState<number | null>(null);
  const [isMergeModalOpen, setIsMergeModalOpen] = useState(false);
  const [activeSubTab, setActiveSubTab] = useState<'list' | 'applications' | 'settings'>('list');
  const [isShareModalOpen, setIsShareModalOpen] = useState(false);
  const [pendingResellerCount, setPendingResellerCount] = useState<number>(0);
  const [crmSettings, setCrmSettings] = useState<CrmSettings>(() => loadCrmSettings());
  const [notification, setNotification] = useState<string | null>(null);

  // Form New / Edit Customer
  const [name, setName] = useState('');
  const [type, setType] = useState<'individual' | 'business'>('individual');
  const [tier, setTier] = useState<'Reguler' | 'Silver' | 'Gold'>('Reguler');
  const [phone, setPhone] = useState('');
  const [email, setEmail] = useState('');
  const [notes, setNotes] = useState('');
  const [creditLimit, setCreditLimit] = useState<number>(0);
  const [paymentTerms, setPaymentTerms] = useState<number>(14);
  const [isActive, setIsActive] = useState<boolean>(true);

  // Form Merge Customer
  const [sourceCustomerId, setSourceCustomerId] = useState<number | ''>('');
  const [targetCustomerId, setTargetCustomerId] = useState<number | ''>('');
  const [mergeReason, setMergeReason] = useState('');
  const [isMerging, setIsMerging] = useState(false);

  // Recipients Modal State
  const [recipientTargetCustomer, setRecipientTargetCustomer] = useState<any | null>(null);
  const [recipientsList, setRecipientsList] = useState<Array<{ id: number; name: string; phone?: string | null; notes?: string | null }>>([]);
  const [isLoadingRecipients, setIsLoadingRecipients] = useState(false);
  const [newRecipientName, setNewRecipientName] = useState('');
  const [newRecipientPhone, setNewRecipientPhone] = useState('');
  const [newRecipientNotes, setNewRecipientNotes] = useState('');
  const [isSavingRecipient, setIsSavingRecipient] = useState(false);
  const [recipientError, setRecipientError] = useState<string | null>(null);

  const openRecipientsModal = async (customer: any) => {
    setRecipientTargetCustomer(customer);
    setRecipientsList([]);
    setNewRecipientName('');
    setNewRecipientPhone('');
    setNewRecipientNotes('');
    setRecipientError(null);
    setIsLoadingRecipients(true);
    try {
      const list = await crmService.getRecipients(customer.id);
      setRecipientsList(Array.isArray(list) ? list : []);
    } catch (err: any) {
      setRecipientError(err?.response?.data?.message || err?.message || 'Gagal memuat daftar penerima barang.');
    } finally {
      setIsLoadingRecipients(false);
    }
  };

  const handleAddCustomerRecipient = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!recipientTargetCustomer || !newRecipientName.trim() || isSavingRecipient) return;
    setIsSavingRecipient(true);
    setRecipientError(null);
    try {
      const created = await crmService.createRecipient({
        customer_id: recipientTargetCustomer.id,
        name: newRecipientName.trim(),
        phone: newRecipientPhone.trim() || undefined,
        notes: newRecipientNotes.trim() || undefined,
      });
      setRecipientsList((prev) => [created, ...prev]);
      setNewRecipientName('');
      setNewRecipientPhone('');
      setNewRecipientNotes('');
    } catch (err: any) {
      setRecipientError(err?.response?.data?.message || err?.message || 'Gagal menambahkan penerima barang.');
    } finally {
      setIsSavingRecipient(false);
    }
  };

  const handleDeleteCustomerRecipient = async (recipientId: number) => {
    setRecipientError(null);
    try {
      await crmService.deleteRecipient(recipientId, recipientTargetCustomer?.id);
      setRecipientsList((prev) => prev.filter((r) => r.id !== recipientId));
    } catch (err: any) {
      setRecipientError(err?.response?.data?.message || err?.message || 'Gagal menghapus penerima barang.');
    }
  };

  const getCreditLimit = (c: any): number =>
    Number(c.credit_profile?.credit_limit ?? c.creditProfile?.credit_limit ?? c.credit_limit ?? 0);

  const getPaymentTerms = (c: any): number =>
    Number(c.credit_profile?.payment_term_days ?? c.creditProfile?.payment_term_days ?? 14);

  const getLoyaltyPoints = (c: any): number =>
    Number(c.loyalty_account?.current_points ?? c.loyaltyAccount?.current_points ?? c.loyalty_points ?? 0);

  const getTierName = (c: any): string => {
    const explicit = c.groups && c.groups.length > 0 ? c.groups[0].group_name : c.tier;
    return resolveEffectiveTierName(explicit, getLoyaltyPoints(c), c.customer_type);
  };

  const resetForm = () => {
    setName('');
    setType('individual');
    setTier('Reguler');
    setPhone('');
    setEmail('');
    setNotes('');
    setCreditLimit(0);
    setPaymentTerms(crmSettings.defaultPaymentTerms);
    setIsActive(true);
  };

  const openAddModal = () => {
    resetForm();
    setEditingCustomer(null);
    setIsAddModalOpen(true);
  };

  const openEditModal = (c: any) => {
    setEditingCustomer(c);
    setName(c.name || '');
    const custType = c.customer_type === 'business' ? 'business' : 'individual';
    setType(custType);
    const resolvedTier = getTierName(c);
    setTier(resolvedTier === 'Gold' ? 'Gold' : resolvedTier === 'Silver' ? 'Silver' : 'Reguler');
    setPhone(c.phone && c.phone !== '-' ? c.phone : '');
    setEmail(c.email && c.email !== '-' ? c.email : '');
    setNotes(c.notes || '');
    setCreditLimit(getCreditLimit(c));
    setPaymentTerms(getPaymentTerms(c));
    setIsActive(c.is_active !== false && c.is_active !== 0);
    setIsAddModalOpen(true);
  };

  const loadData = async () => {
    setIsLoading(true);
    try {
      const data = await crmService.getCustomers(
        search,
        undefined,
        typeFilter === 'trashed' ? 'only' : undefined
      );
      if (Array.isArray(data)) {
        setCustomers(data);
      }
    } catch {
      // Keep current list on transient failure
    } finally {
      setIsLoading(false);
    }
  };

  useEffect(() => {
    loadData();
  }, [search, typeFilter]);

  useEffect(() => {
    if (!canReseller) {
      setPendingResellerCount(0);
      return;
    }
    crmService
      .getCustomers(undefined, 'pending')
      .then((list) => {
        if (Array.isArray(list)) setPendingResellerCount(list.length);
      })
      .catch(() => {});
  }, [canReseller]);

  useEffect(() => {
    if (activeSubTab === 'applications' && !canReseller) {
      setActiveSubTab('list');
    }
  }, [activeSubTab, canReseller]);

  useEffect(() => {
    const local = loadCrmSettings();
    setCrmSettings(local);
    setPaymentTerms(local.defaultPaymentTerms);
  }, []);

  const handleSaveCustomer = async (e: React.FormEvent) => {
    e.preventDefault();
    setIsSaving(true);
    const normalizedPhone = phone.trim() ? normalizePhoneE164(phone) : undefined;
    try {
      if (editingCustomer) {
        await crmService.updateCustomer(editingCustomer.id, {
          name: name.trim(),
          customer_type: type,
          tier: type === 'business' ? 'Reseller' : tier,
          phone: normalizedPhone,
          email: email.trim() || undefined,
          notes: notes.trim() || undefined,
          is_active: isActive,
          credit_limit: type === 'business' ? creditLimit : 0,
          payment_term_days: type === 'business' ? paymentTerms : 14,
        });
        setNotification(`Data pelanggan "${name.trim()}" berhasil diperbarui.`);
      } else {
        await crmService.createCustomer({
          name: name.trim(),
          customer_type: type,
          tier: type === 'business' ? 'Reseller' : tier,
          phone: normalizedPhone,
          email: email.trim() || undefined,
          notes: notes.trim() || undefined,
          credit_limit: type === 'business' && creditLimit > 0 ? creditLimit : undefined,
          payment_term_days: type === 'business' ? paymentTerms : undefined,
        });
        setNotification(`Pelanggan "${name.trim()}" berhasil didaftarkan.`);
      }

      try {
        localStorage.removeItem('salampos_cached_customers');
      } catch {
        // ignore
      }

      setIsAddModalOpen(false);
      setEditingCustomer(null);
      resetForm();
      await loadData();
      setTimeout(() => setNotification(null), 4000);
    } catch (err: any) {
      alert(err.message || 'Gagal menyimpan data pelanggan');
    } finally {
      setIsSaving(false);
    }
  };

  const handleMergeCustomers = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!sourceCustomerId || !targetCustomerId) {
      alert('Pilih pelanggan sumber dan pelanggan utama');
      return;
    }
    if (sourceCustomerId === targetCustomerId) {
      alert('Pelanggan sumber dan pelanggan utama tidak boleh sama');
      return;
    }
    if (!mergeReason.trim()) {
      alert('Alasan penggabungan wajib diisi');
      return;
    }

    setIsMerging(true);
    try {
      const res = await crmService.mergeCustomers({
        source_customer_id: Number(sourceCustomerId),
        target_customer_id: Number(targetCustomerId),
        reason: mergeReason,
      });

      setNotification(res.message || 'Penggabungan data pelanggan berhasil diproses.');
      setIsMergeModalOpen(false);
      setSourceCustomerId('');
      setTargetCustomerId('');
      setMergeReason('');
      await loadData();
      setTimeout(() => setNotification(null), 5000);
    } catch (err: any) {
      alert(err.message || 'Gagal menggabungkan data pelanggan');
    } finally {
      setIsMerging(false);
    }
  };

  const openDeleteModal = (c: any) => {
    setDeleteError(null);
    setDeletingCustomer(c);
  };

  const handleDeleteCustomer = async (mode: 'soft' | 'hard') => {
    if (!deletingCustomer || isDeleting) return;
    setIsDeleting(true);
    setDeleteError(null);
    try {
      const res = await crmService.deleteCustomer(deletingCustomer.id, mode);
      try {
        localStorage.removeItem('salampos_cached_customers');
      } catch {
        // ignore
      }
      const deletedName = deletingCustomer.name;
      setDeletingCustomer(null);
      await loadData();
      setNotification(
        res?.deletion_type === 'hard'
          ? `Pelanggan "${deletedName}" berhasil dihapus permanen (hard delete).`
          : `Pelanggan "${deletedName}" berhasil diarsipkan (soft delete).`
      );
      setTimeout(() => setNotification(null), 4000);
    } catch (err: any) {
      setDeleteError(err?.message || 'Gagal menghapus data pelanggan.');
    } finally {
      setIsDeleting(false);
    }
  };

  const handleRestoreCustomer = async (c: any) => {
    if (restoringId !== null) return;
    setRestoringId(c.id);
    try {
      await crmService.restoreCustomer(c.id);
      try {
        localStorage.removeItem('salampos_cached_customers');
      } catch {
        // ignore
      }
      await loadData();
      setNotification(`Pelanggan "${c.name}" berhasil dipulihkan.`);
      setTimeout(() => setNotification(null), 4000);
    } catch (err: any) {
      alert(err?.message || 'Gagal memulihkan data pelanggan.');
    } finally {
      setRestoringId(null);
    }
  };

  const filtered = customers.filter((c) => {
    const q = search.toLowerCase().trim();
    const nameMatch =
      !q ||
      (c.name || '').toLowerCase().includes(q) ||
      (c.customer_code || '').toLowerCase().includes(q) ||
      matchesPhoneQuery(c.phone, search);
    const typeMatch =
      typeFilter === 'all' || typeFilter === 'trashed' || c.customer_type === typeFilter;
    return nameMatch && typeMatch;
  });

  const totalB2B = customers.filter((c) => c.customer_type === 'business').length;
  const totalCreditLimit = customers.reduce((acc, c) => acc + getCreditLimit(c), 0);

  return (
    <div className="flex-1 flex flex-col h-full bg-slate-50 p-4 sm:p-6 lg:p-8 overflow-y-auto">
      <div className="max-w-7xl mx-auto w-full space-y-6">
        {/* Header */}
        <div className="flex flex-col sm:flex-row sm:items-center justify-between pb-4 border-b border-slate-200 gap-4">
          <div>
            <h1 className="text-xl sm:text-2xl font-black text-slate-900 tracking-tight flex items-center space-x-2">
              <Users className="w-6 h-6 text-[#0D9488]" />
              <span>Basis Data Pelanggan</span>
            </h1>
            <p className="text-xs sm:text-sm text-slate-500 mt-1">
              Manajemen pelanggan dan poin loyalitas member.
            </p>
          </div>

          <div className="flex items-center flex-wrap gap-2 self-start sm:self-auto">
            {canReseller && (
              <button
                type="button"
                onClick={() => setIsShareModalOpen(true)}
                className="px-3.5 py-2.5 bg-teal-50 border border-teal-200 hover:bg-teal-100 text-[#0F766E] rounded-xl text-xs font-bold shadow-xs flex items-center space-x-2 transition-all cursor-pointer"
                title="Bagikan tautan pendaftaran reseller via WhatsApp, Telegram, salin tautan, atau unduh Flyer QR"
              >
                <Share2 className="w-4 h-4 text-[#0D9488]" />
                <span>Bagikan Tautan Daftar Reseller</span>
              </button>
            )}
            {activeSubTab === 'list' && (
              <>
                <button
                  onClick={loadData}
                  className="p-2.5 bg-white border border-slate-200 hover:border-teal-400 rounded-xl text-slate-600 transition-colors shadow-xs cursor-pointer"
                  title="Perbarui Data"
                >
                  <RefreshCw className={`w-4 h-4 ${isLoading ? 'animate-spin text-[#0D9488]' : ''}`} />
                </button>
                {canMerge && (
                  <button
                    onClick={() => setIsMergeModalOpen(true)}
                    className="px-3.5 py-2.5 bg-white border border-slate-200 hover:border-teal-500 text-slate-700 hover:text-teal-700 rounded-xl text-xs font-bold shadow-xs flex items-center space-x-2 transition-all cursor-pointer"
                    title="Gabungkan 2 kontak pelanggan duplikat"
                  >
                    <GitMerge className="w-4 h-4 text-teal-600" />
                    <span>Gabung Kontak Duplikat</span>
                  </button>
                )}
                <button
                  type="button"
                  onClick={() => setIsCustomerImportOpen(true)}
                  className="px-3.5 py-2.5 bg-white border border-slate-200 hover:border-teal-500 text-slate-700 hover:text-teal-700 rounded-xl text-xs font-bold shadow-xs flex items-center space-x-2 transition-all cursor-pointer"
                >
                  <FileSpreadsheet className="w-4 h-4 text-teal-600" />
                  <span>Import / Export CSV</span>
                </button>
                <button
                  onClick={openAddModal}
                  className="px-4 py-2.5 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-bold shadow-md shadow-teal-900/20 flex items-center space-x-2 transition-all cursor-pointer"
                >
                  <UserPlus className="w-4 h-4" />
                  <span>Tambah Pelanggan Baru</span>
                </button>
              </>
            )}
          </div>
        </div>

        {/* Tab Switcher: Daftar Pelanggan | Pengaturan Member & Loyalitas */}
        <div className="inline-flex bg-white p-1 rounded-2xl border border-slate-200 shadow-2xs">
          <button
            type="button"
            onClick={() => setActiveSubTab('list')}
            className={`px-4 py-2 rounded-xl text-xs font-bold flex items-center space-x-2 transition-all cursor-pointer ${
              activeSubTab === 'list'
                ? 'bg-[#0D9488] text-white shadow-xs'
                : 'text-slate-600 hover:text-slate-900'
            }`}
          >
            <Users className="w-4 h-4" />
            <span>Daftar Pelanggan</span>
          </button>
          {canReseller && (
            <button
              type="button"
              onClick={() => setActiveSubTab('applications')}
              className={`px-4 py-2 rounded-xl text-xs font-bold flex items-center space-x-2 transition-all cursor-pointer ${
                activeSubTab === 'applications'
                  ? 'bg-[#0D9488] text-white shadow-xs'
                  : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              <UserCheck className="w-4 h-4" />
              <span>Pengajuan Reseller</span>
              {pendingResellerCount > 0 && (
                <span
                  className={`px-1.5 py-0.5 rounded-full text-[10px] font-black tabular-nums ${
                    activeSubTab === 'applications'
                      ? 'bg-white text-[#0D9488]'
                      : 'bg-amber-100 text-amber-800'
                  }`}
                >
                  {pendingResellerCount}
                </span>
              )}
            </button>
          )}
          <button
            type="button"
            onClick={() => setActiveSubTab('settings')}
            className={`px-4 py-2 rounded-xl text-xs font-bold flex items-center space-x-2 transition-all cursor-pointer ${
              activeSubTab === 'settings'
                ? 'bg-[#0D9488] text-white shadow-xs'
                : 'text-slate-600 hover:text-slate-900'
            }`}
          >
            <Settings className="w-4 h-4" />
            <span>Pengaturan Member &amp; Loyalitas</span>
          </button>
        </div>

        {notification && (
          <div className="fixed top-5 right-5 z-50 px-4 py-3 bg-teal-50 border border-teal-300 rounded-2xl shadow-lg text-xs font-bold text-teal-900 flex items-center space-x-2 animate-fade-in">
            <CheckCircle2 className="w-4 h-4 text-[#0D9488] shrink-0" />
            <span>{notification}</span>
          </div>
        )}

        {activeSubTab === 'applications' && canReseller ? (
          <ResellerApplicationsPanel
            defaultCreditLimit={crmSettings.defaultCreditLimit ?? 5000000}
            defaultPaymentTerms={crmSettings.defaultPaymentTerms ?? 14}
            onPendingCountChange={setPendingResellerCount}
            onApprovedOrRejected={(msg) => {
              setNotification(msg);
              setTimeout(() => setNotification(null), 4000);
              loadData();
            }}
          />
        ) : activeSubTab === 'settings' ? (
          <CustomerSettingsPanel
            settings={crmSettings}
            onSave={async (next) => {
              try {
                const saved = await crmService.updateSettings(next);
                setCrmSettings(saved);
                try {
                  localStorage.setItem('salampos_crm_settings', JSON.stringify(saved));
                } catch {
                  // ignore storage quota errors
                }
                if (saved.recipientMode) {
                  usePosStore.getState().setRecipientMode(saved.recipientMode);
                }
                setPaymentTerms(saved.defaultPaymentTerms);
                setNotification('Pengaturan pelanggan, member, dan poin loyalitas berhasil disimpan ke server.');
              } catch {
                setCrmSettings(next);
                try {
                  localStorage.setItem('salampos_crm_settings', JSON.stringify(next));
                } catch {
                  // ignore storage quota errors
                }
                if (next.recipientMode) {
                  usePosStore.getState().setRecipientMode(next.recipientMode);
                }
                setPaymentTerms(next.defaultPaymentTerms);
                setNotification('Tersimpan lokal (gagal sinkron ke server, cek koneksi).');
              }
              setTimeout(() => setNotification(null), 4000);
            }}
          />
        ) : (
          <>
            {/* 3 KPI Summary Cards */}
            <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <div className="bg-white p-5 rounded-3xl border border-slate-200 shadow-xs flex items-center space-x-4">
            <div className="w-12 h-12 rounded-2xl bg-teal-500/10 text-[#0D9488] flex items-center justify-center font-bold">
              <Users className="w-6 h-6" />
            </div>
            <div>
              <span className="text-[11px] font-black text-slate-400 uppercase tracking-wider block">Total Pelanggan</span>
              <span className="text-xl font-black text-slate-900 mt-0.5 block tabular-nums">{customers.length} Kontak</span>
            </div>
          </div>

          <div className="bg-white p-5 rounded-3xl border border-slate-200 shadow-xs flex items-center space-x-4">
            <div className="w-12 h-12 rounded-2xl bg-indigo-500/10 text-indigo-600 flex items-center justify-center font-bold">
              <Building2 className="w-6 h-6" />
            </div>
            <div>
              <span className="text-[11px] font-black text-slate-400 uppercase tracking-wider block">Pelanggan Reseller</span>
              <span className="text-xl font-black text-slate-900 mt-0.5 block tabular-nums">{totalB2B} Mitra</span>
            </div>
          </div>

          <div className="bg-white p-5 rounded-3xl border border-slate-200 shadow-xs flex items-center space-x-4">
            <div className="w-12 h-12 rounded-2xl bg-amber-500/10 text-amber-600 flex items-center justify-center font-bold">
              <CreditCard className="w-6 h-6" />
            </div>
            <div>
              <span className="text-[11px] font-black text-slate-400 uppercase tracking-wider block">Total Plafon Kredit Aktif</span>
              <span className="text-xl font-black text-slate-900 mt-0.5 block tabular-nums">
                Rp {totalCreditLimit.toLocaleString('id-ID')}
              </span>
            </div>
          </div>
        </div>

        {/* Search & Filter Bar */}
        <div className="bg-white p-4 rounded-3xl border border-slate-200 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
          <div className="flex bg-slate-100 p-1 rounded-2xl border border-slate-200">
            <button
              onClick={() => setTypeFilter('all')}
              className={`px-3 py-1.5 text-xs font-bold rounded-xl transition-all ${
                typeFilter === 'all'
                  ? 'bg-white text-teal-900 shadow-xs font-extrabold'
                  : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              Semua Pelanggan
            </button>
            <button
              onClick={() => setTypeFilter('individual')}
              className={`px-3 py-1.5 text-xs font-bold rounded-xl transition-all ${
                typeFilter === 'individual'
                  ? 'bg-white text-teal-900 shadow-xs font-extrabold'
                  : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              Individu
            </button>
            <button
              onClick={() => setTypeFilter('business')}
              className={`px-3 py-1.5 text-xs font-bold rounded-xl transition-all ${
                typeFilter === 'business'
                  ? 'bg-white text-teal-900 shadow-xs font-extrabold'
                  : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              Reseller
            </button>
            <button
              onClick={() => setTypeFilter('trashed')}
              className={`px-3 py-1.5 text-xs font-bold rounded-xl transition-all ${
                typeFilter === 'trashed'
                  ? 'bg-white text-rose-700 shadow-xs font-extrabold'
                  : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              Terhapus
            </button>
          </div>

          <div className="relative sm:w-72">
            <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
            <input
              type="text"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder="Cari nama, kode pelanggan, atau HP..."
              className="w-full pl-9 pr-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium focus:ring-2 focus:ring-[#0D9488] focus:bg-white outline-none"
            />
          </div>
        </div>

        {/* Mobile Card List + Tablet/Desktop Table View */}
        <div className="bg-white rounded-2xl sm:rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
          {/* Mobile Card List (< 768px) */}
          <div className="md:hidden divide-y divide-slate-100">
            {isLoading && customers.length === 0 ? (
              <div className="py-10 text-center text-xs text-slate-400">
                <Loader2 className="w-6 h-6 mx-auto animate-spin text-[#0D9488] mb-2" />
                <span>Memuat data pelanggan...</span>
              </div>
            ) : filtered.length === 0 ? (
              <div className="py-10 text-center text-xs text-slate-400">
                Tidak ada data pelanggan yang sesuai.
              </div>
            ) : (
              filtered.map((c) => {
                const creditVal = getCreditLimit(c);
                const pointsVal = getLoyaltyPoints(c);
                return (
                  <div key={`m-cust-${c.id}`} className="p-3.5 space-y-2.5">
                    <div className="flex items-start justify-between gap-2">
                      <div className="min-w-0 flex-1">
                        <div className="flex items-center gap-1.5 flex-wrap">
                          <h4 className="text-xs font-extrabold text-slate-900 truncate">{c.name}</h4>
                          <span
                            className={`px-2 py-0.5 rounded-full text-[10px] font-black uppercase ${
                              c.customer_type === 'business'
                                ? 'bg-indigo-50 text-indigo-800 border border-indigo-200'
                                : 'bg-slate-100 text-slate-700'
                            }`}
                          >
                            {c.customer_type === 'business' ? 'Reseller' : 'Individu'}
                          </span>
                        </div>
                        <p className="text-[11px] text-slate-500 mt-0.5 tabular-nums">
                          {c.phone || '-'} • <span className="font-mono text-[10px]">{c.customer_code}</span>
                        </p>
                      </div>
                      <span className="px-2 py-0.5 rounded-full text-[10px] font-black bg-amber-50 text-amber-900 border border-amber-200 shrink-0">
                        {getTierName(c)}
                      </span>
                    </div>

                    <div className="flex items-center justify-between gap-2 pt-1">
                      <div className="flex items-center gap-3 text-[11px] tabular-nums">
                        {canCreditLimit && (
                          <span className="text-slate-600">
                            Plafon: <strong className="text-slate-900">{creditVal > 0 ? `Rp ${creditVal.toLocaleString('id-ID')}` : '-'}</strong>
                          </span>
                        )}
                        {canLoyalty && (
                          <span className="font-bold text-teal-800">
                            {pointsVal.toLocaleString('id-ID')} Poin
                          </span>
                        )}
                      </div>

                      {c.deleted_at ? (
                        <button
                          type="button"
                          onClick={() => handleRestoreCustomer(c)}
                          disabled={restoringId === c.id}
                          className="min-h-[36px] px-3 py-1 rounded-xl bg-teal-50 text-[#0F766E] border border-teal-200 text-[11px] font-bold active:scale-95 transition-transform"
                        >
                          Pulihkan
                        </button>
                      ) : (
                        <button
                          type="button"
                          onClick={() => openEditModal(c)}
                          className="min-h-[36px] px-3 py-1 rounded-xl bg-slate-100 text-slate-700 border border-slate-200 text-[11px] font-bold flex items-center gap-1 active:scale-95 transition-transform"
                        >
                          <Pencil className="w-3 h-3" />
                          <span>Edit</span>
                        </button>
                      )}
                    </div>
                  </div>
                );
              })
            )}
          </div>

          <div className="hidden md:block overflow-x-auto">
            <table className="w-full text-left border-collapse text-xs">
              <thead>
                <tr className="bg-slate-50 border-b border-slate-200 text-slate-600 font-extrabold uppercase tracking-wider">
                  <th className="py-3.5 px-4">Nama Pelanggan</th>
                  <th className="py-3.5 px-4">Tipe Akun</th>
                  <th className="py-3.5 px-4">Kontak & WhatsApp</th>
                  <th className="py-3.5 px-4 text-center">Tier Member</th>
                  {canCreditLimit && (
                    <th className="py-3.5 px-4 text-right">Plafon Kredit (Tempo)</th>
                  )}
                  {canLoyalty && (
                    <th className="py-3.5 px-4 text-center">Poin Loyalitas</th>
                  )}
                  <th className="py-3.5 px-4 text-center">Status</th>
                  <th className="py-3.5 px-4 text-center">Aksi</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {isLoading && customers.length === 0 ? (
                  <tr>
                    <td colSpan={8} className="py-10 text-center text-slate-400">
                      <Loader2 className="w-6 h-6 mx-auto animate-spin text-[#0D9488] mb-2" />
                      <span>Memuat data pelanggan...</span>
                    </td>
                  </tr>
                ) : filtered.length === 0 ? (
                  <tr>
                    <td colSpan={8} className="py-10 text-center text-slate-400">
                      Tidak ada data pelanggan yang sesuai.
                    </td>
                  </tr>
                ) : (
                  filtered.map((c) => {
                    const creditVal = getCreditLimit(c);
                    const pointsVal = getLoyaltyPoints(c);
                    return (
                      <tr key={c.id} className="hover:bg-slate-50/70 transition-colors">
                        <td className="py-3.5 px-4 font-bold text-slate-900">
                          <div>{c.name}</div>
                          <span className="text-[10px] text-slate-400 font-mono font-normal">
                            {c.customer_code}
                          </span>
                          {c.notes && (
                            <p className="text-[11px] font-normal text-slate-500 mt-0.5 line-clamp-1">
                              {c.notes}
                            </p>
                          )}
                        </td>
                        <td className="py-3.5 px-4">
                          <span
                            className={`px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase ${
                              c.customer_type === 'business'
                                ? 'bg-indigo-50 text-indigo-800 border border-indigo-200'
                                : 'bg-slate-100 text-slate-700'
                            }`}
                          >
                            {c.customer_type === 'business' ? 'Reseller' : 'Individu'}
                          </span>
                        </td>
                        <td className="py-3.5 px-4 text-slate-600">
                          <div className="flex items-center space-x-1 font-medium tabular-nums">
                            <Phone className="w-3.5 h-3.5 text-slate-400" />
                            <span>{c.phone || '-'}</span>
                          </div>
                          {c.email && c.email !== '-' && (
                            <div className="flex items-center space-x-1 text-slate-400 text-[11px] mt-0.5">
                              <Mail className="w-3 h-3 text-slate-400" />
                              <span>{c.email}</span>
                            </div>
                          )}
                        </td>
                        <td className="py-3.5 px-4 text-center">
                          <span className="px-2.5 py-0.5 rounded-full text-[10px] font-black bg-amber-50 text-amber-900 border border-amber-200 inline-flex items-center space-x-1">
                            <Star className="w-3 h-3 text-amber-600 fill-amber-500" />
                            <span>{getTierName(c)}</span>
                          </span>
                        </td>
                        {canCreditLimit && (
                          <td className="py-3.5 px-4 text-right font-black text-slate-900 tabular-nums">
                            {creditVal > 0 ? `Rp ${creditVal.toLocaleString('id-ID')}` : '-'}
                          </td>
                        )}
                        {canLoyalty && (
                          <td className="py-3.5 px-4 text-center font-bold text-teal-800 tabular-nums">
                            {pointsVal.toLocaleString('id-ID')} Poin
                          </td>
                        )}
                        <td className="py-3.5 px-4 text-center">
                          {c.deleted_at ? (
                            <span className="px-2.5 py-0.5 rounded-full text-[10px] font-black bg-rose-50 text-rose-800 border border-rose-200">
                              Soft Delete
                            </span>
                          ) : c.merged_to_id ? (
                            <span className="px-2.5 py-0.5 rounded-full text-[10px] font-black bg-purple-50 text-purple-800 border border-purple-200">
                              Digabung
                            </span>
                          ) : c.is_active === false || c.is_active === 0 ? (
                            <span className="px-2.5 py-0.5 rounded-full text-[10px] font-black bg-slate-100 text-slate-600 border border-slate-200">
                              Nonaktif
                            </span>
                          ) : (
                            <span className="px-2.5 py-0.5 rounded-full text-[10px] font-black bg-emerald-50 text-emerald-800 border border-emerald-200">
                              Aktif
                            </span>
                          )}
                        </td>
                        <td className="py-3.5 px-4 text-center">
                          {c.deleted_at ? (
                            <button
                              type="button"
                              onClick={() => handleRestoreCustomer(c)}
                              disabled={restoringId === c.id}
                              className="inline-flex items-center space-x-1 px-2.5 py-1.5 rounded-lg bg-teal-50 hover:bg-teal-100 text-[#0F766E] border border-teal-200 text-[11px] font-bold transition-colors cursor-pointer disabled:opacity-50"
                              title="Pulihkan pelanggan yang di-soft delete"
                            >
                              {restoringId === c.id ? (
                                <Loader2 className="w-3 h-3 animate-spin" />
                              ) : (
                                <RotateCcw className="w-3 h-3" />
                              )}
                              <span>Pulihkan</span>
                            </button>
                          ) : (
                            <div className="inline-flex items-center justify-center gap-1.5">
                              <button
                                type="button"
                                onClick={() => openEditModal(c)}
                                className="inline-flex items-center space-x-1 px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-teal-50 text-slate-700 hover:text-[#0F766E] border border-slate-200 hover:border-[#0D9488] text-[11px] font-bold transition-colors cursor-pointer"
                                title="Edit data pelanggan"
                              >
                                <Pencil className="w-3 h-3" />
                                <span>Edit</span>
                              </button>

                              {canRecipients && !c.is_general_guest && c.customer_code !== 'CUST-GUEST' && (
                                <button
                                  type="button"
                                  onClick={() => openRecipientsModal(c)}
                                  className="inline-flex items-center space-x-1 px-2.5 py-1.5 rounded-lg bg-teal-50 hover:bg-[#0D9488] text-[#0F766E] hover:text-white border border-teal-200 text-[11px] font-bold transition-colors cursor-pointer"
                                  title="Kelola daftar penerima barang pelanggan ini"
                                >
                                  <UserCheck className="w-3 h-3" />
                                  <span>Penerima</span>
                                </button>
                              )}

                              {!c.is_general_guest && c.customer_code !== 'CUST-GUEST' && (
                                <button
                                  type="button"
                                  onClick={() => openDeleteModal(c)}
                                  className={`inline-flex items-center space-x-1 px-2.5 py-1.5 rounded-lg border text-[11px] font-bold transition-colors cursor-pointer ${
                                    c.deletion_eligibility?.has_active_debt
                                      ? 'bg-slate-50 text-slate-400 border-slate-200 hover:bg-amber-50 hover:text-amber-700 hover:border-amber-200'
                                      : 'bg-rose-50 hover:bg-rose-100 text-rose-700 border-rose-200'
                                  }`}
                                  title={
                                    c.deletion_eligibility?.has_active_debt
                                      ? `Tidak dapat dihapus: masih ada hutang aktif Rp ${Number(
                                          c.deletion_eligibility.active_debt_amount || 0
                                        ).toLocaleString('id-ID')}`
                                      : c.deletion_eligibility?.can_hard_delete
                                      ? 'Hapus pelanggan (Soft Delete / Hard Delete)'
                                      : 'Hapus pelanggan (Soft Delete)'
                                  }
                                >
                                  <Trash2 className="w-3 h-3" />
                                  <span>Hapus</span>
                                </button>
                              )}
                            </div>
                          )}
                        </td>
                      </tr>
                    );
                  })
                )}
              </tbody>
            </table>
          </div>
        </div>
          </>
        )}
      </div>

      <DataImportExportModal
        isOpen={isCustomerImportOpen}
        onClose={() => setIsCustomerImportOpen(false)}
        entity="customers"
        title="Import / Export Pelanggan"
        onImportCompleted={loadData}
      />

      {/* Modal Add / Edit Customer */}
      {isAddModalOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4 animate-fade-in">
          <div className="bg-white rounded-3xl shadow-2xl w-full max-w-md overflow-hidden p-6 border border-slate-100">
            <div className="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
              <h3 className="text-base font-black text-slate-900 flex items-center space-x-2">
                {editingCustomer ? (
                  <Pencil className="w-5 h-5 text-[#0D9488]" />
                ) : (
                  <UserPlus className="w-5 h-5 text-[#0D9488]" />
                )}
                <span>{editingCustomer ? 'Edit Data Pelanggan' : 'Registrasi Pelanggan Baru'}</span>
              </h3>
              <button
                type="button"
                onClick={() => {
                  setIsAddModalOpen(false);
                  setEditingCustomer(null);
                }}
                className="p-1 text-slate-400 hover:text-slate-600 rounded-lg cursor-pointer"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleSaveCustomer} className="space-y-4">
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Nama Lengkap / Instansi</label>
                <input
                  type="text"
                  required
                  value={name}
                  onChange={(e) => setName(e.target.value)}
                  placeholder="Contoh: Toko Barokah Abadi"
                  className="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs focus:ring-2 focus:ring-[#0D9488] focus:outline-none"
                />
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Tipe Pelanggan</label>
                <div className="grid grid-cols-2 gap-2">
                  <button
                    type="button"
                    onClick={() => setType('individual')}
                    className={`py-2 text-xs font-bold rounded-xl border transition-all ${
                      type === 'individual'
                        ? 'border-[#0D9488] bg-teal-50 text-teal-900 shadow-xs'
                        : 'border-slate-200 text-slate-600 hover:bg-slate-50'
                    }`}
                  >
                    Individu
                  </button>
                  <button
                    type="button"
                    onClick={() => {
                      setType('business');
                      if (!editingCustomer && creditLimit === 0) {
                        setCreditLimit(crmSettings.defaultCreditLimit ?? 5000000);
                        setPaymentTerms(crmSettings.defaultPaymentTerms ?? 14);
                      }
                    }}
                    className={`py-2 text-xs font-bold rounded-xl border transition-all ${
                      type === 'business'
                        ? 'border-[#0D9488] bg-teal-50 text-teal-900 shadow-xs'
                        : 'border-slate-200 text-slate-600 hover:bg-slate-50'
                    }`}
                  >
                    Reseller
                  </button>
                </div>
              </div>

              {type === 'individual' && (
                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">
                    Tier Member (Manual / Otomatis via Poin)
                  </label>
                  <div className="grid grid-cols-3 gap-2">
                    {(['Reguler', 'Silver', 'Gold'] as const).map((tOpt) => (
                      <button
                        key={tOpt}
                        type="button"
                        onClick={() => setTier(tOpt)}
                        className={`py-2 text-xs font-bold rounded-xl border transition-all cursor-pointer ${
                          tier === tOpt
                            ? 'border-[#0D9488] bg-teal-50 text-teal-900 shadow-xs'
                            : 'border-slate-200 text-slate-600 hover:bg-slate-50'
                        }`}
                      >
                        {tOpt}
                      </button>
                    ))}
                  </div>
                </div>
              )}

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">No. WhatsApp / HP</label>
                  <input
                    type="tel"
                    value={phone}
                    onChange={(e) => setPhone(e.target.value)}
                    onBlur={() => {
                      if (phone.trim()) setPhone(normalizePhoneE164(phone));
                    }}
                    placeholder="+62 851-xxxx-xxxx atau 0812..."
                    className="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs focus:ring-2 focus:ring-[#0D9488] focus:outline-none tabular-nums"
                  />
                </div>

                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">Email</label>
                  <input
                    type="email"
                    value={email}
                    onChange={(e) => setEmail(e.target.value)}
                    placeholder="nama@domain.com"
                    className="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs focus:ring-2 focus:ring-[#0D9488] focus:outline-none"
                  />
                </div>
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Keterangan / Catatan</label>
                <textarea
                  rows={2}
                  value={notes}
                  onChange={(e) => setNotes(e.target.value)}
                  placeholder="Contoh: Alamat pengiriman, langganan tetap, atau catatan khusus..."
                  className="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs focus:ring-2 focus:ring-[#0D9488] focus:outline-none resize-none"
                />
              </div>

              {type === 'business' && canCreditLimit && (
                <div className="grid grid-cols-2 gap-3 p-3 bg-slate-50 rounded-2xl border border-slate-200">
                  <div>
                    <label className="block text-[11px] font-bold text-slate-700 mb-1">Plafon Kredit (Rp)</label>
                    <FormattedNumberInput
                      min={0}
                      value={creditLimit}
                      onChange={setCreditLimit}
                      placeholder="Contoh: 5.000.000"
                      className="w-full px-3 py-1.5 border border-slate-300 rounded-xl text-xs font-bold text-slate-900 focus:ring-2 focus:ring-[#0D9488] outline-none bg-white"
                    />
                  </div>
                  <div>
                    <label className="block text-[11px] font-bold text-slate-700 mb-1">Jatuh Tempo (Hari)</label>
                    <select
                      value={paymentTerms}
                      onChange={(e) => setPaymentTerms(Number(e.target.value))}
                      className="w-full px-3 py-1.5 border border-slate-300 rounded-xl text-xs font-bold text-slate-900 focus:ring-2 focus:ring-[#0D9488] outline-none bg-white"
                    >
                      <option value="7">7 Hari</option>
                      <option value="14">14 Hari</option>
                      <option value="30">30 Hari</option>
                      <option value="45">45 Hari</option>
                      <option value="60">60 Hari</option>
                    </select>
                  </div>
                </div>
              )}

              {editingCustomer && (
                <label className="flex items-center justify-between p-3 bg-slate-50 rounded-2xl border border-slate-200 cursor-pointer">
                  <div>
                    <span className="text-xs font-bold text-slate-800 block">Status Pelanggan Aktif</span>
                    <span className="text-[11px] text-slate-500">
                      Nonaktifkan jika pelanggan sudah tidak bertransaksi
                    </span>
                  </div>
                  <input
                    type="checkbox"
                    checked={isActive}
                    onChange={(e) => setIsActive(e.target.checked)}
                    className="w-4 h-4 rounded border-slate-300 text-[#0D9488] focus:ring-[#0D9488]"
                  />
                </label>
              )}

              <div className="flex items-center justify-end space-x-2 pt-3 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => {
                    setIsAddModalOpen(false);
                    setEditingCustomer(null);
                  }}
                  className="px-4 py-2 border border-slate-200 text-slate-600 rounded-xl text-xs font-bold hover:bg-slate-50 cursor-pointer"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={isSaving}
                  className="px-4 py-2 bg-[#0D9488] text-white rounded-xl text-xs font-bold hover:bg-[#0F766E] shadow-md shadow-teal-900/20 disabled:opacity-50 cursor-pointer"
                >
                  {isSaving ? 'Menyimpan...' : editingCustomer ? 'Simpan Perubahan' : 'Simpan Pelanggan'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Modal Delete Customer (Soft Delete / Hard Delete) */}
      {deletingCustomer && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4 animate-fade-in">
          <div className="bg-white rounded-3xl shadow-2xl w-full max-w-md overflow-hidden p-6 border border-slate-100 space-y-4">
            <div className="flex items-center justify-between pb-3 border-b border-slate-100">
              <h3 className="text-base font-black text-slate-900 flex items-center space-x-2">
                <Trash2 className="w-5 h-5 text-rose-600" />
                <span>Hapus Pelanggan</span>
              </h3>
              <button
                type="button"
                onClick={() => {
                  setDeletingCustomer(null);
                  setDeleteError(null);
                }}
                disabled={isDeleting}
                className="p-1 text-slate-400 hover:text-slate-600 rounded-lg cursor-pointer"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <div className="p-3.5 bg-slate-50 rounded-2xl border border-slate-200 space-y-2 text-xs">
              <div>
                <p className="font-black text-slate-900 text-sm">{deletingCustomer.name}</p>
                <p className="text-[11px] text-slate-500 font-mono">{deletingCustomer.customer_code}</p>
              </div>

              <div className="pt-2 border-t border-slate-200/80 space-y-1.5 text-[11px]">
                <div className="flex items-center justify-between">
                  <span className="text-slate-600">Transaksi Barang</span>
                  <span
                    className={`font-bold ${
                      deletingCustomer.deletion_eligibility?.has_transactions
                        ? 'text-amber-700'
                        : 'text-emerald-700'
                    }`}
                  >
                    {deletingCustomer.deletion_eligibility?.has_transactions
                      ? 'Ada Riwayat Transaksi'
                      : 'Belum Pernah Ada'}
                  </span>
                </div>
                <div className="flex items-center justify-between">
                  <span className="text-slate-600">Hutang / Piutang</span>
                  <span
                    className={`font-bold tabular-nums ${
                      deletingCustomer.deletion_eligibility?.has_active_debt
                        ? 'text-rose-700'
                        : deletingCustomer.deletion_eligibility?.has_any_receivables
                        ? 'text-amber-700'
                        : 'text-emerald-700'
                    }`}
                  >
                    {deletingCustomer.deletion_eligibility?.has_active_debt
                      ? `Hutang Aktif Rp ${Number(
                          deletingCustomer.deletion_eligibility.active_debt_amount || 0
                        ).toLocaleString('id-ID')}`
                      : deletingCustomer.deletion_eligibility?.has_any_receivables
                      ? 'Pernah Ada (Sudah Lunas)'
                      : 'Belum Pernah Ada'}
                  </span>
                </div>
                <div className="flex items-center justify-between">
                  <span className="text-slate-600">Deposito Pelanggan</span>
                  <span
                    className={`font-bold ${
                      deletingCustomer.deletion_eligibility?.has_any_deposits
                        ? 'text-amber-700'
                        : 'text-emerald-700'
                    }`}
                  >
                    {deletingCustomer.deletion_eligibility?.has_any_deposits
                      ? 'Ada Riwayat Deposito'
                      : 'Belum Pernah Ada'}
                  </span>
                </div>
              </div>
            </div>

            {deletingCustomer.deletion_eligibility?.has_active_debt ? (
              <div className="p-3 bg-rose-50 border border-rose-200 rounded-2xl flex items-start space-x-2 text-[11px] text-rose-800 leading-relaxed">
                <ShieldAlert className="w-4 h-4 text-rose-600 shrink-0 mt-0.5" />
                <div>
                  <span className="font-bold">Penghapusan Ditolak:</span> Pelanggan ini masih memiliki hutang aktif sebesar{' '}
                  <span className="font-bold tabular-nums">
                    Rp{' '}
                    {Number(deletingCustomer.deletion_eligibility.active_debt_amount || 0).toLocaleString(
                      'id-ID'
                    )}
                  </span>
                  . Lunasi atau selesaikan piutang terlebih dahulu sebelum menghapus pelanggan.
                </div>
              </div>
            ) : deletingCustomer.deletion_eligibility?.can_hard_delete ? (
              <div className="p-3 bg-teal-50 border border-teal-200 rounded-2xl text-[11px] text-teal-900 leading-relaxed">
                Pelanggan ini belum pernah memiliki transaksi barang, hutang, maupun deposito. Anda dapat memilih{' '}
                <span className="font-bold">Soft Delete</span> (arsipkan sementara) atau{' '}
                <span className="font-bold">Hard Delete</span> (hapus permanen dari database).
              </div>
            ) : (
              <div className="p-3 bg-amber-50 border border-amber-200 rounded-2xl flex items-start space-x-2 text-[11px] text-amber-900 leading-relaxed">
                <AlertTriangle className="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                <div>
                  Pelanggan sudah memiliki riwayat transaksi barang, piutang lunas, atau deposito sehingga{' '}
                  <span className="font-bold">Hard Delete tidak diizinkan</span>. Gunakan{' '}
                  <span className="font-bold">Soft Delete</span> untuk menyembunyikan pelanggan tanpa merusak histori keuangan.
                </div>
              </div>
            )}

            {deleteError && (
              <div className="p-3 bg-rose-50 border border-rose-200 rounded-2xl text-[11px] font-medium text-rose-700">
                {deleteError}
              </div>
            )}

            <div className="flex items-center justify-end flex-wrap gap-2 pt-3 border-t border-slate-100">
              <button
                type="button"
                onClick={() => {
                  setDeletingCustomer(null);
                  setDeleteError(null);
                }}
                disabled={isDeleting}
                className="px-4 py-2 border border-slate-200 text-slate-600 rounded-xl text-xs font-bold hover:bg-slate-50 cursor-pointer disabled:opacity-50"
              >
                {deletingCustomer.deletion_eligibility?.has_active_debt ? 'Tutup' : 'Batal'}
              </button>

              {!deletingCustomer.deletion_eligibility?.has_active_debt && (
                <>
                  <button
                    type="button"
                    onClick={() => handleDeleteCustomer('soft')}
                    disabled={isDeleting}
                    className="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white rounded-xl text-xs font-bold shadow-xs cursor-pointer disabled:opacity-50"
                  >
                    {isDeleting ? 'Memproses...' : 'Soft Delete'}
                  </button>

                  {deletingCustomer.deletion_eligibility?.can_hard_delete && (
                    <button
                      type="button"
                      onClick={() => handleDeleteCustomer('hard')}
                      disabled={isDeleting}
                      className="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-bold shadow-xs cursor-pointer disabled:opacity-50"
                    >
                      {isDeleting ? 'Memproses...' : 'Hard Delete (Permanen)'}
                    </button>
                  )}
                </>
              )}
            </div>
          </div>
        </div>
      )}

      {/* Modal Merge Customers */}
      {isMergeModalOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4 animate-fade-in">
          <div className="bg-white rounded-3xl shadow-2xl w-full max-w-lg overflow-hidden p-6 border border-slate-100">
            <div className="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
              <h3 className="text-base font-black text-slate-900 flex items-center space-x-2">
                <GitMerge className="w-5 h-5 text-[#0D9488]" />
                <span>Penggabungan Pelanggan (Merge)</span>
              </h3>
              <button
                onClick={() => setIsMergeModalOpen(false)}
                className="p-1 text-slate-400 hover:text-slate-600 rounded-lg"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleMergeCustomers} className="space-y-4">
              <div className="p-3 bg-amber-50 border border-amber-200 rounded-2xl flex items-start space-x-2 text-[11px] text-amber-900 leading-relaxed">
                <AlertTriangle className="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                <div>
                  <span className="font-bold">Perhatian:</span> Seluruh riwayat transaksi POS, nota penjualan, dan saldo poin loyalitas pelanggan sumber akan dialihkan secara permanen ke pelanggan utama. Kontak sumber akan dinonaktifkan.
                </div>
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  1. Pilih Pelanggan Duplikat / Sumber (Akan Dinonaktifkan)
                </label>
                <select
                  required
                  value={sourceCustomerId}
                  onChange={(e) => setSourceCustomerId(e.target.value ? Number(e.target.value) : '')}
                  className="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs font-medium focus:ring-2 focus:ring-[#0D9488] focus:outline-none bg-white"
                >
                  <option value="">-- Pilih Kontak Sumber --</option>
                  {customers
                    .filter((c) => !c.merged_to_id && c.id !== targetCustomerId)
                    .map((c) => (
                      <option key={c.id} value={c.id}>
                        {c.name} ({c.customer_code || `ID #${c.id}`}) - Poin: {c.loyalty_points || 0}
                      </option>
                    ))}
                </select>
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  2. Pilih Pelanggan Utama / Target (Tetap Aktif & Menerima Data)
                </label>
                <select
                  required
                  value={targetCustomerId}
                  onChange={(e) => setTargetCustomerId(e.target.value ? Number(e.target.value) : '')}
                  className="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs font-medium focus:ring-2 focus:ring-[#0D9488] focus:outline-none bg-white"
                >
                  <option value="">-- Pilih Kontak Utama --</option>
                  {customers
                    .filter((c) => !c.merged_to_id && c.id !== sourceCustomerId)
                    .map((c) => (
                      <option key={c.id} value={c.id}>
                        {c.name} ({c.customer_code || `ID #${c.id}`}) - Poin: {c.loyalty_points || 0}
                      </option>
                    ))}
                </select>
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  Alasan Penggabungan
                </label>
                <input
                  type="text"
                  required
                  value={mergeReason}
                  onChange={(e) => setMergeReason(e.target.value)}
                  placeholder="Contoh: Duplikasi pendaftaran dengan nomor HP berbeda"
                  className="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs focus:ring-2 focus:ring-[#0D9488] focus:outline-none"
                />
              </div>

              <div className="flex items-center justify-end space-x-2 pt-3 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => setIsMergeModalOpen(false)}
                  disabled={isMerging}
                  className="px-4 py-2 border border-slate-200 text-slate-600 rounded-xl text-xs font-bold hover:bg-slate-50 disabled:opacity-50"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={isMerging}
                  className="px-4 py-2 bg-[#0D9488] text-white rounded-xl text-xs font-bold hover:bg-[#0F766E] shadow-md shadow-teal-900/20 flex items-center space-x-2 disabled:opacity-50"
                >
                  {isMerging ? (
                    <>
                      <RefreshCw className="w-4 h-4 animate-spin" />
                      <span>Memproses...</span>
                    </>
                  ) : (
                    <>
                      <GitMerge className="w-4 h-4" />
                      <span>Gabungkan Kontak</span>
                    </>
                  )}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      <ResellerShareModal
        isOpen={isShareModalOpen}
        onClose={() => setIsShareModalOpen(false)}
        onNotify={(msg) => {
          setNotification(msg);
          setTimeout(() => setNotification(null), 4000);
        }}
      />

      {/* Modal Kelola Penerima Barang Pelanggan */}
      {recipientTargetCustomer && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl shadow-2xl w-full max-w-lg overflow-hidden border border-slate-200 animate-scale-in flex flex-col max-h-[90vh]">
            <div className="bg-gradient-to-r from-[#115E59] to-[#0D9488] p-5 text-white flex items-center justify-between shrink-0">
              <div>
                <h3 className="text-base font-black flex items-center gap-2">
                  <UserCheck className="w-4 h-4" />
                  <span>Daftar Penerima Barang</span>
                </h3>
                <p className="text-xs text-teal-100 mt-0.5">
                  Pelanggan: <strong>{recipientTargetCustomer.name}</strong>
                </p>
              </div>
              <button
                type="button"
                onClick={() => setRecipientTargetCustomer(null)}
                className="p-1.5 rounded-full hover:bg-white/20 text-white cursor-pointer"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <div className="p-5 overflow-y-auto space-y-4 text-xs flex-1">
              {recipientError && (
                <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 font-semibold">
                  {recipientError}
                </div>
              )}

              <form onSubmit={handleAddCustomerRecipient} className="bg-slate-50 border border-slate-200 rounded-2xl p-4 space-y-3">
                <p className="font-extrabold text-slate-700 uppercase tracking-wider text-[11px]">
                  + Tambah Penerima Baru
                </p>
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                  <div>
                    <label className="block font-bold text-slate-700 mb-1">Nama Penerima *</label>
                    <input
                      type="text"
                      required
                      value={newRecipientName}
                      onChange={(e) => setNewRecipientName(e.target.value)}
                      placeholder="Nama penerima / kurir"
                      className="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl font-bold text-slate-900 focus:outline-none focus:ring-2 focus:ring-[#0D9488]"
                    />
                  </div>
                  <div>
                    <label className="block font-bold text-slate-700 mb-1">No. HP / WhatsApp</label>
                    <input
                      type="text"
                      value={newRecipientPhone}
                      onChange={(e) => setNewRecipientPhone(e.target.value)}
                      placeholder="08xxxxxxxxxx"
                      className="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-slate-900 focus:outline-none focus:ring-2 focus:ring-[#0D9488]"
                    />
                  </div>
                </div>
                <div>
                  <label className="block font-bold text-slate-700 mb-1">Catatan / Alamat Pengiriman</label>
                  <input
                    type="text"
                    value={newRecipientNotes}
                    onChange={(e) => setNewRecipientNotes(e.target.value)}
                    placeholder="Contoh: Gudang Belakang / Keluarga"
                    className="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-slate-900 focus:outline-none focus:ring-2 focus:ring-[#0D9488]"
                  />
                </div>
                <div className="flex justify-end">
                  <button
                    type="submit"
                    disabled={isSavingRecipient}
                    className="px-4 py-2 rounded-xl bg-[#0D9488] hover:bg-[#0F766E] text-white font-bold inline-flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
                  >
                    {isSavingRecipient && <Loader2 className="w-3.5 h-3.5 animate-spin" />}
                    <span>{isSavingRecipient ? 'Menyimpan...' : 'Simpan Penerima'}</span>
                  </button>
                </div>
              </form>

              <div className="space-y-2">
                <p className="font-extrabold text-slate-700 uppercase tracking-wider text-[11px]">
                  Penerima Tersimpan ({recipientsList.length})
                </p>
                {isLoadingRecipients ? (
                  <div className="py-6 text-center text-slate-400">Memuat penerima...</div>
                ) : recipientsList.length === 0 ? (
                  <div className="py-6 text-center text-slate-400 bg-slate-50 rounded-2xl border border-dashed border-slate-200">
                    Belum ada penerima barang terdaftar untuk pelanggan ini.
                  </div>
                ) : (
                  <div className="divide-y divide-slate-100 border border-slate-200 rounded-2xl overflow-hidden">
                    {recipientsList.map((r) => (
                      <div key={r.id} className="p-3 bg-white flex items-center justify-between gap-3">
                        <div className="min-w-0">
                          <p className="font-bold text-slate-900 truncate">{r.name}</p>
                          <p className="text-[11px] text-slate-500">
                            {r.phone || '-'}
                            {r.notes ? ` • ${r.notes}` : ''}
                          </p>
                        </div>
                        <button
                          type="button"
                          onClick={() => handleDeleteCustomerRecipient(r.id)}
                          className="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 cursor-pointer shrink-0"
                          title="Hapus penerima"
                        >
                          <Trash2 className="w-4 h-4" />
                        </button>
                      </div>
                    ))}
                  </div>
                )}
              </div>
            </div>

            <div className="p-4 border-t border-slate-100 bg-slate-50 flex justify-end shrink-0">
              <button
                type="button"
                onClick={() => setRecipientTargetCustomer(null)}
                className="px-4 py-2 rounded-xl bg-white border border-slate-200 text-slate-700 font-bold hover:bg-slate-100 cursor-pointer text-xs"
              >
                Tutup
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
