import React from 'react';
import { Building2, Store } from 'lucide-react';
import type {
  OperationalBranchSummary,
  OperationalTenantSummary,
} from '../../services/auth/authService';

interface TenantBranchSelectorProps {
  tenants: OperationalTenantSummary[];
  activeTenantId?: number | null;
  branches: OperationalBranchSummary[];
  activeBranchId?: number | null;
  disabled?: boolean;
  onSelectTenant: (tenantId: number) => void;
  onSelectBranch: (branchId: number) => void;
}

export const TenantBranchSelector: React.FC<TenantBranchSelectorProps> = ({
  tenants,
  activeTenantId,
  branches,
  activeBranchId,
  disabled = false,
  onSelectTenant,
  onSelectBranch,
}) => {
  if (tenants.length <= 1 && branches.length <= 1) {
    return null;
  }

  return (
    <div className="flex flex-wrap items-center gap-2">
      {tenants.length > 1 && (
        <label className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700">
          <Building2 className="h-3.5 w-3.5 text-teal-600" />
          <select
            aria-label="Pilih Usaha Aktif"
            disabled={disabled}
            value={activeTenantId ?? ''}
            onChange={(e) => onSelectTenant(Number(e.target.value))}
            className="bg-transparent text-xs font-semibold text-slate-800 focus:outline-none"
          >
            {tenants.map((t) => (
              <option key={t.id} value={t.id}>
                {t.name} ({t.role})
              </option>
            ))}
          </select>
        </label>
      )}

      {branches.length > 1 && (
        <label className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700">
          <Store className="h-3.5 w-3.5 text-teal-600" />
          <select
            aria-label="Pilih Cabang Aktif"
            disabled={disabled}
            value={activeBranchId ?? ''}
            onChange={(e) => onSelectBranch(Number(e.target.value))}
            className="bg-transparent text-xs font-semibold text-slate-800 focus:outline-none"
          >
            {branches.map((b) => (
              <option key={b.id} value={b.id}>
                {b.name}
              </option>
            ))}
          </select>
        </label>
      )}
    </div>
  );
};
