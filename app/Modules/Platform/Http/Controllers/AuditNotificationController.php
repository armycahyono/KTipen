<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Core\Authorization\PermissionService;
use App\Http\Controllers\Controller;
use App\Modules\Platform\Application\Services\AuditTrailService;
use App\Modules\Platform\Application\Services\SystemNotificationService;
use App\Modules\Platform\Domain\Models\ActivityLog;
use App\Modules\Platform\Domain\Models\AuditLog;
use App\Modules\Platform\Domain\Models\SystemNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuditNotificationController extends Controller
{
    public function __construct(
        protected AuditTrailService $auditService,
        protected SystemNotificationService $notifService
    ) {}

    protected function resolveAuthorizedTenantId(Request $request, bool $requireAdminRole = false): int|JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return ApiResponse::error(
                title: 'Tidak Terautentikasi',
                message: 'Silakan login terlebih dahulu.',
                statusCode: Response::HTTP_UNAUTHORIZED,
                errorCode: 'ERR_UNAUTHENTICATED'
            );
        }

        if ($requireAdminRole && !PermissionService::hasAnyRoleForRequest($request, ['owner', 'admin', 'supervisor'])) {
            return ApiResponse::error(
                title: 'Akses Ditolak',
                message: 'Hanya Owner, Admin, atau Super Admin yang berwenang mengakses endpoint ini.',
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'ERR_FORBIDDEN'
            );
        }

        $tenantId = (int) ($user->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0 || !$user->canAccessTenant($tenantId)) {
            return ApiResponse::error(
                title: 'Akses Tenant Ditolak',
                message: 'Tenant tidak teridentifikasi atau Anda tidak memiliki akses.',
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'ERR_FORBIDDEN_TENANT_ACCESS'
            );
        }

        return $tenantId;
    }

    /**
     * Riwayat Audit Trail Mutasi Kritis Data (Append-Only)
     */
    public function getAuditLogs(Request $request): JsonResponse
    {
        $tenantId = $this->resolveAuthorizedTenantId($request, true);
        if ($tenantId instanceof JsonResponse) {
            return $tenantId;
        }

        $query = AuditLog::withoutGlobalScopes()
            ->with(['user'])
            ->where('tenant_id', $tenantId)
            ->latest('created_at');

        if ($request->has('auditable_type')) {
            $query->where('auditable_type', $request->query('auditable_type'));
        }

        if ($request->has('event')) {
            $query->where('event', $request->query('event'));
        }

        return ApiResponse::success($query->paginate(25), 'Riwayat audit trail.');
    }

    /**
     * Riwayat Aktivitas Pengguna (Human-Readable Activity Logs)
     */
    public function getActivityLogs(Request $request): JsonResponse
    {
        $tenantId = $this->resolveAuthorizedTenantId($request, true);
        if ($tenantId instanceof JsonResponse) {
            return $tenantId;
        }

        $query = ActivityLog::withoutGlobalScopes()
            ->with(['user'])
            ->where('tenant_id', $tenantId)
            ->latest('created_at');

        if ($request->has('module')) {
            $query->where('module', $request->query('module'));
        }

        return ApiResponse::success($query->paginate(25), 'Riwayat aktivitas operasional.');
    }

    /**
     * Daftar Notifikasi Pengguna
     */
    public function getNotifications(Request $request): JsonResponse
    {
        $tenantId = $this->resolveAuthorizedTenantId($request, false);
        if ($tenantId instanceof JsonResponse) {
            return $tenantId;
        }

        $user = $request->user();
        $query = SystemNotification::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('user_id', $user->id)
            ->latest('created_at');

        if ($request->has('is_read')) {
            $query->where('is_read', filter_var($request->query('is_read'), FILTER_VALIDATE_BOOLEAN));
        }

        return ApiResponse::success($query->paginate(20), 'Daftar notifikasi pengguna.');
    }

    /**
     * Tandai Notifikasi Dibaca
     */
    public function markNotificationRead(Request $request, int $id): JsonResponse
    {
        $tenantId = $this->resolveAuthorizedTenantId($request, false);
        if ($tenantId instanceof JsonResponse) {
            return $tenantId;
        }

        $user = $request->user();
        $notif = $this->notifService->markAsRead($tenantId, $id, $user->id);

        return ApiResponse::success($notif, 'Notifikasi telah ditandai dibaca.');
    }

}
