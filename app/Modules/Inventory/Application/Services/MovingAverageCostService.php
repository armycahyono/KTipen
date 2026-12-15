<?php

namespace App\Modules\Inventory\Application\Services;

use App\Modules\Inventory\Domain\Models\InventoryCostBalance;
use Illuminate\Support\Facades\DB;

class MovingAverageCostService
{
    /**
     * Rekalkulasi HPP Bergerak (Moving Average Cost) saat barang masuk
     *
     * @param int $tenantId
     * @param int $warehouseId
     * @param int $productVariantId
     * @param float $incomingQty
     * @param float $incomingUnitPrice (termasuk porsi landed cost jika ada)
     * @return array{
     *   previous_cost: float,
     *   new_cost: float,
     *   new_total_qty: float,
     *   new_total_value: float
     * }
     */
    public function recalculateOnInbound(
        int $tenantId,
        int $warehouseId,
        int $productVariantId,
        float $incomingQty,
        ?float $incomingUnitPrice = null
    ): array {
        if ($incomingQty <= 0) {
            $current = InventoryCostBalance::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('warehouse_id', $warehouseId)
                ->where('product_variant_id', $productVariantId)
                ->first();

            return [
                'previous_cost' => $current ? (float) $current->moving_average_cost : 0.0,
                'new_cost' => $current ? (float) $current->moving_average_cost : 0.0,
                'new_total_qty' => $current ? (float) $current->total_quantity : 0.0,
                'new_total_value' => $current ? (float) $current->total_value : 0.0,
                'cost_known' => (bool) ($current && ((float) $current->moving_average_cost > 0 || $current->last_calculated_at !== null)),
            ];
        }

        $costBalance = InventoryCostBalance::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('warehouse_id', $warehouseId)
            ->where('product_variant_id', $productVariantId)
            ->lockForUpdate()
            ->first();

        $currentQty = $costBalance ? (float) $costBalance->total_quantity : 0.0;
        $currentCost = $costBalance ? (float) $costBalance->moving_average_cost : 0.0;
        $currentTotalValue = $costBalance ? (float) $costBalance->total_value : 0.0;

        // Tentukan harga unit efektif & apakah HPP diketahui:
        // Jika pengguna mengosongkan harga modal ($incomingUnitPrice === null),
        // gunakan referensi moving_average_cost yang valid agar HPP tidak terdilusi menjadi 0.
        if ($incomingUnitPrice !== null && $incomingUnitPrice > 0) {
            $effectivePrice = $incomingUnitPrice;
            $costKnown = true;
        } elseif ($incomingUnitPrice === null) {
            $ref = $this->resolveReferenceUnitCost($tenantId, $warehouseId, $productVariantId);
            if ($ref !== null && $ref > 0) {
                $effectivePrice = $ref;
                $costKnown = true;
            } else {
                $effectivePrice = null;
                $costKnown = false;
            }
        } else {
            $effectivePrice = 0.0;
            $costKnown = (bool) ($costBalance && (float) $costBalance->moving_average_cost > 0);
        }

        // Jika harga modal tidak diisi dan belum ada referensi HPP sama sekali,
        // perbarui kuantitas saja tanpa mengarang nilai HPP (last_calculated_at tetap null).
        if ($effectivePrice === null) {
            $newTotalQty = $currentQty + $incomingQty;
            $newCost = 0.0;
            $newTotalValue = 0.0;

            if (!$costBalance) {
                InventoryCostBalance::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'warehouse_id' => $warehouseId,
                    'product_variant_id' => $productVariantId,
                    'total_quantity' => $newTotalQty,
                    'total_value' => $newTotalValue,
                    'moving_average_cost' => $newCost,
                    'last_calculated_at' => null,
                ]);
            } else {
                $costBalance->update([
                    'total_quantity' => $newTotalQty,
                    'total_value' => $newTotalValue,
                    'moving_average_cost' => $newCost,
                ]);
            }

