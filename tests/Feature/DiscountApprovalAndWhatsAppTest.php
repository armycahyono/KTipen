<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DiscountApprovalAndWhatsAppTest extends TestCase
{
    use DatabaseTransactions;

    protected string $token;
    protected int $tenantId = 1;
    protected int $branchId = 1;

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
     * Test 1: Diskon dalam batas aman wewenang kasir (<= 15%)
     */
    public function test_discount_within_threshold_requires_no_approval(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/approval/check-discount', [
                'discount_type' => 'percent',
                'discount_value' => 10.0,
                'subtotal' => 100000.0,
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.requires_approval', false);
    }

    /**
     * Test 2: Diskon melebihi wewenang kasir (> 15% atau > Rp 50.000)
     */
    public function test_discount_exceeding_threshold_requires_approval(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/approval/check-discount', [
                'discount_type' => 'percent',
                'discount_value' => 20.0,
                'subtotal' => 100000.0,
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.requires_approval', true)
            ->assertJsonPath('data.rule_type', 'percentage');
    }

    /**
     * Test 3: Otorisasi PIN Supervisor untuk Diskon Kasir
     */
    public function test_supervisor_pin_authorization(): void
    {
        // 1. PIN Salah
        $wrongRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/approval/authorize', [
                'pin' => '000000',
                'discount_type' => 'percent',
                'discount_value' => 20.0,
                'reason' => 'Diskon promo akhir tahun',
            ]);

        $wrongRes->assertStatus(401)
            ->assertJsonPath('error_code', 'INVALID_SUPERVISOR_PIN');

        // 1b. PIN default lama (backdoor) harus ditolak
        $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/approval/authorize', [
                'pin' => '123456',
                'discount_type' => 'percent',
                'discount_value' => 20.0,
                'reason' => 'Percobaan PIN default',
            ])
            ->assertStatus(401)
            ->assertJsonPath('error_code', 'INVALID_SUPERVISOR_PIN');

        // 2. Kredensial supervisor sah dari tenant yang sama
        $validRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/approval/authorize', [
                'pin' => 'password123',
                'discount_type' => 'percent',
                'discount_value' => 20.0,
                'reason' => 'Diskon promo akhir tahun',
            ]);

        $validRes->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.authorized', true);

        // Verifikasi audit trail di approval_requests
        $reqNum = $validRes->json('data.approval_request_number');
        $this->assertNotEmpty($reqNum);

        $record = DB::table('approval_requests')->where('request_number', $reqNum)->first();
        $this->assertNotNull($record);
        $this->assertEquals('approved', $record->status);
    }

    /**
     * Test 4: Format dan Generate Struk Digital WhatsApp Gateway
     */
    public function test_whatsapp_receipt_generation(): void
    {
        $featId = DB::table('features')->where('feature_key', 'pos.whatsapp_receipt')->value('id');
        if ($featId) {
            DB::table('tenant_entitlement_overrides')->updateOrInsert(
                ['tenant_id' => 1, 'feature_id' => $featId, 'target_key' => 'pos.whatsapp_receipt'],
                ['override_type' => 'feature_grant', 'reason' => 'Test WA receipt', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]
            );
            \Illuminate\Support\Facades\Cache::flush();
        }

        // Ambil salah satu invoice yang ada
        $sale = DB::table('sales')->where('tenant_id', 1)->first();
        if (!$sale) {
            $this->markTestSkipped('Belum ada transaksi sale di database.');
        }

        $response = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/whatsapp/receipt', [
                'invoice_number' => $sale->invoice_number,
                'phone_number' => '081234567890',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $tenantName = strtoupper((string) (DB::table('tenants')->where('id', 1)->value('name') ?? 'SALAMPOS STORE'));

        $data = $response->json('data');
        $this->assertArrayHasKey('message', $data);
        $this->assertArrayHasKey('whatsapp_url', $data);
        $this->assertStringContainsString($tenantName, $data['message']);
        $this->assertStringContainsString($sale->invoice_number, $data['message']);
        $this->assertStringContainsString('6281234567890', $data['whatsapp_url']);
    }

    /**
     * Test 5: Kredensial supervisor dari tenant lain tidak boleh mengesahkan diskon
     */
    public function test_supervisor_credentials_from_other_tenant_are_rejected(): void
    {
        $suffix = substr((string) uniqid(), -7);

        $otherTenantId = DB::table('tenants')->insertGetId([
            'name' => 'Toko Lain ' . $suffix,
            'slug' => 'toko-lain-' . $suffix,
            'business_code' => 'SLM-' . strtoupper($suffix),
            'email' => 'tokolain-' . $suffix . '@example.test',
            'phone' => '081200000001',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $foreignOwner = User::factory()->create([
            'name' => 'Owner Toko Lain',
            'email' => 'owner-lain-' . $suffix . '@example.test',
            'role' => 'owner',
            'status' => 'active',
            'password' => 'RahasiaTokoLain123',
        ]);

        DB::table('tenant_users')->insert([
            'tenant_id' => $otherTenantId,
            'user_id' => $foreignOwner->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/approval/authorize', [
                'pin' => 'RahasiaTokoLain123',
                'discount_type' => 'percent',
                'discount_value' => 20.0,
                'reason' => 'Percobaan kredensial lintas tenant',
            ])
            ->assertStatus(401)
            ->assertJsonPath('error_code', 'INVALID_SUPERVISOR_PIN');

        $this->assertDatabaseMissing('approval_requests', [
            'tenant_id' => 1,
            'responded_by' => $foreignOwner->id,
        ]);
    }
}
