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

class StorefrontPaymentVerificationTest extends TestCase
{
    use DatabaseTransactions;

    private function seedTenant(string $suffix): array
    {
        $owner = User::factory()->create([
            'email' => "owner-5bf-{$suffix}@salampos.test",
            'role' => 'owner',
            'status' => 'active',
        ]);
        $cashier = User::factory()->create([
            'email' => "cashier-5bf-{$suffix}@salampos.test",
            'role' => 'cashier',
            'status' => 'active',
        ]);
        $finance = User::factory()->create([
            'email' => "finance-5bf-{$suffix}@salampos.test",
            'role' => 'finance',
            'status' => 'active',
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Toko 5BF {$suffix}",
            'slug' => "toko-5bf-{$suffix}",
            'email' => "5bf-{$suffix}@salampos.test",
            'phone' => '081233335555',
            'business_code' => 'SLM-5BF-' . strtoupper($suffix),
            'owner_user_id' => $owner->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('tenant_users')->insert([
            ['tenant_id' => $tenantId, 'user_id' => $owner->id, 'membership_status' => 'active', 'joined_at' => now(), 'created_at' => now(), 'updated_at' => now()],
            ['tenant_id' => $tenantId, 'user_id' => $cashier->id, 'membership_status' => 'active', 'joined_at' => now(), 'created_at' => now(), 'updated_at' => now()],
            ['tenant_id' => $tenantId, 'user_id' => $finance->id, 'membership_status' => 'active', 'joined_at' => now(), 'created_at' => now(), 'updated_at' => now()],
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

        $pmTransferId = DB::table('payment_methods')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Transfer Bank',
            'code' => 'transfer',
            'is_cash' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $pmCashId = DB::table('payment_methods')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Tunai',
            'code' => 'cash',
            'is_cash' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (['omnichannel.online_store', 'omnichannel.order_queue', 'store.templates'] as $fk) {
            $fid = DB::table('features')->where('feature_key', $fk)->value('id');
            if ($fid) {
                DB::table('tenant_entitlement_overrides')->updateOrInsert(
                    ['tenant_id' => $tenantId, 'feature_id' => $fid, 'target_key' => $fk],
                    ['override_type' => 'feature_grant', 'reason' => 'Test 5BF', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]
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
            ]), 'created_at' => now(), 'updated_at' => now()]
        );

        $slug = "store-5bf-{$suffix}";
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
            'product_name' => 'Madu Hutan 500ml',
            'slug' => "madu-{$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $variantId = DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenantId,
            'product_id' => $productId,
            'base_unit_id' => $unitId,
            'sku' => "SKU-{$suffix}",
            'variant_name' => '500ml',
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
            'unit_price' => 80000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('inventory_balances')->insert([
            'tenant_id' => $tenantId,
            'warehouse_id' => $warehouseId,
            'product_variant_id' => $variantId,
            'on_hand_qty' => 50,
            'available_qty' => 50,
            'reserved_qty' => 0,
            'updated_at' => now(),
        ]);

        Cache::flush();

        return compact('tenantId', 'branchId', 'warehouseId', 'slug', 'variantId', 'pmTransferId', 'pmCashId', 'owner', 'cashier', 'finance');
    }

    public function test_payment_settings_and_proof_verification_workflow(): void
    {
        $a = $this->seedTenant('a' . strtolower(Str::random(4)));
        $b = $this->seedTenant('b' . strtolower(Str::random(4)));

        Storage::fake('public');
        Storage::fake('local');

        // 1 & 2. Owner configures multiple bank accounts & uploads static QRIS
        Sanctum::actingAs($a['owner'], ['role:owner']);
        $qrisRes = $this->post('/api/v2/omnichannel/settings/qris-image', [
            'qris_image' => UploadedFile::fake()->image('qris-toko.png', 300, 300),
        ], ['Accept' => 'application/json'])->assertStatus(200);
        $qrisUrl = $qrisRes->json('data.qris_image_url');
        $this->assertStringStartsWith('/storage/storefront_qris/tenant_' . $a['tenantId'], $qrisUrl);

        $this->postJson('/api/v2/omnichannel/settings', [
            'default_branch_id' => $a['branchId'],
            'default_warehouse_id' => $a['warehouseId'],
            'cashier_handler_mode' => 'all_cashiers',
            'reservation_ttl_minutes' => 30,
            'bank_transfer_enabled' => true,
            'bank_accounts' => [
                ['bank_name' => 'BCA', 'account_number' => '1122334455', 'account_holder' => 'Toko Madu A'],
                ['bank_name' => 'BRI', 'account_number' => '9988776655', 'account_holder' => 'Toko Madu A'],
            ],
            'bank_transfer_note' => 'Cantumkan nomor order.',
            'qris_enabled' => true,
            'qris_image_url' => $qrisUrl,
            'qris_merchant_name' => 'Madu Nusantara',
            'qris_note' => 'Scan QRIS sebelum batas waktu.',
        ])->assertStatus(200)
            ->assertJsonCount(2, 'data.settings.bank_accounts');

        // 3. Cashier cannot modify payment settings or upload QRIS
        Sanctum::actingAs($a['cashier'], ['role:cashier']);
        $this->postJson('/api/v2/omnichannel/settings', [
            'default_branch_id' => $a['branchId'],
            'default_warehouse_id' => $a['warehouseId'],
            'cashier_handler_mode' => 'all_cashiers',
            'reservation_ttl_minutes' => 30,
        ])->assertStatus(403);

        // 4 & 15. Customer sees payment instructions across all 4 templates
        foreach (['default', 'modern_minimalist', 'modern_commerce', 'grocery_market'] as $tplKey) {
            DB::table('online_stores')->where('tenant_id', $a['tenantId'])->update(['template_key' => $tplKey]);
            $this->getJson("/api/v2/omnichannel/public/store/{$a['slug']}")
                ->assertStatus(200)
                ->assertJsonPath('data.template.key', $tplKey)
                ->assertJsonPath('data.settings.payment_instructions.bank_accounts.0.account_number', '1122334455')
                ->assertJsonPath('data.settings.payment_instructions.bank_accounts.1.account_number', '9988776655')
                ->assertJsonPath('data.settings.payment_instructions.qris_merchant_name', 'Madu Nusantara');
        }

        // 5. Customer checks out and uploads first proof
        $checkoutRes = $this->postJson("/api/v2/omnichannel/public/store/{$a['slug']}/checkout", [
            'idempotency_key' => (string) Str::uuid(),
            'customer_name' => 'Andi Pembeli',
            'customer_phone' => '081234567890',
            'delivery_method' => 'pickup',
            'payment_method' => 'transfer',
            'items' => [['product_variant_id' => $a['variantId'], 'quantity' => 1]],
        ])->assertStatus(201);

        $orderId = (int) $checkoutRes->json('data.order.id');
        $orderNumber = $checkoutRes->json('data.order.order_number');

        $up1 = $this->post("/api/v2/omnichannel/public/store/{$a['slug']}/orders/{$orderNumber}/payment-proof", [
            'customer_phone' => '081234567890',
            'sender_name' => 'Andi Pertama',
            'sender_bank' => 'BCA',
            'proof' => UploadedFile::fake()->image('proof1.jpg', 200, 200),
        ], ['Accept' => 'application/json'])->assertStatus(200);
        $proofId1 = (int) $up1->json('data.proof.id');

        // 6. Regular cashier cannot access proof verification endpoints -> 403
        Sanctum::actingAs($a['cashier'], ['role:cashier']);
        $this->getJson("/api/v2/omnichannel/orders/{$orderId}/payment-proofs")->assertStatus(403);
        $this->postJson("/api/v2/omnichannel/orders/{$orderId}/payment-proofs/{$proofId1}/approve")->assertStatus(403);
        $this->postJson("/api/v2/omnichannel/orders/{$orderId}/payment-proofs/{$proofId1}/reject", ['rejection_reason' => 'Buram'])->assertStatus(403);

        // 8. Authorized finance/owner views proof and rejects with required reason
        Sanctum::actingAs($a['finance'], ['role:finance']);
        $this->getJson("/api/v2/omnichannel/orders/{$orderId}/payment-proofs")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.proofs');

        $this->postJson("/api/v2/omnichannel/orders/{$orderId}/payment-proofs/{$proofId1}/reject", [
            'rejection_reason' => '',
        ])->assertStatus(422);

        $this->postJson("/api/v2/omnichannel/orders/{$orderId}/payment-proofs/{$proofId1}/reject", [
            'rejection_reason' => 'Foto struk terpotong',
        ])->assertStatus(200)
            ->assertJsonPath('data.proof.verification_status', 'rejected')
            ->assertJsonPath('data.proof.rejection_reason', 'Foto struk terpotong')
            ->assertJsonPath('data.order.payment_status', 'failed')
            ->assertJsonPath('data.order.status', 'pending');

        // 9. Customer re-uploads a clearer proof; old rejected proof & file are preserved
        $up2 = $this->post("/api/v2/omnichannel/public/store/{$a['slug']}/orders/{$orderNumber}/payment-proof", [
            'customer_phone' => '081234567890',
            'sender_name' => 'Andi Kedua',
            'sender_bank' => 'BCA',
            'proof' => UploadedFile::fake()->image('proof2.jpg', 300, 300),
        ], ['Accept' => 'application/json'])->assertStatus(200);
        $proofId2 = (int) $up2->json('data.proof.id');

        $this->assertSame(2, DB::table('sales_order_payment_proofs')->where('sales_order_id', $orderId)->count());

        // 11. Uploading another newer proof supersedes proofId2 -> approving old proofId2 must fail 422
        $up3 = $this->post("/api/v2/omnichannel/public/store/{$a['slug']}/orders/{$orderNumber}/payment-proof", [
            'customer_phone' => '081234567890',
            'sender_name' => 'Andi Ketiga',
            'sender_bank' => 'BRI',
            'proof' => UploadedFile::fake()->image('proof3.jpg', 300, 300),
        ], ['Accept' => 'application/json'])->assertStatus(200);
        $proofId3 = (int) $up3->json('data.proof.id');

        Sanctum::actingAs($a['owner'], ['role:owner']);
        $this->postJson("/api/v2/omnichannel/orders/{$orderId}/payment-proofs/{$proofId2}/approve")
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_SUPERSEDED_PAYMENT_PROOF');

        // 14. Tenant B cannot view, download, approve, or reject Tenant A's proof
        Sanctum::actingAs($b['owner'], ['role:owner']);
        $this->getJson("/api/v2/omnichannel/orders/{$orderId}/payment-proofs")->assertStatus(404);
        $this->getJson("/api/v2/omnichannel/orders/{$orderId}/payment-proofs/{$proofId3}/file")->assertStatus(404);
        $this->postJson("/api/v2/omnichannel/orders/{$orderId}/payment-proofs/{$proofId3}/approve")->assertStatus(404);
        $this->postJson("/api/v2/omnichannel/orders/{$orderId}/payment-proofs/{$proofId3}/reject", ['rejection_reason' => 'Test'])->assertStatus(404);

        // 7a. Cash payment method is rejected when approving manual transfer/QRIS proof -> 422
        Sanctum::actingAs($a['owner'], ['role:owner']);
        $this->postJson("/api/v2/omnichannel/orders/{$orderId}/payment-proofs/{$proofId3}/approve", [
            'payment_method_id' => $a['pmCashId'],
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_INVALID_PAYMENT_METHOD_FOR_PROOF');

        // 7b. Owner approves latest proofId3 -> triggers official confirmOrder Business Engine
        $this->postJson("/api/v2/omnichannel/orders/{$orderId}/payment-proofs/{$proofId3}/approve", [
            'payment_method_id' => $a['pmTransferId'],
        ])->assertStatus(200)
            ->assertJsonPath('data.already_verified', false)
            ->assertJsonPath('data.proof.verification_status', 'verified')
            ->assertJsonPath('data.order.status', 'confirmed')
            ->assertJsonPath('data.order.payment_status', 'paid');

        $this->assertSame(1, DB::table('sales')->where('tenant_id', $a['tenantId'])->where('sales_order_id', $orderId)->count());
        $this->assertSame(1, DB::table('payments')->where('tenant_id', $a['tenantId'])->count());
        $this->assertSame(1, DB::table('payment_allocations')->where('tenant_id', $a['tenantId'])->count());
        $this->assertSame(1, DB::table('journal_entries')->where('tenant_id', $a['tenantId'])->count());

        // 10 & 13. Re-approving the same verified proof is idempotent (no duplicate sale/payment/journal)
        $this->postJson("/api/v2/omnichannel/orders/{$orderId}/payment-proofs/{$proofId3}/approve")
            ->assertStatus(200)
            ->assertJsonPath('data.already_verified', true);

        $this->assertSame(1, DB::table('sales')->where('tenant_id', $a['tenantId'])->where('sales_order_id', $orderId)->count());
        $this->assertSame(1, DB::table('payments')->where('tenant_id', $a['tenantId'])->count());
        $this->assertSame(1, DB::table('journal_entries')->where('tenant_id', $a['tenantId'])->count());

        // 12. Already-paid order cannot be confirmed again or rejected
        $this->postJson("/api/v2/omnichannel/orders/{$orderId}/payment-proofs/{$proofId3}/reject", [
            'rejection_reason' => 'Terlambat',
        ])->assertStatus(422);

        $this->postJson("/api/v2/omnichannel/orders/{$orderId}/payment-proofs/{$proofId1}/approve")
            ->assertStatus(422);
    }
}
