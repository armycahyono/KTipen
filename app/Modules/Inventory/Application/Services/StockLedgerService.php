<?php

namespace App\Modules\Inventory\Application\Services;

use App\Core\Database\OperationalLock;
use App\Core\Support\DocumentSequence;
use App\Modules\Inventory\Domain\Models\Warehouse;
use App\Modules\Catalog\Application\Services\UnitConversionService;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductUnitConversion;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use App\Modules\Catalog\Domain\Models\Unit;
use App\Modules\Inventory\Domain\Enums\StockMovementType;
use App\Modules\Inventory\Domain\Models\InventoryBalance;
use App\Modules\Inventory\Domain\Models\InventoryCostBalance;
use App\Modules\Inventory\Domain\Models\InventoryTransaction;
use App\Modules\Inventory\Domain\Models\InventoryTransactionItem;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockLedgerService
{
    public function __construct(
        protected UnitConversionService $unitConversion
    ) {}

    /**
     * Validasi produk & varian untuk mutasi stok (barang aktif & track_inventory=true).
     *
     * @return array{product: Product, variant: ProductVariant}
     */
    public function resolveStockableVariant(
        int $tenantId,
        ?int $productId,
        ?int $variantId,
        bool $allowInactive = false
    ): array {
        $variant = null;

        if ($variantId !== null && $variantId > 0) {
            $variant = ProductVariant::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('id', $variantId)
                ->first();
        } elseif ($productId !== null && $productId > 0) {
            $variant = ProductVariant::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('product_id', $productId)
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->first();
        }

        if (!$variant) {
            throw ValidationException::withMessages([
                'product_variant_id' => ['Produk atau varian tidak ditemukan pada tenant ini.'],
            ]);
        }

        if ($productId !== null && $productId > 0 && (int) $variant->product_id !== $productId) {
            throw ValidationException::withMessages([
                'product_variant_id' => ['Varian tidak sesuai dengan produk yang dipilih.'],
            ]);
        }

        $product = Product::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $variant->product_id)
            ->first();

        if (!$product) {
            throw ValidationException::withMessages([
                'product_id' => ['Produk tidak ditemukan pada tenant ini.'],
            ]);
        }

        if ($product->product_type === 'service' || !$product->track_inventory) {
            throw ValidationException::withMessages([
                'product_id' => ["Produk '{$product->product_name}' bertipe jasa atau tidak melacak inventori sehingga tidak dapat menerima mutasi stok."],
            ]);
        }

        if (!$allowInactive && (!$product->is_active || !$variant->is_active)) {
            throw ValidationException::withMessages([
                'product_id' => ["Produk atau varian '{$product->product_name}' berstatus nonaktif dan tidak dapat menerima mutasi stok baru."],
            ]);
        }

        return ['product' => $product, 'variant' => $variant];
    }

    public function resolveActiveWarehouse(int $tenantId, int $warehouseId): Warehouse
    {
        $warehouse = Warehouse::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $warehouseId)
            ->first();

        if (!$warehouse) {
            throw ValidationException::withMessages([
                'warehouse_id' => ['Gudang tidak ditemukan pada tenant ini.'],
            ]);
        }

        if ($warehouse->status !== 'active') {
            throw ValidationException::withMessages([
                'warehouse_id' => ["Gudang '{$warehouse->name}' berstatus nonaktif."],
            ]);
        }

        return $warehouse;
    }

    /**
     * Konversi kuantitas & harga modal dari satuan input ke satuan dasar menggunakan bcmath.
     *
     * @return array{qty_base: string, unit_cost_base: string, factor: string}
     */
    public function convertToBase(
        int $tenantId,
        ProductVariant $variant,
        mixed $quantity,
        ?int $unitId = null,
        mixed $unitCost = null
    ): array {
        $qtyStr = $this->toDecimal($quantity, 6);
        if (bccomp($qtyStr, '0', 6) <= 0) {
            throw ValidationException::withMessages([
                'quantity' => ['Kuantitas mutasi stok harus lebih besar dari nol.'],
            ]);
        }

        $costStr = $unitCost !== null && $unitCost !== ''
            ? $this->toDecimal($unitCost, 6)
            : null;
        if ($costStr !== null && bccomp($costStr, '0', 6) < 0) {
            throw ValidationException::withMessages([
                'unit_cost' => ['Harga modal tidak boleh bernilai negatif.'],
            ]);
        }

        $effectiveUnitId = $unitId ?: (int) $variant->base_unit_id;
        $factor = '1.000000';

        if ($effectiveUnitId > 0 && $variant->base_unit_id && $effectiveUnitId !== (int) $variant->base_unit_id) {
            $unitExists = Unit::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('id', $effectiveUnitId)
                ->exists();
            if (!$unitExists) {
                throw ValidationException::withMessages([
                    'unit_id' => ['Satuan tidak ditemukan pada tenant ini.'],
                ]);
            }

            $conversion = ProductUnitConversion::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('product_id', $variant->product_id)
                ->where('unit_id', $effectiveUnitId)
                ->where('is_active', true)
                ->first();

            if (!$conversion || bccomp((string) $conversion->conversion_factor, '0', 6) <= 0) {
                throw ValidationException::withMessages([
                    'unit_id' => ['Satuan alternatif tidak terdaftar atau memiliki faktor konversi tidak valid untuk produk ini.'],
                ]);
            }

            $factor = $this->toDecimal($conversion->conversion_factor, 6);
        }

        $qtyBase = $this->roundDecimal(bcmul($qtyStr, $factor, 8), 4);
        $unitCostBase = $costStr !== null
            ? $this->roundDecimal(bcdiv($costStr, $factor, 8), 4)
            : $this->roundDecimal((string) ($variant->cost_price ?? '0'), 4);

        return [
            'qty_base' => $qtyBase,
            'unit_cost_base' => $unitCostBase,
            'factor' => $factor,
        ];
    }

    /**
     * Opening Stock: mencegah duplikasi opening_stock untuk kombinasi (tenant, warehouse, variant).
     */
    public function recordOpeningStock(
        int $tenantId,
        int $warehouseId,
        ?int $productId,
        ?int $variantId,
        mixed $quantity,
        mixed $unitCost,
        ?int $unitId = null,
        ?int $branchId = null,
        ?int $userId = null,
        ?string $transactionDate = null,
        ?string $notes = null
    ): InventoryTransaction {
        $this->resolveActiveWarehouse($tenantId, $warehouseId);
        $resolved = $this->resolveStockableVariant($tenantId, $productId, $variantId);
        $variant = $resolved['variant'];
        $converted = $this->convertToBase($tenantId, $variant, $quantity, $unitId, $unitCost);

        return OperationalLock::run("ktipen_inv_{$tenantId}_{$warehouseId}_{$variant->id}", function () use (
            $tenantId,
            $warehouseId,
            $resolved,
            $converted,
            $branchId,
            $userId,
            $transactionDate,
            $notes
        ): InventoryTransaction {
            $alreadyOpened = DB::connection('operational')
                ->table('inventory_transactions as itx')
                ->join('inventory_transaction_items as itxi', 'itxi.inventory_transaction_id', '=', 'itx.id')
                ->where('itx.tenant_id', $tenantId)
                ->where('itx.warehouse_id', $warehouseId)
                ->where('itx.transaction_type', StockMovementType::OPENING_STOCK)
                ->where('itxi.product_variant_id', $resolved['variant']->id)
                ->exists();

            if ($alreadyOpened) {
                throw ValidationException::withMessages([
                    'opening_stock' => ['Stok awal sudah pernah dicatat untuk produk/varian dan gudang ini. Gunakan penyesuaian stok untuk koreksi.'],
                ]);
            }

            $tx = DB::connection('operational')->transaction(function () use (
                $tenantId,
                $warehouseId,
                $resolved,
                $converted,
                $branchId,
                $userId,
                $transactionDate,
                $notes
            ): InventoryTransaction {
                return $this->postInWithinTransaction(
                    tenantId: $tenantId,
                    warehouseId: $warehouseId,
                    product: $resolved['product'],
                    variant: $resolved['variant'],
                    qtyBase: $converted['qty_base'],
                    unitCostBase: $converted['unit_cost_base'],
                    movementType: StockMovementType::OPENING_STOCK,
                    branchId: $branchId,
                    refType: 'opening_stock',
                    refId: null,
                    userId: $userId,
                    notes: $notes ?? 'Stok awal persediaan',
                    transactionDate: $transactionDate
                );
            });

            $this->logAudit($tenantId, $branchId, $userId, 'OPENING_STOCK_CREATED', 'InventoryTransaction', $tx->id, "Mencatat stok awal {$resolved['product']->product_name} sebanyak {$converted['qty_base']} (modal {$converted['unit_cost_base']}).", null, [
                'warehouse_id' => $warehouseId,
                'product_variant_id' => $resolved['variant']->id,
                'quantity_base' => $converted['qty_base'],
                'unit_cost_base' => $converted['unit_cost_base'],
            ]);

            return $tx;
        });
    }

    /**
     * Stock In operasional (pembelian manual / penerimaan / stok masuk).
     */
    public function recordStockIn(
        int $tenantId,
        int $warehouseId,
        ?int $productId,
        ?int $variantId,
        mixed $quantity,
        mixed $unitCost,
        ?int $unitId = null,
        string $movementType = StockMovementType::STOCK_IN,
        ?int $branchId = null,
        ?string $refType = null,
        ?int $refId = null,
        ?int $userId = null,
        ?string $transactionDate = null,
        ?string $notes = null
    ): InventoryTransaction {
        $this->resolveActiveWarehouse($tenantId, $warehouseId);
        $resolved = $this->resolveStockableVariant($tenantId, $productId, $variantId);
        $variant = $resolved['variant'];
        $converted = $this->convertToBase($tenantId, $variant, $quantity, $unitId, $unitCost);

        return OperationalLock::run("ktipen_inv_{$tenantId}_{$warehouseId}_{$variant->id}", function () use (
            $tenantId,
            $warehouseId,
            $resolved,
            $converted,
            $movementType,
            $branchId,
            $refType,
            $refId,
            $userId,
            $transactionDate,
            $notes
        ): InventoryTransaction {
            $tx = DB::connection('operational')->transaction(function () use (
                $tenantId,
                $warehouseId,
                $resolved,
                $converted,
                $movementType,
                $branchId,
                $refType,
                $refId,
                $userId,
                $transactionDate,
                $notes
            ): InventoryTransaction {
                return $this->postInWithinTransaction(
                    tenantId: $tenantId,
                    warehouseId: $warehouseId,
                    product: $resolved['product'],
                    variant: $resolved['variant'],
                    qtyBase: $converted['qty_base'],
                    unitCostBase: $converted['unit_cost_base'],
                    movementType: $movementType,
                    branchId: $branchId,
                    refType: $refType ?? $movementType,
                    refId: $refId,
                    userId: $userId,
                    notes: $notes,
                    transactionDate: $transactionDate
                );
            });

            $this->logAudit($tenantId, $branchId, $userId, 'STOCK_IN_RECORDED', 'InventoryTransaction', $tx->id, "Stok masuk {$resolved['product']->product_name} (+{$converted['qty_base']}) @ {$converted['unit_cost_base']}.", null, [
                'warehouse_id' => $warehouseId,
                'product_variant_id' => $resolved['variant']->id,
                'quantity_base' => $converted['qty_base'],
                'unit_cost_base' => $converted['unit_cost_base'],
                'movement_type' => $movementType,
            ]);

            return $tx;
        });
    }

    /**
     * Stock Out operasional (menggunakan MAC saat transaksi diposting; anti stok negatif).
     */
    public function recordStockOut(
        int $tenantId,
        int $warehouseId,
        ?int $productId,
        ?int $variantId,
        mixed $quantity,
        ?int $unitId = null,
        string $movementType = StockMovementType::STOCK_OUT,
        ?int $branchId = null,
        ?string $refType = null,
        ?int $refId = null,
        ?int $userId = null,
        ?string $transactionDate = null,
        ?string $notes = null
    ): InventoryTransaction {
        $this->resolveActiveWarehouse($tenantId, $warehouseId);
        $resolved = $this->resolveStockableVariant($tenantId, $productId, $variantId);
        $variant = $resolved['variant'];
        $converted = $this->convertToBase($tenantId, $variant, $quantity, $unitId, null);

        return OperationalLock::run("ktipen_inv_{$tenantId}_{$warehouseId}_{$variant->id}", function () use (
            $tenantId,
            $warehouseId,
            $resolved,
            $converted,
            $movementType,
            $branchId,
            $refType,
            $refId,
            $userId,
            $transactionDate,
            $notes
        ): InventoryTransaction {
            $tx = DB::connection('operational')->transaction(function () use (
                $tenantId,
                $warehouseId,
                $resolved,
                $converted,
                $movementType,
                $branchId,
                $refType,
                $refId,
                $userId,
                $transactionDate,
                $notes
            ): InventoryTransaction {
                return $this->postOutWithinTransaction(
                    tenantId: $tenantId,
                    warehouseId: $warehouseId,
                    product: $resolved['product'],
                    variant: $resolved['variant'],
                    qtyBase: $converted['qty_base'],
                    movementType: $movementType,
                    branchId: $branchId,
                    refType: $refType ?? $movementType,
                    refId: $refId,
                    userId: $userId,
                    notes: $notes,
                    transactionDate: $transactionDate
                );
            });

            $this->logAudit($tenantId, $branchId, $userId, 'STOCK_OUT_RECORDED', 'InventoryTransaction', $tx->id, "Stok keluar {$resolved['product']->product_name} (-{$converted['qty_base']}).", null, [
                'warehouse_id' => $warehouseId,
                'product_variant_id' => $resolved['variant']->id,
                'quantity_base' => $converted['qty_base'],
                'movement_type' => $movementType,
            ]);

            return $tx;
        });
    }

    /**
     * Reversal transaksi ledger secara immutable (tidak menghapus histori, mencegah double reversal).
     */
    public function reverseTransaction(
        int $tenantId,
        int $transactionId,
        ?int $userId = null,
        ?string $reason = null
    ): InventoryTransaction {
        $original = InventoryTransaction::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $transactionId)
            ->with('items')
            ->firstOrFail();

        if ($original->transaction_type === StockMovementType::REVERSAL) {
            throw ValidationException::withMessages([
                'transaction' => ['Transaksi reversal tidak dapat di-reverse kembali.'],
            ]);
        }

        return OperationalLock::run("ktipen_inv_rev_{$tenantId}_{$original->id}", function () use ($tenantId, $original, $userId, $reason): InventoryTransaction {
            $alreadyReversed = InventoryTransaction::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('reversed_transaction_id', $original->id)
                ->exists();

            if ($alreadyReversed) {
                throw ValidationException::withMessages([
                    'transaction' => ['Transaksi ini sudah pernah dibatalkan (reversed) sebelumnya.'],
                ]);
            }

            $item = $original->items->first();
            if (!$item) {
                throw ValidationException::withMessages([
                    'transaction' => ['Detail item transaksi tidak ditemukan.'],
                ]);
            }

            $resolved = $this->resolveStockableVariant($tenantId, $item->product_id, (int) $item->product_variant_id, true);
            $delta = $this->toDecimal($item->quantity_delta, 4);
            $isOriginalIn = bccomp($delta, '0', 4) > 0;
            $absQty = $isOriginalIn ? $delta : $this->roundDecimal(bcmul($delta, '-1', 6), 4);
            $notes = trim('Reversal ' . $original->transaction_number . ($reason ? " - {$reason}" : ''));

            $reversalTx = DB::connection('operational')->transaction(function () use (
                $tenantId,
                $original,
                $item,
                $resolved,
                $isOriginalIn,
                $absQty,
                $userId,
                $notes
            ): InventoryTransaction {
                if ($isOriginalIn) {
                    // Original was IN -> reverse by OUT
                    return $this->postOutWithinTransaction(
                        tenantId: $tenantId,
                        warehouseId: (int) $original->warehouse_id,
                        product: $resolved['product'],
                        variant: $resolved['variant'],
                        qtyBase: $absQty,
                        movementType: StockMovementType::REVERSAL,
                        branchId: $original->branch_id,
                        refType: 'inventory_transactions',
                        refId: (int) $original->id,
                        userId: $userId,
                        notes: $notes,
                        transactionDate: null,
                        reversedTxId: (int) $original->id
                    );
                }

                // Original was OUT -> reverse by IN at original unit cost
                return $this->postInWithinTransaction(
                    tenantId: $tenantId,
                    warehouseId: (int) $original->warehouse_id,
                    product: $resolved['product'],
                    variant: $resolved['variant'],
                    qtyBase: $absQty,
                    unitCostBase: $this->toDecimal($item->unit_cost, 4),
                    movementType: StockMovementType::REVERSAL,
                    branchId: $original->branch_id,
                    refType: 'inventory_transactions',
                    refId: (int) $original->id,
                    userId: $userId,
                    notes: $notes,
                    transactionDate: null,
                    reversedTxId: (int) $original->id
                );
            });

            $this->logAudit($tenantId, $original->branch_id, $userId, 'STOCK_TRANSACTION_REVERSED', 'InventoryTransaction', $reversalTx->id, "Reversal transaksi {$original->transaction_number}.", ['original_transaction_id' => $original->id], ['reversal_transaction_id' => $reversalTx->id]);

            return $reversalTx;
        });
    }

    /**
     * Primitive atomik untuk stok masuk di dalam transaksi DB yang sudah berjalan.
     * Digunakan juga oleh Transfer, Adjustment, dan Opname.
     */
    public function postInWithinTransaction(
        int $tenantId,
        int $warehouseId,
        Product $product,
        ProductVariant $variant,
        string $qtyBase,
        string $unitCostBase,
        string $movementType,
        ?int $branchId = null,
        ?string $refType = null,
        ?int $refId = null,
        ?int $userId = null,
        ?string $notes = null,
        ?string $transactionDate = null,
        ?int $reversedTxId = null
    ): InventoryTransaction {
        [$balance, $costBalance] = $this->lockOrCreateBalances($tenantId, $warehouseId, $variant);

        $oldQty = $this->toDecimal($balance->on_hand_qty, 4);
        $oldAvg = $this->toDecimal($costBalance->average_unit_cost, 4);

        $effectiveOldQty = bccomp($oldQty, '0', 4) > 0 ? $oldQty : '0.0000';
        $oldVal = bcmul($effectiveOldQty, $oldAvg, 8);
        $inVal = bcmul($qtyBase, $unitCostBase, 8);

        $newQty = $this->roundDecimal(bcadd($effectiveOldQty, $qtyBase, 8), 4);
        $newVal = $this->roundDecimal(bcadd($oldVal, $inVal, 8), 4);
        $newAvg = bccomp($newQty, '0', 4) > 0
            ? $this->roundDecimal(bcdiv($newVal, $newQty, 8), 4)
            : '0.0000';

        $reserved = $this->toDecimal($balance->reserved_qty, 4);
        $available = $this->roundDecimal(bcsub($newQty, $reserved, 6), 4);

        $balance->update([
            'on_hand_qty' => $newQty,
            'available_qty' => $available,
        ]);

        $costBalance->update([
            'on_hand_qty' => $newQty,
            'average_unit_cost' => $newAvg,
            'total_inventory_value' => $newVal,
            'last_unit_cost' => $this->roundDecimal($unitCostBase, 4),
        ]);

        $txNumber = $this->nextTransactionNumber($tenantId, $movementType);
        $txDate = $transactionDate ? Carbon::parse($transactionDate) : now();
        $totalCost = $this->roundDecimal($inVal, 4);

        $tx = InventoryTransaction::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'warehouse_id' => $warehouseId,
            'transaction_number' => $txNumber,
            'transaction_type' => $movementType,
            'reference_type' => $refType,
            'reference_id' => $refId,
            'reversed_transaction_id' => $reversedTxId,
            'transaction_date' => $txDate,
            'notes' => $notes,
            'user_id' => $userId,
        ]);

        InventoryTransactionItem::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'inventory_transaction_id' => $tx->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'quantity_in' => $qtyBase,
            'quantity_out' => '0.0000',
            'quantity_delta' => $qtyBase,
            'unit_cost' => $this->roundDecimal($unitCostBase, 4),
            'total_cost' => $totalCost,
            'balance_after' => $newQty,
        ]);

        return $tx->load(['items.product:id,product_code,product_name', 'items.variant:id,sku,variant_name', 'warehouse:id,code,name']);
    }

    /**
     * Primitive atomik untuk stok keluar di dalam transaksi DB yang sudah berjalan.
     * Menolak jika stok tidak mencukupi (kebijakan default anti-stok negatif).
     */
    public function postOutWithinTransaction(
        int $tenantId,
        int $warehouseId,
        Product $product,
        ProductVariant $variant,
        string $qtyBase,
        string $movementType,
        ?int $branchId = null,
        ?string $refType = null,
        ?int $refId = null,
        ?int $userId = null,
        ?string $notes = null,
        ?string $transactionDate = null,
        ?int $reversedTxId = null
    ): InventoryTransaction {
        [$balance, $costBalance] = $this->lockOrCreateBalances($tenantId, $warehouseId, $variant);

        $oldQty = $this->toDecimal($balance->on_hand_qty, 4);
        if (bccomp($oldQty, $qtyBase, 4) < 0) {
            throw ValidationException::withMessages([
                'quantity' => ["Stok tidak mencukupi untuk {$product->product_name} ({$variant->sku}). Tersedia: {$oldQty}, diminta: {$qtyBase}."],
            ]);
        }

        $currentAvg = $this->toDecimal($costBalance->average_unit_cost, 4);
        $outVal = bcmul($qtyBase, $currentAvg, 8);
        $newQty = $this->roundDecimal(bcsub($oldQty, $qtyBase, 8), 4);

        if (bccomp($newQty, '0', 4) === 0) {
            $newVal = '0.0000';
            $newAvg = '0.0000';
        } else {
            $newAvg = $currentAvg;
            $newVal = $this->roundDecimal(bcmul($newQty, $newAvg, 8), 4);
        }

        $reserved = $this->toDecimal($balance->reserved_qty, 4);
        $available = $this->roundDecimal(bcsub($newQty, $reserved, 6), 4);

        $balance->update([
            'on_hand_qty' => $newQty,
            'available_qty' => $available,
        ]);

        $costBalance->update([
            'on_hand_qty' => $newQty,
            'average_unit_cost' => $newAvg,
            'total_inventory_value' => $newVal,
        ]);

        $txNumber = $this->nextTransactionNumber($tenantId, $movementType);
        $txDate = $transactionDate ? Carbon::parse($transactionDate) : now();
        $totalCost = $this->roundDecimal($outVal, 4);
        $deltaNegative = $this->roundDecimal(bcmul($qtyBase, '-1', 6), 4);

        $tx = InventoryTransaction::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'warehouse_id' => $warehouseId,
            'transaction_number' => $txNumber,
            'transaction_type' => $movementType,
            'reference_type' => $refType,
            'reference_id' => $refId,
            'reversed_transaction_id' => $reversedTxId,
            'transaction_date' => $txDate,
            'notes' => $notes,
            'user_id' => $userId,
        ]);

        InventoryTransactionItem::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'inventory_transaction_id' => $tx->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'quantity_in' => '0.0000',
            'quantity_out' => $qtyBase,
            'quantity_delta' => $deltaNegative,
            'unit_cost' => $currentAvg,
            'total_cost' => $totalCost,
            'balance_after' => $newQty,
        ]);

        return $tx->load(['items.product:id,product_code,product_name', 'items.variant:id,sku,variant_name', 'warehouse:id,code,name']);
    }

    /**
     * Kunci baris saldo stok & MAC dengan SELECT ... FOR UPDATE.
     *
     * @return array{0: InventoryBalance, 1: InventoryCostBalance}
     */
    public function lockOrCreateBalances(int $tenantId, int $warehouseId, ProductVariant $variant): array
    {
        $balance = InventoryBalance::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('warehouse_id', $warehouseId)
            ->where('product_variant_id', $variant->id)
            ->lockForUpdate()
            ->first();

        if (!$balance) {
            $balance = InventoryBalance::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'warehouse_id' => $warehouseId,
                'product_variant_id' => $variant->id,
                'on_hand_qty' => '0.0000',
                'reserved_qty' => '0.0000',
                'available_qty' => '0.0000',
                'min_stock_qty' => $this->toDecimal($variant->min_stock_qty ?? 0, 4),
                'reorder_point_qty' => $this->toDecimal($variant->min_stock_qty ?? 0, 4),
            ]);
            $balance = InventoryBalance::withoutGlobalScopes()
                ->where('id', $balance->id)
                ->lockForUpdate()
                ->firstOrFail();
        }

        $costBalance = InventoryCostBalance::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('warehouse_id', $warehouseId)
            ->where('product_variant_id', $variant->id)
            ->lockForUpdate()
            ->first();

        if (!$costBalance) {
            $costBalance = InventoryCostBalance::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'warehouse_id' => $warehouseId,
                'product_variant_id' => $variant->id,
                'on_hand_qty' => '0.0000',
                'average_unit_cost' => '0.0000',
                'total_inventory_value' => '0.0000',
                'last_unit_cost' => '0.0000',
            ]);
            $costBalance = InventoryCostBalance::withoutGlobalScopes()
                ->where('id', $costBalance->id)
                ->lockForUpdate()
                ->firstOrFail();
        }

        return [$balance, $costBalance];
    }

    public function logAudit(
        int $tenantId,
        ?int $branchId,
        ?int $userId,
        string $action,
        string $subjectType,
        ?int $subjectId,
        string $description,
        ?array $oldValues = null,
        ?array $newValues = null
    ): void {
        DB::connection('operational')->table('operational_audit_logs')->insert([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'user_id' => $userId,
            'module' => 'inventory',
            'action' => $action,
            'severity' => 'info',
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'description' => $description,
            'old_values' => $oldValues ? json_encode($oldValues) : null,
            'new_values' => $newValues ? json_encode($newValues) : null,
            'ip_address' => request()?->ip(),
            'created_at' => now(),
        ]);
    }

    public function nextTransactionNumber(int $tenantId, string $movementType): string
    {
        $prefixMap = [
            StockMovementType::OPENING_STOCK => 'OPN',
            StockMovementType::STOCK_IN => 'SIN',
            StockMovementType::STOCK_OUT => 'SOT',
            StockMovementType::ADJUSTMENT_IN => 'ADI',
            StockMovementType::ADJUSTMENT_OUT => 'ADO',
            StockMovementType::TRANSFER_IN => 'TRI',
            StockMovementType::TRANSFER_OUT => 'TRO',
            StockMovementType::REVERSAL => 'REV',
        ];
        $prefix = $prefixMap[$movementType] ?? 'INV';
        $period = now()->format('Ym');

        $seq = DB::connection('operational')
            ->table('document_sequences')
            ->where('tenant_id', $tenantId)
            ->where('document_type', 'inv_' . strtolower($prefix))
            ->where('period_key', $period)
            ->lockForUpdate()
            ->first();

        if (!$seq) {
            DB::connection('operational')->table('document_sequences')->insert([
                'tenant_id' => $tenantId,
                'document_type' => 'inv_' . strtolower($prefix),
                'prefix' => $prefix,
                'period_key' => $period,
                'last_number' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $next = 1;
        } else {
            $next = (int) $seq->last_number + 1;
            DB::connection('operational')
                ->table('document_sequences')
                ->where('id', $seq->id)
                ->update(['last_number' => $next, 'updated_at' => now()]);
        }

        return sprintf('%s-%s-%05d', $prefix, $period, $next);
    }

    public function toDecimal(mixed $value, int $scale = 4): string
    {
        if (is_string($value)) {
            $clean = trim($value);
            if (is_numeric($clean)) {
                return $this->roundDecimal($clean, $scale);
            }
        }
        if (is_int($value) || is_float($value)) {
            return number_format((float) $value, $scale, '.', '');
        }

        return number_format(0, $scale, '.', '');
    }

    public function roundDecimal(string $value, int $scale = 4): string
    {
        if (!str_contains($value, '.')) {
            return bcadd($value, '0', $scale);
        }
        $isNeg = str_starts_with($value, '-');
        $half = '0.' . str_repeat('0', $scale) . '5';

        return $isNeg
            ? bcsub($value, $half, $scale)
            : bcadd($value, $half, $scale);
    }
}
