import React, { useEffect, useState } from 'react';
import { Building2, Shield, Users, Warehouse, Star, CheckCircle2, XCircle, Search } from 'lucide-react';
import {
  organizationService,
  type BranchItem,
  type EmployeeItem,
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
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const loadAll = async (q = '') => {
    setLoading(true);
    setError(null);
    try {
      const [b, w, e, r] = await Promise.all([
        organizationService.listBranches(q ? { search: q } : undefined),
        organizationService.listWarehouses(q ? { search: q } : undefined),
        organizationService.listEmployees(q ? { search: q } : undefined),
        organizationService.listRoles(),
      ]);
      setBranches(b);
      setWarehouses(w);
      setEmployees(e);
      setRoles(r);
    } catch (err: any) {
      setError(err?.message || 'Gagal memuat data organisasi.');
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    void loadAll(search);
  }, [search]);

  const handleToggleBranchStatus = async (b: BranchItem) => {
    try {
      await organizationService.setBranchStatus(b.id, b.status === 'active' ? 'inactive' : 'active');
      await loadAll(search);
    } catch (err: any) {
      setError(err?.message || 'Gagal mengubah status cabang.');
    }
  };

  const handleToggleWarehouseStatus = async (w: WarehouseItem) => {
    try {
      await organizationService.setWarehouseStatus(w.id, w.status === 'active' ? 'inactive' : 'active');
      await loadAll(search);
    } catch (err: any) {
      setError(err?.message || 'Gagal mengubah status gudang.');
    }
  };

  const handleToggleEmployeeStatus = async (e: EmployeeItem) => {
    try {
      await organizationService.setEmployeeStatus(e.id, e.membership_status === 'active' ? 'inactive' : 'active');
      await loadAll(search);
    } catch (err: any) {
      setError(err?.message || 'Gagal mengubah status karyawan.');
    }
  };

  const tabs: Array<{ id: OrgTab; label: string; count: number; icon: React.ReactNode }> = [
    { id: 'branches', label: 'Cabang', count: branches.length, icon: <Building2 className="h-4 w-4" /> },
    { id: 'warehouses', label: 'Gudang', count: warehouses.length, icon: <Warehouse className="h-4 w-4" /> },
    { id: 'employees', label: 'Karyawan', count: employees.length, icon: <Users className="h-4 w-4" /> },
    { id: 'roles', label: 'Role & Permission', count: roles.length, icon: <Shield className="h-4 w-4" /> },
  ];

  return (
    <div className="space-y-4">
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
                className={`inline-flex h-10 items-center gap-1.5 rounded-md px-3 text-xs font-semibold transition ${
                  activeTab === tab.id ? 'bg-teal-600 text-white' : 'text-slate-600 hover:bg-slate-100'
                }`}
              >
                {tab.icon}
                <span>{tab.label}</span>
                <span className="tabular-nums opacity-80">({tab.count})</span>
              </button>
            ))}
          </div>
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
                  <div className="flex items-center gap-2">
                    <span
                      className={`inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium ${
                        b.status === 'active' ? 'bg-teal-50 text-teal-700' : 'bg-slate-100 text-slate-500'
                      }`}
                    >
                      {b.status === 'active' ? <CheckCircle2 className="h-3 w-3" /> : <XCircle className="h-3 w-3" />}
                      {b.status === 'active' ? 'Aktif' : 'Nonaktif'}
                    </span>
                    {!b.is_default && (
                      <button
                        type="button"
                        onClick={() => void handleToggleBranchStatus(b)}
                        className="h-10 rounded-lg border border-slate-200 px-3 text-xs font-medium text-slate-700 hover:bg-slate-50"
                      >
                        {b.status === 'active' ? 'Nonaktifkan' : 'Aktifkan'}
                      </button>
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
                  <div className="flex items-center gap-2">
                    <span className="text-xs font-medium uppercase text-slate-500">{w.type}</span>
                    {!w.is_default && (
                      <button
                        type="button"
                        onClick={() => void handleToggleWarehouseStatus(w)}
                        className="h-10 rounded-lg border border-slate-200 px-3 text-xs font-medium text-slate-700 hover:bg-slate-50"
                      >
                        {w.status === 'active' ? 'Nonaktifkan' : 'Aktifkan'}
                      </button>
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
                  <div className="flex items-center gap-2">
                    <span
                      className={`rounded-full px-2.5 py-0.5 text-xs font-medium ${
                        e.membership_status === 'active'
                          ? 'bg-teal-50 text-teal-700'
                          : 'bg-slate-100 text-slate-500'
                      }`}
                    >
                      {e.membership_status === 'active' ? 'Aktif' : 'Nonaktif'}
                    </span>
                    {e.role !== 'owner' && (
                      <button
                        type="button"
                        onClick={() => void handleToggleEmployeeStatus(e)}
                        className="h-10 rounded-lg border border-slate-200 px-3 text-xs font-medium text-slate-700 hover:bg-slate-50"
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
                <div key={r.id} className="px-4 py-3">
                  <div className="flex items-center justify-between">
                    <div className="flex items-center gap-2">
                      <span className="text-sm font-semibold text-slate-900">{r.display_name}</span>
                      <span className="rounded bg-slate-100 px-1.5 py-0.5 text-xs font-medium text-slate-600">
                        {r.name}
                      </span>
                    </div>
                    <span className="text-xs font-medium tabular-nums text-teal-700">
                      {r.permissions.length} permission
                    </span>
                  </div>
                  {r.description && <p className="mt-0.5 text-xs text-slate-500">{r.description}</p>}
                </div>
              ))}
            </div>
          )}
        </div>
      )}
    </div>
  );
};
