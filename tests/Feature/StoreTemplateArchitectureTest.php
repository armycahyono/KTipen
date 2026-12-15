<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Omnichannel\Application\Templates\StoreTemplateRegistry;
use App\Modules\Omnichannel\Domain\Models\OnlineStore;
use App\Modules\SaaS\Domain\Models\SubscriptionPlan;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StoreTemplateArchitectureTest extends TestCase
{
    use DatabaseTransactions;

    private function createEntitledStoreTenant(array $storeOverrides = []): array
    {
        $slug = 'tpl-' . Str::lower(Str::random(8));
        $tenantId = (int) DB::table('tenants')->insertGetId([
            'name' => 'Toko ' . $slug,
            'slug' => $slug,
            'business_code' => 'BC' . strtoupper(Str::random(6)),
            'email' => $slug . '@example.test',
            'phone' => '081200000010',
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

        $owner = User::create([
            'name' => 'Owner ' . $slug,
            'email' => 'owner-' . $slug . '@example.test',
            'phone' => '081200000011',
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

        $store = OnlineStore::withoutGlobalScopes()->create(array_merge([
            'tenant_id' => $tenantId,
            'name' => 'Toko ' . $slug,
            'slug' => $slug,
            'domain' => $slug . '.salampos.my.id',
            'primary_color' => '#0D9488',
            'is_published' => true,
        ], $storeOverrides));

        return [
            'tenantId' => $tenantId,
            'owner' => $owner,
            'store' => $store,
            'slug' => $slug,
        ];
    }

    public function test_existing_store_defaults_to_default_classic_template(): void
    {
        $ctx = $this->createEntitledStoreTenant();
        $freshStore = OnlineStore::withoutGlobalScopes()->findOrFail($ctx['store']->id);

        $this->assertSame('default', $freshStore->template_key);
        $this->assertSame('1.0.0', $freshStore->template_version);

        $res = $this->getJson("/api/v2/omnichannel/public/store/{$ctx['slug']}")
            ->assertStatus(200)
            ->assertJsonPath('data.template.key', 'default')
            ->assertJsonPath('data.template.version', '1.0.0')
            ->assertJsonPath('data.template.is_fallback', false)
            ->assertJsonPath('data.customization.primary_color', '#0D9488')
            ->assertJsonPath('data.customization.font_preference', 'sans');

        $this->assertContains('catalog', $res->json('data.template.supported_features'));
        $this->assertContains('cart', $res->json('data.template.supported_features'));
    }

    public function test_invalid_template_key_and_incompatible_version_fallback_safely(): void
    {
        $unknownCtx = $this->createEntitledStoreTenant([
            'template_key' => 'non_existent_theme_99',
            'template_version' => '2.5.0',
        ]);

        $this->getJson("/api/v2/omnichannel/public/store/{$unknownCtx['slug']}")
            ->assertStatus(200)
            ->assertJsonPath('data.template.key', 'default')
            ->assertJsonPath('data.template.version', '1.0.0')
            ->assertJsonPath('data.template.is_fallback', true)
            ->assertJsonPath('data.template.fallback_reason', 'template_not_found');

        $badVersionCtx = $this->createEntitledStoreTenant([
            'template_key' => 'default',
            'template_version' => '99.0.0',
        ]);

        $this->getJson("/api/v2/omnichannel/public/store/{$badVersionCtx['slug']}")
            ->assertStatus(200)
            ->assertJsonPath('data.template.key', 'default')
            ->assertJsonPath('data.template.version', '1.0.0')
            ->assertJsonPath('data.template.is_fallback', true)
            ->assertJsonPath('data.template.fallback_reason', 'incompatible_version');
    }

    public function test_customization_schema_sanitizes_unsafe_values_and_drops_unknown_keys(): void
    {
        $ctx = $this->createEntitledStoreTenant([
            'template_customization' => [
                'primary_color' => '#115e59',
                'secondary_color' => 'red; onclick=alert(1)', // invalid hex
                'font_preference' => 'serif',
                'header_style' => 'hacked_layout', // invalid enum
                'logo_url' => 'javascript:alert(1)', // dangerous URL
                'banner_url' => '/storage/banners/promo.jpg',
                'arbitrary_script' => '<script>alert(1)</script>', // unknown key
                'section_visibility' => [
                    'store_info' => false,
                    'footer' => true,
                    'malicious_flag' => true,
                ],
            ],
        ]);

        $res = $this->getJson("/api/v2/omnichannel/public/store/{$ctx['slug']}")
            ->assertStatus(200);

        $custom = $res->json('data.customization');
        $this->assertSame('#115E59', $custom['primary_color']);
        $this->assertSame('#0F766E', $custom['secondary_color']); // fell back to default
        $this->assertSame('serif', $custom['font_preference']);
        $this->assertSame('sticky', $custom['header_style']); // fell back to default
        $this->assertNull($custom['logo_url']); // blocked javascript: URL
        $this->assertSame('/storage/banners/promo.jpg', $custom['banner_url']);
        $this->assertArrayNotHasKey('arbitrary_script', $custom);
        $this->assertFalse($custom['section_visibility']['store_info']);
        $this->assertTrue($custom['section_visibility']['footer']);
        $this->assertArrayNotHasKey('malicious_flag', $custom['section_visibility']);

        // Registry input validator directly normalizes untrusted input
        $registry = app(StoreTemplateRegistry::class);
        $validated = $registry->validateCustomizationInput('default', [
            'primary_color' => '#0F766E',
            'banner_url' => 'data:text/html,<script>alert(1)</script>',
            'unknown_prop' => 'evil',
        ]);
        $this->assertSame('#0F766E', $validated['primary_color']);
        $this->assertNull($validated['banner_url']);
        $this->assertArrayNotHasKey('unknown_prop', $validated);
    }

    public function test_tenant_isolation_prevents_accessing_other_tenant_store(): void
    {
        $tenantA = $this->createEntitledStoreTenant();
        $tenantB = $this->createEntitledStoreTenant();

        Sanctum::actingAs($tenantA['owner']);

        $res = $this->withHeader('X-Tenant-ID', (string) $tenantA['tenantId'])
            ->getJson('/api/v2/omnichannel/store')
            ->assertStatus(200);

        $this->assertSame($tenantA['slug'], $res->json('data.slug'));
        $this->assertNotSame($tenantB['slug'], $res->json('data.slug'));

        // Spoofing Tenant B header must be rejected by tenant middleware
        $this->withHeader('X-Tenant-ID', (string) $tenantB['tenantId'])
            ->getJson('/api/v2/omnichannel/store')
            ->assertStatus(403);
    }
}
