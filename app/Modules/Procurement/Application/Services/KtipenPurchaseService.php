<?php

namespace App\Modules\Procurement\Application\Services;

use App\Core\Database\OperationalLock;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductUnitConversion;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use App\Modules\Catalog\Domain\Models\Unit;
use App\Modules\Inventory\Application\Services\StockLedgerService;
use App\Modules\Inventory\Domain\Enums\StockMovementType;
use App\Modules\Procurement\Domain\Models\PurchaseOrder;
use App\Modules\Procurement\Domain\Models\PurchaseOrderItem;
use App\Modules\Procurement\Domain\Models\PurchaseReturn;
use App\Modules\Procurement\Domain\Models\PurchaseReturnItem;
use App\Modules\Procurement\Domain\Models\Supplier;
use App\Modules\Procurement\Domain\Models\SupplierPayment;
use App\Modules\SaaS\Domain\Models\Branch;
use App\Modules\Sales\Domain\Models\PaymentMethod;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class KtipenPurchaseService
{
    public function __construct(
        protected StockLedgerService $ledger
    ) {}

    public function list(
        int $tenantId,
        array $allowedBranchIds,
        array $allowedWarehouseIds,
        bool $canViewCost,
        array $filters = []
    ): LengthAwarePaginator {
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 20)));
        $search = trim((string) ($filters['search'] ?? $filters['q'] ?? ''));
        $status = (string) ($filters['status'] ?? '');
        $supplierId = !empty($filters['supplier_id']) ? (int) $filters['supplier_id'] : null;

        $query = PurchaseOrder::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->with([
                'supplier:id,code,name,phone',
                'branch:id,code,name',
                'warehouse:id,code,name',
                'creator:id,name',
            ])
            ->withCount('items')
            ->orderByDesc('id');

        if (empty($allowedBranchIds) || empty($allowedWarehouseIds)) {
            $query->whereRaw('1 = 0');
        } else {
            $query->whereIn('branch_id', $allowedBranchIds)
                ->whereIn('warehouse_id', $allowedWarehouseIds);
        }

        if ($supplierId !== null) {
            $query->where('supplier_id', $supplierId);
        }

        if (in_array($status, ['draft', 'received', 'cancelled'], true)) {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $query->where(function ($q) use ($escaped) {
                $q->where('po_number', 'like', "%{$escaped}%")
                    ->orWhereHas('supplier', fn ($sq) => $sq->where('name', 'like', "%{$escaped}%"));
            });
        }

        $paginator = $query->paginate($perPage);
        if (!$canViewCost) {
            $paginator->getCollection()->transform(fn (PurchaseOrder $po) => $this->maskCost($po, false));
        }

        return $paginator;
    }

    public function show(
        int $tenantId,
        int $purchaseId,
        array $allowedBranchIds,
        array $allowedWarehouseIds,
        bool $canViewCost
    ): PurchaseOrder {
        $po = PurchaseOrder::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $purchaseId)
            ->with([
                'supplier:id,code,name,phone,address',
                'branch:id,code,name',
                'warehouse:id,code,name',
                'creator:id,name',
                'items',
                'returns.items',
                'payments.paymentMethod:id,code,name,type,is_cash',
            ])
            ->firstOrFail();

        if (
            !in_array((int) $po->branch_id, $allowedBranchIds, true)
            || !in_array((int) $po->warehouse_id, $allowedWarehouseIds, true)
        ) {
            abort(403, 'Anda tidak memiliki akses ke cabang atau gudang pada dokumen pembelian ini.');
        }

        return $this->maskCost($po, $canViewCost);
    }

    public function createDraft(
        int $tenantId,
        int $userId,
        array $data,
        array $allowedBranchIds,
        array $allowedWarehouseIds
    ): PurchaseOrder {
        $branchId = (int) $data['branch_id'];
        $warehouseId = (int) $data['warehouse_id'];
        $supplierId = (int) $data['supplier_id'];

        $this->validateHeaderScope($tenantId, $branchId, $warehouseId, $supplierId, $allowedBranchIds, $allowedWarehouseIds);
        [$preparedItems, $subtotal, $discountTotal, $grandTotal] = $this->prepareItems($tenantId, $data['items'] ?? [], $data['discount_amount'] ?? 0);

        $po = DB::connection('operational')->transaction(function () use (
            $tenantId,
            $userId,
            $branchId,
            $warehouseId,
            $supplierId,
            $data,
            $preparedItems,
            $subtotal,
            $discountTotal,
            $grandTotal
        ): PurchaseOrder {
            $poNumber = $this->nextDocumentNumber($tenantId, 'purchase_order', 'PUR');

            $po = PurchaseOrder::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'branch_id' => $branchId,
                'warehouse_id' => $warehouseId,
                'supplier_id' => $supplierId,
                'po_number' => $poNumber,
                'po_date' => $data['po_date'] ?? now()->toDateString(),
                'expected_date' => $data['expected_date'] ?? null,
                'subtotal' => $subtotal,
                'discount_amount' => $discountTotal,
                'total_amount' => $grandTotal,
                'paid_amount' => '0.0000',
                'payment_status' => 'unpaid',
                'status' => 'draft',
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) : null,
                'created_by' => $userId,
            ]);

            foreach ($preparedItems as $item) {
                PurchaseOrderItem::withoutGlobalScopes()->create(array_merge($item, [
                    'tenant_id' => $tenantId,
                    'purchase_order_id' => $po->id,
                ]));
            }

            return $po->load(['supplier:id,code,name', 'branch:id,code,name', 'warehouse:id,code,name', 'items']);
        });

        $this->logAudit($tenantId, $branchId, $userId, 'PURCHASE_DRAFT_CREATED', 'PurchaseOrder', $po->id, "Membuat draft pembelian {$po->po_number} total {$grandTotal}.");

        return $po;
    }

    public function updateDraft(
        int $tenantId,
        int $purchaseId,
        int $userId,
        array $data,
        array $allowedBranchIds,
        array $allowedWarehouseIds
    ): PurchaseOrder {
        $po = $this->show($tenantId, $purchaseId, $allowedBranchIds, $allowedWarehouseIds, true);

        if ($po->status !== 'draft') {
            throw ValidationException::withMessages([
                'status' => ["Dokumen pembelian {$po->po_number} berstatus '{$po->status}' dan tidak dapat diubah."],
            ]);
        }

        $branchId = isset($data['branch_id']) ? (int) $data['branch_id'] : (int) $po->branch_id;
        $warehouseId = isset($data['warehouse_id']) ? (int) $data['warehouse_id'] : (int) $po->warehouse_id;
        $supplierId = isset($data['supplier_id']) ? (int) $data['supplier_id'] : (int) $po->supplier_id;

        $this->validateHeaderScope($tenantId, $branchId, $warehouseId, $supplierId, $allowedBranchIds, $allowedWarehouseIds);
        [$preparedItems, $subtotal, $discountTotal, $grandTotal] = $this->prepareItems($tenantId, $data['items'] ?? [], $data['discount_amount'] ?? $po->discount_amount);

        $updated = DB::connection('operational')->transaction(function () use (
            $tenantId,
            $po,
            $branchId,
            $warehouseId,
            $supplierId,
            $data,
            $preparedItems,
            $subtotal,
            $discountTotal,
            $grandTotal
        ): PurchaseOrder {
            $locked = PurchaseOrder::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('id', $po->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages(['status' => ['Hanya draft pembelian yang dapat diubah.']]);
            }

            $locked->update([
                'branch_id' => $branchId,
                'warehouse_id' => $warehouseId,
                'supplier_id' => $supplierId,
                'po_date' => $data['po_date'] ?? $locked->po_date,
                'expected_date' => $data['expected_date'] ?? $locked->expected_date,
                'subtotal' => $subtotal,
                'discount_amount' => $discountTotal,
                'total_amount' => $grandTotal,
                'notes' => array_key_exists('notes', $data) ? ($data['notes'] !== null ? trim((string) $data['notes']) : null) : $locked->notes,
            ]);

            PurchaseOrderItem::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('purchase_order_id', $locked->id)->delete();
            foreach ($preparedItems as $item) {
                PurchaseOrderItem::withoutGlobalScopes()->create(array_merge($item, [
                    'tenant_id' => $tenantId,
                    'purchase_order_id' => $locked->id,
                ]));
            }

            return $locked->fresh(['supplier:id,code,name', 'branch:id,code,name', 'warehouse:id,code,name', 'items']);
        });

        $this->logAudit($tenantId, $branchId, $userId, 'PURCHASE_DRAFT_UPDATED', 'PurchaseOrder', $updated->id, "Memperbarui draft pembelian {$updated->po_number}.");

        return $updated;
    }

    /**
     * Penerimaan barang atomik via StockLedgerService::postInWithinTransaction().
     * Dilindungi OperationalLock + lockForUpdate untuk mencegah double receipt paralel.
     */
    public function receive(
        int $tenantId,
        int $purchaseId,
        int $userId,
        array $allowedBranchIds,
        array $allowedWarehouseIds
    ): PurchaseOrder {
        $preview = $this->show($tenantId, $purchaseId, $allowedBranchIds, $allowedWarehouseIds, true);

        return OperationalLock::run("ktipen_po_rcv_{$tenantId}_{$preview->id}", function () use ($tenantId, $preview, $userId): PurchaseOrder {
            $received = DB::connection('operational')->transaction(function () use ($tenantId, $preview, $userId): PurchaseOrder {
                $po = PurchaseOrder::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('id', $preview->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($po->status !== 'draft') {
                    throw ValidationException::withMessages([
                        'status' => ["Pembelian {$po->po_number} berstatus '{$po->status}' dan tidak dapat diterima ulang."],
                    ]);
                }

                $this->ledger->resolveActiveWarehouse($tenantId, (int) $po->warehouse_id);

                $items = PurchaseOrderItem::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('purchase_order_id', $po->id)
                    ->orderBy('product_variant_id')
                    ->get();

                if ($items->isEmpty()) {
                    throw ValidationException::withMessages(['items' => ['Dokumen pembelian tidak memiliki item.']]);
                }

                foreach ($items as $item) {
                    $resolved = $this->ledger->resolveStockableVariant($tenantId, $item->product_id, (int) $item->product_variant_id);
                    $baseQty = bccomp((string) $item->base_quantity, '0', 4) > 0
                        ? $this->ledger->toDecimal($item->base_quantity, 4)
                        : $this->ledger->toDecimal($item->ordered_qty, 4);

                    // Effective unit cost in base unit = item subtotal / base_quantity (handles conversion & item discount cleanly)
                    $unitCostBase = bccomp($baseQty, '0', 4) > 0
                        ? $this->ledger->roundDecimal(bcdiv((string) $item->subtotal, $baseQty, 8), 4)
                        : '0.0000';

                    $this->ledger->postInWithinTransaction(
                        tenantId: $tenantId,
                        warehouseId: (int) $po->warehouse_id,
                        product: $resolved['product'],
                        variant: $resolved['variant'],
                        qtyBase: $baseQty,
                        unitCostBase: $unitCostBase,
                        movementType: StockMovementType::STOCK_IN,
                        branchId: (int) $po->branch_id,
                        refType: 'purchase_orders',
                        refId: (int) $po->id,
                        userId: $userId,
                        notes: "Penerimaan pembelian {$po->po_number}"
                    );

                    $item->update(['received_qty' => $item->ordered_qty]);
                }

                $po->update([
                    'status' => 'received',
                    'approved_by' => $userId,
                    'received_by' => $userId,
                    'received_at' => now(),
                ]);

                return $po->fresh(['supplier:id,code,name', 'branch:id,code,name', 'warehouse:id,code,name', 'items']);
            });

            $this->logAudit($tenantId, (int) $received->branch_id, $userId, 'PURCHASE_RECEIVED', 'PurchaseOrder', $received->id, "Menerima barang pembelian {$received->po_number} ke gudang #{$received->warehouse_id}.");

            return $received;
        });
    }

    public function cancelDraft(
        int $tenantId,
        int $purchaseId,
        int $userId,
        array $allowedBranchIds,
        array $allowedWarehouseIds
    ): PurchaseOrder {
        $preview = $this->show($tenantId, $purchaseId, $allowedBranchIds, $allowedWarehouseIds, true);

        return DB::connection('operational')->transaction(function () use ($tenantId, $preview, $userId): PurchaseOrder {
            $po = PurchaseOrder::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('id', $preview->id)->lockForUpdate()->firstOrFail();

            if ($po->status !== 'draft') {
                throw ValidationException::withMessages([
                    'status' => ['Hanya draft pembelian yang dapat dibatalkan. Dokumen yang sudah diterima tidak dapat dibatalkan atau dihapus.'],
                ]);
            }

            $po->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
            ]);

            $this->logAudit($tenantId, (int) $po->branch_id, $userId, 'PURCHASE_CANCELLED', 'PurchaseOrder', $po->id, "Membatalkan draft pembelian {$po->po_number}.");

            return $po->fresh(['supplier:id,code,name', 'items']);
        });
    }

    public function processReturn(
        int $tenantId,
        int $purchaseId,
        int $userId,
        array $payload,
        array $allowedBranchIds,
        array $allowedWarehouseIds
    ): PurchaseReturn {
        $preview = $this->show($tenantId, $purchaseId, $allowedBranchIds, $allowedWarehouseIds, true);

        return OperationalLock::run("ktipen_po_ret_{$tenantId}_{$preview->id}", function () use ($tenantId, $preview, $userId, $payload): PurchaseReturn {
            return DB::connection('operational')->transaction(function () use ($tenantId, $preview, $userId, $payload): PurchaseReturn {
                $po = PurchaseOrder::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('id', $preview->id)
                    ->with('items')
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($po->status !== 'received') {
                    throw ValidationException::withMessages(['status' => ['Retur pembelian hanya dapat dilakukan pada pembelian berstatus received.']]);
                }

                $rows = $payload['items'] ?? [];
                if (empty($rows)) {
                    throw ValidationException::withMessages(['items' => ['Minimal satu item diperlukan untuk retur pembelian.']]);
                }

                $prepared = [];
                $totalReturn = '0.0000';

                foreach ($rows as $row) {
                    $poItemId = (int) $row['purchase_order_item_id'];
                    $poItem = $po->items->firstWhere('id', $poItemId);
                    if (!$poItem) {
                        throw ValidationException::withMessages(['items' => ["Item pembelian #{$poItemId} tidak ditemukan pada dokumen ini."]]);
                    }

                    $retQty = $this->ledger->toDecimal($row['quantity'] ?? 0, 4);
                    if (bccomp($retQty, '0', 4) <= 0) {
                        throw ValidationException::withMessages(['items' => ['Kuantitas retur harus lebih besar dari nol.']]);
                    }

                    $alreadyReturned = $this->ledger->toDecimal(
                        PurchaseReturnItem::withoutGlobalScopes()
                            ->where('tenant_id', $tenantId)
                            ->where('purchase_order_item_id', $poItem->id)
                            ->sum('quantity'),
                        4
                    );

                    $remaining = bcsub((string) $poItem->received_qty, $alreadyReturned, 4);
                    if (bccomp($retQty, $remaining, 4) > 0) {
                        throw ValidationException::withMessages([
                            'items' => ["Jumlah retur ({$retQty}) melebihi sisa kuantitas yang dapat diretur ({$remaining})."],
                        ]);
                    }

                    $factor = bccomp((string) $poItem->conversion_factor_snapshot, '0', 6) > 0
                        ? $this->ledger->toDecimal($poItem->conversion_factor_snapshot, 6)
                        : '1.000000';
                    $retBaseQty = $this->ledger->roundDecimal(bcmul($retQty, $factor, 8), 4);
                    $netUnitCost = bcdiv((string) $poItem->subtotal, (string) $poItem->ordered_qty, 8);
                    $retSubtotal = $this->ledger->roundDecimal(bcmul($retQty, $netUnitCost, 8), 4);
                    $totalReturn = bcadd($totalReturn, $retSubtotal, 4);

                    $prepared[] = [
                        'po_item' => $poItem,
                        'quantity' => $retQty,
                        'base_quantity' => $retBaseQty,
                        'unit_cost' => $this->ledger->roundDecimal($netUnitCost, 4),
                        'subtotal' => $retSubtotal,
                        'notes' => isset($row['notes']) ? trim((string) $row['notes']) : null,
                    ];
                }

                $retNumber = $this->nextDocumentNumber($tenantId, 'purchase_return', 'PRT');

                $pr = PurchaseReturn::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'branch_id' => $po->branch_id,
                    'warehouse_id' => $po->warehouse_id,
                    'purchase_order_id' => $po->id,
                    'supplier_id' => $po->supplier_id,
                    'return_number' => $retNumber,
                    'return_date' => $payload['return_date'] ?? now()->toDateString(),
                    'reason' => trim((string) $payload['reason']),
                    'total_amount' => $totalReturn,
                    'status' => 'completed',
                    'notes' => isset($payload['notes']) ? trim((string) $payload['notes']) : null,
                    'user_id' => $userId,
                ]);

                foreach ($prepared as $pItem) {
                    $poItem = $pItem['po_item'];
                    $resolved = $this->ledger->resolveStockableVariant($tenantId, $poItem->product_id, (int) $poItem->product_variant_id);

                    // Deduct from warehouse via StockLedgerService (strictly blocks negative stock!)
                    $this->ledger->postOutWithinTransaction(
                        tenantId: $tenantId,
                        warehouseId: (int) $po->warehouse_id,
                        product: $resolved['product'],
                        variant: $resolved['variant'],
                        qtyBase: $pItem['base_quantity'],
                        movementType: StockMovementType::STOCK_OUT,
                        branchId: (int) $po->branch_id,
                        refType: 'purchase_returns',
                        refId: (int) $pr->id,
                        userId: $userId,
                        notes: "Retur pembelian {$retNumber} ({$po->po_number})"
                    );

                    PurchaseReturnItem::withoutGlobalScopes()->create([
                        'tenant_id' => $tenantId,
                        'purchase_return_id' => $pr->id,
                        'purchase_order_item_id' => $poItem->id,
                        'product_id' => $poItem->product_id,
                        'product_variant_id' => $poItem->product_variant_id,
                        'quantity' => $pItem['quantity'],
                        'base_quantity' => $pItem['base_quantity'],
                        'unit_cost' => $pItem['unit_cost'],
                        'subtotal' => $pItem['subtotal'],
                        'notes' => $pItem['notes'],
                    ]);
                }

                $this->logAudit($tenantId, (int) $po->branch_id, $userId, 'PURCHASE_RETURN_PROCESSED', 'PurchaseReturn', $pr->id, "Memproses retur pembelian {$retNumber} untuk {$po->po_number} total {$totalReturn}.");

                return $pr->load('items');
            });
        });
    }

    public function recordPayment(
        int $tenantId,
        int $purchaseId,
        int $userId,
        array $data,
        array $allowedBranchIds,
        array $allowedWarehouseIds
    ): SupplierPayment {
        $preview = $this->show($tenantId, $purchaseId, $allowedBranchIds, $allowedWarehouseIds, true);

        return OperationalLock::run("ktipen_po_pay_{$tenantId}_{$preview->id}", function () use ($tenantId, $preview, $userId, $data): SupplierPayment {
            return DB::connection('operational')->transaction(function () use ($tenantId, $preview, $userId, $data): SupplierPayment {
                $po = PurchaseOrder::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('id', $preview->id)->lockForUpdate()->firstOrFail();

                if ($po->status === 'cancelled') {
                    throw ValidationException::withMessages(['status' => ['Pembelian yang dibatalkan tidak dapat dicatat pembayarannya.']]);
                }

                $amount = $this->ledger->toDecimal($data['amount'] ?? 0, 4);
                if (bccomp($amount, '0', 4) <= 0) {
                    throw ValidationException::withMessages(['amount' => ['Nominal pembayaran harus lebih besar dari nol.']]);
                }

                $remaining = bcsub((string) $po->total_amount, (string) $po->paid_amount, 4);
                if (bccomp($amount, $remaining, 4) > 0) {
                    throw ValidationException::withMessages([
                        'amount' => ["Nominal pembayaran ({$amount}) melebihi sisa tagihan ({$remaining})."],
                    ]);
                }

                $pm = PaymentMethod::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('id', (int) $data['payment_method_id'])
                    ->where('is_active', true)
                    ->first();
                if (!$pm) {
                    throw ValidationException::withMessages(['payment_method_id' => ['Metode pembayaran tidak ditemukan atau nonaktif.']]);
                }

                $payNumber = $this->nextDocumentNumber($tenantId, 'supplier_payment', 'SPY');

                $payment = SupplierPayment::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'branch_id' => $po->branch_id,
                    'purchase_order_id' => $po->id,
                    'supplier_id' => $po->supplier_id,
                    'payment_method_id' => $pm->id,
                    'payment_number' => $payNumber,
                    'payment_date' => $data['payment_date'] ?? now()->toDateString(),
                    'amount' => $amount,
                    'reference_number' => isset($data['reference_number']) ? trim((string) $data['reference_number']) : null,
                    'notes' => isset($data['notes']) ? trim((string) $data['notes']) : null,
                    'user_id' => $userId,
                ]);

                $newPaid = bcadd((string) $po->paid_amount, $amount, 4);
                $paymentStatus = bccomp($newPaid, (string) $po->total_amount, 4) >= 0 ? 'paid' : 'partially_paid';

                $po->update([
                    'paid_amount' => $newPaid,
                    'payment_status' => $paymentStatus,
                ]);

                $this->logAudit($tenantId, (int) $po->branch_id, $userId, 'SUPPLIER_PAYMENT_RECORDED', 'SupplierPayment', $payment->id, "Mencatat pembayaran supplier {$payNumber} sebesar {$amount} untuk {$po->po_number}.");

                return $payment->load('paymentMethod:id,code,name,type,is_cash');
            });
        });
    }

    private function validateHeaderScope(
        int $tenantId,
        int $branchId,
        int $warehouseId,
        int $supplierId,
        array $allowedBranchIds,
        array $allowedWarehouseIds
    ): void {
        if (!in_array($branchId, $allowedBranchIds, true)) {
            abort(403, 'Anda tidak memiliki akses ke cabang ini.');
        }
        if (!in_array($warehouseId, $allowedWarehouseIds, true)) {
            abort(403, 'Anda tidak memiliki akses ke gudang ini.');
        }

        $branchOk = Branch::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('id', $branchId)->where('status', 'active')->exists();
        if (!$branchOk) {
            throw ValidationException::withMessages(['branch_id' => ['Cabang tidak ditemukan atau nonaktif.']]);
        }

        $this->ledger->resolveActiveWarehouse($tenantId, $warehouseId);

        $supplier = Supplier::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('id', $supplierId)->first();
        if (!$supplier || !$supplier->is_active) {
            throw ValidationException::withMessages(['supplier_id' => ['Supplier tidak ditemukan atau berstatus nonaktif.']]);
        }
    }

    /**
     * @return array{0: array, 1: string, 2: string, 3: string}
     */
    private function prepareItems(int $tenantId, array $rawItems, mixed $orderDiscountRaw): array
    {
        if (empty($rawItems)) {
            throw ValidationException::withMessages(['items' => ['Minimal satu item produk diperlukan untuk pembelian.']]);
        }

        $prepared = [];
        $subtotalSum = '0.0000';
        $itemDiscountSum = '0.0000';

        foreach ($rawItems as $row) {
            $resolved = $this->ledger->resolveStockableVariant(
                $tenantId,
                isset($row['product_id']) ? (int) $row['product_id'] : null,
                isset($row['product_variant_id']) ? (int) $row['product_variant_id'] : null
            );
            /** @var Product $product */
            $product = $resolved['product'];
            /** @var ProductVariant $variant */
            $variant = $resolved['variant'];

            $qty = $this->ledger->toDecimal($row['quantity'] ?? 0, 4);
            if (bccomp($qty, '0', 4) <= 0) {
                throw ValidationException::withMessages(['items' => ['Kuantitas pembelian harus lebih besar dari nol.']]);
            }

            $unitCost = $this->ledger->toDecimal($row['unit_cost'] ?? 0, 4);
            if (bccomp($unitCost, '0', 4) < 0) {
                throw ValidationException::withMessages(['items' => ['Harga beli tidak boleh bernilai negatif.']]);
            }

            $unitId = !empty($row['unit_id']) ? (int) $row['unit_id'] : (int) $variant->base_unit_id;
            $unit = $unitId > 0 ? Unit::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('id', $unitId)->first() : null;
            $factor = '1.000000';

            if ($unitId > 0 && $variant->base_unit_id && $unitId !== (int) $variant->base_unit_id) {
                $conv = ProductUnitConversion::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('product_id', $product->id)
                    ->where('unit_id', $unitId)
                    ->where('is_active', true)
                    ->first();
                if (!$conv || bccomp((string) $conv->conversion_factor, '0', 6) <= 0) {
                    throw ValidationException::withMessages(['items' => ["Satuan pembelian tidak valid untuk produk '{$product->product_name}'."]]);
                }
                $factor = $this->ledger->toDecimal($conv->conversion_factor, 6);
            }

            $baseQty = $this->ledger->roundDecimal(bcmul($qty, $factor, 8), 4);
            $grossLine = $this->ledger->roundDecimal(bcmul($qty, $unitCost, 8), 4);
            $itemDisc = $this->ledger->toDecimal($row['discount_amount'] ?? 0, 4);
            if (bccomp($itemDisc, '0', 4) < 0 || bccomp($itemDisc, $grossLine, 4) > 0) {
                throw ValidationException::withMessages(['items' => ['Diskon item pembelian tidak valid.']]);
            }

            $lineSubtotal = bcsub($grossLine, $itemDisc, 4);
            $subtotalSum = bcadd($subtotalSum, $grossLine, 4);
            $itemDiscountSum = bcadd($itemDiscountSum, $itemDisc, 4);

            $prepared[] = [
                'product_id' => $product->id,
                'product_variant_id' => $variant->id,
                'product_name_snapshot' => $product->product_name,
                'sku_snapshot' => $variant->sku,
                'variant_name_snapshot' => $variant->variant_name,
                'unit_id' => $unit?->id,
                'unit_symbol_snapshot' => $unit?->symbol ?? 'PCS',
                'conversion_factor_snapshot' => $factor,
                'ordered_qty' => $qty,
                'base_quantity' => $baseQty,
                'received_qty' => '0.0000',
                'unit_cost' => $unitCost,
                'discount_amount' => $itemDisc,
                'subtotal' => $lineSubtotal,
            ];
        }

        $orderDisc = $this->ledger->toDecimal($orderDiscountRaw ?? 0, 4);
        $afterItemDisc = bcsub($subtotalSum, $itemDiscountSum, 4);
        if (bccomp($orderDisc, '0', 4) < 0 || bccomp($orderDisc, $afterItemDisc, 4) > 0) {
            throw ValidationException::withMessages(['discount_amount' => ['Diskon pembelian tidak valid.']]);
        }

        $totalDiscount = bcadd($itemDiscountSum, $orderDisc, 4);
        $grandTotal = bcsub($subtotalSum, $totalDiscount, 4);

        return [$prepared, $subtotalSum, $totalDiscount, $grandTotal];
    }

    private function maskCost(PurchaseOrder $po, bool $canViewCost): PurchaseOrder
    {
        if (!$canViewCost) {
            $po->setAttribute('subtotal', null);
            $po->setAttribute('total_amount', null);
            $po->setAttribute('paid_amount', null);
            if ($po->relationLoaded('items')) {
                foreach ($po->items as $item) {
                    $item->setAttribute('unit_cost', null);
                    $item->setAttribute('subtotal', null);
                }
            }
        }

        return $po;
    }

    private function nextDocumentNumber(int $tenantId, string $docType, string $prefix): string
    {
        $period = now()->format('Ym');
        $seq = DB::connection('operational')
            ->table('document_sequences')
            ->where('tenant_id', $tenantId)
            ->where('document_type', $docType)
            ->where('period_key', $period)
            ->lockForUpdate()
            ->first();

        if (!$seq) {
            DB::connection('operational')->table('document_sequences')->insert([
                'tenant_id' => $tenantId,
                'document_type' => $docType,
                'prefix' => $prefix,
                'period_key' => $period,
                'last_number' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $next = 1;
        } else {
            $next = (int) $seq->last_number + 1;
            DB::connection('operational')->table('document_sequences')->where('id', $seq->id)->update(['last_number' => $next, 'updated_at' => now()]);
        }

        return sprintf('%s-%s-%05d', $prefix, $period, $next);
    }

    private function logAudit(int $tenantId, int $branchId, int $userId, string $action, string $subjectType, int $subjectId, string $description): void
    {
        DB::connection('operational')->table('operational_audit_logs')->insert([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'user_id' => $userId,
            'module' => 'procurement',
            'action' => $action,
            'severity' => 'info',
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'description' => $description,
            'ip_address' => request()?->ip(),
            'created_at' => now(),
        ]);
    }
}
