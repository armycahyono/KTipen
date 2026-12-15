<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use Illuminate\Http\Exceptions\HttpResponseException;
use App\Http\Controllers\Controller;
use App\Modules\Reporting\Application\Services\AnalyticsAggregationService;
use App\Modules\Reporting\Application\Services\ReportStreamingExporterService;
use App\Modules\Reporting\Domain\Models\AnalyticsDailyProduct;
use App\Modules\Reporting\Domain\Models\AnalyticsDailySales;
use App\Modules\Reporting\Domain\Models\ReportExport;
use App\Modules\Reporting\Domain\Models\ReportSchedule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnalyticsDashboardController extends Controller
{
    public function __construct(
        protected AnalyticsAggregationService $analyticsService,
        protected ReportStreamingExporterService $exporterService
    ) {}

    /**
     * Ringkasan Dashboard Eksekutif Bisnis (Executive KPI Dashboard)
     */
    public function getDashboard(Request $request): JsonResponse
    {
        $user = $request->user();
        $tenantId = $this->resolveTenantId($request);
        $date = $request->query('date');
        $period = (string) $request->query('period', 'today');
        $scope = $this->resolveBranchScope($request, $tenantId, $request->query('branch_id'));
        $allowedWarehouseIds = $user instanceof \App\Models\User
            ? $user->accessibleWarehouseIds($tenantId, $scope['branch_id'])
            : null;

        $dashboard = $this->analyticsService->getExecutiveDashboard(
            tenantId: $tenantId,
            branchId: $scope['branch_id'],
            targetDate: $date,
            period: $period,
            allowedBranchIds: $scope['allowed_branch_ids'],
            allowedWarehouseIds: $allowedWarehouseIds
        );

        return ApiResponse::success($dashboard, 'Data ringkasan eksekutif dashboard berhasil dimuat.');
    }

    /**
     * Laporan Agregat Penjualan Harian
     */
    public function getDailySales(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $scope = $this->resolveBranchScope($request, $tenantId, $request->query('branch_id'));
        $query = AnalyticsDailySales::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->latest('date');

        if ($scope['branch_id'] !== null) {
            $query->where('branch_id', $scope['branch_id']);
        } elseif ($scope['allowed_branch_ids'] !== null) {
            $query->whereIn('branch_id', $scope['allowed_branch_ids']);
        }

        return ApiResponse::success($query->paginate(30), 'Data analitik penjualan harian.');
    }

    /**
     * Laporan Agregat Kinerja Produk
     */
    public function getDailyProducts(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $scope = $this->resolveBranchScope($request, $tenantId, $request->query('branch_id'));
        $query = AnalyticsDailyProduct::withoutGlobalScopes()
            ->with(['variant.product'])
            ->where('tenant_id', $tenantId)
            ->latest('date');

        if ($scope['branch_id'] !== null) {
            $query->where('branch_id', $scope['branch_id']);
        } elseif ($scope['allowed_branch_ids'] !== null) {
            $query->whereIn('branch_id', $scope['allowed_branch_ids']);
        }

        return ApiResponse::success($query->paginate(30), 'Data analitik produk harian.');
    }

    /**
     * Pemicu Manual Refresh Agregasi Analitik
     */
    public function triggerAggregation(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $date = $request->input('date', now()->toDateString());
        $branchId = $this->resolveOptionalBranchId($request, $tenantId, $request->input('branch_id'));

        $sales = $this->analyticsService->aggregateDailySales($tenantId, $date, $branchId);
        $products = $this->analyticsService->aggregateDailyProducts($tenantId, $date, $branchId);

        return ApiResponse::success([
            'sales_aggregated' => count($sales),
            'products_aggregated' => count($products),
            'date' => $date,
        ], 'Agregasi analitik berhasil diperbarui.');
    }

    /**
     * Mengalirkan Ekspor Data Laporan Skala Besar (CSV/Excel Streaming)
     * GET /api/v2/reporting/export/stream
     */
    public function streamExport(Request $request): StreamedResponse
    {
        $user = $request->user();
        $tenantId = $this->resolveTenantId($request);
        $scope = $this->resolveBranchScope($request, $tenantId, $request->query('branch_id'));
        $type = (string) $request->query('type', 'sales');
        $normalizedType = strtolower($type);
        $entitlements = app(TenantEntitlementService::class);
        if (str_starts_with($normalizedType, 'inventory') && !$entitlements->hasFeature($tenantId, 'reporting.inventory_reports')) {
            throw new HttpResponseException(ApiResponse::error(
                title: 'Fitur Laporan Inventaris Tidak Tersedia',
                message: 'Paket langganan atau add-on toko Anda belum mencakup ekspor laporan inventaris.',
                statusCode: 403,
                errorCode: 'FEATURE_NOT_AVAILABLE',
                errors: ['feature_keys' => ['reporting.inventory_reports']]
            ));
        }
        if ($normalizedType === 'executive_summary' && !$entitlements->hasFeature($tenantId, 'reporting.executive_bi')) {
            throw new HttpResponseException(ApiResponse::error(
                title: 'Fitur Executive BI Tidak Tersedia',
                message: 'Paket langganan atau add-on toko Anda belum mencakup ekspor ringkasan eksekutif.',
                statusCode: 403,
                errorCode: 'FEATURE_NOT_AVAILABLE',
                errors: ['feature_keys' => ['reporting.executive_bi']]
            ));
        }

        $allowedWarehouseIds = $user instanceof \App\Models\User
            ? $user->accessibleWarehouseIds($tenantId, $scope['branch_id'])
            : null;

        $rawWarehouse = $request->query('warehouse_id');
        if ($rawWarehouse !== null && $rawWarehouse !== '' && $rawWarehouse !== 'all') {
            $whId = (int) $rawWarehouse;
            if ($whId <= 0 || ($user instanceof \App\Models\User && !$user->canAccessWarehouse($whId, $scope['branch_id'], $tenantId))) {
                abort(403, 'Akun Anda tidak memiliki akses ke gudang yang diminta.');
            }
            $allowedWarehouseIds = [$whId];
        }

        $filters = [
            'start_date' => $request->query('start_date'),
            'end_date' => $request->query('end_date'),
            'branch_id' => $scope['branch_id'],
            'allowed_branch_ids' => $scope['allowed_branch_ids'],
            'allowed_warehouse_ids' => $allowedWarehouseIds,
        ];

        return $this->exporterService->streamExport(
            tenantId: $tenantId,
            reportType: $type,
            filters: $filters,
            userId: $user?->id
        );
    }

    /**
     * Riwayat File Ekspor Laporan
     * GET /api/v2/reporting/export/history
     */
    public function exportHistory(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);

        $exports = ReportExport::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->latest('id')
            ->paginate(20);

        return ApiResponse::success($exports, 'Daftar riwayat ekspor laporan.');
    }

    private function resolveTenantId(Request $request): int
    {
        $user = $request->user();
        $tenantId = (int) ($user?->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0) {
            abort(400, 'Tenant tidak teridentifikasi.');
        }
        if ($user && !$user->canAccessTenant($tenantId)) {
            abort(403, 'Akun Anda tidak memiliki akses ke tenant ini.');
        }
        return $tenantId;
    }

    /**
     * Resolusi cakupan cabang untuk analitik & laporan:
     * - User tanpa pembatasan (owner/super_admin/tanpa entri user_branch_access) boleh melihat semua cabang bila parameter kosong/'all'.
     * - User branch-scoped WAJIB terbatasi pada cabang miliknya meskipun parameter branch_id kosong atau 'all'.
     *
     * @return array{branch_id: int|null, allowed_branch_ids: array<int, int>|null}
     */
    private function resolveBranchScope(Request $request, int $tenantId, mixed $rawBranch): array
    {
        $user = $request->user();

        if ($rawBranch !== null && $rawBranch !== '' && $rawBranch !== 'all') {
            $branchId = (int) $rawBranch;
            if ($branchId > 0) {
                if ($user && !$user->canAccessBranch($branchId, $tenantId)) {
                    abort(403, 'Akun Anda tidak memiliki akses ke laporan cabang ini.');
                }

                return [
                    'branch_id' => $branchId,
                    'allowed_branch_ids' => [$branchId],
                ];
            }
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

    private function resolveOptionalBranchId(Request $request, int $tenantId, mixed $rawBranch): ?int
    {
        return $this->resolveBranchScope($request, $tenantId, $rawBranch)['branch_id'];
    }

    /**
     * Daftar Jadwal Laporan Otomatis (Schedules)
     * GET /api/v2/reporting/schedules
     */
    public function getSchedules(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);

        $schedules = ReportSchedule::withoutGlobalScopes()
            ->with(['definition.category', 'subscriptions.user'])
            ->where('tenant_id', $tenantId)
            ->get();

        return ApiResponse::success($schedules, 'Daftar jadwal laporan otomatis.');
    }
}
