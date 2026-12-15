<?php

namespace App\Modules\Reporting\Application\Services;

use Illuminate\Support\Facades\DB;

class ExpenseReportService
{
    public function __construct(
        protected ReportFilterHelper $helper
    ) {}

    /**
     * Laporan Pengeluaran Operasional:
     * - Hanya menghitung `status = 'recorded'` (transaksi `cancelled` dikecualikan).
     * - Tetap menampilkan kategori yang sudah dinonaktifkan jika memiliki transaksi historis.
     * - Tidak menyamakan dengan `supplier_payments` (mencegah double-counting).
     */
    public function getExpenseReport(int $tenantId, array $allowedBranchIds, array $filters = []): array
    {
        $period = $this->helper->resolvePeriod($filters, 'last_30_days');
        $branchIds = $this->helper->resolveBranchFilter(
            isset($filters['branch_id']) && $filters['branch_id'] !== '' ? (int) $filters['branch_id'] : null,
            $allowedBranchIds
        );
        $categoryId = isset($filters['expense_category_id']) && $filters['expense_category_id'] !== '' ? (int) $filters['expense_category_id'] : null;
        $perPage = max(5, min(100, (int) ($filters['per_page'] ?? 20)));
        $page = max(1, (int) ($filters['page'] ?? 1));

        if (empty($branchIds)) {
            return [
                'period' => $period,
                'summary' => ['total_expenses' => 0.0, 'expenses_count' => 0, 'cancelled_count' => 0],
                'comparison' => ['total_expenses' => $this->helper->compareMetric(0, 0, false)],
                'by_category' => [],
                'by_branch' => [],
                'daily_trend' => [],
                'top_expenses' => [],
                'expenses' => [
                    'items' => [],
                    'pagination' => ['current_page' => 1, 'last_page' => 1, 'per_page' => $perPage, 'total' => 0],
                ],
            ];
        }

        $summary = $this->computeSummary($tenantId, $branchIds, $period['start_date'], $period['end_date'], $categoryId);
        $prevSummary = $this->computeSummary($tenantId, $branchIds, $period['prev_start_date'], $period['prev_end_date'], $categoryId);
        $db = DB::connection('operational');

        // By category (includes inactive/soft-deleted historical categories via leftJoin)
        $byCategory = $db->table('expenses as e')
            ->leftJoin('expense_categories as ec', 'ec.id', '=', 'e.expense_category_id')
            ->selectRaw('e.expense_category_id, COALESCE(ec.name, "Kategori Lain") as category_name, COALESCE(ec.is_active, 0) as category_is_active, COUNT(*) as expenses_count, COALESCE(SUM(e.amount), 0) as total_amount')
            ->where('e.tenant_id', $tenantId)
            ->whereNull('e.deleted_at')
            ->where('e.status', 'recorded')
            ->whereIn('e.branch_id', $branchIds)
            ->whereBetween('e.expense_date', [$period['start_date'], $period['end_date']])
            ->when($categoryId, fn ($q) => $q->where('e.expense_category_id', $categoryId))
            ->groupBy('e.expense_category_id', 'ec.name', 'ec.is_active')
            ->orderByDesc('total_amount')
            ->get()
            ->map(fn ($r) => [
                'expense_category_id' => (int) $r->expense_category_id,
                'category_name' => (string) $r->category_name,
                'category_is_active' => (bool) $r->category_is_active,
                'expenses_count' => (int) $r->expenses_count,
                'total_amount' => round((float) $r->total_amount, 2),
            ])->all();

        // By branch
        $byBranch = $db->table('expenses as e')
            ->join('branches as b', 'b.id', '=', 'e.branch_id')
            ->selectRaw('e.branch_id, b.name as branch_name, COUNT(*) as expenses_count, COALESCE(SUM(e.amount), 0) as total_amount')
            ->where('e.tenant_id', $tenantId)
            ->whereNull('e.deleted_at')
            ->where('e.status', 'recorded')
            ->whereIn('e.branch_id', $branchIds)
            ->whereBetween('e.expense_date', [$period['start_date'], $period['end_date']])
            ->when($categoryId, fn ($q) => $q->where('e.expense_category_id', $categoryId))
            ->groupBy('e.branch_id', 'b.name')
            ->orderByDesc('total_amount')
            ->get()
            ->map(fn ($r) => [
                'branch_id' => (int) $r->branch_id,
                'branch_name' => (string) $r->branch_name,
                'expenses_count' => (int) $r->expenses_count,
                'total_amount' => round((float) $r->total_amount, 2),
            ])->all();

        // Daily trend
        $dailyTrend = $db->table('expenses')
            ->selectRaw('expense_date as report_date, COUNT(*) as expenses_count, COALESCE(SUM(amount), 0) as total_amount')
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->where('status', 'recorded')
            ->whereIn('branch_id', $branchIds)
            ->whereBetween('expense_date', [$period['start_date'], $period['end_date']])
            ->when($categoryId, fn ($q) => $q->where('expense_category_id', $categoryId))
            ->groupBy('expense_date')
            ->orderBy('expense_date')
            ->get()
            ->map(fn ($r) => [
                'date' => (string) $r->report_date,
                'expenses_count' => (int) $r->expenses_count,
                'total_amount' => round((float) $r->total_amount, 2),
            ])->all();

        // Top 5 highest expenses
        $topExpenses = $db->table('expenses as e')
            ->leftJoin('expense_categories as ec', 'ec.id', '=', 'e.expense_category_id')
            ->leftJoin('branches as b', 'b.id', '=', 'e.branch_id')
            ->select(['e.id', 'e.expense_number', 'e.expense_date', 'e.description', 'e.recipient', 'e.amount', 'ec.name as category_name', 'b.name as branch_name'])
            ->where('e.tenant_id', $tenantId)
            ->whereNull('e.deleted_at')
            ->where('e.status', 'recorded')
            ->whereIn('e.branch_id', $branchIds)
            ->whereBetween('e.expense_date', [$period['start_date'], $period['end_date']])
            ->when($categoryId, fn ($q) => $q->where('e.expense_category_id', $categoryId))
            ->orderByDesc('e.amount')
            ->limit(5)
            ->get()
            ->map(fn ($r) => [
                'id' => (int) $r->id,
                'expense_number' => (string) $r->expense_number,
                'expense_date' => (string) $r->expense_date,
                'category_name' => (string) ($r->category_name ?? '-'),
                'branch_name' => (string) ($r->branch_name ?? '-'),
                'description' => (string) $r->description,
                'recipient' => $r->recipient ? (string) $r->recipient : null,
                'amount' => round((float) $r->amount, 2),
            ])->all();

        // Paginated list (shows recorded expenses by default)
        $paginator = $db->table('expenses as e')
            ->leftJoin('expense_categories as ec', 'ec.id', '=', 'e.expense_category_id')
            ->leftJoin('branches as b', 'b.id', '=', 'e.branch_id')
            ->leftJoin('payment_methods as pm', 'pm.id', '=', 'e.payment_method_id')
            ->select([
                'e.id', 'e.expense_number', 'e.expense_date', 'e.description',
                'e.recipient', 'e.amount', 'e.status',
                'ec.name as category_name', 'ec.is_active as category_is_active',
                'b.name as branch_name', 'pm.name as payment_method_name',
            ])
            ->where('e.tenant_id', $tenantId)
            ->whereNull('e.deleted_at')
            ->where('e.status', 'recorded')
            ->whereIn('e.branch_id', $branchIds)
            ->whereBetween('e.expense_date', [$period['start_date'], $period['end_date']])
            ->when($categoryId, fn ($q) => $q->where('e.expense_category_id', $categoryId))
            ->orderByDesc('e.expense_date')
            ->orderByDesc('e.id')
            ->paginate($perPage, ['*'], 'page', $page);

        return [
            'period' => $period,
            'summary' => $summary,
            // Lower expense is positive (higherIsBetter = false)
            'comparison' => [
                'total_expenses' => $this->helper->compareMetric($summary['total_expenses'], $prevSummary['total_expenses'], false),
            ],
            'by_category' => $byCategory,
            'by_branch' => $byBranch,
            'daily_trend' => $dailyTrend,
            'top_expenses' => $topExpenses,
            'expenses' => [
                'items' => collect($paginator->items())->map(fn ($r) => [
                    'id' => (int) $r->id,
                    'expense_number' => (string) $r->expense_number,
                    'expense_date' => (string) $r->expense_date,
                    'category_name' => (string) ($r->category_name ?? '-'),
                    'category_is_active' => (bool) ($r->category_is_active ?? false),
                    'branch_name' => (string) ($r->branch_name ?? '-'),
                    'payment_method_name' => $r->payment_method_name ? (string) $r->payment_method_name : '-',
                    'recipient' => $r->recipient ? (string) $r->recipient : null,
                    'description' => (string) $r->description,
                    'amount' => round((float) $r->amount, 2),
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

    public function computeSummary(
        int $tenantId,
        array $branchIds,
        string $startDate,
        string $endDate,
        ?int $categoryId = null
    ): array {
        $agg = DB::connection('operational')
            ->table('expenses')
            ->selectRaw("
                SUM(CASE WHEN status = 'recorded' THEN 1 ELSE 0 END) as recorded_count,
                COALESCE(SUM(CASE WHEN status = 'recorded' THEN amount ELSE 0 END), 0) as recorded_total,
                SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_count
            ")
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->whereIn('branch_id', $branchIds)
            ->whereBetween('expense_date', [$startDate, $endDate])
            ->when($categoryId, fn ($q) => $q->where('expense_category_id', $categoryId))
            ->first();

        return [
            'total_expenses' => round((float) ($agg->recorded_total ?? 0), 2),
            'expenses_count' => (int) ($agg->recorded_count ?? 0),
            'cancelled_count' => (int) ($agg->cancelled_count ?? 0),
        ];
    }
}
