<?php

namespace App\Modules\Procurement\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Core\Authorization\PermissionService;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Inventory\Domain\Models\Warehouse;
use App\Modules\Procurement\Application\Services\KtipenPurchaseService;
use App\Modules\Procurement\Application\Services\SupplierService;
use App\Modules\SaaS\Domain\Models\Branch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class KtipenProcurementController extends Controller
{
    public function __construct(
        protected SupplierService $supplierService,
        protected KtipenPurchaseService $purchaseService,
        protected TenantContext $tenantContext
    ) {}

    private function authorizeProc(Request $request, int $tenantId, array $anyPermissions): array
    {
        $user = $request->user('sanctum') ?? $request->user();
        if (!$user instanceof User) {
            abort(401, 'Autentikasi operasional diperlukan.');
        }

        $ctx = app(PermissionService::class)->resolveAccessContext((int) $user->id, $tenantId);
        $allowed = $ctx->isOwner;
        if (!$allowed) {
            foreach ($anyPermissions as $perm) {
                if ($ctx->hasPermission($perm)) {
                    $allowed = true;
                    break;
                }
            }
        }
        if (!$allowed) {
            abort(403, 'Anda tidak memiliki izin untuk melakukan tindakan pembelian ini.');
        }

        $allowedBranches = $ctx->isOwner
            ? Branch::withoutGlobalScopes()->where('tenant_id', $tenantId)->pluck('id')->map(fn ($id) => (int) $id)->all()
            : DB::connection('operational')->table('user_branch_access')->where('tenant_id', $tenantId)->where('user_id', $user->id)->pluck('branch_id')->map(fn ($id) => (int) $id)->all();

        $allowedWarehouses = $ctx->isOwner
            ? Warehouse::withoutGlobalScopes()->where('tenant_id', $tenantId)->pluck('id')->map(fn ($id) => (int) $id)->all()
            : DB::connection('operational')->table('user_warehouse_access')->where('tenant_id', $tenantId)->where('user_id', $user->id)->pluck('warehouse_id')->map(fn ($id) => (int) $id)->all();

        return [
            'user' => $user,
            'allowedBranchIds' => $allowedBranches,
            'allowedWarehouseIds' => $allowedWarehouses,
            'canViewCost' => $ctx->isOwner || $ctx->hasPermission('procurement.view_cost') || $ctx->hasPermission('procurement.manage'),
        ];
    }

    // =========================================================================
    // SUPPLIERS
    // =========================================================================

    public function listSuppliers(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeProc($request, $tenantId, ['suppliers.view', 'suppliers.manage', 'procurement.view', 'procurement.manage']);

        $res = $this->supplierService->list($tenantId, [
            'search' => $request->query('search', $request->query('q')),
            'status' => $request->query('status', 'all'),
            'per_page' => $request->query('per_page', 20),
        ]);

        return ApiResponse::success([
            'items' => $res->items(),
            'pagination' => [
                'current_page' => $res->currentPage(),
                'last_page' => $res->lastPage(),
                'per_page' => $res->perPage(),
                'total' => $res->total(),
            ],
        ], 'Daftar supplier berhasil diambil.');
    }

    public function showSupplier(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $this->authorizeProc($request, $tenantId, ['suppliers.view', 'suppliers.manage', 'procurement.view', 'procurement.manage']);

        $supplier = $this->supplierService->show($tenantId, $id);

        return ApiResponse::success($supplier, 'Detail supplier berhasil diambil.');
    }

    public function storeSupplier(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeProc($request, $tenantId, ['suppliers.create', 'suppliers.manage', 'procurement.manage']);

        $validated = $request->validate([
            'code' => ['nullable', 'string', 'max:48'],
            'name' => ['required', 'string', 'max:150'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:190'],
            'address' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $supplier = $this->supplierService->create($tenantId, $validated, (int) $auth['user']->id);

        return ApiResponse::success($supplier, 'Supplier berhasil ditambahkan.', 201);
    }

    public function updateSupplier(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeProc($request, $tenantId, ['suppliers.update', 'suppliers.manage', 'procurement.manage']);

        $validated = $request->validate([
            'code' => ['nullable', 'string', 'max:48'],
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:190'],
            'address' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $supplier = $this->supplierService->update($tenantId, $id, $validated, (int) $auth['user']->id);

        return ApiResponse::success($supplier, 'Supplier berhasil diperbarui.');
    }

    public function updateSupplierStatus(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeProc($request, $tenantId, ['suppliers.manage', 'suppliers.update', 'procurement.manage']);

        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $supplier = $this->supplierService->updateStatus($tenantId, $id, (bool) $validated['is_active'], (int) $auth['user']->id);

        return ApiResponse::success($supplier, 'Status supplier berhasil diperbarui.');
    }

    // =========================================================================
    // PURCHASES, RECEIPT, RETURNS & PAYMENTS
    // =========================================================================

    public function listPurchases(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeProc($request, $tenantId, ['procurement.view', 'procurement.manage']);

        $res = $this->purchaseService->list($tenantId, $auth['allowedBranchIds'], $auth['allowedWarehouseIds'], $auth['canViewCost'], [
            'search' => $request->query('search', $request->query('q')),
            'status' => $request->query('status'),
            'supplier_id' => $request->query('supplier_id'),
            'per_page' => $request->query('per_page', 20),
        ]);

        return ApiResponse::success([
            'items' => $res->items(),
            'pagination' => [
                'current_page' => $res->currentPage(),
                'last_page' => $res->lastPage(),
                'per_page' => $res->perPage(),
                'total' => $res->total(),
            ],
            'can_view_cost' => $auth['canViewCost'],
        ], 'Daftar pembelian berhasil diambil.');
    }

    public function showPurchase(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeProc($request, $tenantId, ['procurement.view', 'procurement.manage']);

        $po = $this->purchaseService->show($tenantId, $id, $auth['allowedBranchIds'], $auth['allowedWarehouseIds'], $auth['canViewCost']);

        return ApiResponse::success($po, 'Detail pembelian berhasil diambil.');
    }

    public function storePurchase(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeProc($request, $tenantId, ['procurement.create', 'procurement.manage']);

        $validated = $request->validate([
            'branch_id' => ['required', 'integer', 'min:1'],
            'warehouse_id' => ['required', 'integer', 'min:1'],
            'supplier_id' => ['required', 'integer', 'min:1'],
            'po_date' => ['nullable', 'date'],
            'expected_date' => ['nullable', 'date'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
            'auto_receive' => ['sometimes', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer', 'min:1'],
            'items.*.product_variant_id' => ['nullable', 'integer', 'min:1'],
            'items.*.unit_id' => ['nullable', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        $po = $this->purchaseService->createDraft($tenantId, (int) $auth['user']->id, $validated, $auth['allowedBranchIds'], $auth['allowedWarehouseIds']);

        if (!empty($validated['auto_receive'])) {
            $po = $this->purchaseService->receive(
                $tenantId,
                (int) $po->id,
                (int) $auth['user']->id,
                $auth['allowedBranchIds'],
                $auth['allowedWarehouseIds']
            );
            return ApiResponse::success($po, 'Pembelian berhasil disimpan dan stok gudang otomatis bertambah.', 201);
        }

        return ApiResponse::success($po, 'Draft pembelian berhasil dibuat.', 201);
    }

    public function updatePurchase(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeProc($request, $tenantId, ['procurement.update', 'procurement.manage']);

        $validated = $request->validate([
            'branch_id' => ['sometimes', 'integer', 'min:1'],
            'warehouse_id' => ['sometimes', 'integer', 'min:1'],
            'supplier_id' => ['sometimes', 'integer', 'min:1'],
            'po_date' => ['nullable', 'date'],
            'expected_date' => ['nullable', 'date'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer', 'min:1'],
            'items.*.product_variant_id' => ['nullable', 'integer', 'min:1'],
            'items.*.unit_id' => ['nullable', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        $po = $this->purchaseService->updateDraft($tenantId, $id, (int) $auth['user']->id, $validated, $auth['allowedBranchIds'], $auth['allowedWarehouseIds']);

        return ApiResponse::success($po, 'Draft pembelian berhasil diperbarui.');
    }

    public function receivePurchase(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeProc($request, $tenantId, ['procurement.receive', 'procurement.manage']);

        $po = $this->purchaseService->receive($tenantId, $id, (int) $auth['user']->id, $auth['allowedBranchIds'], $auth['allowedWarehouseIds']);

        return ApiResponse::success($po, 'Barang pembelian berhasil diterima dan stok telah diperbarui.');
    }

    public function cancelPurchase(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeProc($request, $tenantId, ['procurement.cancel', 'procurement.manage']);

        $po = $this->purchaseService->cancelDraft($tenantId, $id, (int) $auth['user']->id, $auth['allowedBranchIds'], $auth['allowedWarehouseIds']);

        return ApiResponse::success($po, 'Draft pembelian berhasil dibatalkan.');
    }

    public function storePurchaseReturn(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeProc($request, $tenantId, ['procurement.return', 'procurement.manage']);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
            'return_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.purchase_order_item_id' => ['required', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        $ret = $this->purchaseService->processReturn($tenantId, $id, (int) $auth['user']->id, $validated, $auth['allowedBranchIds'], $auth['allowedWarehouseIds']);

        return ApiResponse::success($ret, 'Retur pembelian berhasil diproses.', 201);
    }

    public function storeSupplierPayment(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeProc($request, $tenantId, ['procurement.payment', 'procurement.manage']);

        $validated = $request->validate([
            'payment_method_id' => ['required', 'integer', 'min:1'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_date' => ['nullable', 'date'],
            'reference_number' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $payment = $this->purchaseService->recordPayment($tenantId, $id, (int) $auth['user']->id, $validated, $auth['allowedBranchIds'], $auth['allowedWarehouseIds']);

        return ApiResponse::success($payment, 'Pembayaran supplier berhasil dicatat.', 201);
    }
}
