<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Omnichannel\Domain\Models\OnlineStore;
use App\Modules\Platform\Domain\Models\StoreTemplateCatalog;
use App\Modules\SaaS\Domain\Models\SubscriptionPlan;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PlatformStoreTemplateCatalogTest extends TestCase
{
    use DatabaseTransactions;

    private function createUserWithRole(string $role): User
    {
        return User::create([
            'name' => ucfirst($role) . ' User',
            'email' => $role . '-' . Str::lower(Str::random(8)) . '@example.test',
            'phone' => '081200000088',
            'role' => $role,
            'status' => 'active',
            'password' => Hash::make('secret123'),
        ]);
    }

    public function test_permissions_block_unauthenticated_and_non_super_admin_users(): void
    {
        $this->getJson('/api/v2/platform/store-templates')->assertStatus(401);

        $owner = $this->createUserWithRole('owner');
        Sanctum::actingAs($owner);
        $this->getJson('/api/v2/platform/store-templates')->assertStatus(403);
        $this->postJson('/api/v2/platform/store-templates/sync', [])->assertStatus(403);

        $support = $this->createUserWithRole('platform_support');
        Sanctum::actingAs($support);
        $this->getJson('/api/v2/platform/store-templates')->assertStatus(403);
        $this->getJson('/api/v2/platform/store-templates/default/preview')->assertStatus(403);
    }

    public function test_sync_catalog_availability_featured_reorder_and_existing_store_protection(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');
        Sanctum::actingAs($superAdmin);

        // 1. Sync & list catalog -> 'default' appears from Developer Template Registry
        $res = $this->getJson('/api/v2/platform/store-templates')
            ->assertStatus(200)
            ->assertJsonPath('data.items.0.template_key', 'default')
            ->assertJsonPath('data.items.0.in_registry', true);

        $this->assertGreaterThanOrEqual(1, $res->json('data.summary.total'));

        // 2. Create an entitled tenant store already using 'default'
        $slug = 'cat-' . Str::lower(Str::random(8));
        $tenantId = (int) DB::table('tenants')->insertGetId([
            'name' => 'Toko ' . $slug,
            'slug' => $slug,
            'business_code' => 'BC' . strtoupper(Str::random(6)),
            'email' => $slug . '@example.test',
            'phone' => '081200000055',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $plan = SubscriptionPlan::where('code', 'BUSINESS')->firstOrFail();
        DB::table('tenant_subscriptions')->insert([
            'tenant_id' => $tenantId,
            'subscription_plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
            'status' => 'active',
            'start_date' => now()->subDay(),
            'end_date' => now()->addDays(30),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        OnlineStore::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'name' => 'Toko ' . $slug,
            'slug' => $slug,
            'domain' => $slug . '.salampos.my.id',
            'template_key' => 'default',
            'template_version' => '1.0.0',
            'is_published' => true,
        ]);

        // 3. Deactivate 'default' in catalog & update marketing info
        $this->postJson('/api/v2/platform/store-templates/default/availability', [
            'is_available' => false,
        ])->assertStatus(200)
            ->assertJsonPath('data.items.0.is_available', false);

        // Existing tenant storefront MUST still load normally even when deactivated in catalog!
        $this->getJson("/api/v2/omnichannel/public/store/{$slug}")
            ->assertStatus(200)
            ->assertJsonPath('data.template.key', 'default');

        // 4. Toggle featured, update marketing info, and reorder
        $this->postJson('/api/v2/platform/store-templates/default/featured', [
            'is_featured' => true,
        ])->assertStatus(200)
            ->assertJsonPath('data.items.0.is_featured', true);

        $this->putJson('/api/v2/platform/store-templates/default', [
            'catalog_category' => 'retail',
            'badge_label' => 'Rekomendasi',
            'marketing_description' => '<script>alert(1)</script>Cocok untuk retail modern.',
            'sort_order' => 5,
        ])->assertStatus(200)
            ->assertJsonPath('data.items.0.catalog_category', 'retail')
            ->assertJsonPath('data.items.0.badge_label', 'Rekomendasi')
            ->assertJsonPath('data.items.0.marketing_description', 'alert(1)Cocok untuk retail modern.');

        $this->postJson('/api/v2/platform/store-templates/reorder', [
            'ordered_keys' => ['default'],
        ])->assertStatus(200);
    }

    public function test_orphaned_template_handled_safely_and_cannot_be_activated(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');
        Sanctum::actingAs($superAdmin);

        // Simulate an orphaned catalog entry whose template was removed from Developer Registry
        StoreTemplateCatalog::query()->create([
            'template_key' => 'legacy_removed_theme',
            'is_available' => false,
            'is_featured' => false,
            'sort_order' => 99,
            'catalog_category' => 'general',
        ]);

        $res = $this->getJson('/api/v2/platform/store-templates?status=orphaned')
            ->assertStatus(200);

        $orphaned = collect($res->json('data.items'))->firstWhere('template_key', 'legacy_removed_theme');
        $this->assertNotNull($orphaned);
        $this->assertFalse($orphaned['in_registry']);

        // Cannot activate an orphaned template not in Developer Registry
        $this->postJson('/api/v2/platform/store-templates/legacy_removed_theme/availability', [
            'is_available' => true,
        ])->assertStatus(422);

        // Unknown template key preview rejected safely
        $this->getJson('/api/v2/platform/store-templates/unknown_key/preview')
            ->assertStatus(422);
    }

    public function test_upload_validation_and_isolated_preview_endpoint(): void
    {
        Storage::fake('public');
        $superAdmin = $this->createUserWithRole('super_admin');
        Sanctum::actingAs($superAdmin);

        // Reject non-image upload
        $badFile = UploadedFile::fake()->create('evil.php', 10, 'application/x-php');
        $this->postJson('/api/v2/platform/store-templates/default/media', [
            'type' => 'thumbnail',
            'image' => $badFile,
        ])->assertStatus(422);

        // Reject path traversal key
        $goodImage = UploadedFile::fake()->image('thumb.png', 600, 400);
        $this->postJson('/api/v2/platform/store-templates/..%2F..%2Fetc/media', [
            'type' => 'thumbnail',
            'image' => $goodImage,
        ])->assertStatus(404);

        // Valid thumbnail & preview image upload
        $this->postJson('/api/v2/platform/store-templates/default/media', [
            'type' => 'thumbnail',
            'image' => $goodImage,
        ])->assertStatus(201);

        // Preview endpoint returns isolated demo data (store.id = 0, demo products)
        $previewRes = $this->getJson('/api/v2/platform/store-templates/default/preview')
            ->assertStatus(200)
            ->assertJsonPath('data.store.id', 0)
            ->assertJsonPath('data.template.key', 'default');

        $this->assertNotEmpty($previewRes->json('data.products'));
    }
}
