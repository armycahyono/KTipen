<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductionSecurityHardeningTest extends TestCase
{
    use DatabaseTransactions;

    private function createTenantFixture(string $suffix): array
    {
        $owner = User::factory()->create([
            'name' => "Owner S6A {$suffix}",
            'email' => "owner-s6a-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko S6A {$suffix}",
            'slug' => "toko-s6a-{$suffix}",
            'business_code' => 'S6A-' . strtoupper($suffix),
            'email' => "toko-s6a-{$suffix}@example.test",
            'phone' => '081200001111',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'owner_user_id' => $owner->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $owner->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branch1Id = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'B1-' . strtoupper($suffix),
            'name' => 'Cabang 1',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branch2Id = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'B2-' . strtoupper($suffix),
            'name' => 'Cabang 2',
            'is_main_branch' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cashier = User::factory()->create([
            'name' => "Kasir S6A {$suffix}",
            'email' => "kasir-s6a-{$suffix}@example.test",
            'role' => 'cashier',
            'status' => 'active',
        ]);

        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $cashier->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return compact('owner', 'cashier', 'tenantId', 'branch1Id', 'branch2Id');
    }

    public function test_1_tenant_isolation_on_support_tickets_audit_trail_and_header_spoof(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $tA = $this->createTenantFixture("a-{$sfx}");
        $tB = $this->createTenantFixture("b-{$sfx}");

        // Tenant A membuat support ticket (tanpa X-Tenant-ID -> harus masuk ke Tenant A, bukan Tenant 1)
        $ticketRes = $this->actingAs($tA['owner'], 'sanctum')
            ->postJson('/api/v2/saas/support-tickets', [
                'subject' => 'Tiket Rahasia A',
                'description' => 'Detail internal tenant A',
                'priority' => 'high',
            ])
            ->assertStatus(201);

        $ticketId = (int) $ticketRes->json('data.id');
        $this->assertDatabaseHas('system_notifications', [
            'id' => $ticketId,
            'tenant_id' => $tA['tenantId'],
        ]);

        // Tenant B tidak boleh melihat tiket Tenant A
        $tBTickets = $this->actingAs($tB['owner'], 'sanctum')
            ->getJson('/api/v2/saas/support-tickets')
            ->assertStatus(200)
            ->json('data');
        $this->assertFalse(collect($tBTickets)->contains('id', $ticketId));

        // Tenant B mencoba spoofing X-Tenant-ID milik Tenant A -> 403
        $this->actingAs($tB['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tA['tenantId'])
            ->getJson('/api/v2/saas/audit-trail')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ERR_FORBIDDEN_TENANT_ACCESS');
    }

    public function test_2_branch_isolation_blocks_cross_branch_header_and_restricted_user(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $t = $this->createTenantFixture($sfx);

        DB::table('user_branch_access')->insert([
            'tenant_id' => $t['tenantId'],
            'user_id' => $t['cashier']->id,
            'branch_id' => $t['branch1Id'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Kasir cabang 1 mencoba mengakses dengan X-Branch-ID cabang 2 -> 403
        $this->actingAs($t['cashier'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $t['tenantId'])
            ->withHeader('X-Branch-ID', (string) $t['branch2Id'])
            ->getJson('/api/v2/experience/configuration')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ERR_FORBIDDEN_BRANCH_ACCESS');
    }

    public function test_3_cashier_is_blocked_from_admin_platform_and_private_file_endpoints(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $t = $this->createTenantFixture($sfx);

        // Kasir ditolak pada audit-trail, platform audit-logs, webhooks, dan billing proof
        $this->actingAs($t['cashier'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $t['tenantId'])
            ->getJson('/api/v2/saas/audit-trail')
            ->assertStatus(403);

        $this->actingAs($t['cashier'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $t['tenantId'])
            ->getJson('/api/v2/platform/audit-logs')
            ->assertStatus(403);

        $this->actingAs($t['cashier'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $t['tenantId'])
            ->postJson('/api/v2/platform/webhooks', [
                'name' => 'Rogue Webhook',
                'target_url' => 'https://evil.example.test/hook',
                'subscribed_events' => ['sale.created'],
            ])
            ->assertStatus(403);

        $this->actingAs($t['cashier'], 'sanctum')
            ->getJson('/api/v2/platform/billing/invoices/1/proof')
            ->assertStatus(403);

        $this->actingAs($t['cashier'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $t['tenantId'])
            ->getJson('/api/v2/crm/customers/1/kyc-photo/id_card')
            ->assertStatus(403);
    }

    public function test_4_revoked_token_and_inactive_user_token_are_rejected_and_security_headers_present(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $t = $this->createTenantFixture($sfx);

        // Terbitkan token Sanctum nyata
        $plainToken = $t['cashier']->createToken('pos-test-device')->plainTextToken;

        // Pastikan response menyertakan security headers & Sanctum expiration > 0
        $this->assertGreaterThan(0, (int) config('sanctum.expiration'));

        $meRes = $this->withHeader('Authorization', "Bearer {$plainToken}")
            ->getJson('/api/v2/auth/me')
            ->assertStatus(200);
        $meRes->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN');

        // Nonaktifkan akun tanpa menghapus token -> middleware ValidateTenantHeader wajib memblokir (403 ERR_USER_INACTIVE)
        DB::table('users')->where('id', $t['cashier']->id)->update(['status' => 'inactive']);
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', "Bearer {$plainToken}")
            ->getJson('/api/v2/auth/me')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ERR_USER_INACTIVE');

        // Aktifkan kembali lalu logout -> token dicabut, request berikutnya wajib 401
        DB::table('users')->where('id', $t['cashier']->id)->update(['status' => 'active']);
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', "Bearer {$plainToken}")
            ->postJson('/api/v2/auth/logout')
            ->assertStatus(200);

        // Reset auth guard cache di dalam test agar Sanctum memverifikasi token ulang dari DB
        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', "Bearer {$plainToken}")
            ->getJson('/api/v2/auth/me')
            ->assertStatus(401);
    }

    public function test_5_checkout_rejects_manipulated_price_underpayment_and_prevents_duplicate_uuid(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $t = $this->createTenantFixture($sfx);

        $warehouseId = DB::table('warehouses')->insertGetId([
            'tenant_id' => $t['tenantId'],
            'branch_id' => $t['branch1Id'],
            'warehouse_code' => 'WH-' . strtoupper($sfx),
            'name' => 'Gudang 1',
            'warehouse_type' => 'sales',
            'is_default' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('branch_warehouse')->insert([
            'tenant_id' => $t['tenantId'],
            'branch_id' => $t['branch1Id'],
            'warehouse_id' => $warehouseId,
            'is_default' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $terminalId = DB::table('pos_terminals')->insertGetId([
            'tenant_id' => $t['tenantId'],
            'branch_id' => $t['branch1Id'],
            'terminal_code' => 'POS-' . strtoupper($sfx),
            'terminal_name' => 'Kasir 1',
            'device_identifier' => 'DEV-' . strtoupper($sfx),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $registerId = DB::table('cash_registers')->insertGetId([
            'tenant_id' => $t['tenantId'],
            'branch_id' => $t['branch1Id'],
            'code' => 'REG-' . strtoupper($sfx),
            'name' => 'Laci 1',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $shiftId = DB::table('cashier_shifts')->insertGetId([
            'tenant_id' => $t['tenantId'],
            'branch_id' => $t['branch1Id'],
            'pos_terminal_id' => $terminalId,
            'cash_register_id' => $registerId,
            'user_id' => $t['owner']->id,
            'shift_number' => 'SHF-' . strtoupper($sfx),
            'opening_cash' => 100000,
            'expected_cash' => 100000,
            'opened_at' => now(),
            'status' => 'open',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $paymentMethodId = DB::table('payment_methods')->insertGetId([
            'tenant_id' => $t['tenantId'],
            'code' => 'CASH',
            'name' => 'Tunai',
            'type' => 'cash',
            'is_cash' => true,
            'is_active' => true,
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $prodRes = $this->actingAs($t['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $t['tenantId'])
            ->withHeader('X-Branch-ID', (string) $t['branch1Id'])
            ->postJson('/api/v2/catalog/products', [
                'product_name' => 'Kopi Hitam',
                'selling_price' => 15000,
                'cost_price' => 5000,
                'initial_stock' => 10,
                'warehouse_id' => $warehouseId,
            ])
            ->assertStatus(201);
        $variantId = (int) $prodRes->json('data.variant.id');

        // 1. Manipulasi harga (kirim unit_price = 1000 & tender_amount = 1000 padahal harga katalog 15.000) -> ditolak 422
        $uuid = (string) Str::uuid();
        $this->actingAs($t['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $t['tenantId'])
            ->withHeader('X-Branch-ID', (string) $t['branch1Id'])
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $t['branch1Id'],
                'warehouse_id' => $warehouseId,
                'offline_sale_id' => $uuid,
                'items' => [
                    ['product_variant_id' => $variantId, 'quantity' => 1, 'unit_price' => 1000],
                ],
                'payments' => [
                    ['payment_method_id' => $paymentMethodId, 'tender_amount' => 1000],
                ],
            ])
            ->assertStatus(422);

        // 2. Checkout sah dengan UUID yang sama, lalu kirim ulang -> hanya 1 transaksi tercipta (idempotent)
        $validPayload = [
            'branch_id' => $t['branch1Id'],
            'warehouse_id' => $warehouseId,
            'offline_sale_id' => $uuid,
            'items' => [
                ['product_variant_id' => $variantId, 'quantity' => 1, 'unit_price' => 15000],
            ],
            'payments' => [
                ['payment_method_id' => $paymentMethodId, 'tender_amount' => 15000],
            ],
        ];

        $first = $this->actingAs($t['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $t['tenantId'])
            ->withHeader('X-Branch-ID', (string) $t['branch1Id'])
            ->postJson('/api/v2/pos/checkout', $validPayload)
            ->assertStatus(201);

        $retry = $this->actingAs($t['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $t['tenantId'])
            ->withHeader('X-Branch-ID', (string) $t['branch1Id'])
            ->postJson('/api/v2/pos/checkout', $validPayload)
            ->assertStatus(201);

        $this->assertEquals($first->json('data.id'), $retry->json('data.id'));
        $this->assertEquals(
            1,
            DB::table('sales')->where('tenant_id', $t['tenantId'])->where('offline_sale_uuid', $uuid)->count()
        );
    }
}
