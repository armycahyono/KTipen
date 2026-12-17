import React, { useEffect, useMemo, useState } from 'react';
import {
  Store,
  Building2,
  Users,
  Clock,
  Percent,
  CheckCircle2,
  Loader2,
  Plus,
  Pencil,
  Upload,
  Trash2,
  X,
  ShieldCheck,
  CreditCard,
  ShoppingBag,
  UtensilsCrossed,
  Layers,
  Package,
  UserCheck,
  Ban,
  Camera,
  User,
  Wallet,
} from 'lucide-react';
import { TenantSubscriptionTab } from './TenantSubscriptionTab';
import { ExperienceSettingsTab } from './ExperienceSettingsTab';
import { organizationService } from '../../services/api/organizationService';
import {
  storeSettingsService,
  type StoreProfile,
  type StoreBranch,
  type StoreEmployee,
  type StoreShiftSettings,
  type StoreTaxSettings,
  type StorePosSettings,
  type StorePaymentMethod,
} from '../../services/api/storeSettingsService';
import { usePosStore } from '../../stores/usePosStore';
import { useExperience } from '../../hooks/useExperience';
import { FormattedNumberInput } from '../../components/common/FormattedNumberInput';
import { uploadEmployeeProfileAvatar } from '../../utils/userProfile';

type SettingsTab =
  | 'profile'
  | 'branches'
  | 'employees'
  | 'payments'
  | 'pos'
  | 'shift'
  | 'tax'
  | 'experience'
  | 'subscription';

