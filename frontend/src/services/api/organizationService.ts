import { apiClient } from './apiClient';

export interface BranchItem {
  id: number;
  code: string;
  name: string;
  address?: string | null;
  phone?: string | null;
  status: 'active' | 'inactive';
  is_default: boolean;
  employees_count?: number;
  default_warehouse?: { id: number; code: string; name: string; type: string } | null;
  warehouses?: Array<{ id: number; code: string; name: string; type: string; status: string; is_default: boolean }>;
}

export interface WarehouseItem {
  id: number;
  code: string;
  name: string;
  type: 'central' | 'branch';
  address?: string | null;
  status: 'active' | 'inactive';
  is_default: boolean;
  is_shared: boolean;
  branches?: Array<{ id: number; code: string; name: string; status: string; is_default_for_branch: boolean }>;
}

export interface EmployeeItem {
  id: number;
  name: string;
  email: string;
  phone?: string | null;
  role: 'owner' | 'admin' | 'supervisor' | 'cashier';
  membership_status: 'active' | 'inactive' | 'suspended';
  branches: Array<{ id: number; code: string; name: string; status: string }>;
  warehouses: Array<{ id: number; code: string; name: string; type: string; status: string }>;
  permissions?: string[];
}

export interface RoleItem {
  id: number;
  name: string;
  display_name: string;
  description?: string | null;
  is_customized: boolean;
  permissions: string[];
}

export interface PermissionItem {
  id: number;
  code: string;
  name: string;
  module: string;
  description?: string | null;
}

