<?php

namespace App\Modules\SaaS\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Models\User;
use App\Modules\SaaS\Application\Services\ExperienceConfigurationService;
use App\Modules\SaaS\Application\Services\TenantAuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class TenantExperienceController
{
    public function __construct(
        protected ExperienceConfigurationService $experienceService
    ) {
    }

    protected function resolveTenantId(Request $request): int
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

    protected function resolveValidatedBranchId(Request $request, int $tenantId): ?int
    {
        $header = $request->header('X-Branch-ID');
        if ($header === null || trim((string) $header) === '') {
            return null;
        }

        if (!ctype_digit(trim((string) $header))) {
            abort(403, 'Cabang yang diminta tidak valid.');
        }

        $branchId = (int) $header;
        if ($branchId <= 0) {
            abort(403, 'Cabang yang diminta tidak valid.');
        }

        $user = $request->user();
        if ($user instanceof User && !$user->canAccessBranch($branchId, $tenantId)) {
            abort(403, 'Anda tidak memiliki hak akses pada cabang yang diminta.');
        }

        $branchExists = DB::table('branches')
            ->where('id', $branchId)
            ->where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->exists();

        if (!$branchExists) {
            abort(403, 'Cabang yang diminta tidak valid atau tidak aktif pada tenant ini.');
        }

        return $branchId;
    }

    /**
     * GET /api/v1/experience/configuration (dan /api/v2/experience/configuration)
     */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return ApiResponse::error(
                title: 'Tidak Terautentikasi',
                message: 'Silakan login terlebih dahulu.',
                statusCode: Response::HTTP_UNAUTHORIZED
            );
        }

        $tenantId = $this->resolveTenantId($request);
        $branchId = $this->resolveValidatedBranchId($request, $tenantId);

        $config = $this->experienceService->buildConfiguration($tenantId, $user, $branchId);

        return ApiResponse::success($config, 'Konfigurasi pengalaman aplikasi berhasil dimuat.');
    }

    /**
     * PUT /api/v1/experience/settings (dan /api/v2/experience/settings)
     */
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return ApiResponse::error(
                title: 'Tidak Terautentikasi',
                message: 'Silakan login terlebih dahulu.',
                statusCode: Response::HTTP_UNAUTHORIZED
            );
        }

        $tenantId = $this->resolveTenantId($request);
        $branchId = $this->resolveValidatedBranchId($request, $tenantId);

        if (!$this->experienceService->canManageExperienceSettings($user, $tenantId)) {
            return ApiResponse::error(
                title: 'Akses Ditolak',
                message: 'Hanya Pemilik Toko (Owner) atau Admin tingkat tenant yang berhak mengubah Mode Pengalaman Aplikasi.',
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'ERR_EXPERIENCE_ADMIN_ONLY'
            );
        }

        $validated = $request->validate([
            'experience_mode' => ['required_without:business_type', 'nullable', 'string', Rule::in(ExperienceConfigurationService::VALID_MODES)],
            'business_type' => ['required_without:experience_mode', 'nullable', 'string', Rule::in(ExperienceConfigurationService::VALID_BUSINESS_TYPES)],
        ]);

        if (!empty($validated['experience_mode'])) {
            if (!$this->experienceService->isModeAllowedForTenant($tenantId, $validated['experience_mode'])) {
                return ApiResponse::error(
                    title: 'Paket Perlu Upgrade',
                    message: 'Mode pengalaman yang dipilih memerlukan paket langganan yang lebih tinggi.',
                    statusCode: Response::HTTP_FORBIDDEN,
                    errorCode: 'ERR_EXPERIENCE_PLAN_UPGRADE_REQUIRED'
                );
            }

            $result = $this->experienceService->updateTenantMode(
                tenantId: $tenantId,
                mode: $validated['experience_mode'],
                updatedBy: $user->id
            );

            if ($result['changed']) {
                TenantAuditLogger::logInternal(
                    request: $request,
                    tenantId: $tenantId,
                    module: 'saas',
                    action: 'EXPERIENCE_MODE_UPDATED',
                    description: sprintf(
                        'Mode pengalaman aplikasi diubah dari %s menjadi %s',
                        strtoupper($result['previous_mode']),
                        strtoupper($result['experience_mode'])
                    ),
                    severity: 'important',
                    subjectType: 'tenant_settings',
                    subjectId: $tenantId,
                    oldValues: ['experience_mode' => $result['previous_mode']],
                    newValues: ['experience_mode' => $result['experience_mode']],
                    branchId: $branchId
                );
            }
        }

        if (!empty($validated['business_type'])) {
            $btResult = $this->experienceService->updateTenantBusinessType(
                tenantId: $tenantId,
                businessType: $validated['business_type'],
                updatedBy: $user->id
            );

            if ($btResult['changed']) {
                TenantAuditLogger::logInternal(
                    request: $request,
                    tenantId: $tenantId,
                    module: 'saas',
                    action: 'BUSINESS_TYPE_UPDATED',
                    description: sprintf(
                        'Jenis usaha toko diubah dari %s menjadi %s',
                        strtoupper($btResult['previous_business_type']),
                        strtoupper($btResult['business_type'])
                    ),
                    severity: 'important',
                    subjectType: 'tenant_settings',
                    subjectId: $tenantId,
                    oldValues: ['business_type' => $btResult['previous_business_type']],
                    newValues: ['business_type' => $btResult['business_type']],
                    branchId: $branchId
                );
            }
        }

        $config = $this->experienceService->buildConfiguration($tenantId, $user, $branchId);

        return ApiResponse::success($config, 'Pengaturan tampilan dan jenis usaha berhasil diperbarui.');
    }

    /**
     * PUT /api/v2/experience/preferences
     * Menyimpan preferensi pribadi pengguna pada tenant aktif (tanpa mengubah Experience Mode, role, atau entitlement tenant).
     */
    public function updatePreferences(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return ApiResponse::error(
                title: 'Tidak Terautentikasi',
                message: 'Silakan login terlebih dahulu.',
                statusCode: Response::HTTP_UNAUTHORIZED
            );
        }

        $tenantId = $this->resolveTenantId($request);
        $branchId = $this->resolveValidatedBranchId($request, $tenantId);

        $validated = $request->validate([
            'favorite_menus' => ['sometimes', 'array', 'max:30'],
            'favorite_menus.*' => ['string', 'max:50'],
            'menu_order' => ['sometimes', 'array', 'max:30'],
            'menu_order.*' => ['string', 'max:50'],
            'hidden_dashboard_widgets' => ['sometimes', 'array', 'max:20'],
            'hidden_dashboard_widgets.*' => ['string', 'max:50'],
            'dashboard_widget_order' => ['sometimes', 'array', 'max:20'],
            'dashboard_widget_order.*' => ['string', 'max:50'],
            'theme' => ['sometimes', 'string', Rule::in(['light', 'dark'])],
            'font_scale' => ['sometimes', 'string', Rule::in(['sm', 'base', 'lg'])],
            'ui_density' => ['sometimes', 'string', Rule::in(['comfortable', 'compact'])],
            'default_tab' => ['sometimes', 'nullable', 'string', 'max:50'],
            'show_product_photos' => ['sometimes', 'boolean'],
            'catalog_view_mode' => ['sometimes', 'string', Rule::in(['card', 'list'])],
            'sidebar_collapsed' => ['sometimes', 'boolean'],
        ]);

        $config = $this->experienceService->updateUserPreferences($tenantId, $user, $validated, $branchId);

        return ApiResponse::success($config, 'Preferensi pribadi berhasil disimpan.');
    }

    /**
     * DELETE /api/v2/experience/preferences
     * Mengembalikan preferensi pribadi pengguna ke pengaturan awal.
     */
    public function resetPreferences(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return ApiResponse::error(
                title: 'Tidak Terautentikasi',
                message: 'Silakan login terlebih dahulu.',
                statusCode: Response::HTTP_UNAUTHORIZED
            );
        }

        $tenantId = $this->resolveTenantId($request);
        $branchId = $this->resolveValidatedBranchId($request, $tenantId);

        $config = $this->experienceService->resetUserPreferences($tenantId, $user, $branchId);

        return ApiResponse::success($config, 'Preferensi pribadi berhasil dikembalikan ke pengaturan awal.');
    }
}
