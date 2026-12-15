<?php

namespace Tests\Feature;

use App\Core\Support\DocumentSequence;
use App\Models\User;
use App\Modules\Finance\Application\Services\AccountsPayableService;
use App\Modules\Finance\Application\Services\GeneralLedgerService;
use App\Modules\Finance\Application\Services\StandardCoaService;
use App\Modules\Finance\Domain\Models\FinancialAccount;
use App\Modules\Finance\Domain\Models\Payable;
use App\Modules\Inventory\Domain\Models\Warehouse;
use App\Modules\Omnichannel\Domain\Models\SalesOrder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class Phase3BatchCMediumFixesTest extends TestCase
{
    use DatabaseTransactions;

    private function seedEnvironment(): array
    {
        $suffix = substr(md5((string) microtime(true)), 0, 6);

        $owner = User::factory()->create([
            'email' => "owner-p3c-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Tenant P3C {$suffix}",
            'slug' => "tenant-p3c-{$suffix}",
            'business_code' => 'P3C-' . strtoupper($suffix),
            'email' => "p3c-{$suffix}@example.test",
            'phone' => '0815000099',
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

        $branchA = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Cabang A',
            'branch_code' => "BA-{$suffix}",
            'branch_type' => 'store',
            'status' => 'active',
            'is_main_branch' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branchB = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Cabang B',
            'branch_code' => "BB-{$suffix}",
            'branch_type' => 'store',
            'status' => 'active',
            'is_main_branch' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $whA = Warehouse::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'branch_id' => $branchA,
            'warehouse_code' => "WHA-{$suffix}",
            'name' => 'Gudang A',
            'warehouse_type' => 'sales',
            'is_default' => true,
            'status' => 'active',
        ]);

        $whB = Warehouse::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'branch_id' => $branchB,
            'warehouse_code' => "WHB-{$suffix}",
            'name' => 'Gudang B',
            'warehouse_type' => 'sales',
            'is_default' => true,
            'status' => 'active',
        ]);

        DB::table('branch_warehouse')->insert([
            [
                'tenant_id' => $tenantId,
                'branch_id' => $branchA,
                'warehouse_id' => $whA->id,
                'is_default' => true,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenantId,
                'branch_id' => $branchB,
                'warehouse_id' => $whB->id,
                'is_default' => true,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $planId = DB::table('subscription_plans')->where('code', 'ENTERPRISE')->value('id');
        if (!$planId) {
            $planId = DB::table('subscription_plans')->insertGetId([
                'code' => 'ENTERPRISE',
                'name' => 'Enterprise',
                'price_monthly' => 0,
                'price_yearly' => 0,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('tenant_subscriptions')->insert([
            'tenant_id' => $tenantId,
            'subscription_plan_id' => $planId,
            'status' => 'active',
            'billing_cycle' => 'monthly',
            'start_date' => now()->subDay(),
            'end_date' => now()->addMonth(),
            'auto_renew' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(StandardCoaService::class)->setupStandardAccounts($tenantId, $branchA);
        app(GeneralLedgerService::class)->ensureDefaultAccountMappings($tenantId);

        $cashPmId = DB::table('payment_methods')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => 'CASH',
            'name' => 'Tunai',
            'type' => 'cash',
            'is_cash' => true,
            'is_active' => true,
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cashAcc = FinancialAccount::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('account_type', 'cash')
            ->firstOrFail();
        $cashAcc->update(['current_balance' => 1000000]);

        $unitId = DB::table('units')->insertGetId([
            'tenant_id' => $tenantId,
            'unit_name' => 'Pcs',
            'unit_symbol' => 'pcs',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $catId = DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Umum',
            'slug' => "umum-{$suffix}",
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $productId = DB::table('products')->insertGetId([
            'tenant_id' => $tenantId,
            'product_category_id' => $catId,
            'product_code' => "PRD-{$suffix}",
            'product_name' => "Produk P3C {$suffix}",
            'slug' => "produk-p3c-{$suffix}",
            'product_type' => 'goods',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $variantId = DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenantId,
            'product_id' => $productId,
            'sku' => "VAR-{$suffix}",
            'variant_name' => 'Default',
            'base_unit_id' => $unitId,
            'is_default' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return compact(
            'suffix',
            'owner',
            'tenantId',
            'branchA',
            'branchB',
            'whA',
            'whB',
            'cashPmId',
            'cashAcc',
            'variantId'
        );
    }

    public function test_med_01_and_03_atomic_sequence_and_ap_rounding_tolerance(): void
    {
        $env = $this->seedEnvironment();
        $tenantId = $env['tenantId'];

        $prefix = 'AR-' . now()->format('Ymd') . '-';
        $first = DocumentSequence::next($tenantId, 'receivables', 'receivable_number', $prefix, 4);
        $this->assertSame($prefix . '0001', $first);

        $supplierId = DB::table('suppliers')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => 'SUP-' . $env['suffix'],
            'name' => 'Supplier AP',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $payable = Payable::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'branch_id' => $env['branchA'],
            'supplier_id' => $supplierId,
            'payable_number' => 'AP-RND-' . $env['suffix'],
            'source_type' => 'manual',
            'source_id' => 1,
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'original_amount' => 100000.005,
            'paid_amount' => 0,
            'remaining_amount' => 100000.005,
            'status' => 'unpaid',
        ]);

        // Bayar 100.000 -> selisih 0.005 <= 0.009 -> Payable wajib lunas (paid, remaining = 0)
        $res = app(AccountsPayableService::class)->settlePayment(
            tenantId: $tenantId,
            payableId: $payable->id,
            amount: 100000.0,
            paymentMethodId: $env['cashPmId'],
            financialAccountId: $env['cashAcc']->id,
            userId: $env['owner']->id
        );

        $this->assertSame('paid', $res['payable']->status);
        $this->assertEquals(0.0, (float) $res['payable']->remaining_amount);
    }

    public function test_med_02_reporting_labels_use_moving_average_instead_of_fifo(): void
    {
        $env = $this->seedEnvironment();
        $headers = ['X-Tenant-ID' => (string) $env['tenantId']];

        $invVal = $this->actingAs($env['owner'], 'sanctum')->withHeaders($headers)
            ->getJson('/api/v2/reporting/center?report=inventory_valuation')->assertOk();
        $this->assertStringContainsString('Moving Average', $invVal->json('data.title'));
        $this->assertStringNotContainsString('FIFO', $invVal->json('data.title'));

        $pnl = $this->actingAs($env['owner'], 'sanctum')->withHeaders($headers)
            ->getJson('/api/v2/reporting/center?report=finance_pnl')->assertOk();
        $this->assertStringContainsString('Moving Average', $pnl->json('data.subtitle'));
        $this->assertStringNotContainsString('FIFO', $pnl->json('data.subtitle'));
    }

    public function test_med_04_update_warehouse_syncs_branch_warehouse_and_cross_branch_transfer_allowed(): void
    {
        $env = $this->seedEnvironment();
        $tenantId = $env['tenantId'];
        $headers = ['X-Tenant-ID' => (string) $tenantId];

        // Admin cabang A hanya punya akses ke Cabang A / Gudang A
        $adminA = User::factory()->create([
            'email' => "admina-p3c-{$env['suffix']}@example.test",
            'role' => 'admin',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $adminA->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_branch_access')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $adminA->id,
            'branch_id' => $env['branchA'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_warehouse_access')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $adminA->id,
            'warehouse_id' => $env['whA']->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // updateWarehouse menonaktifkan Gudang B -> branch_warehouse ikut menjadi inactive
        $this->actingAs($env['owner'], 'sanctum')->withHeaders($headers)
            ->putJson("/api/v2/inventory/warehouses/{$env['whB']->id}", [
                'warehouse_code' => $env['whB']->warehouse_code,
                'name' => 'Gudang B Updated',
                'branch_id' => $env['branchB'],
                'warehouse_type' => 'sales',
                'is_default' => true,
                'status' => 'inactive',
            ])->assertOk();

        $this->assertSame('inactive', DB::table('branch_warehouse')
            ->where('tenant_id', $tenantId)
            ->where('branch_id', $env['branchB'])
            ->where('warehouse_id', $env['whB']->id)
            ->value('status'));

        // Aktifkan kembali Gudang B agar bisa menerima transfer
        $this->actingAs($env['owner'], 'sanctum')->withHeaders($headers)
            ->putJson("/api/v2/inventory/warehouses/{$env['whB']->id}", [
                'warehouse_code' => $env['whB']->warehouse_code,
                'name' => 'Gudang B Updated',
                'branch_id' => $env['branchB'],
                'warehouse_type' => 'sales',
                'is_default' => true,
                'status' => 'active',
            ])->assertOk();

        // Admin Cabang A membuat transfer dari Gudang A (diakses) ke Gudang B (cabang lain aktif) -> BERHASIL (201)
        $this->actingAs($adminA, 'sanctum')->withHeaders($headers)
            ->postJson('/api/v2/inventory/transfers', [
                'source_warehouse_id' => $env['whA']->id,
                'destination_warehouse_id' => $env['whB']->id,
                'items' => [['product_variant_id' => $env['variantId'], 'quantity' => 2]],
            ])->assertStatus(201);
    }

    public function test_med_05_omnichannel_cancel_auth_outbox_shipments_and_webhook_throttle(): void
    {
        $env = $this->seedEnvironment();
        $tenantId = $env['tenantId'];
        $headers = ['X-Tenant-ID' => (string) $tenantId];

        $providerId = DB::table('shipping_providers')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => 'JNE-' . $env['suffix'],
            'name' => 'JNE Reguler',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $order = SalesOrder::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'branch_id' => $env['branchA'],
            'order_number' => 'ORD-P3C-' . $env['suffix'],
            'source_channel' => 'web',
            'delivery_method' => 'delivery',
            'shipping_provider_id' => $providerId,
            'customer_name' => 'Pembeli Online',
            'customer_phone' => '0812345678',
            'shipping_address' => 'Jl. Merdeka 1',
            'subtotal' => 50000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'shipping_cost' => 10000,
            'grand_total' => 60000,
            'status' => 'confirmed',
            'payment_status' => 'paid',
            'order_date' => now(),
        ]);

        // Cancel order berstatus confirmed harus mengembalikan 422 (bukan 500)
        $this->actingAs($env['owner'], 'sanctum')->withHeaders($headers)
            ->postJson("/api/v2/omnichannel/orders/{$order->id}/cancel")
            ->assertStatus(422);

        // Update status ke shipped dengan nomor resi -> membuat record di order_fulfillments & shipments
        $this->actingAs($env['owner'], 'sanctum')->withHeaders($headers)
            ->postJson("/api/v2/omnichannel/orders/{$order->id}/status", [
                'status' => 'shipped',
                'courier_name' => 'JNE',
                'tracking_number' => 'RESI-998877',
            ])->assertOk();

        $this->assertDatabaseHas('shipments', [
            'tenant_id' => $tenantId,
            'waybill_number' => 'RESI-998877',
            'status' => 'in_transit',
        ]);

        // Cancel pending order -> status cancelled + Outbox event omnichannel.order.cancelled
        $pendingOrder = SalesOrder::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'branch_id' => $env['branchA'],
            'order_number' => 'ORD-P3C-PND-' . $env['suffix'],
            'source_channel' => 'web',
            'delivery_method' => 'pickup',
            'customer_name' => 'Pembeli Pending',
            'subtotal' => 25000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'shipping_cost' => 0,
            'grand_total' => 25000,
            'status' => 'pending',
            'payment_status' => 'unpaid',
            'order_date' => now(),
        ]);

        $this->actingAs($env['owner'], 'sanctum')->withHeaders($headers)
            ->postJson("/api/v2/omnichannel/orders/{$pendingOrder->id}/cancel")
            ->assertOk();

        $this->assertDatabaseHas('integration_outbox', [
            'tenant_id' => $tenantId,
            'event_type' => 'omnichannel.order.cancelled',
            'aggregate_id' => $pendingOrder->id,
        ]);

        // Verifikasi route webhook memiliki middleware throttle
        $webhookRoute = collect(Route::getRoutes())->first(fn ($r) => str_contains($r->uri(), 'omnichannel/webhooks/'));
        $this->assertNotNull($webhookRoute);
        $this->assertTrue(collect($webhookRoute->gatherMiddleware())->contains(fn ($m) => str_starts_with($m, 'throttle:')));
    }
}
