<?php

namespace App\Modules\Procurement\Application\Services;

use App\Modules\Inventory\Application\Services\InventoryService;
use App\Modules\Procurement\Domain\Models\GoodsReceipt;
use App\Modules\Procurement\Domain\Models\GoodsReceiptItem;
use App\Modules\Procurement\Domain\Models\PurchaseOrder;
use App\Modules\Procurement\Domain\Models\PurchaseOrderItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GoodsReceiptService
{
    public function __construct(
        protected InventoryService $inventoryService
    ) {}

    /**
     * Proses Penerimaan Barang Fisik (Goods Receipt) dari PO
     * Menerapkan 3-Way Matching & memicu penambahan stok fisik di Modul 4
     */
    public function receiveFromPurchaseOrder(
        int $tenantId,
        int $purchaseOrderId,
        int $warehouseId,
        array $receivedItems, // [ ['purchase_order_item_id' => int, 'received_qty' => float, 'rejected_qty' => float, 'unit_cost' => float] ]
        ?string $deliveryOrderNumber = null,
        ?int $userId = null,
        ?string $notes = null,
        float $landedCost = 0.0 // Ongkos kirim / biaya tambahan yang dialokasikan
    ): GoodsReceipt {
        return DB::transaction(function () use (
            $tenantId,
            $purchaseOrderId,
            $warehouseId,
            $receivedItems,
            $deliveryOrderNumber,
            $userId,
            $notes,
            $landedCost
        ) {
            $po = PurchaseOrder::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('id', $purchaseOrderId)
                ->lockForUpdate()
                ->firstOrFail();

            if (!in_array($po->status, ['approved', 'partially_received'], true)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'purchase_order_id' => "Purchase Order {$po->po_number} berstatus '{$po->status}' dan belum disetujui atau sudah selesai.",
                ]);
            }

            if (empty($receivedItems)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'items' => 'Daftar item penerimaan barang tidak boleh kosong.',
                ]);
            }

            // INV-02: Validasi gudang penerima milik tenant yang sama, aktif, dan terhubung aktif ke cabang PO di branch_warehouse
            $warehouse = \Illuminate\Support\Facades\DB::table('warehouses')
                ->where('tenant_id', $tenantId)
                ->where('id', $warehouseId)
                ->where('status', 'active')
                ->first();

            if (!$warehouse) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'warehouse_id' => 'Gudang penerimaan tidak ditemukan atau tidak aktif pada tenant ini.',
                ]);
            }

            if ($po->branch_id) {
                $hasMapping = \Illuminate\Support\Facades\DB::table('branch_warehouse')
                    ->where('tenant_id', $tenantId)
                    ->where('branch_id', (int) $po->branch_id)
                    ->where('warehouse_id', (int) $warehouseId)
                    ->where('status', 'active')
                    ->exists();

                if (!$hasMapping) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'warehouse_id' => 'Gudang penerimaan tidak terhubung aktif dengan cabang pada Purchase Order.',
                    ]);
                }
            }

            $receiptNumber = 'GR-' . date('Ymd') . '-' . strtoupper(Str::random(6));

            $goodsReceipt = GoodsReceipt::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'branch_id' => $po->branch_id,
                'warehouse_id' => $warehouseId,
                'supplier_id' => $po->supplier_id,
                'purchase_order_id' => $po->id,
                'receipt_number' => $receiptNumber,
                'receipt_date' => now(),
                'delivery_order_number' => $deliveryOrderNumber,
                'status' => 'received',
                'notes' => $notes,
                'received_by_user_id' => $userId,
            ]);

            // Hitung total penerimaan untuk alokasi landed cost proporsional (fallback ke unit_price PO — BF-PROC-002)
            $poItemPriceMap = PurchaseOrderItem::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('purchase_order_id', $po->id)
                ->pluck('unit_price', 'id')
                ->toArray();

            $totalInboundValue = 0.0;
            $totalReceivedValue = 0.0;

            foreach ($receivedItems as $itemInput) {
                $accepted = (float) $itemInput['received_qty'] - (float) ($itemInput['rejected_qty'] ?? 0);
                $poItemIdForVal = (int) ($itemInput['purchase_order_item_id'] ?? 0);
                $unitCost = isset($itemInput['unit_cost']) && $itemInput['unit_cost'] !== '' && $itemInput['unit_cost'] !== null
                    ? (float) $itemInput['unit_cost']
                    : (float) ($poItemPriceMap[$poItemIdForVal] ?? 0.0);
                $totalInboundValue += max(0, $accepted * $unitCost);
            }

            $landedCostRecord = null;
            if ($landedCost > 0) {
                $landedCostRecord = PurchaseLandedCost::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'goods_receipt_id' => $goodsReceipt->id,
                    'cost_type' => 'freight',
                    'cost_name' => 'Biaya Logistik & Pengiriman Pengadaan',
                    'amount' => $landedCost,
                    'allocation_method' => 'value',
                ]);
            }

            $totalReceivedValue = 0.0;

            foreach ($receivedItems as $itemInput) {
                $poItemId = (int) $itemInput['purchase_order_item_id'];
                // INV-03: Wajib item milik PO yang sedang diterima
                $poItem = PurchaseOrderItem::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('purchase_order_id', $po->id)
                    ->where('id', $poItemId)
                    ->lockForUpdate()
                    ->firstOrFail();

                $receivedQty = (float) $itemInput['received_qty'];
                $rejectedQty = (float) ($itemInput['rejected_qty'] ?? 0.0);

                if ($receivedQty <= 0) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'received_qty' => 'Kuantitas diterima harus lebih dari 0.',
                    ]);
                }

                if ($rejectedQty < 0) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'rejected_qty' => 'Kuantitas ditolak tidak boleh bernilai negatif.',
                    ]);
                }

                if ($rejectedQty > $receivedQty + 0.0001) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'rejected_qty' => "Kuantitas ditolak ({$rejectedQty}) tidak boleh melebihi kuantitas diterima ({$receivedQty}).",
                    ]);
                }

                $acceptedQty = round($receivedQty - $rejectedQty, 6);

                // INV-04: Tolak penerimaan melebihi sisa kuantitas pesanan
                $newReceivedTotal = (float) $poItem->received_qty + $acceptedQty;
                if ($newReceivedTotal > (float) $poItem->ordered_qty + 0.0001) {
                    $remainingQty = max(0.0, (float) $poItem->ordered_qty - (float) $poItem->received_qty);
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'received_qty' => "Kuantitas diterima ({$acceptedQty}) melebihi sisa pesanan PO (Maks: {$remainingQty}).",
                    ]);
                }
                $baseUnitCost = isset($itemInput['unit_cost']) && $itemInput['unit_cost'] !== '' && $itemInput['unit_cost'] !== null
                    ? (float) $itemInput['unit_cost']
                    : (float) $poItem->unit_price;

                // Alokasi Landed Cost proporsional jika ada ongkos kirim
                $allocatedLandedCostPerUnit = 0.0;
                if ($landedCost > 0 && $totalInboundValue > 0 && $acceptedQty > 0) {
                    $itemTotal = $acceptedQty * $baseUnitCost;
                    $portion = $itemTotal / $totalInboundValue;
                    $allocatedLandedCostPerUnit = ($landedCost * $portion) / $acceptedQty;
                }

                $finalUnitCost = $baseUnitCost + $allocatedLandedCostPerUnit;
                $lineTotalCost = round($acceptedQty * $finalUnitCost, 4);

                // 1. Simpan Goods Receipt Item
                $grItem = GoodsReceiptItem::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'goods_receipt_id' => $goodsReceipt->id,
                    'purchase_order_item_id' => $poItem->id,
                    'product_variant_id' => $poItem->product_variant_id,
                    'received_qty' => $receivedQty,
                    'accepted_qty' => $acceptedQty,
                    'rejected_qty' => $rejectedQty,
                    'unit_cost' => $finalUnitCost,
                    'total_cost' => $lineTotalCost,
                ]);

                if ($landedCostRecord && $allocatedLandedCostPerUnit > 0) {
                    PurchaseLandedCostAllocation::withoutGlobalScopes()->create([
                        'tenant_id' => $tenantId,
                        'purchase_landed_cost_id' => $landedCostRecord->id,
                        'goods_receipt_item_id' => $grItem->id,
                        'allocated_amount' => round($allocatedLandedCostPerUnit * $acceptedQty, 4),
                    ]);
                }

                // 2. Update status kuantitas pada PO Item
                $newReceivedTotal = (float) $poItem->received_qty + $acceptedQty;
                $poItem->update([
                    'received_qty' => $newReceivedTotal,
                ]);

                // 3. Masukkan stok fisik ke Modul 4 (Inventory) & Update HPP MAC
                if ($acceptedQty > 0) {
                    $this->inventoryService->recordStockIn(
                        tenantId: $tenantId,
                        warehouseId: $warehouseId,
                        productVariantId: $poItem->product_variant_id,
                        quantity: $acceptedQty,
                        unitCost: $finalUnitCost,
                        transactionType: 'purchase_receipt',
                        referenceType: 'GoodsReceipt',
                        referenceId: $goodsReceipt->id,
                        userId: $userId,
                        notes: "Penerimaan BPB {$receiptNumber} dari PO {$po->po_number}"
                    );
                    $totalReceivedValue = round($totalReceivedValue + $lineTotalCost, 4);
                }
            }

            // 4. Update status PO (3-Way Matching Check)
            $allPoItems = PurchaseOrderItem::withoutGlobalScopes()
                ->where('purchase_order_id', $po->id)
                ->get();

            $isFullyReceived = true;
            $hasAnyReceived = false;

            foreach ($allPoItems as $pi) {
                if ((float) $pi->received_qty < (float) $pi->ordered_qty) {
                    $isFullyReceived = false;
                }
                if ((float) $pi->received_qty > 0) {
                    $hasAnyReceived = true;
                }
            }

            $newPoStatus = $isFullyReceived ? 'fully_received' : ($hasAnyReceived ? 'partially_received' : 'approved');
            $po->update(['status' => $newPoStatus]);

            return $goodsReceipt->load('items');
        });
    }
}
