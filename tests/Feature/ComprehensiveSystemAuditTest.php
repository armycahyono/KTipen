<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ComprehensiveSystemAuditTest extends TestCase
{
    use DatabaseTransactions;
    protected string $token;
    protected int $tenantId = 1;
    protected int $branchId = 1;
    protected int $warehouseId = 1;

    protected function setUp(): void
    {
        parent::setUp();

        // Autentikasi kasir
        $response = $this->postJson('/api/v2/auth/login', [
            'email' => 'kasir@salampos.id',
            'password' => 'password123',
        ]);

        $response->assertStatus(200);
        $this->token = $response->json('data.token');
    }

    /**
     * Test 1: Mutasi Kas Kasir (Cash In / Cash Out)
     */
    public function test_cashier_can_record_cash_movements(): void
    {
        // Pastikan shift aktif
        $currentShift = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/pos/shifts/current');

        $shiftId = $currentShift->json('data.id');
        if (!$shiftId) {
            $open = $this->withHeader('Authorization', "Bearer {$this->token}")
                ->postJson('/api/v2/pos/shifts/open', [
                    'branch_id' => $this->branchId,
                    'cash_register_id' => 1,
                    'opening_cash' => 200000.0,
                    'notes' => 'Setup shift untuk audit',
                ]);
            $shiftId = $open->json('data.id');
        }

        // Catat Kas Keluar
        $cashOutRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/shifts/cash-movement', [
                'cashier_shift_id' => $shiftId,
                'movement_type' => 'cash_out',
                'amount' => 15000.0,
                'reason' => 'Beli Lakban & Kertas Kasir',
            ]);

        $cashOutRes->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.type', 'cash_out');

        // Catat Kas Masuk
        $cashInRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/shifts/cash-movement', [
                'cashier_shift_id' => $shiftId,
                'movement_type' => 'cash_in',
                'amount' => 50000.0,
                'reason' => 'Tambah Uang Kembalian Modal',
            ]);

        $cashInRes->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.type', 'cash_in');
    }

    /**
     * Test 2: Riwayat Penjualan Kasir (Sales History)
     */
    public function test_sales_history_returns_records(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/pos/history?limit=10');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $items = $response->json('data');
        $this->assertIsArray($items);
        if (count($items) > 0) {
            $first = $items[0];
            $this->assertArrayHasKey('invoice_number', $first);
            $this->assertArrayHasKey('grand_total', $first);
        }
    }

    /**
     * Test 3: Inventori Saldo Gudang & Penyesuaian Stok Opname
     */
    public function test_inventory_balances_and_adjustment(): void
    {
        // 1. Cek saldo inventori
        $balRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/inventory/balances?warehouse_id=1');

        $balRes->assertStatus(200);

        // 2. Lakukan stok opname (penyesuaian stok fisik) menggunakan akun owner/admin
        $ownerLogin = $this->postJson('/api/v2/auth/login', [
            'email' => 'owner@salampos.id',
            'password' => 'password123',
        ]);
        $ownerLogin->assertStatus(200);
        $ownerToken = $ownerLogin->json('data.token');

        $variantId = (int) DB::table('product_variants')
            ->where('tenant_id', $this->tenantId)
            ->value('id');
        $this->assertGreaterThan(0, $variantId);

        app('auth')->forgetGuards();
        $adjRes = $this->withHeader('Authorization', "Bearer {$ownerToken}")
            ->postJson('/api/v2/inventory/adjust', [
                'warehouse_id' => $this->warehouseId,
                'product_variant_id' => $variantId,
                'adjusted_qty' => 5,
                'adjustment_type' => 'increase',
                'reason' => 'Audit stok opname berkala automated test',
            ]);

        $adjRes->assertStatus(201)
            ->assertJsonPath('status', 'success');
    }

    /**
     * Test 4: CRM Pelanggan (Registrasi & Pencarian)
     */
    public function test_customer_crm_registration_and_search(): void
    {
        $uniquePhone = '0812' . rand(10000000, 99999999);
        $createRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/crm/customers', [
                'name' => 'Mitra Sejahtera Test',
                'customer_type' => 'individual',
                'phone' => $uniquePhone,
                'email' => 'mitra_' . rand(100, 999) . '@test.com',
            ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('status', 'success');

        // Cari pelanggan yang baru dibuat
        $searchRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/crm/customers/search?q=Mitra');

        $searchRes->assertStatus(200)
            ->assertJsonPath('status', 'success');
    }

    /**
     * Test 5: Laporan Keuangan SAK EMKM (Laba Rugi & Neraca)
     */
    public function test_finance_sak_emkm_reports(): void
    {
        foreach (['accounting.profit_loss', 'accounting.balance_sheet'] as $code) {
            $featureId = DB::table('features')->where('feature_key', $code)->value('id');
            if ($featureId) {
                DB::table('tenant_entitlement_overrides')->updateOrInsert(
                    ['tenant_id' => $this->tenantId, 'override_type' => 'feature_grant', 'target_key' => $code],
                    ['feature_id' => $featureId, 'is_active' => true, 'reason' => 'Test override', 'updated_at' => now(), 'created_at' => now()]
                );
            }
        }
        Cache::flush();

        app('auth')->forgetGuards();
        $admin = \App\Models\User::where('email', 'admin@salampos.id')->firstOrFail();

        // Laba Rugi SAK EMKM
        $pnlRes = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v2/finance/reports/profit-and-loss');

        $pnlRes->assertStatus(200);

        // Neraca SAK EMKM
        $bsRes = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v2/finance/reports/balance-sheet');

        $bsRes->assertStatus(200);
    }
}
