<?php

namespace App\Modules\Platform\Application\Console;

use App\Modules\Platform\Application\Services\PlatformBackupService;
use Illuminate\Console\Command;

class RunPlatformBackupCommand extends Command
{
    protected $signature = 'salampos:backup {--type=scheduled : Jenis backup (scheduled/manual)} {--notes= : Catatan backup}';

    protected $description = 'Membuat backup database penuh SalamPOS terkompresi (.sql.gz) dan membersihkan retensi lama.';

    public function handle(PlatformBackupService $backupService): int
    {
        $type = (string) $this->option('type');
        $config = $backupService->getConfig();

        if ($type === 'scheduled' && empty($config['auto_backup_enabled'])) {
            $this->info('Backup otomatis dinonaktifkan pada konfigurasi Console.');

            return self::SUCCESS;
        }

        $this->info('Memulai proses backup database SalamPOS...');
        $record = $backupService->createBackup(
            type: $type,
            userId: null,
            notes: $this->option('notes') ?: 'Backup otomatis terjadwal'
        );

        $this->info("Backup selesai: {$record->filename} (" . number_format((int) $record->size_bytes) . ' bytes)');

        return self::SUCCESS;
    }
}
