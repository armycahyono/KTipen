<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReportStreamingExporterTest extends TestCase
{
    protected string $token;
    protected int $tenantId = 1;

    protected function setUp(): void
    {
        parent::setUp();

        // Autentikasi owner (ekspor CSV dibatasi ke owner/admin/supervisor — BF-AUTH-001)
        $response = $this->postJson('/api/v2/auth/login', [
            'email' => 'owner@salampos.id',
            'password' => 'password123',
        ]);

        $response->assertStatus(200);
        $this->token = $response->json('data.token');

        $featId = DB::table('features')->where('feature_key', 'reporting.export_csv')->value('id');
        if ($featId) {
            DB::table('tenant_entitlement_overrides')->updateOrInsert(
                ['tenant_id' => 1, 'feature_id' => $featId, 'target_key' => 'reporting.export_csv'],
                ['override_type' => 'feature_grant', 'reason' => 'Test CSV export', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]
            );
            \Illuminate\Support\Facades\Cache::flush();
        }
    }

    /**
     * Test 1: Mengalirkan data ekspor transaksi penjualan (Sales CSV Streaming)
     */
    public function test_can_stream_export_sales_transactions_as_csv(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->get('/api/v2/reporting/export/stream?type=sales');

        $response->assertStatus(200);
        $this->assertStringContainsString('text/csv', $response->headers->get('content-type'));

        // Buffer streaming output
        ob_start();
        $response->sendContent();
        $content = ob_get_clean();

        // Verifikasi UTF-8 Byte Order Mark (BOM) untuk Excel
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);

        // Verifikasi Header Kolom Transaksi Penjualan
        $this->assertStringContainsString('No. Invoice', $content);
        $this->assertStringContainsString('Tanggal & Waktu', $content);
        $this->assertStringContainsString('Subtotal Kotor', $content);
        $this->assertStringContainsString('Total Bersih (Grand Total)', $content);
    }

    /**
     * Test 2: Mengalirkan data ekspor rincian produk & margin laba kotor HPP
     */
    public function test_can_stream_export_sales_items_and_cogs_margin(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->get('/api/v2/reporting/export/stream?type=sales_items');

        $response->assertStatus(200);

        ob_start();
        $response->sendContent();
        $content = ob_get_clean();

        $this->assertStringContainsString('Nama Produk', $content);
        $this->assertStringContainsString('HPP Satuan (MAC)', $content);
        $this->assertStringContainsString('Total HPP (COGS)', $content);
        $this->assertStringContainsString('Laba Kotor (Gross Profit)', $content);
        $this->assertStringContainsString('Margin Laba (%)', $content);
    }

    /**
     * Test 3: Mengalirkan data ekspor kartu mutasi stok FIFO
     */
    public function test_can_stream_export_inventory_movements(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->get('/api/v2/reporting/export/stream?type=inventory_movements');

        $response->assertStatus(200);

        ob_start();
        $response->sendContent();
        $content = ob_get_clean();

        $this->assertStringContainsString('Waktu Mutasi', $content);
        $this->assertStringContainsString('No. Transaksi Mutasi', $content);
        $this->assertStringContainsString('Jenis Mutasi', $content);
        $this->assertStringContainsString('Saldo Akhir Fisik', $content);
    }

    /**
     * Test 4: Memastikan pencatatan audit ekspor di tabel kanonikal report_exports
     */
    public function test_can_query_export_history(): void
    {
        // 1. Trigger export executive_summary
        $this->withHeader('Authorization', "Bearer {$this->token}")
            ->get('/api/v2/reporting/export/stream?type=executive_summary');

        // 2. Query history
        $response = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/reporting/export/history');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $historyData = $response->json('data.data');
        $this->assertIsArray($historyData);
        $this->assertNotEmpty($historyData);
        $this->assertEquals('completed', $historyData[0]['status']);
        $this->assertStringStartsWith('EXP-', $historyData[0]['export_number']);
    }
}
