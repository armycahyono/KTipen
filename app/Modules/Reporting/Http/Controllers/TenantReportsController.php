<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\SaaS\Application\Services\ExperienceConfigurationService;
use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TenantReportsController extends Controller
{
    public function __construct(
        protected TenantEntitlementService $entitlementService,
        protected ExperienceConfigurationService $experienceService
    ) {}

    public function center(Request $request): JsonResponse
    {
        $user = $request->user();
        $tenantId = (int) ($user?->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0) {
            abort(400, 'Tenant tidak teridentifikasi.');
        }
        if ($user && !$user->canAccessTenant($tenantId)) {
            abort(403, 'Akun Anda tidak memiliki akses ke tenant ini.');
        }

        $report = trim((string) $request->query('report', 'sales_summary'));
        if ($report === '') {
            $report = 'sales_summary';
        }

        $reportCatalog = (array) config('experience.report_catalog', []);
        $reportMeta = $reportCatalog[$report] ?? null;
        if (!is_array($reportMeta)) {
            abort(422, 'Jenis laporan tidak dikenali.');
        }

        $group = trim((string) $request->query('group', (string) ($reportMeta['group'] ?? 'sales')));
        if ($group === '') {
            $group = (string) ($reportMeta['group'] ?? 'sales');
        }

        // 1. Resolusi cakupan cabang sebelum pemeriksaan role efektif
        $branchScope = $this->resolveBranchScope($request, $tenantId, $request->query('branch_id'));
        $effectiveBranchIds = $branchScope['allowed_branch_ids'];
        $roleBranchId = $branchScope['branch_id']
            ?? (!empty($effectiveBranchIds) ? (int) $effectiveBranchIds[0] : null);

        // 2. Otorisasi backend wajib: role & entitlement modul
        if ($user) {
            $effectiveRole = $this->experienceService->resolveEffectiveRole($user, $tenantId, $roleBranchId);
            $allowedRoles = (array) ($reportMeta['allowed_roles'] ?? []);
            if (!empty($allowedRoles) && !in_array($effectiveRole, $allowedRoles, true)) {
                abort(403, 'Peran akun Anda tidak memiliki akses ke laporan ini.');
            }
        }

        $reportFeatureMap = [
            'sales_summary' => 'reporting.sales_summary',
            'sales_by_payment' => 'reporting.sales_summary',
            'sales_by_cashier' => 'reporting.sales_summary',
            'sales_by_product' => 'reporting.sales_summary',
            'sales_by_customer' => 'crm.customers',
            'sales_discounts_returns' => 'pos.sales_return',
            'sales_returns' => 'pos.sales_return',
            'inventory_valuation' => 'reporting.inventory_reports',
            'inventory_stock_card' => 'reporting.inventory_reports',
            'inventory_turnover' => 'reporting.inventory_reports',
            'inventory_critical' => 'reporting.inventory_reports',
            'inventory_opname' => 'inventory.stock_opname',
            'inventory_consolidation' => 'inventory.multi_warehouse',
            'inventory_by_branch' => 'inventory.multi_warehouse',
            'inventory_transfers' => 'inventory.stock_transfer',
            'procurement_orders' => 'procurement.purchase_order',
            'procurement_by_supplier' => 'procurement.purchase_order',
            'finance_pnl' => 'accounting.profit_loss',
            'finance_cashflow' => 'accounting.cash_accounts',
            'finance_ar_ap' => 'accounting.receivables_payables',
            'finance_tax' => 'tax.basic_tax',
        ];

        $requiredFeature = $reportFeatureMap[$report] ?? 'reporting.sales_summary';
        if (!$this->entitlementService->hasFeature($tenantId, $requiredFeature)) {
            return ApiResponse::error(
                title: 'Fitur Laporan Tidak Tersedia',
                message: 'Paket langganan atau add-on toko Anda belum mencakup laporan ini.',
                statusCode: 403,
                errorCode: 'FEATURE_NOT_AVAILABLE',
                errors: ['feature_keys' => [$requiredFeature]]
            );
        }

        // 3. Resolusi & validasi gudang terhadap tenant + akses cabang pengguna
        $warehouseScope = $this->resolveWarehouseScope(
            $request,
            $tenantId,
            $request->query('warehouse_id'),
            $effectiveBranchIds
        );
        $effectiveWarehouseIds = $warehouseScope['allowed_warehouse_ids'];

        // 4. Rentang tanggal berbasis zona waktu tenant -> konversi ke batas app timezone
        $appTz = (string) config('app.timezone', 'Asia/Jakarta');
        $tenantTz = $this->resolveTenantTimezone($tenantId);
        $todayTenant = Carbon::now($tenantTz)->startOfDay();
        $startObj = $this->parseTenantDate($request->query('start_date'), $tenantTz, $todayTenant->copy()->startOfMonth());
        $endObj = $this->parseTenantDate($request->query('end_date'), $tenantTz, $todayTenant->copy());

        if ($endObj->lt($startObj)) {
            abort(422, 'Tanggal akhir tidak boleh lebih kecil dari tanggal awal.');
        }

        $startDate = $startObj->toDateString();
        $endDate = $endObj->toDateString();
        [$startBound, $exclusiveEndBound] = $this->toAppDateBounds($startObj, $endObj, $appTz);

        $search = strtolower(trim((string) $request->query('search', '')));

        $branchesQuery = DB::table('branches')
            ->where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->orderByDesc('is_main_branch')
            ->orderBy('id');
        if ($effectiveBranchIds !== null) {
            $branchesQuery->whereIn('id', $effectiveBranchIds);
        }
        $branches = $branchesQuery->get(['id', 'name']);

        $accessibleWhForDropdown = $user instanceof \App\Models\User
            ? $user->accessibleWarehouseIds($tenantId, $branchScope['branch_id'])
            : null;

        if ($accessibleWhForDropdown !== null && empty($accessibleWhForDropdown)) {
            $warehouses = collect();
        } else {
            $warehousesQuery = DB::table('warehouses as w')
                ->where('w.tenant_id', $tenantId)
                ->where('w.status', 'active')
                ->orderByDesc('w.is_default')
                ->orderBy('w.id');

            if ($branchScope['branch_id'] !== null) {
                $warehousesQuery->whereExists(function ($sub) use ($tenantId, $branchScope) {
                    $sub->select(DB::raw(1))
                        ->from('branch_warehouse as bw')
                        ->whereColumn('bw.warehouse_id', 'w.id')
                        ->where('bw.tenant_id', $tenantId)
                        ->where('bw.branch_id', $branchScope['branch_id'])
                        ->where('bw.status', 'active');
                });
            } elseif ($effectiveBranchIds !== null) {
                $warehousesQuery->whereExists(function ($sub) use ($tenantId, $effectiveBranchIds) {
                    $sub->select(DB::raw(1))
                        ->from('branch_warehouse as bw')
                        ->whereColumn('bw.warehouse_id', 'w.id')
                        ->where('bw.tenant_id', $tenantId)
                        ->whereIn('bw.branch_id', $effectiveBranchIds)
                        ->where('bw.status', 'active');
                });
            }

            if ($accessibleWhForDropdown !== null) {
                $warehousesQuery->whereIn('w.id', $accessibleWhForDropdown);
            }

            $warehouses = $warehousesQuery->get(['w.id', 'w.name', 'w.warehouse_code']);
        }

        $selectedWarehouseId = $warehouseScope['warehouse_id'];

        $payload = match ($report) {
            // 1. PENJUALAN
            'sales_by_payment' => $this->salesByPayment($tenantId, $startBound, $exclusiveEndBound, $effectiveBranchIds, $search, $effectiveWarehouseIds),
            'sales_by_cashier' => $this->salesByCashier($tenantId, $startBound, $exclusiveEndBound, $effectiveBranchIds, $search, $effectiveWarehouseIds),
            'sales_by_product' => $this->salesByProduct($tenantId, $startBound, $exclusiveEndBound, $effectiveBranchIds, $search, $effectiveWarehouseIds),
            'sales_by_customer' => $this->salesByCustomer($tenantId, $startBound, $exclusiveEndBound, $effectiveBranchIds, $search, $effectiveWarehouseIds),
            'sales_discounts_returns' => $this->salesDiscountsTax($tenantId, $startBound, $exclusiveEndBound, $effectiveBranchIds, $search, $tenantTz, $appTz, $effectiveWarehouseIds),
            'sales_returns' => $this->salesReturns($tenantId, $startBound, $exclusiveEndBound, $effectiveBranchIds, $effectiveWarehouseIds, $search, $tenantTz, $appTz),

            // 2. STOK & GUDANG
            'inventory_valuation' => $this->inventoryValuation($tenantId, $effectiveWarehouseIds, $search),
            'inventory_consolidation' => $this->inventoryConsolidation($tenantId, $effectiveWarehouseIds, $search),
            'inventory_by_branch' => $this->inventoryByBranch($tenantId, $effectiveBranchIds, $effectiveWarehouseIds, $search),
            'inventory_transfers' => $this->inventoryTransfers($tenantId, $startDate, $endDate, $effectiveWarehouseIds, $search, $tenantTz, $appTz),
            'inventory_stock_card' => $this->inventoryStockCard($tenantId, $startBound, $exclusiveEndBound, $effectiveWarehouseIds, $search, $tenantTz, $appTz),
            'inventory_turnover' => $this->inventoryTurnover($tenantId, $startBound, $exclusiveEndBound, $effectiveWarehouseIds, $search),
            'inventory_critical' => $this->inventoryCritical($tenantId, $effectiveWarehouseIds, $search),
            'inventory_opname' => $this->inventoryOpname($tenantId, $startDate, $endDate, $effectiveWarehouseIds, $search),

            // 3. PEMBELIAN & SUPPLIER
            'procurement_orders' => $this->procurementOrders($tenantId, $startDate, $endDate, $effectiveBranchIds, $effectiveWarehouseIds, $selectedWarehouseId, $search),
            'procurement_by_supplier' => $this->procurementBySupplier($tenantId, $startDate, $endDate, $effectiveBranchIds, $effectiveWarehouseIds, $selectedWarehouseId, $search),

            // 4. KEUANGAN & PAJAK
            'finance_pnl' => $this->financePnl($tenantId, $startDate, $endDate, $startBound, $exclusiveEndBound, $effectiveBranchIds, $effectiveWarehouseIds),
            'finance_cashflow' => $this->financeCashflow($tenantId, $startDate, $endDate, $startBound, $exclusiveEndBound, $effectiveBranchIds, $effectiveWarehouseIds, $search, $tenantTz, $appTz),
            'finance_ar_ap' => $this->financeArAp($tenantId, $effectiveBranchIds, $search),
            'finance_tax' => $this->financeTax($tenantId, $startBound, $exclusiveEndBound, $effectiveBranchIds, $search, $tenantTz, $appTz),

            default => $this->salesSummary($tenantId, $startBound, $exclusiveEndBound, $effectiveBranchIds, $selectedWarehouseId, $search, $tenantTz, $appTz),
        };

        $payload['group'] = $group;
        $payload['report'] = $report;
        $payload['start_date'] = $startDate;
        $payload['end_date'] = $endDate;
        $payload['timezone'] = $tenantTz;
        $payload['branches'] = $branches;
        $payload['warehouses'] = $warehouses;

        return ApiResponse::success($payload, 'Laporan berhasil dimuat.');
    }

    /**
     * Resolusi cakupan cabang untuk pengguna (memblokir kebocoran via parameter kosong / 'all').
     *
     * @return array{branch_id: int|null, allowed_branch_ids: array<int, int>|null}
     */
    private function resolveBranchScope(Request $request, int $tenantId, mixed $rawBranch): array
    {
        $user = $request->user();

        if ($rawBranch !== null && $rawBranch !== '' && $rawBranch !== 'all') {
            $branchId = (int) $rawBranch;
            if ($branchId <= 0) {
                abort(403, 'Cabang tidak valid.');
            }
            if ($user && !$user->canAccessBranch($branchId, $tenantId)) {
                abort(403, 'Akun Anda tidak memiliki akses ke laporan cabang ini.');
            }

            return [
                'branch_id' => $branchId,
                'allowed_branch_ids' => [$branchId],
            ];
        }

        $allowed = $user ? $user->accessibleBranchIds($tenantId) : null;
        if ($allowed === null) {
            return [
                'branch_id' => null,
                'allowed_branch_ids' => null,
            ];
        }

        if (empty($allowed)) {
            abort(403, 'Akun Anda tidak memiliki akses ke cabang aktif pada tenant ini.');
        }

        return [
            'branch_id' => count($allowed) === 1 ? $allowed[0] : null,
            'allowed_branch_ids' => $allowed,
        ];
    }

    /**
     * Resolusi dan validasi cakupan gudang terhadap tenant & akses cabang pengguna.
     *
     * @param array<int, int>|null $effectiveBranchIds
     * @return array{warehouse_id: int|null, allowed_warehouse_ids: array<int, int>|null}
     */
    private function resolveWarehouseScope(
        Request $request,
        int $tenantId,
        mixed $rawWarehouse,
        ?array $effectiveBranchIds
    ): array {
        $user = $request->user();
        $singleBranchId = ($effectiveBranchIds !== null && count($effectiveBranchIds) === 1)
            ? (int) $effectiveBranchIds[0]
            : null;

        if ($rawWarehouse !== null && $rawWarehouse !== '' && $rawWarehouse !== 'all') {
            $warehouseId = (int) $rawWarehouse;
            if ($warehouseId <= 0) {
                abort(403, 'Gudang tidak valid.');
            }

            $warehouseExists = DB::table('warehouses')
                ->where('id', $warehouseId)
                ->where('tenant_id', $tenantId)
                ->where('status', 'active')
                ->exists();

            if (!$warehouseExists) {
                abort(403, 'Gudang tidak ditemukan atau bukan milik tenant aktif.');
            }

            if ($user instanceof \App\Models\User && !$user->canAccessWarehouse($warehouseId, $singleBranchId, $tenantId)) {
                abort(403, 'Akun Anda tidak memiliki akses ke gudang yang dipilih.');
            }

            if ($effectiveBranchIds !== null && $singleBranchId === null) {
                $mappedToAnyAllowedBranch = DB::table('branch_warehouse')
                    ->where('tenant_id', $tenantId)
                    ->where('warehouse_id', $warehouseId)
                    ->whereIn('branch_id', $effectiveBranchIds)
                    ->where('status', 'active')
                    ->exists();
                if (!$mappedToAnyAllowedBranch) {
                    abort(403, 'Gudang tidak terhubung dengan cakupan cabang yang dipilih.');
                }
            }

            return [
                'warehouse_id' => $warehouseId,
                'allowed_warehouse_ids' => [$warehouseId],
            ];
        }

        if ($effectiveBranchIds !== null) {
            if (empty($effectiveBranchIds)) {
                return [
                    'warehouse_id' => null,
                    'allowed_warehouse_ids' => [],
                ];
            }

            $mappedWarehouseIds = DB::table('branch_warehouse as bw')
                ->join('warehouses as w', 'w.id', '=', 'bw.warehouse_id')
                ->where('bw.tenant_id', $tenantId)
                ->where('bw.status', 'active')
                ->where('w.tenant_id', $tenantId)
                ->where('w.status', 'active')
                ->whereIn('bw.branch_id', $effectiveBranchIds)
                ->distinct()
                ->pluck('w.id')
                ->map(static fn ($id): int => (int) $id)
                ->values()
                ->all();

            if ($user instanceof \App\Models\User) {
                $userAllowed = $user->accessibleWarehouseIds($tenantId, $singleBranchId);
                if ($userAllowed !== null) {
                    $mappedWarehouseIds = array_values(array_intersect($mappedWarehouseIds, $userAllowed));
                }
            }

            return [
                'warehouse_id' => null,
                'allowed_warehouse_ids' => $mappedWarehouseIds,
            ];
        }

        if ($user instanceof \App\Models\User) {
            $userAllowed = $user->accessibleWarehouseIds($tenantId);
            if ($userAllowed !== null) {
                return [
                    'warehouse_id' => null,
                    'allowed_warehouse_ids' => $userAllowed,
                ];
            }
        }

        return [
            'warehouse_id' => null,
            'allowed_warehouse_ids' => null,
        ];
    }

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

    private function parseTenantDate(mixed $rawDate, string $tenantTz, Carbon $fallback): Carbon
    {
        if (!is_string($rawDate) || trim($rawDate) === '') {
            return $fallback->copy()->startOfDay();
        }

        $clean = trim($rawDate);
        try {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $clean) === 1) {
                $parsed = Carbon::createFromFormat('!Y-m-d', $clean, $tenantTz);
                if ($parsed !== false) {
                    return $parsed->startOfDay();
                }
            }

            return Carbon::parse($clean, $tenantTz)->startOfDay();
        } catch (\Throwable) {
            abort(422, 'Format tanggal filter tidak valid.');
        }
    }

    /**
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

    private function applyTimestampBounds(
        object $query,
        string $startBound,
        string $exclusiveEndBound,
        string $primaryColumn,
        ?string $fallbackColumn = null
    ): void {
        if ($fallbackColumn === null) {
            $query->where($primaryColumn, '>=', $startBound)
                ->where($primaryColumn, '<', $exclusiveEndBound);
            return;
        }

        $query->where(function ($dateQuery) use ($primaryColumn, $fallbackColumn, $startBound, $exclusiveEndBound) {
            $dateQuery->where(function ($q) use ($primaryColumn, $startBound, $exclusiveEndBound) {
                $q->whereNotNull($primaryColumn)
                    ->where($primaryColumn, '>=', $startBound)
                    ->where($primaryColumn, '<', $exclusiveEndBound);
            })->orWhere(function ($q) use ($primaryColumn, $fallbackColumn, $startBound, $exclusiveEndBound) {
                $q->whereNull($primaryColumn)
                    ->where($fallbackColumn, '>=', $startBound)
                    ->where($fallbackColumn, '<', $exclusiveEndBound);
            });
        });
    }

    /**
     * @param array<int, int>|null $ids
     */
    private function applyIdScope(object $query, string $column, ?array $ids): void
    {
        if ($ids === null) {
            return;
        }
        if (empty($ids)) {
            $query->whereRaw('1 = 0');
            return;
        }
        $query->whereIn($column, $ids);
    }

    /**
     * Terapkan cakupan & filter gudang pada Purchase Order melalui relasi goods_receipts
     * tanpa menduplikasi baris PO yang memiliki beberapa GRN.
     *
     * Kontrak eksplisit PO tanpa GRN:
     * - Jika filter gudang dipilih ($selectedWarehouseId > 0): PO tanpa GRN di gudang tsb tidak ditampilkan.
     * - Jika tidak ada filter gudang ($selectedWarehouseId === null): PO tanpa GRN tetap ditampilkan
     *   sesuai cakupan cabang & tenant (kecuali pengguna tidak memiliki akses gudang sama sekali: $warehouseIds === []).
     */
    private function applyPoWarehouseScope(
        object $query,
        int $tenantId,
        ?array $warehouseIds,
        ?int $selectedWarehouseId
    ): void {
        if ($selectedWarehouseId !== null && $selectedWarehouseId > 0) {
            $query->whereExists(function ($sub) use ($tenantId, $selectedWarehouseId) {
                $sub->select(DB::raw(1))
                    ->from('goods_receipts as gr_f')
                    ->whereColumn('gr_f.purchase_order_id', 'po.id')
                    ->where('gr_f.tenant_id', $tenantId)
                    ->whereNull('gr_f.deleted_at')
                    ->where('gr_f.status', '!=', 'cancelled')
                    ->where('gr_f.warehouse_id', $selectedWarehouseId);
            });
            return;
        }

        if ($warehouseIds === null) {
            return;
        }

        if (empty($warehouseIds)) {
            $query->whereRaw('1 = 0');
            return;
        }

        $query->where(function ($scopeQ) use ($tenantId, $warehouseIds) {
            $scopeQ->whereExists(function ($sub) use ($tenantId, $warehouseIds) {
                $sub->select(DB::raw(1))
                    ->from('goods_receipts as gr_f')
                    ->whereColumn('gr_f.purchase_order_id', 'po.id')
                    ->where('gr_f.tenant_id', $tenantId)
                    ->whereNull('gr_f.deleted_at')
                    ->where('gr_f.status', '!=', 'cancelled')
                    ->whereIn('gr_f.warehouse_id', $warehouseIds);
            })->orWhereNotExists(function ($sub) use ($tenantId) {
                $sub->select(DB::raw(1))
                    ->from('goods_receipts as gr_any')
                    ->whereColumn('gr_any.purchase_order_id', 'po.id')
                    ->where('gr_any.tenant_id', $tenantId)
                    ->whereNull('gr_any.deleted_at')
                    ->where('gr_any.status', '!=', 'cancelled');
            });
        });
    }

    private function toTenantDateString(mixed $rawTimestamp, string $tenantTz, string $appTz): string
    {
        if (!$rawTimestamp) {
            return '-';
        }

        return Carbon::parse((string) $rawTimestamp, $appTz)
            ->setTimezone($tenantTz)
            ->toDateString();
    }

    private function salesSummary(
        int $tenantId,
        string $startBound,
        string $exclusiveEndBound,
        ?array $branchIds,
        ?int $warehouseId,
        string $search,
        string $tenantTz,
        string $appTz
    ): array {
        $q = DB::table('sales as s')
            ->leftJoin('branches as b', 'b.id', '=', 's.branch_id')
            ->where('s.tenant_id', $tenantId)
            ->whereIn('s.status', ['completed', 'partially_returned', 'returned']);
        $this->applyTimestampBounds($q, $startBound, $exclusiveEndBound, 's.sale_date', 's.created_at');
        $this->applyIdScope($q, 's.branch_id', $branchIds);
        if ($warehouseId !== null && $warehouseId > 0) {
            $q->where('s.warehouse_id', $warehouseId);
        }

        if ($search !== '') {
            $q->where('b.name', 'like', "%{$search}%");
        }

        $rawRows = $q->get([
            's.sale_date',
            's.created_at',
            DB::raw('COALESCE(b.name, "-") as branch_name'),
            's.subtotal',
            's.discount_amount',
            's.additional_charges_amount',
            's.tax_amount',
            's.grand_total',
        ]);

        $grouped = [];
        foreach ($rawRows as $r) {
            $saleDay = $this->toTenantDateString($r->sale_date ?: $r->created_at, $tenantTz, $appTz);
            $branchName = (string) ($r->branch_name ?? '-');
            $key = $saleDay . '|' . $branchName;

            if (!isset($grouped[$key])) {
                $grouped[$key] = [
                    'sale_day' => $saleDay,
                    'branch_name' => $branchName,
                    'orders' => 0,
                    'gross_sales' => 0.0,
                    'discounts' => 0.0,
                    'taxes' => 0.0,
                    'net_sales' => 0.0,
                ];
            }

            $grouped[$key]['orders'] += 1;
            $grouped[$key]['gross_sales'] += (float) $r->subtotal;
            $grouped[$key]['discounts'] += (float) $r->discount_amount;
            $grouped[$key]['taxes'] += (float) $r->tax_amount;
            $grouped[$key]['net_sales'] += max(0.0, (float) $r->subtotal - (float) $r->discount_amount + (float) ($r->additional_charges_amount ?? 0));
        }

        // Kurangi retur penjualan pada periode & cabang/gudang yang sama (AUD3-HIGH-02)
        $retQ = DB::table('sales_returns as sr')
            ->join('sales as s', 's.id', '=', 'sr.sale_id')
            ->leftJoin('branches as b', 'b.id', '=', 'sr.branch_id')
            ->where('sr.tenant_id', $tenantId)
            ->where('sr.status', '!=', 'cancelled');
        $this->applyTimestampBounds($retQ, $startBound, $exclusiveEndBound, 'sr.return_date', 'sr.created_at');
        $this->applyIdScope($retQ, 'sr.branch_id', $branchIds);
        if ($warehouseId !== null && $warehouseId > 0) {
            $retQ->where('s.warehouse_id', $warehouseId);
        }
        if ($search !== '') {
            $retQ->where('b.name', 'like', "%{$search}%");
        }
        $retRows = $retQ->get(['sr.return_date', 'sr.created_at', DB::raw('COALESCE(b.name, "-") as branch_name'), 'sr.total_refund_amount']);
        foreach ($retRows as $rr) {
            $retDay = $this->toTenantDateString($rr->return_date ?: $rr->created_at, $tenantTz, $appTz);
            $branchName = (string) ($rr->branch_name ?? '-');
            $key = $retDay . '|' . $branchName;
            if (!isset($grouped[$key])) {
                $grouped[$key] = [
                    'sale_day' => $retDay,
                    'branch_name' => $branchName,
                    'orders' => 0,
                    'gross_sales' => 0.0,
                    'discounts' => 0.0,
                    'taxes' => 0.0,
                    'net_sales' => 0.0,
                ];
            }
            $grouped[$key]['net_sales'] -= (float) $rr->total_refund_amount;
        }

        $rows = array_map(static function (array $g): array {
            return [
                'sale_day' => $g['sale_day'],
                'branch_name' => $g['branch_name'],
                'orders' => (int) $g['orders'],
                'gross_sales' => round((float) $g['gross_sales'], 2),
                'discounts' => round((float) $g['discounts'], 2),
                'taxes' => round((float) $g['taxes'], 2),
                'net_sales' => round((float) $g['net_sales'], 2),
            ];
        }, array_values($grouped));

        usort($rows, static function (array $a, array $b): int {
            $cmp = strcmp($b['sale_day'], $a['sale_day']);
            return $cmp !== 0 ? $cmp : strcmp($a['branch_name'], $b['branch_name']);
        });

        $totalOrders = array_sum(array_column($rows, 'orders'));
        $totalGross = array_sum(array_column($rows, 'gross_sales'));
        $totalNet = array_sum(array_column($rows, 'net_sales'));
        $totalDisc = array_sum(array_column($rows, 'discounts'));

        return [
            'title' => 'Rekap Penjualan Harian & Per Cabang',
            'subtitle' => 'Ringkasan transaksi penjualan selesai per hari dan cabang',
            'kpis' => [
                ['label' => 'Total Nota', 'value' => $totalOrders, 'format' => 'number'],
                ['label' => 'Penjualan Kotor', 'value' => $totalGross, 'format' => 'currency'],
                ['label' => 'Total Diskon', 'value' => $totalDisc, 'format' => 'currency'],
                ['label' => 'Total Penjualan Bersih', 'value' => $totalNet, 'format' => 'currency'],
            ],
            'columns' => [
                ['key' => 'sale_day', 'label' => 'Tanggal', 'align' => 'left'],
                ['key' => 'branch_name', 'label' => 'Cabang', 'align' => 'left'],
                ['key' => 'orders', 'label' => 'Nota', 'align' => 'right', 'format' => 'number'],
                ['key' => 'gross_sales', 'label' => 'Kotor', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'discounts', 'label' => 'Diskon', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'taxes', 'label' => 'Pajak', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'net_sales', 'label' => 'Penjualan Bersih', 'align' => 'right', 'format' => 'currency'],
            ],
            'rows' => $rows,
        ];
    }

    private function salesByPayment(
        int $tenantId,
        string $startBound,
        string $exclusiveEndBound,
        ?array $branchIds,
        string $search,
        ?array $warehouseIds = null
    ): array {
        $q = DB::table('payment_allocations as pa')
            ->join('payments as p', 'p.id', '=', 'pa.payment_id')
            ->join('payment_methods as pm', 'pm.id', '=', 'p.payment_method_id')
            ->join('sales as s', 's.id', '=', 'pa.allocatable_id')
            ->where('pa.allocatable_type', 'like', '%Sale%')
            ->where('s.tenant_id', $tenantId)
            ->whereIn('s.status', ['completed', 'partially_returned', 'returned']);
        $this->applyTimestampBounds($q, $startBound, $exclusiveEndBound, 's.sale_date', 's.created_at');
        $this->applyIdScope($q, 's.branch_id', $branchIds);
        $this->applyIdScope($q, 's.warehouse_id', $warehouseIds);

        if ($search !== '') {
            $q->where('pm.name', 'like', "%{$search}%");
        }

        $raw = $q->selectRaw('pm.name as method_name, COUNT(DISTINCT s.id) as tx_count, SUM(pa.amount) as total_amount')
            ->groupBy('pm.name')
            ->orderByDesc('total_amount')
            ->get();

        $grand = max(1.0, (float) $raw->sum('total_amount'));
        $rows = $raw->map(fn ($r) => [
            'method_name' => $r->method_name,
            'tx_count' => (int) $r->tx_count,
            'total_amount' => round((float) $r->total_amount, 2),
            'share_pct' => round(((float) $r->total_amount / $grand) * 100, 1),
        ])->values()->all();

        $totalNominal = array_sum(array_column($rows, 'total_amount'));
        $totalTx = array_sum(array_column($rows, 'tx_count'));

        return [
            'title' => 'Penjualan per Metode Pembayaran',
            'subtitle' => 'Pembagian penerimaan kasir berdasarkan metode bayar (Tunai, QRIS, Transfer, dll.)',
            'kpis' => [
                ['label' => 'Metode Aktif Terpakai', 'value' => count($rows), 'format' => 'number'],
                ['label' => 'Total Transaksi', 'value' => $totalTx, 'format' => 'number'],
                ['label' => 'Total Penerimaan', 'value' => $totalNominal, 'format' => 'currency'],
            ],
            'columns' => [
                ['key' => 'method_name', 'label' => 'Metode Pembayaran', 'align' => 'left'],
                ['key' => 'tx_count', 'label' => 'Jumlah Nota', 'align' => 'right', 'format' => 'number'],
                ['key' => 'total_amount', 'label' => 'Total Nominal', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'share_pct', 'label' => 'Porsi (%)', 'align' => 'right', 'format' => 'percent'],
            ],
            'rows' => $rows,
        ];
    }

    private function salesByCashier(
        int $tenantId,
        string $startBound,
        string $exclusiveEndBound,
        ?array $branchIds,
        string $search,
        ?array $warehouseIds = null
    ): array {
        $q = DB::table('sales as s')
            ->leftJoin('users as u', 'u.id', '=', 's.user_id')
            ->leftJoin('branches as b', 'b.id', '=', 's.branch_id')
            ->where('s.tenant_id', $tenantId)
            ->whereIn('s.status', ['completed', 'partially_returned', 'returned']);
        $this->applyTimestampBounds($q, $startBound, $exclusiveEndBound, 's.sale_date', 's.created_at');
        $this->applyIdScope($q, 's.branch_id', $branchIds);
        $this->applyIdScope($q, 's.warehouse_id', $warehouseIds);

        if ($search !== '') {
            $q->where('u.name', 'like', "%{$search}%");
        }

        $rows = $q->selectRaw('COALESCE(u.name, "Kasir") as cashier_name, COALESCE(b.name, "-") as branch_name, COUNT(*) as orders, SUM(s.grand_total) as total_sales')
            ->groupBy('u.name', 'b.name')
            ->orderByDesc('total_sales')
            ->get()
            ->map(fn ($r) => [
                'cashier_name' => $r->cashier_name,
                'branch_name' => $r->branch_name,
                'orders' => (int) $r->orders,
                'total_sales' => round((float) $r->total_sales, 2),
                'aov' => (int) $r->orders > 0 ? round((float) $r->total_sales / (int) $r->orders, 2) : 0,
            ])->values()->all();

        $totalSales = array_sum(array_column($rows, 'total_sales'));
        $totalOrders = array_sum(array_column($rows, 'orders'));

        return [
            'title' => 'Rekap Kinerja Kasir',
            'subtitle' => 'Perbandingan jumlah transaksi dan omzet per kasir',
            'kpis' => [
                ['label' => 'Jumlah Kasir Aktif', 'value' => count($rows), 'format' => 'number'],
                ['label' => 'Total Nota', 'value' => $totalOrders, 'format' => 'number'],
                ['label' => 'Total Omzet Kasir', 'value' => $totalSales, 'format' => 'currency'],
            ],
            'columns' => [
                ['key' => 'cashier_name', 'label' => 'Nama Kasir', 'align' => 'left'],
                ['key' => 'branch_name', 'label' => 'Cabang', 'align' => 'left'],
                ['key' => 'orders', 'label' => 'Jumlah Nota', 'align' => 'right', 'format' => 'number'],
                ['key' => 'aov', 'label' => 'Rata-rata / Nota', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'total_sales', 'label' => 'Total Penjualan', 'align' => 'right', 'format' => 'currency'],
            ],
            'rows' => $rows,
        ];
    }

    private function salesByProduct(
        int $tenantId,
        string $startBound,
        string $exclusiveEndBound,
        ?array $branchIds,
        string $search,
        ?array $warehouseIds = null
    ): array {
        $baseQ = DB::table('sale_items as si')
            ->join('sales as s', 's.id', '=', 'si.sale_id')
            ->leftJoin('product_variants as pv', 'pv.id', '=', 'si.product_variant_id')
            ->leftJoin('products as p', 'p.id', '=', 'pv.product_id')
            ->leftJoin('product_categories as pc', 'pc.id', '=', 'p.product_category_id')
            ->where('s.tenant_id', $tenantId)
            ->whereIn('s.status', ['completed', 'partially_returned', 'returned']);
        $this->applyTimestampBounds($baseQ, $startBound, $exclusiveEndBound, 's.sale_date', 's.created_at');
        $this->applyIdScope($baseQ, 's.branch_id', $branchIds);
        $this->applyIdScope($baseQ, 's.warehouse_id', $warehouseIds);

        if ($search !== '') {
            $baseQ->where(function ($sub) use ($search) {
                $sub->where('si.product_name', 'like', "%{$search}%")
                    ->orWhere('pv.sku', 'like', "%{$search}%")
                    ->orWhere('pc.name', 'like', "%{$search}%");
            });
        }

        // Hitung agregat KPI dari SELURUH produk/baris yang cocok sebelum LIMIT 200
        $totalVariants = DB::query()
            ->fromSub(
                (clone $baseQ)
                    ->select('pv.sku', 'si.product_name', 'pc.name')
                    ->groupBy('pv.sku', 'si.product_name', 'pc.name'),
                'prod_agg'
            )
            ->count();

        $netItemExpr = "CASE WHEN s.order_type = 'online' THEN si.subtotal ELSE GREATEST(0, si.subtotal - si.discount_amount) END";

        $totals = (clone $baseQ)
            ->selectRaw("COALESCE(SUM(si.quantity), 0) as total_qty, COALESCE(SUM({$netItemExpr}), 0) as total_net, COALESCE(SUM(si.quantity * si.unit_cost), 0) as total_cogs")
            ->first();

        $totalQty = round((float) ($totals->total_qty ?? 0), 2);
        $totalNet = round((float) ($totals->total_net ?? 0), 2);
        $totalCogs = (float) ($totals->total_cogs ?? 0);
        $totalProfit = round($totalNet - $totalCogs, 2);

        $rows = (clone $baseQ)
            ->selectRaw("COALESCE(pv.sku, \"-\") as sku, si.product_name, COALESCE(pc.name, \"Umum\") as category_name, SUM(si.quantity) as qty_sold, SUM({$netItemExpr}) as net_sales, SUM(si.quantity * si.unit_cost) as cogs")
            ->groupBy('pv.sku', 'si.product_name', 'pc.name')
            ->orderByDesc('net_sales')
            ->limit(200)
            ->get()
            ->map(function ($r) {
                $net = (float) $r->net_sales;
                $cogs = (float) $r->cogs;
                $profit = $net - $cogs;
                return [
                    'sku' => $r->sku,
                    'product_name' => $r->product_name,
                    'category_name' => $r->category_name,
                    'qty_sold' => round((float) $r->qty_sold, 2),
                    'net_sales' => round($net, 2),
                    'cogs' => round($cogs, 2),
                    'gross_profit' => round($profit, 2),
                    'margin_pct' => $net > 0 ? round(($profit / $net) * 100, 1) : 0,
                ];
            })->values()->all();

        return [
            'title' => 'Penjualan per Produk & Laba Kotor',
            'subtitle' => 'Volume penjualan, omzet, HPP (Moving Average), dan margin kotor per produk',
            'total_rows' => $totalVariants,
            'kpis' => [
                ['label' => 'Varian Terjual', 'value' => $totalVariants, 'format' => 'number'],
                ['label' => 'Total Unit Terjual', 'value' => $totalQty, 'format' => 'number'],
                ['label' => 'Total Omzet Produk', 'value' => $totalNet, 'format' => 'currency'],
                ['label' => 'Total Laba Kotor', 'value' => $totalProfit, 'format' => 'currency'],
            ],
            'columns' => [
                ['key' => 'sku', 'label' => 'SKU', 'align' => 'left'],
                ['key' => 'product_name', 'label' => 'Produk', 'align' => 'left'],
                ['key' => 'category_name', 'label' => 'Kategori', 'align' => 'left'],
                ['key' => 'qty_sold', 'label' => 'Qty', 'align' => 'right', 'format' => 'number'],
                ['key' => 'net_sales', 'label' => 'Omzet', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'cogs', 'label' => 'HPP', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'gross_profit', 'label' => 'Laba Kotor', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'margin_pct', 'label' => 'Margin (%)', 'align' => 'right', 'format' => 'percent'],
            ],
            'rows' => $rows,
        ];
    }

    private function salesByCustomer(
        int $tenantId,
        string $startBound,
        string $exclusiveEndBound,
        ?array $branchIds,
        string $search,
        ?array $warehouseIds = null
    ): array {
        $q = DB::table('sales as s')
            ->join('customers as c', 'c.id', '=', 's.customer_id')
            ->where('s.tenant_id', $tenantId)
            ->whereIn('s.status', ['completed', 'partially_returned', 'returned']);
        $this->applyTimestampBounds($q, $startBound, $exclusiveEndBound, 's.sale_date', 's.created_at');
        $this->applyIdScope($q, 's.branch_id', $branchIds);
        $this->applyIdScope($q, 's.warehouse_id', $warehouseIds);

        if ($search !== '') {
            $q->where(function ($sub) use ($search) {
                $sub->where('c.name', 'like', "%{$search}%")
                    ->orWhere('c.phone', 'like', "%{$search}%");
            });
        }

        $rows = $q->selectRaw('c.name as customer_name, COALESCE(c.phone, "-") as phone, COUNT(*) as orders, SUM(s.grand_total) as total_spent')
            ->groupBy('c.id', 'c.name', 'c.phone')
            ->orderByDesc('total_spent')
            ->limit(100)
            ->get()
            ->map(fn ($r) => [
                'customer_name' => $r->customer_name,
                'phone' => $r->phone,
                'orders' => (int) $r->orders,
                'total_spent' => round((float) $r->total_spent, 2),
                'avg_spent' => (int) $r->orders > 0 ? round((float) $r->total_spent / (int) $r->orders, 2) : 0,
            ])->values()->all();

        $totalSpent = array_sum(array_column($rows, 'total_spent'));

        return [
            'title' => 'Pelanggan Terbaik (Top Customers)',
            'subtitle' => 'Peringkat pelanggan terdaftar berdasarkan nilai belanja',
            'kpis' => [
                ['label' => 'Pelanggan Bertransaksi', 'value' => count($rows), 'format' => 'number'],
                ['label' => 'Total Belanja Member', 'value' => $totalSpent, 'format' => 'currency'],
            ],
            'columns' => [
                ['key' => 'customer_name', 'label' => 'Nama Pelanggan', 'align' => 'left'],
                ['key' => 'phone', 'label' => 'No. HP', 'align' => 'left'],
                ['key' => 'orders', 'label' => 'Frekuensi', 'align' => 'right', 'format' => 'number'],
                ['key' => 'avg_spent', 'label' => 'Rata-rata / Nota', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'total_spent', 'label' => 'Total Belanja', 'align' => 'right', 'format' => 'currency'],
            ],
            'rows' => $rows,
        ];
    }

    private function salesDiscountsTax(
        int $tenantId,
        string $startBound,
        string $exclusiveEndBound,
        ?array $branchIds,
        string $search,
        string $tenantTz,
        string $appTz,
        ?array $warehouseIds = null
    ): array {
        $q = DB::table('sales as s')
            ->leftJoin('customers as c', 'c.id', '=', 's.customer_id')
            ->where('s.tenant_id', $tenantId)
            ->whereIn('s.status', ['completed', 'partially_returned', 'returned'])
            ->where(function ($w) {
                $w->where('s.discount_amount', '>', 0)->orWhere('s.tax_amount', '>', 0);
            });
        $this->applyTimestampBounds($q, $startBound, $exclusiveEndBound, 's.sale_date', 's.created_at');
        $this->applyIdScope($q, 's.branch_id', $branchIds);
        $this->applyIdScope($q, 's.warehouse_id', $warehouseIds);

        if ($search !== '') {
            $q->where(function ($sub) use ($search) {
                $sub->where('s.invoice_number', 'like', "%{$search}%")
                    ->orWhere('c.name', 'like', "%{$search}%");
            });
        }

        $rows = $q->orderByDesc('s.id')
            ->limit(200)
            ->get([
                's.sale_date',
                's.created_at',
                's.invoice_number',
                DB::raw('COALESCE(c.name, "Pelanggan Umum") as customer_name'),
                's.subtotal',
                's.discount_amount',
                's.tax_amount',
                's.grand_total',
            ])
            ->map(fn ($r) => [
                'sale_day' => $this->toTenantDateString($r->sale_date ?: $r->created_at, $tenantTz, $appTz),
                'invoice_number' => $r->invoice_number,
                'customer_name' => $r->customer_name,
                'subtotal' => round((float) $r->subtotal, 2),
                'discount_amount' => round((float) $r->discount_amount, 2),
                'tax_amount' => round((float) $r->tax_amount, 2),
                'grand_total' => round((float) $r->grand_total, 2),
            ])->values()->all();

        return [
            'title' => 'Rekap Diskon & Pajak Penjualan',
            'subtitle' => 'Daftar transaksi yang memuat potongan diskon atau PPN',
            'kpis' => [
                ['label' => 'Transaksi Terkait', 'value' => count($rows), 'format' => 'number'],
                ['label' => 'Total Diskon Diberikan', 'value' => array_sum(array_column($rows, 'discount_amount')), 'format' => 'currency'],
                ['label' => 'Total Pajak (PPN)', 'value' => array_sum(array_column($rows, 'tax_amount')), 'format' => 'currency'],
            ],
            'columns' => [
                ['key' => 'sale_day', 'label' => 'Tanggal', 'align' => 'left'],
                ['key' => 'invoice_number', 'label' => 'No. Nota', 'align' => 'left'],
                ['key' => 'customer_name', 'label' => 'Pelanggan', 'align' => 'left'],
                ['key' => 'subtotal', 'label' => 'Subtotal', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'discount_amount', 'label' => 'Diskon', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'tax_amount', 'label' => 'Pajak', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'grand_total', 'label' => 'Grand Total', 'align' => 'right', 'format' => 'currency'],
            ],
            'rows' => $rows,
        ];
    }

    private function inventoryValuation(int $tenantId, ?array $warehouseIds, string $search): array
    {
        $q = DB::table('inventory_balances as ib')
            ->join('warehouses as w', 'w.id', '=', 'ib.warehouse_id')
            ->join('product_variants as pv', 'pv.id', '=', 'ib.product_variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->where('ib.tenant_id', $tenantId)
            ->where('w.tenant_id', $tenantId)
            ->where('w.status', 'active');
        $this->applyIdScope($q, 'ib.warehouse_id', $warehouseIds);

        if ($search !== '') {
            $q->where(function ($sub) use ($search) {
                $sub->where('p.product_name', 'like', "%{$search}%")
                    ->orWhere('pv.sku', 'like', "%{$search}%")
                    ->orWhere('w.name', 'like', "%{$search}%");
            });
        }

        $fifoValuesQuery = DB::table('inventory_cost_balances')
            ->where('tenant_id', $tenantId)
            ->where('total_quantity', '>', 0);
        $this->applyIdScope($fifoValuesQuery, 'warehouse_id', $warehouseIds);

        $fifoValues = $fifoValuesQuery
            ->get(['warehouse_id', 'product_variant_id', 'total_value', 'total_quantity', 'moving_average_cost'])
            ->keyBy(fn ($r) => $r->warehouse_id . '_' . $r->product_variant_id);

        $rows = $q->orderBy('w.name')->orderBy('p.product_name')->get([
            'ib.warehouse_id',
            'ib.product_variant_id',
            'w.name as warehouse_name',
            'pv.sku',
            'p.product_name',
            'pv.variant_name',
            'ib.available_qty',
        ])->map(function ($r) use ($fifoValues) {
            $key = $r->warehouse_id . '_' . $r->product_variant_id;
            $qty = (float) $r->available_qty;
            $fifo = $fifoValues->get($key);
            if ($fifo && (float) $fifo->total_quantity > 0) {
                $avgCost = (float) ($fifo->moving_average_cost ?: ((float) $fifo->total_value / (float) $fifo->total_quantity));
                $totalVal = max(0.0, $qty) * $avgCost;
            } else {
                $avgCost = 0.0;
                $totalVal = 0.0;
            }

            return [
                'warehouse_name' => $r->warehouse_name,
                'sku' => $r->sku ?: '-',
                'product_name' => $r->product_name . ($r->variant_name ? " ({$r->variant_name})" : ''),
                'available_qty' => round($qty, 2),
                'avg_cost' => round($avgCost, 2),
                'asset_value' => round($totalVal, 2),
            ];
        })->values()->all();

        return [
            'title' => 'Valuasi Nilai Aset Stok per Gudang (Moving Average)',
            'subtitle' => 'Nilai rupiah modal barang yang tersimpan di setiap gudang saat ini',
            'kpis' => [
                ['label' => 'Total Baris SKU', 'value' => count($rows), 'format' => 'number'],
                ['label' => 'Total Unit Tersedia', 'value' => array_sum(array_column($rows, 'available_qty')), 'format' => 'number'],
                ['label' => 'Total Nilai Aset Stok', 'value' => array_sum(array_column($rows, 'asset_value')), 'format' => 'currency'],
            ],
            'columns' => [
                ['key' => 'warehouse_name', 'label' => 'Gudang', 'align' => 'left'],
                ['key' => 'sku', 'label' => 'SKU', 'align' => 'left'],
                ['key' => 'product_name', 'label' => 'Nama Barang', 'align' => 'left'],
                ['key' => 'available_qty', 'label' => 'Stok Tersedia', 'align' => 'right', 'format' => 'number'],
                ['key' => 'avg_cost', 'label' => 'HPP / Unit', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'asset_value', 'label' => 'Nilai Aset (Rp)', 'align' => 'right', 'format' => 'currency'],
            ],
            'rows' => $rows,
        ];
    }

    private function inventoryStockCard(
        int $tenantId,
        string $startBound,
        string $exclusiveEndBound,
        ?array $warehouseIds,
        string $search,
        string $tenantTz,
        string $appTz
    ): array {
        $q = DB::table('inventory_transaction_items as iti')
            ->join('inventory_transactions as it', 'it.id', '=', 'iti.inventory_transaction_id')
            ->join('warehouses as w', 'w.id', '=', 'it.warehouse_id')
            ->join('product_variants as pv', 'pv.id', '=', 'iti.product_variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->where('it.tenant_id', $tenantId)
            ->where('w.tenant_id', $tenantId)
            ->where('w.status', 'active');
        $this->applyTimestampBounds($q, $startBound, $exclusiveEndBound, 'it.transaction_date', 'it.created_at');
        $this->applyIdScope($q, 'it.warehouse_id', $warehouseIds);

        if ($search !== '') {
            $q->where(function ($sub) use ($search) {
                $sub->where('p.product_name', 'like', "%{$search}%")
                    ->orWhere('pv.sku', 'like', "%{$search}%")
                    ->orWhere('it.transaction_number', 'like', "%{$search}%");
            });
        }

        $rows = $q->orderByDesc('it.id')
            ->limit(250)
            ->get([
                'it.transaction_date',
                'it.created_at',
                'it.transaction_number',
                'w.name as warehouse_name',
                'pv.sku',
                'p.product_name',
                'it.transaction_type',
                'iti.quantity',
                'iti.balance_after_qty',
                'it.notes',
            ])
            ->map(fn ($r) => [
                'tx_date' => $this->toTenantDateString($r->transaction_date ?: $r->created_at, $tenantTz, $appTz),
                'transaction_number' => $r->transaction_number,
                'warehouse_name' => $r->warehouse_name,
                'product_name' => ($r->sku ? "[{$r->sku}] " : '') . $r->product_name,
                'transaction_type' => strtoupper((string) $r->transaction_type),
                'quantity' => round((float) $r->quantity, 2),
                'balance_after_qty' => round((float) ($r->balance_after_qty ?? 0), 2),
                'notes' => $r->notes ?: '-',
            ])->values()->all();

        return [
            'title' => 'Kartu Stok & Mutasi Barang',
            'subtitle' => 'Kronologi pergerakan keluar/masuk barang per gudang',
            'kpis' => [
                ['label' => 'Total Baris Mutasi', 'value' => count($rows), 'format' => 'number'],
            ],
            'columns' => [
                ['key' => 'tx_date', 'label' => 'Tanggal', 'align' => 'left'],
                ['key' => 'transaction_number', 'label' => 'No. Dokumen', 'align' => 'left'],
                ['key' => 'warehouse_name', 'label' => 'Gudang', 'align' => 'left'],
                ['key' => 'product_name', 'label' => 'Barang', 'align' => 'left'],
                ['key' => 'transaction_type', 'label' => 'Jenis', 'align' => 'left'],
                ['key' => 'quantity', 'label' => 'Perubahan Qty', 'align' => 'right', 'format' => 'number'],
                ['key' => 'balance_after_qty', 'label' => 'Saldo Akhir', 'align' => 'right', 'format' => 'number'],
            ],
            'rows' => $rows,
        ];
    }

    private function inventoryTurnover(
        int $tenantId,
        string $startBound,
        string $exclusiveEndBound,
        ?array $warehouseIds,
        string $search
    ): array {
        $soldQuery = DB::table('sale_items as si')
            ->join('sales as s', 's.id', '=', 'si.sale_id')
            ->where('s.tenant_id', $tenantId)
            ->where('s.status', 'completed');
        $this->applyTimestampBounds($soldQuery, $startBound, $exclusiveEndBound, 's.sale_date', 's.created_at');
        $this->applyIdScope($soldQuery, 's.warehouse_id', $warehouseIds);

        $soldByVariant = $soldQuery
            ->groupBy('si.product_variant_id')
            ->selectRaw('si.product_variant_id, SUM(si.quantity) as qty_sold')
            ->pluck('qty_sold', 'product_variant_id');

        $q = DB::table('inventory_balances as ib')
            ->join('warehouses as w', 'w.id', '=', 'ib.warehouse_id')
            ->join('product_variants as pv', 'pv.id', '=', 'ib.product_variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->where('ib.tenant_id', $tenantId)
            ->where('w.tenant_id', $tenantId)
            ->where('w.status', 'active');
        $this->applyIdScope($q, 'ib.warehouse_id', $warehouseIds);

        if ($search !== '') {
            $q->where(function ($sub) use ($search) {
                $sub->where('p.product_name', 'like', "%{$search}%")
                    ->orWhere('pv.sku', 'like', "%{$search}%");
            });
        }

        $avgCostQuery = DB::table('inventory_cost_balances')
            ->where('tenant_id', $tenantId);
        $this->applyIdScope($avgCostQuery, 'warehouse_id', $warehouseIds);

        $avgCostByVariant = $avgCostQuery
            ->groupBy('product_variant_id')
            ->selectRaw('product_variant_id, AVG(moving_average_cost) as avg_cost')
            ->pluck('avg_cost', 'product_variant_id');

        $rows = $q->groupBy('pv.id', 'pv.sku', 'p.product_name')
            ->selectRaw('pv.id as variant_id, pv.sku, p.product_name, SUM(ib.available_qty) as current_stock')
            ->get()
            ->map(function ($r) use ($soldByVariant, $avgCostByVariant) {
                $sold = (float) ($soldByVariant[$r->variant_id] ?? 0);
                $stock = (float) $r->current_stock;
                $cost = (float) ($avgCostByVariant[$r->variant_id] ?? 0);
                $status = $sold <= 0 && $stock > 0 ? 'Stok Mati (Dead Stock)' : ($sold >= 10 ? 'Fast Moving' : 'Normal / Slow');
                return [
                    'sku' => $r->sku ?: '-',
                    'product_name' => $r->product_name,
                    'current_stock' => round($stock, 2),
                    'qty_sold' => round($sold, 2),
                    'stock_value' => round(max(0, $stock) * $cost, 2),
                    'status_label' => $status,
                ];
            })
            ->sortByDesc('qty_sold')
            ->values()
            ->all();

        $deadCount = count(array_filter($rows, fn ($r) => $r['status_label'] === 'Stok Mati (Dead Stock)'));

        return [
            'title' => 'Perputaran Barang (Fast vs Slow / Dead Stock)',
            'subtitle' => 'Perbandingan sisa stok vs penjualan periode terpilih untuk mendeteksi stok mengendap',
            'kpis' => [
                ['label' => 'Total SKU Dianalisis', 'value' => count($rows), 'format' => 'number'],
                ['label' => 'SKU Belum Terjual (Dead Stock)', 'value' => $deadCount, 'format' => 'number'],
                ['label' => 'Total Terjual Periode', 'value' => array_sum(array_column($rows, 'qty_sold')), 'format' => 'number'],
            ],
            'columns' => [
                ['key' => 'sku', 'label' => 'SKU', 'align' => 'left'],
                ['key' => 'product_name', 'label' => 'Produk', 'align' => 'left'],
                ['key' => 'current_stock', 'label' => 'Stok Saat Ini', 'align' => 'right', 'format' => 'number'],
                ['key' => 'qty_sold', 'label' => 'Terjual (Periode)', 'align' => 'right', 'format' => 'number'],
                ['key' => 'stock_value', 'label' => 'Modal Mengendap', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'status_label', 'label' => 'Kategori Perputaran', 'align' => 'left'],
            ],
            'rows' => $rows,
        ];
    }

    private function inventoryCritical(int $tenantId, ?array $warehouseIds, string $search): array
    {
        $q = DB::table('inventory_balances as ib')
            ->join('warehouses as w', 'w.id', '=', 'ib.warehouse_id')
            ->join('product_variants as pv', 'pv.id', '=', 'ib.product_variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->where('ib.tenant_id', $tenantId)
            ->where('w.tenant_id', $tenantId)
            ->where('w.status', 'active')
            ->where(function ($thresholdQuery) {
                $thresholdQuery->where(function ($q1) {
                    $q1->where('ib.reorder_point_qty', '>', 0)
                        ->whereColumn('ib.available_qty', '<=', 'ib.reorder_point_qty');
                })->orWhere(function ($q2) {
                    $q2->where('ib.min_stock_qty', '>', 0)
                        ->whereColumn('ib.available_qty', '<=', 'ib.min_stock_qty');
                })->orWhere(function ($q3) {
                    $q3->where('ib.reorder_point_qty', '<=', 0)
                        ->where('ib.min_stock_qty', '<=', 0)
                        ->where('ib.available_qty', '<=', 0);
                });
            });
        $this->applyIdScope($q, 'ib.warehouse_id', $warehouseIds);

        if ($search !== '') {
            $q->where(function ($sub) use ($search) {
                $sub->where('p.product_name', 'like', "%{$search}%")
                    ->orWhere('pv.sku', 'like', "%{$search}%");
            });
        }

        $costQuery = DB::table('inventory_cost_balances')
            ->where('tenant_id', $tenantId);
        $this->applyIdScope($costQuery, 'warehouse_id', $warehouseIds);

        $costByWhVar = $costQuery
            ->get(['warehouse_id', 'product_variant_id', 'moving_average_cost'])
            ->keyBy(fn ($r) => $r->warehouse_id . '_' . $r->product_variant_id);

        $rows = $q->orderBy('ib.available_qty')->get([
            'ib.warehouse_id',
            'ib.product_variant_id',
            'w.name as warehouse_name',
            'pv.sku',
            'p.product_name',
            'ib.available_qty',
            'ib.min_stock_qty',
            'ib.reorder_point_qty',
            'ib.max_stock_qty',
        ])->map(function ($r) use ($costByWhVar) {
            $avail = (float) $r->available_qty;
            $rop = max((float) $r->reorder_point_qty, (float) $r->min_stock_qty);
            $target = max($rop * 2, (float) ($r->max_stock_qty ?? 0), $rop + 5);
            $shortage = max(1, ceil($target - $avail));
            $cost = (float) ($costByWhVar->get($r->warehouse_id . '_' . $r->product_variant_id)?->moving_average_cost ?? 0);
            return [
                'warehouse_name' => $r->warehouse_name,
                'sku' => $r->sku ?: '-',
                'product_name' => $r->product_name,
                'available_qty' => round($avail, 2),
                'reorder_point_qty' => round($rop, 2),
                'recommended_order' => $shortage,
                'estimated_cost' => round($shortage * $cost, 2),
            ];
        })->values()->all();

        return [
            'title' => 'Stok Kritis & Rekomendasi Belanja',
            'subtitle' => 'Barang yang menyentuh batas minimum beserta estimasi biaya restock',
            'kpis' => [
                ['label' => 'SKU Perlu Restock', 'value' => count($rows), 'format' => 'number'],
                ['label' => 'Estimasi Biaya Restock', 'value' => array_sum(array_column($rows, 'estimated_cost')), 'format' => 'currency'],
            ],
            'columns' => [
                ['key' => 'warehouse_name', 'label' => 'Gudang', 'align' => 'left'],
                ['key' => 'sku', 'label' => 'SKU', 'align' => 'left'],
                ['key' => 'product_name', 'label' => 'Nama Barang', 'align' => 'left'],
                ['key' => 'available_qty', 'label' => 'Sisa Stok', 'align' => 'right', 'format' => 'number'],
                ['key' => 'reorder_point_qty', 'label' => 'Batas Minimum', 'align' => 'right', 'format' => 'number'],
                ['key' => 'recommended_order', 'label' => 'Saran Order', 'align' => 'right', 'format' => 'number'],
                ['key' => 'estimated_cost', 'label' => 'Estimasi Modal', 'align' => 'right', 'format' => 'currency'],
            ],
            'rows' => $rows,
        ];
    }

    private function inventoryOpname(int $tenantId, string $start, string $end, ?array $warehouseIds, string $search): array
    {
        $q = DB::table('stock_counts as sc')
            ->join('warehouses as w', 'w.id', '=', 'sc.warehouse_id')
            ->leftJoin('stock_count_items as sci', 'sci.stock_count_id', '=', 'sc.id')
            ->where('sc.tenant_id', $tenantId)
            ->where('w.tenant_id', $tenantId)
            ->where('w.status', 'active')
            ->whereBetween(DB::raw('DATE(sc.scheduled_date)'), [$start, $end]);
        $this->applyIdScope($q, 'sc.warehouse_id', $warehouseIds);

        if ($search !== '') {
            $q->where(function ($sub) use ($search) {
                $sub->where('sc.count_number', 'like', "%{$search}%")
                    ->orWhere('w.name', 'like', "%{$search}%");
            });
        }

        $rows = $q->groupBy('sc.id', 'sc.count_number', 'sc.scheduled_date', 'w.name', 'sc.status')
            ->orderByDesc('sc.id')
            ->get([
                'sc.count_number',
                'sc.scheduled_date',
                'w.name as warehouse_name',
                'sc.status',
                DB::raw('COUNT(sci.id) as item_count'),
                DB::raw('COALESCE(SUM(sci.variance_qty), 0) as total_variance_qty'),
                DB::raw('COALESCE(SUM(sci.variance_cost), 0) as total_variance_cost'),
            ])
            ->map(fn ($r) => [
                'count_number' => $r->count_number,
                'scheduled_date' => $r->scheduled_date,
                'warehouse_name' => $r->warehouse_name,
                'status' => strtoupper((string) $r->status),
                'item_count' => (int) $r->item_count,
                'total_variance_qty' => round((float) $r->total_variance_qty, 2),
                'total_variance_cost' => round((float) $r->total_variance_cost, 2),
            ])->values()->all();

        return [
            'title' => 'Rekap Selisih Stok Opname',
            'subtitle' => 'Ringkasan hasil hitung fisik gudang beserta selisih unit dan rupiah',
            'kpis' => [
                ['label' => 'Total Sesi Opname', 'value' => count($rows), 'format' => 'number'],
                ['label' => 'Total Selisih Nilai (Rp)', 'value' => array_sum(array_column($rows, 'total_variance_cost')), 'format' => 'currency'],
            ],
            'columns' => [
                ['key' => 'count_number', 'label' => 'No. Opname', 'align' => 'left'],
                ['key' => 'scheduled_date', 'label' => 'Tanggal', 'align' => 'left'],
                ['key' => 'warehouse_name', 'label' => 'Gudang', 'align' => 'left'],
                ['key' => 'status', 'label' => 'Status', 'align' => 'left'],
                ['key' => 'item_count', 'label' => 'Jumlah SKU', 'align' => 'right', 'format' => 'number'],
                ['key' => 'total_variance_qty', 'label' => 'Selisih Qty', 'align' => 'right', 'format' => 'number'],
                ['key' => 'total_variance_cost', 'label' => 'Selisih Nilai (Rp)', 'align' => 'right', 'format' => 'currency'],
            ],
            'rows' => $rows,
        ];
    }

    private function procurementOrders(
        int $tenantId,
        string $start,
        string $end,
        ?array $branchIds,
        ?array $warehouseIds,
        ?int $selectedWarehouseId,
        string $search
    ): array {
        // 1. Pembelian melalui PO
        $poQ = DB::table('purchase_orders as po')
            ->leftJoin('suppliers as s', 's.id', '=', 'po.supplier_id')
            ->leftJoin('branches as b', 'b.id', '=', 'po.branch_id')
            ->where('po.tenant_id', $tenantId)
            ->where('po.status', '!=', 'cancelled')
            ->whereBetween(DB::raw('DATE(po.po_date)'), [$start, $end]);
        $this->applyIdScope($poQ, 'po.branch_id', $branchIds);
        $this->applyPoWarehouseScope($poQ, $tenantId, $warehouseIds, $selectedWarehouseId);

        if ($search !== '') {
            $poQ->where(function ($sub) use ($search) {
                $sub->where('po.po_number', 'like', "%{$search}%")
                    ->orWhere('s.name', 'like', "%{$search}%")
                    ->orWhere('b.name', 'like', "%{$search}%");
            });
        }

        $poRows = $poQ->orderByDesc('po.id')
            ->limit(200)
            ->get([
                'po.po_number',
                'po.po_date',
                DB::raw('COALESCE(s.name, "-") as supplier_name'),
                DB::raw('COALESCE(b.name, "-") as branch_name'),
                'po.status',
                'po.total_amount',
            ])
            ->map(fn ($r) => [
                'po_number' => $r->po_number,
                'purchase_type' => 'Pembelian melalui PO',
                'po_date' => $r->po_date,
                'supplier_name' => $r->supplier_name,
                'branch_name' => $r->branch_name,
                'status' => strtoupper((string) $r->status),
                'total_amount' => round((float) $r->total_amount, 2),
            ])->values()->all();

        // 2. Pembelian Cepat (Goods Receipt tanpa PO: purchase_order_id IS NULL)
        $qpQ = DB::table('goods_receipts as gr')
            ->leftJoin('suppliers as s', 's.id', '=', 'gr.supplier_id')
            ->leftJoin('branches as b', 'b.id', '=', 'gr.branch_id')
            ->where('gr.tenant_id', $tenantId)
            ->whereNull('gr.purchase_order_id')
            ->where('gr.status', '!=', 'cancelled')
            ->whereBetween(DB::raw('DATE(gr.receipt_date)'), [$start, $end]);
        $this->applyIdScope($qpQ, 'gr.branch_id', $branchIds);
        $this->applyIdScope($qpQ, 'gr.warehouse_id', $warehouseIds);

        if ($search !== '') {
            $qpQ->where(function ($sub) use ($search) {
                $sub->where('gr.receipt_number', 'like', "%{$search}%")
                    ->orWhere('s.name', 'like', "%{$search}%")
                    ->orWhere('b.name', 'like', "%{$search}%");
            });
        }

        $qpReceipts = $qpQ->orderByDesc('gr.id')
            ->limit(200)
            ->get([
                'gr.id',
                'gr.receipt_number',
                'gr.receipt_date',
                DB::raw('COALESCE(s.name, "Tanpa Supplier") as supplier_name'),
                DB::raw('COALESCE(b.name, "-") as branch_name'),
                'gr.status',
            ]);

        $qpIds = $qpReceipts->pluck('id')->all();
        $qpTotals = empty($qpIds) ? collect() : DB::table('goods_receipt_items')
            ->where('tenant_id', $tenantId)
            ->whereIn('goods_receipt_id', $qpIds)
            ->groupBy('goods_receipt_id')
            ->selectRaw('goods_receipt_id, SUM(total_cost) as total_amount')
            ->pluck('total_amount', 'goods_receipt_id');

        $qpRows = $qpReceipts->map(fn ($r) => [
            'po_number' => $r->receipt_number,
            'purchase_type' => 'Pembelian Cepat',
            'po_date' => is_string($r->receipt_date) ? substr($r->receipt_date, 0, 10) : (string) $r->receipt_date,
            'supplier_name' => $r->supplier_name,
            'branch_name' => $r->branch_name,
            'status' => strtoupper((string) $r->status),
            'total_amount' => round((float) ($qpTotals->get($r->id) ?? 0), 2),
        ])->values()->all();

        $rows = array_merge($poRows, $qpRows);
        usort($rows, fn ($a, $b) => strcmp((string) $b['po_date'], (string) $a['po_date']));

        return [
            'title' => 'Rekap Pembelian Barang (PO & Pembelian Cepat)',
            'subtitle' => 'Daftar pesanan pembelian (PO) dan pembelian cepat (non-PO) tanpa duplikasi GRN',
            'kpis' => [
                ['label' => 'Total Dokumen Pembelian', 'value' => count($rows), 'format' => 'number'],
                ['label' => 'Total Nilai Pembelian', 'value' => round(array_sum(array_column($rows, 'total_amount')), 2), 'format' => 'currency'],
            ],
            'columns' => [
                ['key' => 'po_number', 'label' => 'No. Dokumen', 'align' => 'left'],
                ['key' => 'purchase_type', 'label' => 'Jenis Transaksi', 'align' => 'left'],
                ['key' => 'po_date', 'label' => 'Tanggal', 'align' => 'left'],
                ['key' => 'supplier_name', 'label' => 'Supplier', 'align' => 'left'],
                ['key' => 'branch_name', 'label' => 'Cabang', 'align' => 'left'],
                ['key' => 'status', 'label' => 'Status', 'align' => 'left'],
                ['key' => 'total_amount', 'label' => 'Total Nilai', 'align' => 'right', 'format' => 'currency'],
            ],
            'rows' => $rows,
        ];
    }

    private function procurementBySupplier(
        int $tenantId,
        string $start,
        string $end,
        ?array $branchIds,
        ?array $warehouseIds,
        ?int $selectedWarehouseId,
        string $search
    ): array {
        // 1. Pembelian melalui PO per supplier
        $poQ = DB::table('purchase_orders as po')
            ->join('suppliers as s', 's.id', '=', 'po.supplier_id')
            ->where('po.tenant_id', $tenantId)
            ->where('po.status', '!=', 'cancelled')
            ->whereBetween(DB::raw('DATE(po.po_date)'), [$start, $end]);
        $this->applyIdScope($poQ, 'po.branch_id', $branchIds);
        $this->applyPoWarehouseScope($poQ, $tenantId, $warehouseIds, $selectedWarehouseId);
        if ($search !== '') {
            $poQ->where('s.name', 'like', "%{$search}%");
        }

        $poAgg = $poQ->groupBy('s.id', 's.name', 's.phone')
            ->selectRaw('s.id as supplier_id, s.name as supplier_name, COALESCE(s.phone, "-") as phone, COUNT(po.id) as tx_count, SUM(po.total_amount) as total_purchase')
            ->get()
            ->keyBy('supplier_id');

        // 2. Pembelian Cepat (non-PO) per supplier (termasuk tanpa supplier untuk total keseluruhan)
        $qpBase = DB::table('goods_receipts as gr')
            ->join('goods_receipt_items as gri', 'gri.goods_receipt_id', '=', 'gr.id')
            ->leftJoin('suppliers as s', 's.id', '=', 'gr.supplier_id')
            ->where('gr.tenant_id', $tenantId)
            ->whereNull('gr.purchase_order_id')
            ->where('gr.status', '!=', 'cancelled')
            ->whereBetween(DB::raw('DATE(gr.receipt_date)'), [$start, $end]);
        $this->applyIdScope($qpBase, 'gr.branch_id', $branchIds);
        $this->applyIdScope($qpBase, 'gr.warehouse_id', $warehouseIds);

        $qpWithSupplierQ = (clone $qpBase)->whereNotNull('gr.supplier_id');
        if ($search !== '') {
            $qpWithSupplierQ->where('s.name', 'like', "%{$search}%");
        }
        $qpAgg = $qpWithSupplierQ
            ->groupBy('s.id', 's.name', 's.phone')
            ->selectRaw('s.id as supplier_id, s.name as supplier_name, COALESCE(s.phone, "-") as phone, COUNT(DISTINCT gr.id) as tx_count, SUM(gri.total_cost) as total_purchase')
            ->get()
            ->keyBy('supplier_id');

        // Pembelian Cepat tanpa supplier: masuk total pembelian keseluruhan, tidak masuk kelompok pemasok tertentu
        $withoutSupplierTotal = 0.0;
        if ($search === '') {
            $withoutSupplierTotal = (float) (clone $qpBase)
                ->whereNull('gr.supplier_id')
                ->sum('gri.total_cost');
        }

        $payablesQ = DB::table('payables')
            ->where('tenant_id', $tenantId)
            ->whereIn('status', ['unpaid', 'partially_paid']);
        $this->applyIdScope($payablesQ, 'branch_id', $branchIds);

        $payablesBySup = $payablesQ
            ->groupBy('supplier_id')
            ->selectRaw('supplier_id, SUM(remaining_amount) as remaining')
            ->pluck('remaining', 'supplier_id');

        $supplierIds = collect(array_merge($poAgg->keys()->all(), $qpAgg->keys()->all()))->unique()->values();
        $rows = $supplierIds->map(function ($supId) use ($poAgg, $qpAgg, $payablesBySup) {
            $poRow = $poAgg->get($supId);
            $qpRow = $qpAgg->get($supId);
            $name = $poRow?->supplier_name ?? $qpRow?->supplier_name ?? 'Supplier';
            $phone = $poRow?->phone ?? $qpRow?->phone ?? '-';
            $txCount = (int) ($poRow?->tx_count ?? 0) + (int) ($qpRow?->tx_count ?? 0);
            $totalPurchase = (float) ($poRow?->total_purchase ?? 0) + (float) ($qpRow?->total_purchase ?? 0);

            return [
                'supplier_name' => $name,
                'phone' => $phone,
                'po_count' => $txCount,
                'total_purchase' => round($totalPurchase, 2),
                'remaining_ap' => round((float) ($payablesBySup[$supId] ?? 0), 2),
            ];
        })->sortByDesc('total_purchase')->values()->all();

        $grandTotalPurchase = round(array_sum(array_column($rows, 'total_purchase')) + $withoutSupplierTotal, 2);

        return [
            'title' => 'Rekap Pembelian & Utang per Supplier',
            'subtitle' => 'Total belanja (PO & Pembelian Cepat) dan sisa kewajiban utang usaha per pemasok',
            'kpis' => [
                ['label' => 'Total Supplier Aktif', 'value' => count($rows), 'format' => 'number'],
                ['label' => 'Total Pembelian', 'value' => $grandTotalPurchase, 'format' => 'currency'],
                ['label' => 'Total Sisa Utang', 'value' => round(array_sum(array_column($rows, 'remaining_ap')), 2), 'format' => 'currency'],
            ],
            'columns' => [
                ['key' => 'supplier_name', 'label' => 'Supplier', 'align' => 'left'],
                ['key' => 'phone', 'label' => 'Telepon', 'align' => 'left'],
                ['key' => 'po_count', 'label' => 'Jumlah Transaksi', 'align' => 'right', 'format' => 'number'],
                ['key' => 'total_purchase', 'label' => 'Total Pembelian', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'remaining_ap', 'label' => 'Sisa Utang (AP)', 'align' => 'right', 'format' => 'currency'],
            ],
            'rows' => $rows,
        ];
    }

    private function financePnl(
        int $tenantId,
        string $start,
        string $end,
        string $startBound,
        string $exclusiveEndBound,
        ?array $branchIds,
        ?array $warehouseIds = null
    ): array {
        $salesQ = DB::table('sales')
            ->where('tenant_id', $tenantId)
            ->whereIn('status', ['completed', 'partially_returned', 'returned']);
        $this->applyTimestampBounds($salesQ, $startBound, $exclusiveEndBound, 'sale_date', 'created_at');
        $this->applyIdScope($salesQ, 'branch_id', $branchIds);
        $this->applyIdScope($salesQ, 'warehouse_id', $warehouseIds);

        $grossSales = (float) (clone $salesQ)->sum('subtotal');
        $discounts = (float) (clone $salesQ)->sum('discount_amount');
        $additionalCharges = (float) (clone $salesQ)->sum('additional_charges_amount');

        $retPnlQ = DB::table('sales_returns as sr')
            ->join('sales as s', 's.id', '=', 'sr.sale_id')
            ->where('sr.tenant_id', $tenantId)
            ->where('sr.status', '!=', 'cancelled');
        $this->applyTimestampBounds($retPnlQ, $startBound, $exclusiveEndBound, 'sr.return_date', 'sr.created_at');
        $this->applyIdScope($retPnlQ, 'sr.branch_id', $branchIds);
        $this->applyIdScope($retPnlQ, 's.warehouse_id', $warehouseIds);
        $returnsTotal = (float) $retPnlQ->sum('sr.total_refund_amount');

        $netSales = max(0.0, $grossSales - $discounts + $additionalCharges - $returnsTotal);

        $saleIds = (clone $salesQ)->pluck('id')->all();
        $cogs = empty($saleIds) ? 0.0 : (float) DB::table('sale_items')
            ->where('tenant_id', $tenantId)
            ->whereIn('sale_id', $saleIds)
            ->sum(DB::raw('quantity * unit_cost'));
        $grossProfit = $netSales - $cogs;

        $expQ = DB::table('expenses')
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->whereIn('status', ['paid', 'approved'])
            ->whereBetween(DB::raw('DATE(expense_date)'), [$start, $end]);
        $this->applyIdScope($expQ, 'branch_id', $branchIds);

        $opex = (float) $expQ->sum('total_amount');
        $netProfit = $grossProfit - $opex;

        $rows = [
            ['section' => 'Pendapatan', 'item' => 'Penjualan Kotor (Gross Sales)', 'amount' => round($grossSales, 2)],
            ['section' => 'Pendapatan', 'item' => 'Potongan Diskon Penjualan (-)', 'amount' => round(-$discounts, 2)],
            ['section' => 'Pendapatan', 'item' => 'Penjualan Bersih (Net Sales)', 'amount' => round($netSales, 2)],
            ['section' => 'Harga Pokok', 'item' => 'Harga Pokok Penjualan (HPP Moving Average) (-)', 'amount' => round(-$cogs, 2)],
            ['section' => 'Laba Kotor', 'item' => 'Laba Kotor Usaha', 'amount' => round($grossProfit, 2)],
            ['section' => 'Beban Usaha', 'item' => 'Total Biaya Operasional (Expenses) (-)', 'amount' => round(-$opex, 2)],
            ['section' => 'Laba Bersih', 'item' => 'Laba / Rugi Bersih Operasional', 'amount' => round($netProfit, 2)],
        ];

        return [
            'title' => 'Ringkasan Laba Rugi Toko (SAK EMKM)',
            'subtitle' => 'Ikhtisar pendapatan bersih, HPP Moving Average, biaya operasional, dan laba bersih',
            'kpis' => [
                ['label' => 'Penjualan Bersih', 'value' => round($netSales, 2), 'format' => 'currency'],
                ['label' => 'Laba Kotor', 'value' => round($grossProfit, 2), 'format' => 'currency'],
                ['label' => 'Beban Operasional', 'value' => round($opex, 2), 'format' => 'currency'],
                ['label' => 'Laba Bersih', 'value' => round($netProfit, 2), 'format' => 'currency'],
            ],
            'columns' => [
                ['key' => 'section', 'label' => 'Kelompok', 'align' => 'left'],
                ['key' => 'item', 'label' => 'Komponen Laba Rugi', 'align' => 'left'],
                ['key' => 'amount', 'label' => 'Nominal (Rp)', 'align' => 'right', 'format' => 'currency'],
            ],
            'rows' => $rows,
        ];
    }

    private function financeCashflow(
        int $tenantId,
        string $start,
        string $end,
        string $startBound,
        string $exclusiveEndBound,
        ?array $branchIds,
        ?array $warehouseIds,
        string $search,
        string $tenantTz,
        string $appTz
    ): array {
        // 1. Kas Keluar: Beban Operasional (expenses)
        $expQ = DB::table('expenses')
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->whereIn('status', ['paid', 'approved'])
            ->whereBetween(DB::raw('DATE(expense_date)'), [$start, $end]);
        $this->applyIdScope($expQ, 'branch_id', $branchIds);

        if ($search !== '') {
            $expQ->where(function ($sub) use ($search) {
                $sub->where('expense_number', 'like', "%{$search}%")
                    ->orWhere('payee_name', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%");
            });
        }

        $totalExpenseOut = (float) (clone $expQ)->sum('total_amount');

        $expenseRows = (clone $expQ)->orderByDesc('expense_date')
            ->limit(150)
            ->get()
            ->map(fn ($e) => [
                'tx_date' => $e->expense_date,
                'ref_number' => $e->expense_number,
                'tx_type' => 'Kas Keluar (Beban)',
                'description' => ($e->payee_name ? "{$e->payee_name} — " : '') . ($e->notes ?: 'Pengeluaran operasional'),
                'amount' => round(-(float) $e->total_amount, 2),
            ])->values()->all();

        // 2. Kas Keluar: Pembayaran Quick Purchase (dari financial_transactions, tidak duplikat dengan expenses)
        $qpPayQ = DB::table('financial_transactions as ft')
            ->join('goods_receipts as gr', function ($join) use ($tenantId) {
                $join->on('gr.id', '=', 'ft.source_id')
                    ->where('gr.tenant_id', $tenantId);
            })
            ->where('ft.tenant_id', $tenantId)
            ->where('ft.direction', 'out')
            ->where('ft.source_type', 'quick_purchase')
            ->where('ft.transaction_date', '>=', $startBound)
            ->where('ft.transaction_date', '<', $exclusiveEndBound);
        $this->applyIdScope($qpPayQ, 'gr.branch_id', $branchIds);
        $this->applyIdScope($qpPayQ, 'gr.warehouse_id', $warehouseIds);

        if ($search !== '') {
            $qpPayQ->where(function ($sub) use ($search) {
                $sub->where('ft.transaction_number', 'like', "%{$search}%")
                    ->orWhere('gr.receipt_number', 'like', "%{$search}%")
                    ->orWhere('ft.notes', 'like', "%{$search}%");
            });
        }

        $totalQpOut = (float) (clone $qpPayQ)->sum('ft.amount');

        $qpOutRows = (clone $qpPayQ)->orderByDesc('ft.id')
            ->limit(150)
            ->get([
                'ft.transaction_date',
                'ft.transaction_number',
                'gr.receipt_number',
                'ft.amount',
                'ft.notes',
            ])
            ->map(fn ($ft) => [
                'tx_date' => $this->toTenantDateString($ft->transaction_date, $tenantTz, $appTz),
                'ref_number' => $ft->receipt_number ?: $ft->transaction_number,
                'tx_type' => 'Kas Keluar (Pembelian Cepat)',
                'description' => $ft->notes ?: 'Pembayaran pembelian cepat',
                'amount' => round(-(float) $ft->amount, 2),
            ])->values()->all();

        // 3. Kas Keluar: Pelunasan Utang Usaha Supplier (dari financial_transactions)
        $apPayQ = DB::table('financial_transactions as ft')
            ->join('payables as p', function ($join) use ($tenantId) {
                $join->on('p.id', '=', 'ft.source_id')
                    ->where('p.tenant_id', $tenantId);
            })
            ->where('ft.tenant_id', $tenantId)
            ->where('ft.direction', 'out')
            ->where('ft.source_type', 'payable_payment')
            ->where('ft.transaction_date', '>=', $startBound)
            ->where('ft.transaction_date', '<', $exclusiveEndBound);
        $this->applyIdScope($apPayQ, 'p.branch_id', $branchIds);

        if ($search !== '') {
            $apPayQ->where(function ($sub) use ($search) {
                $sub->where('ft.transaction_number', 'like', "%{$search}%")
                    ->orWhere('p.payable_number', 'like', "%{$search}%")
                    ->orWhere('ft.notes', 'like', "%{$search}%");
            });
        }

        $totalApOut = (float) (clone $apPayQ)->sum('ft.amount');

        $apOutRows = (clone $apPayQ)->orderByDesc('ft.id')
            ->limit(150)
            ->get([
                'ft.transaction_date',
                'ft.transaction_number',
                'p.payable_number',
                'ft.amount',
                'ft.notes',
            ])
            ->map(fn ($ft) => [
                'tx_date' => $this->toTenantDateString($ft->transaction_date, $tenantTz, $appTz),
                'ref_number' => $ft->payable_number ?: $ft->transaction_number,
                'tx_type' => 'Kas Keluar (Pelunasan Utang)',
                'description' => $ft->notes ?: 'Pembayaran utang supplier',
                'amount' => round(-(float) $ft->amount, 2),
            ])->values()->all();

        // 4. Kas Keluar: Refund Retur Penjualan (dari financial_transactions)
        $retOutQ = DB::table('financial_transactions as ft')
            ->join('sales_returns as sr', function ($join) use ($tenantId) {
                $join->on('sr.id', '=', 'ft.source_id')
                    ->where('sr.tenant_id', $tenantId);
            })
            ->leftJoin('sales as s_ret', function ($join) use ($tenantId) {
                $join->on('s_ret.id', '=', 'sr.sale_id')
                    ->where('s_ret.tenant_id', $tenantId);
            })
            ->where('ft.tenant_id', $tenantId)
            ->where('ft.direction', 'out')
            ->where('ft.source_type', 'sales_return')
            ->where('ft.transaction_date', '>=', $startBound)
            ->where('ft.transaction_date', '<', $exclusiveEndBound);
        $this->applyIdScope($retOutQ, 'sr.branch_id', $branchIds);
        $this->applyIdScope($retOutQ, 's_ret.warehouse_id', $warehouseIds);

        if ($search !== '') {
            $retOutQ->where(function ($sub) use ($search) {
                $sub->where('ft.transaction_number', 'like', "%{$search}%")
                    ->orWhere('sr.return_number', 'like', "%{$search}%")
                    ->orWhere('ft.notes', 'like', "%{$search}%");
            });
        }

        $totalReturnOut = (float) (clone $retOutQ)->sum('ft.amount');

        $returnOutRows = (clone $retOutQ)->orderByDesc('ft.id')
            ->limit(150)
            ->get([
                'ft.transaction_date',
                'ft.transaction_number',
                'sr.return_number',
                'ft.amount',
                'ft.notes',
            ])
            ->map(fn ($ft) => [
                'tx_date' => $this->toTenantDateString($ft->transaction_date, $tenantTz, $appTz),
                'ref_number' => $ft->return_number ?: $ft->transaction_number,
                'tx_type' => 'Kas Keluar (Refund Retur)',
                'description' => $ft->notes ?: 'Pengembalian dana retur penjualan',
                'amount' => round(-(float) $ft->amount, 2),
            ])->values()->all();

        $outRows = array_merge($expenseRows, $qpOutRows, $apOutRows, $returnOutRows);

        // 5. Kas Masuk: Penjualan (bersih tanpa uang kembalian & tanpa menghitung ulang pelunasan AR yang dicatat terpisah)
        $arCollectedPerSaleSub = DB::table('financial_transactions as ft_ar')
            ->join('receivables as r_ar', function ($join) use ($tenantId) {
                $join->on('r_ar.id', '=', 'ft_ar.source_id')
                    ->where('r_ar.tenant_id', $tenantId);
            })
            ->where('ft_ar.tenant_id', $tenantId)
            ->where('ft_ar.direction', 'in')
            ->where('ft_ar.source_type', 'receivable_payment')
            ->whereNotNull('r_ar.sale_id')
            ->groupBy('r_ar.sale_id')
            ->selectRaw('r_ar.sale_id, SUM(ft_ar.amount) as ar_collected_amount');

        $salePaymentsSub = DB::table('payment_allocations as pa')
            ->join('payments as pay', function ($join) use ($tenantId) {
                $join->on('pay.id', '=', 'pa.payment_id')
                    ->where('pay.tenant_id', $tenantId);
            })
            ->where('pa.tenant_id', $tenantId)
            ->where('pa.allocatable_type', 'sale')
            ->where('pay.payment_type', 'sale')
            ->where('pay.status', 'completed')
            ->groupBy('pa.allocatable_id')
            ->selectRaw('pa.allocatable_id as sale_id, SUM(pa.amount) as initial_net_paid');

        $salesQ = DB::table('sales as s')
            ->leftJoinSub($salePaymentsSub, 'sp_init', function ($join) {
                $join->on('sp_init.sale_id', '=', 's.id');
            })
            ->leftJoinSub($arCollectedPerSaleSub, 'ar_col', function ($join) {
                $join->on('ar_col.sale_id', '=', 's.id');
            })
            ->where('s.tenant_id', $tenantId)
            ->whereIn('s.status', ['completed', 'partially_returned', 'returned'])
            ->whereNull('s.deleted_at');
        $this->applyTimestampBounds($salesQ, $startBound, $exclusiveEndBound, 's.sale_date', 's.created_at');
        $this->applyIdScope($salesQ, 's.branch_id', $branchIds);
        $this->applyIdScope($salesQ, 's.warehouse_id', $warehouseIds);

        if ($search !== '') {
            $salesQ->where('s.invoice_number', 'like', "%{$search}%");
        }

        $netSaleCashExpr = 'COALESCE(sp_init.initial_net_paid, GREATEST(0, LEAST(GREATEST(0, COALESCE(s.paid_amount, 0) - COALESCE(s.change_amount, 0)), COALESCE(s.grand_total, 0)) - COALESCE(ar_col.ar_collected_amount, 0)))';

        $totalSalesIn = (float) (clone $salesQ)
            ->selectRaw("COALESCE(SUM({$netSaleCashExpr}), 0) as total_in")
            ->value('total_in');

        $saleInRows = (clone $salesQ)
            ->whereRaw("{$netSaleCashExpr} > 0.0001")
            ->orderByDesc('s.id')
            ->limit(150)
            ->get([
                's.sale_date',
                's.created_at',
                's.invoice_number',
                DB::raw("{$netSaleCashExpr} as net_cash_in"),
            ])
            ->map(fn ($s) => [
                'tx_date' => $this->toTenantDateString($s->sale_date ?: $s->created_at, $tenantTz, $appTz),
                'ref_number' => $s->invoice_number,
                'tx_type' => 'Kas Masuk (Penjualan)',
                'description' => 'Penerimaan penjualan kasir',
                'amount' => round((float) $s->net_cash_in, 2),
            ])->values()->all();

        // 6. Kas Masuk: Pelunasan Piutang Pelanggan (dari financial_transactions pada tanggal pelunasan)
        $arInQ = DB::table('financial_transactions as ft')
            ->join('receivables as r', function ($join) use ($tenantId) {
                $join->on('r.id', '=', 'ft.source_id')
                    ->where('r.tenant_id', $tenantId);
            })
            ->where('ft.tenant_id', $tenantId)
            ->where('ft.direction', 'in')
            ->where('ft.source_type', 'receivable_payment')
            ->where('ft.transaction_date', '>=', $startBound)
            ->where('ft.transaction_date', '<', $exclusiveEndBound);
        $this->applyIdScope($arInQ, 'r.branch_id', $branchIds);

        if ($search !== '') {
            $arInQ->where(function ($sub) use ($search) {
                $sub->where('ft.transaction_number', 'like', "%{$search}%")
                    ->orWhere('r.receivable_number', 'like', "%{$search}%")
                    ->orWhere('ft.notes', 'like', "%{$search}%");
            });
        }

        $totalArIn = (float) (clone $arInQ)->sum('ft.amount');

        $arInRows = (clone $arInQ)->orderByDesc('ft.id')
            ->limit(150)
            ->get([
                'ft.transaction_date',
                'ft.transaction_number',
                'r.receivable_number',
                'ft.amount',
                'ft.notes',
            ])
            ->map(fn ($ft) => [
                'tx_date' => $this->toTenantDateString($ft->transaction_date, $tenantTz, $appTz),
                'ref_number' => $ft->receivable_number ?: $ft->transaction_number,
                'tx_type' => 'Kas Masuk (Pelunasan Piutang)',
                'description' => $ft->notes ?: 'Penerimaan pelunasan piutang pelanggan',
                'amount' => round((float) $ft->amount, 2),
            ])->values()->all();

        $incomeRows = array_merge($saleInRows, $arInRows);
        $rows = array_merge($incomeRows, $outRows);
        usort($rows, fn ($a, $b) => strcmp($b['tx_date'], $a['tx_date']));

        $totalIn = $totalSalesIn + $totalArIn;
        $totalOut = $totalExpenseOut + $totalQpOut + $totalApOut + $totalReturnOut;

        return [
            'title' => 'Laporan Arus Kas Masuk & Keluar',
            'subtitle' => 'Penerimaan penjualan, pelunasan piutang, serta kas keluar beban, pembelian cepat, pelunasan utang, dan refund retur',
            'kpis' => [
                ['label' => 'Total Kas Masuk', 'value' => round($totalIn, 2), 'format' => 'currency'],
                ['label' => 'Total Kas Keluar', 'value' => round($totalOut, 2), 'format' => 'currency'],
                ['label' => 'Arus Kas Bersih', 'value' => round($totalIn - $totalOut, 2), 'format' => 'currency'],
            ],
            'columns' => [
                ['key' => 'tx_date', 'label' => 'Tanggal', 'align' => 'left'],
                ['key' => 'ref_number', 'label' => 'No. Referensi', 'align' => 'left'],
                ['key' => 'tx_type', 'label' => 'Arus Kas', 'align' => 'left'],
                ['key' => 'description', 'label' => 'Keterangan', 'align' => 'left'],
                ['key' => 'amount', 'label' => 'Nominal (Rp)', 'align' => 'right', 'format' => 'currency'],
            ],
            'rows' => $rows,
        ];
    }

    private function financeArAp(int $tenantId, ?array $branchIds, string $search): array
    {
        $arQ = DB::table('receivables as r')
            ->leftJoin('customers as c', 'c.id', '=', 'r.customer_id')
            ->where('r.tenant_id', $tenantId)
            ->whereIn('r.status', ['unpaid', 'partially_paid']);
        $this->applyIdScope($arQ, 'r.branch_id', $branchIds);

        if ($search !== '') {
            $arQ->where(function ($sub) use ($search) {
                $sub->where('r.receivable_number', 'like', "%{$search}%")
                    ->orWhere('c.name', 'like', "%{$search}%");
            });
        }

        $arRows = $arQ->get()->map(fn ($r) => [
            'kind' => 'Piutang (AR)',
            'party' => $r->name ?? 'Pelanggan',
            'ref_number' => $r->receivable_number,
            'due_date' => $r->due_date ?: '-',
            'original_amount' => round((float) $r->original_amount, 2),
            'paid_amount' => round((float) $r->paid_amount, 2),
            'remaining_amount' => round((float) $r->remaining_amount, 2),
            'status' => strtoupper((string) $r->status),
        ])->values()->all();

        $apQ = DB::table('payables as p')
            ->leftJoin('suppliers as s', 's.id', '=', 'p.supplier_id')
            ->where('p.tenant_id', $tenantId)
            ->whereIn('p.status', ['unpaid', 'partially_paid']);
        $this->applyIdScope($apQ, 'p.branch_id', $branchIds);

        if ($search !== '') {
            $apQ->where(function ($sub) use ($search) {
                $sub->where('p.payable_number', 'like', "%{$search}%")
                    ->orWhere('s.name', 'like', "%{$search}%");
            });
        }

        $apRows = $apQ->get()->map(fn ($p) => [
            'kind' => 'Utang (AP)',
            'party' => $p->name ?? 'Supplier',
            'ref_number' => $p->payable_number,
            'due_date' => $p->due_date ?: '-',
            'original_amount' => round((float) $p->original_amount, 2),
            'paid_amount' => round((float) $p->paid_amount, 2),
            'remaining_amount' => round((float) $p->remaining_amount, 2),
            'status' => strtoupper((string) $p->status),
        ])->values()->all();

        $rows = array_merge($arRows, $apRows);
        $totalAr = array_sum(array_column($arRows, 'remaining_amount'));
        $totalAp = array_sum(array_column($apRows, 'remaining_amount'));

        return [
            'title' => 'Piutang Pelanggan & Utang Supplier',
            'subtitle' => 'Daftar tagihan belum lunas beserta nilai awal, jumlah dibayar, dan sisa tagihan',
            'kpis' => [
                ['label' => 'Total Piutang (AR)', 'value' => round($totalAr, 2), 'format' => 'currency'],
                ['label' => 'Total Utang (AP)', 'value' => round($totalAp, 2), 'format' => 'currency'],
            ],
            'columns' => [
                ['key' => 'kind', 'label' => 'Jenis', 'align' => 'left'],
                ['key' => 'party', 'label' => 'Pelanggan / Supplier', 'align' => 'left'],
                ['key' => 'ref_number', 'label' => 'No. Dokumen', 'align' => 'left'],
                ['key' => 'due_date', 'label' => 'Jatuh Tempo', 'align' => 'left'],
                ['key' => 'status', 'label' => 'Status', 'align' => 'left'],
                ['key' => 'original_amount', 'label' => 'Nilai Awal', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'paid_amount', 'label' => 'Dibayar', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'remaining_amount', 'label' => 'Sisa Tagihan', 'align' => 'right', 'format' => 'currency'],
            ],
            'rows' => $rows,
        ];
    }

    private function financeTax(
        int $tenantId,
        string $startBound,
        string $exclusiveEndBound,
        ?array $branchIds,
        string $search,
        string $tenantTz,
        string $appTz
    ): array {
        $q = DB::table('sales as s')
            ->leftJoin('customers as c', 'c.id', '=', 's.customer_id')
            ->where('s.tenant_id', $tenantId)
            ->where('s.status', 'completed')
            ->where('s.tax_amount', '>', 0);
        $this->applyTimestampBounds($q, $startBound, $exclusiveEndBound, 's.sale_date', 's.created_at');
        $this->applyIdScope($q, 's.branch_id', $branchIds);

        if ($search !== '') {
            $q->where(function ($sub) use ($search) {
                $sub->where('s.invoice_number', 'like', "%{$search}%")
                    ->orWhere('c.name', 'like', "%{$search}%");
            });
        }

        $rows = $q->orderByDesc('s.id')
            ->limit(250)
            ->get([
                's.sale_date',
                's.created_at',
                's.invoice_number',
                DB::raw('COALESCE(c.name, "Pelanggan Umum") as customer_name'),
                DB::raw('GREATEST(0, s.subtotal - s.discount_amount) as dpp'),
                's.tax_amount',
            ])
            ->map(fn ($r) => [
                'sale_day' => $this->toTenantDateString($r->sale_date ?: $r->created_at, $tenantTz, $appTz),
                'invoice_number' => $r->invoice_number,
                'customer_name' => $r->customer_name,
                'dpp' => round((float) $r->dpp, 2),
                'tax_amount' => round((float) $r->tax_amount, 2),
            ])->values()->all();

        return [
            'title' => 'Rekap Pajak Penjualan (PPN)',
            'subtitle' => 'Dasar Pengenaan Pajak (DPP) dan nilai PPN yang dipungut pada transaksi',
            'kpis' => [
                ['label' => 'Transaksi Kena Pajak', 'value' => count($rows), 'format' => 'number'],
                ['label' => 'Total DPP', 'value' => array_sum(array_column($rows, 'dpp')), 'format' => 'currency'],
                ['label' => 'Total PPN Terpungut', 'value' => array_sum(array_column($rows, 'tax_amount')), 'format' => 'currency'],
            ],
            'columns' => [
                ['key' => 'sale_day', 'label' => 'Tanggal', 'align' => 'left'],
                ['key' => 'invoice_number', 'label' => 'No. Nota', 'align' => 'left'],
                ['key' => 'customer_name', 'label' => 'Pelanggan', 'align' => 'left'],
                ['key' => 'dpp', 'label' => 'DPP (Net)', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'tax_amount', 'label' => 'PPN', 'align' => 'right', 'format' => 'currency'],
            ],
            'rows' => $rows,
        ];
    }

    /**
     * Laporan Retur Penjualan berdasarkan Cabang dan Gudang Asal Transaksi
     */
    private function salesReturns(
        int $tenantId,
        string $startBound,
        string $exclusiveEndBound,
        ?array $branchIds,
        ?array $warehouseIds,
        string $search,
        string $tenantTz,
        string $appTz
    ): array {
        $q = DB::table('sales_returns as sr')
            ->join('sales as s', 's.id', '=', 'sr.sale_id')
            ->leftJoin('branches as b', 'b.id', '=', 's.branch_id')
            ->leftJoin('warehouses as w', 'w.id', '=', 's.warehouse_id')
            ->where('sr.tenant_id', $tenantId)
            ->where('sr.status', '!=', 'cancelled');
        $this->applyTimestampBounds($q, $startBound, $exclusiveEndBound, 'sr.return_date', 'sr.created_at');
        $this->applyIdScope($q, 's.branch_id', $branchIds);
        $this->applyIdScope($q, 's.warehouse_id', $warehouseIds);

        if ($search !== '') {
            $q->where(function ($sub) use ($search) {
                $sub->where('sr.return_number', 'like', "%{$search}%")
                    ->orWhere('s.invoice_number', 'like', "%{$search}%")
                    ->orWhere('b.name', 'like', "%{$search}%")
                    ->orWhere('w.name', 'like', "%{$search}%");
            });
        }

        $returns = $q->orderByDesc('sr.id')->limit(250)->get([
            'sr.id',
            'sr.return_number',
            'sr.return_date',
            'sr.created_at',
            'sr.total_refund_amount',
            'sr.reason',
            's.invoice_number',
            's.branch_id',
            's.warehouse_id',
            DB::raw('COALESCE(b.name, "-") as branch_name'),
            DB::raw('COALESCE(w.name, "-") as warehouse_name'),
        ]);

        $returnIds = $returns->pluck('id')->all();
        $qtyByReturn = empty($returnIds) ? collect() : DB::table('sales_return_items')
            ->where('tenant_id', $tenantId)
            ->whereIn('sales_return_id', $returnIds)
            ->groupBy('sales_return_id')
            ->selectRaw('sales_return_id, SUM(quantity) as total_qty')
            ->pluck('total_qty', 'sales_return_id');

        $rows = $returns->map(fn ($r) => [
            'return_day' => $this->toTenantDateString($r->return_date ?: $r->created_at, $tenantTz, $appTz),
            'return_number' => $r->return_number,
            'invoice_number' => $r->invoice_number,
            'branch_name' => $r->branch_name,
            'warehouse_name' => $r->warehouse_name,
            'total_qty' => round((float) ($qtyByReturn->get($r->id) ?? 0), 2),
            'total_refund_amount' => round((float) $r->total_refund_amount, 2),
            'reason' => $r->reason ?: '-',
        ])->values()->all();

        return [
            'title' => 'Laporan Retur Penjualan (Cabang & Gudang Asal)',
            'subtitle' => 'Rekap retur barang dan pengembalian dana berdasarkan cabang dan gudang transaksi asli',
            'kpis' => [
                ['label' => 'Total Dokumen Retur', 'value' => count($rows), 'format' => 'number'],
                ['label' => 'Total Qty Diretur', 'value' => array_sum(array_column($rows, 'total_qty')), 'format' => 'number'],
                ['label' => 'Total Nilai Refund', 'value' => array_sum(array_column($rows, 'total_refund_amount')), 'format' => 'currency'],
            ],
            'columns' => [
                ['key' => 'return_day', 'label' => 'Tanggal', 'align' => 'left'],
                ['key' => 'return_number', 'label' => 'No. Retur', 'align' => 'left'],
                ['key' => 'invoice_number', 'label' => 'No. Faktur Asli', 'align' => 'left'],
                ['key' => 'branch_name', 'label' => 'Cabang Asal', 'align' => 'left'],
                ['key' => 'warehouse_name', 'label' => 'Gudang Asal', 'align' => 'left'],
                ['key' => 'total_qty', 'label' => 'Qty Retur', 'align' => 'right', 'format' => 'number'],
                ['key' => 'total_refund_amount', 'label' => 'Nilai Refund', 'align' => 'right', 'format' => 'currency'],
            ],
            'rows' => $rows,
        ];
    }

    /**
     * Konsolidasi Stok Unik Seluruh Tenant & Stok In-Transit (Shared Warehouse Safe)
     * Tidak menduplikasi stok gudang bersama lintas cabang, dan memisahkan stok in-transit dari stok tersedia.
     */
    private function inventoryConsolidation(int $tenantId, ?array $warehouseIds, string $search): array
    {
        $mappings = DB::table('branch_warehouse as bw')
            ->join('branches as b', 'b.id', '=', 'bw.branch_id')
            ->where('bw.tenant_id', $tenantId)
            ->where('bw.status', 'active')
            ->where('b.tenant_id', $tenantId)
            ->where('b.status', 'active')
            ->get(['bw.warehouse_id', 'b.name as branch_name'])
            ->groupBy('warehouse_id');

        $balQ = DB::table('inventory_balances as ib')
            ->join('warehouses as w', 'w.id', '=', 'ib.warehouse_id')
            ->join('product_variants as pv', 'pv.id', '=', 'ib.product_variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->where('ib.tenant_id', $tenantId)
            ->where('w.tenant_id', $tenantId)
            ->where('w.status', 'active');
        $this->applyIdScope($balQ, 'ib.warehouse_id', $warehouseIds);

        if ($search !== '') {
            $balQ->where(function ($sub) use ($search) {
                $sub->where('p.product_name', 'like', "%{$search}%")
                    ->orWhere('pv.sku', 'like', "%{$search}%")
                    ->orWhere('w.name', 'like', "%{$search}%");
            });
        }

        $costQ = DB::table('inventory_cost_balances')->where('tenant_id', $tenantId);
        $this->applyIdScope($costQ, 'warehouse_id', $warehouseIds);
        $costs = $costQ->get(['warehouse_id', 'product_variant_id', 'moving_average_cost', 'total_value', 'total_quantity'])
            ->keyBy(fn ($r) => $r->warehouse_id . '_' . $r->product_variant_id);

        // In-transit menuju gudang tujuan (tidak dihitung sebagai available_qty)
        $inTransitQ = DB::table('stock_transfer_items as sti')
            ->join('stock_transfers as st', 'st.id', '=', 'sti.stock_transfer_id')
            ->where('st.tenant_id', $tenantId)
            ->whereIn('st.status', ['in_transit', 'partially_received']);
        $this->applyIdScope($inTransitQ, 'st.destination_warehouse_id', $warehouseIds);
        $inTransitRows = $inTransitQ->groupBy('st.destination_warehouse_id', 'sti.product_variant_id')
            ->selectRaw('
                st.destination_warehouse_id as warehouse_id,
                sti.product_variant_id,
                SUM(GREATEST(0, sti.shipped_qty - sti.received_qty)) as in_transit_qty,
                SUM(GREATEST(0, sti.shipped_qty - sti.received_qty) * sti.unit_cost) as in_transit_value
            ')
            ->get()
            ->keyBy(fn ($r) => $r->warehouse_id . '_' . $r->product_variant_id);

        $rows = $balQ->orderBy('w.name')->orderBy('p.product_name')->get([
            'ib.warehouse_id',
            'ib.product_variant_id',
            'w.name as warehouse_name',
            'w.warehouse_code',
            'pv.sku',
            'p.product_name',
            'pv.variant_name',
            'ib.on_hand_qty',
            'ib.available_qty',
        ])->map(function ($r) use ($costs, $inTransitRows, $mappings) {
            $key = $r->warehouse_id . '_' . $r->product_variant_id;
            $costRow = $costs->get($key);
            $mac = 0.0;
            if ($costRow) {
                $mac = (float) ($costRow->moving_average_cost ?: ((float) $costRow->total_quantity > 0 ? (float) $costRow->total_value / (float) $costRow->total_quantity : 0.0));
            }
            $availQty = (float) $r->available_qty;
            $assetVal = max(0.0, $availQty) * $mac;

            $transit = $inTransitRows->get($key);
            $inTransitQty = $transit ? (float) $transit->in_transit_qty : 0.0;
            $inTransitVal = $transit ? (float) $transit->in_transit_value : 0.0;

            $served = $mappings->get($r->warehouse_id);
            $servedCount = $served ? $served->count() : 0;
            $servedNames = $served ? $served->pluck('branch_name')->implode(', ') : 'Belum Terpetakan';

            return [
                'warehouse_id' => (int) $r->warehouse_id,
                'warehouse_name' => $r->warehouse_name,
                'warehouse_scope' => $servedCount > 1 ? "Gudang Bersama ({$servedCount} Cabang)" : 'Gudang Cabang',
                'served_branches' => $servedNames,
                'sku' => $r->sku ?: '-',
                'product_name' => $r->product_name . ($r->variant_name ? " ({$r->variant_name})" : ''),
                'available_qty' => round($availQty, 2),
                'in_transit_qty' => round($inTransitQty, 2),
                'moving_average_cost' => round($mac, 2),
                'asset_value' => round($assetVal, 2),
                'in_transit_value' => round($inTransitVal, 2),
            ];
        })->values()->all();

        $uniqueSharedWarehouses = $mappings->filter(fn ($list) => $list->count() > 1)->keys()->all();
        if ($warehouseIds !== null) {
            $uniqueSharedWarehouses = array_values(array_intersect($uniqueSharedWarehouses, $warehouseIds));
        }

        return [
            'title' => 'Konsolidasi Stok Unik & In-Transit',
            'subtitle' => 'Saldo stok unik per gudang berdasarkan MAC, terpisah dari stok transfer dalam perjalanan',
            'kpis' => [
                ['label' => 'Total Unit Tersedia (Unik)', 'value' => round(array_sum(array_column($rows, 'available_qty')), 2), 'format' => 'number'],
                ['label' => 'Total Nilai Aset Tersedia', 'value' => round(array_sum(array_column($rows, 'asset_value')), 2), 'format' => 'currency'],
                ['label' => 'Total Unit In-Transit', 'value' => round(array_sum(array_column($rows, 'in_transit_qty')), 2), 'format' => 'number'],
                ['label' => 'Nilai In-Transit', 'value' => round(array_sum(array_column($rows, 'in_transit_value')), 2), 'format' => 'currency'],
                ['label' => 'Gudang Bersama Aktif', 'value' => count($uniqueSharedWarehouses), 'format' => 'number'],
            ],
            'columns' => [
                ['key' => 'warehouse_name', 'label' => 'Gudang', 'align' => 'left'],
                ['key' => 'warehouse_scope', 'label' => 'Tipe Relasi', 'align' => 'left'],
                ['key' => 'served_branches', 'label' => 'Cabang Dilayani', 'align' => 'left'],
                ['key' => 'sku', 'label' => 'SKU', 'align' => 'left'],
                ['key' => 'product_name', 'label' => 'Produk', 'align' => 'left'],
                ['key' => 'available_qty', 'label' => 'Stok Tersedia', 'align' => 'right', 'format' => 'number'],
                ['key' => 'in_transit_qty', 'label' => 'In-Transit', 'align' => 'right', 'format' => 'number'],
                ['key' => 'moving_average_cost', 'label' => 'MAC / Unit', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'asset_value', 'label' => 'Nilai Tersedia', 'align' => 'right', 'format' => 'currency'],
            ],
            'rows' => $rows,
        ];
    }

    /**
     * Laporan Stok per Cabang berbasis branch_warehouse tanpa menjumlahkan ganda gudang bersama pada KPI konsolidasi
     */
    private function inventoryByBranch(
        int $tenantId,
        ?array $branchIds,
        ?array $warehouseIds,
        string $search
    ): array {
        $branchCountByWarehouse = DB::table('branch_warehouse')
            ->where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->groupBy('warehouse_id')
            ->selectRaw('warehouse_id, COUNT(DISTINCT branch_id) as branch_count')
            ->pluck('branch_count', 'warehouse_id');

        $q = DB::table('branch_warehouse as bw')
            ->join('branches as b', 'b.id', '=', 'bw.branch_id')
            ->join('warehouses as w', 'w.id', '=', 'bw.warehouse_id')
            ->where('bw.tenant_id', $tenantId)
            ->where('bw.status', 'active')
            ->where('b.tenant_id', $tenantId)
            ->where('b.status', 'active')
            ->where('w.tenant_id', $tenantId)
            ->where('w.status', 'active');

        $this->applyIdScope($q, 'bw.branch_id', $branchIds);
        $this->applyIdScope($q, 'bw.warehouse_id', $warehouseIds);

        if ($search !== '') {
            $q->where(function ($sub) use ($search) {
                $sub->where('b.name', 'like', "%{$search}%")
                    ->orWhere('w.name', 'like', "%{$search}%");
            });
        }

        $mappings = $q->orderBy('b.name')->orderByDesc('bw.is_default')->orderBy('w.name')->get([
            'bw.branch_id',
            'bw.warehouse_id',
            'bw.is_default',
            'b.name as branch_name',
            'w.name as warehouse_name',
            'w.warehouse_code',
        ]);

        $mappedWhIds = $mappings->pluck('warehouse_id')->unique()->values()->all();

        $stockByWh = empty($mappedWhIds) ? collect() : DB::table('inventory_balances as ib')
            ->leftJoin('inventory_cost_balances as icb', function ($join) {
                $join->on('icb.tenant_id', '=', 'ib.tenant_id')
                    ->on('icb.warehouse_id', '=', 'ib.warehouse_id')
                    ->on('icb.product_variant_id', '=', 'ib.product_variant_id');
            })
            ->where('ib.tenant_id', $tenantId)
            ->whereIn('ib.warehouse_id', $mappedWhIds)
            ->groupBy('ib.warehouse_id')
            ->selectRaw('
                ib.warehouse_id,
                COUNT(DISTINCT ib.product_variant_id) as sku_count,
                SUM(ib.available_qty) as total_available_qty,
                SUM(GREATEST(0, ib.available_qty) * COALESCE(icb.moving_average_cost, 0)) as total_asset_value
            ')
            ->get()
            ->keyBy('warehouse_id');

        $rows = $mappings->map(function ($m) use ($stockByWh, $branchCountByWarehouse) {
            $st = $stockByWh->get($m->warehouse_id);
            $servedCount = (int) ($branchCountByWarehouse->get($m->warehouse_id) ?? 1);

            return [
                'branch_id' => (int) $m->branch_id,
                'warehouse_id' => (int) $m->warehouse_id,
                'branch_name' => $m->branch_name,
                'warehouse_name' => $m->warehouse_name . ' (' . $m->warehouse_code . ')',
                'relation_type' => $servedCount > 1 ? "Gudang Bersama ({$servedCount} Cabang)" : 'Gudang Cabang',
                'is_shared' => $servedCount > 1,
                'is_default_label' => $m->is_default ? 'Ya' : 'Tidak',
                'sku_count' => $st ? (int) $st->sku_count : 0,
                'available_qty' => round((float) ($st->total_available_qty ?? 0), 2),
                'asset_value' => round((float) ($st->total_asset_value ?? 0), 2),
            ];
        })->values()->all();

        // Konsolidasi unik lintas gudang (menghindari penjumlahan ganda untuk gudang bersama)
        $uniqueQty = 0.0;
        $uniqueAssetValue = 0.0;
        foreach ($mappedWhIds as $whId) {
            $st = $stockByWh->get($whId);
            if ($st) {
                $uniqueQty += (float) $st->total_available_qty;
                $uniqueAssetValue += (float) $st->total_asset_value;
            }
        }

        return [
            'title' => 'Stok per Cabang (Relasi Shared Warehouse)',
            'subtitle' => 'Menampilkan gudang terhubung per cabang; total konsolidasi dihitung unik tanpa duplikasi gudang bersama',
            'kpis' => [
                ['label' => 'Total Unit Konsolidasi (Unik)', 'value' => round($uniqueQty, 2), 'format' => 'number'],
                ['label' => 'Nilai Aset Konsolidasi (Unik)', 'value' => round($uniqueAssetValue, 2), 'format' => 'currency'],
                ['label' => 'Gudang Unik Terhubung', 'value' => count($mappedWhIds), 'format' => 'number'],
            ],
            'columns' => [
                ['key' => 'branch_name', 'label' => 'Cabang', 'align' => 'left'],
                ['key' => 'warehouse_name', 'label' => 'Gudang Terhubung', 'align' => 'left'],
                ['key' => 'relation_type', 'label' => 'Jenis Gudang', 'align' => 'left'],
                ['key' => 'is_default_label', 'label' => 'Default Cabang', 'align' => 'center'],
                ['key' => 'sku_count', 'label' => 'Jumlah SKU', 'align' => 'right', 'format' => 'number'],
                ['key' => 'available_qty', 'label' => 'Stok Tersedia', 'align' => 'right', 'format' => 'number'],
                ['key' => 'asset_value', 'label' => 'Nilai Aset (MAC)', 'align' => 'right', 'format' => 'currency'],
            ],
            'rows' => $rows,
        ];
    }

    /**
     * Laporan Transfer Antar Gudang (Workflow Tahap 3A: draft, approved, in_transit, partially_received, completed, cancelled)
     */
    private function inventoryTransfers(
        int $tenantId,
        string $start,
        string $end,
        ?array $warehouseIds,
        string $search,
        string $tenantTz,
        string $appTz
    ): array {
        $q = DB::table('stock_transfers as st')
            ->join('warehouses as ws', 'ws.id', '=', 'st.source_warehouse_id')
            ->join('warehouses as wd', 'wd.id', '=', 'st.destination_warehouse_id')
            ->leftJoin('users as uc', 'uc.id', '=', 'st.created_by_user_id')
            ->leftJoin('users as ua', 'ua.id', '=', 'st.approved_by_user_id')
            ->where('st.tenant_id', $tenantId)
            ->whereBetween('st.transfer_date', [$start, $end]);

        if ($warehouseIds !== null) {
            if (empty($warehouseIds)) {
                $q->whereRaw('1 = 0');
            } else {
                $q->where(function ($sub) use ($warehouseIds) {
                    $sub->whereIn('st.source_warehouse_id', $warehouseIds)
                        ->orWhereIn('st.destination_warehouse_id', $warehouseIds);
                });
            }
        }

        if ($search !== '') {
            $q->where(function ($sub) use ($search) {
                $sub->where('st.transfer_number', 'like', "%{$search}%")
                    ->orWhere('st.status', 'like', "%{$search}%")
                    ->orWhere('ws.name', 'like', "%{$search}%")
                    ->orWhere('wd.name', 'like', "%{$search}%");
            });
        }

        $transfers = $q->orderByDesc('st.id')->limit(250)->get([
            'st.id',
            'st.transfer_number',
            'st.transfer_date',
            'st.status',
            'st.shipped_at',
            'st.completed_at',
            'ws.name as source_warehouse_name',
            'wd.name as destination_warehouse_name',
            DB::raw('COALESCE(uc.name, "-") as creator_name'),
            DB::raw('COALESCE(ua.name, "-") as approver_name'),
        ]);

        $transferIds = $transfers->pluck('id')->all();
        $itemAggs = empty($transferIds) ? collect() : DB::table('stock_transfer_items')
            ->where('tenant_id', $tenantId)
            ->whereIn('stock_transfer_id', $transferIds)
            ->groupBy('stock_transfer_id')
            ->selectRaw('
                stock_transfer_id,
                SUM(requested_qty) as requested_qty,
                SUM(shipped_qty) as shipped_qty,
                SUM(received_qty) as received_qty,
                SUM(GREATEST(0, shipped_qty - received_qty)) as in_transit_qty,
                SUM(shipped_qty * unit_cost) as transfer_value,
                SUM(GREATEST(0, shipped_qty - received_qty) * unit_cost) as in_transit_value
            ')
            ->get()
            ->keyBy('stock_transfer_id');

        $latestReceipts = empty($transferIds) ? collect() : DB::table('stock_transfer_receipts')
            ->where('tenant_id', $tenantId)
            ->whereIn('stock_transfer_id', $transferIds)
            ->groupBy('stock_transfer_id')
            ->selectRaw('stock_transfer_id, MAX(received_date) as last_received_at')
            ->pluck('last_received_at', 'stock_transfer_id');

        $rows = $transfers->map(function ($t) use ($itemAggs, $latestReceipts, $tenantTz, $appTz) {
            $agg = $itemAggs->get($t->id);
            $lastRec = $latestReceipts->get($t->id);

            return [
                'transfer_number' => $t->transfer_number,
                'status' => $t->status,
                'source_warehouse_name' => $t->source_warehouse_name,
                'destination_warehouse_name' => $t->destination_warehouse_name,
                'creator_name' => $t->creator_name,
                'approver_name' => $t->approver_name,
                'shipped_at' => $t->shipped_at ? $this->toTenantDateString($t->shipped_at, $tenantTz, $appTz) : '-',
                'received_at' => $lastRec ? $this->toTenantDateString($lastRec, $tenantTz, $appTz) : ($t->completed_at ? $this->toTenantDateString($t->completed_at, $tenantTz, $appTz) : '-'),
                'requested_qty' => round((float) ($agg->requested_qty ?? 0), 2),
                'shipped_qty' => round((float) ($agg->shipped_qty ?? 0), 2),
                'received_qty' => round((float) ($agg->received_qty ?? 0), 2),
                'in_transit_qty' => round((float) ($agg->in_transit_qty ?? 0), 2),
                'transfer_value' => round((float) ($agg->transfer_value ?? 0), 2),
                'in_transit_value' => round((float) ($agg->in_transit_value ?? 0), 2),
            ];
        })->values()->all();

        return [
            'title' => 'Laporan Transfer Stok & Barang Dalam Perjalanan',
            'subtitle' => 'Monitoring workflow transfer antar gudang (draft, approved, in_transit, partially_received, completed, cancelled)',
            'kpis' => [
                ['label' => 'Total Transfer', 'value' => count($rows), 'format' => 'number'],
                ['label' => 'Qty Dikirim', 'value' => round(array_sum(array_column($rows, 'shipped_qty')), 2), 'format' => 'number'],
                ['label' => 'Qty Diterima', 'value' => round(array_sum(array_column($rows, 'received_qty')), 2), 'format' => 'number'],
                ['label' => 'Qty Dalam Perjalanan', 'value' => round(array_sum(array_column($rows, 'in_transit_qty')), 2), 'format' => 'number'],
                ['label' => 'Nilai Dalam Perjalanan', 'value' => round(array_sum(array_column($rows, 'in_transit_value')), 2), 'format' => 'currency'],
            ],
            'columns' => [
                ['key' => 'transfer_number', 'label' => 'No. Transfer', 'align' => 'left'],
                ['key' => 'status', 'label' => 'Status', 'align' => 'left'],
                ['key' => 'source_warehouse_name', 'label' => 'Gudang Asal', 'align' => 'left'],
                ['key' => 'destination_warehouse_name', 'label' => 'Gudang Tujuan', 'align' => 'left'],
                ['key' => 'creator_name', 'label' => 'Pembuat', 'align' => 'left'],
                ['key' => 'approver_name', 'label' => 'Penyetuju', 'align' => 'left'],
                ['key' => 'shipped_at', 'label' => 'Tgl Kirim', 'align' => 'left'],
                ['key' => 'received_at', 'label' => 'Tgl Terima', 'align' => 'left'],
                ['key' => 'requested_qty', 'label' => 'Diminta', 'align' => 'right', 'format' => 'number'],
                ['key' => 'shipped_qty', 'label' => 'Dikirim', 'align' => 'right', 'format' => 'number'],
                ['key' => 'received_qty', 'label' => 'Diterima', 'align' => 'right', 'format' => 'number'],
                ['key' => 'in_transit_qty', 'label' => 'In-Transit', 'align' => 'right', 'format' => 'number'],
                ['key' => 'transfer_value', 'label' => 'Nilai Transfer', 'align' => 'right', 'format' => 'currency'],
            ],
            'rows' => $rows,
        ];
    }
}
