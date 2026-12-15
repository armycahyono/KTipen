<?php

namespace App\Modules\Branch\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Modules\Branch\Application\Services\WarehouseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WarehouseController extends Controller
{
    public function __construct(
        protected WarehouseService $warehouseService,
        protected TenantContext $tenantContext
    ) {}

    public function index(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $branchId = $request->filled('branch_id') ? (int) $request->query('branch_id') : null;
        $warehouses = $this->warehouseService->list(
            $tenantId,
            $request->user('sanctum'),
            $request->query('status'),
            $branchId,
            $request->query('search')
        );

        return ApiResponse::success($warehouses, 'Daftar gudang berhasil diambil.');
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $warehouse = $this->warehouseService->show($tenantId, $id, $request->user('sanctum'));

        return ApiResponse::success($warehouse, 'Detail gudang berhasil diambil.');
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['nullable', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:150'],
            'type' => ['nullable', 'in:central,branch'],
            'address' => ['nullable', 'string', 'max:500'],
            'is_default' => ['sometimes', 'boolean'],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['integer', 'min:1'],
        ]);

        $tenantId = (int) $this->tenantContext->getTenantId();
        $warehouse = $this->warehouseService->create($tenantId, $request->user('sanctum'), $validated);

        return ApiResponse::success($warehouse, 'Gudang berhasil ditambahkan.', 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'type' => ['sometimes', 'in:central,branch'],
            'address' => ['nullable', 'string', 'max:500'],
            'is_default' => ['sometimes', 'boolean'],
        ]);

        $tenantId = (int) $this->tenantContext->getTenantId();
        $warehouse = $this->warehouseService->update($tenantId, $id, $request->user('sanctum'), $validated);

        return ApiResponse::success($warehouse, 'Data gudang berhasil diperbarui.');
    }

    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:active,inactive'],
        ]);

        $tenantId = (int) $this->tenantContext->getTenantId();
        $warehouse = $this->warehouseService->setStatus($tenantId, $id, $request->user('sanctum'), $validated['status']);

        return ApiResponse::success($warehouse, 'Status gudang berhasil diperbarui.');
    }

    public function branches(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $detail = $this->warehouseService->show($tenantId, $id, $request->user('sanctum'));

        return ApiResponse::success($detail['branches'], 'Daftar cabang yang dilayani gudang berhasil diambil.');
    }

    public function syncBranches(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'branch_ids' => ['present', 'array'],
            'branch_ids.*' => ['integer', 'min:1'],
        ]);

        $tenantId = (int) $this->tenantContext->getTenantId();
        $warehouse = $this->warehouseService->syncBranches(
            $tenantId,
            $id,
            $request->user('sanctum'),
            $validated['branch_ids']
        );

        return ApiResponse::success($warehouse, 'Relasi cabang gudang berhasil diperbarui.');
    }

    public function activate(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $warehouse = $this->warehouseService->setStatus($tenantId, $id, $request->user('sanctum'), 'active');

        return ApiResponse::success($warehouse, 'Gudang berhasil diaktifkan.');
    }

    public function deactivate(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $warehouse = $this->warehouseService->setStatus($tenantId, $id, $request->user('sanctum'), 'inactive');

        return ApiResponse::success($warehouse, 'Gudang berhasil dinonaktifkan.');
    }

    public function setDefault(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $warehouse = $this->warehouseService->setDefault($tenantId, $id, $request->user('sanctum'));

        return ApiResponse::success($warehouse, 'Gudang utama berhasil diperbarui.');
    }
}
