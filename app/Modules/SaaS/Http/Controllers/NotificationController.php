<?php

namespace App\Modules\SaaS\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Modules\SaaS\Application\Services\NotificationFeedService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController
{
    public function __construct(private readonly NotificationFeedService $feedService)
    {
    }

    /**
     * GET /api/v2/saas/notifications
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $tenantId = (int) ($user?->resolveActiveTenantId() ?? 0);
        if (!$user || $tenantId <= 0) {
            return ApiResponse::error('Tenant Tidak Teridentifikasi', 'Sesi tenant tidak valid.', 400, 'ERR_TENANT_REQUIRED');
        }

        $branchId = $request->filled('branch_id') ? (int) $request->input('branch_id') : null;
        $data = $this->feedService->getFeed($user, $tenantId, $branchId);

        return ApiResponse::success($data, 'Daftar notifikasi operasional.');
    }

    /**
     * POST /api/v2/saas/notifications/read
     */
    public function markRead(Request $request): JsonResponse
    {
        $user = $request->user();
        $tenantId = (int) ($user?->resolveActiveTenantId() ?? 0);
        if (!$user || $tenantId <= 0) {
            return ApiResponse::error('Tenant Tidak Teridentifikasi', 'Sesi tenant tidak valid.', 400, 'ERR_TENANT_REQUIRED');
        }

        $validated = $request->validate([
            'notification_key' => ['required', 'string', 'max:120'],
        ]);

        $this->feedService->markAsRead($tenantId, (int) $user->id, [$validated['notification_key']]);

        return ApiResponse::success(null, 'Notifikasi ditandai sudah dibaca.');
    }

    /**
     * POST /api/v2/saas/notifications/read-all
     */
    public function markAllRead(Request $request): JsonResponse
    {
        $user = $request->user();
        $tenantId = (int) ($user?->resolveActiveTenantId() ?? 0);
        if (!$user || $tenantId <= 0) {
            return ApiResponse::error('Tenant Tidak Teridentifikasi', 'Sesi tenant tidak valid.', 400, 'ERR_TENANT_REQUIRED');
        }

        $validated = $request->validate([
            'notification_keys' => ['sometimes', 'array'],
            'notification_keys.*' => ['string', 'max:120'],
        ]);

        $keys = $validated['notification_keys'] ?? [];
        if (empty($keys)) {
            $feed = $this->feedService->getFeed($user, $tenantId);
            $keys = array_map(static fn ($n) => $n['id'], $feed['notifications']);
        }

        $this->feedService->markAsRead($tenantId, (int) $user->id, $keys);

        return ApiResponse::success(null, 'Semua notifikasi ditandai sudah dibaca.');
    }
}
