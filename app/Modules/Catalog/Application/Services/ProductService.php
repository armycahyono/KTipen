<?php

namespace App\Modules\Catalog\Application\Services;

use App\Core\Database\OperationalLock;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductBarcode;
use App\Modules\Catalog\Domain\Models\ProductCategory;
use App\Modules\Catalog\Domain\Models\ProductUnitConversion;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use App\Modules\Catalog\Domain\Models\Unit;
use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProductService
{
    public function __construct(
        protected TenantEntitlementService $entitlements,
        protected PricingEngineService $pricingEngine
    ) {}

    public function list(int $tenantId, array $filters = []): LengthAwarePaginator
    {
        $search = trim((string) ($filters['search'] ?? $filters['q'] ?? ''));
        $categoryId = !empty($filters['category_id']) ? (int) $filters['category_id'] : null;
        $status = (string) ($filters['status'] ?? 'all');
        $productType = (string) ($filters['product_type'] ?? '');
        $sortBy = (string) ($filters['sort_by'] ?? 'product_name');
        $sortDir = strtolower((string) ($filters['sort_dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 20)));

        $query = Product::withoutGlobalScopes()
            ->where('products.tenant_id', $tenantId)
            ->with([
                'category:id,name,slug',
                'baseUnit:id,symbol,name',
                'variants' => function ($q) use ($tenantId) {
                    $q->withoutGlobalScopes()
                        ->where('tenant_id', $tenantId)
                        ->orderByDesc('is_default')
                        ->orderBy('id')
                        ->with([
                            'baseUnit:id,symbol,name',
                            'barcodes' => fn ($b) => $b->withoutGlobalScopes()
                                ->where('tenant_id', $tenantId)
                                ->orderByDesc('is_primary')
                                ->orderBy('id')
                                ->with('unit:id,symbol,name'),
                        ]);
                },
                'unitConversions' => function ($q) use ($tenantId) {
                    $q->withoutGlobalScopes()
                        ->where('tenant_id', $tenantId)
                        ->orderBy('conversion_factor')
                        ->with('unit:id,symbol,name');
                },
            ]);

        if ($search !== '') {
            $escaped = $this->escapeLike($search);
            $query->where(function ($q) use ($tenantId, $escaped) {
                $q->where('products.product_name', 'like', "%{$escaped}%")
                    ->orWhere('products.product_code', 'like', "%{$escaped}%")
                    ->orWhereHas('variants', function ($vq) use ($tenantId, $escaped) {
                        $vq->withoutGlobalScopes()
                            ->where('tenant_id', $tenantId)
                            ->where(function ($sq) use ($tenantId, $escaped) {
                                $sq->where('sku', 'like', "%{$escaped}%")
                                    ->orWhere('variant_name', 'like', "%{$escaped}%")
                                    ->orWhereHas('barcodes', function ($bq) use ($tenantId, $escaped) {
                                        $bq->withoutGlobalScopes()
                                            ->where('tenant_id', $tenantId)
                                            ->where('barcode', 'like', "%{$escaped}%");
                                    });
                            });
                    });
            });
        }

        if ($categoryId !== null) {
            $query->where('products.category_id', $categoryId);
        }

        if ($status === 'active') {
            $query->where('products.is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('products.is_active', false);
        }

        if (in_array($productType, ['goods', 'service'], true)) {
            $query->where('products.product_type', $productType);
        }

        $allowedSorts = ['product_name', 'product_code', 'created_at', 'updated_at', 'is_active'];
        if ($sortBy === 'selling_price') {
            $query->orderBy(
                ProductVariant::withoutGlobalScopes()
                    ->select('selling_price')
                    ->whereColumn('product_variants.product_id', 'products.id')
                    ->where('product_variants.tenant_id', $tenantId)
                    ->orderByDesc('is_default')
                    ->orderBy('id')
                    ->limit(1),
                $sortDir
            );
        } else {
            $column = in_array($sortBy, $allowedSorts, true) ? $sortBy : 'product_name';
            $query->orderBy("products.{$column}", $sortDir);
        }

        $paginator = $query->paginate($perPage);
        $productIds = $paginator->getCollection()->pluck('id')->all();

        if (!empty($productIds)) {
            $variantStockRows = DB::connection('operational')
                ->table('inventory_balances as ib')
                ->join('product_variants as pv', 'pv.id', '=', 'ib.product_variant_id')
                ->where('ib.tenant_id', $tenantId)
                ->where('pv.tenant_id', $tenantId)
                ->whereIn('pv.product_id', $productIds)
                ->groupBy('pv.product_id', 'ib.product_variant_id')
                ->selectRaw('pv.product_id, ib.product_variant_id, COALESCE(SUM(ib.on_hand_qty), 0) as total_stock')
                ->get();

            $stockByVariant = [];
            $stockByProduct = [];
            foreach ($variantStockRows as $row) {
                $qty = (float) $row->total_stock;
                $stockByVariant[(int) $row->product_variant_id] = $qty;
                $stockByProduct[(int) $row->product_id] = ($stockByProduct[(int) $row->product_id] ?? 0.0) + $qty;
            }

            $variantCostRows = DB::connection('operational')
                ->table('inventory_cost_balances as icb')
                ->join('product_variants as pv', 'pv.id', '=', 'icb.product_variant_id')
                ->where('icb.tenant_id', $tenantId)
                ->where('pv.tenant_id', $tenantId)
                ->whereIn('pv.product_id', $productIds)
                ->groupBy('pv.product_id', 'icb.product_variant_id')
                ->selectRaw('pv.product_id, icb.product_variant_id, COALESCE(SUM(icb.on_hand_qty), 0) as qty, COALESCE(SUM(icb.total_inventory_value), 0) as val, AVG(icb.average_unit_cost) as avg_unit_cost')
                ->get();

            $avgCostByVariant = [];
            $productCostAgg = [];
            foreach ($variantCostRows as $row) {
                $qty = (float) $row->qty;
                $val = (float) $row->val;
                $varAvg = $qty > 0 ? ($val / $qty) : (float) $row->avg_unit_cost;
                $avgCostByVariant[(int) $row->product_variant_id] = $varAvg;

                $pid = (int) $row->product_id;
                if (!isset($productCostAgg[$pid])) {
                    $productCostAgg[$pid] = ['qty' => 0.0, 'val' => 0.0, 'sum_avg' => 0.0, 'cnt' => 0];
                }
                $productCostAgg[$pid]['qty'] += $qty;
                $productCostAgg[$pid]['val'] += $val;
                $productCostAgg[$pid]['sum_avg'] += (float) $row->avg_unit_cost;
                $productCostAgg[$pid]['cnt'] += 1;
            }

            $paginator->getCollection()->transform(function (Product $p) use ($stockByProduct, $stockByVariant, $productCostAgg, $avgCostByVariant) {
                $isServiceOrUntracked = $p->product_type === 'service' || !$p->track_inventory;
                $p->setAttribute(
                    'total_stock',
                    $isServiceOrUntracked
                        ? null
                        : number_format((float) ($stockByProduct[$p->id] ?? 0), 4, '.', '')
                );

                $agg = $productCostAgg[$p->id] ?? null;
                $prodAvgCost = null;
                if (!$isServiceOrUntracked && $agg !== null) {
                    $prodAvgCost = $agg['qty'] > 0
                        ? ($agg['val'] / $agg['qty'])
                        : ($agg['cnt'] > 0 ? $agg['sum_avg'] / $agg['cnt'] : null);
                }
                $p->setAttribute(
                    'average_cost',
                    $prodAvgCost !== null ? number_format((float) $prodAvgCost, 4, '.', '') : null
                );

                foreach ($p->variants as $variant) {
                    $variant->setAttribute(
                        'stock',
                        $isServiceOrUntracked
                            ? null
                            : number_format((float) ($stockByVariant[$variant->id] ?? 0), 4, '.', '')
                    );
                    $variant->setAttribute(
                        'average_cost',
                        $isServiceOrUntracked || !isset($avgCostByVariant[$variant->id])
                            ? null
                            : number_format((float) $avgCostByVariant[$variant->id], 4, '.', '')
                    );
                }

                return $p;
            });
        }

        return $paginator;
    }

    public function search(int $tenantId, string $term, array $filters = []): Collection
    {
        $search = trim($term);
        $limit = max(1, min(50, (int) ($filters['limit'] ?? 20)));
        $onlyActive = array_key_exists('active_only', $filters) ? (bool) $filters['active_only'] : true;

        $query = ProductVariant::withoutGlobalScopes()
            ->where('product_variants.tenant_id', $tenantId)
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->leftJoin('product_categories', 'product_categories.id', '=', 'products.category_id')
            ->leftJoin('units', 'units.id', '=', 'product_variants.base_unit_id')
            ->where('products.tenant_id', $tenantId)
            ->whereNull('products.deleted_at')
            ->whereNull('product_variants.deleted_at');

        if ($onlyActive) {
            $query->where('products.is_active', true)
                ->where('product_variants.is_active', true);
        }

        if (!empty($filters['category_id'])) {
            $query->where('products.category_id', (int) $filters['category_id']);
        }

        if ($search !== '') {
            $escaped = $this->escapeLike($search);
            $query->where(function ($q) use ($tenantId, $escaped) {
                $q->where('products.product_name', 'like', "%{$escaped}%")
                    ->orWhere('products.product_code', 'like', "%{$escaped}%")
                    ->orWhere('product_variants.sku', 'like', "%{$escaped}%")
                    ->orWhere('product_variants.variant_name', 'like', "%{$escaped}%")
                    ->orWhereExists(function ($sub) use ($tenantId, $escaped) {
                        $sub->selectRaw('1')
                            ->from('product_barcodes')
                            ->whereColumn('product_barcodes.product_variant_id', 'product_variants.id')
                            ->where('product_barcodes.tenant_id', $tenantId)
                            ->where('product_barcodes.barcode', 'like', "%{$escaped}%");
                    });
            });
        }

        return $query
            ->select([
                'products.id as product_id',
                'products.product_code',
                'products.product_name',
                'products.product_type',
                'products.track_inventory',
                'products.is_active as product_is_active',
                'product_categories.id as category_id',
                'product_categories.name as category_name',
                'product_variants.id as product_variant_id',
                'product_variants.sku',
                'product_variants.variant_name',
                'product_variants.is_default',
                'product_variants.selling_price',
                'product_variants.cost_price',
                'product_variants.min_stock_qty',
                'product_variants.is_active as variant_is_active',
                'units.id as base_unit_id',
                'units.symbol as base_unit_symbol',
                'units.name as base_unit_name',
            ])
            ->orderBy('products.product_name')
            ->orderByDesc('product_variants.is_default')
            ->limit($limit)
            ->get();
    }

    public function findByBarcode(int $tenantId, string $code): ?array
    {
        $trimmed = trim($code);
        if ($trimmed === '') {
            return null;
        }

        $db = DB::connection('operational');

        // 1. Exact barcode match (strict tenant_id + active product & variant)
        $barcodeRow = $db->table('product_barcodes as pb')
            ->join('product_variants as pv', 'pv.id', '=', 'pb.product_variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->leftJoin('units as u_base', 'u_base.id', '=', 'pv.base_unit_id')
            ->leftJoin('units as u_bc', 'u_bc.id', '=', 'pb.unit_id')
            ->leftJoin('product_categories as pc', 'pc.id', '=', 'p.category_id')
            ->where('pb.tenant_id', $tenantId)
            ->where('pv.tenant_id', $tenantId)
            ->where('p.tenant_id', $tenantId)
            ->where('pb.barcode', $trimmed)
            ->whereNull('p.deleted_at')
            ->whereNull('pv.deleted_at')
            ->where('p.is_active', true)
            ->where('pv.is_active', true)
            ->select([
                'p.id as product_id',
                'p.product_code',
                'p.product_name',
                'p.product_type',
                'p.track_inventory',
                'pc.id as category_id',
                'pc.name as category_name',
                'pv.id as product_variant_id',
                'pv.variant_name',
                'pv.sku',
                'pv.is_default',
                'pv.selling_price as variant_selling_price',
                'pv.cost_price',
                'pv.base_unit_id',
                'u_base.name as base_unit_name',
                'u_base.symbol as base_unit_symbol',
                'pb.id as barcode_id',
                'pb.barcode',
                'pb.unit_id as barcode_unit_id',
                'u_bc.name as barcode_unit_name',
                'u_bc.symbol as barcode_unit_symbol',
            ])
            ->first();

        // 2. Fallback to exact SKU match within tenant
        if (!$barcodeRow) {
            $barcodeRow = $db->table('product_variants as pv')
                ->join('products as p', 'p.id', '=', 'pv.product_id')
                ->leftJoin('units as u_base', 'u_base.id', '=', 'pv.base_unit_id')
                ->leftJoin('product_categories as pc', 'pc.id', '=', 'p.category_id')
                ->where('pv.tenant_id', $tenantId)
                ->where('p.tenant_id', $tenantId)
                ->where('pv.sku', $trimmed)
                ->whereNull('p.deleted_at')
                ->whereNull('pv.deleted_at')
                ->where('p.is_active', true)
                ->where('pv.is_active', true)
                ->select([
                    'p.id as product_id',
                    'p.product_code',
                    'p.product_name',
                    'p.product_type',
                    'p.track_inventory',
                    'pc.id as category_id',
                    'pc.name as category_name',
                    'pv.id as product_variant_id',
                    'pv.variant_name',
                    'pv.sku',
                    'pv.is_default',
                    'pv.selling_price as variant_selling_price',
                    'pv.cost_price',
                    'pv.base_unit_id',
                    'u_base.name as base_unit_name',
                    'u_base.symbol as base_unit_symbol',
                    DB::raw('NULL as barcode_id'),
                    DB::raw('NULL as barcode'),
                    DB::raw('NULL as barcode_unit_id'),
                    DB::raw('NULL as barcode_unit_name'),
                    DB::raw('NULL as barcode_unit_symbol'),
                ])
                ->first();
        }

        if (!$barcodeRow) {
            return null;
        }

        $matchedUnitId = $barcodeRow->barcode_unit_id
            ? (int) $barcodeRow->barcode_unit_id
            : ($barcodeRow->base_unit_id ? (int) $barcodeRow->base_unit_id : null);

        $priceResolved = $this->pricingEngine->resolvePrice(
            tenantId: $tenantId,
            productVariantId: (int) $barcodeRow->product_variant_id,
            quantity: 1.0,
            unitId: $matchedUnitId
        );

        $conversionFactor = '1.000000';
        if ($matchedUnitId && $barcodeRow->base_unit_id && $matchedUnitId !== (int) $barcodeRow->base_unit_id) {
            $conv = ProductUnitConversion::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('product_id', (int) $barcodeRow->product_id)
                ->where('unit_id', $matchedUnitId)
                ->where('is_active', true)
                ->first();
            if ($conv) {
                $conversionFactor = number_format((float) $conv->conversion_factor, 6, '.', '');
            }
        }

        $conversions = ProductUnitConversion::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('product_id', (int) $barcodeRow->product_id)
            ->where('is_active', true)
            ->with('unit:id,symbol,name')
            ->orderBy('conversion_factor')
            ->get()
            ->map(fn (ProductUnitConversion $c) => [
                'id' => (int) $c->id,
                'unit_id' => (int) $c->unit_id,
                'unit_symbol' => $c->unit?->symbol,
                'unit_name' => $c->unit?->name,
                'conversion_factor' => (string) $c->conversion_factor,
                'selling_price' => $c->selling_price !== null ? (string) $c->selling_price : null,
            ])
            ->values()
            ->all();

        return [
            'product_id' => (int) $barcodeRow->product_id,
            'product_code' => (string) $barcodeRow->product_code,
            'product_name' => (string) $barcodeRow->product_name,
            'product_type' => (string) $barcodeRow->product_type,
            'track_inventory' => (bool) $barcodeRow->track_inventory,
            'category_id' => $barcodeRow->category_id ? (int) $barcodeRow->category_id : null,
            'category_name' => $barcodeRow->category_name,
            'product_variant_id' => (int) $barcodeRow->product_variant_id,
            'variant_name' => (string) $barcodeRow->variant_name,
            'sku' => (string) $barcodeRow->sku,
            'is_default' => (bool) $barcodeRow->is_default,
            'barcode' => $barcodeRow->barcode ?? $trimmed,
            'matched_by' => $barcodeRow->barcode_id !== null ? 'barcode' : 'sku',
            'unit_id' => $matchedUnitId,
            'unit_symbol' => $barcodeRow->barcode_unit_symbol ?? $barcodeRow->base_unit_symbol,
            'unit_name' => $barcodeRow->barcode_unit_name ?? $barcodeRow->base_unit_name,
            'base_unit_id' => $barcodeRow->base_unit_id ? (int) $barcodeRow->base_unit_id : null,
            'base_unit_symbol' => $barcodeRow->base_unit_symbol,
            'base_unit_name' => $barcodeRow->base_unit_name,
            'conversion_factor' => $conversionFactor,
            'selling_price' => $priceResolved['unit_price'],
            'base_selling_price' => number_format((float) $barcodeRow->variant_selling_price, 4, '.', ''),
            'cost_price' => number_format((float) $barcodeRow->cost_price, 4, '.', ''),
            'unit_conversions' => $conversions,
        ];
    }

    public function findOrFail(int $tenantId, int $productId): Product
    {
        return Product::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $productId)
            ->with([
                'category:id,name,slug',
                'baseUnit:id,symbol,name',
                'variants' => function ($q) use ($tenantId) {
                    $q->withoutGlobalScopes()
                        ->where('tenant_id', $tenantId)
                        ->orderByDesc('is_default')
                        ->orderBy('id')
                        ->with([
                            'baseUnit:id,symbol,name',
                            'barcodes' => fn ($b) => $b->withoutGlobalScopes()
                                ->where('tenant_id', $tenantId)
                                ->orderByDesc('is_primary')
                                ->orderBy('id')
                                ->with('unit:id,symbol,name'),
                        ]);
                },
                'unitConversions' => function ($q) use ($tenantId) {
                    $q->withoutGlobalScopes()
                        ->where('tenant_id', $tenantId)
                        ->orderBy('conversion_factor')
                        ->with('unit:id,symbol,name');
                },
            ])
            ->firstOrFail();
    }

    public function create(int $tenantId, array $data, ?UploadedFile $image = null): Product
    {
        $categoryId = $this->resolveValidatedCategoryId($tenantId, $data['category_id'] ?? null);
        $baseUnitId = $this->resolveValidatedUnitId($tenantId, $data['base_unit_id'] ?? null, true);

        $productType = ($data['product_type'] ?? 'goods') === 'service' ? 'service' : 'goods';
        $trackInventory = $productType === 'service'
            ? false
            : (array_key_exists('track_inventory', $data) ? (bool) $data['track_inventory'] : true);

        $productCode = !empty($data['product_code'])
            ? strtoupper(trim((string) $data['product_code']))
            : 'PRD-' . strtoupper(Str::random(6));
        $sku = !empty($data['sku'])
            ? strtoupper(trim((string) $data['sku']))
            : 'SKU-' . strtoupper(Str::random(8));
        $barcode = isset($data['barcode']) && trim((string) $data['barcode']) !== ''
            ? trim((string) $data['barcode'])
            : null;

        $sellingPrice = $this->formatMoney($data['selling_price'] ?? 0);
        $costPrice = $this->formatMoney($data['cost_price'] ?? 0);
        $minStockQty = $this->formatMoney($data['min_stock_qty'] ?? 0);
        $isActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true;

        $storedImagePath = null;

        try {
            return OperationalLock::run("ktipen_cap_{$tenantId}_products", function () use (
                $tenantId,
                $categoryId,
                $baseUnitId,
                $productType,
                $trackInventory,
                $productCode,
                $sku,
                $barcode,
                $sellingPrice,
                $costPrice,
                $minStockQty,
                $isActive,
                $data,
                $image,
                &$storedImagePath
            ): Product {
                if ($isActive) {
                    if ($quotaErr = $this->entitlements->checkQuota($tenantId, 'products')) {
                        throw ValidationException::withMessages([
                            'capacity' => [$quotaErr],
                        ]);
                    }
                }

                $this->assertUniqueProductCode($tenantId, $productCode);
                $this->assertUniqueSku($tenantId, $sku);
                if ($barcode !== null) {
                    $this->assertUniqueBarcode($tenantId, $barcode);
                }

                return DB::connection('operational')->transaction(function () use (
                    $tenantId,
                    $categoryId,
                    $baseUnitId,
                    $productType,
                    $trackInventory,
                    $productCode,
                    $sku,
                    $barcode,
                    $sellingPrice,
                    $costPrice,
                    $minStockQty,
                    $isActive,
                    $data,
                    $image,
                    &$storedImagePath
                ): Product {
                    if ($image !== null) {
                        $storedImagePath = $image->store("tenants/{$tenantId}/products", 'public');
                    }

                    $product = Product::withoutGlobalScopes()->create([
                        'tenant_id' => $tenantId,
                        'category_id' => $categoryId,
                        'base_unit_id' => $baseUnitId,
                        'product_code' => $productCode,
                        'product_name' => trim((string) $data['product_name']),
                        'product_type' => $productType,
                        'description' => isset($data['description']) ? trim((string) $data['description']) : null,
                        'image_path' => $storedImagePath,
                        'track_inventory' => $trackInventory,
                        'is_active' => $isActive,
                    ]);

                    $defaultVariant = ProductVariant::withoutGlobalScopes()->create([
                        'tenant_id' => $tenantId,
                        'product_id' => $product->id,
                        'base_unit_id' => $baseUnitId,
                        'sku' => $sku,
                        'variant_name' => !empty($data['variant_name']) ? trim((string) $data['variant_name']) : 'Default',
                        'is_default' => true,
                        'selling_price' => $sellingPrice,
                        'cost_price' => $costPrice,
                        'min_stock_qty' => $productType === 'service' ? '0.0000' : $minStockQty,
                        'is_active' => $isActive,
                    ]);

                    if ($barcode !== null) {
                        ProductBarcode::withoutGlobalScopes()->create([
                            'tenant_id' => $tenantId,
                            'product_variant_id' => $defaultVariant->id,
                            'unit_id' => $baseUnitId,
                            'barcode' => $barcode,
                            'is_primary' => true,
                        ]);
                    }

                    // Optional inline additional variants
                    if (!empty($data['variants']) && is_array($data['variants'])) {
                        foreach ($data['variants'] as $vData) {
                            $this->createVariantInternal($tenantId, $product, $vData, false);
                        }
                    }

                    // Optional inline alternative unit conversions
                    if (!empty($data['unit_conversions']) && is_array($data['unit_conversions'])) {
                        foreach ($data['unit_conversions'] as $cData) {
                            $this->upsertUnitConversionInternal($tenantId, $product, $defaultVariant->id, $cData);
                        }
                    }

                    return $this->findOrFail($tenantId, $product->id);
                });
            });
        } catch (\Throwable $e) {
            if ($storedImagePath && Storage::disk('public')->exists($storedImagePath)) {
                Storage::disk('public')->delete($storedImagePath);
            }
            throw $e;
        }
    }

    public function update(int $tenantId, int $productId, array $data, ?UploadedFile $image = null): Product
    {
        $product = $this->findOrFail($tenantId, $productId);
        $defaultVariant = $product->variants->firstWhere('is_default', true) ?? $product->variants->first();

        $categoryId = array_key_exists('category_id', $data)
            ? $this->resolveValidatedCategoryId($tenantId, $data['category_id'])
            : $product->category_id;

        $baseUnitId = array_key_exists('base_unit_id', $data)
            ? $this->resolveValidatedUnitId($tenantId, $data['base_unit_id'], true)
            : $product->base_unit_id;

        $productType = array_key_exists('product_type', $data)
            ? ($data['product_type'] === 'service' ? 'service' : 'goods')
            : $product->product_type;

        $trackInventory = $productType === 'service'
            ? false
            : (array_key_exists('track_inventory', $data) ? (bool) $data['track_inventory'] : $product->track_inventory);

        $productCode = array_key_exists('product_code', $data) && trim((string) $data['product_code']) !== ''
            ? strtoupper(trim((string) $data['product_code']))
            : $product->product_code;

        if ($productCode !== $product->product_code) {
            $this->assertUniqueProductCode($tenantId, $productCode, $product->id);
        }

        $newSku = null;
        if ($defaultVariant && array_key_exists('sku', $data) && trim((string) $data['sku']) !== '') {
            $newSku = strtoupper(trim((string) $data['sku']));
            if ($newSku !== $defaultVariant->sku) {
                $this->assertUniqueSku($tenantId, $newSku, $defaultVariant->id);
            }
        }

        $newBarcode = null;
        $hasBarcodeInput = array_key_exists('barcode', $data);
        if ($hasBarcodeInput && $data['barcode'] !== null && trim((string) $data['barcode']) !== '') {
            $newBarcode = trim((string) $data['barcode']);
            $existingPrimary = $defaultVariant?->barcodes->firstWhere('is_primary', true);
            $this->assertUniqueBarcode($tenantId, $newBarcode, $existingPrimary?->id);
        }

        $oldImagePath = $product->image_path;
        $storedImagePath = null;

        try {
            $updated = DB::connection('operational')->transaction(function () use (
                $tenantId,
                $product,
                $defaultVariant,
                $categoryId,
                $baseUnitId,
                $productType,
                $trackInventory,
                $productCode,
                $newSku,
                $hasBarcodeInput,
                $newBarcode,
                $data,
                $image,
                &$storedImagePath
            ): Product {
                if ($image !== null) {
                    $storedImagePath = $image->store("tenants/{$tenantId}/products", 'public');
                }

                $product->update([
                    'category_id' => $categoryId,
                    'base_unit_id' => $baseUnitId,
                    'product_code' => $productCode,
                    'product_name' => array_key_exists('product_name', $data)
                        ? trim((string) $data['product_name'])
                        : $product->product_name,
                    'product_type' => $productType,
                    'description' => array_key_exists('description', $data)
                        ? ($data['description'] !== null ? trim((string) $data['description']) : null)
                        : $product->description,
                    'image_path' => $storedImagePath ?? $product->image_path,
                    'track_inventory' => $trackInventory,
                ]);

                if ($defaultVariant) {
                    $variantPayload = [
                        'base_unit_id' => $baseUnitId,
                    ];
                    if ($newSku !== null) {
                        $variantPayload['sku'] = $newSku;
                    }
                    if (array_key_exists('selling_price', $data) && $data['selling_price'] !== null) {
                        $variantPayload['selling_price'] = $this->formatMoney($data['selling_price']);
                    }
                    if (array_key_exists('cost_price', $data) && $data['cost_price'] !== null) {
                        $variantPayload['cost_price'] = $this->formatMoney($data['cost_price']);
                    }
                    if (array_key_exists('min_stock_qty', $data) && $data['min_stock_qty'] !== null) {
                        $variantPayload['min_stock_qty'] = $productType === 'service'
                            ? '0.0000'
                            : $this->formatMoney($data['min_stock_qty']);
                    } elseif ($productType === 'service') {
                        $variantPayload['min_stock_qty'] = '0.0000';
                    }

                    $defaultVariant->update($variantPayload);

                    if ($hasBarcodeInput) {
                        $existingPrimary = ProductBarcode::withoutGlobalScopes()
                            ->where('tenant_id', $tenantId)
                            ->where('product_variant_id', $defaultVariant->id)
                            ->where('is_primary', true)
                            ->first();

                        if ($newBarcode === null) {
                            $existingPrimary?->delete();
                        } elseif ($existingPrimary) {
                            $existingPrimary->update([
                                'barcode' => $newBarcode,
                                'unit_id' => $baseUnitId,
                            ]);
                        } else {
                            ProductBarcode::withoutGlobalScopes()->create([
                                'tenant_id' => $tenantId,
                                'product_variant_id' => $defaultVariant->id,
                                'unit_id' => $baseUnitId,
                                'barcode' => $newBarcode,
                                'is_primary' => true,
                            ]);
                        }
                    }
                }

                return $this->findOrFail($tenantId, $product->id);
            });

            if ($storedImagePath && $oldImagePath && $oldImagePath !== $storedImagePath && Storage::disk('public')->exists($oldImagePath)) {
                Storage::disk('public')->delete($oldImagePath);
            }

            return $updated;
        } catch (\Throwable $e) {
            if ($storedImagePath && Storage::disk('public')->exists($storedImagePath)) {
                Storage::disk('public')->delete($storedImagePath);
            }
            throw $e;
        }
    }

    public function updateStatus(int $tenantId, int $productId, bool $isActive): Product
    {
        return OperationalLock::run("ktipen_cap_{$tenantId}_products", function () use ($tenantId, $productId, $isActive): Product {
            $product = $this->findOrFail($tenantId, $productId);

            if ($isActive && !$product->is_active) {
                if ($quotaErr = $this->entitlements->checkQuota($tenantId, 'products')) {
                    throw ValidationException::withMessages([
                        'capacity' => [$quotaErr],
                    ]);
                }
            }

            DB::connection('operational')->transaction(function () use ($tenantId, $product, $isActive): void {
                $product->update(['is_active' => $isActive]);
                ProductVariant::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('product_id', $product->id)
                    ->update(['is_active' => $isActive]);
            });

            return $this->findOrFail($tenantId, $product->id);
        });
    }

    public function delete(int $tenantId, int $productId): void
    {
        $product = $this->findOrFail($tenantId, $productId);
        $variantIds = $product->variants->pluck('id')->map(fn ($id) => (int) $id)->all();

        if ($this->hasHistoricalReferences($tenantId, $variantIds)) {
            throw ValidationException::withMessages([
                'product' => ['Produk tidak dapat dihapus karena sudah memiliki histori transaksi atau stok. Nonaktifkan produk sebagai gantinya.'],
            ]);
        }

        DB::connection('operational')->transaction(function () use ($tenantId, $product, $variantIds): void {
            if (!empty($variantIds)) {
                ProductBarcode::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->whereIn('product_variant_id', $variantIds)
                    ->delete();
                ProductVariant::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->whereIn('id', $variantIds)
                    ->delete();
            }

            ProductUnitConversion::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('product_id', $product->id)
                ->delete();

            $product->delete();
        });
    }

    // =========================================================================
    // VARIANTS
    // =========================================================================

    public function createVariant(int $tenantId, int $productId, array $data): ProductVariant
    {
        $product = $this->findOrFail($tenantId, $productId);

        return DB::connection('operational')->transaction(function () use ($tenantId, $product, $data): ProductVariant {
            return $this->createVariantInternal($tenantId, $product, $data, false);
        });
    }

    public function updateVariant(int $tenantId, int $productId, int $variantId, array $data): ProductVariant
    {
        $product = $this->findOrFail($tenantId, $productId);

        $variant = ProductVariant::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('product_id', $product->id)
            ->where('id', $variantId)
            ->firstOrFail();

        if (array_key_exists('sku', $data) && trim((string) $data['sku']) !== '') {
            $sku = strtoupper(trim((string) $data['sku']));
            if ($sku !== $variant->sku) {
                $this->assertUniqueSku($tenantId, $sku, $variant->id);
            }
        } else {
            $sku = $variant->sku;
        }

        $unitId = array_key_exists('base_unit_id', $data)
            ? $this->resolveValidatedUnitId($tenantId, $data['base_unit_id'], false)
            : $variant->base_unit_id;

        $variant->update([
            'sku' => $sku,
            'variant_name' => array_key_exists('variant_name', $data)
                ? trim((string) $data['variant_name'])
                : $variant->variant_name,
            'base_unit_id' => $unitId ?? $product->base_unit_id,
            'selling_price' => array_key_exists('selling_price', $data)
                ? $this->formatMoney($data['selling_price'])
                : $variant->selling_price,
            'cost_price' => array_key_exists('cost_price', $data)
                ? $this->formatMoney($data['cost_price'])
                : $variant->cost_price,
            'min_stock_qty' => array_key_exists('min_stock_qty', $data)
                ? ($product->product_type === 'service' ? '0.0000' : $this->formatMoney($data['min_stock_qty']))
                : $variant->min_stock_qty,
            'is_active' => array_key_exists('is_active', $data)
                ? (bool) $data['is_active']
                : $variant->is_active,
        ]);

        return $variant->fresh(['baseUnit:id,symbol,name', 'barcodes.unit:id,symbol,name']);
    }

    public function deleteVariant(int $tenantId, int $productId, int $variantId): void
    {
        $product = $this->findOrFail($tenantId, $productId);

        $variant = ProductVariant::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('product_id', $product->id)
            ->where('id', $variantId)
            ->firstOrFail();

        $totalVariants = ProductVariant::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('product_id', $product->id)
            ->count();

        if ($totalVariants <= 1) {
            throw ValidationException::withMessages([
                'variant' => ['Produk harus memiliki minimal satu varian.'],
            ]);
        }

        if ($this->hasHistoricalReferences($tenantId, [(int) $variant->id])) {
            throw ValidationException::withMessages([
                'variant' => ['Varian tidak dapat dihapus karena sudah memiliki histori transaksi atau stok. Nonaktifkan varian sebagai gantinya.'],
            ]);
        }

        DB::connection('operational')->transaction(function () use ($tenantId, $product, $variant): void {
            $wasDefault = (bool) $variant->is_default;
            ProductBarcode::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('product_variant_id', $variant->id)
                ->delete();
            $variant->delete();

            if ($wasDefault) {
                $replacement = ProductVariant::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('product_id', $product->id)
                    ->orderBy('id')
                    ->first();
                $replacement?->update(['is_default' => true]);
            }
        });
    }

    // =========================================================================
    // BARCODES
    // =========================================================================

    public function createBarcode(int $tenantId, int $productId, array $data): ProductBarcode
    {
        $product = $this->findOrFail($tenantId, $productId);
        $variantId = !empty($data['product_variant_id'])
            ? (int) $data['product_variant_id']
            : (int) ($product->variants->firstWhere('is_default', true)?->id ?? $product->variants->first()?->id);

        $variant = ProductVariant::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('product_id', $product->id)
            ->where('id', $variantId)
            ->first();

        if (!$variant) {
            throw ValidationException::withMessages([
                'product_variant_id' => ['Varian produk tidak ditemukan pada produk dan tenant ini.'],
            ]);
        }

        $unitId = !empty($data['unit_id'])
            ? $this->resolveValidatedUnitId($tenantId, (int) $data['unit_id'], false)
            : $variant->base_unit_id;

        $barcode = trim((string) $data['barcode']);
        $this->assertUniqueBarcode($tenantId, $barcode);

        $isPrimary = array_key_exists('is_primary', $data) ? (bool) $data['is_primary'] : false;

        return DB::connection('operational')->transaction(function () use ($tenantId, $variant, $unitId, $barcode, $isPrimary): ProductBarcode {
            if ($isPrimary) {
                ProductBarcode::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('product_variant_id', $variant->id)
                    ->update(['is_primary' => false]);
            }

            $created = ProductBarcode::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'product_variant_id' => $variant->id,
                'unit_id' => $unitId,
                'barcode' => $barcode,
                'is_primary' => $isPrimary,
            ]);

            return $created->load('unit:id,symbol,name');
        });
    }

    public function updateBarcode(int $tenantId, int $productId, int $barcodeId, array $data): ProductBarcode
    {
        $product = $this->findOrFail($tenantId, $productId);
        $variantIds = $product->variants->pluck('id')->all();

        $barcodeRow = ProductBarcode::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereIn('product_variant_id', $variantIds)
            ->where('id', $barcodeId)
            ->firstOrFail();

        $barcode = array_key_exists('barcode', $data)
            ? trim((string) $data['barcode'])
            : $barcodeRow->barcode;

        if ($barcode !== $barcodeRow->barcode) {
            $this->assertUniqueBarcode($tenantId, $barcode, $barcodeRow->id);
        }

        $unitId = array_key_exists('unit_id', $data)
            ? $this->resolveValidatedUnitId($tenantId, $data['unit_id'], false)
            : $barcodeRow->unit_id;

        $isPrimary = array_key_exists('is_primary', $data)
            ? (bool) $data['is_primary']
            : $barcodeRow->is_primary;

        return DB::connection('operational')->transaction(function () use ($tenantId, $barcodeRow, $barcode, $unitId, $isPrimary): ProductBarcode {
            if ($isPrimary) {
                ProductBarcode::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('product_variant_id', $barcodeRow->product_variant_id)
                    ->where('id', '!=', $barcodeRow->id)
                    ->update(['is_primary' => false]);
            }

            $barcodeRow->update([
                'barcode' => $barcode,
                'unit_id' => $unitId,
                'is_primary' => $isPrimary,
            ]);

            return $barcodeRow->fresh('unit:id,symbol,name');
        });
    }

    public function deleteBarcode(int $tenantId, int $productId, int $barcodeId): void
    {
        $product = $this->findOrFail($tenantId, $productId);
        $variantIds = $product->variants->pluck('id')->all();

        $barcodeRow = ProductBarcode::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereIn('product_variant_id', $variantIds)
            ->where('id', $barcodeId)
            ->firstOrFail();

        $barcodeRow->delete();
    }

    // =========================================================================
    // UNIT CONVERSIONS
    // =========================================================================

    public function listUnitConversions(int $tenantId, int $productId): Collection
    {
        $product = $this->findOrFail($tenantId, $productId);

        return ProductUnitConversion::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('product_id', $product->id)
            ->with('unit:id,symbol,name')
            ->orderBy('conversion_factor')
            ->get();
    }

    public function upsertUnitConversion(int $tenantId, int $productId, array $data): ProductUnitConversion
    {
        $product = $this->findOrFail($tenantId, $productId);
        $defaultVariantId = $product->variants->firstWhere('is_default', true)?->id ?? $product->variants->first()?->id;

        return DB::connection('operational')->transaction(function () use ($tenantId, $product, $defaultVariantId, $data): ProductUnitConversion {
            return $this->upsertUnitConversionInternal($tenantId, $product, $defaultVariantId, $data);
        });
    }

    public function deleteUnitConversion(int $tenantId, int $productId, int $conversionId): void
    {
        $product = $this->findOrFail($tenantId, $productId);

        $conversion = ProductUnitConversion::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('product_id', $product->id)
            ->where('id', $conversionId)
            ->firstOrFail();

        $conversion->delete();
    }

    // =========================================================================
    // INTERNAL HELPERS
    // =========================================================================

    private function createVariantInternal(int $tenantId, Product $product, array $data, bool $isDefault): ProductVariant
    {
        $sku = !empty($data['sku'])
            ? strtoupper(trim((string) $data['sku']))
            : 'SKU-' . strtoupper(Str::random(8));
        $this->assertUniqueSku($tenantId, $sku);

        $unitId = !empty($data['base_unit_id'])
            ? $this->resolveValidatedUnitId($tenantId, (int) $data['base_unit_id'], false)
            : $product->base_unit_id;

        $variant = ProductVariant::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'product_id' => $product->id,
            'base_unit_id' => $unitId,
            'sku' => $sku,
            'variant_name' => trim((string) $data['variant_name']),
            'is_default' => $isDefault,
            'selling_price' => $this->formatMoney($data['selling_price'] ?? 0),
            'cost_price' => $this->formatMoney($data['cost_price'] ?? 0),
            'min_stock_qty' => $product->product_type === 'service'
                ? '0.0000'
                : $this->formatMoney($data['min_stock_qty'] ?? 0),
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
        ]);

        if (!empty($data['barcode']) && trim((string) $data['barcode']) !== '') {
            $barcode = trim((string) $data['barcode']);
            $this->assertUniqueBarcode($tenantId, $barcode);
            ProductBarcode::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'product_variant_id' => $variant->id,
                'unit_id' => $unitId,
                'barcode' => $barcode,
                'is_primary' => true,
            ]);
        }

        return $variant->load(['baseUnit:id,symbol,name', 'barcodes.unit:id,symbol,name']);
    }

    private function upsertUnitConversionInternal(
        int $tenantId,
        Product $product,
        ?int $defaultVariantId,
        array $data
    ): ProductUnitConversion {
        $unitId = $this->resolveValidatedUnitId($tenantId, $data['unit_id'] ?? null, true);
        if ($product->base_unit_id !== null && (int) $product->base_unit_id === $unitId) {
            throw ValidationException::withMessages([
                'unit_id' => ['Satuan alternatif tidak boleh sama dengan satuan dasar produk.'],
            ]);
        }

        $factor = (float) ($data['conversion_factor'] ?? 0);
        if ($factor <= 0) {
            throw ValidationException::withMessages([
                'conversion_factor' => ['Faktor konversi satuan harus lebih besar dari nol.'],
            ]);
        }

        $existing = ProductUnitConversion::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('product_id', $product->id)
            ->where('unit_id', $unitId)
            ->first();

        if ($existing && empty($data['allow_update'])) {
            throw ValidationException::withMessages([
                'unit_id' => ['Satuan alternatif tersebut sudah terdaftar untuk produk ini.'],
            ]);
        }

        $sellingPrice = array_key_exists('selling_price', $data) && $data['selling_price'] !== null && $data['selling_price'] !== ''
            ? $this->formatMoney($data['selling_price'])
            : null;

        $payload = [
            'tenant_id' => $tenantId,
            'product_id' => $product->id,
            'product_variant_id' => $defaultVariantId,
            'unit_id' => $unitId,
            'conversion_factor' => number_format($factor, 6, '.', ''),
            'selling_price' => $sellingPrice,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
        ];

        if ($existing) {
            $existing->update($payload);
            return $existing->fresh('unit:id,symbol,name');
        }

        return ProductUnitConversion::withoutGlobalScopes()
            ->create($payload)
            ->load('unit:id,symbol,name');
    }

    private function resolveValidatedCategoryId(int $tenantId, mixed $rawCategoryId): ?int
    {
        if ($rawCategoryId === null || $rawCategoryId === '') {
            return null;
        }

        $categoryId = (int) $rawCategoryId;
        $exists = ProductCategory::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $categoryId)
            ->exists();

        if (!$exists) {
            throw ValidationException::withMessages([
                'category_id' => ['Kategori tidak ditemukan pada tenant ini.'],
            ]);
        }

        return $categoryId;
    }

    private function resolveValidatedUnitId(int $tenantId, mixed $rawUnitId, bool $required): ?int
    {
        if ($rawUnitId === null || $rawUnitId === '') {
            if ($required) {
                // Auto-resolve or create default PCS unit for tenant if none supplied
                $defaultUnit = Unit::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('is_active', true)
                    ->orderBy('id')
                    ->first();

                if ($defaultUnit) {
                    return (int) $defaultUnit->id;
                }

                $created = Unit::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'symbol' => 'PCS',
                    'name' => 'Pieces',
                    'category' => 'quantity',
                    'is_active' => true,
                ]);

                return (int) $created->id;
            }

            return null;
        }

        $unitId = (int) $rawUnitId;
        $exists = Unit::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $unitId)
            ->exists();

        if (!$exists) {
            throw ValidationException::withMessages([
                'base_unit_id' => ['Satuan tidak ditemukan pada tenant ini.'],
            ]);
        }

        return $unitId;
    }

    private function assertUniqueProductCode(int $tenantId, string $code, ?int $ignoreProductId = null): void
    {
        $exists = Product::withoutGlobalScopes()
            ->withTrashed()
            ->where('tenant_id', $tenantId)
            ->where('product_code', $code)
            ->when($ignoreProductId !== null, fn ($q) => $q->where('id', '!=', $ignoreProductId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'product_code' => ["Kode produk '{$code}' sudah digunakan pada tenant ini."],
            ]);
        }
    }

    private function assertUniqueSku(int $tenantId, string $sku, ?int $ignoreVariantId = null): void
    {
        $exists = ProductVariant::withoutGlobalScopes()
            ->withTrashed()
            ->where('tenant_id', $tenantId)
            ->where('sku', $sku)
            ->when($ignoreVariantId !== null, fn ($q) => $q->where('id', '!=', $ignoreVariantId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'sku' => ["SKU '{$sku}' sudah digunakan pada tenant ini."],
            ]);
        }
    }

    private function assertUniqueBarcode(int $tenantId, string $barcode, ?int $ignoreBarcodeId = null): void
    {
        $exists = ProductBarcode::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('barcode', $barcode)
            ->when($ignoreBarcodeId !== null, fn ($q) => $q->where('id', '!=', $ignoreBarcodeId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'barcode' => ["Barcode '{$barcode}' sudah terdaftar pada tenant ini."],
            ]);
        }
    }

    private function hasHistoricalReferences(int $tenantId, array $variantIds): bool
    {
        if (empty($variantIds)) {
            return false;
        }

        $db = DB::connection('operational');
        $schema = Schema::connection('operational');

        $tables = [
            'sale_items',
            'inventory_transaction_items',
            'purchase_items',
            'goods_receipt_items',
            'stock_transfer_items',
            'stock_adjustment_items',
        ];

        foreach ($tables as $table) {
            if ($schema->hasTable($table) && $schema->hasColumn($table, 'product_variant_id')) {
                $q = $db->table($table)->whereIn('product_variant_id', $variantIds);
                if ($schema->hasColumn($table, 'tenant_id')) {
                    $q->where('tenant_id', $tenantId);
                }
                if ($q->exists()) {
                    return true;
                }
            }
        }

        if ($schema->hasTable('inventory_balances')) {
            $hasStock = $db->table('inventory_balances')
                ->where('tenant_id', $tenantId)
                ->whereIn('product_variant_id', $variantIds)
                ->where('on_hand_qty', '!=', 0)
                ->exists();
            if ($hasStock) {
                return true;
            }
        }

        return false;
    }

    private function formatMoney(mixed $value): string
    {
        $num = is_numeric($value) ? (float) $value : 0.0;
        if ($num < 0) {
            throw ValidationException::withMessages([
                'selling_price' => ['Nilai nominal harga/stok tidak boleh bernilai negatif.'],
            ]);
        }

        return number_format($num, 4, '.', '');
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
