<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MultiWarehouseAndReorderPointTest extends TestCase
{
    use DatabaseTransactions;

    protected string $token;
    protected int $tenantId = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::where('email', 'owner@salampos.id')->first()
            ?? User::where('tenant_id', $this->tenantId)->whereIn('role', ['owner', 'admin'])->firstOrFail();

        $this->tenantId = (int) ($user->tenant_id ?? 1);
        $this->token = $user->createToken('test-multi-wh')->plainTextToken;
    }

    /**
     * Test 1: Menampilkan daftar multi-gudang persediaan
     */
    public function test_can_list_multi_warehouses(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/inventory/warehouses');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $warehouses = $response->json('data');
        $this->assertIsArray($warehouses);
        $this->assertGreaterThanOrEqual(2, count($warehouses));
        $this->assertArrayHasKey('warehouse_code', $warehouses[0]);
    }

    /**
     * Test 2: Eksekusi Transfer Stok Antar Gudang (Source -> Destination)
     */
    public function test_can_transfer_stock_between_warehouses(): void
    {
        $variantId = (int) DB::table('product_variants')
            ->where('tenant_id', $this->tenantId)
            ->orderBy('id')
            ->value('id');
        $this->assertGreaterThan(0, $variantId);

        // Pastikan stok di gudang 1 tersedia
        DB::table('inventory_balances')
            ->updateOrInsert(
                ['warehouse_id' => 1, 'product_variant_id' => $variantId],
                [
                    'tenant_id' => 1,
                    'on_hand_qty' => 50,
                    'reserved_qty' => 0,
                    'available_qty' => 50,
                    'min_stock_qty' => 5,
                    'reorder_point_qty' => 10,
                    'updated_at' => now(),
                ]
            );

        // Eksekusi transfer 5 unit dari Gudang 1 ke Gudang 2
        $response = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/inventory/transfers', [
                'source_warehouse_id' => 1,
                'destination_warehouse_id' => 2,
                'items' => [
                    [
                        'product_variant_id' => $variantId,
                        'quantity' => 5,
                    ],
                ],
                'notes' => 'Transfer pengujian automated test',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('status', 'success');

        $transferId = (int) $response->json('data.id');
        $this->withHeader('Authorization', "Bearer {$this->token}")->postJson("/api/v2/inventory/transfers/{$transferId}/approve")->assertStatus(200);
        $this->withHeader('Authorization', "Bearer {$this->token}")->postJson("/api/v2/inventory/transfers/{$transferId}/ship")->assertStatus(200);
        $recv = $this->withHeader('Authorization', "Bearer {$this->token}")->postJson("/api/v2/inventory/transfers/{$transferId}/receive")->assertStatus(200);

        $data = $recv->json('data');
        $this->assertArrayHasKey('transfer_number', $data);
        $this->assertEquals('completed', $data['status']);
        $this->assertNotEmpty($data['items']);

        // Verifikasi saldo di Gudang 1 berkurang menjadi 45
        $balSource = DB::table('inventory_balances')
            ->where('warehouse_id', 1)
            ->where('product_variant_id', $variantId)
            ->first();
        $this->assertEquals(45, (float) $balSource->available_qty);

        // Verifikasi saldo di Gudang 2 bertambah minimal 5
        $balDest = DB::table('inventory_balances')
            ->where('warehouse_id', 2)
            ->where('product_variant_id', $variantId)
            ->first();
        $this->assertNotNull($balDest);
        $this->assertGreaterThanOrEqual(5, (float) $balDest->available_qty);
    }

    /**
     * Test 3: Set Reorder Point & Trigger Peringatan Low Stock Alert
     */
    public function test_can_set_and_query_low_stock_reorder_points(): void
    {
        $variantId = (int) DB::table('product_variants')
            ->where('tenant_id', $this->tenantId)
            ->orderBy('id')
            ->skip(1)
            ->value('id');
        $this->assertGreaterThan(0, $variantId);

        // Set reorder point untuk varian di Gudang 1
        $setRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/inventory/balances/set-reorder-point', [
                'warehouse_id' => 1,
                'product_variant_id' => $variantId,
                'min_stock_qty' => 10,
                'reorder_point_qty' => 25,
            ]);

        $setRes->assertStatus(200)
            ->assertJsonPath('status', 'success');

        // Pastikan stok varian berada di bawah reorder point (misal 12 unit)
        DB::table('inventory_balances')
            ->where('warehouse_id', 1)
            ->where('product_variant_id', $variantId)
            ->update([
                'on_hand_qty' => 12,
                'reserved_qty' => 0,
                'available_qty' => 12,
            ]);

        // Cek API Peringatan Stok Menipis
        $alertRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/inventory/alerts/low-stock?warehouse_id=1');

        $alertRes->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $alerts = $alertRes->json('data');
        $this->assertIsArray($alerts);

        // Cari item varian di daftar peringatan
        $found = false;
        foreach ($alerts as $alert) {
            if ($alert['product_variant_id'] === $variantId) {
                $found = true;
                $this->assertArrayHasKey('suggested_reorder_qty', $alert);
                $this->assertGreaterThan(0, $alert['suggested_reorder_qty']);
                $this->assertContains($alert['alert_level'], ['warning', 'low', 'critical']);
                break;
            }
        }

        $this->assertTrue($found, 'Varian 2 harus terdeteksi di low stock alerts.');
    }
}
