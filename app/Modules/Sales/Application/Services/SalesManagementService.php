<?php

namespace App\Modules\Sales\Application\Services;

use App\Core\Database\OperationalLock;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use App\Modules\Inventory\Application\Services\StockLedgerService;
use App\Modules\Inventory\Domain\Enums\StockMovementType;
use App\Modules\Sales\Domain\Models\Payment;
use App\Modules\Sales\Domain\Models\PaymentMethod;
use App\Modules\Sales\Domain\Models\Sale;
use App\Modules\Sales\Domain\Models\SaleItem;
use App\Modules\Sales\Domain\Models\SalesReturn;
use App\Modules\Sales\Domain\Models\SalesReturnItem;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesManagementService
{
    public function __construct(
        protected StockLedgerService $ledger,
        protected PosCheckoutService $checkoutService
    ) {}

    public function listSales(
        int $tenantId,
        array $allowedBranchIds,
        bool $canViewCost,
        array $filters = []
    ): LengthAwarePaginator {
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 20)));
        $search = trim((string) ($filters['search'] ?? $filters['q'] ?? ''));
        $branchId = !empty($filters['branch_id']) ? (int) $filters['branch_id'] : null;
        $userId = !empty($filters['user_id']) ? (int) $filters['user_id'] : null;
        $status = (string) ($filters['status'] ?? '');

        $query = Sale::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->with([
                'branch:id,code,name',
                'warehouse:id,code,name',
                'cashier:id,name',
                'customer:id,name,phone',
                'payments.paymentMethod:id,code,name,type,is_cash',
            ])
            ->withCount('items')
            ->orderByDesc('id');

        if (empty($allowedBranchIds)) {
            $query->whereRaw('1 = 0');
        } else {
            $query->whereIn('branch_id', $allowedBranchIds);
        }

        if ($branchId !== null) {
            if (!in_array($branchId, $allowedBranchIds, true)) {
                abort(403, 'Anda tidak memiliki akses ke cabang ini.');
            }
            $query->where('branch_id', $branchId);
        }

        if ($userId !== null) {
            $query->where('user_id', $userId);
        }

        if (in_array($status, ['completed', 'voided', 'returned', 'partially_returned'], true)) {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $query->where('invoice_number', 'like', "%{$escaped}%");
        }

        if (!empty($filters['date_from'])) {
            $query->whereDate('sale_date', '>=', (string) $filters['date_from']);
        }
        if (!empty($filters['date_to'])) {
            $query->whereDate('sale_date', '<=', (string) $filters['date_to']);
        }

        return $query->paginate($perPage);
    }

    public function getSale(int $tenantId, int $saleId, array $allowedBranchIds, bool $canViewCost): Sale
    {
        $sale = Sale::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $saleId)
            ->with([
                'branch:id,code,name,address,phone',
                'warehouse:id,code,name',
                'shift:id,shift_number,status',
                'cashier:id,name',
                'customer:id,name,phone',
                'items',
                'payments.paymentMethod:id,code,name,type,is_cash',
                'returns.items',
            ])
            ->firstOrFail();

        if (!in_array((int) $sale->branch_id, $allowedBranchIds, true)) {
            abort(403, 'Anda tidak memiliki akses ke cabang pada transaksi ini.');
        }

        return $this->checkoutService->maskSaleCostIfNeeded($sale, $canViewCost);
    }

    public function getReceipt(int $tenantId, int $saleId, array $allowedBranchIds): array
    {
        $sale = $this->getSale($tenantId, $saleId, $allowedBranchIds, false);

        if (is_array($sale->receipt_snapshot) && !empty($sale->receipt_snapshot)) {
            return $sale->receipt_snapshot;
        }

        $splitDetails = $sale->payments->map(fn ($p) => [
            'payment_method_id' => (int) $p->payment_method_id,
            'method_name' => $p->paymentMethod?->name ?? '-',
            'is_cash' => (bool) ($p->paymentMethod?->is_cash ?? false),
            'amount' => (string) $p->amount,
            'tender_amount' => (string) $p->tender_amount,
        ])->values()->all();
        $methodLabel = $sale->payments->pluck('paymentMethod.name')->filter()->unique()->implode(' + ') ?: '-';
        $tenderSum = $sale->payments->sum(fn ($p) => (float) $p->tender_amount);

        return [
            'store_name' => 'KTipen Store',
            'branch_name' => $sale->branch?->name,
            'branch_address' => $sale->branch?->address,
            'branch_phone' => $sale->branch?->phone,
            'invoice_number' => $sale->invoice_number,
            'sale_date' => $sale->sale_date?->toIso8601String(),
            'cashier_name' => $sale->cashier?->name ?? 'Kasir',
            'customer_name' => $sale->customer?->name ?? 'Pelanggan Umum',
            'customer_phone' => $sale->customer?->phone,
            'recipient_name' => $sale->recipient_name,
            'recipient_phone' => $sale->recipient_phone,
            'recipient_notes' => $sale->recipient_notes,
            'order_type' => $sale->order_type,
            'table_number' => $sale->table_number,
            'order_note' => $sale->notes,
            'items' => $sale->items->map(fn ($i) => [
                'product_name' => $i->product_name_snapshot,
                'variant_name' => $i->variant_name_snapshot,
                'sku' => $i->sku_snapshot,
                'quantity' => (string) $i->quantity,
                'unit_symbol' => $i->unit_symbol_snapshot ?? 'PCS',
                'unit_price' => (string) $i->unit_price,
                'discount_amount' => (string) $i->discount_amount,
                'total' => (string) $i->total,
                'notes' => $i->notes,
            ])->values()->all(),
            'subtotal' => (string) $sale->subtotal,
            'discount_amount' => (string) $sale->discount_amount,
            'grand_total' => (string) $sale->grand_total,
            'payment_method' => $methodLabel,
            'split_details' => count($splitDetails) > 1 ? $splitDetails : [],
            'tender_amount' => $tenderSum > 0 ? number_format($tenderSum, 4, '.', '') : (string) $sale->paid_amount,
            'change_amount' => (string) $sale->change_amount,
            'footer_note' => 'Terima kasih telah berbelanja!',
        ];
    }

    public function listPayments(int $tenantId, int $saleId, array $allowedBranchIds): Collection
    {
        $sale = $this->getSale($tenantId, $saleId, $allowedBranchIds, false);

        return $sale->payments;
    }

    public function addPayment(
        int $tenantId,
        int $saleId,
        int $userId,
        array $data,
        array $allowedBranchIds
    ): Payment {
        $sale = $this->getSale($tenantId, $saleId, $allowedBranchIds, false);

        return OperationalLock::run("ktipen_sale_pay_{$tenantId}_{$sale->id}", function () use ($tenantId, $sale, $userId, $data): Payment {
            return DB::connection('operational')->transaction(function () use ($tenantId, $sale, $userId, $data): Payment {
                $lockedSale = Sale::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('id', $sale->id)->lockForUpdate()->firstOrFail();

                if ($lockedSale->status === 'voided') {
                    throw ValidationException::withMessages(['sale' => ['Transaksi yang sudah dibatalkan tidak dapat menerima pembayaran.']]);
                }

                $remaining = bcsub((string) $lockedSale->grand_total, (string) $lockedSale->paid_amount, 4);
                if (bccomp($remaining, '0', 4) <= 0) {
                    throw ValidationException::withMessages(['payment' => ['Transaksi ini sudah lunas dan tidak dapat dibayar dua kali.']]);
                }

                $pm = PaymentMethod::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('id', (int) $data['payment_method_id'])
                    ->where('is_active', true)
                    ->firstOrFail();

                $tender = $this->ledger->toDecimal($data['tender_amount'], 4);
                if (bccomp($tender, '0', 4) <= 0) {
                    throw ValidationException::withMessages(['tender_amount' => ['Nominal pembayaran harus lebih besar dari nol.']]);
                }

                $applied = bccomp($tender, $remaining, 4) > 0 ? $remaining : $tender;
                $change = $pm->is_cash && bccomp($tender, $remaining, 4) > 0
                    ? bcsub($tender, $remaining, 4)
                    : '0.0000';

                if (!$pm->is_cash && bccomp($tender, $remaining, 4) > 0) {
                    throw ValidationException::withMessages(['tender_amount' => ['Pembayaran non-tunai tidak boleh melebihi sisa tagihan.']]);
                }

                $payment = Payment::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'sale_id' => $lockedSale->id,
                    'payment_method_id' => $pm->id,
                    'amount' => $applied,
                    'tender_amount' => $tender,
                    'change_amount' => $change,
                    'reference_number' => isset($data['reference_number']) ? trim((string) $data['reference_number']) : null,
                    'status' => 'completed',
                    'paid_at' => now(),
                    'user_id' => $userId,
                ]);

                $newPaid = bcadd((string) $lockedSale->paid_amount, $applied, 4);
                $lockedSale->update([
                    'paid_amount' => $newPaid,
                    'change_amount' => bcadd((string) $lockedSale->change_amount, $change, 4),
                    'payment_status' => bccomp($newPaid, (string) $lockedSale->grand_total, 4) >= 0 ? 'paid' : 'partially_paid',
                ]);

                return $payment->load('paymentMethod:id,code,name,type,is_cash');
            });
        });
    }

    /**
     * Void transaksi secara aman & dapat diaudit (anti double void, reversal stok via StockLedgerService).
     */
    public function voidSale(
        int $tenantId,
        int $saleId,
        int $userId,
        string $reason,
        array $allowedBranchIds
    ): Sale {
        $preview = $this->getSale($tenantId, $saleId, $allowedBranchIds, true);

        return OperationalLock::run("ktipen_sale_void_{$tenantId}_{$preview->id}", function () use ($tenantId, $preview, $userId, $reason): Sale {
            $voided = DB::connection('operational')->transaction(function () use ($tenantId, $preview, $userId, $reason): Sale {
                $sale = Sale::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('id', $preview->id)
                    ->with('items')
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($sale->status === 'voided') {
                    throw ValidationException::withMessages(['sale' => ["Transaksi {$sale->invoice_number} sudah dibatalkan (void) sebelumnya."]]);
                }

                $hasReturns = SalesReturn::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('sale_id', $sale->id)
                    ->exists();
                if ($hasReturns) {
                    throw ValidationException::withMessages(['sale' => ['Transaksi yang sudah memiliki retur tidak dapat di-void penuh.']]);
                }

                foreach ($sale->items as $item) {
                    $variant = ProductVariant::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('id', $item->product_variant_id)->first();
                    $product = $variant ? Product::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('id', $variant->product_id)->first() : null;

                    if ($product && $variant && $product->product_type === 'goods' && $product->track_inventory) {
                        $baseQty = bccomp((string) $item->base_quantity, '0', 4) > 0
                            ? $this->ledger->toDecimal($item->base_quantity, 4)
                            : $this->ledger->toDecimal($item->quantity, 4);

                        $this->ledger->postInWithinTransaction(
                            tenantId: $tenantId,
                            warehouseId: (int) $sale->warehouse_id,
                            product: $product,
                            variant: $variant,
                            qtyBase: $baseQty,
                            unitCostBase: $this->ledger->toDecimal($item->unit_cost_snapshot, 4),
                            movementType: StockMovementType::REVERSAL,
                            branchId: (int) $sale->branch_id,
                            refType: 'sales_void',
                            refId: (int) $sale->id,
                            userId: $userId,
                            notes: "Void penjualan {$sale->invoice_number}: {$reason}"
                        );
                    }
                }

                Payment::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('sale_id', $sale->id)
                    ->update(['status' => 'voided']);

                $sale->update([
                    'status' => 'voided',
                    'payment_status' => 'voided',
                    'voided_at' => now(),
                    'voided_by' => $userId,
                    'void_reason' => trim($reason),
                ]);

                DB::connection('operational')->table('operational_audit_logs')->insert([
                    'tenant_id' => $tenantId,
                    'branch_id' => $sale->branch_id,
                    'user_id' => $userId,
                    'module' => 'sales',
                    'action' => 'SALE_VOIDED',
                    'severity' => 'warning',
                    'subject_type' => 'Sale',
                    'subject_id' => $sale->id,
                    'description' => "Membatalkan (void) transaksi {$sale->invoice_number}. Alasan: {$reason}",
                    'old_values' => json_encode(['status' => 'completed']),
                    'new_values' => json_encode(['status' => 'voided', 'reason' => $reason]),
                    'ip_address' => request()?->ip(),
                    'created_at' => now(),
                ]);

                return $sale->fresh(['items', 'payments.paymentMethod']);
            });

            return $voided;
        });
    }

    /**
     * Retur penjualan parsial atau penuh dengan validasi anti over-return,
     * restock opsional ke StockLedgerService pada snapshot HPP asal, dan audit log.
     */
    public function processReturn(
        int $tenantId,
        int $saleId,
        int $userId,
        array $payload,
        array $allowedBranchIds
    ): SalesReturn {
        $preview = $this->getSale($tenantId, $saleId, $allowedBranchIds, true);

        return OperationalLock::run("ktipen_sale_ret_{$tenantId}_{$preview->id}", function () use ($tenantId, $preview, $userId, $payload): SalesReturn {
            return DB::connection('operational')->transaction(function () use ($tenantId, $preview, $userId, $payload): SalesReturn {
                $sale = Sale::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('id', $preview->id)
                    ->with('items')
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($sale->status === 'voided') {
                    throw ValidationException::withMessages(['sale' => ['Transaksi yang sudah di-void tidak dapat diretur.']]);
                }

                $returnItemsInput = $payload['items'] ?? [];
                if (empty($returnItemsInput)) {
                    throw ValidationException::withMessages(['items' => ['Minimal satu item harus dipilih untuk retur.']]);
                }

                $refundMethodId = !empty($payload['refund_method_id']) ? (int) $payload['refund_method_id'] : null;
                if ($refundMethodId !== null) {
                    $pmExists = PaymentMethod::withoutGlobalScopes()
                        ->where('tenant_id', $tenantId)
                        ->where('id', $refundMethodId)
                        ->exists();
                    if (!$pmExists) {
                        throw ValidationException::withMessages(['refund_method_id' => ['Metode pengembalian dana tidak ditemukan.']]);
                    }
                }

                $preparedItems = [];
                $totalRefund = '0.0000';

                foreach ($returnItemsInput as $row) {
                    $saleItemId = (int) $row['sale_item_id'];
                    /** @var SaleItem|null $saleItem */
                    $saleItem = $sale->items->firstWhere('id', $saleItemId);
                    if (!$saleItem) {
                        throw ValidationException::withMessages(['items' => ["Item transaksi #{$saleItemId} tidak ditemukan pada nota ini."]]);
                    }

                    $retQty = $this->ledger->toDecimal($row['quantity'] ?? 0, 4);
                    if (bccomp($retQty, '0', 4) <= 0) {
                        throw ValidationException::withMessages(['items' => ['Jumlah retur harus lebih besar dari nol.']]);
                    }

                    $alreadyReturned = $this->ledger->toDecimal(
                        SalesReturnItem::withoutGlobalScopes()
                            ->where('tenant_id', $tenantId)
                            ->where('sale_item_id', $saleItem->id)
                            ->sum('quantity'),
                        4
                    );

                    $remainingReturnable = bcsub((string) $saleItem->quantity, $alreadyReturned, 4);
                    if (bccomp($retQty, $remainingReturnable, 4) > 0) {
                        throw ValidationException::withMessages([
                            'items' => ["Jumlah retur ({$retQty}) melebihi sisa kuantitas yang dapat diretur ({$remainingReturnable}) untuk '{$saleItem->product_name_snapshot}'."],
                        ]);
                    }

                    $factor = bccomp((string) $saleItem->conversion_factor_snapshot, '0', 6) > 0
                        ? $this->ledger->toDecimal($saleItem->conversion_factor_snapshot, 6)
                        : '1.000000';
                    $retBaseQty = $this->ledger->roundDecimal(bcmul($retQty, $factor, 8), 4);

                    // Proportional refund subtotal based on item net total / quantity
                    $netUnitPrice = bcdiv((string) $saleItem->total, (string) $saleItem->quantity, 8);
                    $refundSubtotal = $this->ledger->roundDecimal(bcmul($retQty, $netUnitPrice, 8), 4);
                    $totalRefund = bcadd($totalRefund, $refundSubtotal, 4);

                    $preparedItems[] = [
                        'sale_item' => $saleItem,
                        'quantity' => $retQty,
                        'base_quantity' => $retBaseQty,
                        'refund_subtotal' => $refundSubtotal,
                        'restock' => array_key_exists('restock', $row) ? (bool) $row['restock'] : true,
                        'condition_note' => isset($row['condition_note']) ? trim((string) $row['condition_note']) : null,
                    ];
                }

                $returnNumber = $this->nextReturnNumber($tenantId);

                $salesReturn = SalesReturn::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'branch_id' => $sale->branch_id,
                    'warehouse_id' => $sale->warehouse_id,
                    'sale_id' => $sale->id,
                    'return_number' => $returnNumber,
                    'return_date' => now(),
                    'reason' => trim((string) $payload['reason']),
                    'refund_amount' => $totalRefund,
                    'refund_method_id' => $refundMethodId,
                    'status' => 'completed',
                    'notes' => isset($payload['notes']) ? trim((string) $payload['notes']) : null,
                    'user_id' => $userId,
                ]);

                foreach ($preparedItems as $pItem) {
                    /** @var SaleItem $saleItem */
                    $saleItem = $pItem['sale_item'];

                    SalesReturnItem::withoutGlobalScopes()->create([
                        'tenant_id' => $tenantId,
                        'sales_return_id' => $salesReturn->id,
                        'sale_item_id' => $saleItem->id,
                        'product_id' => $saleItem->product_id,
                        'product_variant_id' => $saleItem->product_variant_id,
                        'quantity' => $pItem['quantity'],
                        'base_quantity' => $pItem['base_quantity'],
                        'unit_price' => $saleItem->unit_price,
                        'unit_cost_snapshot' => $saleItem->unit_cost_snapshot,
                        'refund_subtotal' => $pItem['refund_subtotal'],
                        'restock' => $pItem['restock'],
                        'condition_note' => $pItem['condition_note'],
                    ]);

                    if ($pItem['restock']) {
                        $variant = ProductVariant::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('id', $saleItem->product_variant_id)->first();
                        $product = $variant ? Product::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('id', $variant->product_id)->first() : null;

                        if ($product && $variant && $product->product_type === 'goods' && $product->track_inventory) {
                            $this->ledger->postInWithinTransaction(
                                tenantId: $tenantId,
                                warehouseId: (int) $sale->warehouse_id,
                                product: $product,
                                variant: $variant,
                                qtyBase: $pItem['base_quantity'],
                                unitCostBase: $this->ledger->toDecimal($saleItem->unit_cost_snapshot, 4),
                                movementType: StockMovementType::STOCK_IN,
                                branchId: (int) $sale->branch_id,
                                refType: 'sales_returns',
                                refId: (int) $salesReturn->id,
                                userId: $userId,
                                notes: "Retur penjualan {$returnNumber} (nota {$sale->invoice_number})"
                            );
                        }
                    }
                }

                // Determine if sale is fully returned or partially returned
                $allFullyReturned = true;
                foreach ($sale->items as $si) {
                    $returnedTotal = $this->ledger->toDecimal(
                        SalesReturnItem::withoutGlobalScopes()
                            ->where('tenant_id', $tenantId)
                            ->where('sale_item_id', $si->id)
                            ->sum('quantity'),
                        4
                    );
                    if (bccomp($returnedTotal, (string) $si->quantity, 4) < 0) {
                        $allFullyReturned = false;
                        break;
                    }
                }

                $sale->update([
                    'status' => $allFullyReturned ? 'returned' : 'partially_returned',
                ]);

                DB::connection('operational')->table('operational_audit_logs')->insert([
                    'tenant_id' => $tenantId,
                    'branch_id' => $sale->branch_id,
                    'user_id' => $userId,
                    'module' => 'sales',
                    'action' => 'SALE_RETURN_PROCESSED',
                    'severity' => 'info',
                    'subject_type' => 'SalesReturn',
                    'subject_id' => $salesReturn->id,
                    'description' => "Memproses retur {$returnNumber} untuk nota {$sale->invoice_number} (refund {$totalRefund}).",
                    'new_values' => json_encode([
                        'return_number' => $returnNumber,
                        'sale_id' => $sale->id,
                        'refund_amount' => $totalRefund,
                    ]),
                    'ip_address' => request()?->ip(),
                    'created_at' => now(),
                ]);

                return $salesReturn->load('items');
            });
        });
    }

    private function nextReturnNumber(int $tenantId): string
    {
        $period = now()->format('Ym');
        $seq = DB::connection('operational')
            ->table('document_sequences')
            ->where('tenant_id', $tenantId)
            ->where('document_type', 'sales_return')
            ->where('period_key', $period)
            ->lockForUpdate()
            ->first();

        if (!$seq) {
            DB::connection('operational')->table('document_sequences')->insert([
                'tenant_id' => $tenantId,
                'document_type' => 'sales_return',
                'prefix' => 'RET',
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

        return sprintf('RET-%s-%05d', $period, $next);
    }
}
