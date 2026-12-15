<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RestaurantTableAndDineInTest extends TestCase
{
    use DatabaseTransactions;

    protected string $token;
    protected int $tenantId = 1;
    protected int $branchId = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::where('email', 'kasir@salampos.id')->first()
            ?? User::where('tenant_id', $this->tenantId)->where('role', 'cashier')->firstOrFail();

        $this->tenantId = (int) ($user->tenant_id ?? 1);
        $this->token = $user->createToken('test-resto')->plainTextToken;

        $featId = DB::table('features')->where('feature_key', 'pos.fnb_tables')->value('id');
        if ($featId) {
            DB::table('tenant_entitlement_overrides')->updateOrInsert(
                ['tenant_id' => $this->tenantId, 'feature_id' => $featId, 'target_key' => 'pos.fnb_tables'],
                ['override_type' => 'feature_grant', 'reason' => 'Test FnB tables', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]
            );
            \Illuminate\Support\Facades\Cache::flush();
        }
    }

    /**
     * Test 1: Mengambil daftar meja restoran dan ringkasan status
     */
    public function test_can_list_restaurant_tables_and_summary(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/pos/tables?branch_id=1');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $data = $response->json('data');
        $this->assertArrayHasKey('tables', $data);
        $this->assertArrayHasKey('summary', $data);
        $this->assertGreaterThanOrEqual(5, count($data['tables']));
        $this->assertArrayHasKey('available', $data['summary']);
        $this->assertArrayHasKey('occupied', $data['summary']);
    }

    /**
     * Test 2: Memperbarui status meja (Occupy dengan tamu & cart)
     */
    public function test_can_update_table_status_and_cart(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/tables/status', [
                'table_id' => 1,
                'status' => 'occupied',
                'customer_name' => 'Keluarga Bpk. Rahmat',
                'notes' => '4 Orang - Makan Siang',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.status', 'occupied')
            ->assertJsonPath('data.customer_name', 'Keluarga Bpk. Rahmat');

        $table = DB::table('restaurant_tables')->where('id', 1)->first();
        $this->assertEquals('occupied', $table->status);
    }

    /**
     * Test 3: Pindah Meja (Move Table)
     */
    public function test_can_move_table(): void
    {
        // Set Table 1 Occupied
        DB::table('restaurant_tables')->where('id', 1)->update([
            'status' => 'occupied',
            'customer_name' => 'Bpk. Andy VIP',
        ]);

        // Set Table 2 Available
        DB::table('restaurant_tables')->where('id', 2)->update([
            'status' => 'available',
            'customer_name' => null,
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/tables/move', [
                'source_table_id' => 1,
                'target_table_id' => 2,
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $t1 = DB::table('restaurant_tables')->where('id', 1)->first();
        $t2 = DB::table('restaurant_tables')->where('id', 2)->first();

        $this->assertEquals('available', $t1->status);
        $this->assertEquals('occupied', $t2->status);
        $this->assertEquals('Bpk. Andy VIP', $t2->customer_name);
    }

    /**
     * Test 4: Checkout Kasir Membebaskan Status Meja Otomatis
     */
    public function test_pos_checkout_releases_table(): void
    {
        // 1. Set Table 4 as occupied
        DB::table('restaurant_tables')->where('id', 4)->update([
            'status' => 'occupied',
            'customer_name' => 'Tamu Dine-In #4',
        ]);

        // 2. Pastikan shift aktif
        $currentShift = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/pos/shifts/current');
        $shiftId = $currentShift->json('data.id');
        if (!$shiftId) {
            $open = $this->withHeader('Authorization', "Bearer {$this->token}")
                ->postJson('/api/v2/pos/shifts/open', [
                    'branch_id' => 1,
                    'cash_register_id' => 1,
                    'opening_cash' => 200000.0,
                ]);
            $shiftId = $open->json('data.id');
        }

        $variantId = (int) DB::table('product_variants')
            ->where('tenant_id', $this->tenantId)
            ->orderBy('id')
            ->value('id');
        $this->assertGreaterThan(0, $variantId);

        // Top up stok jika kurang
        DB::table('inventory_balances')
            ->where('warehouse_id', 1)
            ->where('product_variant_id', $variantId)
            ->update(['available_qty' => 50, 'on_hand_qty' => 50, 'reserved_qty' => 0]);

        // 3. Checkout dengan table_id: 4 dan order_type: dine_in
        $checkoutRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/checkout', [
                'cashier_shift_id' => $shiftId,
                'order_type' => 'dine_in',
                'table_id' => 4,
                'items' => [
                    [
                        'product_variant_id' => $variantId,
                        'quantity' => 1,
                        'unit_price' => 50000.0,
                    ],
                ],
                'payments' => [
                    [
                        'payment_method_id' => 1,
                        'tender_amount' => 100000.0,
                    ],
                ],
            ]);

        $checkoutRes->assertStatus(201);

        // 4. Verifikasi meja 4 otomatis kembali status available
        $t4 = DB::table('restaurant_tables')->where('id', 4)->first();
        $this->assertEquals('available', $t4->status);
        $this->assertNull($t4->customer_name);
    }
}
