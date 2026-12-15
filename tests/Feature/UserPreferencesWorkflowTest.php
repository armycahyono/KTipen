<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserPreferencesWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    private function createTenantWithOwner(string $suffix, string $mode = 'simple'): array
    {
        $owner = User::factory()->create([
            'name' => "Owner P4C {$suffix}",
            'email' => "owner-p4c-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko P4C {$suffix}",
            'slug' => "toko-p4c-{$suffix}",
            'business_code' => 'P4C-' . strtoupper($suffix),
            'email' => "toko-p4c-{$suffix}@example.test",
            'phone' => '081200009999',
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

        DB::table('tenant_settings')->insert([
            'tenant_id' => $tenantId,
            'setting_key' => 'experience_settings',
            'setting_value' => json_encode(['experience_mode' => $mode, 'version' => 1]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return compact('owner', 'tenantId');
    }

    public function test_1_user_can_save_load_and_reset_personal_preferences(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createTenantWithOwner($sfx, 'simple');

        $save = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->putJson('/api/v2/experience/preferences', [
                'favorite_menus' => ['reports', 'catalog'],
                'menu_order' => ['reports', 'pos', 'catalog'],
                'hidden_dashboard_widgets' => ['recorded_expenses'],
                'dashboard_widget_order' => ['low_stock', 'today_sales'],
                'theme' => 'dark',
                'font_scale' => 'lg',
                'ui_density' => 'compact',
                'default_tab' => 'reports',
                'show_product_photos' => false,
                'catalog_view_mode' => 'list',
                'sidebar_collapsed' => true,
            ])
            ->assertStatus(200);

        $save->assertJsonPath('data.user_preferences.theme', 'dark')
            ->assertJsonPath('data.user_preferences.font_scale', 'lg')
            ->assertJsonPath('data.user_preferences.ui_density', 'compact')
            ->assertJsonPath('data.user_preferences.effective_default_tab', 'reports')
            ->assertJsonPath('data.user_preferences.show_product_photos', false)
            ->assertJsonPath('data.user_preferences.catalog_view_mode', 'list')
            ->assertJsonPath('data.user_preferences.sidebar_collapsed', true);

        $this->assertEquals(['reports', 'catalog'], $save->json('data.user_preferences.effective_favorite_menus'));
        $this->assertNotContains('recorded_expenses', $save->json('data.user_preferences.effective_dashboard_widgets'));
        $this->assertEquals('low_stock', $save->json('data.user_preferences.effective_dashboard_widgets.0'));

        // Muat ulang dari server
        $loaded = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->getJson('/api/v2/experience/configuration')
            ->assertStatus(200);

        $this->assertEquals('dark', $loaded->json('data.user_preferences.theme'));
        $this->assertEquals(['reports', 'catalog'], $loaded->json('data.user_preferences.effective_favorite_menus'));

        // Reset ke default
        $reset = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->deleteJson('/api/v2/experience/preferences')
            ->assertStatus(200);

        $reset->assertJsonPath('data.user_preferences.theme', 'light')
            ->assertJsonPath('data.user_preferences.font_scale', 'base')
            ->assertJsonPath('data.user_preferences.ui_density', 'comfortable')
            ->assertJsonPath('data.user_preferences.effective_default_tab', null)
            ->assertJsonPath('data.user_preferences.show_product_photos', true);
        $this->assertEmpty($reset->json('data.user_preferences.effective_favorite_menus'));
    }

    public function test_2_preferences_are_isolated_per_user_and_per_tenant(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $wsA = $this->createTenantWithOwner("a-{$sfx}", 'business');
        $wsB = $this->createTenantWithOwner("b-{$sfx}", 'business');

        // Kasir pada Tenant A
        $cashier = User::factory()->create([
            'email' => "kasir-p4c-{$sfx}@example.test",
            'role' => 'cashier',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            [
                'tenant_id' => $wsA['tenantId'],
                'user_id' => $cashier->id,
                'membership_status' => 'active',
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $wsB['tenantId'],
                'user_id' => $wsA['owner']->id,
                'membership_status' => 'active',
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        // Owner menyimpan preferensi di Tenant A
        $this->actingAs($wsA['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $wsA['tenantId'])
            ->putJson('/api/v2/experience/preferences', [
                'theme' => 'dark',
                'favorite_menus' => ['reports'],
            ])
            ->assertStatus(200);

        // Kasir di Tenant A tetap memiliki preferensi defaultnya sendiri
        $cashierCfg = $this->actingAs($cashier, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $wsA['tenantId'])
            ->getJson('/api/v2/experience/configuration')
            ->assertStatus(200);
        $this->assertEquals('light', $cashierCfg->json('data.user_preferences.theme'));
        $this->assertEmpty($cashierCfg->json('data.user_preferences.effective_favorite_menus'));

        // Owner berpindah ke Tenant B -> preferensi Tenant A tidak terbawa ke Tenant B
        $ownerInB = $this->actingAs($wsA['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $wsB['tenantId'])
            ->getJson('/api/v2/experience/configuration')
            ->assertStatus(200);
        $this->assertEquals('light', $ownerInB->json('data.user_preferences.theme'));
        $this->assertEmpty($ownerInB->json('data.user_preferences.effective_favorite_menus'));
    }

    public function test_3_favorites_and_widgets_strictly_obey_mode_permissions_and_do_not_alter_tenant_mode(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createTenantWithOwner($sfx, 'business');

        // Owner di Business memfavoritkan 'finance' (tersedia di Business, tersembunyi di Simple)
        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->putJson('/api/v2/experience/preferences', [
                'favorite_menus' => ['finance', 'reports'],
                'default_tab' => 'finance',
                'experience_mode' => 'professional', // Percobaan mengubah mode tenant lewat endpoint preferensi harus diabaikan
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.experience.mode', 'business');

        // Pindah mode ke Simple -> 'finance' disembunyikan sementara dari effective_favorite_menus, tetapi raw favorite_menus tetap tersimpan
        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->putJson('/api/v2/experience/settings', ['experience_mode' => 'simple'])
            ->assertStatus(200);

        $inSimple = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->getJson('/api/v2/experience/configuration')
            ->assertStatus(200);

        $this->assertNotContains('finance', $inSimple->json('data.user_preferences.effective_favorite_menus'));
        $this->assertContains('reports', $inSimple->json('data.user_preferences.effective_favorite_menus'));
        $this->assertNull($inSimple->json('data.user_preferences.effective_default_tab'));
        $this->assertContains('finance', $inSimple->json('data.user_preferences.favorite_menus'));

        // Kasir mencoba memfavoritkan 'store_settings' & memaksa widget 'gross_profit'
        $cashier = User::factory()->create([
            'email' => "kasir-perm-{$sfx}@example.test",
            'role' => 'cashier',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $ws['tenantId'],
            'user_id' => $cashier->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cashierPref = $this->actingAs($cashier, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->putJson('/api/v2/experience/preferences', [
                'favorite_menus' => ['store_settings', 'sales_history'],
                'dashboard_widget_order' => ['gross_profit', 'ar_ap_summary', 'today_sales'],
            ])
            ->assertStatus(200);

        $this->assertNotContains('store_settings', $cashierPref->json('data.user_preferences.effective_favorite_menus'));
        $this->assertNotContains('gross_profit', $cashierPref->json('data.user_preferences.effective_dashboard_widgets'));
        $this->assertNotContains('ar_ap_summary', $cashierPref->json('data.user_preferences.effective_dashboard_widgets'));
        $this->assertContains('today_sales', $cashierPref->json('data.user_preferences.effective_dashboard_widgets'));
    }
}
