<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Sprint2RbacAndQueryTest extends TestCase
{
    use DatabaseTransactions;

    private function registerTenant(string $suffix, string $planCode = 'trial'): array
    {
        $res = $this->postJson('/api/v2/auth/register-tenant', [
            'owner_name' => "Owner {$suffix}",
            'email' => "owner-s2-{$suffix}@salampos.test",
            'password' => 'Secret123!',
            'store_name' => "Toko S2 {$suffix}",
            'plan_code' => $planCode,
        ])->assertStatus(201);

        $ownerId = (int) $res->json('data.user.id');

        return [
            'tenant_id' => (int) $res->json('data.tenant.id'),
            'branch_id' => (int) $res->json('data.branch.id'),
            'owner' => User::findOrFail($ownerId),
        ];
    }

    public function test_1_per_tenant_rbac_blocks_cross_tenant_owner_who_is_cashier_in_target_tenant(): void
    {
        $sfx = substr((string) uniqid(), -6);

        // Tenant A + owner (global role = 'owner')
        $tenantA = $this->registerTenant($sfx . 'a');
        /** @var User $multiUser */
        $multiUser = $tenantA['owner'];

        // Tenant B + ownerB (enterprise plan so omnichannel.marketplace_sync is entitled)
        $tenantB = $this->registerTenant($sfx . 'b', 'enterprise');
        /** @var User $ownerB */
        $ownerB = $tenantB['owner'];

        // MultiUser is only a 'cashier' in Tenant B
        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantB['tenant_id'],
            'user_id' => $multiUser->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $cashierRoleId = (int) (DB::table('roles')
            ->where('tenant_id', $tenantB['tenant_id'])
            ->where('name', 'cashier')
            ->value('id') ?: DB::table('roles')->insertGetId([
                'tenant_id' => $tenantB['tenant_id'],
                'name' => 'cashier',
                'created_at' => now(),
                'updated_at' => now(),
            ]));
        DB::table('user_role_assignments')->insert([
            'tenant_id' => $tenantB['tenant_id'],
            'user_id' => $multiUser->id,
            'role_id' => $cashierRoleId,
            'branch_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $headers = ['X-Tenant-ID' => (string) $tenantB['tenant_id']];

        // All admin/owner-protected routes must reject with 403 for multiUser in Tenant B
        $this->actingAs($multiUser, 'sanctum')
            ->withHeaders($headers)
            ->postJson('/api/v2/saas/store-settings/profile', ['name' => 'Hacked'])
            ->assertStatus(403);

        $this->actingAs($multiUser, 'sanctum')
            ->withHeaders($headers)
            ->getJson('/api/v2/omnichannel/accounts')
            ->assertStatus(403);

        $this->actingAs($multiUser, 'sanctum')
            ->withHeaders($headers)
            ->getJson('/api/v2/saas/invoices')
            ->assertStatus(403);

        $this->actingAs($multiUser, 'sanctum')
            ->withHeaders($headers)
            ->postJson('/api/v2/saas/invoices', [])
            ->assertStatus(403);

        $this->actingAs($multiUser, 'sanctum')
            ->withHeaders($headers)
            ->getJson('/api/v2/crm/customers/999999/kyc-photo/ktp')
            ->assertStatus(403);

        // Owner B in Tenant B is authorized
        $this->actingAs($ownerB, 'sanctum')
            ->withHeaders($headers)
            ->getJson('/api/v2/saas/invoices')
            ->assertStatus(200);

        $this->actingAs($ownerB, 'sanctum')
            ->withHeaders($headers)
            ->putJson('/api/v2/saas/store-settings/tax', [
                'tax_enabled' => true,
                'tax_name' => 'PPN',
                'tax_rate' => 11,
                'tax_inclusive' => false,
                'rounding_mode' => 0,
            ])
            ->assertStatus(200);
    }

    public function test_2_product_catalog_escapes_like_wildcards_and_supports_pagination_and_updated_since(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $tenant = $this->registerTenant($sfx . 'c');
        $tenantId = $tenant['tenant_id'];
        /** @var User $owner */
        $owner = $tenant['owner'];

        $catId = (int) (DB::table('product_categories')->where('tenant_id', $tenantId)->value('id') ?: DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Umum',
            'slug' => "umum-{$sfx}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]));
        $unitId = (int) DB::table('units')->where('tenant_id', $tenantId)->value('id');

        $oldTime = now()->subDays(10);
        $newTime = now();

        $seedProducts = [
            ['code' => "P1-{$sfx}", 'name' => 'Kopi 100% Arabika', 'ts' => $oldTime],
            ['code' => "P2-{$sfx}", 'name' => 'Kopi Biasa', 'ts' => $oldTime],
            ['code' => "P3-{$sfx}", 'name' => 'Teh_Hijau Spesial', 'ts' => $newTime],
        ];

        foreach ($seedProducts as $idx => $p) {
            $productId = DB::table('products')->insertGetId([
                'tenant_id' => $tenantId,
                'product_category_id' => $catId,
                'product_code' => $p['code'],
                'product_name' => $p['name'],
                'slug' => strtolower($p['code']),
                'product_type' => 'goods',
                'has_variants' => false,
                'is_active' => true,
                'created_at' => $p['ts'],
                'updated_at' => $p['ts'],
            ]);

            DB::table('product_variants')->insert([
                'tenant_id' => $tenantId,
                'product_id' => $productId,
                'sku' => "SKU-{$idx}-{$sfx}",
                'variant_name' => 'Default',
                'base_unit_id' => $unitId,
                'is_active' => true,
                'created_at' => $p['ts'],
                'updated_at' => $p['ts'],
            ]);
        }

        $headers = ['X-Tenant-ID' => (string) $tenantId];

        // 1. Escaped '%' wildcard in standard search must match ONLY "Kopi 100% Arabika"
        $pctRes = $this->actingAs($owner, 'sanctum')
            ->withHeaders($headers)
            ->getJson('/api/v2/catalog/products?q=' . urlencode('%'))
            ->assertStatus(200);
        $pctItems = $pctRes->json('data.data');
        $this->assertCount(1, $pctItems);
        $this->assertSame('Kopi 100% Arabika', $pctItems[0]['product_name']);

        // 2. Escaped '_' wildcard in POS mode search must match ONLY "Teh_Hijau Spesial"
        $underRes = $this->actingAs($owner, 'sanctum')
            ->withHeaders($headers)
            ->getJson('/api/v2/catalog/products?mode=pos&q=' . urlencode('Teh_Hijau'))
            ->assertStatus(200);
        $underItems = $underRes->json('data');
        $this->assertCount(1, $underItems);
        $this->assertSame('Teh_Hijau Spesial', $underItems[0]['product_name']);

        // 3. Bounded pagination in standard mode
        $pageRes = $this->actingAs($owner, 'sanctum')
            ->withHeaders($headers)
            ->getJson('/api/v2/catalog/products?per_page=2')
            ->assertStatus(200);
        $this->assertSame(2, $pageRes->json('data.per_page'));
        $this->assertCount(2, $pageRes->json('data.data'));

        // 4. Delta sync with updated_since in POS mode
        $since = urlencode(now()->subDay()->toIso8601String());
        $deltaRes = $this->actingAs($owner, 'sanctum')
            ->withHeaders($headers)
            ->getJson("/api/v2/catalog/products?mode=pos&updated_since={$since}")
            ->assertStatus(200);
        $deltaItems = $deltaRes->json('data');
        $this->assertCount(1, $deltaItems);
        $this->assertSame('Teh_Hijau Spesial', $deltaItems[0]['product_name']);
    }
}
