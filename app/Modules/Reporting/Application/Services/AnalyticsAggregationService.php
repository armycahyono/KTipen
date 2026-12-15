<?php

namespace App\Modules\Reporting\Application\Services;

use App\Modules\Expense\Domain\Models\Expense;
use App\Modules\Inventory\Domain\Models\InventoryBalance;
use App\Modules\Reporting\Domain\Models\AnalyticsDailyProduct;
use App\Modules\Reporting\Domain\Models\AnalyticsDailySales;
use App\Modules\Sales\Domain\Models\Payment;
use App\Modules\Sales\Domain\Models\Sale;
use App\Modules\Sales\Domain\Models\SaleItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AnalyticsAggregationService
{
    /**
     * Resolusi zona waktu tenant yang valid (fallback ke config app.timezone).
     */
    private function resolveTenantTimezone(int $tenantId): string
    {
        $appTz = (string) config('app.timezone', 'Asia/Jakarta');
        $rawTimezone = DB::table('tenants')->where('id', $tenantId)->value('timezone');

        if (is_string($rawTimezone) && trim($rawTimezone) !== '') {
            try {
                new \DateTimeZone($rawTimezone);
                return $rawTimezone;
            } catch (\Throwable) {
                return $appTz;
            }
        }

        return $appTz;
    }

    /**
     * Parse tanggal pada timezone tenant secara deterministik.
     */
    private function parseTenantDate(?string $targetDate, string $tenantTz): Carbon
    {
        if ($targetDate !== null && trim($targetDate) !== '') {
            $clean = trim($targetDate);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $clean) === 1) {
                $parsed = Carbon::createFromFormat('!Y-m-d', $clean, $tenantTz);
                if ($parsed !== false) {
                    return $parsed->startOfDay();
                }
            }

            return Carbon::parse($clean, $tenantTz)->startOfDay();
        }

        return Carbon::now($tenantTz)->startOfDay();
    }

    /**
     * Konversi rentang tanggal lokal tenant ke batas setengah-terbuka [start, exclusiveEnd)
     * dalam timezone penyimpanan aplikasi.
     *
     * @return array{0: string, 1: string}
     */
    private function toAppDateBounds(Carbon $startTenantDate, Carbon $endTenantDate, string $appTz): array
    {
        $startBound = $startTenantDate->copy()
            ->startOfDay()
            ->setTimezone($appTz)
            ->format('Y-m-d H:i:s');

        $exclusiveEndBound = $endTenantDate->copy()
            ->addDay()
            ->startOfDay()
            ->setTimezone($appTz)
            ->format('Y-m-d H:i:s');

        return [$startBound, $exclusiveEndBound];
    }

    /**
     * Terapkan filter batas setengah-terbuka pada sale_date (fallback ke created_at bila sale_date null).
     */
    private function applySaleDateBounds(object $query, string $startBound, string $exclusiveEndBound, string $columnPrefix = ''): void
    {
        $saleDateCol = $columnPrefix . 'sale_date';
        $createdAtCol = $columnPrefix . 'created_at';

        $query->where(function ($dateQuery) use ($saleDateCol, $createdAtCol, $startBound, $exclusiveEndBound) {
            $dateQuery->where(function ($q) use ($saleDateCol, $startBound, $exclusiveEndBound) {
                $q->whereNotNull($saleDateCol)
                    ->where($saleDateCol, '>=', $startBound)
                    ->where($saleDateCol, '<', $exclusiveEndBound);
            })->orWhere(function ($q) use ($saleDateCol, $createdAtCol, $startBound, $exclusiveEndBound) {
                $q->whereNull($saleDateCol)
                    ->where($createdAtCol, '>=', $startBound)
                    ->where($createdAtCol, '<', $exclusiveEndBound);
            });
        });
    }

    /**
     * Normalisasi cakupan cabang efektif dari branch_id eksplisit atau daftar cabang yang diizinkan.
     *
     * @param array<int, int>|null $allowedBranchIds
     * @return array<int, int>|null
     */
    private function normalizeEffectiveBranchIds(?int $branchId, ?array $allowedBranchIds): ?array
    {
        if ($branchId !== null && $branchId > 0) {
            return [$branchId];
        }

        if ($allowedBranchIds !== null) {
            return array_values(array_unique(array_filter(
                array_map('intval', $allowedBranchIds),
                static fn (int $id): bool => $id > 0
            )));
        }

        return null;
    }

    /**
     * Hitung & Proyeksikan Agregat Penjualan Harian (CQRS Read Projection)
     */
    public function aggregateDailySales(int $tenantId, ?string $targetDate = null, ?int $branchId = null): array
    {
        $appTz = (string) config('app.timezone', 'Asia/Jakarta');
        $tenantTz = $this->resolveTenantTimezone($tenantId);
        $dateObj = $this->parseTenantDate($targetDate, $tenantTz);
        $date = $dateObj->toDateString();
        [$startBound, $exclusiveEndBound] = $this->toAppDateBounds($dateObj, $dateObj, $appTz);

        $query = Sale::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('status', 'completed');
        $this->applySaleDateBounds($query, $startBound, $exclusiveEndBound);

        if ($branchId) {
            $query->where('branch_id', $branchId);
        }

        $branches = $branchId
            ? [$branchId]
            : (clone $query)->distinct()->pluck('branch_id')->toArray();

        if (empty($branches)) {
            $defaultBranchId = DB::table('branches')
                ->where('tenant_id', $tenantId)
                ->orderByDesc('is_main_branch')
                ->orderBy('id')
                ->value('id');
            $branches = $defaultBranchId ? [(int) $defaultBranchId] : [];
        }

        $results = [];

        foreach ($branches as $bId) {
            $bQuery = Sale::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('branch_id', $bId)
                ->where('status', 'completed');
            $this->applySaleDateBounds($bQuery, $startBound, $exclusiveEndBound);

            $totalOrders = (int) (clone $bQuery)->count();
            $grossSales = (float) (clone $bQuery)->sum('subtotal');
            $discounts = (float) (clone $bQuery)->sum('discount_amount');
            $taxes = (float) (clone $bQuery)->sum('tax_amount');
            $netSales = max(0.0, $grossSales - $discounts);

            // Hitung HPP COGS dari sale items
            $saleIds = (clone $bQuery)->pluck('id')->toArray();
            $cogs = 0.0;
            if (!empty($saleIds)) {
                $cogs = (float) SaleItem::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->whereIn('sale_id', $saleIds)
                    ->select(DB::raw('SUM(quantity * unit_cost) as total_cogs'))
                    ->value('total_cogs');
            }

            $grossProfit = $netSales - $cogs;

            $record = AnalyticsDailySales::withoutGlobalScopes()->updateOrCreate(
                [
                    'branch_id' => $bId,
                    'date' => $date,
                ],
                [
                    'tenant_id' => $tenantId,
                    'total_orders' => $totalOrders,
                    'gross_sales' => $grossSales,
                    'discounts' => $discounts,
                    'taxes' => $taxes,
                    'net_sales' => $netSales,
                    'cogs' => $cogs,
                    'gross_profit' => $grossProfit,
                ]
            );

            $results[] = $record;
        }

        return $results;
    }

    /**
     * Hitung & Proyeksikan Agregat Kinerja Produk Harian
     */
    public function aggregateDailyProducts(int $tenantId, ?string $targetDate = null, ?int $branchId = null): array
    {
        $appTz = (string) config('app.timezone', 'Asia/Jakarta');
        $tenantTz = $this->resolveTenantTimezone($tenantId);
        $dateObj = $this->parseTenantDate($targetDate, $tenantTz);
        $date = $dateObj->toDateString();
        [$startBound, $exclusiveEndBound] = $this->toAppDateBounds($dateObj, $dateObj, $appTz);

        $query = SaleItem::withoutGlobalScopes()
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->where('sale_items.tenant_id', $tenantId)
            ->where('sales.status', 'completed');
        $this->applySaleDateBounds($query, $startBound, $exclusiveEndBound, 'sales.');

        if ($branchId) {
            $query->where('sales.branch_id', $branchId);
        }

        $items = $query->select(
            'sales.branch_id',
            'sale_items.product_variant_id',
            DB::raw('SUM(sale_items.quantity) as total_qty'),
            DB::raw('SUM(sale_items.subtotal) as total_gross'),
            DB::raw('SUM(sale_items.discount_amount) as total_discount'),
            DB::raw('SUM(sale_items.quantity * sale_items.unit_cost) as total_cogs')
        )
        ->groupBy('sales.branch_id', 'sale_items.product_variant_id')
        ->get();

        $results = [];

        foreach ($items as $item) {
            $bId = (int) $item->branch_id;
            $pvId = (int) $item->product_variant_id;
            $qty = (float) $item->total_qty;
            $gross = (float) $item->total_gross;
            $disc = (float) $item->total_discount;
            $cogs = (float) $item->total_cogs;
            $net = max(0.0, $gross - $disc);
            $profit = $net - $cogs;

            $record = AnalyticsDailyProduct::withoutGlobalScopes()->updateOrCreate(
                [
                    'branch_id' => $bId,
                    'product_variant_id' => $pvId,
                    'date' => $date,
                ],
                [
                    'tenant_id' => $tenantId,
                    'quantity_sold' => $qty,
                    'gross_sales' => $gross,
                    'discounts' => $disc,
                    'net_sales' => $net,
                    'cogs' => $cogs,
                    'profit' => $profit,
                ]
            );

            $results[] = $record;
        }

        return $results;
    }

    /**
     * Dapatkan Ringkasan Dashboard Eksekutif Lengkap (Executive Dashboard KPIs)
     *
     * @param array<int, int>|null $allowedBranchIds Pembatasan cabang wajib untuk user branch-scoped
     */
    public function getExecutiveDashboard(
        int $tenantId,
        ?int $branchId = null,
        ?string $targetDate = null,
        string $period = 'today',
        ?array $allowedBranchIds = null,
        ?array $allowedWarehouseIds = null
    ): array {
        $appTz = (string) config('app.timezone', 'Asia/Jakarta');
        $tenantTz = $this->resolveTenantTimezone($tenantId);
        $todayTenant = Carbon::now($tenantTz)->startOfDay();
        $anchorDate = $this->parseTenantDate($targetDate, $tenantTz);

        [$startDateObj, $endDateObj] = match ($period) {
            'yesterday' => [$todayTenant->copy()->subDay(), $todayTenant->copy()->subDay()],
            '7days' => [$anchorDate->copy()->subDays(6), $anchorDate->copy()],
            'month' => [$anchorDate->copy()->startOfMonth(), $anchorDate->copy()->endOfMonth()],
            'custom' => [$anchorDate->copy(), $anchorDate->copy()],
            default => [$todayTenant->copy(), $todayTenant->copy()],
        };

        $startDate = $startDateObj->toDateString();
        $endDate = $endDateObj->toDateString();
        $date = $endDate;
        [$startBound, $exclusiveEndBound] = $this->toAppDateBounds($startDateObj, $endDateObj, $appTz);

        $effectiveBranchIds = $this->normalizeEffectiveBranchIds($branchId, $allowedBranchIds);

        // 1. Jalankan Agregasi Real-Time sesuai cakupan cabang
        $refreshDate = $startDate === $endDate ? $date : $todayTenant->toDateString();
        if ($effectiveBranchIds === null) {
            $this->aggregateDailySales($tenantId, $refreshDate, null);
            if ($startDate === $endDate) {
                $this->aggregateDailyProducts($tenantId, $refreshDate, null);
            }
        } else {
            foreach ($effectiveBranchIds as $bId) {
                $this->aggregateDailySales($tenantId, $refreshDate, $bId);
                if ($startDate === $endDate) {
                    $this->aggregateDailyProducts($tenantId, $refreshDate, $bId);
                }
            }
        }

        // 2. Ambil KPI Penjualan langsung dari transaksi valid (net terhadap retur — BF-RPT-001)
        $salesRangeQuery = Sale::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereIn('status', ['completed', 'partially_returned', 'returned']);
        $this->applySaleDateBounds($salesRangeQuery, $startBound, $exclusiveEndBound);

        if ($effectiveBranchIds !== null) {
            $salesRangeQuery->whereIn('branch_id', $effectiveBranchIds);
        }

        $totalOrders = (int) (clone $salesRangeQuery)->count();
        $grossSales = (float) (clone $salesRangeQuery)->sum('subtotal');
        $discounts = (float) (clone $salesRangeQuery)->sum('discount_amount');

        // Potong total retur penjualan pada rentang tanggal yang sama (BF-RPT-001)
        $returnsQuery = DB::table('sales_returns')
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->where('status', '!=', 'cancelled')
            ->where('return_date', '>=', $startBound)
            ->where('return_date', '<', $exclusiveEndBound);
        if ($effectiveBranchIds !== null) {
            $returnsQuery->whereIn('branch_id', $effectiveBranchIds);
        }
        $totalReturnsAmount = (float) (clone $returnsQuery)->sum('total_refund_amount');
        $returnIds = (clone $returnsQuery)->pluck('id')->all();

        $netSales = max(0.0, $grossSales - $discounts - $totalReturnsAmount);

        $saleIds = (clone $salesRangeQuery)->pluck('id')->toArray();
        $cogs = 0.0;
        $totalUnitsSold = 0.0;
        if (!empty($saleIds)) {
            $itemTotals = SaleItem::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereIn('sale_id', $saleIds)
                ->selectRaw('COALESCE(SUM(quantity), 0) as total_units_sold, COALESCE(SUM(quantity * unit_cost), 0) as total_cogs')
                ->first();
            $totalUnitsSold = (float) ($itemTotals->total_units_sold ?? 0.0);
            $cogs = (float) ($itemTotals->total_cogs ?? 0.0);
        }
        if (!empty($returnIds)) {
            $returnedCogs = (float) DB::table('sales_return_items as sri')
                ->join('sale_items as si', 'si.id', '=', 'sri.sale_item_id')
                ->leftJoin('sales_return_inspections as ins', 'ins.sales_return_item_id', '=', 'sri.id')
                ->where('sri.tenant_id', $tenantId)
                ->whereIn('sri.sales_return_id', $returnIds)
                ->where(function ($q) {
                    $q->whereNull('ins.condition_status')
                        ->orWhere('ins.condition_status', 'good');
                })
                ->selectRaw('COALESCE(SUM(sri.quantity * si.unit_cost), 0) as returned_cogs')
                ->value('returned_cogs');
            $cogs = max(0.0, $cogs - $returnedCogs);
        }
        $grossProfit = $netSales - $cogs;
        $aov = $totalOrders > 0 ? round($netSales / $totalOrders, 2) : 0.0;

        // 2b. Pengeluaran Operasional Tercatat (expenses status paid/approved, tidak termasuk draft/cancelled)
        $expensesQuery = DB::table('expenses')
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->whereIn('status', ['paid', 'approved'])
            ->whereBetween('expense_date', [$startDate, $endDate]);

        if ($effectiveBranchIds !== null) {
            $expensesQuery->whereIn('branch_id', $effectiveBranchIds);
        }

        $expenseRow = $expensesQuery
            ->selectRaw('COUNT(*) as expense_count, COALESCE(SUM(total_amount), 0) as total_expenses')
            ->first();
        $recordedExpenses = (float) ($expenseRow->total_expenses ?? 0.0);
        $recordedExpensesCount = (int) ($expenseRow->expense_count ?? 0);

        // 3. Produk Terlaris (Top 5 Best Sellers dalam rentang tanggal)
        $topProductsQuery = SaleItem::withoutGlobalScopes()
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->join('product_variants', 'sale_items.product_variant_id', '=', 'product_variants.id')
            ->join('products', 'product_variants.product_id', '=', 'products.id')
            ->where('sale_items.tenant_id', $tenantId)
            ->where('sales.status', 'completed');
        $this->applySaleDateBounds($topProductsQuery, $startBound, $exclusiveEndBound, 'sales.');

        if ($effectiveBranchIds !== null) {
            $topProductsQuery->whereIn('sales.branch_id', $effectiveBranchIds);
        }

        $topProductRows = $topProductsQuery
            ->select(
                'sale_items.product_variant_id',
                'products.product_name',
                'product_variants.variant_name',
                DB::raw('SUM(sale_items.quantity) as quantity_sold'),
                DB::raw('SUM(GREATEST(0, sale_items.subtotal - sale_items.discount_amount)) as net_sales'),
                DB::raw('SUM(sale_items.quantity * sale_items.unit_cost) as total_cogs')
            )
            ->groupBy('sale_items.product_variant_id', 'products.product_name', 'product_variants.variant_name')
            ->orderByDesc('quantity_sold')
            ->limit(5)
            ->get();

        $topProducts = [];
        foreach ($topProductRows as $p) {
            $pNet = (float) $p->net_sales;
            $pCogs = (float) $p->total_cogs;
            $topProducts[] = [
                'variant_id' => (int) $p->product_variant_id,
                'product_name' => $p->product_name ?: 'Produk',
                'variant_name' => $p->variant_name,
                'quantity_sold' => (float) $p->quantity_sold,
                'net_sales' => round($pNet, 2),
                'profit' => round($pNet - $pCogs, 2),
            ];
        }

        // 3b. Tren Penjualan 7 Hari Terakhir per Cabang (konsisten dengan branch filter & tenant timezone)
        $trendEnd = $endDateObj->copy();
        $trendStart = $trendEnd->copy()->subDays(6);
        [$trendStartBound, $trendExclusiveEndBound] = $this->toAppDateBounds($trendStart, $trendEnd, $appTz);

        $branchPalette = ['#0D9488', '#6366F1', '#F59E0B', '#EC4899', '#0EA5E9', '#8B5CF6', '#10B981'];
        $branchesQuery = DB::table('branches')
            ->where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->orderByDesc('is_main_branch')
            ->orderBy('id');

        if ($effectiveBranchIds !== null) {
            $branchesQuery->whereIn('id', $effectiveBranchIds);
        }

        $branchesList = $branchesQuery->get(['id', 'name']);

        $trendBranches = [];
        foreach ($branchesList as $idx => $b) {
            $trendBranches[] = [
                'id' => (int) $b->id,
                'name' => (string) $b->name,
                'color' => $branchPalette[$idx % count($branchPalette)],
            ];
        }

        $trendSalesQuery = DB::table('sales')
            ->where('tenant_id', $tenantId)
            ->where('status', 'completed');
        $this->applySaleDateBounds($trendSalesQuery, $trendStartBound, $trendExclusiveEndBound);

        if ($effectiveBranchIds !== null) {
            $trendSalesQuery->whereIn('branch_id', $effectiveBranchIds);
        }

        $trendRawRows = $trendSalesQuery->get(['branch_id', 'sale_date', 'created_at', 'subtotal', 'discount_amount']);

        $salesMatrix = [];
        foreach ($trendRawRows as $row) {
            $rawDate = $row->sale_date ?: $row->created_at;
            if (!$rawDate) {
                continue;
            }
            $localDay = Carbon::parse((string) $rawDate, $appTz)
                ->setTimezone($tenantTz)
                ->toDateString();
            $bId = (int) $row->branch_id;
            $rowNet = max(0.0, (float) $row->subtotal - (float) $row->discount_amount);

            if (!isset($salesMatrix[$localDay][$bId])) {
                $salesMatrix[$localDay][$bId] = ['net_sales' => 0.0, 'orders' => 0];
            }
            $salesMatrix[$localDay][$bId]['net_sales'] += $rowNet;
            $salesMatrix[$localDay][$bId]['orders'] += 1;
        }

        $dayShortNames = [
            0 => 'Min',
            1 => 'Sen',
            2 => 'Sel',
            3 => 'Rab',
            4 => 'Kam',
            5 => 'Jum',
            6 => 'Sab',
        ];

        $trendDays = [];
        $peakDay = null;
        for ($d = $trendStart->copy(); $d->lte($trendEnd); $d->addDay()) {
            $dStr = $d->toDateString();
            $dayTotal = 0.0;
            $dayOrders = 0;
            $byBranch = [];
            foreach ($trendBranches as $tb) {
                $cell = $salesMatrix[$dStr][$tb['id']] ?? ['net_sales' => 0.0, 'orders' => 0];
                $cellNet = round((float) $cell['net_sales'], 2);
                $dayTotal += $cellNet;
                $dayOrders += $cell['orders'];
                $byBranch[] = [
                    'branch_id' => $tb['id'],
                    'branch_name' => $tb['name'],
                    'color' => $tb['color'],
                    'net_sales' => $cellNet,
                    'orders' => $cell['orders'],
                ];
            }

            $dayEntry = [
                'date' => $dStr,
                'day' => $dayShortNames[(int) $d->dayOfWeek],
                'label' => $d->translatedFormat('d M'),
                'total_sales' => round($dayTotal, 2),
                'total_orders' => $dayOrders,
                'by_branch' => $byBranch,
            ];
            $trendDays[] = $dayEntry;

            if ($peakDay === null || $dayEntry['total_sales'] > $peakDay['total_sales']) {
                $peakDay = [
                    'day' => $dayEntry['day'],
                    'label' => $dayEntry['label'],
                    'total_sales' => $dayEntry['total_sales'],
                ];
            }
        }

        // 4. Peringatan Stok Kritis per Cabang (memperhitungkan reorder_point_qty dan min_stock_qty)
        $lowStockBaseQuery = InventoryBalance::withoutGlobalScopes()
            ->join('warehouses as w', 'w.id', '=', 'inventory_balances.warehouse_id')
            ->where('inventory_balances.tenant_id', $tenantId)
            ->where('w.tenant_id', $tenantId)
            ->where('w.status', 'active')
            ->where(function ($q) {
                $q->where(function ($q1) {
                    $q1->where('inventory_balances.reorder_point_qty', '>', 0)
                        ->whereColumn('inventory_balances.available_qty', '<=', 'inventory_balances.reorder_point_qty');
                })->orWhere(function ($q2) {
                    $q2->where('inventory_balances.min_stock_qty', '>', 0)
                        ->whereColumn('inventory_balances.available_qty', '<=', 'inventory_balances.min_stock_qty');
                })->orWhere(function ($q3) {
                    $q3->where('inventory_balances.reorder_point_qty', '<=', 0)
                        ->where('inventory_balances.min_stock_qty', '<=', 0)
                        ->where('inventory_balances.available_qty', '<=', 0);
                });
            });

        if ($effectiveBranchIds !== null) {
            if (empty($effectiveBranchIds)) {
                $lowStockBaseQuery->whereRaw('1 = 0');
            } else {
                $lowStockBaseQuery->whereExists(function ($sub) use ($tenantId, $effectiveBranchIds) {
                    $sub->select(DB::raw(1))
                        ->from('branch_warehouse as bw')
                        ->whereColumn('bw.warehouse_id', 'w.id')
                        ->where('bw.tenant_id', $tenantId)
                        ->whereIn('bw.branch_id', $effectiveBranchIds)
                        ->where('bw.status', 'active');
                });
            }
        }

        if ($allowedWarehouseIds !== null) {
            if (empty($allowedWarehouseIds)) {
                $lowStockBaseQuery->whereRaw('1 = 0');
            } else {
                $lowStockBaseQuery->whereIn('inventory_balances.warehouse_id', $allowedWarehouseIds);
            }
        }

        $lowStockCount = (int) (clone $lowStockBaseQuery)->count();

        $lowStockRows = $lowStockBaseQuery
            ->with('variant.product')
            ->select(
                'inventory_balances.*',
                'w.name as warehouse_name'
            )
            ->orderBy('inventory_balances.available_qty')
            ->orderBy('inventory_balances.id')
            ->limit(5)
            ->get();

        $lowStockAlerts = [];
        foreach ($lowStockRows as $inv) {
            $lowStockAlerts[] = [
                'warehouse_id' => (int) $inv->warehouse_id,
                'branch_id' => $branchId,
                'warehouse_name' => (string) ($inv->warehouse_name ?? 'Gudang'),
                'product_name' => $inv->variant && $inv->variant->product ? $inv->variant->product->product_name : 'Produk',
                'available_qty' => (float) $inv->available_qty,
                'min_stock_qty' => (float) $inv->min_stock_qty,
                'reorder_point' => max((float) $inv->reorder_point_qty, (float) $inv->min_stock_qty),
            ];
        }

        // 5. Ringkasan Pengeluaran Operasional sesuai cakupan cabang
        $expensesQuery = Expense::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->whereBetween('expense_date', [$startDate, $endDate]);
        if ($effectiveBranchIds !== null) {
            $expensesQuery->whereIn('branch_id', $effectiveBranchIds);
        }
        $totalExpenses = (float) $expensesQuery->sum('amount');

        return [
            'date' => $date,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'period' => $period,
            'timezone' => $tenantTz,
            'branch_id' => $branchId,
            'low_stock_count' => $lowStockCount,
            'kpis' => [
                'total_orders' => $totalOrders,
                'total_units_sold' => round($totalUnitsSold, 4),
                'gross_sales' => round($grossSales, 2),
                'discounts' => round($discounts, 2),
                'net_sales' => round($netSales, 2),
                'cogs' => round($cogs, 2),
                'gross_profit' => round($grossProfit, 2),
                'recorded_expenses' => round($recordedExpenses, 2),
                'recorded_expenses_count' => $recordedExpensesCount,
                'average_order_value' => $aov,
                'margin_percent' => $netSales > 0 ? round(($grossProfit / $netSales) * 100, 2) : 0.0,
            ],
            'weekly_branch_trends' => [
                'branches' => $trendBranches,
                'days' => $trendDays,
                'peak_day' => $peakDay,
            ],
            'top_products' => $topProducts,
            'low_stock_alerts' => $lowStockAlerts,
            'expense_summary' => [
                'total_expenses' => round($totalExpenses, 2),
            ],
        ];
    }
}
