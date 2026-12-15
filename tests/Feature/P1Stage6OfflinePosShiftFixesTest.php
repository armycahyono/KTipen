<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use App\Modules\Sales\Application\Services\CashierShiftService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class P1Stage6OfflinePosShiftFixesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_off_03_and_pos_01_strict_branch_warehouse_and_shift_register_lock(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $owner = User::factory()->create([
            'email' => "owner-s6-{$sfx}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko S6 {$sfx}",
            'slug' => "toko-s6-{$sfx}",
            'business_code' => 'S6-' . strtoupper($sfx),
            'email' => "toko-s6-{$sfx}@example.test",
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

        $branchAId = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => "Cabang A {$sfx}",
            'branch_code' => "S6A-{$sfx}",
            'branch_type' => 'store',
            'status' => 'active',
            'is_main_branch' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branchBId = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => "Cabang B Tanpa Gudang {$sfx}",
            'branch_code' => "S6B-{$sfx}",
            'branch_type' => 'store',
            'status' => 'active',
            'is_main_branch' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Hanya Cabang A yang punya gudang; Cabang B TIDAK punya gudang
        $warehouseAId = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchAId,
            'name' => "Gudang A {$sfx}",
            'warehouse_code' => "GDA-S6-{$sfx}",
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $registerAId = DB::table('cash_registers')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchAId,
            'code' => "REG-S6A-{$sfx}",
            'name' => 'Laci A',
            'is_active' => true,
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

        $catId = DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Umum',
            'slug' => "umum-s6-{$sfx}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $unitId = DB::table('units')->insertGetId([
            'tenant_id' => $tenantId,
            'unit_name' => 'PCS',
            'unit_symbol' => 'PCS',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $prod = Product::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'product_category_id' => $catId,
            'product_code' => "PRD-S6-{$sfx}",
            'product_name' => 'Produk S6',
            'slug' => "prd-s6-{$sfx}",
            'product_type' => 'goods',
            'is_active' => true,
        ]);
        $var = ProductVariant::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'product_id' => $prod->id,
            'variant_name' => 'Default',
            'sku' => "SKU-S6-{$sfx}",
            'base_unit_id' => $unitId,
            'is_default' => true,
            'is_active' => true,
        ]);

        // OFF-03: Checkout di Cabang B (tanpa gudang) TIDAK boleh fallback ke Gudang A -> 422 ERR_WAREHOUSE_NOT_FOUND
        $this->actingAs($owner, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->withHeader('X-Branch-ID', (string) $branchBId)
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $branchBId,
                'items' => [['product_variant_id' => $var->id, 'quantity' => 1, 'unit_price' => 10000]],
                'payments' => [['payment_method_id' => $cashMethodId, 'tender_amount' => 10000]],
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_WAREHOUSE_NOT_FOUND');

        // OFF-03: Mengirim warehouse_id milik Cabang A saat checkout di Cabang B juga harus ditolak
        $this->actingAs($owner, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->withHeader('X-Branch-ID', (string) $branchBId)
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $branchBId,
                'warehouse_id' => $warehouseAId,
                'items' => [['product_variant_id' => $var->id, 'quantity' => 1, 'unit_price' => 10000]],
                'payments' => [['payment_method_id' => $cashMethodId, 'tender_amount' => 10000]],
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_WAREHOUSE_NOT_FOUND');

        // POS-01: Buka shift menggunakan register Cabang A pada Cabang B harus ditolak
        $shiftSvc = app(CashierShiftService::class);
        $wrongBranchBlocked = false;
        try {
            $shiftSvc->openShift($tenantId, $branchBId, $registerAId, $owner->id, null, 100000);
        } catch (RuntimeException $e) {
            $wrongBranchBlocked = true;
        }
        $this->assertTrue($wrongBranchBlocked);

        // Buka shift sah di Cabang A lalu coba buka shift kedua di register sama -> ditolak
        $shiftSvc->openShift($tenantId, $branchAId, $registerAId, $owner->id, null, 100000);
        $this->expectException(RuntimeException::class);
        $shiftSvc->openShift($tenantId, $branchAId, $registerAId, $owner->id, null, 100000);
    }
}
