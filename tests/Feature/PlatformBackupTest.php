<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PlatformBackupTest extends TestCase
{
    public function test_non_super_admin_cannot_access_backup_endpoints(): void
    {
        $cashier = User::where('role', 'cashier')->firstOrFail();
        Sanctum::actingAs($cashier);

        $this->getJson('/api/v2/platform/backups')->assertStatus(403);
        $this->postJson('/api/v2/platform/backups')->assertStatus(403);
        $this->putJson('/api/v2/platform/backups/config', [
            'auto_backup_enabled' => true,
            'schedule_time' => '02:00',
            'retention_days' => 14,
            'encrypt_backups' => false,
        ])->assertStatus(403);
    }

    public function test_super_admin_can_create_verify_and_delete_backup_with_password_check(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $superAdmin->password = Hash::make('secret123');
        $superAdmin->save();

        Sanctum::actingAs($superAdmin);

        // 1. Fetch overview
        $this->getJson('/api/v2/platform/backups')
            ->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonStructure([
                'data' => ['backups', 'config', 'stats'],
            ]);

        // 2. Update config
        $this->putJson('/api/v2/platform/backups/config', [
            'auto_backup_enabled' => true,
            'schedule_time' => '03:30',
            'retention_days' => 14,
            'encrypt_backups' => false,
        ])->assertStatus(200)
          ->assertJsonPath('data.schedule_time', '03:30');

        // 3. Create manual backup
        $createRes = $this->postJson('/api/v2/platform/backups', [
            'notes' => 'Automated feature test backup',
        ]);
        $createRes->assertStatus(201)->assertJsonPath('status', 'success');
        $backupId = (int) $createRes->json('data.id');
        $this->assertGreaterThan(0, $backupId);

        // 4. Verify checksum SHA-256
        $this->postJson("/api/v2/platform/backups/{$backupId}/verify")
            ->assertStatus(200)
            ->assertJsonPath('data.valid', true);

        // 5. Download with wrong password must fail (422)
        $this->postJson("/api/v2/platform/backups/{$backupId}/download", [
            'password' => 'wrong-pass',
        ])->assertStatus(422);

        // 6. Download with right password succeeds
        $this->post("/api/v2/platform/backups/{$backupId}/download", [
            'password' => 'secret123',
        ])->assertStatus(200);

        // 7. Delete with wrong password must fail (422)
        $this->deleteJson("/api/v2/platform/backups/{$backupId}", [
            'password' => 'wrong-pass',
        ])->assertStatus(422);

        // 8. Delete with right password succeeds & cleans up
        $this->deleteJson("/api/v2/platform/backups/{$backupId}", [
            'password' => 'secret123',
        ])->assertStatus(200);
    }
}
