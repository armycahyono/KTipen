<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('features')) {
            return;
        }

        $now = now();
        $crmCustomerFeature = DB::table('features')
            ->where('feature_key', 'crm.customers')
            ->first();

        if (!$crmCustomerFeature) {
            return;
        }

        // 1. Keluarkan crm.customers dari konfigurasi Core Feature global (tanpa menghapus data pelanggan/transaksi)
        if (Schema::hasTable('core_feature_configurations')) {
            DB::table('core_feature_configurations')->updateOrInsert(
                ['feature_id' => $crmCustomerFeature->id],
                [
                    'is_enabled' => false,
                    'reason' => 'Koreksi matriks Fasilitas Dasar: direktori pelanggan tersimpan bukan Core global (Pelanggan Umum tetap tersedia di POS).',
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );
        }

        // 2. Selaraskan metadata catalog agar konsisten sebagai fitur paket (plan)
        DB::table('features')
            ->where('id', $crmCustomerFeature->id)
            ->update([
                'feature_type' => 'plan',
                'is_core' => false,
                'updated_at' => $now,
            ]);

        // 3. Pastikan paket berbayar dan trial tetap memiliki entitlement crm.customers
        if (Schema::hasTable('plan_features') && Schema::hasTable('subscription_plans')) {
            $planIds = DB::table('subscription_plans')
                ->whereIn('code', ['TRIAL', 'STARTER', 'PRO', 'BUSINESS', 'ENTERPRISE'])
                ->pluck('id');

            foreach ($planIds as $planId) {
                $exists = DB::table('plan_features')
                    ->where('subscription_plan_id', $planId)
                    ->where('feature_id', $crmCustomerFeature->id)
                    ->exists();

                if (!$exists) {
                    DB::table('plan_features')->insert([
                        'subscription_plan_id' => $planId,
                        'feature_id' => $crmCustomerFeature->id,
                        'is_enabled' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        // Migration koreksi tidak mengembalikan data lama secara otomatis
    }
};
