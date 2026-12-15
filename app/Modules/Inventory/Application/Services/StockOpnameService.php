<?php

namespace App\Modules\Inventory\Application\Services;

use App\Core\Database\OperationalLock;
use App\Modules\Inventory\Domain\Enums\StockMovementType;
use App\Modules\Inventory\Domain\Models\InventoryBalance;
use App\Modules\Inventory\Domain\Models\InventoryCostBalance;
use App\Modules\Inventory\Domain\Models\StockOpname;
use App\Modules\Inventory\Domain\Models\StockOpnameItem;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockOpnameService
{
    public function __construct(
        protected StockLedgerService $ledger
    ) {}

    public function list(int $tenantId, array $allowedWarehouseIds, array $filters = []): LengthAwarePaginator
    {
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 20)));
        $status = (string) ($filters['status'] ?? '');
        $warehouseId = !empty($filters['warehouse_id']) ? (int) $filters['warehouse_id'] : null;

        $query = StockOpname::withoutGlobalScopes()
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

    public function findOrFail(int $tenantId, int $opnameId, array $allowedWarehouseIds): StockOpname
    {
        $opname = StockOpname::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $opnameId)
            ->with([
                'warehouse:id,code,name',
                'creator:id,name',
                'items.product:id,product_code,product_name',
                'items.variant:id,sku,variant_name',
            ])
            ->firstOrFail();

        if (!in_array((int) $opname->warehouse_id, $allowedWarehouseIds, true)) {
            abort(403, 'Anda tidak memiliki akses ke gudang pada dokumen stock opname ini.');
        }

        return $opname;
    }

    /**
     * Membuat draft stock opname dengan snapshot system_qty saat draft dibuat.
     */
    public function createDraft(
        int $tenantId,
        int $warehouseId,
        array $items,
        ?string $opnameDate,
        ?string $notes,
        ?int $branchId,
        ?int $userId,
        array $allowedWarehouseIds
    ): StockOpname {
        if (!in_array($warehouseId, $allowedWarehouseIds, true)) {
            abort(403, 'Anda tidak memiliki akses ke gudang ini.');
        }

        $this->ledger->resolveActiveWarehouse($tenantId, $warehouseId);

        if (empty($items)) {
            throw ValidationException::withMessages([
                'items' => ['Minimal satu produk diperlukan untuk stock opname.'],
            ]);
        }

        $prepared = [];
        foreach ($items as $row) {
            $resolved = $this->ledger->resolveStockableVariant(
                $tenantId,
                isset($row['product_id']) ? (int) $row['product_id'] : null,
                isset($row['product_variant_id']) ? (int) $row['product_variant_id'] : null
            );

            $counted = $this->ledger->toDecimal($row['counted_qty'] ?? 0, 4);
            if (bccomp($counted, '0', 4) < 0) {
                throw ValidationException::withMessages([
                    'counted_qty' => ['Hasil hitung fisik tidak boleh bernilai negatif.'],
                ]);
            }

            $vId = (int) $resolved['variant']->id;
            $systemQty = $this->ledger->toDecimal(
                InventoryBalance::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('warehouse_id', $warehouseId)
                    ->where('product_variant_id', $vId)
                    ->value('on_hand_qty') ?? 0,
                4
            );
            $avgCost = $this->ledger->toDecimal(
                InventoryCostBalance::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('warehouse_id', $warehouseId)
                    ->where('product_variant_id', $vId)
                    ->value('average_unit_cost') ?? ($resolved['variant']->cost_price ?? 0),
                4
            );

            $diff = $this->ledger->roundDecimal(bcsub($counted, $systemQty, 6), 4);

            $prepared[$vId] = [
                'product' => $resolved['product'],
                'variant' => $resolved['variant'],
                'system_qty' => $systemQty,
                'counted_qty' => $counted,
                'difference_qty' => $diff,
                'unit_cost' => $avgCost,
                'notes' => isset($row['notes']) ? trim((string) $row['notes']) : null,
            ];
        }

        return DB::connection('operational')->transaction(function () use (
            $tenantId,
            $warehouseId,
            $prepared,
            $opnameDate,
            $notes,
            $branchId,
            $userId
        ): StockOpname {
            $number = $this->nextOpnameNumber($tenantId);

            $opname = StockOpname::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'branch_id' => $branchId,
                'warehouse_id' => $warehouseId,
                'opname_number' => $number,
                'opname_date' => $opnameDate ?: now()->toDateString(),
                'status' => 'draft',
                'notes' => $notes,
                'created_by' => $userId,
            ]);

            foreach ($prepared as $item) {
                StockOpnameItem::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'stock_opname_id' => $opname->id,
                    'product_id' => $item['product']->id,
                    'product_variant_id' => $item['variant']->id,
                    'system_qty' => $item['system_qty'],
                    'counted_qty' => $item['counted_qty'],
                    'difference_qty' => $item['difference_qty'],
                    'unit_cost' => $item['unit_cost'],
                    'notes' => $item['notes'],
                ]);
            }

            return $opname->load([
                'warehouse:id,code,name',
                'items.product:id,product_code,product_name',
                'items.variant:id,sku,variant_name',
            ]);
        });
    }

    /**
     * Memposting stock opname: memvalidasi snapshot system_qty tidak berubah diam-diam
     * lalu menghasilkan mutasi ledger adjustment_in / adjustment_out untuk setiap selisih.
     */
    public function post(int $tenantId, int $opnameId, ?int $userId, array $allowedWarehouseIds): StockOpname
    {
        $preview = StockOpname::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $opnameId)
            ->firstOrFail();

        if (!in_array((int) $preview->warehouse_id, $allowedWarehouseIds, true)) {
            abort(403, 'Anda tidak memiliki akses ke gudang pada dokumen stock opname ini.');
        }

        return OperationalLock::run("ktipen_opn_{$tenantId}_{$preview->warehouse_id}", function () use ($tenantId, $opnameId, $userId): StockOpname {
            $posted = DB::connection('operational')->transaction(function () use ($tenantId, $opnameId, $userId): StockOpname {
                $opname = StockOpname::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('id', $opnameId)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($opname->status !== 'draft') {
                    throw ValidationException::withMessages([
                        'status' => ["Stock opname {$opname->opname_number} sudah berstatus '{$opname->status}' dan tidak dapat diposting ulang."],
                    ]);
                }

                $this->ledger->resolveActiveWarehouse($tenantId, (int) $opname->warehouse_id);

                $items = StockOpnameItem::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('stock_opname_id', $opname->id)
                    ->orderBy('product_variant_id')
                    ->get();

                foreach ($items as $item) {
                    $resolved = $this->ledger->resolveStockableVariant($tenantId, (int) $item->product_id, (int) $item->product_variant_id);
                    [$balance, $costBalance] = $this->ledger->lockOrCreateBalances($tenantId, (int) $opname->warehouse_id, $resolved['variant']);

                    $currentSystemQty = $this->ledger->toDecimal($balance->on_hand_qty, 4);
                    $snapshotSystemQty = $this->ledger->toDecimal($item->system_qty, 4);

                    if (bccomp($currentSystemQty, $snapshotSystemQty, 4) !== 0) {
                        throw ValidationException::withMessages([
                            'snapshot' => ["Stok sistem untuk {$resolved['product']->product_name} ({$resolved['variant']->sku}) berubah sejak draft opname dibuat (snapshot: {$snapshotSystemQty}, saat ini: {$currentSystemQty}). Buat ulang draft opname agar mutasi baru tidak tertimpa."],
                        ]);
                    }

                    $diff = $this->ledger->roundDecimal(bcsub($this->ledger->toDecimal($item->counted_qty, 4), $currentSystemQty, 6), 4);
                    $cmp = bccomp($diff, '0', 4);

                    if ($cmp > 0) {
                        $unitCost = bccomp($this->ledger->toDecimal($costBalance->average_unit_cost, 4), '0', 4) > 0
                            ? $this->ledger->toDecimal($costBalance->average_unit_cost, 4)
                            : $this->ledger->toDecimal($item->unit_cost, 4);

                        $this->ledger->postInWithinTransaction(
                            tenantId: $tenantId,
                            warehouseId: (int) $opname->warehouse_id,
                            product: $resolved['product'],
                            variant: $resolved['variant'],
                            qtyBase: $diff,
                            unitCostBase: $unitCost,
                            movementType: StockMovementType::ADJUSTMENT_IN,
                            branchId: $opname->branch_id,
                            refType: 'stock_opnames',
                            refId: (int) $opname->id,
                            userId: $userId,
                            notes: "Selisih lebih stock opname {$opname->opname_number}"
                        );
                    } elseif ($cmp < 0) {
                        $absOut = $this->ledger->roundDecimal(bcmul($diff, '-1', 6), 4);
                        $this->ledger->postOutWithinTransaction(
                            tenantId: $tenantId,
                            warehouseId: (int) $opname->warehouse_id,
                            product: $resolved['product'],
                            variant: $resolved['variant'],
                            qtyBase: $absOut,
                            movementType: StockMovementType::ADJUSTMENT_OUT,
                            branchId: $opname->branch_id,
                            refType: 'stock_opnames',
                            refId: (int) $opname->id,
                            userId: $userId,
                            notes: "Selisih kurang stock opname {$opname->opname_number}"
                        );
                    }
                }

                $opname->update([
                    'status' => 'posted',
                    'posted_by' => $userId,
                    'posted_at' => now(),
                ]);

                return $opname->fresh([
                    'warehouse:id,code,name',
                    'items.product:id,product_code,product_name',
                    'items.variant:id,sku,variant_name',
                ]);
            });

            $this->ledger->logAudit(
                $tenantId,
                $posted->branch_id,
                $userId,
                'STOCK_OPNAME_POSTED',
                'StockOpname',
                $posted->id,
                "Memposting stock opname {$posted->opname_number}.",
                ['status' => 'draft'],
                ['status' => 'posted']
            );

            return $posted;
        });
    }

    private function nextOpnameNumber(int $tenantId): string
    {
        $period = now()->format('Ym');
        $seq = DB::connection('operational')
            ->table('document_sequences')
            ->where('tenant_id', $tenantId)
            ->where('document_type', 'stock_opname')
            ->where('period_key', $period)
            ->lockForUpdate()
            ->first();

        if (!$seq) {
            DB::connection('operational')->table('document_sequences')->insert([
                'tenant_id' => $tenantId,
                'document_type' => 'stock_opname',
                'prefix' => 'OPN',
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

        return sprintf('OPN-%s-%05d', $period, $next);
    }
}
