<?php

namespace App\Modules\Branch\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Modules\Branch\Application\Services\BranchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BranchController extends Controller
{
    public function __construct(
        protected BranchService $branchService,
        protected TenantContext $tenantContext
    ) {}

    public function index(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $branches = $this->branchService->list(
            $tenantId,
            $request->user('sanctum'),
            $request->query('status'),
            $request->query('search')
        );

        return ApiResponse::success($branches, 'Daftar cabang berhasil diambil.');
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $branch = $this->branchService->show($tenantId, $id, $request->user('sanctum'));

        return ApiResponse::success($branch, 'Detail cabang berhasil diambil.');
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['nullable', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:32'],
            'is_default' => ['sometimes', 'boolean'],
            'settings' => ['nullable', 'array'],
            'warehouse_ids' => ['nullable', 'array'],
            'warehouse_ids.*' => ['integer', 'min:1'],
            'default_warehouse_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $tenantId = (int) $this->tenantContext->getTenantId();
        $branch = $this->branchService->create($tenantId, $request->user('sanctum'), $validated);

        return ApiResponse::success($branch, 'Cabang berhasil ditambahkan.', 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:32'],
            'is_default' => ['sometimes', 'boolean'],
            'settings' => ['nullable', 'array'],
        ]);

        $tenantId = (int) $this->tenantContext->getTenantId();
        $branch = $this->branchService->update($tenantId, $id, $request->user('sanctum'), $validated);

        return ApiResponse::success($branch, 'Data cabang berhasil diperbarui.');
    }

    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:active,inactive'],
        ]);

        $tenantId = (int) $this->tenantContext->getTenantId();
        $branch = $this->branchService->setStatus($tenantId, $id, $request->user('sanctum'), $validated['status']);

        return ApiResponse::success($branch, 'Status cabang berhasil diperbarui.');
    }

    public function warehouses(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $detail = $this->branchService->show($tenantId, $id, $request->user('sanctum'));

        return ApiResponse::success($detail['warehouses'], 'Daftar gudang yang melayani cabang berhasil diambil.');
    }

    public function activate(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $branch = $this->branchService->setStatus($tenantId, $id, $request->user('sanctum'), 'active');

        return ApiResponse::success($branch, 'Cabang berhasil diaktifkan.');
    }

    public function deactivate(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $branch = $this->branchService->setStatus($tenantId, $id, $request->user('sanctum'), 'inactive');

        return ApiResponse::success($branch, 'Cabang berhasil dinonaktifkan.');
    }

    public function setDefault(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $branch = $this->branchService->setDefault($tenantId, $id, $request->user('sanctum'));

        return ApiResponse::success($branch, 'Cabang utama berhasil diperbarui.');
    }

    public function syncWarehouses(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'warehouse_ids' => ['required', 'array', 'min:1'],
            'warehouse_ids.*' => ['integer', 'min:1'],
            'default_warehouse_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $tenantId = (int) $this->tenantContext->getTenantId();
        $branch = $this->branchService->syncWarehouses(
            $tenantId,
            $id,
            $request->user('sanctum'),
            $validated['warehouse_ids'],
            isset($validated['default_warehouse_id']) ? (int) $validated['default_warehouse_id'] : null
        );

        return ApiResponse::success($branch, 'Relasi gudang cabang berhasil diperbarui.');
    }
}
