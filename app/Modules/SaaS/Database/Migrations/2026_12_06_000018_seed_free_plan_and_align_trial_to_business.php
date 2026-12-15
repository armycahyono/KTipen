<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('subscription_plans')) {
            return;
        }

        $now = now();

        // 1. Tambahkan / pastikan paket resmi FREE permanen
        $freePlan = DB::table('subscription_plans')->where('code', 'FREE')->first();
        if (!$freePlan) {
            $freePlanId = DB::table('subscription_plans')->insertGetId([
                'code' => 'FREE',
                'name' => 'Paket Free',
                'description' => 'Paket gratis permanen dengan Fasilitas Dasar SalamPOS.',
                'price_monthly' => 0,
                'price_yearly' => 0,
                'is_active' => true,
                'is_available_for_new' => true,
                'sort_order' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $freePlanId = $freePlan->id;
            DB::table('subscription_plans')->where('id', $freePlanId)->update([
                'price_monthly' => 0,
                'price_yearly' => 0,
                'is_active' => true,
                'updated_at' => $now,
            ]);
        }

        if (Schema::hasTable('plan_entitlements')) {
            $freeQuotas = [
                'max_branches' => '1',
                'max_warehouses' => '1',
                'max_cashiers' => '2',
                'max_products' => '50',
                'grace_period_days' => '0',
            ];

            foreach ($freeQuotas as $key => $val) {
                $exists = DB::table('plan_entitlements')
                    ->where('subscription_plan_id', $freePlanId)
                    ->where('entitlement_key', $key)
                    ->exists();
                if (!$exists) {
                    DB::table('plan_entitlements')->insert([
                        'subscription_plan_id' => $freePlanId,
                        'entitlement_key' => $key,
                        'entitlement_value' => $val,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }

        // Pastikan FREE tidak memiliki fitur berbayar di plan_features
        if (Schema::hasTable('plan_features')) {
            DB::table('plan_features')->where('subscription_plan_id', $freePlanId)->delete();
        }

        // 2. Selaraskan TRIAL agar setara BUSINESS dengan durasi 30 hari
        $trialPlan = DB::table('subscription_plans')->where('code', 'TRIAL')->first();
        $businessPlan = DB::table('subscription_plans')->where('code', 'BUSINESS')->first();

        if ($trialPlan && $businessPlan) {
            DB::table('subscription_plans')->where('id', $trialPlan->id)->update([
                'name' => 'Uji Coba Gratis 30 Hari',
                'description' => 'Akses penuh fitur Business selama 30 hari tanpa biaya.',
                'price_monthly' => 0,
                'price_yearly' => 0,
                'updated_at' => $now,
            ]);

            if (Schema::hasTable('plan_entitlements')) {
                $businessQuotas = DB::table('plan_entitlements')
                    ->where('subscription_plan_id', $businessPlan->id)
                    ->whereIn('entitlement_key', [
                        'max_branches',
                        'max_warehouses',
                        'max_cashiers',
                        'max_products',
                        'grace_period_days',
                    ])
                    ->pluck('entitlement_value', 'entitlement_key');

                $trialEntitlements = [
                    'trial_days' => '30',
                    'max_branches' => (string) ($businessQuotas['max_branches'] ?? '3'),
                    'max_warehouses' => (string) ($businessQuotas['max_warehouses'] ?? '3'),
                    'max_cashiers' => (string) ($businessQuotas['max_cashiers'] ?? '5'),
                    'max_products' => (string) ($businessQuotas['max_products'] ?? '1000'),
                    'grace_period_days' => (string) ($businessQuotas['grace_period_days'] ?? '7'),
                ];

                foreach ($trialEntitlements as $key => $val) {
                    DB::table('plan_entitlements')->updateOrInsert(
                        [
                            'subscription_plan_id' => $trialPlan->id,
                            'entitlement_key' => $key,
                        ],
                        [
                            'entitlement_value' => $val,
                            'updated_at' => $now,
                            'created_at' => $now,
                        ]
                    );
                }
            }

            if (Schema::hasTable('plan_features')) {
                $businessFeatureIds = DB::table('plan_features')
                    ->where('subscription_plan_id', $businessPlan->id)
                    ->where('is_enabled', true)
                    ->pluck('feature_id')
                    ->all();

                // Nonaktifkan fitur di luar definisi BUSINESS (6 fitur addon/ENTERPRISE yang tidak konsisten)
                DB::table('plan_features')
                    ->where('subscription_plan_id', $trialPlan->id)
                    ->whereNotIn('feature_id', $businessFeatureIds ?: [0])
                    ->update([
                        'is_enabled' => false,
                        'updated_at' => $now,
                    ]);

                foreach ($businessFeatureIds as $fid) {
                    DB::table('plan_features')->updateOrInsert(
                        [
                            'subscription_plan_id' => $trialPlan->id,
                            'feature_id' => $fid,
                        ],
                        [
                            'is_enabled' => true,
                            'updated_at' => $now,
                            'created_at' => $now,
                        ]
                    );
                }
            }
        }
    }

    public function down(): void
    {
        // Migration data komersial tidak dihapus pada rollback parsial
    }
};