export const organizationService = {
  // Branches (Section K)
  async listBranches(params?: { status?: string; search?: string }): Promise<BranchItem[]> {
    const res: any = await apiClient.get('/branches', { params });
    return res?.data ?? [];
  },
  async getBranch(id: number): Promise<BranchItem> {
    const res: any = await apiClient.get(`/branches/${id}`);
    return res?.data;
  },
  async createBranch(payload: {
    name: string;
    code?: string;
    address?: string;
    phone?: string;
    is_default?: boolean;
    warehouse_ids?: number[];
    default_warehouse_id?: number;
  }): Promise<BranchItem> {
    const res: any = await apiClient.post('/branches', payload);
    return res?.data;
  },
  async updateBranch(id: number, payload: Partial<BranchItem>): Promise<BranchItem> {
    const res: any = await apiClient.put(`/branches/${id}`, payload);
    return res?.data;
  },
  async setBranchStatus(id: number, status: 'active' | 'inactive'): Promise<BranchItem> {
    const res: any = await apiClient.patch(`/branches/${id}/status`, { status });
    return res?.data;
  },
  async setDefaultBranch(id: number): Promise<BranchItem> {
    const res: any = await apiClient.patch(`/branches/${id}/default`);
    return res?.data;
  },
  async getBranchWarehouses(id: number) {
    const res: any = await apiClient.get(`/branches/${id}/warehouses`);
    return res?.data ?? [];
  },
  async syncBranchWarehouses(id: number, warehouseIds: number[], defaultWarehouseId?: number): Promise<BranchItem> {
    const res: any = await apiClient.put(`/branches/${id}/warehouses`, {
      warehouse_ids: warehouseIds,
      default_warehouse_id: defaultWarehouseId,
    });
    return res?.data;
  },

  // Warehouses (Section K)
  async listWarehouses(params?: { status?: string; branch_id?: number; search?: string }): Promise<WarehouseItem[]> {
    const res: any = await apiClient.get('/warehouses', { params });
    return res?.data ?? [];
  },
  async getWarehouse(id: number): Promise<WarehouseItem> {
    const res: any = await apiClient.get(`/warehouses/${id}`);
    return res?.data;
  },
  async createWarehouse(payload: {
    name: string;
    code?: string;
    type?: 'central' | 'branch';
    address?: string;
    is_default?: boolean;
    branch_ids?: number[];
  }): Promise<WarehouseItem> {
    const res: any = await apiClient.post('/warehouses', payload);
    return res?.data;
  },
  async updateWarehouse(id: number, payload: Partial<WarehouseItem>): Promise<WarehouseItem> {
    const res: any = await apiClient.put(`/warehouses/${id}`, payload);
    return res?.data;
  },
  async setWarehouseStatus(id: number, status: 'active' | 'inactive'): Promise<WarehouseItem> {
    const res: any = await apiClient.patch(`/warehouses/${id}/status`, { status });
    return res?.data;
  },
  async setDefaultWarehouse(id: number): Promise<WarehouseItem> {
    const res: any = await apiClient.patch(`/warehouses/${id}/default`);
    return res?.data;
  },
  async getWarehouseBranches(id: number) {
    const res: any = await apiClient.get(`/warehouses/${id}/branches`);
    return res?.data ?? [];
  },
  async syncWarehouseBranches(id: number, branchIds: number[]): Promise<WarehouseItem> {
    const res: any = await apiClient.put(`/warehouses/${id}/branches`, { branch_ids: branchIds });
    return res?.data;
  },

  // Employees (Section K)
  async listEmployees(params?: { search?: string; status?: string; role?: string }): Promise<EmployeeItem[]> {
    const res: any = await apiClient.get('/employees', { params });
    return res?.data ?? [];
  },
  async getEmployee(id: number): Promise<EmployeeItem> {
    const res: any = await apiClient.get(`/employees/${id}`);
    return res?.data;
  },
  async createEmployee(payload: {
    name: string;
    email: string;
    phone?: string;
    password: string;
    role: 'owner' | 'admin' | 'supervisor' | 'cashier';
    branch_ids?: number[];
    warehouse_ids?: number[];
  }): Promise<EmployeeItem> {
    const res: any = await apiClient.post('/employees', payload);
    return res?.data;
  },
  async updateEmployee(id: number, payload: { name?: string; phone?: string }): Promise<EmployeeItem> {
    const res: any = await apiClient.put(`/employees/${id}`, payload);
    return res?.data;
  },
  async setEmployeeStatus(id: number, status: 'active' | 'inactive'): Promise<EmployeeItem> {
    const res: any = await apiClient.patch(`/employees/${id}/status`, { status });
    return res?.data;
  },
  async setEmployeeRole(id: number, role: 'owner' | 'admin' | 'supervisor' | 'cashier'): Promise<EmployeeItem> {
    const res: any = await apiClient.patch(`/employees/${id}/role`, { role });
    return res?.data;
  },
  async syncEmployeeBranches(id: number, branchIds: number[]): Promise<EmployeeItem> {
    const res: any = await apiClient.put(`/employees/${id}/branches`, { branch_ids: branchIds });
    return res?.data;
  },
  async syncEmployeeWarehouses(id: number, warehouseIds: number[]): Promise<EmployeeItem> {
    const res: any = await apiClient.put(`/employees/${id}/warehouses`, { warehouse_ids: warehouseIds });
    return res?.data;
  },
  async resetEmployeePassword(id: number, password: string, passwordConfirmation: string): Promise<void> {
    await apiClient.post(`/employees/${id}/reset-password`, {
      password,
      password_confirmation: passwordConfirmation,
    });
  },

  // Roles & Permissions (Section K)
  async listRoles(): Promise<RoleItem[]> {
    const res: any = await apiClient.get('/roles');
    return res?.data ?? [];
  },
  async getRole(id: number): Promise<RoleItem> {
    const res: any = await apiClient.get(`/roles/${id}`);
    return res?.data;
  },
  async listPermissions(): Promise<PermissionItem[]> {
    const res: any = await apiClient.get('/permissions');
    return res?.data ?? [];
  },
  async syncRolePermissions(roleId: number, permissions: string[]): Promise<{ role: string; permissions: string[] }> {
    const res: any = await apiClient.put(`/roles/${roleId}/permissions`, { permissions });
    return res?.data;
  },
};
