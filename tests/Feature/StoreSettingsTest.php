<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StoreSettingsTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::where('email', 'owner@salampos.id')->firstOrFail();

        // Pastikan kuota cabang/kasir Tenant 1 memadai di dalam transaksi test ini
        foreach (['addon_extra_branches' => '10', 'addon_extra_cashiers' => '10'] as $key => $val) {
            DB::table('tenant_settings')->updateOrInsert(
                ['tenant_id' => 1, 'setting_key' => $key],
                [
                    'setting_value' => $val,
                    'setting_type' => 'integer',
                    'is_encrypted' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }
    }

    /**
     * Buat tenant terisolasi beserta satu user anggota aktif.
     *
     * @return array{0: int, 1: User}
     */
    protected function createTenantWithMember(string $suffix, string $role): array
    {
        $tenantId = DB::table('tenants')->insertGetId([
            'name' => 'Toko Uji ' . $suffix,
            'slug' => 'toko-uji-' . $suffix,
            'business_code' => 'SLM-' . strtoupper($suffix),
            'email' => 'toko-' . $suffix . '@example.test',
            'phone' => '081200000000',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::factory()->create([
            'name' => 'Staf ' . $suffix,
            'email' => 'staf-' . $suffix . '@example.test',
            'role' => $role,
            'status' => 'active',
        ]);

        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $user->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$tenantId, $user];
    }

    public function test_admin_can_read_and_update_store_profile_branches_shift_and_tax(): void
    {
        // 1. Get all store settings
        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v2/saas/store-settings')
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => ['profile', 'branches', 'employees', 'shift_settings', 'tax_settings'],
            ]);

        // 2. Update store profile
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v2/saas/store-settings/profile', [
                'name' => 'SalamPOS Utama Baru',
                'slogan' => 'Belanja Berkah Setiap Hari',
                'email' => 'toko@salampos.id',
                'phone' => '081234567890',
                'address' => 'Jl. Jend. Sudirman No. 1',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.profile.name', 'SalamPOS Utama Baru')
            ->assertJsonPath('data.profile.slogan', 'Belanja Berkah Setiap Hari');

        // 3. Create branch with manager (pastikan kuota cabang & gudang cukup untuk pengujian ini)
        $entPlanId = DB::table('subscription_plans')->where('code', 'ENTERPRISE')->value('id');
        if ($entPlanId) {
            DB::table('tenant_subscriptions')->insert([
                'tenant_id' => $this->admin->tenant_id,
                'subscription_plan_id' => $entPlanId,
                'start_date' => now(),
                'end_date' => now()->addYear(),
                'billing_cycle' => 'yearly',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            \Illuminate\Support\Facades\Cache::flush();
        }
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v2/saas/store-settings/branches', [
                'name' => 'Cabang Surabaya',
                'phone' => '0315551234',
                'address' => 'Jl. Tunjungan No. 10',
                'manager_name' => 'Pak Hendra',
            ])
            ->assertStatus(201);

        // 4. Update shift settings
        $this->actingAs($this->admin, 'sanctum')
            ->putJson('/api/v2/saas/store-settings/shift', [
                'require_open_shift' => true,
                'default_opening_cash' => 300000,
                'variance_tolerance' => 10000,
                'blind_close' => true,
                'require_variance_note' => true,
                'shifts' => [
                    ['name' => 'Shift Pagi', 'start_time' => '07:00', 'end_time' => '15:00'],
                ],
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.blind_close', true);

        // 5. Update tax settings
        $this->actingAs($this->admin, 'sanctum')
            ->putJson('/api/v2/saas/store-settings/tax', [
                'tax_enabled' => true,
                'tax_name' => 'PPN',
                'tax_rate' => 11,
                'tax_inclusive' => false,
                'rounding_mode' => 100,
                'rounding_label' => 'Infaq / Donasi',
                'rounding_direction' => 'ceil',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.rounding_mode', 100)
            ->assertJsonPath('data.rounding_label', 'Infaq / Donasi')
            ->assertJsonPath('data.rounding_direction', 'ceil');

        // 6. Finance tax & rounding summary endpoint
        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v2/finance/reports/tax-rounding-summary')
            ->assertStatus(200)
            ->assertJsonPath('data.rounding_label', 'Infaq / Donasi');
    }

    public function test_cashier_cannot_mutate_store_settings(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);

        $this->actingAs($cashier, 'sanctum')
            ->putJson('/api/v2/saas/store-settings/shift', [
                'require_open_shift' => false,
                'default_opening_cash' => 0,
                'variance_tolerance' => 0,
                'blind_close' => false,
                'require_variance_note' => false,
                'shifts' => [['name' => 'Shift', 'start_time' => '08:00', 'end_time' => '17:00']],
            ])
            ->assertStatus(403);
    }

    public function test_employee_list_only_contains_active_tenant_members(): void
    {
        $suffix = substr((string) uniqid(), -7);
        [, $foreignStaff] = $this->createTenantWithMember($suffix, 'cashier');

        $localStaff = User::factory()->create([
            'email' => 'karyawan-lokal-' . $suffix . '@example.test',
            'role' => 'cashier',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => 1,
            'user_id' => $localStaff->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v2/saas/store-settings')
            ->assertStatus(200);

        $employeeIds = collect($response->json('data.employees'))->pluck('id');

        $this->assertTrue($employeeIds->contains($localStaff->id), 'Karyawan tenant sendiri harus tampil.');
        $this->assertFalse($employeeIds->contains($foreignStaff->id), 'Karyawan tenant lain tidak boleh tampil.');
    }

    public function test_employee_list_scopes_to_requested_tenant_header(): void
    {
        $suffix = substr((string) uniqid(), -7);
        [$otherTenantId, $otherStaff] = $this->createTenantWithMember($suffix, 'owner');

        $localStaff = User::factory()->create([
            'email' => 'karyawan-lokal2-' . $suffix . '@example.test',
            'role' => 'cashier',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => 1,
            'user_id' => $localStaff->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($otherStaff, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $otherTenantId)
            ->getJson('/api/v2/saas/store-settings')
            ->assertStatus(200);

        $employeeIds = collect($response->json('data.employees'))->pluck('id');

        $this->assertTrue($employeeIds->contains($otherStaff->id));
        $this->assertFalse($employeeIds->contains($localStaff->id));
    }

    public function test_created_employee_is_linked_to_tenant_and_foreign_employee_cannot_be_updated(): void
    {
        $suffix = substr((string) uniqid(), -7);
        $newEmail = 'karyawan-baru-' . $suffix . '@example.test';

        $createResponse = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v2/saas/store-settings/employees', [
                'name' => 'Kasir Baru ' . $suffix,
                'email' => $newEmail,
                'role' => 'cashier',
                'password' => 'rahasia123',
            ])
            ->assertStatus(201);

        $newUserId = (int) $createResponse->json('data.id');

        $this->assertDatabaseHas('tenant_users', [
            'tenant_id' => 1,
            'user_id' => $newUserId,
            'membership_status' => 'active',
        ]);

        [, $foreignStaff] = $this->createTenantWithMember($suffix . 'b', 'cashier');

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v2/saas/store-settings/employees/{$foreignStaff->id}", [
                'name' => 'Diambil Alih',
                'role' => 'admin',
                'status' => 'active',
            ])
            ->assertStatus(404);

        $this->assertDatabaseHas('users', [
            'id' => $foreignStaff->id,
            'name' => $foreignStaff->name,
        ]);
    }

    public function test_employee_all_branches_and_unified_edit_with_password_confirmation(): void
    {
        $suffix = substr((string) uniqid(), -7);
        $email = 'kasir-semua-' . $suffix . '@example.test';
        $updatedEmail = 'kasir-updated-' . $suffix . '@example.test';

        // 1. Buat cabang kedua untuk memastikan karyawan "Semua Cabang" bisa login ke cabang manapun
        $branch2Id = DB::table('branches')->insertGetId([
            'tenant_id' => 1,
            'name' => 'Cabang Kedua ' . $suffix,
            'branch_code' => 'BR2-' . $suffix,
            'branch_type' => 'store',
            'status' => 'active',
            'is_main_branch' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 2. Buat karyawan dengan branch_id = null (Semua Cabang)
        $createResponse = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v2/saas/store-settings/employees', [
                'name' => 'Kasir Multi Cabang',
                'email' => $email,
                'phone' => '081234567890',
                'role' => 'cashier',
                'branch_id' => null,
                'password' => 'rahasia123',
                'password_confirmation' => 'rahasia123',
            ])
            ->assertStatus(201);

        $empId = (int) $createResponse->json('data.id');

        $this->assertDatabaseHas('user_branch_access', [
            'tenant_id' => 1,
            'user_id' => $empId,
            'branch_id' => $branch2Id,
        ]);

        // 3. Login ke cabang kedua harus berhasil
        $this->postJson('/api/v2/auth/login', [
            'email' => $email,
            'password' => 'rahasia123',
            'branch_id' => $branch2Id,
        ])->assertStatus(200);

        // 4. Edit email, cabang spesifik, dan password + konfirmasi sekaligus
        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v2/saas/store-settings/employees/{$empId}", [
                'name' => 'Kasir Cabang 2',
                'email' => $updatedEmail,
                'phone' => '089876543210',
                'role' => 'supervisor',
                'status' => 'active',
                'branch_id' => $branch2Id,
                'password' => 'baru12345',
                'password_confirmation' => 'baru12345',
            ])
            ->assertStatus(200);

        $this->assertDatabaseHas('users', [
            'id' => $empId,
            'email' => $updatedEmail,
            'role' => 'supervisor',
        ]);
        $this->assertDatabaseHas('user_branch_access', [
            'tenant_id' => 1,
            'user_id' => $empId,
            'branch_id' => $branch2Id,
        ]);

        // 5. Kembalikan ke "Semua Cabang" (branch_id = null)
        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v2/saas/store-settings/employees/{$empId}", [
                'name' => 'Kasir Cabang Semua',
                'email' => $updatedEmail,
                'role' => 'supervisor',
                'status' => 'active',
                'branch_id' => null,
            ])
            ->assertStatus(200);

        $this->assertDatabaseHas('user_branch_access', [
            'tenant_id' => 1,
            'user_id' => $empId,
            'branch_id' => $branch2Id,
        ]);
    }
}
