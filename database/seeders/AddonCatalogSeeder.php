<?php

namespace Database\Seeders;

use App\Modules\SaaS\Domain\Models\AddonDependency;
use App\Modules\SaaS\Domain\Models\AddonEntitlement;
use App\Modules\SaaS\Domain\Models\AddonProduct;
use App\Modules\SaaS\Domain\Models\Feature;
use Illuminate\Database\Seeder;

class AddonCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(FeatureCatalogSeeder::class);

        $featuresByKey = Feature::query()->get()->keyBy('feature_key');

        $functionalAddons = [
            [
                'addon_code' => 'ADD-RESTO',
                'name' => 'Restaurant Management',
                'description' => 'Meja, status meja, pemindahan meja, dan pemesanan F&B dine-in.',
                'is_active' => true,
                'sort_order' => 10,
                'metadata' => ['implementation_status' => 'ready'],
                'features' => ['pos.fnb_tables'],
            ],
            [
                'addon_code' => 'ADD-BRANCH',
                'name' => 'Branch Pricing',
                'description' => 'Membuka pengaturan harga jual khusus per cabang toko (penambahan jumlah cabang mengikuti kuota paket atau CAP-BRANCH).',
                'is_active' => true,
                'sort_order' => 20,
                'metadata' => ['implementation_status' => 'ready'],
                'features' => ['catalog.branch_pricing'],
            ],
            [
                'addon_code' => 'ADD-WH',
                'name' => 'Advanced Inventory',
                'description' => 'Multi-warehouse, transfer stok, stock opname, reorder point, dan peringatan stok.',
                'is_active' => true,
                'sort_order' => 30,
                'metadata' => ['implementation_status' => 'ready'],
                'features' => [
                    'inventory.multi_warehouse',
                    'inventory.stock_transfer',
                    'inventory.stock_opname',
                    'inventory.reorder_point',
                ],
            ],
            [
                'addon_code' => 'ADD-CRM',
                'name' => 'Advanced CRM',
                'description' => 'Reseller, kredit pelanggan, loyalty, segmentasi, KYC, dan customer relationship.',
                'is_active' => true,
                'sort_order' => 40,
                'metadata' => ['implementation_status' => 'ready'],
                'features' => [
                    'crm.loyalty',
                    'crm.credit_limit',
                    'crm.reseller_management',
                    'crm.customer_merge',
                ],
            ],
            [
                'addon_code' => 'ADD-ACC',
                'name' => 'Accounting',
                'description' => 'COA, jurnal umum, buku besar, laba rugi, neraca, dan rekonsiliasi bank.',
                'is_active' => true,
                'sort_order' => 50,
                'metadata' => ['implementation_status' => 'ready'],
                'features' => [
                    'accounting.general_ledger',
                    'accounting.profit_loss',
                    'accounting.balance_sheet',
                    'accounting.bank_reconciliation',
                ],
            ],
            [
                'addon_code' => 'ADD-ECOM',
                'name' => 'Online Store',
                'description' => 'Toko online, katalog webstore, keranjang, checkout, dan pengelolaan pesanan.',
                'is_active' => true,
                'sort_order' => 60,
                'metadata' => ['implementation_status' => 'ready'],
                'features' => [
                    'omnichannel.online_store',
                    'omnichannel.order_queue',
                ],
            ],
            [
                'addon_code' => 'ADD-MKT',
                'name' => 'Marketplace Channel & SKU Mapping',
                'description' => 'Pengelolaan akun kanal penjualan, pemetaan SKU produk, dan pencatatan log sinkronisasi lokal (belum terhubung API marketplace eksternal).',
                'is_active' => true,
                'is_sellable' => false,
                'sort_order' => 70,
                'metadata' => [
                    'implementation_status' => 'partial',
                    'development_note' => 'Integrasi API eksternal Shopee/Tokopedia/TikTok belum diimplementasikan; fitur saat ini terbatas pada manajemen akun kanal, pemetaan SKU, dan log lokal.',
                ],
                'features' => ['omnichannel.marketplace_sync'],
            ],
            [
                'addon_code' => 'ADD-REPORT',
                'name' => 'Advanced Reporting',
                'description' => 'Dashboard lanjutan, analitik, ekspor lanjutan, dan laporan terjadwal.',
                'is_active' => true,
                'sort_order' => 80,
                'metadata' => ['implementation_status' => 'ready'],
                'features' => [
                    'reporting.inventory_reports',
                    'reporting.executive_bi',
                    'reporting.csv_export',
                    'reporting.scheduled_summary',
                ],
            ],
            [
                'addon_code' => 'ADD-AUTO',
                'name' => 'Business Automation',
                'description' => 'Otomasi, notifikasi cerdas, business rules, dan workflow.',
                'is_active' => false,
                'sort_order' => 90,
                'metadata' => [
                    'implementation_status' => 'planned',
                    'development_note' => 'Engine business rules & workflow automation belum diimplementasikan.',
                ],
                'features' => [],
            ],
            [
                'addon_code' => 'ADD-API',
                'name' => 'API & Integration',
                'description' => 'API tenant, integrasi eksternal, webhook, dan akses API developer.',
                'is_active' => false,
                'sort_order' => 100,
                'metadata' => [
                    'implementation_status' => 'planned',
                    'development_note' => 'Portal API key tenant & webhook eksternal belum diimplementasikan.',
                ],
                'features' => [],
            ],
        ];

        $capacityAddons = [
            [
                'addon_code' => 'CAP-BRANCH',
                'name' => 'Extra Branch',
                'description' => 'Tambahan kuota jumlah cabang toko aktif.',
                'unit' => 'branch',
                'entitlement_key' => 'max_branches',
                'entitlement_value' => 1,
                'is_active' => true,
                'sort_order' => 110,
                'metadata' => ['implementation_status' => 'ready', 'legacy_key' => 'addon_extra_branches'],
            ],
            [
                'addon_code' => 'CAP-WH',
                'name' => 'Extra Warehouse',
                'description' => 'Tambahan kuota jumlah gudang aktif.',
                'unit' => 'warehouse',
                'entitlement_key' => 'max_warehouses',
                'entitlement_value' => 1,
                'is_active' => true,
                'sort_order' => 120,
                'metadata' => ['implementation_status' => 'ready', 'legacy_key' => 'addon_extra_warehouses'],
            ],
            [
                'addon_code' => 'CAP-CASHIER',
                'name' => 'Extra Cashier',
                'description' => 'Tambahan kuota akun kasir / pengguna aktif.',
                'unit' => 'cashier',
                'entitlement_key' => 'max_cashiers',
                'entitlement_value' => 1,
                'is_active' => true,
                'sort_order' => 130,
                'metadata' => ['implementation_status' => 'ready', 'legacy_key' => 'addon_extra_cashiers'],
            ],
            [
                'addon_code' => 'CAP-PRODUCT',
                'name' => 'Extra Product',
                'description' => 'Tambahan kuota kapasitas SKU produk.',
                'unit' => 'product',
                'entitlement_key' => 'max_products',
                'entitlement_value' => 100,
                'is_active' => true,
                'sort_order' => 140,
                'metadata' => ['implementation_status' => 'ready', 'legacy_key' => 'addon_extra_products'],
            ],
            [
                'addon_code' => 'CAP-STAFF',
                'name' => 'Extra Staff',
                'description' => 'Tambahan kuota akun staf non-kasir.',
                'unit' => 'staff',
                'entitlement_key' => 'max_staff',
                'entitlement_value' => 1,
                'is_active' => false,
                'sort_order' => 150,
                'metadata' => [
                    'implementation_status' => 'ready',
                    'development_note' => 'Metering dan enforcement kuota staf non-kasir (max_staff) sudah tersedia di TenantEntitlementService dan StoreSettingsController; menunggu aktivasi komersial.',
                ],
            ],
            [
                'addon_code' => 'CAP-STORAGE',
                'name' => 'Extra Storage',
                'description' => 'Tambahan kapasitas penyimpanan file & media dalam GB.',
                'unit' => 'GB',
                'entitlement_key' => 'max_storage_gb',
                'entitlement_value' => 5,
                'is_active' => false,
                'sort_order' => 160,
                'metadata' => [
                    'implementation_status' => 'planned',
                    'development_note' => 'Metering kapasitas penyimpanan file per tenant belum diimplementasikan.',
                ],
            ],
            [
                'addon_code' => 'CAP-API',
                'name' => 'Extra API Quota',
                'description' => 'Tambahan kuota request API eksternal.',
                'unit' => 'request',
                'entitlement_key' => 'max_api_requests',
                'entitlement_value' => 10000,
                'is_active' => false,
                'sort_order' => 170,
                'metadata' => [
                    'implementation_status' => 'planned',
                    'development_note' => 'Rate-limit & metering kuota API tenant belum diimplementasikan.',
                ],
            ],
            [
                'addon_code' => 'CAP-TRANSACTION',
                'name' => 'Extra Transaction',
                'description' => 'Tambahan kuota volume transaksi bulanan.',
                'unit' => 'transaction',
                'entitlement_key' => 'max_transactions',
                'entitlement_value' => 1000,
                'is_active' => false,
                'sort_order' => 180,
                'metadata' => [
                    'implementation_status' => 'planned',
                    'development_note' => 'Pembatasan volume transaksi bulanan belum diimplementasikan.',
                ],
            ],
        ];

        $addonsByCode = [];

        foreach ($functionalAddons as $item) {
            $addon = AddonProduct::firstOrCreate(
                ['addon_code' => $item['addon_code']],
                [
                    'name' => $item['name'],
                    'description' => $item['description'],
                    'addon_type' => AddonProduct::TYPE_FUNCTIONAL,
                    'unit' => null,
                    'is_active' => $item['is_active'],
                    'is_sellable' => $item['is_sellable'] ?? true,
                    'sort_order' => $item['sort_order'],
                    'metadata' => $item['metadata'],
                ]
            );
            $addonsByCode[$addon->addon_code] = $addon;

            foreach ($item['features'] as $featureKey) {
                $feature = $featuresByKey->get($featureKey);
                if (!$feature) {
                    continue;
                }

                AddonEntitlement::firstOrCreate(
                    [
                        'addon_product_id' => $addon->id,
                        'entitlement_type' => AddonEntitlement::TYPE_FEATURE,
                        'entitlement_key' => $feature->feature_key,
                    ],
                    [
                        'feature_id' => $feature->id,
                        'entitlement_value' => 1,
                        'unit' => $feature->unit,
                    ]
                );
            }
        }

        foreach ($capacityAddons as $item) {
            $addon = AddonProduct::firstOrCreate(
                ['addon_code' => $item['addon_code']],
                [
                    'name' => $item['name'],
                    'description' => $item['description'],
                    'addon_type' => AddonProduct::TYPE_CAPACITY,
                    'unit' => $item['unit'],
                    'is_active' => $item['is_active'],
                    'sort_order' => $item['sort_order'],
                    'metadata' => $item['metadata'],
                ]
            );
            $addonsByCode[$addon->addon_code] = $addon;

            AddonEntitlement::firstOrCreate(
                [
                    'addon_product_id' => $addon->id,
                    'entitlement_type' => AddonEntitlement::TYPE_QUOTA,
                    'entitlement_key' => $item['entitlement_key'],
                ],
                [
                    'feature_id' => null,
                    'entitlement_value' => $item['entitlement_value'],
                    'unit' => $item['unit'],
                ]
            );
        }

        // Ketergantungan antar-Add-on: ADD-MKT membutuhkan ADD-ECOM (Online Store)
        if (isset($addonsByCode['ADD-MKT'], $addonsByCode['ADD-ECOM'])) {
            AddonDependency::firstOrCreate(
                [
                    'addon_product_id' => $addonsByCode['ADD-MKT']->id,
                    'required_addon_product_id' => $addonsByCode['ADD-ECOM']->id,
                ],
                [
                    'dependency_type' => AddonDependency::TYPE_REQUIRES,
                    'notes' => 'Marketplace Integration memerlukan Online Store / Omnichannel dasar aktif.',
                ]
            );
        }
    }
}
