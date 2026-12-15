<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DefaultDemoStoreAccessTest extends TestCase
{
    use DatabaseTransactions;

    public function test_super_admin_and_platform_support_can_access_slm_demo_01_while_finance_and_customer_tenants_remain_restricted(): void
    {
        $defaultStore = DB::table('tenants')->where('business_code', 'SLM-DEMO-01')->first();
        $this->assertNotNull($defaultStore);

        $superAdmin = User::factory()->create([
            'email' => 'super-slmdemo-' . uniqid() . '@salam.id',
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        $support = User::factory()->create([
            'email' => 'support-slmdemo-' . uniqid() . '@salam.id',
            'role' => 'platform_support',
            'status' => 'active',
        ]);

        $finance = User::factory()->create([
            'email' => 'finance-slmdemo-' . uniqid() . '@salam.id',
            'role' => 'platform_finance',
            'status' => 'active',
        ]);

        // 1. super_admin melihat SLM-DEMO-01 dan dapat masuk dengan akses full
        $superList = $this->actingAs($superAdmin, 'sanctum')
            ->getJson('/api/v2/platform/demo-tenants')
            ->assertStatus(200)
            ->json('data.tenants');
        $this->assertContains((int) $defaultStore->id, array_column($superList, 'id'));

        $this->actingAs($superAdmin, 'sanctum')
            ->postJson("/api/v2/platform/demo-tenants/{$defaultStore->id}/enter")
            ->assertStatus(200)
            ->assertJsonPath('data.access_level', 'full');

        // 2. platform_support otomatis mendapat akses operational pada SLM-DEMO-01
        app('auth')->forgetGuards();
        $supportList = $this->actingAs($support, 'sanctum')
            ->getJson('/api/v2/platform/demo-tenants')
            ->assertStatus(200)
            ->json('data.tenants');
        $this->assertContains((int) $defaultStore->id, array_column($supportList, 'id'));

        $enterSupport = $this->actingAs($support, 'sanctum')
            ->postJson("/api/v2/platform/demo-tenants/{$defaultStore->id}/enter")
            ->assertStatus(200)
            ->assertJsonPath('data.access_level', 'operational')
            ->json('data');

        // Operational dapat membaca katalog/operasional tetapi tidak boleh mengubah karyawan/keamanan toko
        app('auth')->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $enterSupport['token'])
            ->withHeader('X-Tenant-ID', (string) $defaultStore->id)
            ->getJson('/api/v2/catalog/products')
            ->assertStatus(200);

        $this->withHeader('Authorization', 'Bearer ' . $enterSupport['token'])
            ->withHeader('X-Tenant-ID', (string) $defaultStore->id)
            ->postJson('/api/v2/saas/store-settings/employees', [
                'name' => 'Test Karyawan',
                'email' => 'emp-' . uniqid() . '@test.id',
                'password' => 'Password123!',
                'role' => 'cashier',
            ])
            ->assertStatus(403);

        // 3. platform_finance tetap ditolak tanpa grant eksplisit
        app('auth')->forgetGuards();
        $this->actingAs($finance, 'sanctum')
            ->postJson("/api/v2/platform/demo-tenants/{$defaultStore->id}/enter")
            ->assertStatus(403);

        // 4. Tenant pelanggan reguler tetap tidak bisa dimasuki lewat demo-tenants
        $customerTenantId = DB::table('tenants')->insertGetId([
            'name' => 'Toko Pelanggan Asli',
            'slug' => 'cust-real-' . uniqid(),
            'business_code' => 'CUST-REAL-' . strtoupper(substr(uniqid(), -5)),
            'email' => 'cust-' . uniqid() . '@test.id',
            'phone' => '081200001234',
            'status' => 'active',
            'is_platform_demo' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app('auth')->forgetGuards();
        $this->actingAs($superAdmin, 'sanctum')
            ->postJson("/api/v2/platform/demo-tenants/{$customerTenantId}/enter")
            ->assertStatus(403);
    }
}
