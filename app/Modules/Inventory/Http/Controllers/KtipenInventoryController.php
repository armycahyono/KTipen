<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Modules\Inventory\Application\Services\InventoryQueryService;
use App\Modules\Inventory\Application\Services\StockAdjustmentService;
use App\Modules\Inventory\Application\Services\StockLedgerService;
use App\Modules\Inventory\Application\Services\StockOpnameService;
use App\Modules\Inventory\Application\Services\StockTransferService;
use App\Modules\Inventory\Domain\Enums\StockMovementType;
use App\Modules\Inventory\Http\Controllers\Concerns\AuthorizesInventory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KtipenInventoryController extends Controller
{
    use AuthorizesInventory;

    public function __construct(
        protected InventoryQueryService $queryService,
        protected StockLedgerService $ledgerService,
        protected StockTransferService $transferService,
        protected StockAdjustmentService $adjustmentService,
        protected StockOpnameService $opnameService,
        protected TenantContext $tenantContext
    ) {}

    // =========================================================================
    // OVERVIEW & BALANCES
    // =========================================================================

    public function summary(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeInventory($request, $tenantId, ['inventory.view', 'inventory.manage']);
        $warehouseId = $request->query('warehouse_id') ? (int) $request->query('warehouse_id') : null;

        $data = $this->queryService->summary($tenantId, $auth['allowedWarehouseIds'], $auth['canViewCost'], $warehouseId);

        return ApiResponse::success($data, 'Ringkasan stok berhasil diambil.');
    }

    public function balances(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeInventory($request, $tenantId, ['inventory.view', 'inventory.manage']);

        $result = $this->queryService->balances($tenantId, $auth['allowedWarehouseIds'], $auth['canViewCost'], [
            'warehouse_id' => $request->query('warehouse_id'),
            'category_id' => $request->query('category_id'),
            'search' => $request->query('search', $request->query('q')),
            'stock_status' => $request->query('stock_status', 'all'),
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
            'can_view_cost' => $auth['canViewCost'],
        ], 'Daftar saldo stok berhasil diambil.');
    }

    public function lowStock(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeInventory($request, $tenantId, ['inventory.view', 'inventory.manage']);

        $result = $this->queryService->balances($tenantId, $auth['allowedWarehouseIds'], $auth['canViewCost'], [
            'warehouse_id' => $request->query('warehouse_id'),
            'category_id' => $request->query('category_id'),
            'search' => $request->query('search', $request->query('q')),
            'stock_status' => 'low_stock',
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
        ], 'Daftar produk stok menipis berhasil diambil.');
    }

    public function outOfStock(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeInventory($request, $tenantId, ['inventory.view', 'inventory.manage']);

        $result = $this->queryService->balances($tenantId, $auth['allowedWarehouseIds'], $auth['canViewCost'], [
            'warehouse_id' => $request->query('warehouse_id'),
            'category_id' => $request->query('category_id'),
            'search' => $request->query('search', $request->query('q')),
            'stock_status' => 'out_of_stock',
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
        ], 'Daftar produk stok habis berhasil diambil.');
    }

    // =========================================================================
    // STOCK LEDGER & REVERSAL
    // =========================================================================

    public function ledger(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeInventory($request, $tenantId, ['inventory.view', 'inventory.manage']);

        $result = $this->queryService->ledger($tenantId, $auth['allowedWarehouseIds'], $auth['canViewCost'], [
            'warehouse_id' => $request->query('warehouse_id'),
            'product_variant_id' => $request->query('product_variant_id'),
            'transaction_type' => $request->query('transaction_type'),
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
            'can_view_cost' => $auth['canViewCost'],
        ], 'Kartu stok berhasil diambil.');
    }

    public function ledgerDetail(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeInventory($request, $tenantId, ['inventory.view', 'inventory.manage']);

        $detail = $this->queryService->ledgerDetail($tenantId, $id, $auth['allowedWarehouseIds'], $auth['canViewCost']);

        return ApiResponse::success($detail, 'Detail mutasi stok berhasil diambil.');
    }

    public function reverseLedger(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeInventory($request, $tenantId, ['inventory.adjust', 'inventory.manage']);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        // Verify warehouse access on original transaction first
        $this->queryService->ledgerDetail($tenantId, $id, $auth['allowedWarehouseIds'], $auth['canViewCost']);

        $tx = $this->ledgerService->reverseTransaction(
            tenantId: $tenantId,
            transactionId: $id,
            userId: (int) $auth['user']->id,
            reason: $validated['reason'] ?? null
        );

        return ApiResponse::success($tx, 'Reversal transaksi stok berhasil diposting.', 201);
    }

    // =========================================================================
    // OPENING STOCK, STOCK IN, STOCK OUT
    // =========================================================================

    public function listOpeningStock(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeInventory($request, $tenantId, ['inventory.view', 'inventory.manage']);

        $result = $this->queryService->ledger($tenantId, $auth['allowedWarehouseIds'], $auth['canViewCost'], [
            'warehouse_id' => $request->query('warehouse_id'),
            'transaction_type' => StockMovementType::OPENING_STOCK,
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
        ], 'Daftar stok awal berhasil diambil.');
    }

    public function storeOpeningStock(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeInventory($request, $tenantId, ['inventory.stock_in', 'inventory.manage']);

        $validated = $request->validate([
            'warehouse_id' => ['required', 'integer', 'min:1'],
            'product_id' => ['nullable', 'integer', 'min:1'],
            'product_variant_id' => ['nullable', 'integer', 'min:1'],
            'unit_id' => ['nullable', 'integer', 'min:1'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'unit_cost' => ['required', 'numeric', 'min:0'],
            'transaction_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        if (!in_array((int) $validated['warehouse_id'], $auth['allowedWarehouseIds'], true)) {
            abort(403, 'Anda tidak memiliki akses ke gudang ini.');
        }

        $tx = $this->ledgerService->recordOpeningStock(
            tenantId: $tenantId,
            warehouseId: (int) $validated['warehouse_id'],
            productId: isset($validated['product_id']) ? (int) $validated['product_id'] : null,
            variantId: isset($validated['product_variant_id']) ? (int) $validated['product_variant_id'] : null,
            quantity: $validated['quantity'],
            unitCost: $validated['unit_cost'],
            unitId: isset($validated['unit_id']) ? (int) $validated['unit_id'] : null,
            branchId: $this->resolveBranchId($request),
            userId: (int) $auth['user']->id,
            transactionDate: $validated['transaction_date'] ?? null,
            notes: $validated['notes'] ?? null
        );

        return ApiResponse::success($tx, 'Stok awal berhasil dicatat.', 201);
    }

    public function storeStockIn(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeInventory($request, $tenantId, ['inventory.stock_in', 'inventory.manage']);

        $validated = $request->validate([
            'warehouse_id' => ['required', 'integer', 'min:1'],
            'product_id' => ['nullable', 'integer', 'min:1'],
            'product_variant_id' => ['nullable', 'integer', 'min:1'],
            'unit_id' => ['nullable', 'integer', 'min:1'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'unit_cost' => ['required', 'numeric', 'min:0'],
            'transaction_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        if (!in_array((int) $validated['warehouse_id'], $auth['allowedWarehouseIds'], true)) {
            abort(403, 'Anda tidak memiliki akses ke gudang ini.');
        }

        $tx = $this->ledgerService->recordStockIn(
            tenantId: $tenantId,
            warehouseId: (int) $validated['warehouse_id'],
            productId: isset($validated['product_id']) ? (int) $validated['product_id'] : null,
            variantId: isset($validated['product_variant_id']) ? (int) $validated['product_variant_id'] : null,
            quantity: $validated['quantity'],
            unitCost: $validated['unit_cost'],
            unitId: isset($validated['unit_id']) ? (int) $validated['unit_id'] : null,
            movementType: StockMovementType::STOCK_IN,
            branchId: $this->resolveBranchId($request),
            refType: 'stock_in',
            refId: null,
            userId: (int) $auth['user']->id,
            transactionDate: $validated['transaction_date'] ?? null,
            notes: $validated['notes'] ?? null
        );

        return ApiResponse::success($tx, 'Stok masuk berhasil dicatat.', 201);
    }

    public function storeStockOut(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeInventory($request, $tenantId, ['inventory.stock_out', 'inventory.manage']);

        $validated = $request->validate([
            'warehouse_id' => ['required', 'integer', 'min:1'],
            'product_id' => ['nullable', 'integer', 'min:1'],
            'product_variant_id' => ['nullable', 'integer', 'min:1'],
            'unit_id' => ['nullable', 'integer', 'min:1'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'transaction_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        if (!in_array((int) $validated['warehouse_id'], $auth['allowedWarehouseIds'], true)) {
            abort(403, 'Anda tidak memiliki akses ke gudang ini.');
        }

        $tx = $this->ledgerService->recordStockOut(
            tenantId: $tenantId,
            warehouseId: (int) $validated['warehouse_id'],
            productId: isset($validated['product_id']) ? (int) $validated['product_id'] : null,
            variantId: isset($validated['product_variant_id']) ? (int) $validated['product_variant_id'] : null,
            quantity: $validated['quantity'],
            unitId: isset($validated['unit_id']) ? (int) $validated['unit_id'] : null,
            movementType: StockMovementType::STOCK_OUT,
            branchId: $this->resolveBranchId($request),
            refType: 'stock_out',
            refId: null,
            userId: (int) $auth['user']->id,
            transactionDate: $validated['transaction_date'] ?? null,
            notes: $validated['notes'] ?? null
        );

        return ApiResponse::success($tx, 'Stok keluar berhasil dicatat.', 201);
    }

    // =========================================================================
    // STOCK TRANSFERS
    // =========================================================================

    public function listTransfers(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeInventory($request, $tenantId, ['inventory.view', 'inventory.transfer', 'inventory.manage']);

        $result = $this->transferService->list($tenantId, $auth['allowedWarehouseIds'], [
            'warehouse_id' => $request->query('warehouse_id'),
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
        ], 'Daftar transfer stok berhasil diambil.');
    }

    public function showTransfer(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeInventory($request, $tenantId, ['inventory.view', 'inventory.transfer', 'inventory.manage']);

        $transfer = $this->transferService->findOrFail($tenantId, $id, $auth['allowedWarehouseIds']);

        return ApiResponse::success($transfer, 'Detail transfer stok berhasil diambil.');
    }

    public function createTransfer(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeInventory($request, $tenantId, ['inventory.transfer', 'inventory.manage']);

        $validated = $request->validate([
            'source_warehouse_id' => ['required', 'integer', 'min:1'],
            'destination_warehouse_id' => ['required', 'integer', 'min:1'],
            'transfer_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer', 'min:1'],
            'items.*.product_variant_id' => ['nullable', 'integer', 'min:1'],
            'items.*.unit_id' => ['nullable', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
        ]);

        $transfer = $this->transferService->createDraft(
            tenantId: $tenantId,
            sourceWarehouseId: (int) $validated['source_warehouse_id'],
            destinationWarehouseId: (int) $validated['destination_warehouse_id'],
            items: $validated['items'],
            transferDate: $validated['transfer_date'] ?? null,
            notes: $validated['notes'] ?? null,
            userId: (int) $auth['user']->id,
            allowedWarehouseIds: $auth['allowedWarehouseIds']
        );

        return ApiResponse::success($transfer, 'Draft transfer stok berhasil dibuat.', 201);
    }

    public function postTransfer(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeInventory($request, $tenantId, ['inventory.transfer', 'inventory.manage']);

        $transfer = $this->transferService->post(
            tenantId: $tenantId,
            transferId: $id,
            userId: (int) $auth['user']->id,
            allowedWarehouseIds: $auth['allowedWarehouseIds'],
            branchId: $this->resolveBranchId($request)
        );

        return ApiResponse::success($transfer, 'Transfer stok berhasil diposting.');
    }

    public function cancelTransfer(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeInventory($request, $tenantId, ['inventory.transfer', 'inventory.manage']);

        $transfer = $this->transferService->cancel(
            tenantId: $tenantId,
            transferId: $id,
            userId: (int) $auth['user']->id,
            allowedWarehouseIds: $auth['allowedWarehouseIds'],
            branchId: $this->resolveBranchId($request)
        );

        return ApiResponse::success($transfer, 'Draft transfer stok berhasil dibatalkan.');
    }

    // =========================================================================
    // STOCK ADJUSTMENTS
    // =========================================================================

    public function listAdjustments(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeInventory($request, $tenantId, ['inventory.view', 'inventory.adjust', 'inventory.manage']);

        $result = $this->adjustmentService->list($tenantId, $auth['allowedWarehouseIds'], [
            'warehouse_id' => $request->query('warehouse_id'),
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
        ], 'Daftar penyesuaian stok berhasil diambil.');
    }

    public function showAdjustment(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeInventory($request, $tenantId, ['inventory.view', 'inventory.adjust', 'inventory.manage']);

        $adj = $this->adjustmentService->findOrFail($tenantId, $id, $auth['allowedWarehouseIds']);

        return ApiResponse::success($adj, 'Detail penyesuaian stok berhasil diambil.');
    }

    public function createAdjustment(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeInventory($request, $tenantId, ['inventory.adjust', 'inventory.manage']);

        $validated = $request->validate([
            'warehouse_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:120'],
            'adjustment_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer', 'min:1'],
            'items.*.product_variant_id' => ['nullable', 'integer', 'min:1'],
            'items.*.unit_id' => ['nullable', 'integer', 'min:1'],
            'items.*.direction' => ['required', 'in:in,out'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        $adj = $this->adjustmentService->createDraft(
            tenantId: $tenantId,
            warehouseId: (int) $validated['warehouse_id'],
            reason: $validated['reason'],
            items: $validated['items'],
            adjustmentDate: $validated['adjustment_date'] ?? null,
            notes: $validated['notes'] ?? null,
            branchId: $this->resolveBranchId($request),
            userId: (int) $auth['user']->id,
            allowedWarehouseIds: $auth['allowedWarehouseIds']
        );

        return ApiResponse::success($adj, 'Draft penyesuaian stok berhasil dibuat.', 201);
    }

    public function postAdjustment(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeInventory($request, $tenantId, ['inventory.adjust', 'inventory.manage']);

        $adj = $this->adjustmentService->post(
            tenantId: $tenantId,
            adjustmentId: $id,
            userId: (int) $auth['user']->id,
            allowedWarehouseIds: $auth['allowedWarehouseIds']
        );

        return ApiResponse::success($adj, 'Penyesuaian stok berhasil diposting.');
    }

    // =========================================================================
    // STOCK OPNAME
    // =========================================================================

    public function listOpnames(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeInventory($request, $tenantId, ['inventory.view', 'inventory.opname', 'inventory.manage']);

        $result = $this->opnameService->list($tenantId, $auth['allowedWarehouseIds'], [
            'warehouse_id' => $request->query('warehouse_id'),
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
        ], 'Daftar stock opname berhasil diambil.');
    }

    public function showOpname(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeInventory($request, $tenantId, ['inventory.view', 'inventory.opname', 'inventory.manage']);

        $opname = $this->opnameService->findOrFail($tenantId, $id, $auth['allowedWarehouseIds']);

        return ApiResponse::success($opname, 'Detail stock opname berhasil diambil.');
    }

    public function createOpname(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeInventory($request, $tenantId, ['inventory.opname', 'inventory.manage']);

        $validated = $request->validate([
            'warehouse_id' => ['required', 'integer', 'min:1'],
            'opname_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer', 'min:1'],
            'items.*.product_variant_id' => ['nullable', 'integer', 'min:1'],
            'items.*.counted_qty' => ['required', 'numeric', 'min:0'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        $opname = $this->opnameService->createDraft(
            tenantId: $tenantId,
            warehouseId: (int) $validated['warehouse_id'],
            items: $validated['items'],
            opnameDate: $validated['opname_date'] ?? null,
            notes: $validated['notes'] ?? null,
            branchId: $this->resolveBranchId($request),
            userId: (int) $auth['user']->id,
            allowedWarehouseIds: $auth['allowedWarehouseIds']
        );

        return ApiResponse::success($opname, 'Draft stock opname berhasil dibuat.', 201);
    }

    public function postOpname(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeInventory($request, $tenantId, ['inventory.opname', 'inventory.manage']);

        $opname = $this->opnameService->post(
            tenantId: $tenantId,
            opnameId: $id,
            userId: (int) $auth['user']->id,
            allowedWarehouseIds: $auth['allowedWarehouseIds']
        );

        return ApiResponse::success($opname, 'Stock opname berhasil diposting.');
    }

    // =========================================================================
    // MINIMUM STOCK
    // =========================================================================

    public function listMinimumStock(Request $request): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeInventory($request, $tenantId, ['inventory.view', 'inventory.manage']);

        $result = $this->queryService->balances($tenantId, $auth['allowedWarehouseIds'], $auth['canViewCost'], [
            'warehouse_id' => $request->query('warehouse_id'),
            'category_id' => $request->query('category_id'),
            'search' => $request->query('search', $request->query('q')),
            'stock_status' => $request->query('stock_status', 'all'),
            'per_page' => $request->query('per_page', 50),
        ]);

        return ApiResponse::success([
            'items' => $result->items(),
            'pagination' => [
                'current_page' => $result->currentPage(),
                'last_page' => $result->lastPage(),
                'per_page' => $result->perPage(),
                'total' => $result->total(),
            ],
        ], 'Pengaturan stok minimum berhasil diambil.');
    }

    public function updateMinimumStock(Request $request, int $productId): JsonResponse
    {
        $tenantId = (int) $this->tenantContext->getTenantId();
        $auth = $this->authorizeInventory($request, $tenantId, ['inventory.manage', 'inventory.adjust']);

        $validated = $request->validate([
            'product_variant_id' => ['nullable', 'integer', 'min:1'],
            'warehouse_id' => ['nullable', 'integer', 'min:1'],
            'min_stock_qty' => ['required', 'numeric', 'min:0'],
        ]);

        $updated = $this->queryService->updateMinimumStock(
            tenantId: $tenantId,
            productId: $productId,
            variantId: isset($validated['product_variant_id']) ? (int) $validated['product_variant_id'] : null,
            warehouseId: isset($validated['warehouse_id']) ? (int) $validated['warehouse_id'] : null,
            minStockQty: $validated['min_stock_qty'],
            allowedWarehouseIds: $auth['allowedWarehouseIds'],
            branchId: $this->resolveBranchId($request),
            userId: (int) $auth['user']->id
        );

        return ApiResponse::success($updated, 'Stok minimum berhasil diperbarui.');
    }
}
