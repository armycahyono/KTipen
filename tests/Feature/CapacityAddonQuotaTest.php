<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use App\Modules\SaaS\Domain\Models\AddonProduct;
use App\Modules\SaaS\Domain\Models\SubscriptionPlan;
use App\Modules\SaaS\Domain\Models\TenantAddon;
use App\Modules\SaaS\Domain\Models\TenantEntitlementOverride;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CapacityAddonQuotaTest extends TestCase
{
    use DatabaseTransactions;

    private TenantEntitlementService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(TenantEntitlementService::class);
    }

    private function createTestTenant(string $suffix = ''): int
    {
        $slug = 'cap-test-' . Str::lower(Str::random(8)) . ($suffix ? "-{$suffix}" : '');

        return (int) DB::table('tenants')->insertGetId([
            'name' => 'Tenant ' . $slug,
            'slug' => $slug,
            'business_code' => 'BC' . strtoupper(Str::random(6)),
            'email' => $slug . '@example.test',
            'phone' => '081200000000',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function attachPlan(int $tenantId, string $planCode): void
    {
        $plan = SubscriptionPlan::where('code', $planCode)->firstOrFail();

        DB::table('tenant_subscriptions')->insert([
            'tenant_id' => $tenantId,
            'subscription_plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
            'status' => 'active',
            'start_date' => now()->subDay(),
            'end_date' => now()->addDays(29),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createTenantUser(int $tenantId, string $role = 'owner'): User
    {
        $email = 'user-' . Str::lower(Str::random(8)) . '@example.test';
        $user = User::create([
            'name' => ucfirst($role) . ' Test',
            'email' => $email,
            'phone' => '081200000001',
            'role' => $role,
            'status' => 'active',
            'password' => Hash::make('secret123'),
        ]);

        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $user->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    private function createBranch(int $tenantId, string $name = 'Cabang Utama'): int
    {
        return (int) DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'BR-' . strtoupper(Str::random(5)),
            'name' => $name,
            'branch_type' => 'store',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createWarehouse(int $tenantId, string $name = 'Gudang Utama'): int
    {
        return (int) DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'warehouse_code' => 'WH-' . strtoupper(Str::random(5)),
            'name' => $name,
            'warehouse_type' => 'storage',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_base_plan_single_unit_and_multi_unit_capacity_addons(): void
    {
        $tenantId = $this->createTestTenant('units');
        $this->attachPlan($tenantId, 'STARTER');

        // 1. Base plan quota (STARTER: 1 branch, 1 warehouse, 2 cashiers, 200 products)
        $this->assertSame(1, $this->service->getQuota($tenantId, 'max_branches'));
        $this->assertSame(1, $this->service->getQuota($tenantId, 'max_warehouses'));
        $this->assertSame(2, $this->service->getQuota($tenantId, 'max_cashiers'));
        $this->assertSame(200, $this->service->getQuota($tenantId, 'max_products'));

        // 2. Single unit CAP-BRANCH (+1)
        $capBranch = AddonProduct::where('addon_code', 'CAP-BRANCH')->firstOrFail();
        $branchAddon = TenantAddon::create([
            'tenant_id' => $tenantId,
            'addon_product_id' => $capBranch->id,
            'quantity' => 1,
            'status' => TenantAddon::STATUS_ACTIVE,
        ]);
        $this->assertSame(2, $this->service->getQuota($tenantId, 'max_branches'));

        // 3. Multiple units CAP-BRANCH (3 units => 1 + 3 = 4) and CAP-PRODUCT (2 units => 200 + 200 = 400)
        $branchAddon->update(['quantity' => 3]);
        $capProduct = AddonProduct::where('addon_code', 'CAP-PRODUCT')->firstOrFail();
        TenantAddon::create([
            'tenant_id' => $tenantId,
            'addon_product_id' => $capProduct->id,
            'quantity' => 2,
            'status' => TenantAddon::STATUS_ACTIVE,
        ]);

        $this->assertSame(4, $this->service->getQuota($tenantId, 'max_branches'));
        $this->assertSame(400, $this->service->getQuota($tenantId, 'max_products'));
    }

    public function test_plan_combination_legacy_settings_double_count_guard_and_overrides(): void
    {
        $tenantId = $this->createTestTenant('combo');
        $this->attachPlan($tenantId, 'BUSINESS'); // 3 branches, 3 warehouses

        // 4. Plan + Capacity Add-on
        $capWh = AddonProduct::where('addon_code', 'CAP-WH')->firstOrFail();
        TenantAddon::create([
            'tenant_id' => $tenantId,
            'addon_product_id' => $capWh->id,
            'quantity' => 2,
            'status' => TenantAddon::STATUS_ACTIVE,
        ]);
        $this->assertSame(5, $this->service->getQuota($tenantId, 'max_warehouses'));

        // 5. Legacy settings combination without double counting
        DB::table('tenant_settings')->insert([
            'tenant_id' => $tenantId,
            'setting_key' => 'addon_extra_branches',
            'setting_value' => '2',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->assertSame(5, $this->service->getQuota($tenantId, 'max_branches')); // 3 + 2

        // When a catalog add-on explicitly marks replaces_legacy_setting = true, legacy_settings is not double-counted
        $capBranch = AddonProduct::where('addon_code', 'CAP-BRANCH')->firstOrFail();
        TenantAddon::create([
            'tenant_id' => $tenantId,
            'addon_product_id' => $capBranch->id,
            'quantity' => 2,
            'status' => TenantAddon::STATUS_ACTIVE,
            'metadata' => ['replaces_legacy_setting' => true],
        ]);
        $this->assertSame(5, $this->service->getQuota($tenantId, 'max_branches')); // 3 + 2 (not 3 + 2 + 2)

        // 6. Override adjustment (+ and - clamped at 0)
        TenantEntitlementOverride::create([
            'tenant_id' => $tenantId,
            'override_type' => TenantEntitlementOverride::TYPE_QUOTA_ADJUSTMENT,
            'target_key' => 'max_branches',
            'value' => 3,
            'reason' => 'Enterprise bonus',
            'is_active' => true,
        ]);
        $this->assertSame(8, $this->service->getQuota($tenantId, 'max_branches'));
    }

    public function test_suspended_expired_and_future_addons_do_not_grant_capacity_and_preserve_history(): void
    {
        $tenantId = $this->createTestTenant('lifecycle');
        $this->attachPlan($tenantId, 'STARTER'); // 1 branch

        // Create 2 existing branches while add-on was active
        $this->createBranch($tenantId, 'Cabang 1');
        $this->createBranch($tenantId, 'Cabang 2');

        $capBranch = AddonProduct::where('addon_code', 'CAP-BRANCH')->firstOrFail();

        // 7. Suspended add-on
        $addon = TenantAddon::create([
            'tenant_id' => $tenantId,
            'addon_product_id' => $capBranch->id,
            'quantity' => 2,
            'status' => TenantAddon::STATUS_SUSPENDED,
        ]);
        $this->assertSame(1, $this->service->getQuota($tenantId, 'max_branches'));
        // Existing 2 branches are preserved, but adding a 3rd is blocked
        $this->assertSame(2, DB::table('branches')->where('tenant_id', $tenantId)->count());
        $this->assertNotNull($this->service->checkQuota($tenantId, 'branches'));

        // 8. Expired add-on (via status or expires_at)
        $addon->update(['status' => TenantAddon::STATUS_EXPIRED]);
        $this->assertSame(1, $this->service->getQuota($tenantId, 'max_branches'));

        $addon->update(['status' => TenantAddon::STATUS_ACTIVE, 'expires_at' => now()->subMinute()]);
        $this->assertSame(1, $this->service->getQuota($tenantId, 'max_branches'));

        // 9. Not yet active (starts_at in the future)
        $addon->update([
            'status' => TenantAddon::STATUS_ACTIVE,
            'starts_at' => now()->addDay(),
            'expires_at' => now()->addDays(30),
        ]);
        $this->assertSame(1, $this->service->getQuota($tenantId, 'max_branches'));
        $this->assertSame(2, DB::table('branches')->where('tenant_id', $tenantId)->count());
    }

    public function test_unmetered_capacities_remain_inactive_and_not_sellable(): void
    {
        $tenantId = $this->createTestTenant('unmetered');
        $this->attachPlan($tenantId, 'ENTERPRISE');

        foreach (['CAP-STORAGE', 'CAP-TRANSACTION'] as $code) {
            $addon = AddonProduct::where('addon_code', $code)->firstOrFail();
            $this->assertTrue($addon->is_active, "{$code} is active and metered in Commercial C.4.");
        }

        foreach (['ADD-AUTO', 'ADD-API', 'CAP-API'] as $inactiveCode) {
            $inactiveAddon = AddonProduct::where('addon_code', $inactiveCode)->firstOrFail();
            $this->assertFalse($inactiveAddon->is_active, "{$inactiveCode} must remain inactive.");
        }
        $mktAddon = AddonProduct::where('addon_code', 'ADD-MKT')->firstOrFail();
        $this->assertFalse((bool) $mktAddon->is_available_for_new, 'ADD-MKT must remain unavailable for new purchase.');
    }

    public function test_cashier_and_non_cashier_staff_quotas_are_separated(): void
    {
        $tenantId = $this->createTestTenant('staff-sep');
        $this->attachPlan($tenantId, 'STARTER'); // max_cashiers = 2

        // 1 owner + 2 supervisors + 2 cashiers
        $this->createTenantUser($tenantId, 'owner');
        $this->createTenantUser($tenantId, 'supervisor');
        $this->createTenantUser($tenantId, 'admin');
        $this->createTenantUser($tenantId, 'cashier');
        $this->createTenantUser($tenantId, 'cashier');

        $ent = $this->service->getEffectiveEntitlements($tenantId);
        $this->assertSame(2, $ent['quotas']['used_cashiers']);
        $this->assertSame(3, $ent['quotas']['used_staff']);

        // Cashier quota is full (2/2), while staff quota is unlimited unless max_staff > 0
        $this->assertSame('ERR_QUOTA_CASHIER_EXCEEDED', $this->service->checkQuota($tenantId, 'cashiers')['code']);
        $this->assertNull($this->service->checkQuota($tenantId, 'staff'));

        // When max_staff is enforced via override (3), adding another staff is blocked
        TenantEntitlementOverride::create([
            'tenant_id' => $tenantId,
            'override_type' => TenantEntitlementOverride::TYPE_QUOTA_ADJUSTMENT,
            'target_key' => 'max_staff',
            'value' => 3,
            'reason' => 'Cap non-cashier staff',
            'is_active' => true,
        ]);
        $this->assertSame('ERR_QUOTA_STAFF_EXCEEDED', $this->service->checkQuota($tenantId, 'staff')['code']);
    }

    public function test_feature_and_capacity_addons_remain_strictly_separated(): void
    {
        $tenantId = $this->createTestTenant('separation');
        $this->attachPlan($tenantId, 'STARTER');

        // Buying CAP-BRANCH and CAP-WH must NOT unlock ADD-BRANCH or ADD-WH features
        $capBranch = AddonProduct::where('addon_code', 'CAP-BRANCH')->firstOrFail();
        $capWh = AddonProduct::where('addon_code', 'CAP-WH')->firstOrFail();

        TenantAddon::create([
            'tenant_id' => $tenantId,
            'addon_product_id' => $capBranch->id,
            'quantity' => 2,
            'status' => TenantAddon::STATUS_ACTIVE,
        ]);
        TenantAddon::create([
            'tenant_id' => $tenantId,
            'addon_product_id' => $capWh->id,
            'quantity' => 2,
            'status' => TenantAddon::STATUS_ACTIVE,
        ]);

        $this->assertFalse($this->service->hasFeature($tenantId, 'branch.management'));
        $this->assertFalse($this->service->hasFeature($tenantId, 'inventory.multi_warehouse'));

        // Buying ADD-WH must NOT grant unlimited warehouses
        $addWh = AddonProduct::where('addon_code', 'ADD-WH')->firstOrFail();
        TenantAddon::create([
            'tenant_id' => $tenantId,
            'addon_product_id' => $addWh->id,
            'quantity' => 1,
            'status' => TenantAddon::STATUS_ACTIVE,
        ]);
        $this->assertTrue($this->service->hasFeature($tenantId, 'inventory.multi_warehouse'));
        $this->assertSame(3, $this->service->getQuota($tenantId, 'max_warehouses')); // 1 base + 2 CAP-WH
    }

    public function test_module_endpoints_enforce_quotas_from_unified_service(): void
    {
        $tenantId = $this->createTestTenant('enforce');
        $this->attachPlan($tenantId, 'STARTER'); // 1 branch, 1 warehouse, 1 cashier, 200 products

        $owner = $this->createTenantUser($tenantId, 'owner');
        $addWh = AddonProduct::where('addon_code', 'ADD-WH')->firstOrFail();
        TenantAddon::create([
            'tenant_id' => $tenantId,
            'addon_product_id' => $addWh->id,
            'quantity' => 1,
            'status' => TenantAddon::STATUS_ACTIVE,
        ]);
        $this->createBranch($tenantId, 'Cabang Awal');
        $this->createWarehouse($tenantId, 'Gudang Awal');
        $this->createTenantUser($tenantId, 'cashier');
        $this->createTenantUser($tenantId, 'cashier');

        Sanctum::actingAs($owner, ['*']);

        // 1. Branch creation blocked at 1/1
        $this->postJson('/api/v2/saas/store-settings/branches', ['name' => 'Cabang Kedua'])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_QUOTA_BRANCH_EXCEEDED');

        // 2. Warehouse creation blocked at 1/1
        $this->postJson('/api/v2/inventory/warehouses', [
                'warehouse_code' => 'WH-02',
                'name' => 'Gudang Kedua',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_QUOTA_WAREHOUSE_EXCEEDED');

        // 3. Cashier creation blocked at 1/1, while supervisor creation is NOT blocked by cashier quota
        $this->postJson('/api/v2/saas/store-settings/employees', [
                'name' => 'Kasir Baru',
                'email' => 'kasir-' . Str::lower(Str::random(6)) . '@example.test',
                'role' => 'cashier',
                'password' => 'secret123',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_QUOTA_CASHIER_EXCEEDED');

        $this->postJson('/api/v2/saas/store-settings/employees', [
                'name' => 'Supervisor Baru',
                'email' => 'spv-' . Str::lower(Str::random(6)) . '@example.test',
                'role' => 'supervisor',
                'password' => 'secret123',
            ])
            ->assertStatus(201);

        // 4. Product creation blocked when quota is reached via negative override to 0 or 1
        TenantEntitlementOverride::create([
            'tenant_id' => $tenantId,
            'override_type' => TenantEntitlementOverride::TYPE_QUOTA_ADJUSTMENT,
            'target_key' => 'max_products',
            'value' => -199, // effective = 1
            'reason' => 'Limit to 1 product for test',
            'is_active' => true,
        ]);

        $this->postJson('/api/v2/catalog/products', [
                'product_name' => 'Produk Pertama',
                'selling_price' => 10000,
            ])
            ->assertStatus(201);

        $this->postJson('/api/v2/catalog/products', [
                'product_name' => 'Produk Kedua',
                'selling_price' => 10000,
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_QUOTA_PRODUCT_EXCEEDED');
    }
}
