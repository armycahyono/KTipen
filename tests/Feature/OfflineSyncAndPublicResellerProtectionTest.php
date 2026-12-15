<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use App\Modules\SaaS\Domain\Models\Feature;
use App\Modules\SaaS\Domain\Models\PlanFeature;
use App\Modules\SaaS\Domain\Models\SubscriptionPlan;
use App\Modules\SaaS\Domain\Models\TenantEntitlementOverride;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OfflineSyncAndPublicResellerProtectionTest extends TestCase
{
    use DatabaseTransactions;

    private function createTenantWithPosFixture(string $planCode, ?int $customPlanId = null): array
    {
        $sfx = Str::lower(Str::random(8));
        $owner = User::create([
            'name' => 'Owner ' . $sfx,
            'email' => 'owner-' . $sfx . '@example.test',
            'phone' => '0812' . random_int(10000000, 99999999),
            'role' => 'owner',
            'status' => 'active',
            'password' => Hash::make('secret123'),
        ]);

        $tenantId = (int) DB::table('tenants')->insertGetId([
            'name' => 'Toko ' . $sfx,
            'slug' => 'toko-' . $sfx,
            'business_code' => 'BC' . strtoupper($sfx),
            'email' => 'toko-' . $sfx . '@example.test',
            'phone' => '081200000000',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
            'owner_user_id' => $owner->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $planId = $customPlanId ?? (int) SubscriptionPlan::where('code', $planCode)->firstOrFail()->id;

        DB::table('tenant_subscriptions')->insert([
            'tenant_id' => $tenantId,
            'subscription_plan_id' => $planId,
            'billing_cycle' => 'monthly',
            'status' => 'active',
            'start_date' => now()->subDay(),
            'end_date' => now()->addDays(29),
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

        $branchId = (int) DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'BR-' . strtoupper($sfx),
            'name' => 'Cabang Utama',
            'branch_type' => 'store',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $warehouseId = (int) DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'warehouse_code' => 'WH-' . strtoupper($sfx),
            'name' => 'Gudang Utama',
            'warehouse_type' => 'storage',
            'is_default' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('branch_warehouse')->insert([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'warehouse_id' => $warehouseId,
            'is_default' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('pos_terminals')->insert([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'terminal_code' => 'TERM-' . strtoupper($sfx),
            'terminal_name' => 'Kasir 1',
            'device_identifier' => 'DEV-' . strtoupper($sfx),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cashMethodId = (int) DB::table('payment_methods')->insertGetId([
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

        $catId = (int) DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Umum',
            'slug' => 'umum-' . $sfx,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $unitId = (int) DB::table('units')->insertGetId([
            'tenant_id' => $tenantId,
            'unit_name' => 'PCS',
            'unit_symbol' => 'PCS',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $product = Product::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'product_category_id' => $catId,
            'product_code' => 'PRD-' . strtoupper($sfx),
            'product_name' => 'Produk Offline Test',
            'slug' => 'prd-' . $sfx,
            'product_type' => 'goods',
            'is_active' => true,
        ]);

        $variant = ProductVariant::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'product_id' => $product->id,
            'variant_name' => 'Default',
            'sku' => 'SKU-' . strtoupper($sfx),
            'base_unit_id' => $unitId,
            'cost_price' => 5000,
            'selling_price' => 10000,
            'is_default' => true,
            'is_active' => true,
        ]);

        DB::table('inventory_balances')->insert([
            'tenant_id' => $tenantId,
            'warehouse_id' => $warehouseId,
            'product_variant_id' => $variant->id,
            'on_hand_qty' => 100,
            'reserved_qty' => 0,
            'available_qty' => 100,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'tenantId' => $tenantId,
            'slug' => 'toko-' . $sfx,
            'owner' => $owner,
            'branchId' => $branchId,
            'warehouseId' => $warehouseId,
            'cashMethodId' => $cashMethodId,
            'variantId' => $variant->id,
        ];
    }

    public function test_pos_offline_sync_enforces_entitlement_on_v1_and_v2_without_partial_data(): void
    {
        // 1. Tenant dengan entitlement (STARTER memiliki pos.offline_sync) dapat melakukan sinkronisasi
        $entitled = $this->createTenantWithPosFixture('STARTER');
        $saleUuidOk = (string) Str::uuid();
        $batchPayloadOk = [
            'batch_id' => (string) Str::uuid(),
            'transactions' => [[
                'offline_sale_uuid' => $saleUuidOk,
                'branch_id' => $entitled['branchId'],
                'warehouse_id' => $entitled['warehouseId'],
                'items' => [[
                    'product_variant_id' => $entitled['variantId'],
                    'quantity' => 2,
                    'unit_price' => 10000,
                ]],
                'payments' => [[
                    'payment_method_id' => $entitled['cashMethodId'],
                    'tender_amount' => 20000,
                ]],
            ]],
        ];

        Sanctum::actingAs($entitled['owner']);
        $this->withHeaders([
            'X-Tenant-ID' => (string) $entitled['tenantId'],
            'X-Branch-ID' => (string) $entitled['branchId'],
        ])->postJson('/api/v2/pos/sync/batch', $batchPayloadOk)
            ->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.processed_count', 1);

        // 2. Tenant tanpa entitlement pos.offline_sync (paket custom tanpa pos.offline_sync) ditolak di v1 & v2
        $noOfflinePlan = SubscriptionPlan::create([
            'code' => 'NO_OFFLINE_' . strtoupper(Str::random(5)),
            'name' => 'Paket Tanpa Offline',
            'description' => 'Plan test tanpa pos.offline_sync',
            'price_monthly' => 100000,
            'price_yearly' => 1000000,
            'is_active' => true,
        ]);
        $coreCheckoutFeature = Feature::where('feature_key', 'pos.cashier_checkout')->firstOrFail();
        PlanFeature::create([
            'subscription_plan_id' => $noOfflinePlan->id,
            'feature_id' => $coreCheckoutFeature->id,
            'is_enabled' => true,
        ]);

        $unentitled = $this->createTenantWithPosFixture('STARTER', $noOfflinePlan->id);
        $blockedPayload = [
            'batch_id' => (string) Str::uuid(),
            'transactions' => [[
                'offline_sale_uuid' => (string) Str::uuid(),
                'branch_id' => $unentitled['branchId'],
                'warehouse_id' => $unentitled['warehouseId'],
                'items' => [[
                    'product_variant_id' => $unentitled['variantId'],
                    'quantity' => 1,
                    'unit_price' => 10000,
                ]],
                'payments' => [[
                    'payment_method_id' => $unentitled['cashMethodId'],
                    'tender_amount' => 10000,
                ]],
            ]],
        ];

        Sanctum::actingAs($unentitled['owner']);
        $this->withHeaders([
            'X-Tenant-ID' => (string) $unentitled['tenantId'],
            'X-Branch-ID' => (string) $unentitled['branchId'],
        ])->postJson('/api/v2/pos/sync/batch', $blockedPayload)
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'FEATURE_NOT_AVAILABLE');

        $this->withHeaders([
            'X-Tenant-ID' => (string) $unentitled['tenantId'],
            'X-Branch-ID' => (string) $unentitled['branchId'],
        ])->postJson('/api/v1/pos/sync/batch', $blockedPayload)
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'FEATURE_NOT_AVAILABLE');

        $this->assertSame(0, DB::table('offline_sync_batches')->where('tenant_id', $unentitled['tenantId'])->count());
        $this->assertSame(0, DB::table('offline_sync_items')->where('tenant_id', $unentitled['tenantId'])->count());
        $this->assertSame(0, DB::table('sales')->where('tenant_id', $unentitled['tenantId'])->count());

        // 3. Tenant dengan feature_revoke ditolak di v1 & v2, tanpa transaksi parsial, lalu bisa retry saat revoke dicabut
        $offlineFeature = Feature::where('feature_key', 'pos.offline_sync')->firstOrFail();
        $revoke = TenantEntitlementOverride::create([
            'tenant_id' => $entitled['tenantId'],
            'override_type' => 'feature_revoke',
            'target_key' => 'pos.offline_sync',
            'feature_id' => $offlineFeature->id,
            'reason' => 'Uji revoke offline sync',
            'is_active' => true,
        ]);

        $retryUuid = (string) Str::uuid();
        $retryBatch = [
            'batch_id' => (string) Str::uuid(),
            'transactions' => [[
                'offline_sale_uuid' => $retryUuid,
                'branch_id' => $entitled['branchId'],
                'warehouse_id' => $entitled['warehouseId'],
                'items' => [[
                    'product_variant_id' => $entitled['variantId'],
                    'quantity' => 1,
                    'unit_price' => 10000,
                ]],
                'payments' => [[
                    'payment_method_id' => $entitled['cashMethodId'],
                    'tender_amount' => 10000,
                ]],
            ]],
        ];

        Sanctum::actingAs($entitled['owner']);
        $this->withHeaders([
            'X-Tenant-ID' => (string) $entitled['tenantId'],
            'X-Branch-ID' => (string) $entitled['branchId'],
        ])->postJson('/api/v2/pos/sync/batch', $retryBatch)
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'FEATURE_NOT_AVAILABLE');

        $this->withHeaders([
            'X-Tenant-ID' => (string) $entitled['tenantId'],
            'X-Branch-ID' => (string) $entitled['branchId'],
        ])->postJson('/api/v1/pos/sync/batch', $retryBatch)
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'FEATURE_NOT_AVAILABLE');

        $this->assertDatabaseMissing('sales', [
            'tenant_id' => $entitled['tenantId'],
            'offline_sale_uuid' => $retryUuid,
        ]);

        // Cabut revoke -> batch lokal yang sama masih dapat disinkronkan tanpa kehilangan data
        $revoke->update(['is_active' => false]);

        $this->withHeaders([
            'X-Tenant-ID' => (string) $entitled['tenantId'],
            'X-Branch-ID' => (string) $entitled['branchId'],
        ])->postJson('/api/v2/pos/sync/batch', $retryBatch)
            ->assertStatus(200)
            ->assertJsonPath('data.processed_count', 1);

        $this->assertDatabaseHas('sales', [
            'tenant_id' => $entitled['tenantId'],
            'offline_sale_uuid' => $retryUuid,
        ]);
    }

    public function test_public_reseller_registration_enforces_entitlement_and_preserves_existing_resellers(): void
    {
        Storage::fake('local');

        $biz = $this->createTenantWithPosFixture('BUSINESS');
        $starter = $this->createTenantWithPosFixture('STARTER');

        // 1. Tenant dengan entitlement (BUSINESS) dapat membuka halaman & mengirim pengajuan
        $this->getJson("/api/v2/crm/public/reseller-register/{$biz['slug']}")
            ->assertStatus(200)
            ->assertJsonPath('data.slug', $biz['slug']);

        $submitBiz = $this->post("/api/v2/crm/public/reseller-register/{$biz['slug']}", [
            'name' => 'Reseller Sah',
            'business_name' => 'Toko Reseller Sah',
            'phone' => '081277788899',
            'email' => 'reseller.sah@example.test',
            'identity_number' => '3273011234560099',
            'address' => 'Jl. Merdeka No. 1',
            'province' => 'Jawa Barat',
            'city' => 'Bandung',
            'district' => 'Coblong',
            'id_card_photo' => UploadedFile::fake()->image('ktp.jpg'),
            'selfie_photo' => UploadedFile::fake()->image('selfie.jpg'),
        ], ['Accept' => 'application/json']);

        $submitBiz->assertStatus(201)
            ->assertJsonPath('data.verification_status', 'pending');

        $resellerId = (int) DB::table('customers')
            ->where('tenant_id', $biz['tenantId'])
            ->where('identity_number', '3273011234560099')
            ->value('id');
        Sanctum::actingAs($biz['owner']);
        $this->withHeader('X-Tenant-ID', (string) $biz['tenantId'])
            ->postJson("/api/v2/crm/customers/{$resellerId}/approve-reseller", [
                'credit_limit' => 2500000,
                'payment_term_days' => 14,
            ])
            ->assertStatus(200);

        // 2. Tenant tanpa entitlement (STARTER) ditolak 404 tanpa membocorkan info paket/billing
        $starterInfo = $this->getJson("/api/v2/crm/public/reseller-register/{$starter['slug']}");
        $starterInfo->assertStatus(404)
            ->assertJsonPath('error_code', 'ERR_RESELLER_REGISTRATION_UNAVAILABLE');
        $this->assertStringNotContainsString('STARTER', $starterInfo->getContent());
        $this->assertStringNotContainsString('subscription', strtolower($starterInfo->getContent()));

        // 3. Slug tenant tanpa entitlement tidak bisa dibypass dengan menyisipkan tenant_id tenant lain
        $this->post("/api/v2/crm/public/reseller-register/{$starter['slug']}", [
            'tenant_id' => $biz['tenantId'],
            'name' => 'Reseller Bypass',
            'business_name' => 'Toko Bypass',
            'phone' => '081266655544',
            'identity_number' => '3273011234560088',
            'address' => 'Jl. Coba No. 2',
            'province' => 'Jawa Barat',
            'city' => 'Bandung',
            'district' => 'Coblong',
            'id_card_photo' => UploadedFile::fake()->image('ktp2.jpg'),
            'selfie_photo' => UploadedFile::fake()->image('selfie2.jpg'),
        ], [
            'Accept' => 'application/json',
            'X-Tenant-ID' => (string) $biz['tenantId'],
        ])->assertStatus(404)
            ->assertJsonPath('error_code', 'ERR_RESELLER_REGISTRATION_UNAVAILABLE');

        // 4. feature_revoke menonaktifkan pendaftaran publik, tetapi data reseller lama tetap dapat diakses admin
        $resellerFeature = Feature::where('feature_key', 'crm.reseller_management')->firstOrFail();
        $revoke = TenantEntitlementOverride::create([
            'tenant_id' => $biz['tenantId'],
            'override_type' => 'feature_revoke',
            'target_key' => 'crm.reseller_management',
            'feature_id' => $resellerFeature->id,
            'reason' => 'Nonaktifkan sementara portal reseller',
            'is_active' => true,
        ]);

        $this->getJson("/api/v2/crm/public/reseller-register/{$biz['slug']}")
            ->assertStatus(404)
            ->assertJsonPath('error_code', 'ERR_RESELLER_REGISTRATION_UNAVAILABLE');

        $this->post("/api/v2/crm/public/reseller-register/{$biz['slug']}", [
            'name' => 'Reseller Saat Revoke',
            'business_name' => 'Toko Saat Revoke',
            'phone' => '081255544433',
            'identity_number' => '3273011234560077',
            'address' => 'Jl. Revoke No. 3',
            'province' => 'Jawa Barat',
            'city' => 'Bandung',
            'district' => 'Coblong',
            'id_card_photo' => UploadedFile::fake()->image('ktp3.jpg'),
            'selfie_photo' => UploadedFile::fake()->image('selfie3.jpg'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(404)
            ->assertJsonPath('error_code', 'ERR_RESELLER_REGISTRATION_UNAVAILABLE');

        // Data reseller lama tetap tersedia untuk admin tenant
        Sanctum::actingAs($biz['owner']);
        $this->withHeader('X-Tenant-ID', (string) $biz['tenantId'])
            ->getJson('/api/v2/crm/customers')
            ->assertStatus(200)
            ->assertJsonFragment(['business_name' => 'Toko Reseller Sah']);

        // 5. Aktivasi kembali entitlement memulihkan pendaftaran publik
        $revoke->update(['is_active' => false]);

        $this->getJson("/api/v2/crm/public/reseller-register/{$biz['slug']}")
            ->assertStatus(200)
            ->assertJsonPath('data.slug', $biz['slug']);

        $this->post("/api/v2/crm/public/reseller-register/{$biz['slug']}", [
            'name' => 'Reseller Pulih',
            'business_name' => 'Toko Pulih Jaya',
            'phone' => '081244433322',
            'identity_number' => '3273011234560066',
            'address' => 'Jl. Pulih No. 4',
            'province' => 'Jawa Barat',
            'city' => 'Bandung',
            'district' => 'Coblong',
            'id_card_photo' => UploadedFile::fake()->image('ktp4.jpg'),
            'selfie_photo' => UploadedFile::fake()->image('selfie4.jpg'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(201)
            ->assertJsonPath('data.business_name', 'Toko Pulih Jaya');
    }
}
