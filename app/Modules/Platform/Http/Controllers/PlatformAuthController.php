<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Platform\Application\Services\PlatformAuthService;
use App\Modules\Platform\Domain\Models\PlatformUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlatformAuthController extends Controller
{
    public function __construct(
        protected PlatformAuthService $authService
    ) {}

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $result = $this->authService->login(
            $validated['email'],
            $validated['password'],
            $validated['device_name'] ?? 'platform-console',
            $request->ip(),
            $request->userAgent()
        );

        return ApiResponse::success($result, 'Login Platform Console berhasil.');
    }

    public function me(Request $request): JsonResponse
    {
        /** @var PlatformUser $user */
        $user = $request->user('platform_sanctum');

        return ApiResponse::success([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'is_active' => (bool) $user->is_active,
                'last_login_at' => $user->last_login_at?->toIso8601String(),
            ],
            'guard' => 'platform_sanctum',
            'abilities' => $user->currentAccessToken()?->abilities ?? [],
        ], 'Profil administrator platform berhasil diambil.');
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var PlatformUser $user */
        $user = $request->user('platform_sanctum');
        $this->authService->logout($user, false, $request->ip(), $request->userAgent());

        return ApiResponse::success(null, 'Logout Platform Console berhasil.');
    }

    public function revokeAll(Request $request): JsonResponse
    {
        /** @var PlatformUser $user */
        $user = $request->user('platform_sanctum');
        $this->authService->logout($user, true, $request->ip(), $request->userAgent());

        return ApiResponse::success(null, 'Seluruh token Platform Console telah dicabut.');
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $token = $this->authService->createPasswordResetToken($validated['email']);
        $data = app()->environment(['local', 'testing']) && $token ? ['reset_token' => $token] : null;

        return ApiResponse::success($data, 'Jika email terdaftar, instruksi reset kata sandi platform telah diproses.');
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'min:10', 'confirmed'],
        ]);

        $this->authService->resetPassword(
            $validated['email'],
            $validated['token'],
            $validated['password'],
            $request->ip(),
            $request->userAgent()
        );

        return ApiResponse::success(null, 'Kata sandi administrator platform berhasil diperbarui.');
    }
}
