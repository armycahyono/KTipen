<?php

namespace App\Modules\Reporting\Application\Services;

use Illuminate\Support\Facades\DB;

class ProfitReportService
{
    public function __construct(
        protected ReportFilterHelper $helper
    ) {}

    /**
     * Laporan Laba Kotor Operasional (BUKAN laba bersih akuntansi).
     * Sumber tunggal HPP: snapshot `sale_items.total_cost_snapshot` dikurangi HPP retur `sales_return_items`.
     * Tidak pernah memakai MAC saat ini atau harga beli supplier terbaru.
     */
    public function getProfitReport(int $tenantId, array $allowedBranchIds, array $filters = []): array
    {
        $period = $this->helper->resolvePeriod($filters, 'last_30_days');
        $branchIds = $this->helper->resolveBranchFilter(
            isset($filters['branch_id']) && $filters['branch_id'] !== '' ? (int) $filters['branch_id'] : null,
            $allowedBranchIds
        );
        $categoryId = isset($filters['category_id']) && $filters['category_id'] !== '' ? (int) $filters['category_id'] : null;

        if (empty($branchIds)) {
            return [
                'period' => $period,
                'disclaimer' => 'Laporan ini menyajikan Laba Kotor Operasional (Penjualan Bersih - HPP Snapshot), bukan Laba Bersih Akuntansi. Pengeluaran operasional disajikan terpisah.',
                'summary' => [
                    'net_sales' => 0.0,
                    'cogs' => 0.0,
                    'gross_profit' => 0.0,
                    'margin_percent' => 0.0,
                    'has_incomplete_cost_data' => false,
                    'incomplete_cost_items_count' => 0,
                ],
                'comparison' => [
                    'gross_profit' => $this->helper->compareMetric(0, 0, true),
                ],
                'by_product' => [],
                'by_category' => [],
                'by_branch' => [],
                'daily_trend' => [],
            ];
        }

        $current = $this->computeProfitBreakdown($tenantId, $branchIds, $period['start_at'], $period['end_at'], $categoryId);
        $previous = $this->computeProfitBreakdown($tenantId, $branchIds, $period['prev_start_at'], $period['prev_end_at'], $categoryId);

        // Expenses shown separately for operational reference (never subtracted from gross profit)
        $expensesTotal = (float) DB::connection('operational')
            ->table('expenses')
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->where('status', 'recorded')
            ->whereIn('branch_id', $branchIds)
            ->whereBetween('expense_date', [$period['start_date'], $period['end_date']])
            ->sum('amount');

        return [
            'period' => $period,
            'filters' => [
                'branch_id' => $filters['branch_id'] ?? null,
                'category_id' => $categoryId,
            ],
            'disclaimer' => 'Laporan ini menyajikan Laba Kotor Operasional (Penjualan Bersih - HPP Snapshot), bukan Laba Bersih Akuntansi. Pengeluaran operasional tidak dikurangkan dari Laba Kotor.',
            'summary' => array_merge($current['summary'], [
                'operational_expenses_reference' => round($expensesTotal, 2),
            ]),
            'comparison' => [
                'net_sales' => $this->helper->compareMetric($current['summary']['net_sales'], $previous['summary']['net_sales'], true),
                'gross_profit' => $this->helper->compareMetric($current['summary']['gross_profit'], $previous['summary']['gross_profit'], true),
            ],
            'by_product' => $current['by_product'],
            'by_category' => $current['by_category'],
            'by_branch' => $current['by_branch'],
            'daily_trend' => $current['daily_trend'],
        ];
    }

