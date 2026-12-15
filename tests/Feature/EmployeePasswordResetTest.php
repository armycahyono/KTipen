<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EmployeePasswordResetTest extends TestCase
{
    use DatabaseTransactions;

    public function test_cashier_cannot_reset_employee_password(): void
    {
        $cashier = User::where('role', 'cashier')->firstOrFail();
        Sanctum::actingAs($cashier);

        $this->postJson("/api/v2/saas/store-settings/employees/{$cashier->id}/reset-password", [
            'password' => 'newpass123',
            'password_confirmation' => 'newpass123',
        ])->assertStatus(403);
    }

    public function test_owner_can_reset_employee_password_and_revoke_active_tokens(): void
    {
        $owner = User::where('role', 'owner')->firstOrFail();
        $cashier = User::where('role', 'cashier')->firstOrFail();

        // Buat token aktif untuk kasir sebelum password direset
        $cashier->createToken('test-pos-device');
        $this->assertGreaterThan(0, $cashier->tokens()->count());

        Sanctum::actingAs($owner);

        $res = $this->postJson("/api/v2/saas/store-settings/employees/{$cashier->id}/reset-password", [
            'password' => 'KasirBaru2026!',
            'password_confirmation' => 'KasirBaru2026!',
        ]);

        $res->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $cashier->refresh();
        $this->assertTrue(Hash::check('KasirBaru2026!', $cashier->password));
        $this->assertSame(0, $cashier->tokens()->count());
    }
}
