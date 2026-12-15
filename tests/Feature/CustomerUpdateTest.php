<?php

namespace Tests\Feature;

use App\Modules\CRM\Domain\Models\Customer;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class CustomerUpdateTest extends TestCase
{
    use DatabaseTransactions;

    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $res = $this->postJson('/api/v2/auth/login', [
            'email' => 'admin@salampos.id',
            'password' => 'password123',
        ]);

        $this->token = $res->json('data.token');
    }

    public function test_admin_can_update_customer_and_credit_limit(): void
    {
        $customer = Customer::withoutGlobalScopes()->create([
            'tenant_id' => 1,
            'customer_code' => 'CUST-UPD-01',
            'customer_type' => 'individual',
            'name' => 'Pelanggan Lama',
            'phone' => '081200001111',
            'is_active' => true,
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->putJson("/api/v2/crm/customers/{$customer->id}", [
                'name' => 'Pelanggan Diperbarui',
                'customer_type' => 'business',
                'phone' => '081299998888',
                'email' => 'baru@toko.id',
                'credit_limit' => 5000000,
                'payment_term_days' => 30,
                'is_active' => true,
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.name', 'Pelanggan Diperbarui')
            ->assertJsonPath('data.customer_type', 'business')
            ->assertJsonPath('data.phone', '+6281299998888');

        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'name' => 'Pelanggan Diperbarui',
            'phone_last4' => '8888',
        ]);

        $this->assertDatabaseHas('customer_credit_profiles', [
            'customer_id' => $customer->id,
            'credit_limit' => 5000000,
        ]);
    }

    public function test_admin_can_update_individual_customer_with_zero_credit_limit(): void
    {
        $customer = Customer::withoutGlobalScopes()->create([
            'tenant_id' => 1,
            'customer_code' => 'CUST-IND-01',
            'customer_type' => 'individual',
            'name' => 'Budi',
            'is_active' => true,
        ]);

        $suffix = (string) random_int(10000000, 99999999);
        $response = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->putJson("/api/v2/crm/customers/{$customer->id}", [
                'name' => 'Budi Santoso',
                'customer_type' => 'individual',
                'phone' => '0812' . $suffix,
                'credit_limit' => 0,
                'is_active' => true,
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.name', 'Budi Santoso')
            ->assertJsonPath('data.phone', '+62812' . $suffix);
    }

    public function test_phone_normalization_handles_whatsapp_copy_paste_and_international_numbers(): void
    {
        $resId = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/crm/customers', [
                'name' => 'Pelanggan WA Test',
                'customer_type' => 'individual',
                'phone' => '+62 851-9988-7766',
            ]);

        $resId->assertStatus(201)
            ->assertJsonPath('data.phone', '+6285199887766')
            ->assertJsonPath('data.phone_last4', '7766');

        $resMy = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/crm/customers', [
                'name' => 'Pelanggan Malaysia Test',
                'customer_type' => 'individual',
                'phone' => '+60 12-998 7766',
            ]);

        $resMy->assertStatus(201)
            ->assertJsonPath('data.phone', '+60129987766')
            ->assertJsonPath('data.phone_last4', '7766');

        // Duplikat dengan format lokal 0851... harus ditolak karena sama dengan +6285199887766
        $resDup = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/crm/customers', [
                'name' => 'Pelanggan Duplikat Test',
                'customer_type' => 'individual',
                'phone' => '085199887766',
            ]);

        $resDup->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_DUPLICATE_PHONE');
    }

    public function test_admin_can_assign_and_update_customer_tier(): void
    {
        $resCreate = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/crm/customers', [
                'name' => 'Member Silver Baru',
                'customer_type' => 'individual',
                'tier' => 'Silver',
                'phone' => '+62 812-7777-8888',
            ]);

        $resCreate->assertStatus(201)
            ->assertJsonPath('data.groups.0.group_name', 'Silver');

        $custId = $resCreate->json('data.id');

        $resUpdate = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->putJson("/api/v2/crm/customers/{$custId}", [
                'name' => 'Member Gold VIP',
                'customer_type' => 'individual',
                'tier' => 'Gold',
                'phone' => '+6281277778888',
            ]);

        $resUpdate->assertStatus(200)
            ->assertJsonPath('data.groups.0.group_name', 'Gold');
    }
}
