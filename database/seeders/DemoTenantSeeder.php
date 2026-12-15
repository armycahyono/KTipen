<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DemoTenantSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('DemoTenantSeeder dilewati di lingkungan produksi.');
            return;
        }

        // 1. Buat User Owner & Kasir
        $owner = User::updateOrCreate(
            ['email' => 'owner@salampos.id'],
            [
                'name' => 'Ahmad Fauzi (Owner)',
                'phone' => '081234567890',
                'password' => Hash::make('password123'),
                'status' => 'active',
                'email_verified_at' => now(),
            ]
        );

        $cashier = User::updateOrCreate(
            ['email' => 'kasir@salampos.id'],
            [
                'name' => 'Budi Santoso (Kasir)',
                'phone' => '081298765432',
                'password' => Hash::make('password123'),
                'role' => 'cashier',
                'status' => 'active',
                'email_verified_at' => now(),
            ]
        );

        $admin = User::updateOrCreate(
            ['email' => 'admin@salampos.id'],
            [
                'name' => 'Siti Aminah (Admin Toko)',
                'phone' => '081233445566',
                'password' => Hash::make('password123'),
                'role' => 'admin',
                'status' => 'active',
                'email_verified_at' => now(),
            ]
        );

        // 2. Buat Tenant Demo
        DB::table('tenants')->updateOrInsert(
            ['slug' => 'demo-store'],
            [
                'name' => 'SalamPOS Demo Supermarket',
                'business_code' => 'SLM-DEMO-01',
                'owner_user_id' => $owner->id,
                'email' => 'contact@salampos.id',
                'phone' => '0215551234',
                'timezone' => 'Asia/Jakarta',
                'currency' => 'IDR',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        $tenant = DB::table('tenants')->where('slug', 'demo-store')->first();

        // 3. Buat Cabang Utama & Gudang Toko
        DB::table('branches')->updateOrInsert(
            ['tenant_id' => $tenant->id, 'branch_code' => 'BR-001'],
            [
                'name' => 'Cabang Utama Jakarta',
                'branch_type' => 'store',
                'phone' => '0215551235',
                'is_main_branch' => true,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        $branch = DB::table('branches')->where('tenant_id', $tenant->id)->where('branch_code', 'BR-001')->first();

        DB::table('warehouses')->updateOrInsert(
            ['tenant_id' => $tenant->id, 'warehouse_code' => 'WH-001'],
            [
                'branch_id' => $branch->id,
                'name' => 'Gudang Toko Utama',
                'warehouse_type' => 'sales',
                'is_default' => true,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        $warehouse = DB::table('warehouses')->where('tenant_id', $tenant->id)->where('warehouse_code', 'WH-001')->first();
        $warehouseId = $warehouse->id;

        // 4. Hubungkan User ke Tenant & Hak Akses Cabang
        DB::table('tenant_users')->updateOrInsert(
            ['tenant_id' => $tenant->id, 'user_id' => $owner->id],
            ['membership_status' => 'active', 'joined_at' => now(), 'updated_at' => now()]
        );
        DB::table('tenant_users')->updateOrInsert(
            ['tenant_id' => $tenant->id, 'user_id' => $cashier->id],
            ['membership_status' => 'active', 'joined_at' => now(), 'updated_at' => now()]
        );
        DB::table('tenant_users')->updateOrInsert(
            ['tenant_id' => $tenant->id, 'user_id' => $admin->id],
            ['membership_status' => 'active', 'joined_at' => now(), 'updated_at' => now()]
        );

        DB::table('user_branch_access')->updateOrInsert(
            ['tenant_id' => $tenant->id, 'user_id' => $owner->id, 'branch_id' => $branch->id],
            ['updated_at' => now()]
        );
        DB::table('user_branch_access')->updateOrInsert(
            ['tenant_id' => $tenant->id, 'user_id' => $cashier->id, 'branch_id' => $branch->id],
            ['updated_at' => now()]
        );
        DB::table('user_branch_access')->updateOrInsert(
            ['tenant_id' => $tenant->id, 'user_id' => $admin->id, 'branch_id' => $branch->id],
            ['updated_at' => now()]
        );

        // 5. Roles & Assignments
        DB::table('roles')->updateOrInsert(
            ['tenant_id' => $tenant->id, 'name' => 'admin'],
            ['description' => 'Administrator Tenant', 'is_system' => true, 'updated_at' => now()]
        );
        DB::table('roles')->updateOrInsert(
            ['tenant_id' => $tenant->id, 'name' => 'cashier'],
            ['description' => 'Kasir Operasional POS', 'is_system' => true, 'updated_at' => now()]
        );

        $roleAdmin = DB::table('roles')->where('tenant_id', $tenant->id)->where('name', 'admin')->first();
        $roleCashier = DB::table('roles')->where('tenant_id', $tenant->id)->where('name', 'cashier')->first();

        DB::table('user_role_assignments')->updateOrInsert(
            ['tenant_id' => $tenant->id, 'user_id' => $owner->id, 'role_id' => $roleAdmin->id],
            ['branch_id' => $branch->id, 'updated_at' => now()]
        );
        DB::table('user_role_assignments')->updateOrInsert(
            ['tenant_id' => $tenant->id, 'user_id' => $admin->id, 'role_id' => $roleAdmin->id],
            ['branch_id' => $branch->id, 'updated_at' => now()]
        );
        DB::table('user_role_assignments')->updateOrInsert(
            ['tenant_id' => $tenant->id, 'user_id' => $cashier->id, 'role_id' => $roleCashier->id],
            ['branch_id' => $branch->id, 'updated_at' => now()]
        );

        // 6. MODUL 2: Satuan, Kategori, Produk, Varian, Multi-Tier Pricing & Saldo Stok Awal
        $unitsData = [
            ['symbol' => 'PCS', 'name' => 'Pieces', 'category' => 'quantity'],
            ['symbol' => 'BTL', 'name' => 'Botol', 'category' => 'quantity'],
            ['symbol' => 'CUP', 'name' => 'Cup', 'category' => 'quantity'],
            ['symbol' => 'BKS', 'name' => 'Bungkus', 'category' => 'quantity'],
            ['symbol' => 'PCH', 'name' => 'Pouch', 'category' => 'quantity'],
            ['symbol' => 'SAK', 'name' => 'Sak / Karung', 'category' => 'quantity'],
        ];

        $unitMap = [];
        foreach ($unitsData as $u) {
            DB::table('units')->updateOrInsert(
                ['tenant_id' => $tenant->id, 'unit_symbol' => $u['symbol']],
                ['unit_name' => $u['name'], 'unit_category' => $u['category'], 'is_active' => true, 'updated_at' => now()]
            );
            $unitMap[$u['symbol']] = DB::table('units')->where('tenant_id', $tenant->id)->where('unit_symbol', $u['symbol'])->value('id');
        }

        $categoriesData = [
            ['slug' => 'minuman', 'name' => 'Minuman'],
            ['slug' => 'makanan', 'name' => 'Makanan'],
            ['slug' => 'sembako', 'name' => 'Sembako'],
            ['slug' => 'snack', 'name' => 'Snack'],
        ];

        $catMap = [];
        foreach ($categoriesData as $c) {
            DB::table('product_categories')->updateOrInsert(
                ['tenant_id' => $tenant->id, 'slug' => $c['slug']],
                ['name' => $c['name'], 'is_active' => true, 'updated_at' => now()]
            );
            $catMap[$c['name']] = DB::table('product_categories')->where('tenant_id', $tenant->id)->where('slug', $c['slug'])->value('id');
        }

        // Price List Default
        DB::table('price_lists')->updateOrInsert(
            ['tenant_id' => $tenant->id, 'code' => 'PL-RETAIL'],
            ['name' => 'Harga Retail Toko', 'currency' => 'IDR', 'is_active' => true, 'updated_at' => now()]
        );
        $priceList = DB::table('price_lists')->where('tenant_id', $tenant->id)->where('code', 'PL-RETAIL')->first();

        // 6 Produk Resmi POS
        $demoProducts = [
            [
                'code' => 'PRD-001',
                'name' => 'Air Mineral Pegunungan 600ml',
                'category' => 'Minuman',
                'variant_name' => 'Standar 600ml',
                'unit' => 'BTL',
                'sku' => 'SKU-MINERAL-600',
                'barcode' => '8991234567890',
                'price' => 5000,
                'wholesale_qty' => 10,
                'wholesale_price' => 4500,
                'stock' => 35,
                'mac' => 3000,
            ],
            [
                'code' => 'PRD-002',
                'name' => 'Kopi Susu Gula Aren 250ml',
                'category' => 'Minuman',
                'variant_name' => 'Dingin Regular',
                'unit' => 'CUP',
                'sku' => 'SKU-KOPI-AREN',
                'barcode' => '8992345678901',
                'price' => 18000,
                'wholesale_qty' => 10,
                'wholesale_price' => 16500,
                'stock' => 24,
                'mac' => 11000,
            ],
            [
                'code' => 'PRD-003',
                'name' => 'Roti Gandum Utuh Organic',
                'category' => 'Makanan',
                'variant_name' => 'Kemasan 400gr',
                'unit' => 'BKS',
                'sku' => 'SKU-ROTI-GANDUM',
                'barcode' => '8993456789012',
                'price' => 22000,
                'wholesale_qty' => 5,
                'wholesale_price' => 20000,
                'stock' => 15,
                'mac' => 14500,
            ],
            [
                'code' => 'PRD-004',
                'name' => 'Minyak Goreng Sawit 2L',
                'category' => 'Sembako',
                'variant_name' => 'Pouch 2 Liter',
                'unit' => 'PCH',
                'sku' => 'SKU-MINYAK-2L',
                'barcode' => '8994567890123',
                'price' => 34000,
                'wholesale_qty' => 6,
                'wholesale_price' => 32500,
                'stock' => 48,
                'mac' => 28000,
            ],
            [
                'code' => 'PRD-005',
                'name' => 'Beras Premium Ramos 5kg',
                'category' => 'Sembako',
                'variant_name' => 'Sak 5kg',
                'unit' => 'SAK',
                'sku' => 'SKU-BERAS-5KG',
                'barcode' => '8995678901234',
                'price' => 74000,
                'wholesale_qty' => 4,
                'wholesale_price' => 71000,
                'stock' => 30,
                'mac' => 62000,
            ],
            [
                'code' => 'PRD-006',
                'name' => 'Keripik Kentang Balado 150gr',
                'category' => 'Snack',
                'variant_name' => 'Spicy Level 3',
                'unit' => 'BKS',
                'sku' => 'SKU-KERIPIK-BALADO',
                'barcode' => '8996789012345',
                'price' => 12500,
                'wholesale_qty' => 10,
                'wholesale_price' => 11000,
                'stock' => 40,
                'mac' => 8000,
            ],
        ];

        foreach ($demoProducts as $dp) {
            $catId = $catMap[$dp['category']] ?? array_values($catMap)[0];
            $unitId = $unitMap[$dp['unit']] ?? $unitMap['PCS'];

            DB::table('products')->updateOrInsert(
                ['tenant_id' => $tenant->id, 'product_code' => $dp['code']],
                [
                    'product_category_id' => $catId,
                    'product_name' => $dp['name'],
                    'slug' => Str::slug($dp['name']),
                    'product_type' => 'goods',
                    'is_active' => true,
                    'created_by' => $owner->id,
                    'updated_at' => now(),
                ]
            );
            $pId = DB::table('products')->where('tenant_id', $tenant->id)->where('product_code', $dp['code'])->value('id');

            DB::table('product_variants')->updateOrInsert(
                ['tenant_id' => $tenant->id, 'sku' => $dp['sku']],
                [
                    'product_id' => $pId,
                    'variant_name' => $dp['variant_name'],
                    'base_unit_id' => $unitId,
                    'is_default' => true,
                    'is_active' => true,
                    'updated_at' => now(),
                ]
            );
            $varId = DB::table('product_variants')->where('tenant_id', $tenant->id)->where('sku', $dp['sku'])->value('id');

            DB::table('product_barcodes')->updateOrInsert(
                ['tenant_id' => $tenant->id, 'barcode' => $dp['barcode']],
                [
                    'product_variant_id' => $varId,
                    'unit_id' => $unitId,
                    'barcode_type' => 'EAN13',
                    'is_primary' => true,
                    'updated_at' => now(),
                ]
            );

            // Tier 1 (Retail Standard)
            DB::table('price_list_items')->updateOrInsert(
                ['tenant_id' => $tenant->id, 'price_list_id' => $priceList->id, 'product_variant_id' => $varId, 'min_quantity' => 1],
                ['unit_id' => $unitId, 'max_quantity' => $dp['wholesale_qty'] - 1, 'unit_price' => $dp['price'], 'updated_at' => now()]
            );
            // Tier 2 (Wholesale / Grosir)
            DB::table('price_list_items')->updateOrInsert(
                ['tenant_id' => $tenant->id, 'price_list_id' => $priceList->id, 'product_variant_id' => $varId, 'min_quantity' => $dp['wholesale_qty']],
                ['unit_id' => $unitId, 'max_quantity' => null, 'unit_price' => $dp['wholesale_price'], 'updated_at' => now()]
            );

            // Saldo Stok Fisik & Biaya Rata-Rata (MAC)
            DB::table('inventory_balances')->updateOrInsert(
                ['tenant_id' => $tenant->id, 'warehouse_id' => $warehouseId ?? 1, 'product_variant_id' => $varId, 'warehouse_location_id' => null],
                [
                    'on_hand_qty' => $dp['stock'],
                    'reserved_qty' => 0.0,
                    'available_qty' => $dp['stock'],
                    'min_stock_qty' => 5.0,
                    'updated_at' => now(),
                ]
            );

            DB::table('inventory_cost_balances')->updateOrInsert(
                ['tenant_id' => $tenant->id, 'warehouse_id' => $warehouseId ?? 1, 'product_variant_id' => $varId],
                [
                    'total_quantity' => $dp['stock'],
                    'total_value' => $dp['stock'] * $dp['mac'],
                    'moving_average_cost' => $dp['mac'],
                    'last_calculated_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }

        // 7. MODUL 7: CRM Master Pelanggan (Umum / Guest, Retail, & B2B)
        DB::table('customers')->updateOrInsert(
            ['tenant_id' => $tenant->id, 'customer_code' => 'CUST-GUEST'],
            [
                'customer_type' => 'individual',
                'name' => 'Pelanggan Umum',
                'display_name' => 'Guest',
                'is_general_guest' => true,
                'is_active' => true,
                'updated_at' => now(),
            ]
        );

        DB::table('customers')->updateOrInsert(
            ['tenant_id' => $tenant->id, 'customer_code' => 'CUST-001'],
            [
                'customer_type' => 'business',
                'name' => 'PT Maju Makmur Sejahtera',
                'display_name' => 'PT Maju Makmur',
                'phone' => '081122334455',
                'phone_last4' => '4455',
                'email' => 'finance@majumakmur.co.id',
                'tax_number' => '01.234.567.8-012.000',
                'is_general_guest' => false,
                'is_active' => true,
                'updated_at' => now(),
            ]
        );
        $custB2B = DB::table('customers')->where('tenant_id', $tenant->id)->where('customer_code', 'CUST-001')->first();

        DB::table('customer_credit_profiles')->updateOrInsert(
            ['tenant_id' => $tenant->id, 'customer_id' => $custB2B->id],
            [
                'credit_limit' => 10000000, // Rp 10.000.000 Plafon
                'payment_term_days' => 30,
                'allow_overdue_sales' => false,
                'status' => 'active',
                'approved_by' => $owner->id,
                'approved_at' => now(),
                'updated_at' => now(),
            ]
        );

        // 8. MODUL 9: Pajak (PPN 11%) & Aturan Pembulatan Kasir
        DB::table('tax_categories')->updateOrInsert(
            ['tenant_id' => $tenant->id, 'code' => 'PPN'],
            ['name' => 'Pajak Pertambahan Nilai', 'description' => 'Pajak Pertambahan Nilai Standar', 'is_active' => true, 'updated_at' => now()]
        );
        $taxCategory = DB::table('tax_categories')->where('tenant_id', $tenant->id)->where('code', 'PPN')->first();

        DB::table('tax_rates')->updateOrInsert(
            ['tenant_id' => $tenant->id, 'tax_category_id' => $taxCategory->id, 'name' => 'PPN 11%'],
            ['rate' => 11.0000, 'is_active' => true, 'updated_at' => now()]
        );
        $taxRate = DB::table('tax_rates')->where('tenant_id', $tenant->id)->where('tax_category_id', $taxCategory->id)->first();

        DB::table('tax_rules')->updateOrInsert(
            ['tenant_id' => $tenant->id, 'tax_rate_id' => $taxRate->id, 'name' => 'Aturan PPN Standar'],
            ['scope' => 'sales', 'is_inclusive' => false, 'priority' => 1, 'is_compound' => false, 'is_active' => true, 'updated_at' => now()]
        );

        DB::table('calculation_rounding_rules')->updateOrInsert(
            ['tenant_id' => $tenant->id, 'currency_code' => 'IDR'],
            [
                'branch_id' => $branch->id,
                'rounding_method' => 'nearest',
                'rounding_unit' => 100.0000,
                'apply_to_cash_only' => true,
                'is_active' => true,
                'updated_at' => now(),
            ]
        );

        // 9. MODUL 5: Master Supplier Rekanan
        DB::table('suppliers')->updateOrInsert(
            ['tenant_id' => $tenant->id, 'code' => 'SUPP-001'],
            [
                'name' => 'PT Sumber Pangan Abadi',
                'company_name' => 'PT Sumber Pangan Abadi',
                'phone' => '0218889999',
                'email' => 'sales@sumberpangan.co.id',
                'payment_terms_days' => 30,
                'is_active' => true,
                'updated_at' => now(),
            ]
        );

        // 10. MODUL 3: Cash Registers & Payment Methods
        DB::table('cash_registers')->updateOrInsert(
            ['tenant_id' => $tenant->id, 'code' => 'REG-01'],
            [
                'branch_id' => $branch->id,
                'name' => 'Laci Kasir Utama 01',
                'is_active' => true,
                'updated_at' => now(),
            ]
        );

        $paymentMethods = [
            ['code' => 'CASH', 'name' => 'Tunai (Cash)', 'type' => 'cash', 'is_cash' => true, 'sort_order' => 1],
            ['code' => 'TRANSFER', 'name' => 'Transfer Bank BCA', 'type' => 'bank_transfer', 'is_cash' => false, 'sort_order' => 2],
            ['code' => 'QRIS', 'name' => 'QRIS Statis/Dinamis', 'type' => 'qr', 'is_cash' => false, 'sort_order' => 3],
            ['code' => 'TEMPO', 'name' => 'Tempo / Kredit B2B', 'type' => 'credit_tempo', 'is_cash' => false, 'sort_order' => 4],
        ];

        foreach ($paymentMethods as $pm) {
            DB::table('payment_methods')->updateOrInsert(
                ['tenant_id' => $tenant->id, 'code' => $pm['code']],
                [
                    'name' => $pm['name'],
                    'type' => $pm['type'],
                    'is_cash' => $pm['is_cash'],
                    'sort_order' => $pm['sort_order'],
                    'is_active' => true,
                    'updated_at' => now(),
                ]
            );
        }

        // 11. MODUL 6: SAK EMKM Chart of Accounts (COA) & Mappings
        $coaService = app(\App\Modules\Finance\Application\Services\StandardCoaService::class);
        $coaService->setupStandardAccounts($tenant->id, $branch->id);

        // 12. MODUL 8: Omnichannel Sales Channels & Online Store
        DB::table('sales_channels')->updateOrInsert(
            ['tenant_id' => $tenant->id, 'code' => 'POS-STORE'],
            ['name' => 'Kanal Kasir Toko Fisik', 'channel_type' => 'pos', 'is_active' => true, 'updated_at' => now()]
        );
        DB::table('sales_channels')->updateOrInsert(
            ['tenant_id' => $tenant->id, 'code' => 'WEBSTORE'],
            ['name' => 'Webstore SalamPOS', 'channel_type' => 'webstore', 'is_active' => true, 'updated_at' => now()]
        );

        DB::table('online_stores')->updateOrInsert(
            ['slug' => 'salampos-official-store'],
            [
                'tenant_id' => $tenant->id,
                'name' => 'Official Webstore SalamPOS',
                'domain' => 'shop.salampos.id',
                'is_published' => true,
                'updated_at' => now(),
            ]
        );
    }
}
