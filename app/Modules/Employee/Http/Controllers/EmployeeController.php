<?php

namespace App\Modules\Employee\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Modules\Employee\Application\Services\EmployeeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmployeeController extends Controller
{
    public function __construct(
        protected EmployeeService $employeeService,
        protected TenantContext $tenantContext
    ) {}

    public function index(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $employees = $this->employeeService->list(
            $tenantId,
            $request->query('search'),
            $request->query('status'),
            $request->query('role')
        );

        return ApiResponse::success($employees, 'Daftar karyawan berhasil diambil.');
    }

    public function show(int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $employee = $this->employeeService->show($tenantId, $id);

        return ApiResponse::success($employee, 'Detail karyawan berhasil diambil.');
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', 'in:owner,admin,supervisor,cashier'],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['integer', 'min:1'],
            'warehouse_ids' => ['nullable', 'array'],
            'warehouse_ids.*' => ['integer', 'min:1'],
        ]);

        $tenantId = (int) $this->tenantContext->getTenantId();
        $employee = $this->employeeService->create($tenantId, $request->user('sanctum'), $validated);

        return ApiResponse::success($employee, 'Karyawan berhasil ditambahkan.', 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:32'],
            'role' => ['sometimes', 'in:owner,admin,supervisor,cashier'],
        ]);

        $tenantId = (int) $this->tenantContext->getTenantId();
        $employee = $this->employeeService->update($tenantId, $id, $request->user('sanctum'), $validated);

        return ApiResponse::success($employee, 'Data karyawan berhasil diperbarui.');
    }

    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:active,inactive'],
        ]);

        $tenantId = (int) $this->tenantContext->getTenantId();
        $employee = $this->employeeService->setStatus($tenantId, $id, $request->user('sanctum'), $validated['status']);

        return ApiResponse::success($employee, 'Status karyawan berhasil diperbarui.');
    }

    public function updateRole(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'role' => ['required', 'in:owner,admin,supervisor,cashier'],
        ]);

        $tenantId = (int) $this->tenantContext->getTenantId();
        $employee = $this->employeeService->update($tenantId, $id, $request->user('sanctum'), ['role' => $validated['role']]);

        return ApiResponse::success($employee, 'Role karyawan berhasil diperbarui.');
    }

    public function resetPassword(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->employeeService->resetPassword($tenantId, $id, $request->user('sanctum'), $validated['password']);

        return ApiResponse::success(null, 'Kata sandi karyawan berhasil direset dan sesi lama telah dicabut.');
    }

    public function showRole(int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();

        return ApiResponse::success($this->employeeService->showRole($tenantId, $id), 'Detail role berhasil diambil.');
    }

    public function syncRolePermissionsById(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', 'max:100'],
        ]);

        $tenantId = (int) $this->tenantContext->getTenantId();
        $result = $this->employeeService->syncTenantRolePermissionsById(
            $tenantId,
            $id,
            $request->user('sanctum'),
            $validated['permissions']
        );

        return ApiResponse::success($result, 'Permission role berhasil diperbarui.');
    }

    public function activate(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $employee = $this->employeeService->setStatus($tenantId, $id, $request->user('sanctum'), 'active');

        return ApiResponse::success($employee, 'Karyawan berhasil diaktifkan.');
    }

    public function deactivate(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $employee = $this->employeeService->setStatus($tenantId, $id, $request->user('sanctum'), 'inactive');

        return ApiResponse::success($employee, 'Karyawan berhasil dinonaktifkan.');
    }

    public function syncBranches(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'branch_ids' => ['present', 'array'],
            'branch_ids.*' => ['integer', 'min:1'],
        ]);

        $tenantId = (int) $this->tenantContext->getTenantId();
        $employee = $this->employeeService->syncBranchAccess($tenantId, $id, $request->user('sanctum'), $validated['branch_ids']);

        return ApiResponse::success($employee, 'Hak akses cabang karyawan berhasil diperbarui.');
    }

    public function syncWarehouses(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'warehouse_ids' => ['present', 'array'],
            'warehouse_ids.*' => ['integer', 'min:1'],
        ]);

        $tenantId = (int) $this->tenantContext->getTenantId();
        $employee = $this->employeeService->syncWarehouseAccess($tenantId, $id, $request->user('sanctum'), $validated['warehouse_ids']);

        return ApiResponse::success($employee, 'Hak akses gudang karyawan berhasil diperbarui.');
    }

    public function roles(): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();

        return ApiResponse::success($this->employeeService->listRoles($tenantId), 'Daftar role dan permission berhasil diambil.');
    }

    public function permissions(): JsonResponse
    {
        return ApiResponse::success($this->employeeService->listPermissions(), 'Daftar permission sistem berhasil diambil.');
    }

    public function syncRolePermissions(Request $request, string $roleName): JsonResponse
    {
        $validated = $request->validate([
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', 'max:100'],
        ]);

        $tenantId = (int) $this->tenantContext->getTenantId();
        $result = $this->employeeService->syncTenantRolePermissions(
            $tenantId,
            $roleName,
            $request->user('sanctum'),
            $validated['permissions']
        );

        return ApiResponse::success($result, 'Permission role berhasil diperbarui.');
    }
}