export const StoreSettingsScreen: React.FC = () => {
  const { mode: experienceMode, hasFeature, refresh: refreshExperience } = useExperience();
  const isSimpleMode = experienceMode === 'simple';
  const canFnbTables = true;
  const canCashRounding = hasFeature('tax.cash_rounding');
  const canMultiUnit = hasFeature('catalog.multi_unit');

  const [activeTab, setActiveTab] = useState<SettingsTab>('profile');
  const [isLoading, setIsLoading] = useState(true);
  const [isSaving, setIsSaving] = useState(false);
  const [togglingPaymentId, setTogglingPaymentId] = useState<number | null>(null);
  const [toast, setToast] = useState<string | null>(null);

  const [profile, setProfile] = useState<StoreProfile | null>(null);
  const [isEditingProfile, setIsEditingProfile] = useState(false);
  const [profileSnapshot, setProfileSnapshot] = useState<StoreProfile | null>(null);
  const [logoFile, setLogoFile] = useState<File | null>(null);
  const [logoPreview, setLogoPreview] = useState<string | null>(null);
  const [empAvatarFile, setEmpAvatarFile] = useState<File | null>(null);
  const [empAvatarPreview, setEmpAvatarPreview] = useState<string | null>(null);

  const [branches, setBranches] = useState<StoreBranch[]>([]);
  const [warehouses, setWarehouses] = useState<any[]>([]);
  const [employees, setEmployees] = useState<StoreEmployee[]>([]);
  const [paymentMethods, setPaymentMethods] = useState<StorePaymentMethod[]>([]);
  const [shiftSettings, setShiftSettings] = useState<StoreShiftSettings>({
    require_open_shift: true,
    default_opening_cash: 200000,
    variance_tolerance: 5000,
    blind_close: false,
    require_variance_note: true,
    shifts: [
      { name: 'Shift Pagi', start_time: '07:00', end_time: '15:00' },
      { name: 'Shift Siang / Malam', start_time: '15:00', end_time: '23:00' },
    ],
  });
  const [taxSettings, setTaxSettings] = useState<StoreTaxSettings>({
    tax_enabled: false,
    tax_name: 'PPN',
    tax_rate: 0,
    tax_inclusive: false,
    rounding_mode: 0,
    rounding_label: 'Pembulatan Kasir',
    rounding_direction: 'nearest',
  });
  const [posSettings, setPosSettings] = useState<StorePosSettings>({
    enable_table_management: false,
    enable_dine_in_takeaway: false,
    enable_kitchen_orders: false,
    enable_multi_unit: usePosStore.getState().enableMultiUnit,
    recipient_mode: usePosStore.getState().recipientMode,
    allow_negative_stock: false,
    enable_fnb_mode: usePosStore.getState().enableFnbMode,
  });

  // Branch Modal
  const [branchModalOpen, setBranchModalOpen] = useState(false);
  const [editingBranch, setEditingBranch] = useState<StoreBranch | null>(null);
  const [branchForm, setBranchForm] = useState({
    name: '',
    branch_code: '',
    branch_type: 'store' as 'store' | 'outlet' | 'office' | 'kiosk',
    phone: '',
    email: '',
    address: '',
    manager_name: '',
    manager_phone: '',
    is_main_branch: false,
    status: 'active' as 'active' | 'inactive',
  });

  // Employee Modal
  const [empModalOpen, setEmpModalOpen] = useState(false);
  const [editingEmp, setEditingEmp] = useState<StoreEmployee | null>(null);
  const [empFeedback, setEmpFeedback] = useState<string | null>(null);
  const [empForm, setEmpForm] = useState({
    name: '',
    email: '',
    phone: '',
    role: 'cashier' as 'cashier' | 'supervisor' | 'admin' | 'owner',
    status: 'active' as 'active' | 'inactive',
    branch_id: '' as string | number,
    warehouse_ids: [] as number[],
    password: '',
    password_confirmation: '',
  });

  const showToast = (msg: string) => {
    setToast(msg);
    setTimeout(() => setToast(null), 4000);
  };

  const loadAll = async () => {
    setIsLoading(true);
    try {
      const [data, whList] = await Promise.all([
        storeSettingsService.getAll(),
        organizationService.listWarehouses().catch(() => []),
      ]);
      setProfile(data.profile);
      setLogoPreview(data.profile.logo || null);
      setBranches(data.branches || []);
      setWarehouses(Array.isArray(whList) ? whList : []);
      setEmployees(data.employees || []);
      setPaymentMethods(data.payment_methods || []);
      if (data.shift_settings) setShiftSettings(data.shift_settings);
      if (data.tax_settings) setTaxSettings(data.tax_settings);
      if (data.pos_settings) {
        setPosSettings(data.pos_settings);
        usePosStore.getState().syncStorePosSettings(data.pos_settings);
      }
    } catch {
      // keep fallback state
    } finally {
      setIsLoading(false);
    }
  };

  const handleTogglePaymentMethod = async (pm: StorePaymentMethod) => {
    setTogglingPaymentId(pm.id);
    try {
      const updated = await storeSettingsService.updatePaymentMethodStatus(pm.id, !pm.is_active);
      setPaymentMethods((prev) => prev.map((item) => (item.id === updated.id ? updated : item)));
      await storeSettingsService.getAll();
      showToast(
        `${updated.name} berhasil ${updated.is_active ? 'diaktifkan' : 'dinonaktifkan'} untuk transaksi kasir.`
      );
    } catch (err: any) {
      alert(err?.response?.data?.detail || err?.response?.data?.message || 'Gagal memperbarui metode pembayaran.');
    } finally {
      setTogglingPaymentId(null);
    }
  };

  useEffect(() => {
    loadAll();
  }, []);

  const handleSaveProfile = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!profile) return;
    setIsSaving(true);
    try {
      const fd = new FormData();
      fd.append('name', profile.name);
      if (profile.legal_name) fd.append('legal_name', profile.legal_name);
      if (profile.tax_number) fd.append('tax_number', profile.tax_number);
      fd.append('email', profile.email);
      fd.append('phone', profile.phone);
      if (profile.address) fd.append('address', profile.address);
      if (profile.slogan) fd.append('slogan', profile.slogan);
      if (profile.receipt_footer) fd.append('receipt_footer', profile.receipt_footer);
      if (logoFile) fd.append('logo', logoFile);

      const updated = await storeSettingsService.updateProfile(fd);
      setProfile(updated.profile);
      setProfileSnapshot(updated.profile);
      setLogoFile(null);
      setLogoPreview(updated.profile.logo || logoPreview);
      setIsEditingProfile(false);
      showToast('Identitas & profil toko berhasil disimpan.');
    } catch (err: any) {
      alert(err?.response?.data?.message || 'Gagal menyimpan profil toko.');
    } finally {
      setIsSaving(false);
    }
  };

  const startEditProfile = () => {
    setProfileSnapshot(profile);
    setLogoFile(null);
    setIsEditingProfile(true);
  };

  const cancelEditProfile = () => {
    if (profileSnapshot) {
      setProfile(profileSnapshot);
      setLogoPreview(profileSnapshot.logo || null);
    }
    setLogoFile(null);
    setIsEditingProfile(false);
  };

  const openBranchModal = (b?: StoreBranch) => {
    if (b) {
      setEditingBranch(b);
      setBranchForm({
        name: b.name,
        branch_code: b.branch_code,
        branch_type: b.branch_type,
        phone: b.phone || '',
        email: b.email || '',
        address: b.address || '',
        manager_name: b.manager_name || '',
        manager_phone: b.manager_phone || '',
        is_main_branch: b.is_main_branch,
        status: b.status,
      });
    } else {
      setEditingBranch(null);
      setBranchForm({
        name: '',
        branch_code: '',
        branch_type: 'store',
        phone: '',
        email: '',
        address: '',
        manager_name: '',
        manager_phone: '',
        is_main_branch: false,
        status: 'active',
      });
    }
    setBranchModalOpen(true);
  };

  const handleSaveBranch = async (e: React.FormEvent) => {
    e.preventDefault();
    setIsSaving(true);
    try {
      if (editingBranch) {
        await storeSettingsService.updateBranch(editingBranch.id, branchForm);
        showToast('Data cabang berhasil diperbarui.');
      } else {
        await storeSettingsService.createBranch(branchForm);
        showToast('Cabang baru berhasil ditambahkan.');
      }
      setBranchModalOpen(false);
      await loadAll();
    } catch (err: any) {
      alert(err?.response?.data?.message || 'Gagal menyimpan data cabang.');
    } finally {
      setIsSaving(false);
    }
  };

  const openEmpModal = (emp?: StoreEmployee) => {
    setEmpFeedback(null);
    setEmpAvatarFile(null);
    setEmpAvatarPreview((emp as any)?.avatar_url || null);
    if (emp) {
      setEditingEmp(emp);
      setEmpForm({
        name: emp.name,
        email: emp.email,
        phone: emp.phone || '',
        role: emp.role,
        status: emp.status,
        branch_id: emp.branch_id ?? '',
        warehouse_ids: Array.isArray(emp.warehouse_ids) ? emp.warehouse_ids : [],
        password: '',
        password_confirmation: '',
      });
    } else {
      setEditingEmp(null);
      setEmpForm({
        name: '',
        email: '',
        phone: '',
        role: 'cashier',
        status: 'active',
        branch_id: '',
        warehouse_ids: [],
        password: '',
        password_confirmation: '',
      });
    }
    setEmpModalOpen(true);
  };

  const handleSaveEmployee = async (e: React.FormEvent) => {
    e.preventDefault();
    setEmpFeedback(null);
    if (!editingEmp || empForm.password.length > 0 || empForm.password_confirmation.length > 0) {
      if (empForm.password.length < 6) {
        setEmpFeedback('Kata sandi minimal 6 karakter.');
        return;
      }
      if (empForm.password !== empForm.password_confirmation) {
        setEmpFeedback('Konfirmasi kata sandi tidak cocok.');
        return;
      }
    }

    setIsSaving(true);
    try {
      const branchId = empForm.branch_id ? Number(empForm.branch_id) : null;
      if (editingEmp) {
        await storeSettingsService.updateEmployee(editingEmp.id, {
          name: empForm.name,
          email: empForm.email,
          phone: empForm.phone || undefined,
          role: empForm.role,
          status: empForm.status,
          branch_id: branchId,
          warehouse_ids: empForm.warehouse_ids,
          ...(empForm.password
            ? { password: empForm.password, password_confirmation: empForm.password_confirmation }
            : {}),
        });
        if (empAvatarFile) {
          await uploadEmployeeProfileAvatar(editingEmp.id, empAvatarFile);
        }
        showToast(
          empForm.password
            ? 'Data karyawan & kata sandi berhasil diperbarui (sesi login lama dicabut).'
            : 'Data karyawan berhasil diperbarui.'
        );
      } else {
        const createdEmp = await storeSettingsService.createEmployee({
          name: empForm.name,
          email: empForm.email,
          phone: empForm.phone || undefined,
          role: empForm.role,
          password: empForm.password,
          password_confirmation: empForm.password_confirmation,
          branch_id: branchId,
          warehouse_ids: empForm.warehouse_ids,
        });
        if (empAvatarFile && createdEmp?.id) {
          await uploadEmployeeProfileAvatar(Number(createdEmp.id), empAvatarFile);
        }
        showToast('Akun karyawan baru berhasil dibuat.');
      }
      setEmpModalOpen(false);
      await loadAll();
    } catch (err: any) {
      setEmpFeedback(
        err?.data?.detail ||
          err?.data?.message ||
          err?.message ||
          err?.response?.data?.detail ||
          err?.response?.data?.message ||
          'Gagal menyimpan akun karyawan.'
      );
    } finally {
      setIsSaving(false);
    }
  };

  const handleToggleEmployeeStatus = async (emp: StoreEmployee) => {
    const nextStatus = emp.status === 'active' ? 'inactive' : 'active';
    if (
      nextStatus === 'inactive' &&
      !window.confirm(`Nonaktifkan akun "${emp.name}"? Sesi login aktif akun ini akan dicabut.`)
    ) {
      return;
    }

    setIsSaving(true);
    try {
      await storeSettingsService.updateEmployee(emp.id, {
        name: emp.name,
        email: emp.email,
        phone: emp.phone || undefined,
        role: emp.role,
        status: nextStatus,
        branch_id: emp.branch_id ?? null,
      });
      showToast(
        nextStatus === 'inactive'
          ? `Akun ${emp.name} berhasil dinonaktifkan.`
          : `Akun ${emp.name} berhasil diaktifkan kembali.`
      );
      await loadAll();
    } catch (err: any) {
      alert(err?.response?.data?.detail || err?.response?.data?.message || 'Gagal mengubah status akun.');
    } finally {
      setIsSaving(false);
    }
  };

  const formatEmployeeRoleLabel = (role: StoreEmployee['role']) => {
    if (isSimpleMode) {
      return role === 'owner' || role === 'admin' ? 'Pemilik' : 'Kasir';
    }
    if (experienceMode === 'business') {
      const map: Record<StoreEmployee['role'], string> = {
        owner: 'Pemilik',
        admin: 'Admin Toko',
        supervisor: 'Kepala Kasir',
        cashier: 'Kasir',
      };
      return map[role] || role;
    }
    const proMap: Record<StoreEmployee['role'], string> = {
      owner: 'Owner',
      admin: 'Admin Toko',
      supervisor: 'Supervisor',
      cashier: 'Kasir',
    };
    return proMap[role] || role;
  };

  const formatJoinedDate = (dateStr?: string | null) => {
    if (!dateStr) return '-';
    const dt = new Date(dateStr);
    if (Number.isNaN(dt.getTime())) return '-';
    return dt.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
  };

  const handleSaveShift = async (e: React.FormEvent) => {
    e.preventDefault();
    setIsSaving(true);
    try {
      const saved = await storeSettingsService.updateShiftSettings(shiftSettings);
      setShiftSettings(saved);
      await storeSettingsService.getAll();
      showToast('Pengaturan shift kasir berhasil disimpan.');
    } catch (err: any) {
      alert(err?.response?.data?.message || 'Gagal menyimpan pengaturan shift.');
    } finally {
      setIsSaving(false);
    }
  };

  const handleSaveTax = async (e: React.FormEvent) => {
    e.preventDefault();
    setIsSaving(true);
    try {
      const saved = await storeSettingsService.updateTaxSettings(taxSettings);
      setTaxSettings(saved);
      await storeSettingsService.getAll();
      showToast('Pengaturan pajak & pembulatan berhasil disimpan.');
    } catch (err: any) {
      alert(err?.response?.data?.message || 'Gagal menyimpan pengaturan pajak.');
    } finally {
      setIsSaving(false);
    }
  };

  const handleSavePosSettings = async (e: React.FormEvent) => {
    e.preventDefault();
    setIsSaving(true);
    try {
      const saved = await storeSettingsService.updatePosSettings({
        ...posSettings,
        enable_fnb_mode: posSettings.enable_table_management || posSettings.enable_dine_in_takeaway,
      });
      setPosSettings(saved);
      usePosStore.getState().syncStorePosSettings(saved);
      await Promise.all([storeSettingsService.getAll(), refreshExperience()]);
      showToast('Pengaturan operasional kasir berhasil disimpan untuk seluruh outlet.');
    } catch (err: any) {
      alert(err?.response?.data?.message || 'Gagal menyimpan pengaturan operasional kasir.');
    } finally {
      setIsSaving(false);
    }
  };

  const profileDetails: Array<{
    label: string;
    value?: string | null;
    mono?: boolean;
    full?: boolean;
  }> = profile
    ? [
        ...(!isSimpleMode
          ? [
              { label: 'Nama Legal / Badan Usaha', value: profile.legal_name },
              { label: 'NPWP Toko', value: profile.tax_number, mono: true },
            ]
          : []),
        { label: 'No. Telepon / WhatsApp Toko', value: profile.phone, mono: true },
        { label: 'Email Resmi Toko', value: profile.email },
        {
          label: isSimpleMode ? 'Alamat Toko' : 'Alamat Lengkap Toko Pusat',
          value: profile.address,
          full: true,
        },
        {
          label: isSimpleMode ? 'Catatan Footer Struk' : 'Catatan Footer Struk Belanja',
          value: profile.receipt_footer,
          full: true,
        },
      ]
    : [];

  const tabs: Array<{ id: SettingsTab; label: string; icon: any }> = useMemo(() => {
    return [
      { id: 'profile', label: 'Identitas Toko', icon: Store },
      { id: 'experience', label: 'Jenis Usaha & Tampilan', icon: Layers },
      { id: 'branches', label: 'Cabang & Outlet', icon: Building2 },
      { id: 'employees', label: 'Karyawan & Kasir', icon: Users },
      { id: 'payments', label: 'Metode Pembayaran', icon: Wallet },
      { id: 'pos', label: 'Operasional Kasir', icon: ShoppingBag },
      { id: 'shift', label: 'Pengaturan Shift', icon: Clock },
      { id: 'subscription', label: 'Langganan', icon: CreditCard },
    ];
  }, [isSimpleMode, branches.length]);

  useEffect(() => {
    if (!tabs.some((t) => t.id === activeTab)) {
      setActiveTab('profile');
    }
  }, [tabs, activeTab]);

  return (
    <div className="flex-1 flex flex-col h-full bg-[#F8FAFC] p-4 sm:p-6 lg:p-8 overflow-y-auto">
      <div className="max-w-6xl mx-auto w-full space-y-6">
        <div className="pb-4 border-b border-slate-200">
          <div className="flex flex-wrap items-center gap-2">
            <h1 className="text-xl sm:text-2xl font-black text-slate-900 tracking-tight flex items-center gap-2">
              <Store className="w-6 h-6 text-[#0D9488]" />
              <span>{isSimpleMode ? 'Pengaturan Toko' : 'Pengaturan Toko & Operasional'}</span>
            </h1>
            {isSimpleMode && (
              <span className="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wider bg-teal-50 text-[#0F766E] border border-teal-200">
                Mode Simple
              </span>
            )}
          </div>
          <p className="text-xs sm:text-sm text-slate-500 mt-1">
            {isSimpleMode
              ? 'Atur identitas toko, struk belanja, metode pembayaran, pajak sederhana, dan aturan stok dasar.'
              : 'Pusat pengaturan identitas toko, logo, cabang, akun kasir/karyawan, aturan shift, dan pajak.'}
          </p>
        </div>

        {toast && (
          <div className="fixed top-5 right-5 z-50 px-4 py-3 bg-teal-50 border border-teal-300 rounded-2xl shadow-lg text-xs font-bold text-teal-900 flex items-center gap-2 animate-fade-in">
            <CheckCircle2 className="w-4 h-4 text-[#0D9488]" />
            <span>{toast}</span>
          </div>
        )}

        {/* Tab Switcher */}
        <div className="flex flex-wrap gap-1.5 bg-white p-1.5 rounded-2xl border border-slate-200 shadow-2xs">
          {tabs.map((t) => {
            const Icon = t.icon;
            const active = activeTab === t.id;
            return (
              <button
                key={t.id}
                type="button"
                onClick={() => setActiveTab(t.id)}
                className={`min-h-[40px] px-3.5 py-2 rounded-xl text-xs font-bold flex items-center gap-2 transition-all cursor-pointer ${
                  active ? 'bg-[#0D9488] text-white shadow-xs' : 'text-slate-600 hover:text-slate-900 hover:bg-slate-50'
                }`}
              >
                <Icon className="w-4 h-4 shrink-0" />
                <span>{t.label}</span>
              </button>
            );
          })}
        </div>

        {isLoading ? (
          <div className="py-16 text-center text-slate-400">
            <Loader2 className="w-8 h-8 animate-spin mx-auto mb-2 text-[#0D9488]" />
            <p className="text-xs font-medium">Memuat pengaturan toko...</p>
          </div>
        ) : (
          <>
            {/* TAB 1: IDENTITAS TOKO (RINGKASAN) */}
            {activeTab === 'profile' && profile && !isEditingProfile && (
              <div className="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
                <div className="flex flex-col sm:flex-row sm:items-center gap-5 p-6 border-b border-slate-100">
                  <div className="w-20 h-20 rounded-2xl border border-slate-200 bg-slate-50 flex items-center justify-center overflow-hidden shrink-0">
                    {logoPreview ? (
                      <img src={logoPreview} alt="Logo Toko" className="w-full h-full object-cover" />
                    ) : (
                      <Store className="w-8 h-8 text-slate-300" />
                    )}
                  </div>
                  <div className="flex-1 min-w-0 space-y-1.5">
                    <span className="inline-block px-2 py-0.5 rounded-full bg-teal-50 border border-teal-200 text-[10px] font-bold text-[#0F766E] uppercase tracking-wide">
                      Identitas Toko
                    </span>
                    <h2 className="text-base font-black text-slate-900 truncate">{profile.name}</h2>
                    <p className="text-xs text-slate-500 truncate">
                      {profile.slogan || 'Slogan struk belum diatur'}
                    </p>
                  </div>
                  <button
                    type="button"
                    onClick={startEditProfile}
                    className="shrink-0 inline-flex items-center justify-center gap-1.5 min-h-[48px] px-4 py-2.5 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-extrabold cursor-pointer"
                  >
                    <Pencil className="w-4 h-4" />
                    <span>Edit Identitas</span>
                  </button>
                </div>

                <div className="p-6 grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-4">
                  {profileDetails.map((item) => (
                    <div key={item.label} className={item.full ? 'sm:col-span-2' : ''}>
                      <p className="text-[10px] font-bold uppercase tracking-wide text-slate-500 mb-0.5">
                        {item.label}
                      </p>
                      <p
                        className={`text-xs font-semibold text-slate-800 whitespace-pre-line ${
                          item.mono ? 'tabular-nums' : ''
                        }`}
                      >
                        {item.value || <span className="text-slate-400 font-medium">Belum diisi</span>}
                      </p>
                    </div>
                  ))}
                </div>
              </div>
            )}

            {/* TAB 1: FORM EDIT IDENTITAS TOKO */}
            {activeTab === 'profile' && profile && isEditingProfile && (
              <form onSubmit={handleSaveProfile} className="bg-white p-6 rounded-3xl border border-slate-200 shadow-xs space-y-5">
                <div className="flex flex-col sm:flex-row sm:items-center gap-5 pb-5 border-b border-slate-100">
                  <div className="w-20 h-20 rounded-2xl border border-slate-200 bg-slate-50 flex items-center justify-center overflow-hidden shrink-0">
                    {logoPreview ? (
                      <img src={logoPreview} alt="Logo Toko" className="w-full h-full object-cover" />
                    ) : (
                      <Store className="w-8 h-8 text-slate-300" />
                    )}
                  </div>
                  <div className="space-y-1.5">
                    <h2 className="text-sm font-black text-slate-900">Logo &amp; Identitas Brand</h2>
                    <p className="text-xs text-slate-500">Logo akan tampil di Header, Faktur A4, dan halaman pendaftaran reseller.</p>
                    <label className="inline-flex items-center gap-1.5 px-3 py-1.5 bg-teal-50 hover:bg-teal-100 text-[#0F766E] border border-teal-200 rounded-xl text-xs font-bold cursor-pointer">
                      <Upload className="w-3.5 h-3.5" />
                      <span>Unggah Logo Baru</span>
                      <input
                        type="file"
                        accept="image/*"
                        className="hidden"
                        onChange={(e) => {
                          const f = e.target.files?.[0] || null;
                          setLogoFile(f);
                          if (f) setLogoPreview(URL.createObjectURL(f));
                        }}
                      />
                    </label>
                  </div>
                </div>

                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                  <div>
                    <label className="block text-xs font-bold text-slate-700 mb-1">Nama Toko *</label>
                    <input
                      type="text"
                      required
                      value={profile.name}
                      onChange={(e) => setProfile({ ...profile, name: e.target.value })}
                      className="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs font-semibold focus:ring-2 focus:ring-[#0D9488] outline-none"
                    />
                  </div>
                  <div>
                    <label className="block text-xs font-bold text-slate-700 mb-1">Slogan / Tagline Struk</label>
                    <input
                      type="text"
                      value={profile.slogan || ''}
                      onChange={(e) => setProfile({ ...profile, slogan: e.target.value })}
                      placeholder="Contoh: Belanja Hemat & Terpercaya"
                      className="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs focus:ring-2 focus:ring-[#0D9488] outline-none"
                    />
                  </div>
                  {!isSimpleMode && (
                    <>
                      <div>
                        <label className="block text-xs font-bold text-slate-700 mb-1">Nama Legal / Badan Usaha</label>
                        <input
                          type="text"
                          value={profile.legal_name || ''}
                          onChange={(e) => setProfile({ ...profile, legal_name: e.target.value })}
                          placeholder="Contoh: PT Salam Retail Nusantara"
                          className="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs focus:ring-2 focus:ring-[#0D9488] outline-none"
                        />
                      </div>
                      <div>
                        <label className="block text-xs font-bold text-slate-700 mb-1">NPWP Toko</label>
                        <input
                          type="text"
                          value={profile.tax_number || ''}
                          onChange={(e) => setProfile({ ...profile, tax_number: e.target.value })}
                          className="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs tabular-nums focus:ring-2 focus:ring-[#0D9488] outline-none"
                        />
                      </div>
                    </>
                  )}
                  <div>
                    <label className="block text-xs font-bold text-slate-700 mb-1">No. Telepon / WhatsApp Toko *</label>
                    <input
                      type="tel"
                      required
                      value={profile.phone}
                      onChange={(e) => setProfile({ ...profile, phone: e.target.value })}
                      className="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs tabular-nums focus:ring-2 focus:ring-[#0D9488] outline-none"
                    />
                  </div>
                  <div>
                    <label className="block text-xs font-bold text-slate-700 mb-1">Email Resmi Toko *</label>
                    <input
                      type="email"
                      required
                      value={profile.email}
                      onChange={(e) => setProfile({ ...profile, email: e.target.value })}
                      className="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs focus:ring-2 focus:ring-[#0D9488] outline-none"
                    />
                  </div>
                </div>

                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">Alamat Lengkap Toko Pusat</label>
                  <textarea
                    rows={2}
                    value={profile.address || ''}
                    onChange={(e) => setProfile({ ...profile, address: e.target.value })}
                    className="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs focus:ring-2 focus:ring-[#0D9488] outline-none resize-none"
                  />
                </div>

                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">Catatan Footer Struk Belanja</label>
                  <textarea
                    rows={2}
                    value={profile.receipt_footer || ''}
                    onChange={(e) => setProfile({ ...profile, receipt_footer: e.target.value })}
                    className="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs focus:ring-2 focus:ring-[#0D9488] outline-none resize-none"
                  />
                </div>

                <div className="flex justify-end gap-2 pt-2">
                  <button
                    type="button"
                    onClick={cancelEditProfile}
                    disabled={isSaving}
                    className="min-h-[48px] px-5 py-2.5 border border-slate-200 hover:bg-slate-50 text-slate-600 rounded-xl text-xs font-bold cursor-pointer disabled:opacity-60"
                  >
                    Batal
                  </button>
                  <button
                    type="submit"
                    disabled={isSaving}
                    className="min-h-[48px] px-5 py-2.5 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-extrabold cursor-pointer disabled:opacity-60"
                  >
                    {isSaving ? 'Menyimpan...' : 'Simpan Profil Toko'}
                  </button>
                </div>
              </form>
            )}

            {/* TAB 2: CABANG & OUTLET */}
            {activeTab === 'branches' && (
              <div className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-3 bg-white p-4 rounded-3xl border border-slate-200 shadow-xs">
                  <div>
                    <h2 className="text-sm font-black text-slate-900">Daftar Cabang / Outlet</h2>
                    <p className="text-xs text-slate-500">Cabang aktif akan langsung muncul pada pemilih cabang di header kasir.</p>
                  </div>
                  {!isSimpleMode && (
                    <button
                      type="button"
                      onClick={() => openBranchModal()}
                      className="min-h-[44px] px-4 py-2 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-bold flex items-center gap-1.5 cursor-pointer"
                    >
                      <Plus className="w-4 h-4" />
                      <span>Tambah Cabang</span>
                    </button>
                  )}
                </div>

                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                  {branches.map((b) => (
                    <div key={b.id} className="bg-white p-5 rounded-3xl border border-slate-200 shadow-xs space-y-2">
                      <div className="flex items-start justify-between gap-2">
                        <div>
                          <div className="flex items-center gap-2">
                            <span className="font-mono text-[10px] font-bold px-2 py-0.5 rounded bg-slate-100 text-slate-700">
                              {b.branch_code}
                            </span>
                            {b.is_main_branch && (
                              <span className="text-[10px] font-bold px-2 py-0.5 rounded-full bg-teal-50 text-[#0F766E] border border-teal-200">
                                Cabang Utama
                              </span>
                            )}
                          </div>
                          <h3 className="text-sm font-black text-slate-900 mt-1">{b.name}</h3>
                        </div>
                        <button
                          type="button"
                          onClick={() => openBranchModal(b)}
                          className="p-2 rounded-xl bg-slate-50 hover:bg-teal-50 text-slate-600 hover:text-[#0F766E] cursor-pointer"
                        >
                          <Pencil className="w-4 h-4" />
                        </button>
                      </div>
                      <p className="text-xs text-slate-600">{b.address || 'Alamat belum diisi'}</p>
                      <div className="text-[11px] text-slate-500 pt-2 border-t border-slate-100 flex flex-wrap justify-between gap-2">
                        <span>PJ: <strong className="text-slate-800">{b.manager_name || '-'}</strong></span>
                        <span className="tabular-nums">Kontak: <strong className="text-slate-800">{b.phone || '-'}</strong></span>
                      </div>
                    </div>
                  ))}
                </div>
              </div>
            )}

            {/* TAB 3: KARYAWAN & AKUN KASIR */}
            {activeTab === 'employees' && (
              <div className="space-y-4">
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white p-4 sm:p-5 rounded-3xl border border-slate-200 shadow-xs">
                  <div>
                    <h2 className="text-base font-black text-slate-900">
                      {isSimpleMode ? 'Karyawan' : 'Data Karyawan & Akun Kasir'}
                    </h2>
                    <p className="text-xs text-slate-500 mt-0.5">
                      {isSimpleMode
                        ? 'Kelola akun kasir untuk membantu mencatat transaksi penjualan.'
                        : experienceMode === 'professional'
                        ? 'Kelola akun login, peran, penugasan cabang, hak akses tingkat lanjut, dan status aktif staf.'
                        : 'Atur akun login, pembagian tugas, penempatan cabang, dan status aktif staf.'}
                    </p>
                  </div>
                  <button
                    type="button"
                    onClick={() => openEmpModal()}
                    className="min-h-[48px] px-5 py-2.5 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-2xl text-xs font-bold flex items-center justify-center gap-2 cursor-pointer shrink-0"
                  >
                    <Plus className="w-4 h-4" />
                    <span>{isSimpleMode ? 'Tambah Kasir' : 'Tambah Karyawan'}</span>
                  </button>
                </div>

                {isSimpleMode && employees.filter((e) => e.role !== 'owner').length === 0 && (
                  <div className="bg-teal-50/70 border border-teal-200 rounded-3xl p-5 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                    <div className="space-y-1">
                      <h3 className="text-sm font-black text-[#115E59]">Belum Ada Kasir Tambahan</h3>
                      <p className="text-xs text-slate-600">
                        Anda dapat menambahkan akun kasir agar staf bisa membantu transaksi harian tanpa mengubah pengaturan toko.
                      </p>
                    </div>
                    <button
                      type="button"
                      onClick={() => openEmpModal()}
                      className="min-h-[48px] px-4 py-2 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-2xl text-xs font-bold flex items-center gap-1.5 cursor-pointer shrink-0"
                    >
                      <Plus className="w-4 h-4" />
                      <span>Tambah Kasir</span>
                    </button>
                  </div>
                )}

                {isSimpleMode ? (
                  <>
                    {/* Mobile Card List (Simple Mode) */}
                    <div className="md:hidden space-y-3">
                      {employees.map((emp) => {
                        const br = branches.find((b) => b.id === emp.branch_id);
                        const isOwnerAccount = emp.role === 'owner';
                        return (
                          <div key={emp.id} className="bg-white rounded-3xl border border-slate-200 p-4 shadow-xs space-y-3">
                            <div className="flex items-start justify-between gap-2">
                              <div className="min-w-0">
                                <div className="font-bold text-sm text-slate-900 truncate">{emp.name}</div>
                                <div className="text-xs text-slate-500 truncate">{emp.email}</div>
                              </div>
                              <span
                                className={`px-2.5 py-1 rounded-full text-[11px] font-bold shrink-0 ${
                                  emp.status === 'active'
                                    ? 'bg-emerald-50 text-emerald-800'
                                    : 'bg-slate-100 text-slate-500'
                                }`}
                              >
                                {emp.status === 'active' ? 'Aktif' : 'Nonaktif'}
                              </span>
                            </div>

                            <div className="grid grid-cols-2 gap-2 text-xs text-slate-600 pt-2 border-t border-slate-100">
                              <div>
                                <span className="block text-[10px] text-slate-400 font-semibold">Peran</span>
                                <span className="inline-block mt-0.5 px-2 py-0.5 rounded-md bg-teal-50 text-[#0F766E] font-bold text-[11px]">
                                  {formatEmployeeRoleLabel(emp.role)}
                                </span>
                              </div>
                              <div>
                                <span className="block text-[10px] text-slate-400 font-semibold">No. HP</span>
                                <span className="tabular-nums font-medium">{emp.phone || '-'}</span>
                              </div>
                              <div>
                                <span className="block text-[10px] text-slate-400 font-semibold">Bergabung</span>
                                <span className="tabular-nums font-medium">{formatJoinedDate(emp.joined_at)}</span>
                              </div>
                              {branches.length > 1 && (
                                <div>
                                  <span className="block text-[10px] text-slate-400 font-semibold">Cabang</span>
                                  <span className="font-medium">{br?.name || 'Semua Cabang'}</span>
                                </div>
                              )}
                            </div>

                            <div className="flex items-center gap-2 pt-2 border-t border-slate-100">
                              <button
                                type="button"
                                onClick={() => openEmpModal(emp)}
                                className="flex-1 min-h-[44px] inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl bg-slate-100 hover:bg-teal-50 text-slate-700 hover:text-[#0F766E] font-bold text-xs cursor-pointer"
                              >
                                <Pencil className="w-3.5 h-3.5" />
                                <span>Edit</span>
                              </button>
                              {!isOwnerAccount && (
                                <button
                                  type="button"
                                  disabled={isSaving}
                                  onClick={() => handleToggleEmployeeStatus(emp)}
                                  className={`flex-1 min-h-[44px] inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl font-bold text-xs cursor-pointer ${
                                    emp.status === 'active'
                                      ? 'bg-rose-50 hover:bg-rose-100 text-rose-700'
                                      : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-700'
                                  }`}
                                >
                                  {emp.status === 'active' ? (
                                    <>
                                      <Ban className="w-3.5 h-3.5" />
                                      <span>Nonaktifkan</span>
                                    </>
                                  ) : (
                                    <>
                                      <UserCheck className="w-3.5 h-3.5" />
                                      <span>Aktifkan</span>
                                    </>
                                  )}
                                </button>
                              )}
                            </div>
                          </div>
                        );
                      })}
                    </div>

                    {/* Desktop Table (Simple Mode) */}
                    <div className="hidden md:block bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
                      <div className="overflow-x-auto">
                        <table className="w-full text-left text-xs">
                          <thead className="bg-slate-50 border-b border-slate-200 text-slate-600 font-extrabold uppercase">
                            <tr>
                              <th className="py-3 px-4">Nama &amp; Email</th>
                              <th className="py-3 px-4">No. HP</th>
                              <th className="py-3 px-4">Peran</th>
                              <th className="py-3 px-4">Bergabung</th>
                              {branches.length > 1 && <th className="py-3 px-4">Cabang</th>}
                              <th className="py-3 px-4 text-center">Status</th>
                              <th className="py-3 px-4 text-center">Aksi</th>
                            </tr>
                          </thead>
                          <tbody className="divide-y divide-slate-100">
                            {employees.map((emp) => {
                              const br = branches.find((b) => b.id === emp.branch_id);
                              const isOwnerAccount = emp.role === 'owner';
                              return (
                                <tr key={emp.id} className="hover:bg-slate-50/60">
                                  <td className="py-3 px-4">
                                    <div className="font-bold text-slate-900">{emp.name}</div>
                                    <div className="text-[11px] text-slate-500">{emp.email}</div>
                                  </td>
                                  <td className="py-3 px-4 tabular-nums text-slate-600">{emp.phone || '-'}</td>
                                  <td className="py-3 px-4">
                                    <span className="px-2 py-0.5 rounded-md bg-teal-50 text-[#0F766E] font-bold text-[11px]">
                                      {formatEmployeeRoleLabel(emp.role)}
                                    </span>
                                  </td>
                                  <td className="py-3 px-4 tabular-nums text-slate-500">{formatJoinedDate(emp.joined_at)}</td>
                                  {branches.length > 1 && (
                                    <td className="py-3 px-4 text-slate-600">{br?.name || 'Semua Cabang'}</td>
                                  )}
                                  <td className="py-3 px-4 text-center">
                                    <span
                                      className={`px-2 py-0.5 rounded-full text-[10px] font-bold ${
                                        emp.status === 'active'
                                          ? 'bg-emerald-50 text-emerald-800'
                                          : 'bg-slate-100 text-slate-500'
                                      }`}
                                    >
                                      {emp.status === 'active' ? 'Aktif' : 'Nonaktif'}
                                    </span>
                                  </td>
                                  <td className="py-3 px-4 text-center">
                                    <div className="inline-flex items-center gap-1.5">
                                      <button
                                        type="button"
                                        onClick={() => openEmpModal(emp)}
                                        className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-teal-50 text-slate-700 hover:text-[#0F766E] font-bold text-[11px] cursor-pointer"
                                      >
                                        <Pencil className="w-3 h-3" />
                                        <span>Edit</span>
                                      </button>
                                      {!isOwnerAccount && (
                                        <button
                                          type="button"
                                          disabled={isSaving}
                                          onClick={() => handleToggleEmployeeStatus(emp)}
                                          className={`inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg font-bold text-[11px] cursor-pointer ${
                                            emp.status === 'active'
                                              ? 'bg-rose-50 hover:bg-rose-100 text-rose-700'
                                              : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-700'
                                          }`}
                                        >
                                          {emp.status === 'active' ? 'Nonaktifkan' : 'Aktifkan'}
                                        </button>
                                      )}
                                    </div>
                                  </td>
                                </tr>
                              );
                            })}
                          </tbody>
                        </table>
                      </div>
                    </div>
                  </>
                ) : (
                  <div className="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
                    <div className="overflow-x-auto">
                      <table className="w-full text-left text-xs">
                        <thead className="bg-slate-50 border-b border-slate-200 text-slate-600 font-extrabold uppercase">
                          <tr>
                            <th className="py-3 px-4">Nama &amp; Email</th>
                            <th className="py-3 px-4">No. HP</th>
                            <th className="py-3 px-4">Role</th>
                            <th className="py-3 px-4">Cabang</th>
                            <th className="py-3 px-4 text-center">Status</th>
                            <th className="py-3 px-4 text-center">Aksi</th>
                          </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                          {employees.map((emp) => {
                            const br = branches.find((b) => b.id === emp.branch_id);
                            return (
                              <tr key={emp.id} className="hover:bg-slate-50/60">
                                <td className="py-3 px-4">
                                  <div className="font-bold text-slate-900">{emp.name}</div>
                                  <div className="text-[11px] text-slate-500">{emp.email}</div>
                                </td>
                                <td className="py-3 px-4 tabular-nums text-slate-600">{emp.phone || '-'}</td>
                                <td className="py-3 px-4">
                                  <span className="px-2 py-0.5 rounded-md bg-teal-50 text-[#0F766E] font-bold uppercase text-[10px]">
                                    {formatEmployeeRoleLabel(emp.role)}
                                  </span>
                                </td>
                                <td className="py-3 px-4 text-slate-600">{br?.name || 'Semua Cabang'}</td>
                                <td className="py-3 px-4 text-center">
                                  <span
                                    className={`px-2 py-0.5 rounded-full text-[10px] font-bold ${
                                      emp.status === 'active'
                                        ? 'bg-emerald-50 text-emerald-800'
                                        : 'bg-slate-100 text-slate-500'
                                    }`}
                                  >
                                    {emp.status === 'active' ? 'Aktif' : 'Nonaktif'}
                                  </span>
                                </td>
                                <td className="py-3 px-4 text-center">
                                  <button
                                    type="button"
                                    onClick={() => openEmpModal(emp)}
                                    className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-teal-50 text-slate-700 hover:text-[#0F766E] font-bold text-[11px] cursor-pointer"
                                  >
                                    <Pencil className="w-3 h-3" />
                                    <span>Edit</span>
                                  </button>
                                </td>
                              </tr>
                            );
                          })}
                        </tbody>
                      </table>
                    </div>
                  </div>
                )}
              </div>
            )}

            {/* TAB: METODE PEMBAYARAN */}
            {activeTab === 'payments' && (
              <div className="bg-white p-6 rounded-3xl border border-slate-200 shadow-xs space-y-5">
                <div className="pb-3 border-b border-slate-100">
                  <h2 className="text-sm font-black text-slate-900 flex items-center gap-2">
                    <Wallet className="w-4 h-4 text-[#0D9488]" />
                    <span>Metode Pembayaran Kasir</span>
                  </h2>
                  <p className="text-xs text-slate-500 mt-1">
                    Aktifkan atau nonaktifkan cara bayar yang muncul di layar pembayaran kasir. Minimal satu metode harus tetap aktif.
                  </p>
                </div>

                {paymentMethods.length === 0 ? (
                  <p className="text-xs text-slate-400 text-center py-8">
                    Belum ada metode pembayaran terdaftar untuk toko ini.
                  </p>
                ) : (
                  <div className="divide-y divide-slate-100">
                    {paymentMethods.map((pm) => {
                      const isBusy = togglingPaymentId === pm.id;
                      return (
                        <div
                          key={pm.id}
                          className="py-3.5 flex flex-wrap items-center justify-between gap-3"
                        >
                          <div className="min-w-0">
                            <div className="flex items-center gap-2">
                              <span className="text-xs font-extrabold text-slate-900">{pm.name}</span>
                              <span className="px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 text-[10px] font-bold uppercase">
                                {pm.code}
                              </span>
                            </div>
                            <p className="text-[11px] text-slate-500 mt-0.5">
                              {pm.is_cash ? 'Pembayaran tunai langsung di laci kasir' : `Pembayaran non-tunai (${pm.type})`}
                            </p>
                          </div>

                          <button
                            type="button"
                            disabled={isBusy}
                            onClick={() => handleTogglePaymentMethod(pm)}
                            className={`min-h-[44px] px-4 py-2 rounded-xl text-xs font-extrabold border transition-all cursor-pointer disabled:opacity-60 ${
                              pm.is_active
                                ? 'bg-teal-50 border-[#0D9488] text-[#0F766E] hover:bg-teal-100'
                                : 'bg-slate-50 border-slate-200 text-slate-500 hover:bg-slate-100'
                            }`}
                          >
                            {isBusy ? 'Menyimpan...' : pm.is_active ? 'Aktif' : 'Nonaktif'}
                          </button>
                        </div>
                      );
                    })}
                  </div>
                )}
              </div>
            )}

            {/* TAB 4: PENGATURAN SHIFT */}
            {activeTab === 'shift' && (
              <form onSubmit={handleSaveShift} className="bg-white p-6 rounded-3xl border border-slate-200 shadow-xs space-y-5">
                <div>
                  <h2 className="text-sm font-black text-slate-900 flex items-center gap-2">
                    <ShieldCheck className="w-4 h-4 text-[#0D9488]" />
                    <span>Aturan Kontrol Shift Kasir</span>
                  </h2>
                  <p className="text-xs text-slate-500 mt-1">
                    Mengatur kewajiban buka shift, modal kas awal, toleransi selisih kas, dan jadwal shift toko.
                  </p>
                </div>

                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                  <div className="p-3 bg-slate-50 rounded-2xl border border-slate-200/80">
                    <label className="block text-xs font-bold text-slate-800 mb-1">
                      Modal Kas Awal Default (Rp)
                    </label>
                    <FormattedNumberInput
                      min={0}
                      value={shiftSettings.default_opening_cash}
                      onChange={(val) =>
                        setShiftSettings({ ...shiftSettings, default_opening_cash: val })
                      }
                      className="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl text-xs font-black outline-none focus:ring-2 focus:ring-[#0D9488]"
                    />
                  </div>
                  <div className="p-3 bg-slate-50 rounded-2xl border border-slate-200/80">
                    <label className="block text-xs font-bold text-slate-800 mb-1">
                      Toleransi Selisih Kas Tutup Shift (Rp)
                    </label>
                    <FormattedNumberInput
                      min={0}
                      value={shiftSettings.variance_tolerance}
                      onChange={(val) =>
                        setShiftSettings({ ...shiftSettings, variance_tolerance: val })
                      }
                      className="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl text-xs font-black outline-none focus:ring-2 focus:ring-[#0D9488]"
                    />
                  </div>
                </div>

                <div className="space-y-2.5">
                  <label className="flex items-center justify-between p-3 bg-slate-50 rounded-2xl border border-slate-200/80 cursor-pointer">
                    <div>
                      <span className="text-xs font-bold text-slate-800 block">Wajib Buka Shift sebelum transaksi kasir</span>
                      <span className="text-[11px] text-slate-500">Kasir tidak dapat memproses pembayaran bila shift belum dibuka.</span>
                    </div>
                    <input
                      type="checkbox"
                      checked={shiftSettings.require_open_shift}
                      onChange={(e) => setShiftSettings({ ...shiftSettings, require_open_shift: e.target.checked })}
                      className="w-4 h-4 rounded text-[#0D9488]"
                    />
                  </label>
                  <label className="flex items-center justify-between p-3 bg-slate-50 rounded-2xl border border-slate-200/80 cursor-pointer">
                    <div>
                      <span className="text-xs font-bold text-slate-800 block">Mode Blind Close (Sembunyikan Ekspektasi Kas Sistem)</span>
                      <span className="text-[11px] text-slate-500">Kasir menghitung uang fisik terlebih dahulu tanpa melihat target kas sistem.</span>
                    </div>
                    <input
                      type="checkbox"
                      checked={shiftSettings.blind_close}
                      onChange={(e) => setShiftSettings({ ...shiftSettings, blind_close: e.target.checked })}
                      className="w-4 h-4 rounded text-[#0D9488]"
                    />
                  </label>
                  <label className="flex items-center justify-between p-3 bg-slate-50 rounded-2xl border border-slate-200/80 cursor-pointer">
                    <div>
                      <span className="text-xs font-bold text-slate-800 block">Wajib isi catatan alasan jika ada selisih kas</span>
                      <span className="text-[11px] text-slate-500">Memudahkan audit pemilik toko saat rekonsiliasi tutup kasir.</span>
                    </div>
                    <input
                      type="checkbox"
                      checked={shiftSettings.require_variance_note}
                      onChange={(e) => setShiftSettings({ ...shiftSettings, require_variance_note: e.target.checked })}
                      className="w-4 h-4 rounded text-[#0D9488]"
                    />
                  </label>
                </div>

                {/* Jadwal Shift */}
                <div className="space-y-2">
                  <div className="flex items-center justify-between">
                    <span className="text-xs font-black text-slate-800">Jadwal / Nama Sesi Shift</span>
                    <button
                      type="button"
                      onClick={() =>
                        setShiftSettings({
                          ...shiftSettings,
                          shifts: [...shiftSettings.shifts, { name: 'Shift Baru', start_time: '08:00', end_time: '16:00' }],
                        })
                      }
                      className="text-xs font-bold text-[#0D9488] hover:underline flex items-center gap-1 cursor-pointer"
                    >
                      <Plus className="w-3.5 h-3.5" />
                      <span>Tambah Sesi</span>
                    </button>
                  </div>
                  {shiftSettings.shifts.map((s, idx) => (
                    <div key={idx} className="grid grid-cols-12 gap-2 items-center bg-slate-50 p-2.5 rounded-xl border border-slate-200">
                      <input
                        type="text"
                        value={s.name}
                        onChange={(e) => {
                          const next = [...shiftSettings.shifts];
                          next[idx] = { ...s, name: e.target.value };
                          setShiftSettings({ ...shiftSettings, shifts: next });
                        }}
                        className="col-span-5 px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs font-bold"
                      />
                      <input
                        type="time"
                        value={s.start_time}
                        onChange={(e) => {
                          const next = [...shiftSettings.shifts];
                          next[idx] = { ...s, start_time: e.target.value };
                          setShiftSettings({ ...shiftSettings, shifts: next });
                        }}
                        className="col-span-3 px-2 py-1.5 bg-white border border-slate-300 rounded-lg text-xs tabular-nums"
                      />
                      <input
                        type="time"
                        value={s.end_time}
                        onChange={(e) => {
                          const next = [...shiftSettings.shifts];
                          next[idx] = { ...s, end_time: e.target.value };
                          setShiftSettings({ ...shiftSettings, shifts: next });
                        }}
                        className="col-span-3 px-2 py-1.5 bg-white border border-slate-300 rounded-lg text-xs tabular-nums"
                      />
                      <button
                        type="button"
                        disabled={shiftSettings.shifts.length <= 1}
                        onClick={() => {
                          const next = shiftSettings.shifts.filter((_, i) => i !== idx);
                          setShiftSettings({ ...shiftSettings, shifts: next });
                        }}
                        className="col-span-1 p-1.5 text-rose-500 hover:bg-rose-50 rounded-lg disabled:opacity-30 cursor-pointer"
                      >
                        <Trash2 className="w-4 h-4" />
                      </button>
                    </div>
                  ))}
                </div>

                <div className="flex justify-end">
                  <button
                    type="submit"
                    disabled={isSaving}
                    className="px-5 py-2.5 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-extrabold cursor-pointer disabled:opacity-60"
                  >
                    {isSaving ? 'Menyimpan...' : 'Simpan Pengaturan Shift'}
                  </button>
                </div>
              </form>
            )}

            {/* TAB 4: OPERASIONAL KASIR (POS) & STOK DASAR */}
            {activeTab === 'pos' && (
              <form onSubmit={handleSavePosSettings} className="bg-white p-6 rounded-3xl border border-slate-200 shadow-xs space-y-6">
                <div className="pb-3 border-b border-slate-100">
                  <h2 className="text-sm font-black text-slate-900 flex items-center gap-2">
                    <ShoppingBag className="w-4 h-4 text-[#0D9488]" />
                    <span>
                      {isSimpleMode
                        ? 'Pengaturan Stok Dasar & Kasir'
                        : 'Aturan Operasional Layar Kasir (Berlaku Seluruh Outlet)'}
                    </span>
                  </h2>
                  <p className="text-xs text-slate-500 mt-1">
                    {isSimpleMode
                      ? 'Atur tampilan meja untuk usaha makan/minum, multi-satuan, serta kebijakan penerima barang.'
                      : 'Kebijakan transaksi resmi toko yang otomatis diterapkan ke semua kasir dan perangkat.'}
                  </p>
                </div>

                {/* Pengaturan Operasional Mandiri (Meja, Dine-In/Takeaway, Dapur) */}
                {canFnbTables && (
                <div className="pt-2 border-t border-slate-100 space-y-3">
                  <div>
                    <label className="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                      <UtensilsCrossed className="w-4 h-4 text-[#0D9488]" />
                      <span>Fitur Operasional Layanan &amp; Meja di Kasir</span>
                    </label>
                    <p className="text-[11px] text-slate-500 mt-0.5">
                      Aktifkan setiap fitur sesuai kebutuhan operasional toko Anda, terlepas dari kategori usaha yang dipilih.
                    </p>
                  </div>

                  <div className="grid grid-cols-1 gap-2.5">
                    <label className="flex items-center justify-between gap-3 p-3.5 rounded-xl border border-slate-200 hover:border-teal-300 bg-slate-50/50 cursor-pointer">
                      <div>
                        <div className="text-xs font-bold text-slate-900">Aktifkan Manajemen Meja</div>
                        <div className="text-[11px] text-slate-500">
                          Menampilkan pemilih meja di kasir serta pengelolaan daftar meja per cabang.
                        </div>
                      </div>
                      <input
                        type="checkbox"
                        checked={Boolean(posSettings.enable_table_management)}
                        onChange={(e) =>
                          setPosSettings({
                            ...posSettings,
                            enable_table_management: e.target.checked,
                            enable_fnb_mode: e.target.checked || Boolean(posSettings.enable_dine_in_takeaway),
                          })
                        }
                        className="w-5 h-5 accent-[#0D9488] rounded cursor-pointer shrink-0"
                      />
                    </label>

                    <label className="flex items-center justify-between gap-3 p-3.5 rounded-xl border border-slate-200 hover:border-teal-300 bg-slate-50/50 cursor-pointer">
                      <div>
                        <div className="text-xs font-bold text-slate-900">Aktifkan Pilihan Dine-In &amp; Takeaway</div>
                        <div className="text-[11px] text-slate-500">
                          Menampilkan pilihan jenis pesanan Dine-In atau Takeaway di keranjang kasir (dapat digunakan dengan atau tanpa meja).
                        </div>
                      </div>
                      <input
                        type="checkbox"
                        checked={Boolean(posSettings.enable_dine_in_takeaway)}
                        onChange={(e) =>
                          setPosSettings({
                            ...posSettings,
                            enable_dine_in_takeaway: e.target.checked,
                            enable_fnb_mode: Boolean(posSettings.enable_table_management) || e.target.checked,
                          })
                        }
                        className="w-5 h-5 accent-[#0D9488] rounded cursor-pointer shrink-0"
                      />
                    </label>

                    <label className="flex items-center justify-between gap-3 p-3.5 rounded-xl border border-slate-200 hover:border-teal-300 bg-slate-50/50 cursor-pointer">
                      <div>
                        <div className="flex items-center gap-2">
                          <span className="text-xs font-bold text-slate-900">Preferensi Pengelolaan Pesanan Dapur</span>
                          <span className="px-1.5 py-0.5 rounded bg-slate-200 text-slate-700 text-[10px] font-bold">
                            Segera Hadir
                          </span>
                        </div>
                        <div className="text-[11px] text-slate-500">
                          Menyimpan preferensi kesiapan alur dapur untuk fase berikutnya. Modul antrian &amp; layar dapur belum tersedia pada versi ini.
                        </div>
                      </div>
                      <input
                        type="checkbox"
                        checked={Boolean(posSettings.enable_kitchen_orders)}
                        onChange={(e) =>
                          setPosSettings({
                            ...posSettings,
                            enable_kitchen_orders: e.target.checked,
                          })
                        }
                        className="w-5 h-5 accent-[#0D9488] rounded cursor-pointer shrink-0"
                      />
                    </label>
                  </div>
                </div>
                )}

                {!isSimpleMode && (
                  <>
                    {/* Fitur Multi-Satuan */}
                    {canMultiUnit && (
                    <div className="pt-4 border-t border-slate-100 space-y-2.5">
                      <label className="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                        <Layers className="w-4 h-4 text-[#0D9488]" />
                        <span>Fitur Multi-Satuan di Keranjang</span>
                      </label>
                      <p className="text-[11px] text-slate-500">
                        Aktifkan pilihan satuan bertingkat (Pcs, Dus, Karton) pada keranjang untuk toko grosir/semi-grosir.
                      </p>
                      <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <button
                          type="button"
                          onClick={() => setPosSettings({ ...posSettings, enable_multi_unit: false })}
                          className={`min-h-[48px] py-2.5 px-4 text-xs font-bold rounded-xl border flex items-center justify-center gap-2 transition-all cursor-pointer ${
                            !posSettings.enable_multi_unit
                              ? 'bg-teal-50 border-[#0D9488] text-teal-900 shadow-xs'
                              : 'border-slate-200 hover:bg-slate-50 text-slate-700'
                          }`}
                        >
                          <Package className="w-4 h-4 text-slate-500 shrink-0" />
                          <span>Satuan Tunggal (Default)</span>
                        </button>
                        <button
                          type="button"
                          onClick={() => setPosSettings({ ...posSettings, enable_multi_unit: true })}
                          className={`min-h-[48px] py-2.5 px-4 text-xs font-bold rounded-xl border flex items-center justify-center gap-2 transition-all cursor-pointer ${
                            posSettings.enable_multi_unit
                              ? 'bg-teal-50 border-[#0D9488] text-teal-900 shadow-xs'
                              : 'border-slate-200 hover:bg-slate-50 text-slate-700'
                          }`}
                        >
                          <Layers className="w-4 h-4 text-[#0D9488] shrink-0" />
                          <span>Aktifkan Multi-Satuan</span>
                        </button>
                      </div>
                    </div>
                    )}

                    {/* Fitur Penerima Barang */}
                    <div className="pt-4 border-t border-slate-100 space-y-2.5">
                      <label className="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                        <UserCheck className="w-4 h-4 text-[#0D9488]" />
                        <span>Fitur Penerima Barang (Jastip / Reseller / Ekspedisi)</span>
                      </label>
                      <p className="text-[11px] text-slate-500">
                        Atur apakah kolom Penerima Barang di layar kasir disembunyikan, opsional, atau wajib diisi sebelum bayar.
                      </p>
                      <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <button
                          type="button"
                          onClick={() => setPosSettings({ ...posSettings, recipient_mode: 'off' })}
                          className={`min-h-[48px] py-2.5 px-4 text-xs font-bold rounded-xl border flex items-center justify-center gap-1.5 transition-all cursor-pointer ${
                            posSettings.recipient_mode === 'off'
                              ? 'bg-teal-50 border-[#0D9488] text-teal-900 shadow-xs'
                              : 'border-slate-200 hover:bg-slate-50 text-slate-700'
                          }`}
                        >
                          <Ban className="w-3.5 h-3.5 text-slate-500 shrink-0" />
                          <span>Nonaktif (OFF)</span>
                        </button>
                        <button
                          type="button"
                          onClick={() => setPosSettings({ ...posSettings, recipient_mode: 'optional' })}
                          className={`min-h-[48px] py-2.5 px-4 text-xs font-bold rounded-xl border flex items-center justify-center gap-1.5 transition-all cursor-pointer ${
                            posSettings.recipient_mode === 'optional'
                              ? 'bg-teal-50 border-[#0D9488] text-teal-900 shadow-xs'
                              : 'border-slate-200 hover:bg-slate-50 text-slate-700'
                          }`}
                        >
                          <UserCheck className="w-3.5 h-3.5 text-[#0D9488] shrink-0" />
                          <span>ON — Opsional</span>
                        </button>
                        <button
                          type="button"
                          onClick={() => setPosSettings({ ...posSettings, recipient_mode: 'required' })}
                          className={`min-h-[48px] py-2.5 px-4 text-xs font-bold rounded-xl border flex items-center justify-center gap-1.5 transition-all cursor-pointer ${
                            posSettings.recipient_mode === 'required'
                              ? 'bg-teal-50 border-[#0D9488] text-teal-900 shadow-xs'
                              : 'border-slate-200 hover:bg-slate-50 text-slate-700'
                          }`}
                        >
                          <UserCheck className="w-3.5 h-3.5 text-[#0D9488] shrink-0" />
                          <span>ON — Wajib</span>
                        </button>
                      </div>
                    </div>
                  </>
                )}

                <div className="pt-4 border-t border-slate-100 flex justify-end">
                  <button
                    type="submit"
                    disabled={isSaving}
                    className="min-h-[48px] px-5 py-2.5 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-extrabold cursor-pointer disabled:opacity-60"
                  >
                    {isSaving ? 'Menyimpan...' : isSimpleMode ? 'Simpan Pengaturan' : 'Simpan Operasional Kasir'}
                  </button>
                </div>
              </form>
            )}

            {/* TAB 5: PAJAK & PEMBULATAN */}
            {activeTab === 'tax' && (
              <form onSubmit={handleSaveTax} className="bg-white p-6 rounded-3xl border border-slate-200 shadow-xs space-y-5">
                <div>
                  <h2 className="text-sm font-black text-slate-900">
                    {isSimpleMode ? 'Pajak Penjualan Sederhana' : 'Pengaturan Pajak (PPN) & Pembulatan Kasir'}
                  </h2>
                  {isSimpleMode && (
                    <p className="text-xs text-slate-500 mt-1">
                      Aktifkan jika toko Anda memungut pajak (seperti PPN atau pajak restoran) pada setiap struk penjualan.
                    </p>
                  )}
                </div>

                <label className="flex items-center justify-between p-3 bg-slate-50 rounded-2xl border border-slate-200/80 cursor-pointer">
                  <div>
                    <span className="text-xs font-bold text-slate-800 block">Aktifkan Pemungutan Pajak Penjualan</span>
                    <span className="text-[11px] text-slate-500">Jika nonaktif, seluruh transaksi kasir dihitung bebas pajak (0%).</span>
                  </div>
                  <input
                    type="checkbox"
                    checked={taxSettings.tax_enabled}
                    onChange={(e) => setTaxSettings({ ...taxSettings, tax_enabled: e.target.checked })}
                    className="w-4 h-4 rounded text-[#0D9488]"
                  />
                </label>

                <div className={`grid grid-cols-1 ${isSimpleMode ? 'sm:grid-cols-2' : 'sm:grid-cols-3'} gap-4`}>
                  <div>
                    <label className="block text-xs font-bold text-slate-700 mb-1">Nama Pajak</label>
                    <input
                      type="text"
                      value={taxSettings.tax_name}
                      onChange={(e) => setTaxSettings({ ...taxSettings, tax_name: e.target.value })}
                      className="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs font-bold"
                    />
                  </div>
                  <div>
                    <label className="block text-xs font-bold text-slate-700 mb-1">Tarif Pajak (%)</label>
                    <input
                      type="number"
                      min={0}
                      max={100}
                      step={0.5}
                      value={taxSettings.tax_rate}
                      onChange={(e) => setTaxSettings({ ...taxSettings, tax_rate: Number(e.target.value) || 0 })}
                      className="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs font-black tabular-nums"
                    />
                  </div>
                  {!isSimpleMode && canCashRounding && (
                    <div>
                      <label className="block text-xs font-bold text-slate-700 mb-1">Pembulatan Total Nota</label>
                      <select
                        value={taxSettings.rounding_mode}
                        onChange={(e) => setTaxSettings({ ...taxSettings, rounding_mode: Number(e.target.value) as any })}
                        className="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs font-bold bg-white"
                      >
                        <option value={0}>Tanpa Pembulatan</option>
                        <option value={100}>Kelipatan Rp 100</option>
                        <option value={500}>Kelipatan Rp 500</option>
                        <option value={1000}>Kelipatan Rp 1.000</option>
                      </select>
                    </div>
                  )}
                </div>

                {!isSimpleMode && (
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div className="p-3 bg-slate-50 rounded-2xl border border-slate-200/80 space-y-2">
                      <label className="block text-xs font-bold text-slate-800">
                        Istilah / Label Pembulatan di Nota &amp; Laporan
                      </label>
                      <input
                        type="text"
                        value={taxSettings.rounding_label || 'Pembulatan Kasir'}
                        onChange={(e) => setTaxSettings({ ...taxSettings, rounding_label: e.target.value })}
                        placeholder="Contoh: Infaq / Donasi Pelanggan"
                        className="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl text-xs font-bold focus:ring-2 focus:ring-[#0D9488] outline-none"
                      />
                      <div className="flex flex-wrap gap-1.5">
                        {['Pembulatan Kasir', 'Infaq / Donasi', 'Sedekah'].map((preset) => (
                          <button
                            key={preset}
                            type="button"
                            onClick={() => setTaxSettings({ ...taxSettings, rounding_label: preset })}
                            className="px-2 py-0.5 rounded-lg bg-white border border-slate-200 hover:border-[#0D9488] text-[10px] font-bold text-slate-600 hover:text-[#0F766E] cursor-pointer"
                          >
                            {preset}
                          </button>
                        ))}
                      </div>
                    </div>

                    <div className="p-3 bg-slate-50 rounded-2xl border border-slate-200/80 space-y-2">
                      <label className="block text-xs font-bold text-slate-800">
                        Arah Pembulatan
                      </label>
                      <select
                        value={taxSettings.rounding_direction || 'nearest'}
                        onChange={(e) =>
                          setTaxSettings({ ...taxSettings, rounding_direction: e.target.value as 'nearest' | 'ceil' })
                        }
                        className="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl text-xs font-bold outline-none"
                      >
                        <option value="nearest">Terdekat (Bisa + atau -)</option>
                        <option value="ceil">Selalu Bulat Ke Atas (Cocok untuk Donasi / Infaq)</option>
                      </select>
                      <p className="text-[10px] text-slate-500 leading-snug">
                        Nilai pembulatan tercatat di tiap nota dan direkap di Keuangan SAK EMKM.
                      </p>
                    </div>
                  </div>
                )}

                <label className="flex items-center justify-between p-3 bg-slate-50 rounded-2xl border border-slate-200/80 cursor-pointer">
                  <div>
                    <span className="text-xs font-bold text-slate-800 block">Harga Jual Produk Sudah Termasuk Pajak (Tax-Inclusive)</span>
                    <span className="text-[11px] text-slate-500">Jika dicentang, PPN dipisahkan dari harga produk tanpa menambah tagihan pembeli.</span>
                  </div>
                  <input
                    type="checkbox"
                    checked={taxSettings.tax_inclusive}
                    onChange={(e) => setTaxSettings({ ...taxSettings, tax_inclusive: e.target.checked })}
                    className="w-4 h-4 rounded text-[#0D9488]"
                  />
                </label>

                <div className="flex justify-end">
                  <button
                    type="submit"
                    disabled={isSaving}
                    className="min-h-[48px] px-5 py-2.5 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl text-xs font-extrabold cursor-pointer disabled:opacity-60"
                  >
                    {isSaving ? 'Menyimpan...' : 'Simpan Pengaturan Pajak'}
                  </button>
                </div>
              </form>
            )}

            {/* TAB 6: TAMPILAN APLIKASI (EXPERIENCE MODE) */}
            {activeTab === 'experience' && (
              <ExperienceSettingsTab onSuccess={(msg) => showToast(msg)} />
            )}

            {/* TAB 7: LANGGANAN & KUOTA */}
            {activeTab === 'subscription' && <TenantSubscriptionTab />}
          </>
        )}
      </div>

      {/* Modal Tambah/Edit Cabang */}
      {branchModalOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
          <div className="bg-white rounded-3xl shadow-2xl w-full max-w-md p-6 border border-slate-100">
            <div className="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
              <h3 className="text-base font-black text-slate-900">
                {editingBranch ? 'Edit Data Cabang' : 'Tambah Cabang Baru'}
              </h3>
              <button type="button" onClick={() => setBranchModalOpen(false)} className="text-slate-400 hover:text-slate-600 cursor-pointer">
                <X className="w-5 h-5" />
              </button>
            </div>
            <form onSubmit={handleSaveBranch} className="space-y-3 text-xs">
              <input
                type="text"
                required
                value={branchForm.name}
                onChange={(e) => setBranchForm({ ...branchForm, name: e.target.value })}
                placeholder="Nama Cabang (mis: Cabang Bandung Timur)"
                className="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-[#0D9488]"
              />
              <div className="grid grid-cols-2 gap-2">
                <input
                  type="text"
                  value={branchForm.manager_name}
                  onChange={(e) => setBranchForm({ ...branchForm, manager_name: e.target.value })}
                  placeholder="Penanggung Jawab Cabang"
                  className="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none"
                />
                <input
                  type="tel"
                  value={branchForm.phone}
                  onChange={(e) => setBranchForm({ ...branchForm, phone: e.target.value })}
                  placeholder="No. Kontak Cabang"
                  className="w-full px-3 py-2 border border-slate-300 rounded-xl tabular-nums outline-none"
                />
              </div>
              <textarea
                rows={2}
                value={branchForm.address}
                onChange={(e) => setBranchForm({ ...branchForm, address: e.target.value })}
                placeholder="Alamat Lengkap Cabang..."
                className="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none resize-none"
              />
              <label className="flex items-center gap-2 cursor-pointer">
                <input
                  type="checkbox"
                  checked={branchForm.is_main_branch}
                  onChange={(e) => setBranchForm({ ...branchForm, is_main_branch: e.target.checked })}
                  className="w-4 h-4 rounded text-[#0D9488]"
                />
                <span className="font-semibold text-slate-700">Jadikan sebagai Cabang Utama</span>
              </label>
              <div className="flex justify-end gap-2 pt-3 border-t border-slate-100">
                <button type="button" onClick={() => setBranchModalOpen(false)} className="px-4 py-2 border border-slate-200 rounded-xl font-bold text-slate-600 cursor-pointer">
                  Batal
                </button>
                <button type="submit" disabled={isSaving} className="px-4 py-2 bg-[#0D9488] text-white rounded-xl font-bold cursor-pointer">
                  {isSaving ? 'Menyimpan...' : 'Simpan Cabang'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Modal Tambah/Edit Karyawan */}
      {empModalOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
          <div className="bg-white rounded-3xl shadow-2xl w-full max-w-lg p-6 border border-slate-100">
            <div className="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
              <h3 className="text-base font-black text-slate-900">
                {isSimpleMode
                  ? editingEmp
                    ? editingEmp.role === 'owner'
                      ? 'Edit Data Pemilik'
                      : 'Edit Data Kasir'
                    : 'Tambah Kasir'
                  : editingEmp
                  ? 'Edit Akun Karyawan'
                  : 'Tambah Akun Karyawan'}
              </h3>
              <button type="button" onClick={() => setEmpModalOpen(false)} className="text-slate-400 hover:text-slate-600 cursor-pointer">
                <X className="w-5 h-5" />
              </button>
            </div>
            <form onSubmit={handleSaveEmployee} className="space-y-3 text-xs">
              {empFeedback && (
                <div role="alert" className="p-2.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 font-semibold">
                  {empFeedback}
                </div>
              )}
              <div className="flex items-center gap-3 p-2.5 rounded-xl bg-slate-50 border border-slate-200">
                <div className="w-12 h-12 rounded-full bg-teal-50 border border-teal-200 overflow-hidden flex items-center justify-center shrink-0">
                  {empAvatarPreview ? (
                    <img src={empAvatarPreview} alt="Foto Profil" className="w-full h-full object-cover" />
                  ) : (
                    <User className="w-5 h-5 text-[#0D9488]" />
                  )}
                </div>
                <div className="flex-1 min-w-0">
                  <p className="text-[11px] font-bold text-slate-700 mb-1">Foto Profil (Opsional)</p>
                  <label className="px-2.5 py-1 rounded-lg bg-teal-50 border border-teal-200 text-[11px] font-bold text-[#0F766E] inline-flex items-center gap-1 cursor-pointer hover:bg-teal-100">
                    <Camera className="w-3.5 h-3.5" />
                    <span>{empAvatarPreview ? 'Ganti Foto' : 'Pilih Foto'}</span>
                    <input
                      type="file"
                      accept="image/jpeg,image/png,image/webp"
                      className="hidden"
                      onChange={(e) => {
                        const file = e.target.files?.[0] || null;
                        setEmpAvatarFile(file);
                        setEmpAvatarPreview(
                          file ? URL.createObjectURL(file) : ((editingEmp as any)?.avatar_url || null)
                        );
                      }}
                    />
                  </label>
                </div>
              </div>
              <div>
                <label className="block text-[11px] font-bold text-slate-700 mb-1">Nama Lengkap Karyawan</label>
                <input
                  type="text"
                  required
                  value={empForm.name}
                  onChange={(e) => setEmpForm({ ...empForm, name: e.target.value })}
                  placeholder="Nama Lengkap Karyawan"
                  className="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-[#0D9488]"
                />
              </div>
              <div>
                <label className="block text-[11px] font-bold text-slate-700 mb-1">Email Login</label>
                <input
                  type="email"
                  required
                  value={empForm.email}
                  onChange={(e) => setEmpForm({ ...empForm, email: e.target.value })}
                  placeholder="Email Login (mis: kasir2@toko.id)"
                  className="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-[#0D9488]"
                />
              </div>
              <div className="grid grid-cols-2 gap-2.5">
                <div>
                  <label className="block text-[11px] font-bold text-slate-700 mb-1">No. HP</label>
                  <input
                    type="tel"
                    value={empForm.phone}
                    onChange={(e) => setEmpForm({ ...empForm, phone: e.target.value })}
                    placeholder="08xxxxxxxxxx"
                    className="w-full px-3 py-2 border border-slate-300 rounded-xl tabular-nums outline-none focus:ring-2 focus:ring-[#0D9488]"
                  />
                </div>
                <div>
                  <label className="block text-[11px] font-bold text-slate-700 mb-1">Peran</label>
                  <select
                    value={empForm.role}
                    onChange={(e) => setEmpForm({ ...empForm, role: e.target.value as any })}
                    className="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white font-bold outline-none focus:ring-2 focus:ring-[#0D9488]"
                  >
                    <option value="cashier">Kasir</option>
                    {!isSimpleMode && <option value="supervisor">Supervisor</option>}
                    {!isSimpleMode && <option value="admin">Admin Toko</option>}
                    {isSimpleMode && editingEmp?.role === 'supervisor' && (
                      <option value="supervisor">Kasir (Supervisor)</option>
                    )}
                    {isSimpleMode && editingEmp?.role === 'admin' && (
                      <option value="admin">Pemilik / Admin</option>
                    )}
                    <option value="owner">{isSimpleMode ? 'Pemilik' : 'Owner'}</option>
                  </select>
                </div>
              </div>
              <div className={editingEmp && (!isSimpleMode || branches.length > 1) ? 'grid grid-cols-2 gap-2.5' : ''}>
                {(!isSimpleMode || branches.length > 1) && (
                  <div>
                    <label className="block text-[11px] font-bold text-slate-700 mb-1">Cabang</label>
                    <select
                      value={empForm.branch_id}
                      onChange={(e) => setEmpForm({ ...empForm, branch_id: e.target.value })}
                      className="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white font-semibold outline-none focus:ring-2 focus:ring-[#0D9488]"
                    >
                      <option value="">Semua Cabang</option>
                      {branches.map((b) => (
                        <option key={b.id} value={b.id}>
                          {b.name}
                        </option>
                      ))}
                    </select>
                  </div>
                )}
                {editingEmp && (
                  <div>
                    <label className="block text-[11px] font-bold text-slate-700 mb-1">Status Akun</label>
                    <select
                      value={empForm.status}
                      onChange={(e) => setEmpForm({ ...empForm, status: e.target.value as any })}
                      className="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white font-bold outline-none focus:ring-2 focus:ring-[#0D9488]"
                    >
                      <option value="active">Aktif</option>
                      <option value="inactive">Nonaktif</option>
                    </select>
                  </div>
                )}
              </div>
              {empForm.role !== 'owner' && warehouses.length > 0 && (
                <div>
                  <label className="block text-[11px] font-bold text-slate-700 mb-1">
                    Akses Gudang ({empForm.warehouse_ids.length} dipilih)
                  </label>
                  <div className="max-h-28 overflow-y-auto border border-slate-200 rounded-xl p-2 space-y-1 bg-slate-50/70">
                    {warehouses.map((wh) => {
                      const checked = empForm.warehouse_ids.includes(Number(wh.id));
                      return (
                        <label
                          key={wh.id}
                          className="flex items-center gap-2 px-2 py-1 rounded-lg hover:bg-white cursor-pointer text-xs text-slate-700"
                        >
                          <input
                            type="checkbox"
                            checked={checked}
                            onChange={(e) => {
                              const id = Number(wh.id);
                              setEmpForm((prev) => ({
                                ...prev,
                                warehouse_ids: e.target.checked
                                  ? [...prev.warehouse_ids, id]
                                  : prev.warehouse_ids.filter((x) => x !== id),
                              }));
                            }}
                            className="rounded border-slate-300 text-[#0D9488] focus:ring-[#0D9488]"
                          />
                          <span className="font-semibold truncate">{wh.name}</span>
                          {wh.branch_name && (
                            <span className="text-[10px] text-slate-400 truncate">({wh.branch_name})</span>
                          )}
                        </label>
                      );
                    })}
                  </div>
                </div>
              )}
              <div className="grid grid-cols-2 gap-2.5 pt-1">
                <div>
                  <label className="block text-[11px] font-bold text-slate-700 mb-1">
                    {editingEmp ? 'Password Baru (Opsional)' : 'Password'}
                  </label>
                  <input
                    type="password"
                    required={!editingEmp}
                    minLength={6}
                    value={empForm.password}
                    onChange={(e) => setEmpForm({ ...empForm, password: e.target.value })}
                    placeholder={editingEmp ? 'Kosongkan jika tetap' : 'Minimal 6 karakter'}
                    className="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-[#0D9488]"
                  />
                </div>
                <div>
                  <label className="block text-[11px] font-bold text-slate-700 mb-1">Konfirmasi Password</label>
                  <input
                    type="password"
                    required={!editingEmp || empForm.password.length > 0}
                    minLength={6}
                    value={empForm.password_confirmation}
                    onChange={(e) => setEmpForm({ ...empForm, password_confirmation: e.target.value })}
                    placeholder="Ulangi password"
                    className="w-full px-3 py-2 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-[#0D9488]"
                  />
                </div>
              </div>
              {editingEmp && (
                <p className="text-[11px] text-slate-500">
                  Isi password baru hanya jika ingin mereset kata sandi karyawan (sesi login lama akan otomatis dicabut).
                </p>
              )}
              <div className="flex justify-end gap-2 pt-3 border-t border-slate-100">
                <button type="button" onClick={() => setEmpModalOpen(false)} className="px-4 py-2 border border-slate-200 rounded-xl font-bold text-slate-600 cursor-pointer">
                  Batal
                </button>
                <button type="submit" disabled={isSaving} className="min-h-[44px] px-4 py-2 bg-[#0D9488] hover:bg-[#0F766E] text-white rounded-xl font-bold cursor-pointer">
                  {isSaving ? 'Menyimpan...' : isSimpleMode ? 'Simpan Kasir' : 'Simpan Karyawan'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
