<?php

namespace App\Core\Authorization;

use App\Core\Api\ApiResponse;
use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantFeature
{
    public function __construct(
        protected TenantEntitlementService $entitlementService
    ) {
    }

    public function handle(Request $request, Closure $next, string ...$featureKeys): Response
    {
        $user = $request->user();
        $tenantId = (int) ($request->attributes->get('tenant_id') ?? $user?->resolveActiveTenantId() ?? 0);

        if ($tenantId <= 0) {
            return ApiResponse::error(
                title: 'Tenant Tidak Teridentifikasi',
                message: 'Konteks toko aktif tidak ditemukan untuk permintaan ini.',
                statusCode: Response::HTTP_BAD_REQUEST,
                errorCode: 'ERR_TENANT_UNRESOLVED'
            );
        }

        if (empty($featureKeys)) {
            return $next($request);
        }

        $details = $this->entitlementService->getEntitlementDetails($tenantId);
        if (($details['lifecycle_state'] ?? '') === 'suspended') {
            return ApiResponse::error(
                title: 'Masa Aktif Fitur Berakhir',
                message: 'Masa berlaku langganan toko Anda telah berakhir. Silakan perpanjang untuk melanjutkan akses.',
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'FEATURE_EXPIRED',
                errors: ['feature_keys' => $featureKeys]
            );
        }

        $featuresMap = $details['features'] ?? [];

        foreach ($featureKeys as $key) {
            if (!empty($featuresMap[$key]['enabled'])) {
                return $next($request);
            }
        }

        $primaryKey = $featureKeys[0];
        $meta = $featuresMap[$primaryKey] ?? null;
        $blockedReason = $meta['blocked_reason'] ?? null;

        if (in_array($blockedReason, ['future_feature', 'inactive_feature'], true) || $meta === null) {
            return ApiResponse::error(
                title: 'Fitur Belum Tersedia',
                message: 'Fitur ini belum diaktifkan pada sistem.',
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'FEATURE_NOT_IMPLEMENTED',
                errors: ['feature_keys' => $featureKeys]
            );
        }

        $hasExpiredAddon = DB::table('tenant_addons as ta')
            ->join('addon_entitlements as ae', 'ae.addon_product_id', '=', 'ta.addon_product_id')
            ->join('features as f', 'f.id', '=', 'ae.feature_id')
            ->where('ta.tenant_id', $tenantId)
            ->whereIn('f.feature_key', $featureKeys)
            ->where(function ($q) {
                $q->where('ta.status', 'expired')
                    ->orWhere(function ($q2) {
                        $q2->where('ta.status', 'active')
                            ->whereNotNull('ta.expires_at')
                            ->where('ta.expires_at', '<', now());
                    });
            })
            ->exists();

        if (($details['lifecycle_state'] ?? '') === 'suspended' || $hasExpiredAddon) {
            return ApiResponse::error(
                title: 'Masa Aktif Fitur Berakhir',
                message: 'Masa berlaku langganan atau add-on untuk fitur ini telah berakhir. Silakan perpanjang untuk melanjutkan akses.',
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'FEATURE_EXPIRED',
                errors: ['feature_keys' => $featureKeys]
            );
        }

        return ApiResponse::error(
            title: 'Fitur Tidak Termasuk dalam Paket',
            message: 'Paket langganan atau add-on toko Anda saat ini belum mencakup akses ke fitur ini.',
            statusCode: Response::HTTP_FORBIDDEN,
            errorCode: 'FEATURE_NOT_AVAILABLE',
            errors: ['feature_keys' => $featureKeys]
        );
    }
}
