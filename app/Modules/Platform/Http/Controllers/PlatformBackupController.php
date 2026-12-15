<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Core\Api\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Platform\Application\Services\PlatformBackupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class PlatformBackupController extends Controller
{
    public function __construct(
        private readonly PlatformBackupService $backupService
    ) {}

    private function ensureSuperAdmin(Request $request): ?JsonResponse
    {
        $user = $request->user();
        if (!$user || $user->role !== 'super_admin') {
            return ApiResponse::error(
                title: 'Akses Ditolak',
                message: 'Hanya Super Admin Platform yang dapat mengakses sistem Backup & Keamanan Data.',
                statusCode: Response::HTTP_FORBIDDEN,
                errorCode: 'ERR_SUPER_ADMIN_ONLY'
            );
        }

        return null;
    }

    private function recordBackupActivity(Request $request, string $action, string $description, ?int $backupId = null, array $properties = []): void
    {
        try {
            DB::table('activity_logs')->insert([
                'tenant_id' => 1,
                'branch_id' => null,
                'user_id' => $request->user()?->id,
                'module' => 'platform_backup',
                'action' => $action,
                'description' => $description,
                'subject_type' => 'PlatformBackup',
                'subject_id' => $backupId,
                'properties' => json_encode($properties),
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            // Jangan gagalkan operasi utama jika pencatatan log mengalami kendala
        }
    }

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->ensureSuperAdmin($request)) {
            return $denied;
        }

        return ApiResponse::success(
            data: $this->backupService->getOverview(),
            message: 'Data backup dan konfigurasi keamanan berhasil dimuat.'
        );
    }

    public function store(Request $request): JsonResponse
    {
        if ($denied = $this->ensureSuperAdmin($request)) {
            return $denied;
        }

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $backup = $this->backupService->createBackup(
                type: 'manual',
                userId: $request->user()?->id,
                notes: $validated['notes'] ?? 'Backup manual melalui Platform Console'
            );

            $this->recordBackupActivity(
                $request,
                'backup.created',
                "Membuat backup database manual: {$backup->filename}",
                (int) $backup->id,
                ['size_bytes' => $backup->size_bytes, 'is_encrypted' => (bool) $backup->is_encrypted]
            );

            return ApiResponse::success(
                data: $backup,
                message: 'Backup database berhasil dibuat dan diverifikasi.',
                statusCode: Response::HTTP_CREATED
            );
        } catch (\Throwable $e) {
            return ApiResponse::error(
                title: 'Backup Gagal',
                message: $e->getMessage(),
                statusCode: Response::HTTP_INTERNAL_SERVER_ERROR,
                errorCode: 'ERR_BACKUP_FAILED'
            );
        }
    }

    public function updateConfig(Request $request): JsonResponse
    {
        if ($denied = $this->ensureSuperAdmin($request)) {
            return $denied;
        }

        $validated = $request->validate([
            'auto_backup_enabled' => ['required', 'boolean'],
            'schedule_time' => ['required', 'regex:/^\d{2}:\d{2}$/'],
            'retention_days' => ['required', 'integer', 'min:1', 'max:365'],
            'weekly_retention_weeks' => ['sometimes', 'integer', 'min:0', 'max:52'],
            'monthly_retention_months' => ['sometimes', 'integer', 'min:0', 'max:36'],
            'include_storage' => ['sometimes', 'boolean'],
            'encrypt_backups' => ['required', 'boolean'],
        ]);

        $config = $this->backupService->updateConfig($validated);

        $this->recordBackupActivity(
            $request,
            'backup.config_updated',
            'Memperbarui kebijakan jadwal dan enkripsi backup database.',
            null,
            $config
        );

        return ApiResponse::success(
            data: $config,
            message: 'Konfigurasi jadwal dan keamanan backup berhasil disimpan.'
        );
    }

    public function verify(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->ensureSuperAdmin($request)) {
            return $denied;
        }

        try {
            $result = $this->backupService->verifyBackup($id);

            $this->recordBackupActivity(
                $request,
                'backup.verified',
                "Verifikasi integritas backup #{$id}: " . ($result['valid'] ? 'VALID' : 'TIDAK COCOK'),
                $id,
                $result
            );

            return ApiResponse::success(
                data: $result,
                message: $result['reason']
            );
        } catch (\Throwable $e) {
            return ApiResponse::error(
                title: 'Verifikasi Gagal',
                message: $e->getMessage(),
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_BACKUP_NOT_FOUND'
            );
        }
    }

    public function download(Request $request, int $id): BinaryFileResponse|JsonResponse
    {
        if ($denied = $this->ensureSuperAdmin($request)) {
            return $denied;
        }

        $password = (string) $request->input('password', '');
        if ($password === '' || !Hash::check($password, (string) $request->user()->password)) {
            return ApiResponse::error(
                title: 'Verifikasi Kata Sandi Diperlukan',
                message: 'Kata sandi Super Admin tidak sesuai untuk mengunduh file backup.',
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: 'ERR_INVALID_CONFIRMATION_PASSWORD'
            );
        }

        $record = DB::table('platform_backups')->where('id', $id)->first();
        if (!$record || $record->status !== 'completed' || !File::exists($record->path)) {
            return ApiResponse::error(
                title: 'File Backup Tidak Ditemukan',
                message: 'File backup tidak tersedia atau sudah dihapus dari server.',
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_BACKUP_FILE_MISSING'
            );
        }

        $this->recordBackupActivity(
            $request,
            'backup.downloaded',
            "Mengunduh file backup database: {$record->filename}",
            (int) $record->id,
            ['checksum_sha256' => $record->checksum_sha256]
        );

        return response()->download($record->path, $record->filename);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->ensureSuperAdmin($request)) {
            return $denied;
        }

        $password = (string) $request->input('password', '');
        if ($password === '' || !Hash::check($password, (string) $request->user()->password)) {
            return ApiResponse::error(
                title: 'Verifikasi Kata Sandi Diperlukan',
                message: 'Kata sandi Super Admin tidak sesuai untuk menghapus file backup.',
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
                errorCode: 'ERR_INVALID_CONFIRMATION_PASSWORD'
            );
        }

        $deleted = $this->backupService->deleteBackup($id);
        if (!$deleted) {
            return ApiResponse::error(
                title: 'Backup Tidak Ditemukan',
                message: 'Data backup tidak ditemukan.',
                statusCode: Response::HTTP_NOT_FOUND,
                errorCode: 'ERR_BACKUP_NOT_FOUND'
            );
        }

        $this->recordBackupActivity(
            $request,
            'backup.deleted',
            "Menghapus file backup: {$deleted->filename}",
            (int) $deleted->id
        );

        return ApiResponse::success(
            data: ['id' => $id],
            message: "Backup {$deleted->filename} berhasil dihapus."
        );
    }
}
