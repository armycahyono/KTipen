<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\SaaS\Application\Services\ExperienceConfigurationService;
use App\Modules\SaaS\Application\Services\TenantProvisioningService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BusinessCategoryAndOperationalSettingsSeparationTest extends TestCase
{
    private static bool $migrated = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('ktipen_platform_test', (string) config('database.connections.platform.database'));
        $this->assertSame('ktipen_operational_test', (string) config('database.connections.operational.database'));

        if (!self::$migrated) {
            Artisan::call('migrate:fresh', [
                '--database' => 'platform',
                '--path' => 'database/migrations/platform',
                '--force' => true,
            ]);
            Artisan::call('migrate:fresh', [
                '--database' => 'operational',
                '--path' => 'database/migrations/operational',
                '--force' => true,
            ]);
            Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\PlatformSeeder']);
            Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\OperationalSeeder']);
            self::$migrated = true;
        }
    }

    private function provisionTenant(string $suffix): array
    {
        $res = app(TenantProvisioningService::class)->registerAndProvision([
            'owner_name' => "Owner {$suffix}",
            'store_name' => "Toko {$suffix}",
            'email' => "owner.{$suffix}." . uniqid() . '@ktipen.test',
            'password' => 'SecretPass123!',
            'plan_code' => 'PRO',
        ]);
        $res['token'] = $res['user']->createToken("owner-{$suffix}")->plainTextToken;

        return $res;
    }

    private function headers(string $token, int $tenantId, ?int $branchId = null): array
    {
        $h = [
            'Authorization' => "Bearer {$token}",
            'X-Tenant-Id' => (string) $tenantId,
            'Accept' => 'application/json',
        ];
        if ($branchId !== null) {
            $h['X-Branch-Id'] = (string) $branchId;
        }
        return $h;
    }

    public function test_business_category_and_experience_mode_are_independent_across_all_combinations(): void
    {
        $p = $this->provisionTenant('indep');
        $tenantId = (int) $p['tenant']->id;
        $branchId = (int) $p['branch']->id;
        $headers = $this->headers($p['token'], $tenantId, $branchId);

        // Aktifkan 1 pengaturan operasional secara mandiri
        $this->withHeaders($headers)
            ->putJson('/api/v1/saas/store-settings/pos', [
                'enable_table_management' => false,
                'enable_dine_in_takeaway' => true,
                'enable_kitchen_orders' => false,
                'enable_multi_unit' => true,
                'recipient_mode' => 'optional',
                'allow_negative_stock' => false,
            ])
            ->assertStatus(200);

        $categories = ['retail', 'fnb', 'fashion', 'services'];
        $modes = ['simple', 'business', 'professional'];

        foreach ($modes as $mode) {
            $this->withHeaders($headers)
                ->putJson('/api/v1/saas/experience/settings', ['experience_mode' => $mode])
                ->assertStatus(200)
                ->assertJsonPath('data.experience.mode', $mode);

            foreach ($categories as $cat) {
                $res = $this->withHeaders($headers)
                    ->putJson('/api/v1/saas/experience/settings', ['business_type' => $cat])
                    ->assertStatus(200)
                    ->assertJsonPath('data.business_type', $cat)
                    ->assertJsonPath('data.experience.mode', $mode)
                    ->assertJsonPath('data.operational_settings.enable_dine_in_takeaway', true)
                    ->assertJsonPath('data.operational_settings.enable_table_management', false)
                    ->assertJsonPath('data.operational_settings.enable_kitchen_orders', false)
                    ->assertJsonPath('data.operational_settings.enable_multi_unit', true);

                $this->assertArrayHasKey('examples', $res->json('data.business_profile'));
                $this->assertArrayHasKey('characteristics', $res->json('data.business_profile'));
                if ($cat === 'fashion') {
                    $examplesJoined = strtolower(implode(' ', $res->json('data.business_profile.examples')));
                    $this->assertStringNotContainsString('kosmetik', $examplesJoined);
                }
            }
        }
    }

    public function test_operational_settings_are_persisted_permission_checked_and_enforced_by_checkout_api(): void
    {
        $p = $this->provisionTenant('ops');
        $tenantId = (int) $p['tenant']->id;
        $branchId = (int) $p['branch']->id;
        $whId = (int) $p['warehouse']->id;
        $headers = $this->headers($p['token'], $tenantId, $branchId);

        // Set kategori ke 'fnb' -> tidak boleh otomatis menyalakan meja, dine-in, atau kitchen
        $this->withHeaders($headers)
            ->putJson('/api/v1/saas/experience/settings', ['business_type' => 'fnb'])
            ->assertStatus(200)
            ->assertJsonPath('data.operational_settings.enable_table_management', false)
            ->assertJsonPath('data.operational_settings.enable_dine_in_takeaway', false)
            ->assertJsonPath('data.operational_settings.enable_kitchen_orders', false);

        // Buat kasir tanpa hak admin -> ditolak mengubah store-settings/pos
        $cashier = User::on('operational')->create([
            'tenant_id' => $tenantId,
            'name' => 'Kasir Ops',
            'email' => 'kasir.ops.' . uniqid() . '@ktipen.test',
            'password' => Hash::make('SecretPass123!'),
            'role' => 'cashier',
            'status' => 'active',
        ]);
        DB::connection('operational')->table('tenant_users')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $cashier->id,
            'membership_status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $cashierToken = $cashier->createToken('cashier-ops')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withHeaders($this->headers($cashierToken, $tenantId, $branchId))
            ->putJson('/api/v1/saas/store-settings/pos', [
                'enable_table_management' => true,
                'enable_dine_in_takeaway' => true,
                'enable_kitchen_orders' => true,
                'enable_multi_unit' => false,
                'recipient_mode' => 'optional',
            ])
            ->assertStatus(403);
        $this->app['auth']->forgetGuards();

        // Siapkan unit, produk, shift, dan metode bayar untuk checkout
        $unitId = DB::connection('operational')->table('units')
            ->where('tenant_id', $tenantId)
            ->value('id');
        $prodRes = $this->withHeaders($headers)
            ->postJson('/api/v1/products', [
                'product_name' => 'Kopi Susu',
                'product_type' => 'goods',
                'base_unit_id' => $unitId,
                'selling_price' => 15000,
                'cost_price' => 7000,
                'opening_stock_qty' => 50,
                'opening_stock_warehouse_id' => $whId,
            ])
            ->assertStatus(201);
        $variantId = (int) $prodRes->json('data.variants.0.id');

        $shiftRes = $this->withHeaders($headers)
            ->postJson('/api/v1/shifts/open', [
                'branch_id' => $branchId,
                'opening_cash' => 100000,
            ])
            ->assertStatus(201);
        $shiftId = (int) $shiftRes->json('data.id');
        $pmId = (int) DB::connection('operational')->table('payment_methods')
            ->where('tenant_id', $tenantId)
            ->where('is_cash', true)
            ->value('id');

        // 1. Ketika Dine-In/Takeaway nonaktif, checkout dine_in maupun takeaway ditolak (422), dan order_type invalid ditolak (422)
        $this->withHeaders($headers)
            ->postJson('/api/v1/pos/checkout', [
                'branch_id' => $branchId,
                'warehouse_id' => $whId,
                'cashier_shift_id' => $shiftId,
                'order_type' => 'dine_in',
                'items' => [['product_variant_id' => $variantId, 'quantity' => 1, 'unit_price' => 15000]],
                'payments' => [['payment_method_id' => $pmId, 'amount' => 15000, 'tender_amount' => 15000]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['order_type']);

        $this->withHeaders($headers)
            ->postJson('/api/v1/pos/checkout', [
                'branch_id' => $branchId,
                'warehouse_id' => $whId,
                'cashier_shift_id' => $shiftId,
                'order_type' => 'takeaway',
                'items' => [['product_variant_id' => $variantId, 'quantity' => 1, 'unit_price' => 15000]],
                'payments' => [['payment_method_id' => $pmId, 'amount' => 15000, 'tender_amount' => 15000]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['order_type']);

        $this->withHeaders($headers)
            ->postJson('/api/v1/pos/checkout', [
                'branch_id' => $branchId,
                'warehouse_id' => $whId,
                'cashier_shift_id' => $shiftId,
                'order_type' => 'invalid_type',
                'items' => [['product_variant_id' => $variantId, 'quantity' => 1, 'unit_price' => 15000]],
                'payments' => [['payment_method_id' => $pmId, 'amount' => 15000, 'tender_amount' => 15000]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['order_type']);

        // 2. Ketika Manajemen Meja nonaktif, listTables kosong dan create/update/delete meja ditolak
        $existingTableId = DB::connection('operational')->table('restaurant_tables')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'table_number' => 'M-LEGACY',
            'section' => 'Utama',
            'capacity' => 4,
            'status' => 'available',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withHeaders($headers)
            ->getJson('/api/v1/pos/tables')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');

        $this->withHeaders($headers)
            ->postJson('/api/v1/pos/tables', [
                'branch_id' => $branchId,
                'table_number' => 'M-01',
                'capacity' => 4,
            ])
            ->assertStatus(422);

        $this->withHeaders($headers)
            ->putJson("/api/v1/pos/tables/{$existingTableId}", ['capacity' => 6])
            ->assertStatus(422);

        $this->withHeaders($headers)
            ->deleteJson("/api/v1/pos/tables/{$existingTableId}")
            ->assertStatus(422);

        // 3. Aktifkan Dine-In/Takeaway SAJA (tanpa Manajemen Meja) pada kategori 'retail'
        $this->withHeaders($headers)
            ->putJson('/api/v1/saas/experience/settings', ['business_type' => 'retail'])
            ->assertStatus(200);
        $this->withHeaders($headers)
            ->putJson('/api/v1/saas/store-settings/pos', [
                'enable_table_management' => false,
                'enable_dine_in_takeaway' => true,
                'enable_kitchen_orders' => false,
                'enable_multi_unit' => false,
                'recipient_mode' => 'optional',
            ])
            ->assertStatus(200);

        // Dine-In tanpa meja berhasil!
        $this->withHeaders($headers)
            ->postJson('/api/v1/pos/checkout', [
                'branch_id' => $branchId,
                'warehouse_id' => $whId,
                'cashier_shift_id' => $shiftId,
                'order_type' => 'dine_in',
                'items' => [['product_variant_id' => $variantId, 'quantity' => 1, 'unit_price' => 15000]],
                'payments' => [['payment_method_id' => $pmId, 'amount' => 15000, 'tender_amount' => 15000]],
            ])
            ->assertStatus(201);

        // Namun menyertakan table_number tetap ditolak karena Manajemen Meja nonaktif
        $this->withHeaders($headers)
            ->postJson('/api/v1/pos/checkout', [
                'branch_id' => $branchId,
                'warehouse_id' => $whId,
                'cashier_shift_id' => $shiftId,
                'order_type' => 'dine_in',
                'table_number' => 'M-99',
                'items' => [['product_variant_id' => $variantId, 'quantity' => 1, 'unit_price' => 15000]],
                'payments' => [['payment_method_id' => $pmId, 'amount' => 15000, 'tender_amount' => 15000]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['table_id']);

        // Pastikan konsisten ketika dibaca ulang via GET /experience/configuration dan GET /pos/context
        $this->withHeaders($headers)
            ->getJson('/api/v1/saas/experience/configuration')
            ->assertStatus(200)
            ->assertJsonPath('data.operational_settings.enable_dine_in_takeaway', true)
            ->assertJsonPath('data.operational_settings.enable_table_management', false);

        $this->withHeaders($headers)
            ->getJson('/api/v1/pos/context')
            ->assertStatus(200)
            ->assertJsonPath('data.pos_settings.enable_dine_in_takeaway', true)
            ->assertJsonPath('data.pos_settings.enable_table_management', false);

        // 4. Aktifkan Manajemen Meja -> listTables menampilkan meja, nomor meja tak terdaftar ditolak, meja cabang lain ditolak, nomor meja valid berhasil
        $this->withHeaders($headers)
            ->putJson('/api/v1/saas/store-settings/pos', [
                'enable_table_management' => true,
                'enable_dine_in_takeaway' => true,
                'enable_kitchen_orders' => false,
                'enable_multi_unit' => false,
                'recipient_mode' => 'optional',
            ])
            ->assertStatus(200);

        $this->withHeaders($headers)
            ->getJson('/api/v1/pos/tables')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        // Nomor meja tidak terdaftar ditolak 422
        $this->withHeaders($headers)
            ->postJson('/api/v1/pos/checkout', [
                'branch_id' => $branchId,
                'warehouse_id' => $whId,
                'cashier_shift_id' => $shiftId,
                'order_type' => 'dine_in',
                'table_number' => 'M-TIDAK-ADA',
                'items' => [['product_variant_id' => $variantId, 'quantity' => 1, 'unit_price' => 15000]],
                'payments' => [['payment_method_id' => $pmId, 'amount' => 15000, 'tender_amount' => 15000]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['table_number']);

        // Meja cabang lain ditolak 422
        $otherBranchId = DB::connection('operational')->table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => 'BR-02',
            'name' => 'Cabang Kedua',
            'status' => 'active',
            'is_default' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $otherTableId = DB::connection('operational')->table('restaurant_tables')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $otherBranchId,
            'table_number' => 'M-CABANG2',
            'section' => 'Utama',
            'capacity' => 4,
            'status' => 'available',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withHeaders($headers)
            ->postJson('/api/v1/pos/checkout', [
                'branch_id' => $branchId,
                'warehouse_id' => $whId,
                'cashier_shift_id' => $shiftId,
                'order_type' => 'dine_in',
                'table_id' => $otherTableId,
                'items' => [['product_variant_id' => $variantId, 'quantity' => 1, 'unit_price' => 15000]],
                'payments' => [['payment_method_id' => $pmId, 'amount' => 15000, 'tender_amount' => 15000]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['table_id']);

        // Nomor meja valid milik cabang ini (tanpa table_id) terikat ke table_id yang benar
        $validTableRes = $this->withHeaders($headers)
            ->postJson('/api/v1/pos/checkout', [
                'branch_id' => $branchId,
                'warehouse_id' => $whId,
                'cashier_shift_id' => $shiftId,
                'order_type' => 'dine_in',
                'table_number' => 'M-LEGACY',
                'items' => [['product_variant_id' => $variantId, 'quantity' => 1, 'unit_price' => 15000]],
                'payments' => [['payment_method_id' => $pmId, 'amount' => 15000, 'tender_amount' => 15000]],
            ])
            ->assertStatus(201);
        $this->assertSame('M-LEGACY', $validTableRes->json('data.table_number'));

        // order_type = pos atau takeaway tidak boleh membawa table_id / table_number, dan stok tidak berkurang saat ditolak
        $stockBeforeInvalidTable = (float) DB::connection('operational')->table('inventory_balances')
            ->where('tenant_id', $tenantId)
            ->where('warehouse_id', $whId)
            ->where('product_variant_id', $variantId)
            ->value('on_hand_qty');

        $this->withHeaders($headers)
            ->postJson('/api/v1/pos/checkout', [
                'branch_id' => $branchId,
                'warehouse_id' => $whId,
                'cashier_shift_id' => $shiftId,
                'order_type' => 'pos',
                'table_id' => $existingTableId,
                'items' => [['product_variant_id' => $variantId, 'quantity' => 1, 'unit_price' => 15000]],
                'payments' => [['payment_method_id' => $pmId, 'amount' => 15000, 'tender_amount' => 15000]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['table_id']);

        $this->withHeaders($headers)
            ->postJson('/api/v1/pos/checkout', [
                'branch_id' => $branchId,
                'warehouse_id' => $whId,
                'cashier_shift_id' => $shiftId,
                'order_type' => 'takeaway',
                'table_number' => 'M-LEGACY',
                'items' => [['product_variant_id' => $variantId, 'quantity' => 1, 'unit_price' => 15000]],
                'payments' => [['payment_method_id' => $pmId, 'amount' => 15000, 'tender_amount' => 15000]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['table_id']);

        // Mismatch table_id dan table_number ditolak 422
        $this->withHeaders($headers)
            ->postJson('/api/v1/pos/checkout', [
                'branch_id' => $branchId,
                'warehouse_id' => $whId,
                'cashier_shift_id' => $shiftId,
                'order_type' => 'dine_in',
                'table_id' => $existingTableId,
                'table_number' => 'M-LAIN',
                'items' => [['product_variant_id' => $variantId, 'quantity' => 1, 'unit_price' => 15000]],
                'payments' => [['payment_method_id' => $pmId, 'amount' => 15000, 'tender_amount' => 15000]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['table_number']);

        $stockAfterInvalidTable = (float) DB::connection('operational')->table('inventory_balances')
            ->where('tenant_id', $tenantId)
            ->where('warehouse_id', $whId)
            ->where('product_variant_id', $variantId)
            ->value('on_hand_qty');
        $this->assertSame($stockBeforeInvalidTable, $stockAfterInvalidTable);
    }

    public function test_onboarding_fnb_does_not_auto_enable_fnb_settings_or_auto_assign_pb1_tax(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $res = $this->postJson('/api/v1/auth/register-tenant', [
            'owner_name' => 'Owner Kuliner',
            'email' => "kuliner.{$sfx}@ktipen.test",
            'password' => 'SecretPass123!',
            'store_name' => "Kedai Kopi {$sfx}",
            'business_type' => 'fnb',
            'experience_mode' => 'simple',
            'plan_code' => 'BUSINESS',
            'start_trial' => true,
        ])->assertStatus(201);

        $tenantId = (int) $res->json('data.tenant.id');
        $ops = app(ExperienceConfigurationService::class)->getTenantOperationalSettings($tenantId);

        $this->assertSame('fnb', app(ExperienceConfigurationService::class)->getTenantBusinessType($tenantId));
        $this->assertSame('simple', app(ExperienceConfigurationService::class)->getTenantMode($tenantId));
        $this->assertFalse($ops['enable_table_management']);
        $this->assertFalse($ops['enable_dine_in_takeaway']);
        $this->assertFalse($ops['enable_kitchen_orders']);

        // Pastikan konfigurasi pajak awal tersimpan nonaktif dan dapat dibaca kembali via store-settings
        $token = (string) $res->json('data.token');
        $branchId = (int) $res->json('data.branch.id');
        $headers = $this->headers($token, $tenantId, $branchId);

        $this->withHeaders($headers)
            ->getJson('/api/v1/saas/store-settings')
            ->assertStatus(200)
            ->assertJsonPath('data.tax_settings.tax_enabled', false)
            ->assertJsonPath('data.tax_settings.tax_rate', 0);

        // Tenant mengaktifkan pajak 10% secara mandiri dan checkout mengikuti konfigurasi tersebut
        $this->withHeaders($headers)
            ->putJson('/api/v1/saas/store-settings/tax', [
                'tax_enabled' => true,
                'tax_name' => 'PB1',
                'tax_rate' => 10,
                'tax_inclusive' => false,
                'rounding_mode' => 0,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.tax_enabled', true)
            ->assertJsonPath('data.tax_rate', 10);

        $whId = (int) $res->json('data.warehouse.id');
        $unitId = DB::connection('operational')->table('units')->where('tenant_id', $tenantId)->value('id');
        $prodRes = $this->withHeaders($headers)->postJson('/api/v1/products', [
            'product_name' => 'Es Kopi',
            'product_type' => 'goods',
            'base_unit_id' => $unitId,
            'selling_price' => 20000,
            'cost_price' => 10000,
            'opening_stock_qty' => 10,
            'opening_stock_warehouse_id' => $whId,
        ])->assertStatus(201);
        $variantId = (int) $prodRes->json('data.variants.0.id');

        $shiftId = (int) $this->withHeaders($headers)->postJson('/api/v1/shifts/open', [
            'branch_id' => $branchId,
            'opening_cash' => 50000,
        ])->assertStatus(201)->json('data.id');

        $pmId = (int) DB::connection('operational')->table('payment_methods')
            ->where('tenant_id', $tenantId)
            ->where('is_cash', true)
            ->value('id');

        $checkoutRes = $this->withHeaders($headers)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'cashier_shift_id' => $shiftId,
            'items' => [['product_variant_id' => $variantId, 'quantity' => 1, 'unit_price' => 20000]],
            'payments' => [['payment_method_id' => $pmId, 'amount' => 22000, 'tender_amount' => 22000]],
        ])->assertStatus(201);

        $this->assertSame(2000.0, (float) $checkoutRes->json('data.tax_amount'));
        $this->assertSame(22000.0, (float) $checkoutRes->json('data.grand_total'));
    }

    public function test_tax_calculation_modes_discounts_payment_consistency_and_historical_preservation(): void
    {
        $p = $this->provisionTenant('tax');
        $tenantId = (int) $p['tenant']->id;
        $branchId = (int) $p['branch']->id;
        $whId = (int) $p['warehouse']->id;
        $headers = $this->headers($p['token'], $tenantId, $branchId);

        $unitId = DB::connection('operational')->table('units')->where('tenant_id', $tenantId)->value('id');
        $prod20k = $this->withHeaders($headers)->postJson('/api/v1/products', [
            'product_name' => 'Produk 20K',
            'product_type' => 'goods',
            'base_unit_id' => $unitId,
            'selling_price' => 20000,
            'cost_price' => 10000,
            'opening_stock_qty' => 50,
            'opening_stock_warehouse_id' => $whId,
        ])->assertStatus(201);
        $var20k = (int) $prod20k->json('data.variants.0.id');

        $prod22k = $this->withHeaders($headers)->postJson('/api/v1/products', [
            'product_name' => 'Produk 22K',
            'product_type' => 'goods',
            'base_unit_id' => $unitId,
            'selling_price' => 22000,
            'cost_price' => 10000,
            'opening_stock_qty' => 50,
            'opening_stock_warehouse_id' => $whId,
        ])->assertStatus(201);
        $var22k = (int) $prod22k->json('data.variants.0.id');

        $prod25k = $this->withHeaders($headers)->postJson('/api/v1/products', [
            'product_name' => 'Produk 25K',
            'product_type' => 'goods',
            'base_unit_id' => $unitId,
            'selling_price' => 25000,
            'cost_price' => 10000,
            'opening_stock_qty' => 50,
            'opening_stock_warehouse_id' => $whId,
        ])->assertStatus(201);
        $var25k = (int) $prod25k->json('data.variants.0.id');

        $shiftId = (int) $this->withHeaders($headers)->postJson('/api/v1/shifts/open', [
            'branch_id' => $branchId,
            'opening_cash' => 100000,
        ])->assertStatus(201)->json('data.id');

        $cashPmId = (int) DB::connection('operational')->table('payment_methods')
            ->where('tenant_id', $tenantId)->where('is_cash', true)->value('id');
        $nonCashPmId = (int) DB::connection('operational')->table('payment_methods')
            ->where('tenant_id', $tenantId)->where('is_cash', false)->value('id');

        // A. Pajak nonaktif -> tax_amount = 0, grand_total = 20.000
        $resA = $this->withHeaders($headers)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'cashier_shift_id' => $shiftId,
            'items' => [['product_variant_id' => $var20k, 'quantity' => 1, 'unit_price' => 20000]],
            'payments' => [['payment_method_id' => $cashPmId, 'tender_amount' => 20000]],
        ])->assertStatus(201);
        $saleAId = (int) $resA->json('data.id');
        $this->assertSame(0.0, (float) $resA->json('data.tax_amount'));
        $this->assertSame(20000.0, (float) $resA->json('data.grand_total'));

        // B. Pajak eksklusif 10% -> subtotal 20.000, tax_amount = 2.000, grand_total = 22.000
        $this->withHeaders($headers)->putJson('/api/v1/saas/store-settings/tax', [
            'tax_enabled' => true,
            'tax_name' => 'PPN',
            'tax_rate' => 10,
            'tax_inclusive' => false,
            'rounding_mode' => 0,
        ])->assertStatus(200);

        $resB = $this->withHeaders($headers)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'cashier_shift_id' => $shiftId,
            'items' => [['product_variant_id' => $var20k, 'quantity' => 1, 'unit_price' => 20000]],
            'payments' => [['payment_method_id' => $cashPmId, 'tender_amount' => 22000]],
        ])->assertStatus(201);
        $this->assertSame(2000.0, (float) $resB->json('data.tax_amount'));
        $this->assertSame(22000.0, (float) $resB->json('data.grand_total'));

        // D. Pengaruh diskon (item discount 2.000 + tx discount 3.000 dari 25.000 -> net 20.000 -> tax 2.000, grand_total 22.000)
        $resD = $this->withHeaders($headers)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'cashier_shift_id' => $shiftId,
            'discount_amount' => 3000,
            'items' => [['product_variant_id' => $var25k, 'quantity' => 1, 'unit_price' => 25000, 'discount_amount' => 2000]],
            'payments' => [['payment_method_id' => $cashPmId, 'tender_amount' => 22000]],
        ])->assertStatus(201);
        $this->assertSame(2000.0, (float) $resD->json('data.tax_amount'));
        $this->assertSame(22000.0, (float) $resD->json('data.grand_total'));

        // E. Konsistensi pembayaran terhadap grand_total setelah pajak (22.000)
        // Tunai kurang (hanya bayar 20.000) ditolak 422
        $this->withHeaders($headers)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'cashier_shift_id' => $shiftId,
            'items' => [['product_variant_id' => $var20k, 'quantity' => 1, 'unit_price' => 20000]],
            'payments' => [['payment_method_id' => $cashPmId, 'tender_amount' => 20000]],
        ])->assertStatus(422);

        // Non-tunai tidak sesuai grand_total (20.000 != 22.000) ditolak 422
        $this->withHeaders($headers)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'cashier_shift_id' => $shiftId,
            'items' => [['product_variant_id' => $var20k, 'quantity' => 1, 'unit_price' => 20000]],
            'payments' => [['payment_method_id' => $nonCashPmId, 'tender_amount' => 20000]],
        ])->assertStatus(422);

        // Split payment (tunai 12.000 + non-tunai 10.000 = 22.000) berhasil
        $this->withHeaders($headers)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'cashier_shift_id' => $shiftId,
            'items' => [['product_variant_id' => $var20k, 'quantity' => 1, 'unit_price' => 20000]],
            'payments' => [
                ['payment_method_id' => $cashPmId, 'tender_amount' => 12000],
                ['payment_method_id' => $nonCashPmId, 'tender_amount' => 10000],
            ],
        ])->assertStatus(201);

        // C. Pajak inklusif 10% -> harga 22.000 sudah termasuk pajak -> tax_amount = 22.000 * 10 / 110 = 2.000, grand_total = 22.000
        $this->withHeaders($headers)->putJson('/api/v1/saas/store-settings/tax', [
            'tax_enabled' => true,
            'tax_name' => 'PPN',
            'tax_rate' => 10,
            'tax_inclusive' => true,
            'rounding_mode' => 0,
        ])->assertStatus(200);

        $resC = $this->withHeaders($headers)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'cashier_shift_id' => $shiftId,
            'items' => [['product_variant_id' => $var22k, 'quantity' => 1, 'unit_price' => 22000]],
            'payments' => [['payment_method_id' => $nonCashPmId, 'tender_amount' => 22000]],
        ])->assertStatus(201);
        $this->assertSame(2000.0, (float) $resC->json('data.tax_amount'));
        $this->assertSame(22000.0, (float) $resC->json('data.grand_total'));

        // Pastikan transaksi lama (saleA) tetap memiliki tax_amount = 0 meskipun pengaturan pajak telah diubah
        $saleARow = DB::connection('operational')->table('sales')->where('id', $saleAId)->first();
        $this->assertSame(0.0, (float) $saleARow->tax_amount);
        $this->assertSame(20000.0, (float) $saleARow->grand_total);
    }

    public function test_services_category_can_create_goods_and_services_with_barcode_variants_and_multi_unit_and_preserves_data_on_category_change(): void
    {
        $p = $this->provisionTenant('srv');
        $tenantId = (int) $p['tenant']->id;
        $branchId = (int) $p['branch']->id;
        $whId = (int) $p['warehouse']->id;
        $headers = $this->headers($p['token'], $tenantId, $branchId);

        $this->withHeaders($headers)
            ->putJson('/api/v1/saas/experience/settings', ['business_type' => 'services'])
            ->assertStatus(200);

        $units = DB::connection('operational')->table('units')
            ->where('tenant_id', $tenantId)
            ->pluck('id')
            ->all();
        $baseUnitId = (int) $units[0];
        $altUnitId = (int) ($units[1] ?? $units[0]);

        // Buat produk tipe 'goods' dengan barcode, varian, dan multi-unit di kategori 'services'
        $goodsRes = $this->withHeaders($headers)
            ->postJson('/api/v1/products', [
                'product_name' => 'Detergen Laundry 1L',
                'product_type' => 'goods',
                'base_unit_id' => $baseUnitId,
                'selling_price' => 25000,
                'cost_price' => 15000,
                'barcode' => '8999990001112',
                'opening_stock_qty' => 20,
                'opening_stock_warehouse_id' => $whId,
                'variants' => [
                    ['variant_name' => 'Botol 1L', 'sku' => 'DET-1L', 'selling_price' => 25000, 'cost_price' => 15000],
                ],
                'unit_conversions' => $altUnitId !== $baseUnitId ? [
                    ['unit_id' => $altUnitId, 'conversion_factor' => 12, 'selling_price' => 280000],
                ] : [],
            ])
            ->assertStatus(201);

        $goodsId = (int) $goodsRes->json('data.id');

        // Buat juga produk tipe 'service'
        $this->withHeaders($headers)
            ->postJson('/api/v1/products', [
                'product_name' => 'Cuci Setrika Kiloan',
                'product_type' => 'service',
                'base_unit_id' => $baseUnitId,
                'selling_price' => 8000,
                'cost_price' => 2000,
            ])
            ->assertStatus(201);

        // Ubah kategori dari 'services' ke 'retail' -> data produk, harga, dan stok tidak boleh berubah
        $this->withHeaders($headers)
            ->putJson('/api/v1/saas/experience/settings', ['business_type' => 'retail'])
            ->assertStatus(200);

        $afterProduct = $this->withHeaders($headers)
            ->getJson("/api/v1/products/{$goodsId}")
            ->assertStatus(200);

        $this->assertSame('goods', $afterProduct->json('data.product_type'));
        $this->assertSame(25000.0, (float) $afterProduct->json('data.variants.0.selling_price'));
    }

    public function test_legacy_fnb_fallback_rules_are_strict_and_consistent(): void
    {
        $p = $this->provisionTenant('legacy');
        $tenantId = (int) $p['tenant']->id;
        $service = app(ExperienceConfigurationService::class);
        $opDb = DB::connection('operational');

        $putRaw = function (array $payload) use ($opDb, $tenantId): void {
            $opDb->table('tenant_settings')->updateOrInsert(
                ['tenant_id' => $tenantId, 'setting_key' => 'store_pos_settings'],
                [
                    'setting_value' => json_encode($payload, JSON_UNESCAPED_UNICODE),
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );
        };

        // 1. Tenant lama hanya memiliki enable_fnb_mode = true
        $putRaw(['enable_fnb_mode' => true]);
        $ops = $service->getTenantOperationalSettings($tenantId);
        $this->assertTrue($ops['enable_table_management']);
        $this->assertTrue($ops['enable_dine_in_takeaway']);

        // 2. Tenant lama hanya memiliki enable_fnb_mode = false
        $putRaw(['enable_fnb_mode' => false]);
        $ops = $service->getTenantOperationalSettings($tenantId);
        $this->assertFalse($ops['enable_table_management']);
        $this->assertFalse($ops['enable_dine_in_takeaway']);

        // 3. Kedua konfigurasi baru tersedia dan bernilai false (meskipun legacy true)
        $putRaw([
            'enable_table_management' => false,
            'enable_dine_in_takeaway' => false,
            'enable_fnb_mode' => true,
        ]);
        $ops = $service->getTenantOperationalSettings($tenantId);
        $this->assertFalse($ops['enable_table_management']);
        $this->assertFalse($ops['enable_dine_in_takeaway']);

        // 4. Kedua konfigurasi baru tersedia dan memiliki nilai berbeda
        $putRaw([
            'enable_table_management' => false,
            'enable_dine_in_takeaway' => true,
            'enable_fnb_mode' => false,
        ]);
        $ops = $service->getTenantOperationalSettings($tenantId);
        $this->assertFalse($ops['enable_table_management']);
        $this->assertTrue($ops['enable_dine_in_takeaway']);

        // 5. Hanya enable_table_management tersedia (false), sedangkan legacy true -> tidak memakai legacy untuk dine_in_takeaway
        $putRaw([
            'enable_table_management' => false,
            'enable_fnb_mode' => true,
        ]);
        $ops = $service->getTenantOperationalSettings($tenantId);
        $this->assertFalse($ops['enable_table_management']);
        $this->assertFalse($ops['enable_dine_in_takeaway']);

        // 6. Hanya enable_dine_in_takeaway tersedia (false), sedangkan legacy true -> tidak memakai legacy untuk table_management
        $putRaw([
            'enable_dine_in_takeaway' => false,
            'enable_fnb_mode' => true,
        ]);
        $ops = $service->getTenantOperationalSettings($tenantId);
        $this->assertFalse($ops['enable_table_management']);
        $this->assertFalse($ops['enable_dine_in_takeaway']);
    }

    public function test_checkout_preserves_pos_and_takeaway_without_tables_and_rejects_mismatched_table_atomically(): void
    {
        $p = $this->provisionTenant('chk');
        $tenantId = (int) $p['tenant']->id;
        $branchId = (int) $p['branch']->id;
        $whId = (int) $p['warehouse']->id;
        $headers = $this->headers($p['token'], $tenantId, $branchId);

        $unitId = DB::connection('operational')->table('units')->where('tenant_id', $tenantId)->value('id');
        $prodRes = $this->withHeaders($headers)->postJson('/api/v1/products', [
            'product_name' => 'Teh Tarik',
            'product_type' => 'goods',
            'base_unit_id' => $unitId,
            'selling_price' => 10000,
            'cost_price' => 4000,
            'opening_stock_qty' => 30,
            'opening_stock_warehouse_id' => $whId,
        ])->assertStatus(201);
        $variantId = (int) $prodRes->json('data.variants.0.id');

        $shiftId = (int) $this->withHeaders($headers)->postJson('/api/v1/shifts/open', [
            'branch_id' => $branchId,
            'opening_cash' => 100000,
        ])->assertStatus(201)->json('data.id');

        $pmId = (int) DB::connection('operational')->table('payment_methods')
            ->where('tenant_id', $tenantId)->where('is_cash', true)->value('id');

        // Aktifkan Dine-In/Takeaway + Manajemen Meja, dan buat 1 meja
        $this->withHeaders($headers)->putJson('/api/v1/saas/store-settings/pos', [
            'enable_table_management' => true,
            'enable_dine_in_takeaway' => true,
            'enable_kitchen_orders' => false,
            'enable_multi_unit' => false,
            'recipient_mode' => 'optional',
        ])->assertStatus(200);

        $tableRes = $this->withHeaders($headers)->postJson('/api/v1/pos/tables', [
            'branch_id' => $branchId,
            'table_number' => 'T-01',
            'capacity' => 4,
        ])->assertStatus(201);
        $tableId = (int) $tableRes->json('data.id');

        // 1. POS dengan Dine-In/Takeaway aktif tetap tersimpan sebagai order_type = pos tanpa meja
        $posRes = $this->withHeaders($headers)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'cashier_shift_id' => $shiftId,
            'order_type' => 'pos',
            'items' => [['product_variant_id' => $variantId, 'quantity' => 1, 'unit_price' => 10000]],
            'payments' => [['payment_method_id' => $pmId, 'tender_amount' => 10000]],
        ])->assertStatus(201);
        $this->assertSame('pos', $posRes->json('data.order_type'));
        $this->assertNull($posRes->json('data.table_id'));
        $this->assertNull($posRes->json('data.table_number'));

        // 2. Takeaway tersimpan tanpa informasi meja
        $takeawayRes = $this->withHeaders($headers)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'cashier_shift_id' => $shiftId,
            'order_type' => 'takeaway',
            'items' => [['product_variant_id' => $variantId, 'quantity' => 1, 'unit_price' => 10000]],
            'payments' => [['payment_method_id' => $pmId, 'tender_amount' => 10000]],
        ])->assertStatus(201);
        $this->assertSame('takeaway', $takeawayRes->json('data.order_type'));
        $this->assertNull($takeawayRes->json('data.table_id'));
        $this->assertNull($takeawayRes->json('data.table_number'));

        // 3. Dine-In dengan meja berhasil saat kedua pengaturan aktif
        $dineInWithTable = $this->withHeaders($headers)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'cashier_shift_id' => $shiftId,
            'order_type' => 'dine_in',
            'table_id' => $tableId,
            'items' => [['product_variant_id' => $variantId, 'quantity' => 1, 'unit_price' => 10000]],
            'payments' => [['payment_method_id' => $pmId, 'tender_amount' => 10000]],
        ])->assertStatus(201);
        $this->assertSame('dine_in', $dineInWithTable->json('data.order_type'));
        $this->assertSame($tableId, (int) $dineInWithTable->json('data.table_id'));
        $this->assertSame('T-01', $dineInWithTable->json('data.table_number'));

        // 4. Checkout yang ditolak tidak membuat transaksi baru dan tidak mengurangi stok
        $salesCountBefore = DB::connection('operational')->table('sales')->where('tenant_id', $tenantId)->count();
        $stockBefore = (float) DB::connection('operational')->table('inventory_balances')
            ->where('tenant_id', $tenantId)
            ->where('warehouse_id', $whId)
            ->where('product_variant_id', $variantId)
            ->value('on_hand_qty');

        $this->withHeaders($headers)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'cashier_shift_id' => $shiftId,
            'order_type' => 'pos',
            'table_id' => $tableId,
            'items' => [['product_variant_id' => $variantId, 'quantity' => 1, 'unit_price' => 10000]],
            'payments' => [['payment_method_id' => $pmId, 'tender_amount' => 10000]],
        ])->assertStatus(422);

        $salesCountAfter = DB::connection('operational')->table('sales')->where('tenant_id', $tenantId)->count();
        $stockAfter = (float) DB::connection('operational')->table('inventory_balances')
            ->where('tenant_id', $tenantId)
            ->where('warehouse_id', $whId)
            ->where('product_variant_id', $variantId)
            ->value('on_hand_qty');

        $this->assertSame($salesCountBefore, $salesCountAfter);
        $this->assertSame($stockBefore, $stockAfter);
    }
}
