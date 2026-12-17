<?php

namespace App\Modules\SaaS\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Models\User;
use App\Modules\SaaS\Application\Services\ExperienceConfigurationService;
use App\Modules\SaaS\Application\Services\OperationalAuthService;
use App\Modules\SaaS\Application\Services\TenantProvisioningService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class AuthController
{
    public function __construct(
        protected OperationalAuthService $authService,
        protected TenantProvisioningService $provisioningService
    ) {}

    /**
     * Pendaftaran Usaha / Tenant Baru (Safe 2-Phase Cross-DB Provisioning)
     * POST /api/v1/auth/register-tenant
     */
    public function registerTenant(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'owner_name' => ['required', 'string', 'max:150'],
            'store_name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32'],
            'password' => ['required', 'string', 'min:8'],
            'plan_code' => ['nullable', 'string', 'in:FREE,PRO,BUSINESS'],
            'business_type' => ['nullable', 'string', Rule::in(ExperienceConfigurationService::VALID_BUSINESS_TYPES)],
            'experience_mode' => ['nullable', 'string', Rule::in(ExperienceConfigurationService::VALID_MODES)],
            'start_trial' => ['nullable', 'boolean'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $provisioned = $this->provisioningService->registerAndProvision($validated);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (Throwable) {
            return ApiResponse::error(
                title: 'Provisioning Tenant Gagal',
                message: 'Pendaftaran usaha belum selesai karena gangguan inisialisasi operasional. Anda dapat mencoba ulang dengan email yang sama.',
                statusCode: Response::HTTP_SERVICE_UNAVAILABLE,
                errorCode: 'ERR_PROVISIONING_FAILED'
            );
        }

        /** @var User $owner */
        $owner = $provisioned['user'];
        $tenant = $provisioned['tenant'];
        $branch = $provisioned['branch'];
        $warehouse = $provisioned['warehouse'];
        $subscription = $provisioned['subscription'];

        // Hanya terbitkan token setelah status tenant benar-benar `active`
        if ($tenant->status !== 'active') {
            return ApiResponse::error(
                title: 'Provisioning Belum Selesai',
                message: 'Tenant belum siap digunakan. Token akses belum dapat diterbitkan.',
                statusCode: Response::HTTP_SERVICE_UNAVAILABLE,
                errorCode: 'ERR_TENANT_NOT_READY'
            );
        }

        $abilities = [
            "tenant:{$tenant->id}",
            $branch ? "branch:{$branch->id}" : null,
            'role:owner',
        ];
        $abilities = array_values(array_filter($abilities));

        $token = $owner->createToken($validated['device_name'] ?? 'ktipen-onboarding', $abilities)->plainTextToken;

        return ApiResponse::success([
            'token' => $token,
            'token_type' => 'Bearer',
            'guard' => 'sanctum',
            'abilities' => $abilities,
            'user' => [
                'id' => (int) $owner->id,
                'name' => $owner->name,
                'email' => $owner->email,
                'phone' => $owner->phone,
                'role' => 'owner',
            ],
            'tenant' => [
                'id' => (int) $tenant->id,
                'tenant_code' => $tenant->tenant_code,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'status' => $tenant->status,
                'currency' => $tenant->currency,
            ],
            'branch' => $branch ? [
                'id' => (int) $branch->id,
                'code' => $branch->code,
                'name' => $branch->name,
            ] : null,
            'warehouse' => $warehouse ? [
                'id' => (int) $warehouse->id,
                'code' => $warehouse->code,
                'name' => $warehouse->name,
            ] : null,
            'subscription' => $subscription ? [
                'plan_code' => $subscription->plan?->code ?? 'FREE',
                'status' => $subscription->status,
                'billing_cycle' => $subscription->billing_cycle,
                'ends_at' => $subscription->ends_at?->toIso8601String(),
                'trial_ends_at' => $subscription->trial_ends_at?->toIso8601String(),
            ] : null,
        ], 'Pendaftaran usaha berhasil. Selamat datang di KTipen!', Response::HTTP_CREATED);
    }

    /**
     * Login Operasional Tenant
     * POST /api/v1/auth/login
     */
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'tenant_id' => ['nullable', 'integer'],
            'branch_id' => ['nullable', 'integer'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $result = $this->authService->login(
            $validated['email'],
            $validated['password'],
            isset($validated['tenant_id']) ? (int) $validated['tenant_id'] : null,
            isset($validated['branch_id']) ? (int) $validated['branch_id'] : null,
            $validated['device_name'] ?? 'ktipen-web'
        );

        return ApiResponse::success($result, 'Login KTipen berhasil.');
    }

    /**
     * Profil & Konteks Aktif Pengguna Operasional
     * GET /api/v1/auth/me
     */
    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user('sanctum');
        $headerTenant = $request->header('X-Tenant-ID') ? (int) $request->header('X-Tenant-ID') : null;
        $headerBranch = $request->header('X-Branch-ID') ? (int) $request->header('X-Branch-ID') : null;

        $payload = $this->authService->getContextPayload($user, $headerTenant, $headerBranch);

        return ApiResponse::success($payload, 'Profil pengguna aktif.');
    }

    /**
     * Daftar Tenant yang Dapat Diakses Pengguna
     * GET /api/v1/auth/tenants
     */
    public function tenants(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user('sanctum');

        return ApiResponse::success($this->authService->getAccessibleTenants($user), 'Daftar usaha yang dapat diakses.');
    }

    /**
     * Ganti Tenant / Cabang Aktif Sesuai Hak Akses
     * POST /api/v1/auth/switch-context
     */
    public function switchContext(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tenant_id' => ['required', 'integer', 'min:1'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
        ]);

        /** @var User $user */
        $user = $request->user('sanctum');
        $payload = $this->authService->switchContext(
            $user,
            (int) $validated['tenant_id'],
            isset($validated['branch_id']) ? (int) $validated['branch_id'] : null
        );

        return ApiResponse::success($payload, 'Konteks usaha/cabang aktif berhasil diperbarui.');
    }

    /**
     * Logout (Cabut Token Aktif)
     * POST /api/v1/auth/logout
     */
    public function logout(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user('sanctum');
        $this->authService->logout($user, false);

        return ApiResponse::success(null, 'Logout berhasil.');
    }

    /**
     * Cabut Seluruh Token Pengguna Operasional
     * POST /api/v1/auth/revoke-all
     */
    public function revokeAll(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user('sanctum');
        $this->authService->logout($user, true);

        return ApiResponse::success(null, 'Seluruh sesi perangkat telah dicabut.');
    }

    /**
     * Permintaan Reset Kata Sandi Operasional
     * POST /api/v1/auth/password/forgot
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $token = $this->authService->createPasswordResetToken($validated['email']);
        $data = app()->environment(['local', 'testing']) && $token ? ['reset_token' => $token] : null;

        return ApiResponse::success($data, 'Jika email terdaftar, instruksi reset kata sandi telah diproses.');
    }

    /**
     * Reset Kata Sandi Operasional
     * POST /api/v1/auth/password/reset
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $this->authService->resetPassword($validated['email'], $validated['token'], $validated['password']);

        return ApiResponse::success(null, 'Kata sandi berhasil diperbarui. Silakan login kembali.');
    }

    /**
     * Perbarui Profil Pengguna Operasional
     * PUT /api/v1/auth/me
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:32'],
        ]);

        /** @var User $user */
        $user = $request->user('sanctum');
        $user->fill($validated);
        $user->save();

        return ApiResponse::success([
            'id' => (int) $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
        ], 'Profil berhasil diperbarui.');
    }

    public function uploadAvatar(Request $request): JsonResponse
    {
        $request->validate([
            'avatar' => ['required', 'image', 'max:2048'],
        ]);

        /** @var User $user */
        $user = $request->user('sanctum');
        $path = $request->file('avatar')->store('avatars', 'local');
        $user->avatar_path = $path;
        $user->save();

        return ApiResponse::success([
            'avatar_url' => $user->resolveAvatarUrl($request->getBaseUrl()),
        ], 'Foto profil berhasil diunggah.');
    }

    public function showAvatar(Request $request, int $id)
    {
        if (!$request->hasValidSignature(false)) {
            abort(403, 'Tautan avatar tidak valid atau telah kedaluwarsa.');
        }

        $user = User::on('operational')->findOrFail($id);
        if (!$user->avatar_path || !Storage::disk('local')->exists($user->avatar_path)) {
            abort(404);
        }

        return Storage::disk('local')->response($user->avatar_path);
    }
}
