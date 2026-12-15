<?php

namespace App\Modules\Reporting\Application\Services;

use Illuminate\Support\Facades\DB;

class SalesReportService
{
    public const VALID_SALE_STATUSES = ['completed', 'partially_returned', 'returned'];

    public function __construct(
        protected ReportFilterHelper $helper
    ) {}

    /**
     * Laporan Penjualan: summary, tren harian, per cabang, per kasir, per metode pembayaran, & daftar transaksi (paginated).
     */
    public function getSalesReport(int $tenantId, array $allowedBranchIds, array $filters = []): array
    {
        $period = $this->helper->resolvePeriod($filters, 'today');
        $branchIds = $this->helper->resolveBranchFilter(
            isset($filters['branch_id']) && $filters['branch_id'] !== '' ? (int) $filters['branch_id'] : null,
            $allowedBranchIds
        );
        $cashierId = isset($filters['cashier_id']) && $filters['cashier_id'] !== '' ? (int) $filters['cashier_id'] : null;
        $statusFilter = isset($filters['status']) && $filters['status'] !== '' ? strtolower(trim((string) $filters['status'])) : null;
        $perPage = max(5, min(100, (int) ($filters['per_page'] ?? 20)));
        $page = max(1, (int) ($filters['page'] ?? 1));

        if (empty($branchIds)) {
            return $this->emptySalesResponse($period, $filters);
        }

        $summary = $this->computeSalesSummary($tenantId, $branchIds, $period['start_at'], $period['end_at'], $cashierId);
        $prevSummary = $this->computeSalesSummary($tenantId, $branchIds, $period['prev_start_at'], $period['prev_end_at'], $cashierId);

        $db = DB::connection('operational');

        // Daily trend (valid non-void sales + returns grouped by date)
        $dailySales = $db->table('sales')
            ->selectRaw('DATE(sale_date) as report_date, COUNT(*) as tx_count, COALESCE(SUM(grand_total), 0) as gross_sales, COALESCE(SUM(discount_amount), 0) as discount_total')
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->whereIn('branch_id', $branchIds)
            ->whereIn('status', self::VALID_SALE_STATUSES)
            ->whereBetween('sale_date', [$period['start_at'], $period['end_at']])
            ->when($cashierId, fn ($q) => $q->where('user_id', $cashierId))
            ->groupByRaw('DATE(sale_date)')
            ->orderBy('report_date')
            ->get()
            ->keyBy('report_date');

        $dailyReturns = $db->table('sales_returns as sr')
            ->join('sales as s', 's.id', '=', 'sr.sale_id')
            ->selectRaw('DATE(sr.return_date) as report_date, COUNT(*) as return_count, COALESCE(SUM(sr.refund_amount), 0) as return_amount')
            ->where('sr.tenant_id', $tenantId)
            ->where('sr.status', 'completed')
            ->whereIn('sr.branch_id', $branchIds)
            ->whereBetween('sr.return_date', [$period['start_at'], $period['end_at']])
            ->when($cashierId, fn ($q) => $q->where('s.user_id', $cashierId))
            ->groupByRaw('DATE(sr.return_date)')
            ->get()
            ->keyBy('report_date');

        $dates = collect($dailySales->keys())->merge($dailyReturns->keys())->unique()->sort()->values();
        $dailyTrend = $dates->map(function ($d) use ($dailySales, $dailyReturns) {
            $s = $dailySales->get($d);
            $r = $dailyReturns->get($d);
            $gross = (float) ($s->gross_sales ?? 0);
            $ret = (float) ($r->return_amount ?? 0);
            return [
                'date' => (string) $d,
                'transactions_count' => (int) ($s->tx_count ?? 0),
                'gross_sales' => round($gross, 2),
                'return_amount' => round($ret, 2),
                'net_sales' => round($gross - $ret, 2),
                'discount_total' => round((float) ($s->discount_total ?? 0), 2),
            ];
        })->all();

        // Sales by branch
        $byBranch = $db->table('sales as s')
            ->join('branches as b', 'b.id', '=', 's.branch_id')
            ->selectRaw('s.branch_id, b.name as branch_name, b.code as branch_code, COUNT(*) as transactions_count, COALESCE(SUM(s.grand_total), 0) as gross_sales, COALESCE(SUM(s.discount_amount), 0) as discount_total')
            ->where('s.tenant_id', $tenantId)
            ->whereNull('s.deleted_at')
            ->whereIn('s.branch_id', $branchIds)
            ->whereIn('s.status', self::VALID_SALE_STATUSES)
            ->whereBetween('s.sale_date', [$period['start_at'], $period['end_at']])
            ->when($cashierId, fn ($q) => $q->where('s.user_id', $cashierId))
            ->groupBy('s.branch_id', 'b.name', 'b.code')
            ->orderByDesc('gross_sales')
            ->get();

        $returnsByBranch = $db->table('sales_returns as sr')
            ->join('sales as s', 's.id', '=', 'sr.sale_id')
            ->selectRaw('sr.branch_id, COALESCE(SUM(sr.refund_amount), 0) as return_amount')
            ->where('sr.tenant_id', $tenantId)
            ->where('sr.status', 'completed')
            ->whereIn('sr.branch_id', $branchIds)
            ->whereBetween('sr.return_date', [$period['start_at'], $period['end_at']])
            ->when($cashierId, fn ($q) => $q->where('s.user_id', $cashierId))
            ->groupBy('sr.branch_id')
            ->pluck('return_amount', 'branch_id');

        $byBranchRows = $byBranch->map(function ($row) use ($returnsByBranch) {
            $gross = (float) $row->gross_sales;
            $ret = (float) ($returnsByBranch[$row->branch_id] ?? 0);
            return [
                'branch_id' => (int) $row->branch_id,
                'branch_name' => (string) $row->branch_name,
                'branch_code' => (string) $row->branch_code,
                'transactions_count' => (int) $row->transactions_count,
                'gross_sales' => round($gross, 2),
                'return_amount' => round($ret, 2),
                'net_sales' => round($gross - $ret, 2),
                'discount_total' => round((float) $row->discount_total, 2),
            ];
        })->values()->all();

        // Sales by cashier
        $byCashier = $db->table('sales as s')
            ->leftJoin('users as u', 'u.id', '=', 's.user_id')
            ->selectRaw('s.user_id, COALESCE(u.name, "Unknown") as cashier_name, COUNT(*) as transactions_count, COALESCE(SUM(s.grand_total), 0) as gross_sales')
            ->where('s.tenant_id', $tenantId)
            ->whereNull('s.deleted_at')
            ->whereIn('s.branch_id', $branchIds)
            ->whereIn('s.status', self::VALID_SALE_STATUSES)
            ->whereBetween('s.sale_date', [$period['start_at'], $period['end_at']])
            ->when($cashierId, fn ($q) => $q->where('s.user_id', $cashierId))
            ->groupBy('s.user_id', 'u.name')
            ->orderByDesc('gross_sales')
            ->get()
            ->map(fn ($r) => [
                'cashier_id' => (int) $r->user_id,
                'cashier_name' => (string) $r->cashier_name,
                'transactions_count' => (int) $r->transactions_count,
                'gross_sales' => round((float) $r->gross_sales, 2),
            ])->all();

        // Sales by payment method (distinct sale count so partial payments never inflate transaction count)
        $byPaymentMethod = $db->table('payments as p')
            ->join('sales as s', 's.id', '=', 'p.sale_id')
            ->join('payment_methods as pm', 'pm.id', '=', 'p.payment_method_id')
            ->selectRaw('p.payment_method_id, pm.code, pm.name, pm.is_cash, COUNT(DISTINCT p.sale_id) as transactions_count, COUNT(p.id) as payment_records_count, COALESCE(SUM(p.amount), 0) as total_amount')
            ->where('p.tenant_id', $tenantId)
            ->whereIn('p.status', ['completed', 'paid'])
            ->whereNull('s.deleted_at')
            ->whereIn('s.branch_id', $branchIds)
            ->whereIn('s.status', self::VALID_SALE_STATUSES)
            ->whereBetween('s.sale_date', [$period['start_at'], $period['end_at']])
            ->when($cashierId, fn ($q) => $q->where('s.user_id', $cashierId))
            ->groupBy('p.payment_method_id', 'pm.code', 'pm.name', 'pm.is_cash')
            ->orderByDesc('total_amount')
            ->get()
            ->map(fn ($r) => [
                'payment_method_id' => (int) $r->payment_method_id,
                'code' => (string) $r->code,
                'name' => (string) $r->name,
                'is_cash' => (bool) $r->is_cash,
                'transactions_count' => (int) $r->transactions_count,
                'payment_records_count' => (int) $r->payment_records_count,
                'total_amount' => round((float) $r->total_amount, 2),
            ])->all();

        // Paginated transactions list
        $txQuery = $db->table('sales as s')
            ->leftJoin('branches as b', 'b.id', '=', 's.branch_id')
            ->leftJoin('users as u', 'u.id', '=', 's.user_id')
            ->leftJoin('customers as c', 'c.id', '=', 's.customer_id')
            ->select([
                's.id', 's.invoice_number', 's.sale_date', 's.branch_id',
                'b.name as branch_name', 's.user_id as cashier_id', 'u.name as cashier_name',
                'c.name as customer_name', 's.subtotal', 's.discount_amount',
                's.grand_total', 's.paid_amount', 's.payment_status', 's.status',
            ])
            ->where('s.tenant_id', $tenantId)
            ->whereNull('s.deleted_at')
            ->whereIn('s.branch_id', $branchIds)
            ->whereBetween('s.sale_date', [$period['start_at'], $period['end_at']])
            ->when($cashierId, fn ($q) => $q->where('s.user_id', $cashierId))
            ->when($statusFilter, fn ($q) => $q->where('s.status', $statusFilter))
            ->orderByDesc('s.sale_date')
            ->orderByDesc('s.id');

        $paginator = $txQuery->paginate($perPage, ['*'], 'page', $page);

        return [
            'period' => $period,
            'filters' => [
                'branch_id' => $filters['branch_id'] ?? null,
                'cashier_id' => $cashierId,
                'status' => $statusFilter,
            ],
            'formula_note' => 'Penjualan Bersih = Total Penjualan Valid (non-void) - Total Nilai Retur Selesai. Pembayaran parsial/tambahan tidak dihitung sebagai transaksi penjualan baru.',
            'summary' => $summary,
            'comparison' => [
                'net_sales' => $this->helper->compareMetric($summary['net_sales'], $prevSummary['net_sales'], true),
                'transactions_count' => $this->helper->compareMetric((float) $summary['transactions_count'], (float) $prevSummary['transactions_count'], true),
                'average_transaction' => $this->helper->compareMetric($summary['average_transaction'], $prevSummary['average_transaction'], true),
            ],
            'daily_trend' => $dailyTrend,
            'by_branch' => $byBranchRows,
            'by_cashier' => $byCashier,
            'by_payment_method' => $byPaymentMethod,
            'transactions' => [
                'items' => collect($paginator->items())->map(fn ($r) => [
                    'id' => (int) $r->id,
                    'invoice_number' => (string) $r->invoice_number,
                    'sale_date' => (string) $r->sale_date,
                    'branch_id' => (int) $r->branch_id,
                    'branch_name' => (string) ($r->branch_name ?? '-'),
                    'cashier_id' => (int) $r->cashier_id,
                    'cashier_name' => (string) ($r->cashier_name ?? '-'),
                    'customer_name' => $r->customer_name ? (string) $r->customer_name : 'Umum',
                    'subtotal' => round((float) $r->subtotal, 2),
                    'discount_amount' => round((float) $r->discount_amount, 2),
                    'grand_total' => round((float) $r->grand_total, 2),
                    'paid_amount' => round((float) $r->paid_amount, 2),
                    'payment_status' => (string) $r->payment_status,
                    'status' => (string) $r->status,
                ])->all(),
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
     * Reusable exact sales summary (shared with DashboardReportService).
     */
    public function computeSalesSummary(
        int $tenantId,
        array $branchIds,
        string $startAt,
        string $endAt,
        ?int $cashierId = null
    ): array {
        $db = DB::connection('operational');

        $salesAgg = $db->table('sales')
            ->selectRaw('COUNT(*) as tx_count, COALESCE(SUM(subtotal), 0) as gross_subtotal, COALESCE(SUM(discount_amount), 0) as discount_total, COALESCE(SUM(grand_total), 0) as gross_sales')
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->whereIn('branch_id', $branchIds)
            ->whereIn('status', self::VALID_SALE_STATUSES)
            ->whereBetween('sale_date', [$startAt, $endAt])
            ->when($cashierId, fn ($q) => $q->where('user_id', $cashierId))
            ->first();

        $voidCount = (int) $db->table('sales')
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->whereIn('branch_id', $branchIds)
            ->where('status', 'voided')
            ->whereBetween('sale_date', [$startAt, $endAt])
            ->when($cashierId, fn ($q) => $q->where('user_id', $cashierId))
            ->count();

        $returnsAgg = $db->table('sales_returns as sr')
            ->join('sales as s', 's.id', '=', 'sr.sale_id')
            ->selectRaw('COUNT(*) as return_count, COALESCE(SUM(sr.refund_amount), 0) as return_amount')
            ->where('sr.tenant_id', $tenantId)
            ->where('sr.status', 'completed')
            ->whereIn('sr.branch_id', $branchIds)
            ->whereBetween('sr.return_date', [$startAt, $endAt])
            ->when($cashierId, fn ($q) => $q->where('s.user_id', $cashierId))
            ->first();

        $paymentAgg = $db->table('payments as p')
            ->join('sales as s', 's.id', '=', 'p.sale_id')
            ->join('payment_methods as pm', 'pm.id', '=', 'p.payment_method_id')
            ->selectRaw('COALESCE(SUM(CASE WHEN pm.is_cash = 1 THEN p.amount ELSE 0 END), 0) as cash_total, COALESCE(SUM(CASE WHEN pm.is_cash = 0 THEN p.amount ELSE 0 END), 0) as non_cash_total')
            ->where('p.tenant_id', $tenantId)
            ->whereIn('p.status', ['completed', 'paid'])
            ->whereNull('s.deleted_at')
            ->whereIn('s.branch_id', $branchIds)
            ->whereIn('s.status', self::VALID_SALE_STATUSES)
            ->whereBetween('s.sale_date', [$startAt, $endAt])
            ->when($cashierId, fn ($q) => $q->where('s.user_id', $cashierId))
            ->first();

        $itemsSoldQty = (float) $db->table('sale_items as si')
            ->join('sales as s', 's.id', '=', 'si.sale_id')
            ->where('si.tenant_id', $tenantId)
            ->whereNull('s.deleted_at')
            ->whereIn('s.branch_id', $branchIds)
            ->whereIn('s.status', self::VALID_SALE_STATUSES)
            ->whereBetween('s.sale_date', [$startAt, $endAt])
            ->when($cashierId, fn ($q) => $q->where('s.user_id', $cashierId))
            ->sum('si.quantity');

        $txCount = (int) ($salesAgg->tx_count ?? 0);
        $grossSales = round((float) ($salesAgg->gross_sales ?? 0), 2);
        $returnAmount = round((float) ($returnsAgg->return_amount ?? 0), 2);
        $netSales = round($grossSales - $returnAmount, 2);
        $avgTx = $txCount > 0 ? round($netSales / $txCount, 2) : 0.0;

        return [
            'gross_sales' => $grossSales,
            'transactions_count' => $txCount,
            'average_transaction' => $avgTx,
            'discount_total' => round((float) ($salesAgg->discount_total ?? 0), 2),
            'cash_payments_total' => round((float) ($paymentAgg->cash_total ?? 0), 2),
            'non_cash_payments_total' => round((float) ($paymentAgg->non_cash_total ?? 0), 2),
            'voided_count' => $voidCount,
            'returns_count' => (int) ($returnsAgg->return_count ?? 0),
            'return_amount' => $returnAmount,
            'net_sales' => $netSales,
            'items_sold_qty' => round($itemsSoldQty, 4),
        ];
    }

    /**
     * Laporan Produk Terjual: ranking by qty, sales value, gross profit, category, variant, & unsold products.
     */
    public function getProductReport(
        int $tenantId,
        array $allowedBranchIds,
        bool $canViewProfit,
        ProfitReportService $profitService,
        array $filters = []
    ): array {
        $period = $this->helper->resolvePeriod($filters, 'last_30_days');
        $branchIds = $this->helper->resolveBranchFilter(
            isset($filters['branch_id']) && $filters['branch_id'] !== '' ? (int) $filters['branch_id'] : null,
            $allowedBranchIds
        );
        $categoryId = isset($filters['category_id']) && $filters['category_id'] !== '' ? (int) $filters['category_id'] : null;
        $sortBy = strtolower((string) ($filters['sort_by'] ?? 'quantity'));
        $limit = max(5, min(100, (int) ($filters['limit'] ?? 25)));

        if (empty($branchIds)) {
            return [
                'period' => $period,
                'can_view_profit' => $canViewProfit,
                'top_products' => [],
                'top_categories' => [],
                'unsold_products' => [],
            ];
        }

        // Reuse ProfitReportService breakdown so net_sales & gross_profit per product/category use identical formula
        $profitData = $profitService->computeProfitBreakdown(
            $tenantId,
            $branchIds,
            $period['start_at'],
            $period['end_at'],
            $categoryId
        );

        $products = collect($profitData['by_product'])->map(function (array $row) use ($canViewProfit) {
            if (!$canViewProfit) {
                $row['cogs'] = null;
                $row['gross_profit'] = null;
                $row['margin_percent'] = null;
            }
            return $row;
        });

        $sorted = match ($sortBy) {
            'sales', 'net_sales' => $products->sortByDesc('net_sales'),
            'profit', 'gross_profit' => $canViewProfit ? $products->sortByDesc('gross_profit') : $products->sortByDesc('net_sales'),
            default => $products->sortByDesc('net_quantity'),
        };

        $categories = collect($profitData['by_category'])->map(function (array $row) use ($canViewProfit) {
            if (!$canViewProfit) {
                $row['cogs'] = null;
                $row['gross_profit'] = null;
                $row['margin_percent'] = null;
            }
            return $row;
        })->sortByDesc('net_sales')->values()->all();

        // Unsold active products during selected period
        $soldProductIds = $products->pluck('product_id')->unique()->all();
        $unsold = DB::connection('operational')
            ->table('products as p')
            ->leftJoin('product_categories as pc', 'pc.id', '=', 'p.category_id')
            ->select(['p.id', 'p.product_code', 'p.product_name', 'p.product_type', 'pc.name as category_name'])
            ->where('p.tenant_id', $tenantId)
            ->where('p.is_active', true)
            ->whereNull('p.deleted_at')
            ->when($categoryId, fn ($q) => $q->where('p.category_id', $categoryId))
            ->when(!empty($soldProductIds), fn ($q) => $q->whereNotIn('p.id', $soldProductIds))
            ->orderBy('p.product_name')
            ->limit(50)
            ->get()
            ->map(fn ($r) => [
                'product_id' => (int) $r->id,
                'product_code' => (string) ($r->product_code ?? ''),
                'product_name' => (string) $r->product_name,
                'product_type' => (string) $r->product_type,
                'category_name' => (string) ($r->category_name ?? 'Tanpa Kategori'),
            ])->all();

        return [
            'period' => $period,
            'filters' => [
                'branch_id' => $filters['branch_id'] ?? null,
                'category_id' => $categoryId,
                'sort_by' => $sortBy,
            ],
            'can_view_profit' => $canViewProfit,
            'top_products' => $sorted->take($limit)->values()->all(),
            'top_categories' => $categories,
            'unsold_products' => $unsold,
        ];
    }

    private function emptySalesResponse(array $period, array $filters): array
    {
        return [
            'period' => $period,
            'filters' => $filters,
            'formula_note' => 'Penjualan Bersih = Total Penjualan Valid (non-void) - Total Nilai Retur Selesai.',
            'summary' => [
                'gross_sales' => 0.0,
                'transactions_count' => 0,
                'average_transaction' => 0.0,
                'discount_total' => 0.0,
                'cash_payments_total' => 0.0,
                'non_cash_payments_total' => 0.0,
                'voided_count' => 0,
                'returns_count' => 0,
                'return_amount' => 0.0,
                'net_sales' => 0.0,
                'items_sold_qty' => 0.0,
            ],
            'comparison' => [
                'net_sales' => $this->helper->compareMetric(0, 0, true),
                'transactions_count' => $this->helper->compareMetric(0, 0, true),
                'average_transaction' => $this->helper->compareMetric(0, 0, true),
            ],
            'daily_trend' => [],
            'by_branch' => [],
            'by_cashier' => [],
            'by_payment_method' => [],
            'transactions' => [
                'items' => [],
                'pagination' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 20, 'total' => 0],
            ],
        ];
    }
}
