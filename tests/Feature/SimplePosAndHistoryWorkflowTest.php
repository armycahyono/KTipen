<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SimplePosAndHistoryWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    private function createTenantPosWorkspace(string $suffix, string $timezone = 'Asia/Jakarta'): array
    {
        $owner = User::factory()->create([
            'name' => "Owner POS {$suffix}",
            'email' => "owner-pos3c-{$suffix}@example.test",
            'role' => 'owner',
            'status' => 'active',
        ]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => "Warung POS {$suffix}",
            'slug' => "warung-pos3c-{$suffix}",
            'business_code' => 'P3C-' . strtoupper($suffix),
            'email' => "warung-pos3c-{$suffix}@example.test",
            'phone' => '081200004444',
            'timezone' => $timezone,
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

        DB::table('tenant_settings')->insert([
            'tenant_id' => $tenantId,
            'setting_key' => 'store_tax_settings',
            'setting_value' => json_encode([
                'tax_enabled' => false,
                'tax_name' => 'PPN',
                'tax_rate' => 0,
                'tax_inclusive' => false,
                'rounding_mode' => 0,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branch1Id = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'B3C1-' . strtoupper($suffix),
            'name' => 'Cabang Utama',
            'is_main_branch' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branch2Id = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_code' => 'B3C2-' . strtoupper($suffix),
            'name' => 'Cabang Kedua',
            'is_main_branch' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $warehouse1Id = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branch1Id,
            'warehouse_code' => 'W3C1-' . strtoupper($suffix),
            'name' => 'Gudang Cabang Utama',
            'warehouse_type' => 'sales',
            'is_default' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $warehouse2Id = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branch2Id,
            'warehouse_code' => 'W3C2-' . strtoupper($suffix),
            'name' => 'Gudang Cabang Kedua',
            'warehouse_type' => 'sales',
            'is_default' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('branch_warehouse')->insert([
            [
                'tenant_id' => $tenantId,
                'branch_id' => $branch1Id,
                'warehouse_id' => $warehouse1Id,
                'is_default' => true,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenantId,
                'branch_id' => $branch2Id,
                'warehouse_id' => $warehouse2Id,
                'is_default' => true,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $cashMethodId = DB::table('payment_methods')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => 'CASH',
            'name' => 'Tunai (Cash)',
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
            'name' => 'QRIS Instan',
            'type' => 'qr',
            'is_cash' => false,
            'is_active' => true,
            'sort_order' => 3,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $catId = DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Minuman',
            'slug' => "minuman-3c-{$suffix}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $unitId = DB::table('units')->insertGetId([
            'tenant_id' => $tenantId,
            'unit_symbol' => 'PCS',
            'unit_name' => 'Pcs',
            'unit_category' => 'quantity',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $product = Product::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'product_category_id' => $catId,
            'product_code' => 'PRD-3C-' . strtoupper($suffix),
            'product_name' => 'Kopi Susu Gula Aren',
            'slug' => "kopi-susu-3c-{$suffix}",
            'product_type' => 'goods',
            'is_active' => true,
        ]);

        $variant = ProductVariant::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'product_id' => $product->id,
            'variant_name' => 'Regular',
            'sku' => 'SKU-3C-' . strtoupper($suffix),
            'base_unit_id' => $unitId,
            'is_default' => true,
            'is_active' => true,
        ]);

        DB::table('inventory_balances')->insert([
            'tenant_id' => $tenantId,
            'warehouse_id' => $warehouse1Id,
            'product_variant_id' => $variant->id,
            'on_hand_qty' => 25,
            'reserved_qty' => 0,
            'available_qty' => 25,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('inventory_cost_balances')->insert([
            'tenant_id' => $tenantId,
            'warehouse_id' => $warehouse1Id,
            'product_variant_id' => $variant->id,
            'total_quantity' => 25,
            'moving_average_cost' => 8000,
            'total_value' => 200000,
            'last_calculated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return compact(
            'owner',
            'tenantId',
            'branch1Id',
            'branch2Id',
            'warehouse1Id',
            'warehouse2Id',
            'cashMethodId',
            'qrisMethodId',
            'variant'
        );
    }

    public function test_1_simple_navigation_labels_match_eml_spec_and_preserve_business_and_professional(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createTenantPosWorkspace($sfx);

        $simpleConfig = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->getJson('/api/v2/experience/configuration')
            ->assertStatus(200)
            ->assertJsonPath('data.experience.mode', 'simple');

        $simpleNav = collect($simpleConfig->json('data.navigation'))->keyBy('id');
        $this->assertEquals('Beranda', $simpleNav->get('dashboard')['label']);
        $this->assertEquals('Kasir', $simpleNav->get('pos')['label']);
        $this->assertEquals('Riwayat', $simpleNav->get('sales_history')['label']);
        $this->assertEquals('Barang', $simpleNav->get('catalog')['label']);
        $this->assertEquals('Stok', $simpleNav->get('inventory')['label']);
        $this->assertEquals('Laporan', $simpleNav->get('reports')['label']);
        $this->assertEquals('Pengaturan', $simpleNav->get('store_settings')['label']);

        // Business & Professional labels remain unchanged
        $bizConfig = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->putJson('/api/v2/experience/settings', ['experience_mode' => 'business'])
            ->assertStatus(200);
        $bizNav = collect($bizConfig->json('data.navigation'))->keyBy('id');
        $this->assertEquals('Riwayat Transaksi', $bizNav->get('sales_history')['label']);
        $this->assertEquals('Pengaturan Toko', $bizNav->get('store_settings')['label']);

        $proConfig = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->putJson('/api/v2/experience/settings', ['experience_mode' => 'professional'])
            ->assertStatus(200);
        $proNav = collect($proConfig->json('data.navigation'))->keyBy('id');
        $this->assertEquals('Executive BI', $proNav->get('dashboard')['label']);
        $this->assertEquals('Riwayat Transaksi', $proNav->get('sales_history')['label']);
    }

    public function test_2_pos_checkout_resolves_authorized_warehouse_and_handles_cash_and_non_cash(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createTenantPosWorkspace($sfx);

        // Tenant gudang != 1
        $this->assertGreaterThan(1, $ws['warehouse1Id']);

        // 1. Checkout Tunai tanpa mengirimkan warehouse_id (menggunakan gudang aktif cabang)
        $cashUuid = (string) Str::uuid();
        $cashRes = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->withHeader('X-Branch-ID', (string) $ws['branch1Id'])
            ->postJson('/api/v2/pos/checkout', [
                'offline_sale_id' => $cashUuid,
                'branch_id' => $ws['branch1Id'],
                'items' => [[
                    'product_variant_id' => $ws['variant']->id,
                    'quantity' => 2,
                    'unit_price' => 15000,
                ]],
                'payments' => [[
                    'payment_method_id' => $ws['cashMethodId'],
                    'tender_amount' => 50000,
                ]],
                'notes' => 'Transaksi Simple Tunai',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.warehouse_id', $ws['warehouse1Id'])
            ->assertJsonPath('data.payment_status', 'paid');

        $this->assertEquals(30000.0, (float) $cashRes->json('data.grand_total'));
        $this->assertEquals(30000.0, (float) $cashRes->json('data.paid_amount'));
        $this->assertEquals(20000.0, (float) $cashRes->json('data.change_amount'));

        // 2. Checkout Non-Tunai (QRIS) dengan diskon transaksi
        $qrisUuid = (string) Str::uuid();
        $qrisRes = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->withHeader('X-Branch-ID', (string) $ws['branch1Id'])
            ->postJson('/api/v2/pos/checkout', [
                'offline_sale_id' => $qrisUuid,
                'branch_id' => $ws['branch1Id'],
                'transaction_discount_amount' => 5000,
                'items' => [[
                    'product_variant_id' => $ws['variant']->id,
                    'quantity' => 3,
                    'unit_price' => 15000,
                ]],
                'payments' => [[
                    'payment_method_id' => $ws['qrisMethodId'],
                    'tender_amount' => 40000,
                ]],
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.warehouse_id', $ws['warehouse1Id'])
            ->assertJsonPath('data.payment_status', 'paid');

        $this->assertEquals(45000.0, (float) $qrisRes->json('data.subtotal'));
        $this->assertEquals(5000.0, (float) $qrisRes->json('data.discount_amount'));
        $this->assertEquals(40000.0, (float) $qrisRes->json('data.grand_total'));

        // Stok terpotong 2 + 3 = 5 unit (25 -> 20)
        $remaining = (float) DB::table('inventory_balances')
            ->where('tenant_id', $ws['tenantId'])
            ->where('warehouse_id', $ws['warehouse1Id'])
            ->where('product_variant_id', $ws['variant']->id)
            ->value('available_qty');
        $this->assertEquals(20.0, $remaining);
    }

    public function test_3_payment_methods_endpoint_and_disabled_method_rejection(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createTenantPosWorkspace($sfx);

        // Nonaktifkan QRIS untuk tenant ini
        DB::table('payment_methods')
            ->where('tenant_id', $ws['tenantId'])
            ->where('id', $ws['qrisMethodId'])
            ->update(['is_active' => false]);

        $methodsRes = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->getJson('/api/v2/pos/payment-methods')
            ->assertStatus(200);

        $codes = collect($methodsRes->json('data'))->pluck('code')->all();
        $this->assertContains('CASH', $codes);
        $this->assertNotContains('QRIS', $codes);

        // Checkout memakai metode QRIS yang nonaktif harus ditolak 422
        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->withHeader('X-Branch-ID', (string) $ws['branch1Id'])
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $ws['branch1Id'],
                'items' => [[
                    'product_variant_id' => $ws['variant']->id,
                    'quantity' => 1,
                    'unit_price' => 15000,
                ]],
                'payments' => [[
                    'payment_method_id' => $ws['qrisMethodId'],
                    'tender_amount' => 15000,
                ]],
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_VALIDATION_FAILED');
    }

    public function test_4_double_click_idempotency_and_require_open_shift_still_enforced(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createTenantPosWorkspace($sfx);

        $duplicateUuid = (string) Str::uuid();
        $payload = [
            'offline_sale_id' => $duplicateUuid,
            'branch_id' => $ws['branch1Id'],
            'items' => [[
                'product_variant_id' => $ws['variant']->id,
                'quantity' => 4,
                'unit_price' => 15000,
            ]],
            'payments' => [[
                'payment_method_id' => $ws['cashMethodId'],
                'tender_amount' => 60000,
            ]],
        ];

        $first = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->withHeader('X-Branch-ID', (string) $ws['branch1Id'])
            ->postJson('/api/v2/pos/checkout', $payload)
            ->assertStatus(201);

        $second = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->withHeader('X-Branch-ID', (string) $ws['branch1Id'])
            ->postJson('/api/v2/pos/checkout', $payload)
            ->assertStatus(201);

        $this->assertEquals($first->json('data.id'), $second->json('data.id'));
        $this->assertEquals($first->json('data.invoice_number'), $second->json('data.invoice_number'));

        $salesCount = DB::table('sales')
            ->where('tenant_id', $ws['tenantId'])
            ->where('offline_sale_uuid', $duplicateUuid)
            ->count();
        $this->assertEquals(1, $salesCount);

        // Stok hanya terpotong 1 kali (25 -> 21)
        $remaining = (float) DB::table('inventory_balances')
            ->where('tenant_id', $ws['tenantId'])
            ->where('warehouse_id', $ws['warehouse1Id'])
            ->where('product_variant_id', $ws['variant']->id)
            ->value('available_qty');
        $this->assertEquals(21.0, $remaining);

        // Aktifkan require_open_shift = true -> checkout online dengan offline_sale_id tanpa shift tetap ditolak 422
        DB::table('tenant_settings')->insert([
            'tenant_id' => $ws['tenantId'],
            'setting_key' => 'store_shift_settings',
            'setting_value' => json_encode(['require_open_shift' => true]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $newUuid = (string) Str::uuid();
        $payload['offline_sale_id'] = $newUuid;
        $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->withHeader('X-Branch-ID', (string) $ws['branch1Id'])
            ->postJson('/api/v2/pos/checkout', $payload)
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_POS_CHECKOUT_REJECTED');
    }

    public function test_5_cross_branch_or_cross_tenant_warehouse_rejected(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $wsA = $this->createTenantPosWorkspace("a{$sfx}");
        $wsB = $this->createTenantPosWorkspace("b{$sfx}");

        // Gudang Cabang 2 dipakai di Cabang 1 -> ditolak 422 ERR_WAREHOUSE_NOT_FOUND
        $this->actingAs($wsA['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $wsA['tenantId'])
            ->withHeader('X-Branch-ID', (string) $wsA['branch1Id'])
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $wsA['branch1Id'],
                'warehouse_id' => $wsA['warehouse2Id'],
                'items' => [[
                    'product_variant_id' => $wsA['variant']->id,
                    'quantity' => 1,
                    'unit_price' => 15000,
                ]],
                'payments' => [[
                    'payment_method_id' => $wsA['cashMethodId'],
                    'tender_amount' => 15000,
                ]],
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_WAREHOUSE_NOT_FOUND');

        // Gudang Tenant B dipakai oleh Tenant A -> ditolak 422 ERR_WAREHOUSE_NOT_FOUND
        $this->actingAs($wsA['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $wsA['tenantId'])
            ->withHeader('X-Branch-ID', (string) $wsA['branch1Id'])
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $wsA['branch1Id'],
                'warehouse_id' => $wsB['warehouse1Id'],
                'items' => [[
                    'product_variant_id' => $wsA['variant']->id,
                    'quantity' => 1,
                    'unit_price' => 15000,
                ]],
                'payments' => [[
                    'payment_method_id' => $wsA['cashMethodId'],
                    'tender_amount' => 15000,
                ]],
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_WAREHOUSE_NOT_FOUND');
    }

    public function test_6_history_date_filters_search_detail_and_isolation(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $wsA = $this->createTenantPosWorkspace("ha{$sfx}");
        $wsB = $this->createTenantPosWorkspace("hb{$sfx}");

        $todayStr = now()->setTimezone('Asia/Jakarta')->toDateString();
        $fiveDaysAgoStr = now()->setTimezone('Asia/Jakarta')->subDays(5)->toDateString();
        $twentyDaysAgoStr = now()->setTimezone('Asia/Jakarta')->subDays(20)->toDateString();

        $insertSale = function (string $inv, string $dateStr, array $ws, float $total): int {
            $ts = $dateStr . ' 10:30:00';
            $saleId = DB::table('sales')->insertGetId([
                'tenant_id' => $ws['tenantId'],
                'branch_id' => $ws['branch1Id'],
                'warehouse_id' => $ws['warehouse1Id'],
                'user_id' => $ws['owner']->id,
                'invoice_number' => $inv,
                'order_type' => 'pos',
                'sale_date' => $ts,
                'subtotal' => $total,
                'discount_amount' => 0,
                'tax_amount' => 0,
                'grand_total' => $total,
                'paid_amount' => $total,
                'change_amount' => 0,
                'payment_status' => 'paid',
                'status' => 'completed',
                'created_at' => $ts,
                'updated_at' => $ts,
            ]);

            DB::table('sale_items')->insert([
                'tenant_id' => $ws['tenantId'],
                'sale_id' => $saleId,
                'product_variant_id' => $ws['variant']->id,
                'unit_id' => $ws['variant']->base_unit_id,
                'product_name' => 'Kopi Susu Gula Aren',
                'quantity' => 1,
                'unit_price' => $total,
                'subtotal' => $total,
                'total' => $total,
                'created_at' => $ts,
                'updated_at' => $ts,
            ]);

            return $saleId;
        };

        $saleTodayId = $insertSale("INV-TODAY-{$sfx}", $todayStr, $wsA, 15000);
        $sale5dId = $insertSale("INV-5DAY-{$sfx}", $fiveDaysAgoStr, $wsA, 25000);
        $sale20dId = $insertSale("INV-20DAY-{$sfx}", $twentyDaysAgoStr, $wsA, 35000);
        $saleTenantBId = $insertSale("INV-TENB-{$sfx}", $todayStr, $wsB, 99000);

        // 1. Filter Hari Ini (start_date=today&end_date=today)
        $resToday = $this->actingAs($wsA['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $wsA['tenantId'])
            ->withHeader('X-Branch-ID', (string) $wsA['branch1Id'])
            ->getJson("/api/v2/pos/history?start_date={$todayStr}&end_date={$todayStr}")
            ->assertStatus(200);
        $idsToday = collect($resToday->json('data'))->pluck('id')->all();
        $this->assertContains($saleTodayId, $idsToday);
        $this->assertNotContains($sale5dId, $idsToday);
        $this->assertNotContains($sale20dId, $idsToday);
        $this->assertNotContains($saleTenantBId, $idsToday);

        // Pastikan atribut detail transaksi lengkap
        $firstRow = $resToday->json('data.0');
        $this->assertArrayHasKey('invoice_number', $firstRow);
        $this->assertArrayHasKey('payment_method_label', $firstRow);
        $this->assertArrayHasKey('payment_status', $firstRow);
        $this->assertArrayHasKey('grand_total', $firstRow);
        $this->assertArrayHasKey('items', $firstRow);
        $this->assertNotEmpty($firstRow['items']);

        // 2. Filter 7 Hari Terakhir
        $last7Start = now()->setTimezone('Asia/Jakarta')->subDays(6)->toDateString();
        $resLast7 = $this->actingAs($wsA['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $wsA['tenantId'])
            ->withHeader('X-Branch-ID', (string) $wsA['branch1Id'])
            ->getJson("/api/v2/pos/history?start_date={$last7Start}&end_date={$todayStr}")
            ->assertStatus(200);
        $idsLast7 = collect($resLast7->json('data'))->pluck('id')->all();
        $this->assertContains($saleTodayId, $idsLast7);
        $this->assertContains($sale5dId, $idsLast7);
        $this->assertNotContains($sale20dId, $idsLast7);

        // 3. Filter Rentang Tanggal spesifik (20 hari lalu saja)
        $resRange = $this->actingAs($wsA['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $wsA['tenantId'])
            ->withHeader('X-Branch-ID', (string) $wsA['branch1Id'])
            ->getJson("/api/v2/pos/history?start_date={$twentyDaysAgoStr}&end_date={$twentyDaysAgoStr}")
            ->assertStatus(200);
        $idsRange = collect($resRange->json('data'))->pluck('id')->all();
        $this->assertContains($sale20dId, $idsRange);
        $this->assertNotContains($saleTodayId, $idsRange);

        // 4. Kompatibilitas parameter lama `date` & `search`
        $resLegacyDate = $this->actingAs($wsA['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $wsA['tenantId'])
            ->withHeader('X-Branch-ID', (string) $wsA['branch1Id'])
            ->getJson("/api/v2/pos/history?date={$fiveDaysAgoStr}&search=" . urlencode("INV-5DAY-{$sfx}"))
            ->assertStatus(200);
        $idsLegacy = collect($resLegacyDate->json('data'))->pluck('id')->all();
        $this->assertEquals([$sale5dId], $idsLegacy);

        // 5. Validasi tanggal: start_date > end_date -> 422; format salah -> 422
        $this->actingAs($wsA['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $wsA['tenantId'])
            ->withHeader('X-Branch-ID', (string) $wsA['branch1Id'])
            ->getJson("/api/v2/pos/history?start_date={$todayStr}&end_date={$fiveDaysAgoStr}")
            ->assertStatus(422);

        $this->actingAs($wsA['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $wsA['tenantId'])
            ->withHeader('X-Branch-ID', (string) $wsA['branch1Id'])
            ->getJson('/api/v2/pos/history?start_date=04-12-2026')
            ->assertStatus(422);

        // 6. Isolasi cabang & tenant: kasir Cabang 1 tidak bisa akses Cabang 2 atau Tenant B
        $cashier = User::factory()->create([
            'name' => "Cashier 3C {$sfx}",
            'email' => "cashier-3c-{$sfx}@example.test",
            'role' => 'cashier',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $wsA['tenantId'],
            'user_id' => $cashier->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_branch_access')->insert([
            'tenant_id' => $wsA['tenantId'],
            'user_id' => $cashier->id,
            'branch_id' => $wsA['branch1Id'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($cashier, 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $wsA['tenantId'])
            ->withHeader('X-Branch-ID', (string) $wsA['branch2Id'])
            ->getJson('/api/v2/pos/history')
            ->assertStatus(403);

        $this->actingAs($wsB['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $wsB['tenantId'])
            ->withHeader('X-Branch-ID', (string) $wsA['branch1Id'])
            ->getJson('/api/v2/pos/history')
            ->assertStatus(403);
    }

    public function test_7_db_unique_constraint_prevents_concurrent_duplicate_uuid_and_retry_returns_first_sale(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $ws = $this->createTenantPosWorkspace($sfx);

        // 1. Verifikasi tabel sales memiliki UNIQUE index uq_sales_tenant_offline_uuid(tenant_id, offline_sale_uuid)
        $uniqueIndexRows = DB::select("SHOW INDEX FROM sales WHERE Key_name = 'uq_sales_tenant_offline_uuid'");
        $this->assertCount(2, $uniqueIndexRows);
        $this->assertEquals(0, (int) $uniqueIndexRows[0]->Non_unique);
        $this->assertEquals(['tenant_id', 'offline_sale_uuid'], [
            $uniqueIndexRows[0]->Column_name,
            $uniqueIndexRows[1]->Column_name,
        ]);

        // 2. Uji non-UUID >36 karakter dinormalisasi deterministik ke CHAR(36) & tetap idempoten pada retry respons hilang
        $longCustomId = 'POS-RETRY-CUSTOM-ID-' . $sfx . '-VERY-LONG-IDENTIFIER';
        $payload = [
            'offline_sale_id' => $longCustomId,
            'branch_id' => $ws['branch1Id'],
            'items' => [[
                'product_variant_id' => $ws['variant']->id,
                'quantity' => 3,
                'unit_price' => 15000,
            ]],
            'payments' => [[
                'payment_method_id' => $ws['cashMethodId'],
                'tender_amount' => 50000,
            ]],
        ];

        $first = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->withHeader('X-Branch-ID', (string) $ws['branch1Id'])
            ->postJson('/api/v2/pos/checkout', $payload)
            ->assertStatus(201);

        $storedUuid = (string) $first->json('data.offline_sale_uuid');
        $this->assertTrue(Str::isUuid($storedUuid));
        $this->assertEquals(36, strlen($storedUuid));

        // Simulasikan retry setelah timeout/respons gagal diterima frontend
        $retry = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->withHeader('X-Branch-ID', (string) $ws['branch1Id'])
            ->postJson('/api/v2/pos/checkout', $payload)
            ->assertStatus(201);

        $this->assertEquals($first->json('data.id'), $retry->json('data.id'));
        $this->assertEquals($first->json('data.invoice_number'), $retry->json('data.invoice_number'));

        // Pastikan stok hanya terpotong 1 kali (25 -> 22)
        $remaining = (float) DB::table('inventory_balances')
            ->where('tenant_id', $ws['tenantId'])
            ->where('warehouse_id', $ws['warehouse1Id'])
            ->where('product_variant_id', $ws['variant']->id)
            ->value('available_qty');
        $this->assertEquals(22.0, $remaining);

        // 3. Pastikan constraint level DB menolak insert duplikat (tenant_id, offline_sale_uuid)
        $duplicateRejectedByDb = false;
        try {
            DB::table('sales')->insert([
                'tenant_id' => $ws['tenantId'],
                'branch_id' => $ws['branch1Id'],
                'warehouse_id' => $ws['warehouse1Id'],
                'user_id' => $ws['owner']->id,
                'invoice_number' => 'INV-DUP-CHECK-' . $sfx,
                'offline_sale_uuid' => $storedUuid,
                'order_type' => 'pos',
                'sale_date' => now(),
                'subtotal' => 15000,
                'grand_total' => 15000,
                'paid_amount' => 15000,
                'payment_status' => 'paid',
                'status' => 'completed',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            $duplicateRejectedByDb = true;
        }
        $this->assertTrue($duplicateRejectedByDb, 'Database unique constraint wajib menolak duplikasi (tenant_id, offline_sale_uuid).');
    }

    public function test_8_history_date_boundaries_respect_tenant_timezone_midnight_end_of_day_7days_and_branch_isolation(): void
    {
        $sfx = substr((string) uniqid(), -6);
        // Gunakan timezone tenant Asia/Makassar (UTC+8) sementara app timezone Asia/Jakarta (UTC+7)
        $ws = $this->createTenantPosWorkspace("tz{$sfx}", 'Asia/Makassar');
        $appTz = (string) config('app.timezone', 'Asia/Jakarta');

        $insertAtTenantTime = function (string $inv, string $tenantLocalDateTime, int $branchId, int $whId) use ($ws, $appTz): int {
            $dbTime = \Carbon\Carbon::createFromFormat('Y-m-d H:i:s', $tenantLocalDateTime, 'Asia/Makassar')
                ->setTimezone($appTz)
                ->format('Y-m-d H:i:s');

            $saleId = DB::table('sales')->insertGetId([
                'tenant_id' => $ws['tenantId'],
                'branch_id' => $branchId,
                'warehouse_id' => $whId,
                'user_id' => $ws['owner']->id,
                'invoice_number' => $inv,
                'order_type' => 'pos',
                'sale_date' => $dbTime,
                'subtotal' => 20000,
                'discount_amount' => 0,
                'tax_amount' => 0,
                'grand_total' => 20000,
                'paid_amount' => 20000,
                'change_amount' => 0,
                'payment_status' => 'paid',
                'status' => 'completed',
                'created_at' => $dbTime,
                'updated_at' => $dbTime,
            ]);

            DB::table('sale_items')->insert([
                'tenant_id' => $ws['tenantId'],
                'sale_id' => $saleId,
                'product_variant_id' => $ws['variant']->id,
                'unit_id' => $ws['variant']->base_unit_id,
                'product_name' => 'Kopi Susu Gula Aren',
                'quantity' => 1,
                'unit_price' => 20000,
                'subtotal' => 20000,
                'total' => 20000,
                'created_at' => $dbTime,
                'updated_at' => $dbTime,
            ]);

            return $saleId;
        };

        $targetDate = '2026-11-10';
        $prevDate = '2026-11-09';
        $nextDate = '2026-11-11';
        $dayMinus6 = '2026-11-04';
        $dayMinus7 = '2026-11-03';

        // Batas tepat waktu tenant Asia/Makassar (UTC+8):
        // Note: 2026-11-10 00:00:00 WITA = 2026-11-09 23:00:00 WIB (masih 2026-11-09 di WIB, tapi 2026-11-10 di WITA!)
        $salePrevLateId = $insertAtTenantTime("INV-PREV-2359-{$sfx}", "{$prevDate} 23:59:59", $ws['branch1Id'], $ws['warehouse1Id']);
        $saleStartMidnightId = $insertAtTenantTime("INV-TGT-0000-{$sfx}", "{$targetDate} 00:00:00", $ws['branch1Id'], $ws['warehouse1Id']);
        $saleEndNightId = $insertAtTenantTime("INV-TGT-2359-{$sfx}", "{$targetDate} 23:59:59", $ws['branch1Id'], $ws['warehouse1Id']);
        $saleNextMidnightId = $insertAtTenantTime("INV-NEXT-0000-{$sfx}", "{$nextDate} 00:00:00", $ws['branch1Id'], $ws['warehouse1Id']);
        $saleBranch2SameTimeId = $insertAtTenantTime("INV-BR2-{$sfx}", "{$targetDate} 12:00:00", $ws['branch2Id'], $ws['warehouse2Id']);

        // Untuk uji rentang 7 hari kalender (H-6 s/d H: 2026-11-04 s/d 2026-11-10)
        $saleDayMinus7LateId = $insertAtTenantTime("INV-D7-2359-{$sfx}", "{$dayMinus7} 23:59:59", $ws['branch1Id'], $ws['warehouse1Id']);
        $saleDayMinus6MidnightId = $insertAtTenantTime("INV-D6-0000-{$sfx}", "{$dayMinus6} 00:00:00", $ws['branch1Id'], $ws['warehouse1Id']);

        // 1. Query tepat untuk targetDate (2026-11-10): wajib mencakup 00:00:00 & 23:59:59 WITA, tanpa bocor hari sebelum/sesudah atau cabang 2
        $resDay = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->withHeader('X-Branch-ID', (string) $ws['branch1Id'])
            ->getJson("/api/v2/pos/history?start_date={$targetDate}&end_date={$targetDate}")
            ->assertStatus(200);

        $idsDay = collect($resDay->json('data'))->pluck('id')->all();
        $this->assertContains($saleStartMidnightId, $idsDay);
        $this->assertContains($saleEndNightId, $idsDay);
        $this->assertNotContains($salePrevLateId, $idsDay);
        $this->assertNotContains($saleNextMidnightId, $idsDay);
        $this->assertNotContains($saleBranch2SameTimeId, $idsDay);

        // 2. Query 7 hari kalender inklusif (2026-11-04 s/d 2026-11-10): wajib mencakup H-6 00:00:00 s/d H 23:59:59 tanpa H-7 23:59:59 atau H+1 00:00:00
        $res7d = $this->actingAs($ws['owner'], 'sanctum')
            ->withHeader('X-Tenant-ID', (string) $ws['tenantId'])
            ->withHeader('X-Branch-ID', (string) $ws['branch1Id'])
            ->getJson("/api/v2/pos/history?start_date={$dayMinus6}&end_date={$targetDate}")
            ->assertStatus(200);

        $ids7d = collect($res7d->json('data'))->pluck('id')->all();
        $this->assertContains($saleDayMinus6MidnightId, $ids7d);
        $this->assertContains($saleStartMidnightId, $ids7d);
        $this->assertContains($saleEndNightId, $ids7d);
        $this->assertNotContains($saleDayMinus7LateId, $ids7d);
        $this->assertNotContains($saleNextMidnightId, $ids7d);
        $this->assertNotContains($saleBranch2SameTimeId, $ids7d);
    }
}
