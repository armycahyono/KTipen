<?php

namespace App\Modules\Reporting\Application\Services;

use Illuminate\Support\Facades\DB;

class ProcurementReportService
{
    public function __construct(
        protected ReportFilterHelper $helper
    ) {}

    /**
     * Laporan Pembelian:
     * - Memisahkan dokumen `received` (diakui sebagai pembelian diterima), `draft`, dan `cancelled`.
     * - Menyertakan retur pembelian (`purchase_returns`) dan pembayaran supplier (`supplier_payments`).
     * - Pembayaran supplier TIDAK dihitung sebagai transaksi pembelian baru.
     */
    public function getProcurementReport(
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
        $whIds = $this->helper->resolveWarehouseFilter(
            isset($filters['warehouse_id']) && $filters['warehouse_id'] !== '' ? (int) $filters['warehouse_id'] : null,
            $allowedWarehouseIds
        );
        $supplierId = isset($filters['supplier_id']) && $filters['supplier_id'] !== '' ? (int) $filters['supplier_id'] : null;
        $perPage = max(5, min(100, (int) ($filters['per_page'] ?? 20)));
        $page = max(1, (int) ($filters['page'] ?? 1));

        if (empty($branchIds) || empty($whIds)) {
            return $this->emptyResponse($period, $canViewCost, $perPage);
        }

        $summary = $this->computeSummary($tenantId, $branchIds, $whIds, $period['start_date'], $period['end_date'], $supplierId, $canViewCost);
        $db = DB::connection('operational');

        // By supplier (received only for admitted procurement totals)
        $bySupplier = $db->table('purchase_orders as po')
            ->join('suppliers as s', 's.id', '=', 'po.supplier_id')
            ->selectRaw('
                po.supplier_id,
                s.name as supplier_name,
                COUNT(*) as received_count,
                COALESCE(SUM(po.total_amount), 0) as total_amount,
                COALESCE(SUM(po.paid_amount), 0) as paid_amount
            ')
            ->where('po.tenant_id', $tenantId)
            ->whereNull('po.deleted_at')
            ->where('po.status', 'received')
            ->whereIn('po.branch_id', $branchIds)
            ->whereIn('po.warehouse_id', $whIds)
            ->whereBetween('po.po_date', [$period['start_date'], $period['end_date']])
            ->when($supplierId, fn ($q) => $q->where('po.supplier_id', $supplierId))
            ->groupBy('po.supplier_id', 's.name')
            ->orderByDesc('total_amount')
            ->get()
            ->map(function ($r) use ($canViewCost) {
                $total = round((float) $r->total_amount, 2);
                $paid = round((float) $r->paid_amount, 2);
                return [
                    'supplier_id' => (int) $r->supplier_id,
                    'supplier_name' => (string) $r->supplier_name,
                    'received_count' => (int) $r->received_count,
                    'total_amount' => $canViewCost ? $total : null,
                    'paid_amount' => $canViewCost ? $paid : null,
                    'outstanding_amount' => $canViewCost ? round(max(0, $total - $paid), 2) : null,
                ];
            })->all();

        // By branch / warehouse
        $byWarehouse = $db->table('purchase_orders as po')
            ->join('branches as b', 'b.id', '=', 'po.branch_id')
            ->join('warehouses as w', 'w.id', '=', 'po.warehouse_id')
            ->selectRaw('po.branch_id, b.name as branch_name, po.warehouse_id, w.name as warehouse_name, COUNT(*) as received_count, COALESCE(SUM(po.total_amount), 0) as total_amount')
            ->where('po.tenant_id', $tenantId)
            ->whereNull('po.deleted_at')
            ->where('po.status', 'received')
            ->whereIn('po.branch_id', $branchIds)
            ->whereIn('po.warehouse_id', $whIds)
            ->whereBetween('po.po_date', [$period['start_date'], $period['end_date']])
            ->when($supplierId, fn ($q) => $q->where('po.supplier_id', $supplierId))
            ->groupBy('po.branch_id', 'b.name', 'po.warehouse_id', 'w.name')
            ->orderByDesc('total_amount')
            ->get()
            ->map(fn ($r) => [
                'branch_id' => (int) $r->branch_id,
                'branch_name' => (string) $r->branch_name,
                'warehouse_id' => (int) $r->warehouse_id,
                'warehouse_name' => (string) $r->warehouse_name,
                'received_count' => (int) $r->received_count,
                'total_amount' => $canViewCost ? round((float) $r->total_amount, 2) : null,
            ])->all();

        // By product (received only)
        $byProduct = $db->table('purchase_order_items as poi')
            ->join('purchase_orders as po', 'po.id', '=', 'poi.purchase_order_id')
            ->selectRaw('
                poi.product_id,
                poi.product_variant_id,
                MAX(poi.product_name_snapshot) as product_name,
                MAX(poi.sku_snapshot) as sku,
                COALESCE(SUM(poi.base_quantity), 0) as total_base_qty,
                COALESCE(SUM(poi.subtotal), 0) as total_amount
            ')
            ->where('poi.tenant_id', $tenantId)
            ->whereNull('po.deleted_at')
            ->where('po.status', 'received')
            ->whereIn('po.branch_id', $branchIds)
            ->whereIn('po.warehouse_id', $whIds)
            ->whereBetween('po.po_date', [$period['start_date'], $period['end_date']])
            ->when($supplierId, fn ($q) => $q->where('po.supplier_id', $supplierId))
            ->groupBy('poi.product_id', 'poi.product_variant_id')
            ->orderByDesc('total_amount')
            ->limit(25)
            ->get()
            ->map(fn ($r) => [
                'product_id' => (int) $r->product_id,
                'product_variant_id' => $r->product_variant_id ? (int) $r->product_variant_id : null,
                'product_name' => (string) ($r->product_name ?? '-'),
                'sku' => (string) ($r->sku ?? ''),
                'total_base_qty' => round((float) $r->total_base_qty, 4),
                'total_amount' => $canViewCost ? round((float) $r->total_amount, 2) : null,
            ])->all();

        // Paginated purchase documents list
        $paginator = $db->table('purchase_orders as po')
            ->leftJoin('suppliers as s', 's.id', '=', 'po.supplier_id')
            ->leftJoin('branches as b', 'b.id', '=', 'po.branch_id')
            ->leftJoin('warehouses as w', 'w.id', '=', 'po.warehouse_id')
            ->select([
                'po.id', 'po.po_number', 'po.po_date', 'po.status', 'po.payment_status',
                'po.total_amount', 'po.paid_amount', 's.name as supplier_name',
                'b.name as branch_name', 'w.name as warehouse_name',
            ])
            ->where('po.tenant_id', $tenantId)
            ->whereNull('po.deleted_at')
            ->whereIn('po.branch_id', $branchIds)
            ->whereIn('po.warehouse_id', $whIds)
            ->whereBetween('po.po_date', [$period['start_date'], $period['end_date']])
            ->when($supplierId, fn ($q) => $q->where('po.supplier_id', $supplierId))
            ->orderByDesc('po.po_date')
            ->orderByDesc('po.id')
            ->paginate($perPage, ['*'], 'page', $page);

        return [
            'period' => $period,
            'can_view_cost' => $canViewCost,
            'summary' => $summary,
            'by_supplier' => $bySupplier,
            'by_warehouse' => $byWarehouse,
            'by_product' => $byProduct,
            'purchases' => [
                'items' => collect($paginator->items())->map(function ($r) use ($canViewCost) {
                    $total = round((float) $r->total_amount, 2);
                    $paid = round((float) $r->paid_amount, 2);
                    return [
                        'id' => (int) $r->id,
                        'po_number' => (string) $r->po_number,
                        'po_date' => (string) $r->po_date,
                        'supplier_name' => (string) ($r->supplier_name ?? '-'),
                        'branch_name' => (string) ($r->branch_name ?? '-'),
                        'warehouse_name' => (string) ($r->warehouse_name ?? '-'),
                        'status' => (string) $r->status,
                        'payment_status' => (string) $r->payment_status,
                        'total_amount' => $canViewCost ? $total : null,
                        'paid_amount' => $canViewCost ? $paid : null,
                        'outstanding_amount' => $canViewCost ? round(max(0, $total - $paid), 2) : null,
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

    public function computeSummary(
        int $tenantId,
        array $branchIds,
        array $whIds,
        string $startDate,
        string $endDate,
        ?int $supplierId = null,
        bool $canViewCost = true
    ): array {
        $db = DB::connection('operational');

        $poAgg = $db->table('purchase_orders')
            ->selectRaw("
                SUM(CASE WHEN status = 'received' THEN 1 ELSE 0 END) as received_count,
                COALESCE(SUM(CASE WHEN status = 'received' THEN total_amount ELSE 0 END), 0) as received_total,
                COALESCE(SUM(CASE WHEN status = 'received' THEN paid_amount ELSE 0 END), 0) as received_paid,
                SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) as draft_count,
                COALESCE(SUM(CASE WHEN status = 'draft' THEN total_amount ELSE 0 END), 0) as draft_total,
                SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_count
            ")
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->whereIn('branch_id', $branchIds)
            ->whereIn('warehouse_id', $whIds)
            ->whereBetween('po_date', [$startDate, $endDate])
            ->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId))
            ->first();

        $returnAgg = $db->table('purchase_returns')
            ->selectRaw('COUNT(*) as return_count, COALESCE(SUM(total_amount), 0) as return_total')
            ->where('tenant_id', $tenantId)
            ->where('status', 'completed')
            ->whereIn('branch_id', $branchIds)
            ->whereIn('warehouse_id', $whIds)
            ->whereBetween('return_date', [$startDate, $endDate])
            ->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId))
            ->first();

        $paymentsPeriod = (float) $db->table('supplier_payments as sp')
            ->join('purchase_orders as po', 'po.id', '=', 'sp.purchase_order_id')
            ->where('sp.tenant_id', $tenantId)
            ->whereIn('sp.branch_id', $branchIds)
            ->whereIn('po.warehouse_id', $whIds)
            ->whereBetween('sp.payment_date', [$startDate, $endDate])
            ->when($supplierId, fn ($q) => $q->where('sp.supplier_id', $supplierId))
            ->sum('sp.amount');

        $receivedTotal = round((float) ($poAgg->received_total ?? 0), 2);
        $receivedPaid = round((float) ($poAgg->received_paid ?? 0), 2);
        $returnTotal = round((float) ($returnAgg->return_total ?? 0), 2);
        $netReceived = round($receivedTotal - $returnTotal, 2);
        $outstanding = round(max(0, $receivedTotal - $receivedPaid), 2);

        return [
            'received_count' => (int) ($poAgg->received_count ?? 0),
            'received_total' => $canViewCost ? $receivedTotal : null,
            'draft_count' => (int) ($poAgg->draft_count ?? 0),
            'draft_total' => $canViewCost ? round((float) ($poAgg->draft_total ?? 0), 2) : null,
            'cancelled_count' => (int) ($poAgg->cancelled_count ?? 0),
            'returns_count' => (int) ($returnAgg->return_count ?? 0),
            'return_total' => $canViewCost ? $returnTotal : null,
            'net_received_total' => $canViewCost ? $netReceived : null,
            'supplier_payments_in_period' => $canViewCost ? round($paymentsPeriod, 2) : null,
            'outstanding_balance' => $canViewCost ? $outstanding : null,
        ];
    }

    private function emptyResponse(array $period, bool $canViewCost, int $perPage): array
    {
        return [
            'period' => $period,
            'can_view_cost' => $canViewCost,
            'summary' => [
                'received_count' => 0,
                'received_total' => $canViewCost ? 0.0 : null,
                'draft_count' => 0,
                'draft_total' => $canViewCost ? 0.0 : null,
                'cancelled_count' => 0,
                'returns_count' => 0,
                'return_total' => $canViewCost ? 0.0 : null,
                'net_received_total' => $canViewCost ? 0.0 : null,
                'supplier_payments_in_period' => $canViewCost ? 0.0 : null,
                'outstanding_balance' => $canViewCost ? 0.0 : null,
            ],
            'by_supplier' => [],
            'by_warehouse' => [],
            'by_product' => [],
            'purchases' => [
                'items' => [],
                'pagination' => ['current_page' => 1, 'last_page' => 1, 'per_page' => $perPage, 'total' => 0],
            ],
        ];
    }
}
