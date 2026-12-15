<?php

namespace App\Modules\Inventory\Application\Services;

use App\Modules\Inventory\Domain\Models\InventoryBalance;
use App\Modules\Inventory\Domain\Models\InventoryTransaction;
use App\Modules\Inventory\Domain\Models\InventoryTransactionItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function __construct(
        protected MovingAverageCostService $macService
    ) {}

    /**
     * Mutasi Masuk Stok Fisik Gudang (Inbound)
     * Digunakan oleh: Goods Receipt Pembelian, Retur Penjualan, Transfer Masuk, Penyesuaian Masuk
     */
    public function recordStockIn(
        int $tenantId,
        int $warehouseId,
        int $productVariantId,
        float $quantity,
        ?float $unitCost = null,
        string $transactionType = 'purchase_receipt',
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?int $userId = null,
        ?string $notes = null
    ): array {
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('Kuantitas stok masuk harus lebih besar dari 0.');
        }

        return DB::transaction(function () use (
            $tenantId,
            $warehouseId,
            $productVariantId,
            $quantity,
            $unitCost,
            $transactionType,
            $referenceType,
            $referenceId,
            $userId,
            $notes
        ) {
            // 1. Kunci baris saldo agregat gudang dengan lockForUpdate
            $balance = InventoryBalance::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('warehouse_id', $warehouseId)
                ->where('product_variant_id', $productVariantId)
                ->lockForUpdate()
                ->first();

            if (!$balance) {
                $balance = InventoryBalance::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'warehouse_id' => $warehouseId,
                    'product_variant_id' => $productVariantId,
                    'on_hand_qty' => $quantity,
                    'reserved_qty' => 0,
                    'available_qty' => $quantity,
                ]);
                $newOnHand = $quantity;
            } else {
                $newOnHand = (float) $balance->on_hand_qty + $quantity;
                $newAvailable = $newOnHand - (float) $balance->reserved_qty;

                $balance->update([
                    'on_hand_qty' => $newOnHand,
                    'available_qty' => $newAvailable,
                ]);
            }

            // 2. Rekalkulasi HPP Moving Average
            $macResult = $this->macService->recalculateOnInbound(
                tenantId: $tenantId,
                warehouseId: $warehouseId,
                productVariantId: $productVariantId,
                incomingQty: $quantity,
                incomingUnitPrice: $unitCost
            );

            // 3. Buat Catatan Buku Besar Mutasi (Inventory Transaction & Items)
            $trxNumber = 'TRX-IN-' . date('Ymd') . '-' . strtoupper(Str::random(6));
            $transaction = InventoryTransaction::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'warehouse_id' => $warehouseId,
                'transaction_number' => $trxNumber,
                'transaction_type' => $transactionType,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'transaction_date' => now(),
                'notes' => $notes,
                'created_by_user_id' => $userId,
            ]);

            $trxItem = InventoryTransactionItem::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'inventory_transaction_id' => $transaction->id,
                'product_variant_id' => $productVariantId,
                'quantity' => $quantity,
                'unit_cost' => $macResult['new_cost'],
                'total_cost' => round($quantity * $macResult['new_cost'], 4),
                'balance_after_qty' => $newOnHand,
                'notes' => $notes,
            ]);

            $costKnown = (bool) ($macResult['cost_known'] ?? true);

            return [
                'transaction_id' => $transaction->id,
                'transaction_number' => $trxNumber,
                'on_hand_qty' => $newOnHand,
                'available_qty' => $balance->available_qty,
                'unit_cost' => $costKnown ? $macResult['new_cost'] : null,
                'cost_known' => $costKnown,
                'total_value' => $macResult['new_total_value'],
            ];
        });
    }

    /**
     * Mutasi Keluar Stok Fisik Gudang (Outbound)
     * Digunakan oleh: Penjualan Kasir POS, Retur Pembelian, Transfer Keluar, Kerusakan Barang
     */
    public function recordStockOut(
        int $tenantId,
        int $warehouseId,
        int $productVariantId,
        float $quantity,
        string $transactionType = 'sale',
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?int $userId = null,
        ?string $notes = null,
        bool $allowNegative = false
    ): array {
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('Kuantitas stok keluar harus lebih besar dari 0.');
        }

        return DB::transaction(function () use (
            $tenantId,
            $warehouseId,
            $productVariantId,
            $quantity,
            $transactionType,
            $referenceType,
            $referenceId,
            $userId,
            $notes,
            $allowNegative
        ) {
            // 1. Kunci baris saldo dengan lockForUpdate
            $balance = InventoryBalance::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('warehouse_id', $warehouseId)
                ->where('product_variant_id', $productVariantId)
                ->lockForUpdate()
                ->first();

            $currentOnHand = $balance ? (float) $balance->on_hand_qty : 0.0;
            $currentReserved = $balance ? (float) $balance->reserved_qty : 0.0;
            $available = $currentOnHand - $currentReserved;

            // Validasi ketersediaan stok jika mode strict (tidak mengizinkan stok minus)
            if (!$allowNegative && $available < $quantity) {
                throw ValidationException::withMessages([
                    'stock' => sprintf(
                        'Stok persediaan tidak mencukupi di gudang ini. Sisa tersedia: %.2f unit, diminta: %.2f unit.',
                        $available,
                        $quantity
                    ),
                ]);
            }

            $newOnHand = $currentOnHand - $quantity;
            $newAvailable = $newOnHand - $currentReserved;

            if (!$balance) {
                $balance = InventoryBalance::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'warehouse_id' => $warehouseId,
                    'product_variant_id' => $productVariantId,
                    'on_hand_qty' => $newOnHand,
                    'reserved_qty' => 0,
                    'available_qty' => $newAvailable,
                ]);
            } else {
                $balance->update([
                    'on_hand_qty' => $newOnHand,
                    'available_qty' => $newAvailable,
                ]);
            }

            // 2. Ambil HPP saat barang keluar
            $currentCost = $this->macService->reduceOnOutbound(
                tenantId: $tenantId,
                warehouseId: $warehouseId,
                productVariantId: $productVariantId,
                outboundQty: $quantity
            );

            // 3. Catat di Buku Besar Mutasi
            $trxNumber = 'TRX-OUT-' . date('Ymd') . '-' . strtoupper(Str::random(6));
            $transaction = InventoryTransaction::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'warehouse_id' => $warehouseId,
                'transaction_number' => $trxNumber,
                'transaction_type' => $transactionType,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'transaction_date' => now(),
                'notes' => $notes,
                'created_by_user_id' => $userId,
            ]);

            InventoryTransactionItem::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'inventory_transaction_id' => $transaction->id,
                'product_variant_id' => $productVariantId,
                'quantity' => -$quantity, // Ditandai minus untuk audit trail
                'unit_cost' => $currentCost,
                'total_cost' => round($quantity * $currentCost, 4),
                'balance_after_qty' => $newOnHand,
                'notes' => $notes,
            ]);

            return [
                'transaction_id' => $transaction->id,
                'transaction_number' => $trxNumber,
                'on_hand_qty' => $newOnHand,
                'available_qty' => $newAvailable,
                'unit_cost' => $currentCost,
            ];
        });
    }

    public function getStockBalance(int $tenantId, int $warehouseId, int $productVariantId): array
    {
        $balance = InventoryBalance::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('warehouse_id', $warehouseId)
            ->where('product_variant_id', $productVariantId)
            ->first();

        $cost = DB::table('inventory_cost_balances')
            ->where('tenant_id', $tenantId)
            ->where('warehouse_id', $warehouseId)
            ->where('product_variant_id', $productVariantId)
            ->first();

        return [
            'on_hand_qty' => $balance ? (float) $balance->on_hand_qty : 0.0,
            'reserved_qty' => $balance ? (float) $balance->reserved_qty : 0.0,
            'available_qty' => $balance ? (float) $balance->available_qty : 0.0,
            'moving_average_cost' => $cost ? (float) $cost->moving_average_cost : 0.0,
            'total_value' => $cost ? (float) $cost->total_value : 0.0,
        ];
    }

    /**
     * Transfer Stok Antar Gudang (Multi-Warehouse Transfer)
     */
    public function createStockTransfer(
        int $tenantId,
        int $sourceWarehouseId,
        int $destWarehouseId,
        array $items,
        ?string $notes = null,
        ?int $userId = null
    ): \App\Modules\Inventory\Domain\Models\StockTransfer {
        if ($sourceWarehouseId === $destWarehouseId) {
            throw ValidationException::withMessages([
                'destination_warehouse_id' => 'Gudang asal dan gudang tujuan tidak boleh sama.',
            ]);
        }

        if (empty($items)) {
            throw ValidationException::withMessages([
                'items' => 'Item transfer stok tidak boleh kosong.',
            ]);
        }

        return DB::transaction(function () use (
            $tenantId,
            $sourceWarehouseId,
            $destWarehouseId,
            $items,
            $notes,
            $userId
        ) {
            $sourceWarehouse = DB::table('warehouses')
                ->where('id', $sourceWarehouseId)
                ->where('tenant_id', $tenantId)
                ->where('status', 'active')
                ->first();

            if (!$sourceWarehouse) {
                throw ValidationException::withMessages([
                    'source_warehouse_id' => 'Gudang asal tidak ditemukan atau tidak aktif pada toko ini.',
                ]);
            }

            $destWarehouse = DB::table('warehouses')
                ->where('id', $destWarehouseId)
                ->where('tenant_id', $tenantId)
                ->where('status', 'active')
                ->first();

            if (!$destWarehouse) {
                throw ValidationException::withMessages([
                    'destination_warehouse_id' => 'Gudang tujuan tidak ditemukan atau tidak aktif pada toko ini.',
                ]);
            }

            foreach ($items as $item) {
                $variantId = (int) $item['product_variant_id'];
                $quantity = (float) $item['quantity'];

                if ($quantity <= 0) {
                    continue;
                }

                $variantExists = DB::table('product_variants')
                    ->where('id', $variantId)
                    ->where('tenant_id', $tenantId)
                    ->exists();

                if (!$variantExists) {
                    throw ValidationException::withMessages([
                        'items' => "Varian produk #{$variantId} tidak ditemukan pada toko ini.",
                    ]);
                }
            }

            $transferNumber = 'TRF-' . date('Ymd') . '-' . strtoupper(Str::random(5));

            $transfer = \App\Modules\Inventory\Domain\Models\StockTransfer::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'transfer_number' => $transferNumber,
                'source_warehouse_id' => $sourceWarehouseId,
                'destination_warehouse_id' => $destWarehouseId,
                'transfer_date' => now()->toDateString(),
                'status' => 'draft',
                'notes' => $notes,
                'created_by_user_id' => $userId,
                'approved_by_user_id' => null,
                'shipped_at' => null,
                'completed_at' => null,
            ]);

            foreach ($items as $item) {
                $variantId = (int) $item['product_variant_id'];
                $quantity = (float) $item['quantity'];

                if ($quantity <= 0) {
                    continue;
                }

                \App\Modules\Inventory\Domain\Models\StockTransferItem::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'stock_transfer_id' => $transfer->id,
                    'product_variant_id' => $variantId,
                    'requested_qty' => $quantity,
                    'shipped_qty' => 0,
                    'received_qty' => 0,
                    'unit_cost' => 0,
                ]);
            }

            return $transfer->load(['sourceWarehouse', 'destinationWarehouse', 'creator:id,name', 'approver:id,name', 'items.variant.product']);
        });
    }

    /**
     * Tahap 2 Workflow Transfer: Draft -> Approved (belum ada mutasi stok)
     */
    public function approveTransfer(int $tenantId, int $transferId, ?int $userId = null): \App\Modules\Inventory\Domain\Models\StockTransfer
    {
        return DB::transaction(function () use ($tenantId, $transferId, $userId) {
            $transfer = \App\Modules\Inventory\Domain\Models\StockTransfer::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('id', $transferId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($transfer->status !== 'draft') {
                throw ValidationException::withMessages([
                    'status' => "Transfer {$transfer->transfer_number} berstatus '{$transfer->status}' dan tidak dapat disetujui.",
                ]);
            }

            // Segregation of Duties: pembuat transfer tidak boleh menyetujui transfernya sendiri (kecuali owner/super_admin) — BF-WF-001
            if ($userId && $transfer->created_by_user_id && (int) $transfer->created_by_user_id === $userId) {
                $isOwnerOrSuper = DB::table('tenants')
                    ->where('id', $tenantId)
                    ->where('owner_user_id', $userId)
                    ->exists()
                    || in_array(strtolower((string) DB::table('users')->where('id', $userId)->value('role')), ['owner', 'super_admin'], true);

                if (!$isOwnerOrSuper) {
                    throw ValidationException::withMessages([
                        'approved_by_user_id' => 'Pembuat transfer stok tidak diperbolehkan menyetujui transfernya sendiri.',
                    ]);
                }
            }

            $transfer->update([
                'status' => 'approved',
                'approved_by_user_id' => $userId,
            ]);

            \App\Modules\SaaS\Application\Services\TenantAuditLogger::logInternal(
                request: request(),
                tenantId: $tenantId,
                module: 'inventory',
                action: 'TRANSFER_APPROVED',
                description: "Menyetujui transfer stok {$transfer->transfer_number}",
                subjectType: 'stock_transfer',
                subjectId: (int) $transfer->id
            );

            return $transfer->fresh()->load(['sourceWarehouse', 'destinationWarehouse', 'creator:id,name', 'approver:id,name', 'items.variant.product']);
        });
    }

    /**
     * Tahap 3 Workflow Transfer: Approved -> In Transit (potong stok gudang sumber satu kali)
     */
    public function shipTransfer(int $tenantId, int $transferId, ?int $userId = null): \App\Modules\Inventory\Domain\Models\StockTransfer
    {
        return DB::transaction(function () use ($tenantId, $transferId, $userId) {
            $transfer = \App\Modules\Inventory\Domain\Models\StockTransfer::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('id', $transferId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($transfer->status !== 'approved') {
                throw ValidationException::withMessages([
                    'status' => "Transfer {$transfer->transfer_number} berstatus '{$transfer->status}' dan hanya transfer berstatus 'approved' yang dapat dikirim.",
                ]);
            }

            $sourceActive = DB::table('warehouses')
                ->where('id', $transfer->source_warehouse_id)
                ->where('tenant_id', $tenantId)
                ->where('status', 'active')
                ->exists();
            $destActive = DB::table('warehouses')
                ->where('id', $transfer->destination_warehouse_id)
                ->where('tenant_id', $tenantId)
                ->where('status', 'active')
                ->exists();

            if (!$sourceActive || !$destActive) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'Gudang sumber atau tujuan sudah tidak aktif.',
                ]);
            }

            $items = \App\Modules\Inventory\Domain\Models\StockTransferItem::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('stock_transfer_id', $transfer->id)
                ->lockForUpdate()
                ->get();

            foreach ($items as $item) {
                $qty = (float) $item->requested_qty;
                if ($qty <= 0) {
                    continue;
                }

                $outResult = $this->recordStockOut(
                    tenantId: $tenantId,
                    warehouseId: (int) $transfer->source_warehouse_id,
                    productVariantId: (int) $item->product_variant_id,
                    quantity: $qty,
                    transactionType: 'transfer_out',
                    referenceType: 'stock_transfers',
                    referenceId: (int) $transfer->id,
                    userId: $userId,
                    notes: "Pengiriman transfer keluar ke Gudang #{$transfer->destination_warehouse_id} ({$transfer->transfer_number})"
                );

                $item->update([
                    'shipped_qty' => $qty,
                    'unit_cost' => (float) ($outResult['unit_cost'] ?? 0.0),
                ]);
            }

            $transfer->update([
                'status' => 'in_transit',
                'shipped_at' => now(),
            ]);

            return $transfer->fresh()->load(['sourceWarehouse', 'destinationWarehouse', 'creator:id,name', 'approver:id,name', 'items.variant.product']);
        });
    }

    /**
     * Tahap 4 Workflow Transfer: In Transit / Partially Received -> Partially Received / Completed
     * Menambah stok gudang tujuan sesuai jumlah yang benar-benar diterima & mencatat ke stock_transfer_receipts.
     */
    public function receiveTransfer(
        int $tenantId,
        int $transferId,
        array $receivedItems = [],
        ?int $userId = null,
        ?string $notes = null
    ): \App\Modules\Inventory\Domain\Models\StockTransfer {
        return DB::transaction(function () use ($tenantId, $transferId, $receivedItems, $userId, $notes) {
            $transfer = \App\Modules\Inventory\Domain\Models\StockTransfer::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('id', $transferId)
                ->lockForUpdate()
                ->firstOrFail();

            if (!in_array($transfer->status, ['in_transit', 'partially_received'], true)) {
                throw ValidationException::withMessages([
                    'status' => "Transfer {$transfer->transfer_number} berstatus '{$transfer->status}' dan tidak dapat menerima barang.",
                ]);
            }

            $destActive = DB::table('warehouses')
                ->where('id', $transfer->destination_warehouse_id)
                ->where('tenant_id', $tenantId)
                ->where('status', 'active')
                ->exists();

            if (!$destActive) {
                throw ValidationException::withMessages([
                    'destination_warehouse_id' => 'Gudang tujuan sudah tidak aktif.',
                ]);
            }

            $items = \App\Modules\Inventory\Domain\Models\StockTransferItem::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('stock_transfer_id', $transfer->id)
                ->lockForUpdate()
                ->get();

            $itemsById = $items->keyBy('id');
            $itemsByVariant = $items->keyBy('product_variant_id');

            // Jika payload kosong, terima seluruh sisa dalam perjalanan
            if (empty($receivedItems)) {
                foreach ($items as $item) {
                    $rem = max(0.0, (float) $item->shipped_qty - (float) $item->received_qty);
                    if ($rem > 0) {
                        $receivedItems[] = [
                            'item_id' => $item->id,
                            'quantity' => $rem,
                        ];
                    }
                }
            }

            $receiptNumber = 'TRR-' . date('Ymd') . '-' . strtoupper(Str::random(5));
            $receiptId = DB::table('stock_transfer_receipts')->insertGetId([
                'tenant_id' => $tenantId,
                'stock_transfer_id' => $transfer->id,
                'receipt_number' => $receiptNumber,
                'received_date' => now(),
                'received_by_user_id' => $userId,
                'notes' => $notes,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $totalNewlyReceived = 0.0;
            $receiptSummary = [];

            foreach ($receivedItems as $reqItem) {
                $qty = (float) ($reqItem['quantity'] ?? $reqItem['received_qty'] ?? 0);
                if ($qty <= 0) {
                    continue;
                }

                $item = null;
                if (!empty($reqItem['item_id'])) {
                    $item = $itemsById->get((int) $reqItem['item_id']);
                } elseif (!empty($reqItem['product_variant_id'])) {
                    $item = $itemsByVariant->get((int) $reqItem['product_variant_id']);
                }

                if (!$item) {
                    throw ValidationException::withMessages([
                        'items' => 'Item transfer tidak ditemukan pada dokumen transfer ini.',
                    ]);
                }

                $remainingInTransit = (float) $item->shipped_qty - (float) $item->received_qty;
                if ($qty > $remainingInTransit + 0.000001) {
                    throw ValidationException::withMessages([
                        'items' => "Kuantitas diterima ({$qty}) melebihi sisa dalam perjalanan ({$remainingInTransit}).",
                    ]);
                }

                $transferUnitCost = (float) $item->unit_cost;
                if ($transferUnitCost <= 0) {
                    $transferUnitCost = (float) (DB::table('inventory_cost_balances')
                        ->where('tenant_id', $tenantId)
                        ->where('warehouse_id', (int) $transfer->source_warehouse_id)
                        ->where('product_variant_id', (int) $item->product_variant_id)
                        ->value('moving_average_cost') ?? 0.0);
                }

                $this->recordStockIn(
                    tenantId: $tenantId,
                    warehouseId: (int) $transfer->destination_warehouse_id,
                    productVariantId: (int) $item->product_variant_id,
                    quantity: $qty,
                    unitCost: $transferUnitCost > 0 ? $transferUnitCost : null,
                    transactionType: 'transfer_in',
                    referenceType: 'stock_transfer_receipts',
                    referenceId: (int) $receiptId,
                    userId: $userId,
                    notes: "Penerimaan transfer masuk dari Gudang #{$transfer->source_warehouse_id} ({$transfer->transfer_number} / {$receiptNumber})"
                );

                $newReceived = min((float) $item->shipped_qty, (float) $item->received_qty + $qty);
                $item->update(['received_qty' => $newReceived]);

                $totalNewlyReceived += $qty;
                $receiptSummary[] = [
                    'product_variant_id' => (int) $item->product_variant_id,
                    'received_qty' => $qty,
                ];
            }

            if ($totalNewlyReceived <= 0) {
                throw ValidationException::withMessages([
                    'items' => 'Minimal satu barang harus diterima dengan kuantitas lebih dari 0.',
                ]);
            }

            if (!$notes && !empty($receiptSummary)) {
                DB::table('stock_transfer_receipts')
                    ->where('id', $receiptId)
                    ->update(['notes' => json_encode($receiptSummary)]);
            }

            $allReceived = $items->every(function ($it) {
                $fresh = $it->fresh();
                return (float) $fresh->received_qty >= (float) $fresh->shipped_qty - 0.000001;
            });

            $transfer->update([
                'status' => $allReceived ? 'completed' : 'partially_received',
                'completed_at' => $allReceived ? now() : null,
            ]);

            return $transfer->fresh()->load(['sourceWarehouse', 'destinationWarehouse', 'creator:id,name', 'approver:id,name', 'items.variant.product']);
        });
    }

    /**
     * Pembatalan Transfer (hanya dari draft atau approved, tidak boleh jika sudah in_transit)
     */
    public function cancelTransfer(int $tenantId, int $transferId, ?int $userId = null, ?string $reason = null): \App\Modules\Inventory\Domain\Models\StockTransfer
    {
        return DB::transaction(function () use ($tenantId, $transferId, $reason) {
            $transfer = \App\Modules\Inventory\Domain\Models\StockTransfer::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('id', $transferId)
                ->lockForUpdate()
                ->firstOrFail();

            if (!in_array($transfer->status, ['draft', 'approved'], true)) {
                throw ValidationException::withMessages([
                    'status' => "Transfer {$transfer->transfer_number} berstatus '{$transfer->status}' dan tidak dapat dibatalkan.",
                ]);
            }

            $updatedNotes = $transfer->notes;
            if ($reason) {
                $updatedNotes = trim(($updatedNotes ? $updatedNotes . ' | ' : '') . "Dibatalkan: {$reason}");
            }

            $transfer->update([
                'status' => 'cancelled',
                'notes' => $updatedNotes,
            ]);

            return $transfer->fresh()->load(['sourceWarehouse', 'destinationWarehouse', 'creator:id,name', 'approver:id,name', 'items.variant.product']);
        });
    }

    /**
     * Dapatkan Peringatan Batas Stok Minimum & Rekomendasi Reorder Point
     */
    public function getLowStockAlerts(int $tenantId, ?int $warehouseId = null, ?array $allowedWarehouseIds = null): array
    {
        if ($warehouseId === null && $allowedWarehouseIds !== null && empty($allowedWarehouseIds)) {
            return [];
        }

        $query = InventoryBalance::withoutGlobalScopes()
            ->with(['variant.product', 'variant.baseUnit', 'warehouse'])
            ->where('tenant_id', $tenantId);

        if ($warehouseId) {
            $query->where('warehouse_id', $warehouseId);
        } elseif ($allowedWarehouseIds !== null) {
            $query->whereIn('warehouse_id', $allowedWarehouseIds);
        }

        $balances = $query->get();

        $alerts = [];
        foreach ($balances as $b) {
            $avail = (float) $b->available_qty;
            $min = (float) $b->min_stock_qty;
            $reorder = (float) $b->reorder_point_qty;

            // Trigger alert jika stok <= reorder point atau stok <= min stock atau (reorder == 0 & stok <= 15)
            $isLow = false;
            $alertLevel = 'normal';

            if ($reorder > 0 && $avail <= $reorder) {
                $isLow = true;
                $alertLevel = $avail <= 0 ? 'critical' : ($avail <= $min ? 'low' : 'warning');
            } elseif ($min > 0 && $avail <= $min) {
                $isLow = true;
                $alertLevel = $avail <= 0 ? 'critical' : 'low';
            } elseif ($reorder == 0 && $min == 0 && $avail <= 20) {
                $isLow = true;
                $alertLevel = $avail <= 0 ? 'critical' : ($avail <= 10 ? 'low' : 'warning');
            }

            if ($isLow) {
                $targetQty = max($min * 2, $reorder * 2, 30);
                $suggestedQty = max(5, $targetQty - $avail);

                $alerts[] = [
                    'inventory_balance_id' => $b->id,
                    'warehouse_id' => $b->warehouse_id,
                    'warehouse_name' => $b->warehouse?->name ?? 'Gudang Toko Utama',
                    'product_variant_id' => $b->product_variant_id,
                    'product_name' => $b->variant?->product?->product_name
                        ?? $b->variant?->product?->name
                        ?? $b->variant?->variant_name
                        ?? ('Produk #' . $b->product_variant_id),
                    'variant_name' => $b->variant?->variant_name ?? '-',
                    'sku' => $b->variant?->sku ?? '-',
                    'unit_name' => $b->variant?->baseUnit?->unit_name ?? 'Pcs',
                    'available_qty' => $avail,
                    'on_hand_qty' => (float) $b->on_hand_qty,
                    'min_stock_qty' => $min,
                    'reorder_point_qty' => $reorder,
                    'suggested_reorder_qty' => $suggestedQty,
                    'alert_level' => $alertLevel,
                ];
            }
        }

        return $alerts;
    }

    /**
     * Konfigurasi Batas Stok Minimum & Reorder Point
     */
    public function updateReorderPoint(
        int $tenantId,
        int $warehouseId,
        int $productVariantId,
        float $minStock,
        float $reorderPoint,
        ?float $maxStock = null
    ): InventoryBalance {
        $balance = InventoryBalance::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('warehouse_id', $warehouseId)
            ->where('product_variant_id', $productVariantId)
            ->first();

        if (!$balance) {
            $balance = InventoryBalance::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'warehouse_id' => $warehouseId,
                'product_variant_id' => $productVariantId,
                'on_hand_qty' => 0,
                'reserved_qty' => 0,
                'available_qty' => 0,
                'min_stock_qty' => $minStock,
                'reorder_point_qty' => $reorderPoint,
                'max_stock_qty' => $maxStock,
            ]);
        } else {
            $balance->update([
                'min_stock_qty' => $minStock,
                'reorder_point_qty' => $reorderPoint,
                'max_stock_qty' => $maxStock,
            ]);
        }

        return $balance;
    }
}
