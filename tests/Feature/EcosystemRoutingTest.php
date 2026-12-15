<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class EcosystemRoutingTest extends TestCase
{
    use DatabaseTransactions;

    public function test_landing_page_served_on_root_and_www_domains(): void
    {
        config(['app.ecosystem_mode' => 'subdomain']);

        $resRoot = $this->get('http://salampos.my.id/');
        $resRoot->assertStatus(200)
            ->assertSee('SalamPOS')
            ->assertSee('window.__SALAMPOS_LANDING_URLS__', false);
        $rootHtml = str_replace('\\/', '/', $resRoot->getContent());
        $this->assertStringContainsString('http://app.salampos.my.id', $rootHtml);
        $this->assertStringContainsString('http://console.salampos.my.id', $rootHtml);

        $resWww = $this->get('http://www.salampos.test/');
        $resWww->assertStatus(200);
        $wwwHtml = str_replace('\\/', '/', $resWww->getContent());
        $this->assertStringContainsString('http://app.salampos.test', $wwwHtml);
        $this->assertStringContainsString('http://console.salampos.test', $wwwHtml);
    }

    public function test_console_subdomain_serves_isolated_platform_console_without_pos_manifest(): void
    {
        config(['app.ecosystem_mode' => 'subdomain']);

        $res = $this->get('http://console.salampos.my.id/');
        $res->assertStatus(200)
            ->assertSee('SalamPOS — Platform Console', false)
            ->assertSee('salampos_console_token', false)
            ->assertDontSee('manifest.json');
    }

    public function test_app_subdomain_serves_pos_pwa_shell(): void
    {
        config(['app.ecosystem_mode' => 'subdomain']);

        $res = $this->get('http://app.salampos.my.id/');
        $res->assertStatus(200)
            ->assertSee('SalamPOS — Aplikasi Kasir & Manajemen Toko', false)
            ->assertSee('manifest.json');
    }

    public function test_tenant_slug_subdomain_serves_storefront_and_reseller_register(): void
    {
        config(['app.ecosystem_mode' => 'subdomain']);

        $resStore = $this->get('http://kopi-kita.salampos.my.id/');
        $resStore->assertStatus(200)
            ->assertSee('window.__SALAMPOS_ECOSYSTEM__', false)
            ->assertSee('"ecosystem":"storefront"', false)
            ->assertSee('"store_slug":"kopi-kita"', false)
            ->assertSee('"storefront_subpage":"store"', false);

        $resReseller = $this->get('http://kopi-kita.salampos.my.id/daftar-reseller');
        $resReseller->assertStatus(200)
            ->assertSee('"ecosystem":"storefront"', false)
            ->assertSee('"store_slug":"kopi-kita"', false)
            ->assertSee('"storefront_subpage":"reseller_register"', false);
    }

    public function test_path_mode_serves_all_four_ecosystems_on_single_local_domain(): void
    {
        config(['app.ecosystem_mode' => 'path']);

        $resPathLanding = $this->get('http://salampos.test/');
        $resPathLanding->assertStatus(200)
            ->assertSee('window.__SALAMPOS_LANDING_URLS__', false);
        $pathHtml = str_replace('\\/', '/', $resPathLanding->getContent());
        $this->assertStringContainsString('http://salampos.test/app', $pathHtml);
        $this->assertStringContainsString('http://salampos.test/platform', $pathHtml);

        $this->get('http://salampos.test/app')
            ->assertStatus(200)
            ->assertSee('SalamPOS — Aplikasi Kasir & Manajemen Toko', false)
            ->assertSee('manifest.json');

        $this->get('http://salampos.test/platform')
            ->assertStatus(200)
            ->assertSee('SalamPOS — Platform Console', false)
            ->assertDontSee('manifest.json');

        $this->get('http://salampos.test/toko/kopi-kita')
            ->assertStatus(200)
            ->assertSee('"ecosystem":"storefront"', false)
            ->assertSee('"store_slug":"kopi-kita"', false);
    }

    public function test_reserved_subdomains_cannot_be_used_as_online_store_slug(): void
    {
        $loginRes = $this->postJson('/api/v2/auth/login', [
            'email' => 'owner@salampos.id',
            'password' => 'password123',
        ]);
        $loginRes->assertStatus(200);
        $token = $loginRes->json('data.token');

        foreach (['console', 'app', 'www', 'api', 'toko'] as $reservedSlug) {
            $res = $this->withHeader('Authorization', "Bearer {$token}")
                ->postJson('/api/v2/omnichannel/store', [
                    'name' => 'Toko Uji',
                    'slug' => $reservedSlug,
                    'is_published' => true,
                ]);

            $res->assertStatus(422)
                ->assertJsonPath('error_code', 'ERR_RESERVED_SUBDOMAIN');
        }
    }

    public function test_super_admin_can_create_and_exchange_one_time_impersonate_ticket(): void
    {
        $email = 'superadmin_test_' . uniqid() . '@salampos.my.id';
        User::create([
            'name' => 'Super Admin Test',
            'email' => $email,
            'password' => Hash::make('password123'),
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        $loginRes = $this->postJson('/api/v2/auth/login', [
            'email' => $email,
            'password' => 'password123',
        ]);
        $loginRes->assertStatus(200);
        $superToken = $loginRes->json('data.token');

        $ticketRes = $this->withHeader('Authorization', "Bearer {$superToken}")
            ->postJson('/api/v2/auth/impersonate-ticket', [
                'tenant' => [
                    'id' => 1,
                    'slug' => 'demo-store',
                    'name' => 'Demo Store',
                    'business_code' => 'SLM-DEMO-01',
                ],
            ]);

        $ticketRes->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $ticket = $ticketRes->json('data.ticket');
        $this->assertNotEmpty($ticket);

        // Exchange pertama berhasil
        $exchangeRes = $this->postJson('/api/v2/auth/exchange-impersonate-ticket', [
            'ticket' => $ticket,
        ]);

        $exchangeRes->assertStatus(200)
            ->assertJsonPath('data.role', 'super_admin')
            ->assertJsonPath('data.impersonated_tenant.slug', 'demo-store');

        // Exchange kedua dengan tiket yang sama harus ditolak (one-time use)
        $replayRes = $this->postJson('/api/v2/auth/exchange-impersonate-ticket', [
            'ticket' => $ticket,
        ]);

        $replayRes->assertStatus(401)
            ->assertJsonPath('error_code', 'ERR_INVALID_IMPERSONATE_TICKET');
    }

    public function test_reseller_registration_link_uses_subdomain_url_with_salampos_my_id(): void
    {
        config(['app.ecosystem_mode' => 'subdomain']);

        $loginRes = $this->postJson('/api/v2/auth/login', [
            'email' => 'admin@salampos.id',
            'password' => 'password123',
        ]);
        $loginRes->assertStatus(200);
        $token = $loginRes->json('data.token');

        $tenant = DB::table('tenants')->where('id', 1)->first();

        $res = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('https://app.salampos.my.id/api/v2/crm/reseller-registration-link');

        $res->assertStatus(200)
            ->assertJsonPath('data.url', "https://{$tenant->slug}.salampos.my.id/daftar-reseller")
            ->assertJsonStructure([
                'data' => [
                    'tenant_id',
                    'store_name',
                    'slug',
                    'business_code',
                    'slogan',
                    'default_credit_limit',
                    'default_payment_terms',
                    'path',
                    'url',
                ],
            ]);
    }

    public function test_tunnel_forwarded_host_does_not_redirect_landing_links_to_salampos_test(): void
    {
        $res = $this->withHeaders([
            'Host' => 'salampos.test',
            'X-Forwarded-Host' => 'salampos.sudahonline.my.id',
            'X-Forwarded-Proto' => 'https',
        ])->get('http://salampos.test/');

        $res->assertStatus(200);
        $html = str_replace('\\/', '/', $res->getContent());
        $this->assertStringNotContainsString('http://salampos.test', $html);
        $this->assertStringContainsString('https://salampos.sudahonline.my.id/app', $html);
    }
}
