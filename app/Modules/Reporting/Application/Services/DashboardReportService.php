<?php

namespace App\Modules\Reporting\Application\Services;

class DashboardReportService
{
    public function __construct(
        protected ReportFilterHelper $helper,
        protected SalesReportService $salesService,
        protected ProfitReportService $profitService,
        protected InventoryReportService $inventoryService,
        protected ProcurementReportService $procurementService,
        protected ExpenseReportService $expenseService
    ) {}

    /**
     * Ringkasan Operasional Beranda (Dashboard):
     * Menggunakan rumus tunggal dari masing-masing service laporan (zero formula duplication).
     */
    public function getDashboard(
        int $tenantId,
        array $allowedBranchIds,
        array $allowedWarehouseIds,
        bool $canViewProfit,
        bool $canViewInventoryCost,
        bool $canViewProcurementCost,
        array $filters = []
    ): array {
        $period = $this->helper->resolvePeriod($filters, 'today');
        $branchIds = $this->helper->resolveBranchFilter(
            isset($filters['branch_id']) && $filters['branch_id'] !== '' ? (int) $filters['branch_id'] : null,
            $allowedBranchIds
        );

        if (empty($branchIds)) {
            return [
                'period' => $period,
                'kpis' => [
                    'sales' => $this->helper->compareMetric(0, 0, true),
                    'transactions_count' => $this->helper->compareMetric(0, 0, true),
                    'average_transaction' => $this->helper->compareMetric(0, 0, true),
                    'gross_profit' => $canViewProfit ? $this->helper->compareMetric(0, 0, true) : null,
                    'expenses' => $this->helper->compareMetric(0, 0, false),
                    'purchases' => $canViewProcurementCost ? $this->helper->compareMetric(0, 0, false) : null,
                    'items_sold_qty' => $this->helper->compareMetric(0, 0, true),
                    'low_stock_count' => 0,
                    'out_of_stock_count' => 0,
                ],
                'sales_trend' => [],
                'top_products' => [],
                'low_stock_items' => [],
            ];
        }

        // 1. Sales (current & previous)
        $curSales = $this->salesService->computeSalesSummary($tenantId, $branchIds, $period['start_at'], $period['end_at']);
        $prevSales = $this->salesService->computeSalesSummary($tenantId, $branchIds, $period['prev_start_at'], $period['prev_end_at']);

        // 2. Gross Profit (only if authorized)
        $curProfit = $canViewProfit
            ? $this->profitService->computeProfitBreakdown($tenantId, $branchIds, $period['start_at'], $period['end_at'])
            : null;
        $prevProfit = $canViewProfit
            ? $this->profitService->computeProfitBreakdown($tenantId, $branchIds, $period['prev_start_at'], $period['prev_end_at'])
            : null;

        // 3. Expenses (lower is better -> higherIsBetter = false)
        $curExp = $this->expenseService->computeSummary($tenantId, $branchIds, $period['start_date'], $period['end_date']);
        $prevExp = $this->expenseService->computeSummary($tenantId, $branchIds, $period['prev_start_date'], $period['prev_end_date']);

        // 4. Procurement (received in period)
        $effWhIds = $this->inventoryService->resolveEffectiveWarehouses($tenantId, $branchIds, $allowedWarehouseIds);
        $curProc = !empty($effWhIds)
            ? $this->procurementService->computeSummary($tenantId, $branchIds, $effWhIds, $period['start_date'], $period['end_date'], null, $canViewProcurementCost)
            : ['received_total' => $canViewProcurementCost ? 0.0 : null, 'received_count' => 0];
        $prevProc = !empty($effWhIds)
            ? $this->procurementService->computeSummary($tenantId, $branchIds, $effWhIds, $period['prev_start_date'], $period['prev_end_date'], null, $canViewProcurementCost)
            : ['received_total' => $canViewProcurementCost ? 0.0 : null, 'received_count' => 0];

        // 5. Inventory alerts (low stock & out of stock)
        $invReport = $this->inventoryService->getInventoryReport($tenantId, $branchIds, $allowedWarehouseIds, $canViewInventoryCost, [
            'branch_id' => $filters['branch_id'] ?? null,
            'stock_status' => 'low',
            'per_page' => 5,
        ]);

        // 6. Sales trend (7 days if today/yesterday, else current period)
        $trendFilters = in_array($period['preset'], ['today', 'yesterday'], true)
            ? ['preset' => 'last_7_days', 'branch_id' => $filters['branch_id'] ?? null, 'per_page' => 5]
            : ['preset' => $period['preset'], 'date_from' => $period['start_date'], 'date_to' => $period['end_date'], 'branch_id' => $filters['branch_id'] ?? null, 'per_page' => 5];
        $salesDetail = $this->salesService->getSalesReport($tenantId, $branchIds, $trendFilters);

        // 7. Top 5 products in current period
        $topProducts = $this->salesService->getProductReport($tenantId, $branchIds, $canViewProfit, $this->profitService, [
            'preset' => $period['preset'],
            'date_from' => $period['start_date'],
            'date_to' => $period['end_date'],
            'branch_id' => $filters['branch_id'] ?? null,
            'sort_by' => 'quantity',
            'limit' => 5,
        ])['top_products'];

        return [
            'period' => $period,
            'permissions' => [
                'can_view_profit' => $canViewProfit,
                'can_view_inventory_cost' => $canViewInventoryCost,
                'can_view_procurement_cost' => $canViewProcurementCost,
            ],
            'kpis' => [
                'sales' => $this->helper->compareMetric($curSales['net_sales'], $prevSales['net_sales'], true),
                'transactions_count' => $this->helper->compareMetric((float) $curSales['transactions_count'], (float) $prevSales['transactions_count'], true),
                'average_transaction' => $this->helper->compareMetric($curSales['average_transaction'], $prevSales['average_transaction'], true),
                'gross_profit' => $canViewProfit && $curProfit && $prevProfit
                    ? array_merge(
                        $this->helper->compareMetric($curProfit['summary']['gross_profit'], $prevProfit['summary']['gross_profit'], true),
                        [
                            'margin_percent' => $curProfit['summary']['margin_percent'],
                            'has_incomplete_cost_data' => $curProfit['summary']['has_incomplete_cost_data'],
                        ]
                    )
                    : null,
                'expenses' => $this->helper->compareMetric($curExp['total_expenses'], $prevExp['total_expenses'], false),
                'purchases' => $canViewProcurementCost
                    ? $this->helper->compareMetric((float) ($curProc['received_total'] ?? 0), (float) ($prevProc['received_total'] ?? 0), false)
                    : null,
                'items_sold_qty' => $this->helper->compareMetric($curSales['items_sold_qty'], $prevSales['items_sold_qty'], true),
                'low_stock_count' => (int) $invReport['summary']['low_stock_count'],
                'out_of_stock_count' => (int) $invReport['summary']['out_of_stock_count'],
                'inventory_value' => $invReport['summary']['total_inventory_value'],
            ],
            'sales_trend' => $salesDetail['daily_trend'],
            'top_products' => $topProducts,
            'low_stock_items' => $invReport['items']['items'],
        ];
    }
}
