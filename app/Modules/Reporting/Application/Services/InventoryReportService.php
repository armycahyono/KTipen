<?php

namespace App\Modules\Reporting\Application\Services;

use Illuminate\Support\Facades\DB;

class InventoryReportService
{
    public function __construct(
        protected ReportFilterHelper $helper
    ) {}

    /**
     * Laporan Persediaan:
     * - Nilai stok dari `inventory_cost_balances` (MAC).
     * - Mengecualikan produk service dan `track_inventory = 0`.
     * - Deduplikasi shared warehouse M:N: ketika beberapa cabang berbagi gudang yang sama,
     *   total stok & nilai persediaan dihitung per `warehouse_id` unik sehingga TIDAK PERNAH dihitung ganda.
     * - Cost masking bila `$canViewCost === false`.
     */
    public function getInventoryReport(
        int $tenantId,
        array $allowedBranchIds,
        array $allowedWarehouseIds,
        bool $canViewCost,
        array $filters = []
    ): array {
        $period = $this->helper->resolvePeriod($filters, 'last_30_days');
        $branchIds = $this->helper->resolveBranchFilter(
            isset($filters['branch_id']) && $filters['branch_id'] !== '' ? (int) $filters['branch_id'] : null,
            $allowedBranchIds
        );
        $requestedWhId = isset($filters['warehouse_id']) && $filters['warehouse_id'] !== '' ? (int) $filters['warehouse_id'] : null;
        $effectiveWhIds = $this->resolveEffectiveWarehouses($tenantId, $branchIds, $allowedWarehouseIds, $requestedWhId);
        $stockFilter = strtolower((string) ($filters['stock_status'] ?? 'all')); // all | low | out
        $search = trim((string) ($filters['search'] ?? ''));
        $perPage = max(5, min(100, (int) ($filters['per_page'] ?? 20)));
        $page = max(1, (int) ($filters['page'] ?? 1));

        if (empty($effectiveWhIds)) {
            return [
                'period' => $period,
                'can_view_cost' => $canViewCost,
                'shared_warehouse_note' => 'Total persediaan dihitung per gudang unik untuk mencegah penghitungan ganda pada gudang bersama (shared warehouse).',
                'summary' => [
                    'total_sku_warehouse_rows' => 0,
                    'total_on_hand_qty' => 0.0,
                    'total_inventory_value' => $canViewCost ? 0.0 : null,
                    'low_stock_count' => 0,
                    'out_of_stock_count' => 0,
                ],
                'by_warehouse' => [],
                'by_branch' => [],
                'period_activity' => [
                    'stock_in_qty' => 0.0,
                    'stock_out_qty' => 0.0,
                    'adjustments_count' => 0,
                    'transfers_count' => 0,
                    'opnames_count' => 0,
                ],
                'items' => [
                    'items' => [],
                    'pagination' => ['current_page' => 1, 'last_page' => 1, 'per_page' => $perPage, 'total' => 0],
                ],
            ];
        }

        $db = DB::connection('operational');

        // Base stock query (deduplicated by unique warehouse_id + product_variant_id, excluding service & non-tracked)
        $baseQuery = $db->table('inventory_balances as ib')
            ->join('warehouses as w', 'w.id', '=', 'ib.warehouse_id')
            ->join('product_variants as pv', 'pv.id', '=', 'ib.product_variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->leftJoin('product_categories as pc', 'pc.id', '=', 'p.category_id')
            ->leftJoin('inventory_cost_balances as icb', function ($join) {
                $join->on('icb.tenant_id', '=', 'ib.tenant_id')
                    ->on('icb.warehouse_id', '=', 'ib.warehouse_id')
                    ->on('icb.product_variant_id', '=', 'ib.product_variant_id');
            })
            ->where('ib.tenant_id', $tenantId)
            ->whereIn('ib.warehouse_id', $effectiveWhIds)
            ->whereNull('w.deleted_at')
            ->whereNull('p.deleted_at')
            ->whereNull('pv.deleted_at')
            ->where('p.product_type', 'goods')
            ->where('p.track_inventory', true);

        // Summary aggregation in SQL (guaranteed unique per warehouse_id + variant_id)
        $summaryAgg = (clone $baseQuery)
            ->selectRaw('
                COUNT(*) as total_rows,
                COALESCE(SUM(ib.on_hand_qty), 0) as total_qty,
                COALESCE(SUM(COALESCE(icb.total_inventory_value, 0)), 0) as total_val,
                SUM(CASE WHEN ib.on_hand_qty <= 0 THEN 1 ELSE 0 END) as out_count,
                SUM(CASE WHEN ib.on_hand_qty > 0 AND ib.min_stock_qty > 0 AND ib.on_hand_qty <= ib.min_stock_qty THEN 1 ELSE 0 END) as low_count
            ')
            ->first();

        // Breakdown by warehouse
        $byWarehouse = (clone $baseQuery)
            ->selectRaw('
                ib.warehouse_id,
                w.code as warehouse_code,
                w.name as warehouse_name,
                COUNT(*) as sku_count,
                COALESCE(SUM(ib.on_hand_qty), 0) as total_qty,
                COALESCE(SUM(COALESCE(icb.total_inventory_value, 0)), 0) as total_val,
                SUM(CASE WHEN ib.on_hand_qty <= 0 THEN 1 ELSE 0 END) as out_count,
                SUM(CASE WHEN ib.on_hand_qty > 0 AND ib.min_stock_qty > 0 AND ib.on_hand_qty <= ib.min_stock_qty THEN 1 ELSE 0 END) as low_count
            ')
            ->groupBy('ib.warehouse_id', 'w.code', 'w.name')
            ->orderBy('w.name')
            ->get()
            ->map(fn ($r) => [
                'warehouse_id' => (int) $r->warehouse_id,
                'warehouse_code' => (string) $r->warehouse_code,
                'warehouse_name' => (string) $r->warehouse_name,
                'sku_count' => (int) $r->sku_count,
                'total_on_hand_qty' => round((float) $r->total_qty, 4),
                'total_inventory_value' => $canViewCost ? round((float) $r->total_val, 2) : null,
                'low_stock_count' => (int) $r->low_count,
                'out_of_stock_count' => (int) $r->out_count,
            ])->all();

        // Branch-warehouse mapping (informational: shows which warehouses serve each branch without inflating tenant summary)
        $whMap = collect($byWarehouse)->keyBy('warehouse_id');
        $branchLinks = $db->table('branch_warehouse as bw')
            ->join('branches as b', 'b.id', '=', 'bw.branch_id')
            ->select(['bw.branch_id', 'b.name as branch_name', 'b.code as branch_code', 'bw.warehouse_id'])
            ->where('bw.tenant_id', $tenantId)
            ->whereIn('bw.branch_id', $branchIds)
            ->whereIn('bw.warehouse_id', $effectiveWhIds)
            ->whereNull('b.deleted_at')
            ->get()
            ->groupBy('branch_id');

        $byBranch = $branchLinks->map(function ($links, $bId) use ($whMap) {
            $first = $links->first();
            $whIds = $links->pluck('warehouse_id')->unique()->values();
            $qty = 0.0;
            $val = 0.0;
            $hasCost = true;
            foreach ($whIds as $wid) {
                $w = $whMap->get($wid);
                if ($w) {
                    $qty += (float) $w['total_on_hand_qty'];
                    if ($w['total_inventory_value'] === null) {
                        $hasCost = false;
                    } else {
                        $val += (float) $w['total_inventory_value'];
                    }
                }
            }
            return [
                'branch_id' => (int) $bId,
                'branch_code' => (string) $first->branch_code,
                'branch_name' => (string) $first->branch_name,
                'warehouse_ids' => $whIds->map(fn ($id) => (int) $id)->all(),
                'accessible_stock_qty' => round($qty, 4),
                'accessible_inventory_value' => $hasCost ? round($val, 2) : null,
            ];
        })->values()->all();

        // Period stock activity summary (movements in/out, adjustments, transfers, opnames)
        $movAgg = $db->table('inventory_transaction_items as iti')
            ->join('inventory_transactions as itx', 'itx.id', '=', 'iti.inventory_transaction_id')
            ->selectRaw('COALESCE(SUM(iti.quantity_in), 0) as total_in, COALESCE(SUM(iti.quantity_out), 0) as total_out')
            ->where('iti.tenant_id', $tenantId)
            ->whereIn('itx.warehouse_id', $effectiveWhIds)
            ->whereBetween('itx.transaction_date', [$period['start_at'], $period['end_at']])
            ->first();

        $adjCount = (int) $db->table('stock_adjustments')
            ->where('tenant_id', $tenantId)
            ->whereIn('warehouse_id', $effectiveWhIds)
            ->where('status', 'posted')
            ->whereBetween('adjustment_date', [$period['start_date'], $period['end_date']])
            ->count();

        $transferCount = (int) $db->table('stock_transfers')
            ->where('tenant_id', $tenantId)
            ->where(function ($q) use ($effectiveWhIds) {
                $q->whereIn('source_warehouse_id', $effectiveWhIds)
                    ->orWhereIn('destination_warehouse_id', $effectiveWhIds);
            })
            ->where('status', 'completed')
            ->whereBetween('transfer_date', [$period['start_date'], $period['end_date']])
            ->count();

        $opnameCount = (int) $db->table('stock_opnames')
            ->where('tenant_id', $tenantId)
            ->whereIn('warehouse_id', $effectiveWhIds)
            ->where('status', 'posted')
            ->whereBetween('opname_date', [$period['start_date'], $period['end_date']])
            ->count();

        // Paginated stock items
        $itemsQuery = (clone $baseQuery)
            ->select([
                'ib.id', 'ib.warehouse_id', 'w.name as warehouse_name',
                'p.id as product_id', 'p.product_name', 'pc.name as category_name',
                'pv.id as product_variant_id', 'pv.sku', 'pv.variant_name',
                'ib.on_hand_qty', 'ib.min_stock_qty',
                'icb.average_unit_cost', 'icb.total_inventory_value',
            ])
            ->when($stockFilter === 'out', fn ($q) => $q->where('ib.on_hand_qty', '<=', 0))
            ->when($stockFilter === 'low', fn ($q) => $q->where('ib.on_hand_qty', '>', 0)->where('ib.min_stock_qty', '>', 0)->whereColumn('ib.on_hand_qty', '<=', 'ib.min_stock_qty'))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%' . $search . '%';
                $q->where(function ($sub) use ($like) {
                    $sub->where('p.product_name', 'like', $like)
                        ->orWhere('pv.sku', 'like', $like)
                        ->orWhere('w.name', 'like', $like);
                });
            })
            ->orderBy('ib.on_hand_qty')
            ->orderBy('p.product_name');

        $paginator = $itemsQuery->paginate($perPage, ['*'], 'page', $page);

        return [
            'period' => $period,
            'can_view_cost' => $canViewCost,
            'shared_warehouse_note' => 'Total persediaan dihitung per gudang unik untuk mencegah penghitungan ganda pada gudang bersama (shared warehouse).',
            'summary' => [
                'total_sku_warehouse_rows' => (int) ($summaryAgg->total_rows ?? 0),
                'total_on_hand_qty' => round((float) ($summaryAgg->total_qty ?? 0), 4),
                'total_inventory_value' => $canViewCost ? round((float) ($summaryAgg->total_val ?? 0), 2) : null,
                'low_stock_count' => (int) ($summaryAgg->low_count ?? 0),
                'out_of_stock_count' => (int) ($summaryAgg->out_count ?? 0),
            ],
            'by_warehouse' => $byWarehouse,
            'by_branch' => $byBranch,
            'period_activity' => [
                'stock_in_qty' => round((float) ($movAgg->total_in ?? 0), 4),
                'stock_out_qty' => round((float) ($movAgg->total_out ?? 0), 4),
                'adjustments_count' => $adjCount,
                'transfers_count' => $transferCount,
                'opnames_count' => $opnameCount,
            ],
            'items' => [
                'items' => collect($paginator->items())->map(function ($r) use ($canViewCost) {
                    $qty = round((float) $r->on_hand_qty, 4);
                    $min = round((float) $r->min_stock_qty, 4);
                    $status = $qty <= 0 ? 'out_of_stock' : ($min > 0 && $qty <= $min ? 'low_stock' : 'normal');
                    return [
                        'id' => (int) $r->id,
                        'warehouse_id' => (int) $r->warehouse_id,
                        'warehouse_name' => (string) $r->warehouse_name,
                        'product_id' => (int) $r->product_id,
                        'product_variant_id' => (int) $r->product_variant_id,
                        'product_name' => (string) $r->product_name,
                        'variant_name' => $r->variant_name ? (string) $r->variant_name : null,
                        'sku' => (string) ($r->sku ?? ''),
                        'category_name' => (string) ($r->category_name ?? 'Tanpa Kategori'),
                        'on_hand_qty' => $qty,
                        'min_stock_qty' => $min,
                        'stock_status' => $status,
                        'average_unit_cost' => $canViewCost ? round((float) ($r->average_unit_cost ?? 0), 4) : null,
                        'total_inventory_value' => $canViewCost ? round((float) ($r->total_inventory_value ?? 0), 2) : null,
                    ];
                })->all(),
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                ],
            ],
        ];
    }

