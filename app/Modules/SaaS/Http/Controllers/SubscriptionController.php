<?php

namespace App\Modules\SaaS\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Modules\SaaS\Application\Services\SubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubscriptionController extends Controller
{
    public function __construct(
        protected SubscriptionService $subscriptionService,
        protected TenantContext $tenantContext
    ) {}

    public function plans(): JsonResponse
    {
        return ApiResponse::success(
            $this->subscriptionService->listAvailablePlans(),
            'Daftar paket langganan KTipen berhasil diambil.'
        );
    }

    public function showPlan(string $code): JsonResponse
    {
        return ApiResponse::success(
            $this->subscriptionService->getPlanByCode($code),
            'Detail paket langganan berhasil diambil.'
        );
    }

    public function current(): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();

        return ApiResponse::success(
            $this->subscriptionService->getTenantSubscriptionSummary($tenantId),
            'Status langganan aktif tenant berhasil diambil.'
        );
    }

    public function checkCapacity(Request $request, string $resource): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();

        return ApiResponse::success(
            $this->subscriptionService->checkCapacity($tenantId, $resource),
            'Pemeriksaan kapasitas paket selesai.'
        );
    }
}
