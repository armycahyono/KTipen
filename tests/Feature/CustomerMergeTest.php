<?php

namespace Tests\Feature;

use App\Modules\CRM\Domain\Models\Customer;
use App\Modules\CRM\Domain\Models\CustomerMergeLog;
use App\Modules\CRM\Domain\Models\LoyaltyAccount;
use App\Modules\CRM\Domain\Models\LoyaltyProgram;
use App\Modules\CRM\Domain\Models\LoyaltyTransaction;
use App\Modules\Sales\Domain\Models\Sale;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CustomerMergeTest extends TestCase
{
    protected string $token;
    protected int $tenantId = 1;
    protected int $branchId = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $response = $this->postJson('/api/v2/auth/login', [
            'email' => 'kasir@salampos.id',
            'password' => 'password123',
        ]);

        $response->assertStatus(200);
        $this->token = $response->json('data.token');
    }

    /**
     * Test 1: Berhasil menggabungkan 2 pelanggan duplikat (mengalihkan penjualan & poin)
     */
    public function test_can_merge_duplicate_customers_and_transfer_sales_and_points(): void
    {
        // 1. Buat Customer Sumber (A)
        $customerA = Customer::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantId,
            'customer_code' => 'CUST-SRC-' . uniqid(),
            'customer_type' => 'individual',
            'name' => 'Budi Duplikat ' . uniqid(),
            'phone' => '0812' . rand(10000000, 99999999),
            'is_general_guest' => false,
            'is_active' => true,
        ]);

        // 2. Buat Customer Target (B)
        $customerB = Customer::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantId,
            'customer_code' => 'CUST-TGT-' . uniqid(),
            'customer_type' => 'individual',
            'name' => 'Budi Utama ' . uniqid(),
            'phone' => '0813' . rand(10000000, 99999999),
            'is_general_guest' => false,
            'is_active' => true,
        ]);

        // 3. Buat loyalty program aktif & akun loyalty untuk A & B
        $program = LoyaltyProgram::withoutGlobalScopes()->firstOrCreate(
            ['tenant_id' => $this->tenantId, 'is_active' => true],
            [
                'name' => 'Salam Reward Standar',
                'earn_rate_currency_per_point' => 10000,
                'redeem_rate_currency_per_point' => 100,
                'min_redeem_points' => 10,
                'is_active' => true,
            ]
        );

        $accA = LoyaltyAccount::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantId,
            'customer_id' => $customerA->id,
            'loyalty_program_id' => $program->id,
            'current_points' => 50,
            'lifetime_points' => 50,
            'redeemed_points' => 0,
        ]);

        $accB = LoyaltyAccount::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantId,
            'customer_id' => $customerB->id,
            'loyalty_program_id' => $program->id,
            'current_points' => 20,
            'lifetime_points' => 20,
            'redeemed_points' => 0,
        ]);

        // 4. Buat riwayat transaksi penjualan untuk Customer A
        $sale = Sale::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantId,
            'branch_id' => $this->branchId,
            'warehouse_id' => 1,
            'user_id' => 2,
            'customer_id' => $customerA->id,
            'invoice_number' => 'INV-MRG-' . uniqid(),
            'sale_date' => now(),
            'order_type' => 'dine_in',
            'subtotal' => 100000,
            'discount_amount' => 0,
            'tax_amount' => 11000,
            'additional_charges_amount' => 0,
            'rounding_amount' => 0,
            'grand_total' => 111000,
            'paid_amount' => 111000,
            'change_amount' => 0,
            'payment_status' => 'paid',
            'status' => 'completed',
        ]);

        // 5. Eksekusi Merge via API
        $res = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->withHeader('X-Tenant-ID', (string) $this->tenantId)
            ->postJson('/api/v2/crm/customers/merge', [
                'source_customer_id' => $customerA->id,
                'target_customer_id' => $customerB->id,
                'reason' => 'Penggabungan nomor telepon ganda milik pelanggan yang sama',
            ]);

        $res->assertStatus(200);
        $res->assertJsonPath('status', 'success');

        // 6. Verifikasi database setelah merge
        // A dinonaktifkan dan menunjuk ke B
        $reloadedA = Customer::withoutGlobalScopes()->find($customerA->id);
        $this->assertFalse((bool) $reloadedA->is_active);
        $this->assertEquals($customerB->id, $reloadedA->merged_to_id);
        $this->assertNotNull($reloadedA->merged_at);

        // Penjualan milik A sekarang ber-customer_id B
        $reloadedSale = Sale::withoutGlobalScopes()->find($sale->id);
        $this->assertEquals($customerB->id, $reloadedSale->customer_id);

        // Akun loyalty B menerima 50 poin dari A (20 + 50 = 70)
        $reloadedAccB = LoyaltyAccount::withoutGlobalScopes()->find($accB->id);
        $this->assertEquals(70, (int) $reloadedAccB->current_points);

        // Akun loyalty A saldonya 0
        $reloadedAccA = LoyaltyAccount::withoutGlobalScopes()->find($accA->id);
        $this->assertEquals(0, (int) $reloadedAccA->current_points);

        // Tercatat di customer_merge_logs
        $this->assertDatabaseHas('customer_merge_logs', [
            'tenant_id' => $this->tenantId,
            'source_customer_id' => $customerA->id,
            'target_customer_id' => $customerB->id,
            'reason' => 'Penggabungan nomor telepon ganda milik pelanggan yang sama',
        ]);
    }

    /**
     * Test 2: Validasi penolakan penggabungan pelanggan dengan dirinya sendiri
     */
    public function test_cannot_merge_customer_with_itself(): void
    {
        $customer = Customer::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantId,
            'customer_code' => 'CUST-SELF-' . uniqid(),
            'name' => 'Pelanggan Mandiri ' . uniqid(),
            'is_general_guest' => false,
            'is_active' => true,
        ]);

        $res = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->withHeader('X-Tenant-ID', (string) $this->tenantId)
            ->postJson('/api/v2/crm/customers/merge', [
                'source_customer_id' => $customer->id,
                'target_customer_id' => $customer->id,
                'reason' => 'Tes merge mandiri',
            ]);

        $res->assertStatus(422);
    }

    /**
     * Test 3: Menolak penggabungan jika pelanggan sumber sudah pernah digabung sebelumnya
     */
    public function test_cannot_merge_already_merged_customer(): void
    {
        $target1 = Customer::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantId,
            'customer_code' => 'CUST-T1-' . uniqid(),
            'name' => 'Target Satu ' . uniqid(),
            'is_general_guest' => false,
            'is_active' => true,
        ]);

        $target2 = Customer::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantId,
            'customer_code' => 'CUST-T2-' . uniqid(),
            'name' => 'Target Dua ' . uniqid(),
            'is_general_guest' => false,
            'is_active' => true,
        ]);

        $mergedSource = Customer::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantId,
            'customer_code' => 'CUST-MRGD-' . uniqid(),
            'name' => 'Sudah Digabung ' . uniqid(),
            'is_general_guest' => false,
            'is_active' => false,
            'merged_to_id' => $target1->id,
            'merged_at' => now(),
        ]);

        $res = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->withHeader('X-Tenant-ID', (string) $this->tenantId)
            ->postJson('/api/v2/crm/customers/merge', [
                'source_customer_id' => $mergedSource->id,
                'target_customer_id' => $target2->id,
                'reason' => 'Mencoba merge kedua kali',
            ]);

        $res->assertStatus(400);
    }

    /**
     * Test 4: Membaca riwayat riwayat penggabungan pelanggan
     */
    public function test_can_retrieve_merge_history(): void
    {
        $res = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->withHeader('X-Tenant-ID', (string) $this->tenantId)
            ->getJson('/api/v2/crm/customers/merge-history');

        $res->assertStatus(200);
        $res->assertJsonPath('status', 'success');
        $this->assertIsArray($res->json('data'));
    }
}
