<?php

namespace App\Modules\Catalog\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Core\Authorization\PermissionService;
use App\Modules\Catalog\Application\Services\ProductService;
use App\Modules\Catalog\Http\Controllers\Concerns\AuthorizesCatalog;
use App\Modules\Inventory\Application\Services\StockLedgerService;
use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class ProductController extends Controller
{
    use AuthorizesCatalog;

    public function __construct(
        protected ProductService $productService,
        protected TenantEntitlementService $entitlements,
        protected TenantContext $tenantContext
    ) {}

    public function index(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeCatalog($request, $tenantId, ['products.view', 'products.manage', 'catalog.view', 'catalog.manage']);

        $products = $this->productService->list($tenantId, [
            'search' => $request->query('search', $request->query('q')),
            'category_id' => $request->query('category_id'),
            'status' => $request->query('status', 'all'),
            'product_type' => $request->query('product_type'),
            'sort_by' => $request->query('sort_by', 'product_name'),
            'sort_dir' => $request->query('sort_dir', 'asc'),
            'per_page' => $request->query('per_page', 20),
        ]);

        $quotas = $this->entitlements->getQuotasSummary($tenantId);

        return ApiResponse::success([
            'items' => $products->items(),
            'pagination' => [
                'current_page' => $products->currentPage(),
                'last_page' => $products->lastPage(),
                'per_page' => $products->perPage(),
                'total' => $products->total(),
            ],
            'capacity' => $quotas['products'] ?? null,
        ], 'Daftar produk berhasil diambil.');
    }

    public function search(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeCatalog($request, $tenantId, ['products.view', 'products.manage', 'catalog.view', 'catalog.manage']);

        $term = (string) $request->query('q', $request->query('search', ''));
        $items = $this->productService->search($tenantId, $term, [
            'category_id' => $request->query('category_id'),
            'limit' => $request->query('limit', 20),
            'active_only' => $request->boolean('include_inactive') ? false : true,
        ]);

        return ApiResponse::success($items, 'Pencarian produk berhasil.');
    }

    public function lookupBarcode(Request $request, string $barcode): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeCatalog($request, $tenantId, ['products.view', 'products.manage', 'catalog.view', 'catalog.manage']);

        $found = $this->productService->findByBarcode($tenantId, $barcode);

        if (!$found) {
            return ApiResponse::error(
                title: 'Produk Tidak Ditemukan',
                message: "Barcode atau SKU '{$barcode}' tidak ditemukan pada katalog aktif.",
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_PRODUCT_NOT_FOUND'
            );
        }

        return ApiResponse::success($found, 'Produk berhasil ditemukan.');
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeCatalog($request, $tenantId, ['products.view', 'products.manage', 'catalog.view', 'catalog.manage']);

        $product = $this->productService->findOrFail($tenantId, $id);

        return ApiResponse::success($product, 'Detail produk berhasil diambil.');
    }

    public function store(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeCatalog($request, $tenantId, ['products.create', 'products.manage', 'catalog.manage']);

        $validated = $request->validate([
            'product_name' => ['required', 'string', 'max:180'],
            'product_code' => ['nullable', 'string', 'max:64'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'base_unit_id' => ['nullable', 'integer', 'min:1'],
            'product_type' => ['nullable', 'in:goods,service'],
            'track_inventory' => ['sometimes', 'boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
            'sku' => ['nullable', 'string', 'max:80'],
            'variant_name' => ['nullable', 'string', 'max:180'],
            'barcode' => ['nullable', 'string', 'max:100'],
            'selling_price' => ['required', 'numeric', 'min:0'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'min_stock_qty' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'variants' => ['nullable', 'array'],
            'variants.*.variant_name' => ['required_with:variants', 'string', 'max:180'],
            'variants.*.sku' => ['nullable', 'string', 'max:80'],
            'variants.*.barcode' => ['nullable', 'string', 'max:100'],
            'variants.*.selling_price' => ['required_with:variants', 'numeric', 'min:0'],
            'variants.*.cost_price' => ['nullable', 'numeric', 'min:0'],
            'variants.*.min_stock_qty' => ['nullable', 'numeric', 'min:0'],
            'variants.*.is_active' => ['sometimes', 'boolean'],
            'unit_conversions' => ['nullable', 'array'],
            'unit_conversions.*.unit_id' => ['required_with:unit_conversions', 'integer', 'min:1'],
            'unit_conversions.*.conversion_factor' => ['required_with:unit_conversions', 'numeric', 'gt:0'],
            'unit_conversions.*.selling_price' => ['nullable', 'numeric', 'min:0'],
            'opening_stock_qty' => ['nullable', 'numeric', 'min:0'],
            'opening_stock_warehouse_id' => ['nullable', 'integer', 'min:1'],
            'opening_stock_cost' => ['nullable', 'numeric', 'min:0'],
        ]);

        $product = $this->productService->create(
            tenantId: $tenantId,
            data: $validated,
            image: $request->file('image')
        );

        $openingQty = (float) ($validated['opening_stock_qty'] ?? 0);
        if ($openingQty > 0 && $product->product_type === 'goods' && $product->track_inventory) {
            $user = $request->user('sanctum') ?? $request->user();
            $ctx = app(PermissionService::class)->resolveAccessContext((int) $user->id, $tenantId);
            $canStockIn = $ctx->isOwner || $ctx->hasPermission('inventory.stock_in') || $ctx->hasPermission('inventory.manage');

            $allowedWarehouseIds = [];
            if ($canStockIn) {
                if ($ctx->isOwner) {
                    $allowedWarehouseIds = DB::connection('operational')
                        ->table('warehouses')
                        ->where('tenant_id', $tenantId)
                        ->where('status', 'active')
                        ->pluck('id')
                        ->map(fn ($id) => (int) $id)
                        ->all();
                } else {
                    $allowedWarehouseIds = DB::connection('operational')
                        ->table('user_warehouse_access as uwa')
                        ->join('warehouses as w', 'w.id', '=', 'uwa.warehouse_id')
                        ->where('uwa.tenant_id', $tenantId)
                        ->where('uwa.user_id', (int) $user->id)
                        ->where('w.tenant_id', $tenantId)
                        ->where('w.status', 'active')
                        ->pluck('uwa.warehouse_id')
                        ->map(fn ($id) => (int) $id)
                        ->all();
                }
            }

            $requestedWhId = !empty($validated['opening_stock_warehouse_id'])
                ? (int) $validated['opening_stock_warehouse_id']
                : null;

            $targetWhId = null;
            if ($requestedWhId !== null && in_array($requestedWhId, $allowedWarehouseIds, true)) {
                $targetWhId = $requestedWhId;
            } elseif (!empty($allowedWarehouseIds)) {
                $targetWhId = (int) (DB::connection('operational')
                    ->table('warehouses')
                    ->where('tenant_id', $tenantId)
                    ->whereIn('id', $allowedWarehouseIds)
                    ->where('status', 'active')
                    ->orderByDesc('is_default')
                    ->orderBy('id')
                    ->value('id') ?? $allowedWarehouseIds[0]);
            }

            if ($targetWhId !== null) {
                $defaultVariant = $product->variants->firstWhere('is_default', true) ?? $product->variants->first();
                if ($defaultVariant) {
                    app(StockLedgerService::class)->recordOpeningStock(
                        tenantId: $tenantId,
                        warehouseId: $targetWhId,
                        productId: (int) $product->id,
                        variantId: (int) $defaultVariant->id,
                        quantity: $openingQty,
                        unitCost: (float) ($validated['opening_stock_cost'] ?? $validated['cost_price'] ?? 0),
                        unitId: $product->base_unit_id ? (int) $product->base_unit_id : null,
                        branchId: $request->header('X-Branch-Id') ? (int) $request->header('X-Branch-Id') : null,
                        userId: (int) $user->id,
                        notes: 'Stok awal saat tambah produk'
                    );
                    $product->setAttribute('total_stock', number_format($openingQty, 4, '.', ''));
                }
            }
        }

        return ApiResponse::success($product, 'Produk berhasil ditambahkan.', 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeCatalog($request, $tenantId, ['products.update', 'products.manage', 'catalog.manage']);

        $validated = $request->validate([
            'product_name' => ['sometimes', 'required', 'string', 'max:180'],
            'product_code' => ['nullable', 'string', 'max:64'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'base_unit_id' => ['nullable', 'integer', 'min:1'],
            'product_type' => ['sometimes', 'in:goods,service'],
            'track_inventory' => ['sometimes', 'boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
            'sku' => ['nullable', 'string', 'max:80'],
            'barcode' => ['nullable', 'string', 'max:100'],
            'selling_price' => ['sometimes', 'numeric', 'min:0'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'min_stock_qty' => ['nullable', 'numeric', 'min:0'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $product = $this->productService->update(
            tenantId: $tenantId,
            productId: $id,
            data: $validated,
            image: $request->file('image')
        );

        return ApiResponse::success($product, 'Produk berhasil diperbarui.');
    }

    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeCatalog($request, $tenantId, ['products.update', 'products.manage', 'catalog.manage']);

        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $product = $this->productService->updateStatus($tenantId, $id, (bool) $validated['is_active']);

        return ApiResponse::success($product, 'Status produk berhasil diperbarui.');
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeCatalog($request, $tenantId, ['products.delete', 'products.manage', 'catalog.manage']);

        $this->productService->delete($tenantId, $id);

        return ApiResponse::success(null, 'Produk berhasil dihapus.');
    }

    public function showImage(Request $request, int $id): Response
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeCatalog($request, $tenantId, ['products.view', 'products.manage', 'catalog.view', 'catalog.manage']);

        $product = $this->productService->findOrFail($tenantId, $id);
        if (!$product->image_path || !Storage::disk('public')->exists($product->image_path)) {
            abort(404, 'Foto produk tidak ditemukan.');
        }

        return Storage::disk('public')->response($product->image_path);
    }

    // =========================================================================
    // VARIANTS
    // =========================================================================

    public function storeVariant(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeCatalog($request, $tenantId, ['products.update', 'products.manage', 'catalog.manage']);

        $validated = $request->validate([
            'variant_name' => ['required', 'string', 'max:180'],
            'sku' => ['nullable', 'string', 'max:80'],
            'base_unit_id' => ['nullable', 'integer', 'min:1'],
            'barcode' => ['nullable', 'string', 'max:100'],
            'selling_price' => ['required', 'numeric', 'min:0'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'min_stock_qty' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $variant = $this->productService->createVariant($tenantId, $id, $validated);

        return ApiResponse::success($variant, 'Varian produk berhasil ditambahkan.', 201);
    }

    public function updateVariant(Request $request, int $id, int $variantId): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeCatalog($request, $tenantId, ['products.update', 'products.manage', 'catalog.manage']);

        $validated = $request->validate([
            'variant_name' => ['sometimes', 'required', 'string', 'max:180'],
            'sku' => ['nullable', 'string', 'max:80'],
            'base_unit_id' => ['nullable', 'integer', 'min:1'],
            'selling_price' => ['sometimes', 'numeric', 'min:0'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'min_stock_qty' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $variant = $this->productService->updateVariant($tenantId, $id, $variantId, $validated);

        return ApiResponse::success($variant, 'Varian produk berhasil diperbarui.');
    }

    public function destroyVariant(Request $request, int $id, int $variantId): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeCatalog($request, $tenantId, ['products.update', 'products.manage', 'catalog.manage']);

        $this->productService->deleteVariant($tenantId, $id, $variantId);

        return ApiResponse::success(null, 'Varian produk berhasil dihapus.');
    }

    // =========================================================================
    // BARCODES
    // =========================================================================

    public function storeBarcode(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeCatalog($request, $tenantId, ['products.update', 'products.manage', 'catalog.manage']);

        $validated = $request->validate([
            'product_variant_id' => ['nullable', 'integer', 'min:1'],
            'unit_id' => ['nullable', 'integer', 'min:1'],
            'barcode' => ['required', 'string', 'max:100'],
            'is_primary' => ['sometimes', 'boolean'],
        ]);

        $barcode = $this->productService->createBarcode($tenantId, $id, $validated);

        return ApiResponse::success($barcode, 'Barcode produk berhasil ditambahkan.', 201);
    }

    public function updateBarcode(Request $request, int $id, int $barcodeId): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeCatalog($request, $tenantId, ['products.update', 'products.manage', 'catalog.manage']);

        $validated = $request->validate([
            'barcode' => ['sometimes', 'required', 'string', 'max:100'],
            'unit_id' => ['nullable', 'integer', 'min:1'],
            'is_primary' => ['sometimes', 'boolean'],
        ]);

        $barcode = $this->productService->updateBarcode($tenantId, $id, $barcodeId, $validated);

        return ApiResponse::success($barcode, 'Barcode produk berhasil diperbarui.');
    }

    public function destroyBarcode(Request $request, int $id, int $barcodeId): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeCatalog($request, $tenantId, ['products.update', 'products.manage', 'catalog.manage']);

        $this->productService->deleteBarcode($tenantId, $id, $barcodeId);

        return ApiResponse::success(null, 'Barcode produk berhasil dihapus.');
    }

    // =========================================================================
    // UNIT CONVERSIONS
    // =========================================================================

    public function indexUnitConversions(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeCatalog($request, $tenantId, ['products.view', 'products.manage', 'catalog.view', 'catalog.manage']);

        $conversions = $this->productService->listUnitConversions($tenantId, $id);

        return ApiResponse::success($conversions, 'Daftar satuan alternatif produk berhasil diambil.');
    }

    public function storeUnitConversion(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeCatalog($request, $tenantId, ['products.update', 'products.manage', 'catalog.manage']);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'min:1'],
            'conversion_factor' => ['required', 'numeric', 'gt:0'],
            'selling_price' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'allow_update' => ['sometimes', 'boolean'],
        ]);

        $conversion = $this->productService->upsertUnitConversion($tenantId, $id, $validated);

        return ApiResponse::success($conversion, 'Satuan alternatif produk berhasil disimpan.', 201);
    }

    public function destroyUnitConversion(Request $request, int $id, int $conversionId): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeCatalog($request, $tenantId, ['products.update', 'products.manage', 'catalog.manage']);

        $this->productService->deleteUnitConversion($tenantId, $id, $conversionId);

        return ApiResponse::success(null, 'Satuan alternatif produk berhasil dihapus.');
    }
}
