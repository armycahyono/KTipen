<?php

namespace App\Modules\Procurement\Application\Services;

use App\Modules\Procurement\Domain\Models\PurchaseOrder;
use App\Modules\Procurement\Domain\Models\PurchaseOrderItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class PurchaseOrderService
{
    /**
     * Buat dokumen Purchase Order baru.
     * Mendukung kebijakan approval opsional via tenant_settings ('procurement_settings'):
     * - require_po_approval (bool, default false untuk UMKM)
     * - approval_threshold (float, default 0)
     */
    public function createPurchaseOrder(
        int $tenantId,
        int $branchId,
        int $supplierId,
        array $items, // [ ['product_variant_id' => int, 'unit_id' => int, 'ordered_qty' => float, 'unit_price' => float] ]
        ?string $expectedDeliveryDate = null,
        ?string $notes = null,
        ?int $userId = null
    ): PurchaseOrder {
        if (empty($items)) {
            throw new RuntimeException('Daftar item Purchase Order tidak boleh kosong.');
        }

        return DB::transaction(function () use (
            $tenantId,
            $branchId,
            $supplierId,
            $items,
            $expectedDeliveryDate,
            $notes,
            $userId
        ) {
            $supplierValid = DB::table('suppliers')
                ->where('tenant_id', $tenantId)
                ->where('id', $supplierId)
                ->where('is_active', true)
                ->exists();
            if (!$supplierValid) {
                throw new RuntimeException('Supplier tidak ditemukan atau berstatus nonaktif pada tenant ini.');
            }

            $branchValid = DB::table('branches')
                ->where('tenant_id', $tenantId)
                ->where('id', $branchId)
                ->where('status', 'active')
                ->exists();
            if (!$branchValid) {
                throw new RuntimeException('Cabang tidak valid atau tidak aktif pada tenant ini.');
            }

            $variantIds = array_values(array_unique(array_map(fn ($i) => (int) ($i['product_variant_id'] ?? 0), $items)));
            $ownedVariants = DB::table('product_variants')
                ->where('tenant_id', $tenantId)
                ->whereIn('id', $variantIds)
                ->count();
            if ($ownedVariants !== count($variantIds)) {
                throw new RuntimeException('Terdapat varian produk yang bukan milik tenant ini.');
            }

            $poNumber = 'PO-' . date('Ymd') . '-' . strtoupper(Str::random(6));

            $subtotal = 0.0;
            foreach ($items as $item) {
                $qty = (float) $item['ordered_qty'];
                $price = (float) $item['unit_price'];
                $subtotal += ($qty * $price);
            }

            // Evaluasi kebijakan approval PO dari tenant_settings
            $policyRow = DB::table('tenant_settings')
                ->where('tenant_id', $tenantId)
                ->where('setting_key', 'procurement_settings')
                ->value('setting_value');
            $policy = is_string($policyRow) ? json_decode($policyRow, true) : null;
            $requireApproval = is_array($policy) && !empty($policy['require_po_approval']);
            $approvalThreshold = is_array($policy) ? (float) ($policy['approval_threshold'] ?? 0.0) : 0.0;

            $needsApproval = $requireApproval && ($subtotal >= $approvalThreshold);

            $purchaseOrder = PurchaseOrder::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'branch_id' => $branchId,
                'supplier_id' => $supplierId,
                'po_number' => $poNumber,
                'po_date' => now()->toDateString(),
                'expected_delivery_date' => $expectedDeliveryDate,
                'subtotal' => $subtotal,
                'discount_amount' => 0.0,
                'tax_amount' => 0.0,
                'total_amount' => $subtotal,
                'status' => $needsApproval ? 'pending_approval' : 'approved',
                'notes' => $notes,
                'created_by_user_id' => $userId,
                'approved_by_user_id' => $needsApproval ? null : $userId,
                'approved_at' => $needsApproval ? null : now(),
            ]);

            foreach ($items as $item) {
                $qty = (float) $item['ordered_qty'];
                $price = (float) $item['unit_price'];
                $lineTotal = round($qty * $price, 4);

                PurchaseOrderItem::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'purchase_order_id' => $purchaseOrder->id,
                    'product_variant_id' => (int) $item['product_variant_id'],
                    'unit_id' => $item['unit_id'] ?? null,
                    'ordered_qty' => $qty,
                    'received_qty' => 0.0,
                    'billed_qty' => 0.0,
                    'unit_price' => $price,
                    'subtotal' => $lineTotal,
                    'total' => $lineTotal,
                ]);
            }

            return $purchaseOrder->load('items');
        });
    }

    /**
     * Setujui Purchase Order yang berstatus pending_approval / draft.
     */
    public function approvePurchaseOrder(int $tenantId, int $purchaseOrderId, int $approverUserId): PurchaseOrder
    {
        return DB::transaction(function () use ($tenantId, $purchaseOrderId, $approverUserId) {
            $po = PurchaseOrder::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('id', $purchaseOrderId)
                ->lockForUpdate()
                ->firstOrFail();

            if (!in_array($po->status, ['draft', 'pending_approval'], true)) {
                throw new RuntimeException("Purchase Order {$po->po_number} dengan status '{$po->status}' tidak dapat disetujui.");
            }

            if ($po->created_by_user_id && (int) $po->created_by_user_id === $approverUserId) {
                $isOwnerOrSuper = DB::table('tenants')
                    ->where('id', $tenantId)
                    ->where('owner_user_id', $approverUserId)
                    ->exists()
                    || in_array(strtolower((string) DB::table('users')->where('id', $approverUserId)->value('role')), ['owner', 'super_admin'], true);

                if (!$isOwnerOrSuper) {
                    throw new RuntimeException('Pembuat Purchase Order tidak diperbolehkan menyetujui PO-nya sendiri.');
                }
            }

            $po->update([
                'status' => 'approved',
                'approved_by_user_id' => $approverUserId,
                'approved_at' => now(),
            ]);

            return $po->load('items');
        });
    }

    /**
     * Batalkan Purchase Order yang belum diterima (BF-PROC-001)
     */
    public function cancelPurchaseOrder(int $tenantId, int $purchaseOrderId, ?string $reason = null): PurchaseOrder
    {
        return DB::transaction(function () use ($tenantId, $purchaseOrderId, $reason) {
            $po = PurchaseOrder::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('id', $purchaseOrderId)
                ->lockForUpdate()
                ->firstOrFail();

            if (!in_array($po->status, ['draft', 'pending_approval', 'approved'], true)) {
                throw new RuntimeException("Purchase Order {$po->po_number} dengan status '{$po->status}' tidak dapat dibatalkan.");
            }

            $hasReceipts = DB::table('goods_receipts')
                ->where('tenant_id', $tenantId)
                ->where('purchase_order_id', $po->id)
                ->exists();
            if ($hasReceipts) {
                throw new RuntimeException("Purchase Order {$po->po_number} sudah memiliki penerimaan barang sehingga tidak dapat dibatalkan.");
            }

            $po->update([
                'status' => 'cancelled',
                'notes' => $reason ? trim(($po->notes ? $po->notes . ' | ' : '') . "Dibatalkan: {$reason}") : $po->notes,
            ]);

            return $po->fresh(['items']);
        });
    }
}
