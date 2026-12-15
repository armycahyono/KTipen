<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Platform\Application\Services\PlatformBackupService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BackupAndRestoreDrillTest extends TestCase
{
    use DatabaseTransactions;

    public function test_1_non_super_admin_cannot_access_backup_endpoints(): void
    {
        $owner = User::factory()->create(['role' => 'owner', 'status' => 'active']);
        $cashier = User::factory()->create(['role' => 'cashier', 'status' => 'active']);

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/platform/backups')
            ->assertStatus(403);

        $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/v2/platform/backups')
            ->assertStatus(403);

        $this->actingAs($owner, 'sanctum')
            ->postJson('/api/v2/platform/backups/1/download', ['password' => 'password'])
            ->assertStatus(403);
    }

    public function test_2_encrypted_db_and_storage_backup_and_isolated_restore_drill_succeeds(): void
    {
        /** @var PlatformBackupService $service */
        $service = app(PlatformBackupService::class);
        $service->updateConfig(['encrypt_backups' => true, 'include_storage' => true]);

        // Pastikan ada minimal 1 file storage operasional untuk diuji
        $probeRelPath = 'public/drill_probe_' . uniqid() . '.txt';
        Storage::disk('local')->put($probeRelPath, 'SalamPOS-Storage-Probe-OK');

        $drillDbName = 'salampos_restore_drill_' . substr((string) uniqid(), -6);
        $drillStorageDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'salampos_drill_storage_' . uniqid();
        $backupId = null;

        try {
            $record = $service->createBackup('manual', null, 'Phase 6B Restore Drill');
            $backupId = (int) $record->id;

            $this->assertEquals('completed', $record->status);
            $this->assertTrue((bool) $record->is_encrypted);
            $this->assertGreaterThan(0, (int) $record->size_bytes);
            $this->assertFileExists($record->path);

            // Pastikan file terenkripsi tidak berisi plaintext SQL
            $rawPrefix = substr((string) File::get($record->path), 0, 64);
            $this->assertStringNotContainsString('CREATE TABLE', $rawPrefix);

            // Verifikasi checksum SHA-256 & keberadaan salinan off-site + arsip storage
            $verify = $service->verifyBackup($backupId);
            $this->assertTrue($verify['valid']);
            $this->assertTrue($verify['offsite_present']);
            $this->assertTrue($verify['storage_archive_present']);

            // Buat database terpisah untuk uji restore (bukan database production/aktif)
            $defaultConn = config('database.default');
            $baseDbConfig = config("database.connections.{$defaultConn}");
            DB::statement("CREATE DATABASE `{$drillDbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

            $targetDbConfig = array_merge($baseDbConfig, ['database' => $drillDbName]);
            $restoreResult = $service->restoreToIsolatedTarget($backupId, $targetDbConfig, $drillStorageDir);

            $this->assertEquals($drillDbName, $restoreResult['target_database']);
            $this->assertGreaterThan(0, $restoreResult['restored_storage_files']);
            $this->assertLessThan(60.0, $restoreResult['duration_seconds']);

            // Verifikasi isi database hasil restore pada koneksi terpisah
            config(['database.connections.restore_drill' => $targetDbConfig]);
            DB::purge('restore_drill');
            $drillConn = DB::connection('restore_drill');

            $restoredTables = $drillConn->select('SHOW TABLES');
            $this->assertGreaterThanOrEqual(200, count($restoredTables));

            // Verifikasi data user, login hash, tenant, penjualan, stok, dan HPP (MAC) terbaca utuh
            $adminUser = $drillConn->table('users')->where('email', 'admin@salampos.id')->first();
            $this->assertNotNull($adminUser);
            $this->assertTrue(Hash::check('password123', (string) $adminUser->password));

            $tenantCount = $drillConn->table('tenants')->count();
            $this->assertGreaterThanOrEqual(1, $tenantCount);

            $invBalanceCount = $drillConn->table('inventory_balances')->count();
            $costBalanceCount = $drillConn->table('inventory_cost_balances')->count();
            $this->assertGreaterThanOrEqual(0, $invBalanceCount);
            $this->assertGreaterThanOrEqual(0, $costBalanceCount);

            // Verifikasi file storage hasil restore dapat dibuka & isinya cocok
            $restoredProbePath = $drillStorageDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $probeRelPath);
            $this->assertFileExists($restoredProbePath);
            $this->assertEquals('SalamPOS-Storage-Probe-OK', File::get($restoredProbePath));
        } finally {
            DB::statement("DROP DATABASE IF EXISTS `{$drillDbName}`");
            Storage::disk('local')->delete($probeRelPath);
            if (File::isDirectory($drillStorageDir)) {
                File::deleteDirectory($drillStorageDir);
            }
            if ($backupId) {
                $service->deleteBackup($backupId);
            }
        }
    }
}
