<?php

namespace App\Modules\Branch\Application\Services;

use App\Models\User;
use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WarehouseService
{
    public function __construct(
        protected TenantEntitlementService $entitlementService
    ) {}

    public function list(int $tenantId, User $user, ?string $status = null, ?int $branchId = null, ?string $search = null): Collection
    {
        $op = DB::connection('operational');
        $allowedWhIds = $user->accessibleWarehouseIds($tenantId, $branchId);

        $query = $op->table('warehouses')
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at');

        if (is_array($allowedWhIds)) {
            if (empty($allowedWhIds)) {
                return collect();
            }
            $query->whereIn('id', $allowedWhIds);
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

        $warehouses = $query->orderByDesc('is_default')->orderBy('name')->get();
        if ($warehouses->isEmpty()) {
            return collect();
        }

        $whIds = $warehouses->pluck('id')->all();
        $branchLinks = $op->table('branch_warehouse as bw')
            ->join('branches as b', 'b.id', '=', 'bw.branch_id')
            ->where('bw.tenant_id', $tenantId)
            ->whereIn('bw.warehouse_id', $whIds)
            ->where('bw.status', 'active')
            ->whereNull('b.deleted_at')
            ->select('bw.warehouse_id', 'b.id', 'b.code', 'b.name', 'b.status', 'bw.is_default')
            ->get()
            ->groupBy('warehouse_id');

        return $warehouses->map(function ($w) use ($branchLinks) {
            $branches = $branchLinks->get($w->id, collect());

            return [
                'id' => (int) $w->id,
                'code' => $w->code,
                'name' => $w->name,
                'type' => $w->type,
                'address' => $w->address,
                'status' => $w->status,
                'is_default' => (bool) $w->is_default,
                'is_shared' => $branches->count() > 1,
                'branches' => $branches->map(fn ($b) => [
                    'id' => (int) $b->id,
                    'code' => $b->code,
                    'name' => $b->name,
                    'status' => $b->status,
                    'is_default_for_branch' => (bool) $b->is_default,
                ])->values()->all(),
            ];
        });
    }

    public function show(int $tenantId, int $warehouseId, User $user): array
    {
        $allowedWhIds = $user->accessibleWarehouseIds($tenantId);
        if (is_array($allowedWhIds) && !in_array($warehouseId, $allowedWhIds, true)) {
            abort(403, 'Anda tidak memiliki izin mengakses detail gudang ini.');
        }

        $op = DB::connection('operational');
        $warehouse = $op->table('warehouses')
            ->where('tenant_id', $tenantId)
            ->where('id', $warehouseId)
            ->whereNull('deleted_at')
            ->first();

        if (!$warehouse) {
            abort(404, 'Gudang tidak ditemukan.');
        }

        $branches = $op->table('branch_warehouse as bw')
            ->join('branches as b', 'b.id', '=', 'bw.branch_id')
            ->where('bw.tenant_id', $tenantId)
            ->where('bw.warehouse_id', $warehouseId)
            ->where('bw.status', 'active')
            ->whereNull('b.deleted_at')
            ->select('b.id', 'b.code', 'b.name', 'b.status', 'bw.is_default as is_default_for_branch')
            ->orderBy('b.name')
            ->get();

        return [
            'id' => (int) $warehouse->id,
            'code' => $warehouse->code,
            'name' => $warehouse->name,
            'type' => $warehouse->type,
            'address' => $warehouse->address,
            'status' => $warehouse->status,
            'is_default' => (bool) $warehouse->is_default,
            'is_shared' => $branches->count() > 1,
            'branches' => $branches,
        ];
    }

    public function create(int $tenantId, User $actor, array $data): array
    {
        return \App\Core\Database\OperationalLock::run("ktipen_cap_{$tenantId}_warehouses", function () use ($tenantId, $actor, $data) {
            // Validasi kapasitas gudang berdasarkan paket langganan (dinamis & concurrency-safe)
            if ($quotaErr = $this->entitlementService->checkQuota($tenantId, 'warehouses')) {
                throw ValidationException::withMessages(['capacity' => [$quotaErr]]);
            }

            return $this->createInternal($tenantId, $actor, $data);
        });
    }

    private function createInternal(int $tenantId, User $actor, array $data): array
    {

        $op = DB::connection('operational');
        $code = strtoupper(trim((string) ($data['code'] ?? $this->generateWarehouseCode($tenantId))));

        $exists = $op->table('warehouses')
            ->where('tenant_id', $tenantId)
            ->where('code', $code)
            ->exists();
        if ($exists) {
            throw ValidationException::withMessages(['code' => ["Kode gudang '{$code}' sudah digunakan."]]);
        }

        $branchIds = isset($data['branch_ids']) && is_array($data['branch_ids'])
            ? array_values(array_unique(array_map('intval', $data['branch_ids'])))
            : [];

        if (!empty($branchIds)) {
            $validCount = $op->table('branches')
                ->where('tenant_id', $tenantId)
                ->whereIn('id', $branchIds)
                ->whereNull('deleted_at')
                ->count();
            if ($validCount !== count($branchIds)) {
                throw ValidationException::withMessages([
                    'branch_ids' => ['Satu atau lebih cabang tidak ditemukan atau bukan milik usaha ini.'],
                ]);
            }
        }

        $whId = $op->transaction(function () use ($op, $tenantId, $actor, $code, $data, $branchIds) {
            $now = now();
            $isDefault = !empty($data['is_default']);
            if ($isDefault) {
                $op->table('warehouses')->where('tenant_id', $tenantId)->update(['is_default' => false, 'updated_at' => $now]);
            }

            $id = $op->table('warehouses')->insertGetId([
                'tenant_id' => $tenantId,
                'code' => $code,
                'name' => trim((string) $data['name']),
                'type' => $data['type'] ?? 'branch',
                'address' => $data['address'] ?? null,
                'status' => 'active',
                'is_default' => $isDefault,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($branchIds as $bId) {
                $hasDefault = $op->table('branch_warehouse')
                    ->where('tenant_id', $tenantId)
                    ->where('branch_id', $bId)
                    ->where('is_default', true)
                    ->exists();

                $op->table('branch_warehouse')->updateOrInsert(
                    ['tenant_id' => $tenantId, 'branch_id' => $bId, 'warehouse_id' => $id],
                    [
                        'is_default' => !$hasDefault,
                        'status' => 'active',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]
                );
            }

            $this->logAudit($tenantId, $actor->id, $id, 'WAREHOUSE_CREATED', "Gudang {$data['name']} ({$code}) ditambahkan.");

            return $id;
        });

        return $this->show($tenantId, $whId, $actor);
    }

    public function update(int $tenantId, int $warehouseId, User $actor, array $data): array
    {
        $op = DB::connection('operational');
        $warehouse = $op->table('warehouses')
            ->where('tenant_id', $tenantId)
            ->where('id', $warehouseId)
            ->whereNull('deleted_at')
            ->first();

        if (!$warehouse) {
            abort(404, 'Gudang tidak ditemukan.');
        }

        $op->transaction(function () use ($op, $tenantId, $warehouseId, $actor, $warehouse, $data) {
            $now = now();
            $updates = ['updated_at' => $now];
            if (array_key_exists('name', $data)) {
                $updates['name'] = trim((string) $data['name']);
            }
            if (array_key_exists('type', $data)) {
                $updates['type'] = $data['type'];
            }
            if (array_key_exists('address', $data)) {
                $updates['address'] = $data['address'];
            }
            if (!empty($data['is_default'])) {
                $op->table('warehouses')->where('tenant_id', $tenantId)->update(['is_default' => false, 'updated_at' => $now]);
                $updates['is_default'] = true;
            }

            $op->table('warehouses')->where('id', $warehouseId)->update($updates);
            $this->logAudit($tenantId, $actor->id, $warehouseId, 'WAREHOUSE_UPDATED', "Gudang {$warehouse->name} diperbarui.");
        });

        return $this->show($tenantId, $warehouseId, $actor);
    }

    public function setStatus(int $tenantId, int $warehouseId, User $actor, string $status): array
    {
        $op = DB::connection('operational');
        $warehouse = $op->table('warehouses')
            ->where('tenant_id', $tenantId)
            ->where('id', $warehouseId)
            ->whereNull('deleted_at')
            ->first();

        if (!$warehouse) {
            abort(404, 'Gudang tidak ditemukan.');
        }

        if ($status === 'inactive') {
            if ((bool) $warehouse->is_default) {
                throw ValidationException::withMessages([
                    'status' => ['Gudang utama tidak dapat dinonaktifkan sebelum menetapkan gudang utama pengganti.'],
                ]);
            }

            $activeCount = (int) $op->table('warehouses')
                ->where('tenant_id', $tenantId)
                ->where('status', 'active')
                ->whereNull('deleted_at')
                ->count();

            if ($activeCount <= 1 && $warehouse->status === 'active') {
                throw ValidationException::withMessages([
                    'status' => ['Minimal harus ada satu gudang aktif pada usaha Anda.'],
                ]);
            }
        }

        $op->table('warehouses')->where('id', $warehouseId)->update([
            'status' => $status,
            'updated_at' => now(),
        ]);

        $this->logAudit($tenantId, $actor->id, $warehouseId, $status === 'active' ? 'WAREHOUSE_ACTIVATED' : 'WAREHOUSE_DEACTIVATED', "Status gudang {$warehouse->name} diubah ke {$status}.");

        return $this->show($tenantId, $warehouseId, $actor);
    }

    public function setDefault(int $tenantId, int $warehouseId, User $actor): array
    {
        $op = DB::connection('operational');
        $warehouse = $op->table('warehouses')
            ->where('tenant_id', $tenantId)
            ->where('id', $warehouseId)
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->first();

        if (!$warehouse) {
            throw ValidationException::withMessages([
                'warehouse_id' => ['Hanya gudang aktif yang dapat dijadikan gudang utama.'],
            ]);
        }

        $hasActiveBranch = $op->table('branch_warehouse as bw')
            ->join('branches as b', 'b.id', '=', 'bw.branch_id')
            ->where('bw.tenant_id', $tenantId)
            ->where('bw.warehouse_id', $warehouseId)
            ->where('bw.status', 'active')
            ->where('b.status', 'active')
            ->whereNull('b.deleted_at')
            ->exists();

        if (!$hasActiveBranch) {
            throw ValidationException::withMessages([
                'warehouse_id' => ['Gudang utama harus terhubung ke minimal satu cabang aktif.'],
            ]);
        }

        $op->transaction(function () use ($op, $tenantId, $warehouseId, $actor, $warehouse) {
            $now = now();
            $op->table('warehouses')->where('tenant_id', $tenantId)->update(['is_default' => false, 'updated_at' => $now]);
            $op->table('warehouses')->where('id', $warehouseId)->update(['is_default' => true, 'updated_at' => $now]);
            $this->logAudit($tenantId, $actor->id, $warehouseId, 'WAREHOUSE_DEFAULT_CHANGED', "Gudang utama diubah ke {$warehouse->name}.");
        });

        return $this->show($tenantId, $warehouseId, $actor);
    }

    /**
     * Sinkronkan daftar cabang yang dilayani oleh gudang ini (Shared Warehouse dari sisi gudang).
     *
     * @param array<int, int> $branchIds
     */
    public function syncBranches(int $tenantId, int $warehouseId, User $actor, array $branchIds): array
    {
        $op = DB::connection('operational');
        $warehouse = $op->table('warehouses')
            ->where('tenant_id', $tenantId)
            ->where('id', $warehouseId)
            ->whereNull('deleted_at')
            ->first();

        if (!$warehouse) {
            abort(404, 'Gudang tidak ditemukan.');
        }

        $uniqueIds = array_values(array_unique(array_map('intval', $branchIds)));
        if (!empty($uniqueIds)) {
            $validCount = $op->table('branches')
                ->where('tenant_id', $tenantId)
                ->whereIn('id', $uniqueIds)
                ->whereNull('deleted_at')
                ->count();
            if ($validCount !== count($uniqueIds)) {
                throw ValidationException::withMessages([
                    'branch_ids' => ['Satu atau lebih cabang tidak ditemukan atau bukan milik usaha ini.'],
                ]);
            }
        }

        $op->transaction(function () use ($op, $tenantId, $warehouseId, $actor, $warehouse, $uniqueIds) {
            $now = now();
            $op->table('branch_warehouse')
                ->where('tenant_id', $tenantId)
                ->where('warehouse_id', $warehouseId)
                ->delete();

            foreach ($uniqueIds as $bId) {
                $hasDefault = $op->table('branch_warehouse')
                    ->where('tenant_id', $tenantId)
                    ->where('branch_id', $bId)
                    ->where('is_default', true)
                    ->exists();

                $op->table('branch_warehouse')->insert([
                    'tenant_id' => $tenantId,
                    'branch_id' => $bId,
                    'warehouse_id' => $warehouseId,
                    'is_default' => !$hasDefault,
                    'status' => 'active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $this->logAudit($tenantId, $actor->id, $warehouseId, 'WAREHOUSE_BRANCHES_SYNCED', "Relasi cabang untuk gudang {$warehouse->name} diperbarui.");
        });

        return $this->show($tenantId, $warehouseId, $actor);
    }

    private function generateWarehouseCode(int $tenantId): string
    {
        $count = DB::connection('operational')->table('warehouses')->where('tenant_id', $tenantId)->count();
        $num = $count + 1;
        do {
            $code = sprintf('WH-%02d', $num);
            $exists = DB::connection('operational')->table('warehouses')
                ->where('tenant_id', $tenantId)
                ->where('code', $code)
                ->exists();
            $num++;
        } while ($exists);

        return $code;
    }

    private function logAudit(int $tenantId, int $userId, int $warehouseId, string $action, string $description): void
    {
        DB::connection('operational')->table('operational_audit_logs')->insert([
            'tenant_id' => $tenantId,
            'branch_id' => null,
            'user_id' => $userId,
            'module' => 'warehouse',
            'action' => $action,
            'severity' => 'info',
            'subject_type' => 'Warehouse',
            'subject_id' => $warehouseId,
            'description' => $description,
            'created_at' => now(),
        ]);
    }
}
