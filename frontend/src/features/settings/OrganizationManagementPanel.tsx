import React, { useEffect, useState } from 'react';
import {
  Building2,
  Shield,
  Users,
  Warehouse,
  Star,
  CheckCircle2,
  XCircle,
  Search,
  Plus,
  Pencil,
  KeyRound,
  X,
  Loader2,
} from 'lucide-react';
import {
  organizationService,
  type BranchItem,
  type EmployeeItem,
  type PermissionItem,
  type RoleItem,
  type WarehouseItem,
} from '../../services/api/organizationService';

type OrgTab = 'branches' | 'warehouses' | 'employees' | 'roles';

export const OrganizationManagementPanel: React.FC = () => {
  const [activeTab, setActiveTab] = useState<OrgTab>('branches');
  const [search, setSearch] = useState('');
  const [branches, setBranches] = useState<BranchItem[]>([]);
  const [warehouses, setWarehouses] = useState<WarehouseItem[]>([]);
  const [employees, setEmployees] = useState<EmployeeItem[]>([]);
  const [roles, setRoles] = useState<RoleItem[]>([]);
  const [permissions, setPermissions] = useState<PermissionItem[]>([]);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [toast, setToast] = useState<string | null>(null);

  // Branch Modal State
  const [branchModalOpen, setBranchModalOpen] = useState(false);
  const [editingBranch, setEditingBranch] = useState<BranchItem | null>(null);
  const [branchName, setBranchName] = useState('');
  const [branchCode, setBranchCode] = useState('');
  const [branchPhone, setBranchPhone] = useState('');
  const [branchAddress, setBranchAddress] = useState('');
  const [branchWarehouseIds, setBranchWarehouseIds] = useState<number[]>([]);
  const [branchDefaultWarehouseId, setBranchDefaultWarehouseId] = useState<number | ''>('');

  // Warehouse Modal State
  const [warehouseModalOpen, setWarehouseModalOpen] = useState(false);
  const [editingWarehouse, setEditingWarehouse] = useState<WarehouseItem | null>(null);
  const [warehouseName, setWarehouseName] = useState('');
  const [warehouseCode, setWarehouseCode] = useState('');
  const [warehouseType, setWarehouseType] = useState<'central' | 'branch'>('branch');
  const [warehouseAddress, setWarehouseAddress] = useState('');
  const [warehouseBranchIds, setWarehouseBranchIds] = useState<number[]>([]);

  // Employee Modal State
  const [employeeModalOpen, setEmployeeModalOpen] = useState(false);
  const [editingEmployee, setEditingEmployee] = useState<EmployeeItem | null>(null);
  const [empName, setEmpName] = useState('');
  const [empEmail, setEmpEmail] = useState('');
  const [empPhone, setEmpPhone] = useState('');
  const [empPassword, setEmpPassword] = useState('');
  const [empRole, setEmpRole] = useState<'owner' | 'admin' | 'supervisor' | 'cashier'>('cashier');
  const [empBranchIds, setEmpBranchIds] = useState<number[]>([]);
  const [empWarehouseIds, setEmpWarehouseIds] = useState<number[]>([]);

  // Reset Password Modal State
  const [resetTarget, setResetTarget] = useState<EmployeeItem | null>(null);
  const [newPassword, setNewPassword] = useState('');
  const [confirmPassword, setConfirmPassword] = useState('');

  // Role Permission Modal State
  const [roleTarget, setRoleTarget] = useState<RoleItem | null>(null);
  const [selectedPerms, setSelectedPerms] = useState<string[]>([]);

  const showToast = (msg: string) => {
    setToast(msg);
    setTimeout(() => setToast(null), 3500);
  };

  const extractErr = (err: any, fallback: string) =>
    err?.response?.data?.detail ||
    err?.response?.data?.message ||
    err?.message ||
    fallback;

  const loadAll = async (q = '') => {
    setLoading(true);
    setError(null);
    try {
      const [b, w, e, r, p] = await Promise.all([
        organizationService.listBranches(q ? { search: q } : undefined),
        organizationService.listWarehouses(q ? { search: q } : undefined),
        organizationService.listEmployees(q ? { search: q } : undefined),
        organizationService.listRoles(),
        organizationService.listPermissions().catch(() => [] as PermissionItem[]),
      ]);
      setBranches(b);
      setWarehouses(w);
      setEmployees(e);
      setRoles(r);
      setPermissions(p);
    } catch (err: any) {
      setError(extractErr(err, 'Gagal memuat data organisasi.'));
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    void loadAll(search);
  }, [search]);

  // Branch handlers
  const openCreateBranch = () => {
    setEditingBranch(null);
    setBranchName('');
    setBranchCode('');
    setBranchPhone('');
    setBranchAddress('');
    setBranchWarehouseIds([]);
    setBranchDefaultWarehouseId('');
    setBranchModalOpen(true);
  };

  const openEditBranch = (b: BranchItem) => {
    setEditingBranch(b);
    setBranchName(b.name || '');
    setBranchCode(b.code || '');
    setBranchPhone(b.phone || '');
    setBranchAddress(b.address || '');
    const wIds = (b.warehouses || []).map((w) => w.id);
    setBranchWarehouseIds(wIds);
    const defW = (b.warehouses || []).find((w) => w.is_default)?.id ?? b.default_warehouse?.id ?? '';
    setBranchDefaultWarehouseId(defW);
    setBranchModalOpen(true);
  };

  const handleSaveBranch = async (ev: React.FormEvent) => {
    ev.preventDefault();
    if (!branchName.trim() || saving) return;
    setSaving(true);
    setError(null);
    try {
      const defaultWId = branchDefaultWarehouseId ? Number(branchDefaultWarehouseId) : undefined;
      if (editingBranch) {
        await organizationService.updateBranch(editingBranch.id, {
          name: branchName.trim(),
          code: branchCode.trim() || undefined,
          phone: branchPhone.trim() || undefined,
          address: branchAddress.trim() || undefined,
        });
        await organizationService.syncBranchWarehouses(editingBranch.id, branchWarehouseIds, defaultWId);
        showToast('Cabang berhasil diperbarui.');
      } else {
        await organizationService.createBranch({
          name: branchName.trim(),
          code: branchCode.trim() || undefined,
          phone: branchPhone.trim() || undefined,
          address: branchAddress.trim() || undefined,
          warehouse_ids: branchWarehouseIds.length > 0 ? branchWarehouseIds : undefined,
          default_warehouse_id: defaultWId,
        });
        showToast('Cabang baru berhasil ditambahkan.');
      }
      setBranchModalOpen(false);
      await loadAll(search);
    } catch (err: any) {
      setError(extractErr(err, 'Gagal menyimpan cabang.'));
    } finally {
      setSaving(false);
    }
  };

  const handleToggleBranchStatus = async (b: BranchItem) => {
    try {
      await organizationService.setBranchStatus(b.id, b.status === 'active' ? 'inactive' : 'active');
      await loadAll(search);
    } catch (err: any) {
      setError(extractErr(err, 'Gagal mengubah status cabang.'));
    }
  };

  const handleSetDefaultBranch = async (b: BranchItem) => {
    try {
      await organizationService.setDefaultBranch(b.id);
      showToast(`${b.name} dijadikan cabang utama.`);
      await loadAll(search);
    } catch (err: any) {
      setError(extractErr(err, 'Gagal menjadikan cabang utama.'));
    }
  };

  // Warehouse handlers
  const openCreateWarehouse = () => {
    setEditingWarehouse(null);
    setWarehouseName('');
    setWarehouseCode('');
    setWarehouseType('branch');
    setWarehouseAddress('');
    setWarehouseBranchIds([]);
    setWarehouseModalOpen(true);
  };

  const openEditWarehouse = (w: WarehouseItem) => {
    setEditingWarehouse(w);
    setWarehouseName(w.name || '');
    setWarehouseCode(w.code || '');
    setWarehouseType(w.type || 'branch');
    setWarehouseAddress(w.address || '');
    setWarehouseBranchIds((w.branches || []).map((b) => b.id));
    setWarehouseModalOpen(true);
  };

  const handleSaveWarehouse = async (ev: React.FormEvent) => {
    ev.preventDefault();
    if (!warehouseName.trim() || saving) return;
    setSaving(true);
    setError(null);
    try {
      if (editingWarehouse) {
        await organizationService.updateWarehouse(editingWarehouse.id, {
          name: warehouseName.trim(),
          code: warehouseCode.trim() || undefined,
          type: warehouseType,
          address: warehouseAddress.trim() || undefined,
        });
        await organizationService.syncWarehouseBranches(editingWarehouse.id, warehouseBranchIds);
        showToast('Gudang berhasil diperbarui.');
      } else {
        await organizationService.createWarehouse({
          name: warehouseName.trim(),
          code: warehouseCode.trim() || undefined,
          type: warehouseType,
          address: warehouseAddress.trim() || undefined,
          branch_ids: warehouseBranchIds.length > 0 ? warehouseBranchIds : undefined,
        });
        showToast('Gudang baru berhasil ditambahkan.');
      }
      setWarehouseModalOpen(false);
      await loadAll(search);
    } catch (err: any) {
      setError(extractErr(err, 'Gagal menyimpan gudang.'));
    } finally {
      setSaving(false);
    }
  };

  const handleToggleWarehouseStatus = async (w: WarehouseItem) => {
    try {
      await organizationService.setWarehouseStatus(w.id, w.status === 'active' ? 'inactive' : 'active');
      await loadAll(search);
    } catch (err: any) {
      setError(extractErr(err, 'Gagal mengubah status gudang.'));
    }
  };

  const handleSetDefaultWarehouse = async (w: WarehouseItem) => {
    try {
      await organizationService.setDefaultWarehouse(w.id);
      showToast(`${w.name} dijadikan gudang utama.`);
      await loadAll(search);
    } catch (err: any) {
      setError(extractErr(err, 'Gagal menjadikan gudang utama.'));
    }
  };

  // Employee handlers
  const openCreateEmployee = () => {
    setEditingEmployee(null);
    setEmpName('');
    setEmpEmail('');
    setEmpPhone('');
    setEmpPassword('');
    setEmpRole('cashier');
    setEmpBranchIds(branches.filter((b) => b.is_default).map((b) => b.id));
    setEmpWarehouseIds(warehouses.filter((w) => w.is_default).map((w) => w.id));
    setEmployeeModalOpen(true);
  };

  const openEditEmployee = (e: EmployeeItem) => {
    setEditingEmployee(e);
    setEmpName(e.name || '');
    setEmpEmail(e.email || '');
    setEmpPhone(e.phone || '');
    setEmpPassword('');
    setEmpRole(e.role);
    setEmpBranchIds((e.branches || []).map((b) => b.id));
    setEmpWarehouseIds((e.warehouses || []).map((w) => w.id));
    setEmployeeModalOpen(true);
  };

  const handleSaveEmployee = async (ev: React.FormEvent) => {
    ev.preventDefault();
    if (!empName.trim() || saving) return;
    setSaving(true);
    setError(null);
    try {
      if (editingEmployee) {
        await organizationService.updateEmployee(editingEmployee.id, {
          name: empName.trim(),
          phone: empPhone.trim() || undefined,
        });
        if (editingEmployee.role !== 'owner' && empRole !== editingEmployee.role) {
          await organizationService.setEmployeeRole(editingEmployee.id, empRole);
        }
        await Promise.all([
          organizationService.syncEmployeeBranches(editingEmployee.id, empBranchIds),
          organizationService.syncEmployeeWarehouses(editingEmployee.id, empWarehouseIds),
        ]);
        showToast('Data karyawan berhasil diperbarui.');
      } else {
        if (!empEmail.trim() || !empPassword) {
          setError('Email dan password wajib diisi untuk karyawan baru.');
          setSaving(false);
          return;
        }
        await organizationService.createEmployee({
          name: empName.trim(),
          email: empEmail.trim(),
          phone: empPhone.trim() || undefined,
          password: empPassword,
          role: empRole,
          branch_ids: empBranchIds,
          warehouse_ids: empWarehouseIds,
        });
        showToast('Karyawan baru berhasil ditambahkan.');
      }
      setEmployeeModalOpen(false);
      await loadAll(search);
    } catch (err: any) {
      setError(extractErr(err, 'Gagal menyimpan data karyawan.'));
    } finally {
      setSaving(false);
    }
  };

  const handleToggleEmployeeStatus = async (e: EmployeeItem) => {
    try {
      await organizationService.setEmployeeStatus(e.id, e.membership_status === 'active' ? 'inactive' : 'active');
      await loadAll(search);
    } catch (err: any) {
      setError(extractErr(err, 'Gagal mengubah status karyawan.'));
    }
  };

  const handleResetPassword = async (ev: React.FormEvent) => {
    ev.preventDefault();
    if (!resetTarget || !newPassword || saving) return;
    if (newPassword !== confirmPassword) {
      setError('Konfirmasi password tidak cocok.');
      return;
    }
    setSaving(true);
    setError(null);
    try {
      await organizationService.resetEmployeePassword(resetTarget.id, newPassword, confirmPassword);
      setResetTarget(null);
      setNewPassword('');
      setConfirmPassword('');
      showToast(`Password ${resetTarget.name} berhasil direset.`);
    } catch (err: any) {
      setError(extractErr(err, 'Gagal mereset password karyawan.'));
    } finally {
      setSaving(false);
    }
  };

  // Role Permission handlers
  const openRolePermissions = (r: RoleItem) => {
    setRoleTarget(r);
    setSelectedPerms([...(r.permissions || [])]);
  };

  const handleSaveRolePermissions = async (ev: React.FormEvent) => {
    ev.preventDefault();
    if (!roleTarget || saving) return;
    setSaving(true);
    setError(null);
    try {
      await organizationService.syncRolePermissions(roleTarget.id, selectedPerms);
      setRoleTarget(null);
      showToast(`Permission role ${roleTarget.display_name} berhasil diperbarui.`);
      await loadAll(search);
    } catch (err: any) {
      setError(extractErr(err, 'Gagal memperbarui permission role.'));
    } finally {
      setSaving(false);
    }
  };

  const toggleIdInList = (list: number[], id: number, setter: (next: number[]) => void) => {
    setter(list.includes(id) ? list.filter((x) => x !== id) : [...list, id]);
  };

  const tabs: Array<{ id: OrgTab; label: string; count: number; icon: React.ReactNode }> = [
    { id: 'branches', label: 'Cabang', count: branches.length, icon: <Building2 className="h-4 w-4" /> },
    { id: 'warehouses', label: 'Gudang', count: warehouses.length, icon: <Warehouse className="h-4 w-4" /> },
    { id: 'employees', label: 'Karyawan', count: employees.length, icon: <Users className="h-4 w-4" /> },
    { id: 'roles', label: 'Role & Permission', count: roles.length, icon: <Shield className="h-4 w-4" /> },
  ];

  const groupedPermissions = permissions.reduce<Record<string, PermissionItem[]>>((acc, item) => {
    const key = item.module || 'Lainnya';
    if (!acc[key]) acc[key] = [];
    acc[key].push(item);
    return acc;
  }, {});

  return (
    <div className="space-y-4">
      {toast && (
        <div className="fixed top-5 right-5 z-50 rounded-xl border border-teal-300 bg-teal-50 px-4 py-3 text-xs font-bold text-teal-900 shadow-lg flex items-center gap-2">
          <CheckCircle2 className="h-4 w-4 text-teal-600" />
          <span>{toast}</span>
        </div>
      )}

      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-[18px] font-bold text-slate-900">Pengaturan Organisasi</h2>
          <p className="text-[12px] text-slate-500">
            Kelola multi-cabang, gudang bersama (shared warehouse), karyawan, dan role permission.
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          {activeTab !== 'roles' && (
            <label className="relative inline-flex items-center">
              <Search className="pointer-events-none absolute left-3 h-4 w-4 text-slate-400" />
              <input
                type="search"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                placeholder="Cari..."
                className="h-10 rounded-lg border border-slate-200 bg-white pl-9 pr-3 text-sm text-slate-800 focus:border-teal-600 focus:outline-none"
              />
            </label>
          )}
          <div className="inline-flex rounded-lg border border-slate-200 bg-white p-1">
            {tabs.map((tab) => (
              <button
                key={tab.id}
                type="button"
                onClick={() => setActiveTab(tab.id)}
                className={`inline-flex h-10 items-center gap-1.5 rounded-md px-3 text-xs font-semibold transition cursor-pointer ${
                  activeTab === tab.id ? 'bg-teal-600 text-white' : 'text-slate-600 hover:bg-slate-100'
                }`}
              >
                {tab.icon}
                <span>{tab.label}</span>
                <span className="tabular-nums opacity-80">({tab.count})</span>
              </button>
            ))}
          </div>

          {activeTab === 'branches' && (
            <button
              type="button"
              onClick={openCreateBranch}
              className="inline-flex h-10 items-center gap-1.5 rounded-lg bg-[#0D9488] px-3.5 text-xs font-bold text-white hover:bg-[#0F766E] cursor-pointer"
            >
              <Plus className="h-4 w-4" />
              <span>Tambah Cabang</span>
            </button>
          )}
          {activeTab === 'warehouses' && (
            <button
              type="button"
              onClick={openCreateWarehouse}
              className="inline-flex h-10 items-center gap-1.5 rounded-lg bg-[#0D9488] px-3.5 text-xs font-bold text-white hover:bg-[#0F766E] cursor-pointer"
            >
              <Plus className="h-4 w-4" />
              <span>Tambah Gudang</span>
            </button>
          )}
          {activeTab === 'employees' && (
            <button
              type="button"
              onClick={openCreateEmployee}
              className="inline-flex h-10 items-center gap-1.5 rounded-lg bg-[#0D9488] px-3.5 text-xs font-bold text-white hover:bg-[#0F766E] cursor-pointer"
            >
              <Plus className="h-4 w-4" />
              <span>Tambah Karyawan</span>
            </button>
          )}
        </div>
      </div>

      {error && (
        <div className="rounded-lg border border-rose-200 bg-rose-50 p-3 text-xs text-rose-700">
          {error}
        </div>
      )}

      {loading ? (
        <div className="rounded-xl border border-slate-200 bg-white p-6 text-center text-sm text-slate-500">
          Memuat data organisasi...
        </div>
      ) : (
        <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
          {activeTab === 'branches' && (
            <div className="divide-y divide-slate-100">
              {branches.map((b) => (
                <div key={b.id} className="flex min-h-[56px] flex-wrap items-center justify-between gap-3 px-4 py-3">
                  <div>
                    <div className="flex flex-wrap items-center gap-2">
                      <span className="text-sm font-semibold text-slate-900">{b.name}</span>
                      <span className="rounded bg-slate-100 px-1.5 py-0.5 text-xs font-medium text-slate-600">
                        {b.code}
                      </span>
                      {b.is_default && (
                        <span className="inline-flex items-center gap-1 rounded bg-teal-50 px-1.5 py-0.5 text-xs font-semibold text-teal-700">
                          <Star className="h-3 w-3" /> Utama
                        </span>
                      )}
                    </div>
                    <p className="mt-0.5 text-xs text-slate-500">
                      Gudang: {(b.warehouses || []).map((w) => w.name).join(', ') || 'Belum terhubung'} •{' '}
                      <span className="tabular-nums">{b.employees_count ?? 0}</span> karyawan
                    </p>
                  </div>
                  <div className="flex flex-wrap items-center gap-2">
                    <span
                      className={`inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium ${
                        b.status === 'active' ? 'bg-teal-50 text-teal-700' : 'bg-slate-100 text-slate-500'
                      }`}
                    >
                      {b.status === 'active' ? <CheckCircle2 className="h-3 w-3" /> : <XCircle className="h-3 w-3" />}
                      {b.status === 'active' ? 'Aktif' : 'Nonaktif'}
                    </span>
                    <button
                      type="button"
                      onClick={() => openEditBranch(b)}
                      className="inline-flex h-10 items-center gap-1.5 rounded-lg border border-slate-200 px-3 text-xs font-medium text-slate-700 hover:bg-slate-50 cursor-pointer"
                    >
                      <Pencil className="h-3.5 w-3.5" />
                      <span>Edit</span>
                    </button>
                    {!b.is_default && (
                      <>
                        <button
                          type="button"
                          onClick={() => void handleSetDefaultBranch(b)}
                          className="h-10 rounded-lg border border-teal-200 bg-teal-50 px-3 text-xs font-medium text-teal-700 hover:bg-teal-100 cursor-pointer"
                        >
                          Jadikan Utama
                        </button>
                        <button
                          type="button"
                          onClick={() => void handleToggleBranchStatus(b)}
                          className="h-10 rounded-lg border border-slate-200 px-3 text-xs font-medium text-slate-700 hover:bg-slate-50 cursor-pointer"
                        >
                          {b.status === 'active' ? 'Nonaktifkan' : 'Aktifkan'}
                        </button>
                      </>
                    )}
                  </div>
                </div>
              ))}
            </div>
          )}

          {activeTab === 'warehouses' && (
            <div className="divide-y divide-slate-100">
              {warehouses.map((w) => (
                <div key={w.id} className="flex min-h-[56px] flex-wrap items-center justify-between gap-3 px-4 py-3">
                  <div>
                    <div className="flex flex-wrap items-center gap-2">
                      <span className="text-sm font-semibold text-slate-900">{w.name}</span>
                      <span className="rounded bg-slate-100 px-1.5 py-0.5 text-xs font-medium text-slate-600">
                        {w.code}
                      </span>
                      {w.is_default && (
                        <span className="inline-flex items-center gap-1 rounded bg-teal-50 px-1.5 py-0.5 text-xs font-semibold text-teal-700">
                          <Star className="h-3 w-3" /> Utama
                        </span>
                      )}
                      {w.is_shared && (
                        <span className="rounded bg-teal-50 px-1.5 py-0.5 text-xs font-semibold text-teal-700">
                          Shared Warehouse
                        </span>
                      )}
                    </div>
                    <p className="mt-0.5 text-xs text-slate-500">
                      Melayani cabang: {(w.branches || []).map((b) => b.name).join(', ') || 'Belum terhubung'}
                    </p>
                  </div>
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="text-xs font-medium uppercase text-slate-500">{w.type}</span>
                    <button
                      type="button"
                      onClick={() => openEditWarehouse(w)}
                      className="inline-flex h-10 items-center gap-1.5 rounded-lg border border-slate-200 px-3 text-xs font-medium text-slate-700 hover:bg-slate-50 cursor-pointer"
                    >
                      <Pencil className="h-3.5 w-3.5" />
                      <span>Edit</span>
                    </button>
                    {!w.is_default && (
                      <>
                        <button
                          type="button"
                          onClick={() => void handleSetDefaultWarehouse(w)}
                          className="h-10 rounded-lg border border-teal-200 bg-teal-50 px-3 text-xs font-medium text-teal-700 hover:bg-teal-100 cursor-pointer"
                        >
                          Jadikan Utama
                        </button>
                        <button
                          type="button"
                          onClick={() => void handleToggleWarehouseStatus(w)}
                          className="h-10 rounded-lg border border-slate-200 px-3 text-xs font-medium text-slate-700 hover:bg-slate-50 cursor-pointer"
                        >
                          {w.status === 'active' ? 'Nonaktifkan' : 'Aktifkan'}
                        </button>
                      </>
                    )}
                  </div>
                </div>
              ))}
            </div>
          )}

          {activeTab === 'employees' && (
            <div className="divide-y divide-slate-100">
              {employees.map((e) => (
                <div key={e.id} className="flex min-h-[56px] flex-wrap items-center justify-between gap-3 px-4 py-3">
                  <div>
                    <div className="flex flex-wrap items-center gap-2">
                      <span className="text-sm font-semibold text-slate-900">{e.name}</span>
                      <span className="rounded bg-teal-50 px-1.5 py-0.5 text-xs font-semibold uppercase text-teal-700">
                        {e.role}
                      </span>
                    </div>
                    <p className="mt-0.5 text-xs text-slate-500">
                      {e.email} • Cabang: {e.branches.map((b) => b.name).join(', ') || 'Belum diatur'} • Gudang:{' '}
                      {e.warehouses.map((w) => w.name).join(', ') || 'Belum diatur'}
                    </p>
                  </div>
                  <div className="flex flex-wrap items-center gap-2">
                    <span
                      className={`rounded-full px-2.5 py-0.5 text-xs font-medium ${
                        e.membership_status === 'active'
                          ? 'bg-teal-50 text-teal-700'
                          : 'bg-slate-100 text-slate-500'
                      }`}
                    >
                      {e.membership_status === 'active' ? 'Aktif' : 'Nonaktif'}
                    </span>
                    <button
                      type="button"
                      onClick={() => openEditEmployee(e)}
                      className="inline-flex h-10 items-center gap-1.5 rounded-lg border border-slate-200 px-3 text-xs font-medium text-slate-700 hover:bg-slate-50 cursor-pointer"
                    >
                      <Pencil className="h-3.5 w-3.5" />
                      <span>Edit</span>
                    </button>
                    <button
                      type="button"
                      onClick={() => {
                        setResetTarget(e);
                        setNewPassword('');
                        setConfirmPassword('');
                      }}
                      className="inline-flex h-10 items-center gap-1.5 rounded-lg border border-slate-200 px-3 text-xs font-medium text-slate-700 hover:bg-slate-50 cursor-pointer"
                    >
                      <KeyRound className="h-3.5 w-3.5" />
                      <span>Reset Password</span>
                    </button>
                    {e.role !== 'owner' && (
                      <button
                        type="button"
                        onClick={() => void handleToggleEmployeeStatus(e)}
                        className="h-10 rounded-lg border border-slate-200 px-3 text-xs font-medium text-slate-700 hover:bg-slate-50 cursor-pointer"
                      >
                        {e.membership_status === 'active' ? 'Nonaktifkan' : 'Aktifkan'}
                      </button>
                    )}
                  </div>
                </div>
              ))}
            </div>
          )}

          {activeTab === 'roles' && (
            <div className="divide-y divide-slate-100">
              {roles.map((r) => (
                <div key={r.id} className="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                  <div>
                    <div className="flex items-center gap-2">
                      <span className="text-sm font-semibold text-slate-900">{r.display_name}</span>
                      <span className="rounded bg-slate-100 px-1.5 py-0.5 text-xs font-medium text-slate-600">
                        {r.name}
                      </span>
                    </div>
                    {r.description && <p className="mt-0.5 text-xs text-slate-500">{r.description}</p>}
                  </div>
                  <div className="flex items-center gap-3">
                    <span className="text-xs font-medium tabular-nums text-teal-700">
                      {r.permissions.length} permission
                    </span>
                    <button
                      type="button"
                      onClick={() => openRolePermissions(r)}
                      className="inline-flex h-10 items-center gap-1.5 rounded-lg border border-slate-200 px-3 text-xs font-medium text-slate-700 hover:bg-slate-50 cursor-pointer"
                    >
                      <Shield className="h-3.5 w-3.5" />
                      <span>Atur Permission</span>
                    </button>
                  </div>
                </div>
              ))}
            </div>
          )}
        </div>
      )}

      {/* Modal Branch */}
      {branchModalOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
          <div className="w-full max-w-lg rounded-2xl bg-white p-6 shadow-xl">
            <div className="flex items-center justify-between pb-3 border-b border-slate-100">
              <h3 className="text-base font-bold text-slate-900">
                {editingBranch ? 'Edit Cabang' : 'Tambah Cabang Baru'}
              </h3>
              <button type="button" onClick={() => setBranchModalOpen(false)} className="text-slate-400 hover:text-slate-600">
                <X className="h-5 w-5" />
              </button>
            </div>
            <form onSubmit={handleSaveBranch} className="mt-4 space-y-3">
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">Nama Cabang *</label>
                  <input
                    required
                    value={branchName}
                    onChange={(e) => setBranchName(e.target.value)}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs focus:border-teal-600 focus:outline-none"
                  />
                </div>
                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">Kode Cabang</label>
                  <input
                    value={branchCode}
                    onChange={(e) => setBranchCode(e.target.value)}
                    placeholder="Otomatis jika kosong"
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs focus:border-teal-600 focus:outline-none"
                  />
                </div>
              </div>
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">No. Telepon</label>
                <input
                  value={branchPhone}
                  onChange={(e) => setBranchPhone(e.target.value)}
                  className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs focus:border-teal-600 focus:outline-none"
                />
              </div>
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Alamat</label>
                <textarea
                  rows={2}
                  value={branchAddress}
                  onChange={(e) => setBranchAddress(e.target.value)}
                  className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs focus:border-teal-600 focus:outline-none"
                />
              </div>
              {warehouses.length > 0 && (
                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">Gudang Terhubung</label>
                  <div className="max-h-32 overflow-y-auto rounded-lg border border-slate-200 p-2 space-y-1">
                    {warehouses.map((w) => (
                      <label key={w.id} className="flex items-center justify-between text-xs py-1 px-2 hover:bg-slate-50 rounded cursor-pointer">
                        <span className="flex items-center gap-2">
                          <input
                            type="checkbox"
                            checked={branchWarehouseIds.includes(w.id)}
                            onChange={() => toggleIdInList(branchWarehouseIds, w.id, setBranchWarehouseIds)}
                          />
                          <span>{w.name} ({w.code})</span>
                        </span>
                        {branchWarehouseIds.includes(w.id) && (
                          <button
                            type="button"
                            onClick={(ev) => {
                              ev.preventDefault();
                              setBranchDefaultWarehouseId(w.id);
                            }}
                            className={`px-2 py-0.5 rounded text-[10px] font-bold ${
                              branchDefaultWarehouseId === w.id
                                ? 'bg-teal-600 text-white'
                                : 'bg-slate-100 text-slate-600'
                            }`}
                          >
                            {branchDefaultWarehouseId === w.id ? 'Utama' : 'Set Utama'}
                          </button>
                        )}
                      </label>
                    ))}
                  </div>
                </div>
              )}
              <div className="flex justify-end gap-2 pt-3 border-t border-slate-100">
                <button type="button" onClick={() => setBranchModalOpen(false)} className="h-10 rounded-lg border border-slate-200 px-4 text-xs font-semibold text-slate-700">
                  Batal
                </button>
                <button type="submit" disabled={saving} className="h-10 rounded-lg bg-[#0D9488] px-4 text-xs font-bold text-white hover:bg-[#0F766E] disabled:opacity-50 inline-flex items-center gap-1.5">
                  {saving && <Loader2 className="h-3.5 w-3.5 animate-spin" />}
                  <span>Simpan</span>
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Modal Warehouse */}
      {warehouseModalOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
          <div className="w-full max-w-lg rounded-2xl bg-white p-6 shadow-xl">
            <div className="flex items-center justify-between pb-3 border-b border-slate-100">
              <h3 className="text-base font-bold text-slate-900">
                {editingWarehouse ? 'Edit Gudang' : 'Tambah Gudang Baru'}
              </h3>
              <button type="button" onClick={() => setWarehouseModalOpen(false)} className="text-slate-400 hover:text-slate-600">
                <X className="h-5 w-5" />
              </button>
            </div>
            <form onSubmit={handleSaveWarehouse} className="mt-4 space-y-3">
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">Nama Gudang *</label>
                  <input
                    required
                    value={warehouseName}
                    onChange={(e) => setWarehouseName(e.target.value)}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs focus:border-teal-600 focus:outline-none"
                  />
                </div>
                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">Kode Gudang</label>
                  <input
                    value={warehouseCode}
                    onChange={(e) => setWarehouseCode(e.target.value)}
                    placeholder="Otomatis jika kosong"
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs focus:border-teal-600 focus:outline-none"
                  />
                </div>
              </div>
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Tipe Gudang</label>
                <select
                  value={warehouseType}
                  onChange={(e) => setWarehouseType(e.target.value as 'central' | 'branch')}
                  className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs focus:border-teal-600 focus:outline-none"
                >
                  <option value="branch">Gudang Cabang</option>
                  <option value="central">Gudang Pusat (Central)</option>
                </select>
              </div>
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Alamat</label>
                <textarea
                  rows={2}
                  value={warehouseAddress}
                  onChange={(e) => setWarehouseAddress(e.target.value)}
                  className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs focus:border-teal-600 focus:outline-none"
                />
              </div>
              {branches.length > 0 && (
                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">Melayani Cabang</label>
                  <div className="max-h-32 overflow-y-auto rounded-lg border border-slate-200 p-2 space-y-1">
                    {branches.map((b) => (
                      <label key={b.id} className="flex items-center gap-2 text-xs py-1 px-2 hover:bg-slate-50 rounded cursor-pointer">
                        <input
                          type="checkbox"
                          checked={warehouseBranchIds.includes(b.id)}
                          onChange={() => toggleIdInList(warehouseBranchIds, b.id, setWarehouseBranchIds)}
                        />
                        <span>{b.name} ({b.code})</span>
                      </label>
                    ))}
                  </div>
                </div>
              )}
              <div className="flex justify-end gap-2 pt-3 border-t border-slate-100">
                <button type="button" onClick={() => setWarehouseModalOpen(false)} className="h-10 rounded-lg border border-slate-200 px-4 text-xs font-semibold text-slate-700">
                  Batal
                </button>
                <button type="submit" disabled={saving} className="h-10 rounded-lg bg-[#0D9488] px-4 text-xs font-bold text-white hover:bg-[#0F766E] disabled:opacity-50 inline-flex items-center gap-1.5">
                  {saving && <Loader2 className="h-3.5 w-3.5 animate-spin" />}
                  <span>Simpan</span>
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Modal Employee */}
      {employeeModalOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
          <div className="w-full max-w-lg rounded-2xl bg-white p-6 shadow-xl max-h-[90vh] overflow-y-auto">
            <div className="flex items-center justify-between pb-3 border-b border-slate-100">
              <h3 className="text-base font-bold text-slate-900">
                {editingEmployee ? 'Edit Karyawan' : 'Tambah Karyawan Baru'}
              </h3>
              <button type="button" onClick={() => setEmployeeModalOpen(false)} className="text-slate-400 hover:text-slate-600">
                <X className="h-5 w-5" />
              </button>
            </div>
            <form onSubmit={handleSaveEmployee} className="mt-4 space-y-3">
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Nama Lengkap *</label>
                <input
                  required
                  value={empName}
                  onChange={(e) => setEmpName(e.target.value)}
                  className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs focus:border-teal-600 focus:outline-none"
                />
              </div>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">Email *</label>
                  <input
                    type="email"
                    required
                    disabled={!!editingEmployee}
                    value={empEmail}
                    onChange={(e) => setEmpEmail(e.target.value)}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs focus:border-teal-600 focus:outline-none disabled:bg-slate-100"
                  />
                </div>
                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">No. HP / WhatsApp</label>
                  <input
                    value={empPhone}
                    onChange={(e) => setEmpPhone(e.target.value)}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs focus:border-teal-600 focus:outline-none"
                  />
                </div>
              </div>
              {!editingEmployee && (
                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">Password Awal *</label>
                  <input
                    type="password"
                    required
                    minLength={6}
                    value={empPassword}
                    onChange={(e) => setEmpPassword(e.target.value)}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs focus:border-teal-600 focus:outline-none"
                  />
                </div>
              )}
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Role</label>
                <select
                  value={empRole}
                  disabled={editingEmployee?.role === 'owner'}
                  onChange={(e) => setEmpRole(e.target.value as EmployeeItem['role'])}
                  className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs focus:border-teal-600 focus:outline-none disabled:bg-slate-100"
                >
                  {editingEmployee?.role === 'owner' && <option value="owner">Owner</option>}
                  <option value="admin">Admin</option>
                  <option value="supervisor">Supervisor</option>
                  <option value="cashier">Kasir</option>
                </select>
              </div>
              {branches.length > 0 && (
                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">Akses Cabang</label>
                  <div className="max-h-28 overflow-y-auto rounded-lg border border-slate-200 p-2 space-y-1">
                    {branches.map((b) => (
                      <label key={b.id} className="flex items-center gap-2 text-xs py-1 px-2 hover:bg-slate-50 rounded cursor-pointer">
                        <input
                          type="checkbox"
                          checked={empBranchIds.includes(b.id)}
                          onChange={() => toggleIdInList(empBranchIds, b.id, setEmpBranchIds)}
                        />
                        <span>{b.name} ({b.code})</span>
                      </label>
                    ))}
                  </div>
                </div>
              )}
              {warehouses.length > 0 && (
                <div>
                  <label className="block text-xs font-bold text-slate-700 mb-1">Akses Gudang</label>
                  <div className="max-h-28 overflow-y-auto rounded-lg border border-slate-200 p-2 space-y-1">
                    {warehouses.map((w) => (
                      <label key={w.id} className="flex items-center gap-2 text-xs py-1 px-2 hover:bg-slate-50 rounded cursor-pointer">
                        <input
                          type="checkbox"
                          checked={empWarehouseIds.includes(w.id)}
                          onChange={() => toggleIdInList(empWarehouseIds, w.id, setEmpWarehouseIds)}
                        />
                        <span>{w.name} ({w.code})</span>
                      </label>
                    ))}
                  </div>
                </div>
              )}
              <div className="flex justify-end gap-2 pt-3 border-t border-slate-100">
                <button type="button" onClick={() => setEmployeeModalOpen(false)} className="h-10 rounded-lg border border-slate-200 px-4 text-xs font-semibold text-slate-700">
                  Batal
                </button>
                <button type="submit" disabled={saving} className="h-10 rounded-lg bg-[#0D9488] px-4 text-xs font-bold text-white hover:bg-[#0F766E] disabled:opacity-50 inline-flex items-center gap-1.5">
                  {saving && <Loader2 className="h-3.5 w-3.5 animate-spin" />}
                  <span>Simpan</span>
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Modal Reset Password */}
      {resetTarget && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
          <div className="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
            <div className="flex items-center justify-between pb-3 border-b border-slate-100">
              <h3 className="text-base font-bold text-slate-900">Reset Password: {resetTarget.name}</h3>
              <button type="button" onClick={() => setResetTarget(null)} className="text-slate-400 hover:text-slate-600">
                <X className="h-5 w-5" />
              </button>
            </div>
            <form onSubmit={handleResetPassword} className="mt-4 space-y-3">
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Password Baru *</label>
                <input
                  type="password"
                  required
                  minLength={6}
                  value={newPassword}
                  onChange={(e) => setNewPassword(e.target.value)}
                  className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs focus:border-teal-600 focus:outline-none"
                />
              </div>
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Konfirmasi Password Baru *</label>
                <input
                  type="password"
                  required
                  minLength={6}
                  value={confirmPassword}
                  onChange={(e) => setConfirmPassword(e.target.value)}
                  className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs focus:border-teal-600 focus:outline-none"
                />
              </div>
              <div className="flex justify-end gap-2 pt-3 border-t border-slate-100">
                <button type="button" onClick={() => setResetTarget(null)} className="h-10 rounded-lg border border-slate-200 px-4 text-xs font-semibold text-slate-700">
                  Batal
                </button>
                <button type="submit" disabled={saving} className="h-10 rounded-lg bg-[#0D9488] px-4 text-xs font-bold text-white hover:bg-[#0F766E] disabled:opacity-50 inline-flex items-center gap-1.5">
                  {saving && <Loader2 className="h-3.5 w-3.5 animate-spin" />}
                  <span>Reset Password</span>
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Modal Role Permissions */}
      {roleTarget && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
          <div className="w-full max-w-2xl rounded-2xl bg-white p-6 shadow-xl max-h-[90vh] flex flex-col">
            <div className="flex items-center justify-between pb-3 border-b border-slate-100">
              <h3 className="text-base font-bold text-slate-900">Atur Permission: {roleTarget.display_name}</h3>
              <button type="button" onClick={() => setRoleTarget(null)} className="text-slate-400 hover:text-slate-600">
                <X className="h-5 w-5" />
              </button>
            </div>
            <form onSubmit={handleSaveRolePermissions} className="mt-4 flex-1 overflow-y-auto space-y-4">
              {Object.entries(groupedPermissions).map(([mod, perms]) => (
                <div key={mod} className="rounded-xl border border-slate-200 p-3">
                  <div className="text-xs font-bold uppercase tracking-wider text-slate-500 mb-2">{mod}</div>
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                    {perms.map((p) => (
                      <label key={p.code} className="flex items-center gap-2 text-xs py-1 px-2 hover:bg-slate-50 rounded cursor-pointer">
                        <input
                          type="checkbox"
                          checked={selectedPerms.includes(p.code)}
                          onChange={() =>
                            setSelectedPerms((prev) =>
                              prev.includes(p.code) ? prev.filter((x) => x !== p.code) : [...prev, p.code]
                            )
                          }
                        />
                        <span>{p.name || p.code}</span>
                      </label>
                    ))}
                  </div>
                </div>
              ))}
              <div className="flex justify-end gap-2 pt-3 border-t border-slate-100">
                <button type="button" onClick={() => setRoleTarget(null)} className="h-10 rounded-lg border border-slate-200 px-4 text-xs font-semibold text-slate-700">
                  Batal
                </button>
                <button type="submit" disabled={saving} className="h-10 rounded-lg bg-[#0D9488] px-4 text-xs font-bold text-white hover:bg-[#0F766E] disabled:opacity-50 inline-flex items-center gap-1.5">
                  {saving && <Loader2 className="h-3.5 w-3.5 animate-spin" />}
                  <span>Simpan Permission</span>
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
