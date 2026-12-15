<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Omnichannel\Domain\Models\OnlineStore;
use App\Modules\Platform\Domain\Models\StoreTemplateCatalog;
use App\Modules\SaaS\Domain\Models\SubscriptionPlan;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TenantStoreTemplateSelectionTest extends TestCase
{
    use DatabaseTransactions;

    private function createEntitledTenant(string $planCode = 'BUSINESS'): array
    {
        $slug = 't2c-' . Str::lower(Str::random(8));
        $tenantId = (int) DB::table('tenants')->insertGetId([
            'name' => 'Toko ' . $slug,
            'slug' => $slug,
            'business_code' => 'BC' . strtoupper(Str::random(6)),
            'email' => $slug . '@example.test',
            'phone' => '081200000077',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $plan = SubscriptionPlan::where('code', $planCode)->firstOrFail();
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

        $owner = User::create([
            'name' => 'Owner ' . $slug,
            'email' => 'owner-' . $slug . '@example.test',
            'phone' => '081200000078',
            'role' => 'owner',
            'status' => 'active',
            'password' => Hash::make('secret123'),
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $owner->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $store = OnlineStore::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'name' => 'Toko ' . $slug,
            'slug' => $slug,
            'domain' => $slug . '.salampos.my.id',
            'tagline' => 'Tagline Asli Toko',
            'description' => 'Deskripsi Asli Toko',
            'primary_color' => '#0D9488',
            'template_key' => 'default',
            'template_version' => '1.0.0',
            'is_published' => true,
        ]);

        return [
            'tenantId' => $tenantId,
            'owner' => $owner,
            'store' => $store,
            'slug' => $slug,
        ];
    }

    public function test_tenant_can_list_available_templates_select_and_save_validated_customization(): void
    {
        $ctx = $this->createEntitledTenant();
        Sanctum::actingAs($ctx['owner']);

        // 1. List available templates
        $res = $this->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/omnichannel/store/templates')
            ->assertStatus(200)
            ->assertJsonPath('data.current.template_key', 'default')
            ->assertJsonPath('data.catalog.0.template_key', 'default');

        $this->assertNotEmpty($res->json('data.current.customizable_fields'));

        // 2. Select available template (preserves store identity)
        $this->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/omnichannel/store/templates/select', [
                'template_key' => 'default',
            ])->assertStatus(200);

        $freshStore = OnlineStore::withoutGlobalScopes()->findOrFail($ctx['store']->id);
        $this->assertSame('Toko ' . $ctx['slug'], $freshStore->name);
        $this->assertSame('Tagline Asli Toko', $freshStore->tagline);

        // 3. Save customization with both valid & invalid/malicious values
        $customRes = $this->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->putJson('/api/v2/omnichannel/store/templates/customization', [
                'customization' => [
                    'primary_color' => '#115e59',
                    'font_preference' => 'serif',
                    'header_style' => 'static',
                    'logo_url' => 'javascript:alert(1)', // stripped
                    'evil_key' => '<script>alert(1)</script>', // dropped
                    'section_visibility' => [
                        'store_info' => false,
                        'footer' => true,
                        'injected' => true,
                    ],
                ],
            ])->assertStatus(200);

        $savedCustom = $customRes->json('data.current.customization');
        $this->assertSame('#115E59', $savedCustom['primary_color']);
        $this->assertSame('serif', $savedCustom['font_preference']);
        $this->assertSame('static', $savedCustom['header_style']);
        $this->assertNull($savedCustom['logo_url']);
        $this->assertArrayNotHasKey('evil_key', $savedCustom);
        $this->assertFalse($savedCustom['section_visibility']['store_info']);

        // 4. Public storefront reflects saved customization
        $this->getJson("/api/v2/omnichannel/public/store/{$ctx['slug']}")
            ->assertStatus(200)
            ->assertJsonPath('data.customization.primary_color', '#115E59')
            ->assertJsonPath('data.customization.font_preference', 'serif')
            ->assertJsonPath('data.store.tagline', 'Tagline Asli Toko');
    }

    public function test_tenant_cannot_select_unavailable_template_but_active_deactivated_template_keeps_working(): void
    {
        $ctx = $this->createEntitledTenant();
        Sanctum::actingAs($ctx['owner']);

        // Ensure catalog row exists, then deactivate 'default'
        $this->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/omnichannel/store/templates')
            ->assertStatus(200);

        StoreTemplateCatalog::query()
            ->where('template_key', 'default')
            ->update(['is_available' => false]);

        // Catalog list no longer offers 'default' for new selection
        $listRes = $this->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/omnichannel/store/templates')
            ->assertStatus(200);
        $this->assertNotContains('default', collect($listRes->json('data.catalog'))->pluck('template_key')->all());
        $this->assertFalse($listRes->json('data.current.is_catalog_available'));

        // Selecting deactivated template is rejected with 422
        $this->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/omnichannel/store/templates/select', [
                'template_key' => 'default',
            ])->assertStatus(422);

        // Tenant already using it CAN still customize & open public storefront!
        $this->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->putJson('/api/v2/omnichannel/store/templates/customization', [
                'customization' => ['primary_color' => '#0F766E'],
            ])->assertStatus(200);

        $this->getJson("/api/v2/omnichannel/public/store/{$ctx['slug']}")
            ->assertStatus(200)
            ->assertJsonPath('data.customization.primary_color', '#0F766E');
    }

    public function test_preview_is_read_only_and_tenant_isolation_is_enforced(): void
    {
        $tenantA = $this->createEntitledTenant();
        $tenantB = $this->createEntitledTenant();

        Sanctum::actingAs($tenantA['owner']);

        // Preview with draft color does not mutate saved DB state
        $previewRes = $this->withHeader('X-Tenant-ID', (string) $tenantA['tenantId'])
            ->postJson('/api/v2/omnichannel/store/templates/preview', [
                'template_key' => 'default',
                'customization' => ['primary_color' => '#991B1B'],
            ])->assertStatus(200)
            ->assertJsonPath('data.store.slug', $tenantA['slug'])
            ->assertJsonPath('data.customization.primary_color', '#991B1B');

        $this->assertNotEmpty($previewRes->json('data.products'));

        // Saved public store still has original #0D9488
        $this->getJson("/api/v2/omnichannel/public/store/{$tenantA['slug']}")
            ->assertStatus(200)
            ->assertJsonPath('data.customization.primary_color', '#0D9488');

        // Tenant A cannot access Tenant B's template endpoints via X-Tenant-ID spoof
        $this->withHeader('X-Tenant-ID', (string) $tenantB['tenantId'])
            ->getJson('/api/v2/omnichannel/store/templates')
            ->assertStatus(403);
    }

    public function test_tenant_can_switch_to_modern_minimalist_template_and_customize(): void
    {
        $ctx = $this->createEntitledTenant();
        Sanctum::actingAs($ctx['owner']);

        $res = $this->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->getJson('/api/v2/omnichannel/store/templates')
            ->assertStatus(200);

        $keys = collect($res->json('data.catalog'))->pluck('template_key')->all();
        $this->assertContains('default', $keys);
        $this->assertContains('modern_minimalist', $keys);

        $this->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->postJson('/api/v2/omnichannel/store/templates/select', [
                'template_key' => 'modern_minimalist',
            ])->assertStatus(200)
            ->assertJsonPath('data.current.template_key', 'modern_minimalist')
            ->assertJsonPath('data.current.customization.primary_color', '#0F172A');

        $this->withHeader('X-Tenant-ID', (string) $ctx['tenantId'])
            ->putJson('/api/v2/omnichannel/store/templates/customization', [
                'customization' => [
                    'primary_color' => '#1E293B',
                    'product_card_style' => 'rounded',
                    'section_visibility' => ['hero_banner' => false],
                ],
            ])->assertStatus(200);

        $this->getJson("/api/v2/omnichannel/public/store/{$ctx['slug']}")
            ->assertStatus(200)
            ->assertJsonPath('data.template.key', 'modern_minimalist')
            ->assertJsonPath('data.customization.primary_color', '#1E293B')
            ->assertJsonPath('data.customization.product_card_style', 'rounded')
            ->assertJsonPath('data.customization.section_visibility.hero_banner', false);
    }
}
