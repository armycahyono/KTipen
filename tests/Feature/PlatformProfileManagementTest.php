<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PlatformProfileManagementTest extends TestCase
{
    use DatabaseTransactions;

    public function test_platform_staff_can_view_and_update_own_profile_and_password(): void
    {
        $support = User::factory()->create([
            'name' => 'Staf Support Lama',
            'email' => 'support-prof-' . uniqid() . '@salam.id',
            'phone' => '081200001111',
            'password' => Hash::make('OldSecret123!'),
            'role' => 'platform_support',
            'status' => 'active',
        ]);

        $token = $support->createToken('platform-ui', ['platform:support'])->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v2/auth/me')
            ->assertStatus(200)
            ->assertJsonPath('data.user.email', $support->email)
            ->assertJsonPath('data.user.phone', '081200001111');

        // Ganti sandi dengan current_password salah -> 422
        $this->withHeader('Authorization', "Bearer {$token}")
            ->putJson('/api/v2/auth/me', [
                'name' => 'Staf Support Baru',
                'phone' => '081299998888',
                'current_password' => 'WrongPassword!',
                'new_password' => 'NewSecret123!',
                'new_password_confirmation' => 'NewSecret123!',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_INVALID_CURRENT_PASSWORD');

        // Ganti nama, nomor HP, dan sandi valid -> 200
        $this->withHeader('Authorization', "Bearer {$token}")
            ->putJson('/api/v2/auth/me', [
                'name' => 'Staf Support Baru',
                'phone' => '081299998888',
                'current_password' => 'OldSecret123!',
                'new_password' => 'NewSecret123!',
                'new_password_confirmation' => 'NewSecret123!',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.user.name', 'Staf Support Baru')
            ->assertJsonPath('data.user.phone', '081299998888');

        $fresh = $support->fresh();
        $this->assertTrue(Hash::check('NewSecret123!', $fresh->password));
    }

    public function test_super_admin_can_reassign_platform_account_and_revoke_old_tokens(): void
    {
        $superAdmin = User::factory()->create([
            'email' => 'super-team-' . uniqid() . '@salam.id',
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        $departingStaff = User::factory()->create([
            'name' => 'Karyawan Keluar',
            'email' => 'keluar-' . uniqid() . '@salam.id',
            'phone' => '081111111111',
            'password' => Hash::make('OldPass123!'),
            'role' => 'platform_finance',
            'status' => 'active',
        ]);

        // Karyawan lama masih memegang token aktif
        $departingStaff->createToken('old-session', ['platform:finance']);
        $this->assertGreaterThan(0, DB::table('personal_access_tokens')->where('tokenable_id', $departingStaff->id)->count());

        $newEmail = 'pengganti-' . uniqid() . '@salam.id';

        $this->actingAs($superAdmin, 'sanctum')
            ->putJson("/api/v2/platform/team/{$departingStaff->id}", [
                'name' => 'Karyawan Pengganti',
                'email' => $newEmail,
                'phone' => '082222222222',
                'password' => 'NewEmployee123!',
                'role' => 'platform_finance',
                'status' => 'active',
            ])
            ->assertStatus(200);

        $updated = $departingStaff->fresh();
        $this->assertSame('Karyawan Pengganti', $updated->name);
        $this->assertSame($newEmail, $updated->email);
        $this->assertSame('082222222222', $updated->phone);
        $this->assertTrue(Hash::check('NewEmployee123!', $updated->password));

        // Token lama karyawan yang keluar otomatis dicabut
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $departingStaff->id)->count());
    }
}
