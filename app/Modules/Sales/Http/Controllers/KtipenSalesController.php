<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Modules\Sales\Application\Services\HeldTransactionService;
use App\Modules\Sales\Application\Services\KtipenShiftService;
use App\Modules\Sales\Application\Services\PosCheckoutService;
use App\Modules\Sales\Application\Services\SalesManagementService;
use App\Modules\Sales\Http\Controllers\Concerns\AuthorizesSales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class KtipenSalesController extends Controller
{
    use AuthorizesSales;

    public function __construct(
        protected PosCheckoutService $posService,
        protected SalesManagementService $salesService,
        protected KtipenShiftService $shiftService,
        protected HeldTransactionService $heldService,
        protected TenantContext $tenantContext
    ) {}

    // =========================================================================
    // POS
    // =========================================================================

    public function posContext(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeSales($request, $tenantId, ['sales.view', 'sales.create', 'pos.checkout']);

        $ctx = $this->posService->getPosContext(
            $tenantId,
            (int) $auth['user']->id,
            $auth['allowedBranchIds'],
            $auth['allowedWarehouseIds']
        );

        return ApiResponse::success(array_merge($ctx, [
            'permissions' => [
                'can_discount' => $auth['canDiscount'],
                'can_view_cost' => $auth['canViewCost'],
                'can_void' => $auth['ctx']->isOwner || $auth['ctx']->hasPermission('sales.void'),
                'can_return' => $auth['ctx']->isOwner || $auth['ctx']->hasPermission('sales.return'),
            ],
        ]), 'Konteks POS berhasil dimuat.');
    }

    public function posProducts(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeSales($request, $tenantId, ['sales.view', 'sales.create', 'pos.checkout']);

        $warehouseId = (int) ($request->query('warehouse_id') ?: ($auth['allowedWarehouseIds'][0] ?? 0));
        if ($warehouseId <= 0) {
            return ApiResponse::success([], 'Tidak ada gudang aktif yang dapat diakses.');
        }

        $items = $this->posService->listPosProducts($tenantId, $warehouseId, $auth['allowedWarehouseIds'], [
            'search' => $request->query('search', $request->query('q')),
            'category_id' => $request->query('category_id'),
            'limit' => $request->query('limit', 100),
        ]);

        return ApiResponse::success($items, 'Daftar produk POS berhasil dimuat.');
    }

    public function posBarcodeLookup(Request $request, string $barcode): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeSales($request, $tenantId, ['sales.view', 'sales.create', 'pos.checkout']);

        $warehouseId = (int) ($request->query('warehouse_id') ?: ($auth['allowedWarehouseIds'][0] ?? 0));
        if ($warehouseId <= 0) {
            abort(403, 'Anda tidak memiliki akses ke gudang manapun.');
        }

        $found = $this->posService->lookupPosBarcode($tenantId, $warehouseId, $barcode, $auth['allowedWarehouseIds']);
        if (!$found) {
            return ApiResponse::error(
                title: 'Produk Tidak Ditemukan',
                message: "Barcode atau SKU '{$barcode}' tidak ditemukan pada katalog aktif.",
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_PRODUCT_NOT_FOUND'
            );
        }

        return ApiResponse::success($found, 'Produk berhasil ditemukan.');
    }

    public function checkout(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeSales($request, $tenantId, ['sales.create', 'pos.checkout']);

        $validated = $request->validate([
            'branch_id' => ['required', 'integer', 'min:1'],
            'warehouse_id' => ['required', 'integer', 'min:1'],
            'cashier_shift_id' => ['nullable', 'integer', 'min:1'],
            'customer_id' => ['nullable', 'integer', 'min:1'],
            'recipient_id' => ['nullable', 'integer', 'min:1'],
            'recipient_name' => ['nullable', 'string', 'max:150'],
            'recipient_phone' => ['nullable', 'string', 'max:30'],
            'recipient_notes' => ['nullable', 'string', 'max:500'],
            'order_type' => ['nullable', 'string', 'in:pos,dine_in,takeaway'],
            'table_id' => ['nullable', 'integer', 'min:1'],
            'table_number' => ['nullable', 'string', 'max:50'],
            'payment_method_id' => ['required_without:payments', 'nullable', 'integer', 'min:1'],
            'tender_amount' => ['nullable', 'numeric', 'min:0'],
            'payment_reference' => ['nullable', 'string', 'max:120'],
            'payments' => ['sometimes', 'array', 'min:1'],
            'payments.*.payment_method_id' => ['required_with:payments', 'integer', 'min:1'],
            'payments.*.tender_amount' => ['required_with:payments', 'numeric', 'gt:0'],
            'payments.*.payment_reference' => ['nullable', 'string', 'max:120'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'held_transaction_id' => ['nullable', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer', 'min:1'],
            'items.*.product_variant_id' => ['nullable', 'integer', 'min:1'],
            'items.*.unit_id' => ['nullable', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        if (empty($validated['idempotency_key']) && $request->header('Idempotency-Key')) {
            $validated['idempotency_key'] = trim((string) $request->header('Idempotency-Key'));
        }

        $result = $this->posService->checkout(
            tenantId: $tenantId,
            userId: (int) $auth['user']->id,
            payload: $validated,
            allowedBranchIds: $auth['allowedBranchIds'],
            allowedWarehouseIds: $auth['allowedWarehouseIds'],
            canDiscount: $auth['canDiscount'],
            canViewCost: $auth['canViewCost']
        );

        $status = $result['idempotent_replay'] ? 200 : 201;
        $msg = $result['idempotent_replay']
            ? 'Transaksi sudah diproses sebelumnya (idempotent replay).'
            : 'Checkout transaksi berhasil diproses.';

        return ApiResponse::success($result['sale'], $msg, $status);
    }

    // =========================================================================
    // SALES HISTORY, RECEIPT, PAYMENTS, VOID, RETURNS
    // =========================================================================

    public function listSales(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeSales($request, $tenantId, ['sales.view', 'pos.checkout']);

        $result = $this->salesService->listSales($tenantId, $auth['allowedBranchIds'], $auth['canViewCost'], [
            'search' => $request->query('search', $request->query('q')),
            'branch_id' => $request->query('branch_id'),
            'user_id' => $request->query('user_id'),
            'status' => $request->query('status'),
            'date_from' => $request->query('date_from'),
            'date_to' => $request->query('date_to'),
            'per_page' => $request->query('per_page', 20),
        ]);

        return ApiResponse::success([
            'items' => $result->items(),
            'pagination' => [
                'current_page' => $result->currentPage(),
                'last_page' => $result->lastPage(),
                'per_page' => $result->perPage(),
                'total' => $result->total(),
            ],
        ], 'Riwayat penjualan berhasil diambil.');
    }

    public function showSale(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeSales($request, $tenantId, ['sales.view', 'pos.checkout']);

        $sale = $this->salesService->getSale($tenantId, $id, $auth['allowedBranchIds'], $auth['canViewCost']);

        return ApiResponse::success($sale, 'Detail transaksi berhasil diambil.');
    }

    public function getReceipt(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeSales($request, $tenantId, ['sales.view', 'pos.checkout']);

        $receipt = $this->salesService->getReceipt($tenantId, $id, $auth['allowedBranchIds']);

        return ApiResponse::success($receipt, 'Data struk transaksi berhasil diambil.');
    }

    public function listPayments(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeSales($request, $tenantId, ['sales.view', 'sales.manage_payments']);

        $payments = $this->salesService->listPayments($tenantId, $id, $auth['allowedBranchIds']);

        return ApiResponse::success($payments, 'Daftar pembayaran transaksi berhasil diambil.');
    }

    public function storePayment(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeSales($request, $tenantId, ['sales.manage_payments', 'sales.create']);

        $validated = $request->validate([
            'payment_method_id' => ['required', 'integer', 'min:1'],
            'tender_amount' => ['required', 'numeric', 'gt:0'],
            'reference_number' => ['nullable', 'string', 'max:120'],
        ]);

        $payment = $this->salesService->addPayment($tenantId, $id, (int) $auth['user']->id, $validated, $auth['allowedBranchIds']);

        return ApiResponse::success($payment, 'Pembayaran berhasil dicatat.', 201);
    }

    public function voidSale(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeSales($request, $tenantId, ['sales.void', 'pos.void']);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $sale = $this->salesService->voidSale($tenantId, $id, (int) $auth['user']->id, $validated['reason'], $auth['allowedBranchIds']);

        return ApiResponse::success($sale, 'Transaksi berhasil dibatalkan (void).');
    }

    public function storeReturn(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeSales($request, $tenantId, ['sales.return', 'pos.return']);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
            'refund_method_id' => ['nullable', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sale_item_id' => ['required', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.restock' => ['sometimes', 'boolean'],
            'items.*.condition_note' => ['nullable', 'string', 'max:120'],
        ]);

        $return = $this->salesService->processReturn($tenantId, $id, (int) $auth['user']->id, $validated, $auth['allowedBranchIds']);

        return ApiResponse::success($return, 'Retur penjualan berhasil diproses.', 201);
    }

    // =========================================================================
    // SHIFTS
    // =========================================================================

    public function listShifts(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeSales($request, $tenantId, ['shifts.view', 'pos.shift']);

        $result = $this->shiftService->list($tenantId, $auth['allowedBranchIds'], [
            'branch_id' => $request->query('branch_id'),
            'status' => $request->query('status'),
            'per_page' => $request->query('per_page', 20),
        ]);

        return ApiResponse::success([
            'items' => $result->items(),
            'pagination' => [
                'current_page' => $result->currentPage(),
                'last_page' => $result->lastPage(),
                'per_page' => $result->perPage(),
                'total' => $result->total(),
            ],
        ], 'Daftar shift kasir berhasil diambil.');
    }

    public function activeShift(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeSales($request, $tenantId, ['shifts.view', 'pos.shift']);

        $branchId = $request->query('branch_id') ? (int) $request->query('branch_id') : null;
        $shift = $this->shiftService->activeShift($tenantId, (int) $auth['user']->id, $branchId);

        if (!$shift) {
            return ApiResponse::success(null, 'Tidak ada shift kasir yang sedang aktif.');
        }

        $summary = $this->shiftService->computeShiftTotals($tenantId, (int) $shift->id, (string) $shift->opening_cash);

        return ApiResponse::success([
            'shift' => $shift,
            'summary' => $summary,
        ], 'Shift kasir aktif berhasil diambil.');
    }

    public function openShift(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeSales($request, $tenantId, ['shifts.open', 'pos.shift']);

        $validated = $request->validate([
            'branch_id' => ['required', 'integer', 'min:1'],
            'opening_cash' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $shift = $this->shiftService->openShift(
            $tenantId,
            (int) $validated['branch_id'],
            (int) $auth['user']->id,
            $validated['opening_cash'],
            $validated['notes'] ?? null,
            $auth['allowedBranchIds']
        );

        return ApiResponse::success($shift, 'Shift kasir berhasil dibuka.', 201);
    }

    public function closeShift(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeSales($request, $tenantId, ['shifts.close', 'pos.shift']);

        $validated = $request->validate([
            'actual_cash' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $result = $this->shiftService->closeShift(
            $tenantId,
            $id,
            (int) $auth['user']->id,
            $validated['actual_cash'],
            $validated['notes'] ?? null,
            $auth['allowedBranchIds']
        );

        return ApiResponse::success($result, 'Shift kasir berhasil ditutup.');
    }

    public function shiftSummary(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeSales($request, $tenantId, ['shifts.view', 'pos.shift']);

        $summary = $this->shiftService->summary($tenantId, $id, $auth['allowedBranchIds']);

        return ApiResponse::success($summary, 'Ringkasan shift kasir berhasil diambil.');
    }

    public function recordCashMovement(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeSales($request, $tenantId, ['shifts.open', 'shifts.close', 'pos.shift', 'pos.checkout']);

        $validated = $request->validate([
            'type' => ['required', 'string', 'in:cash_in,cash_out'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $canManageOtherShifts = $auth['ctx']->isOwner
            || in_array('admin', $auth['ctx']->roles, true)
            || in_array('supervisor', $auth['ctx']->roles, true)
            || $auth['ctx']->hasPermission('shifts.manage');

        $result = $this->shiftService->recordCashMovement(
            $tenantId,
            $id,
            (int) $auth['user']->id,
            $validated['type'],
            $validated['amount'],
            $validated['reason'],
            $auth['allowedBranchIds'],
            $canManageOtherShifts
        );

        return ApiResponse::success($result, 'Mutasi kas shift berhasil dicatat.', 201);
    }

    public function listTables(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeSales($request, $tenantId, ['sales.view', 'sales.create', 'pos.checkout']);
        $branchId = $request->query('branch_id') ? (int) $request->query('branch_id') : null;

        $tables = $this->posService->listTables($tenantId, $auth['allowedBranchIds'], $branchId);

        return ApiResponse::success($tables, 'Daftar meja F&B berhasil diambil.');
    }

    public function storeTable(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeSales($request, $tenantId, ['sales.create', 'pos.checkout']);

        $validated = $request->validate([
            'branch_id' => ['required', 'integer', 'min:1'],
            'table_number' => ['required', 'string', 'max:50'],
            'section' => ['nullable', 'string', 'max:80'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $table = $this->posService->createTable($tenantId, $validated, $auth['allowedBranchIds']);

        return ApiResponse::success($table, 'Meja F&B berhasil ditambahkan.', 201);
    }

    public function updateTable(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeSales($request, $tenantId, ['sales.create', 'pos.checkout']);

        $validated = $request->validate([
            'table_number' => ['sometimes', 'required', 'string', 'max:50'],
            'section' => ['nullable', 'string', 'max:80'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:50'],
            'status' => ['sometimes', 'string', 'in:available,occupied,reserved'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $table = $this->posService->updateTable($tenantId, $id, $validated, $auth['allowedBranchIds']);

        return ApiResponse::success($table, 'Data meja F&B berhasil diperbarui.');
    }

    public function destroyTable(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeSales($request, $tenantId, ['sales.create', 'pos.checkout']);

        $this->posService->deleteTable($tenantId, $id, $auth['allowedBranchIds']);

        return ApiResponse::success(null, 'Meja F&B berhasil dihapus.');
    }

    // =========================================================================
    // HELD TRANSACTIONS
    // =========================================================================

    public function listHeld(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeSales($request, $tenantId, ['held_transactions.manage', 'sales.create', 'pos.checkout']);

        $branchId = $request->query('branch_id') ? (int) $request->query('branch_id') : null;
        $items = $this->heldService->list($tenantId, $auth['allowedBranchIds'], $branchId);

        return ApiResponse::success($items, 'Daftar transaksi tertahan berhasil diambil.');
    }

    public function showHeld(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeSales($request, $tenantId, ['held_transactions.manage', 'sales.create', 'pos.checkout']);

        $held = $this->heldService->findOrFail($tenantId, $id, $auth['allowedBranchIds']);

        return ApiResponse::success($held, 'Detail transaksi tertahan berhasil diambil.');
    }

    public function storeHeld(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeSales($request, $tenantId, ['held_transactions.manage', 'sales.create', 'pos.checkout']);

        $validated = $request->validate([
            'branch_id' => ['required', 'integer', 'min:1'],
            'warehouse_id' => ['nullable', 'integer', 'min:1'],
            'customer_id' => ['nullable', 'integer', 'min:1'],
            'label' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
            'cart_payload' => ['required', 'array'],
        ]);

        $held = $this->heldService->create(
            $tenantId,
            (int) $validated['branch_id'],
            isset($validated['warehouse_id']) ? (int) $validated['warehouse_id'] : null,
            (int) $auth['user']->id,
            $validated,
            $auth['allowedBranchIds']
        );

        return ApiResponse::success($held, 'Transaksi berhasil ditahan.', 201);
    }

    public function updateHeld(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeSales($request, $tenantId, ['held_transactions.manage', 'sales.create', 'pos.checkout']);

        $validated = $request->validate([
            'customer_id' => ['nullable', 'integer', 'min:1'],
            'label' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
            'cart_payload' => ['sometimes', 'array'],
        ]);

        $held = $this->heldService->update($tenantId, $id, $validated, $auth['allowedBranchIds']);

        return ApiResponse::success($held, 'Transaksi tertahan berhasil diperbarui.');
    }

    public function deleteHeld(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeSales($request, $tenantId, ['held_transactions.manage', 'sales.create', 'pos.checkout']);

        $this->heldService->delete($tenantId, $id, (int) $auth['user']->id, $auth['allowedBranchIds']);

        return ApiResponse::success(null, 'Transaksi tertahan berhasil dibatalkan.');
    }
}
