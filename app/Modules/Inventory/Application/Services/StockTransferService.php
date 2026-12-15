<?php

namespace App\Modules\Inventory\Application\Services;

use App\Core\Database\OperationalLock;
use App\Modules\Inventory\Domain\Enums\StockMovementType;
use App\Modules\Inventory\Domain\Models\StockTransfer;
use App\Modules\Inventory\Domain\Models\StockTransferItem;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockTransferService
{
    public function __construct(
        protected StockLedgerService $ledger
    ) {}

    public function list(int $tenantId, array $allowedWarehouseIds, array $filters = []): LengthAwarePaginator
    {
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 20)));
        $status = (string) ($filters['status'] ?? '');
        $warehouseId = !empty($filters['warehouse_id']) ? (int) $filters['warehouse_id'] : null;

        $query = StockTransfer::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->with([
                'sourceWarehouse:id,code,name',
                'destinationWarehouse:id,code,name',
                'creator:id,name',
                'items.variant.product:id,product_code,product_name',
                'items.variant.baseUnit:id,symbol,name',
            ])
            ->orderByDesc('id');

        if (!empty($allowedWarehouseIds)) {
            $query->where(function ($q) use ($allowedWarehouseIds) {
                $q->whereIn('source_warehouse_id', $allowedWarehouseIds)
                    ->orWhereIn('destination_warehouse_id', $allowedWarehouseIds);
            });
        } else {
            $query->whereRaw('1 = 0');
        }

        if ($warehouseId !== null) {
            $query->where(function ($q) use ($warehouseId) {
                $q->where('source_warehouse_id', $warehouseId)
                    ->orWhere('destination_warehouse_id', $warehouseId);
            });
        }

        if (in_array($status, ['draft', 'posted', 'cancelled'], true)) {
            $query->where('status', $status);
        }

        return $query->paginate($perPage);
    }

    public function findOrFail(int $tenantId, int $transferId, array $allowedWarehouseIds): StockTransfer
    {
        $transfer = StockTransfer::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $transferId)
            ->with([
                'sourceWarehouse:id,code,name',
                'destinationWarehouse:id,code,name',
                'creator:id,name',
                'items.variant.product:id,product_code,product_name',
                'items.variant.baseUnit:id,symbol,name',
            ])
            ->firstOrFail();

        if (
            !in_array((int) $transfer->source_warehouse_id, $allowedWarehouseIds, true)
            && !in_array((int) $transfer->destination_warehouse_id, $allowedWarehouseIds, true)
        ) {
            abort(403, 'Anda tidak memiliki akses ke gudang pada dokumen transfer ini.');
        }

        return $transfer;
    }

    public function createDraft(
        int $tenantId,
        int $sourceWarehouseId,
        int $destinationWarehouseId,
        array $items,
        ?string $transferDate,
        ?string $notes,
        ?int $userId,
        array $allowedWarehouseIds
    ): StockTransfer {
        if ($sourceWarehouseId === $destinationWarehouseId) {
            throw ValidationException::withMessages([
                'destination_warehouse_id' => ['Gudang tujuan tidak boleh sama dengan gudang asal.'],
            ]);
        }

        if (
            !in_array($sourceWarehouseId, $allowedWarehouseIds, true)
            || !in_array($destinationWarehouseId, $allowedWarehouseIds, true)
        ) {
            abort(403, 'Anda harus memiliki akses ke gudang asal dan gudang tujuan untuk membuat transfer stok.');
        }

        $this->ledger->resolveActiveWarehouse($tenantId, $sourceWarehouseId);
        $this->ledger->resolveActiveWarehouse($tenantId, $destinationWarehouseId);

        if (empty($items)) {
            throw ValidationException::withMessages([
                'items' => ['Minimal satu produk diperlukan untuk transfer stok.'],
            ]);
        }

        $preparedItems = [];
        foreach ($items as $row) {
            $resolved = $this->ledger->resolveStockableVariant(
                $tenantId,
                isset($row['product_id']) ? (int) $row['product_id'] : null,
                isset($row['product_variant_id']) ? (int) $row['product_variant_id'] : null
            );
            $converted = $this->ledger->convertToBase(
                $tenantId,
                $resolved['variant'],
                $row['quantity'] ?? 0,
                isset($row['unit_id']) ? (int) $row['unit_id'] : null,
                null
            );

            $vId = (int) $resolved['variant']->id;
            if (isset($preparedItems[$vId])) {
                $preparedItems[$vId]['qty_base'] = $this->ledger->roundDecimal(
                    bcadd($preparedItems[$vId]['qty_base'], $converted['qty_base'], 6),
                    4
                );
            } else {
                $preparedItems[$vId] = [
                    'product' => $resolved['product'],
                    'variant' => $resolved['variant'],
                    'qty_base' => $converted['qty_base'],
                ];
            }
        }

        return DB::connection('operational')->transaction(function () use (
            $tenantId,
            $sourceWarehouseId,
            $destinationWarehouseId,
            $preparedItems,
            $transferDate,
            $notes,
            $userId
        ): StockTransfer {
            $number = $this->nextTransferNumber($tenantId);

            $transfer = StockTransfer::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'transfer_number' => $number,
                'source_warehouse_id' => $sourceWarehouseId,
                'destination_warehouse_id' => $destinationWarehouseId,
                'status' => 'draft',
                'transfer_date' => $transferDate ?: now()->toDateString(),
                'notes' => $notes,
                'created_by' => $userId,
            ]);

            foreach ($preparedItems as $item) {
                StockTransferItem::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'stock_transfer_id' => $transfer->id,
                    'product_variant_id' => $item['variant']->id,
                    'requested_qty' => $item['qty_base'],
                    'shipped_qty' => '0.0000',
                    'received_qty' => '0.0000',
                    'unit_cost' => '0.0000',
                ]);
            }

            return $transfer->load([
                'sourceWarehouse:id,code,name',
                'destinationWarehouse:id,code,name',
                'items.variant.product:id,product_code,product_name',
                'items.variant.baseUnit:id,symbol,name',
            ]);
        });
    }

    /**
     * Posting transfer secara atomik (OUT dari gudang asal + IN ke gudang tujuan dengan MAC identik).
     * Mengunci warehouse secara deterministik (urutan ID menaik) untuk mencegah deadlock.
     */
    public function post(int $tenantId, int $transferId, ?int $userId, array $allowedWarehouseIds, ?int $branchId = null): StockTransfer
    {
        $transferPreview = StockTransfer::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $transferId)
            ->firstOrFail();

        if (
            !in_array((int) $transferPreview->source_warehouse_id, $allowedWarehouseIds, true)
            || !in_array((int) $transferPreview->destination_warehouse_id, $allowedWarehouseIds, true)
        ) {
            abort(403, 'Anda harus memiliki akses ke gudang asal dan tujuan untuk memposting transfer.');
        }

        // Deterministic lock key across source/destination pair to serialize parallel transfers on same warehouses
        $whPair = [(int) $transferPreview->source_warehouse_id, (int) $transferPreview->destination_warehouse_id];
        sort($whPair);
        $lockKey = "ktipen_trf_{$tenantId}_{$whPair[0]}_{$whPair[1]}";

        return OperationalLock::run($lockKey, function () use ($tenantId, $transferId, $userId, $branchId): StockTransfer {
            $posted = DB::connection('operational')->transaction(function () use ($tenantId, $transferId, $userId, $branchId): StockTransfer {
                $transfer = StockTransfer::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('id', $transferId)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($transfer->status !== 'draft') {
                    throw ValidationException::withMessages([
                        'status' => ["Transfer {$transfer->transfer_number} berstatus '{$transfer->status}' dan tidak dapat diposting ulang."],
                    ]);
                }

                $this->ledger->resolveActiveWarehouse($tenantId, (int) $transfer->source_warehouse_id);
                $this->ledger->resolveActiveWarehouse($tenantId, (int) $transfer->destination_warehouse_id);

                $items = StockTransferItem::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('stock_transfer_id', $transfer->id)
                    ->orderBy('product_variant_id')
                    ->get();

                if ($items->isEmpty()) {
                    throw ValidationException::withMessages([
                        'items' => ['Dokumen transfer tidak memiliki item.'],
                    ]);
                }

                foreach ($items as $item) {
                    $resolved = $this->ledger->resolveStockableVariant($tenantId, null, (int) $item->product_variant_id);
                    $qtyBase = $this->ledger->toDecimal($item->requested_qty, 4);

                    // Lock both warehouse balances in deterministic warehouse_id ascending order to prevent DB deadlocks
                    $whIds = [(int) $transfer->source_warehouse_id, (int) $transfer->destination_warehouse_id];
                    sort($whIds);
                    foreach ($whIds as $wId) {
                        $this->ledger->lockOrCreateBalances($tenantId, $wId, $resolved['variant']);
                    }

                    // 1. Out from source at source MAC
                    $outTx = $this->ledger->postOutWithinTransaction(
                        tenantId: $tenantId,
                        warehouseId: (int) $transfer->source_warehouse_id,
                        product: $resolved['product'],
                        variant: $resolved['variant'],
                        qtyBase: $qtyBase,
                        movementType: StockMovementType::TRANSFER_OUT,
                        branchId: $branchId,
                        refType: 'stock_transfers',
                        refId: (int) $transfer->id,
                        userId: $userId,
                        notes: "Transfer keluar {$transfer->transfer_number}"
                    );

                    $carriedUnitCost = $this->ledger->toDecimal($outTx->items->first()?->unit_cost ?? 0, 4);

                    // 2. In to destination at exact carried MAC (preserves total tenant inventory value!)
                    $this->ledger->postInWithinTransaction(
                        tenantId: $tenantId,
                        warehouseId: (int) $transfer->destination_warehouse_id,
                        product: $resolved['product'],
                        variant: $resolved['variant'],
                        qtyBase: $qtyBase,
                        unitCostBase: $carriedUnitCost,
                        movementType: StockMovementType::TRANSFER_IN,
                        branchId: $branchId,
                        refType: 'stock_transfers',
                        refId: (int) $transfer->id,
                        userId: $userId,
                        notes: "Transfer masuk {$transfer->transfer_number}"
                    );

                    $item->update([
                        'shipped_qty' => $qtyBase,
                        'received_qty' => $qtyBase,
                        'unit_cost' => $carriedUnitCost,
                    ]);
                }

                $transfer->update([
                    'status' => 'posted',
                    'approved_by' => $userId,
                    'received_by' => $userId,
                    'posted_by' => $userId,
                    'posted_at' => now(),
                ]);

                return $transfer->fresh([
                    'sourceWarehouse:id,code,name',
                    'destinationWarehouse:id,code,name',
                    'items.variant.product:id,product_code,product_name',
                    'items.variant.baseUnit:id,symbol,name',
                ]);
            });

            $this->ledger->logAudit(
                $tenantId,
                $branchId,
                $userId,
                'STOCK_TRANSFER_POSTED',
                'StockTransfer',
                $posted->id,
                "Memposting transfer stok {$posted->transfer_number}.",
                ['status' => 'draft'],
                ['status' => 'posted']
            );

            return $posted;
        });
    }

    public function cancel(int $tenantId, int $transferId, ?int $userId, array $allowedWarehouseIds, ?int $branchId = null): StockTransfer
    {
        return DB::connection('operational')->transaction(function () use ($tenantId, $transferId, $userId, $allowedWarehouseIds, $branchId): StockTransfer {
            $transfer = StockTransfer::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('id', $transferId)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                !in_array((int) $transfer->source_warehouse_id, $allowedWarehouseIds, true)
                || !in_array((int) $transfer->destination_warehouse_id, $allowedWarehouseIds, true)
            ) {
                abort(403, 'Anda tidak memiliki akses untuk membatalkan transfer ini.');
            }

            if ($transfer->status !== 'draft') {
                throw ValidationException::withMessages([
                    'status' => ['Hanya transfer berstatus draft yang dapat dibatalkan.'],
                ]);
            }

            $transfer->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
            ]);

            $this->ledger->logAudit(
                $tenantId,
                $branchId,
                $userId,
                'STOCK_TRANSFER_CANCELLED',
                'StockTransfer',
                $transfer->id,
                "Membatalkan draft transfer {$transfer->transfer_number}.",
                ['status' => 'draft'],
                ['status' => 'cancelled']
            );

            return $transfer->fresh([
                'sourceWarehouse:id,code,name',
                'destinationWarehouse:id,code,name',
                'items.variant.product:id,product_code,product_name',
            ]);
        });
    }

    private function nextTransferNumber(int $tenantId): string
    {
        $period = now()->format('Ym');
        $seq = DB::connection('operational')
            ->table('document_sequences')
            ->where('tenant_id', $tenantId)
            ->where('document_type', 'stock_transfer')
            ->where('period_key', $period)
            ->lockForUpdate()
            ->first();

        if (!$seq) {
            DB::connection('operational')->table('document_sequences')->insert([
                'tenant_id' => $tenantId,
                'document_type' => 'stock_transfer',
                'prefix' => 'TRF',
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

        return sprintf('TRF-%s-%05d', $period, $next);
    }
}
