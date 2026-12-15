<?php

namespace App\Core\Authorization;

use App\Core\Api\ApiResponse;
use App\Core\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware pembatasan peran (RBAC) pada tenant aktif.
 */
class EnsureTenantRole
{
    public function handle(Request $request, Closure $next, string ...$allowedRoles): Response
    {
        $user = $request->user();
        if (!$user) {
            return ApiResponse::error(
                title: 'Otentikasi Diperlukan',
                message: 'Sesi login tidak valid.',
                statusCode: Response::HTTP_UNAUTHORIZED,
                errorCode: 'ERR_UNAUTHENTICATED'
            );
        }

        $baseRole = strtolower((string) ($user->role ?? ''));
        if ($baseRole === 'super_admin') {
            return $next($request);
        }

        $normalizedAllowed = array_map(static fn (string $r) => strtolower(trim($r)), $allowedRoles);
        if (empty($normalizedAllowed)) {
            return $next($request);
        }

        $tenantContext = app(TenantContext::class);
        $tenantId = $tenantContext->hasTenant()
            ? $tenantContext->id()
            : (int) ($user->resolveActiveTenantId() ?? 0);

        $effectiveRoles = PermissionService::resolveEffectiveRolesForRequest($request, $tenantId > 0 ? $tenantId : null);

        $effectiveRoles = array_unique(array_filter($effectiveRoles));
        if (count(array_intersect($effectiveRoles, $normalizedAllowed)) === 0) {
            return ApiResponse::error(
                title: 'Akses Ditolak',
                message: 'Peran akun Anda tidak memiliki izin untuk mengakses fitur ini.',
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'ERR_FORBIDDEN_ROLE'
            );
        }

        return $next($request);
    }
}
