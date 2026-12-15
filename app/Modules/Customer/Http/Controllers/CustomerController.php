<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Modules\Customer\Application\Services\CustomerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function __construct(
        protected CustomerService $customerService,
        protected TenantContext $tenantContext
    ) {}

    public function index(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $onlyActive = $request->has('is_active') ? $request->boolean('is_active') : null;
        $perPage = min(100, max(1, (int) $request->query('per_page', 25)));

        $result = $this->customerService->list(
            $tenantId,
            $request->query('search'),
            $onlyActive,
            $perPage
        );

        return ApiResponse::success($result, 'Daftar pelanggan berhasil diambil.');
    }

    public function search(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $keyword = (string) $request->query('q', $request->query('search', ''));
        $limit = min(50, max(1, (int) $request->query('limit', 15)));

        $items = $this->customerService->searchQuick($tenantId, $keyword, $limit);

        return ApiResponse::success($items, 'Pencarian pelanggan berhasil.');
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:150',
            'address' => 'nullable|string|max:500',
            'notes' => 'nullable|string|max:1000',
            'is_active' => 'sometimes|boolean',
        ]);

        $tenantId = (int) $this->tenantContext->getTenantId();
        $customer = $this->customerService->create($tenantId, $validated);

        return ApiResponse::success($customer, 'Pelanggan berhasil ditambahkan.', 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:150',
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:150',
            'address' => 'nullable|string|max:500',
            'notes' => 'nullable|string|max:1000',
            'is_active' => 'sometimes|boolean',
        ]);

        $tenantId = (int) $this->tenantContext->getTenantId();
        $customer = $this->customerService->update($tenantId, $id, $validated);

        return ApiResponse::success($customer, 'Data pelanggan berhasil diperbarui.');
    }

    public function destroy(int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->customerService->delete($tenantId, $id);

        return ApiResponse::success(null, 'Pelanggan berhasil dihapus.');
    }

    public function history(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $perPage = min(100, max(1, (int) $request->query('per_page', 20)));
        $history = $this->customerService->transactionHistory($tenantId, $id, $perPage);

        return ApiResponse::success($history, 'Riwayat transaksi pelanggan berhasil diambil.');
    }

    public function listRecipients(int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $items = $this->customerService->listRecipients($tenantId, $id);

        return ApiResponse::success($items, 'Daftar penerima barang berhasil diambil.');
    }

    public function storeRecipient(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'phone' => 'nullable|string|max:30',
            'address' => 'nullable|string|max:500',
            'notes' => 'nullable|string|max:500',
            'is_default' => 'sometimes|boolean',
        ]);

        $tenantId = (int) $this->tenantContext->getTenantId();
        $recipient = $this->customerService->createRecipient($tenantId, $id, $validated);

        return ApiResponse::success($recipient, 'Penerima barang berhasil ditambahkan.', 201);
    }

    public function updateRecipient(Request $request, int $id, int $recipientId): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:150',
            'phone' => 'nullable|string|max:30',
            'address' => 'nullable|string|max:500',
            'notes' => 'nullable|string|max:500',
            'is_default' => 'sometimes|boolean',
        ]);

        $tenantId = (int) $this->tenantContext->getTenantId();
        $recipient = $this->customerService->updateRecipient($tenantId, $id, $recipientId, $validated);

        return ApiResponse::success($recipient, 'Data penerima barang berhasil diperbarui.');
    }

    public function destroyRecipient(int $id, int $recipientId): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->customerService->deleteRecipient($tenantId, $id, $recipientId);

        return ApiResponse::success(null, 'Penerima barang berhasil dihapus.');
    }
}
