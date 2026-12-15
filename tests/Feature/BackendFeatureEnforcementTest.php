<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\SaaS\Domain\Models\AddonProduct;
use App\Modules\SaaS\Domain\Models\Feature;
use App\Modules\SaaS\Domain\Models\SubscriptionPlan;
use App\Modules\SaaS\Domain\Models\TenantAddon;
use App\Modules\SaaS\Domain\Models\TenantEntitlementOverride;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BackendFeatureEnforcementTest extends TestCase
{
    use DatabaseTransactions;

    private function createTenantWithUser(string $planCode, string $role = 'owner', string $subStatus = 'active', ?int $daysFromNow = 20): array
    {
        $slug = 'enf-' . Str::lower(Str::random(8));
        $tenantId = (int) DB::table('tenants')->insertGetId([
            'name' => 'Tenant ' . $slug,
            'slug' => $slug,
            'business_code' => 'BC' . strtoupper(Str::random(6)),
            'email' => $slug . '@example.test',
            'phone' => '081200000000',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $plan = SubscriptionPlan::where('code', $planCode)->firstOrFail();
        DB::table('tenant_subscriptions')->insert([
            'tenant_id' => $tenantId,
            'subscription_plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
            'status' => $subStatus,
            'start_date' => now()->subDays(10),
            'end_date' => $daysFromNow !== null ? now()->addDays($daysFromNow) : now()->addDays(20),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::create([
            'name' => ucfirst($role) . ' ' . $slug,
            'email' => $role . '-' . $slug . '@example.test',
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

        return [$tenantId, $user];
    }

    public function test_core_and_plan_features_enforced_on_api_endpoints(): void
    {
        [$starterTenantId, $starterOwner] = $this->createTenantWithUser('STARTER');
        [$businessTenantId, $businessOwner] = $this->createTenantWithUser('BUSINESS');

        // 1. Core feature accessible on STARTER
        Sanctum::actingAs($starterOwner, ['*']);
        $this->getJson('/api/v2/catalog/products')->assertStatus(200);
        $this->getJson('/api/v2/inventory/balances')->assertStatus(200);
        $this->getJson('/api/v2/reporting/dashboard')->assertStatus(200);

        // 3 & 10. Plan feature not in STARTER is rejected with FEATURE_NOT_AVAILABLE
        $this->getJson('/api/v2/procurement/orders')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'FEATURE_NOT_AVAILABLE');

        $this->getJson('/api/v2/reporting/export/history')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'FEATURE_NOT_AVAILABLE');

        $this->postJson('/api/v2/catalog/branch-prices', [])
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'FEATURE_NOT_AVAILABLE');

        $this->getJson('/api/v2/omnichannel/channels')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'FEATURE_NOT_AVAILABLE');

        // 2. Plan feature included in BUSINESS is allowed
        Sanctum::actingAs($businessOwner, ['*']);
        $this->getJson('/api/v2/procurement/orders')->assertStatus(200);
        $this->getJson('/api/v2/reporting/export/history')->assertStatus(200);
    }

    public function test_functional_addon_active_vs_expired_enforcement(): void
    {
        [$tenantId, $owner] = $this->createTenantWithUser('STARTER');
        $addWh = AddonProduct::where('addon_code', 'ADD-WH')->firstOrFail();

        $ta = TenantAddon::create([
            'tenant_id' => $tenantId,
            'addon_product_id' => $addWh->id,
            'quantity' => 1,
            'status' => TenantAddon::STATUS_ACTIVE,
            'starts_at' => now()->subDay(),
            'expires_at' => now()->addDays(10),
        ]);

        // 4. Active Functional Add-on grants access
        Sanctum::actingAs($owner, ['*']);
        $this->getJson('/api/v2/inventory/transfers')->assertStatus(200);

        // 5. Expired Functional Add-on returns FEATURE_EXPIRED
        $ta->update(['status' => TenantAddon::STATUS_EXPIRED, 'expires_at' => now()->subHour()]);
        $this->getJson('/api/v2/inventory/transfers')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'FEATURE_EXPIRED');
    }

    public function test_overrides_and_user_permissions_work_as_separate_layers(): void
    {
        [$tenantId, $owner] = $this->createTenantWithUser('STARTER', 'owner');
        $cashier = User::create([
            'name' => 'Kasir Test',
            'email' => 'kasir-' . Str::lower(Str::random(8)) . '@example.test',
            'phone' => '081200000002',
            'role' => 'cashier',
            'status' => 'active',
            'password' => Hash::make('secret123'),
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $cashier->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 7. Feature grant override grants accounting.general_ledger to tenant
        $glFeature = Feature::where('feature_key', 'accounting.general_ledger')->firstOrFail();
        TenantEntitlementOverride::create([
            'tenant_id' => $tenantId,
            'override_type' => TenantEntitlementOverride::TYPE_FEATURE_GRANT,
            'target_key' => 'accounting.general_ledger',
            'feature_id' => $glFeature->id,
            'reason' => 'Grant GL for test',
            'is_active' => true,
        ]);

        Sanctum::actingAs($owner, ['*']);
        $this->getJson('/api/v2/finance/coa')->assertStatus(200);

        // 9. User permission still blocks cashier even though tenant has entitlement
        Sanctum::actingAs($cashier, ['*']);
        $this->getJson('/api/v2/finance/coa')->assertStatus(403);

        // 6. Feature revoke override blocks even owner and core features
        $salesHist = Feature::where('feature_key', 'pos.sales_history')->firstOrFail();
        TenantEntitlementOverride::create([
            'tenant_id' => $tenantId,
            'override_type' => TenantEntitlementOverride::TYPE_FEATURE_REVOKE,
            'target_key' => 'pos.sales_history',
            'feature_id' => $salesHist->id,
            'reason' => 'Revoke history',
            'is_active' => true,
        ]);

        Sanctum::actingAs($owner, ['*']);
        $this->getJson('/api/v2/sales/history')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'FEATURE_NOT_AVAILABLE');
    }

    public function test_grace_period_and_suspended_lifecycle_and_cross_tenant_isolation(): void
    {
        // 14. Grace period (STARTER has 5 grace days; 2 days past end_date is still grace_period)
        [$graceTenantId, $graceOwner] = $this->createTenantWithUser('BUSINESS', 'owner', 'active', -2);
        Sanctum::actingAs($graceOwner, ['*']);
        $this->getJson('/api/v2/procurement/orders')->assertStatus(200);

        // Suspended subscription (10 days past end_date -> beyond grace period) blocks paid features
        [$suspTenantId, $suspOwner] = $this->createTenantWithUser('BUSINESS', 'owner', 'active', -15);
        Sanctum::actingAs($suspOwner, ['*']);
        $this->getJson('/api/v2/procurement/orders')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'FEATURE_EXPIRED');

        // Core feature still works and historical data is preserved
        $this->getJson('/api/v2/catalog/products')->assertStatus(200);

        // 13. Cross-tenant header spoofing is rejected
        $this->withHeader('X-Tenant-ID', (string) $graceTenantId)
            ->getJson('/api/v2/catalog/products')
            ->assertStatus(403);
    }

    public function test_multi_warehouse_and_omnichannel_strict_feature_vs_capacity_separation(): void
    {
        [$tenantId, $owner] = $this->createTenantWithUser('STARTER');
        Sanctum::actingAs($owner, ['*']);

        // Create 1st (default) warehouse succeeds under core inventory.stock_balance
        $this->postJson('/api/v2/inventory/warehouses', [
            'warehouse_code' => 'WH-MAIN',
            'name' => 'Gudang Utama',
            'is_default' => true,
        ])->assertStatus(201);

        // CAP-WH increases quota to 2, but does NOT unlock inventory.multi_warehouse
        $capWh = AddonProduct::where('addon_code', 'CAP-WH')->firstOrFail();
        TenantAddon::create([
            'tenant_id' => $tenantId,
            'addon_product_id' => $capWh->id,
            'quantity' => 1,
            'status' => TenantAddon::STATUS_ACTIVE,
        ]);

        $this->postJson('/api/v2/inventory/warehouses', [
            'warehouse_code' => 'WH-2',
            'name' => 'Gudang Kedua',
        ])->assertStatus(403)->assertJsonPath('error_code', 'FEATURE_NOT_AVAILABLE');

        // ADD-WH unlocks inventory.multi_warehouse, but without CAP-WH quota (if CAP-WH is removed) it's still bounded by max_warehouses=1
        TenantAddon::where('tenant_id', $tenantId)->delete();
        $addWh = AddonProduct::where('addon_code', 'ADD-WH')->firstOrFail();
        TenantAddon::create([
            'tenant_id' => $tenantId,
            'addon_product_id' => $addWh->id,
            'quantity' => 1,
            'status' => TenantAddon::STATUS_ACTIVE,
        ]);

        $this->postJson('/api/v2/inventory/warehouses', [
            'warehouse_code' => 'WH-2',
            'name' => 'Gudang Kedua',
        ])->assertStatus(422)->assertJsonPath('error_code', 'ERR_QUOTA_WAREHOUSE_EXCEEDED');

        // Omnichannel separation: BUSINESS has order_queue & online_store, NOT marketplace_sync
        [$bizTenantId, $bizOwner] = $this->createTenantWithUser('BUSINESS');
        Sanctum::actingAs($bizOwner, ['*']);
        $this->getJson('/api/v2/omnichannel/orders')->assertStatus(200);
        $this->getJson('/api/v2/omnichannel/store')->assertStatus(200);
        $this->getJson('/api/v2/omnichannel/channels')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'FEATURE_NOT_AVAILABLE');
    }
}
