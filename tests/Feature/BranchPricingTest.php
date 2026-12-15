<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BranchPricingTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::where('email', 'admin@salampos.id')->firstOrFail();
    }

    public function test_branch_specific_price_overrides_base_price_and_can_reset(): void
    {
        $featId = DB::table('features')->where('feature_key', 'catalog.branch_pricing')->value('id');
        if ($featId) {
            DB::table('tenant_entitlement_overrides')->updateOrInsert(
                ['tenant_id' => $this->admin->tenant_id, 'feature_id' => $featId, 'target_key' => 'catalog.branch_pricing'],
                ['override_type' => 'feature_grant', 'reason' => 'Test branch pricing', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]
            );
            \Illuminate\Support\Facades\Cache::flush();
        }

        $variant = DB::table('product_variants as pv')
            ->join('products as p', 'pv.product_id', '=', 'p.id')
            ->where('p.tenant_id', $this->admin->tenant_id)
            ->where('p.is_active', true)
            ->where('pv.is_active', true)
            ->select('pv.id')
            ->first();

        if (!$variant) {
            $this->markTestSkipped('Belum ada produk varian aktif.');
        }

        // Buat cabang ke-2 untuk pengujian
        $branch2Id = DB::table('branches')->insertGetId([
            'tenant_id' => $this->admin->tenant_id,
            'branch_code' => 'BR-TEST-2',
            'name' => 'Cabang Test 2',
            'branch_type' => 'outlet',
            'is_main_branch' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if (DB::table('user_branch_access')->where('tenant_id', $this->admin->tenant_id)->where('user_id', $this->admin->id)->exists()) {
            DB::table('user_branch_access')->insert([
                'tenant_id' => $this->admin->tenant_id,
                'user_id' => $this->admin->id,
                'branch_id' => $branch2Id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Set harga khusus untuk cabang 2
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v2/catalog/branch-prices', [
                'branch_id' => $branch2Id,
                'product_variant_id' => $variant->id,
                'branch_price' => 27500,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.branch_price', 27500);

        $posRes = $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/v2/catalog/products?mode=pos&branch_id={$branch2Id}")
            ->assertStatus(200);

        $found = collect($posRes->json('data'))->firstWhere('product_variant_id', $variant->id);
        $this->assertNotNull($found);
        $this->assertEquals(27500, (int) $found['price']);
        $this->assertEquals(1, (int) $found['has_branch_price']);

        // Reset kembali ke harga master pusat
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v2/catalog/branch-prices', [
                'branch_id' => $branch2Id,
                'product_variant_id' => $variant->id,
                'branch_price' => null,
            ])
            ->assertStatus(200);

        $posAfterReset = $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/v2/catalog/products?mode=pos&branch_id={$branch2Id}")
            ->assertStatus(200);

        $foundReset = collect($posAfterReset->json('data'))->firstWhere('product_variant_id', $variant->id);
        $this->assertEquals(0, (int) $foundReset['has_branch_price']);
    }
}
