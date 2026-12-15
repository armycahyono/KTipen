<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TenantRegistrationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_new_store_can_register_and_immediately_operate_and_login(): void
    {
        $uniqueEmail = 'owner-' . uniqid() . '@tokobarokah.id';

        $res = $this->postJson('/api/v2/auth/register-tenant', [
            'owner_name' => 'Hendra Wijaya',
            'email' => $uniqueEmail,
            'phone' => '081234567788',
            'password' => 'Rahasia123!',
            'store_name' => 'Toko Barokah Jaya',
            'business_type' => 'wholesale',
            'city' => 'Surabaya',
            'plan_code' => 'trial',
        ]);

        $res->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.user.email', $uniqueEmail)
            ->assertJsonPath('data.user.role', 'owner')
            ->assertJsonPath('data.tenant.name', 'Toko Barokah Jaya')
            ->assertJsonPath('data.subscription.status', 'trial');

        $token = (string) $res->json('data.token');
        $tenantId = (int) $res->json('data.tenant.id');
        $branchId = (int) $res->json('data.branch.id');
        $userId = (int) $res->json('data.user.id');

        $this->assertNotEmpty($token);

        // Pastikan seluruh tabel inti tenant terisi
        $this->assertDatabaseHas('tenants', ['id' => $tenantId, 'owner_user_id' => $userId]);
        $this->assertDatabaseHas('branches', ['id' => $branchId, 'tenant_id' => $tenantId, 'is_main_branch' => 1]);
        $this->assertDatabaseHas('warehouses', ['tenant_id' => $tenantId, 'branch_id' => $branchId, 'is_default' => 1]);
        $this->assertDatabaseHas('tenant_users', ['tenant_id' => $tenantId, 'user_id' => $userId, 'membership_status' => 'active']);
        $this->assertDatabaseHas('user_branch_access', ['tenant_id' => $tenantId, 'user_id' => $userId, 'branch_id' => $branchId]);
        $this->assertDatabaseHas('tenant_subscriptions', ['tenant_id' => $tenantId, 'status' => 'trial']);
        $this->assertDatabaseHas('customers', ['tenant_id' => $tenantId, 'customer_code' => 'CUST-GUEST']);
        $this->assertDatabaseHas('cash_registers', ['tenant_id' => $tenantId, 'branch_id' => $branchId]);
        $this->assertDatabaseHas('payment_methods', ['tenant_id' => $tenantId, 'code' => 'CASH']);
        $this->assertDatabaseHas('chart_of_accounts', ['tenant_id' => $tenantId, 'account_code' => '1-1100']);
        $this->assertDatabaseHas('loyalty_programs', ['tenant_id' => $tenantId, 'is_active' => 1]);

        // Isolasi Multi-Tenant: Toko baru hanya melihat gudangnya sendiri & 0 stok/produk dari toko lain
        $whRes = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v2/inventory/warehouses');
        $whRes->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.tenant_id', $tenantId);

        $balRes = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v2/inventory/balances');
        $balRes->assertStatus(200)
            ->assertJsonCount(0, 'data.data');

        $prodRes = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v2/catalog/products?mode=pos');
        $prodRes->assertStatus(200)
            ->assertJsonCount(0, 'data');

        // Pemilik toko baru langsung bisa buka shift kasir (meski client kirim cash_register_id = 1)
        $shiftRes = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v2/pos/shifts/open', [
                'branch_id' => $branchId,
                'cash_register_id' => 1,
                'opening_cash' => 200000,
            ]);
        $shiftRes->assertStatus(201);

        // Pemilik toko baru bisa logout & login ulang lewat /auth/login
        $loginRes = $this->postJson('/api/v2/auth/login', [
            'email' => $uniqueEmail,
            'password' => 'Rahasia123!',
        ]);

        $loginRes->assertStatus(200)
            ->assertJsonPath('data.tenant.id', $tenantId)
            ->assertJsonPath('data.branch.id', $branchId)
            ->assertJsonPath('data.role', 'owner');
    }

    public function test_register_tenant_rejects_duplicate_email(): void
    {
        $existingEmail = (string) DB::table('users')->value('email');

        $res = $this->postJson('/api/v2/auth/register-tenant', [
            'owner_name' => 'Duplikat Owner',
            'email' => $existingEmail,
            'password' => 'Password123!',
            'store_name' => 'Toko Ganda',
        ]);

        $res->assertStatus(422);
    }
}
