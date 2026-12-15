<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Core\Authorization\PermissionService;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Inventory\Domain\Models\Warehouse;
use App\Modules\Reporting\Application\Services\DashboardReportService;
use App\Modules\Reporting\Application\Services\ExpenseReportService;
use App\Modules\Reporting\Application\Services\InventoryReportService;
use App\Modules\Reporting\Application\Services\ProcurementReportService;
use App\Modules\Reporting\Application\Services\ProfitReportService;
use App\Modules\Reporting\Application\Services\ReportFilterHelper;
use App\Modules\Reporting\Application\Services\SalesReportService;
use App\Modules\Reporting\Application\Services\ShiftReportService;
use App\Modules\SaaS\Domain\Models\Branch;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class KtipenReportingController extends Controller
{
    public function __construct(
        protected TenantContext $tenantContext,
        protected ReportFilterHelper $helper,
        protected DashboardReportService $dashboardService,
        protected SalesReportService $salesService,
        protected ProfitReportService $profitService,
        protected InventoryReportService $inventoryService,
        protected ProcurementReportService $procurementService,
        protected ExpenseReportService $expenseService,
        protected ShiftReportService $shiftService
    ) {}

    private function authorizeReport(Request $request, int $tenantId, array $anyPermissions): array
    {
        $user = $request->user('sanctum') ?? $request->user();
        if (!$user instanceof User) {
            abort(401, 'Autentikasi operasional diperlukan.');
        }

        $ctx = app(PermissionService::class)->resolveAccessContext((int) $user->id, $tenantId);
        $allowed = $ctx->isOwner;
        if (!$allowed) {
            foreach ($anyPermissions as $perm) {
                if ($ctx->hasPermission($perm)) {
                    $allowed = true;
                    break;
                }
            }
        }
        if (!$allowed) {
            abort(403, 'Anda tidak memiliki izin untuk mengakses laporan ini.');
        }

        $allowedBranches = $ctx->isOwner
            ? Branch::withoutGlobalScopes()->where('tenant_id', $tenantId)->pluck('id')->map(fn ($id) => (int) $id)->all()
            : DB::connection('operational')->table('user_branch_access')->where('tenant_id', $tenantId)->where('user_id', $user->id)->pluck('branch_id')->map(fn ($id) => (int) $id)->all();

        $allowedWarehouses = $ctx->isOwner
            ? Warehouse::withoutGlobalScopes()->where('tenant_id', $tenantId)->pluck('id')->map(fn ($id) => (int) $id)->all()
            : DB::connection('operational')->table('user_warehouse_access')->where('tenant_id', $tenantId)->where('user_id', $user->id)->pluck('warehouse_id')->map(fn ($id) => (int) $id)->all();

        return [
            'user' => $user,
            'ctx' => $ctx,
            'allowedBranchIds' => $allowedBranches,
            'allowedWarehouseIds' => $allowedWarehouses,
            'canViewProfit' => $ctx->isOwner || $ctx->hasPermission('reports.profit.view') || $ctx->hasPermission('sales.view_cost'),
            'canViewInventoryCost' => $ctx->isOwner || $ctx->hasPermission('reports.inventory_cost.view') || $ctx->hasPermission('inventory.view_cost'),
            'canViewProcurementCost' => $ctx->isOwner || $ctx->hasPermission('procurement.view_cost') || $ctx->hasPermission('procurement.manage'),
            'canExport' => $ctx->isOwner || $ctx->hasPermission('reports.export'),
            'canViewAllShifts' => $ctx->isOwner || $ctx->hasPermission('reports.view') || $ctx->hasPermission('reports.sales.view'),
        ];
    }

    public function dashboard(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeReport($request, $tenantId, ['reports.view', 'reporting.view', 'reports.sales.view']);

        $data = $this->dashboardService->getDashboard(
            tenantId: $tenantId,
            allowedBranchIds: $auth['allowedBranchIds'],
            allowedWarehouseIds: $auth['allowedWarehouseIds'],
            canViewProfit: $auth['canViewProfit'],
            canViewInventoryCost: $auth['canViewInventoryCost'],
            canViewProcurementCost: $auth['canViewProcurementCost'],
            filters: $request->query()
        );

        return ApiResponse::success($data, 'Ringkasan dashboard operasional berhasil diambil.');
    }

    public function sales(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeReport($request, $tenantId, ['reports.sales.view', 'reports.view', 'reporting.view']);

        $data = $this->salesService->getSalesReport($tenantId, $auth['allowedBranchIds'], $request->query());

        return ApiResponse::success($data, 'Laporan penjualan berhasil diambil.');
    }

    public function profit(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeReport($request, $tenantId, ['reports.profit.view']);

        $data = $this->profitService->getProfitReport($tenantId, $auth['allowedBranchIds'], $request->query());

        return ApiResponse::success($data, 'Laporan laba kotor operasional berhasil diambil.');
    }

    public function products(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeReport($request, $tenantId, ['reports.sales.view', 'reports.view', 'reporting.view']);

        $data = $this->salesService->getProductReport(
            tenantId: $tenantId,
            allowedBranchIds: $auth['allowedBranchIds'],
            canViewProfit: $auth['canViewProfit'],
            profitService: $this->profitService,
            filters: $request->query()
        );

        return ApiResponse::success($data, 'Laporan produk terjual berhasil diambil.');
    }

    public function inventory(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeReport($request, $tenantId, ['reports.inventory.view', 'reports.view', 'reporting.view']);

        $data = $this->inventoryService->getInventoryReport(
            tenantId: $tenantId,
            allowedBranchIds: $auth['allowedBranchIds'],
            allowedWarehouseIds: $auth['allowedWarehouseIds'],
            canViewCost: $auth['canViewInventoryCost'],
            filters: $request->query()
        );

        return ApiResponse::success($data, 'Laporan persediaan berhasil diambil.');
    }

    public function inventoryMovements(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeReport($request, $tenantId, ['reports.inventory.view', 'reports.view', 'reporting.view']);

        $data = $this->inventoryService->getInventoryMovements(
            tenantId: $tenantId,
            allowedBranchIds: $auth['allowedBranchIds'],
            allowedWarehouseIds: $auth['allowedWarehouseIds'],
            canViewCost: $auth['canViewInventoryCost'],
            filters: $request->query()
        );

        return ApiResponse::success($data, 'Riwayat mutasi stok berhasil diambil.');
    }

    public function procurement(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeReport($request, $tenantId, ['reports.procurement.view', 'reports.view', 'reporting.view']);

        $data = $this->procurementService->getProcurementReport(
            tenantId: $tenantId,
            allowedBranchIds: $auth['allowedBranchIds'],
            allowedWarehouseIds: $auth['allowedWarehouseIds'],
            canViewCost: $auth['canViewProcurementCost'],
            filters: $request->query()
        );

        return ApiResponse::success($data, 'Laporan pembelian berhasil diambil.');
    }

    public function expenses(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeReport($request, $tenantId, ['reports.expenses.view', 'reports.view', 'reporting.view']);

        $data = $this->expenseService->getExpenseReport($tenantId, $auth['allowedBranchIds'], $request->query());

        return ApiResponse::success($data, 'Laporan pengeluaran berhasil diambil.');
    }

    public function shifts(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeReport($request, $tenantId, ['reports.shifts.view', 'reports.view', 'reporting.view']);

        $restrictUserId = $auth['canViewAllShifts'] ? null : (int) $auth['user']->id;
        $data = $this->shiftService->getShiftReport($tenantId, $auth['allowedBranchIds'], $restrictUserId, $request->query());

        return ApiResponse::success($data, 'Laporan shift kasir berhasil diambil.');
    }

    /**
     * Safe CSV export with identical filters, tenant scope, permission check,
     * max 366-day window, cost masking, and CSV formula-injection protection.
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $type = strtolower(trim((string) $request->query('type', 'sales')));
        if (!in_array($type, ['sales', 'profit', 'products', 'inventory', 'procurement', 'expenses', 'shifts'], true)) {
            abort(422, 'Tipe laporan ekspor tidak valid.');
        }

        // Must have reports.export AND the corresponding domain report permission
        $auth = $this->authorizeReport($request, $tenantId, ['reports.export']);
        $domainPerm = match ($type) {
            'profit' => ['reports.profit.view'],
            'inventory' => ['reports.inventory.view', 'reports.view', 'reporting.view'],
            'procurement' => ['reports.procurement.view', 'reports.view', 'reporting.view'],
            'expenses' => ['reports.expenses.view', 'reports.view', 'reporting.view'],
            'shifts' => ['reports.shifts.view', 'reports.view', 'reporting.view'],
            default => ['reports.sales.view', 'reports.view', 'reporting.view'],
        };
        $this->authorizeReport($request, $tenantId, $domainPerm);

        // Enforce bounded period (max 366 days) to prevent unbounded full-table export
        $filters = array_merge($request->query(), ['per_page' => 100, 'page' => 1]);
        $period = $this->helper->resolvePeriod($filters, 'last_30_days');
        $days = Carbon::parse($period['start_date'])->diffInDays(Carbon::parse($period['end_date']));
        if ($days > 366) {
            abort(422, 'Rentang ekspor maksimal 366 hari.');
        }

        $filename = "ktipen-report-{$type}-{$period['start_date']}-to-{$period['end_date']}.csv";

        return response()->streamDownload(function () use ($type, $tenantId, $auth, $filters) {
            // UTF-8 BOM for Excel Indonesia compatibility
            echo "\xEF\xBB\xBF";

            if ($type === 'sales') {
                $data = $this->salesService->getSalesReport($tenantId, $auth['allowedBranchIds'], $filters);
                echo $this->helper->formatCsvRow(['No. Invoice', 'Tanggal', 'Cabang', 'Kasir', 'Pelanggan', 'Subtotal', 'Diskon', 'Grand Total', 'Status']);
                foreach ($data['transactions']['items'] as $row) {
                    echo $this->helper->formatCsvRow([
                        $row['invoice_number'], $row['sale_date'], $row['branch_name'],
                        $row['cashier_name'], $row['customer_name'], $row['subtotal'],
                        $row['discount_amount'], $row['grand_total'], $row['status'],
                    ]);
                }
            } elseif ($type === 'profit') {
                $data = $this->profitService->getProfitReport($tenantId, $auth['allowedBranchIds'], $filters);
                echo $this->helper->formatCsvRow(['Produk', 'SKU', 'Kategori', 'Qty Bersih', 'Penjualan Bersih', 'HPP', 'Laba Kotor', 'Margin (%)']);
                foreach ($data['by_product'] as $row) {
                    echo $this->helper->formatCsvRow([
                        $row['product_name'], $row['sku'], $row['category_name'],
                        $row['net_quantity'], $row['net_sales'], $row['cogs'],
                        $row['gross_profit'], $row['margin_percent'],
                    ]);
                }
            } elseif ($type === 'products') {
                $data = $this->salesService->getProductReport($tenantId, $auth['allowedBranchIds'], $auth['canViewProfit'], $this->profitService, $filters);
                $header = $auth['canViewProfit']
                    ? ['Produk', 'SKU', 'Kategori', 'Qty Bersih', 'Penjualan Bersih', 'HPP', 'Laba Kotor']
                    : ['Produk', 'SKU', 'Kategori', 'Qty Bersih', 'Penjualan Bersih'];
                echo $this->helper->formatCsvRow($header);
                foreach ($data['top_products'] as $row) {
                    $cells = [$row['product_name'], $row['sku'], $row['category_name'], $row['net_quantity'], $row['net_sales']];
                    if ($auth['canViewProfit']) {
                        $cells[] = $row['cogs'];
                        $cells[] = $row['gross_profit'];
                    }
                    echo $this->helper->formatCsvRow($cells);
                }
            } elseif ($type === 'inventory') {
                $data = $this->inventoryService->getInventoryReport($tenantId, $auth['allowedBranchIds'], $auth['allowedWarehouseIds'], $auth['canViewInventoryCost'], $filters);
                $header = $auth['canViewInventoryCost']
                    ? ['Gudang', 'Produk', 'SKU', 'Stok', 'Min Stok', 'Status', 'MAC', 'Nilai Persediaan']
                    : ['Gudang', 'Produk', 'SKU', 'Stok', 'Min Stok', 'Status'];
                echo $this->helper->formatCsvRow($header);
                foreach ($data['items']['items'] as $row) {
                    $cells = [$row['warehouse_name'], $row['product_name'], $row['sku'], $row['on_hand_qty'], $row['min_stock_qty'], $row['stock_status']];
                    if ($auth['canViewInventoryCost']) {
                        $cells[] = $row['average_unit_cost'];
                        $cells[] = $row['total_inventory_value'];
                    }
                    echo $this->helper->formatCsvRow($cells);
                }
            } elseif ($type === 'procurement') {
                $data = $this->procurementService->getProcurementReport($tenantId, $auth['allowedBranchIds'], $auth['allowedWarehouseIds'], $auth['canViewProcurementCost'], $filters);
                $header = $auth['canViewProcurementCost']
                    ? ['No. Pembelian', 'Tanggal', 'Supplier', 'Gudang', 'Status', 'Pembayaran', 'Total', 'Terbayar', 'Sisa']
                    : ['No. Pembelian', 'Tanggal', 'Supplier', 'Gudang', 'Status', 'Pembayaran'];
                echo $this->helper->formatCsvRow($header);
                foreach ($data['purchases']['items'] as $row) {
                    $cells = [$row['po_number'], $row['po_date'], $row['supplier_name'], $row['warehouse_name'], $row['status'], $row['payment_status']];
                    if ($auth['canViewProcurementCost']) {
                        $cells[] = $row['total_amount'];
                        $cells[] = $row['paid_amount'];
                        $cells[] = $row['outstanding_amount'];
                    }
                    echo $this->helper->formatCsvRow($cells);
                }
            } elseif ($type === 'expenses') {
                $data = $this->expenseService->getExpenseReport($tenantId, $auth['allowedBranchIds'], $filters);
                echo $this->helper->formatCsvRow(['No. Pengeluaran', 'Tanggal', 'Kategori', 'Cabang', 'Penerima', 'Deskripsi', 'Nominal']);
                foreach ($data['expenses']['items'] as $row) {
                    echo $this->helper->formatCsvRow([
                        $row['expense_number'], $row['expense_date'], $row['category_name'],
                        $row['branch_name'], $row['recipient'] ?? '', $row['description'], $row['amount'],
                    ]);
                }
            } elseif ($type === 'shifts') {
                $restrictUserId = $auth['canViewAllShifts'] ? null : (int) $auth['user']->id;
                $data = $this->shiftService->getShiftReport($tenantId, $auth['allowedBranchIds'], $restrictUserId, $filters);
                echo $this->helper->formatCsvRow(['No. Shift', 'Cabang', 'Kasir', 'Buka', 'Tutup', 'Modal Awal', 'Tunai', 'Non-Tunai', 'Kas Diharapkan', 'Kas Aktual', 'Selisih', 'Status']);
                foreach ($data['shifts']['items'] as $row) {
                    echo $this->helper->formatCsvRow([
                        $row['shift_number'], $row['branch_name'], $row['cashier_name'],
                        $row['opened_at'], $row['closed_at'] ?? '', $row['opening_cash'],
                        $row['cash_sales_total'], $row['non_cash_sales_total'],
                        $row['expected_cash'], $row['actual_cash'] ?? '', $row['cash_difference'] ?? '', $row['status'],
                    ]);
                }
            }
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
