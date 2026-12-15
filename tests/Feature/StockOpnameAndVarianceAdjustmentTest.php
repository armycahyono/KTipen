<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StockOpnameAndVarianceAdjustmentTest extends TestCase
{
    protected string $token;
    protected int $tenantId = 1;
    protected int $warehouseId = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $response = $this->postJson('/api/v2/auth/login', [
            'email' => 'owner@salampos.id',
            'password' => 'password123',
        ]);

        $response->assertStatus(200);
        $this->token = $response->json('data.token');
    }

    private function getOrCreateStockCountSession(): int
    {
        // Pastikan ada saldo persediaan
        $balance = DB::table('inventory_balances')
            ->where('tenant_id', $this->tenantId)
            ->where('warehouse_id', $this->warehouseId)
            ->first();

        if (!$balance) {
            DB::table('inventory_balances')->insert([
                'tenant_id' => $this->tenantId,
                'warehouse_id' => $this->warehouseId,
                'product_variant_id' => 1,
                'on_hand_qty' => 50,
                'reserved_qty' => 0,
                'available_qty' => 50,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $res = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->withHeader('X-Tenant-ID', (string) $this->tenantId)
            ->postJson('/api/v2/inventory/stock-counts', [
                'warehouse_id' => $this->warehouseId,
                'count_type' => 'full',
                'notes' => 'Sesi Otomatis Uji Feature',
            ]);

        return (int) $res->json('data.id');
    }

    /**
     * Test 1: Buka Sesi Stok Opname Baru dan Bekukan Snapshot Persediaan
     */
    public function test_can_create_stock_count_session_with_frozen_snapshot(): void
    {
        // Pastikan ada setidaknya 1 item saldo persediaan di warehouseId
        $balance = DB::table('inventory_balances')
            ->where('tenant_id', $this->tenantId)
            ->where('warehouse_id', $this->warehouseId)
            ->first();

        if (!$balance) {
            DB::table('inventory_balances')->insert([
                'tenant_id' => $this->tenantId,
                'warehouse_id' => $this->warehouseId,
                'product_variant_id' => 1,
                'on_hand_qty' => 50,
                'reserved_qty' => 0,
                'available_qty' => 50,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $res = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->withHeader('X-Tenant-ID', (string) $this->tenantId)
            ->postJson('/api/v2/inventory/stock-counts', [
                'warehouse_id' => $this->warehouseId,
                'count_type' => 'full',
                'notes' => 'Uji Sesi Stok Opname Otomatis',
            ]);

        $res->assertStatus(201);
        $res->assertJsonPath('status', 'success');
        
        $stockCountId = $res->json('data.id');
        $this->assertNotEmpty($stockCountId);
        $this->assertStringStartsWith('SC-', $res->json('data.count_number'));
        $this->assertEquals('in_progress', $res->json('data.status'));
        $this->assertNotEmpty($res->json('data.snapshot_time'));

        // Cek data di database stock_counts
        $this->assertDatabaseHas('stock_counts', [
            'id' => $stockCountId,
            'tenant_id' => $this->tenantId,
            'warehouse_id' => $this->warehouseId,
            'status' => 'in_progress',
        ]);

        // Cek bahwa snapshot items terisi
        $this->assertDatabaseHas('stock_count_items', [
            'stock_count_id' => $stockCountId,
            'tenant_id' => $this->tenantId,
        ]);
    }

    /**
     * Test 2: Input Lembar Hasil Hitung Fisik (Count Sheet) dan Kalkulasi Variansi
     */
    public function test_can_update_count_sheet_with_physical_counted_qty(): void
    {
        $stockCountId = $this->getOrCreateStockCountSession();

        // Ambil item snapshot pertama
        $item = DB::table('stock_count_items')
            ->where('stock_count_id', $stockCountId)
            ->first();

        $this->assertNotNull($item);

        $systemQty = (float) $item->system_qty;
        // Simulasikan fisik surplus +5 unit
        $countedQty = $systemQty + 5.0;

        $res = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->withHeader('X-Tenant-ID', (string) $this->tenantId)
            ->putJson("/api/v2/inventory/stock-counts/{$stockCountId}/items", [
                'items' => [
                    [
                        'item_id' => $item->id,
                        'counted_qty' => $countedQty,
                        'notes' => 'Ditemukan surplus 5 unit di rak belakang',
                    ],
                ],
            ]);

        $res->assertStatus(200);
        $res->assertJsonPath('status', 'success');
        $this->assertEquals('completed', $res->json('data.status'));

        // Verifikasi variansi di tabel stock_count_items
        $this->assertDatabaseHas('stock_count_items', [
            'id' => $item->id,
            'stock_count_id' => $stockCountId,
            'counted_qty' => $countedQty,
            'variance_qty' => 5.0,
        ]);
    }

    /**
     * Test 3: Rekonsiliasi & Penyesuaian Variansi Stok Otomatis (Reconcile & Adjust)
     */
    public function test_can_reconcile_and_adjust_stock_count_variance(): void
    {
        $stockCountId = $this->getOrCreateStockCountSession();

        $item = DB::table('stock_count_items')
            ->where('stock_count_id', $stockCountId)
            ->first();

        $variantId = $item->product_variant_id;
        $systemQty = (float) $item->system_qty;
        $countedQty = $systemQty + 5.0;

        // Update hitung fisik
        $this->withHeader('Authorization', "Bearer {$this->token}")
            ->withHeader('X-Tenant-ID', (string) $this->tenantId)
            ->putJson("/api/v2/inventory/stock-counts/{$stockCountId}/items", [
                'items' => [
                    [
                        'item_id' => $item->id,
                        'counted_qty' => $countedQty,
                        'notes' => 'Surplus fisik 5 unit',
                    ],
                ],
            ]);

        // Saldo sebelum penyesuaian
        $balBefore = DB::table('inventory_balances')
            ->where('tenant_id', $this->tenantId)
            ->where('warehouse_id', $this->warehouseId)
            ->where('product_variant_id', $variantId)
            ->first();

        $onHandBefore = (float) ($balBefore?->on_hand_qty ?? 0);

        $res = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->withHeader('X-Tenant-ID', (string) $this->tenantId)
            ->postJson("/api/v2/inventory/stock-counts/{$stockCountId}/adjust");

        $res->assertStatus(200);
        $res->assertJsonPath('status', 'success');
        $this->assertEquals('adjusted', $res->json('data.stock_count.status'));
        $this->assertNotEmpty($res->json('data.adjustment.adjustment_number'));
        $this->assertEquals('posted', $res->json('data.adjustment.status'));

        // Verifikasi status di tabel stock_counts
        $this->assertDatabaseHas('stock_counts', [
            'id' => $stockCountId,
            'status' => 'adjusted',
        ]);

        // Verifikasi tercatat di tabel stock_count_adjustments
        $this->assertDatabaseHas('stock_count_adjustments', [
            'stock_count_id' => $stockCountId,
            'status' => 'posted',
        ]);

        // Verifikasi saldo bertambah 5 unit karena surplus
        $balAfter = DB::table('inventory_balances')
            ->where('tenant_id', $this->tenantId)
            ->where('warehouse_id', $this->warehouseId)
            ->where('product_variant_id', $variantId)
            ->first();

        $this->assertEquals($onHandBefore + 5.0, (float) $balAfter->on_hand_qty);

        // Verifikasi tercatat di inventory_transactions
        $this->assertDatabaseHas('inventory_transactions', [
            'tenant_id' => $this->tenantId,
            'warehouse_id' => $this->warehouseId,
            'reference_type' => 'StockCount',
            'reference_id' => $stockCountId,
        ]);
    }

    /**
     * Test 4: Query Daftar dan Detail Sesi Stok Opname
     */
    public function test_can_list_and_view_stock_count_sessions(): void
    {
        // 1. List sesi
        $listRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->withHeader('X-Tenant-ID', (string) $this->tenantId)
            ->getJson('/api/v2/inventory/stock-counts');

        $listRes->assertStatus(200);
        $listRes->assertJsonPath('status', 'success');
        $data = $listRes->json('data.data');
        $this->assertIsArray($data);
        $this->assertNotEmpty($data);

        $firstSessionId = $data[0]['id'];

        // 2. Detail sesi
        $detailRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->withHeader('X-Tenant-ID', (string) $this->tenantId)
            ->getJson("/api/v2/inventory/stock-counts/{$firstSessionId}");

        $detailRes->assertStatus(200);
        $detailRes->assertJsonPath('status', 'success');
        $this->assertEquals($firstSessionId, $detailRes->json('data.id'));
        $this->assertArrayHasKey('warehouse', $detailRes->json('data'));
        $this->assertArrayHasKey('items', $detailRes->json('data'));
    }
}
