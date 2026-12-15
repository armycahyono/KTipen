<?php

namespace App\Modules\Inventory\Application\Services;

use App\Core\Database\OperationalLock;
use App\Modules\Inventory\Domain\Enums\StockMovementType;
use App\Modules\Inventory\Domain\Models\StockAdjustment;
use App\Modules\Inventory\Domain\Models\StockAdjustmentItem;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockAdjustmentService
{
    public function __construct(
        protected StockLedgerService $ledger
    ) {}

    public function list(int $tenantId, array $allowedWarehouseIds, array $filters = []): LengthAwarePaginator
    {
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 20)));
        $status = (string) ($filters['status'] ?? '');
        $warehouseId = !empty($filters['warehouse_id']) ? (int) $filters['warehouse_id'] : null;

        $query = StockAdjustment::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->with([
                'warehouse:id,code,name',
                'creator:id,name',
                'items.product:id,product_code,product_name',
                'items.variant:id,sku,variant_name',
            ])
            ->orderByDesc('id');

        if (!empty($allowedWarehouseIds)) {
            $query->whereIn('warehouse_id', $allowedWarehouseIds);
        } else {
            $query->whereRaw('1 = 0');
        }

        if ($warehouseId !== null) {
            $query->where('warehouse_id', $warehouseId);
        }

        if (in_array($status, ['draft', 'posted', 'cancelled'], true)) {
            $query->where('status', $status);
        }

        return $query->paginate($perPage);
    }

    public function findOrFail(int $tenantId, int $adjustmentId, array $allowedWarehouseIds): StockAdjustment
    {
        $adj = StockAdjustment::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $adjustmentId)
            ->with([
                'warehouse:id,code,name',
                'creator:id,name',
                'items.product:id,product_code,product_name',
                'items.variant:id,sku,variant_name',
            ])
            ->firstOrFail();

        if (!in_array((int) $adj->warehouse_id, $allowedWarehouseIds, true)) {
            abort(403, 'Anda tidak memiliki akses ke gudang pada dokumen penyesuaian ini.');
        }

        return $adj;
    }

    public function createDraft(
        int $tenantId,
        int $warehouseId,
        string $reason,
        array $items,
        ?string $adjustmentDate,
        ?string $notes,
        ?int $branchId,
        ?int $userId,
        array $allowedWarehouseIds
    ): StockAdjustment {
        if (!in_array($warehouseId, $allowedWarehouseIds, true)) {
            abort(403, 'Anda tidak memiliki akses ke gudang ini.');
        }

        $this->ledger->resolveActiveWarehouse($tenantId, $warehouseId);

        if (empty($items)) {
            throw ValidationException::withMessages([
                'items' => ['Minimal satu item diperlukan untuk penyesuaian stok.'],
            ]);
        }

        $prepared = [];
        foreach ($items as $row) {
            $direction = ($row['direction'] ?? '') === 'out' ? 'out' : 'in';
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
                $direction === 'in' ? ($row['unit_cost'] ?? null) : null
            );

            $prepared[] = [
                'product' => $resolved['product'],
                'variant' => $resolved['variant'],
                'direction' => $direction,
                'qty_base' => $converted['qty_base'],
                'unit_cost_base' => $converted['unit_cost_base'],
                'notes' => isset($row['notes']) ? trim((string) $row['notes']) : null,
            ];
        }

        return DB::connection('operational')->transaction(function () use (
            $tenantId,
            $warehouseId,
            $reason,
            $prepared,
            $adjustmentDate,
            $notes,
            $branchId,
            $userId
        ): StockAdjustment {
            $number = $this->nextAdjustmentNumber($tenantId);

            $adj = StockAdjustment::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'branch_id' => $branchId,
                'warehouse_id' => $warehouseId,
                'adjustment_number' => $number,
                'adjustment_date' => $adjustmentDate ?: now()->toDateString(),
                'reason' => trim($reason),
                'status' => 'draft',
                'notes' => $notes,
                'created_by' => $userId,
            ]);

            foreach ($prepared as $item) {
                $totalCost = $item['direction'] === 'in'
                    ? $this->ledger->roundDecimal(bcmul($item['qty_base'], $item['unit_cost_base'], 8), 4)
                    : '0.0000';

                StockAdjustmentItem::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'stock_adjustment_id' => $adj->id,
                    'product_id' => $item['product']->id,
                    'product_variant_id' => $item['variant']->id,
                    'direction' => $item['direction'],
                    'quantity' => $item['qty_base'],
                    'unit_cost' => $item['unit_cost_base'],
                    'total_cost' => $totalCost,
                    'notes' => $item['notes'],
                ]);
            }

            return $adj->load([
                'warehouse:id,code,name',
                'items.product:id,product_code,product_name',
                'items.variant:id,sku,variant_name',
            ]);
        });
    }

    public function post(int $tenantId, int $adjustmentId, ?int $userId, array $allowedWarehouseIds): StockAdjustment
    {
        $preview = StockAdjustment::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $adjustmentId)
            ->firstOrFail();

        if (!in_array((int) $preview->warehouse_id, $allowedWarehouseIds, true)) {
            abort(403, 'Anda tidak memiliki akses ke gudang pada dokumen penyesuaian ini.');
        }

        return OperationalLock::run("ktipen_adj_{$tenantId}_{$preview->warehouse_id}", function () use ($tenantId, $adjustmentId, $userId): StockAdjustment {
            $posted = DB::connection('operational')->transaction(function () use ($tenantId, $adjustmentId, $userId): StockAdjustment {
                $adj = StockAdjustment::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('id', $adjustmentId)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($adj->status !== 'draft') {
                    throw ValidationException::withMessages([
                        'status' => ["Penyesuaian stok {$adj->adjustment_number} sudah berstatus '{$adj->status}' dan tidak dapat diposting ulang."],
                    ]);
                }

                $this->ledger->resolveActiveWarehouse($tenantId, (int) $adj->warehouse_id);

                $items = StockAdjustmentItem::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('stock_adjustment_id', $adj->id)
                    ->orderBy('product_variant_id')
                    ->get();

                foreach ($items as $item) {
                    $resolved = $this->ledger->resolveStockableVariant($tenantId, (int) $item->product_id, (int) $item->product_variant_id);
                    $qtyBase = $this->ledger->toDecimal($item->quantity, 4);

                    if ($item->direction === 'in') {
                        $unitCost = $this->ledger->toDecimal($item->unit_cost, 4);
                        $tx = $this->ledger->postInWithinTransaction(
                            tenantId: $tenantId,
                            warehouseId: (int) $adj->warehouse_id,
                            product: $resolved['product'],
                            variant: $resolved['variant'],
                            qtyBase: $qtyBase,
                            unitCostBase: $unitCost,
                            movementType: StockMovementType::ADJUSTMENT_IN,
                            branchId: $adj->branch_id,
                            refType: 'stock_adjustments',
                            refId: (int) $adj->id,
                            userId: $userId,
                            notes: "Penyesuaian masuk {$adj->adjustment_number}: {$adj->reason}"
                        );
                        $item->update([
                            'unit_cost' => $tx->items->first()?->unit_cost ?? $unitCost,
                            'total_cost' => $tx->items->first()?->total_cost ?? '0.0000',
                        ]);
                    } else {
                        $tx = $this->ledger->postOutWithinTransaction(
                            tenantId: $tenantId,
                            warehouseId: (int) $adj->warehouse_id,
                            product: $resolved['product'],
                            variant: $resolved['variant'],
                            qtyBase: $qtyBase,
                            movementType: StockMovementType::ADJUSTMENT_OUT,
                            branchId: $adj->branch_id,
                            refType: 'stock_adjustments',
                            refId: (int) $adj->id,
                            userId: $userId,
                            notes: "Penyesuaian keluar {$adj->adjustment_number}: {$adj->reason}"
                        );
                        $item->update([
                            'unit_cost' => $tx->items->first()?->unit_cost ?? '0.0000',
                            'total_cost' => $tx->items->first()?->total_cost ?? '0.0000',
                        ]);
                    }
                }

                $adj->update([
                    'status' => 'posted',
                    'posted_by' => $userId,
                    'posted_at' => now(),
                ]);

                return $adj->fresh([
                    'warehouse:id,code,name',
                    'items.product:id,product_code,product_name',
                    'items.variant:id,sku,variant_name',
                ]);
            });

            $this->ledger->logAudit(
                $tenantId,
                $posted->branch_id,
                $userId,
                'STOCK_ADJUSTMENT_POSTED',
                'StockAdjustment',
                $posted->id,
                "Memposting penyesuaian stok {$posted->adjustment_number} ({$posted->reason}).",
                ['status' => 'draft'],
                ['status' => 'posted']
            );

            return $posted;
        });
    }

    private function nextAdjustmentNumber(int $tenantId): string
    {
        $period = now()->format('Ym');
        $seq = DB::connection('operational')
            ->table('document_sequences')
            ->where('tenant_id', $tenantId)
            ->where('document_type', 'stock_adjustment')
            ->where('period_key', $period)
            ->lockForUpdate()
            ->first();

        if (!$seq) {
            DB::connection('operational')->table('document_sequences')->insert([
                'tenant_id' => $tenantId,
                'document_type' => 'stock_adjustment',
                'prefix' => 'ADJ',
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

        return sprintf('ADJ-%s-%05d', $period, $next);
    }
}
