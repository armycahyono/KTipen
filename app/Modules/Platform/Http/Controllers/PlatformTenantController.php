<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Platform\Application\Services\PlatformTenantService;
use App\Modules\Platform\Domain\Models\PlatformUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlatformTenantController extends Controller
{
    public function __construct(
        protected PlatformTenantService $tenantService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $perPage = min(100, max(1, (int) $request->query('per_page', 25)));
        $result = $this->tenantService->listTenants(
            $request->query('search'),
            $request->query('status'),
            $perPage
        );

        return ApiResponse::success($result, 'Daftar tenant berhasil diambil.');
    }

    public function show(int $id): JsonResponse
    {
        $detail = $this->tenantService->getTenantDetail($id);

        return ApiResponse::success($detail, 'Detail tenant berhasil diambil.');
    }

    public function activate(Request $request, int $id): JsonResponse
    {
        /** @var PlatformUser $admin */
        $admin = $request->user('platform_sanctum');
        $tenant = $this->tenantService->updateStatus(
            $admin,
            $id,
            'active',
            'TENANT_ACTIVATED',
            $request->input('reason'),
            $request->ip(),
            $request->userAgent()
        );

        return ApiResponse::success($tenant, 'Tenant berhasil diaktifkan.');
    }

    public function suspend(Request $request, int $id): JsonResponse
    {
        /** @var PlatformUser $admin */
        $admin = $request->user('platform_sanctum');
        $tenant = $this->tenantService->updateStatus(
            $admin,
            $id,
            'suspended',
            'TENANT_SUSPENDED',
            $request->input('reason'),
            $request->ip(),
            $request->userAgent()
        );

        return ApiResponse::success($tenant, 'Tenant berhasil ditangguhkan.');
    }

    public function reactivate(Request $request, int $id): JsonResponse
    {
        /** @var PlatformUser $admin */
        $admin = $request->user('platform_sanctum');
        $tenant = $this->tenantService->updateStatus(
            $admin,
            $id,
            'active',
            'TENANT_REACTIVATED',
            $request->input('reason'),
            $request->ip(),
            $request->userAgent()
        );

        return ApiResponse::success($tenant, 'Tenant berhasil dipulihkan.');
    }

    public function auditLogs(Request $request): JsonResponse
    {
        $tenantId = $request->filled('tenant_id') ? (int) $request->query('tenant_id') : null;
        $perPage = min(100, max(1, (int) $request->query('per_page', 30)));
        $logs = $this->tenantService->listAuditLogs($tenantId, $perPage);

        return ApiResponse::success($logs, 'Riwayat audit platform berhasil diambil.');
    }

    public function plans(): JsonResponse
    {
        return ApiResponse::success($this->tenantService->listPlans(), 'Daftar paket langganan berhasil diambil.');
    }

    public function updatePlan(Request $request, int $id): JsonResponse
    {
        /** @var PlatformUser $admin */
        $admin = $request->user('platform_sanctum');
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'price_monthly' => ['nullable', 'numeric', 'min:0'],
            'price_yearly' => ['nullable', 'numeric', 'min:0'],
            'limits' => ['nullable', 'array'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $plan = $this->tenantService->updatePlan($admin, $id, $validated, $request->ip(), $request->userAgent());

        return ApiResponse::success($plan, 'Konfigurasi paket langganan berhasil diperbarui.');
    }
}
