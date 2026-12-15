<?php

namespace App\Core\Tenancy;

use App\Core\Api\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class IdentifyTenant
{
    public function __construct(
        protected TenantResolver $resolver,
        protected TenantContext $context
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $this->resolver->resolve($request, false);

        if (!$tenant) {
            $this->context->reset();
            return ApiResponse::error(
                title: 'Tenant Tidak Teridentifikasi',
                message: 'Request wajib menyertakan identitas tenant yang valid melalui Header X-Tenant-ID atau konteks akun aktif.',
                statusCode: Response::HTTP_BAD_REQUEST,
                errorCode: 'ERR_TENANT_UNRESOLVED'
            );
        }

        $status = strtolower((string) ($tenant->status ?? 'inactive'));
        if (in_array($status, ['suspended', 'inactive'], true)) {
            $this->context->reset();
            return ApiResponse::error(
                title: 'Tenant Ditangguhkan',
                message: 'Akses tenant sedang ditangguhkan atau tidak aktif. Hubungi dukungan KTipen.',
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'ERR_TENANT_SUSPENDED'
            );
        }

        if ($status !== 'active') {
            $this->context->reset();
            return ApiResponse::error(
                title: 'Tenant Belum Siap',
                message: 'Proses inisialisasi tenant belum selesai atau gagal. Silakan selesaikan provisioning terlebih dahulu.',
                statusCode: Response::HTTP_SERVICE_UNAVAILABLE,
                errorCode: 'ERR_TENANT_NOT_READY'
            );
        }

        $user = $request->user('sanctum') ?? $request->user();
        if ($user) {
            $isMember = method_exists($user, 'canAccessTenant')
                ? $user->canAccessTenant((int) $tenant->id)
                : false;

            if (!$isMember) {
                $this->context->reset();
                return ApiResponse::error(
                    title: 'Akses Tenant Ditolak',
                    message: 'Akun Anda tidak memiliki keanggotaan aktif pada tenant ini.',
                    statusCode: Response::HTTP_FORBIDDEN,
                    errorCode: 'ERR_FORBIDDEN_TENANT_ACCESS'
                );
            }

            $this->context->setUser($user);

            // Validasi header X-Branch-ID secara default-deny apabila dikirim
            $requestedBranchId = $request->header('X-Branch-ID') ? (int) $request->header('X-Branch-ID') : 0;
            if ($requestedBranchId > 0) {
                if (method_exists($user, 'canAccessBranch') && !$user->canAccessBranch($requestedBranchId, (int) $tenant->id)) {
                    $this->context->reset();
                    return ApiResponse::error(
                        title: 'Akses Cabang Ditolak',
                        message: 'Akun Anda tidak memiliki izin akses untuk cabang yang diminta.',
                        statusCode: Response::HTTP_FORBIDDEN,
                        errorCode: 'ERR_FORBIDDEN_BRANCH_ACCESS'
                    );
                }

                $branch = DB::connection('operational')->table('branches')
                    ->where('id', $requestedBranchId)
                    ->where('tenant_id', (int) $tenant->id)
                    ->where('status', 'active')
                    ->first();

                if ($branch) {
                    $this->context->setBranch($branch);
                }
            }

            // Validasi header X-Warehouse-ID secara default-deny apabila dikirim
            $requestedWarehouseId = $request->header('X-Warehouse-ID') ? (int) $request->header('X-Warehouse-ID') : 0;
            if ($requestedWarehouseId > 0) {
                if (method_exists($user, 'canAccessWarehouse') && !$user->canAccessWarehouse($requestedWarehouseId, $requestedBranchId ?: null, (int) $tenant->id)) {
                    $this->context->reset();
                    return ApiResponse::error(
                        title: 'Akses Gudang Ditolak',
                        message: 'Akun Anda tidak memiliki izin akses untuk gudang yang diminta.',
                        statusCode: Response::HTTP_FORBIDDEN,
                        errorCode: 'ERR_FORBIDDEN_WAREHOUSE_ACCESS'
                    );
                }
            }
        }

        try {
            return $next($request);
        } finally {
            $this->context->reset();
        }
    }
}
