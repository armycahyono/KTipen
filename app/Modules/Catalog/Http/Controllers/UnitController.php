<?php

namespace App\Modules\Catalog\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Modules\Catalog\Application\Services\UnitService;
use App\Modules\Catalog\Http\Controllers\Concerns\AuthorizesCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UnitController extends Controller
{
    use AuthorizesCatalog;

    public function __construct(
        protected UnitService $unitService,
        protected TenantContext $tenantContext
    ) {}

    public function index(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeCatalog($request, $tenantId, ['units.view', 'units.manage', 'catalog.view', 'catalog.manage']);

        $units = $this->unitService->list($tenantId, [
            'search' => $request->query('search', $request->query('q')),
            'status' => $request->query('status', 'all'),
        ]);

        return ApiResponse::success($units, 'Daftar satuan produk berhasil diambil.');
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeCatalog($request, $tenantId, ['units.view', 'units.manage', 'catalog.view', 'catalog.manage']);

        $unit = $this->unitService->findOrFail($tenantId, $id);

        return ApiResponse::success($unit, 'Detail satuan produk berhasil diambil.');
    }

    public function store(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeCatalog($request, $tenantId, ['units.manage', 'catalog.manage']);

        $validated = $request->validate([
            'symbol' => ['required', 'string', 'max:24'],
            'name' => ['required', 'string', 'max:64'],
            'category' => ['nullable', 'string', 'max:32'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $unit = $this->unitService->create($tenantId, $validated);

        return ApiResponse::success($unit, 'Satuan produk berhasil ditambahkan.', 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeCatalog($request, $tenantId, ['units.manage', 'catalog.manage']);

        $validated = $request->validate([
            'symbol' => ['sometimes', 'required', 'string', 'max:24'],
            'name' => ['sometimes', 'required', 'string', 'max:64'],
            'category' => ['nullable', 'string', 'max:32'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $unit = $this->unitService->update($tenantId, $id, $validated);

        return ApiResponse::success($unit, 'Satuan produk berhasil diperbarui.');
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeCatalog($request, $tenantId, ['units.manage', 'catalog.manage']);

        $this->unitService->delete($tenantId, $id);

        return ApiResponse::success(null, 'Satuan produk berhasil dihapus.');
    }
}
