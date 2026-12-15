<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Modules\Sales\Application\Services\SalesReturnService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SalesReturnController
{
    public function __construct(
        protected SalesReturnService $returnService
    ) {}

    /**
     * Cari Faktur Penjualan untuk Retur
     * GET /api/v2/pos/returns/lookup
     */
    public function lookup(Request $request): JsonResponse
    {
        $user = $request->user();
        $tenantId = $this->resolveTenantId($request);

        $invoice = $request->query('invoice_number');
        if (!$invoice) {
            return ApiResponse::error(
                title: 'Parameter Tidak Valid',
                message: 'Parameter invoice_number wajib diisi.',
                statusCode: Response::HTTP_BAD_REQUEST,
                errorCode: 'INVALID_PARAMETER'
            );
        }

        $saleData = $this->returnService->lookupSaleForReturn($tenantId, $invoice);

        if (!$saleData) {
            return ApiResponse::error(
                title: 'Faktur Tidak Ditemukan',
                message: "Faktur penjualan '{$invoice}' tidak ditemukan.",
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'INVOICE_NOT_FOUND'
            );
        }

        if ($user && !$user->canAccessBranch((int) $saleData['branch_id'], $tenantId)) {
            return ApiResponse::error(
                title: 'Akses Cabang Ditolak',
                message: 'Anda tidak memiliki akses ke cabang transaksi penjualan ini.',
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'ERR_FORBIDDEN_BRANCH_ACCESS'
            );
        }

        return ApiResponse::success($saleData, 'Detail faktur berhasil ditemukan untuk retur.');
    }

    /**
     * Proses Transaksi Retur Penjualan & Pengembalian Dana
     * POST /api/v2/pos/returns
     */
    public function process(Request $request): JsonResponse
    {
        $user = $request->user();
        $tenantId = $this->resolveTenantId($request);

        $validated = $request->validate([
            'sale_id' => ['required', 'integer'],
            'refund_method' => ['required', 'in:cash,bank_transfer,store_credit,original_payment'],
            'reason' => ['required', 'string', 'max:255'],
            'supervisor_pin' => ['sometimes', 'nullable', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sale_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.condition' => ['sometimes', 'in:good,damaged'],
            'items.*.return_reason' => ['nullable', 'string', 'max:255'],
        ]);

        // Tahap 4: branch_id dan warehouse_id retur diambil dari transaksi penjualan asli, bukan payload bebas pengguna
        $payload = array_merge($validated, [
            'tenant_id' => $tenantId,
        ]);

        try {
            $result = $this->returnService->processReturn($payload, $user->id);
        } catch (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e) {
            return ApiResponse::error(
                title: 'Akses Retur Ditolak',
                message: $e->getMessage(),
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'ERR_FORBIDDEN_RETURN_ACCESS'
            );
        }

        return ApiResponse::success($result, 'Retur penjualan dan pengembalian dana berhasil diproses.', Response::HTTP_CREATED);
    }

    /**
     * Riwayat Retur Penjualan
     * GET /api/v2/pos/returns
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $tenantId = $this->resolveTenantId($request);
        $branchId = $request->query('branch_id') ? (int) $request->query('branch_id') : null;

        if ($branchId !== null && $user && !$user->canAccessBranch($branchId, $tenantId)) {
            return ApiResponse::error(
                title: 'Akses Cabang Ditolak',
                message: 'Anda tidak memiliki akses ke cabang yang diminta.',
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'ERR_FORBIDDEN_BRANCH_ACCESS'
            );
        }

        $allowedBranchIds = $user ? $user->accessibleBranchIds($tenantId) : null;
        $returns = $this->returnService->getReturnHistory($tenantId, $branchId, $allowedBranchIds);

        return ApiResponse::success($returns, 'Daftar riwayat retur penjualan.');
    }

    private function resolveTenantId(Request $request): int
    {
        $context = app(\App\Core\Tenancy\TenantContext::class);
        if ($context->hasTenant()) {
            return $context->id();
        }

        $tenantId = (int) ($request->user()?->resolveActiveTenantId() ?? 0);
        if ($tenantId <= 0) {
            abort(400, 'Tenant tidak teridentifikasi.');
        }

        return $tenantId;
    }
}
