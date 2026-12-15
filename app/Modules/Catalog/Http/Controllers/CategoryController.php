<?php

namespace App\Modules\Catalog\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Modules\Catalog\Application\Services\CategoryService;
use App\Modules\Catalog\Http\Controllers\Concerns\AuthorizesCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    use AuthorizesCatalog;

    public function __construct(
        protected CategoryService $categoryService,
        protected TenantContext $tenantContext
    ) {}

    public function index(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeCatalog($request, $tenantId, ['categories.view', 'categories.manage', 'catalog.view', 'catalog.manage']);

        $categories = $this->categoryService->list($tenantId, [
            'search' => $request->query('search', $request->query('q')),
            'status' => $request->query('status', 'all'),
        ]);

        return ApiResponse::success($categories, 'Daftar kategori produk berhasil diambil.');
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeCatalog($request, $tenantId, ['categories.view', 'categories.manage', 'catalog.view', 'catalog.manage']);

        $category = $this->categoryService->findOrFail($tenantId, $id);

        return ApiResponse::success($category, 'Detail kategori produk berhasil diambil.');
    }

    public function store(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeCatalog($request, $tenantId, ['categories.manage', 'catalog.manage']);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:140'],
            'parent_id' => ['nullable', 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:99999'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $category = $this->categoryService->create($tenantId, $validated);

        return ApiResponse::success($category, 'Kategori produk berhasil ditambahkan.', 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeCatalog($request, $tenantId, ['categories.manage', 'catalog.manage']);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:140'],
            'parent_id' => ['nullable', 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:99999'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $category = $this->categoryService->update($tenantId, $id, $validated);

        return ApiResponse::success($category, 'Kategori produk berhasil diperbarui.');
    }

    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeCatalog($request, $tenantId, ['categories.manage', 'catalog.manage']);

        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $category = $this->categoryService->update($tenantId, $id, [
            'is_active' => (bool) $validated['is_active'],
        ]);

        return ApiResponse::success($category, 'Status kategori produk berhasil diperbarui.');
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeCatalog($request, $tenantId, ['categories.manage', 'catalog.manage']);

        $this->categoryService->delete($tenantId, $id);

        return ApiResponse::success(null, 'Kategori produk berhasil dihapus.');
    }
}
