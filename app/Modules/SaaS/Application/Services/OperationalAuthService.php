<?php

namespace App\Modules\SaaS\Application\Services;

use App\Models\User;
use App\Modules\SaaS\Domain\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OperationalAuthService
{
    public function __construct(
        protected SubscriptionService $subscriptionService
    ) {}

    public function login(
        string $email,
        string $password,
        ?int $requestedTenantId = null,
        ?int $requestedBranchId = null,
        string $deviceName = 'ktipen-web'
    ): array {
        $normalizedEmail = strtolower(trim($email));
        /** @var User|null $user */
        $user = User::on('operational')
            ->where('email', $normalizedEmail)
            ->whereNull('deleted_at')
            ->first();

        if (!$user || !Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Email atau kata sandi tidak sesuai.'],
            ]);
        }

        if (strtolower((string) $user->status) !== 'active') {
            throw ValidationException::withMessages([
                'email' => ['Akun pengguna Anda sedang tidak aktif atau ditangguhkan.'],
            ]);
        }

        $tenants = $this->getAccessibleTenants($user);
        if (empty($tenants)) {
            throw ValidationException::withMessages([
                'email' => ['Akun Anda belum terhubung dengan usaha aktif mana pun.'],
            ]);
        }

        $activeTenant = $this->selectTenant($tenants, $requestedTenantId);
        $tenantId = (int) $activeTenant['id'];

        $branches = $this->getAccessibleBranches($user, $tenantId);
        $activeBranch = $this->selectBranch($branches, $requestedBranchId);

        $user->last_login_at = now();
        $user->save();

        $role = $activeTenant['role'] ?? $user->role;
        $abilities = array_values(array_filter([
            "tenant:{$tenantId}",
            $activeBranch ? "branch:{$activeBranch['id']}" : null,
            "role:{$role}",
        ]));

        $token = $user->createToken($deviceName, $abilities)->plainTextToken;

        return [
            'token' => $token,
            'token_type' => 'Bearer',
            'guard' => 'sanctum',
            'abilities' => $abilities,
            'user' => $this->formatUser($user),
            'active_tenant' => $activeTenant,
            'active_branch' => $activeBranch,
            'tenants' => $tenants,
            'branches' => $branches,
            'subscription' => $this->subscriptionService->getTenantSubscriptionSummary($tenantId),
        ];
    }

    public function getContextPayload(User $user, ?int $requestedTenantId = null, ?int $requestedBranchId = null): array
    {
        $tenants = $this->getAccessibleTenants($user);
        $activeTenant = !empty($tenants) ? $this->selectTenant($tenants, $requestedTenantId ?? $user->resolveActiveTenantId()) : null;
        $branches = $activeTenant ? $this->getAccessibleBranches($user, (int) $activeTenant['id']) : [];
        $activeBranch = !empty($branches) ? $this->selectBranch($branches, $requestedBranchId) : null;

        return [
            'user' => $this->formatUser($user),
            'active_tenant' => $activeTenant,
            'active_branch' => $activeBranch,
            'tenants' => $tenants,
            'branches' => $branches,
            'subscription' => $activeTenant
                ? $this->subscriptionService->getTenantSubscriptionSummary((int) $activeTenant['id'])
                : null,
        ];
    }

    public function switchContext(User $user, int $tenantId, ?int $branchId = null): array
    {
        if (!$user->canAccessTenant($tenantId)) {
            throw ValidationException::withMessages([
                'tenant_id' => ['Anda tidak memiliki akses ke tenant yang dipilih.'],
            ]);
        }

        $tenant = Tenant::on('platform')->where('id', $tenantId)->whereNull('deleted_at')->first();
        if (!$tenant || $tenant->status !== 'active') {
            throw ValidationException::withMessages([
                'tenant_id' => ['Tenant tidak aktif atau sedang ditangguhkan.'],
            ]);
        }

        if ($branchId !== null && !$user->canAccessBranch($branchId, $tenantId)) {
            throw ValidationException::withMessages([
                'branch_id' => ['Anda tidak memiliki izin akses ke cabang yang dipilih.'],
            ]);
        }

        return $this->getContextPayload($user, $tenantId, $branchId);
    }

    public function logout(User $user, bool $revokeAll = false): void
    {
        if ($revokeAll) {
            $user->tokens()->delete();
        } elseif ($user->currentAccessToken()) {
            $user->currentAccessToken()->delete();
        }
    }

    public function createPasswordResetToken(string $email): ?string
    {
        $normalizedEmail = strtolower(trim($email));
        $user = User::on('operational')
            ->where('email', $normalizedEmail)
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->first();

        if (!$user) {
            return null;
        }

        $plainToken = Str::random(64);
        DB::connection('operational')->table('password_reset_tokens')->updateOrInsert(
            ['email' => $normalizedEmail],
            [
                'token' => Hash::make($plainToken),
                'created_at' => now(),
            ]
        );

        return $plainToken;
    }

    public function resetPassword(string $email, string $token, string $newPassword): void
    {
        $normalizedEmail = strtolower(trim($email));
        $record = DB::connection('operational')->table('password_reset_tokens')
            ->where('email', $normalizedEmail)
            ->first();

        if (!$record || !Hash::check($token, (string) $record->token)) {
            throw ValidationException::withMessages([
                'token' => ['Token reset kata sandi tidak valid atau sudah digunakan.'],
            ]);
        }

        if ($record->created_at && now()->diffInMinutes($record->created_at) > 60) {
            throw ValidationException::withMessages([
                'token' => ['Token reset kata sandi telah kedaluwarsa.'],
            ]);
        }

        /** @var User|null $user */
        $user = User::on('operational')
            ->where('email', $normalizedEmail)
            ->whereNull('deleted_at')
            ->first();

        if (!$user) {
            throw ValidationException::withMessages([
                'email' => ['Akun pengguna tidak ditemukan.'],
            ]);
        }

        $user->password = $newPassword;
        $user->save();
        $user->tokens()->delete();

        DB::connection('operational')->table('password_reset_tokens')
            ->where('email', $normalizedEmail)
            ->delete();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAccessibleTenants(User $user): array
    {
        $memberships = DB::connection('operational')->table('tenant_users')
            ->where('user_id', $user->id)
            ->where('membership_status', 'active')
            ->get(['tenant_id', 'role']);

        if ($memberships->isEmpty()) {
            return [];
        }

        $roleMap = $memberships->pluck('role', 'tenant_id');
        $tenantIds = $memberships->pluck('tenant_id')->map(fn ($id) => (int) $id)->unique()->values()->all();

        $tenants = Tenant::on('platform')
            ->whereIn('id', $tenantIds)
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->orderBy('name')
            ->get();

        return $tenants->map(fn (Tenant $t) => [
            'id' => (int) $t->id,
            'tenant_code' => $t->tenant_code,
            'name' => $t->name,
            'slug' => $t->slug,
            'status' => $t->status,
            'currency' => $t->currency,
            'timezone' => $t->timezone,
            'role' => (string) ($roleMap[$t->id] ?? $user->role),
        ])->values()->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAccessibleBranches(User $user, int $tenantId): array
    {
        $allowedIds = $user->accessibleBranchIds($tenantId);
        $query = DB::connection('operational')->table('branches')
            ->where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->whereNull('deleted_at');

        if (is_array($allowedIds)) {
            if (empty($allowedIds)) {
                return [];
            }
            $query->whereIn('id', $allowedIds);
        }

        return $query->orderByDesc('is_default')->orderBy('name')->get(['id', 'code', 'name', 'address', 'is_default'])
            ->map(fn ($b) => [
                'id' => (int) $b->id,
                'code' => $b->code,
                'name' => $b->name,
                'address' => $b->address,
                'is_default' => (bool) $b->is_default,
            ])
            ->values()
            ->all();
    }

    private function selectTenant(array $tenants, ?int $requestedTenantId): array
    {
        if ($requestedTenantId !== null && $requestedTenantId > 0) {
            foreach ($tenants as $t) {
                if ((int) $t['id'] === $requestedTenantId) {
                    return $t;
                }
            }
            throw ValidationException::withMessages([
                'tenant_id' => ['Akun Anda tidak memiliki akses ke tenant yang dipilih.'],
            ]);
        }

        return $tenants[0];
    }

    private function selectBranch(array $branches, ?int $requestedBranchId): ?array
    {
        if (empty($branches)) {
            return null;
        }

        if ($requestedBranchId !== null && $requestedBranchId > 0) {
            foreach ($branches as $b) {
                if ((int) $b['id'] === $requestedBranchId) {
                    return $b;
                }
            }
            throw ValidationException::withMessages([
                'branch_id' => ['Akun Anda tidak memiliki izin akses ke cabang yang dipilih.'],
            ]);
        }

        return $branches[0];
    }

    private function formatUser(User $user): array
    {
        return [
            'id' => (int) $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->role,
            'status' => $user->status,
            'last_login_at' => $user->last_login_at?->toIso8601String(),
        ];
    }
}
