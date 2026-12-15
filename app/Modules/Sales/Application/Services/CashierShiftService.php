<?php

namespace App\Modules\Sales\Application\Services;

use App\Modules\Sales\Domain\Models\CashierShift;
use App\Modules\Sales\Domain\Models\CashMovement;
use App\Modules\Sales\Domain\Models\CashierShiftPayment;
use App\Modules\Sales\Domain\Models\PaymentMethod;
use App\Modules\Sales\Domain\Models\Sale;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class CashierShiftService
{
    /**
     * Buka shift kasir baru.
     */
    public function openShift(
        int $tenantId,
        int $branchId,
        int $cashRegisterId,
        int $userId,
        ?int $terminalId = null,
        float $openingCash = 0.0,
        ?string $notes = null
    ): CashierShift {
        return DB::transaction(function () use (
            $tenantId,
            $branchId,
            $cashRegisterId,
            $userId,
            $terminalId,
            $openingCash,
            $notes
        ) {
            // POS-01: Kunci baris parent (cash_register & user) lebih dulu agar dua request openShift paralel
            // tetap terserialisasi meski belum ada baris cashier_shifts berstatus 'open'.
            $register = DB::table('cash_registers')
                ->where('id', $cashRegisterId)
                ->where('tenant_id', $tenantId)
                ->where('branch_id', $branchId)
                ->lockForUpdate()
                ->first();

            if (!$register) {
                throw new RuntimeException('Laci/Register kasir tidak ditemukan pada cabang aktif.');
            }

            DB::table('users')
                ->where('id', $userId)
                ->lockForUpdate()
                ->first();

            // Cek apakah user sudah punya shift open di cabang MANAPUN (1 shift/user lintas cabang) atau register sedang dipakai — BF-SHIFT-001
            $existingShift = CashierShift::where('tenant_id', $tenantId)
                ->where('status', 'open')
                ->where(function ($q) use ($userId, $branchId, $cashRegisterId) {
                    $q->where('user_id', $userId)
                      ->orWhere(function ($rq) use ($branchId, $cashRegisterId) {
                          $rq->where('branch_id', $branchId)
                             ->where('cash_register_id', $cashRegisterId);
                      });
                })
                ->lockForUpdate()
                ->first();

            if ($existingShift) {
                if ($existingShift->user_id === $userId) {
                    throw new RuntimeException("Kasir sudah memiliki shift aktif (#{$existingShift->shift_number}).");
                }
                throw new RuntimeException("Laci/Register kasir sedang digunakan pada shift aktif (#{$existingShift->shift_number}).");
            }

            $dateStr = Carbon::now()->format('Ymd');
            $countToday = CashierShift::where('tenant_id', $tenantId)
                ->whereDate('opened_at', Carbon::today())
                ->count() + 1;

            $shiftNumber = sprintf('SHF-%s-%04d', $dateStr, $countToday);

            return CashierShift::create([
                'tenant_id' => $tenantId,
                'branch_id' => $branchId,
                'cash_register_id' => $cashRegisterId,
                'user_id' => $userId,
                'pos_terminal_id' => $terminalId,
                'shift_number' => $shiftNumber,
                'opened_at' => Carbon::now(),
                'opening_cash' => $openingCash,
                'expected_cash' => $openingCash,
                'actual_cash' => null,
                'cash_difference' => 0.0,
                'total_sales_amount' => 0.0,
                'total_refunds_amount' => 0.0,
                'status' => 'open',
                'notes' => $notes,
            ]);
        });
    }

    /**
     * Catat kas masuk / keluar (cash movement).
     */
    public function recordCashMovement(
        int $tenantId,
        int $shiftId,
        int $userId,
        string $type,
        float $amount,
        string $reason,
        ?string $notes = null
    ): CashMovement {
        if (!in_array($type, ['cash_in', 'cash_out'], true)) {
            throw new InvalidArgumentException("Tipe cash movement tidak valid: {$type}. Harus 'cash_in' atau 'cash_out'.");
        }

        if ($amount <= 0) {
            throw new InvalidArgumentException("Nominal cash movement harus lebih dari 0.");
        }

        return DB::transaction(function () use (
            $tenantId,
            $shiftId,
            $userId,
            $type,
            $amount,
            $reason,
            $notes
        ) {
            $shift = CashierShift::where('tenant_id', $tenantId)
                ->where('id', $shiftId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($shift->status !== 'open') {
                throw new RuntimeException("Shift kasir #{$shift->shift_number} sudah ditutup.");
            }

            $this->assertShiftAuthorized($tenantId, $shift, $userId);

            $movement = CashMovement::create([
                'tenant_id' => $tenantId,
                'cashier_shift_id' => $shiftId,
                'user_id' => $userId,
                'type' => $type,
                'amount' => $amount,
                'reason' => $reason,
                'notes' => $notes,
                'movement_time' => Carbon::now(),
            ]);

            // Update expected cash
            if ($type === 'cash_in') {
                $shift->expected_cash = (float) $shift->expected_cash + $amount;
            } else {
                $shift->expected_cash = (float) $shift->expected_cash - $amount;
            }
            $shift->save();

            return $movement;
        });
    }

    /**
     * Tutup shift kasir dan rekonsiliasi kas.
     */
    public function closeShift(
        int $tenantId,
        int $shiftId,
        float $actualCash,
        ?string $notes = null,
        ?int $actorUserId = null
    ): CashierShift {
        return DB::transaction(function () use (
            $tenantId,
            $shiftId,
            $actualCash,
            $notes,
            $actorUserId
        ) {
            $shift = CashierShift::where('tenant_id', $tenantId)
                ->where('id', $shiftId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($shift->status !== 'open') {
                throw new RuntimeException("Shift kasir #{$shift->shift_number} sudah tidak berstatus open.");
            }

            if ($actorUserId !== null) {
                $this->assertShiftAuthorized($tenantId, $shift, $actorUserId);
            }

            // Hitung mutasi kas masuk/keluar
            $cashInTotal = (float) CashMovement::where('tenant_id', $tenantId)
                ->where('cashier_shift_id', $shiftId)
                ->where('type', 'cash_in')
                ->sum('amount');

            $cashOutTotal = (float) CashMovement::where('tenant_id', $tenantId)
                ->where('cashier_shift_id', $shiftId)
                ->where('type', 'cash_out')
                ->sum('amount');

            // Hitung total penjualan valid di shift ini dengan agregasi SQL
            $totalSalesAmount = (float) Sale::where('tenant_id', $tenantId)
                ->where('cashier_shift_id', $shiftId)
                ->whereIn('status', ['completed', 'partially_returned', 'returned'])
                ->sum('grand_total');

            // Ambil pembayaran tunai dari transaksi valid (bukan void) — BF-SHIFT-001
            $cashPayments = (float) DB::table('payment_allocations as pa')
                ->join('payments as p', 'pa.payment_id', '=', 'p.id')
                ->join('payment_methods as pm', 'p.payment_method_id', '=', 'pm.id')
                ->join('sales as s', 'pa.allocatable_id', '=', 's.id')
                ->where('pa.tenant_id', $tenantId)
                ->where('pa.allocatable_type', 'sale')
                ->where('s.cashier_shift_id', $shiftId)
                ->whereIn('s.status', ['completed', 'partially_returned', 'returned'])
                ->where('pm.is_cash', true)
                ->where('p.status', 'completed')
                ->sum('pa.amount');

            // Kurangi refund tunai untuk penjualan di shift ini maupun retur lintas shift yang dibayar tunai saat shift ini aktif
            $cashRefundsTotal = (float) DB::table('payment_refunds as pr')
                ->join('sales as s', 's.id', '=', 'pr.sale_id')
                ->leftJoin('cashier_shifts as orig_shift', 'orig_shift.id', '=', 's.cashier_shift_id')
                ->where('pr.tenant_id', $tenantId)
                ->where('pr.refund_method', 'cash')
                ->where('pr.status', 'completed')
                ->where(function ($q) use ($shiftId, $shift) {
                    $q->where('s.cashier_shift_id', $shiftId)
                        ->orWhere(function ($cross) use ($shiftId, $shift) {
                            $cross->where('s.branch_id', $shift->branch_id)
                                ->where(function ($ns) use ($shiftId) {
                                    $ns->whereNull('s.cashier_shift_id')
                                        ->orWhere(function ($closedOrig) use ($shiftId) {
                                            $closedOrig->where('s.cashier_shift_id', '!=', $shiftId)
                                                ->where('orig_shift.status', 'closed');
                                        });
                                })
                                ->where('pr.created_at', '>=', $shift->opened_at);
                        });
                })
                ->sum('pr.refund_amount');

            $expectedCash = (float) $shift->opening_cash + $cashPayments + $cashInTotal - $cashOutTotal - $cashRefundsTotal;
            $cashDifference = $actualCash - $expectedCash;

            // Enforce kebijakan catatan selisih kas bila dikonfigurasi pada pengaturan shift tenant
            $shiftSettingsRow = DB::table('tenant_settings')
                ->where('tenant_id', $tenantId)
                ->where('setting_key', 'store_shift_settings')
                ->value('setting_value');
            if ($shiftSettingsRow) {
                $shiftCfg = json_decode((string) $shiftSettingsRow, true);
                if (is_array($shiftCfg) && !empty($shiftCfg['require_variance_note'])) {
                    $tolerance = (float) ($shiftCfg['variance_tolerance'] ?? 0);
                    if (abs($cashDifference) > $tolerance && trim((string) $notes) === '') {
                        throw new \InvalidArgumentException(
                            'Catatan selisih kas wajib diisi karena selisih kas melebihi batas toleransi.'
                        );
                    }
                }
            }

            $shift->closed_at = Carbon::now();
            $shift->expected_cash = $expectedCash;
            $shift->actual_cash = $actualCash;
            $shift->cash_difference = $cashDifference;
            $shift->total_sales_amount = $totalSalesAmount;
            $shift->total_refunds_amount = $cashRefundsTotal;
            $shift->status = 'closed';
            if ($notes) {
                $shift->notes = $shift->notes ? $shift->notes . "\n" . $notes : $notes;
            }
            $shift->save();

            return $shift;
        });
    }

    /**
     * Validasi otorisasi mutasi/tutup shift: hanya pemilik shift atau owner/admin/supervisor cabang (BF-SHIFT-001).
     */
    protected function assertShiftAuthorized(int $tenantId, CashierShift $shift, int $userId): void
    {
        $user = \App\Models\User::find($userId);
        if (!$user || !$user->canAccessBranch((int) $shift->branch_id, $tenantId)) {
            throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException(
                'Anda tidak memiliki akses pada cabang shift kasir ini.'
            );
        }

        if ((int) $shift->user_id === $userId) {
            return;
        }

        $isSupervisor = strtolower((string) $user->role) === 'super_admin'
            || DB::table('tenants')->where('id', $tenantId)->where('owner_user_id', $userId)->exists()
            || DB::table('user_role_assignments as ura')
                ->join('roles as r', 'r.id', '=', 'ura.role_id')
                ->where('ura.tenant_id', $tenantId)
                ->where('ura.user_id', $userId)
                ->whereIn('r.name', ['owner', 'admin', 'supervisor', 'manager'])
                ->exists();

        if (!$isSupervisor) {
            $hasAnyAssignment = DB::table('user_role_assignments')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $userId)
                ->exists();
            $isSupervisor = !$hasAnyAssignment && in_array(strtolower((string) $user->role), ['owner', 'admin', 'supervisor'], true);
        }

        if (!$isSupervisor) {
            throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException(
                'Hanya pemilik shift atau Supervisor/Admin yang dapat memproses shift kasir ini.'
            );
        }
    }

    /**
     * Dapatkan shift kasir yang sedang aktif untuk cabang dan kasir tertentu.
     */
    public function getCurrentShift(int $tenantId, int $branchId, int $userId): ?CashierShift
    {
        return CashierShift::where('tenant_id', $tenantId)
            ->where('branch_id', $branchId)
            ->where('user_id', $userId)
            ->where('status', 'open')
            ->latest('opened_at')
            ->first();
    }
}
