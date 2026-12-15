<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StockOpnameFlowTest extends TestCase
{
    use DatabaseTransactions;

    public function test_partial_blind_count_opname_saves_negative_variance_and_posts_sak_emkm_journal(): void
    {
        $owner = User::where('role', 'owner')->firstOrFail();
        Sanctum::actingAs($owner);

        $balance = DB::table('inventory_balances')
            ->where('tenant_id', 1)
            ->where('warehouse_id', 1)
            ->where('available_qty', '>=', 5)
            ->first();

        $this->assertNotNull($balance, 'Harus ada minimal 1 varian dengan stok >= 5 untuk tes opname.');
        $variantId = (int) $balance->product_variant_id;
        $initialQty = (float) $balance->available_qty;

        // 1. Buka sesi opname Parsial + Blind Count hanya untuk 1 varian terpilih
        $createRes = $this->postJson('/api/v2/inventory/stock-counts', [
            'warehouse_id' => 1,
            'count_type' => 'partial',
            'is_blind_count' => true,
            'notes' => 'Tes opname parsial blind count',
            'variant_ids' => [$variantId],
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.is_blind_count', true);

        $items = $createRes->json('data.items');
        $this->assertCount(1, $items);
        $this->assertEquals(0.0, (float) $items[0]['counted_qty']);

        $stockCountId = (int) $createRes->json('data.id');
        $itemId = (int) $items[0]['id'];

        // 2. Simpan hitung fisik selisih -2
        $saveRes = $this->putJson("/api/v2/inventory/stock-counts/{$stockCountId}/items", [
            'items' => [
                [
                    'item_id' => $itemId,
                    'counted_qty' => $initialQty - 2,
                    'notes' => 'Kurang 2 unit saat audit fisik',
                ],
            ],
        ]);

        $saveRes->assertStatus(200)
            ->assertJsonPath('data.status', 'completed');
        $this->assertEquals(-2.0, (float) $saveRes->json('data.items.0.variance_qty'));

        // 3. Rekonsiliasi & sesuaikan stok + cek jurnal SAK EMKM
        $adjustRes = $this->postJson("/api/v2/inventory/stock-counts/{$stockCountId}/adjust");
        $adjustRes->assertStatus(200)
            ->assertJsonPath('data.stock_count.status', 'adjusted')
            ->assertJsonPath('data.adjusted_items_count', 1);

        $newQty = (float) DB::table('inventory_balances')
            ->where('tenant_id', 1)
            ->where('warehouse_id', 1)
            ->where('product_variant_id', $variantId)
            ->value('available_qty');

        $this->assertEquals($initialQty - 2, $newQty);

        $journal = DB::table('journal_entries')
            ->where('tenant_id', 1)
            ->where('source_type', 'inventory_adjustment')
            ->where('source_id', $stockCountId)
            ->first();

        if ((float) $items[0]['unit_cost'] > 0) {
            $this->assertNotNull($journal);
            $debit = (float) DB::table('journal_entry_lines')->where('journal_entry_id', $journal->id)->sum('debit');
            $credit = (float) DB::table('journal_entry_lines')->where('journal_entry_id', $journal->id)->sum('credit');
            $this->assertEquals($debit, $credit);
            $this->assertGreaterThan(0, $debit);
        }
    }

    public function test_quick_adjust_set_absolute_value_works_for_both_decrease_and_increase(): void
    {
        $owner = User::where('role', 'owner')->firstOrFail();
        Sanctum::actingAs($owner);

        $balance = DB::table('inventory_balances')
            ->where('tenant_id', 1)
            ->where('warehouse_id', 1)
            ->where('available_qty', '>=', 10)
            ->first();

        $this->assertNotNull($balance);
        $variantId = (int) $balance->product_variant_id;
        $initialQty = (float) $balance->available_qty;

        // 1. Set Nilai Absolut lebih rendah (initialQty - 3)
        $this->postJson('/api/v2/inventory/adjust', [
            'warehouse_id' => 1,
            'product_variant_id' => $variantId,
            'adjustment_type' => 'set',
            'adjusted_qty' => $initialQty - 3,
            'reason' => 'Tes set nilai absolut turun',
        ])->assertStatus(201);

        $afterDecrease = (float) DB::table('inventory_balances')
            ->where('tenant_id', 1)
            ->where('warehouse_id', 1)
            ->where('product_variant_id', $variantId)
            ->value('available_qty');

        $this->assertEquals($initialQty - 3, $afterDecrease);

        // 2. Set Nilai Absolut lebih tinggi (initialQty + 2)
        $this->postJson('/api/v2/inventory/adjust', [
            'warehouse_id' => 1,
            'product_variant_id' => $variantId,
            'adjustment_type' => 'set',
            'adjusted_qty' => $initialQty + 2,
            'reason' => 'Tes set nilai absolut naik',
        ])->assertStatus(201);

        $afterIncrease = (float) DB::table('inventory_balances')
            ->where('tenant_id', 1)
            ->where('warehouse_id', 1)
            ->where('product_variant_id', $variantId)
            ->value('available_qty');

        $this->assertEquals($initialQty + 2, $afterIncrease);
    }

    public function test_multi_item_inter_warehouse_transfer_updates_source_and_dest_balances(): void
    {
        $owner = User::where('role', 'owner')->firstOrFail();
        Sanctum::actingAs($owner);

        $balances = DB::table('inventory_balances')
            ->where('tenant_id', 1)
            ->where('warehouse_id', 1)
            ->where('available_qty', '>=', 5)
            ->limit(2)
            ->get();

        $this->assertGreaterThanOrEqual(2, $balances->count());
        $v1 = (int) $balances[0]->product_variant_id;
        $v2 = (int) $balances[1]->product_variant_id;
        $srcBefore1 = (float) $balances[0]->available_qty;
        $srcBefore2 = (float) $balances[1]->available_qty;

        $dstBefore1 = (float) (DB::table('inventory_balances')
            ->where('tenant_id', 1)->where('warehouse_id', 2)->where('product_variant_id', $v1)->value('available_qty') ?? 0);
        $dstBefore2 = (float) (DB::table('inventory_balances')
            ->where('tenant_id', 1)->where('warehouse_id', 2)->where('product_variant_id', $v2)->value('available_qty') ?? 0);

        // Same warehouse must fail (422)
        $this->postJson('/api/v2/inventory/transfers', [
            'source_warehouse_id' => 1,
            'destination_warehouse_id' => 1,
            'items' => [['product_variant_id' => $v1, 'quantity' => 2]],
        ])->assertStatus(422);

        // Valid multi-item transfer from WH 1 -> WH 2 (4-stage workflow: draft -> approve -> ship -> receive)
        $trRes = $this->postJson('/api/v2/inventory/transfers', [
            'source_warehouse_id' => 1,
            'destination_warehouse_id' => 2,
            'notes' => 'Tes transfer multi-item',
            'items' => [
                ['product_variant_id' => $v1, 'quantity' => 3],
                ['product_variant_id' => $v2, 'quantity' => 2],
            ],
        ])->assertStatus(201)->assertJsonPath('status', 'success');

        $transferId = (int) $trRes->json('data.id');
        $this->postJson("/api/v2/inventory/transfers/{$transferId}/approve")->assertStatus(200);
        $this->postJson("/api/v2/inventory/transfers/{$transferId}/ship")->assertStatus(200);
        $this->postJson("/api/v2/inventory/transfers/{$transferId}/receive")->assertStatus(200);

        $srcAfter1 = (float) DB::table('inventory_balances')->where('tenant_id', 1)->where('warehouse_id', 1)->where('product_variant_id', $v1)->value('available_qty');
        $srcAfter2 = (float) DB::table('inventory_balances')->where('tenant_id', 1)->where('warehouse_id', 1)->where('product_variant_id', $v2)->value('available_qty');
        $dstAfter1 = (float) DB::table('inventory_balances')->where('tenant_id', 1)->where('warehouse_id', 2)->where('product_variant_id', $v1)->value('available_qty');
        $dstAfter2 = (float) DB::table('inventory_balances')->where('tenant_id', 1)->where('warehouse_id', 2)->where('product_variant_id', $v2)->value('available_qty');

        $this->assertEquals($srcBefore1 - 3, $srcAfter1);
        $this->assertEquals($srcBefore2 - 2, $srcAfter2);
        $this->assertEquals($dstBefore1 + 3, $dstAfter1);
        $this->assertEquals($dstBefore2 + 2, $dstAfter2);
    }
}
