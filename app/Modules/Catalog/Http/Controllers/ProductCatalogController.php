<?php

namespace App\Modules\Catalog\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Models\User;
use App\Modules\Catalog\Application\Services\BarcodeLookupService;
use App\Modules\Catalog\Application\Services\PricingEngineService;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductBarcode;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use App\Modules\Inventory\Application\Services\InventoryService;
use App\Modules\Inventory\Application\Services\MovingAverageCostService;
use App\Modules\Inventory\Domain\Models\InventoryBalance;
use App\Modules\SaaS\Application\Services\TenantAuditLogger;
use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ProductCatalogController
{
    public function __construct(
        protected BarcodeLookupService $barcodeLookup,
        protected PricingEngineService $pricingEngine,
        protected InventoryService $inventoryService,
        protected MovingAverageCostService $macService
    ) {}

    /**
     * Pencarian cepat barcode kasir
     * GET /api/v2/catalog/barcode/{code}
     */
    public function lookupBarcode(Request $request, string $code): JsonResponse
    {
        $tenantId = (int) ($request->user()?->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0) {
            abort(400, 'Tenant tidak teridentifikasi.');
        }
        $branchId = $request->query('branch_id')
            ? (int) $request->query('branch_id')
            : ($request->header('X-Branch-ID') ? (int) $request->header('X-Branch-ID') : null);
        $warehouseId = $request->query('warehouse_id') ? (int) $request->query('warehouse_id') : null;
        $customerId = $request->query('customer_id') ? (int) $request->query('customer_id') : null;

        $product = $this->barcodeLookup->findByBarcode(
            tenantId: $tenantId,
            code: $code,
            branchId: $branchId,
            customerId: $customerId,
            warehouseId: $warehouseId
        );

        if (!$product) {
            return ApiResponse::error(
                title: 'Produk Tidak Ditemukan',
                message: "Barcode atau SKU '{$code}' tidak terdaftar pada katalog aktif.",
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_PRODUCT_NOT_FOUND'
            );
        }

        return ApiResponse::success($product, 'Produk berhasil ditemukan.');
    }

    /**
     * Evaluasi harga jual 7-Tier
     * POST /api/v2/catalog/pricing/resolve
     */
    public function resolvePrice(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_variant_id' => ['required', 'integer'],
            'quantity' => ['nullable', 'numeric', 'min:0.0001'],
            'unit_id' => ['nullable', 'integer'],
            'customer_id' => ['nullable', 'integer'],
            'customer_group_id' => ['nullable', 'integer'],
            'sales_channel_id' => ['nullable', 'integer'],
        ]);

        $tenantId = (int) ($request->user()?->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0) {
            abort(400, 'Tenant tidak teridentifikasi.');
        }
        $branchId = $request->query('branch_id')
            ? (int) $request->query('branch_id')
            : ($request->header('X-Branch-ID') ? (int) $request->header('X-Branch-ID') : null);

        $priceInfo = $this->pricingEngine->resolvePrice(
            tenantId: $tenantId,
            productVariantId: (int) $validated['product_variant_id'],
            quantity: (float) ($validated['quantity'] ?? 1.0),
            unitId: !empty($validated['unit_id']) ? (int) $validated['unit_id'] : null,
            branchId: $branchId,
            customerId: !empty($validated['customer_id']) ? (int) $validated['customer_id'] : null,
            customerGroupId: !empty($validated['customer_group_id']) ? (int) $validated['customer_group_id'] : null,
            salesChannelId: !empty($validated['sales_channel_id']) ? (int) $validated['sales_channel_id'] : null
        );

        return ApiResponse::success($priceInfo, 'Evaluasi harga jual berhasil.');
    }

    /**
     * Daftar katalog produk tenant
     * GET /api/v2/catalog/products
     */
    private function escapeLikeValue(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    private function parseUpdatedSince(?string $raw): ?Carbon
    {
        $trimmed = trim((string) $raw);
        if ($trimmed === '') {
            return null;
        }
        try {
            return Carbon::parse($trimmed);
        } catch (\Throwable) {
            return null;
        }
    }

    public function index(Request $request): JsonResponse
    {
        $tenantId = (int) ($request->user()?->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0) {
            abort(400, 'Tenant tidak teridentifikasi.');
        }
        $rawSearch = trim((string) $request->query('q', ''));
        $search = $rawSearch !== '' ? $this->escapeLikeValue($rawSearch) : '';
        $updatedSince = $this->parseUpdatedSince($request->query('updated_since'));

        // Mode POS kasir: format ter-denormalisasi dengan stok dan harga real-time per cabang
        if ($request->query('mode') === 'pos' || $request->boolean('pos')) {
            $requestedBranch = $request->query('branch_id') ?? $request->header('X-Branch-ID');
            $requestedBranchId = ($requestedBranch !== null && $requestedBranch !== '' && ctype_digit((string) $requestedBranch))
                ? (int) $requestedBranch
                : null;
            $requestedWarehouse = $request->query('warehouse_id');
            $requestedWarehouseId = ($requestedWarehouse !== null && $requestedWarehouse !== '' && ctype_digit((string) $requestedWarehouse))
                ? (int) $requestedWarehouse
                : null;

            [$branch, $warehouse] = $this->resolveTenantBranchAndWarehouse(
                request: $request,
                tenantId: $tenantId,
                branchIdInput: $requestedBranchId,
                warehouseIdInput: $requestedWarehouseId,
                requireWarehouse: false,
                strictExplicitScope: false
            );
            $branchId = (int) ($branch?->id ?? 0);
            $warehouseId = (int) ($warehouse?->id ?? 0);

            $branchPriceListId = $branchId > 0
                ? DB::table('price_list_assignments')
                    ->where('tenant_id', $tenantId)
                    ->where('branch_id', $branchId)
                    ->orderByDesc('priority')
                    ->value('price_list_id')
                : null;

            $assignedRestrictedPriceListIds = DB::table('price_list_assignments')
                ->where('tenant_id', $tenantId)
                ->where(function ($q) {
                    $q->whereNotNull('branch_id')
                        ->orWhereNotNull('customer_id')
                        ->orWhereNotNull('customer_group_id')
                        ->orWhereNotNull('sales_channel_id');
                })
                ->pluck('price_list_id')
                ->toArray();

            $basePriceListId = DB::table('price_lists')
                ->where('tenant_id', $tenantId)
                ->where('is_active', true)
                ->when(!empty($assignedRestrictedPriceListIds), fn ($q) => $q->whereNotIn('id', $assignedRestrictedPriceListIds))
                ->orderBy('id')
                ->value('id');

            $customerId = $request->query('customer_id') ? (int) $request->query('customer_id') : null;

            $query = DB::table('product_variants as pv')
                ->join('products as p', 'pv.product_id', '=', 'p.id')
                ->leftJoin('product_categories as pc', 'p.product_category_id', '=', 'pc.id')
                ->leftJoin('units as u', 'pv.base_unit_id', '=', 'u.id')
                ->leftJoin('product_barcodes as pb', function ($join) {
                    $join->on('pb.product_variant_id', '=', 'pv.id')
                        ->where('pb.is_primary', true);
                })
                ->leftJoin('inventory_balances as ib', function ($join) use ($warehouseId) {
                    $join->on('ib.product_variant_id', '=', 'pv.id')
                        ->where('ib.warehouse_id', '=', $warehouseId);
                })
                ->leftJoin('inventory_cost_balances as icb', function ($join) use ($warehouseId) {
                    $join->on('icb.product_variant_id', '=', 'pv.id')
                        ->where('icb.warehouse_id', '=', $warehouseId);
                })
                ->leftJoin('price_list_items as pli_base', function ($join) use ($basePriceListId) {
                    $join->on('pli_base.product_variant_id', '=', 'pv.id')
                        ->where('pli_base.min_quantity', '<=', 1);
                    if ($basePriceListId) {
                        $join->where('pli_base.price_list_id', '=', $basePriceListId);
                    }
                });

            if ($branchPriceListId && (int) $branchPriceListId !== (int) $basePriceListId) {
                $query->leftJoin('price_list_items as pli_branch', function ($join) use ($branchPriceListId) {
                    $join->on('pli_branch.product_variant_id', '=', 'pv.id')
                        ->where('pli_branch.min_quantity', '<=', 1)
                        ->where('pli_branch.price_list_id', '=', $branchPriceListId);
                });
                $priceExpr = 'COALESCE(pli_branch.unit_price, pli_base.unit_price, 0) as price';
                $hasBranchExpr = 'CASE WHEN pli_branch.id IS NOT NULL THEN 1 ELSE 0 END as has_branch_price';
            } else {
                $priceExpr = 'COALESCE(pli_base.unit_price, 0) as price';
                $hasBranchExpr = '0 as has_branch_price';
            }

            $includeInactive = $request->boolean('include_inactive');
            $query->where('p.tenant_id', $tenantId);
            if (!$includeInactive) {
                $query->where('p.is_active', true)
                    ->where('pv.is_active', true);
            }

            if ($search !== '') {
                $query->where(function ($q) use ($search) {
                    $q->where('p.product_name', 'like', "%{$search}%")
                        ->orWhere('pv.sku', 'like', "%{$search}%")
                        ->orWhere('pb.barcode', 'like', "%{$search}%");
                });
            }

            if ($updatedSince !== null) {
                $query->where(function ($q) use ($updatedSince) {
                    $q->where('p.updated_at', '>=', $updatedSince)
                        ->orWhere('pv.updated_at', '>=', $updatedSince);
                });
            }

            $posLimit = max(1, min(1000, (int) $request->query('per_page', $request->query('limit', 1000))));
            $posPage = $request->filled('page') ? max(1, (int) $request->query('page', 1)) : null;

            $posQuery = $query->select(
                'pv.id as product_variant_id',
                'pv.base_unit_id',
                'p.id as product_id',
                'p.product_name',
                'p.is_active',
                'p.image_url',
                'pv.variant_name',
                'pv.sku',
                DB::raw('COALESCE(pb.barcode, pv.sku) as barcode'),
                DB::raw($priceExpr),
                DB::raw('COALESCE(pli_base.unit_price, 0) as base_price'),
                DB::raw('CASE WHEN icb.last_calculated_at IS NOT NULL OR icb.moving_average_cost > 0 THEN ROUND(icb.moving_average_cost, 2) ELSE NULL END as cost_price'),
                DB::raw($hasBranchExpr),
                DB::raw('COALESCE(ib.available_qty, 0) as stock_available'),
                DB::raw("COALESCE(pc.name, 'Umum') as category"),
                DB::raw("COALESCE(u.unit_name, 'Pcs') as base_unit_name"),
                DB::raw("COALESCE(u.unit_symbol, 'PCS') as base_unit_symbol"),
                DB::raw("COALESCE(u.unit_symbol, 'PCS') as unit_symbol")
            )
            ->orderBy('p.product_name');

            if ($posPage !== null) {
                $posQuery->forPage($posPage, $posLimit);
            } else {
                $posQuery->limit($posLimit);
            }

            $items = $posQuery->get()
                ->unique('product_variant_id')
                ->values();

            $hasMultiUnit = app(\App\Modules\SaaS\Application\Services\TenantEntitlementService::class)
                ->hasFeature($tenantId, 'catalog.multi_unit');

            $conversionsByVariant = collect();
            if ($hasMultiUnit && $items->isNotEmpty()) {
                $variantIds = $items->pluck('product_variant_id')->map(fn ($id) => (int) $id)->all();
                $conversionsByVariant = DB::table('product_unit_conversions as puc')
                    ->join('units as cu', 'cu.id', '=', 'puc.unit_id')
                    ->where('puc.tenant_id', $tenantId)
                    ->whereIn('puc.product_variant_id', $variantIds)
                    ->select(
                        'puc.product_variant_id',
                        'puc.unit_id',
                        'puc.conversion_factor',
                        'cu.unit_name',
                        'cu.unit_symbol'
                    )
                    ->orderBy('puc.conversion_factor')
                    ->get()
                    ->groupBy('product_variant_id');
            }

            $barcodesByVariant = collect();
            if ($items->isNotEmpty()) {
                $variantIds = $items->pluck('product_variant_id')->map(fn ($id) => (int) $id)->all();
                $barcodesByVariant = DB::table('product_barcodes')
                    ->where('tenant_id', $tenantId)
                    ->whereIn('product_variant_id', $variantIds)
                    ->select('product_variant_id', 'barcode', 'unit_id')
                    ->get()
                    ->groupBy('product_variant_id');
            }

            // Batch-resolve seluruh harga varian & multi-unit sekaligus (O(1) query count)
            $pricePairs = [];
            foreach ($items as $item) {
                $vId = (int) $item->product_variant_id;
                $bUnitId = $item->base_unit_id !== null ? (int) $item->base_unit_id : null;
                if ($customerId) {
                    $pricePairs[] = ['product_variant_id' => $vId, 'unit_id' => $bUnitId];
                }
                if ($hasMultiUnit) {
                    foreach ($conversionsByVariant->get($vId, collect()) as $conv) {
                        $pricePairs[] = ['product_variant_id' => $vId, 'unit_id' => (int) $conv->unit_id];
                    }
                }
            }
            $batchPrices = !empty($pricePairs)
                ? $this->pricingEngine->resolvePricesBatch(
                    tenantId: $tenantId,
                    pairs: $pricePairs,
                    branchId: $branchId > 0 ? $branchId : null,
                    customerId: $customerId
                )
                : [];

            $items = $items->map(function ($item) use ($hasMultiUnit, $conversionsByVariant, $barcodesByVariant, $batchPrices, $customerId) {
                $item->base_unit_id = $item->base_unit_id !== null ? (int) $item->base_unit_id : null;
                $item->price = (float) $item->price;
                $item->base_price = (float) $item->base_price;
                $item->stock_available = (float) $item->stock_available;
                if ($customerId) {
                    $custKey = ((int) $item->product_variant_id) . ':' . ($item->base_unit_id ?? 0);
                    $custResolved = $batchPrices[$custKey] ?? null;
                    if ($custResolved && !empty($custResolved['price_list_id']) && (float) ($custResolved['unit_price'] ?? 0) > 0) {
                        $item->price = (int) round((float) $custResolved['unit_price']);
                        $item->price_list_name = $custResolved['price_list_name'] ?? null;
                    }
                }
                $item->unit_barcodes = $barcodesByVariant
                    ->get((int) $item->product_variant_id, collect())
                    ->map(fn ($b) => [
                        'barcode' => (string) $b->barcode,
                        'unit_id' => (int) $b->unit_id,
                    ])
                    ->values()
                    ->all();
                $unitConversions = [];
                if ($hasMultiUnit) {
                    $rows = $conversionsByVariant->get((int) $item->product_variant_id, collect());
                    foreach ($rows as $conv) {
                        $convUnitId = (int) $conv->unit_id;
                        $convKey = ((int) $item->product_variant_id) . ':' . $convUnitId;
                        $resolved = $batchPrices[$convKey] ?? null;
                        $convPrice = (float) ($resolved['unit_price'] ?? 0);
                        $isAvailable = $resolved && !empty($resolved['price_list_id']) && $convPrice > 0;
                        $unitConversions[] = [
                            'unit_id' => $convUnitId,
                            'unit_name' => (string) $conv->unit_name,
                            'unit_symbol' => (string) $conv->unit_symbol,
                            'conversion_factor' => (float) $conv->conversion_factor,
                            'price' => $isAvailable ? (int) round($convPrice) : 0,
                            'is_available' => $isAvailable,
                        ];
                    }
                }
                $item->unit_conversions = $unitConversions;
                return $item;
            })->values();

            return ApiResponse::success($items, 'Katalog POS kasir berhasil dimuat.');
        }

        $query = Product::withoutGlobalScopes()
            ->with(['category', 'brand', 'variants.baseUnit', 'variants.primaryBarcode'])
            ->where('tenant_id', $tenantId)
            ->where('is_active', true);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('product_name', 'like', "%{$search}%")
                    ->orWhere('product_code', 'like', "%{$search}%");
            });
        }

        if ($updatedSince !== null) {
            $query->where('updated_at', '>=', $updatedSince);
        }

        $perPage = max(1, min(100, (int) $request->query('per_page', 20)));
        $products = $query->paginate($perPage);

        return ApiResponse::success($products, 'Katalog produk berhasil diambil.');
    }

    /**
     * Pilihan kategori, satuan, cabang, dan gudang aktif milik tenant untuk formulir produk.
     * GET /api/v2/catalog/form-options
     */
    public function formOptions(Request $request): JsonResponse
    {
        $user = $request->user();
        $tenantId = (int) ($user?->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0) {
            abort(400, 'Tenant tidak teridentifikasi.');
        }
        if ($user instanceof User && !$user->canAccessTenant($tenantId)) {
            abort(403, 'Akun Anda tidak memiliki akses ke tenant ini.');
        }

        $this->ensureTenantDefaultCategory($tenantId);
        $this->ensureTenantDefaultUnit($tenantId);

        $categories = DB::table('product_categories')
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->orderBy('id')
            ->get(['id', 'name', 'slug']);

        $units = DB::table('units')
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->orderBy('id')
            ->get(['id', 'unit_symbol', 'unit_name', 'unit_category']);

        $branches = DB::table('branches')
            ->where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->orderByDesc('is_main_branch')
            ->orderBy('id')
            ->get(['id', 'branch_code', 'name', 'is_main_branch'])
            ->filter(fn ($b) => !$user instanceof User || $user->canAccessBranch((int) $b->id, $tenantId))
            ->values();

        $allowedWarehouseIds = $user instanceof User ? $user->accessibleWarehouseIds($tenantId) : null;
        if ($allowedWarehouseIds !== null && empty($allowedWarehouseIds)) {
            $warehouses = collect();
        } else {
            $warehouses = DB::table('warehouses')
                ->where('tenant_id', $tenantId)
                ->where('status', 'active')
                ->when($allowedWarehouseIds !== null, fn ($q) => $q->whereIn('id', $allowedWarehouseIds))
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->get(['id', 'branch_id', 'warehouse_code', 'name', 'is_default'])
                ->values();
        }

        return ApiResponse::success([
            'categories' => $categories,
            'units' => $units,
            'branches' => $branches,
            'warehouses' => $warehouses,
        ], 'Opsi formulir katalog berhasil dimuat.');
    }

    /**
     * Tambah Master Produk + Varian Default + Barcode (+ Harga Modal & Stok Awal opsional secara atomik)
     * POST /api/v2/catalog/products
     */
    public function store(Request $request, TenantEntitlementService $entitlementService): JsonResponse
    {
        $validated = $request->validate([
            'product_name' => ['required', 'string', 'max:200'],
            'product_code' => ['nullable', 'string', 'max:50'],
            'product_category_id' => ['nullable', 'integer'],
            'brand_id' => ['nullable', 'integer'],
            'product_type' => ['nullable', 'in:goods,service,raw_material,package'],
            'base_unit_id' => ['nullable', 'integer'],
            'sku' => ['nullable', 'string', 'max:100'],
            'barcode' => ['nullable', 'string', 'max:100'],
            'selling_price' => ['required', 'numeric', 'min:0'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'initial_stock' => ['nullable', 'numeric', 'min:0'],
            'min_stock_qty' => ['nullable', 'numeric', 'min:0'],
            'description' => ['nullable', 'string', 'max:1000'],
            'branch_id' => ['nullable', 'integer'],
            'warehouse_id' => ['nullable', 'integer'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $user = $request->user();
        $tenantId = (int) ($user?->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0) {
            abort(400, 'Tenant tidak teridentifikasi.');
        }
        if ($user instanceof User && !$user->canAccessTenant($tenantId)) {
            abort(403, 'Akun Anda tidak memiliki akses ke tenant ini.');
        }

        if ($quotaErr = $entitlementService->checkQuota($tenantId, 'products')) {
            return ApiResponse::error(
                title: $quotaErr['title'],
                message: $quotaErr['message'],
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: $quotaErr['code']
            );
        }

        $initialStock = isset($validated['initial_stock']) && $validated['initial_stock'] !== ''
            ? (float) $validated['initial_stock']
            : 0.0;

        $branchIdInput = !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null;
        $warehouseIdInput = !empty($validated['warehouse_id']) ? (int) $validated['warehouse_id'] : null;

        [$branch, $warehouse] = $this->resolveTenantBranchAndWarehouse(
            request: $request,
            tenantId: $tenantId,
            branchIdInput: $branchIdInput,
            warehouseIdInput: $warehouseIdInput,
            requireWarehouse: $initialStock > 0,
            strictExplicitScope: true
        );

        $productCode = !empty($validated['product_code']) ? trim((string) $validated['product_code']) : ('PRD-' . strtoupper(Str::random(6)));
        $sku = !empty($validated['sku']) ? trim((string) $validated['sku']) : ('SKU-' . strtoupper(Str::random(8)));
        $barcodeValue = !empty($validated['barcode']) ? trim((string) $validated['barcode']) : null;
        $productType = !empty($validated['product_type']) ? (string) $validated['product_type'] : 'goods';

        $this->assertUniqueCatalogIdentifiers(
            tenantId: $tenantId,
            productCode: $productCode,
            sku: $sku,
            barcode: $barcodeValue
        );

        $rawCost = $request->input('cost_price');
        $costPrice = ($rawCost !== null && $rawCost !== '' && (float) $rawCost > 0)
            ? (float) $rawCost
            : null;
        $minStockQty = (isset($validated['min_stock_qty']) && $validated['min_stock_qty'] !== '' && $validated['min_stock_qty'] !== null)
            ? (float) $validated['min_stock_qty']
            : null;

        // Pastikan category_id & unit_id valid milik tenant aktif (atau fallback ke default tenant)
        $requestedCatId = !empty($validated['product_category_id']) ? (int) $validated['product_category_id'] : 0;
        $catExists = $requestedCatId > 0 && DB::table('product_categories')
            ->where('tenant_id', $tenantId)
            ->where('id', $requestedCatId)
            ->exists();
        $categoryId = $catExists ? $requestedCatId : $this->ensureTenantDefaultCategory($tenantId);

        $requestedUnitId = !empty($validated['base_unit_id']) ? (int) $validated['base_unit_id'] : 0;
        $unitExists = $requestedUnitId > 0 && DB::table('units')
            ->where('tenant_id', $tenantId)
            ->where('id', $requestedUnitId)
            ->exists();
        $unitId = $unitExists ? $requestedUnitId : $this->ensureTenantDefaultUnit($tenantId);

        $storedImagePath = null;
        try {
            $result = DB::transaction(function () use (
                $request,
                $validated,
                $tenantId,
                $user,
                $categoryId,
                $unitId,
                $productCode,
                $productType,
                $sku,
                $initialStock,
                $costPrice,
                $minStockQty,
                $warehouse,
                &$storedImagePath
            ) {
                $brandId = null;
                if (!empty($validated['brand_id'])) {
                    $brandExists = DB::table('brands')
                        ->where('tenant_id', $tenantId)
                        ->where('id', (int) $validated['brand_id'])
                        ->exists();
                    if (!$brandExists) {
                        abort(422, 'Merek produk tidak ditemukan pada toko ini.');
                    }
                    $brandId = (int) $validated['brand_id'];
                }

                $product = Product::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'product_category_id' => $categoryId,
                    'brand_id' => $brandId,
                    'product_code' => $productCode,
                    'product_name' => trim((string) $validated['product_name']),
                    'slug' => Str::slug((string) $validated['product_name']) . '-' . strtolower(Str::random(4)),
                    'product_type' => $productType,
                    'description' => !empty($validated['description']) ? trim((string) $validated['description']) : null,
                    'has_variants' => false,
                    'is_active' => true,
                    'created_by' => $user?->id,
                ]);

                $variant = ProductVariant::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'product_id' => $product->id,
                    'variant_name' => 'Default',
                    'sku' => $sku,
                    'base_unit_id' => $unitId,
                    'cost_method' => 'moving_average',
                    'is_default' => true,
                    'is_active' => true,
                ]);

                if (!empty($validated['barcode'])) {
                    ProductBarcode::withoutGlobalScopes()->create([
                        'tenant_id' => $tenantId,
                        'product_variant_id' => $variant->id,
                        'unit_id' => $unitId,
                        'barcode' => trim((string) $validated['barcode']),
                        'barcode_type' => 'EAN13',
                        'is_primary' => true,
                    ]);
                }

                // Daftarkan harga jual ke default price list tenant (buat jika belum ada)
                $priceListId = DB::table('price_lists')
                    ->where('tenant_id', $tenantId)
                    ->where('is_active', true)
                    ->orderBy('id')
                    ->value('id');

                if (!$priceListId) {
                    $priceListId = DB::table('price_lists')->insertGetId([
                        'tenant_id' => $tenantId,
                        'code' => 'PL-RETAIL',
                        'name' => 'Harga Retail Toko',
                        'currency' => 'IDR',
                        'is_active' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                DB::table('price_list_items')->insert([
                    'tenant_id' => $tenantId,
                    'price_list_id' => $priceListId,
                    'product_variant_id' => $variant->id,
                    'unit_id' => $unitId,
                    'min_quantity' => 1,
                    'unit_price' => $validated['selling_price'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                if ($request->hasFile('image')) {
                    $entitlements = app(\App\Modules\SaaS\Application\Services\TenantEntitlementService::class);
                    if (!$entitlements->hasFeature($tenantId, 'catalog.product_images')) {
                        throw new \Illuminate\Http\Exceptions\HttpResponseException(ApiResponse::error(
                            title: 'Fitur Foto Produk Tidak Tersedia',
                            message: 'Paket langganan Anda belum mencakup fitur unggah foto produk.',
                            statusCode: Response::HTTP_FORBIDDEN,
                            errorCode: 'FEATURE_NOT_AVAILABLE',
                            errors: ['feature_keys' => ['catalog.product_images']]
                        ));
                    }

                    $metering = app(\App\Modules\SaaS\Application\Services\CapacityMeteringService::class);
                    $maxStorageGb = (float) $entitlements->getQuota($tenantId, 'max_storage_gb');
                    $imgSize = (int) ($request->file('image')->getSize() ?? 0);
                    if ($storageErr = $metering->checkStorageQuota($tenantId, $imgSize, $maxStorageGb)) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'image' => [$storageErr['message']],
                        ]);
                    }

                    $storedImagePath = $request->file('image')->store("tenants/{$tenantId}/products", 'public');
                    $metering->recordStorageDelta($tenantId, $imgSize);
                    DB::table('product_media')->insert([
                        'tenant_id' => $tenantId,
                        'product_id' => $product->id,
                        'product_variant_id' => $variant->id,
                        'file_path' => $storedImagePath,
                        'media_type' => 'image',
                        'is_primary' => true,
                        'sort_order' => 0,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $product->update([
                        'image_url' => "/api/v1/catalog/products/{$product->id}/image?v=" . time(),
                    ]);
                }

                $stockMovement = null;
                if ($initialStock > 0 && $warehouse) {
                    $stockMovement = $this->inventoryService->recordStockIn(
                        tenantId: $tenantId,
                        warehouseId: (int) $warehouse->id,
                        productVariantId: (int) $variant->id,
                        quantity: $initialStock,
                        unitCost: $costPrice,
                        transactionType: 'opening_stock',
                        referenceType: 'products',
                        referenceId: (int) $product->id,
                        userId: $user?->id,
                        notes: 'Stok awal pendaftaran barang'
                    );
                } elseif ($costPrice !== null && $warehouse) {
                    $this->macService->seedInitialUnitCost(
                        tenantId: $tenantId,
                        warehouseId: (int) $warehouse->id,
                        productVariantId: (int) $variant->id,
                        initialUnitCost: $costPrice
                    );
                }

                if ($minStockQty !== null && $warehouse) {
                    $balance = InventoryBalance::withoutGlobalScopes()
                        ->where('tenant_id', $tenantId)
                        ->where('warehouse_id', (int) $warehouse->id)
                        ->where('product_variant_id', (int) $variant->id)
                        ->first();

                    if ($balance) {
                        $balance->update([
                            'min_stock_qty' => $minStockQty,
                            'reorder_point_qty' => $minStockQty,
                        ]);
                    } else {
                        InventoryBalance::withoutGlobalScopes()->create([
                            'tenant_id' => $tenantId,
                            'warehouse_id' => (int) $warehouse->id,
                            'product_variant_id' => (int) $variant->id,
                            'on_hand_qty' => 0,
                            'reserved_qty' => 0,
                            'available_qty' => 0,
                            'min_stock_qty' => $minStockQty,
                            'reorder_point_qty' => $minStockQty,
                        ]);
                    }
                }

                return [
                    'product' => $product,
                    'variant' => $variant,
                    'selling_price' => (float) $validated['selling_price'],
                    'cost_price' => $costPrice,
                    'initial_stock' => $initialStock,
                    'stock_movement' => $stockMovement,
                ];
            });

            TenantAuditLogger::logInternal(
                $request,
                $tenantId,
                'catalog',
                'PRODUCT_CREATED',
                "Menambahkan produk baru \"{$result['product']->product_name}\" (SKU: {$result['variant']->sku}, Harga Jual Rp " . number_format((float) $validated['selling_price'], 0, ',', '.') . ($initialStock > 0 ? ", Stok Awal {$initialStock}" : '') . ").",
                'normal',
                'Product',
                (int) $result['product']->id,
                [],
                [
                    'product_name' => $result['product']->product_name,
                    'sku' => $result['variant']->sku,
                    'selling_price' => (float) $validated['selling_price'],
                    'cost_price' => $costPrice,
                    'initial_stock' => $initialStock,
                ]
            );

            return ApiResponse::success($result, 'Master produk berhasil disimpan.', Response::HTTP_CREATED);
        } catch (\Illuminate\Http\Exceptions\HttpResponseException|HttpExceptionInterface|ValidationException $e) {
            if ($storedImagePath && Storage::disk('public')->exists($storedImagePath)) {
                Storage::disk('public')->delete($storedImagePath);
            }
            throw $e;
        } catch (\Throwable $e) {
            if ($storedImagePath && Storage::disk('public')->exists($storedImagePath)) {
                Storage::disk('public')->delete($storedImagePath);
            }
            return ApiResponse::error(
                title: 'Gagal Menyimpan Produk',
                message: $e->getMessage(),
                statusCode: Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * Unggah atau ganti gambar utama produk
     * POST /api/v2/catalog/products/{id}/image
     */
    public function uploadImage(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $tenantId = (int) ($request->user()?->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0) {
            abort(400, 'Tenant tidak teridentifikasi.');
        }

        $product = Product::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();

        if (!$product) {
            return ApiResponse::error(
                title: 'Produk Tidak Ditemukan',
                message: 'Produk tidak ditemukan pada toko ini.',
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_PRODUCT_NOT_FOUND'
            );
        }

        $metering = app(\App\Modules\SaaS\Application\Services\CapacityMeteringService::class);
        $maxStorageGb = (float) app(\App\Modules\SaaS\Application\Services\TenantEntitlementService::class)
            ->getQuota($tenantId, 'max_storage_gb');
        $incomingSize = (int) ($request->file('image')->getSize() ?? 0);
        if ($storageErr = $metering->checkStorageQuota($tenantId, $incomingSize, $maxStorageGb)) {
            return ApiResponse::error(
                title: $storageErr['title'],
                message: $storageErr['message'],
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: $storageErr['code']
            );
        }

        $oldMedia = DB::table('product_media')
            ->where('tenant_id', $tenantId)
            ->where('product_id', $product->id)
            ->where('media_type', 'image')
            ->get();

        // 1. Simpan file baru terlebih dahulu sebelum mengubah DB atau menghapus file lama
        $path = $request->file('image')->store("tenants/{$tenantId}/products", 'public');

        $defaultVariantId = DB::table('product_variants')
            ->where('tenant_id', $tenantId)
            ->where('product_id', $product->id)
            ->orderByDesc('is_default')
            ->value('id');

        // 2. Perbarui referensi DB & tambahkan counter storage baru dalam transaksi
        try {
            DB::transaction(function () use ($tenantId, $product, $defaultVariantId, $path, $metering, $incomingSize) {
                DB::table('product_media')
                    ->where('tenant_id', $tenantId)
                    ->where('product_id', $product->id)
                    ->where('media_type', 'image')
                    ->delete();

                DB::table('product_media')->insert([
                    'tenant_id' => $tenantId,
                    'product_id' => $product->id,
                    'product_variant_id' => $defaultVariantId,
                    'file_path' => $path,
                    'media_type' => 'image',
                    'is_primary' => true,
                    'sort_order' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $product->update([
                    'image_url' => "/api/v1/catalog/products/{$product->id}/image?v=" . time(),
                ]);

                if ($incomingSize > 0) {
                    $metering->recordStorageDelta($tenantId, $incomingSize);
                }
            });
        } catch (\Throwable $e) {
            // 3. Jika transaksi DB gagal, hapus file baru sebagai kompensasi agar tidak menjadi orphan
            if ($path && Storage::disk('public')->exists($path)) {
                Storage::disk('public')->delete($path);
            }
            throw $e;
        }

        // 4 & 5. Setelah commit berhasil, hapus file lama; kurangi counter hanya jika penghapusan berhasil
        $deletedBytes = 0;
        foreach ($oldMedia as $media) {
            if ($media->file_path && Storage::disk('public')->exists($media->file_path)) {
                $size = (int) Storage::disk('public')->size($media->file_path);
                if (Storage::disk('public')->delete($media->file_path)) {
                    $deletedBytes += $size;
                }
            }
        }
        if ($deletedBytes > 0) {
            $metering->recordStorageDelta($tenantId, -$deletedBytes);
        }

        $imageUrl = "/api/v1/catalog/products/{$product->id}/image?v=" . time();
        $product->update(['image_url' => $imageUrl]);

        return ApiResponse::success([
            'product_id' => $product->id,
            'image_url' => $imageUrl,
        ], 'Gambar produk berhasil diunggah.');
    }

    /**
     * Tampilkan gambar produk publik
     * GET /api/v2/catalog/products/{id}/image
     */
    public function showImage(Request $request, int $id): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $product = DB::table('products')->where('id', $id)->first(['id', 'tenant_id', 'is_active']);
        if (!$product) {
            abort(404, 'Produk tidak ditemukan.');
        }

        $hasValidSignature = $request->hasValidSignature(false);
        $authUser = auth('sanctum')->user();
        $isAuthorizedTenantUser = $authUser instanceof User && $authUser->canAccessTenant((int) $product->tenant_id);
        $isPublishedStorefrontProduct = (bool) $product->is_active && DB::table('online_stores')
            ->where('tenant_id', (int) $product->tenant_id)
            ->where('is_published', true)
            ->exists();

        if (!$hasValidSignature && !$isAuthorizedTenantUser && !$isPublishedStorefrontProduct) {
            abort(403, 'Akses gambar produk ditolak.');
        }

        $media = DB::table('product_media')
            ->where('product_id', $id)
            ->where('media_type', 'image')
            ->orderByDesc('is_primary')
            ->orderByDesc('id')
            ->first();

        if (!$media || empty($media->file_path) || !Storage::disk('public')->exists($media->file_path)) {
            abort(404, 'Gambar produk tidak ditemukan.');
        }

        return response()->file(Storage::disk('public')->path($media->file_path), [
            'Cache-Control' => $isPublishedStorefrontProduct ? 'public, max-age=86400' : 'private, max-age=86400',
        ]);
    }

    /**
     * Atur atau Hapus Harga Khusus Cabang untuk Produk Varian
     * POST /api/v2/catalog/branch-prices
     */
    public function saveBranchPrice(Request $request): JsonResponse
    {
        $tenantId = (int) ($request->user()?->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0) {
            abort(400, 'Tenant tidak teridentifikasi.');
        }
        $validated = $request->validate([
            'branch_id' => ['required', 'integer', 'min:1'],
            'product_variant_id' => ['required', 'integer', 'min:1'],
            'branch_price' => ['nullable', 'numeric', 'min:0'],
        ]);

        $branchId = (int) $validated['branch_id'];
        $variantId = (int) $validated['product_variant_id'];
        $branchPrice = $validated['branch_price'];

        $variant = ProductVariant::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $variantId)
            ->firstOrFail();

        $branch = DB::table('branches')
            ->where('tenant_id', $tenantId)
            ->where('id', $branchId)
            ->first();

        if (!$branch) {
            return ApiResponse::error(
                title: 'Cabang Tidak Ditemukan',
                message: 'Cabang tujuan tidak ditemukan pada toko Anda.',
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_BRANCH_NOT_FOUND'
            );
        }

        $authUser = $request->user();
        if ($authUser instanceof \App\Models\User && !$authUser->canAccessBranch($branchId, $tenantId)) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah harga pada cabang ini.');
        }

        $code = "BRANCH-{$branchId}";
        $priceListId = DB::table('price_lists')
            ->where('tenant_id', $tenantId)
            ->where('code', $code)
            ->value('id');

        if (!$priceListId) {
            $priceListId = DB::table('price_lists')->insertGetId([
                'tenant_id' => $tenantId,
                'name' => 'Harga Khusus ' . ($branch->name ?? "Cabang #{$branchId}"),
                'code' => $code,
                'currency' => 'IDR',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $assignmentExists = DB::table('price_list_assignments')
            ->where('tenant_id', $tenantId)
            ->where('price_list_id', $priceListId)
            ->where('branch_id', $branchId)
            ->exists();

        if (!$assignmentExists) {
            DB::table('price_list_assignments')->insert([
                'tenant_id' => $tenantId,
                'price_list_id' => $priceListId,
                'branch_id' => $branchId,
                'priority' => 10,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $oldPrice = DB::table('price_list_items')
            ->where('tenant_id', $tenantId)
            ->where('price_list_id', $priceListId)
            ->where('product_variant_id', $variantId)
            ->value('unit_price');

        if ($branchPrice === null) {
            DB::table('price_list_items')
                ->where('tenant_id', $tenantId)
                ->where('price_list_id', $priceListId)
                ->where('product_variant_id', $variantId)
                ->delete();

            TenantAuditLogger::logInternal(
                $request,
                $tenantId,
                'catalog',
                'BRANCH_PRICE_UPDATED',
                "Menghapus harga khusus cabang \"" . ($branch->name ?? "#{$branchId}") . "\" untuk SKU {$variant->sku} (kembali ke harga pusat).",
                'critical',
                'ProductVariant',
                $variantId,
                ['branch_price' => $oldPrice !== null ? (float) $oldPrice : null],
                ['branch_price' => null],
                $branchId
            );

            return ApiResponse::success([
                'branch_id' => $branchId,
                'product_variant_id' => $variantId,
                'branch_price' => null,
            ], 'Harga khusus cabang dihapus (kembali ke harga pusat).');
        }

        DB::table('price_list_items')->updateOrInsert(
            [
                'tenant_id' => $tenantId,
                'price_list_id' => $priceListId,
                'product_variant_id' => $variantId,
                'unit_id' => $variant->base_unit_id,
            ],
            [
                'min_quantity' => 1,
                'unit_price' => (float) $branchPrice,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        TenantAuditLogger::logInternal(
            $request,
            $tenantId,
            'catalog',
            'BRANCH_PRICE_UPDATED',
            "Mengubah harga khusus cabang \"" . ($branch->name ?? "#{$branchId}") . "\" untuk SKU {$variant->sku} menjadi Rp " . number_format((float) $branchPrice, 0, ',', '.') . ".",
            'critical',
            'ProductVariant',
            $variantId,
            ['branch_price' => $oldPrice !== null ? (float) $oldPrice : null],
            ['branch_price' => (float) $branchPrice],
            $branchId
        );

        return ApiResponse::success([
            'branch_id' => $branchId,
            'product_variant_id' => $variantId,
            'branch_price' => (float) $branchPrice,
        ], 'Harga khusus cabang berhasil disimpan.');
    }

    private function ensureTenantDefaultCategory(int $tenantId): int
    {
        $firstCat = DB::table('product_categories')
            ->where('tenant_id', $tenantId)
            ->orderBy('id')
            ->value('id');

        if ($firstCat) {
            return (int) $firstCat;
        }

        return (int) DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'slug' => 'umum',
            'name' => 'Umum',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function ensureTenantDefaultUnit(int $tenantId): int
    {
        $firstUnit = DB::table('units')
            ->where('tenant_id', $tenantId)
            ->orderBy('id')
            ->value('id');

        if ($firstUnit) {
            return (int) $firstUnit;
        }

        return (int) DB::table('units')->insertGetId([
            'tenant_id' => $tenantId,
            'unit_symbol' => 'PCS',
            'unit_name' => 'Pieces',
            'unit_category' => 'quantity',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function resolveTenantBranchAndWarehouse(
        Request $request,
        int $tenantId,
        ?int $branchIdInput = null,
        ?int $warehouseIdInput = null,
        bool $requireWarehouse = false,
        bool $strictExplicitScope = true
    ): array {
        $user = $request->user();
        $branch = null;
        $warehouse = null;

        if ($warehouseIdInput !== null && $warehouseIdInput > 0) {
            $warehouse = DB::table('warehouses')
                ->where('id', $warehouseIdInput)
                ->where('tenant_id', $tenantId)
                ->where('status', 'active')
                ->first();

            if (!$warehouse) {
                abort(403, 'Gudang tidak ditemukan atau bukan milik toko aktif.');
            }

            if ($user instanceof User && !$user->canAccessWarehouse($warehouseIdInput, $branchIdInput, $tenantId)) {
                abort(403, 'Anda tidak memiliki hak akses pada gudang ini.');
            }

            $resolvedBranchId = $branchIdInput ?: ($warehouse->branch_id ? (int) $warehouse->branch_id : null);
            if ($resolvedBranchId) {
                $branch = DB::table('branches')
                    ->where('id', $resolvedBranchId)
                    ->where('tenant_id', $tenantId)
                    ->where('status', 'active')
                    ->first();
            }

            return [$branch, $warehouse];
        }

        $headerBranch = $request->header('X-Branch-ID');
        $effectiveBranchId = $branchIdInput ?? (($headerBranch && ctype_digit((string) $headerBranch)) ? (int) $headerBranch : null);

        if ($effectiveBranchId !== null && $effectiveBranchId > 0) {
            $candidateBranch = DB::table('branches')
                ->where('id', $effectiveBranchId)
                ->where('tenant_id', $tenantId)
                ->where('status', 'active')
                ->first();

            if ($candidateBranch) {
                if ($strictExplicitScope && $user instanceof User && !$user->canAccessBranch((int) $candidateBranch->id, $tenantId)) {
                    abort(403, 'Anda tidak memiliki hak akses pada cabang ini.');
                }
                $branch = $candidateBranch;
            } elseif ($strictExplicitScope) {
                abort(403, 'Cabang tidak ditemukan atau bukan milik toko aktif.');
            }
        }

        if (!$branch) {
            $userBranchId = $user instanceof User ? $user->resolveActiveBranchId() : null;
            if ($userBranchId) {
                $cand = DB::table('branches')
                    ->where('id', $userBranchId)
                    ->where('tenant_id', $tenantId)
                    ->where('status', 'active')
                    ->first();
                if ($cand && (!$user instanceof User || $user->canAccessBranch((int) $cand->id, $tenantId))) {
                    $branch = $cand;
                }
            }
        }

        if (!$branch) {
            $branches = DB::table('branches')
                ->where('tenant_id', $tenantId)
                ->where('status', 'active')
                ->orderByDesc('is_main_branch')
                ->orderBy('id')
                ->get();

            foreach ($branches as $cand) {
                if (!$user instanceof User || $user->canAccessBranch((int) $cand->id, $tenantId)) {
                    $branch = $cand;
                    break;
                }
            }
        }

        if ($branch) {
            $whQuery = DB::table('branch_warehouse as bw')
                ->join('warehouses as w', function ($join) {
                    $join->on('w.id', '=', 'bw.warehouse_id')
                        ->on('w.tenant_id', '=', 'bw.tenant_id');
                })
                ->where('bw.tenant_id', $tenantId)
                ->where('bw.branch_id', (int) $branch->id)
                ->where('bw.status', 'active')
                ->where('w.tenant_id', $tenantId)
                ->where('w.status', 'active');

            if ($user instanceof User) {
                $allowedWhIds = $user->accessibleWarehouseIds($tenantId, (int) $branch->id);
                if ($allowedWhIds !== null) {
                    if (empty($allowedWhIds)) {
                        $whQuery->whereRaw('1 = 0');
                    } else {
                        $whQuery->whereIn('w.id', $allowedWhIds);
                    }
                }
            }

            $warehouse = $whQuery
                ->orderByDesc('bw.is_default')
                ->orderBy('w.id')
                ->select('w.*')
                ->first();
        } elseif (!$user instanceof User || $user->accessibleWarehouseIds($tenantId) === null) {
            $warehouse = DB::table('warehouses')
                ->where('tenant_id', $tenantId)
                ->where('status', 'active')
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->first();
        }

        if ($requireWarehouse && !$warehouse) {
            abort(422, 'Gudang aktif tidak ditemukan untuk mencatat stok awal.');
        }

        return [$branch, $warehouse];
    }

    /**
     * Detail lengkap produk beserta varian, barcode, harga default, dan konversi satuan
     * GET /api/v2/catalog/products/{id}
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $tenantId = (int) ($user?->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0) {
            abort(400, 'Tenant tidak teridentifikasi.');
        }

        $product = Product::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();

        if (!$product) {
            return ApiResponse::error('Produk Tidak Ditemukan', 'Produk tidak ditemukan pada tenant ini.', 404, 'ERR_PRODUCT_NOT_FOUND');
        }

        $variants = ProductVariant::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('product_id', $product->id)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get();

        $variantIds = $variants->pluck('id')->all();

        $barcodesByVariant = DB::table('product_barcodes')
            ->where('tenant_id', $tenantId)
            ->whereIn('product_variant_id', $variantIds ?: [0])
            ->get()
            ->groupBy('product_variant_id');

        $defaultPriceListId = DB::table('price_lists')
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->orderBy('id')
            ->value('id');

        $pricesByVariant = $defaultPriceListId
            ? DB::table('price_list_items')
                ->where('tenant_id', $tenantId)
                ->where('price_list_id', $defaultPriceListId)
                ->whereIn('product_variant_id', $variantIds ?: [0])
                ->orderBy('min_quantity')
                ->get()
                ->groupBy('product_variant_id')
            : collect();

        $conversionsByVariant = DB::table('product_unit_conversions as puc')
            ->join('units as u', 'u.id', '=', 'puc.unit_id')
            ->where('puc.tenant_id', $tenantId)
            ->whereIn('puc.product_variant_id', $variantIds ?: [0])
            ->select('puc.*', 'u.unit_name', 'u.unit_symbol')
            ->get()
            ->groupBy('product_variant_id');

        $formattedVariants = $variants->map(function ($v) use ($barcodesByVariant, $pricesByVariant, $conversionsByVariant) {
            $barcodes = $barcodesByVariant->get($v->id, collect());
            $primaryBarcode = $barcodes->firstWhere('is_primary', true) ?? $barcodes->first();
            $defaultPrice = $pricesByVariant->get($v->id, collect())->first();

            return [
                'id' => (int) $v->id,
                'variant_name' => $v->variant_name,
                'sku' => $v->sku,
                'base_unit_id' => (int) $v->base_unit_id,
                'barcode' => $primaryBarcode?->barcode,
                'selling_price' => $defaultPrice ? (float) $defaultPrice->unit_price : 0.0,
                'is_default' => (bool) $v->is_default,
                'is_active' => (bool) $v->is_active,
                'unit_conversions' => $conversionsByVariant->get($v->id, collect())->values(),
            ];
        })->values();

        return ApiResponse::success([
            'id' => (int) $product->id,
            'product_code' => $product->product_code,
            'product_name' => $product->product_name,
            'slug' => $product->slug,
            'product_category_id' => $product->product_category_id ? (int) $product->product_category_id : null,
            'brand_id' => $product->brand_id ? (int) $product->brand_id : null,
            'product_type' => $product->product_type,
            'description' => $product->description,
            'image_url' => $product->image_url,
            'has_variants' => (bool) $product->has_variants,
            'is_active' => (bool) $product->is_active,
            'variants' => $formattedVariants,
        ], 'Detail produk berhasil diambil.');
    }

    /**
     * Edit Master Produk & Varian Default
     * PUT /api/v2/catalog/products/{id}
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $tenantId = (int) ($user?->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0) {
            abort(400, 'Tenant tidak teridentifikasi.');
        }

        $product = Product::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();

        if (!$product) {
            return ApiResponse::error('Produk Tidak Ditemukan', 'Produk tidak ditemukan pada tenant ini.', 404, 'ERR_PRODUCT_NOT_FOUND');
        }

        $validated = $request->validate([
            'product_name' => ['sometimes', 'required', 'string', 'max:200'],
            'product_code' => ['sometimes', 'required', 'string', 'max:50'],
            'product_category_id' => ['sometimes', 'nullable', 'integer'],
            'brand_id' => ['sometimes', 'nullable', 'integer'],
            'product_type' => ['sometimes', 'in:goods,service,raw_material,package'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
            'sku' => ['sometimes', 'nullable', 'string', 'max:100'],
            'barcode' => ['sometimes', 'nullable', 'string', 'max:100'],
            'base_unit_id' => ['sometimes', 'nullable', 'integer'],
            'selling_price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
        ]);

        $defaultVariant = ProductVariant::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('product_id', $product->id)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->first();

        $newProductCode = array_key_exists('product_code', $validated) ? trim((string) $validated['product_code']) : null;
        $newSku = array_key_exists('sku', $validated) && $validated['sku'] !== null && trim((string) $validated['sku']) !== ''
            ? trim((string) $validated['sku'])
            : null;
        $newBarcode = array_key_exists('barcode', $validated) && $validated['barcode'] !== null && trim((string) $validated['barcode']) !== ''
            ? trim((string) $validated['barcode'])
            : null;

        DB::transaction(function () use ($request, $tenantId, $product, $defaultVariant, $validated, $newProductCode, $newSku, $newBarcode, $user) {
            $this->assertUniqueCatalogIdentifiers(
                tenantId: $tenantId,
                productCode: $newProductCode,
                sku: $newSku,
                barcode: $newBarcode,
                ignoreProductId: (int) $product->id,
                ignoreVariantId: $defaultVariant ? (int) $defaultVariant->id : null
            );
            $productUpdates = [];
            if (array_key_exists('product_name', $validated)) {
                $productUpdates['product_name'] = trim((string) $validated['product_name']);
            }
            if ($newProductCode !== null) {
                $productUpdates['product_code'] = $newProductCode;
            }
            if (array_key_exists('product_category_id', $validated) && !empty($validated['product_category_id'])) {
                $catValid = DB::table('product_categories')
                    ->where('tenant_id', $tenantId)
                    ->where('id', (int) $validated['product_category_id'])
                    ->exists();
                if ($catValid) {
                    $productUpdates['product_category_id'] = (int) $validated['product_category_id'];
                }
            }
            if (array_key_exists('brand_id', $validated)) {
                if (empty($validated['brand_id'])) {
                    $productUpdates['brand_id'] = null;
                } else {
                    $brandValid = DB::table('brands')
                        ->where('tenant_id', $tenantId)
                        ->where('id', (int) $validated['brand_id'])
                        ->exists();
                    if (!$brandValid) {
                        abort(422, 'Merek produk tidak ditemukan pada toko ini.');
                    }
                    $productUpdates['brand_id'] = (int) $validated['brand_id'];
                }
            }
            if (array_key_exists('brand_id', $validated)) {
                $productUpdates['brand_id'] = $validated['brand_id'];
            }
            if (array_key_exists('product_type', $validated)) {
                $productUpdates['product_type'] = $validated['product_type'];
            }
            if (array_key_exists('description', $validated)) {
                $productUpdates['description'] = $validated['description'] !== null ? trim((string) $validated['description']) : null;
            }
            if (array_key_exists('is_active', $validated)) {
                $productUpdates['is_active'] = (bool) $validated['is_active'];
            }

            if (!empty($productUpdates)) {
                $product->update($productUpdates);
            }

            if ($defaultVariant) {
                $variantUpdates = [];
                if ($newSku !== null) {
                    $variantUpdates['sku'] = $newSku;
                }
                if (array_key_exists('base_unit_id', $validated) && !empty($validated['base_unit_id'])) {
                    $unitValid = DB::table('units')
                        ->where('tenant_id', $tenantId)
                        ->where('id', (int) $validated['base_unit_id'])
                        ->exists();
                    if ($unitValid) {
                        $variantUpdates['base_unit_id'] = (int) $validated['base_unit_id'];
                    }
                }
                if (array_key_exists('is_active', $validated)) {
                    $variantUpdates['is_active'] = (bool) $validated['is_active'];
                }
                if (!empty($variantUpdates)) {
                    $defaultVariant->update($variantUpdates);
                }

                if (array_key_exists('barcode', $validated)) {
                    DB::table('product_barcodes')
                        ->where('tenant_id', $tenantId)
                        ->where('product_variant_id', $defaultVariant->id)
                        ->where('is_primary', true)
                        ->delete();

                    if ($newBarcode !== null) {
                        ProductBarcode::withoutGlobalScopes()->create([
                            'tenant_id' => $tenantId,
                            'product_variant_id' => $defaultVariant->id,
                            'unit_id' => $defaultVariant->base_unit_id,
                            'barcode' => $newBarcode,
                            'barcode_type' => 'EAN13',
                            'is_primary' => true,
                        ]);
                    }
                }

                if (array_key_exists('selling_price', $validated) && $validated['selling_price'] !== null) {
                    $priceListId = DB::table('price_lists')
                        ->where('tenant_id', $tenantId)
                        ->where('is_active', true)
                        ->orderBy('id')
                        ->value('id');
                    if (!$priceListId) {
                        $priceListId = DB::table('price_lists')->insertGetId([
                            'tenant_id' => $tenantId,
                            'code' => 'PL-RETAIL',
                            'name' => 'Harga Retail Toko',
                            'currency' => 'IDR',
                            'is_active' => true,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }

                    $existingPrice = DB::table('price_list_items')
                        ->where('tenant_id', $tenantId)
                        ->where('price_list_id', $priceListId)
                        ->where('product_variant_id', $defaultVariant->id)
                        ->where('min_quantity', 1)
                        ->first();

                    if ($existingPrice) {
                        DB::table('price_list_items')
                            ->where('id', $existingPrice->id)
                            ->update([
                                'unit_id' => $defaultVariant->base_unit_id,
                                'unit_price' => (float) $validated['selling_price'],
                                'updated_at' => now(),
                            ]);
                    } else {
                        DB::table('price_list_items')->insert([
                            'tenant_id' => $tenantId,
                            'price_list_id' => $priceListId,
                            'product_variant_id' => $defaultVariant->id,
                            'unit_id' => $defaultVariant->base_unit_id,
                            'min_quantity' => 1,
                            'unit_price' => (float) $validated['selling_price'],
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }

            TenantAuditLogger::logInternal(
                request: $request,
                tenantId: $tenantId,
                module: 'catalog',
                action: 'PRODUCT_UPDATED',
                description: "Memperbarui produk {$product->product_name}",
                subjectType: 'product',
                subjectId: (int) $product->id,
                newValues: ['product_name' => $product->product_name, 'is_active' => (bool) $product->is_active]
            );
        });

        return $this->show($request, $id);
    }

    /**
     * Aktifkan / Nonaktifkan Produk
     * PATCH /api/v2/catalog/products/{id}/status
     */
    public function toggleStatus(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $tenantId = (int) ($user?->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0) {
            abort(400, 'Tenant tidak teridentifikasi.');
        }

        $product = Product::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();

        if (!$product) {
            return ApiResponse::error('Produk Tidak Ditemukan', 'Produk tidak ditemukan pada tenant ini.', 404, 'ERR_PRODUCT_NOT_FOUND');
        }

        $validated = $request->validate([
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $newStatus = array_key_exists('is_active', $validated)
            ? (bool) $validated['is_active']
            : !$product->is_active;

        DB::transaction(function () use ($request, $tenantId, $product, $newStatus, $user) {
            $oldStatus = (bool) $product->is_active;
            $product->update(['is_active' => $newStatus]);

            DB::table('product_variants')
                ->where('tenant_id', $tenantId)
                ->where('product_id', $product->id)
                ->update(['is_active' => $newStatus, 'updated_at' => now()]);

            TenantAuditLogger::logInternal(
                request: $request,
                tenantId: $tenantId,
                module: 'catalog',
                action: 'PRODUCT_STATUS_TOGGLED',
                description: ($newStatus ? 'Mengaktifkan' : 'Menonaktifkan') . " produk {$product->product_name}",
                subjectType: 'product',
                subjectId: (int) $product->id,
                oldValues: ['is_active' => $oldStatus],
                newValues: ['is_active' => $newStatus]
            );
        });

        return ApiResponse::success([
            'id' => (int) $product->id,
            'is_active' => $newStatus,
        ], $newStatus ? 'Produk berhasil diaktifkan.' : 'Produk berhasil dinonaktifkan.');
    }

    /**
     * Hapus Aman Produk (blokir jika sudah memiliki histori transaksi/stok)
     * DELETE /api/v2/catalog/products/{id}
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $tenantId = (int) ($user?->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0) {
            abort(400, 'Tenant tidak teridentifikasi.');
        }

        $product = Product::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();

        if (!$product) {
            return ApiResponse::error('Produk Tidak Ditemukan', 'Produk tidak ditemukan pada tenant ini.', 404, 'ERR_PRODUCT_NOT_FOUND');
        }

        $variantIds = DB::table('product_variants')
            ->where('tenant_id', $tenantId)
            ->where('product_id', $product->id)
            ->pluck('id')
            ->map(fn ($v) => (int) $v)
            ->all();

        if ($this->variantsHaveTransactionHistory($tenantId, $variantIds)) {
            return ApiResponse::error(
                title: 'Produk Tidak Dapat Dihapus',
                message: 'Produk sudah memiliki riwayat transaksi, pembelian, atau mutasi stok. Gunakan fitur Nonaktifkan Produk agar laporan historis tetap utuh.',
                statusCode: 409,
                errorCode: 'ERR_PRODUCT_IN_USE'
            );
        }

        DB::transaction(function () use ($request, $tenantId, $product, $variantIds, $user) {
            if (!empty($variantIds)) {
                DB::table('product_unit_conversions')->where('tenant_id', $tenantId)->whereIn('product_variant_id', $variantIds)->delete();
                DB::table('product_barcodes')->where('tenant_id', $tenantId)->whereIn('product_variant_id', $variantIds)->delete();
                DB::table('price_list_items')->where('tenant_id', $tenantId)->whereIn('product_variant_id', $variantIds)->delete();
                DB::table('inventory_balances')->where('tenant_id', $tenantId)->whereIn('product_variant_id', $variantIds)->delete();
                DB::table('inventory_cost_balances')->where('tenant_id', $tenantId)->whereIn('product_variant_id', $variantIds)->delete();
                DB::table('product_variants')->where('tenant_id', $tenantId)->whereIn('id', $variantIds)->delete();
            }

            if (\Illuminate\Support\Facades\Schema::hasTable('product_media')) {
                DB::table('product_media')->where('tenant_id', $tenantId)->where('product_id', $product->id)->delete();
            }

            $productName = $product->product_name;
            $productId = (int) $product->id;
            $product->delete();

            TenantAuditLogger::logInternal(
                request: $request,
                tenantId: $tenantId,
                module: 'catalog',
                action: 'PRODUCT_DELETED',
                description: "Menghapus produk {$productName}",
                severity: 'important',
                subjectType: 'product',
                subjectId: $productId,
                oldValues: ['product_name' => $productName]
            );
        });

        return ApiResponse::success(['deleted_id' => $id], 'Produk berhasil dihapus.');
    }

    /**
     * Tambah Varian Produk (Multi-Varian)
     * POST /api/v2/catalog/products/{id}/variants
     */
    public function storeVariant(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $tenantId = (int) ($user?->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0) {
            abort(400, 'Tenant tidak teridentifikasi.');
        }

        $product = Product::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();

        if (!$product) {
            return ApiResponse::error('Produk Tidak Ditemukan', 'Produk tidak ditemukan pada tenant ini.', 404, 'ERR_PRODUCT_NOT_FOUND');
        }

        $validated = $request->validate([
            'variant_name' => ['required', 'string', 'max:150'],
            'sku' => ['nullable', 'string', 'max:100'],
            'barcode' => ['nullable', 'string', 'max:100'],
            'base_unit_id' => ['nullable', 'integer'],
            'selling_price' => ['required', 'numeric', 'min:0'],
        ]);

        $sku = !empty($validated['sku']) ? trim((string) $validated['sku']) : ('SKU-' . strtoupper(Str::random(8)));
        $barcode = !empty($validated['barcode']) ? trim((string) $validated['barcode']) : null;

        $this->assertUniqueCatalogIdentifiers(tenantId: $tenantId, sku: $sku, barcode: $barcode);

        $unitId = !empty($validated['base_unit_id']) && DB::table('units')->where('tenant_id', $tenantId)->where('id', (int) $validated['base_unit_id'])->exists()
            ? (int) $validated['base_unit_id']
            : $this->ensureTenantDefaultUnit($tenantId);

        $variant = DB::transaction(function () use ($tenantId, $product, $validated, $sku, $barcode, $unitId) {
            $variant = ProductVariant::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'product_id' => $product->id,
                'variant_name' => trim((string) $validated['variant_name']),
                'sku' => $sku,
                'base_unit_id' => $unitId,
                'cost_method' => 'moving_average',
                'is_default' => false,
                'is_active' => true,
            ]);

            if ($barcode !== null) {
                ProductBarcode::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'product_variant_id' => $variant->id,
                    'unit_id' => $unitId,
                    'barcode' => $barcode,
                    'barcode_type' => 'EAN13',
                    'is_primary' => true,
                ]);
            }

            $priceListId = DB::table('price_lists')->where('tenant_id', $tenantId)->where('is_active', true)->orderBy('id')->value('id');
            if ($priceListId) {
                DB::table('price_list_items')->insert([
                    'tenant_id' => $tenantId,
                    'price_list_id' => $priceListId,
                    'product_variant_id' => $variant->id,
                    'unit_id' => $unitId,
                    'min_quantity' => 1,
                    'unit_price' => (float) $validated['selling_price'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            if (!$product->has_variants) {
                $product->update(['has_variants' => true]);
            }

            return $variant;
        });

        return ApiResponse::success([
            'id' => (int) $variant->id,
            'product_id' => (int) $product->id,
            'variant_name' => $variant->variant_name,
            'sku' => $variant->sku,
            'barcode' => $barcode,
            'selling_price' => (float) $validated['selling_price'],
        ], 'Varian produk berhasil ditambahkan.', 201);
    }

    /**
     * Edit Varian Produk
     * PUT /api/v2/catalog/products/{id}/variants/{variantId}
     */
    public function updateVariant(Request $request, int $id, int $variantId): JsonResponse
    {
        $user = $request->user();
        $tenantId = (int) ($user?->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0) {
            abort(400, 'Tenant tidak teridentifikasi.');
        }

        $variant = ProductVariant::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('product_id', $id)
            ->where('id', $variantId)
            ->first();

        if (!$variant) {
            return ApiResponse::error('Varian Tidak Ditemukan', 'Varian produk tidak ditemukan.', 404, 'ERR_VARIANT_NOT_FOUND');
        }

        $validated = $request->validate([
            'variant_name' => ['sometimes', 'required', 'string', 'max:150'],
            'sku' => ['sometimes', 'required', 'string', 'max:100'],
            'barcode' => ['sometimes', 'nullable', 'string', 'max:100'],
            'selling_price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $newSku = array_key_exists('sku', $validated) ? trim((string) $validated['sku']) : null;
        $newBarcode = array_key_exists('barcode', $validated) && $validated['barcode'] !== null && trim((string) $validated['barcode']) !== ''
            ? trim((string) $validated['barcode'])
            : null;

        $this->assertUniqueCatalogIdentifiers(
            tenantId: $tenantId,
            sku: $newSku,
            barcode: $newBarcode,
            ignoreVariantId: (int) $variant->id
        );

        DB::transaction(function () use ($tenantId, $variant, $validated, $newSku, $newBarcode) {
            $updates = [];
            if (array_key_exists('variant_name', $validated)) {
                $updates['variant_name'] = trim((string) $validated['variant_name']);
            }
            if ($newSku !== null) {
                $updates['sku'] = $newSku;
            }
            if (array_key_exists('is_active', $validated)) {
                $updates['is_active'] = (bool) $validated['is_active'];
            }
            if (!empty($updates)) {
                $variant->update($updates);
            }

            if (array_key_exists('barcode', $validated)) {
                DB::table('product_barcodes')
                    ->where('tenant_id', $tenantId)
                    ->where('product_variant_id', $variant->id)
                    ->where('is_primary', true)
                    ->delete();
                if ($newBarcode !== null) {
                    ProductBarcode::withoutGlobalScopes()->create([
                        'tenant_id' => $tenantId,
                        'product_variant_id' => $variant->id,
                        'unit_id' => $variant->base_unit_id,
                        'barcode' => $newBarcode,
                        'barcode_type' => 'EAN13',
                        'is_primary' => true,
                    ]);
                }
            }

            if (array_key_exists('selling_price', $validated) && $validated['selling_price'] !== null) {
                $priceListId = DB::table('price_lists')->where('tenant_id', $tenantId)->where('is_active', true)->orderBy('id')->value('id');
                if ($priceListId) {
                    $existing = DB::table('price_list_items')
                        ->where('tenant_id', $tenantId)
                        ->where('price_list_id', $priceListId)
                        ->where('product_variant_id', $variant->id)
                        ->where('min_quantity', 1)
                        ->first();
                    if ($existing) {
                        DB::table('price_list_items')->where('id', $existing->id)->update(['unit_price' => (float) $validated['selling_price'], 'updated_at' => now()]);
                    } else {
                        DB::table('price_list_items')->insert([
                            'tenant_id' => $tenantId,
                            'price_list_id' => $priceListId,
                            'product_variant_id' => $variant->id,
                            'unit_id' => $variant->base_unit_id,
                            'min_quantity' => 1,
                            'unit_price' => (float) $validated['selling_price'],
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }
        });

        return ApiResponse::success($variant->fresh(), 'Varian produk berhasil diperbarui.');
    }

    /**
     * Hapus Aman Varian Produk
     * DELETE /api/v2/catalog/products/{id}/variants/{variantId}
     */
    public function destroyVariant(Request $request, int $id, int $variantId): JsonResponse
    {
        $user = $request->user();
        $tenantId = (int) ($user?->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0) {
            abort(400, 'Tenant tidak teridentifikasi.');
        }

        $variant = ProductVariant::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('product_id', $id)
            ->where('id', $variantId)
            ->first();

        if (!$variant) {
            return ApiResponse::error('Varian Tidak Ditemukan', 'Varian produk tidak ditemukan.', 404, 'ERR_VARIANT_NOT_FOUND');
        }

        $totalVariants = DB::table('product_variants')->where('tenant_id', $tenantId)->where('product_id', $id)->count();
        if ($totalVariants <= 1) {
            return ApiResponse::error('Tidak Dapat Dihapus', 'Produk harus memiliki minimal satu varian.', 422, 'ERR_LAST_VARIANT');
        }

        if ($this->variantsHaveTransactionHistory($tenantId, [(int) $variant->id])) {
            return ApiResponse::error('Varian Sudah Terpakai', 'Varian memiliki riwayat transaksi/stok. Nonaktifkan varian sebagai gantinya.', 409, 'ERR_VARIANT_IN_USE');
        }

        DB::transaction(function () use ($tenantId, $variant, $id) {
            $wasDefault = (bool) $variant->is_default;
            DB::table('product_unit_conversions')->where('tenant_id', $tenantId)->where('product_variant_id', $variant->id)->delete();
            DB::table('product_barcodes')->where('tenant_id', $tenantId)->where('product_variant_id', $variant->id)->delete();
            DB::table('price_list_items')->where('tenant_id', $tenantId)->where('product_variant_id', $variant->id)->delete();
            DB::table('inventory_balances')->where('tenant_id', $tenantId)->where('product_variant_id', $variant->id)->delete();
            DB::table('inventory_cost_balances')->where('tenant_id', $tenantId)->where('product_variant_id', $variant->id)->delete();
            if (\Illuminate\Support\Facades\Schema::hasTable('product_media')) {
                DB::table('product_media')->where('tenant_id', $tenantId)->where('product_variant_id', $variant->id)->delete();
            }
            $variant->delete();

            if ($wasDefault) {
                $nextDefaultId = DB::table('product_variants')
                    ->where('tenant_id', $tenantId)
                    ->where('product_id', $id)
                    ->orderByDesc('is_active')
                    ->orderBy('id')
                    ->value('id');
                if ($nextDefaultId) {
                    DB::table('product_variants')->where('id', $nextDefaultId)->update(['is_default' => true, 'updated_at' => now()]);
                }
            }

            $remaining = DB::table('product_variants')->where('tenant_id', $tenantId)->where('product_id', $id)->count();
            if ($remaining <= 1) {
                DB::table('products')->where('tenant_id', $tenantId)->where('id', $id)->update(['has_variants' => false, 'updated_at' => now()]);
            }
        });

        return ApiResponse::success(['deleted_variant_id' => $variantId], 'Varian produk berhasil dihapus.');
    }

    /**
     * Daftar Konversi Satuan Produk
     * GET /api/v2/catalog/products/{id}/unit-conversions
     */
    public function indexUnitConversions(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) ($request->user()?->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0) {
            abort(400, 'Tenant tidak teridentifikasi.');
        }

        $variantIds = DB::table('product_variants')
            ->where('tenant_id', $tenantId)
            ->where('product_id', $id)
            ->pluck('id')
            ->all();

        $rows = DB::table('product_unit_conversions as puc')
            ->join('units as u', 'u.id', '=', 'puc.unit_id')
            ->where('puc.tenant_id', $tenantId)
            ->whereIn('puc.product_variant_id', $variantIds ?: [0])
            ->select('puc.*', 'u.unit_name', 'u.unit_symbol')
            ->orderBy('puc.conversion_factor')
            ->get();

        return ApiResponse::success($rows, 'Daftar konversi satuan berhasil diambil.');
    }

    /**
     * Tambah / Perbarui Konversi Satuan Produk
     * POST /api/v2/catalog/products/{id}/unit-conversions
     */
    public function storeUnitConversion(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) ($request->user()?->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0) {
            abort(400, 'Tenant tidak teridentifikasi.');
        }

        $validated = $request->validate([
            'product_variant_id' => ['nullable', 'integer'],
            'unit_id' => ['required', 'integer'],
            'conversion_factor' => ['required', 'numeric', 'gt:0'],
            'is_purchase_unit' => ['sometimes', 'boolean'],
            'is_sales_unit' => ['sometimes', 'boolean'],
        ]);

        $variantQuery = DB::table('product_variants')
            ->where('tenant_id', $tenantId)
            ->where('product_id', $id);
        if (!empty($validated['product_variant_id'])) {
            $variantQuery->where('id', (int) $validated['product_variant_id']);
        } else {
            $variantQuery->orderByDesc('is_default')->orderBy('id');
        }
        $variant = $variantQuery->first();

        if (!$variant) {
            return ApiResponse::error('Varian Tidak Ditemukan', 'Varian produk tidak ditemukan.', 404, 'ERR_VARIANT_NOT_FOUND');
        }

        $unitExists = DB::table('units')->where('tenant_id', $tenantId)->where('id', (int) $validated['unit_id'])->exists();
        if (!$unitExists) {
            return ApiResponse::error('Satuan Tidak Valid', 'Satuan tidak ditemukan pada tenant ini.', 422, 'ERR_UNIT_NOT_FOUND');
        }

        $existing = DB::table('product_unit_conversions')
            ->where('tenant_id', $tenantId)
            ->where('product_variant_id', $variant->id)
            ->where('unit_id', (int) $validated['unit_id'])
            ->first();

        if ($existing) {
            DB::table('product_unit_conversions')
                ->where('id', $existing->id)
                ->update([
                    'conversion_factor' => (float) $validated['conversion_factor'],
                    'is_purchase_unit' => (bool) ($validated['is_purchase_unit'] ?? true),
                    'is_sales_unit' => (bool) ($validated['is_sales_unit'] ?? true),
                    'updated_at' => now(),
                ]);
            $conversionId = (int) $existing->id;
        } else {
            $conversionId = DB::table('product_unit_conversions')->insertGetId([
                'tenant_id' => $tenantId,
                'product_variant_id' => $variant->id,
                'unit_id' => (int) $validated['unit_id'],
                'conversion_factor' => (float) $validated['conversion_factor'],
                'is_purchase_unit' => (bool) ($validated['is_purchase_unit'] ?? true),
                'is_sales_unit' => (bool) ($validated['is_sales_unit'] ?? true),
                'is_default_purchase' => false,
                'is_default_sales' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $row = DB::table('product_unit_conversions')->where('id', $conversionId)->first();
        return ApiResponse::success($row, 'Konversi satuan berhasil disimpan.', $existing ? 200 : 201);
    }

    /**
     * Hapus Konversi Satuan Produk
     * DELETE /api/v2/catalog/products/{id}/unit-conversions/{conversionId}
     */
    public function destroyUnitConversion(Request $request, int $id, int $conversionId): JsonResponse
    {
        $tenantId = (int) ($request->user()?->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0) {
            abort(400, 'Tenant tidak teridentifikasi.');
        }

        $variantIds = DB::table('product_variants')
            ->where('tenant_id', $tenantId)
            ->where('product_id', $id)
            ->pluck('id')
            ->all();

        $deleted = DB::table('product_unit_conversions')
            ->where('tenant_id', $tenantId)
            ->whereIn('product_variant_id', $variantIds ?: [0])
            ->where('id', $conversionId)
            ->delete();

        if (!$deleted) {
            return ApiResponse::error('Tidak Ditemukan', 'Konversi satuan tidak ditemukan.', 404, 'ERR_UNIT_CONVERSION_NOT_FOUND');
        }

        return ApiResponse::success(['deleted_id' => $conversionId], 'Konversi satuan berhasil dihapus.');
    }

    /**
     * Validasi unik product_code, SKU, dan barcode per tenant agar tidak memicu HTTP 500 SQL 1062.
     */
    private function assertUniqueCatalogIdentifiers(
        int $tenantId,
        ?string $productCode = null,
        ?string $sku = null,
        ?string $barcode = null,
        ?int $ignoreProductId = null,
        ?int $ignoreVariantId = null
    ): void {
        $errors = [];

        if ($productCode !== null && $productCode !== '') {
            $q = DB::table('products')
                ->where('tenant_id', $tenantId)
                ->where('product_code', $productCode);
            if ($ignoreProductId !== null) {
                $q->where('id', '!=', $ignoreProductId);
            }
            if ($q->exists()) {
                $errors['product_code'] = ['Kode produk sudah digunakan pada toko ini.'];
            }
        }

        if ($sku !== null && $sku !== '') {
            $q = DB::table('product_variants')
                ->where('tenant_id', $tenantId)
                ->where('sku', $sku);
            if ($ignoreVariantId !== null) {
                $q->where('id', '!=', $ignoreVariantId);
            }
            if ($q->exists()) {
                $errors['sku'] = ['SKU sudah digunakan oleh produk/varian lain pada toko ini.'];
            }
        }

        if ($barcode !== null && $barcode !== '') {
            $q = DB::table('product_barcodes')
                ->where('tenant_id', $tenantId)
                ->where('barcode', $barcode);
            if ($ignoreVariantId !== null) {
                $q->where('product_variant_id', '!=', $ignoreVariantId);
            }
            if ($q->exists()) {
                $errors['barcode'] = ['Barcode sudah terdaftar pada produk lain di toko ini.'];
            }
        }

        if (!empty($errors)) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Periksa apakah varian produk sudah pernah dipakai di transaksi penjualan, pembelian, atau mutasi stok.
     */
    private function variantsHaveTransactionHistory(int $tenantId, array $variantIds): bool
    {
        if (empty($variantIds)) {
            return false;
        }

        $tables = [
            'sale_items',
            'inventory_transaction_items',
            'purchase_order_items',
            'goods_receipt_items',
            'sales_order_items',
            'stock_transfer_items',
            'stock_count_items',
            'inventory_reservations',
            'product_compositions',
            'product_recipe_items',
            'product_channel_listings',
        ];

        foreach ($tables as $table) {
            if (!\Illuminate\Support\Facades\Schema::hasTable($table)
                || !\Illuminate\Support\Facades\Schema::hasColumn($table, 'product_variant_id')) {
                continue;
            }
            $q = DB::table($table)->whereIn('product_variant_id', $variantIds);
            if (\Illuminate\Support\Facades\Schema::hasColumn($table, 'tenant_id')) {
                $q->where('tenant_id', $tenantId);
            }
            if ($q->exists()) {
                return true;
            }
        }

        return false;
    }
}
