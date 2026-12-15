<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StorefrontPaymentExperienceTest extends TestCase
{
    use DatabaseTransactions;

    private function seedStorefrontTenant(string $suffix): array
    {
        $owner = User::factory()->create([
            'email' => "owner-5b-{$suffix}@salampos.test",
            'role' => 'owner',
            'status' => 'active',
        ]);

        $cashier = User::factory()->create([
            'email' => "cashier-5b-{$suffix}@salampos.test",
            'role' => 'cashier',
            'status' => 'active',
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko 5B {$suffix}",
            'slug' => "toko-5b-{$suffix}",
            'email' => "5b-{$suffix}@salampos.test",
            'phone' => '081233334444',
            'business_code' => 'SLM-5B-' . strtoupper($suffix),
            'owner_user_id' => $owner->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('tenant_users')->insert([
            ['tenant_id' => $tenantId, 'user_id' => $owner->id, 'membership_status' => 'active', 'joined_at' => now(), 'created_at' => now(), 'updated_at' => now()],
            ['tenant_id' => $tenantId, 'user_id' => $cashier->id, 'membership_status' => 'active', 'joined_at' => now(), 'created_at' => now(), 'updated_at' => now()],
        ]);

        $branchId = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => "BR-{$suffix}",
            'name' => "Cabang {$suffix}",
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $warehouseId = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'warehouse_code' => "WH-{$suffix}",
            'name' => "Gudang {$suffix}",
            'is_default' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $unitId = DB::table('units')->insertGetId([
            'tenant_id' => $tenantId,
            'unit_name' => 'Pcs',
            'unit_symbol' => 'Pcs',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (['omnichannel.online_store', 'omnichannel.order_queue', 'store.templates'] as $fk) {
            $fid = DB::table('features')->where('feature_key', $fk)->value('id');
            if ($fid) {
                DB::table('tenant_entitlement_overrides')->updateOrInsert(
                    ['tenant_id' => $tenantId, 'feature_id' => $fid, 'target_key' => $fk],
                    ['override_type' => 'feature_grant', 'reason' => 'Test 5B', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]
                );
            }
        }

        DB::table('tenant_settings')->updateOrInsert(
            ['tenant_id' => $tenantId, 'setting_key' => 'omnichannel_settings'],
            ['setting_value' => json_encode([
                'default_branch_id' => $branchId,
                'default_warehouse_id' => $warehouseId,
                'cashier_handler_mode' => 'all_cashiers',
                'designated_user_ids' => [],
                'pickup_in_store_enabled' => true,
                'delivery_enabled' => true,
                'min_order_amount' => 0,
                'reservation_ttl_minutes' => 30,
                'bank_transfer_enabled' => true,
                'bank_accounts' => [
                    ['bank_name' => 'BCA', 'account_number' => '1234567890', 'account_holder' => 'PT Salam Jaya'],
                ],
                'bank_transfer_note' => 'Cantumkan nomor pesanan di berita transfer.',
                'qris_enabled' => true,
                'qris_image_url' => '/storage/storefront_qris/demo-qris.png',
                'qris_merchant_name' => 'Toko Salam Jaya',
                'qris_note' => 'Scan QRIS sebelum batas reservasi.',
            ]), 'created_at' => now(), 'updated_at' => now()]
        );

        $slug = "store-5b-{$suffix}";
        DB::table('online_stores')->insert([
            'tenant_id' => $tenantId,
            'slug' => $slug,
            'name' => "Storefront {$suffix}",
            'template_key' => 'default',
            'template_version' => '1.0.0',
            'is_published' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $catId = DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Umum',
            'slug' => "umum-{$suffix}",
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $productId = DB::table('products')->insertGetId([
            'tenant_id' => $tenantId,
            'product_category_id' => $catId,
            'product_code' => "PRD-{$suffix}",
            'product_name' => 'Kopi Arabika 250g',
            'slug' => "kopi-{$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $variantId = DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenantId,
            'product_id' => $productId,
            'base_unit_id' => $unitId,
            'sku' => "SKU-{$suffix}",
            'variant_name' => '250g',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $priceListId = DB::table('price_lists')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Retail',
            'code' => 'RETAIL',
            'currency' => 'IDR',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('price_list_items')->insert([
            'tenant_id' => $tenantId,
            'price_list_id' => $priceListId,
            'product_variant_id' => $variantId,
            'unit_id' => $unitId,
            'min_quantity' => 1,
            'unit_price' => 45000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('inventory_balances')->insert([
            'tenant_id' => $tenantId,
            'warehouse_id' => $warehouseId,
            'product_variant_id' => $variantId,
            'on_hand_qty' => 25,
            'available_qty' => 25,
            'reserved_qty' => 0,
            'updated_at' => now(),
        ]);

        Cache::flush();

        return compact('tenantId', 'branchId', 'warehouseId', 'slug', 'variantId', 'owner', 'cashier');
    }

    public function test_payment_proof_security_lifecycle_isolation_and_snapshot_consistency(): void
    {
        $a = $this->seedStorefrontTenant('a' . strtolower(Str::random(4)));
        $b = $this->seedStorefrontTenant('b' . strtolower(Str::random(4)));

        // Checkout on Tenant A
        $checkoutRes = $this->postJson("/api/v2/omnichannel/public/store/{$a['slug']}/checkout", [
            'idempotency_key' => (string) Str::uuid(),
            'customer_name' => 'Siti Pembeli',
            'customer_phone' => '+6281234567890',
            'delivery_method' => 'pickup',
            'payment_method' => 'transfer',
            'items' => [['product_variant_id' => $a['variantId'], 'quantity' => 2]],
        ])->assertStatus(201)
            ->assertJsonPath('data.payment_instructions.bank_accounts.0.account_number', '1234567890');

        $orderNumber = $checkoutRes->json('data.order.order_number');
        $orderId = (int) $checkoutRes->json('data.order.id');

        Storage::fake('local');

        // 1. Valid JPG
        $jpg = UploadedFile::fake()->image('struk.jpg', 200, 200);
        $resJpg = $this->post("/api/v2/omnichannel/public/store/{$a['slug']}/orders/{$orderNumber}/payment-proof", [
            'customer_phone' => '081234567890',
            'sender_name' => 'Siti JPG',
            'proof' => $jpg,
        ], ['Accept' => 'application/json'])->assertStatus(200)
            ->assertJsonPath('data.payment_status', 'pending_verification');

        $proofId1 = (int) $resJpg->json('data.proof.id');
        $proofRow1 = DB::table('sales_order_payment_proofs')->where('id', $proofId1)->first();
        $this->assertSame('local', $proofRow1->file_disk);
        $this->assertStringStartsWith("storefront_proofs/tenant_{$a['tenantId']}/", $proofRow1->file_path);
        $this->assertNotSame('struk.jpg', basename($proofRow1->file_path));

        // 2. Valid PNG
        $png = UploadedFile::fake()->image('struk.png', 200, 200);
        $this->post("/api/v2/omnichannel/public/store/{$a['slug']}/orders/{$orderNumber}/payment-proof", [
            'customer_phone' => '081234567890',
            'sender_name' => 'Siti PNG',
            'proof' => $png,
        ], ['Accept' => 'application/json'])->assertStatus(200);

        // 3. Valid PDF (minimal valid PDF header)
        $pdf = UploadedFile::fake()->createWithContent('struk.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF");
        $this->post("/api/v2/omnichannel/public/store/{$a['slug']}/orders/{$orderNumber}/payment-proof", [
            'customer_phone' => '081234567890',
            'sender_name' => 'Siti PDF',
            'proof' => $pdf,
        ], ['Accept' => 'application/json'])->assertStatus(200);

        // 4. Exceeding 4 MB -> 422
        $tooBig = UploadedFile::fake()->create('huge.jpg', 4200, 'image/jpeg');
        $this->post("/api/v2/omnichannel/public/store/{$a['slug']}/orders/{$orderNumber}/payment-proof", [
            'customer_phone' => '081234567890',
            'sender_name' => 'Siti Big',
            'proof' => $tooBig,
        ], ['Accept' => 'application/json'])->assertStatus(422);

        // 5. Fake extension (plain script/text named .jpg) -> 422
        $fakeExt = UploadedFile::fake()->createWithContent('evil.jpg', '<?php echo "hacked"; ?>');
        $this->post("/api/v2/omnichannel/public/store/{$a['slug']}/orders/{$orderNumber}/payment-proof", [
            'customer_phone' => '081234567890',
            'sender_name' => 'Hacker',
            'proof' => $fakeExt,
        ], ['Accept' => 'application/json'])->assertStatus(422);

        // 6. Disallowed MIME (.txt) -> 422
        $badMime = UploadedFile::fake()->create('notes.txt', 10, 'text/plain');
        $this->post("/api/v2/omnichannel/public/store/{$a['slug']}/orders/{$orderNumber}/payment-proof", [
            'customer_phone' => '081234567890',
            'sender_name' => 'Siti TXT',
            'proof' => $badMime,
        ], ['Accept' => 'application/json'])->assertStatus(422);

        // 7. Upload proof for order not owned (wrong phone & cross-store) -> 403
        $this->post("/api/v2/omnichannel/public/store/{$a['slug']}/orders/{$orderNumber}/payment-proof", [
            'customer_phone' => '081299999999',
            'sender_name' => 'Attacker',
            'proof' => UploadedFile::fake()->image('a.jpg'),
        ], ['Accept' => 'application/json'])->assertStatus(403);

        $this->post("/api/v2/omnichannel/public/store/{$b['slug']}/orders/{$orderNumber}/payment-proof", [
            'customer_phone' => '081234567890',
            'sender_name' => 'Attacker',
            'proof' => UploadedFile::fake()->image('a.jpg'),
        ], ['Accept' => 'application/json'])->assertStatus(403);

        // 8-10. Payment lifecycle check: still pending_verification, NO Sale, NO Payment, NO PaymentAllocation, NO Journal
        $orderRow = DB::table('sales_orders')->where('id', $orderId)->first();
        $this->assertSame('pending_verification', $orderRow->payment_status);
        $this->assertSame('pending', $orderRow->status);
        $this->assertSame(0, DB::table('sales')->where('tenant_id', $a['tenantId'])->where('sales_order_id', $orderId)->count());
        $this->assertSame(0, DB::table('payments')->where('tenant_id', $a['tenantId'])->count());
        $this->assertSame(0, DB::table('payment_allocations')->where('tenant_id', $a['tenantId'])->count());
        $this->assertSame(0, DB::table('journal_entries')->where('tenant_id', $a['tenantId'])->count());

        // 11. Cross-tenant proof file access blocked & cashier blocked from updating store settings/QRIS
        Sanctum::actingAs($b['owner'], ['role:owner']);
        $this->getJson("/api/v2/omnichannel/orders/{$orderId}/payment-proofs/{$proofId1}/file")
            ->assertStatus(404);

        Sanctum::actingAs($a['owner'], ['role:owner']);
        $this->get("/api/v2/omnichannel/orders/{$orderId}/payment-proofs/{$proofId1}/file")
            ->assertStatus(200);

        Sanctum::actingAs($a['cashier'], ['role:cashier']);
        $this->postJson('/api/v2/omnichannel/settings', [
            'default_branch_id' => $a['branchId'],
            'default_warehouse_id' => $a['warehouseId'],
            'cashier_handler_mode' => 'all_cashiers',
            'reservation_ttl_minutes' => 30,
        ])->assertStatus(403);

        $this->postJson('/api/v2/omnichannel/settings/qris-image', [
            'qris_image' => UploadedFile::fake()->image('qris.png'),
        ])->assertStatus(403);

        // Owner cannot save javascript: URI in qris_image_url
        Sanctum::actingAs($a['owner'], ['role:owner']);
        $this->postJson('/api/v2/omnichannel/settings', [
            'default_branch_id' => $a['branchId'],
            'default_warehouse_id' => $a['warehouseId'],
            'cashier_handler_mode' => 'all_cashiers',
            'reservation_ttl_minutes' => 30,
            'qris_image_url' => 'javascript:alert(1)',
        ])->assertStatus(422);

        // 12-13. Owner changes bank account & QRIS AFTER order created; existing order tracking keeps snapshotted instructions
        $this->postJson('/api/v2/omnichannel/settings', [
            'default_branch_id' => $a['branchId'],
            'default_warehouse_id' => $a['warehouseId'],
            'cashier_handler_mode' => 'all_cashiers',
            'reservation_ttl_minutes' => 30,
            'bank_transfer_enabled' => true,
            'bank_accounts' => [
                ['bank_name' => 'Mandiri', 'account_number' => '9999888877', 'account_holder' => 'Rekening Baru'],
            ],
            'qris_enabled' => true,
            'qris_image_url' => '/storage/storefront_qris/new-qris.png',
            'qris_merchant_name' => 'Merchant Baru',
        ])->assertStatus(200);

        // New storefront view reflects new instructions
        $this->getJson("/api/v2/omnichannel/public/store/{$a['slug']}")
            ->assertStatus(200)
            ->assertJsonPath('data.settings.payment_instructions.bank_accounts.0.account_number', '9999888877')
            ->assertJsonPath('data.settings.payment_instructions.qris_image_url', '/storage/storefront_qris/new-qris.png');

        // Existing order tracking STILL preserves original snapshotted bank & QRIS
        $this->getJson("/api/v2/omnichannel/public/store/{$a['slug']}/orders/{$orderNumber}?phone=081234567890")
            ->assertStatus(200)
            ->assertJsonPath('data.payment_instructions.bank_accounts.0.account_number', '1234567890')
            ->assertJsonPath('data.payment_instructions.qris_image_url', '/storage/storefront_qris/demo-qris.png')
            ->assertJsonPath('data.latest_payment_proof.sender_name', 'Siti PDF');
    }
}
