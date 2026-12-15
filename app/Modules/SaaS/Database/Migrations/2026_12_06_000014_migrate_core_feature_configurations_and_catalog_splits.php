<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Daftar feature_key yang disepakati sebagai Fasilitas Dasar (Core Features) awal.
     * Tidak semua feature dengan is_core=true lama otomatis menjadi Core Feature baru.
     */
    private const INITIAL_CORE_FEATURE_KEYS = [
        'pos.cashier_checkout',
        'pos.shift_management',
        'pos.sales_history',
        'pos.receipt_basic',
        'catalog.products',
        'catalog.variants_barcode',
        'inventory.stock_balance',
        'inventory.stock_adjustment',
        'inventory.moving_average_cost',
        'crm.customers',
        'reporting.sales_summary',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('features') || !Schema::hasTable('modules')) {
            return;
        }

        $now = now();
        $modulesByCode = DB::table('modules')->pluck('id', 'code');

        // 1. Pisahkan / tambahkan feature key yang belum ada (tanpa menduplikasi yang sudah tersedia)
        $splitFeatures = [
            [
                'module_code' => 'catalog',
                'feature_key' => 'catalog.product_images',
                'name' => 'Galeri & Gambar Produk',
                'description' => 'Unggah dan kelola gambar produk pada katalog.',
                'feature_type' => 'plan',
                'unit' => 'boolean',
                'is_core' => false,
                'is_active' => true,
                'sort_order' => 15,
            ],
            [
                'module_code' => 'crm',
                'feature_key' => 'crm.delivery_recipients',
                'name' => 'Daftar Penerima Pengiriman Pelanggan',
                'description' => 'Kelola beberapa alamat dan penerima pengiriman per pelanggan.',
                'feature_type' => 'plan',
                'unit' => 'boolean',
                'is_core' => false,
                'is_active' => true,
                'sort_order' => 15,
            ],
            [
                'module_code' => 'pos_sales',
                'feature_key' => 'pos.receipt_basic',
                'name' => 'Cetak Struk Standar SalamPOS',
                'description' => 'Cetak struk transaksi thermal standar dengan branding SalamPOS.',
                'feature_type' => 'core',
                'unit' => 'boolean',
                'is_core' => true,
                'is_active' => true,
                'sort_order' => 35,
            ],
            [
                'module_code' => 'pos_sales',
                'feature_key' => 'pos.receipt_customization',
                'name' => 'Kustomisasi Template Struk',
                'description' => 'Pengaturan header, footer, dan tata letak struk toko.',
                'feature_type' => 'plan',
                'unit' => 'boolean',
                'is_core' => false,
                'is_active' => true,
                'sort_order' => 36,
            ],
            [
                'module_code' => 'pos_sales',
                'feature_key' => 'store.logo',
                'name' => 'Logo Toko Kustom',
                'description' => 'Unggah dan tampilkan logo toko sendiri pada struk dan aplikasi.',
                'feature_type' => 'plan',
                'unit' => 'boolean',
                'is_core' => false,
                'is_active' => true,
                'sort_order' => 37,
            ],
            [
                'module_code' => 'reporting',
                'feature_key' => 'audit.tenant_activity',
                'name' => 'Log Aktivitas & Audit Toko',
                'description' => 'Pemantauan riwayat aktivitas pengguna dan perubahan data operasional toko.',
                'feature_type' => 'plan',
                'unit' => 'boolean',
                'is_core' => false,
                'is_active' => true,
                'sort_order' => 55,
            ],
        ];

        foreach ($splitFeatures as $item) {
            $moduleId = $modulesByCode->get($item['module_code']);
            if (!$moduleId) {
                continue;
            }

            $exists = DB::table('features')->where('feature_key', $item['feature_key'])->exists();
            if (!$exists) {
                DB::table('features')->insert([
                    'module_id' => $moduleId,
                    'feature_key' => $item['feature_key'],
                    'name' => $item['name'],
                    'description' => $item['description'],
                    'feature_type' => $item['feature_type'],
                    'unit' => $item['unit'],
                    'is_core' => $item['is_core'],
                    'is_active' => $item['is_active'],
                    'sort_order' => $item['sort_order'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // 2. Pastikan fitur split berjenis plan tetap terpetakan ke paket berbayar/trial yang relevan
        if (Schema::hasTable('plan_features') && Schema::hasTable('subscription_plans')) {
            $plansByCode = DB::table('subscription_plans')->pluck('id', 'code');
            $featuresByKey = DB::table('features')->pluck('id', 'feature_key');

            $planSplitMap = [
                'TRIAL' => ['catalog.product_images', 'crm.delivery_recipients', 'pos.receipt_customization', 'store.logo', 'audit.tenant_activity', 'tax.basic_tax', 'accounting.cash_accounts', 'procurement.quick_purchase'],
                'STARTER' => ['catalog.product_images', 'crm.delivery_recipients', 'tax.basic_tax', 'accounting.cash_accounts', 'procurement.quick_purchase'],
                'PRO' => ['catalog.product_images', 'crm.delivery_recipients', 'pos.receipt_customization', 'store.logo', 'audit.tenant_activity', 'tax.basic_tax', 'accounting.cash_accounts', 'procurement.quick_purchase'],
                'BUSINESS' => ['catalog.product_images', 'crm.delivery_recipients', 'pos.receipt_customization', 'store.logo', 'audit.tenant_activity', 'tax.basic_tax', 'accounting.cash_accounts', 'procurement.quick_purchase'],
                'ENTERPRISE' => ['catalog.product_images', 'crm.delivery_recipients', 'pos.receipt_customization', 'store.logo', 'audit.tenant_activity', 'tax.basic_tax', 'accounting.cash_accounts', 'procurement.quick_purchase'],
            ];

            foreach ($planSplitMap as $planCode => $keys) {
                $planId = $plansByCode->get($planCode);
                if (!$planId) {
                    continue;
                }
                foreach ($keys as $key) {
                    $featureId = $featuresByKey->get($key);
                    if (!$featureId) {
                        continue;
                    }
                    $already = DB::table('plan_features')
                        ->where('subscription_plan_id', $planId)
                        ->where('feature_id', $featureId)
                        ->exists();
                    if (!$already) {
                        DB::table('plan_features')->insert([
                            'subscription_plan_id' => $planId,
                            'feature_id' => $featureId,
                            'is_enabled' => true,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }
            }
        }

        // 3. Seed konfigurasi awal core_feature_configurations secara idempoten
        if (Schema::hasTable('core_feature_configurations')) {
            $coreFeatures = DB::table('features')
                ->whereIn('feature_key', self::INITIAL_CORE_FEATURE_KEYS)
                ->where('is_active', true)
                ->where('feature_type', '!=', 'future')
                ->get(['id']);

            foreach ($coreFeatures as $feature) {
                $exists = DB::table('core_feature_configurations')
                    ->where('feature_id', $feature->id)
                    ->exists();
                if (!$exists) {
                    DB::table('core_feature_configurations')->insert([
                        'feature_id' => $feature->id,
                        'is_enabled' => true,
                        'reason' => 'Migrasi awal matriks Fasilitas Dasar SalamPOS (Tahap B).',
                        'created_by' => null,
                        'updated_by' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        // Data migration tidak menghapus konfigurasi komersial saat rollback parsial
    }
};
