<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Sprint6MultiTenantAndMediaTest extends TestCase
{
    use DatabaseTransactions;

    private function registerTenant(string $suffix): array
    {
        $res = $this->postJson('/api/v2/auth/register-tenant', [
            'owner_name' => "Owner {$suffix}",
            'email' => "owner-s6-{$suffix}@salampos.test",
            'password' => 'Secret123!',
            'store_name' => "Toko S6 {$suffix}",
            'plan_code' => 'trial',
        ])->assertStatus(201);

        $ownerId = (int) $res->json('data.user.id');

        return [
            'tenant_id' => (int) $res->json('data.tenant.id'),
            'branch_id' => (int) $res->json('data.branch.id'),
            'owner' => User::findOrFail($ownerId),
        ];
    }

    public function test_1_multi_tenant_employee_deactivation_is_scoped_to_tenant_and_protects_global_credentials(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $tenantA = $this->registerTenant($sfx . 'a');
        $tenantB = $this->registerTenant($sfx . 'b');
        /** @var User $ownerA */
        $ownerA = $tenantA['owner'];

        $staff = User::factory()->create([
            'email' => "shared-staff-{$sfx}@salampos.test",
            'role' => 'cashier',
            'status' => 'active',
        ]);

        foreach ([$tenantA['tenant_id'], $tenantB['tenant_id']] as $tId) {
            DB::table('tenant_users')->insert([
                'tenant_id' => $tId,
                'user_id' => $staff->id,
                'membership_status' => 'active',
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Token scoped to Tenant A and Token scoped to Tenant B
        $staff->createToken('pos-a', ["tenant:{$tenantA['tenant_id']}"]);
        $staff->createToken('pos-b', ["tenant:{$tenantB['tenant_id']}"]);

        $headersA = ['X-Tenant-ID' => (string) $tenantA['tenant_id']];

        // 1. Admin A cannot change global email/password of multi-tenant staff
        $this->actingAs($ownerA, 'sanctum')
            ->withHeaders($headersA)
            ->putJson("/api/v2/saas/store-settings/employees/{$staff->id}", [
                'name' => $staff->name,
                'email' => "hijack-{$sfx}@salampos.test",
                'role' => 'cashier',
                'status' => 'active',
            ])
            ->assertStatus(422);

        $this->actingAs($ownerA, 'sanctum')
            ->withHeaders($headersA)
            ->postJson("/api/v2/saas/store-settings/employees/{$staff->id}/reset-password", [
                'password' => 'NewPass123!',
                'password_confirmation' => 'NewPass123!',
            ])
            ->assertStatus(422);

        // 2. Admin A deactivating staff only sets Tenant A membership_status = inactive; Tenant B & global users.status stay active
        $this->actingAs($ownerA, 'sanctum')
            ->withHeaders($headersA)
            ->putJson("/api/v2/saas/store-settings/employees/{$staff->id}", [
                'name' => $staff->name,
                'role' => 'cashier',
                'status' => 'inactive',
            ])
            ->assertStatus(200);

        $this->assertSame('active', User::findOrFail($staff->id)->status);
        $this->assertSame(
            'inactive',
            DB::table('tenant_users')
                ->where('tenant_id', $tenantA['tenant_id'])
                ->where('user_id', $staff->id)
                ->value('membership_status')
        );
        $this->assertSame(
            'active',
            DB::table('tenant_users')
                ->where('tenant_id', $tenantB['tenant_id'])
                ->where('user_id', $staff->id)
                ->value('membership_status')
        );

        // Tenant A token is revoked, Tenant B token survives
        $this->assertSame(0, $staff->tokens()->where('name', 'pos-a')->count());
        $this->assertSame(1, $staff->tokens()->where('name', 'pos-b')->count());
    }

    public function test_2_avatar_and_product_image_block_unauthenticated_enumeration(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $tenant = $this->registerTenant($sfx . 'img');
        $tenantId = $tenant['tenant_id'];
        /** @var User $owner */
        $owner = $tenant['owner'];

        $owner->avatar_path = "users/{$owner->id}/avatar/test.png";
        $owner->save();
        Storage::disk('public')->put($owner->avatar_path, 'fake-png-bytes');

        // Unsigned unauthenticated avatar request must be rejected (403)
        $this->get("/api/v2/auth/avatar/{$owner->id}")->assertStatus(403);

        // Signed URL from resolveAvatarUrl succeeds (200)
        $signedAvatarUrl = $owner->resolveAvatarUrl();
        $this->assertNotNull($signedAvatarUrl);
        $this->get($signedAvatarUrl)->assertStatus(200);

        // Unpublished product image must reject unauthenticated enumeration (403)
        $catId = (int) (DB::table('product_categories')->where('tenant_id', $tenantId)->value('id') ?: DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Umum',
            'slug' => "umum-{$sfx}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]));
        $productId = DB::table('products')->insertGetId([
            'tenant_id' => $tenantId,
            'product_category_id' => $catId,
            'product_code' => "P-{$sfx}",
            'product_name' => 'Produk Rahasia',
            'slug' => "p-{$sfx}",
            'product_type' => 'goods',
            'has_variants' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get("/api/v2/catalog/products/{$productId}/image")->assertStatus(403);
    }
}
