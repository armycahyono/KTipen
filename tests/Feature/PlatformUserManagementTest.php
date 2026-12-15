<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PlatformUserManagementTest extends TestCase
{
    use DatabaseTransactions;

    public function test_super_admin_can_list_inspect_block_revoke_reset_and_view_user_activity(): void
    {
        $sfx = substr((string) uniqid(), -6);

        $superAdmin = User::factory()->create([
            'email' => "sa-um-{$sfx}@example.test",
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        $owner = User::factory()->create([
            'name' => "Pemilik Toko {$sfx}",
            'email' => "owner-um-{$sfx}@example.test",
            'role' => 'owner',
            'status' => 'active',
            'last_login_at' => now(),
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko UM {$sfx}",
            'slug' => "toko-um-{$sfx}",
            'business_code' => 'UM-' . strtoupper($sfx),
            'email' => "toko-um-{$sfx}@example.test",
            'phone' => '081200000000',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'owner_user_id' => $owner->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $owner->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Buat 1 sesi token aktif untuk owner
        $owner->createToken('POS Kasir Tablet');

        // 1. Non-platform user (owner) ditolak mengakses /api/v2/platform/users -> 403
        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/platform/users')
            ->assertStatus(403);

        // 2. Super Admin dapat melihat daftar pengguna toko (tidak termasuk super_admin)
        $listRes = $this->actingAs($superAdmin, 'sanctum')
            ->getJson('/api/v2/platform/users?search=' . urlencode($owner->email))
            ->assertStatus(200);

        $ids = collect($listRes->json('data.items'))->pluck('id');
        $this->assertTrue($ids->contains($owner->id));
        $this->assertFalse($ids->contains($superAdmin->id));

        // 3. Detail pengguna memuat tenant & sesi aktif
        $this->actingAs($superAdmin, 'sanctum')
            ->getJson("/api/v2/platform/users/{$owner->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.user.email', $owner->email)
            ->assertJsonCount(1, 'data.sessions');

        // 4. Blokir akun otomatis mencabut token aktif & menulis activity_logs
        $this->actingAs($superAdmin, 'sanctum')
            ->postJson("/api/v2/platform/users/{$owner->id}/status", [
                'status' => 'suspended',
                'reason' => 'Aktivitas mencurigakan terdeteksi',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'suspended')
            ->assertJsonPath('data.revoked_tokens_count', 1);

        $this->assertEquals(0, $owner->tokens()->count());

        // 5. Reset password darurat berhasil
        $this->actingAs($superAdmin, 'sanctum')
            ->postJson("/api/v2/platform/users/{$owner->id}/reset-password", [
                'password' => 'BaruAman123!',
                'password_confirmation' => 'BaruAman123!',
                'reason' => 'Tiket #991',
            ])
            ->assertStatus(200);

        $this->assertTrue(Hash::check('BaruAman123!', $owner->fresh()->password));

        // 6. User Activity endpoint mengembalikan ringkasan & daftar aktivitas
        $this->actingAs($superAdmin, 'sanctum')
            ->getJson('/api/v2/platform/user-activity')
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'summary' => ['total_users', 'active_users', 'inactive_30d_users', 'blocked_users', 'active_sessions_total'],
                    'users_per_tenant',
                    'recent_logins',
                    'inactive_users',
                    'recent_activities',
                ],
            ]);
    }
}
