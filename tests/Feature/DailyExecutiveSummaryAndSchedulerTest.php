<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DailyExecutiveSummaryAndSchedulerTest extends TestCase
{
    use DatabaseTransactions;
    protected string $token;
    protected int $tenantId = 1;
    protected int $branchId = 1;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['reporting.scheduled_summary', 'reporting.center', 'reporting.inventory_reports', 'accounting.profit_loss', 'accounting.balance_sheet'] as $code) {
            $featureId = DB::table('features')->where('feature_key', $code)->value('id');
            if ($featureId) {
                DB::table('tenant_entitlement_overrides')->updateOrInsert(
                    ['tenant_id' => $this->tenantId, 'override_type' => 'feature_grant', 'target_key' => $code],
                    ['feature_id' => $featureId, 'is_active' => true, 'reason' => 'Test override', 'updated_at' => now(), 'created_at' => now()]
                );
            }
        }
        Cache::flush();

        $response = $this->postJson('/api/v2/auth/login', [
            'email' => 'owner@salampos.id',
            'password' => 'password123',
        ]);

        $response->assertStatus(200);
        $this->token = $response->json('data.token');
    }

    /**
     * Test 1: Eksekusi Artisan Command reports:send-daily-summary
     */
    public function test_artisan_command_generates_and_dispatches_daily_summary(): void
    {
        $exitCode = Artisan::call('reports:send-daily-summary', [
            '--tenant' => $this->tenantId,
            '--channel' => 'all',
        ]);

        $this->assertEquals(0, $exitCode);

        // Verifikasi notifikasi tersimpan di system_notifications
        $this->assertDatabaseHas('system_notifications', [
            'tenant_id' => $this->tenantId,
            'channel' => 'whatsapp',
            'source_type' => 'daily_executive_summary',
            'delivery_status' => 'sent',
        ]);

        $this->assertDatabaseHas('system_notifications', [
            'tenant_id' => $this->tenantId,
            'channel' => 'email',
            'source_type' => 'daily_executive_summary',
            'delivery_status' => 'sent',
        ]);

        // Verifikasi event tercatat di integration_outbox
        $this->assertDatabaseHas('integration_outbox', [
            'tenant_id' => $this->tenantId,
            'event_type' => 'reporting.daily_summary.whatsapp_dispatched',
        ]);
    }

    /**
     * Test 2: Endpoint API Preview Ringkasan Eksekutif Harian
     */
    public function test_can_get_daily_summary_preview_api(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/reporting/daily-summary/preview');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $data = $response->json('data');
        $this->assertArrayHasKey('whatsapp_message', $data);
        $this->assertArrayHasKey('kpis', $data);
        $this->assertArrayHasKey('cash_summary', $data);
        $this->assertNotEmpty($data['whatsapp_message']);
    }

    /**
     * Test 3: Endpoint API Kirim Ringkasan Harian (WhatsApp)
     */
    public function test_can_send_daily_summary_via_api(): void
    {
        $targetPhone = '081298765432';

        $response = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/reporting/daily-summary/send', [
                'channel' => 'whatsapp',
                'target' => $targetPhone,
                'date' => now()->toDateString(),
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $dispatched = $response->json('data.dispatched.whatsapp');
        $this->assertIsArray($dispatched);
        $this->assertNotEmpty($dispatched);
        $this->assertEquals($targetPhone, $dispatched[0]['recipient']);
    }

    /**
     * Test 4: Query Jadwal Laporan Otomatis (Schedules)
     */
    public function test_can_query_report_schedules(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/reporting/schedules');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $schedules = $response->json('data');
        $this->assertIsArray($schedules);
        $this->assertNotEmpty($schedules);
        $this->assertEquals('daily', $schedules[0]['frequency']);
    }

    /**
     * Test 5: Pusat Laporan Tenant (Penjualan, Stok & Gudang, Pembelian, Keuangan)
     */
    public function test_report_center_all_four_groups_return_valid_structure(): void
    {
        $ownerLogin = $this->postJson('/api/v2/auth/login', [
            'email' => 'owner@salampos.id',
            'password' => 'password123',
        ])->assertStatus(200);
        $ownerToken = (string) $ownerLogin->json('data.token');

        $cases = [
            ['group' => 'sales', 'report' => 'sales_summary'],
            ['group' => 'sales', 'report' => 'sales_by_payment'],
            ['group' => 'sales', 'report' => 'sales_by_product'],
            ['group' => 'inventory', 'report' => 'inventory_valuation'],
            ['group' => 'inventory', 'report' => 'inventory_turnover'],
            ['group' => 'inventory', 'report' => 'inventory_critical'],
            ['group' => 'procurement', 'report' => 'procurement_orders'],
            ['group' => 'procurement', 'report' => 'procurement_by_supplier'],
            ['group' => 'finance', 'report' => 'finance_pnl'],
            ['group' => 'finance', 'report' => 'finance_cashflow'],
            ['group' => 'finance', 'report' => 'finance_ar_ap'],
            ['group' => 'finance', 'report' => 'finance_tax'],
        ];

        DB::beginTransaction();
        try {
            $moduleIds = DB::table('modules')->pluck('id')->all();
            foreach ($moduleIds as $modId) {
                DB::table('tenant_modules')->updateOrInsert(
                    ['tenant_id' => $this->tenantId, 'module_id' => $modId],
                    ['is_enabled' => true, 'updated_at' => now()]
                );
            }

            foreach ($cases as $c) {
                $res = $this->withHeader('Authorization', "Bearer {$ownerToken}")
                    ->getJson('/api/v2/reporting/center?group=' . $c['group'] . '&report=' . $c['report']);

                $res->assertStatus(200)
                    ->assertJsonStructure([
                        'data' => [
                            'title',
                            'subtitle',
                            'kpis',
                            'columns',
                            'rows',
                            'branches',
                            'warehouses',
                        ],
                    ]);
            }
        } finally {
            DB::rollBack();
        }
    }
}
