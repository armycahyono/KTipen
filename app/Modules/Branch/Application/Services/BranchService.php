<?php

namespace App\Modules\Branch\Application\Services;

use App\Models\User;
use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BranchService
{
    public function __construct(
        protected TenantEntitlementService $entitlementService
    ) {}

    public function list(int $tenantId, User $user, ?string $status = null, ?string $search = null): Collection
    {
        $op = DB::connection('operational');
        $allowedBranchIds = $user->accessibleBranchIds($tenantId);

        $query = $op->table('branches')
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at');

        if (is_array($allowedBranchIds)) {
            if (empty($allowedBranchIds)) {
                return collect();
            }
            $query->whereIn('id', $allowedBranchIds);
        }

        if ($status !== null && trim($status) !== '') {
            $query->where('status', strtolower(trim($status)));
        }

        if ($search !== null && trim($search) !== '') {
            $term = '%' . trim($search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', $term)
                    ->orWhere('code', 'like', $term)
                    ->orWhere('address', 'like', $term);
            });
        }

        $branches = $query->orderByDesc('is_default')->orderBy('name')->get();
        if ($branches->isEmpty()) {
            return collect();
        }

        $branchIds = $branches->pluck('id')->all();
        $warehouseLinks = $op->table('branch_warehouse as bw')
            ->join('warehouses as w', 'w.id', '=', 'bw.warehouse_id')
            ->where('bw.tenant_id', $tenantId)
            ->whereIn('bw.branch_id', $branchIds)
            ->where('bw.status', 'active')
            ->whereNull('w.deleted_at')
            ->select('bw.branch_id', 'w.id', 'w.code', 'w.name', 'w.type', 'w.status', 'bw.is_default')
            ->get()
            ->groupBy('branch_id');

        $employeeCounts = $op->table('user_branch_access as uba')
            ->join('tenant_users as tu', function ($j) use ($tenantId) {
                $j->on('tu.user_id', '=', 'uba.user_id')
                    ->where('tu.tenant_id', '=', $tenantId)
                    ->where('tu.membership_status', '=', 'active');
            })
            ->where('uba.tenant_id', $tenantId)
            ->whereIn('uba.branch_id', $branchIds)
            ->selectRaw('uba.branch_id, COUNT(DISTINCT uba.user_id) as cnt')
            ->groupBy('uba.branch_id')
            ->pluck('cnt', 'branch_id');

        return $branches->map(function ($b) use ($warehouseLinks, $employeeCounts) {
            $links = $warehouseLinks->get($b->id, collect());
            $defaultWh = $links->firstWhere('is_default', 1) ?? $links->first();

            return [
                'id' => (int) $b->id,
                'code' => $b->code,
                'name' => $b->name,
                'address' => $b->address,
                'phone' => $b->phone,
                'status' => $b->status,
                'is_default' => (bool) $b->is_default,
                'employees_count' => (int) ($employeeCounts[$b->id] ?? 0),
                'settings' => is_string($b->settings) ? json_decode($b->settings, true) : $b->settings,
                'default_warehouse' => $defaultWh ? [
                    'id' => (int) $defaultWh->id,
                    'code' => $defaultWh->code,
                    'name' => $defaultWh->name,
                    'type' => $defaultWh->type,
                ] : null,
                'warehouses' => $links->map(fn ($w) => [
                    'id' => (int) $w->id,
                    'code' => $w->code,
                    'name' => $w->name,
                    'type' => $w->type,
                    'status' => $w->status,
                    'is_default' => (bool) $w->is_default,
                ])->values()->all(),
            ];
        });
    }

    public function show(int $tenantId, int $branchId, User $user): array
    {
        $allowedBranchIds = $user->accessibleBranchIds($tenantId);
        if (is_array($allowedBranchIds) && !in_array($branchId, $allowedBranchIds, true)) {
            abort(403, 'Anda tidak memiliki izin mengakses detail cabang ini.');
        }

        $op = DB::connection('operational');
        $branch = $op->table('branches')
            ->where('tenant_id', $tenantId)
            ->where('id', $branchId)
            ->whereNull('deleted_at')
            ->first();

        if (!$branch) {
            abort(404, 'Cabang tidak ditemukan.');
        }

        $warehouses = $op->table('branch_warehouse as bw')
            ->join('warehouses as w', 'w.id', '=', 'bw.warehouse_id')
            ->where('bw.tenant_id', $tenantId)
            ->where('bw.branch_id', $branchId)
            ->where('bw.status', 'active')
            ->whereNull('w.deleted_at')
            ->select('w.id', 'w.code', 'w.name', 'w.type', 'w.status', 'bw.is_default')
            ->orderByDesc('bw.is_default')
            ->orderBy('w.name')
            ->get();

        $employees = $op->table('user_branch_access as uba')
            ->join('users as u', 'u.id', '=', 'uba.user_id')
            ->join('tenant_users as tu', function ($j) use ($tenantId) {
                $j->on('tu.user_id', '=', 'u.id')->where('tu.tenant_id', '=', $tenantId);
            })
            ->where('uba.tenant_id', $tenantId)
            ->where('uba.branch_id', $branchId)
            ->whereNull('u.deleted_at')
            ->select('u.id', 'u.name', 'u.email', 'tu.role', 'tu.membership_status')
            ->orderBy('u.name')
            ->get();

        return [
            'id' => (int) $branch->id,
            'code' => $branch->code,
            'name' => $branch->name,
            'address' => $branch->address,
            'phone' => $branch->phone,
            'status' => $branch->status,
            'is_default' => (bool) $branch->is_default,
            'settings' => is_string($branch->settings) ? json_decode($branch->settings, true) : $branch->settings,
            'warehouses' => $warehouses,
            'employees' => $employees,
        ];
    }

    public function create(int $tenantId, User $actor, array $data): array
    {
        return \App\Core\Database\OperationalLock::run("ktipen_cap_{$tenantId}_branches", function () use ($tenantId, $actor, $data) {
            // Validasi kapasitas cabang berdasarkan paket langganan (dinamis & concurrency-safe)
            if ($quotaErr = $this->entitlementService->checkQuota($tenantId, 'branches')) {
                throw ValidationException::withMessages(['capacity' => [$quotaErr]]);
            }

            return $this->createInternal($tenantId, $actor, $data);
        });
    }

    private function createInternal(int $tenantId, User $actor, array $data): array
    {

        $op = DB::connection('operational');
        $code = strtoupper(trim((string) ($data['code'] ?? $this->generateBranchCode($tenantId))));

        $exists = $op->table('branches')
            ->where('tenant_id', $tenantId)
            ->where('code', $code)
            ->exists();
        if ($exists) {
            throw ValidationException::withMessages(['code' => ["Kode cabang '{$code}' sudah digunakan."]]);
        }

        $warehouseIds = isset($data['warehouse_ids']) && is_array($data['warehouse_ids'])
            ? array_values(array_unique(array_map('intval', $data['warehouse_ids'])))
            : [];
        $defaultWarehouseId = !empty($data['default_warehouse_id']) ? (int) $data['default_warehouse_id'] : null;
        if ($defaultWarehouseId && !in_array($defaultWarehouseId, $warehouseIds, true)) {
            $warehouseIds[] = $defaultWarehouseId;
        }

        $this->assertWarehousesBelongToTenant($tenantId, $warehouseIds);

        $branchId = $op->transaction(function () use ($op, $tenantId, $actor, $code, $data, $warehouseIds, $defaultWarehouseId) {
            $now = now();
            $isDefault = !empty($data['is_default']);
            if ($isDefault) {
                $op->table('branches')
                    ->where('tenant_id', $tenantId)
                    ->update(['is_default' => false, 'updated_at' => $now]);
            }

            $id = $op->table('branches')->insertGetId([
                'tenant_id' => $tenantId,
                'code' => $code,
                'name' => trim((string) $data['name']),
                'address' => $data['address'] ?? null,
                'phone' => $data['phone'] ?? null,
                'status' => 'active',
                'is_default' => $isDefault,
                'settings' => isset($data['settings']) ? json_encode($data['settings']) : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            // Jika tidak ada warehouse yang dipilih, otomatis tautkan ke gudang utama (shared warehouse) jika ada
            if (empty($warehouseIds)) {
                $fallbackWh = $op->table('warehouses')
                    ->where('tenant_id', $tenantId)
                    ->where('status', 'active')
                    ->whereNull('deleted_at')
                    ->orderByDesc('is_default')
                    ->orderBy('id')
                    ->value('id');
                if ($fallbackWh) {
                    $warehouseIds = [(int) $fallbackWh];
                    $defaultWarehouseId = (int) $fallbackWh;
                }
            }

            $resolvedDefaultWh = $defaultWarehouseId ?? ($warehouseIds[0] ?? null);
            foreach ($warehouseIds as $whId) {
                $op->table('branch_warehouse')->insert([
                    'tenant_id' => $tenantId,
                    'branch_id' => $id,
                    'warehouse_id' => $whId,
                    'is_default' => $resolvedDefaultWh !== null && $whId === $resolvedDefaultWh,
                    'status' => 'active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $this->logAudit($tenantId, $id, $actor->id, 'BRANCH_CREATED', "Cabang {$data['name']} ({$code}) ditambahkan.");

            return $id;
        });

        return $this->show($tenantId, $branchId, $actor);
    }

    public function update(int $tenantId, int $branchId, User $actor, array $data): array
    {
        $op = DB::connection('operational');
        $branch = $op->table('branches')
            ->where('tenant_id', $tenantId)
            ->where('id', $branchId)
            ->whereNull('deleted_at')
            ->first();

        if (!$branch) {
            abort(404, 'Cabang tidak ditemukan.');
        }

        $op->transaction(function () use ($op, $tenantId, $branchId, $actor, $branch, $data) {
            $now = now();
            $updates = ['updated_at' => $now];

            if (array_key_exists('name', $data)) {
                $updates['name'] = trim((string) $data['name']);
            }
            if (array_key_exists('address', $data)) {
                $updates['address'] = $data['address'];
            }
            if (array_key_exists('phone', $data)) {
                $updates['phone'] = $data['phone'];
            }
            if (array_key_exists('settings', $data)) {
                $updates['settings'] = $data['settings'] !== null ? json_encode($data['settings']) : null;
            }
            if (!empty($data['is_default'])) {
                $op->table('branches')->where('tenant_id', $tenantId)->update(['is_default' => false, 'updated_at' => $now]);
                $updates['is_default'] = true;
            }

            $op->table('branches')->where('id', $branchId)->update($updates);
            $this->logAudit($tenantId, $branchId, $actor->id, 'BRANCH_UPDATED', "Cabang {$branch->name} diperbarui.");
        });

        return $this->show($tenantId, $branchId, $actor);
    }

    public function setStatus(int $tenantId, int $branchId, User $actor, string $status): array
    {
        $op = DB::connection('operational');
        $branch = $op->table('branches')
            ->where('tenant_id', $tenantId)
            ->where('id', $branchId)
            ->whereNull('deleted_at')
            ->first();

        if (!$branch) {
            abort(404, 'Cabang tidak ditemukan.');
        }

        if ($status === 'inactive') {
            if ((bool) $branch->is_default) {
                throw ValidationException::withMessages([
                    'status' => ['Cabang utama tidak dapat dinonaktifkan sebelum menetapkan cabang utama pengganti.'],
                ]);
            }

            $activeCount = (int) $op->table('branches')
                ->where('tenant_id', $tenantId)
                ->where('status', 'active')
                ->whereNull('deleted_at')
                ->count();

            if ($activeCount <= 1 && $branch->status === 'active') {
                throw ValidationException::withMessages([
                    'status' => ['Minimal harus ada satu cabang aktif pada usaha Anda.'],
                ]);
            }
        }

        $op->table('branches')->where('id', $branchId)->update([
            'status' => $status,
            'updated_at' => now(),
        ]);

        $this->logAudit($tenantId, $branchId, $actor->id, $status === 'active' ? 'BRANCH_ACTIVATED' : 'BRANCH_DEACTIVATED', "Status cabang {$branch->name} diubah ke {$status}.");

        return $this->show($tenantId, $branchId, $actor);
    }

    public function setDefault(int $tenantId, int $branchId, User $actor): array
    {
        $op = DB::connection('operational');
        $branch = $op->table('branches')
            ->where('tenant_id', $tenantId)
            ->where('id', $branchId)
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->first();

        if (!$branch) {
            throw ValidationException::withMessages([
                'branch_id' => ['Hanya cabang aktif yang dapat dijadikan cabang utama.'],
            ]);
        }

        $op->transaction(function () use ($op, $tenantId, $branchId, $actor, $branch) {
            $now = now();
            $op->table('branches')->where('tenant_id', $tenantId)->update(['is_default' => false, 'updated_at' => $now]);
            $op->table('branches')->where('id', $branchId)->update(['is_default' => true, 'updated_at' => $now]);
            $this->logAudit($tenantId, $branchId, $actor->id, 'BRANCH_DEFAULT_CHANGED', "Cabang utama diubah ke {$branch->name}.");
        });

        return $this->show($tenantId, $branchId, $actor);
    }

    /**
     * Tautkan / sinkronkan gudang yang melayani cabang ini (Shared Warehouse many-to-many).
     *
     * @param array<int, int> $warehouseIds
     */
    public function syncWarehouses(int $tenantId, int $branchId, User $actor, array $warehouseIds, ?int $defaultWarehouseId = null): array
    {
        $op = DB::connection('operational');
        $branch = $op->table('branches')
            ->where('tenant_id', $tenantId)
            ->where('id', $branchId)
            ->whereNull('deleted_at')
            ->first();

        if (!$branch) {
            abort(404, 'Cabang tidak ditemukan.');
        }

        $uniqueIds = array_values(array_unique(array_map('intval', $warehouseIds)));
        if (empty($uniqueIds)) {
            throw ValidationException::withMessages([
                'warehouse_ids' => ['Cabang wajib terhubung dengan minimal satu gudang aktif.'],
            ]);
        }

        if ($defaultWarehouseId !== null && !in_array($defaultWarehouseId, $uniqueIds, true)) {
            $uniqueIds[] = $defaultWarehouseId;
        }
        $resolvedDefault = $defaultWarehouseId ?? $uniqueIds[0];

        $this->assertWarehousesBelongToTenant($tenantId, $uniqueIds);

        $op->transaction(function () use ($op, $tenantId, $branchId, $actor, $branch, $uniqueIds, $resolvedDefault) {
            $now = now();
            $op->table('branch_warehouse')
                ->where('tenant_id', $tenantId)
                ->where('branch_id', $branchId)
                ->delete();

            foreach ($uniqueIds as $whId) {
                $op->table('branch_warehouse')->insert([
                    'tenant_id' => $tenantId,
                    'branch_id' => $branchId,
                    'warehouse_id' => $whId,
                    'is_default' => $whId === $resolvedDefault,
                    'status' => 'active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $this->logAudit($tenantId, $branchId, $actor->id, 'BRANCH_WAREHOUSES_SYNCED', "Relasi gudang untuk cabang {$branch->name} diperbarui.");
        });

        return $this->show($tenantId, $branchId, $actor);
    }

    private function assertWarehousesBelongToTenant(int $tenantId, array $warehouseIds): void
    {
        if (empty($warehouseIds)) {
            return;
        }

        $validCount = DB::connection('operational')->table('warehouses')
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $warehouseIds)
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->count();

        if ($validCount !== count($warehouseIds)) {
            throw ValidationException::withMessages([
                'warehouse_ids' => ['Satu atau lebih gudang tidak ditemukan, tidak aktif, atau bukan milik usaha ini.'],
            ]);
        }
    }

    private function generateBranchCode(int $tenantId): string
    {
        $count = DB::connection('operational')->table('branches')->where('tenant_id', $tenantId)->count();
        $num = $count + 1;
        do {
            $code = sprintf('BR-%02d', $num);
            $exists = DB::connection('operational')->table('branches')
                ->where('tenant_id', $tenantId)
                ->where('code', $code)
                ->exists();
            $num++;
        } while ($exists);

        return $code;
    }

    private function logAudit(int $tenantId, ?int $branchId, int $userId, string $action, string $description): void
    {
        DB::connection('operational')->table('operational_audit_logs')->insert([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'user_id' => $userId,
            'module' => 'branch',
            'action' => $action,
            'severity' => 'info',
            'subject_type' => 'Branch',
            'subject_id' => $branchId,
            'description' => $description,
            'created_at' => now(),
        ]);
    }
}
