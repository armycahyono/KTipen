<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthLoginTest extends TestCase
{
    use DatabaseTransactions;

    public function test_super_admin_can_login_without_tenant_membership(): void
    {
        $user = User::create([
            'name' => 'Super Admin Test',
            'email' => 'superadmin.test@salam.id',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        $response = $this->postJson('/api/v2/auth/login', [
            'email' => 'superadmin.test@salam.id',
            'password' => 'StrongPassword123!',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.role', 'super_admin')
            ->assertJsonPath('data.user.role', 'super_admin')
            ->assertJsonPath('data.tenant', null)
            ->assertJsonPath('data.abilities', ['platform:admin', 'role:super_admin']);

        $this->assertNotEmpty($response->json('data.token'));
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_store_admin_can_login_and_receives_admin_role(): void
    {
        $response = $this->postJson('/api/v2/auth/login', [
            'email' => 'admin@salampos.id',
            'password' => 'password123',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.role', 'admin')
            ->assertJsonPath('data.user.role', 'admin')
            ->assertJsonPath('data.tenant.slug', 'demo-store');

        $this->assertContains('admin', $response->json('data.roles'));
    }

    public function test_login_fails_with_invalid_credentials(): void
    {
        $response = $this->postJson('/api/v2/auth/login', [
            'email' => 'admin@salampos.id',
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(401)
            ->assertJsonPath('error_code', 'ERR_INVALID_CREDENTIALS');
    }
}