    /**
     * Paginated stock movement ledger for Reporting.
     */
    public function getInventoryMovements(
        int $tenantId,
        array $allowedBranchIds,
        array $allowedWarehouseIds,
        bool $canViewCost,
        array $filters = []
    ): array {
        $period = $this->helper->resolvePeriod($filters, 'last_30_days');
        $branchIds = $this->helper->resolveBranchFilter(
            isset($filters['branch_id']) && $filters['branch_id'] !== '' ? (int) $filters['branch_id'] : null,
            $allowedBranchIds
        );
        $requestedWhId = isset($filters['warehouse_id']) && $filters['warehouse_id'] !== '' ? (int) $filters['warehouse_id'] : null;
        $effectiveWhIds = $this->resolveEffectiveWarehouses($tenantId, $branchIds, $allowedWarehouseIds, $requestedWhId);
        $txType = isset($filters['transaction_type']) && $filters['transaction_type'] !== '' ? trim((string) $filters['transaction_type']) : null;
        $perPage = max(5, min(100, (int) ($filters['per_page'] ?? 20)));
        $page = max(1, (int) ($filters['page'] ?? 1));

        if (empty($effectiveWhIds)) {
            return [
                'period' => $period,
                'can_view_cost' => $canViewCost,
                'items' => [],
                'pagination' => ['current_page' => 1, 'last_page' => 1, 'per_page' => $perPage, 'total' => 0],
            ];
        }

        $paginator = DB::connection('operational')
            ->table('inventory_transaction_items as iti')
            ->join('inventory_transactions as itx', 'itx.id', '=', 'iti.inventory_transaction_id')
            ->join('warehouses as w', 'w.id', '=', 'itx.warehouse_id')
            ->join('products as p', 'p.id', '=', 'iti.product_id')
            ->leftJoin('product_variants as pv', 'pv.id', '=', 'iti.product_variant_id')
            ->leftJoin('users as u', 'u.id', '=', 'itx.user_id')
            ->select([
                'iti.id', 'itx.transaction_number', 'itx.transaction_type', 'itx.transaction_date',
                'itx.warehouse_id', 'w.name as warehouse_name',
                'p.product_name', 'pv.sku', 'pv.variant_name',
                'iti.quantity_in', 'iti.quantity_out', 'iti.balance_after',
                'iti.unit_cost', 'iti.total_cost', 'itx.notes', 'u.name as actor_name',
            ])
            ->where('iti.tenant_id', $tenantId)
            ->whereIn('itx.warehouse_id', $effectiveWhIds)
            ->whereBetween('itx.transaction_date', [$period['start_at'], $period['end_at']])
            ->when($txType, fn ($q) => $q->where('itx.transaction_type', $txType))
            ->orderByDesc('itx.transaction_date')
            ->orderByDesc('iti.id')
            ->paginate($perPage, ['*'], 'page', $page);

        return [
            'period' => $period,
            'can_view_cost' => $canViewCost,
            'items' => collect($paginator->items())->map(fn ($r) => [
                'id' => (int) $r->id,
                'transaction_number' => (string) $r->transaction_number,
                'transaction_type' => (string) $r->transaction_type,
                'transaction_date' => (string) $r->transaction_date,
                'warehouse_id' => (int) $r->warehouse_id,
                'warehouse_name' => (string) $r->warehouse_name,
                'product_name' => (string) $r->product_name,
                'sku' => (string) ($r->sku ?? ''),
                'variant_name' => $r->variant_name ? (string) $r->variant_name : null,
                'quantity_in' => round((float) $r->quantity_in, 4),
                'quantity_out' => round((float) $r->quantity_out, 4),
                'balance_after' => round((float) $r->balance_after, 4),
                'unit_cost' => $canViewCost ? round((float) $r->unit_cost, 4) : null,
                'total_cost' => $canViewCost ? round((float) $r->total_cost, 2) : null,
                'notes' => $r->notes ? (string) $r->notes : null,
                'actor_name' => (string) ($r->actor_name ?? '-'),
            ])->all(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];
    }

    /**
     * Resolve deduplicated warehouse IDs accessible by user & intersecting selected branches.
     *
     * @param int[] $branchIds
     * @param int[] $allowedWarehouseIds
     * @return int[]
     */
    public function resolveEffectiveWarehouses(
        int $tenantId,
        array $branchIds,
        array $allowedWarehouseIds,
        ?int $requestedWarehouseId = null
    ): array {
        $allowedWh = $this->helper->resolveWarehouseFilter($requestedWarehouseId, $allowedWarehouseIds);
        if (empty($allowedWh)) {
            return [];
        }

        if (empty($branchIds)) {
            return [];
        }

        $branchLinkedWh = DB::connection('operational')
            ->table('branch_warehouse')
            ->where('tenant_id', $tenantId)
            ->whereIn('branch_id', $branchIds)
            ->pluck('warehouse_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->all();

        $intersect = array_values(array_unique(array_intersect($allowedWh, $branchLinkedWh)));
        if ($requestedWarehouseId !== null && !in_array($requestedWarehouseId, $intersect, true)) {
            return [];
        }

        return $intersect;
    }
}
