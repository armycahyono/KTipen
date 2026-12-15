<?php

namespace App\Modules\Platform\Application\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

class PlatformBackupService
{
    public function getStorageDir(): string
    {
        $dir = storage_path('app/private/backups');
        if (!File::isDirectory($dir)) {
            File::makeDirectory($dir, 0750, true);
        }

        $htaccess = $dir . DIRECTORY_SEPARATOR . '.htaccess';
        if (!File::exists($htaccess)) {
            File::put($htaccess, "Deny from all\n");
        }

        return $dir;
    }

    public function getOffsiteDiskName(): string
    {
        return (string) config('filesystems.backup_offsite_disk', 'backup_offsite');
    }

    public function getConfig(): array
    {
        $configPath = $this->getStorageDir() . DIRECTORY_SEPARATOR . 'config.json';
        $defaults = [
            'auto_backup_enabled' => true,
            'schedule_time' => '02:00',
            'retention_days' => 14,
            'weekly_retention_weeks' => 4,
            'monthly_retention_months' => 6,
            'encrypt_backups' => true,
            'include_storage' => true,
        ];

        if (!File::exists($configPath)) {
            return $defaults;
        }

        $decoded = json_decode((string) File::get($configPath), true);
        if (!is_array($decoded)) {
            return $defaults;
        }

        return array_merge($defaults, $decoded);
    }

    public function updateConfig(array $input): array
    {
        $current = $this->getConfig();
        $next = [
            'auto_backup_enabled' => isset($input['auto_backup_enabled'])
                ? (bool) $input['auto_backup_enabled']
                : $current['auto_backup_enabled'],
            'schedule_time' => isset($input['schedule_time']) && preg_match('/^\d{2}:\d{2}$/', (string) $input['schedule_time'])
                ? (string) $input['schedule_time']
                : $current['schedule_time'],
            'retention_days' => isset($input['retention_days'])
                ? max(1, min(365, (int) $input['retention_days']))
                : $current['retention_days'],
            'weekly_retention_weeks' => isset($input['weekly_retention_weeks'])
                ? max(1, min(52, (int) $input['weekly_retention_weeks']))
                : ($current['weekly_retention_weeks'] ?? 4),
            'monthly_retention_months' => isset($input['monthly_retention_months'])
                ? max(1, min(24, (int) $input['monthly_retention_months']))
                : ($current['monthly_retention_months'] ?? 6),
            'encrypt_backups' => isset($input['encrypt_backups'])
                ? (bool) $input['encrypt_backups']
                : $current['encrypt_backups'],
            'include_storage' => isset($input['include_storage'])
                ? (bool) $input['include_storage']
                : ($current['include_storage'] ?? true),
        ];

        $configPath = $this->getStorageDir() . DIRECTORY_SEPARATOR . 'config.json';
        File::put($configPath, json_encode($next, JSON_PRETTY_PRINT));

        return $next;
    }

    public function getOverview(): array
    {
        $backups = DB::table('platform_backups as pb')
            ->leftJoin('users as u', 'u.id', '=', 'pb.created_by')
            ->select([
                'pb.id',
                'pb.filename',
                'pb.disk',
                'pb.type',
                'pb.status',
                'pb.size_bytes',
                'pb.checksum_sha256',
                'pb.is_encrypted',
                'pb.tables_count',
                'pb.notes',
                'pb.error_message',
                'pb.verified_at',
                'pb.created_at',
                'u.name as created_by_name',
                'u.email as created_by_email',
            ])
            ->orderByDesc('pb.created_at')
            ->limit(100)
            ->get();

        $completedBackups = $backups->where('status', 'completed');
        $latest = $completedBackups->first();

        return [
            'backups' => $backups->values(),
            'config' => $this->getConfig(),
            'stats' => [
                'total_backups' => $backups->count(),
                'completed_backups' => $completedBackups->count(),
                'failed_backups' => $backups->where('status', 'failed')->count(),
                'total_size_bytes' => (int) $completedBackups->sum('size_bytes'),
                'last_backup_at' => $latest?->created_at,
                'last_backup_filename' => $latest?->filename,
                'last_backup_checksum' => $latest?->checksum_sha256,
                'offsite_disk' => $this->getOffsiteDiskName(),
            ],
        ];
    }

