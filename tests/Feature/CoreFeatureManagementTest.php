<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use App\Modules\SaaS\Domain\Models\AddonProduct;
use App\Modules\SaaS\Domain\Models\CoreFeatureConfiguration;
use App\Modules\SaaS\Domain\Models\Feature;
use App\Modules\SaaS\Domain\Models\SubscriptionPlan;
use App\Modules\SaaS\Domain\Models\TenantEntitlementOverride;
use Database\Seeders\FeatureCatalogSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CoreFeatureManagementTest extends TestCase
{
    use DatabaseTransactions;

    private TenantEntitlementService $entitlementService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->entitlementService = app(TenantEntitlementService::class);
    }

    private function createUserWithRole(string $role): User
    {
        return User::create([
            'name' => ucfirst($role) . ' Tester',
            'email' => $role . '-' . Str::lower(Str::random(8)) . '@example.test',
            'phone' => '081200001111',
            'password' => Hash::make('password123'),
            'role' => $role,
            'status' => 'active',
        ]);
    }

    private function createTenantWithOptionalPlan(?SubscriptionPlan $plan = null): int
    {
        $now = now();
        $tenantId = DB::table('tenants')->insertGetId([
            'name' => 'Toko Test ' . Str::random(6),
            'slug' => 'toko-test-' . Str::lower(Str::random(8)),
            'business_code' => 'BIZ-' . Str::upper(Str::random(6)),
            'email' => 'toko-' . Str::lower(Str::random(6)) . '@example.test',
            'phone' => '081200001111',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if ($plan) {
            DB::table('tenant_subscriptions')->insert([
                'tenant_id' => $tenantId,
                'subscription_plan_id' => $plan->id,
                'billing_cycle' => 'monthly',
                'status' => 'active',
                'start_date' => $now->copy()->subDays(2),
                'end_date' => $now->copy()->addDays(28),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        return $tenantId;
    }

    public function test_1_and_2_active_core_feature_available_for_free_tenant_and_removed_when_disabled(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');
        Sanctum::actingAs($superAdmin);

        $freeTenantId = $this->createTenantWithOptionalPlan(null);
        $feature = Feature::where('feature_key', 'pos.receipt_basic')->firstOrFail();

        // 1. Core Feature aktif harus tersedia bagi tenant Free
        $this->assertTrue($this->entitlementService->hasFeature($freeTenantId, 'pos.receipt_basic'));

        // 2. Nonaktifkan Core Feature via API -> hilang dari akses tenant Free
        $this->postJson("/api/v2/platform/commercial/core-features/{$feature->id}/disable", [
            'reason' => 'Uji nonaktifkan fasilitas dasar untuk tenant Free',
        ])->assertStatus(200);

        $this->assertFalse($this->entitlementService->hasFeature($freeTenantId, 'pos.receipt_basic'));

        // Aktifkan kembali -> tersedia lagi
        $this->postJson("/api/v2/platform/commercial/core-features/{$feature->id}/enable", [
            'reason' => 'Kembalikan akses struk standar SalamPOS',
        ])->assertStatus(200);

        $this->assertTrue($this->entitlementService->hasFeature($freeTenantId, 'pos.receipt_basic'));
    }

    public function test_3_paid_tenant_keeps_access_from_plan_when_core_feature_is_disabled(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');
        Sanctum::actingAs($superAdmin);

        $feature = Feature::where('feature_key', 'catalog.variants_barcode')->firstOrFail();
        $plan = SubscriptionPlan::where('code', 'BUSINESS')->firstOrFail();

        // Pastikan fitur termasuk dalam paket PRO
        DB::table('plan_features')->updateOrInsert(
            ['subscription_plan_id' => $plan->id, 'feature_id' => $feature->id],
            ['is_enabled' => true, 'created_at' => now(), 'updated_at' => now()]
        );

        $paidTenantId = $this->createTenantWithOptionalPlan($plan);

        $this->postJson("/api/v2/platform/commercial/core-features/{$feature->id}/disable", [
            'reason' => 'Pindahkan fitur varian & barcode ke paket berbayar',
        ])->assertStatus(200);

        $this->assertTrue($this->entitlementService->hasFeature($paidTenantId, 'catalog.variants_barcode'));
    }

    public function test_4_tenant_with_addon_keeps_access_when_core_feature_is_disabled(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');
        Sanctum::actingAs($superAdmin);

        $feature = Feature::where('feature_key', 'reporting.sales_summary')->firstOrFail();
        $addon = AddonProduct::create([
            'addon_code' => 'TEST-ADDON-' . Str::upper(Str::random(5)),
            'name' => 'Test Addon Reporting',
            'addon_type' => 'functional',
            'price_monthly' => 50000,
            'price_yearly' => 500000,
            'is_active' => true,
            'is_sellable' => true,
        ]);

        DB::table('addon_entitlements')->insert([
            'addon_product_id' => $addon->id,
            'entitlement_type' => 'feature',
            'entitlement_key' => $feature->feature_key,
            'feature_id' => $feature->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $tenantId = $this->createTenantWithOptionalPlan(null);
        DB::table('tenant_addons')->insert([
            'tenant_id' => $tenantId,
            'addon_product_id' => $addon->id,
            'status' => 'active',
            'quantity' => 1,
            'starts_at' => now()->subDay(),
            'expires_at' => now()->addDays(30),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson("/api/v2/platform/commercial/core-features/{$feature->id}/disable", [
            'reason' => 'Uji akses via add-on aktif',
        ])->assertStatus(200);

        $this->assertTrue($this->entitlementService->hasFeature($tenantId, 'reporting.sales_summary'));
    }

    public function test_5_and_6_tenant_grant_and_revoke_overrides_work_with_priority_rules(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');
        $tenantId = $this->createTenantWithOptionalPlan(null);

        // 5. Tenant Grant bekerja pada fitur non-core
        $planFeature = Feature::where('feature_key', 'pos.receipt_customization')->firstOrFail();
        TenantEntitlementOverride::create([
            'tenant_id' => $tenantId,
            'override_type' => TenantEntitlementOverride::TYPE_FEATURE_GRANT,
            'target_key' => $planFeature->feature_key,
            'feature_id' => $planFeature->id,
            'reason' => 'Grant uji coba kustomisasi struk',
            'is_active' => true,
            'created_by' => $superAdmin->id,
        ]);
        $this->assertTrue($this->entitlementService->hasFeature($tenantId, 'pos.receipt_customization'));

        // 6. Tenant Revoke menolak akses meskipun Core Feature aktif
        $coreFeature = Feature::where('feature_key', 'pos.sales_history')->firstOrFail();
        $this->assertTrue($this->entitlementService->hasFeature($tenantId, 'pos.sales_history'));

        TenantEntitlementOverride::create([
            'tenant_id' => $tenantId,
            'override_type' => TenantEntitlementOverride::TYPE_FEATURE_REVOKE,
            'target_key' => $coreFeature->feature_key,
            'feature_id' => $coreFeature->id,
            'reason' => 'Cabut akses riwayat penjualan sementara',
            'is_active' => true,
            'created_by' => $superAdmin->id,
        ]);

        $this->assertFalse($this->entitlementService->hasFeature($tenantId, 'pos.sales_history'));
    }

    public function test_7_future_and_inactive_features_cannot_be_enabled_as_core(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');
        Sanctum::actingAs($superAdmin);

        $futureFeature = Feature::where('feature_type', 'future')->firstOrFail();
        $this->postJson("/api/v2/platform/commercial/core-features/{$futureFeature->id}/enable", [
            'reason' => 'Coba aktifkan fitur future',
        ])->assertStatus(422);

        $inactiveFeature = Feature::where('feature_type', 'plan')->firstOrFail();
        $inactiveFeature->update(['is_active' => false]);

        $this->postJson("/api/v2/platform/commercial/core-features/{$inactiveFeature->id}/enable", [
            'reason' => 'Coba aktifkan fitur nonaktif',
        ])->assertStatus(422);
    }

    public function test_8_core_feature_changes_preserve_historical_data_and_record_audit_history(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');
        Sanctum::actingAs($superAdmin);

        $subsBefore = DB::table('tenant_subscriptions')->count();
        $invoicesBefore = DB::table('saas_invoices')->count();

        $feature = Feature::where('feature_key', 'catalog.products')->firstOrFail();
        $this->postJson("/api/v2/platform/commercial/core-features/{$feature->id}/disable", [
            'reason' => 'Audit perubahan status core feature',
        ])->assertStatus(200);

        $this->assertSame($subsBefore, DB::table('tenant_subscriptions')->count());
        $this->assertSame($invoicesBefore, DB::table('saas_invoices')->count());

        $historyRes = $this->getJson('/api/v2/platform/commercial/core-features/history')->assertStatus(200);
        $firstLog = $historyRes->json('data.0');
        $this->assertSame('catalog.products', $firstLog['feature_key']);
        $this->assertFalse((bool) $firstLog['new_is_enabled']);
        $this->assertSame('Audit perubahan status core feature', $firstLog['reason']);
    }

    public function test_9_seeder_does_not_overwrite_admin_managed_core_feature_configuration(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');
        Sanctum::actingAs($superAdmin);

        $feature = Feature::where('feature_key', 'pos.sales_history')->firstOrFail();

        $this->postJson("/api/v2/platform/commercial/core-features/{$feature->id}/disable", [
            'reason' => 'Dinonaktifkan oleh admin sebelum seeder jalan',
        ])->assertStatus(200);

        (new FeatureCatalogSeeder())->run();

        $config = CoreFeatureConfiguration::where('feature_id', $feature->id)->firstOrFail();
        $this->assertFalse((bool) $config->is_enabled);
        $this->assertSame('Dinonaktifkan oleh admin sebelum seeder jalan', $config->reason);
    }

    public function test_10_only_super_admin_can_modify_core_features_while_other_platform_roles_can_read(): void
    {
        $feature = Feature::where('feature_key', 'pos.cashier_checkout')->firstOrFail();

        // Platform Support boleh membaca (read-only), tapi ditolak 403 saat mengubah
        $support = $this->createUserWithRole('platform_support');
        Sanctum::actingAs($support);
        $this->getJson('/api/v2/platform/commercial/core-features')
            ->assertStatus(200)
            ->assertJsonPath('data.can_manage', false);

        $this->postJson("/api/v2/platform/commercial/core-features/{$feature->id}/disable", [
            'reason' => 'Support mencoba ubah core',
        ])->assertStatus(403);

        // Tenant admin ditolak 403 untuk read maupun write
        $tenantAdmin = $this->createUserWithRole('admin');
        Sanctum::actingAs($tenantAdmin);
        $this->getJson('/api/v2/platform/commercial/core-features')->assertStatus(403);
        $this->postJson("/api/v2/platform/commercial/core-features/{$feature->id}/disable", [
            'reason' => 'Tenant mencoba ubah core',
        ])->assertStatus(403);
    }

    public function test_11_crm_customers_is_not_core_for_free_tenant_while_walkin_pos_and_paid_crm_work(): void
    {
        $freeTenantId = $this->createTenantWithOptionalPlan(null);
        $paidPlan = SubscriptionPlan::where('code', 'STARTER')->firstOrFail();
        $paidTenantId = $this->createTenantWithOptionalPlan($paidPlan);

        // Tenant Free tidak punya crm.customers, tetapi tetap punya pos.cashier_checkout (Pelanggan Umum)
        $this->assertFalse($this->entitlementService->hasFeature($freeTenantId, 'crm.customers'));
        $this->assertTrue($this->entitlementService->hasFeature($freeTenantId, 'pos.cashier_checkout'));

        // Tenant berbayar (STARTER) tetap memiliki akses crm.customers
        $this->assertTrue($this->entitlementService->hasFeature($paidTenantId, 'crm.customers'));

        $freeAdmin = $this->createUserWithRole('admin');
        DB::table('tenant_users')->insert([
            'tenant_id' => $freeTenantId,
            'user_id' => $freeAdmin->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($freeAdmin);
        $this->getJson('/api/v2/crm/customers')->assertStatus(403);
    }

    public function test_12_split_features_enforce_store_logo_receipt_customization_and_audit_trail(): void
    {
        Storage::fake('public');
        $freeTenantId = $this->createTenantWithOptionalPlan(null);
        $freeAdmin = $this->createUserWithRole('admin');
        DB::table('tenant_users')->insert([
            'tenant_id' => $freeTenantId,
            'user_id' => $freeAdmin->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($freeAdmin);

        // 1. audit.tenant_activity ditolak 403 bagi tenant Free
        $this->getJson('/api/v2/saas/audit-trail')->assertStatus(403);

        // 2. store.logo ditolak 403 saat upload logo
        $this->post('/api/v2/saas/store-settings/profile', [
            'name' => 'Toko Free',
            'email' => 'free@example.test',
            'phone' => '081200001111',
            'logo' => UploadedFile::fake()->image('logo.png', 100, 100),
        ], ['Accept' => 'application/json'])->assertStatus(403);

        // 3. pos.receipt_customization ditolak 403 saat mengisi receipt_footer
        $this->postJson('/api/v2/saas/store-settings/profile', [
            'name' => 'Toko Free',
            'email' => 'free@example.test',
            'phone' => '081200001111',
            'receipt_footer' => 'Promo Khusus Member',
        ])->assertStatus(403);

        // 4. Update profil dasar tanpa logo & receipt_footer tetap diizinkan (200)
        $this->postJson('/api/v2/saas/store-settings/profile', [
            'name' => 'Toko Free Updated',
            'email' => 'free@example.test',
            'phone' => '081200001111',
        ])->assertStatus(200);
    }

    public function test_13_downgraded_tenant_preserves_saved_logo_and_footer_but_blocks_paid_output(): void
    {
        Storage::fake('public');
        $proPlan = SubscriptionPlan::where('code', 'BUSINESS')->firstOrFail();
        $tenantId = $this->createTenantWithOptionalPlan($proPlan);
        $admin = $this->createUserWithRole('admin');
        DB::table('tenant_users')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $admin->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Simpan logo dan custom receipt_footer saat masih berlangganan PRO
        $logoPath = UploadedFile::fake()->image('brand.png', 100, 100)->store("tenants/{$tenantId}/branding", 'public');
        DB::table('tenants')->where('id', $tenantId)->update(['logo' => $logoPath]);
        DB::table('tenant_settings')->insert([
            'tenant_id' => $tenantId,
            'setting_key' => 'store_operational_settings',
            'setting_value' => json_encode(['slogan' => 'Toko Maju', 'receipt_footer' => 'Diskon 10% Member VIP']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Simulasikan downgrade ke tanpa paket berbayar (hapus langganan aktif)
        DB::table('tenant_subscriptions')->where('tenant_id', $tenantId)->delete();

        // Data historis tetap tersimpan di DB (tidak dihapus)
        $this->assertSame($logoPath, DB::table('tenants')->where('id', $tenantId)->value('logo'));

        Sanctum::actingAs($admin);
        $settingsRes = $this->getJson('/api/v2/saas/store-settings')->assertStatus(200);
        $this->assertNull($settingsRes->json('data.profile.logo'));
        $this->assertSame('', $settingsRes->json('data.profile.receipt_footer'));
        $this->assertNotNull($settingsRes->json('data.profile.stored_logo_url'));
        $this->assertSame('Diskon 10% Member VIP', $settingsRes->json('data.profile.stored_receipt_footer'));

        // Endpoint langsung showLogo ditolak 403 setelah downgrade
        $this->get("/api/v2/saas/store-logo/{$tenantId}")->assertStatus(403);
    }

    public function test_14_receipt_snapshot_preserves_historical_receipt_after_downgrade_while_new_sales_use_standard(): void
    {
        $proPlan = SubscriptionPlan::where('code', 'BUSINESS')->firstOrFail();
        $tenantId = 1;
        $origSub = DB::table('tenant_subscriptions')->where('tenant_id', $tenantId)->orderByDesc('id')->first();

        // Pastikan tenant 1 sementara di paket PRO (punya pos.receipt_customization & store.logo)
        DB::table('tenant_subscriptions')->where('tenant_id', $tenantId)->update([
            'subscription_plan_id' => $proPlan->id,
            'status' => 'active',
        ]);

        DB::table('tenant_settings')->updateOrInsert(
            ['tenant_id' => $tenantId, 'setting_key' => 'store_operational_settings'],
            ['setting_value' => json_encode(['slogan' => 'Slogan PRO', 'receipt_footer' => 'Diskon Member VIP 2026']), 'updated_at' => now()]
        );

        $user = User::where('email', 'admin@salampos.id')->firstOrFail();
        $variant = DB::table('product_variants')->where('tenant_id', $tenantId)->first();
        $paymentMethod = DB::table('payment_methods')->where('tenant_id', $tenantId)->first();
        $balance = $variant
            ? DB::table('inventory_balances')->where('tenant_id', $tenantId)->where('product_variant_id', $variant->id)->where('available_qty', '>=', 2)->first()
            : null;

        if (!$variant || !$paymentMethod || !$balance) {
            $this->markTestSkipped('Data demo varian/stok tidak mencukupi untuk uji checkout snapshot.');
        }

        Sanctum::actingAs($user);
        $price = (float) ($variant->selling_price ?? 10000);

        // 1. Checkout saat berlangganan PRO -> snapshot menangkap footer kustom
        $res1 = $this->postJson('/api/v2/pos/checkout', [
            'branch_id' => 1,
            'warehouse_id' => (int) $balance->warehouse_id,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => $price]],
            'payments' => [['payment_method_id' => $paymentMethod->id, 'tender_amount' => $price]],
        ])->assertStatus(201);

        $sale1Id = (int) $res1->json('data.id');
        $sale1 = \App\Modules\Sales\Domain\Models\Sale::withoutGlobalScopes()->findOrFail($sale1Id);
        $this->assertIsArray($sale1->receipt_snapshot);
        $this->assertSame('Diskon Member VIP 2026', $sale1->receipt_snapshot['receipt_footer']);
        $this->assertSame('custom', $sale1->receipt_snapshot['template_type']);

        // 2. Downgrade tenant (hapus langganan berbayar)
        DB::table('tenant_subscriptions')->where('tenant_id', $tenantId)->delete();

        // 3. Struk historis tetap memakai footer snapshot saat transaksi dibuat
        $waService = app(\App\Modules\Sales\Application\Services\WhatsAppService::class);
        $historicalText = $waService->formatReceiptText($sale1->load(['items', 'customer', 'user', 'paymentAllocations.payment.paymentMethod']));
        $this->assertStringContainsString('Diskon Member VIP 2026', $historicalText);

        // 4. Transaksi baru setelah downgrade menggunakan template standar SalamPOS (tanpa footer berbayar)
        $res2 = $this->postJson('/api/v2/pos/checkout', [
            'branch_id' => 1,
            'warehouse_id' => (int) $balance->warehouse_id,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => $price]],
            'payments' => [['payment_method_id' => $paymentMethod->id, 'tender_amount' => $price]],
        ])->assertStatus(201);

        $sale2 = \App\Modules\Sales\Domain\Models\Sale::withoutGlobalScopes()->findOrFail((int) $res2->json('data.id'));
        $this->assertSame('salampos_standard', $sale2->receipt_snapshot['template_type']);
        $this->assertSame('Terima kasih telah berbelanja!', $sale2->receipt_snapshot['receipt_footer']);
        $this->assertNull($sale2->receipt_snapshot['logo_path']);

        // 5. Transaksi lama tanpa snapshot (null) tetap aman tanpa backfill paksa
        $sale1->receipt_snapshot = null;
        $legacyText = $waService->formatReceiptText($sale1);
        $this->assertStringNotContainsString('Diskon Member VIP 2026', $legacyText);
        $this->assertStringContainsString('Terima kasih telah berbelanja!', $legacyText);
    }
}
