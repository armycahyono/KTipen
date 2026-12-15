<?php

namespace App\Modules\Reporting\Application\Services;

use Illuminate\Support\Facades\DB;

class ShiftReportService
{
    public function __construct(
        protected ReportFilterHelper $helper
    ) {}

    /**
     * Laporan Shift Kasir:
     * - Memisahkan total penjualan tunai (`pm.is_cash = 1`) dan non-tunai (`pm.is_cash = 0`).
     * - Pembayaran non-tunai TIDAK dihitung sebagai uang fisik dalam laci kasir.
     * - Setiap shift hanya mengagregasi transaksi milik `sales.cashier_shift_id = shift.id` (tidak bercampur).
     * - Memperhitungkan cash in/out dan pengembalian tunai bila ada, serta mengecualikan transaksi `voided`.
     */
    public function getShiftReport(
        int $tenantId,
        array $allowedBranchIds,
        ?int $restrictToUserId = null,
        array $filters = []
    ): array {
        $period = $this->helper->resolvePeriod($filters, 'last_7_days');
        $branchIds = $this->helper->resolveBranchFilter(
            isset($filters['branch_id']) && $filters['branch_id'] !== '' ? (int) $filters['branch_id'] : null,
            $allowedBranchIds
        );
        $cashierId = $restrictToUserId
            ?? (isset($filters['cashier_id']) && $filters['cashier_id'] !== '' ? (int) $filters['cashier_id'] : null);
        $statusFilter = isset($filters['status']) && $filters['status'] !== '' ? strtolower(trim((string) $filters['status'])) : null;
        $perPage = max(5, min(100, (int) ($filters['per_page'] ?? 20)));
        $page = max(1, (int) ($filters['page'] ?? 1));

        if (empty($branchIds)) {
            return [
                'period' => $period,
                'summary' => [
                    'shifts_count' => 0,
                    'open_shifts_count' => 0,
                    'closed_shifts_count' => 0,
                    'total_cash_sales' => 0.0,
                    'total_non_cash_sales' => 0.0,
                    'total_cash_difference' => 0.0,
                ],
                'shifts' => [
                    'items' => [],
                    'pagination' => ['current_page' => 1, 'last_page' => 1, 'per_page' => $perPage, 'total' => 0],
                ],
            ];
        }

        $db = DB::connection('operational');

        $baseQuery = $db->table('cashier_shifts as cs')
            ->leftJoin('branches as b', 'b.id', '=', 'cs.branch_id')
            ->leftJoin('users as u', 'u.id', '=', 'cs.user_id')
            ->where('cs.tenant_id', $tenantId)
            ->whereIn('cs.branch_id', $branchIds)
            ->whereBetween('cs.opened_at', [$period['start_at'], $period['end_at']])
            ->when($cashierId, fn ($q) => $q->where('cs.user_id', $cashierId))
            ->when($statusFilter, fn ($q) => $q->where('cs.status', $statusFilter));

        $paginator = (clone $baseQuery)
            ->select([
                'cs.id', 'cs.shift_number', 'cs.branch_id', 'b.name as branch_name',
                'cs.user_id', 'u.name as cashier_name', 'cs.opened_at', 'cs.closed_at',
                'cs.opening_cash', 'cs.expected_cash', 'cs.actual_cash',
                'cs.cash_difference', 'cs.status', 'cs.notes',
            ])
            ->orderByDesc('cs.opened_at')
            ->orderByDesc('cs.id')
            ->paginate($perPage, ['*'], 'page', $page);

        $shiftIds = collect($paginator->items())->pluck('id')->map(fn ($id) => (int) $id)->all();

        // Per-shift payment breakdown (strictly scoped by s.cashier_shift_id)
        $payByShift = empty($shiftIds) ? collect() : $db->table('payments as p')
            ->join('sales as s', 's.id', '=', 'p.sale_id')
            ->join('payment_methods as pm', 'pm.id', '=', 'p.payment_method_id')
            ->selectRaw('
                s.cashier_shift_id,
                COUNT(DISTINCT s.id) as transactions_count,
                COALESCE(SUM(CASE WHEN pm.is_cash = 1 THEN p.amount ELSE 0 END), 0) as cash_sales,
                COALESCE(SUM(CASE WHEN pm.is_cash = 0 THEN p.amount ELSE 0 END), 0) as non_cash_sales
            ')
            ->where('p.tenant_id', $tenantId)
            ->whereIn('p.status', ['completed', 'paid'])
            ->whereNull('s.deleted_at')
            ->whereIn('s.status', SalesReportService::VALID_SALE_STATUSES)
            ->whereIn('s.cashier_shift_id', $shiftIds)
            ->groupBy('s.cashier_shift_id')
            ->get()
            ->keyBy('cashier_shift_id');

        // Per-shift cash movements
        $movByShift = empty($shiftIds) ? collect() : $db->table('cash_movements')
            ->selectRaw("
                cashier_shift_id,
                COALESCE(SUM(CASE WHEN type = 'cash_in' THEN amount ELSE 0 END), 0) as cash_in,
                COALESCE(SUM(CASE WHEN type = 'cash_out' THEN amount ELSE 0 END), 0) as cash_out
            ")
            ->where('tenant_id', $tenantId)
            ->whereIn('cashier_shift_id', $shiftIds)
            ->groupBy('cashier_shift_id')
            ->get()
            ->keyBy('cashier_shift_id');

        // Per-shift cash refunds from completed sales returns
        $cashRefundsByShift = empty($shiftIds) ? collect() : $db->table('sales_returns as sr')
            ->join('sales as s', 's.id', '=', 'sr.sale_id')
            ->leftJoin('payment_methods as pm', 'pm.id', '=', 'sr.refund_method_id')
            ->selectRaw('s.cashier_shift_id, COALESCE(SUM(CASE WHEN COALESCE(pm.is_cash, 1) = 1 THEN sr.refund_amount ELSE 0 END), 0) as cash_refunds')
            ->where('sr.tenant_id', $tenantId)
            ->where('sr.status', 'completed')
            ->whereIn('s.cashier_shift_id', $shiftIds)
            ->groupBy('s.cashier_shift_id')
            ->pluck('cash_refunds', 'cashier_shift_id');

        $items = collect($paginator->items())->map(function ($r) use ($payByShift, $movByShift, $cashRefundsByShift) {
            $pay = $payByShift->get($r->id);
            $mov = $movByShift->get($r->id);
            $cashRefund = round((float) ($cashRefundsByShift[$r->id] ?? 0), 2);
            $opening = round((float) $r->opening_cash, 2);
            $cashSales = round((float) ($pay->cash_sales ?? 0), 2);
            $nonCashSales = round((float) ($pay->non_cash_sales ?? 0), 2);
            $cashIn = round((float) ($mov->cash_in ?? 0), 2);
            $cashOut = round((float) ($mov->cash_out ?? 0), 2);

            // Expected physical cash in drawer = opening + cash_sales + cash_in - cash_out - cash_refunds
            $computedExpected = round($opening + $cashSales + $cashIn - $cashOut - $cashRefund, 2);
            $expected = $r->status === 'closed' && $r->expected_cash !== null
                ? round((float) $r->expected_cash, 2)
                : $computedExpected;
            $actual = $r->actual_cash !== null ? round((float) $r->actual_cash, 2) : null;
            $diff = $r->cash_difference !== null
                ? round((float) $r->cash_difference, 2)
                : ($actual !== null ? round($actual - $expected, 2) : null);

            return [
                'id' => (int) $r->id,
                'shift_number' => (string) $r->shift_number,
                'branch_id' => (int) $r->branch_id,
                'branch_name' => (string) ($r->branch_name ?? '-'),
                'cashier_id' => (int) $r->user_id,
                'cashier_name' => (string) ($r->cashier_name ?? '-'),
                'opened_at' => (string) $r->opened_at,
                'closed_at' => $r->closed_at ? (string) $r->closed_at : null,
                'opening_cash' => $opening,
                'cash_sales_total' => $cashSales,
                'non_cash_sales_total' => $nonCashSales,
                'cash_in_total' => $cashIn,
                'cash_out_total' => $cashOut,
                'cash_refunds_total' => $cashRefund,
                'expected_cash' => $expected,
                'actual_cash' => $actual,
                'cash_difference' => $diff,
                'transactions_count' => (int) ($pay->transactions_count ?? 0),
                'status' => (string) $r->status,
            ];
        })->all();

        // Overall period shift summary
        $allShiftIds = (clone $baseQuery)->pluck('cs.id')->map(fn ($id) => (int) $id)->all();
        $overallPay = empty($allShiftIds) ? null : $db->table('payments as p')
            ->join('sales as s', 's.id', '=', 'p.sale_id')
            ->join('payment_methods as pm', 'pm.id', '=', 'p.payment_method_id')
            ->selectRaw('
                COALESCE(SUM(CASE WHEN pm.is_cash = 1 THEN p.amount ELSE 0 END), 0) as cash_sales,
                COALESCE(SUM(CASE WHEN pm.is_cash = 0 THEN p.amount ELSE 0 END), 0) as non_cash_sales
            ')
            ->where('p.tenant_id', $tenantId)
            ->whereIn('p.status', ['completed', 'paid'])
            ->whereNull('s.deleted_at')
            ->whereIn('s.status', SalesReportService::VALID_SALE_STATUSES)
            ->whereIn('s.cashier_shift_id', $allShiftIds)
            ->first();

        $shiftCounts = (clone $baseQuery)
            ->selectRaw("
                COUNT(*) as total_shifts,
                SUM(CASE WHEN cs.status = 'open' THEN 1 ELSE 0 END) as open_shifts,
                SUM(CASE WHEN cs.status = 'closed' THEN 1 ELSE 0 END) as closed_shifts,
                COALESCE(SUM(CASE WHEN cs.status = 'closed' THEN cs.cash_difference ELSE 0 END), 0) as total_diff
            ")
            ->first();

        return [
            'period' => $period,
            'summary' => [
                'shifts_count' => (int) ($shiftCounts->total_shifts ?? 0),
                'open_shifts_count' => (int) ($shiftCounts->open_shifts ?? 0),
                'closed_shifts_count' => (int) ($shiftCounts->closed_shifts ?? 0),
                'total_cash_sales' => round((float) ($overallPay->cash_sales ?? 0), 2),
                'total_non_cash_sales' => round((float) ($overallPay->non_cash_sales ?? 0), 2),
                'total_cash_difference' => round((float) ($shiftCounts->total_diff ?? 0), 2),
            ],
            'shifts' => [
                'items' => $items,
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                ],
            ],
        ];
    }
}
