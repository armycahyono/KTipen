<?php

namespace App\Modules\Employee\Application\Services;

use App\Core\Support\PhoneNumber;
use App\Models\User;
use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class EmployeeService
{
    public const VALID_ROLES = ['owner', 'admin', 'supervisor', 'cashier'];

    public function __construct(
        protected TenantEntitlementService $entitlementService
    ) {}

    public function list(int $tenantId, ?string $search = null, ?string $status = null, ?string $role = null): Collection
    {
        $op = DB::connection('operational');
        $query = $op->table('tenant_users as tu')
            ->join('users as u', 'u.id', '=', 'tu.user_id')
            ->where('tu.tenant_id', $tenantId)
            ->whereNull('u.deleted_at')
            ->select(
                'u.id',
                'u.name',
                'u.email',
                'u.phone',
                'u.status as account_status',
                'u.last_login_at',
                'tu.role',
                'tu.membership_status',
                'tu.joined_at'
            );

        if ($status !== null && trim($status) !== '') {
            $query->where('tu.membership_status', strtolower(trim($status)));
        }
        if ($role !== null && trim($role) !== '') {
            $query->where('tu.role', strtolower(trim($role)));
        }
        if ($search !== null && trim($search) !== '') {
            $term = '%' . trim($search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('u.name', 'like', $term)
                    ->orWhere('u.email', 'like', $term)
                    ->orWhere('u.phone', 'like', $term);
            });
        }

        $rows = $query->orderBy('u.name')->get();
        if ($rows->isEmpty()) {
            return collect();
        }

        $userIds = $rows->pluck('id')->all();

        $branchAccess = $op->table('user_branch_access as uba')
            ->join('branches as b', 'b.id', '=', 'uba.branch_id')
            ->where('uba.tenant_id', $tenantId)
            ->whereIn('uba.user_id', $userIds)
            ->whereNull('b.deleted_at')
            ->select('uba.user_id', 'b.id', 'b.code', 'b.name', 'b.status')
            ->get()
            ->groupBy('user_id');

        $warehouseAccess = $op->table('user_warehouse_access as uwa')
            ->join('warehouses as w', 'w.id', '=', 'uwa.warehouse_id')
            ->where('uwa.tenant_id', $tenantId)
            ->whereIn('uwa.user_id', $userIds)
            ->whereNull('w.deleted_at')
            ->select('uwa.user_id', 'w.id', 'w.code', 'w.name', 'w.type', 'w.status')
            ->get()
            ->groupBy('user_id');

        return $rows->map(function ($r) use ($branchAccess, $warehouseAccess) {
            return [
                'id' => (int) $r->id,
                'name' => $r->name,
                'email' => $r->email,
                'phone' => $r->phone,
                'role' => $r->role,
                'membership_status' => $r->membership_status,
                'account_status' => $r->account_status,
                'joined_at' => $r->joined_at,
                'last_login_at' => $r->last_login_at,
                'branches' => $branchAccess->get($r->id, collect())->map(fn ($b) => [
                    'id' => (int) $b->id,
                    'code' => $b->code,
                    'name' => $b->name,
                    'status' => $b->status,
                ])->values()->all(),
                'warehouses' => $warehouseAccess->get($r->id, collect())->map(fn ($w) => [
                    'id' => (int) $w->id,
                    'code' => $w->code,
                    'name' => $w->name,
                    'type' => $w->type,
                    'status' => $w->status,
                ])->values()->all(),
            ];
        });
    }

    public function show(int $tenantId, int $userId): array
    {
        $op = DB::connection('operational');
        $row = $op->table('tenant_users as tu')
            ->join('users as u', 'u.id', '=', 'tu.user_id')
            ->where('tu.tenant_id', $tenantId)
            ->where('tu.user_id', $userId)
            ->whereNull('u.deleted_at')
            ->select(
                'u.id',
                'u.name',
                'u.email',
                'u.phone',
                'u.status as account_status',
                'u.last_login_at',
                'tu.role',
                'tu.membership_status',
                'tu.joined_at'
            )
            ->first();

        if (!$row) {
            abort(404, 'Karyawan tidak ditemukan pada usaha ini.');
        }

        $branches = $op->table('user_branch_access as uba')
            ->join('branches as b', 'b.id', '=', 'uba.branch_id')
            ->where('uba.tenant_id', $tenantId)
            ->where('uba.user_id', $userId)
            ->whereNull('b.deleted_at')
            ->select('b.id', 'b.code', 'b.name', 'b.status')
            ->orderBy('b.name')
            ->get();

        $warehouses = $op->table('user_warehouse_access as uwa')
            ->join('warehouses as w', 'w.id', '=', 'uwa.warehouse_id')
            ->where('uwa.tenant_id', $tenantId)
            ->where('uwa.user_id', $userId)
            ->whereNull('w.deleted_at')
            ->select('w.id', 'w.code', 'w.name', 'w.type', 'w.status')
            ->orderBy('w.name')
            ->get();

        $permissions = $this->resolveRolePermissionCodes($tenantId, (string) $row->role);

        return [
            'id' => (int) $row->id,
            'name' => $row->name,
            'email' => $row->email,
            'phone' => $row->phone,
            'role' => $row->role,
            'membership_status' => $row->membership_status,
            'account_status' => $row->account_status,
            'joined_at' => $row->joined_at,
            'last_login_at' => $row->last_login_at,
            'permissions' => $permissions,
            'branches' => $branches,
            'warehouses' => $warehouses,
        ];
    }

    public function create(int $tenantId, User $actor, array $data): array
    {
        return \App\Core\Database\OperationalLock::run("ktipen_cap_{$tenantId}_users", function () use ($tenantId, $actor, $data) {
            // Validasi kapasitas karyawan berdasarkan paket langganan (dinamis & concurrency-safe)
            if ($quotaErr = $this->entitlementService->checkQuota($tenantId, 'users')) {
                throw ValidationException::withMessages(['capacity' => [$quotaErr]]);
            }

            return $this->createInternal($tenantId, $actor, $data);
        });
    }

    private function createInternal(int $tenantId, User $actor, array $data): array
    {

        $role = strtolower(trim((string) ($data['role'] ?? 'cashier')));
        if (!in_array($role, self::VALID_ROLES, true)) {
            throw ValidationException::withMessages(['role' => ['Role karyawan tidak valid.']]);
        }

        if ($role === 'owner' && !$this->isActorOwner($tenantId, $actor)) {
            throw new AccessDeniedHttpException('Hanya Owner yang dapat menambahkan pengguna dengan role Owner.');
        }

        $email = strtolower(trim((string) $data['email']));
        $phone = !empty($data['phone']) ? PhoneNumber::normalize((string) $data['phone']) : null;
        $branchIds = isset($data['branch_ids']) && is_array($data['branch_ids'])
            ? array_values(array_unique(array_map('intval', $data['branch_ids'])))
            : [];
        $warehouseIds = isset($data['warehouse_ids']) && is_array($data['warehouse_ids'])
            ? array_values(array_unique(array_map('intval', $data['warehouse_ids'])))
            : [];

        $this->assertBranchesBelongToTenant($tenantId, $branchIds);
        $this->assertWarehousesBelongToTenant($tenantId, $warehouseIds);

        $op = DB::connection('operational');
        $existingUser = User::on('operational')->where('email', $email)->whereNull('deleted_at')->first();
        if ($existingUser) {
            $alreadyMember = $op->table('tenant_users')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $existingUser->id)
                ->exists();
            if ($alreadyMember) {
                throw ValidationException::withMessages([
                    'email' => ['Pengguna dengan email ini sudah terdaftar sebagai karyawan usaha ini.'],
                ]);
            }
        }

        $createdUserId = $op->transaction(function () use ($op, $tenantId, $actor, $existingUser, $email, $phone, $role, $data, $branchIds, $warehouseIds) {
            $now = now();

            if ($existingUser) {
                $user = $existingUser;
            } else {
                $user = User::on('operational')->create([
                    'name' => trim((string) $data['name']),
                    'email' => $email,
                    'phone' => $phone,
                    'password' => Hash::make((string) $data['password']),
                    'role' => $role,
                    'status' => 'active',
                ]);
            }

            $op->table('tenant_users')->insert([
                'tenant_id' => $tenantId,
                'user_id' => $user->id,
                'role' => $role,
                'membership_status' => 'active',
                'joined_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $this->assignRoleRecord($op, $tenantId, $user->id, $role, $now);

            foreach ($branchIds as $bId) {
                $op->table('user_branch_access')->insert([
                    'tenant_id' => $tenantId,
                    'user_id' => $user->id,
                    'branch_id' => $bId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            foreach ($warehouseIds as $wId) {
                $op->table('user_warehouse_access')->insert([
                    'tenant_id' => $tenantId,
                    'user_id' => $user->id,
                    'warehouse_id' => $wId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $this->logAudit($tenantId, $actor->id, $user->id, 'EMPLOYEE_CREATED', "Karyawan {$user->name} ({$role}) ditambahkan.");

            return (int) $user->id;
        });

        return $this->show($tenantId, $createdUserId);
    }

    public function update(int $tenantId, int $userId, User $actor, array $data): array
    {
        $op = DB::connection('operational');
        $membership = $op->table('tenant_users')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->first();

        if (!$membership) {
            abort(404, 'Karyawan tidak ditemukan pada usaha ini.');
        }

        $targetIsOwner = strtolower((string) $membership->role) === 'owner';
        $actorIsOwner = $this->isActorOwner($tenantId, $actor);

        if ($targetIsOwner && !$actorIsOwner) {
            throw new AccessDeniedHttpException('Hanya Owner yang dapat mengubah data akun Owner.');
        }

        if (isset($data['role'])) {
            $newRole = strtolower(trim((string) $data['role']));
            if (!in_array($newRole, self::VALID_ROLES, true)) {
                throw ValidationException::withMessages(['role' => ['Role tidak valid.']]);
            }
            if ($newRole === 'owner' && !$actorIsOwner) {
                throw new AccessDeniedHttpException('Hanya Owner yang dapat menetapkan role Owner.');
            }
            if ($userId === (int) $actor->id && $newRole !== strtolower((string) $membership->role)) {
                throw new AccessDeniedHttpException('Anda tidak dapat mengubah role akun Anda sendiri.');
            }
        }

        $op->transaction(function () use ($op, $tenantId, $userId, $actor, $data) {
            $now = now();
            $userUpdates = ['updated_at' => $now];
            if (array_key_exists('name', $data)) {
                $userUpdates['name'] = trim((string) $data['name']);
            }
            if (array_key_exists('phone', $data)) {
                $userUpdates['phone'] = !empty($data['phone']) ? PhoneNumber::normalize((string) $data['phone']) : null;
            }
            if (count($userUpdates) > 1) {
                $op->table('users')->where('id', $userId)->update($userUpdates);
            }

            if (isset($data['role'])) {
                $newRole = strtolower(trim((string) $data['role']));
                $op->table('tenant_users')
                    ->where('tenant_id', $tenantId)
                    ->where('user_id', $userId)
                    ->update(['role' => $newRole, 'updated_at' => $now]);
                $this->assignRoleRecord($op, $tenantId, $userId, $newRole, $now);
            }

            $this->logAudit($tenantId, $actor->id, $userId, 'EMPLOYEE_UPDATED', "Data karyawan #{$userId} diperbarui.");
        });

        return $this->show($tenantId, $userId);
    }

    public function resetPassword(int $tenantId, int $userId, User $actor, string $newPassword): void
    {
        $op = DB::connection('operational');
        $membership = $op->table('tenant_users')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->first();

        if (!$membership) {
            abort(404, 'Karyawan tidak ditemukan pada usaha ini.');
        }

        if (strtolower((string) $membership->role) === 'owner' && !$this->isActorOwner($tenantId, $actor)) {
            throw new AccessDeniedHttpException('Hanya Owner yang dapat mereset kata sandi akun Owner.');
        }

        $op->transaction(function () use ($tenantId, $userId, $actor, $newPassword) {
            $user = User::on('operational')->findOrFail($userId);
            $user->password = Hash::make($newPassword);
            $user->save();
            // Cabut seluruh token aktif setelah reset password agar token lama tidak dapat digunakan
            $user->tokens()->delete();

            $this->logAudit($tenantId, $actor->id, $userId, 'EMPLOYEE_PASSWORD_RESET', "Kata sandi karyawan #{$userId} direset dan seluruh token aktif dicabut.");
        });
    }

    public function showRole(int $tenantId, int $roleId): array
    {
        $op = DB::connection('operational');
        $role = $op->table('roles')
            ->where('id', $roleId)
            ->where(function ($q) use ($tenantId) {
                $q->whereNull('tenant_id')->orWhere('tenant_id', $tenantId);
            })
            ->first();

        if (!$role) {
            abort(404, 'Role tidak ditemukan.');
        }

        return [
            'id' => (int) $role->id,
            'name' => $role->name,
            'display_name' => $role->display_name,
            'description' => $role->description,
            'is_system' => (bool) $role->is_system,
            'permissions' => $this->resolveRolePermissionCodes($tenantId, (string) $role->name),
        ];
    }

    public function syncTenantRolePermissionsById(int $tenantId, int $roleId, User $actor, array $permissionCodes): array
    {
        $role = $this->showRole($tenantId, $roleId);

        return $this->syncTenantRolePermissions($tenantId, $role['name'], $actor, $permissionCodes);
    }

    public function setStatus(int $tenantId, int $userId, User $actor, string $status): array
    {
        $op = DB::connection('operational');
        $membership = $op->table('tenant_users')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->first();

        if (!$membership) {
            abort(404, 'Karyawan tidak ditemukan pada usaha ini.');
        }

        if ($status === 'inactive' && $userId === (int) $actor->id) {
            throw ValidationException::withMessages([
                'status' => ['Anda tidak dapat menonaktifkan akun Anda sendiri.'],
            ]);
        }

        if (strtolower((string) $membership->role) === 'owner' && !$this->isActorOwner($tenantId, $actor)) {
            throw new AccessDeniedHttpException('Hanya Owner yang dapat mengubah status akun Owner.');
        }

        $op->transaction(function () use ($op, $tenantId, $userId, $actor, $status) {
            $op->table('tenant_users')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $userId)
                ->update(['membership_status' => $status, 'updated_at' => now()]);

            if ($status === 'inactive') {
                // Cabut token aktif agar karyawan nonaktif langsung kehilangan akses
                $user = User::on('operational')->find($userId);
                $user?->tokens()->delete();
            }

            $this->logAudit(
                $tenantId,
                $actor->id,
                $userId,
                $status === 'active' ? 'EMPLOYEE_ACTIVATED' : 'EMPLOYEE_DEACTIVATED',
                "Status keanggotaan karyawan #{$userId} diubah ke {$status}."
            );
        });

        return $this->show($tenantId, $userId);
    }

    /**
     * Sinkronisasi hak akses cabang karyawan (default-deny).
     *
     * @param array<int, int> $branchIds
     */
    public function syncBranchAccess(int $tenantId, int $userId, User $actor, array $branchIds): array
    {
        $op = DB::connection('operational');
        $exists = $op->table('tenant_users')->where('tenant_id', $tenantId)->where('user_id', $userId)->exists();
        if (!$exists) {
            abort(404, 'Karyawan tidak ditemukan pada usaha ini.');
        }

        $uniqueIds = array_values(array_unique(array_map('intval', $branchIds)));
        $this->assertBranchesBelongToTenant($tenantId, $uniqueIds);

        $op->transaction(function () use ($op, $tenantId, $userId, $actor, $uniqueIds) {
            $now = now();
            $op->table('user_branch_access')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $userId)
                ->delete();

            foreach ($uniqueIds as $bId) {
                $op->table('user_branch_access')->insert([
                    'tenant_id' => $tenantId,
                    'user_id' => $userId,
                    'branch_id' => $bId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $this->logAudit($tenantId, $actor->id, $userId, 'EMPLOYEE_BRANCH_ACCESS_UPDATED', "Hak akses cabang karyawan #{$userId} diperbarui.");
        });

        return $this->show($tenantId, $userId);
    }

    /**
     * Sinkronisasi hak akses gudang karyawan (default-deny).
     *
     * @param array<int, int> $warehouseIds
     */
    public function syncWarehouseAccess(int $tenantId, int $userId, User $actor, array $warehouseIds): array
    {
        $op = DB::connection('operational');
        $exists = $op->table('tenant_users')->where('tenant_id', $tenantId)->where('user_id', $userId)->exists();
        if (!$exists) {
            abort(404, 'Karyawan tidak ditemukan pada usaha ini.');
        }

        $uniqueIds = array_values(array_unique(array_map('intval', $warehouseIds)));
        $this->assertWarehousesBelongToTenant($tenantId, $uniqueIds);

        $op->transaction(function () use ($op, $tenantId, $userId, $actor, $uniqueIds) {
            $now = now();
            $op->table('user_warehouse_access')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $userId)
                ->delete();

            foreach ($uniqueIds as $wId) {
                $op->table('user_warehouse_access')->insert([
                    'tenant_id' => $tenantId,
                    'user_id' => $userId,
                    'warehouse_id' => $wId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $this->logAudit($tenantId, $actor->id, $userId, 'EMPLOYEE_WAREHOUSE_ACCESS_UPDATED', "Hak akses gudang karyawan #{$userId} diperbarui.");
        });

        return $this->show($tenantId, $userId);
    }

    public function listRoles(int $tenantId): Collection
    {
        $op = DB::connection('operational');
        $systemRoles = $op->table('roles')->whereNull('tenant_id')->orderBy('id')->get();
        $tenantRoles = $op->table('roles')->where('tenant_id', $tenantId)->get()->keyBy('name');

        return $systemRoles->map(function ($sysRole) use ($tenantId, $tenantRoles) {
            $effective = $tenantRoles->get($sysRole->name) ?? $sysRole;

            return [
                'id' => (int) $effective->id,
                'name' => $effective->name,
                'display_name' => $effective->display_name,
                'description' => $effective->description,
                'is_customized' => $tenantRoles->has($sysRole->name),
                'permissions' => $this->resolveRolePermissionCodes($tenantId, (string) $effective->name),
            ];
        });
    }

    public function listPermissions(): Collection
    {
        return DB::connection('operational')->table('permissions')
            ->orderBy('module')
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'module', 'description']);
    }

    /**
     * Kustomisasi permission role khusus untuk tenant ini (tidak mengubah template sistem tenant lain).
     *
     * @param array<int, string> $permissionCodes
     */
    public function syncTenantRolePermissions(int $tenantId, string $roleName, User $actor, array $permissionCodes): array
    {
        $normalizedRole = strtolower(trim($roleName));
        if (!in_array($normalizedRole, ['admin', 'supervisor', 'cashier'], true)) {
            throw ValidationException::withMessages([
                'role' => ['Permission hanya dapat dikustomisasi untuk role admin, supervisor, atau cashier.'],
            ]);
        }

        $op = DB::connection('operational');
        $permRows = $op->table('permissions')->whereIn('code', $permissionCodes)->pluck('id', 'code');
        if ($permRows->count() !== count(array_unique($permissionCodes))) {
            throw ValidationException::withMessages([
                'permissions' => ['Satu atau lebih kode permission tidak valid.'],
            ]);
        }

        $op->transaction(function () use ($op, $tenantId, $normalizedRole, $actor, $permRows) {
            $now = now();
            $tenantRole = $op->table('roles')
                ->where('tenant_id', $tenantId)
                ->where('name', $normalizedRole)
                ->first();

            if (!$tenantRole) {
                $sysRole = $op->table('roles')->whereNull('tenant_id')->where('name', $normalizedRole)->first();
                $roleId = $op->table('roles')->insertGetId([
                    'tenant_id' => $tenantId,
                    'name' => $normalizedRole,
                    'display_name' => $sysRole->display_name ?? ucfirst($normalizedRole),
                    'description' => $sysRole->description ?? null,
                    'is_system' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $roleId = (int) $tenantRole->id;
            }

            $op->table('role_permissions')->where('role_id', $roleId)->delete();
            foreach ($permRows as $permId) {
                $op->table('role_permissions')->insert([
                    'role_id' => $roleId,
                    'permission_id' => (int) $permId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            // Arahkan seluruh user_role_assignments milik tenant ini pada role tersebut ke role_id khusus tenant
            $sysRoleId = $op->table('roles')->whereNull('tenant_id')->where('name', $normalizedRole)->value('id');
            if ($sysRoleId && (int) $sysRoleId !== $roleId) {
                $op->table('user_role_assignments')
                    ->where('tenant_id', $tenantId)
                    ->where('role_id', (int) $sysRoleId)
                    ->update(['role_id' => $roleId, 'updated_at' => $now]);
            }

            $this->logAudit($tenantId, $actor->id, $roleId, 'ROLE_PERMISSIONS_UPDATED', "Permission role {$normalizedRole} diperbarui.");
        });

        return [
            'role' => $normalizedRole,
            'permissions' => $this->resolveRolePermissionCodes($tenantId, $normalizedRole),
        ];
    }

    private function resolveRolePermissionCodes(int $tenantId, string $roleName): array
    {
        $op = DB::connection('operational');
        $roleId = $op->table('roles')
            ->where('tenant_id', $tenantId)
            ->where('name', $roleName)
            ->value('id');

        if (!$roleId) {
            $roleId = $op->table('roles')
                ->whereNull('tenant_id')
                ->where('name', $roleName)
                ->value('id');
        }

        if (!$roleId) {
            return [];
        }

        return $op->table('role_permissions as rp')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('rp.role_id', $roleId)
            ->orderBy('p.code')
            ->pluck('p.code')
            ->all();
    }

    private function assignRoleRecord($op, int $tenantId, int $userId, string $roleName, $now): void
    {
        $roleId = $op->table('roles')
            ->where('tenant_id', $tenantId)
            ->where('name', $roleName)
            ->value('id')
            ?? $op->table('roles')->whereNull('tenant_id')->where('name', $roleName)->value('id');

        if (!$roleId) {
            return;
        }

        $op->table('user_role_assignments')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->delete();

        $op->table('user_role_assignments')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'role_id' => (int) $roleId,
            'branch_id' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function isActorOwner(int $tenantId, User $actor): bool
    {
        $isTenantOwner = DB::connection('platform')->table('tenants')
            ->where('id', $tenantId)
            ->where('owner_user_id', $actor->id)
            ->exists();

        if ($isTenantOwner) {
            return true;
        }

        $role = DB::connection('operational')->table('tenant_users')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $actor->id)
            ->where('membership_status', 'active')
            ->value('role');

        return strtolower((string) $role) === 'owner';
    }

    private function assertBranchesBelongToTenant(int $tenantId, array $branchIds): void
    {
        if (empty($branchIds)) {
            return;
        }

        $count = DB::connection('operational')->table('branches')
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $branchIds)
            ->whereNull('deleted_at')
            ->count();

        if ($count !== count($branchIds)) {
            throw ValidationException::withMessages([
                'branch_ids' => ['Satu atau lebih cabang tidak ditemukan atau bukan milik usaha ini.'],
            ]);
        }
    }

    private function assertWarehousesBelongToTenant(int $tenantId, array $warehouseIds): void
    {
        if (empty($warehouseIds)) {
            return;
        }

        $count = DB::connection('operational')->table('warehouses')
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $warehouseIds)
            ->whereNull('deleted_at')
            ->count();

        if ($count !== count($warehouseIds)) {
            throw ValidationException::withMessages([
                'warehouse_ids' => ['Satu atau lebih gudang tidak ditemukan atau bukan milik usaha ini.'],
            ]);
        }
    }

    private function logAudit(int $tenantId, int $actorId, int $subjectId, string $action, string $description): void
    {
        DB::connection('operational')->table('operational_audit_logs')->insert([
            'tenant_id' => $tenantId,
            'branch_id' => null,
            'user_id' => $actorId,
            'module' => 'employee',
            'action' => $action,
            'severity' => str_contains($action, 'DEACTIVATED') ? 'important' : 'info',
            'subject_type' => 'User',
            'subject_id' => $subjectId,
            'description' => $description,
            'created_at' => now(),
        ]);
    }
}
