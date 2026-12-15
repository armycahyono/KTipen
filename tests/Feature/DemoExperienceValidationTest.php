<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DemoExperienceValidationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_end_to_end_demo_experience_and_dataset_endpoints_across_three_modes(): void
    {
        $superAdmin = User::factory()->create([
            'email' => 'super-val-' . uniqid() . '@example.test',
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        $demoTenants = DB::table('tenants')
            ->where('is_platform_demo', true)
            ->orderBy('id')
            ->get()
            ->keyBy('slug');

        $this->assertCount(3, $demoTenants);

        $navCounts = [];

        foreach (['salampos-demo-simple', 'salampos-demo-business', 'salampos-demo-professional'] as $slug) {
            $tenant = $demoTenants->get($slug);
            $this->assertNotNull($tenant);

            // 1. Masuk ke tenant demo tanpa login ulang
            app('auth')->forgetGuards();
            $enter = $this->actingAs($superAdmin, 'sanctum')
                ->postJson("/api/v2/platform/demo-tenants/{$tenant->id}/enter")
                ->assertStatus(200)
                ->json('data');

            $token = $enter['token'];
            $this->assertSame('full', $enter['access_level']);

            app('auth')->forgetGuards();

            // 2. Experience Mode konfigurasi
            $expCfg = $this->withHeader('Authorization', "Bearer {$token}")
                ->withHeader('X-Tenant-ID', (string) $tenant->id)
                ->getJson('/api/v2/saas/experience/configuration')
                ->assertStatus(200)
                ->json('data');

            $expectedMode = str_replace('salampos-demo-', '', $slug);
            $this->assertSame($expectedMode, $expCfg['experience']['mode'] ?? null);
            $navCounts[$expectedMode] = count($expCfg['navigation'] ?? []);

            // 3. Produk & kategori tampil
            $products = $this->withHeader('Authorization', "Bearer {$token}")
                ->withHeader('X-Tenant-ID', (string) $tenant->id)
                ->getJson('/api/v2/catalog/products')
                ->assertStatus(200)
                ->json('data');
            $this->assertNotEmpty($products);

            // 4. Stok tampil sesuai data
            $balances = $this->withHeader('Authorization', "Bearer {$token}")
                ->withHeader('X-Tenant-ID', (string) $tenant->id)
                ->getJson('/api/v2/inventory/balances')
                ->assertStatus(200)
                ->json('data');
            $this->assertNotEmpty($balances);

            // 5. Riwayat penjualan dapat dibuka
            $salesHistory = $this->withHeader('Authorization', "Bearer {$token}")
                ->withHeader('X-Tenant-ID', (string) $tenant->id)
                ->getJson('/api/v2/sales/history')
                ->assertStatus(200)
                ->json('data');
            $this->assertNotEmpty($salesHistory);

            // 6. Riwayat pembelian cepat tersedia & tampil pada ketiga mode
            $qpData = $this->withHeader('Authorization', "Bearer {$token}")
                ->withHeader('X-Tenant-ID', (string) $tenant->id)
                ->getJson('/api/v2/procurement/quick-purchases')
                ->assertStatus(200)
                ->json('data.data');
            $this->assertNotEmpty($qpData);

            // Transfer stok pada Business & Professional
            if ($expectedMode !== 'simple') {
                $transfers = $this->withHeader('Authorization', "Bearer {$token}")
                    ->withHeader('X-Tenant-ID', (string) $tenant->id)
                    ->getJson('/api/v2/inventory/transfers')
                    ->assertStatus(200)
                    ->json('data');
                $this->assertNotEmpty($transfers);
            }

            // 7. Laporan penjualan & persediaan; laporan procurement ditolak pada Simple (sesuai entitlement PRO)
            $this->withHeader('Authorization', "Bearer {$token}")
                ->withHeader('X-Tenant-ID', (string) $tenant->id)
                ->getJson('/api/v2/reporting/center?report=sales_summary')
                ->assertStatus(200);

            $invRepRes = $this->withHeader('Authorization', "Bearer {$token}")
                ->withHeader('X-Tenant-ID', (string) $tenant->id)
                ->getJson('/api/v2/reporting/center?report=inventory_valuation');
            if ($expectedMode === 'simple') {
                $invRepRes->assertStatus(403);
            } else {
                $invRepRes->assertStatus(200);
            }

            $procRepRes = $this->withHeader('Authorization', "Bearer {$token}")
                ->withHeader('X-Tenant-ID', (string) $tenant->id)
                ->getJson('/api/v2/reporting/center?report=procurement_orders');
            if ($expectedMode === 'simple') {
                $procRepRes->assertStatus(403);
            } else {
                $procRepRes->assertStatus(200);
            }

            // 8. Keluar kembali ke Console
            $this->withHeader('Authorization', "Bearer {$token}")
                ->postJson('/api/v2/platform/demo-tenants/exit', ['tenant_id' => $tenant->id])
                ->assertStatus(200)
                ->assertJsonPath('data.mode', 'platform_console');
        }

        // Pastikan kompleksitas navigasi Simple <= Business <= Professional
        $this->assertLessThanOrEqual($navCounts['business'], $navCounts['simple']);
        $this->assertLessThanOrEqual($navCounts['professional'], $navCounts['business']);
    }
}