    /**
     * Single source of truth for Gross Profit calculation.
     * - Allocates transaction-level discount proportionally across items so sum(product net_sales) === total net_sales (zero double-discount).
     * - Uses sale_items.total_cost_snapshot (historical snapshot, immutable to later MAC changes).
     * - Excludes voided sales completely.
     * - Subtracts completed sales_returns revenue and returned COGS (base_quantity * unit_cost_snapshot).
     * - Treats service/non-tracked items as 0 COGS without triggering incomplete-cost warning.
     * - Flags goods/tracked items with NULL cost snapshot as `has_incomplete_cost_data = true`.
     */
    public function computeProfitBreakdown(
        int $tenantId,
        array $branchIds,
        string $startAt,
        string $endAt,
        ?int $categoryId = null
    ): array {
        $db = DB::connection('operational');

        // Subquery: per-sale sum of item.total and item.discount_amount for exact proportional tx-discount allocation
        $saleTotalsSub = $db->table('sale_items')
            ->selectRaw('sale_id, COALESCE(SUM(total), 0) as sum_item_total, COALESCE(SUM(discount_amount), 0) as sum_item_disc')
            ->where('tenant_id', $tenantId)
            ->groupBy('sale_id');

        // 1. Aggregated Sales Items by (product, variant, category, branch, date) directly in SQL
        // tx_disc = GREATEST(0, s.discount_amount - st.sum_item_disc)
        // allocated_tx_disc = CASE WHEN st.sum_item_total > 0 THEN (si.total / st.sum_item_total) * tx_disc ELSE 0 END
        // net_line_revenue = si.total - allocated_tx_disc
        $saleItemRows = $db->table('sale_items as si')
            ->join('sales as s', 's.id', '=', 'si.sale_id')
            ->joinSub($saleTotalsSub, 'st', 'st.sale_id', '=', 's.id')
            ->leftJoin('products as p', 'p.id', '=', 'si.product_id')
            ->leftJoin('product_categories as pc', 'pc.id', '=', 'p.category_id')
            ->leftJoin('branches as b', 'b.id', '=', 's.branch_id')
            ->selectRaw('
                si.product_id,
                si.product_variant_id,
                MAX(si.product_name_snapshot) as product_name,
                MAX(si.sku_snapshot) as sku,
                MAX(si.variant_name_snapshot) as variant_name,
                p.category_id,
                COALESCE(pc.name, "Tanpa Kategori") as category_name,
                COALESCE(p.product_type, "goods") as product_type,
                COALESCE(p.track_inventory, 1) as track_inventory,
                s.branch_id,
                COALESCE(b.name, "-") as branch_name,
                DATE(s.sale_date) as report_date,
                COALESCE(SUM(si.quantity), 0) as sold_qty,
                COALESCE(SUM(si.total - (CASE WHEN st.sum_item_total > 0 THEN (si.total / st.sum_item_total) * GREATEST(0, s.discount_amount - st.sum_item_disc) ELSE 0 END)), 0) as net_revenue,
                COALESCE(SUM(CASE WHEN COALESCE(p.product_type, "goods") = "service" OR COALESCE(p.track_inventory, 1) = 0 THEN 0 ELSE COALESCE(si.total_cost_snapshot, 0) END), 0) as sold_cogs,
                SUM(CASE WHEN COALESCE(p.product_type, "goods") = "goods" AND COALESCE(p.track_inventory, 1) = 1 AND (si.unit_cost_snapshot IS NULL OR si.total_cost_snapshot IS NULL) THEN 1 ELSE 0 END) as incomplete_cost_count
            ')
            ->where('si.tenant_id', $tenantId)
            ->whereNull('s.deleted_at')
            ->whereIn('s.branch_id', $branchIds)
            ->whereIn('s.status', SalesReportService::VALID_SALE_STATUSES)
            ->whereBetween('s.sale_date', [$startAt, $endAt])
            ->when($categoryId, fn ($q) => $q->where('p.category_id', $categoryId))
            ->groupBy('si.product_id', 'si.product_variant_id', 'p.category_id', 'pc.name', 'p.product_type', 'p.track_inventory', 's.branch_id', 'b.name', DB::raw('DATE(s.sale_date)'))
            ->get();

        // 2. Aggregated Completed Sales Return Items by (product, variant, category, branch, date)
        $returnItemRows = $db->table('sales_return_items as sri')
            ->join('sales_returns as sr', 'sr.id', '=', 'sri.sales_return_id')
            ->leftJoin('products as p', 'p.id', '=', 'sri.product_id')
            ->leftJoin('product_categories as pc', 'pc.id', '=', 'p.category_id')
            ->leftJoin('branches as b', 'b.id', '=', 'sr.branch_id')
            ->selectRaw('
                sri.product_id,
                sri.product_variant_id,
                MAX(p.product_name) as product_name,
                p.category_id,
                COALESCE(pc.name, "Tanpa Kategori") as category_name,
                COALESCE(p.product_type, "goods") as product_type,
                COALESCE(p.track_inventory, 1) as track_inventory,
                sr.branch_id,
                COALESCE(b.name, "-") as branch_name,
                DATE(sr.return_date) as report_date,
                COALESCE(SUM(sri.quantity), 0) as returned_qty,
                COALESCE(SUM(sri.refund_subtotal), 0) as returned_revenue,
                COALESCE(SUM(CASE WHEN COALESCE(p.product_type, "goods") = "service" OR COALESCE(p.track_inventory, 1) = 0 THEN 0 ELSE COALESCE(sri.base_quantity * sri.unit_cost_snapshot, 0) END), 0) as returned_cogs
            ')
            ->where('sri.tenant_id', $tenantId)
            ->where('sr.status', 'completed')
            ->whereIn('sr.branch_id', $branchIds)
            ->whereBetween('sr.return_date', [$startAt, $endAt])
            ->when($categoryId, fn ($q) => $q->where('p.category_id', $categoryId))
            ->groupBy('sri.product_id', 'sri.product_variant_id', 'p.category_id', 'pc.name', 'p.product_type', 'p.track_inventory', 'sr.branch_id', 'b.name', DB::raw('DATE(sr.return_date)'))
            ->get();

        $totalNetSales = 0.0;
        $totalCogs = 0.0;
        $incompleteCount = 0;

        $byProduct = [];
        $byCategory = [];
        $byBranch = [];
        $byDate = [];

        foreach ($saleItemRows as $r) {
            $rev = (float) $r->net_revenue;
            $cogs = (float) $r->sold_cogs;
            $qty = (float) $r->sold_qty;
            $inc = (int) $r->incomplete_cost_count;

            $totalNetSales += $rev;
            $totalCogs += $cogs;
            $incompleteCount += $inc;

            $pKey = $r->product_id . ':' . ($r->product_variant_id ?? 0);
            if (!isset($byProduct[$pKey])) {
                $byProduct[$pKey] = [
                    'product_id' => (int) $r->product_id,
                    'product_variant_id' => $r->product_variant_id ? (int) $r->product_variant_id : null,
                    'product_name' => (string) $r->product_name,
                    'sku' => (string) ($r->sku ?? ''),
                    'variant_name' => $r->variant_name ? (string) $r->variant_name : null,
                    'category_name' => (string) $r->category_name,
                    'product_type' => (string) $r->product_type,
                    'sold_quantity' => 0.0,
                    'returned_quantity' => 0.0,
                    'net_quantity' => 0.0,
                    'net_sales' => 0.0,
                    'cogs' => 0.0,
                ];
            }
            $byProduct[$pKey]['sold_quantity'] += $qty;
            $byProduct[$pKey]['net_quantity'] += $qty;
            $byProduct[$pKey]['net_sales'] += $rev;
            $byProduct[$pKey]['cogs'] += $cogs;

            $cKey = (string) ($r->category_id ?? 0);
            if (!isset($byCategory[$cKey])) {
                $byCategory[$cKey] = [
                    'category_id' => $r->category_id ? (int) $r->category_id : null,
                    'category_name' => (string) $r->category_name,
                    'net_quantity' => 0.0,
                    'net_sales' => 0.0,
                    'cogs' => 0.0,
                ];
            }
            $byCategory[$cKey]['net_quantity'] += $qty;
            $byCategory[$cKey]['net_sales'] += $rev;
            $byCategory[$cKey]['cogs'] += $cogs;

            $bKey = (string) $r->branch_id;
            if (!isset($byBranch[$bKey])) {
                $byBranch[$bKey] = [
                    'branch_id' => (int) $r->branch_id,
                    'branch_name' => (string) $r->branch_name,
                    'net_sales' => 0.0,
                    'cogs' => 0.0,
                ];
            }
            $byBranch[$bKey]['net_sales'] += $rev;
            $byBranch[$bKey]['cogs'] += $cogs;

            $dKey = (string) $r->report_date;
            if (!isset($byDate[$dKey])) {
                $byDate[$dKey] = ['date' => $dKey, 'net_sales' => 0.0, 'cogs' => 0.0];
            }
            $byDate[$dKey]['net_sales'] += $rev;
            $byDate[$dKey]['cogs'] += $cogs;
        }

        // Subtract returns consistently from revenue, quantity, and COGS
        foreach ($returnItemRows as $r) {
            $rev = (float) $r->returned_revenue;
            $cogs = (float) $r->returned_cogs;
            $qty = (float) $r->returned_qty;

            $totalNetSales -= $rev;
            $totalCogs -= $cogs;

            $pKey = $r->product_id . ':' . ($r->product_variant_id ?? 0);
            if (isset($byProduct[$pKey])) {
                $byProduct[$pKey]['returned_quantity'] += $qty;
                $byProduct[$pKey]['net_quantity'] -= $qty;
                $byProduct[$pKey]['net_sales'] -= $rev;
                $byProduct[$pKey]['cogs'] -= $cogs;
            }

            $cKey = (string) ($r->category_id ?? 0);
            if (isset($byCategory[$cKey])) {
                $byCategory[$cKey]['net_quantity'] -= $qty;
                $byCategory[$cKey]['net_sales'] -= $rev;
                $byCategory[$cKey]['cogs'] -= $cogs;
            }

            $bKey = (string) $r->branch_id;
            if (isset($byBranch[$bKey])) {
                $byBranch[$bKey]['net_sales'] -= $rev;
                $byBranch[$bKey]['cogs'] -= $cogs;
            }

            $dKey = (string) $r->report_date;
            if (!isset($byDate[$dKey])) {
                $byDate[$dKey] = ['date' => $dKey, 'net_sales' => 0.0, 'cogs' => 0.0];
            }
            $byDate[$dKey]['net_sales'] -= $rev;
            $byDate[$dKey]['cogs'] -= $cogs;
        }

        $finalize = function (array $row): array {
            $ns = round($row['net_sales'], 2);
            $cg = round($row['cogs'], 2);
            $gp = round($ns - $cg, 2);
            $row['net_sales'] = $ns;
            $row['cogs'] = $cg;
            $row['gross_profit'] = $gp;
            $row['margin_percent'] = $ns > 0 ? round(($gp / $ns) * 100, 2) : 0.0;
            if (isset($row['sold_quantity'])) {
                $row['sold_quantity'] = round($row['sold_quantity'], 4);
                $row['returned_quantity'] = round($row['returned_quantity'], 4);
                $row['net_quantity'] = round($row['net_quantity'], 4);
            } elseif (isset($row['net_quantity'])) {
                $row['net_quantity'] = round($row['net_quantity'], 4);
            }
            return $row;
        };

        $totalNetSales = round($totalNetSales, 2);
        $totalCogs = round($totalCogs, 2);
        $totalGrossProfit = round($totalNetSales - $totalCogs, 2);
        $marginPct = $totalNetSales > 0 ? round(($totalGrossProfit / $totalNetSales) * 100, 2) : 0.0;

        $productList = array_values(array_map($finalize, $byProduct));
        usort($productList, fn ($a, $b) => $b['gross_profit'] <=> $a['gross_profit']);

        $categoryList = array_values(array_map($finalize, $byCategory));
        usort($categoryList, fn ($a, $b) => $b['gross_profit'] <=> $a['gross_profit']);

        $branchList = array_values(array_map($finalize, $byBranch));
        usort($branchList, fn ($a, $b) => $b['gross_profit'] <=> $a['gross_profit']);

        ksort($byDate);
        $trendList = array_values(array_map($finalize, $byDate));

        return [
            'summary' => [
                'net_sales' => $totalNetSales,
                'cogs' => $totalCogs,
                'gross_profit' => $totalGrossProfit,
                'margin_percent' => $marginPct,
                'has_incomplete_cost_data' => $incompleteCount > 0,
                'incomplete_cost_items_count' => $incompleteCount,
            ],
            'by_product' => $productList,
            'by_category' => $categoryList,
            'by_branch' => $branchList,
            'daily_trend' => $trendList,
        ];
    }
}
