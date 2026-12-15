<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Isolasi tenant pada Omnichannel, kalkulasi transaksi, dan ringkasan eksekutif harian.
 */
class TenantIsolationHardeningTest extends TestCase
{
    use DatabaseTransactions;

    protected User $tenantOneAdmin;

    protected User $tenantThreeOwner;

    protected int $tenantOneId = 1;

    protected int $tenantThreeId = 3;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantOneAdmin = User::where('email', 'admin@salampos.id')->firstOrFail();
        $this->tenantThreeOwner = User::where('email', 'alfredo@salam.id')->firstOrFail();

        // Pastikan keanggotaan tenant pada data uji konsisten
        $this->assertDatabaseHas('tenant_users', [
            'tenant_id' => $this->tenantOneId,
            'user_id' => $this->tenantOneAdmin->id,
            'membership_status' => 'active',
        ]);
        $this->assertDatabaseHas('tenant_users', [
            'tenant_id' => $this->tenantThreeId,
            'user_id' => $this->tenantThreeOwner->id,
            'membership_status' => 'active',
        ]);
    }

    public function test_omnichannel_settings_only_lists_employees_of_current_tenant(): void
    {
        $response = $this->actingAs($this->tenantOneAdmin, 'sanctum')
            ->getJson('/api/v2/omnichannel/settings')
            ->assertStatus(200);

        $employeeEmails = collect($response->json('data.employees'))->pluck('email')->all();

        $this->assertContains($this->tenantOneAdmin->email, $employeeEmails);
        $this->assertNotContains($this->tenantThreeOwner->email, $employeeEmails);

        // Tenant 3 hanya melihat pemiliknya sendiri
        $tenantThreeResponse = $this->actingAs($this->tenantThreeOwner, 'sanctum')
            ->getJson('/api/v2/omnichannel/settings')
            ->assertStatus(200);

        $tenantThreeEmails = collect($tenantThreeResponse->json('data.employees'))->pluck('email')->all();

        $this->assertSame([$this->tenantThreeOwner->email], $tenantThreeEmails);
    }

    public function test_tenant_header_cannot_be_spoofed_to_another_tenant(): void
    {
        // Header tenant asing ditolak sebelum controller sempat membaca data tenant tersebut
        $this->actingAs($this->tenantOneAdmin, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $this->tenantThreeId)
            ->getJson('/api/v2/saas/store-settings')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ERR_FORBIDDEN_TENANT_ACCESS');

        // Tanpa header, data yang dikembalikan tetap milik tenant sendiri
        $this->flushHeaders();

        $this->actingAs($this->tenantOneAdmin, 'sanctum')
            ->getJson('/api/v2/saas/store-settings')
            ->assertStatus(200)
            ->assertJsonPath('data.profile.id', $this->tenantOneId);
    }

    public function test_omnichannel_settings_reject_designated_cashier_of_another_tenant(): void
    {
        $payload = [
            'default_branch_id' => (int) DB::table('branches')->where('tenant_id', $this->tenantOneId)->value('id'),
            'default_warehouse_id' => 1,
            'cashier_handler_mode' => 'designated',
            'reservation_ttl_minutes' => 30,
        ];

        // User tenant lain tidak boleh dijadikan kasir online
        $this->actingAs($this->tenantOneAdmin, 'sanctum')
            ->postJson('/api/v2/omnichannel/settings', array_merge($payload, [
                'designated_user_ids' => [$this->tenantThreeOwner->id],
            ]))
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_VALIDATION_FAILED');

        // Anggota aktif tenant sendiri tetap diterima
        $ownCashier = User::where('email', 'kasir@salampos.id')->firstOrFail();

        $this->actingAs($this->tenantOneAdmin, 'sanctum')
            ->postJson('/api/v2/omnichannel/settings', array_merge($payload, [
                'designated_user_ids' => [$ownCashier->id],
            ]))
            ->assertStatus(200)
            ->assertJsonPath('data.settings.designated_user_ids', [$ownCashier->id]);
    }

    public function test_branch_header_of_another_tenant_is_rejected(): void
    {
        $foreignBranchId = (int) DB::table('branches')
            ->where('tenant_id', $this->tenantThreeId)
            ->value('id');

        $this->assertGreaterThan(0, $foreignBranchId);

        $this->actingAs($this->tenantOneAdmin, 'sanctum')
            ->withHeader('X-Branch-ID', (string) $foreignBranchId)
            ->getJson('/api/v2/saas/store-settings')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ERR_FORBIDDEN_BRANCH_ACCESS');
    }

    public function test_branch_header_of_own_tenant_is_accepted(): void
    {
        $ownBranchId = (int) DB::table('branches')
            ->where('tenant_id', $this->tenantOneId)
            ->value('id');

        $this->assertGreaterThan(0, $ownBranchId);

        $this->actingAs($this->tenantOneAdmin, 'sanctum')
            ->withHeader('X-Branch-ID', (string) $ownBranchId)
            ->getJson('/api/v2/saas/store-settings')
            ->assertStatus(200);
    }

    public function test_branch_header_of_another_tenant_is_rejected_even_with_own_tenant_header(): void
    {
        $foreignBranchId = (int) DB::table('branches')
            ->where('tenant_id', $this->tenantThreeId)
            ->value('id');

        $this->actingAs($this->tenantOneAdmin, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $this->tenantOneId)
            ->withHeader('X-Branch-ID', (string) $foreignBranchId)
            ->getJson('/api/v2/saas/store-settings')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ERR_FORBIDDEN_BRANCH_ACCESS');
    }

    public function test_online_order_rejects_product_variant_of_another_tenant(): void
    {
        $foreignVariantId = (int) DB::table('product_variants as pv')
            ->join('products as p', 'pv.product_id', '=', 'p.id')
            ->where('p.tenant_id', $this->tenantOneId)
            ->value('pv.id');

        $this->assertGreaterThan(0, $foreignVariantId);

        $this->actingAs($this->tenantThreeOwner, 'sanctum')
            ->postJson('/api/v2/omnichannel/orders', [
                'warehouse_id' => 1,
                'customer_name' => 'Pembeli Lintas Tenant',
                'items' => [
                    [
                        'product_variant_id' => $foreignVariantId,
                        'quantity' => 1,
                        'unit_price' => 10000,
                    ],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_VALIDATION_FAILED');

        // Tidak ada pesanan maupun item yang terlanjur tersimpan untuk tenant 3
        $this->assertSame(0, DB::table('sales_orders')->where('tenant_id', $this->tenantThreeId)->count());
    }

    public function test_confirm_order_rejects_branch_warehouse_and_payment_method_of_another_tenant(): void
    {
        $variant = DB::table('product_variants')->where('tenant_id', $this->tenantOneId)->first();
        $warehouse = DB::table('warehouses')->where('tenant_id', $this->tenantOneId)->first();
        $paymentMethod = DB::table('payment_methods')->where('tenant_id', $this->tenantOneId)->first();

        if (!$variant || !$warehouse || !$paymentMethod) {
            $this->markTestSkipped('Data master varian, gudang, atau metode pembayaran belum tersedia.');
        }

        DB::table('inventory_balances')->updateOrInsert(
            [
                'tenant_id' => $this->tenantOneId,
                'warehouse_id' => $warehouse->id,
                'product_variant_id' => $variant->id,
            ],
            [
                'on_hand_qty' => 40,
                'reserved_qty' => 0,
                'available_qty' => 40,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        $orderId = $this->actingAs($this->tenantOneAdmin, 'sanctum')
            ->postJson('/api/v2/omnichannel/orders', [
                'warehouse_id' => $warehouse->id,
                'customer_name' => 'Pembeli Validasi Tenant',
                'items' => [
                    [
                        'product_variant_id' => $variant->id,
                        'quantity' => 1,
                        'unit_price' => 15000,
                    ],
                ],
            ])
            ->assertStatus(201)
            ->json('data.id');

        $foreignBranchId = (int) DB::table('branches')->where('tenant_id', $this->tenantThreeId)->value('id');
        $foreignWarehouseId = (int) DB::table('warehouses')->where('tenant_id', $this->tenantThreeId)->value('id');
        $foreignPaymentMethodId = (int) DB::table('payment_methods')->where('tenant_id', $this->tenantThreeId)->value('id');

        // Cabang tenant lain ditolak
        $this->actingAs($this->tenantOneAdmin, 'sanctum')
            ->postJson("/api/v2/omnichannel/orders/{$orderId}/confirm", [
                'warehouse_id' => $warehouse->id,
                'branch_id' => $foreignBranchId,
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_VALIDATION_FAILED');

        // Gudang tenant lain ditolak
        $this->actingAs($this->tenantOneAdmin, 'sanctum')
            ->postJson("/api/v2/omnichannel/orders/{$orderId}/confirm", [
                'warehouse_id' => $foreignWarehouseId,
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_VALIDATION_FAILED');

        // Metode pembayaran tenant lain ditolak
        $this->actingAs($this->tenantOneAdmin, 'sanctum')
            ->postJson("/api/v2/omnichannel/orders/{$orderId}/confirm", [
                'warehouse_id' => $warehouse->id,
                'payment_method_id' => $foreignPaymentMethodId,
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_VALIDATION_FAILED');

        // Kombinasi milik tenant sendiri tetap berhasil dikonfirmasi
        $this->actingAs($this->tenantOneAdmin, 'sanctum')
            ->postJson("/api/v2/omnichannel/orders/{$orderId}/confirm", [
                'warehouse_id' => $warehouse->id,
                'branch_id' => (int) DB::table('branches')->where('tenant_id', $this->tenantOneId)->value('id'),
                'payment_method_id' => $paymentMethod->id,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.order.status', 'confirmed');
    }

    public function test_tax_calculation_rejects_product_variant_of_another_tenant(): void
    {
        $foreignVariantId = (int) DB::table('product_variants as pv')
            ->join('products as p', 'pv.product_id', '=', 'p.id')
            ->where('p.tenant_id', $this->tenantOneId)
            ->value('pv.id');

        $this->actingAs($this->tenantThreeOwner, 'sanctum')
            ->postJson('/api/v2/tax/calculate', [
                'items' => [
                    [
                        'product_variant_id' => $foreignVariantId,
                        'quantity' => 1,
                        'unit_price' => 50000,
                    ],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_VALIDATION_FAILED');

        // Varian milik tenant sendiri tetap dapat dihitung bila tanpa product_variant_id
        $this->actingAs($this->tenantThreeOwner, 'sanctum')
            ->postJson('/api/v2/tax/calculate', [
                'items' => [
                    [
                        'quantity' => 1,
                        'unit_price' => 50000,
                    ],
                ],
            ])
            ->assertStatus(200);
    }

    public function test_daily_summary_is_dispatched_to_tenant_owner_not_first_user(): void
    {
        $exitCode = Artisan::call('reports:send-daily-summary', [
            '--tenant' => $this->tenantThreeId,
            '--channel' => 'all',
        ]);

        $this->assertEquals(0, $exitCode);

        $notification = DB::table('system_notifications')
            ->where('tenant_id', $this->tenantThreeId)
            ->where('source_type', 'daily_executive_summary')
            ->where('channel', 'whatsapp')
            ->latest('id')
            ->first();

        $this->assertNotNull($notification);
        $this->assertSame($this->tenantThreeOwner->id, (int) $notification->user_id);
    }

    public function test_daily_summary_ignores_branch_of_another_tenant(): void
    {
        $foreignBranchId = (int) DB::table('branches')
            ->where('tenant_id', $this->tenantThreeId)
            ->value('id');

        $this->assertGreaterThan(0, $foreignBranchId);

        $this->actingAs($this->tenantOneAdmin, 'sanctum')
            ->getJson('/api/v2/reporting/daily-summary/preview?branch_id=' . $foreignBranchId)
            ->assertStatus(403);
    }

    public function test_user_without_tenant_membership_does_not_fallback_to_tenant_one(): void
    {
        $orphanUser = User::create([
            'name' => 'Orphan Test User',
            'email' => 'orphan-test-' . uniqid() . '@salampos.id',
            'password' => bcrypt('Secret123!'),
            'role' => 'cashier',
            'status' => 'active',
        ]);

        $this->assertNull($orphanUser->tenant_id);
        $this->assertNull($orphanUser->branch_id);

        $this->actingAs($orphanUser, 'sanctum')
            ->getJson('/api/v2/catalog/products')
            ->assertStatus(400);
    }

    public function test_super_admin_cannot_use_nonexistent_or_mismatched_branch_header(): void
    {
        $superAdmin = User::where('role', 'super_admin')->first();
        if (!$superAdmin) {
            $this->markTestSkipped('Super admin user not found.');
        }

        $foreignBranchId = (int) DB::table('branches')
            ->where('tenant_id', $this->tenantThreeId)
            ->value('id');

        $this->actingAs($superAdmin, 'sanctum')
            ->withHeaders([
                'X-Tenant-ID' => (string) $this->tenantOneId,
                'X-Branch-ID' => (string) $foreignBranchId,
            ])
            ->getJson('/api/v2/catalog/products')
            ->assertStatus(403);
    }

    public function test_unsigned_billing_and_omnichannel_webhooks_are_rejected(): void
    {
        $this->postJson('/api/v2/platform/billing/webhook/midtrans', [
            'order_id' => 'INV-FAKE-001',
            'transaction_status' => 'settlement',
        ])->assertStatus(401);

        $this->postJson('/api/v2/omnichannel/webhooks/shopee', [
            'tenant_id' => $this->tenantOneId,
            'customer_name' => 'Penipu Webhook',
            'items' => [['product_variant_id' => 1, 'quantity' => 1, 'unit_price' => 1000]],
        ])->assertStatus(401);
    }

    public function test_cashier_is_blocked_from_finance_procurement_billing_and_employee_list(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier', 'status' => 'active']);
        DB::table('tenant_users')->insert([
            'tenant_id' => $this->tenantOneId,
            'user_id' => $cashier->id,
            'membership_status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // SEC-10: Cashier tidak menerima daftar PII karyawan di store-settings
        $settingsRes = $this->actingAs($cashier, 'sanctum')
            ->getJson('/api/v2/saas/store-settings')
            ->assertStatus(200);
        $this->assertSame([], $settingsRes->json('data.employees'));

        // SEC-12: Cashier ditolak saat membuat invoice langganan
        $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/v2/platform/billing/invoices', [
                'subscription_plan_id' => 1,
                'duration_months' => 1,
                'payment_mode' => 'manual_transfer',
            ])->assertStatus(403);

        // SEC-17: Cashier ditolak di modul Finance
        $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/v2/finance/journals', [])
            ->assertStatus(403);

        // SEC-18: Cashier ditolak di modul Procurement
        $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/v2/procurement/orders', [])
            ->assertStatus(403);
    }
}
