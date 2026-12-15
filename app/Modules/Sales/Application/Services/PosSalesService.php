<?php

namespace App\Modules\Sales\Application\Services;

use App\Modules\Catalog\Domain\Models\ProductVariant;
use App\Modules\Inventory\Application\Services\InventoryService;
use App\Modules\Sales\Domain\Models\CashierShift;
use App\Modules\Sales\Domain\Models\CashierShiftPayment;
use App\Modules\Sales\Domain\Models\Payment;
use App\Modules\Sales\Domain\Models\PaymentAllocation;
use App\Modules\Sales\Domain\Models\PaymentMethod;
use App\Modules\Sales\Domain\Models\Sale;
use App\Modules\Sales\Domain\Models\SaleItem;
use App\Core\Api\ApiResponse;
use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use Carbon\CarbonInterface;
use Illuminate\Http\Exceptions\HttpResponseException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class PosSalesService
{
    public function __construct(
        protected InventoryService $inventoryService
    ) {}

    /**
     * Proses Transaksi Penjualan Kasir POS (Checkout)
     *
     * @param array $payload
     * @return Sale
     */
    public function checkout(array $payload): Sale
    {
        $tenantId = (int) $payload['tenant_id'];
        $branchId = (int) $payload['branch_id'];
        $warehouseId = (int) $payload['warehouse_id'];
        $userId = (int) $payload['user_id'];
        $posTerminalId = !empty($payload['pos_terminal_id']) ? (int) $payload['pos_terminal_id'] : null;
        $cashierShiftId = !empty($payload['cashier_shift_id']) ? (int) $payload['cashier_shift_id'] : null;
        $customerId = !empty($payload['customer_id']) ? (int) $payload['customer_id'] : null;
        $orderType = $payload['order_type'] ?? 'pos';
        $rawOfflineUuid = $payload['offline_sale_uuid'] ?? null;
        $offlineSaleUuid = null;
        if (is_string($rawOfflineUuid) && trim($rawOfflineUuid) !== '') {
            $trimmedUuid = strtolower(trim($rawOfflineUuid));
            if (Str::isUuid($trimmedUuid)) {
                $offlineSaleUuid = $trimmedUuid;
            } else {
                $hash = md5($tenantId . ':' . $trimmedUuid);
                $offlineSaleUuid = sprintf(
                    '%s-%s-4%s-8%s-%s',
                    substr($hash, 0, 8),
                    substr($hash, 8, 4),
                    substr($hash, 13, 3),
                    substr($hash, 17, 3),
                    substr($hash, 20, 12)
                );
            }
        }
        $itemsInput = $payload['items'] ?? [];
        $paymentsInput = $payload['payments'] ?? [];
        $notes = $payload['notes'] ?? null;

        // Defense-in-depth: pastikan gudang aktif dan terhubung dengan cabang transaksi via branch_warehouse
        $validBranchWarehouse = DB::table('branch_warehouse as bw')
            ->join('warehouses as w', 'w.id', '=', 'bw.warehouse_id')
            ->join('branches as b', 'b.id', '=', 'bw.branch_id')
            ->where('bw.tenant_id', $tenantId)
            ->where('bw.branch_id', $branchId)
            ->where('bw.warehouse_id', $warehouseId)
            ->where('bw.status', 'active')
            ->where('w.tenant_id', $tenantId)
            ->where('w.status', 'active')
            ->where('b.tenant_id', $tenantId)
            ->where('b.status', 'active')
            ->exists();

        if (!$validBranchWarehouse) {
            throw new RuntimeException('Gudang tidak aktif atau tidak terhubung dengan cabang transaksi.');
        }

        $recipientId = null;
        $recipientName = null;

        // 1. Idempotency Check untuk klik ganda checkout
        if (!empty($offlineSaleUuid)) {
            $existing = Sale::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('offline_sale_uuid', $offlineSaleUuid)
                ->first();
            if ($existing) {
                return $existing->load(['items', 'cashierShift', 'customer']);
            }
        }

        if (empty($itemsInput)) {
            throw new RuntimeException("Keranjang belanja kosong.");
        }

        // Tentukan metode pembayaran utama untuk kalkulasi rounding (cash vs cashless)
        $firstPaymentMethodId = $paymentsInput[0]['payment_method_id'] ?? null;
        $isCashPayment = true;
        if ($firstPaymentMethodId) {
            $pm = $this->resolveTenantPaymentMethod($tenantId, (int) $firstPaymentMethodId);
            if ($pm && !$pm->is_cash) {
                $isCashPayment = false;
            }
        }

        $totalTransactionDiscountAmount = max(0.0, (float) ($payload['transaction_discount_amount'] ?? 0.0));

        // 1b. Enforce catalog.multi_unit & authoritative catalog unit_price before stock reservation/deduction
        $entitlementService = app(TenantEntitlementService::class);
        foreach ($itemsInput as &$itemRow) {
            $variantId = (int) ($itemRow['product_variant_id'] ?? 0);
            $qty = (float) ($itemRow['quantity'] ?? 1.0);
            $unitId = !empty($itemRow['unit_id']) ? (int) $itemRow['unit_id'] : null;
            if ($variantId > 0) {
                if ($unitId !== null) {
                    $baseUnitId = DB::table('product_variants')
                        ->where('tenant_id', $tenantId)
                        ->where('id', $variantId)
                        ->value('base_unit_id');
                    if ($baseUnitId && (int) $unitId !== (int) $baseUnitId && !$entitlementService->hasFeature($tenantId, 'catalog.multi_unit')) {
                        throw new HttpResponseException(ApiResponse::error(
                            title: 'Fitur Multi-Satuan Tidak Tersedia',
                            message: 'Transaksi menggunakan satuan selain satuan dasar memerlukan fitur Multi-Unit.',
                            statusCode: HttpResponse::HTTP_FORBIDDEN,
                            errorCode: 'FEATURE_NOT_AVAILABLE',
                            errors: ['feature_keys' => ['catalog.multi_unit']]
                        ));
                    }
                }

                $catalogPrice = $this->resolveAuthoritativeUnitPrice($tenantId, $branchId, $variantId, $qty, $unitId, $customerId);
                if ($catalogPrice === null || $catalogPrice <= 0) {
                    throw ValidationException::withMessages([
                        'items' => ["Harga jual produk varian #{$variantId} belum dikonfigurasi atau tidak valid (harus lebih besar dari 0)."],
                    ]);
                }
                $itemRow['unit_price'] = $catalogPrice;
            } else {
                throw ValidationException::withMessages([
                    'items' => ['Setiap item transaksi wajib memiliki product_variant_id yang valid.'],
                ]);
            }
        }
        unset($itemRow);

        // 2. Kalkulasi Transaksi Sederhana di sisi server (Subtotal - Diskon Sederhana)
        $calcResult = $this->calculateSimpleTotals(
            items: $itemsInput,
            transactionDiscountPercent: (float) ($payload['transaction_discount_percent'] ?? 0.0),
            transactionDiscountAmount: $totalTransactionDiscountAmount
        );
        $consumedApprovalId = null;

        $executeTransaction = function () use (
            $tenantId,
            $branchId,
            $warehouseId,
            $posTerminalId,
            $cashierShiftId,
            $customerId,
            $userId,
            $orderType,
            $offlineSaleUuid,
            $itemsInput,
            $paymentsInput,
            $notes,
            $calcResult,
            $redeemPoints,
            $recipientId,
            $recipientName,
            $payload,
            $entitlementService,
            $consumedApprovalId
        ) {
            // 0. Idempotency lock di dalam transaksi DB untuk mencegah race condition klik ganda
            if (!empty($offlineSaleUuid)) {
                $existingLocked = Sale::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('offline_sale_uuid', $offlineSaleUuid)
                    ->lockForUpdate()
                    ->first();
                if ($existingLocked) {
                    return $existingLocked->load(['items', 'cashierShift', 'customer.loyaltyAccount', 'receivable']);
                }
            }

            // Validasi POS Terminal jika pos_terminal_id diberikan
            if ($posTerminalId) {
                $terminalValid = DB::table('pos_terminals')
                    ->where('id', $posTerminalId)
                    ->where('tenant_id', $tenantId)
                    ->where('branch_id', $branchId)
                    ->where('status', 'active')
                    ->exists();
                if (!$terminalValid) {
                    throw new RuntimeException("Terminal POS tidak valid atau tidak aktif pada cabang ini.");
                }
            }

            // Validasi shift kasir secara menyeluruh untuk seluruh order kasir (pos, dine_in, takeaway, delivery) — BF-POS-003
            $shift = null;
            $isOnlineCheckout = !empty($payload['is_online_checkout']);
            $isPosOrderType = in_array($orderType, ['pos', 'dine_in', 'takeaway', 'delivery'], true);
            if (!$cashierShiftId && $isPosOrderType && ($isOnlineCheckout || empty($offlineSaleUuid))) {
                $shiftSettingRow = DB::table('tenant_settings')
                    ->where('tenant_id', $tenantId)
                    ->where('setting_key', 'store_shift_settings')
                    ->value('setting_value');
                $shiftSettings = is_string($shiftSettingRow) ? json_decode($shiftSettingRow, true) : null;
                if (is_array($shiftSettings) && !empty($shiftSettings['require_open_shift'])) {
                    throw new RuntimeException("Shift kasir wajib dibuka sebelum melakukan transaksi penjualan.");
                }
            }

            if ($cashierShiftId) {
                $shift = CashierShift::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('id', $cashierShiftId)
                    ->lockForUpdate()
                    ->first();
                if (!$shift || $shift->status !== 'open') {
                    throw new RuntimeException("Shift kasir tidak aktif atau tidak ditemukan.");
                }

                if ((int) $shift->branch_id !== $branchId) {
                    throw new RuntimeException("Shift kasir tidak berasal dari cabang aktif.");
                }

                if ((int) $shift->user_id !== $userId && !$this->isShiftSupervisorAuthorized($tenantId, $branchId, $userId)) {
                    throw new RuntimeException("Anda tidak berwenang menggunakan shift kasir milik pengguna lain.");
                }

                if ($shift->cash_register_id) {
                    $registerValid = DB::table('cash_registers')
                        ->where('id', $shift->cash_register_id)
                        ->where('tenant_id', $tenantId)
                        ->where('branch_id', $branchId)
                        ->exists();
                    if (!$registerValid) {
                        throw new RuntimeException("Cash register pada shift kasir tidak sesuai dengan cabang aktif.");
                    }
                }

                if ($shift->pos_terminal_id) {
                    $shiftTerminalValid = DB::table('pos_terminals')
                        ->where('id', $shift->pos_terminal_id)
                        ->where('tenant_id', $tenantId)
                        ->where('branch_id', $branchId)
                        ->exists();
                    if (!$shiftTerminalValid || ($posTerminalId && (int) $shift->pos_terminal_id !== $posTerminalId)) {
                        throw new RuntimeException("Terminal POS tidak sesuai dengan shift kasir yang dipilih.");
                    }
                }
            }

            // 3. Generate Nomor Invoice Resmi secara atomik melalui sale_number_sequences
            $dateStr = Carbon::now()->format('Ymd');
            $invoiceNumber = $this->generateNextInvoiceNumber($tenantId, $branchId, 'INV', 5);

            // 4. Hitung Pembayaran & Evaluasi Kredit Tempo
            $totalTender = 0.0;
            $tempoTender = 0.0;
            $hasTempoPayment = false;
            $nonTempoPayments = [];

            foreach ($paymentsInput as $p) {
                $tenderVal = (float) ($p['tender_amount'] ?? 0.0);
                $pmId = (int) ($p['payment_method_id'] ?? 0);
                $pm = $pmId > 0 ? $this->resolveTenantPaymentMethod($tenantId, $pmId) : null;
                $isTempo = !empty($p['is_tempo']) || ($pm && $pm->type === 'credit_tempo');

                if ($isTempo) {
                    $hasTempoPayment = true;
                    $tempoTender += $tenderVal;
                } else {
                    if ($pm) {
                        $p['payment_method_id'] = $pm->id;
                    }
                    $totalTender += $tenderVal;
                    $nonTempoPayments[] = $p;
                }
            }

            $grandTotal = (float) $calcResult['grand_total'];
            $storeCreditUsed = 0.0;
            $remainingAfterStoreCredit = $grandTotal;
            $hasCashPayment = false;
            foreach ($nonTempoPayments as $pCheck) {
                $pmCheck = $this->resolveTenantPaymentMethod($tenantId, (int) ($pCheck['payment_method_id'] ?? 0));
                if (!$pmCheck) {
                    throw ValidationException::withMessages([
                        'payments' => ['Metode pembayaran tidak valid atau tidak aktif untuk toko ini.'],
                    ]);
                }
                if ($pmCheck->is_cash) {
                    $hasCashPayment = true;
                }
            }

            // Tolak lebih bayar pada transaksi murni non-tunai (Transfer/QRIS tidak memiliki uang kembalian) — BF-PAY-001
            if (!$hasCashPayment && $totalTender > ($remainingAfterStoreCredit + 0.009)) {
                throw ValidationException::withMessages([
                    'payments' => ['Nominal pembayaran non-tunai tidak boleh melebihi sisa tagihan.'],
                ]);
            }

            $changeAmount = $hasCashPayment ? max(0.0, round($totalTender - $remainingAfterStoreCredit, 4)) : 0.0;
            $cashOrBankApplied = min($totalTender, $remainingAfterStoreCredit);
            $paidAmount = round($storeCreditUsed + $cashOrBankApplied, 4);
            $unpaidAmount = max(0.0, round($grandTotal - $paidAmount, 4));

            if ($unpaidAmount > 0.009 && !$hasTempoPayment) {
                throw ValidationException::withMessages([
                    'payments' => 'Pembayaran kurang dari total tagihan. Pilih metode Tempo / Piutang jika transaksi kredit.',
                ]);
            }

            if ($hasTempoPayment && $unpaidAmount > 0.009 && !$customerId) {
                throw ValidationException::withMessages([
                    'customer_id' => 'Transaksi Tempo / Piutang wajib memilih pelanggan yang terdaftar.',
                ]);
            }

            $paymentStatus = 'unpaid';
            if ($paidAmount >= $grandTotal && $grandTotal > 0) {
                $paymentStatus = 'paid';
            } elseif ($paidAmount > 0) {
                $paymentStatus = 'partially_paid';
            }

            // 4.5 Konsumsi kuota transaksi bulanan secara atomik (hanya untuk transaksi baru, bukan retry idempotent)
            $maxMonthlyTransactions = (float) $entitlementService->getQuota($tenantId, 'max_transactions');
            app(\App\Modules\SaaS\Application\Services\CapacityMeteringService::class)
                ->consumeTransactionQuota($tenantId, $maxMonthlyTransactions);

            // 5. Simpan Header Penjualan (Sale) beserta snapshot konfigurasi struk saat transaksi dibuat
            $receiptSnapshot = $this->buildReceiptSnapshot($tenantId, $branchId);

            $sale = Sale::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'branch_id' => $branchId,
                'warehouse_id' => $warehouseId,
                'pos_terminal_id' => $posTerminalId,
                'cashier_shift_id' => $cashierShiftId,
                'customer_id' => $customerId,
                'recipient_id' => $recipientId,
                'recipient_name' => $recipientName,
                'user_id' => $userId,
                'sales_order_id' => $payload['sales_order_id'] ?? null,
                'invoice_number' => $invoiceNumber,
                'offline_sale_uuid' => $offlineSaleUuid,
                'sale_date' => Carbon::now(),
                'order_type' => $orderType,
                'subtotal' => $calcResult['subtotal'],
                'discount_amount' => $calcResult['discount_total'],
                'tax_amount' => $calcResult['tax_total'],
                'additional_charges_amount' => $calcResult['additional_charges_total'],
                'rounding_amount' => $calcResult['rounding_amount'],
                'grand_total' => $grandTotal,
                'paid_amount' => $paidAmount,
                'store_credit_amount' => $storeCreditUsed,
                'change_amount' => $changeAmount,
                'payment_status' => $paymentStatus,
                'status' => 'completed',
                'notes' => $notes,
                'receipt_snapshot' => $receiptSnapshot,
            ]);

            if ($consumedApprovalId) {
                $lockedApproval = DB::table('approval_requests')
                    ->where('id', $consumedApprovalId)
                    ->where('tenant_id', $tenantId)
                    ->where('status', 'approved')
                    ->whereNull('source_id')
                    ->lockForUpdate()
                    ->first();

                if (!$lockedApproval) {
                    throw new HttpResponseException(ApiResponse::error(
                        title: 'Otorisasi Diskon Sudah Digunakan',
                        message: 'Nomor persetujuan diskon ini sudah digunakan pada transaksi lain atau tidak lagi berlaku.',
                        statusCode: HttpResponse::HTTP_FORBIDDEN,
                        errorCode: 'DISCOUNT_APPROVAL_REQUIRED'
                    ));
                }

                DB::table('approval_requests')
                    ->where('id', $consumedApprovalId)
                    ->where('tenant_id', $tenantId)
                    ->update([
                        'source_type' => 'sale',
                        'source_id' => $sale->id,
                        'updated_at' => Carbon::now(),
                    ]);
            }

            // 6. Simpan Detail Item (SaleItem) & Potong Stok Fisik via Modul 4
            foreach ($calcResult['items'] as $idx => $calcItem) {
                $variantId = (int) $calcItem['product_variant_id'];
                $variant = ProductVariant::withoutGlobalScopes()
                    ->with(['product', 'baseUnit'])
                    ->where('tenant_id', $tenantId)
                    ->where('id', $variantId)
                    ->firstOrFail();

                $qty = (float) $calcItem['quantity'];

                // Kebijakan stok minus per tenant (POS-05)
                $posSettingsJson = \Illuminate\Support\Facades\DB::table('tenant_settings')
                    ->where('tenant_id', $tenantId)
                    ->where('setting_key', 'store_pos_settings')
                    ->value('setting_value');
                $posSettingsArr = is_string($posSettingsJson) ? (json_decode($posSettingsJson, true) ?: []) : [];
                $allowNegativeStock = (bool) ($posSettingsArr['allow_negative_stock'] ?? false);

                // Simpan unit_id aktual yang dijual (fallback ke base_unit_id) — BF-POS-004
                $soldUnitId = !empty($calcItem['unit_id']) ? (int) $calcItem['unit_id'] : (int) $variant->base_unit_id;
                $baseQtyToDeduct = $qty;
                if ($soldUnitId !== (int) $variant->base_unit_id) {
                    $convFactor = (float) (DB::table('product_unit_conversions')
                        ->where('tenant_id', $tenantId)
                        ->where('product_variant_id', $variantId)
                        ->where('unit_id', $soldUnitId)
                        ->value('conversion_factor') ?? 0);
                    if ($convFactor > 0) {
                        $baseQtyToDeduct = round($qty * $convFactor, 6);
                    }
                }

                // Potong stok fisik gudang melalui InventoryService dalam satuan dasar (Modul 4)
                $stockOutResult = $this->inventoryService->recordStockOut(
                    tenantId: $tenantId,
                    warehouseId: $warehouseId,
                    productVariantId: $variantId,
                    quantity: $baseQtyToDeduct,
                    transactionType: 'pos_sale',
                    referenceType: 'Sale',
                    referenceId: $sale->id,
                    userId: $userId,
                    notes: "Penjualan Kasir POS {$invoiceNumber}",
                    allowNegative: $allowNegativeStock
                );

                $unitCost = $stockOutResult['unit_cost'] ?? 0.0;

                $productName = $variant->product ? $variant->product->product_name : 'Produk';

                $rawItemNote = $calcItem['notes'] ?? ($itemsInput[$idx]['notes'] ?? null);
                $itemNote = is_string($rawItemNote) && trim($rawItemNote) !== '' ? trim($rawItemNote) : null;

                SaleItem::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'sale_id' => $sale->id,
                    'product_variant_id' => $variantId,
                    'unit_id' => $soldUnitId,
                    'product_name' => $productName,
                    'variant_name' => $variant->variant_name,
                    'sku' => $variant->sku,
                    'quantity' => $qty,
                    'unit_price' => $calcItem['unit_price'],
                    'unit_cost' => $unitCost,
                    'discount_percent' => 0.0,
                    'discount_amount' => $calcItem['discount_amount'],
                    'tax_amount' => $calcItem['tax_amount'],
                    'subtotal' => $calcItem['subtotal'],
                    'total' => $calcItem['total'],
                    'notes' => $itemNote,
                ]);
            }

            // 7. Simpan Pembayaran & Alokasi
            $remainingToAllocate = $remainingAfterStoreCredit;
            foreach ($nonTempoPayments as $idx => $pInput) {
                $pmId = (int) $pInput['payment_method_id'];
                $tender = (float) ($pInput['tender_amount'] ?? 0.0);
                if ($tender <= 0) {
                    continue;
                }

                $paymentMethod = $this->resolveTenantPaymentMethod($tenantId, $pmId);
                if (!$paymentMethod) {
                    throw new RuntimeException("Metode pembayaran #{$pmId} tidak ditemukan untuk toko ini.");
                }
                $pmId = (int) $paymentMethod->id;

                // Hitung net amount alokasi ke penjualan
                $allocAmount = min($tender, $remainingToAllocate);
                $remainingToAllocate -= $allocAmount;

                $paymentChange = 0.0;
                if ($paymentMethod->is_cash && $tender > $allocAmount) {
                    $paymentChange = $tender - $allocAmount;
                }

                $payNumber = sprintf('PAY-%s-%03d-%04d', $dateStr, $sale->id, $idx + 1);

                $payment = Payment::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'payment_number' => $payNumber,
                    'payment_method_id' => $pmId,
                    'payment_date' => Carbon::now(),
                    'tender_amount' => $tender,
                    'change_amount' => $paymentChange,
                    'net_amount' => $allocAmount,
                    'payment_type' => 'sale',
                    'reference_number' => $pInput['reference_number'] ?? null,
                    'status' => 'completed',
                    'idempotency_key' => (string) Str::uuid(),
                    'user_id' => $userId,
                ]);

                PaymentAllocation::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'payment_id' => $payment->id,
                    'allocatable_type' => 'sale',
                    'allocatable_id' => $sale->id,
                    'amount' => $allocAmount,
                ]);

                // Update shift payment tracking jika dalam sesi shift
                if ($shift) {
                    $shiftPayment = CashierShiftPayment::withoutGlobalScopes()
                        ->firstOrNew([
                            'tenant_id' => $tenantId,
                            'cashier_shift_id' => $shift->id,
                            'payment_method_id' => $pmId,
                        ]);

                    $shiftPayment->expected_amount = (float) $shiftPayment->expected_amount + $allocAmount;
                    $shiftPayment->transaction_count = (int) $shiftPayment->transaction_count + 1;
                    $shiftPayment->save();

                    // Jika metode cash, tambahkan ke total_sales_amount shift
                    if ($paymentMethod->is_cash) {
                        $shift->total_sales_amount = (float) $shift->total_sales_amount + $allocAmount;
                        $shift->expected_cash = (float) $shift->expected_cash + $allocAmount;
                        $shift->save();
                    }
                }
            }

            return $sale->load(['items', 'customer']);
        };

        $runWithIdempotencyRecovery = function () use ($executeTransaction, $tenantId, $offlineSaleUuid): Sale {
            if (!empty($offlineSaleUuid)) {
                $existing = Sale::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('offline_sale_uuid', $offlineSaleUuid)
                    ->first();
                if ($existing) {
                    return $existing->load(['items', 'cashierShift', 'customer.loyaltyAccount', 'receivable']);
                }
            }

            try {
                return DB::transaction($executeTransaction, 5);
            } catch (UniqueConstraintViolationException|QueryException $e) {
                $sqlState = $e->errorInfo[0] ?? null;
                $driverCode = (int) ($e->errorInfo[1] ?? 0);
                $isDuplicateKey = $e instanceof UniqueConstraintViolationException
                    || $sqlState === '23000'
                    || $driverCode === 1062
                    || str_contains(strtolower($e->getMessage()), 'uq_sales_tenant_offline_uuid');

                if (!empty($offlineSaleUuid) && $isDuplicateKey) {
                    $existingAfterRace = Sale::withoutGlobalScopes()
                        ->where('tenant_id', $tenantId)
                        ->where('offline_sale_uuid', $offlineSaleUuid)
                        ->first();
                    if ($existingAfterRace) {
                        return $existingAfterRace->load(['items', 'cashierShift', 'customer.loyaltyAccount', 'receivable']);
                    }
                }

                throw $e;
            }
        };

        if (!empty($offlineSaleUuid)) {
            $lockKey = "pos_checkout_idempotency:{$tenantId}:{$offlineSaleUuid}";
            return Cache::lock($lockKey, 15)->block(10, $runWithIdempotencyRecovery);
        }

        return $runWithIdempotencyRecovery();
    }

    /**
     * Generate nomor invoice penjualan secara atomik menggunakan tabel sale_number_sequences.
     */
    public function generateNextInvoiceNumber(
        int $tenantId,
        int $branchId,
        string $prefix = 'INV',
        int $padLength = 5,
        ?CarbonInterface $date = null
    ): string {
        $targetDate = ($date ?? Carbon::now())->copy();
        $dateKey = $targetDate->format('Ymd');
        $invoicePrefix = sprintf('%s-%s-%02d-', $prefix, $dateKey, $branchId);

        // Cek tanpa lockForUpdate terlebih dahulu agar tidak menahan gap lock sebelum mengunci branch
        $exists = DB::table('sale_number_sequences')
            ->where('tenant_id', $tenantId)
            ->where('branch_id', $branchId)
            ->whereNull('pos_terminal_id')
            ->where('prefix', $prefix)
            ->where('date_key', $dateKey)
            ->exists();

        if (!$exists) {
            // Kunci baris branch lebih dulu sebelum menyentuh sale_number_sequences (cegah InnoDB 1213 deadlock)
            DB::table('branches')
                ->where('tenant_id', $tenantId)
                ->where('id', $branchId)
                ->lockForUpdate()
                ->first();

            $stillMissing = !DB::table('sale_number_sequences')
                ->where('tenant_id', $tenantId)
                ->where('branch_id', $branchId)
                ->whereNull('pos_terminal_id')
                ->where('prefix', $prefix)
                ->where('date_key', $dateKey)
                ->lockForUpdate()
                ->exists();

            if ($stillMissing) {
                $now = Carbon::now();
                DB::table('sale_number_sequences')->insert([
                    'tenant_id' => $tenantId,
                    'branch_id' => $branchId,
                    'pos_terminal_id' => null,
                    'prefix' => $prefix,
                    'date_key' => $dateKey,
                    'current_sequence' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        $seq = DB::table('sale_number_sequences')
            ->where('tenant_id', $tenantId)
            ->where('branch_id', $branchId)
            ->whereNull('pos_terminal_id')
            ->where('prefix', $prefix)
            ->where('date_key', $dateKey)
            ->lockForUpdate()
            ->first();

        $currentLast = (int) ($seq->current_sequence ?? 0);

        if ($currentLast === 0) {
            $existingNumbers = Sale::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('invoice_number', 'like', $invoicePrefix . '%')
                ->pluck('invoice_number');

            foreach ($existingNumbers as $existingNum) {
                $suffix = substr((string) $existingNum, strlen($invoicePrefix));
                if (ctype_digit($suffix)) {
                    $currentLast = max($currentLast, (int) $suffix);
                }
            }
        }

        $next = $currentLast + 1;
        $candidate = $invoicePrefix . str_pad((string) $next, $padLength, '0', STR_PAD_LEFT);

        while (
            Sale::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('invoice_number', $candidate)
                ->exists()
        ) {
            $next++;
            $candidate = $invoicePrefix . str_pad((string) $next, $padLength, '0', STR_PAD_LEFT);
        }

        DB::table('sale_number_sequences')
            ->where('id', $seq->id)
            ->update([
                'current_sequence' => $next,
                'updated_at' => Carbon::now(),
            ]);

        return $candidate;
    }

    protected function resolveTenantPaymentMethod(int $tenantId, int $requestedId): ?PaymentMethod
    {
        $own = PaymentMethod::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $requestedId)
            ->first();
        if ($own) {
            return $own->is_active ? $own : null;
        }

        $codeMap = [
            1 => 'CASH',
            2 => 'TRANSFER',
            3 => 'QRIS',
            4 => 'TEMPO',
        ];
        if (isset($codeMap[$requestedId])) {
            $mapped = PaymentMethod::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('code', $codeMap[$requestedId])
                ->first();
            if ($mapped) {
                return $mapped->is_active ? $mapped : null;
            }
        }

        return null;
    }

    /**
     * Resolve authoritative catalog unit price from branch or default price list.
     */
    protected function resolveAuthoritativeUnitPrice(
        int $tenantId,
        int $branchId,
        int $variantId,
        float $qty,
        ?int $unitId = null,
        ?int $customerId = null
    ): ?float {
        $resolved = app(\App\Modules\Catalog\Application\Services\PricingEngineService::class)->resolvePrice(
            tenantId: $tenantId,
            productVariantId: $variantId,
            quantity: max(1.0, $qty),
            unitId: $unitId,
            branchId: $branchId,
            customerId: $customerId
        );

        if (!empty($resolved['price_list_id']) && isset($resolved['unit_price'])) {
            return (float) $resolved['unit_price'];
        }

        return null;
    }

    /**
     * Cek apakah user memiliki otorisasi supervisor/admin/owner pada tenant/cabang
     * untuk mengoperasikan shift kasir milik kasir lain.
     */
    protected function isShiftSupervisorAuthorized(int $tenantId, int $branchId, int $userId): bool
    {
        $isTenantOwner = DB::table('tenants')
            ->where('id', $tenantId)
            ->where('owner_user_id', $userId)
            ->exists();
        if ($isTenantOwner) {
            return true;
        }

        $userRole = strtolower((string) (DB::table('users')->where('id', $userId)->value('role') ?? ''));
        if ($userRole === 'super_admin') {
            return true;
        }

        $hasAssignment = DB::table('user_role_assignments')
            ->join('roles', 'user_role_assignments.role_id', '=', 'roles.id')
            ->where('user_role_assignments.tenant_id', $tenantId)
            ->where('user_role_assignments.user_id', $userId)
            ->where(function ($q) use ($branchId) {
                $q->whereNull('user_role_assignments.branch_id')
                    ->orWhere('user_role_assignments.branch_id', $branchId);
            })
            ->whereIn('roles.name', ['owner', 'admin', 'supervisor', 'manager'])
            ->exists();

        if ($hasAssignment) {
            return true;
        }

        $hasAnyAssignmentInTenant = DB::table('user_role_assignments')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->exists();

        return !$hasAnyAssignmentInTenant && in_array($userRole, ['owner', 'admin', 'supervisor'], true);
    }

    /**
     * Tangkap snapshot konfigurasi tampilan struk saat transaksi dibuat sesuai entitlement aktif.
     */
    protected function buildReceiptSnapshot(int $tenantId, int $branchId): array
    {
        $tenant = DB::table('tenants')
            ->where('id', $tenantId)
            ->first(['name', 'address', 'phone', 'logo']);
        $branch = DB::table('branches')
            ->where('id', $branchId)
            ->first(['name', 'address', 'phone']);

        $opRaw = DB::table('tenant_settings')
            ->where('tenant_id', $tenantId)
            ->where('setting_key', 'store_operational_settings')
            ->value('setting_value');
        $opMeta = is_string($opRaw) ? (json_decode($opRaw, true) ?: []) : [];

        $entitlements = app(\App\Modules\SaaS\Application\Services\TenantEntitlementService::class);
        $hasStoreLogo = $entitlements->hasFeature($tenantId, 'store.logo');
        $hasReceiptCustomization = $entitlements->hasFeature($tenantId, 'pos.receipt_customization');

        $logoPath = ($hasStoreLogo && !empty($tenant?->logo)) ? (string) $tenant->logo : null;
        $customFooter = trim((string) ($opMeta['receipt_footer'] ?? ''));
        $receiptFooter = ($hasReceiptCustomization && $customFooter !== '')
            ? $customFooter
            : 'Terima kasih telah berbelanja!';

        return [
            'store_name' => (string) ($tenant->name ?? 'SalamPOS Store'),
            'branch_name' => (string) ($branch->name ?? 'Cabang Utama'),
            'store_address' => (string) ($branch->address ?? $tenant->address ?? ''),
            'store_phone' => (string) ($branch->phone ?? $tenant->phone ?? ''),
            'slogan' => (string) ($opMeta['slogan'] ?? ''),
            'logo_path' => $logoPath,
            'receipt_footer' => $receiptFooter,
            'has_custom_logo' => $logoPath !== null,
            'has_custom_footer' => $hasReceiptCustomization && $customFooter !== '',
            'template_type' => $hasReceiptCustomization ? 'custom' : 'salampos_standard',
            'captured_at' => Carbon::now()->toIso8601String(),
        ];
    }

    /**
     * Pembatalan Penuh Transaksi Penjualan Selesai (Void Sale) secara Atomik — BF-RET-001
     */
    public function voidSale(int $tenantId, int $saleId, int $userId, string $reason): Sale
    {
        return DB::transaction(function () use ($tenantId, $saleId, $userId, $reason) {
            $sale = Sale::withoutGlobalScopes()
                ->with(['items'])
                ->where('tenant_id', $tenantId)
                ->where('id', $saleId)
                ->lockForUpdate()
                ->first();

            if (!$sale) {
                throw new RuntimeException('Transaksi penjualan tidak ditemukan.');
            }

            if ($sale->status !== 'completed') {
                throw new RuntimeException("Hanya transaksi berstatus 'completed' yang dapat di-void (status saat ini: {$sale->status}).");
            }

            $user = \App\Models\User::findOrFail($userId);
            if (!$user->canAccessBranch((int) $sale->branch_id, $tenantId)) {
                throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException(
                    'Anda tidak memiliki akses ke cabang transaksi ini.'
                );
            }

            $hasReturns = DB::table('sales_returns')
                ->where('tenant_id', $tenantId)
                ->where('sale_id', $sale->id)
                ->where('status', '!=', 'cancelled')
                ->exists();

            if ($hasReturns) {
                throw new RuntimeException('Transaksi sudah memiliki retur penjualan aktif sehingga tidak dapat di-void.');
            }

            // 1. Kembalikan stok fisik setiap item ke gudang asal (dalam satuan dasar) dengan HPP historis
            foreach ($sale->items as $item) {
                $unitCost = (float) ($item->unit_cost ?? 0);
                $baseQtyToRestore = (float) $item->quantity;
                $soldUnitId = (int) ($item->unit_id ?? 0);
                if ($soldUnitId > 0) {
                    $baseUnitId = (int) (DB::table('product_variants')
                        ->where('tenant_id', $tenantId)
                        ->where('id', $item->product_variant_id)
                        ->value('base_unit_id') ?? 0);
                    if ($baseUnitId > 0 && $soldUnitId !== $baseUnitId) {
                        $conv = (float) (DB::table('product_unit_conversions')
                            ->where('tenant_id', $tenantId)
                            ->where('product_variant_id', $item->product_variant_id)
                            ->where('unit_id', $soldUnitId)
                            ->value('conversion_factor') ?? 0);
                        if ($conv > 0) {
                            $baseQtyToRestore = round($baseQtyToRestore * $conv, 6);
                        }
                    }
                }
                $this->inventoryService->recordStockIn(
                    tenantId: $tenantId,
                    warehouseId: (int) $sale->warehouse_id,
                    productVariantId: (int) $item->product_variant_id,
                    quantity: $baseQtyToRestore,
                    unitCost: $unitCost > 0 ? $unitCost : null,
                    transactionType: 'sale_void',
                    referenceType: 'sale',
                    referenceId: (int) $sale->id,
                    userId: $userId,
                    notes: "Restorasi stok Void {$sale->invoice_number}: {$reason}"
                );
            }

            // 2. Batalkan pembayaran & catat arus keluar pembalik pada Buku Kas + Shift Kasir
            $allocations = DB::table('payment_allocations as pa')
                ->join('payments as p', 'p.id', '=', 'pa.payment_id')
                ->join('payment_methods as pm', 'pm.id', '=', 'p.payment_method_id')
                ->where('pa.tenant_id', $tenantId)
                ->where('pa.allocatable_type', 'sale')
                ->where('pa.allocatable_id', $sale->id)
                ->where('p.status', 'completed')
                ->select('p.id as payment_id', 'p.payment_method_id', 'pa.amount', 'pm.is_cash')
                ->get();

            $cashToReverse = 0.0;

            foreach ($allocations as $alloc) {
                DB::table('payments')
                    ->where('id', $alloc->payment_id)
                    ->where('tenant_id', $tenantId)
                    ->update(['status' => 'voided', 'updated_at' => Carbon::now()]);

                $amount = (float) $alloc->amount;
                if ($amount > 0.0001 && (bool) $alloc->is_cash) {
                    $cashToReverse += $amount;
                }
            }

            if ($sale->cashier_shift_id) {
                $shift = CashierShift::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('id', $sale->cashier_shift_id)
                    ->where('status', 'open')
                    ->lockForUpdate()
                    ->first();
                if ($shift) {
                    foreach ($allocations as $alloc) {
                        $shiftPayment = CashierShiftPayment::withoutGlobalScopes()
                            ->where('tenant_id', $tenantId)
                            ->where('cashier_shift_id', $shift->id)
                            ->where('payment_method_id', (int) $alloc->payment_method_id)
                            ->lockForUpdate()
                            ->first();
                        if ($shiftPayment) {
                            $shiftPayment->expected_amount = max(0.0, (float) $shiftPayment->expected_amount - (float) $alloc->amount);
                            $shiftPayment->transaction_count = max(0, (int) $shiftPayment->transaction_count - 1);
                            $shiftPayment->save();
                        }
                    }

                    if ($cashToReverse > 0.0001) {
                        $shift->total_sales_amount = max(0.0, (float) $shift->total_sales_amount - $cashToReverse);
                        $shift->expected_cash = max(0.0, (float) $shift->expected_cash - $cashToReverse);
                    }
                    $shift->save();
                }
            }

            // 3. Tandai transaksi sebagai voided
            $voidNote = trim(($sale->notes ? $sale->notes . ' | ' : '') . "VOID: {$reason}");
            $sale->update([
                'status' => 'voided',
                'payment_status' => 'voided',
                'notes' => $voidNote,
            ]);

            // 4. Catat Audit Log
            \App\Modules\SaaS\Application\Services\TenantAuditLogger::logInternal(
                request: request(),
                tenantId: $tenantId,
                module: 'sales',
                action: 'SALE_VOIDED',
                description: "Membatalkan (void) transaksi {$sale->invoice_number}: {$reason}",
                severity: 'critical',
                subjectType: 'sale',
                subjectId: (int) $sale->id,
                oldValues: ['status' => 'completed', 'grand_total' => (float) $sale->grand_total],
                newValues: ['status' => 'voided', 'reason' => $reason],
                branchId: (int) $sale->branch_id
            );

            return $sale->fresh(['items']);
        });
    }

    /**
     * Kalkulasi total transaksi POS sederhana di sisi server (Subtotal - Diskon Sederhana).
     */
    private function calculateSimpleTotals(
        array $items,
        float $transactionDiscountPercent = 0.0,
        float $transactionDiscountAmount = 0.0
    ): array {
        $calculatedItems = [];
        $subtotal = 0.0;
        $itemDiscountTotal = 0.0;

        foreach ($items as $item) {
            $qty = max(0.0, (float) ($item['quantity'] ?? 1.0));
            $unitPrice = max(0.0, (float) ($item['unit_price'] ?? 0.0));
            $lineSubtotal = round($qty * $unitPrice, 4);

            $discPercent = max(0.0, min(100.0, (float) ($item['discount_percent'] ?? 0.0)));
            $discAmount = max(0.0, (float) ($item['discount_amount'] ?? 0.0));
            if ($discPercent > 0 && $discAmount <= 0) {
                $discAmount = round($lineSubtotal * ($discPercent / 100.0), 4);
            }
            $discAmount = min($lineSubtotal, $discAmount);
            $lineTotal = max(0.0, round($lineSubtotal - $discAmount, 4));

            $subtotal = round($subtotal + $lineSubtotal, 4);
            $itemDiscountTotal = round($itemDiscountTotal + $discAmount, 4);

            $calculatedItems[] = array_merge($item, [
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'subtotal' => $lineSubtotal,
                'discount_amount' => $discAmount,
                'tax_amount' => 0.0,
                'total' => $lineTotal,
            ]);
        }

        $afterItemDiscount = max(0.0, round($subtotal - $itemDiscountTotal, 4));
        $txDiscount = 0.0;
        if ($transactionDiscountPercent > 0) {
            $pct = min(100.0, $transactionDiscountPercent);
            $txDiscount = round($afterItemDiscount * ($pct / 100.0), 4);
        }
        $txDiscount = round($txDiscount + max(0.0, $transactionDiscountAmount), 4);
        $txDiscount = min($afterItemDiscount, $txDiscount);

        $totalDiscount = round($itemDiscountTotal + $txDiscount, 4);
        $grandTotal = max(0.0, round($subtotal - $totalDiscount, 4));

        return [
            'items' => $calculatedItems,
            'subtotal' => $subtotal,
            'discount_total' => $totalDiscount,
            'tax_total' => 0.0,
            'additional_charges_total' => 0.0,
            'rounding_amount' => 0.0,
            'grand_total' => $grandTotal,
            'tax_mode' => 'none',
        ];
    }
}
