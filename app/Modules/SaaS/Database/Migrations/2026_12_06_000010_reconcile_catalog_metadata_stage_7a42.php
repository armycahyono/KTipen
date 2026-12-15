<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('features')) {
            DB::table('features')
                ->where('feature_key', 'pos.whatsapp_receipt')
                ->update([
                    'feature_type' => 'plan',
                    'updated_at' => now(),
                ]);

            DB::table('features')
                ->where('feature_key', 'omnichannel.marketplace_sync')
                ->update([
                    'name' => 'Manajemen Kanal & Pemetaan SKU Marketplace',
                    'description' => 'Pengelolaan akun kanal penjualan, pemetaan SKU produk ke kanal, dan pencatatan log sinkronisasi lokal.',
                    'updated_at' => now(),
                ]);
        }

        if (Schema::hasTable('addon_products')) {
            DB::table('addon_products')
                ->where('addon_code', 'ADD-BRANCH')
                ->update([
                    'name' => 'Branch Pricing',
                    'description' => 'Membuka pengaturan harga jual khusus per cabang toko (penambahan jumlah cabang mengikuti kuota paket atau CAP-BRANCH).',
                    'updated_at' => now(),
                ]);

            $addMkt = DB::table('addon_products')->where('addon_code', 'ADD-MKT')->first();
            if ($addMkt) {
                $meta = !empty($addMkt->metadata) ? json_decode((string) $addMkt->metadata, true) : [];
                if (!is_array($meta)) {
                    $meta = [];
                }
                $meta['implementation_status'] = 'partial';
                $meta['development_note'] = 'Integrasi API eksternal Shopee/Tokopedia/TikTok belum diimplementasikan; fitur saat ini terbatas pada manajemen akun kanal, pemetaan SKU, dan log lokal.';

                DB::table('addon_products')
                    ->where('id', $addMkt->id)
                    ->update([
                        'name' => 'Marketplace Channel & SKU Mapping',
                        'description' => 'Pengelolaan akun kanal penjualan, pemetaan SKU produk, dan pencatatan log sinkronisasi lokal (belum terhubung API marketplace eksternal).',
                        'is_sellable' => false,
                        'metadata' => json_encode($meta, JSON_UNESCAPED_UNICODE),
                        'updated_at' => now(),
                    ]);
            }

            $capStaff = DB::table('addon_products')->where('addon_code', 'CAP-STAFF')->first();
            if ($capStaff) {
                $meta = !empty($capStaff->metadata) ? json_decode((string) $capStaff->metadata, true) : [];
                if (!is_array($meta)) {
                    $meta = [];
                }
                $meta['implementation_status'] = 'ready';
                $meta['development_note'] = 'Metering dan enforcement kuota staf non-kasir (max_staff) sudah tersedia di TenantEntitlementService dan StoreSettingsController; menunggu aktivasi komersial.';

                DB::table('addon_products')
                    ->where('id', $capStaff->id)
                    ->update([
                        'metadata' => json_encode($meta, JSON_UNESCAPED_UNICODE),
                        'updated_at' => now(),
                    ]);
            }
        }
    }

    public function down(): void
    {
        // Metadata reconciliation is non-destructive; no rollback needed.
    }
};
