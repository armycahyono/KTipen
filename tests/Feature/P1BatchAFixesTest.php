<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use App\Modules\Sales\Domain\Models\Sale;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class P1BatchAFixesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_sal_04_offline_sync_preserves_transaction_discount_amount(): void
    {
        $suffix = substr((string) uniqid(), -6);

        $owner = User::factory()->create([
            'email' => "owner-sal04-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko SAL04 {$suffix}",
            'slug' => "toko-sal04-{$suffix}",
            'business_code' => 'S04-' . strtoupper($suffix),
            'email' => "toko-sal04-{$suffix}@example.test",
            'phone' => '081200000000',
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

        $enterprisePlanId = DB::table('subscription_plans')->where('code', 'ENTERPRISE')->value('id');
        if ($enterprisePlanId) {
            DB::table('tenant_subscriptions')->insert([
                'tenant_id' => $tenantId,
                'subscription_plan_id' => $enterprisePlanId,
                'billing_cycle' => 'monthly',
                'status' => 'active',
                'start_date' => now()->subDay(),
                'end_date' => now()->addDays(29),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $branchId = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => "Cabang SAL04 {$suffix}",
            'branch_code' => "BR-S04-{$suffix}",
            'branch_type' => 'store',
            'status' => 'active',
            'is_main_branch' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $warehouseId = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'name' => "Gudang SAL04 {$suffix}",
            'warehouse_code' => "GD-S04-{$suffix}",
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('branch_warehouse')->insert([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'warehouse_id' => $warehouseId,
            'is_default' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $terminalCode = "TERM-S04-{$suffix}";
        DB::table('pos_terminals')->insert([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'terminal_code' => $terminalCode,
            'terminal_name' => "Terminal SAL04 {$suffix}",
            'device_identifier' => "DEV-S04-{$suffix}",
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cashMethodId = DB::table('payment_methods')->insertGetId([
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

        $categoryId = DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Umum',
            'slug' => "umum-s04-{$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $unitId = DB::table('units')->insertGetId([
            'tenant_id' => $tenantId,
            'unit_name' => 'Pieces',
            'unit_symbol' => 'PCS',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $product = Product::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'product_category_id' => $categoryId,
            'product_code' => "PRD-S04-{$suffix}",
            'product_name' => "Produk SAL04 {$suffix}",
            'slug' => "produk-s04-{$suffix}",
            'product_type' => 'goods',
            'is_active' => true,
        ]);

        $variant = ProductVariant::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'product_id' => $product->id,
            'variant_name' => "Varian SAL04 {$suffix}",
            'sku' => "VAR-S04-{$suffix}",
            'base_unit_id' => $unitId,
            'is_default' => true,
            'is_active' => true,
        ]);

        DB::table('inventory_balances')->insert([
            'tenant_id' => $tenantId,
            'warehouse_id' => $warehouseId,
            'product_variant_id' => $variant->id,
            'warehouse_location_id' => null,
            'on_hand_qty' => 50,
            'reserved_qty' => 0,
            'available_qty' => 50,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('inventory_cost_balances')->insert([
            'tenant_id' => $tenantId,
            'warehouse_id' => $warehouseId,
            'product_variant_id' => $variant->id,
            'total_quantity' => 50,
            'total_value' => 250000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $saleUuid = (string) Str::uuid();
        $this->actingAs($owner, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->withHeader('X-Branch-ID', (string) $branchId)
            ->postJson('/api/v2/pos/sync/batch', [
                'batch_id' => (string) Str::uuid(),
                'device_id' => $terminalCode,
                'transactions' => [[
                    'offline_sale_uuid' => $saleUuid,
                    'discount_amount' => 1100,
                    'items' => [[
                        'product_variant_id' => $variant->id,
                        'quantity' => 1,
                        'unit_price' => 10100,
                    ]],
                    'payments' => [[
                        'payment_method_id' => $cashMethodId,
                        'tender_amount' => 9000,
                    ]],
                ]],
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.processed_count', 1)
            ->assertJsonPath('data.failed_count', 0);

        $sale = Sale::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('offline_sale_uuid', $saleUuid)
            ->firstOrFail();

        $this->assertEquals(1100.0, (float) $sale->discount_amount);
        $this->assertEquals(9000.0, (float) $sale->grand_total);
    }

    public function test_inventory_and_procurement_reject_unassigned_user_without_tenant_1_fallback(): void
    {
        $suffix = substr((string) uniqid(), -6);
        $orphanUser = User::factory()->create([
            'email' => "orphan-{$suffix}@example.test",
            'role' => 'admin',
            'status' => 'active',
        ]);

        $this->actingAs($orphanUser, 'sanctum')
            ->getJson('/api/v2/inventory/warehouses')
            ->assertStatus(400);

        $this->actingAs($orphanUser, 'sanctum')
            ->getJson('/api/v2/procurement/suppliers')
            ->assertStatus(400);
    }
}
