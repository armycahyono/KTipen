<?php

namespace App\Modules\Sales\Application\Services;

use App\Core\Database\OperationalLock;
use App\Modules\Inventory\Application\Services\StockLedgerService;
use App\Modules\Sales\Domain\Models\CashierShift;
use App\Modules\Sales\Domain\Models\CashMovement;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class KtipenShiftService
{
    public function __construct(
        protected StockLedgerService $ledger
    ) {}

    public function list(int $tenantId, array $allowedBranchIds, array $filters = []): LengthAwarePaginator
    {
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 20)));
        $status = (string) ($filters['status'] ?? '');
        $branchId = !empty($filters['branch_id']) ? (int) $filters['branch_id'] : null;

        $query = CashierShift::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->with(['branch:id,code,name', 'user:id,name'])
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

        if (in_array($status, ['open', 'closed'], true)) {
            $query->where('status', $status);
        }

        return $query->paginate($perPage);
    }

    public function activeShift(int $tenantId, int $userId, ?int $branchId = null): ?CashierShift
    {
        return CashierShift::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->where('status', 'open')
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->with(['branch:id,code,name', 'user:id,name'])
            ->orderByDesc('id')
            ->first();
    }

    public function openShift(
        int $tenantId,
        int $branchId,
        int $userId,
        mixed $openingCash,
        ?string $notes,
        array $allowedBranchIds
    ): CashierShift {
        if (!in_array($branchId, $allowedBranchIds, true)) {
            abort(403, 'Anda tidak memiliki akses ke cabang ini untuk membuka shift.');
        }

        $cashStr = $this->ledger->toDecimal($openingCash, 4);
        if (bccomp($cashStr, '0', 4) < 0) {
            throw ValidationException::withMessages([
                'opening_cash' => ['Modal kas awal tidak boleh bernilai negatif.'],
            ]);
        }

        return OperationalLock::run("ktipen_open_shift_{$tenantId}_{$userId}", function () use (
            $tenantId,
            $branchId,
            $userId,
            $cashStr,
            $notes
        ): CashierShift {
            $existing = CashierShift::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('user_id', $userId)
                ->where('status', 'open')
                ->first();

            if ($existing) {
                throw ValidationException::withMessages([
                    'shift' => ["Anda masih memiliki shift aktif ({$existing->shift_number}). Tutup shift tersebut terlebih dahulu."],
                ]);
            }

            $shift = DB::connection('operational')->transaction(function () use (
                $tenantId,
                $branchId,
                $userId,
                $cashStr,
                $notes
            ): CashierShift {
                $shiftNumber = $this->nextShiftNumber($tenantId);

                return CashierShift::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'branch_id' => $branchId,
                    'user_id' => $userId,
                    'shift_number' => $shiftNumber,
                    'opened_at' => now(),
                    'opening_cash' => $cashStr,
                    'expected_cash' => $cashStr,
                    'total_sales_amount' => '0.0000',
                    'status' => 'open',
                    'notes' => $notes,
                ]);
            });

            $this->logAudit($tenantId, $branchId, $userId, 'SHIFT_OPENED', $shift->id, "Membuka shift kasir {$shift->shift_number} dengan modal awal {$cashStr}.", null, [
                'shift_number' => $shift->shift_number,
                'opening_cash' => $cashStr,
            ]);

            return $shift->load(['branch:id,code,name', 'user:id,name']);
        });
    }

    public function summary(int $tenantId, int $shiftId, array $allowedBranchIds): array
    {
        $shift = CashierShift::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $shiftId)
            ->with(['branch:id,code,name', 'user:id,name'])
            ->firstOrFail();

        if (!in_array((int) $shift->branch_id, $allowedBranchIds, true)) {
            abort(403, 'Anda tidak memiliki akses ke cabang pada shift ini.');
        }

        $calc = $this->computeShiftTotals($tenantId, (int) $shift->id, (string) $shift->opening_cash);
        $movements = CashMovement::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('cashier_shift_id', $shift->id)
            ->orderByDesc('id')
            ->limit(25)
            ->get(['id', 'type', 'amount', 'reason', 'moved_at', 'user_id']);

        return array_merge([
            'shift' => $shift,
            'movements' => $movements,
        ], $calc);
    }

    public function recordCashMovement(
        int $tenantId,
        int $shiftId,
        int $userId,
        string $type,
        mixed $amount,
        string $reason,
        array $allowedBranchIds,
        bool $canManageOtherShifts = false
    ): array {
        if (!in_array($type, ['cash_in', 'cash_out'], true)) {
            throw ValidationException::withMessages([
                'type' => ['Tipe mutasi kas harus cash_in atau cash_out.'],
            ]);
        }

        $amtStr = $this->ledger->toDecimal($amount, 4);
        if (bccomp($amtStr, '0', 4) <= 0) {
            throw ValidationException::withMessages([
                'amount' => ['Nominal mutasi kas harus lebih besar dari nol.'],
            ]);
        }

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages([
                'reason' => ['Alasan mutasi kas wajib diisi.'],
            ]);
        }

        $preview = CashierShift::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $shiftId)
            ->firstOrFail();

        if (!in_array((int) $preview->branch_id, $allowedBranchIds, true)) {
            abort(403, 'Anda tidak memiliki akses ke cabang pada shift ini.');
        }
        if ((int) $preview->user_id !== $userId && !$canManageOtherShifts) {
            abort(403, 'Kasir tidak diperbolehkan mencatat mutasi kas pada shift milik pengguna lain.');
        }

        return OperationalLock::run("ktipen_shift_{$tenantId}_{$shiftId}", function () use (
            $tenantId,
            $shiftId,
            $userId,
            $type,
            $amtStr,
            $cleanReason,
            $preview
        ): array {
            $movement = DB::connection('operational')->transaction(function () use (
                $tenantId,
                $shiftId,
                $userId,
                $type,
                $amtStr,
                $cleanReason
            ): CashMovement {
                $shift = CashierShift::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('id', $shiftId)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($shift->status !== 'open') {
                    throw ValidationException::withMessages([
                        'shift' => ["Shift {$shift->shift_number} sudah ditutup."],
                    ]);
                }

                $movement = CashMovement::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'cashier_shift_id' => $shift->id,
                    'user_id' => $userId,
                    'type' => $type,
                    'amount' => $amtStr,
                    'reason' => $cleanReason,
                    'moved_at' => now(),
                ]);

                $calc = $this->computeShiftTotals($tenantId, (int) $shift->id, (string) $shift->opening_cash);
                $shift->update([
                    'expected_cash' => $calc['expected_cash'],
                ]);

                return $movement;
            });

            $this->logAudit(
                $tenantId,
                (int) $preview->branch_id,
                $userId,
                $type === 'cash_in' ? 'SHIFT_CASH_IN' : 'SHIFT_CASH_OUT',
                (int) $shiftId,
                sprintf('Mutasi kas %s sebesar %s (%s).', $type === 'cash_in' ? 'masuk' : 'keluar', $amtStr, $cleanReason),
                null,
                ['type' => $type, 'amount' => $amtStr, 'reason' => $cleanReason]
            );

            return [
                'movement' => $movement,
                'summary' => $this->summary($tenantId, $shiftId, [$preview->branch_id]),
            ];
        });
    }

    public function closeShift(
        int $tenantId,
        int $shiftId,
        int $userId,
        mixed $actualCash,
        ?string $notes,
        array $allowedBranchIds
    ): array {
        $preview = CashierShift::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $shiftId)
            ->firstOrFail();

        if (!in_array((int) $preview->branch_id, $allowedBranchIds, true)) {
            abort(403, 'Anda tidak memiliki akses untuk menutup shift pada cabang ini.');
        }

        $actualStr = $this->ledger->toDecimal($actualCash, 4);
        if (bccomp($actualStr, '0', 4) < 0) {
            throw ValidationException::withMessages([
                'actual_cash' => ['Uang fisik penutupan tidak boleh bernilai negatif.'],
            ]);
        }

        return OperationalLock::run("ktipen_shift_{$tenantId}_{$shiftId}", function () use (
            $tenantId,
            $shiftId,
            $userId,
            $actualStr,
            $notes
        ): array {
            $result = DB::connection('operational')->transaction(function () use (
                $tenantId,
                $shiftId,
                $actualStr,
                $notes
            ): array {
                $shift = CashierShift::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('id', $shiftId)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($shift->status !== 'open') {
                    throw ValidationException::withMessages([
                        'shift' => ["Shift {$shift->shift_number} sudah ditutup."],
                    ]);
                }

                $calc = $this->computeShiftTotals($tenantId, (int) $shift->id, (string) $shift->opening_cash);
                $diff = $this->ledger->roundDecimal(bcsub($actualStr, $calc['expected_cash'], 6), 4);

                $shift->update([
                    'closed_at' => now(),
                    'expected_cash' => $calc['expected_cash'],
                    'actual_cash' => $actualStr,
                    'cash_difference' => $diff,
                    'total_sales_amount' => $calc['total_sales'],
                    'status' => 'closed',
                    'notes' => $notes !== null ? trim($notes) : $shift->notes,
                ]);

                return [
                    'shift' => $shift->fresh(['branch:id,code,name', 'user:id,name']),
                    'summary' => array_merge($calc, [
                        'actual_cash' => $actualStr,
                        'cash_difference' => $diff,
                    ]),
                ];
            });

            $this->logAudit(
                $tenantId,
                (int) $result['shift']->branch_id,
                $userId,
                'SHIFT_CLOSED',
                (int) $result['shift']->id,
                "Menutup shift {$result['shift']->shift_number}. Selisih kas: {$result['summary']['cash_difference']}.",
                ['status' => 'open'],
                [
                    'status' => 'closed',
                    'expected_cash' => $result['summary']['expected_cash'],
                    'actual_cash' => $result['summary']['actual_cash'],
                    'cash_difference' => $result['summary']['cash_difference'],
                ]
            );

            return $result;
        });
    }

    /**
     * Menghitung ringkasan kas shift tanpa mencampur pembayaran non-tunai ke expected_cash.
     */
    public function computeShiftTotals(int $tenantId, int $shiftId, string $openingCash): array
    {
        $db = DB::connection('operational');

        $txCount = (int) $db->table('sales')
            ->where('tenant_id', $tenantId)
            ->where('cashier_shift_id', $shiftId)
            ->where('status', '!=', 'voided')
            ->whereNull('deleted_at')
            ->count();

        $payments = $db->table('payments as p')
            ->join('sales as s', 's.id', '=', 'p.sale_id')
            ->join('payment_methods as pm', 'pm.id', '=', 'p.payment_method_id')
            ->where('p.tenant_id', $tenantId)
            ->where('s.tenant_id', $tenantId)
            ->where('s.cashier_shift_id', $shiftId)
            ->where('s.status', '!=', 'voided')
            ->where('p.status', 'completed')
            ->select(['p.amount', 'pm.is_cash', 'pm.type'])
            ->get();

        $cashSales = '0.0000';
        $nonCashSales = '0.0000';
        foreach ($payments as $p) {
            $amt = $this->ledger->toDecimal($p->amount, 4);
            if ($p->is_cash) {
                $cashSales = bcadd($cashSales, $amt, 4);
            } else {
                $nonCashSales = bcadd($nonCashSales, $amt, 4);
            }
        }

        $movements = $db->table('cash_movements')
            ->where('tenant_id', $tenantId)
            ->where('cashier_shift_id', $shiftId)
            ->select(['type', 'amount'])
            ->get();

        $cashIn = '0.0000';
        $cashOut = '0.0000';
        foreach ($movements as $m) {
            $amt = $this->ledger->toDecimal($m->amount, 4);
            if ($m->type === 'cash_in') {
                $cashIn = bcadd($cashIn, $amt, 4);
            } else {
                $cashOut = bcadd($cashOut, $amt, 4);
            }
        }

        $refundRows = $db->table('sales_returns as sr')
            ->join('sales as s', 's.id', '=', 'sr.sale_id')
            ->leftJoin('payment_methods as pm', 'pm.id', '=', 'sr.refund_method_id')
            ->where('sr.tenant_id', $tenantId)
            ->where('sr.status', 'completed')
            ->where('s.cashier_shift_id', $shiftId)
            ->whereRaw('COALESCE(pm.is_cash, 1) = 1')
            ->pluck('sr.refund_amount');

        $cashRefunds = '0.0000';
        foreach ($refundRows as $rAmt) {
            $cashRefunds = bcadd($cashRefunds, $this->ledger->toDecimal($rAmt, 4), 4);
        }

        $opening = $this->ledger->toDecimal($openingCash, 4);
        $totalSales = bcadd($cashSales, $nonCashSales, 4);
        $expectedCash = bcsub(bcsub(bcadd(bcadd($opening, $cashSales, 4), $cashIn, 4), $cashOut, 4), $cashRefunds, 4);

        return [
            'transaction_count' => $txCount,
            'opening_cash' => $opening,
            'cash_sales' => $cashSales,
            'non_cash_sales' => $nonCashSales,
            'total_sales' => $totalSales,
            'cash_in' => $cashIn,
            'cash_out' => $cashOut,
            'cash_refunds' => $cashRefunds,
            'expected_cash' => $expectedCash,
        ];
    }

    private function nextShiftNumber(int $tenantId): string
    {
        $period = now()->format('Ym');
        $seq = DB::connection('operational')
            ->table('document_sequences')
            ->where('tenant_id', $tenantId)
            ->where('document_type', 'cashier_shift')
            ->where('period_key', $period)
            ->lockForUpdate()
            ->first();

        if (!$seq) {
            DB::connection('operational')->table('document_sequences')->insert([
                'tenant_id' => $tenantId,
                'document_type' => 'cashier_shift',
                'prefix' => 'SHF',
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

        return sprintf('SHF-%s-%05d', $period, $next);
    }

    private function logAudit(
        int $tenantId,
        int $branchId,
        int $userId,
        string $action,
        int $subjectId,
        string $description,
        ?array $oldValues,
        ?array $newValues
    ): void {
        DB::connection('operational')->table('operational_audit_logs')->insert([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'user_id' => $userId,
            'module' => 'sales',
            'action' => $action,
            'severity' => 'info',
            'subject_type' => 'CashierShift',
            'subject_id' => $subjectId,
            'description' => $description,
            'old_values' => $oldValues ? json_encode($oldValues) : null,
            'new_values' => $newValues ? json_encode($newValues) : null,
            'ip_address' => request()?->ip(),
            'created_at' => now(),
        ]);
    }
}
