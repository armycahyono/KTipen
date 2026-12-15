<?php

namespace App\Modules\Platform\Application\Services;

use App\Modules\Platform\Domain\Models\PlatformUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PlatformAuthService
{
    public function login(string $email, string $password, string $deviceName = 'platform-console', ?string $ip = null, ?string $userAgent = null): array
    {
        $normalizedEmail = strtolower(trim($email));
        /** @var PlatformUser|null $user */
        $user = PlatformUser::on('platform')
            ->where('email', $normalizedEmail)
            ->whereNull('deleted_at')
            ->first();

        if (!$user || !Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Email atau kata sandi administrator platform tidak valid.'],
            ]);
        }

        if (!$user->is_active) {
            throw ValidationException::withMessages([
                'email' => ['Akun administrator platform Anda sedang dinonaktifkan.'],
            ]);
        }

        $user->last_login_at = now();
        $user->save();

        $abilities = [
            'platform:access',
            'platform:role:' . strtolower((string) $user->role),
        ];

        $token = $user->createToken($deviceName, $abilities)->plainTextToken;

        $this->recordAudit($user->id, null, 'auth', 'PLATFORM_LOGIN', 'info', 'PlatformUser', $user->id, 'Login administrator platform berhasil.', null, null, $ip, $userAgent);

        return [
            'token' => $token,
            'token_type' => 'Bearer',
            'guard' => 'platform_sanctum',
            'abilities' => $abilities,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'is_active' => (bool) $user->is_active,
                'last_login_at' => $user->last_login_at?->toIso8601String(),
            ],
        ];
    }

    public function logout(PlatformUser $user, bool $revokeAll = false, ?string $ip = null, ?string $userAgent = null): void
    {
        if ($revokeAll) {
            $user->tokens()->delete();
        } elseif ($user->currentAccessToken()) {
            $user->currentAccessToken()->delete();
        }

        $this->recordAudit(
            $user->id,
            null,
            'auth',
            $revokeAll ? 'PLATFORM_REVOKE_ALL_TOKENS' : 'PLATFORM_LOGOUT',
            'info',
            'PlatformUser',
            $user->id,
            $revokeAll ? 'Seluruh sesi token administrator platform dicabut.' : 'Logout administrator platform.',
            null,
            null,
            $ip,
            $userAgent
        );
    }

    public function createPasswordResetToken(string $email): ?string
    {
        $normalizedEmail = strtolower(trim($email));
        $user = PlatformUser::on('platform')
            ->where('email', $normalizedEmail)
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->first();

        if (!$user) {
            return null;
        }

        $plainToken = Str::random(64);
        DB::connection('platform')->table('platform_password_reset_tokens')->updateOrInsert(
            ['email' => $normalizedEmail],
            [
                'token' => Hash::make($plainToken),
                'created_at' => now(),
            ]
        );

        return $plainToken;
    }

    public function resetPassword(string $email, string $token, string $newPassword, ?string $ip = null, ?string $userAgent = null): void
    {
        $normalizedEmail = strtolower(trim($email));
        $record = DB::connection('platform')->table('platform_password_reset_tokens')
            ->where('email', $normalizedEmail)
            ->first();

        if (!$record || !Hash::check($token, (string) $record->token)) {
            throw ValidationException::withMessages([
                'token' => ['Token reset kata sandi platform tidak valid atau sudah digunakan.'],
            ]);
        }

        if ($record->created_at && now()->diffInMinutes($record->created_at) > 60) {
            throw ValidationException::withMessages([
                'token' => ['Token reset kata sandi platform telah kedaluwarsa.'],
            ]);
        }

        /** @var PlatformUser|null $user */
        $user = PlatformUser::on('platform')
            ->where('email', $normalizedEmail)
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->first();

        if (!$user) {
            throw ValidationException::withMessages([
                'email' => ['Akun administrator platform tidak ditemukan atau tidak aktif.'],
            ]);
        }

        $user->password = $newPassword;
        $user->save();
        $user->tokens()->delete();

        DB::connection('platform')->table('platform_password_reset_tokens')
            ->where('email', $normalizedEmail)
            ->delete();

        $this->recordAudit($user->id, null, 'auth', 'PLATFORM_PASSWORD_RESET', 'important', 'PlatformUser', $user->id, 'Reset kata sandi administrator platform berhasil dan seluruh token dicabut.', null, null, $ip, $userAgent);
    }

    public function recordAudit(
        ?int $platformUserId,
        ?int $tenantId,
        string $module,
        string $action,
        string $severity = 'info',
        ?string $subjectType = null,
        ?int $subjectId = null,
        ?string $description = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $ip = null,
        ?string $userAgent = null
    ): void {
        DB::connection('platform')->table('platform_audit_logs')->insert([
            'platform_user_id' => $platformUserId,
            'tenant_id' => $tenantId,
            'module' => $module,
            'action' => $action,
            'severity' => $severity,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'description' => $description,
            'old_values' => $oldValues ? json_encode($oldValues) : null,
            'new_values' => $newValues ? json_encode($newValues) : null,
            'ip_address' => $ip,
            'user_agent' => $userAgent,
            'created_at' => now(),
        ]);
    }
}
