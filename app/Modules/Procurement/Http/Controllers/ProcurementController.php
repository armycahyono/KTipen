<?php

namespace App\Modules\Procurement\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Modules\Procurement\Application\Services\GoodsReceiptService;
use App\Modules\Procurement\Application\Services\PurchaseOrderService;
use App\Modules\Procurement\Domain\Models\GoodsReceipt;
use App\Modules\Procurement\Domain\Models\PurchaseOrder;
use App\Modules\Procurement\Domain\Models\Supplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class ProcurementController
{
    public function __construct(
        protected PurchaseOrderService $poService,
        protected GoodsReceiptService $grService
    ) {}

    /**
     * Daftar rekanan supplier
     * GET /api/v2/procurement/suppliers
     */
    public function suppliers(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $search = $request->query('q');

        $query = Supplier::withoutGlobalScopes()
            ->where('tenant_id', $tenantId);

        if (!$request->boolean('include_inactive')) {
            $query->where('is_active', true);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        $suppliers = $query->paginate(20);

        return ApiResponse::success($suppliers, 'Daftar pemasok/supplier.');
    }

    /**
     * Daftarkan supplier baru
     * POST /api/v2/procurement/suppliers
     */
    public function storeSupplier(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'company_name' => ['nullable', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:50'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:100'],
            'address' => ['nullable', 'string'],
            'payment_terms_days' => ['nullable', 'integer', 'min:0'],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
        ]);

        $tenantId = $this->resolveTenantId($request);
        $code = $validated['code'] ?? ('SUPP-' . strtoupper(Str::random(6)));

        $supplier = Supplier::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'code' => $code,
            'name' => $validated['name'],
            'company_name' => $validated['company_name'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'address' => $validated['address'] ?? null,
            'payment_terms_days' => $validated['payment_terms_days'] ?? 0,
            'credit_limit' => $validated['credit_limit'] ?? 0,
            'is_active' => true,
        ]);

        return ApiResponse::success($supplier, 'Supplier berhasil didaftarkan.', Response::HTTP_CREATED);
    }

    private function hasSupplierTransactions(int $tenantId, int $supplierId): bool
    {
        $tables = [
            'purchase_orders',
            'goods_receipts',
        ];

        foreach ($tables as $table) {
            if (Schema::hasTable($table) && DB::table($table)->where('tenant_id', $tenantId)->where('supplier_id', $supplierId)->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Detail & riwayat transaksi supplier
     * GET /api/v2/procurement/suppliers/{id}
     */
    public function showSupplier(Request $request, int $id): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);

        $supplier = Supplier::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->firstOrFail();

        $orders = PurchaseOrder::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('supplier_id', $id)
            ->orderByDesc('id')
            ->limit(15)
            ->get(['id', 'po_number', 'po_date', 'total_amount', 'status']);

        $totalOrders = PurchaseOrder::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('supplier_id', $id)
            ->count();

        $totalOrderedAmount = (float) PurchaseOrder::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('supplier_id', $id)
            ->sum('total_amount');

        return ApiResponse::success([
            'supplier' => $supplier,
            'summary' => [
                'total_orders' => $totalOrders,
                'total_ordered_amount' => $totalOrderedAmount,
                'can_hard_delete' => !$this->hasSupplierTransactions($tenantId, $id),
            ],
            'recent_orders' => $orders,
        ], 'Detail profil & riwayat supplier.');
    }

    /**
     * Perbarui data supplier
     * PUT /api/v2/procurement/suppliers/{id}
     */
    public function updateSupplier(Request $request, int $id): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);

        $supplier = Supplier::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->firstOrFail();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'company_name' => ['nullable', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:50'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:100'],
            'address' => ['nullable', 'string'],
            'payment_terms_days' => ['nullable', 'integer', 'min:0'],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
        ]);

        $supplier->update([
            'code' => $validated['code'] ?? $supplier->code,
            'name' => $validated['name'],
            'company_name' => $validated['company_name'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'address' => $validated['address'] ?? null,
            'payment_terms_days' => $validated['payment_terms_days'] ?? 0,
            'credit_limit' => $validated['credit_limit'] ?? 0,
        ]);

        return ApiResponse::success($supplier->fresh(), 'Data supplier berhasil diperbarui.');
    }

    /**
     * Aktifkan / nonaktifkan supplier
     * POST /api/v2/procurement/suppliers/{id}/toggle-status
     */
    public function toggleSupplierStatus(Request $request, int $id): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);

        $supplier = Supplier::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->firstOrFail();

        $supplier->is_active = !$supplier->is_active;
        $supplier->save();

        return ApiResponse::success(
            $supplier,
            $supplier->is_active ? 'Supplier berhasil diaktifkan kembali.' : 'Supplier berhasil dinonaktifkan (diarsipkan).'
        );
    }

    /**
     * Hapus permanen (hard delete) supplier yang belum pernah bertransaksi
     * DELETE /api/v2/procurement/suppliers/{id}
     */
    public function destroySupplier(Request $request, int $id): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);

        $supplier = Supplier::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->firstOrFail();

        if ($this->hasSupplierTransactions($tenantId, $id)) {
            return ApiResponse::error(
                title: 'Supplier Memiliki Riwayat Transaksi',
                message: 'Supplier yang sudah memiliki PO, penerimaan barang, atau faktur tidak dapat dihapus permanen. Gunakan fitur Nonaktifkan untuk mengarsipkannya.',
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: 'ERR_SUPPLIER_HAS_TRANSACTIONS'
            );
        }

        $supplierName = $supplier->name;
        $supplier->forceDelete();

        return ApiResponse::success(['id' => $id], "Supplier \"{$supplierName}\" berhasil dihapus permanen.");
    }

    /**
     * Buat Purchase Order
     * POST /api/v2/procurement/orders
     */
    public function createOrder(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'supplier_id' => ['required', 'integer'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_variant_id' => ['required', 'integer'],
            'items.*.unit_id' => ['nullable', 'integer'],
            'items.*.ordered_qty' => ['required', 'numeric', 'min:0.0001'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'expected_delivery_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
        ]);

        $tenantId = $this->resolveTenantId($request);
        $branchId = $this->resolveBranchId($request, $tenantId);
        $user = $request->user();

        try {
            $po = $this->poService->createPurchaseOrder(
                tenantId: $tenantId,
                branchId: $branchId,
                supplierId: (int) $validated['supplier_id'],
                items: $validated['items'],
                expectedDeliveryDate: $validated['expected_delivery_date'] ?? null,
                notes: $validated['notes'] ?? null,
                userId: $user?->id
            );
        } catch (\RuntimeException|\InvalidArgumentException $e) {
            return ApiResponse::error('Gagal Membuat Purchase Order', $e->getMessage(), 422, 'ERR_PO_CREATE_FAILED');
        }

        return ApiResponse::success($po, 'Purchase Order berhasil diterbitkan.', Response::HTTP_CREATED);
    }

    /**
     * Daftar Purchase Orders
     * GET /api/v2/procurement/orders
     */
    public function orders(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $scope = $this->resolveBranchScope(
            $request,
            $tenantId,
            $request->header('X-Branch-ID') ?? $request->query('branch_id')
        );

        $query = PurchaseOrder::withoutGlobalScopes()
            ->with(['supplier', 'items.variant.product', 'items.unit'])
            ->where('tenant_id', $tenantId)
            ->orderByDesc('id');

        if ($scope['branch_id'] !== null) {
            $query->where('branch_id', $scope['branch_id']);
        } elseif ($scope['allowed_branch_ids'] !== null) {
            if (empty($scope['allowed_branch_ids'])) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('branch_id', $scope['allowed_branch_ids']);
            }
        }

        $orders = $query->paginate(20);

        return ApiResponse::success($orders, 'Daftar Purchase Orders.');
    }

    /**
     * Detail Purchase Order
     * GET /api/v2/procurement/orders/{id}
     */
    public function showOrder(Request $request, int $id): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $user = $request->user();

        $order = PurchaseOrder::withoutGlobalScopes()
            ->with(['supplier', 'items.variant.product', 'items.unit'])
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->firstOrFail();

        if ($user && !$user->canAccessBranch((int) $order->branch_id, $tenantId)) {
            abort(403, 'Akun Anda tidak memiliki akses ke Purchase Order cabang ini.');
        }

        return ApiResponse::success($order, 'Detail Purchase Order.');
    }

    /**
     * Daftar Riwayat Penerimaan Barang (Goods Receipts)
     * GET /api/v2/procurement/receipts
     */
    public function receipts(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $scope = $this->resolveBranchScope(
            $request,
            $tenantId,
            $request->header('X-Branch-ID') ?? $request->query('branch_id')
        );

        $query = GoodsReceipt::withoutGlobalScopes()
            ->with(['supplier', 'warehouse', 'purchaseOrder', 'items.variant.product'])
            ->where('tenant_id', $tenantId)
            ->orderByDesc('id');

        if ($scope['branch_id'] !== null) {
            $query->where('branch_id', $scope['branch_id']);
        } elseif ($scope['allowed_branch_ids'] !== null) {
            if (empty($scope['allowed_branch_ids'])) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('branch_id', $scope['allowed_branch_ids']);
            }
        }

        $receipts = $query->paginate(20);

        return ApiResponse::success($receipts, 'Daftar Penerimaan Barang.');
    }

    /**
     * Terima barang fisik dari PO (Goods Receipt) & Alokasi Landed Cost
     * POST /api/v2/procurement/receipts
     */
    public function receiveGoods(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'purchase_order_id' => ['required', 'integer'],
            'warehouse_id' => ['required', 'integer'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.purchase_order_item_id' => ['required', 'integer'],
            'items.*.received_qty' => ['required', 'numeric', 'min:0.0001'],
            'items.*.rejected_qty' => ['nullable', 'numeric', 'min:0'],
            'items.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
            'delivery_order_number' => ['nullable', 'string', 'max:100'],
            'landed_cost' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
        ]);

        $tenantId = $this->resolveTenantId($request);
        $user = $request->user();

        $po = PurchaseOrder::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', (int) $validated['purchase_order_id'])
            ->firstOrFail();

        if ($user && !$user->canAccessBranch((int) $po->branch_id, $tenantId)) {
            abort(403, 'Akun Anda tidak memiliki akses untuk menerima barang pada cabang Purchase Order ini.');
        }

        $warehouse = DB::table('warehouses')
            ->where('id', (int) $validated['warehouse_id'])
            ->where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->first();

        if (!$warehouse) {
            abort(422, 'Gudang penerimaan tidak ditemukan atau tidak aktif pada toko ini.');
        }

        $hasBranchMapping = DB::table('branch_warehouse')
            ->where('tenant_id', $tenantId)
            ->where('branch_id', (int) $po->branch_id)
            ->where('warehouse_id', (int) $warehouse->id)
            ->where('status', 'active')
            ->exists();

        if (!$hasBranchMapping) {
            abort(422, 'Gudang penerimaan tidak terhubung aktif dengan cabang pada Purchase Order.');
        }

        if ($user && !$user->canAccessWarehouse((int) $warehouse->id, (int) $po->branch_id, $tenantId)) {
            abort(403, 'Akun Anda tidak memiliki akses ke gudang penerimaan untuk cabang ini.');
        }

        $gr = $this->grService->receiveFromPurchaseOrder(
            tenantId: $tenantId,
            purchaseOrderId: (int) $po->id,
            warehouseId: (int) $warehouse->id,
            receivedItems: $validated['items'],
            deliveryOrderNumber: $validated['delivery_order_number'] ?? null,
            userId: $user?->id,
            notes: $validated['notes'] ?? null,
            landedCost: (float) ($validated['landed_cost'] ?? 0.0)
        );

        return ApiResponse::success($gr, 'Barang fisik berhasil diterima dan stok persediaan telah diperbarui.', Response::HTTP_CREATED);
    }


    /**
     * Setujui Purchase Order yang berstatus pending_approval / draft (BF-PROC-001)
     * POST /api/v2/procurement/orders/{id}/approve
     */
    public function approveOrder(Request $request, int $id): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $user = $request->user();

        try {
            $po = $this->poService->approvePurchaseOrder($tenantId, $id, (int) $user->id);
        } catch (\RuntimeException $e) {
            return ApiResponse::error('Gagal Menyetujui PO', $e->getMessage(), 422, 'ERR_PO_APPROVE_FAILED');
        }

        return ApiResponse::success($po, 'Purchase Order berhasil disetujui.');
    }

    /**
     * Batalkan Purchase Order yang belum diterima (BF-PROC-001)
     * POST /api/v2/procurement/orders/{id}/cancel
     */
    public function cancelOrder(Request $request, int $id): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $po = $this->poService->cancelPurchaseOrder($tenantId, $id, $validated['reason'] ?? null);
        } catch (\RuntimeException $e) {
            return ApiResponse::error('Gagal Membatalkan PO', $e->getMessage(), 422, 'ERR_PO_CANCEL_FAILED');
        }

        return ApiResponse::success($po, 'Purchase Order berhasil dibatalkan.');
    }

    private function resolveTenantId(Request $request): int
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

    private function resolveBranchId(Request $request, int $tenantId): int
    {
        $user = $request->user();
        $branchId = (int) ($request->header('X-Branch-ID') ?? $user?->resolveActiveBranchId() ?? 0);

        if ($branchId <= 0) {
            abort(400, 'Cabang tidak teridentifikasi.');
        }

        if ($user && !$user->canAccessBranch($branchId, $tenantId)) {
            abort(403, 'Akun Anda tidak memiliki akses ke cabang ini.');
        }

        return $branchId;
    }


    /**
     * Resolusi cakupan cabang untuk daftar PO dan penerimaan barang.
     *
     * @return array{branch_id: int|null, allowed_branch_ids: array<int, int>|null}
     */
    private function resolveBranchScope(Request $request, int $tenantId, mixed $rawBranch = null): array
    {
        $user = $request->user();

        if ($rawBranch !== null && $rawBranch !== '' && $rawBranch !== 'all') {
            $branchId = (int) $rawBranch;
            if ($branchId <= 0) {
                abort(403, 'Cabang tidak valid.');
            }
            if ($user && !$user->canAccessBranch($branchId, $tenantId)) {
                abort(403, 'Akun Anda tidak memiliki akses ke cabang ini.');
            }

            return [
                'branch_id' => $branchId,
                'allowed_branch_ids' => [$branchId],
            ];
        }

        $allowed = $user ? $user->accessibleBranchIds($tenantId) : null;
        if ($allowed === null) {
            return [
                'branch_id' => null,
                'allowed_branch_ids' => null,
            ];
        }

        return [
            'branch_id' => count($allowed) === 1 ? $allowed[0] : null,
            'allowed_branch_ids' => $allowed,
        ];
    }
}
