<?php

namespace App\Modules\Catalog\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Catalog\Application\Services\DataImportExportService;
use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImportExportController extends Controller
{
    public function __construct(
        protected DataImportExportService $service,
        protected TenantEntitlementService $entitlements
    ) {}

    public function template(Request $request, string $entity): StreamedResponse|JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        if (!$this->assertEntityAllowed($tenantId, $entity)) {
            return ApiResponse::error('Akses Ditolak', "Entitas '{$entity}' tidak didukung atau tidak termasuk paket aktif.", 403, 'ERR_IMPORT_ENTITY_FORBIDDEN');
        }

        return $this->service->downloadTemplate($entity);
    }

    public function export(Request $request, string $entity): StreamedResponse|JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        if (!$this->assertEntityAllowed($tenantId, $entity)) {
            return ApiResponse::error('Akses Ditolak', "Entitas '{$entity}' tidak didukung atau tidak termasuk paket aktif.", 403, 'ERR_EXPORT_ENTITY_FORBIDDEN');
        }

        return $this->service->exportCsv($tenantId, $entity, $request->only(['q', 'warehouse_id', 'branch_id']));
    }

    public function preview(Request $request, string $entity): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        if (!$this->assertEntityAllowed($tenantId, $entity)) {
            return ApiResponse::error('Akses Ditolak', "Entitas '{$entity}' tidak didukung atau tidak termasuk paket aktif.", 403, 'ERR_IMPORT_ENTITY_FORBIDDEN');
        }

        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
            'duplicate_mode' => ['sometimes', 'in:skip,update,reject'],
        ]);

        try {
            $result = $this->service->previewImport(
                $tenantId,
                $entity,
                $request->file('file'),
                $validated['duplicate_mode'] ?? 'skip'
            );
        } catch (\RuntimeException $e) {
            return ApiResponse::error('File Tidak Valid', $e->getMessage(), 422, 'ERR_IMPORT_PARSE_FAILED');
        }

        return ApiResponse::success($result, 'Pratinjau import berhasil diproses.');
    }

    public function execute(Request $request, string $entity): JsonResponse
    {
        $user = $request->user();
        $tenantId = $this->resolveTenantId($request);
        if (!$this->assertEntityAllowed($tenantId, $entity)) {
            return ApiResponse::error('Akses Ditolak', "Entitas '{$entity}' tidak didukung atau tidak termasuk paket aktif.", 403, 'ERR_IMPORT_ENTITY_FORBIDDEN');
        }

        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
            'duplicate_mode' => ['sometimes', 'in:skip,update,reject'],
            'warehouse_id' => ['nullable', 'integer'],
        ]);

        $warehouseId = !empty($validated['warehouse_id'])
            ? (int) $validated['warehouse_id']
            : (int) DB::table('warehouses')->where('tenant_id', $tenantId)->where('status', 'active')->orderByDesc('is_default')->value('id');

        if ($warehouseId > 0 && $user && !$user->canAccessWarehouse($warehouseId, null, $tenantId)) {
            return ApiResponse::error('Akses Gudang Ditolak', 'Anda tidak memiliki akses ke gudang yang dipilih.', 403, 'ERR_FORBIDDEN_WAREHOUSE_ACCESS');
        }

        try {
            $summary = $this->service->executeImport(
                $tenantId,
                $entity,
                $request->file('file'),
                $validated['duplicate_mode'] ?? 'skip',
                $user?->id,
                $warehouseId > 0 ? $warehouseId : null
            );
        } catch (\RuntimeException $e) {
            return ApiResponse::error('Gagal Import Data', $e->getMessage(), 422, 'ERR_IMPORT_EXEC_FAILED');
        }

        return ApiResponse::success($summary, 'Proses import data selesai.');
    }

    private function assertEntityAllowed(int $tenantId, string $entity): bool
    {
        if (!in_array($entity, DataImportExportService::SUPPORTED_ENTITIES, true)) {
            return false;
        }

        $featureMap = [
            'products' => 'catalog.products',
            'categories' => 'catalog.products',
            'variants' => 'catalog.products',
            'customers' => 'crm.customers',
            'suppliers' => 'procurement.suppliers',
            'opening_stock' => 'inventory.stock_management',
            'customer_price_lists' => 'catalog.tiered_pricing',
        ];

        $requiredFeature = $featureMap[$entity] ?? null;
        if ($requiredFeature && !$this->entitlements->hasFeature($tenantId, $requiredFeature)) {
            return false;
        }

        return true;
    }

    private function resolveTenantId(Request $request): int
    {
        $tenantId = (int) ($request->user()?->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0) {
            abort(403, 'Tenant aktif tidak teridentifikasi.');
        }
        return $tenantId;
    }
}