    public function createBackup(string $type = 'manual', ?int $userId = null, ?string $notes = null): object
    {
        $config = $this->getConfig();
        $encrypt = (bool) $config['encrypt_backups'];
        $includeStorage = (bool) ($config['include_storage'] ?? true);
        $dir = $this->getStorageDir();
        $timestamp = now()->format('Y-m-d_His');
        $baseName = "salampos_backup_{$type}_{$timestamp}";
        $rawSqlPath = $dir . DIRECTORY_SEPARATOR . "{$baseName}.sql";
        $finalFilename = $encrypt ? "{$baseName}.sql.gz.enc" : "{$baseName}.sql.gz";
        $finalPath = $dir . DIRECTORY_SEPARATOR . $finalFilename;
        $storageArchiveFilename = null;
        $storageArchivePath = null;

        $tablesCount = 0;

        try {
            $connectionName = config('database.default');
            $dbConfig = config("database.connections.{$connectionName}", []);
            $driver = $dbConfig['driver'] ?? 'mysql';

            if ($driver === 'mysql' || $driver === 'mariadb') {
                $tablesCount = count(DB::select('SHOW TABLES'));
                $this->dumpMysqlDatabase($dbConfig, $rawSqlPath);
            } elseif ($driver === 'sqlite') {
                $dbPath = $dbConfig['database'] ?? '';
                if ($dbPath && $dbPath !== ':memory:' && File::exists($dbPath)) {
                    File::copy($dbPath, $rawSqlPath);
                } else {
                    File::put($rawSqlPath, "-- SQLite in-memory snapshot at " . now()->toIso8601String() . "\n");
                }
                $tablesCount = count(DB::select("SELECT name FROM sqlite_master WHERE type='table'"));
            } else {
                throw new RuntimeException("Driver database '{$driver}' belum didukung untuk backup otomatis.");
            }

            $gzPath = $dir . DIRECTORY_SEPARATOR . "{$baseName}.sql.gz";
            $this->compressFileGzip($rawSqlPath, $gzPath);
            File::delete($rawSqlPath);

            if ($encrypt) {
                $this->encryptFileAes256($gzPath, $finalPath);
                File::delete($gzPath);
            }

            // Backup file storage operasional secara konsisten (logo, media produk, KYC, bukti bayar)
            if ($includeStorage) {
                $rawZipPath = $dir . DIRECTORY_SEPARATOR . "{$baseName}_storage.zip";
                $fileCount = $this->createStorageArchive($rawZipPath);
                if ($fileCount > 0) {
                    if ($encrypt) {
                        $storageArchiveFilename = "{$baseName}_storage.zip.enc";
                        $storageArchivePath = $dir . DIRECTORY_SEPARATOR . $storageArchiveFilename;
                        $this->encryptFileAes256($rawZipPath, $storageArchivePath);
                        File::delete($rawZipPath);
                    } else {
                        $storageArchiveFilename = "{$baseName}_storage.zip";
                        $storageArchivePath = $rawZipPath;
                    }
                } elseif (File::exists($rawZipPath)) {
                    File::delete($rawZipPath);
                }
            }

            // Replikasi salinan ke lokasi terpisah (off-site disk) secara streaming (tanpa File::get ke RAM)
            $offsiteDisk = $this->getOffsiteDiskName();
            $offsiteSynced = false;
            try {
                $this->streamFileToDisk($offsiteDisk, $finalFilename, $finalPath);
                if ($storageArchivePath && $storageArchiveFilename && File::exists($storageArchivePath)) {
                    $this->streamFileToDisk($offsiteDisk, $storageArchiveFilename, $storageArchivePath);
                }
                $offsiteSynced = true;
            } catch (\Throwable $e) {
                $offsiteSynced = false;
                \Illuminate\Support\Facades\Log::warning('[PlatformBackup] Offsite streaming upload gagal; salinan lokal tetap dipertahankan.', [
                    'disk' => $offsiteDisk,
                    'filename' => $finalFilename,
                    'error' => $e->getMessage(),
                ]);
            }

            $sizeBytes = File::size($finalPath) + ($storageArchivePath && File::exists($storageArchivePath) ? File::size($storageArchivePath) : 0);
            $checksum = hash_file('sha256', $finalPath);

            $noteSuffix = $storageArchiveFilename ? " [+storage" . ($offsiteSynced ? ", +offsite:{$offsiteDisk}" : '') . ']' : ($offsiteSynced ? " [+offsite:{$offsiteDisk}]" : '');
            $fullNotes = trim(($notes ?: '') . $noteSuffix);

            $id = DB::table('platform_backups')->insertGetId([
                'filename' => $finalFilename,
                'disk' => $offsiteSynced ? $offsiteDisk : 'local',
                'path' => $finalPath,
                'type' => in_array($type, ['manual', 'scheduled', 'pre_restore'], true) ? $type : 'manual',
                'status' => 'completed',
                'size_bytes' => $sizeBytes,
                'checksum_sha256' => $checksum,
                'is_encrypted' => $encrypt,
                'tables_count' => $tablesCount,
                'notes' => $fullNotes !== '' ? mb_substr($fullNotes, 0, 255) : null,
                'created_by' => $userId,
                'verified_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->pruneExpiredBackups(
                (int) $config['retention_days'],
                (int) ($config['weekly_retention_weeks'] ?? 4),
                (int) ($config['monthly_retention_months'] ?? 6)
            );

            return DB::table('platform_backups')->where('id', $id)->first();
        } catch (\Throwable $e) {
            if (File::exists($rawSqlPath)) {
                File::delete($rawSqlPath);
            }

            $id = DB::table('platform_backups')->insertGetId([
                'filename' => $finalFilename,
                'disk' => 'local',
                'path' => $finalPath,
                'type' => in_array($type, ['manual', 'scheduled', 'pre_restore'], true) ? $type : 'manual',
                'status' => 'failed',
                'size_bytes' => 0,
                'checksum_sha256' => null,
                'is_encrypted' => $encrypt,
                'tables_count' => $tablesCount,
                'notes' => $notes ? mb_substr($notes, 0, 255) : null,
                'error_message' => mb_substr($e->getMessage(), 0, 1000),
                'created_by' => $userId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->notifyBackupFailure($e->getMessage(), $id);

            throw new RuntimeException('Gagal membuat backup database: ' . $e->getMessage(), 0, $e);
        }
    }

    public function resolveStorageArchivePath(object $record): ?string
    {
        $base = preg_replace('/\.sql\.gz(\.enc)?$/', '', (string) $record->filename);
        if (!$base) {
            return null;
        }
        $dir = dirname((string) $record->path);
        foreach (["{$base}_storage.zip.enc", "{$base}_storage.zip"] as $candidate) {
            $full = $dir . DIRECTORY_SEPARATOR . $candidate;
            if (File::exists($full)) {
                return $full;
            }
        }

        return null;
    }

    public function verifyBackup(int $id): array
    {
        $record = DB::table('platform_backups')->where('id', $id)->first();
        if (!$record) {
            throw new RuntimeException('Data backup tidak ditemukan.');
        }

        if ($record->status !== 'completed' || !File::exists($record->path)) {
            return [
                'id' => $record->id,
                'filename' => $record->filename,
                'valid' => false,
                'reason' => 'File backup tidak ditemukan di penyimpanan server.',
                'expected_checksum' => $record->checksum_sha256,
                'actual_checksum' => null,
            ];
        }

        $actualChecksum = hash_file('sha256', $record->path);
        $isValid = hash_equals((string) $record->checksum_sha256, (string) $actualChecksum);

        $offsiteExists = false;
        try {
            $offsiteExists = Storage::disk($this->getOffsiteDiskName())->exists($record->filename);
        } catch (\Throwable) {
            $offsiteExists = false;
        }

        if ($isValid) {
            DB::table('platform_backups')->where('id', $id)->update([
                'verified_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return [
            'id' => $record->id,
            'filename' => $record->filename,
            'valid' => $isValid,
            'reason' => $isValid ? 'Integritas SHA-256 terverifikasi utuh.' : 'Checksum tidak cocok! File kemungkinan rusak atau dimodifikasi.',
            'expected_checksum' => $record->checksum_sha256,
            'actual_checksum' => $actualChecksum,
            'size_bytes' => File::size($record->path),
            'storage_archive_present' => $this->resolveStorageArchivePath($record) !== null,
            'offsite_present' => $offsiteExists,
        ];
    }

    public function deleteBackup(int $id): ?object
    {
        $record = DB::table('platform_backups')->where('id', $id)->first();
        if (!$record) {
            return null;
        }

        $storageArchive = $this->resolveStorageArchivePath($record);
        if ($storageArchive && File::exists($storageArchive)) {
            File::delete($storageArchive);
        }

        try {
            $disk = Storage::disk($this->getOffsiteDiskName());
            if ($disk->exists($record->filename)) {
                $disk->delete($record->filename);
            }
            if ($storageArchive && $disk->exists(basename($storageArchive))) {
                $disk->delete(basename($storageArchive));
            }
        } catch (\Throwable) {
            // Abaikan bila disk off-site sedang tidak tersedia saat hapus manual
        }

        if ($record->path && File::exists($record->path)) {
            File::delete($record->path);
        }

        DB::table('platform_backups')->where('id', $id)->delete();

        return $record;
    }

    /**
     * Kebijakan retensi GFS (Daily + Weekly + Monthly) dengan pengaman minimal 3 backup valid terakhir.
     */
    public function pruneExpiredBackups(int $retentionDays, int $weeklyWeeks = 4, int $monthlyMonths = 6): int
    {
        $completed = DB::table('platform_backups')
            ->where('status', 'completed')
            ->orderByDesc('created_at')
            ->get();

        // Selalu pertahankan minimal 3 backup terakhir yang berhasil
        $keepIds = $completed->take(3)->pluck('id')->all();

        $dailyCutoff = now()->subDays(max(1, $retentionDays));
        $weeklyCutoff = now()->subWeeks(max(1, $weeklyWeeks));
        $monthlyCutoff = now()->subMonths(max(1, $monthlyMonths));

        $seenWeeks = [];
        $seenMonths = [];

        foreach ($completed as $item) {
            $createdAt = \Carbon\Carbon::parse($item->created_at);
            if ($createdAt->greaterThanOrEqualTo($dailyCutoff)) {
                $keepIds[] = $item->id;
                continue;
            }
            if ($createdAt->greaterThanOrEqualTo($weeklyCutoff)) {
                $weekKey = $createdAt->format('o-W');
                if (!isset($seenWeeks[$weekKey])) {
                    $seenWeeks[$weekKey] = true;
                    $keepIds[] = $item->id;
                    continue;
                }
            }
            if ($createdAt->greaterThanOrEqualTo($monthlyCutoff)) {
                $monthKey = $createdAt->format('Y-m');
                if (!isset($seenMonths[$monthKey])) {
                    $seenMonths[$monthKey] = true;
                    $keepIds[] = $item->id;
                    continue;
                }
            }
        }

        $keepIds = array_values(array_unique($keepIds));

        $expired = DB::table('platform_backups')
            ->where('created_at', '<', $dailyCutoff)
            ->whereNotIn('id', $keepIds)
            ->get();

        $deletedCount = 0;
        foreach ($expired as $item) {
            $this->deleteBackup((int) $item->id);
            $deletedCount++;
        }

        return $deletedCount;
    }

    /**
     * Pulihkan backup (DB + Storage) ke target database dan direktori terpisah untuk uji restore / DR.
     * Menolak keras menimpa database aktif aplikasi secara langsung.
     */
    public function restoreToIsolatedTarget(int $backupId, array $targetDbConfig, ?string $targetStorageDir = null): array
    {
        $record = DB::table('platform_backups')->where('id', $backupId)->first();
        if (!$record || $record->status !== 'completed' || !File::exists($record->path)) {
            throw new RuntimeException('Backup valid tidak ditemukan untuk dipulihkan.');
        }

        $activeDbName = (string) config('database.connections.' . config('database.default') . '.database');
        $targetDbName = (string) ($targetDbConfig['database'] ?? '');
        if ($targetDbName === '' || $targetDbName === $activeDbName) {
            throw new RuntimeException('Keamanan DR: Target restore harus database terpisah, tidak boleh menimpa database aktif.');
        }

        $startedAt = microtime(true);
        $workDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'salampos_restore_' . $backupId . '_' . uniqid();
        File::makeDirectory($workDir, 0750, true);

        try {
            $gzPath = $workDir . DIRECTORY_SEPARATOR . 'dump.sql.gz';
            $sqlPath = $workDir . DIRECTORY_SEPARATOR . 'dump.sql';

            if ((bool) $record->is_encrypted) {
                $this->decryptFileAes256($record->path, $gzPath);
            } else {
                File::copy($record->path, $gzPath);
            }

            $this->decompressFileGzip($gzPath, $sqlPath);
            $this->importMysqlDump($targetDbConfig, $sqlPath);

            $restoredFilesCount = 0;
            $storageArchive = $this->resolveStorageArchivePath($record);
            if ($storageArchive && $targetStorageDir) {
                $zipPath = $workDir . DIRECTORY_SEPARATOR . 'storage.zip';
                if ((bool) $record->is_encrypted) {
                    $this->decryptFileAes256($storageArchive, $zipPath);
                } else {
                    File::copy($storageArchive, $zipPath);
                }

                if (!File::isDirectory($targetStorageDir)) {
                    File::makeDirectory($targetStorageDir, 0750, true);
                }
                $zip = new ZipArchive();
                if ($zip->open($zipPath) !== true) {
                    throw new RuntimeException('Gagal membuka arsip storage ZIP saat restore.');
                }
                $restoredFilesCount = $zip->numFiles;
                for ($i = 0; $i < $restoredFilesCount; $i++) {
                    $entryName = str_replace('\\', '/', (string) $zip->getNameIndex($i));
                    $stat = $zip->statIndex($i);
                    $extAttr = (int) ($stat['external_attributes'] ?? 0);
                    $isSymlink = (($extAttr >> 16) & 0xF000) === 0xA000;
                    if (
                        $entryName === '' ||
                        $isSymlink ||
                        str_starts_with($entryName, '/') ||
                        preg_match('/^[A-Za-z]:/', $entryName) === 1 ||
                        in_array('..', explode('/', $entryName), true)
                    ) {
                        $zip->close();
                        throw new RuntimeException("Entri arsip storage tidak aman atau tidak valid: {$entryName}");
                    }
                }
                $zip->extractTo($targetStorageDir);
                $zip->close();
            }

            $durationSeconds = round(microtime(true) - $startedAt, 2);

            return [
                'backup_id' => $backupId,
                'target_database' => $targetDbName,
                'restored_storage_files' => $restoredFilesCount,
                'duration_seconds' => $durationSeconds,
            ];
        } finally {
            File::deleteDirectory($workDir);
        }
    }

    private function createStorageArchive(string $zipOutputPath): int
    {
        $root = storage_path('app');
        if (!File::isDirectory($root)) {
            return 0;
        }

        $zip = new ZipArchive();
        if ($zip->open($zipOutputPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuat arsip ZIP file storage.');
        }

        $excludedPrefixes = [
            'private/backups',
            'backup_offsite',
            'framework/cache',
            'temp',
            'tmp',
        ];

        $fileCount = 0;
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $fileInfo) {
            if ($fileInfo->isLink() || !$fileInfo->isFile() || !$fileInfo->isReadable()) {
                continue;
            }
            $realPath = $fileInfo->getRealPath();
            if ($realPath === false) {
                continue;
            }
            $relative = str_replace('\\', '/', ltrim(substr($fileInfo->getPathname(), strlen($root)), '\\/'));
            $skip = false;
            foreach ($excludedPrefixes as $prefix) {
                if (str_starts_with($relative, $prefix)) {
                    $skip = true;
                    break;
                }
            }
            if ($skip || str_ends_with($relative, '.tmp') || basename($relative) === '.gitignore') {
                continue;
            }

            $zip->addFile($realPath, $relative);
            $fileCount++;
        }

        $zip->close();

        return $fileCount;
    }

    private function notifyBackupFailure(string $errorMessage, int $backupId): void
    {
        try {
            $superAdmins = DB::table('users')->where('role', 'super_admin')->where('status', 'active')->pluck('id');
            foreach ($superAdmins as $adminId) {
                DB::table('system_notifications')->insert([
                    'tenant_id' => 1,
                    'user_id' => $adminId,
                    'category' => 'system',
                    'title' => 'Peringatan: Backup Platform Gagal',
                    'body' => mb_substr("Proses backup #{$backupId} gagal: {$errorMessage}", 0, 500),
                    'source_type' => 'backup_failure',
                    'source_id' => $backupId,
                    'delivery_status' => 'pending',
                    'is_read' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        } catch (\Throwable) {
            // Jangan menutupi error backup utama bila notifikasi gagal dicatat
        }
    }

    private function dumpMysqlDatabase(array $dbConfig, string $outputPath): void
    {
        $mysqldump = $this->resolveMysqlToolBinary('mysqldump');
        $host = $dbConfig['host'] ?? '127.0.0.1';
        $port = (string) ($dbConfig['port'] ?? '3306');
        $database = $dbConfig['database'] ?? '';
        $username = $dbConfig['username'] ?? 'root';
        $password = (string) ($dbConfig['password'] ?? '');

        if ($database === '') {
            throw new RuntimeException('Nama database belum dikonfigurasi.');
        }

        $cnfPath = $this->writeTempMysqlDefaultsFile($host, $port, $username, $password);

        try {
            $cmd = sprintf(
                '%s --defaults-extra-file=%s --single-transaction --routines --triggers --quick --result-file=%s %s',
                escapeshellarg($mysqldump),
                escapeshellarg($cnfPath),
                escapeshellarg($outputPath),
                escapeshellarg($database)
            );

            $this->runProcess($cmd, 'mysqldump');
            if (!File::exists($outputPath) || File::size($outputPath) === 0) {
                throw new RuntimeException('File dump SQL kosong atau tidak terbentuk.');
            }
        } finally {
            if (file_exists($cnfPath)) {
                @unlink($cnfPath);
            }
        }
    }

    private function importMysqlDump(array $dbConfig, string $sqlPath): void
    {
        $mysql = $this->resolveMysqlToolBinary('mysql');
        $host = $dbConfig['host'] ?? '127.0.0.1';
        $port = (string) ($dbConfig['port'] ?? '3306');
        $database = $dbConfig['database'] ?? '';
        $username = $dbConfig['username'] ?? 'root';
        $password = (string) ($dbConfig['password'] ?? '');

        $cnfPath = $this->writeTempMysqlDefaultsFile($host, $port, $username, $password);

        try {
            $cmd = sprintf(
                '%s --defaults-extra-file=%s %s -e %s',
                escapeshellarg($mysql),
                escapeshellarg($cnfPath),
                escapeshellarg($database),
                escapeshellarg('SOURCE ' . str_replace('\\', '/', $sqlPath))
            );
            $this->runProcess($cmd, 'mysql');
        } finally {
            if (file_exists($cnfPath)) {
                @unlink($cnfPath);
            }
        }
    }

    private function writeTempMysqlDefaultsFile(string $host, string $port, string $username, string $password): string
    {
        $cnfPath = tempnam(sys_get_temp_dir(), 'sp_my_');
        if ($cnfPath === false) {
            throw new RuntimeException('Gagal membuat file konfigurasi sementara MySQL.');
        }

        $escapedPassword = str_replace(['\\', '"'], ['\\\\', '\\"'], $password);
        $cnfContent = "[client]\n"
            . "host={$host}\n"
            . "port={$port}\n"
            . "user={$username}\n"
            . "password=\"{$escapedPassword}\"\n";

        file_put_contents($cnfPath, $cnfContent);
        @chmod($cnfPath, 0600);

        return $cnfPath;
    }

    private function runProcess(string $cmd, string $label): void
    {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open($cmd, $descriptors, $pipes);
        if (!is_resource($process)) {
            throw new RuntimeException("Tidak dapat menjalankan proses {$label}.");
        }

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        $exitCode = proc_close($process);
        if ($exitCode !== 0) {
            throw new RuntimeException(trim($stderr ?: $stdout ?: "{$label} keluar dengan kode {$exitCode}"));
        }
    }

    private function resolveMysqlToolBinary(string $tool): string
    {
        $envKey = strtoupper($tool) . '_PATH';
        $configured = env($envKey);
        if ($configured && file_exists($configured)) {
            return $configured;
        }

        $ext = PHP_OS_FAMILY === 'Windows' ? '.exe' : '';
        $laragonBins = glob("C:\\laragon\\bin\\mysql\\*\\bin\\{$tool}{$ext}") ?: [];
        if (!empty($laragonBins)) {
            return $laragonBins[0];
        }

        return $tool;
    }

    private function compressFileGzip(string $sourcePath, string $destPath): void
    {
        $in = fopen($sourcePath, 'rb');
        $out = gzopen($destPath, 'wb6');
        if (!$in || !$out) {
            if ($in) {
                fclose($in);
            }
            if ($out) {
                gzclose($out);
            }
            throw new RuntimeException('Gagal mengompresi file backup ke format GZIP.');
        }

        while (!feof($in)) {
            gzwrite($out, (string) fread($in, 1024 * 512));
        }

        fclose($in);
        gzclose($out);
    }

    private function decompressFileGzip(string $sourcePath, string $destPath): void
    {
        $in = gzopen($sourcePath, 'rb');
        $out = fopen($destPath, 'wb');
        if (!$in || !$out) {
            if ($in) {
                gzclose($in);
            }
            if ($out) {
                fclose($out);
            }
            throw new RuntimeException('Gagal mengekstrak file backup GZIP.');
        }

        while (!gzeof($in)) {
            fwrite($out, (string) gzread($in, 1024 * 512));
        }

        gzclose($in);
        fclose($out);
    }

    private function streamFileToDisk(string $diskName, string $remoteFilename, string $localPath): void
    {
        $stream = fopen($localPath, 'rb');
        if ($stream === false) {
            throw new RuntimeException("Tidak dapat membuka file backup lokal untuk streaming: {$remoteFilename}");
        }
        try {
            $ok = Storage::disk($diskName)->writeStream($remoteFilename, $stream);
            if ($ok === false) {
                throw new RuntimeException("Gagal menulis stream backup ke disk {$diskName}.");
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    /**
     * Verifikasi restore terisolasi (tanpa menyentuh database aktif):
     * Cek checksum, tarik dari offsite jika lokal hilang, dekripsi & dekompresi stream, dan validasi struktur SQL.
     */
    public function verifyRestoreIsolated(int $id): array
    {
        $record = DB::table('platform_backups')->where('id', $id)->first();
        if (!$record || $record->status !== 'completed') {
            throw new RuntimeException('Data backup valid tidak ditemukan.');
        }

        $tempFiles = [];
        try {
            $sourcePath = $record->path;
            if (!File::exists($sourcePath)) {
                $offsiteDisk = $this->getOffsiteDiskName();
                $disk = Storage::disk($offsiteDisk);
                if (!$disk->exists($record->filename)) {
                    throw new RuntimeException('File backup tidak ditemukan di penyimpanan lokal maupun offsite.');
                }
                $tempDownloaded = $this->getStorageDir() . DIRECTORY_SEPARATOR . 'verify_' . \Illuminate\Support\Str::random(8) . '_' . $record->filename;
                $tempFiles[] = $tempDownloaded;
                $readStream = $disk->readStream($record->filename);
                $outStream = fopen($tempDownloaded, 'wb');
                if ($readStream === false || $outStream === false) {
                    throw new RuntimeException('Gagal mengunduh stream backup dari offsite.');
                }
                try {
                    stream_copy_to_stream($readStream, $outStream);
                } finally {
                    if (is_resource($readStream)) {
                        fclose($readStream);
                    }
                    if (is_resource($outStream)) {
                        fclose($outStream);
                    }
                }
                $sourcePath = $tempDownloaded;
            }

            $actualChecksum = hash_file('sha256', $sourcePath);
            if ($record->checksum_sha256 && !hash_equals((string) $record->checksum_sha256, (string) $actualChecksum)) {
                throw new RuntimeException('Checksum SHA-256 tidak cocok saat verifikasi restore.');
            }

            $workingPath = $sourcePath;
            if ($record->is_encrypted) {
                $decryptedPath = $this->getStorageDir() . DIRECTORY_SEPARATOR . 'verify_dec_' . \Illuminate\Support\Str::random(8) . '.sql.gz';
                $tempFiles[] = $decryptedPath;
                $this->decryptFileAes256($workingPath, $decryptedPath);
                $workingPath = $decryptedPath;
            }

            $sqlPath = $this->getStorageDir() . DIRECTORY_SEPARATOR . 'verify_sql_' . \Illuminate\Support\Str::random(8) . '.sql';
            $tempFiles[] = $sqlPath;
            if (str_ends_with($workingPath, '.gz') || str_contains($record->filename, '.gz')) {
                $this->decompressFileGzip($workingPath, $sqlPath);
            } else {
                File::copy($workingPath, $sqlPath);
            }

            $handle = fopen($sqlPath, 'rb');
            if ($handle === false) {
                throw new RuntimeException('Gagal membaca hasil dekripsi SQL.');
            }
            $sample = (string) fread($handle, 8192);
            fclose($handle);

            $looksLikeSql = str_contains($sample, 'CREATE TABLE')
                || str_contains($sample, 'INSERT INTO')
                || str_contains($sample, 'SET FOREIGN_KEY_CHECKS')
                || str_contains($sample, '-- SalamPOS');
            if (!$looksLikeSql) {
                throw new RuntimeException('Konten SQL hasil dekripsi/dekompresi tidak valid.');
            }

            return [
                'id' => (int) $record->id,
                'restore_ready' => true,
                'checksum_sha256' => $actualChecksum,
                'decrypted_sql_bytes' => File::size($sqlPath),
            ];
        } finally {
            foreach ($tempFiles as $tmp) {
                if (File::exists($tmp)) {
                    File::delete($tmp);
                }
            }
        }
    }

    private function deriveKeyFromRaw(string $rawKey): string
    {
        if (str_starts_with($rawKey, 'base64:')) {
            return base64_decode(substr($rawKey, 7), true) ?: hash('sha256', $rawKey, true);
        }

        return hash('sha256', $rawKey, true);
    }

    private function resolveEncryptionKey(): string
    {
        $rawKey = (string) (config('filesystems.backup_encryption_key') ?: config('app.key'));
        return $this->deriveKeyFromRaw($rawKey);
    }

    /**
     * Daftar master key (aktif + kunci lama untuk rotasi) agar backup lama tetap dapat didekripsi.
     *
     * @return array<int, string>
     */
    private function resolveCandidateMasterKeys(): array
    {
        $keys = [$this->resolveEncryptionKey()];
        $prevRaw = trim((string) config('filesystems.backup_previous_encryption_keys', ''));
        if ($prevRaw !== '') {
            foreach (explode(',', $prevRaw) as $candidate) {
                $candidate = trim($candidate);
                if ($candidate !== '') {
                    $keys[] = $this->deriveKeyFromRaw($candidate);
                }
            }
        }
        return array_values(array_unique($keys));
    }

    /**
     * Pemisahan kunci enkripsi (AES-256-CTR) dan autentikasi (HMAC-SHA256) via HKDF-SHA256.
     *
     * @return array{enc_key: string, mac_key: string}
     */
    private function deriveSubKeysV2(string $masterKey): array
    {
        return [
            'enc_key' => hash_hkdf('sha256', $masterKey, 32, 'salampos-backup-enc-v2'),
            'mac_key' => hash_hkdf('sha256', $masterKey, 32, 'salampos-backup-mac-v2'),
        ];
    }

    /**
     * Enkripsi file secara streaming (O(1) RAM) menggunakan AES-256-CTR + streaming HMAC-SHA256 dengan kunci terpisah (format SPENC2).
     */
    private function encryptFileAes256(string $sourcePath, string $destPath): void
    {
        $subKeys = $this->deriveSubKeysV2($this->resolveEncryptionKey());
        $encKey = $subKeys['enc_key'];
        $macKey = $subKeys['mac_key'];
        $iv = random_bytes(16);
        $header = 'SPENC2';

        $in = fopen($sourcePath, 'rb');
        $out = fopen($destPath, 'wb');
        if ($in === false || $out === false) {
            if (is_resource($in)) {
                fclose($in);
            }
            if (is_resource($out)) {
                fclose($out);
            }
            throw new RuntimeException('Gagal membuka stream enkripsi file backup.');
        }

        try {
            $hmacCtx = hash_init('sha256', HASH_HMAC, $macKey);
            fwrite($out, $header . $iv);
            hash_update($hmacCtx, $header . $iv);

            $chunkSize = 524288; // 512 KB
            $counterBlock = $iv;
            while (!feof($in)) {
                $chunk = fread($in, $chunkSize);
                if ($chunk === false) {
                    throw new RuntimeException('Gagal membaca stream file sumber enkripsi.');
                }
                if ($chunk === '') {
                    break;
                }
                $cipherChunk = openssl_encrypt($chunk, 'AES-256-CTR', $encKey, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, $counterBlock);
                if ($cipherChunk === false) {
                    throw new RuntimeException('Gagal mengenkripsi chunk backup (AES-256-CTR).');
                }
                fwrite($out, $cipherChunk);
                hash_update($hmacCtx, $cipherChunk);

                // Increment 128-bit counter by number of 16-byte blocks processed
                $blocks = (int) ceil(strlen($chunk) / 16);
                $counterBlock = $this->incrementCtrIv($counterBlock, $blocks);
            }

            $hmac = hash_final($hmacCtx, true);
            fwrite($out, $hmac);
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    /**
     * Dekripsi file secara streaming (mendukung format streaming SPENC2 dengan key separation + rotasi, serta legacy V1).
     */
    private function decryptFileAes256(string $sourcePath, string $destPath): void
    {
        $candidateMasterKeys = $this->resolveCandidateMasterKeys();
        $fileSize = File::size($sourcePath);
        if ($fileSize < 49) {
            throw new RuntimeException('Format file backup terenkripsi tidak valid.');
        }

        $in = fopen($sourcePath, 'rb');
        if ($in === false) {
            throw new RuntimeException('Gagal membuka file backup terenkripsi.');
        }

        $magic = fread($in, 6);
        if ($magic !== 'SPENC2') {
            fclose($in);
            // Fallback legacy V1 (AES-256-CBC) dengan dukungan rotasi kunci
            $blob = (string) File::get($sourcePath);
            $iv = substr($blob, 0, 16);
            $hmac = substr($blob, 16, 32);
            $ciphertext = substr($blob, 48);

            $matchedKey = null;
            foreach ($candidateMasterKeys as $candKey) {
                $expectedHmac = hash_hmac('sha256', $iv . $ciphertext, $candKey, true);
                if (hash_equals($expectedHmac, $hmac)) {
                    $matchedKey = $candKey;
                    break;
                }
            }
            if ($matchedKey === null) {
                throw new RuntimeException('Verifikasi HMAC file backup terenkripsi gagal (kunci salah atau file rusak).');
            }
            $plaintext = openssl_decrypt($ciphertext, 'AES-256-CBC', $matchedKey, OPENSSL_RAW_DATA, $iv);
            if ($plaintext === false) {
                throw new RuntimeException('Gagal mendekripsi file backup (AES-256-CBC).');
            }
            File::put($destPath, $plaintext);
            return;
        }

        if ($fileSize < 6 + 16 + 32) {
            fclose($in);
            throw new RuntimeException('Format file backup SPENC2 korup.');
        }

        $iv = (string) fread($in, 16);
        $cipherLen = $fileSize - 6 - 16 - 32;
        $chunkSize = 524288;

        try {
            // Pass 1: Verifikasi streaming HMAC-SHA256 (sebelum membuka file output plaintext)
            $hmacContexts = [];
            foreach ($candidateMasterKeys as $idx => $masterKey) {
                $sub = $this->deriveSubKeysV2($masterKey);
                $ctx = hash_init('sha256', HASH_HMAC, $sub['mac_key']);
                hash_update($ctx, 'SPENC2' . $iv);
                $hmacContexts[$idx] = ['ctx' => $ctx, 'enc_key' => $sub['enc_key']];
            }

            $remaining = $cipherLen;
            while ($remaining > 0) {
                $readLen = min($chunkSize, $remaining);
                $buf = fread($in, $readLen);
                if ($buf === false || strlen($buf) !== $readLen) {
                    throw new RuntimeException('Gagal membaca ciphertext saat verifikasi HMAC.');
                }
                foreach ($hmacContexts as $entry) {
                    hash_update($entry['ctx'], $buf);
                }
                $remaining -= $readLen;
            }
            $storedHmac = (string) fread($in, 32);

            $matchedEncKey = null;
            foreach ($hmacContexts as $entry) {
                $expectedHmac = hash_final($entry['ctx'], true);
                if (hash_equals($expectedHmac, $storedHmac)) {
                    $matchedEncKey = $entry['enc_key'];
                    break;
                }
            }
            if ($matchedEncKey === null) {
                throw new RuntimeException('Verifikasi HMAC file backup terenkripsi gagal (kunci salah atau file rusak).');
            }

            // Pass 2: Dekripsi streaming AES-256-CTR hanya setelah HMAC valid
            fseek($in, 22);
            $out = fopen($destPath, 'wb');
            if ($out === false) {
                throw new RuntimeException('Gagal membuat file tujuan dekripsi.');
            }
            try {
                $remaining = $cipherLen;
                $counterBlock = $iv;
                while ($remaining > 0) {
                    $readLen = min($chunkSize, $remaining);
                    $cipherChunk = fread($in, $readLen);
                    if ($cipherChunk === false || $cipherChunk === '') {
                        break;
                    }
                    $plainChunk = openssl_decrypt($cipherChunk, 'AES-256-CTR', $matchedEncKey, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, $counterBlock);
                    if ($plainChunk === false) {
                        throw new RuntimeException('Gagal mendekripsi chunk backup (AES-256-CTR).');
                    }
                    fwrite($out, $plainChunk);
                    $remaining -= strlen($cipherChunk);
                    $blocks = (int) ceil(strlen($cipherChunk) / 16);
                    $counterBlock = $this->incrementCtrIv($counterBlock, $blocks);
                }
            } finally {
                fclose($out);
            }
        } finally {
            fclose($in);
        }
    }

    private function incrementCtrIv(string $iv, int $blocks): string
    {
        if ($blocks <= 0) {
            return $iv;
        }
        $bytes = unpack('C16', $iv);
        $carry = $blocks;
        for ($i = 16; $i >= 1 && $carry > 0; $i--) {
            $sum = $bytes[$i] + ($carry & 0xFF);
            $bytes[$i] = $sum & 0xFF;
            $carry = ($carry >> 8) + ($sum >> 8);
        }
        return pack('C16', ...array_values($bytes));
    }
}
