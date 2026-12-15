<?php

namespace App\Modules\Sales\Application\Services;

use App\Models\User;
use App\Modules\Inventory\Application\Services\InventoryService;
use App\Modules\Sales\Domain\Models\PaymentRefund;
use App\Modules\Sales\Domain\Models\Sale;
use App\Modules\Sales\Domain\Models\SaleItem;
use App\Modules\Sales\Domain\Models\SalesReturn;
use App\Modules\Sales\Domain\Models\SalesReturnItem;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SalesReturnService
{
    public function __construct(
        protected InventoryService $inventoryService
    ) {}

    /**
     * Cari Transaksi Penjualan Berdasarkan Nomor Faktur untuk Retur
     */
    public function lookupSaleForReturn(int $tenantId, string $invoiceNumber): ?array
    {
        $sale = Sale::withoutGlobalScopes()
            ->with(['items.variant.product', 'items.variant.baseUnit', 'customer'])
            ->where('tenant_id', $tenantId)
            ->where('invoice_number', trim($invoiceNumber))
            ->first();

        if (!$sale) {
            return null;
        }

        // Ambil riwayat item yang sudah pernah diretur sebelumnya
        $existingReturns = SalesReturnItem::withoutGlobalScopes()
            ->join('sales_returns', 'sales_returns.id', '=', 'sales_return_items.sales_return_id')
            ->where('sales_returns.sale_id', $sale->id)
            ->where('sales_returns.status', '!=', 'cancelled')
            ->select('sales_return_items.sale_item_id', DB::raw('SUM(sales_return_items.quantity) as returned_qty'))
            ->groupBy('sales_return_items.sale_item_id')
            ->pluck('returned_qty', 'sale_item_id')
            ->toArray();

        $items = [];
        foreach ($sale->items as $item) {
            $alreadyReturned = (float) ($existingReturns[$item->id] ?? 0.0);
            $purchasedQty = (float) $item->quantity;
            $maxReturnable = max(0.0, $purchasedQty - $alreadyReturned);

            $items[] = [
                'sale_item_id' => $item->id,
                'product_variant_id' => $item->product_variant_id,
                'product_name' => $item->variant?->product?->name ?? $item->variant?->variant_name ?? 'Produk #' . $item->product_variant_id,
                'sku' => $item->variant?->sku ?? '-',
                'unit_name' => $item->variant?->baseUnit?->unit_name ?? 'Pcs',
                'purchased_qty' => $purchasedQty,
                'already_returned_qty' => $alreadyReturned,
                'max_returnable_qty' => $maxReturnable,
                'unit_price' => (float) $item->unit_price,
                'subtotal' => (float) $item->subtotal,
            ];
        }

        return [
            'sale_id' => $sale->id,
            'invoice_number' => $sale->invoice_number,
            'sale_date' => $sale->sale_date,
            'customer_name' => $sale->customer?->name ?? 'Pelanggan Umum',
            'order_type' => $sale->order_type,
            'branch_id' => $sale->branch_id,
            'warehouse_id' => $sale->warehouse_id,
            'grand_total' => (float) $sale->grand_total,
            'items' => $items,
        ];
    }

    /**
     * Proses Retur Penjualan & Pengembalian Dana (Refund)
     */
    public function processReturn(array $payload, int $userId): SalesReturn
    {
        $tenantId = (int) $payload['tenant_id'];
        $saleId = (int) $payload['sale_id'];
        $refundMethod = $payload['refund_method'] ?? 'cash';
        $reason = $payload['reason'] ?? 'Retur barang rusak / komplain pelanggan';
        $supervisorPin = isset($payload['supervisor_pin']) ? trim((string) $payload['supervisor_pin']) : '';
        $itemsToReturn = $payload['items'] ?? [];

        if (empty($itemsToReturn)) {
            throw ValidationException::withMessages([
                'items' => 'Item yang diretur tidak boleh kosong.',
            ]);
        }

        // Agregasi kuantitas per sale_item_id agar duplikasi item dalam satu request tidak melewati batas retur
        $aggregatedItems = [];
        foreach ($itemsToReturn as $retItem) {
            $saleItemId = (int) $retItem['sale_item_id'];
            $qty = (float) $retItem['quantity'];
            $condition = in_array(($retItem['condition'] ?? 'good'), ['good', 'damaged'], true)
                ? (string) ($retItem['condition'] ?? 'good')
                : 'good';
            if ($qty <= 0) {
                continue;
            }
            if (!isset($aggregatedItems[$saleItemId])) {
                $aggregatedItems[$saleItemId] = [
                    'sale_item_id' => $saleItemId,
                    'quantity' => 0.0,
                    'condition' => $condition,
                    'return_reason' => $retItem['return_reason'] ?? $reason,
                ];
            }
            $aggregatedItems[$saleItemId]['quantity'] += $qty;
            if ($condition === 'damaged') {
                $aggregatedItems[$saleItemId]['condition'] = 'damaged';
            }
        }

        if (empty($aggregatedItems)) {
            throw ValidationException::withMessages([
                'items' => 'Kuantitas item yang diretur harus lebih besar dari nol.',
            ]);
        }

        return DB::transaction(function () use (
            $tenantId,
            $saleId,
            $refundMethod,
            $reason,
            $supervisorPin,
            $aggregatedItems,
            $userId
        ) {
            $sale = Sale::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('id', $saleId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($sale->status === 'voided') {
                throw ValidationException::withMessages([
                    'sale_id' => 'Transaksi yang sudah dibatalkan (void) tidak dapat diretur.',
                ]);
            }

            // Tahap 4: branch_id & warehouse_id retur WAJIB berasal dari transaksi penjualan asli
            $branchId = (int) $sale->branch_id;
            $warehouseId = (int) $sale->warehouse_id;

            if ($branchId <= 0 || $warehouseId <= 0) {
                throw ValidationException::withMessages([
                    'sale_id' => 'Transaksi penjualan asli tidak memiliki referensi cabang atau gudang yang valid.',
                ]);
            }

            $user = User::findOrFail($userId);
            if (!$user->canAccessBranch($branchId, $tenantId)) {
                throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException(
                    'Anda tidak memiliki akses ke cabang transaksi penjualan ini.'
                );
            }

            // Otorisasi Supervisor / Admin / Owner untuk Retur Penjualan
            $approvedByUserId = $userId;
            if (!$this->canProcessHistoricalReturn($user, $tenantId, $branchId)) {
                throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException(
                    'Retur penjualan dan pengembalian dana hanya dapat diproses oleh Supervisor, Admin, atau Owner.'
                );
            }

            $isActiveMapping = DB::table('branch_warehouse as bw')
                ->join('warehouses as w', 'w.id', '=', 'bw.warehouse_id')
                ->where('bw.tenant_id', $tenantId)
                ->where('bw.branch_id', $branchId)
                ->where('bw.warehouse_id', $warehouseId)
                ->where('bw.status', 'active')
                ->where('w.tenant_id', $tenantId)
                ->where('w.status', 'active')
                ->exists();

            if ($isActiveMapping) {
                if (!$user->canAccessWarehouse($warehouseId, $branchId, $tenantId)) {
                    throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException(
                        'Anda tidak memiliki hak akses ke gudang asal transaksi penjualan ini.'
                    );
                }
            } else {
                // Retur historis: pemetaan cabang-gudang atau gudang sudah tidak aktif, wajib otorisasi khusus
                if (!$this->canProcessHistoricalReturn($user, $tenantId, $branchId)) {
                    throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException(
                        'Retur historis untuk gudang yang sudah tidak aktif memerlukan otorisasi khusus supervisor atau admin.'
                    );
                }
            }

            $dateStr = Carbon::now()->format('Ymd');
            $returnNumber = \App\Core\Support\DocumentSequence::next($tenantId, 'sales_returns', 'return_number', "RET-{$dateStr}-", 4);

            $salesReturn = SalesReturn::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'sale_id' => $sale->id,
                'branch_id' => $branchId,
                'return_number' => $returnNumber,
                'return_date' => now(),
                'total_refund_amount' => 0,
                'status' => 'completed',
                'reason' => $reason,
                'processed_by_user_id' => $userId,
            ]);

            $totalRefund = 0.0;
            $totalRestockedCogs = 0.0;
            $totalReturnTax = 0.0;

            foreach ($aggregatedItems as $retItem) {
                $saleItemId = (int) $retItem['sale_item_id'];
                $returnQty = (float) $retItem['quantity'];
                $condition = (string) ($retItem['condition'] ?? 'good');

                if ($returnQty <= 0) {
                    continue;
                }

                $saleItem = SaleItem::withoutGlobalScopes()
                    ->where('id', $saleItemId)
                    ->where('sale_id', $sale->id)
                    ->firstOrFail();

                // Validasi batas maksimum kuantitas yang bisa diretur (kecualikan retur yang dibatalkan)
                $alreadyReturned = (float) DB::table('sales_return_items as sri')
                    ->join('sales_returns as sr', 'sr.id', '=', 'sri.sales_return_id')
                    ->where('sri.tenant_id', $tenantId)
                    ->where('sri.sale_item_id', $saleItemId)
                    ->where('sr.status', '!=', 'cancelled')
                    ->sum('sri.quantity');

                $maxAvailable = (float) $saleItem->quantity - $alreadyReturned;
                if ($returnQty > $maxAvailable) {
                    throw ValidationException::withMessages([
                        'quantity' => "Kuantitas retur untuk item #{$saleItemId} melebihi sisa pembelian (Maks: {$maxAvailable}).",
                    ]);
                }

                // Hitung nilai bersih proporsional item (setelah diskon & pajak per item)
                $soldQty = max(0.0001, (float) $saleItem->quantity);
                $netUnitPrice = ((float) ($saleItem->total ?? 0) > 0)
                    ? ((float) $saleItem->total / $soldQty)
                    : (float) $saleItem->unit_price;
                $unitPrice = round($netUnitPrice, 4);
                $itemSubtotal = round($returnQty * $unitPrice, 4);
                $totalRefund += $itemSubtotal;

                $itemTaxPerUnit = ((float) ($saleItem->tax_amount ?? 0)) / $soldQty;
                $totalReturnTax += round($returnQty * $itemTaxPerUnit, 4);

                // Simpan item retur
                $returnItemModel = SalesReturnItem::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'sales_return_id' => $salesReturn->id,
                    'sale_item_id' => $saleItemId,
                    'product_variant_id' => $saleItem->product_variant_id,
                    'quantity' => $returnQty,
                    'unit_price' => $unitPrice,
                    'subtotal' => $itemSubtotal,
                    'return_reason' => $retItem['return_reason'] ?? $reason,
                ]);

                // Catat inspeksi kondisi barang (good vs damaged) — BF-RET-002
                DB::table('sales_return_inspections')->insert([
                    'tenant_id' => $tenantId,
                    'sales_return_item_id' => $returnItemModel->id,
                    'condition_status' => $condition,
                    'action_taken' => $condition === 'good' ? 'restock' : 'scrap',
                    'notes' => $retItem['return_reason'] ?? $reason,
                    'inspected_by_user_id' => $userId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                // Gunakan HPP historis saat terjual atau Moving Average berjalan (jangan 0)
                $restoreUnitCost = (float) ($saleItem->unit_cost ?? 0);
                if ($restoreUnitCost <= 0) {
                    $restoreUnitCost = (float) (DB::table('inventory_cost_balances')
                        ->where('tenant_id', $tenantId)
                        ->where('warehouse_id', $sale->warehouse_id)
                        ->where('product_variant_id', $saleItem->product_variant_id)
                        ->value('moving_average_cost') ?? 0);
                }

                // HANYA barang layak jual ('good') yang direstorasi ke stok jual gudang (dalam satuan dasar); barang rusak ('damaged') tidak masuk stok jual!
                if ($condition === 'good') {
                    $baseReturnQty = $returnQty;
                    $soldUnitId = (int) ($saleItem->unit_id ?? 0);
                    if ($soldUnitId > 0) {
                        $baseUnitId = (int) (DB::table('product_variants')->where('id', $saleItem->product_variant_id)->value('base_unit_id') ?? 0);
                        if ($baseUnitId > 0 && $soldUnitId !== $baseUnitId) {
                            $conv = (float) (DB::table('product_unit_conversions')
                                ->where('tenant_id', $tenantId)
                                ->where('product_variant_id', $saleItem->product_variant_id)
                                ->where('unit_id', $soldUnitId)
                                ->value('conversion_factor') ?? 0);
                            if ($conv > 0) {
                                $baseReturnQty = round($returnQty * $conv, 6);
                            }
                        }
                    }

                    $this->inventoryService->recordStockIn(
                        tenantId: $tenantId,
                        warehouseId: $sale->warehouse_id,
                        productVariantId: $saleItem->product_variant_id,
                        quantity: $baseReturnQty,
                        unitCost: $restoreUnitCost > 0 ? $restoreUnitCost : null,
                        transactionType: 'sales_return',
                        referenceType: 'sales_returns',
                        referenceId: $salesReturn->id,
                        userId: $userId,
                        notes: "Restorasi stok layak jual dari retur {$returnNumber}"
                    );
                    $totalRestockedCogs += round($baseReturnQty * $restoreUnitCost, 4);
                }
            }

            // 1. Hitung refund berdasarkan nilai yang sudah dibayar pada transaksi
            $previousRefunded = (float) PaymentRefund::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('sale_id', $sale->id)
                ->where('status', 'completed')
                ->sum('refund_amount');
            $maxRefundable = max(0.0, (float) $sale->paid_amount - $previousRefunded);
            $cashRefund = min(max(0.0, round($totalRefund, 4)), $maxRefundable);
            $effectiveTotalCredit = round($cashRefund, 4);

            // Perbarui total nilai retur
            $salesReturn->update([
                'total_refund_amount' => $effectiveTotalCredit,
            ]);

            if ($cashRefund > 0.0001) {
                $refundNumber = \App\Core\Support\DocumentSequence::next($tenantId, 'payment_refunds', 'refund_number', "REF-{$dateStr}-", 4);
                PaymentRefund::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'sale_id' => $sale->id,
                    'payment_id' => null,
                    'refund_number' => $refundNumber,
                    'refund_amount' => $cashRefund,
                    'refund_method' => $refundMethod,
                    'reason' => $reason,
                    'status' => 'completed',
                    'approved_by_user_id' => $approvedByUserId,
                    'created_by_user_id' => $userId,
                ]);

                $isCashRefund = match ($refundMethod) {
                    'cash' => true,
                    'bank_transfer' => false,
                    default => (bool) (DB::table('payment_allocations as pa')
                        ->join('payments as p', 'p.id', '=', 'pa.payment_id')
                        ->join('payment_methods as pm', 'pm.id', '=', 'p.payment_method_id')
                        ->where('pa.tenant_id', $tenantId)
                        ->where('pa.allocatable_type', 'sale')
                        ->where('pa.allocatable_id', $sale->id)
                        ->orderBy('pa.id')
                        ->value('pm.is_cash') ?? true),
                };

                // Jika refund tunai dan ada shift terbuka, kurangi expected_cash shift
                if ($isCashRefund) {
                    $shift = null;
                    if ($sale->cashier_shift_id) {
                        $shift = \App\Modules\Sales\Domain\Models\CashierShift::withoutGlobalScopes()
                            ->where('tenant_id', $tenantId)
                            ->where('id', $sale->cashier_shift_id)
                            ->where('status', 'open')
                            ->lockForUpdate()
                            ->first();
                    }
                    if (!$shift) {
                            $shift = \App\Modules\Sales\Domain\Models\CashierShift::withoutGlobalScopes()
                                ->where('tenant_id', $tenantId)
                                ->where('branch_id', $branchId)
                                ->where('status', 'open')
                                ->orderByDesc('id')
                                ->lockForUpdate()
                                ->first();
                        }
                        if ($shift) {
                            $shift->expected_cash = max(0.0, (float) $shift->expected_cash - $cashRefund);
                            $shift->save();
                        }
                    }
            }

            // 3. Perbarui status Sale ('returned' vs 'partially_returned')
            $totalSoldQty = (float) DB::table('sale_items')
                ->where('tenant_id', $tenantId)
                ->where('sale_id', $sale->id)
                ->sum('quantity');
            $totalReturnedQtyAll = (float) DB::table('sales_return_items as sri')
                ->join('sales_returns as sr', 'sr.id', '=', 'sri.sales_return_id')
                ->where('sri.tenant_id', $tenantId)
                ->where('sr.sale_id', $sale->id)
                ->where('sr.status', '!=', 'cancelled')
                ->sum('sri.quantity');

            $newSaleStatus = ($totalSoldQty > 0 && $totalReturnedQtyAll >= ($totalSoldQty - 0.0001))
                ? 'returned'
                : 'partially_returned';
            $sale->update(['status' => $newSaleStatus]);

            // 5. Catat Audit Log
            \App\Modules\SaaS\Application\Services\TenantAuditLogger::logInternal(
                request: request(),
                tenantId: $tenantId,
                module: 'sales',
                action: 'SALES_RETURN_PROCESSED',
                description: "Memproses retur penjualan {$returnNumber} untuk faktur {$sale->invoice_number}",
                severity: 'important',
                subjectType: 'sales_return',
                subjectId: (int) $salesReturn->id,
                newValues: [
                    'return_number' => $returnNumber,
                    'sale_id' => (int) $sale->id,
                    'total_refund' => $effectiveTotalCredit,
                    'ar_reduction' => $arReduction,
                    'cash_refund' => $cashRefund,
                    'approved_by_user_id' => $approvedByUserId,
                ],
                branchId: $branchId
            );

            return $salesReturn->load(['sale', 'items.variant.product', 'processedBy']);
        });
    }

    /**
     * Riwayat Seluruh Retur Penjualan
     */
    public function getReturnHistory(int $tenantId, ?int $branchId = null, ?array $allowedBranchIds = null)
    {
        $query = SalesReturn::withoutGlobalScopes()
            ->with(['sale.customer', 'items.variant.product', 'processedBy'])
            ->where('tenant_id', $tenantId)
            ->orderByDesc('id');

        if ($branchId) {
            $query->where('branch_id', $branchId);
        } elseif ($allowedBranchIds !== null) {
            if (empty($allowedBranchIds)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('branch_id', $allowedBranchIds);
            }
        }

        return $query->paginate(20);
    }

    /**
     * Otorisasi khusus untuk memproses retur historis (pemetaan cabang-gudang sudah non-aktif).
     * Tetap dibatasi pada tenant & cabang penjualan asli, sehingga tidak dapat digunakan untuk mutasi gudang lain.
     */
    private function canProcessHistoricalReturn(User $user, int $tenantId, int $branchId): bool
    {
        $role = strtolower((string) $user->role);
        if ($role === 'super_admin') {
            return true;
        }

        $isTenantOwner = DB::table('tenants')
            ->where('id', $tenantId)
            ->where('owner_user_id', $user->id)
            ->exists();
        if ($isTenantOwner) {
            return true;
        }

        $hasRole = DB::table('user_role_assignments as ura')
            ->join('roles as r', 'r.id', '=', 'ura.role_id')
            ->where('ura.tenant_id', $tenantId)
            ->where('ura.user_id', $user->id)
            ->where(function ($q) use ($branchId) {
                $q->whereNull('ura.branch_id')
                    ->orWhere('ura.branch_id', $branchId);
            })
            ->whereIn('r.name', ['owner', 'admin', 'manager'])
            ->exists();
        if ($hasRole) {
            return true;
        }

        $hasAnyAssignment = DB::table('user_role_assignments')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $user->id)
            ->exists();

        return !$hasAnyAssignment && in_array($role, ['owner', 'admin', 'manager'], true);
    }
}
