<?php

namespace App\Modules\Sales\Application\Services;

use App\Modules\Sales\Domain\Models\HeldTransaction;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class HeldTransactionService
{
    public function list(int $tenantId, array $allowedBranchIds, ?int $branchId = null): Collection
    {
        if (empty($allowedBranchIds)) {
            return collect();
        }

        $query = HeldTransaction::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereIn('branch_id', $allowedBranchIds)
            ->with(['branch:id,code,name', 'user:id,name', 'customer:id,name,phone'])
            ->orderByDesc('id');

        if ($branchId !== null) {
            if (!in_array($branchId, $allowedBranchIds, true)) {
                abort(403, 'Anda tidak memiliki akses ke cabang ini.');
            }
            $query->where('branch_id', $branchId);
        }

        return $query->get();
    }

    public function findOrFail(int $tenantId, int $id, array $allowedBranchIds): HeldTransaction
    {
        $held = HeldTransaction::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->with(['branch:id,code,name', 'user:id,name', 'customer:id,name,phone'])
            ->firstOrFail();

        if (!in_array((int) $held->branch_id, $allowedBranchIds, true)) {
            abort(403, 'Anda tidak memiliki akses ke transaksi tertahan pada cabang ini.');
        }

        return $held;
    }

    public function create(
        int $tenantId,
        int $branchId,
        ?int $warehouseId,
        int $userId,
        array $data,
        array $allowedBranchIds
    ): HeldTransaction {
        if (!in_array($branchId, $allowedBranchIds, true)) {
            abort(403, 'Anda tidak memiliki akses ke cabang ini.');
        }

        $holdCode = 'HLD-' . now()->format('Ymd') . '-' . strtoupper(Str::random(4));

        $held = HeldTransaction::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'warehouse_id' => $warehouseId,
            'user_id' => $userId,
            'customer_id' => !empty($data['customer_id']) ? (int) $data['customer_id'] : null,
            'hold_code' => $holdCode,
            'label' => !empty($data['label']) ? trim((string) $data['label']) : $holdCode,
            'cart_payload' => $data['cart_payload'],
            'notes' => isset($data['notes']) ? trim((string) $data['notes']) : null,
            'expires_at' => now()->addDays(7),
        ]);

        DB::connection('operational')->table('operational_audit_logs')->insert([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'user_id' => $userId,
            'module' => 'sales',
            'action' => 'HELD_TRANSACTION_CREATED',
            'severity' => 'info',
            'subject_type' => 'HeldTransaction',
            'subject_id' => $held->id,
            'description' => "Menahan transaksi {$held->hold_code}.",
            'new_values' => json_encode(['hold_code' => $held->hold_code, 'label' => $held->label]),
            'ip_address' => request()?->ip(),
            'created_at' => now(),
        ]);

        return $held->load(['branch:id,code,name', 'user:id,name', 'customer:id,name,phone']);
    }

    public function update(
        int $tenantId,
        int $id,
        array $data,
        array $allowedBranchIds
    ): HeldTransaction {
        $held = $this->findOrFail($tenantId, $id, $allowedBranchIds);

        $held->update([
            'customer_id' => array_key_exists('customer_id', $data)
                ? (!empty($data['customer_id']) ? (int) $data['customer_id'] : null)
                : $held->customer_id,
            'label' => array_key_exists('label', $data) ? trim((string) $data['label']) : $held->label,
            'cart_payload' => array_key_exists('cart_payload', $data) ? $data['cart_payload'] : $held->cart_payload,
            'notes' => array_key_exists('notes', $data) ? ($data['notes'] !== null ? trim((string) $data['notes']) : null) : $held->notes,
        ]);

        return $held->fresh(['branch:id,code,name', 'user:id,name', 'customer:id,name,phone']);
    }

    public function delete(int $tenantId, int $id, int $userId, array $allowedBranchIds): void
    {
        $held = $this->findOrFail($tenantId, $id, $allowedBranchIds);
        $branchId = (int) $held->branch_id;
        $code = $held->hold_code;
        $heldId = (int) $held->id;

        $held->delete();

        DB::connection('operational')->table('operational_audit_logs')->insert([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'user_id' => $userId,
            'module' => 'sales',
            'action' => 'HELD_TRANSACTION_CANCELLED',
            'severity' => 'info',
            'subject_type' => 'HeldTransaction',
            'subject_id' => $heldId,
            'description' => "Membatalkan transaksi tertahan {$code}.",
            'ip_address' => request()?->ip(),
            'created_at' => now(),
        ]);
    }
}
