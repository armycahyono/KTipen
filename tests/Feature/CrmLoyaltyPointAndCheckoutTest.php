<?php

namespace Tests\Feature;

use App\Modules\CRM\Domain\Models\Customer;
use App\Modules\CRM\Domain\Models\LoyaltyAccount;
use App\Modules\CRM\Domain\Models\LoyaltyProgram;
use App\Modules\Sales\Domain\Models\CashierShift;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CrmLoyaltyPointAndCheckoutTest extends TestCase
{
    protected string $token;
    protected int $tenantId = 1;
    protected int $branchId = 1;
    protected int $warehouseId = 1;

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
     * Helper membuat shift kasir yang aktif
     */
    private function getOrCreateOpenShift(): int
    {
        $shift = CashierShift::withoutGlobalScopes()
            ->where('tenant_id', $this->tenantId)
            ->where('branch_id', $this->branchId)
            ->where('status', 'open')
            ->first();

        if ($shift) {
            return $shift->id;
        }

        $res = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->withHeader('X-Tenant-ID', (string) $this->tenantId)
            ->postJson('/api/v2/sales/shifts/open', [
                'branch_id' => $this->branchId,
                'opening_cash' => 100000,
            ]);

        return (int) $res->json('data.id');
    }

    /**
     * Test 1: Mendapatkan Rincian Profil Loyalty Pelanggan
     */
    public function test_can_get_customer_loyalty_info(): int
    {
        $customer = Customer::withoutGlobalScopes()
            ->where('tenant_id', $this->tenantId)
            ->where('is_general_guest', false)
            ->first();

        if (!$customer) {
            $customer = Customer::withoutGlobalScopes()->create([
                'tenant_id' => $this->tenantId,
                'customer_code' => 'CUST-LOYAL-01',
                'customer_type' => 'individual',
                'name' => 'Siti Nurhaliza Member',
                'phone' => '081299887766',
                'phone_last4' => '7766',
                'is_general_guest' => false,
                'is_active' => true,
            ]);
        }

        $res = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->withHeader('X-Tenant-ID', (string) $this->tenantId)
            ->getJson("/api/v2/crm/customers/{$customer->id}/loyalty");

        $res->assertStatus(200);
        $res->assertJsonPath('status', 'success');
        $this->assertArrayHasKey('current_points', $res->json('data'));
        $this->assertArrayHasKey('redemption_value_per_point', $res->json('data'));
        $this->assertArrayHasKey('point_rupiah_value', $res->json('data'));

        return $customer->id;
    }

    /**
     * Test 2: Belanja di Kasir Menghasilkan Poin Loyalty Baru (Earn Points)
     * Belanja Rp 50.000 -> Mendapatkan 5 Poin (Rp 10.000 = 1 Poin)
     */
    public function test_checkout_earns_loyalty_points_for_customer(): void
    {
        $shiftId = $this->getOrCreateOpenShift();

        $customer = Customer::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantId,
            'customer_code' => 'CUST-EARN-' . rand(1000, 9999),
            'customer_type' => 'individual',
            'name' => 'Bambang Poin Hunter',
            'phone' => '081877665544',
            'is_general_guest' => false,
            'is_active' => true,
        ]);

        $variantId = (int) DB::table('product_variants')
            ->where('tenant_id', $this->tenantId)
            ->orderBy('id')
            ->value('id');
        $this->assertGreaterThan(0, $variantId);

        // Simulasikan checkout belanja Rp 50.000 (misal 5 qty @ Rp 10.000)
        $res = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->withHeader('X-Tenant-ID', (string) $this->tenantId)
            ->postJson('/api/v2/sales/checkout', [
                'branch_id' => $this->branchId,
                'warehouse_id' => $this->warehouseId,
                'cashier_shift_id' => $shiftId,
                'customer_id' => $customer->id,
                'items' => [
                    [
                        'product_variant_id' => $variantId,
                        'quantity' => 1,
                        'unit_price' => 50000.0,
                    ],
                ],
                'payments' => [
                    [
                        'payment_method_id' => 1, // Cash
                        'tender_amount' => 100000.0,
                    ],
                ],
            ]);

        $res->assertStatus(201);
        $res->assertJsonPath('status', 'success');

        $saleId = $res->json('data.id');

        // Verifikasi saldo poin customer bertambah
        $account = LoyaltyAccount::withoutGlobalScopes()
            ->where('tenant_id', $this->tenantId)
            ->where('customer_id', $customer->id)
            ->first();

        $this->assertNotNull($account);
        $this->assertGreaterThanOrEqual(5.0, (float) $account->current_points);

        // Verifikasi riwayat transaksi poin 'earn'
        $this->assertDatabaseHas('loyalty_transactions', [
            'tenant_id' => $this->tenantId,
            'customer_id' => $customer->id,
            'source_type' => 'Sale',
            'source_id' => $saleId,
            'transaction_type' => 'earn',
        ]);
    }

    /**
     * Test 3: Tukarkan Poin Loyalty sebagai Diskon Belanja di Kasir (Redeem Points)
     */
    public function test_checkout_redeems_loyalty_points_as_discount(): void
    {
        $shiftId = $this->getOrCreateOpenShift();

        $customer = Customer::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantId,
            'customer_code' => 'CUST-REDEEM-' . rand(1000, 9999),
            'customer_type' => 'individual',
            'name' => 'Dewi Member Setia',
            'phone' => '081911223344',
            'is_general_guest' => false,
            'is_active' => true,
        ]);

        // Buat akun dengan saldo 20 poin (senilai Rp 2.000 diskon)
        $program = LoyaltyProgram::withoutGlobalScopes()
            ->where('tenant_id', $this->tenantId)
            ->where('is_active', true)
            ->first();

        $account = LoyaltyAccount::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantId,
            'customer_id' => $customer->id,
            'loyalty_program_id' => $program->id,
            'current_points' => 20.0,
            'lifetime_points' => 20.0,
            'redeemed_points' => 0.0,
        ]);

        $variantId = (int) DB::table('product_variants')
            ->where('tenant_id', $this->tenantId)
            ->orderBy('id')
            ->value('id');
        $this->assertGreaterThan(0, $variantId);

        // Checkout dengan menukarkan 10 poin (diskon Rp 1.000)
        $res = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->withHeader('X-Tenant-ID', (string) $this->tenantId)
            ->postJson('/api/v2/sales/checkout', [
                'branch_id' => $this->branchId,
                'warehouse_id' => $this->warehouseId,
                'cashier_shift_id' => $shiftId,
                'customer_id' => $customer->id,
                'redeem_points' => 10,
                'items' => [
                    [
                        'product_variant_id' => $variantId,
                        'quantity' => 1,
                        'unit_price' => 30000.0,
                    ],
                ],
                'payments' => [
                    [
                        'payment_method_id' => 1,
                        'tender_amount' => 100000.0,
                    ],
                ],
            ]);

        $res->assertStatus(201);
        $res->assertJsonPath('status', 'success');

        $saleId = $res->json('data.id');
        $saleDiscount = (float) $res->json('data.discount_amount');

        // Diskon minimal Rp 1.000 dari penukaran 10 poin
        $this->assertGreaterThanOrEqual(1000.0, $saleDiscount);

        // Verifikasi saldo poin tersisa terpotong 10 poin (20 - 10 = 10, lalu dapat tambahan earn dari sisa belanja)
        $account->refresh();
        $this->assertGreaterThanOrEqual(10.0, (float) $account->redeemed_points);

        // Verifikasi tercatat riwayat transaksi 'redeem'
        $this->assertDatabaseHas('loyalty_transactions', [
            'tenant_id' => $this->tenantId,
            'customer_id' => $customer->id,
            'source_type' => 'Sale',
            'source_id' => $saleId,
            'transaction_type' => 'redeem',
            'points' => -10.0,
        ]);
    }

    /**
     * Test 4: Gagal jika Pelanggan Mencoba Redeem Melebihi Saldo Poin Tersedia
     */
    public function test_cannot_redeem_more_points_than_available(): void
    {
        $shiftId = $this->getOrCreateOpenShift();

        $customer = Customer::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantId,
            'customer_code' => 'CUST-EXCEED-' . rand(1000, 9999),
            'customer_type' => 'individual',
            'name' => 'Budi Saldo Poin Minim',
            'phone' => '081733445566',
            'is_general_guest' => false,
            'is_active' => true,
        ]);

        $variantId = (int) DB::table('product_variants')
            ->where('tenant_id', $this->tenantId)
            ->orderBy('id')
            ->value('id');

        // Pelanggan hanya punya 5 poin, mencoba menukarkan 1000 poin
        $res = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->withHeader('X-Tenant-ID', (string) $this->tenantId)
            ->postJson('/api/v2/sales/checkout', [
                'branch_id' => $this->branchId,
                'warehouse_id' => $this->warehouseId,
                'cashier_shift_id' => $shiftId,
                'customer_id' => $customer->id,
                'redeem_points' => 1000,
                'items' => [
                    [
                        'product_variant_id' => $variantId,
                        'quantity' => 1,
                        'unit_price' => 20000.0,
                    ],
                ],
                'payments' => [
                    [
                        'payment_method_id' => 1,
                        'tender_amount' => 100000.0,
                    ],
                ],
            ]);

        // Harus gagal (status code 400 atau 500)
        $this->assertTrue($res->status() >= 400);
    }
}
