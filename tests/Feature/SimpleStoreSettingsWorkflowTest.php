<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SimpleStoreSettingsWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    private function createSettingsWorkspace(string $suffix): array
    {
        $owner = User::factory()->create([
            'name' => "Owner Set {$suffix}",
            'email' => "owner-set4a-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Warung Set {$suffix}",
            'slug' => "warung-set4a-{$suffix}",
            'business_code' => 'S4A-' . strtoupper($suffix),
            'email' => "warung-set4a-{$suffix}@example.test",
            'phone' => '081200007777',
            'address' => 'Jl. Merdeka No. 1',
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

        $entPlanId = DB::table('subscription_plans')->where('code', 'ENTERPRISE')->value('id');
        if ($entPlanId) {
            DB::table('tenant_subscriptions')->insert([
                'tenant_id' => $tenantId,
                'subscription_plan_id' => $entPlanId,
                'start_date' => now(),
                'end_date' => now()->addYear(),
                'billing_cycle' => 'yearly',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('tenant_settings')->insert([
            'tenant_id' => $tenantId,
            'setting_key' => 'experience_settings',
            'setting_value' => json_encode(['experience_mode' => 'simple', 'version' => 1]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branch1Id = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'S1-' . strtoupper($suffix),
            'name' => 'Cabang Utama',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branch2Id = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'S2-' . strtoupper($suffix),
            'name' => 'Cabang Kedua',
            'is_main_branch' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cashMethodId = DB::table('payment_methods')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => 'CASH',
            'name' => 'Tunai',
            'type' => 'cash',
            'is_cash' => true,
            'is_active' => true,
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $qrisMethodId = DB::table('payment_methods')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => 'QRIS',
            'name' => 'QRIS',
            'type' => 'qr',
            'is_cash' => false,
            'is_active' => true,
            'sort_order' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return compact(
            'owner',
            'tenantId',
            'branch1Id',
            'branch2Id',
            'cashMethodId',
            'qrisMethodId'
        );
    }

    public function test_1_simple_store_settings_can_be_loaded_and_saved_including_payment_tax_and_basic_stock(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createSettingsWorkspace($sfx);

        $getRes = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->getJson('/api/v2/saas/store-settings')
            ->assertStatus(200);

        $this->assertCount(2, $getRes->json('data.payment_methods'));
        $this->assertFalse((bool) $getRes->json('data.pos_settings.allow_negative_stock'));

        // Simpan profil & struk
        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->postJson('/api/v2/saas/store-settings/profile', [
                'name' => 'Warung Berkah Simple',
                'email' => "berkah-{$sfx}@example.test",
                'phone' => '081399990000',
                'address' => 'Jl. Kebangsaan No. 10',
                'slogan' => 'Murah & Ramah',
                'receipt_footer' => 'Terima kasih sudah mampir!',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.profile.name', 'Warung Berkah Simple')
            ->assertJsonPath('data.profile.receipt_footer', 'Terima kasih sudah mampir!');

        // Simpan pengaturan stok dasar (allow_negative_stock) + mode kasir sederhana
        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->putJson('/api/v2/saas/store-settings/pos', [
                'enable_fnb_mode' => false,
                'enable_multi_unit' => false,
                'recipient_mode' => 'off',
                'allow_negative_stock' => true,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.allow_negative_stock', true);

        // Simpan pajak sederhana
        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->putJson('/api/v2/saas/store-settings/tax', [
                'tax_enabled' => true,
                'tax_name' => 'PB1',
                'tax_rate' => 10,
                'tax_inclusive' => true,
                'rounding_mode' => 0,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.tax_name', 'PB1')
            ->assertJsonPath('data.tax_rate', 10);
    }

    public function test_2_payment_method_toggle_updates_pos_methods_and_prevents_disabling_last_active(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createSettingsWorkspace($sfx);

        // Nonaktifkan QRIS -> berhasil
        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->putJson("/api/v2/saas/store-settings/payment-methods/{$ws['qrisMethodId']}", [
                'is_active' => false,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.is_active', false);

        // POS hanya melihat Tunai yang aktif
        $posMethods = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->getJson('/api/v2/pos/payment-methods')
            ->assertStatus(200)
            ->json('data');
        $this->assertCount(1, $posMethods);
        $this->assertEquals('CASH', $posMethods[0]['code']);

        // Mencoba menonaktifkan metode terakhir (Tunai) -> 422
        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->putJson("/api/v2/saas/store-settings/payment-methods/{$ws['cashMethodId']}", [
                'is_active' => false,
            ])
            ->assertStatus(422);
    }

    public function test_3_switching_experience_modes_preserves_advanced_configurations(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createSettingsWorkspace($sfx);

        // Set mode ke Business dan simpan konfigurasi lanjutan
        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->putJson('/api/v2/experience/settings', ['experience_mode' => 'business'])
            ->assertStatus(200);

        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->postJson('/api/v2/saas/store-settings/profile', [
                'name' => 'Toko Lanjutan',
                'legal_name' => 'PT Maju Bersama',
                'tax_number' => '01.234.567.8-901.000',
                'email' => "maju-{$sfx}@example.test",
                'phone' => '081122334455',
            ])
            ->assertStatus(200);

        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->putJson('/api/v2/saas/store-settings/tax', [
                'tax_enabled' => true,
                'tax_name' => 'PPN',
                'tax_rate' => 11,
                'tax_inclusive' => false,
                'rounding_mode' => 500,
                'rounding_label' => 'Infaq / Donasi',
                'rounding_direction' => 'ceil',
            ])
            ->assertStatus(200);

        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->putJson('/api/v2/saas/store-settings/pos', [
                'enable_fnb_mode' => true,
                'enable_multi_unit' => true,
                'recipient_mode' => 'required',
                'allow_negative_stock' => false,
            ])
            ->assertStatus(200);

        // Pindah ke Simple lalu simpan ulang profil tanpa field legal_name/tax_number
        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->putJson('/api/v2/experience/settings', ['experience_mode' => 'simple'])
            ->assertStatus(200);

        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->postJson('/api/v2/saas/store-settings/profile', [
                'name' => 'Toko Lanjutan Simple',
                'email' => "maju-{$sfx}@example.test",
                'phone' => '081122334455',
            ])
            ->assertStatus(200);

        // Kembali ke Professional: seluruh konfigurasi lanjutan masih utuh!
        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->putJson('/api/v2/experience/settings', ['experience_mode' => 'professional'])
            ->assertStatus(200);

        $after = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->getJson('/api/v2/saas/store-settings')
            ->assertStatus(200);

        $this->assertEquals('PT Maju Bersama', $after->json('data.profile.legal_name'));
        $this->assertEquals('01.234.567.8-901.000', $after->json('data.profile.tax_number'));
        $this->assertEquals(500, (int) $after->json('data.tax_settings.rounding_mode'));
        $this->assertEquals('Infaq / Donasi', $after->json('data.tax_settings.rounding_label'));
        $this->assertEquals('ceil', $after->json('data.tax_settings.rounding_direction'));
        $this->assertTrue((bool) $after->json('data.pos_settings.enable_multi_unit'));
        $this->assertEquals('required', $after->json('data.pos_settings.recipient_mode'));
    }

    public function test_4_non_admin_and_cross_tenant_and_branch_scoped_isolation_are_enforced(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createSettingsWorkspace($sfx);
        $otherWs = $this->createSettingsWorkspace("oth-{$sfx}");

        // Cashier ditolak mengubah pengaturan meskipun mode Simple
        $cashier = User::factory()->create([
            'email' => "cashier-4a-{$sfx}@example.test",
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

        $this->actingAs($cashier, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->putJson("/api/v2/saas/store-settings/payment-methods/{$ws['qrisMethodId']}", ['is_active' => false])
            ->assertStatus(403);
        $this->actingAs($cashier, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->putJson('/api/v2/saas/store-settings/tax', [
                'tax_enabled' => false, 'tax_name' => 'PPN', 'tax_rate' => 0, 'tax_inclusive' => false, 'rounding_mode' => 0,
            ])
            ->assertStatus(403);

        // Cross-tenant payment method -> 404
        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->putJson("/api/v2/saas/store-settings/payment-methods/{$otherWs['qrisMethodId']}", ['is_active' => false])
            ->assertStatus(404);

        // Branch-scoped admin hanya melihat Cabang 1 dan ditolak menyentuh Cabang 2
        $branchAdmin = User::factory()->create([
            'email' => "badmin-4a-{$sfx}@example.test",
            'role' => 'admin',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $ws['tenantId'],
            'user_id' => $branchAdmin->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_branch_access')->insert([
            'tenant_id' => $ws['tenantId'],
            'user_id' => $branchAdmin->id,
            'branch_id' => $ws['branch1Id'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $scopedIndex = $this->actingAs($branchAdmin, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->getJson('/api/v2/saas/store-settings')
            ->assertStatus(200);
        $this->assertCount(1, $scopedIndex->json('data.branches'));
        $this->assertEquals($ws['branch1Id'], (int) $scopedIndex->json('data.branches.0.id'));

        $this->actingAs($branchAdmin, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->postJson('/api/v2/saas/store-settings/branches', ['name' => 'Cabang Ilegal'])
            ->assertStatus(403);

        $this->actingAs($branchAdmin, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->putJson("/api/v2/saas/store-settings/branches/{$ws['branch2Id']}", ['name' => 'Cabang 2 Dibajak'])
            ->assertStatus(403);

        $this->actingAs($branchAdmin, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->putJson("/api/v2/saas/store-settings/branches/{$ws['branch1Id']}", ['name' => 'Cabang 1 Sah'])
            ->assertStatus(200);
    }
}
