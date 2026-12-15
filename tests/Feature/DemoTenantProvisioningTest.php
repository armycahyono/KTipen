<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Platform\Application\Services\DemoTenantProvisioningService;
use App\Modules\SaaS\Application\Services\ExperienceConfigurationService;
use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DemoTenantProvisioningTest extends TestCase
{
    use DatabaseTransactions;

    public function test_provisioning_creates_and_verifies_three_demo_tenants_idempotently(): void
    {
        $service = app(DemoTenantProvisioningService::class);
        $expService = app(ExperienceConfigurationService::class);
        $entService = app(TenantEntitlementService::class);

        $tenant1Before = DB::table('tenants')->where('id', 1)->first();

        // Buat 1 tenant pelanggan dummy untuk memastikan tidak tersentuh
        $customerTenantId = DB::table('tenants')->insertGetId([
            'name' => 'Pelanggan Tetap Aman',
            'slug' => 'pelanggan-tetap-' . uniqid(),
            'business_code' => 'CUST-' . strtoupper(substr((string) uniqid('', true), -6)),
            'email' => 'cust-safe-' . uniqid() . '@example.test',
            'phone' => '0811112222',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'status' => 'active',
            'is_platform_demo' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Jalankan provisioning pertama & kedua (harus idempoten)
        $firstRun = $service->provisionAll();
        $secondRun = $service->provisionAll();

        $this->assertCount(3, $firstRun);
        $this->assertCount(3, $secondRun);

        $expectedSlugs = [
            'salampos-demo-simple' => 'simple',
            'salampos-demo-business' => 'business',
            'salampos-demo-professional' => 'professional',
        ];

        foreach ($secondRun as $item) {
            $this->assertSame('verified', $item['action']);
            $this->assertTrue($item['is_platform_demo']);
            $this->assertSame('active', $item['status']);
            $this->assertSame($expectedSlugs[$item['slug']], $item['experience_mode']);
            $this->assertSame($expectedSlugs[$item['slug']], $expService->getTenantMode($item['id']));
            $this->assertNotNull($item['main_branch_id']);
            $this->assertNotNull($item['main_warehouse_id']);

            // Pastikan branch_warehouse aktif tersedia
            $this->assertTrue(
                DB::table('branch_warehouse')
                    ->where('tenant_id', $item['id'])
                    ->where('branch_id', $item['main_branch_id'])
                    ->where('warehouse_id', $item['main_warehouse_id'])
                    ->where('status', 'active')
                    ->exists()
            );

            // Pastikan entitlement terbaca
            $ent = $entService->getEffectiveEntitlements($item['id']);
            $this->assertNotEmpty($ent['plan']['code'] ?? null);
            $this->assertSame('active', $ent['plan']['status'] ?? null);
        }

        // Tidak ada duplikat slug
        foreach (array_keys($expectedSlugs) as $slug) {
            $this->assertSame(1, DB::table('tenants')->where('slug', $slug)->count());
        }

        // Tenant ID 1 & tenant pelanggan tidak berubah
        $tenant1After = DB::table('tenants')->where('id', 1)->first();
        $this->assertEquals($tenant1Before->name, $tenant1After->name);
        $this->assertFalse((bool) $tenant1After->is_platform_demo);

        $customerAfter = DB::table('tenants')->where('id', $customerTenantId)->first();
        $this->assertFalse((bool) $customerAfter->is_platform_demo);

        // Superadmin dapat melihat dan memasuki ketiga tenant demo via API Platform Demo Environment
        $superAdmin = User::factory()->create([
            'email' => 'super-prov-' . uniqid() . '@example.test',
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        $demoTenants = $this->actingAs($superAdmin, 'sanctum')
            ->getJson('/api/v2/platform/demo-tenants')
            ->assertStatus(200)
            ->json('data.tenants');

        $returnedSlugs = array_column($demoTenants, 'slug');
        foreach (array_keys($expectedSlugs) as $slug) {
            $this->assertContains($slug, $returnedSlugs);
        }

        foreach ($secondRun as $item) {
            $enter = $this->actingAs($superAdmin, 'sanctum')
                ->postJson("/api/v2/platform/demo-tenants/{$item['id']}/enter")
                ->assertStatus(200)
                ->json('data');
            $this->assertSame('full', $enter['access_level']);
            $this->assertSame($item['id'], $enter['tenant']['id']);
        }
    }
}
