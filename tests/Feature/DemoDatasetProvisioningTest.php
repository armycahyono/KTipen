<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Platform\Application\Services\DemoDatasetProvisioningService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class DemoDatasetProvisioningTest extends TestCase
{
    use DatabaseTransactions;

    public function test_demo_datasets_consistency_reports_idempotency_and_isolation(): void
    {
        $service = app(DemoDatasetProvisioningService::class);
        $statuses = $service->getDatasetStatus();

        $this->assertCount(3, $statuses);
        $bySlug = collect($statuses)->keyBy('slug');

        // 1-4. Master data, stok awal, penjualan, pembelian & penerimaan barang per mode
        $simple = $bySlug->get('salampos-demo-simple');
        $this->assertTrue($simple['is_seeded']);
        $this->assertSame(1, $simple['counts']['branches']);
        $this->assertSame(1, $simple['counts']['warehouses']);
        $this->assertSame(2, $simple['counts']['cashiers']);
        $this->assertSame(100, $simple['counts']['products']);
        $this->assertSame(5, $simple['counts']['suppliers']);
        $this->assertSame(30, $simple['counts']['customers']);
        $this->assertSame(100, $simple['counts']['sales']);
        $this->assertSame(4, $simple['counts']['goods_receipts']);
        $this->assertSame(3, $simple['counts']['sales_returns']);

        $business = $bySlug->get('salampos-demo-business');
        $this->assertTrue($business['is_seeded']);
        $this->assertSame(3, $business['counts']['branches']);
        $this->assertSame(3, $business['counts']['warehouses']);
        $this->assertSame(5, $business['counts']['cashiers']);
        $this->assertSame(300, $business['counts']['products']);
        $this->assertSame(10, $business['counts']['suppliers']);
        $this->assertSame(100, $business['counts']['customers']);
        $this->assertSame(500, $business['counts']['sales']);
        $this->assertSame(8, $business['counts']['goods_receipts']);
        $this->assertSame(4, $business['counts']['stock_transfers']);
        $this->assertSame(5, $business['counts']['sales_returns']);

        $pro = $bySlug->get('salampos-demo-professional');
        $this->assertTrue($pro['is_seeded']);
        $this->assertSame(5, $pro['counts']['branches']);
        $this->assertSame(6, $pro['counts']['warehouses']);
        $this->assertSame(10, $pro['counts']['cashiers']);
        $this->assertSame(500, $pro['counts']['products']);
        $this->assertSame(20, $pro['counts']['suppliers']);
        $this->assertSame(200, $pro['counts']['customers']);
        $this->assertSame(1000, $pro['counts']['sales']);
        $this->assertSame(10, $pro['counts']['goods_receipts']);
        $this->assertSame(6, $pro['counts']['stock_transfers']);
        $this->assertSame(3, $pro['counts']['stock_counts']);
        $this->assertSame(8, $pro['counts']['sales_returns']);

        // Shared warehouse pada Professional (WH-006 terhubung ke lebih dari 1 cabang)
        $sharedWhMappings = DB::table('branch_warehouse as bw')
            ->join('warehouses as w', 'w.id', '=', 'bw.warehouse_id')
            ->where('bw.tenant_id', $pro['tenant_id'])
            ->where('w.warehouse_code', 'WH-006')
            ->count();
        $this->assertGreaterThanOrEqual(4, $sharedWhMappings);

        // 5-7. Konsistensi stok, MAC, dan keseimbangan jurnal (Debit == Kredit) pada ketiga tenant
        foreach ([$simple, $business, $pro] as $t) {
            $tid = $t['tenant_id'];

            $this->assertGreaterThan(0, DB::table('inventory_balances')->where('tenant_id', $tid)->count());
            $this->assertGreaterThan(
                0,
                DB::table('inventory_cost_balances')->where('tenant_id', $tid)->where('moving_average_cost', '>', 0)->count()
            );

            $costQtySum = (float) DB::table('inventory_cost_balances')
                ->where('tenant_id', $tid)
                ->sum('total_quantity');
            $balanceSum = (float) DB::table('inventory_balances')
                ->where('tenant_id', $tid)
                ->sum('on_hand_qty');
            $this->assertEqualsWithDelta($costQtySum, $balanceSum, 0.01, "Cost balance qty vs stock balance mismatch on tenant {$tid}");
            $this->assertGreaterThan(0, DB::table('inventory_transactions')->where('tenant_id', $tid)->count());

            $unbalancedJournals = DB::table('journal_entry_lines as jel')
                ->join('journal_entries as je', 'je.id', '=', 'jel.journal_entry_id')
                ->where('je.tenant_id', $tid)
                ->groupBy('je.id')
                ->selectRaw('je.id, ABS(SUM(jel.debit) - SUM(jel.credit)) as diff')
                ->havingRaw('ABS(SUM(jel.debit) - SUM(jel.credit)) > 0.01')
                ->count();
            $this->assertSame(0, $unbalancedJournals, "Unbalanced journal found on tenant {$tid}");
        }

        // 8. Laporan menampilkan data sesuai tenant
        $superAdmin = User::factory()->create([
            'email' => 'super-ds-' . uniqid() . '@example.test',
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        foreach ([$simple, $business, $pro] as $t) {
            $salesRep = $this->actingAs($superAdmin, 'sanctum')
                ->withHeader('X-Tenant-ID', (string) $t['tenant_id'])
                ->getJson('/api/v2/reporting/center?report=sales_summary')
                ->assertStatus(200)
                ->json('data');
            $this->assertGreaterThan(0, (float) ($salesRep['kpis'][0]['value'] ?? 0));

            // Inventory valuation tersedia pada paket Business & Professional (Simple tidak memiliki reporting.inventory_reports)
            $invRes = $this->actingAs($superAdmin, 'sanctum')
                ->withHeader('X-Tenant-ID', (string) $t['tenant_id'])
                ->getJson('/api/v2/reporting/center?report=inventory_valuation');
            if ($t['slug'] === 'salampos-demo-simple') {
                $invRes->assertStatus(403);
            } else {
                $invRep = $invRes->assertStatus(200)->json('data');
                $this->assertGreaterThan(0, count($invRep['rows'] ?? []));
            }

            // Paket UMKM Lite (Simple) tidak mencakup modul procurement (403), sedangkan Business & Professional mencakup (200)
            $procRes = $this->actingAs($superAdmin, 'sanctum')
                ->withHeader('X-Tenant-ID', (string) $t['tenant_id'])
                ->getJson('/api/v2/reporting/center?report=procurement_orders');
            if ($t['slug'] === 'salampos-demo-simple') {
                $procRes->assertStatus(403);
            } else {
                $procData = $procRes->assertStatus(200)->json('data');
                $this->assertSame($t['counts']['goods_receipts'], (int) ($procData['kpis'][0]['value'] ?? 0));
            }
        }

        // 9. Idempotensi: menjalankan seedAll() ulang tidak menduplikasi data
        $rerun = $service->seedAll();
        foreach ($rerun as $r) {
            $this->assertSame('skipped_already_seeded', $r['action']);
        }

        // 10. Keamanan: reset tanpa konfirmasi ditolak, reset pada tenant 1 / pelanggan ditolak
        $this->expectException(RuntimeException::class);
        $service->resetTenantDataset(1, true);
    }
}