            return [
                'previous_cost' => $currentCost,
                'new_cost' => 0.0,
                'new_total_qty' => $newTotalQty,
                'new_total_value' => 0.0,
                'cost_known' => false,
            ];
        }

        // Rumus Moving Average Cost resmi:
        // Jika saldo awal negatif (akibat penjualan saat stok minus), penerimaan menutup defisit lebih dulu
        $isPriorBalanceUncosted = $costBalance !== null
            && $currentQty > 0
            && $currentCost <= 0.0
            && $currentTotalValue <= 0.0
            && $costBalance->last_calculated_at === null;

        if ($currentQty < 0) {
            $newTotalQty = $currentQty + $incomingQty;
            if ($newTotalQty <= 0) {
                $newCost = $currentCost > 0 ? $currentCost : $effectivePrice;
            } else {
                $newCost = $effectivePrice;
            }
            $newTotalValue = round($newTotalQty * $newCost, 4);
        } elseif ($currentQty == 0.0) {
            $newCost = $effectivePrice;
            $newTotalQty = $incomingQty;
            $newTotalValue = round($newTotalQty * $newCost, 4);
        } elseif ($isPriorBalanceUncosted) {
            // Stok sebelumnya masuk tanpa HPP diketahui (last_calculated_at === null).
            // Jangan anggap HPP stok awal = 0 karena akan mendilusi moving_average_cost secara keliru.
            $newTotalQty = $currentQty + $incomingQty;
            $newCost = round($effectivePrice, 4);
            $newTotalValue = round($newTotalQty * $newCost, 4);
        } else {
            $newTotalQty = $currentQty + $incomingQty;
            $incomingTotalValue = $incomingQty * $effectivePrice;
            $newTotalValue = $currentTotalValue + $incomingTotalValue;
            $newCost = round($newTotalValue / $newTotalQty, 4);
        }

        if (!$costBalance) {
            InventoryCostBalance::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'warehouse_id' => $warehouseId,
                'product_variant_id' => $productVariantId,
                'total_quantity' => $newTotalQty,
                'total_value' => $newTotalValue,
                'moving_average_cost' => $newCost,
                'last_calculated_at' => now(),
            ]);
        } else {
            $costBalance->update([
                'total_quantity' => $newTotalQty,
                'total_value' => $newTotalValue,
                'moving_average_cost' => $newCost,
                'last_calculated_at' => now(),
            ]);
        }

        return [
            'previous_cost' => $currentCost,
            'new_cost' => $newCost,
            'new_total_qty' => $newTotalQty,
            'new_total_value' => $newTotalValue,
            'cost_known' => $costKnown,
        ];
    }

    /**
     * Resolusi referensi HPP yang valid khusus untuk gudang aktif (per-warehouse MAC isolation).
     * Tidak menyalin HPP dari gudang lain saat inbound restock tanpa harga modal.
     */
    public function resolveReferenceUnitCost(int $tenantId, int $warehouseId, int $productVariantId): ?float
    {
        $whCost = InventoryCostBalance::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('warehouse_id', $warehouseId)
            ->where('product_variant_id', $productVariantId)
            ->where('moving_average_cost', '>', 0)
            ->value('moving_average_cost');

        if ($whCost !== null && (float) $whCost > 0) {
            return round((float) $whCost, 4);
        }

        $whLastTxCost = DB::table('inventory_transaction_items as iti')
            ->join('inventory_transactions as it', 'it.id', '=', 'iti.inventory_transaction_id')
            ->where('iti.tenant_id', $tenantId)
            ->where('it.tenant_id', $tenantId)
            ->where('it.warehouse_id', $warehouseId)
            ->where('iti.product_variant_id', $productVariantId)
            ->where('iti.unit_cost', '>', 0)
            ->orderByDesc('iti.id')
            ->value('iti.unit_cost');

        if ($whLastTxCost !== null && (float) $whLastTxCost > 0) {
            return round((float) $whLastTxCost, 4);
        }

        $whLastGrCost = DB::table('goods_receipt_items as gri')
            ->join('goods_receipts as gr', 'gr.id', '=', 'gri.goods_receipt_id')
            ->where('gri.tenant_id', $tenantId)
            ->where('gr.tenant_id', $tenantId)
            ->where('gr.warehouse_id', $warehouseId)
            ->where('gri.product_variant_id', $productVariantId)
            ->where('gri.unit_cost', '>', 0)
            ->orderByDesc('gri.id')
            ->value('gri.unit_cost');

        if ($whLastGrCost !== null && (float) $whLastGrCost > 0) {
            return round((float) $whLastGrCost, 4);
        }

        return null;
    }

    /**
     * Simpan referensi harga modal awal saat produk didaftarkan dengan stok awal = 0
     * tanpa memalsukan kuantitas atau nilai persediaan.
     */
    public function seedInitialUnitCost(int $tenantId, int $warehouseId, int $productVariantId, float $initialUnitCost): void
    {
        if ($initialUnitCost <= 0) {
            return;
        }

        $roundedCost = round($initialUnitCost, 4);
        $costBalance = InventoryCostBalance::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('warehouse_id', $warehouseId)
            ->where('product_variant_id', $productVariantId)
            ->lockForUpdate()
            ->first();

        if (!$costBalance) {
            InventoryCostBalance::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'warehouse_id' => $warehouseId,
                'product_variant_id' => $productVariantId,
                'total_quantity' => 0,
                'total_value' => 0,
                'moving_average_cost' => $roundedCost,
                'last_calculated_at' => now(),
            ]);
        } elseif ((float) $costBalance->total_quantity == 0.0) {
            $costBalance->update([
                'total_value' => 0,
                'moving_average_cost' => $roundedCost,
                'last_calculated_at' => now(),
            ]);
        }
    }

    /**
     * Kurangi valuasi persediaan saat barang keluar (HPP tidak berubah, hanya kuantitas dan total value).
     * Bila saldo biaya belum tersedia (misal penjualan saat stok 0/minus), buat saldo biaya negatif
     * menggunakan HPP referensi terakhir milik tenant agar HPP dan valuasi stok minus tetap konsisten.
     */
    public function reduceOnOutbound(
        int $tenantId,
        int $warehouseId,
        int $productVariantId,
        float $outboundQty
    ): float {
        $costBalance = InventoryCostBalance::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('warehouse_id', $warehouseId)
            ->where('product_variant_id', $productVariantId)
            ->lockForUpdate()
            ->first();

        if (!$costBalance) {
            $fallbackCost = $this->resolveFallbackUnitCost($tenantId, $productVariantId);
            $newQty = -$outboundQty;
            $newTotalValue = round($newQty * $fallbackCost, 4);

            InventoryCostBalance::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'warehouse_id' => $warehouseId,
                'product_variant_id' => $productVariantId,
                'total_quantity' => $newQty,
                'total_value' => $newTotalValue,
                'moving_average_cost' => $fallbackCost,
                'last_calculated_at' => now(),
            ]);

            return $fallbackCost;
        }

        $currentCost = (float) $costBalance->moving_average_cost;
        if ($currentCost <= 0.0 && (float) $costBalance->total_quantity <= 0.0) {
            $fallbackCost = $this->resolveFallbackUnitCost($tenantId, $productVariantId);
            if ($fallbackCost > 0.0) {
                $currentCost = $fallbackCost;
            }
        }

        $newQty = (float) $costBalance->total_quantity - $outboundQty;
        $newTotalValue = round($newQty * $currentCost, 4);

        $costBalance->update([
            'total_quantity' => $newQty,
            'total_value' => $newTotalValue,
            'moving_average_cost' => $currentCost,
            'last_calculated_at' => $currentCost > 0.0 ? now() : $costBalance->last_calculated_at,
        ]);

        return $currentCost;
    }

    /**
     * Resolusi HPP referensi berbasis riwayat biaya resmi milik tenant untuk kebutuhan
     * estimasi COGS saat penjualan stok minus (negative-stock outbound fallback), bukan
     * untuk mengopi HPP antar-gudang pada inbound restock tanpa harga modal:
     * 1. Saldo biaya varian yang sama pada gudang lain di tenant yang sama.
     * 2. Item transaksi persediaan terakhir (inventory_transaction_items + inventory_transactions) dengan unit_cost > 0.
     * 3. Item penerimaan barang (goods_receipt_items) terakhir dengan unit_cost > 0.
     */
    public function resolveFallbackUnitCost(int $tenantId, int $productVariantId): float
    {
        $otherWarehouseCost = InventoryCostBalance::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('product_variant_id', $productVariantId)
            ->where('moving_average_cost', '>', 0)
            ->orderByDesc('last_calculated_at')
            ->value('moving_average_cost');

        if ($otherWarehouseCost !== null && (float) $otherWarehouseCost > 0) {
            return round((float) $otherWarehouseCost, 4);
        }

        $lastTxCost = DB::table('inventory_transaction_items as iti')
            ->join('inventory_transactions as it', 'it.id', '=', 'iti.inventory_transaction_id')
            ->where('iti.tenant_id', $tenantId)
            ->where('it.tenant_id', $tenantId)
            ->where('iti.product_variant_id', $productVariantId)
            ->where('iti.unit_cost', '>', 0)
            ->orderByDesc('iti.id')
            ->value('iti.unit_cost');

        if ($lastTxCost !== null && (float) $lastTxCost > 0) {
            return round((float) $lastTxCost, 4);
        }

        $lastGrCost = DB::table('goods_receipt_items')
            ->where('tenant_id', $tenantId)
            ->where('product_variant_id', $productVariantId)
            ->where('unit_cost', '>', 0)
            ->orderByDesc('id')
            ->value('unit_cost');

        return ($lastGrCost !== null && (float) $lastGrCost > 0)
            ? round((float) $lastGrCost, 4)
            : 0.0;
    }
}
