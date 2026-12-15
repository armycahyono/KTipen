<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $connection = 'operational';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'avatar_path',
        'password',
        'role',
        'status',
        'last_login_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function resolveAvatarUrl(string $baseUrl = ''): ?string
    {
        if (!$this->avatar_path) {
            return null;
        }
        if (str_starts_with((string) $this->avatar_path, 'http')) {
            return (string) $this->avatar_path;
        }
        $prefix = rtrim($baseUrl, '/');
        $signedPath = URL::temporarySignedRoute(
            'api.v1.auth.avatar',
            now()->addDays(7),
            ['id' => $this->id, 'v' => substr(md5((string) $this->avatar_path), 0, 8)],
            false
        );

        return $prefix . $signedPath;
    }

    /**
     * Resolusi dinamis Tenant ID aktif dari Header, Token Abilities, atau Keanggotaan Tenant (tanpa fallback ke 1)
     */
    public function resolveActiveTenantId(): ?int
    {
        // Validasi header X-Tenant-ID terhadap keanggotaan tenant aktif sebagai defense-in-depth
        if (request()->header('X-Tenant-ID')) {
            $headerTenantId = (int) request()->header('X-Tenant-ID');
            return ($headerTenantId > 0 && $this->canAccessTenant($headerTenantId))
                ? $headerTenantId
                : null;
        }

        $abilities = $this->currentAccessToken()?->abilities;
        if (is_array($abilities)) {
            foreach ($abilities as $ability) {
                if (str_starts_with($ability, 'tenant:')) {
                    $tokenTenantId = (int) substr($ability, 7);
                    return $tokenTenantId > 0 ? $tokenTenantId : null;
                }
            }
        }

        $tenantId = \Illuminate\Support\Facades\DB::table('tenant_users')
            ->where('user_id', $this->id)
            ->where('membership_status', 'active')
            ->value('tenant_id');

        return $tenantId ? (int) $tenantId : null;
    }

    /**
     * Accessor Tenant ID aktif (tanpa fallback ke tenant 1)
     */
    public function getTenantIdAttribute(): ?int
    {
        return $this->resolveActiveTenantId();
    }

    /**
     * Cache hasil pemeriksaan keanggotaan tenant dalam satu request
     *
     * @var array<int, bool>
     */
    protected array $tenantAccessCache = [];

    /**
     * Cache hasil pemeriksaan akses cabang dalam satu request
     *
     * @var array<string, bool>
     */
    protected array $branchAccessCache = [];

    /**
     * Apakah user berhak beroperasi pada tenant tersebut (dipakai ValidateTenantHeader)
     */
    public function canAccessTenant(int $tenantId): bool
    {
        if ($tenantId <= 0) {
            return false;
        }

        if (strtolower((string) $this->role) === 'super_admin') {
            return true;
        }

        if (array_key_exists($tenantId, $this->tenantAccessCache)) {
            return $this->tenantAccessCache[$tenantId];
        }

        $isMember = \Illuminate\Support\Facades\DB::table('tenant_users')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $this->id)
            ->where('membership_status', 'active')
            ->exists();

        return $this->tenantAccessCache[$tenantId] = $isMember;
    }

    /**
     * Apakah user berhak mengakses cabang tertentu pada tenant aktif.
     * - Branch harus aktif dan (bila $expectedTenantId diberikan) milik tenant tersebut.
     * - super_admin dan owner tenant berhak mengakses seluruh cabang aktif milik tenant.
     * - Pengguna lain hanya berhak mengakses cabang yang terdaftar di user_branch_access
     *   (default-deny: tanpa entri user_branch_access, akses cabang ditolak).
     */
    protected function isTenantOwnerForTenant(int $tenantId): bool
    {
        if (\Illuminate\Support\Facades\DB::connection('platform')->table('tenants')->where('id', $tenantId)->where('owner_user_id', $this->id)->exists()) {
            return true;
        }

        return \Illuminate\Support\Facades\DB::table('user_role_assignments as ura')
            ->join('roles as r', 'r.id', '=', 'ura.role_id')
            ->where('ura.tenant_id', $tenantId)
            ->where('ura.user_id', $this->id)
            ->whereRaw("LOWER(r.name) = 'owner'")
            ->exists();
    }

    public function canAccessBranch(int $branchId, ?int $expectedTenantId = null): bool
    {
        if ($branchId <= 0) {
            return false;
        }

        $cacheKey = $branchId . ':' . ($expectedTenantId ?? 0);
        if (array_key_exists($cacheKey, $this->branchAccessCache)) {
            return $this->branchAccessCache[$cacheKey];
        }

        $branch = \Illuminate\Support\Facades\DB::table('branches')
            ->where('id', $branchId)
            ->where('status', 'active')
            ->first(['id', 'tenant_id']);

        if (!$branch) {
            return $this->branchAccessCache[$cacheKey] = false;
        }

        $branchTenantId = (int) $branch->tenant_id;
        if ($expectedTenantId !== null && $expectedTenantId > 0 && $branchTenantId !== $expectedTenantId) {
            return $this->branchAccessCache[$cacheKey] = false;
        }

        $role = strtolower((string) $this->role);
        if ($role === 'super_admin') {
            return $this->branchAccessCache[$cacheKey] = true;
        }

        if (!$this->canAccessTenant($branchTenantId)) {
            return $this->branchAccessCache[$cacheKey] = false;
        }

        $isOwner = $this->isTenantOwnerForTenant($branchTenantId);

        if ($isOwner) {
            return $this->branchAccessCache[$cacheKey] = true;
        }

        return $this->branchAccessCache[$cacheKey] = \Illuminate\Support\Facades\DB::table('user_branch_access')
            ->where('tenant_id', $branchTenantId)
            ->where('user_id', $this->id)
            ->where('branch_id', $branchId)
            ->exists();
    }

    /**
     * Daftar ID cabang aktif yang boleh diakses user pada tenant tertentu.
     * - Mengembalikan null jika akses tidak dibatasi (super_admin atau owner tenant).
     * - Mengembalikan int[] berisi cabang aktif yang terdaftar di user_branch_access.
     * - Mengembalikan [] jika user tidak memiliki akses ke tenant atau belum memiliki penugasan cabang (default-deny).
     *
     * @return array<int, int>|null
     */
    public function accessibleBranchIds(int $tenantId): ?array
    {
        if ($tenantId <= 0) {
            return [];
        }

        $role = strtolower((string) $this->role);
        if ($role === 'super_admin') {
            return null;
        }

        if (!$this->canAccessTenant($tenantId)) {
            return [];
        }

        $isOwner = $this->isTenantOwnerForTenant($tenantId);

        if ($isOwner) {
            return null;
        }

        $ids = \Illuminate\Support\Facades\DB::table('user_branch_access as uba')
            ->join('branches as b', 'b.id', '=', 'uba.branch_id')
            ->where('uba.tenant_id', $tenantId)
            ->where('uba.user_id', $this->id)
            ->where('b.tenant_id', $tenantId)
            ->where('b.status', 'active')
            ->pluck('uba.branch_id')
            ->map(static fn ($id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->sort()
            ->values()
            ->all();

        return $ids;
    }

    /**
     * Periksa apakah user boleh mengakses gudang tertentu (opsional dalam konteks cabang tertentu).
     * - super_admin dan owner tenant boleh mengelola seluruh gudang aktif milik tenantnya,
     *   namun bila $branchId ditentukan (konteks transaksi cabang), gudang tetap wajib tertaut aktif di branch_warehouse.
     * - Pengguna biasa wajib memenuhi irisan: akses cabang (user_branch_access), akses gudang (user_warehouse_access),
     *   dan mapping aktif cabang-gudang (branch_warehouse). Default-deny.
     */
    public function canAccessWarehouse(int $warehouseId, ?int $branchId = null, ?int $expectedTenantId = null): bool
    {
        if ($warehouseId <= 0) {
            return false;
        }

        $warehouse = \Illuminate\Support\Facades\DB::table('warehouses')
            ->where('id', $warehouseId)
            ->where('status', 'active')
            ->first(['id', 'tenant_id']);

        if (!$warehouse) {
            return false;
        }

        $whTenantId = (int) $warehouse->tenant_id;
        if ($expectedTenantId !== null && $expectedTenantId > 0 && $whTenantId !== $expectedTenantId) {
            return false;
        }

        $role = strtolower((string) $this->role);
        $isSuperAdmin = ($role === 'super_admin');
        if (!$isSuperAdmin && !$this->canAccessTenant($whTenantId)) {
            return false;
        }

        $isOwner = $isSuperAdmin || $this->isTenantOwnerForTenant($whTenantId);

        if ($branchId !== null && $branchId > 0) {
            if (!$this->canAccessBranch($branchId, $whTenantId)) {
                return false;
            }

            $hasBranchMapping = \Illuminate\Support\Facades\DB::table('branch_warehouse as bw')
                ->join('branches as b', 'b.id', '=', 'bw.branch_id')
                ->where('bw.tenant_id', $whTenantId)
                ->where('bw.branch_id', $branchId)
                ->where('bw.warehouse_id', $warehouseId)
                ->where('bw.status', 'active')
                ->where('b.tenant_id', $whTenantId)
                ->where('b.status', 'active')
                ->exists();

            if (!$hasBranchMapping) {
                return false;
            }

            if ($isOwner) {
                return true;
            }

            return \Illuminate\Support\Facades\DB::table('user_warehouse_access')
                ->where('tenant_id', $whTenantId)
                ->where('user_id', $this->id)
                ->where('warehouse_id', $warehouseId)
                ->exists();
        }

        if ($isOwner) {
            return true;
        }

        $hasWarehouseAccess = \Illuminate\Support\Facades\DB::table('user_warehouse_access')
            ->where('tenant_id', $whTenantId)
            ->where('user_id', $this->id)
            ->where('warehouse_id', $warehouseId)
            ->exists();

        if (!$hasWarehouseAccess) {
            return false;
        }

        return \Illuminate\Support\Facades\DB::table('branch_warehouse as bw')
            ->join('branches as b', 'b.id', '=', 'bw.branch_id')
            ->join('user_branch_access as uba', function ($join) {
                $join->on('uba.branch_id', '=', 'bw.branch_id')
                    ->on('uba.tenant_id', '=', 'bw.tenant_id');
            })
            ->where('bw.tenant_id', $whTenantId)
            ->where('bw.warehouse_id', $warehouseId)
            ->where('bw.status', 'active')
            ->where('b.tenant_id', $whTenantId)
            ->where('b.status', 'active')
            ->where('uba.user_id', $this->id)
            ->exists();
    }

    /**
     * Daftar ID gudang aktif yang boleh diakses user pada tenant (dan cabang opsional).
     * - Mengembalikan null jika akses tidak dibatasi (super_admin atau owner saat $branchId null).
     * - Mengembalikan int[] berisi gudang aktif yang diizinkan.
     * - Mengembalikan [] jika user tidak memiliki akses (default-deny).
     *
     * @return array<int, int>|null
     */
    public function accessibleWarehouseIds(int $tenantId, ?int $branchId = null): ?array
    {
        if ($tenantId <= 0) {
            return [];
        }

        $role = strtolower((string) $this->role);
        $isSuperAdmin = ($role === 'super_admin');

        if (!$isSuperAdmin && !$this->canAccessTenant($tenantId)) {
            return [];
        }

        $isOwner = $isSuperAdmin
            || $role === 'owner'
            || \Illuminate\Support\Facades\DB::connection('platform')->table('tenants')
                ->where('id', $tenantId)
                ->where('owner_user_id', $this->id)
                ->exists();

        if ($isOwner) {
            if ($branchId === null || $branchId <= 0) {
                return null;
            }

            return \Illuminate\Support\Facades\DB::table('branch_warehouse as bw')
                ->join('warehouses as w', 'w.id', '=', 'bw.warehouse_id')
                ->join('branches as b', 'b.id', '=', 'bw.branch_id')
                ->where('bw.tenant_id', $tenantId)
                ->where('bw.branch_id', $branchId)
                ->where('bw.status', 'active')
                ->where('w.tenant_id', $tenantId)
                ->where('w.status', 'active')
                ->where('b.tenant_id', $tenantId)
                ->where('b.status', 'active')
                ->pluck('w.id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->sort()
                ->values()
                ->all();
        }

        $allowedBranchIds = ($branchId !== null && $branchId > 0)
            ? ($this->canAccessBranch($branchId, $tenantId) ? [$branchId] : [])
            : ($this->accessibleBranchIds($tenantId) ?? []);

        if (empty($allowedBranchIds)) {
            return [];
        }

        return \Illuminate\Support\Facades\DB::table('user_warehouse_access as uwa')
            ->join('warehouses as w', 'w.id', '=', 'uwa.warehouse_id')
            ->join('branch_warehouse as bw', function ($join) {
                $join->on('bw.warehouse_id', '=', 'uwa.warehouse_id')
                    ->on('bw.tenant_id', '=', 'uwa.tenant_id');
            })
            ->join('branches as b', 'b.id', '=', 'bw.branch_id')
            ->where('uwa.tenant_id', $tenantId)
            ->where('uwa.user_id', $this->id)
            ->where('w.tenant_id', $tenantId)
            ->where('w.status', 'active')
            ->where('bw.status', 'active')
            ->whereIn('bw.branch_id', $allowedBranchIds)
            ->where('b.tenant_id', $tenantId)
            ->where('b.status', 'active')
            ->pluck('w.id')
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * Resolusi dinamis Branch ID aktif dari Header, Token Abilities, atau Akses Cabang Tenant (tanpa fallback ke 1)
     */
    public function resolveActiveBranchId(): ?int
    {
        // Header X-Branch-ID sudah divalidasi middleware ValidateTenantHeader (milik tenant aktif)
        if (request()->header('X-Branch-ID')) {
            $headerBranchId = (int) request()->header('X-Branch-ID');
            return $headerBranchId > 0 ? $headerBranchId : null;
        }

        $abilities = $this->currentAccessToken()?->abilities;
        if (is_array($abilities)) {
            foreach ($abilities as $ability) {
                if (str_starts_with($ability, 'branch:')) {
                    $tokenBranchId = (int) substr($ability, 7);
                    return $tokenBranchId > 0 ? $tokenBranchId : null;
                }
            }
        }

        $activeTenantId = $this->resolveActiveTenantId();
        $branchQuery = \Illuminate\Support\Facades\DB::table('user_branch_access')
            ->where('user_id', $this->id);

        if ($activeTenantId) {
            $branchQuery->where('tenant_id', $activeTenantId);
        }

        $branchId = $branchQuery->value('branch_id');
        if ($branchId) {
            return (int) $branchId;
        }

        if ($activeTenantId) {
            $mainBranchId = \Illuminate\Support\Facades\DB::table('branches')
                ->where('tenant_id', $activeTenantId)
                ->where('status', 'active')
                ->orderByDesc('is_main_branch')
                ->orderBy('id')
                ->value('id');

            if ($mainBranchId && $this->canAccessBranch((int) $mainBranchId, $activeTenantId)) {
                return (int) $mainBranchId;
            }
        }

        return null;
    }

    /**
     * Accessor Branch ID aktif (tanpa fallback ke branch 1)
     */
    public function getBranchIdAttribute(): ?int
    {
        return $this->resolveActiveBranchId();
    }
}
