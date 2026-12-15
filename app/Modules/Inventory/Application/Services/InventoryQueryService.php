<?php

namespace App\Modules\Inventory\Application\Services;

use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use App\Modules\Inventory\Domain\Enums\StockMovementType;
use App\Modules\Inventory\Domain\Models\InventoryBalance;
use App\Modules\Inventory\Domain\Models\InventoryTransaction;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryQueryService
{
    public function __construct(
        protected StockLedgerService $ledger
    ) {}

    public function summary(
        int $tenantId,
        array $allowedWarehouseIds,
        bool $canViewCost,
        ?int $warehouseId = null
    ): array {
        $scopedWarehouses = $this->scopeWarehouseIds($allowedWarehouseIds, $warehouseId);
        if (empty($scopedWarehouses)) {
            return [
                'total_tracked_items' => 0,
                'total_units_on_hand' => '0.0000',
                'total_inventory_value' => $canViewCost ? '0.0000' : null,
                'low_stock_count' => 0,
                'out_of_stock_count' => 0,
                'can_view_cost' => $canViewCost,
            ];
        }

        $rows = DB::connection('operational')
            ->table('inventory_balances as ib')
            ->join('product_variants as pv', 'pv.id', '=', 'ib.product_variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->leftJoin('inventory_cost_balances as icb', function ($join) {
                $join->on('icb.warehouse_id', '=', 'ib.warehouse_id')
                    ->on('icb.product_variant_id', '=', 'ib.product_variant_id')
                    ->on('icb.tenant_id', '=', 'ib.tenant_id');
            })
            ->where('ib.tenant_id', $tenantId)
            ->whereIn('ib.warehouse_id', $scopedWarehouses)
            ->where('p.tenant_id', $tenantId)
            ->where('p.product_type', 'goods')
            ->where('p.track_inventory', true)
            ->whereNull('p.deleted_at')
            ->whereNull('pv.deleted_at')
            ->select([
                'ib.on_hand_qty',
                'ib.min_stock_qty',
                'icb.total_inventory_value',
            ])
            ->get();

        $tracked = 0;
        $totalUnits = '0.0000';
        $totalValue = '0.0000';
        $lowStock = 0;
        $outOfStock = 0;

        foreach ($rows as $row) {
            $qty = $this->ledger->toDecimal($row->on_hand_qty, 4);
            $min = $this->ledger->toDecimal($row->min_stock_qty, 4);
            $val = $this->ledger->toDecimal($row->total_inventory_value ?? 0, 4);

            if (bccomp($qty, '0', 4) > 0) {
                $tracked++;
            }
            $totalUnits = bcadd($totalUnits, $qty, 4);
            $totalValue = bcadd($totalValue, $val, 4);

            if (bccomp($qty, '0', 4) <= 0) {
                $outOfStock++;
            } elseif (bccomp($min, '0', 4) > 0 && bccomp($qty, $min, 4) <= 0) {
                $lowStock++;
            }
        }

        return [
            'total_tracked_items' => $tracked,
            'total_units_on_hand' => $totalUnits,
            'total_inventory_value' => $canViewCost ? $totalValue : null,
            'low_stock_count' => $lowStock,
            'out_of_stock_count' => $outOfStock,
            'can_view_cost' => $canViewCost,
        ];
    }

    public function balances(
        int $tenantId,
        array $allowedWarehouseIds,
        bool $canViewCost,
        array $filters = []
    ): LengthAwarePaginator {
        $warehouseId = !empty($filters['warehouse_id']) ? (int) $filters['warehouse_id'] : null;
        $categoryId = !empty($filters['category_id']) ? (int) $filters['category_id'] : null;
        $search = trim((string) ($filters['search'] ?? $filters['q'] ?? ''));
        $stockStatus = (string) ($filters['stock_status'] ?? 'all'); // all, normal, low_stock, out_of_stock
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 20)));

        $scopedWarehouses = $this->scopeWarehouseIds($allowedWarehouseIds, $warehouseId);

        $query = DB::connection('operational')
            ->table('inventory_balances as ib')
            ->join('warehouses as w', 'w.id', '=', 'ib.warehouse_id')
            ->join('product_variants as pv', 'pv.id', '=', 'ib.product_variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->leftJoin('product_categories as pc', 'pc.id', '=', 'p.category_id')
            ->leftJoin('units as u', 'u.id', '=', 'pv.base_unit_id')
            ->leftJoin('inventory_cost_balances as icb', function ($join) {
                $join->on('icb.warehouse_id', '=', 'ib.warehouse_id')
                    ->on('icb.product_variant_id', '=', 'ib.product_variant_id')
                    ->on('icb.tenant_id', '=', 'ib.tenant_id');
            })
            ->where('ib.tenant_id', $tenantId)
            ->where('p.tenant_id', $tenantId)
            ->where('p.product_type', 'goods')
            ->where('p.track_inventory', true)
            ->whereNull('p.deleted_at')
            ->whereNull('pv.deleted_at');

        if (empty($scopedWarehouses)) {
            $query->whereRaw('1 = 0');
        } else {
            $query->whereIn('ib.warehouse_id', $scopedWarehouses);
        }

        if ($categoryId !== null) {
            $query->where('p.category_id', $categoryId);
        }

        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $query->where(function ($q) use ($escaped) {
                $q->where('p.product_name', 'like', "%{$escaped}%")
                    ->orWhere('p.product_code', 'like', "%{$escaped}%")
                    ->orWhere('pv.sku', 'like', "%{$escaped}%")
                    ->orWhere('pv.variant_name', 'like', "%{$escaped}%");
            });
        }

        if ($stockStatus === 'out_of_stock') {
            $query->where('ib.on_hand_qty', '<=', 0);
        } elseif ($stockStatus === 'low_stock') {
            $query->where('ib.on_hand_qty', '>', 0)
                ->where('ib.min_stock_qty', '>', 0)
                ->whereColumn('ib.on_hand_qty', '<=', 'ib.min_stock_qty');
        } elseif ($stockStatus === 'normal') {
            $query->where('ib.on_hand_qty', '>', 0)
                ->where(function ($q) {
                    $q->where('ib.min_stock_qty', '<=', 0)
                        ->orWhereColumn('ib.on_hand_qty', '>', 'ib.min_stock_qty');
                });
        }

        $paginator = $query
            ->select([
                'ib.id',
                'ib.warehouse_id',
                'w.code as warehouse_code',
                'w.name as warehouse_name',
                'p.id as product_id',
                'p.product_code',
                'p.product_name',
                'pc.id as category_id',
                'pc.name as category_name',
                'pv.id as product_variant_id',
                'pv.sku',
                'pv.variant_name',
                'u.id as base_unit_id',
                'u.symbol as unit_symbol',
                'u.name as unit_name',
                'ib.on_hand_qty',
                'ib.reserved_qty',
                'ib.available_qty',
                'ib.min_stock_qty',
                'ib.updated_at',
                DB::raw('COALESCE(icb.average_unit_cost, 0) as average_unit_cost'),
                DB::raw('COALESCE(icb.total_inventory_value, 0) as total_inventory_value'),
            ])
            ->orderBy('p.product_name')
            ->orderBy('w.name')
            ->paginate($perPage);

        $paginator->getCollection()->transform(function ($row) use ($canViewCost) {
            $qty = $this->ledger->toDecimal($row->on_hand_qty, 4);
            $min = $this->ledger->toDecimal($row->min_stock_qty, 4);
            $status = 'normal';
            if (bccomp($qty, '0', 4) <= 0) {
                $status = 'out_of_stock';
            } elseif (bccomp($min, '0', 4) > 0 && bccomp($qty, $min, 4) <= 0) {
                $status = 'low_stock';
            }

            return [
                'id' => (int) $row->id,
                'warehouse_id' => (int) $row->warehouse_id,
                'warehouse_code' => $row->warehouse_code,
                'warehouse_name' => $row->warehouse_name,
                'product_id' => (int) $row->product_id,
                'product_code' => $row->product_code,
                'product_name' => $row->product_name,
                'category_id' => $row->category_id ? (int) $row->category_id : null,
                'category_name' => $row->category_name,
                'product_variant_id' => (int) $row->product_variant_id,
                'sku' => $row->sku,
                'variant_name' => $row->variant_name,
                'base_unit_id' => $row->base_unit_id ? (int) $row->base_unit_id : null,
                'unit_symbol' => $row->unit_symbol,
                'unit_name' => $row->unit_name,
                'on_hand_qty' => $qty,
                'reserved_qty' => $this->ledger->toDecimal($row->reserved_qty, 4),
                'available_qty' => $this->ledger->toDecimal($row->available_qty, 4),
                'min_stock_qty' => $min,
                'average_cost' => $canViewCost ? $this->ledger->toDecimal($row->average_unit_cost, 4) : null,
                'inventory_value' => $canViewCost ? $this->ledger->toDecimal($row->total_inventory_value, 4) : null,
                'stock_status' => $status,
                'updated_at' => $row->updated_at,
            ];
        });

        return $paginator;
    }

    public function ledger(
        int $tenantId,
        array $allowedWarehouseIds,
        bool $canViewCost,
        array $filters = []
    ): LengthAwarePaginator {
        $warehouseId = !empty($filters['warehouse_id']) ? (int) $filters['warehouse_id'] : null;
        $productVariantId = !empty($filters['product_variant_id']) ? (int) $filters['product_variant_id'] : null;
        $transactionType = (string) ($filters['transaction_type'] ?? '');
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 20)));

        $scopedWarehouses = $this->scopeWarehouseIds($allowedWarehouseIds, $warehouseId);

        $query = DB::connection('operational')
            ->table('inventory_transactions as itx')
            ->join('inventory_transaction_items as itxi', 'itxi.inventory_transaction_id', '=', 'itx.id')
            ->join('warehouses as w', 'w.id', '=', 'itx.warehouse_id')
            ->join('product_variants as pv', 'pv.id', '=', 'itxi.product_variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->leftJoin('users as u', 'u.id', '=', 'itx.user_id')
            ->where('itx.tenant_id', $tenantId);

        if (empty($scopedWarehouses)) {
            $query->whereRaw('1 = 0');
        } else {
            $query->whereIn('itx.warehouse_id', $scopedWarehouses);
        }

        if ($productVariantId !== null) {
            $query->where('itxi.product_variant_id', $productVariantId);
        }

        if ($transactionType !== '') {
            $query->where('itx.transaction_type', $transactionType);
        }

        if (!empty($filters['date_from'])) {
            $query->whereDate('itx.transaction_date', '>=', (string) $filters['date_from']);
        }

        if (!empty($filters['date_to'])) {
            $query->whereDate('itx.transaction_date', '<=', (string) $filters['date_to']);
        }

        $paginator = $query
            ->select([
                'itx.id',
                'itx.transaction_number',
                'itx.transaction_type',
                'itx.reference_type',
                'itx.reference_id',
                'itx.reversed_transaction_id',
                'itx.transaction_date',
                'itx.notes',
                'itx.warehouse_id',
                'w.code as warehouse_code',
                'w.name as warehouse_name',
                'p.id as product_id',
                'p.product_code',
                'p.product_name',
                'pv.id as product_variant_id',
                'pv.sku',
                'pv.variant_name',
                'itxi.quantity_in',
                'itxi.quantity_out',
                'itxi.quantity_delta',
                'itxi.balance_after',
                'itxi.unit_cost',
                'itxi.total_cost',
                'u.name as created_by_name',
                'itx.created_at',
            ])
            ->orderByDesc('itx.id')
            ->paginate($perPage);

        $paginator->getCollection()->transform(function ($row) use ($canViewCost) {
            return [
                'id' => (int) $row->id,
                'transaction_number' => $row->transaction_number,
                'transaction_type' => $row->transaction_type,
                'reference_type' => $row->reference_type,
                'reference_id' => $row->reference_id ? (int) $row->reference_id : null,
                'reversed_transaction_id' => $row->reversed_transaction_id ? (int) $row->reversed_transaction_id : null,
                'transaction_date' => $row->transaction_date,
                'notes' => $row->notes,
                'warehouse_id' => (int) $row->warehouse_id,
                'warehouse_code' => $row->warehouse_code,
                'warehouse_name' => $row->warehouse_name,
                'product_id' => (int) $row->product_id,
                'product_code' => $row->product_code,
                'product_name' => $row->product_name,
                'product_variant_id' => (int) $row->product_variant_id,
                'sku' => $row->sku,
                'variant_name' => $row->variant_name,
                'quantity_in' => $this->ledger->toDecimal($row->quantity_in, 4),
                'quantity_out' => $this->ledger->toDecimal($row->quantity_out, 4),
                'quantity_delta' => $this->ledger->toDecimal($row->quantity_delta, 4),
                'balance_after' => $this->ledger->toDecimal($row->balance_after, 4),
                'unit_cost' => $canViewCost ? $this->ledger->toDecimal($row->unit_cost, 4) : null,
                'total_cost' => $canViewCost ? $this->ledger->toDecimal($row->total_cost, 4) : null,
                'created_by_name' => $row->created_by_name,
                'created_at' => $row->created_at,
            ];
        });

        return $paginator;
    }

    public function ledgerDetail(int $tenantId, int $transactionId, array $allowedWarehouseIds, bool $canViewCost): array
    {
        $tx = InventoryTransaction::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $transactionId)
            ->with(['warehouse:id,code,name', 'user:id,name', 'items.product:id,product_code,product_name', 'items.variant:id,sku,variant_name'])
            ->firstOrFail();

        if (!in_array((int) $tx->warehouse_id, $allowedWarehouseIds, true)) {
            abort(403, 'Anda tidak memiliki akses ke gudang pada transaksi stok ini.');
        }

        return [
            'id' => (int) $tx->id,
            'transaction_number' => $tx->transaction_number,
            'transaction_type' => $tx->transaction_type,
            'reference_type' => $tx->reference_type,
            'reference_id' => $tx->reference_id,
            'reversed_transaction_id' => $tx->reversed_transaction_id,
            'transaction_date' => $tx->transaction_date,
            'notes' => $tx->notes,
            'warehouse' => $tx->warehouse,
            'created_by' => $tx->user,
            'items' => $tx->items->map(fn ($item) => [
                'id' => (int) $item->id,
                'product' => $item->product,
                'variant' => $item->variant,
                'quantity_in' => $this->ledger->toDecimal($item->quantity_in, 4),
                'quantity_out' => $this->ledger->toDecimal($item->quantity_out, 4),
                'quantity_delta' => $this->ledger->toDecimal($item->quantity_delta, 4),
                'balance_after' => $this->ledger->toDecimal($item->balance_after, 4),
                'unit_cost' => $canViewCost ? $this->ledger->toDecimal($item->unit_cost, 4) : null,
                'total_cost' => $canViewCost ? $this->ledger->toDecimal($item->total_cost, 4) : null,
            ])->values()->all(),
        ];
    }

    public function updateMinimumStock(
        int $tenantId,
        int $productId,
        ?int $variantId,
        ?int $warehouseId,
        mixed $minStockQty,
        array $allowedWarehouseIds,
        ?int $branchId,
        ?int $userId
    ): array {
        $minStr = $this->ledger->toDecimal($minStockQty, 4);
        if (bccomp($minStr, '0', 4) < 0) {
            throw ValidationException::withMessages([
                'min_stock_qty' => ['Stok minimum tidak boleh bernilai negatif.'],
            ]);
        }

        $product = Product::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $productId)
            ->firstOrFail();

        if ($product->product_type === 'service' || !$product->track_inventory) {
            throw ValidationException::withMessages([
                'product_id' => ['Produk jasa tidak mendukung pengaturan stok minimum.'],
            ]);
        }

        $variant = ProductVariant::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('product_id', $product->id)
            ->when($variantId !== null, fn ($q) => $q->where('id', $variantId))
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->firstOrFail();

        if ($warehouseId !== null) {
            if (!in_array($warehouseId, $allowedWarehouseIds, true)) {
                abort(403, 'Anda tidak memiliki akses ke gudang ini.');
            }
            $this->ledger->resolveActiveWarehouse($tenantId, $warehouseId);

            [$balance] = $this->ledger->lockOrCreateBalances($tenantId, $warehouseId, $variant);
            $oldMin = $this->ledger->toDecimal($balance->min_stock_qty, 4);
            $balance->update([
                'min_stock_qty' => $minStr,
                'reorder_point_qty' => $minStr,
            ]);

            $this->ledger->logAudit($tenantId, $branchId, $userId, 'MINIMUM_STOCK_UPDATED', 'InventoryBalance', $balance->id, "Mengubah stok minimum {$product->product_name} di gudang #{$warehouseId} menjadi {$minStr}.", ['min_stock_qty' => $oldMin], ['min_stock_qty' => $minStr]);

            return [
                'product_id' => (int) $product->id,
                'product_variant_id' => (int) $variant->id,
                'warehouse_id' => $warehouseId,
                'min_stock_qty' => $minStr,
            ];
        }

        $oldMin = $this->ledger->toDecimal($variant->min_stock_qty, 4);
        $variant->update(['min_stock_qty' => $minStr]);

        InventoryBalance::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('product_variant_id', $variant->id)
            ->when(!empty($allowedWarehouseIds), fn ($q) => $q->whereIn('warehouse_id', $allowedWarehouseIds))
            ->update([
                'min_stock_qty' => $minStr,
                'reorder_point_qty' => $minStr,
            ]);

        $this->ledger->logAudit($tenantId, $branchId, $userId, 'MINIMUM_STOCK_UPDATED', 'ProductVariant', $variant->id, "Mengubah stok minimum global produk {$product->product_name} menjadi {$minStr}.", ['min_stock_qty' => $oldMin], ['min_stock_qty' => $minStr]);

        return [
            'product_id' => (int) $product->id,
            'product_variant_id' => (int) $variant->id,
            'warehouse_id' => null,
            'min_stock_qty' => $minStr,
        ];
    }

    private function scopeWarehouseIds(array $allowedWarehouseIds, ?int $requestedWarehouseId): array
    {
        if (empty($allowedWarehouseIds)) {
            return [];
        }

        if ($requestedWarehouseId !== null) {
            if (!in_array($requestedWarehouseId, $allowedWarehouseIds, true)) {
                abort(403, 'Anda tidak memiliki akses ke gudang yang diminta.');
            }
            return [$requestedWarehouseId];
        }

        return $allowedWarehouseIds;
    }
}
